<?php

use App\Actions\Journal\ConvertJournalEntries;
use App\Actions\Journal\CreateJournalEntry;
use App\Actions\Journal\DeleteJournalEntry;
use App\Actions\Journal\SetJournalLock;
use App\Actions\Journal\UpdateJournalEntry;
use App\Actions\Vault\ResetVault;
use App\Enums\Mood;
use App\Models\JournalEntry;
use App\Models\User;
use App\Models\Vault;
use Database\Factories\VaultFactory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

// The journal (Phase 16 part D, D-084).

function journalUser(bool $vault = true, bool $locked = false): User
{
    $user = User::factory()->create();
    test()->actingAs($user);

    if ($vault) {
        $v = Vault::factory()->create();
        $v->journal_locked = $locked;
        $v->save();
    }

    return $user;
}

function journalToday(User $user): string
{
    return now($user->timezone)->toDateString();
}

describe('unlocked journal', function () {
    test('an entry works without a vault and is scrambled at rest', function () {
        $user = journalUser(vault: false);

        $entry = app(CreateJournalEntry::class)->handle($user, [
            'entry_on' => journalToday($user), 'title' => '  Exam day ', 'body' => "Dear diary, it went well.  \n", 'mood' => 'great',
        ]);

        expect($entry->fresh())
            ->title->toBe('Exam day')
            ->body->toBe('Dear diary, it went well.')
            ->mood->toBe(Mood::Great)
            ->is_locked->toBeFalse();

        $raw = DB::table('journal_entries')->first();
        expect($raw->title)->not->toContain('Exam')
            ->and($raw->body)->not->toContain('diary')
            ->and($raw->payload)->toBeNull();
    });

    test('several entries a day; title and mood are optional', function () {
        $user = journalUser();

        foreach (['Morning', 'Evening'] as $body) {
            app(CreateJournalEntry::class)->handle($user, ['entry_on' => journalToday($user), 'body' => $body]);
        }

        expect(JournalEntry::query()->count())->toBe(2)
            ->and(JournalEntry::query()->first())->title->toBeNull()->mood->toBeNull();
    });

    test('bad input is refused', function (array $input) {
        $user = journalUser();

        expect(fn () => app(CreateJournalEntry::class)->handle($user, ['entry_on' => journalToday($user), 'body' => 'x', ...$input]))
            ->toThrow(ValidationException::class);
    })->with([
        'no text' => [['body' => '']],
        'future day' => [['entry_on' => now('Asia/Manila')->addDays(2)->toDateString()]],
        'odd date' => [['entry_on' => '06/12/2026']],
        'unknown mood' => [['mood' => 'ecstatic']],
        'long title' => [['title' => str_repeat('t', JournalEntry::MAX_TITLE + 1)]],
        'long entry' => [['body' => str_repeat('b', JournalEntry::MAX_BODY + 1)]],
        'a payload while unlocked' => [['payload' => VaultFactory::ciphertext()]],
    ]);

    test('an entry can be changed and deleted', function () {
        $user = journalUser();
        $entry = JournalEntry::factory()->create();

        app(UpdateJournalEntry::class)->handle($user, $entry->id, ['entry_on' => journalToday($user), 'body' => 'Changed', 'mood' => '']);
        expect($entry->fresh())->body->toBe('Changed')->mood->toBeNull();

        app(DeleteJournalEntry::class)->handle($user, $entry->id);
        expect(JournalEntry::query()->count())->toBe(0);
    });
});

describe('locked journal', function () {
    test('entries must come encrypted, and plain text is refused', function () {
        $user = journalUser(locked: true);
        $payload = VaultFactory::ciphertext(300);

        $entry = app(CreateJournalEntry::class)->handle($user, ['entry_on' => journalToday($user), 'payload' => $payload]);
        expect($entry->fresh())->is_locked->toBeTrue()->payload->toBe($payload)->body->toBeNull();

        expect(fn () => app(CreateJournalEntry::class)->handle($user, ['entry_on' => journalToday($user), 'body' => 'plain text']))
            ->toThrow(ValidationException::class)
            ->and(fn () => app(CreateJournalEntry::class)->handle($user, ['entry_on' => journalToday($user), 'payload' => 'not encrypted']))
            ->toThrow(ValidationException::class)
            ->and(DB::table('journal_entries')->where('body', 'like', '%plain%')->exists())->toBeFalse();
    });

    test('a locked entry gives the browser only its date and payload', function () {
        $user = journalUser(locked: true);
        $entry = JournalEntry::factory()->locked()->create();

        expect($entry->forBrowser())->toMatchArray(['locked' => true, 'payload' => $entry->payload, 'title' => null, 'body' => null, 'mood' => null]);
    });
});

describe('switching the lock', function () {
    test('turning it on, converting in batches, and back off', function () {
        $user = journalUser();
        $entries = JournalEntry::factory()->count(3)->create();

        expect(app(SetJournalLock::class)->handle($user, true))->toBe(3);

        $left = app(ConvertJournalEntries::class)->handle($user, [
            ['id' => $entries[0]->id, 'payload' => VaultFactory::ciphertext()],
            ['id' => $entries[1]->id, 'payload' => VaultFactory::ciphertext()],
        ]);
        expect($left)->toBe(1);

        app(ConvertJournalEntries::class)->handle($user, [['id' => $entries[2]->id, 'payload' => VaultFactory::ciphertext()]]);

        expect(JournalEntry::query()->where('is_locked', true)->count())->toBe(3)
            ->and(DB::table('journal_entries')->whereNotNull('body')->count())->toBe(0);

        expect(app(SetJournalLock::class)->handle($user, false))->toBe(3);

        $left = app(ConvertJournalEntries::class)->handle($user, $entries->map(fn ($e) => [
            'id' => $e->id, 'title' => 'Back', 'body' => 'Readable again', 'mood' => 'okay',
        ])->all());

        expect($left)->toBe(0)
            ->and(JournalEntry::query()->get())->each->toMatchArray(['is_locked' => false, 'payload' => null, 'body' => 'Readable again']);
    });

    test('locking needs a vault', function () {
        $user = journalUser(vault: false);

        expect(fn () => app(SetJournalLock::class)->handle($user, true))->toThrow(ValidationException::class);
    });

    test('a batch is all or nothing: one wrong id changes nothing', function () {
        $user = journalUser();
        $mine = JournalEntry::factory()->create();
        app(SetJournalLock::class)->handle($user, true);
        $alreadyLocked = JournalEntry::factory()->locked()->create();

        expect(fn () => app(ConvertJournalEntries::class)->handle($user, [
            ['id' => $mine->id, 'payload' => VaultFactory::ciphertext()],
            ['id' => $alreadyLocked->id, 'payload' => VaultFactory::ciphertext()],
        ]))->toThrow(ValidationException::class);

        expect($mine->fresh()->is_locked)->toBeFalse();
    });

    test('converting refuses the wrong kind of data for the switch', function () {
        $user = journalUser();
        $entry = JournalEntry::factory()->create();
        app(SetJournalLock::class)->handle($user, true);

        expect(fn () => app(ConvertJournalEntries::class)->handle($user, [['id' => $entry->id, 'body' => 'plain']]))
            ->toThrow(ValidationException::class);
    });

    test('deleting the vault deletes locked entries and keeps unlocked ones', function () {
        $user = journalUser();
        $plain = JournalEntry::factory()->create();
        JournalEntry::factory()->locked()->count(2)->create();

        app(ResetVault::class)->handle($user, 'password');

        expect(JournalEntry::query()->pluck('id')->all())->toBe([$plain->id]);
    });
});

describe('isolation', function () {
    test('a journal entry is invisible to another user', function () {
        assertInvisibleToOtherUser(fn (User $owner) => JournalEntry::factory()->create());
    });

    test('another user gets a 404 when changing, deleting or converting someone else\'s entry', function (Closure $call) {
        journalUser();
        $entry = JournalEntry::factory()->create();
        $before = DB::table('journal_entries')->where('id', $entry->id)->first();

        $intruder = journalUser(locked: true);

        try {
            $call($intruder, $entry->id);
            $this->fail('expected a refusal');
        } catch (ModelNotFoundException|ValidationException) {
            // 404 for update/delete; "changed" for a batch that names someone else's id.
        }

        expect(DB::table('journal_entries')->where('id', $entry->id)->first())->toEqual($before);
    })->with([
        'update' => [fn (User $u, int $id) => app(UpdateJournalEntry::class)->handle($u, $id, ['entry_on' => journalToday($u), 'payload' => VaultFactory::ciphertext()])],
        'delete' => [fn (User $u, int $id) => app(DeleteJournalEntry::class)->handle($u, $id)],
        'convert' => [fn (User $u, int $id) => app(ConvertJournalEntries::class)->handle($u, [['id' => $id, 'payload' => VaultFactory::ciphertext()]])],
    ]);
});

describe('Journal page', function () {
    test('guests are sent to log in', function () {
        $this->get(route('journal.index'))->assertRedirect(route('login'));
    });

    test('unlocked: opens without a vault and without the lock screen', function () {
        journalUser(vault: false);

        $this->get(route('journal.index'))
            ->assertOk()
            ->assertSee('data-test="journal-open"', false)
            ->assertDontSee('data-test="vault-lock"', false);
    });

    test('locked: shows the lock screen and never puts entries in the page', function () {
        journalUser(locked: true);
        $entry = JournalEntry::factory()->locked()->create();

        $this->get(route('journal.index'))
            ->assertOk()
            ->assertSee('data-test="vault-lock"', false)
            ->assertSee('data-test="journal-locked-icon"', false)
            ->assertDontSee($entry->payload);
    });

    test('entries come one month at a time, only the user\'s own', function () {
        $user = journalUser();
        JournalEntry::factory()->create(['entry_on' => '2026-11-30']);
        $december = JournalEntry::factory()->create(['entry_on' => '2026-12-01']);

        $other = journalUser();
        JournalEntry::factory()->create(['entry_on' => '2026-12-02']);

        $this->actingAs($user);
        $page = Livewire::test('pages::journal.index')->instance();

        expect(collect($page->entries('2026-12'))->pluck('id')->all())->toBe([$december->id])
            ->and($page->entries('2026-13'))->toBe([])
            ->and($page->entries('nonsense'))->toBe([]);
    });

    test('saving from the page returns problems as a message', function () {
        $user = journalUser();
        $page = Livewire::test('pages::journal.index')->instance();

        expect($page->saveNew(['entry_on' => journalToday($user), 'body' => ''], app(CreateJournalEntry::class)))->toHaveKey('error')
            ->and($page->saveNew(['entry_on' => journalToday($user), 'body' => 'Hi'], app(CreateJournalEntry::class)))->toHaveKey('id');
    });

    test('Settings → Vault converts journal batches', function () {
        $user = journalUser();
        $entry = JournalEntry::factory()->create();
        $page = Livewire::test('pages::settings.vault')->instance();

        expect($page->setJournalLock(true, app(SetJournalLock::class)))->toBe(['remaining' => 1])
            ->and($page->pendingJournal())->toHaveCount(1)
            ->and($page->convertJournal([['id' => $entry->id, 'payload' => VaultFactory::ciphertext()]], app(ConvertJournalEntries::class)))->toBe(['remaining' => 0])
            ->and($page->pendingJournal())->toBe([])
            ->and($page->convertJournal([['id' => 999_999, 'payload' => VaultFactory::ciphertext()]], app(ConvertJournalEntries::class)))->toHaveKey('error');
    });

    test('the sidebar and the More sheet link to the Journal', function () {
        $this->actingAs(User::factory()->create());

        $this->get(route('today'))
            ->assertSee(route('journal.index'))
            ->assertSee('data-test="more-journal"', false);
    });
});
