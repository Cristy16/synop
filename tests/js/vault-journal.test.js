import { describe, expect, test } from 'vite-plus/test';
import { createVault, decrypt, encrypt, unlockWithPassword } from '../../resources/js/vault/crypto.js';
import { LIMITS, batchBySize, cleanEntry, convertJournal, entryProblem, groupByDay, shiftMonth } from '../../resources/js/vault/journal.js';

describe('months and days', () => {
    test('months step across years', () => {
        expect(shiftMonth('2026-12', 1)).toBe('2027-01');
        expect(shiftMonth('2026-01', -1)).toBe('2025-12');
        expect(shiftMonth('2026-06', 0)).toBe('2026-06');
    });

    test('entries group by day, newest day and newest entry first', () => {
        const groups = groupByDay([
            { id: 1, entry_on: '2026-12-01' },
            { id: 3, entry_on: '2026-12-05' },
            { id: 2, entry_on: '2026-12-05' },
            { id: 4, entry_on: '2026-12-01' },
        ]);

        expect(groups.map((g) => g.day)).toEqual(['2026-12-05', '2026-12-01']);
        expect(groups[0].entries.map((e) => e.id)).toEqual([3, 2]);
        expect(groups[1].entries.map((e) => e.id)).toEqual([4, 1]);
    });
});

describe('entries', () => {
    test('only known fields; title trimmed, trailing spaces dropped, blank mood is null', () => {
        expect(cleanEntry({ title: '  Hi ', body: 'Dear diary  \n', mood: '', extra: 1 })).toEqual({ title: 'Hi', body: 'Dear diary', mood: null });
        expect(cleanEntry({ body: '  indented first line' }).body).toBe('  indented first line');
    });

    test('text is needed, sizes are limited, and the day is today or earlier', () => {
        const ok = cleanEntry({ body: 'x' });

        expect(entryProblem(ok, '2026-12-06', '2026-12-06')).toBeNull();
        expect(entryProblem(cleanEntry({ body: '   ' }), '2026-12-06', '2026-12-06')).toBe('bodyRequired');
        expect(entryProblem({ ...ok, title: 't'.repeat(LIMITS.title + 1) }, '2026-12-06', '2026-12-06')).toBe('tooLong');
        expect(entryProblem(ok, '2026-12-07', '2026-12-06')).toBe('badDate');
        expect(entryProblem(ok, '', '2026-12-06')).toBe('badDate');
    });

    test('batches stay under the size limit and never split an item', () => {
        const items = Array.from({ length: 10 }, (_, i) => ({ id: i, payload: 'x'.repeat(300) }));
        const batches = batchBySize(items, 1000);

        expect(batches.flat()).toEqual(items);
        for (const batch of batches) expect(JSON.stringify(batch).length).toBeLessThanOrEqual(1000);
        expect(batchBySize([{ big: 'x'.repeat(5000) }], 1000)).toHaveLength(1);
    });
});

describe('Lock journal: converting entries', () => {
    // A stand-in for the server: entries with an is_locked flag, batches of 2.
    function fakeServer(rows) {
        const db = new Map(rows.map((r) => [r.id, { ...r }]));
        let switchLocked = false;
        const wire = {
            setLocked(value) { switchLocked = value; },
            async pendingJournal() {
                return [...db.values()].filter((r) => r.locked !== switchLocked).slice(0, 2)
                    .map((r) => ({ id: r.id, entry_on: r.entry_on, locked: r.locked, payload: r.payload ?? null, title: r.title ?? null, body: r.body ?? null, mood: r.mood ?? null }));
            },
            async convertJournal(batch) {
                for (const item of batch) {
                    const row = db.get(item.id);
                    Object.assign(row, switchLocked
                        ? { locked: true, payload: item.payload, title: null, body: null, mood: null }
                        : { locked: false, payload: null, title: item.title, body: item.body, mood: item.mood });
                }
                return { remaining: [...db.values()].filter((r) => r.locked !== switchLocked).length };
            },
        };
        return { db, wire };
    }

    test('locking encrypts every entry, unlocking brings the same text back', async () => {
        const { payload } = await createVault('correct horse battery', 1_000);
        const key = await unlockWithPassword(payload, 'correct horse battery');
        const store = { encrypt: (kind, v) => encrypt(key, kind, v), decrypt: (kind, t) => decrypt(key, kind, t) };
        const original = [
            { id: 1, entry_on: '2026-12-01', locked: false, title: 'Monday', body: 'Exam went well', mood: 'great' },
            { id: 2, entry_on: '2026-12-02', locked: false, title: null, body: 'Tired', mood: null },
            { id: 3, entry_on: '2026-12-03', locked: false, title: 'Secret', body: 'Dear diary 🌙', mood: 'low' },
        ];
        const { db, wire } = fakeServer(original);
        const progress = [];

        wire.setLocked(true);
        await convertJournal(wire, store, true, (left) => progress.push(left));

        expect([...db.values()].every((r) => r.locked && r.body === null && r.payload.startsWith('v1.'))).toBe(true);
        expect(JSON.stringify([...db.values()])).not.toContain('Dear diary');
        expect(progress.at(-1)).toBe(0);
        expect(await decrypt(key, 'journal', db.get(3).payload)).toEqual({ title: 'Secret', body: 'Dear diary 🌙', mood: 'low' });

        wire.setLocked(false);
        await convertJournal(wire, store, false);

        expect([...db.values()].map(({ id, locked, title, body, mood }) => ({ id, locked, title: title || null, body, mood })))
            .toEqual(original.map(({ id, title, body, mood }) => ({ id, locked: false, title, body, mood })));
    });

    test('a server refusal stops the run with its message', async () => {
        const { payload } = await createVault('correct horse battery', 1_000);
        const key = await unlockWithPassword(payload, 'correct horse battery');
        const store = { encrypt: (kind, v) => encrypt(key, kind, v), decrypt: (kind, t) => decrypt(key, kind, t) };
        const wire = {
            pendingJournal: async () => [{ id: 1, entry_on: '2026-12-01', locked: false, title: null, body: 'x', mood: null }],
            convertJournal: async () => ({ error: 'Your journal changed while this was running. Try again.' }),
        };

        await expect(convertJournal(wire, store, true)).rejects.toThrow('changed while');
    });
});
