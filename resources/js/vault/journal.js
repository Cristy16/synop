// The Journal page and the "Lock journal" conversion (D-084).
//
// Each entry comes from the server either plain (journal unlocked) or as an
// encrypted payload (locked). Locked ones are decrypted here, after the vault is
// opened, and wiped from the page when it locks again. Text is only shown with
// x-text / x-model, never as HTML.

const KIND = 'journal';

export const LIMITS = { title: 150, body: 20_000 };

/** Under Livewire's 1 MB request limit, with room to spare. */
export const MAX_BATCH_BYTES = 700_000;

/** "2026-12" → "2026-11" (delta -1) or "2027-01" (delta +1). */
export function shiftMonth(month, delta) {
    const [y, m] = month.split('-').map(Number);
    const d = new Date(Date.UTC(y, m - 1 + delta, 1));
    return `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`;
}

/** Entries grouped by day, newest day first; newest entry first within a day. */
export function groupByDay(entries) {
    const days = new Map();
    for (const entry of [...entries].sort((a, b) => b.entry_on.localeCompare(a.entry_on) || b.id - a.id)) {
        if (! days.has(entry.entry_on)) days.set(entry.entry_on, []);
        days.get(entry.entry_on).push(entry);
    }
    return [...days].map(([day, list]) => ({ day, entries: list }));
}

/** Only the known fields: title trimmed, body without trailing spaces, mood or null. */
export function cleanEntry(form) {
    return {
        title: String(form.title ?? '').trim(),
        body: String(form.body ?? '').replace(/\s+$/, ''),
        mood: form.mood || null,
    };
}

/** The first problem with an entry, as a key of `texts`, or null. */
export function entryProblem(entry, entryOn, today) {
    if (entry.body.trim() === '') return 'bodyRequired';
    if (entry.title.length > LIMITS.title || entry.body.length > LIMITS.body) return 'tooLong';
    if (! /^\d{4}-\d{2}-\d{2}$/.test(entryOn) || entryOn > today) return 'badDate';
    return null;
}

/** Splits items into groups whose JSON stays under maxBytes (one item is never split). */
export function batchBySize(items, maxBytes = MAX_BATCH_BYTES) {
    const batches = [];
    let current = [];
    let size = 2;
    for (const item of items) {
        const bytes = new TextEncoder().encode(JSON.stringify(item)).length + 1;
        if (current.length > 0 && size + bytes > maxBytes) {
            batches.push(current);
            current = [];
            size = 2;
        }
        current.push(item);
        size += bytes;
    }
    if (current.length > 0) batches.push(current);
    return batches;
}

/** One entry as the page shows it: decrypted if it was locked. Throws if locked and the vault is shut. */
async function readable(store, row) {
    if (! row.locked) return { id: row.id, entry_on: row.entry_on, locked: false, ...cleanEntry(row) };
    const data = cleanEntry(await store.decrypt(KIND, row.payload));
    return { id: row.id, entry_on: row.entry_on, locked: true, ...data };
}

export function vaultJournal(config) {
    const blank = () => ({ title: '', body: '', mood: null });

    return {
        month: config.month,
        today: config.today,
        switchLocked: config.locked,
        hasVault: config.hasVault,
        moods: config.moods,
        rows: [],
        entries: [],
        unreadable: 0,
        loading: false,
        editing: null,
        entryOn: config.today,
        form: blank(),
        confirmDelete: false,
        busy: false,
        error: '',
        limits: LIMITS,

        init() {
            this.$watch('$store.vault.unlocked', (open) => (open ? this.decryptRows() : this.wipe()));
            this.load();
        },

        /** True while something here needs the vault: the switch is on, or this month has locked entries. */
        get needsVault() {
            return this.hasVault && (this.switchLocked || this.rows.some((r) => r.locked));
        },

        get blocked() {
            return this.needsVault && ! this.$store.vault.unlocked;
        },

        get days() {
            return groupByDay(this.entries);
        },

        get monthLabel() {
            const [y, m] = this.month.split('-').map(Number);
            return new Intl.DateTimeFormat(undefined, { month: 'long', year: 'numeric' }).format(new Date(y, m - 1, 1));
        },

        get isCurrentMonth() {
            return this.month >= this.today.slice(0, 7);
        },

        dayLabel(day) {
            const [y, m, d] = day.split('-').map(Number);
            return new Intl.DateTimeFormat(undefined, { weekday: 'long', month: 'long', day: 'numeric' }).format(new Date(y, m - 1, d));
        },

        face(mood) {
            return this.moods.find((m) => m.value === mood)?.face ?? '';
        },

        async load() {
            this.loading = true;
            try {
                this.rows = await this.$wire.entries(this.month);
                await this.decryptRows();
            } finally {
                this.loading = false;
            }
        },

        async decryptRows() {
            const store = this.$store.vault;
            const shown = [];
            let unreadable = 0;
            for (const row of this.rows) {
                if (row.locked && ! store.unlocked) continue;
                try {
                    shown.push(await readable(store, row));
                } catch {
                    unreadable += 1;
                }
            }
            this.entries = shown;
            this.unreadable = unreadable;
        },

        /** On lock: forget everything that was decrypted (plain entries stay if the switch is off). */
        wipe() {
            this.entries = this.entries.filter((e) => ! e.locked && ! this.switchLocked);
            if (this.switchLocked) {
                this.form = blank();
                this.editing = null;
                this.$flux.modal('journal-entry').close();
            }
        },

        changeMonth(delta) {
            const next = shiftMonth(this.month, delta);
            if (next > this.today.slice(0, 7)) return;
            this.month = next;
            this.load();
        },

        openForm(entry = null) {
            this.editing = entry ? entry.id : 'new';
            this.entryOn = entry ? entry.entry_on : this.today;
            this.form = entry ? { title: entry.title, body: entry.body, mood: entry.mood } : blank();
            this.confirmDelete = false;
            this.error = '';
            this.$flux.modal('journal-entry').show();
        },

        pickMood(value) {
            this.form.mood = this.form.mood === value ? null : value;
        },

        async save() {
            const entry = cleanEntry(this.form);
            const problem = entryProblem(entry, this.entryOn, this.today);
            if (problem) {
                this.error = config.texts[problem];
                return;
            }
            this.busy = true;
            this.error = '';
            try {
                const input = this.switchLocked
                    ? { entry_on: this.entryOn, payload: await this.$store.vault.encrypt(KIND, entry) }
                    : { entry_on: this.entryOn, ...entry };
                const result = this.editing === 'new'
                    ? await this.$wire.saveNew(input)
                    : await this.$wire.saveChanges(this.editing, input);
                if (result?.error) {
                    this.error = result.error;
                    return;
                }
                this.$flux.modal('journal-entry').close();
                this.$flux.toast({ text: config.texts.saved, variant: 'success' });
                this.month = this.entryOn.slice(0, 7);
                await this.load();
            } catch {
                this.error = config.texts.failed;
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
                this.$flux.modal('journal-entry').close();
                this.$flux.toast({ text: config.texts.deleted });
                await this.load();
            } finally {
                this.busy = false;
            }
        },
    };
}

/**
 * Settings → Vault: brings every entry in line with the switch, batch by batch.
 * `wire` has pendingJournal(), convertJournal(entries) and setJournalLock(bool).
 * Returns when nothing is left; throws with the server's message on a problem.
 */
export async function convertJournal(wire, store, locking, onProgress = () => {}) {
    for (;;) {
        const rows = await wire.pendingJournal();
        if (rows.length === 0) return;

        const converted = [];
        for (const row of rows) {
            if (locking) {
                converted.push({ id: row.id, payload: await store.encrypt(KIND, cleanEntry(row)) });
            } else {
                converted.push({ id: row.id, ...cleanEntry(await store.decrypt(KIND, row.payload)) });
            }
        }

        for (const batch of batchBySize(converted)) {
            const result = await wire.convertJournal(batch);
            if (result?.error) throw new Error(result.error);
            onProgress(result.remaining);
        }
    }
}

/** Settings → Vault → "Lock journal": `x-data="journalLockSwitch(config)"`. */
export function journalLockSwitch(config) {
    return {
        locked: config.locked,
        remaining: config.remaining,
        password: '',
        busy: false,
        error: '',
        confirmOff: false,

        /** Turn the lock on/off, or (target = current state) finish an interrupted conversion. */
        async run(target) {
            const store = this.$store.vault;
            this.error = '';
            if (! store.unlocked) {
                if (this.password === '') {
                    this.error = config.texts.needPassword;
                    return;
                }
                try {
                    await store.unlock(config.vault, this.password);
                } catch (e) {
                    this.error = e.message.startsWith('Wait') ? e.message : config.texts.wrongPassword;
                    return;
                }
                this.password = '';
            }

            this.busy = true;
            try {
                const result = await this.$wire.setJournalLock(target);
                if (result?.error) throw new Error(result.error);
                this.locked = target;
                this.remaining = result.remaining;
                await convertJournal(this.$wire, store, target, (left) => { this.remaining = left; });
                this.remaining = 0;
                this.confirmOff = false;
                this.$flux.toast({ text: target ? config.texts.lockedDone : config.texts.unlockedDone, variant: 'success' });
            } catch (e) {
                this.error = e.message && ! e.message.startsWith('Could not') ? e.message : config.texts.failed;
            } finally {
                this.busy = false;
            }
        },
    };
}

if (typeof document !== 'undefined') {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('vaultJournal', vaultJournal);
        window.Alpine.data('journalLockSwitch', journalLockSwitch);
    });
}
