import { describe, expect, test } from 'vite-plus/test';
import { LIMITS, cleanItem, itemProblem, safeUrl } from '../../resources/js/vault/passwords.js';

describe('links', () => {
    test('web addresses open, with https added when missing', () => {
        expect(safeUrl('https://shopee.ph/login')).toBe('https://shopee.ph/login');
        expect(safeUrl('http://example.com')).toBe('http://example.com/');
        expect(safeUrl('  gmail.com ')).toBe('https://gmail.com/');
        expect(safeUrl('')).toBeNull();
    });

    test('other schemes and links with credentials never open', () => {
        expect(safeUrl('javascript:alert(1)')).toBeNull();
        expect(safeUrl('JavaScript:alert(1)')).toBeNull();
        expect(safeUrl('data:text/html,<script>alert(1)</script>')).toBeNull();
        expect(safeUrl('file:///C:/secret.txt')).toBeNull();
        expect(safeUrl('https://user:pass@example.com')).toBeNull();
        expect(safeUrl('http://')).toBeNull();
    });
});

describe('items', () => {
    test('only known fields are kept, trimmed; the password stays exact', () => {
        expect(cleanItem({ site: ' Gmail ', username: ' me ', password: ' pa ss ', url: ' gmail.com ', notes: ' n ', extra: 'x' }))
            .toEqual({ site: 'Gmail', username: 'me', password: ' pa ss ', url: 'gmail.com', notes: 'n' });
        expect(cleanItem({})).toEqual({ site: '', username: '', password: '', url: '', notes: '' });
    });

    test('a name is needed, fields have limits and links must be web addresses', () => {
        const ok = cleanItem({ site: 'Gmail', password: 'x' });

        expect(itemProblem(ok)).toBeNull();
        expect(itemProblem({ ...ok, site: '' })).toBe('siteRequired');
        expect(itemProblem({ ...ok, notes: 'n'.repeat(LIMITS.notes + 1) })).toBe('tooLong');
        expect(itemProblem({ ...ok, url: 'javascript:alert(1)' })).toBe('badUrl');
    });
});
