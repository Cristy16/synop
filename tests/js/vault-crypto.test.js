import { describe, expect, test } from 'vite-plus/test';
import {
    ITERATIONS,
    VaultError,
    changePassword,
    createVault,
    decrypt,
    encrypt,
    fromBase64,
    generatePassword,
    makeRecoveryCode,
    normalizeRecoveryCode,
    unlockWithPassword,
    unlockWithRecoveryCode,
} from '../../resources/js/vault/crypto.js';

// Fewer PBKDF2 rounds keep the tests fast; the real default is checked separately.
const FAST = 1_000;
const item = { site: 'Shopee', username: 'me@example.com', password: 'hunter2', url: 'https://shopee.ph', notes: 'PIN hint: birthday' };

describe('setup', () => {
    test('stores only salts, wrapped keys and settings, never the password or code', async () => {
        const { payload, recoveryCode } = await createVault('correct horse battery', FAST);
        const stored = JSON.stringify(payload);

        expect(Object.keys(payload).sort()).toEqual(['kdf', 'kdf_iterations', 'recovery_salt', 'recovery_wrapped_key', 'salt', 'version', 'wrapped_key']);
        expect(stored).not.toContain('correct horse battery');
        expect(stored).not.toContain(normalizeRecoveryCode(recoveryCode));
        expect(fromBase64(payload.salt)).toHaveLength(16);
        expect(payload.salt).not.toBe(payload.recovery_salt);
        expect(payload.wrapped_key).toMatch(/^v1\.[A-Za-z0-9+/=]+\.[A-Za-z0-9+/=]+$/);
        // 32-byte key + 16-byte GCM tag.
        expect(fromBase64(payload.wrapped_key.split('.')[2])).toHaveLength(48);
        expect(fromBase64(payload.wrapped_key.split('.')[1])).toHaveLength(12);
    });

    test('the default uses 600,000 PBKDF2 rounds', () => {
        expect(ITERATIONS).toBe(600_000);
    });
});

describe('unlocking', () => {
    test('the master password opens items; a wrong one fails', async () => {
        const { payload } = await createVault('correct horse battery', FAST);
        const key = await unlockWithPassword(payload, 'correct horse battery');
        const stored = await encrypt(key, 'vault-item', item);

        expect(stored).not.toContain('hunter2');
        expect(await decrypt(key, 'vault-item', stored)).toEqual(item);
        await expect(unlockWithPassword(payload, 'Correct horse battery')).rejects.toBeInstanceOf(VaultError);
    });

    test('the unlocked key can be used but not read out', async () => {
        const { payload } = await createVault('correct horse battery', FAST);
        const key = await unlockWithPassword(payload, 'correct horse battery');

        expect(key.extractable).toBe(false);
        await expect(crypto.subtle.exportKey('raw', key)).rejects.toThrow();
    });

    test('the recovery code opens the same items, typed loosely', async () => {
        const { payload, recoveryCode } = await createVault('correct horse battery', FAST);
        const key = await unlockWithPassword(payload, 'correct horse battery');
        const stored = await encrypt(key, 'vault-item', item);

        const typed = recoveryCode.toLowerCase().replace(/-/g, ' ').replace(/0/g, 'o').replace(/1/g, 'l');
        const recovered = await unlockWithRecoveryCode(payload, typed);

        expect(await decrypt(recovered, 'vault-item', stored)).toEqual(item);
        await expect(unlockWithRecoveryCode(payload, makeRecoveryCode())).rejects.toBeInstanceOf(VaultError);
    });

    test('another device with the same stored data unlocks too (sync)', async () => {
        const { payload } = await createVault('correct horse battery', FAST);
        const laptop = await unlockWithPassword(payload, 'correct horse battery');
        const stored = await encrypt(laptop, 'journal', { body: 'Dear diary' });

        const fromServer = JSON.parse(JSON.stringify(payload));
        const phone = await unlockWithPassword(fromServer, 'correct horse battery');

        expect(await decrypt(phone, 'journal', stored)).toEqual({ body: 'Dear diary' });
    });
});

describe('changing the master password', () => {
    test('old items stay readable and the old password stops working', async () => {
        const { payload } = await createVault('correct horse battery', FAST);
        const key = await unlockWithPassword(payload, 'correct horse battery');
        const stored = await encrypt(key, 'vault-item', item);

        const changed = { ...payload, ...(await changePassword(payload, 'correct horse battery', 'new staple pass', false, FAST)) };

        expect(await decrypt(await unlockWithPassword(changed, 'new staple pass'), 'vault-item', stored)).toEqual(item);
        await expect(unlockWithPassword(changed, 'correct horse battery')).rejects.toBeInstanceOf(VaultError);
    });

    test('the recovery code can set a new password, and still works after', async () => {
        const { payload, recoveryCode } = await createVault('forgotten one', FAST);
        const stored = await encrypt(await unlockWithPassword(payload, 'forgotten one'), 'vault-item', item);

        const changed = { ...payload, ...(await changePassword(payload, recoveryCode, 'brand new pass', true, FAST)) };

        expect(await decrypt(await unlockWithPassword(changed, 'brand new pass'), 'vault-item', stored)).toEqual(item);
        expect(await decrypt(await unlockWithRecoveryCode(changed, recoveryCode), 'vault-item', stored)).toEqual(item);
    });

    test('a wrong current password changes nothing', async () => {
        const { payload } = await createVault('correct horse battery', FAST);

        await expect(changePassword(payload, 'wrong', 'new staple pass', false, FAST)).rejects.toBeInstanceOf(VaultError);
    });
});

describe('items', () => {
    test('each encryption uses a fresh IV', async () => {
        const { payload } = await createVault('correct horse battery', FAST);
        const key = await unlockWithPassword(payload, 'correct horse battery');

        expect(await encrypt(key, 'vault-item', item)).not.toBe(await encrypt(key, 'vault-item', item));
    });

    test('a vault item cannot be read as a journal entry, and tampering is caught', async () => {
        const { payload } = await createVault('correct horse battery', FAST);
        const key = await unlockWithPassword(payload, 'correct horse battery');
        const stored = await encrypt(key, 'vault-item', item);

        await expect(decrypt(key, 'journal', stored)).rejects.toBeInstanceOf(VaultError);

        const [v, iv, ct] = stored.split('.');
        const bytes = fromBase64(ct);
        bytes[0] ^= 1;
        const tampered = `${v}.${iv}.${btoa(String.fromCharCode(...bytes))}`;
        await expect(decrypt(key, 'vault-item', tampered)).rejects.toBeInstanceOf(VaultError);
        await expect(decrypt(key, 'vault-item', 'junk')).rejects.toBeInstanceOf(VaultError);
    });
});

describe('recovery codes and the password maker', () => {
    test('recovery codes are 8 groups of 4 unambiguous characters', () => {
        const code = makeRecoveryCode();

        expect(code).toMatch(/^([0-9A-HJKMNP-TV-Z]{4}-){7}[0-9A-HJKMNP-TV-Z]{4}$/);
        expect(makeRecoveryCode()).not.toBe(code);
    });

    test('passwords have the asked length, groups and nothing else', () => {
        for (let i = 0; i < 50; i++) {
            const pw = generatePassword({ length: 16 });
            expect(pw).toHaveLength(16);
            expect(pw).toMatch(/[a-z]/);
            expect(pw).toMatch(/[A-Z]/);
            expect(pw).toMatch(/[0-9]/);
            expect(pw).toMatch(/[!@#$%^&*\-_=+?]/);
        }

        expect(generatePassword({ length: 12, upper: false, digits: true, symbols: false })).toMatch(/^[a-z0-9]{12}$/);
        expect(generatePassword({ length: 3 })).toHaveLength(8);
        expect(generatePassword({ length: 500 })).toHaveLength(64);
        expect(generatePassword({ lower: false, upper: false, digits: false, symbols: false })).toMatch(/^[a-z]+$/);
    });
});
