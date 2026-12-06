// The vault's encryption, run only in the browser (D-081). The server stores
// what these functions produce and never sees a password, recovery code or key.
//
//   master password ──PBKDF2──▶ master key ──unwraps──▶ vault key ──▶ items
//   recovery code   ──PBKDF2──▶ recovery key ─unwraps─▶ (same vault key)
//
// Every stored value is text in one format: "v1.<iv base64>.<ciphertext base64>".

export const VERSION = 'v1';
export const KDF = 'pbkdf2-sha256';
export const ITERATIONS = 600_000;
export const MIN_PASSWORD_LENGTH = 10;

const IV_BYTES = 12;
const SALT_BYTES = 16;
const RECOVERY_BYTES = 20;
// Crockford base32: no I, L, O or U, so a written-down code can't be misread.
const RECOVERY_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

const subtle = () => globalThis.crypto.subtle;
const encoder = new TextEncoder();
const decoder = new TextDecoder();

/** Thrown when a password, recovery code or stored value doesn't open. */
export class VaultError extends Error {}

export function randomBytes(length) {
    return globalThis.crypto.getRandomValues(new Uint8Array(length));
}

export function toBase64(bytes) {
    let binary = '';
    for (const byte of bytes) binary += String.fromCharCode(byte);
    return btoa(binary);
}

export function fromBase64(text) {
    const binary = atob(text);
    return Uint8Array.from(binary, (c) => c.charCodeAt(0));
}

function pack(iv, ciphertext) {
    return `${VERSION}.${toBase64(iv)}.${toBase64(new Uint8Array(ciphertext))}`;
}

function unpack(text) {
    const parts = typeof text === 'string' ? text.split('.') : [];
    if (parts.length !== 3 || parts[0] !== VERSION) throw new VaultError('Unknown format');
    try {
        return { iv: fromBase64(parts[1]), ciphertext: fromBase64(parts[2]) };
    } catch {
        throw new VaultError('Unknown format');
    }
}

/** A key from a password or recovery code. It can only wrap and unwrap the vault key. */
async function deriveWrappingKey(secret, saltBase64, iterations) {
    const material = await subtle().importKey('raw', encoder.encode(secret), 'PBKDF2', false, ['deriveKey']);
    return subtle().deriveKey(
        { name: 'PBKDF2', hash: 'SHA-256', salt: fromBase64(saltBase64), iterations },
        material,
        { name: 'AES-GCM', length: 256 },
        false,
        ['wrapKey', 'unwrapKey'],
    );
}

async function wrap(vaultKey, secret, iterations) {
    const salt = toBase64(randomBytes(SALT_BYTES));
    const wrappingKey = await deriveWrappingKey(secret, salt, iterations);
    const iv = randomBytes(IV_BYTES);
    const wrapped = await subtle().wrapKey('raw', vaultKey, wrappingKey, { name: 'AES-GCM', iv });
    return { salt, wrapped_key: pack(iv, wrapped) };
}

/**
 * Opens the vault key. A wrong secret fails the AES-GCM check and throws VaultError.
 * The key is non-extractable unless asked: page code can use it but never read it out.
 */
async function unwrap(secret, saltBase64, wrappedKey, iterations, extractable = false) {
    const { iv, ciphertext } = unpack(wrappedKey);
    const wrappingKey = await deriveWrappingKey(secret, saltBase64, iterations);
    try {
        return await subtle().unwrapKey('raw', ciphertext, wrappingKey, { name: 'AES-GCM', iv }, { name: 'AES-GCM', length: 256 }, extractable, ['encrypt', 'decrypt']);
    } catch {
        throw new VaultError('Wrong password');
    }
}

/** 32 characters in groups of four, e.g. "7K2M-…". */
export function makeRecoveryCode() {
    const bytes = randomBytes(RECOVERY_BYTES);
    let bits = 0;
    let value = 0;
    let out = '';
    for (const byte of bytes) {
        value = (value << 8) | byte;
        bits += 8;
        while (bits >= 5) {
            out += RECOVERY_ALPHABET[(value >>> (bits - 5)) & 31];
            bits -= 5;
        }
    }
    return out.match(/.{4}/g).join('-');
}

/** Accepts the code however it was typed: any case, with or without dashes, O for 0, I/L for 1. */
export function normalizeRecoveryCode(code) {
    return String(code).toUpperCase().replace(/[^0-9A-Z]/g, '').replace(/O/g, '0').replace(/[IL]/g, '1');
}

/**
 * First-time setup: a new random vault key, locked by the master password and,
 * separately, by a new recovery code. Returns what the server stores plus the
 * code to show the user once.
 */
export async function createVault(password, iterations = ITERATIONS) {
    const vaultKey = await subtle().generateKey({ name: 'AES-GCM', length: 256 }, true, ['encrypt', 'decrypt']);
    const recoveryCode = makeRecoveryCode();
    const master = await wrap(vaultKey, password, iterations);
    const recovery = await wrap(vaultKey, normalizeRecoveryCode(recoveryCode), iterations);

    return {
        recoveryCode,
        payload: {
            version: VERSION,
            kdf: KDF,
            kdf_iterations: iterations,
            salt: master.salt,
            wrapped_key: master.wrapped_key,
            recovery_salt: recovery.salt,
            recovery_wrapped_key: recovery.wrapped_key,
        },
    };
}

/** Unlocks with the master password. `vault` is the stored row (salt, wrapped_key, kdf_iterations). */
export function unlockWithPassword(vault, password) {
    return unwrap(password, vault.salt, vault.wrapped_key, vault.kdf_iterations);
}

/** Unlocks with the recovery code. */
export function unlockWithRecoveryCode(vault, code) {
    return unwrap(normalizeRecoveryCode(code), vault.recovery_salt, vault.recovery_wrapped_key, vault.kdf_iterations);
}

/**
 * A new master password. `proof` is the current master password, or the
 * recovery code when `usingRecoveryCode`. Only the vault key is locked again;
 * items stay as they are. Returns the new { salt, wrapped_key, kdf_iterations }.
 */
export async function changePassword(vault, proof, newPassword, usingRecoveryCode = false, iterations = ITERATIONS) {
    const vaultKey = usingRecoveryCode
        ? await unwrap(normalizeRecoveryCode(proof), vault.recovery_salt, vault.recovery_wrapped_key, vault.kdf_iterations, true)
        : await unwrap(proof, vault.salt, vault.wrapped_key, vault.kdf_iterations, true);
    const master = await wrap(vaultKey, newPassword, iterations);
    return { kdf_iterations: iterations, salt: master.salt, wrapped_key: master.wrapped_key };
}

/**
 * Encrypts a JSON-able value. `kind` (e.g. "vault-item", "journal") is bound to
 * the ciphertext, so a stored item can't be passed off as a journal entry.
 */
export async function encrypt(vaultKey, kind, value) {
    const iv = randomBytes(IV_BYTES);
    const ciphertext = await subtle().encrypt(
        { name: 'AES-GCM', iv, additionalData: encoder.encode(`synop/${VERSION}/${kind}`) },
        vaultKey,
        encoder.encode(JSON.stringify(value)),
    );
    return pack(iv, ciphertext);
}

export async function decrypt(vaultKey, kind, text) {
    const { iv, ciphertext } = unpack(text);
    try {
        const plain = await subtle().decrypt(
            { name: 'AES-GCM', iv, additionalData: encoder.encode(`synop/${VERSION}/${kind}`) },
            vaultKey,
            ciphertext,
        );
        return JSON.parse(decoder.decode(plain));
    } catch {
        throw new VaultError('Could not decrypt');
    }
}

/**
 * A random password. Uses rejection sampling so every character is equally
 * likely, and includes at least one character from each chosen group.
 */
export function generatePassword({ length = 20, lower = true, upper = true, digits = true, symbols = true } = {}) {
    const groups = [
        lower && 'abcdefghijkmnopqrstuvwxyz',
        upper && 'ABCDEFGHJKLMNPQRSTUVWXYZ',
        digits && '23456789',
        symbols && '!@#$%^&*-_=+?',
    ].filter(Boolean);
    if (groups.length === 0) groups.push('abcdefghijkmnopqrstuvwxyz');
    const size = Math.min(64, Math.max(8, Math.trunc(length) || 20));
    const all = groups.join('');

    const pick = (alphabet) => {
        const limit = 256 - (256 % alphabet.length);
        for (;;) {
            const [byte] = randomBytes(1);
            if (byte < limit) return alphabet[byte % alphabet.length];
        }
    };

    for (;;) {
        const chars = Array.from({ length: size }, () => pick(all));
        if (groups.every((group) => chars.some((c) => group.includes(c)))) return chars.join('');
    }
}
