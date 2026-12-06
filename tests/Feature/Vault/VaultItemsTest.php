<?php

use App\Actions\Vault\CreateVaultItem;
use App\Actions\Vault\DeleteVaultItem;
use App\Actions\Vault\ResetVault;
use App\Actions\Vault\UpdateVaultItem;
use App\Actions\Vault\VaultWriteLimit;
use App\Models\User;
use App\Models\Vault;
use App\Models\VaultItem;
use Database\Factories\VaultFactory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

// Saved passwords (Phase 16 part C, D-082). The server only moves encrypted payloads.

function userWithVault(): User
{
    $user = User::factory()->create();
    test()->actingAs($user);
    Vault::factory()->create();

    return $user;
}

test('a saved password is stored exactly as the browser encrypted it', function () {
    $user = userWithVault();
    $payload = VaultFactory::ciphertext(200);

    $item = app(CreateVaultItem::class)->handle($user, $payload);

    expect($item->user_id)->toBe($user->id)
        ->and(DB::table('vault_items')->value('payload'))->toBe($payload);
});

test('saving needs a vault first', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    expect(fn () => app(CreateVaultItem::class)->handle($user, VaultFactory::ciphertext()))->toThrow(ValidationException::class)
        ->and(VaultItem::query()->count())->toBe(0);
});

test('plain text, junk and oversized payloads are refused', function (string $payload) {
    $user = userWithVault();

    expect(fn () => app(CreateVaultItem::class)->handle($user, $payload))->toThrow(ValidationException::class)
        ->and(VaultItem::query()->count())->toBe(0);
})->with([
    'plain text' => ['{"site":"Gmail","password":"hunter2"}'],
    'empty' => [''],
    'no tag' => ['v1.'.base64_encode(random_bytes(12)).'.'.base64_encode(random_bytes(8))],
    'too big' => [VaultFactory::ciphertext(16_000)],
]);

test('an item can be changed and deleted', function () {
    $user = userWithVault();
    $item = VaultItem::factory()->create();
    $new = VaultFactory::ciphertext(150);

    app(UpdateVaultItem::class)->handle($user, $item->id, $new);
    expect($item->fresh()->payload)->toBe($new);

    app(DeleteVaultItem::class)->handle($user, $item->id);
    expect(VaultItem::query()->count())->toBe(0);
});

test('writes are limited per minute', function () {
    $user = userWithVault();

    foreach (range(1, VaultWriteLimit::PER_MINUTE) as $i) {
        app(CreateVaultItem::class)->handle($user, VaultFactory::ciphertext());
    }

    expect(fn () => app(CreateVaultItem::class)->handle($user, VaultFactory::ciphertext()))->toThrow(ValidationException::class)
        ->and(VaultItem::query()->count())->toBe(VaultWriteLimit::PER_MINUTE);

    RateLimiter::clear('vault-write:'.$user->id);
});

test('a user can keep a limited number of items', function () {
    $user = userWithVault();
    VaultItem::factory()->count(VaultItem::MAX_PER_USER)->create();

    expect(fn () => app(CreateVaultItem::class)->handle($user, VaultFactory::ciphertext()))->toThrow(ValidationException::class);
});

test('deleting the vault deletes its saved passwords, and only the owner\'s', function () {
    $owner = userWithVault();
    VaultItem::factory()->count(3)->create();

    $other = userWithVault();
    VaultItem::factory()->create();

    $this->actingAs($owner);
    app(ResetVault::class)->handle($owner, 'password');

    expect(DB::table('vault_items')->where('user_id', $owner->id)->count())->toBe(0)
        ->and(DB::table('vault_items')->where('user_id', $other->id)->count())->toBe(1)
        ->and(DB::table('vaults')->where('user_id', $other->id)->exists())->toBeTrue();
});

test('a saved password is invisible to another user', function () {
    assertInvisibleToOtherUser(fn (User $owner) => VaultItem::factory()->create());
});

test('another user gets a 404 when changing or deleting someone else\'s item', function (Closure $call) {
    userWithVault();
    $item = VaultItem::factory()->create();
    $before = $item->payload;

    $intruder = userWithVault();

    expect(fn () => $call($intruder, $item->id))->toThrow(ModelNotFoundException::class)
        ->and(DB::table('vault_items')->where('id', $item->id)->value('payload'))->toBe($before);
})->with([
    'update' => [fn (User $user, int $id) => app(UpdateVaultItem::class)->handle($user, $id, VaultFactory::ciphertext())],
    'delete' => [fn (User $user, int $id) => app(DeleteVaultItem::class)->handle($user, $id)],
]);

describe('Passwords page', function () {
    test('guests are sent to log in', function () {
        $this->get(route('vault.index'))->assertRedirect(route('login'));
    });

    test('without a vault it points to Settings → Vault', function () {
        $this->actingAs(User::factory()->create());

        $this->get(route('vault.index'))
            ->assertOk()
            ->assertSee('data-test="vault-not-set-up"', false)
            ->assertSee(route('vault-settings.edit'))
            ->assertDontSee('data-test="vault-lock"', false);
    });

    test('with a vault it opens locked and never puts items in the page', function () {
        userWithVault();
        $item = VaultItem::factory()->create();

        $this->get(route('vault.index'))
            ->assertOk()
            ->assertSee('data-test="vault-lock"', false)
            ->assertDontSee($item->payload);
    });

    test('the page lists, adds, changes and deletes encrypted items only', function () {
        userWithVault();
        $mine = VaultItem::factory()->create();

        $component = Livewire::test('pages::vault.index');
        $list = $component->instance()->items();

        expect($list)->toBe([$mine->forBrowser()]);

        $payload = VaultFactory::ciphertext(80);
        $added = $component->instance()->saveNew($payload, app(CreateVaultItem::class));
        expect($added['payload'])->toBe($payload);

        $changed = $component->instance()->saveChanges($mine->id, $payload, app(UpdateVaultItem::class));
        expect($changed['id'])->toBe($mine->id);

        $component->instance()->remove($mine->id, app(DeleteVaultItem::class));
        expect(VaultItem::query()->pluck('id')->all())->toBe([$added['id']]);
    });

    test('a bad payload comes back as a message, not a crash', function () {
        userWithVault();

        $result = Livewire::test('pages::vault.index')->instance()->saveNew('not encrypted', app(CreateVaultItem::class));

        expect($result)->toHaveKey('error')
            ->and(VaultItem::query()->count())->toBe(0);
    });

    test('another user\'s items never show in the list', function () {
        userWithVault();
        VaultItem::factory()->create();

        userWithVault();

        expect(Livewire::test('pages::vault.index')->instance()->items())->toBe([]);
    });

    test('"Passwords" translates as a word, not as the password-reset language file', function () {
        // On Windows __('Passwords') would otherwise load lang/en/passwords.php (an array).
        expect(__('Passwords'))->toBe('Passwords');
    });

    test('the sidebar and the More sheet link to Passwords', function () {
        $this->actingAs(User::factory()->create());

        $this->get(route('today'))
            ->assertSee(route('vault.index'))
            ->assertSee('data-test="more-vault"', false);
    });
});
