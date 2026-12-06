// The Passwords page (D-082): `x-data="vaultPasswords(texts)"`.
//
// The server only ever hands over and receives encrypted payloads. Decrypted
// items live in this component while the vault is open and are wiped as soon
// as it locks. Text is only shown with x-text / x-model, never as HTML.

import { generatePassword } from './crypto.js';

const KIND = 'vault-item';
const CLIPBOARD_CLEAR_MS = 30_000;

export const LIMITS = { site: 100, username: 200, password: 500, url: 2048, notes: 5000 };

const blank = () => ({ site: '', username: '', password: '', url: '', notes: '' });

/** An http(s) address to open, or null. Adds https:// when the scheme is missing. */
export function safeUrl(url) {
    const text = String(url ?? '').trim();
    if (text === '') return null;
    try {
        const parsed = new URL(/^[a-z][a-z0-9+.-]*:/i.test(text) ? text : `https://${text}`);
        return ['http:', 'https:'].includes(parsed.protocol) && ! parsed.username && ! parsed.password ? parsed.href : null;
    } catch {
        return null;
    }
}

/** Keeps only the known fields, trimmed (the password is kept exactly as typed). */
export function cleanItem(form) {
    return {
        site: String(form.site ?? '').trim(),
        username: String(form.username ?? '').trim(),
        password: String(form.password ?? ''),
        url: String(form.url ?? '').trim(),
        notes: String(form.notes ?? '').trim(),
    };
}

/** The first problem with an item, as a key of `texts`, or null. */
export function itemProblem(item) {
    if (item.site === '') return 'siteRequired';
    for (const [field, max] of Object.entries(LIMITS)) {
        if (item[field].length > max) return 'tooLong';
    }
    if (item.url !== '' && safeUrl(item.url) === null) return 'badUrl';
    return null;
}

export function vaultPasswords(texts) {
    return {
        items: [],
        unreadable: 0,
        loading: false,
        query: '',
        editing: null,
        form: blank(),
        showPassword: false,
        showMaker: false,
        maker: { length: 20, lower: true, upper: true, digits: true, symbols: true },
        confirmDelete: false,
        busy: false,
        error: '',
        copied: '',
        limits: LIMITS,

        init() {
            this.$watch('$store.vault.unlocked', (open) => (open ? this.load() : this.wipe()));
            if (this.$store.vault.unlocked) this.load();
        },

        async load() {
            this.loading = true;
            try {
                const rows = await this.$wire.items();
                const items = [];
                let unreadable = 0;
                for (const row of rows) {
                    try {
                        items.push({ id: row.id, updated_at: row.updated_at, data: cleanItem(await this.$store.vault.decrypt(KIND, row.payload)) });
                    } catch {
                        unreadable += 1;
                    }
                }
                if (this.$store.vault.unlocked) {
                    this.items = items;
                    this.unreadable = unreadable;
                }
            } finally {
                this.loading = false;
            }
        },

        wipe() {
            this.items = [];
            this.unreadable = 0;
            this.form = blank();
            this.editing = null;
            this.query = '';
            this.showPassword = false;
            this.$flux.modal('vault-item').close();
        },

        get shown() {
            const q = this.query.trim().toLowerCase();
            return this.items
                .filter(({ data }) => q === '' || [data.site, data.username, data.url].some((v) => v.toLowerCase().includes(q)))
                .sort((a, b) => a.data.site.localeCompare(b.data.site, undefined, { sensitivity: 'base' }));
        },

        initial(item) {
            return (item.data.site.trim()[0] ?? '?').toUpperCase();
        },

        openForm(item = null) {
            this.editing = item ? item.id : 'new';
            this.form = item ? { ...item.data } : blank();
            this.showPassword = false;
            this.showMaker = false;
            this.confirmDelete = false;
            this.error = '';
            this.$flux.modal('vault-item').show();
        },

        makePassword() {
            this.form.password = generatePassword(this.maker);
            this.showPassword = true;
        },

        link() {
            return safeUrl(this.form.url);
        },

        async save() {
            const item = cleanItem(this.form);
            const problem = itemProblem(item);
            if (problem) {
                this.error = texts[problem];
                return;
            }
            this.busy = true;
            this.error = '';
            try {
                const payload = await this.$store.vault.encrypt(KIND, item);
                const result = this.editing === 'new'
                    ? await this.$wire.saveNew(payload)
                    : await this.$wire.saveChanges(this.editing, payload);
                if (result?.error) {
                    this.error = result.error;
                    return;
                }
                this.items = [...this.items.filter((i) => i.id !== result.id), { id: result.id, updated_at: result.updated_at, data: item }];
                this.$flux.modal('vault-item').close();
                this.$flux.toast({ text: texts.saved, variant: 'success' });
            } catch {
                this.error = texts.failed;
            } finally {
                this.busy = false;
            }
        },

        async remove() {
            this.busy = true;
            try {
                const result = await this.$wire.remove(this.editing);
                if (result?.error) {
                    this.error = result.error;
                    return;
                }
                this.items = this.items.filter((i) => i.id !== this.editing);
                this.$flux.modal('vault-item').close();
                this.$flux.toast({ text: texts.deleted });
            } finally {
                this.busy = false;
            }
        },

        /** Copies, then clears the clipboard after 30 s if it still holds this text (best effort). */
        async copy(text, label) {
            if (! text) return;
            try {
                await navigator.clipboard.writeText(text);
            } catch {
                this.$flux.toast({ text: texts.copyFailed, variant: 'warning' });
                return;
            }
            this.copied = label;
            setTimeout(() => { if (this.copied === label) this.copied = ''; }, 2000);
            setTimeout(async () => {
                try {
                    if (await navigator.clipboard.readText() === text) await navigator.clipboard.writeText('');
                } catch {
                    // Reading isn't allowed here: clear anyway, a password shouldn't linger.
                    navigator.clipboard.writeText('').catch(() => {});
                }
            }, CLIPBOARD_CLEAR_MS);
        },
    };
}

if (typeof document !== 'undefined') {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('vaultPasswords', vaultPasswords);
    });
}
