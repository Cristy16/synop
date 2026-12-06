// The open vault in this tab (D-081): `$store.vault` in Alpine.
//
// The unlocked key lives only in this module's memory: not in the store
// (Alpine would wrap it in a proxy), not in localStorage, never sent anywhere.
// Refreshing or closing the tab, or logging out (a full page load), forgets it.
// It also locks after the chosen idle minutes; while open, it survives
// wire:navigate page switches, so moving between modules doesn't re-ask.
//
// Pages listen for the `vault-locked` window event to wipe what they decrypted.

import * as vaultCrypto from './crypto.js';

let vaultKey = null;
let idleMinutes = 5;
let lastActivity = 0;

const ACTIVITY_EVENTS = ['pointerdown', 'keydown', 'wheel', 'touchstart'];

function store() {
    return window.Alpine.store('vault');
}

function lock() {
    if (vaultKey === null && ! store().unlocked) return;
    vaultKey = null;
    store().unlocked = false;
    window.dispatchEvent(new CustomEvent('vault-locked'));
}

function checkIdle() {
    if (vaultKey !== null && Date.now() - lastActivity > idleMinutes * 60_000) lock();
}

document.addEventListener('alpine:init', () => {
    window.Alpine.store('vault', {
        unlocked: false,
        // Wrong tries in this tab, and when the next try is allowed (ms).
        failures: 0,
        waitUntil: 0,

        crypto: vaultCrypto,

        /** Seconds before another try is allowed (0 = now). */
        secondsToWait() {
            return Math.max(0, Math.ceil((this.waitUntil - Date.now()) / 1000));
        },

        /**
         * Runs a try with the master password or recovery code, slowing down
         * after wrong ones: 1, 2, 4… up to 30 seconds between tries.
         */
        async attempt(fn) {
            const wait = this.secondsToWait();
            if (wait > 0) throw new vaultCrypto.VaultError(`Wait ${wait} seconds and try again.`);
            try {
                const result = await fn();
                this.failures = 0;
                return result;
            } catch (error) {
                if (error instanceof vaultCrypto.VaultError) {
                    this.failures += 1;
                    this.waitUntil = Date.now() + Math.min(30, 2 ** (this.failures - 1)) * 1000;
                }
                throw error;
            }
        },

        /** `vault` is the stored row from the server (Vault::forBrowser). */
        async unlock(vault, secret, usingRecoveryCode = false) {
            const key = await this.attempt(() => usingRecoveryCode
                ? vaultCrypto.unlockWithRecoveryCode(vault, secret)
                : vaultCrypto.unlockWithPassword(vault, secret));
            vaultKey = key;
            idleMinutes = vault.auto_lock_minutes || 5;
            lastActivity = Date.now();
            this.unlocked = true;
        },

        lock,

        setIdleMinutes(minutes) {
            idleMinutes = minutes;
        },

        encrypt(kind, value) {
            if (vaultKey === null) throw new vaultCrypto.VaultError('Locked');
            return vaultCrypto.encrypt(vaultKey, kind, value);
        },

        decrypt(kind, text) {
            if (vaultKey === null) throw new vaultCrypto.VaultError('Locked');
            return vaultCrypto.decrypt(vaultKey, kind, text);
        },
    });
});

for (const name of ACTIVITY_EVENTS) {
    window.addEventListener(name, () => { lastActivity = Date.now(); }, { passive: true, capture: true });
}

// Timers are slowed in background tabs, so also check when the tab comes back.
setInterval(checkIdle, 10_000);
document.addEventListener('visibilitychange', checkIdle);
window.addEventListener('pagehide', lock);
