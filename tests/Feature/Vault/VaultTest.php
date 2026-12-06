<?php

use App\Actions\Vault\ResetVault;
use App\Actions\Vault\RewrapVaultKey;
use App\Actions\Vault\SetUpVault;
use App\Actions\Vault\UpdateVaultSettings;
use App\Enums\VaultKdf;
use App\Models\User;
use App\Models\Vault;
use Database\Factories\VaultFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

// The vault core (Phase 16 part B, D-081). The crypto itself is tested in tests/js.

function vaultPayload(array $overrides = []): array
{
    return [
        'version' => 'v1',
        'kdf' => 'pbkdf2-sha256',
        'kdf_iterations' => 600_000,
        'salt' => VaultFactory::salt(),
        'wrapped_key' => VaultFactory::wrappedKey(),
        'recovery_salt' => VaultFactory::salt(),
        'recovery_wrapped_key' => VaultFactory::wrappedKey(),
        ...$overrides,
    ];
}

function rewrapPayload(array $overrides = []): array
{
    return [
        'kdf_iterations' => 600_000,
        'salt' => VaultFactory::salt(),
        'wrapped_key' => VaultFactory::wrappedKey(),
        ...$overrides,
    ];
}

test('setting up stores the locked key and settings', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $payload = vaultPayload();

    $vault = app(SetUpVault::class)->handle($user, $payload);

    expect($vault->user_id)->toBe($user->id)
        ->and($vault->kdf)->toBe(VaultKdf::Pbkdf2Sha256)
        ->and($vault->wrapped_key)->toBe($payload['wrapped_key'])
        ->and($vault->recovery_wrapped_key)->toBe($payload['recovery_wrapped_key'])
        ->and($vault->auto_lock_minutes)->toBe(5)
        ->and($vault->journal_locked)->toBeFalse()
        ->and($vault->forBrowser())->toHaveKeys(['salt', 'wrapped_key', 'recovery_salt', 'recovery_wrapped_key', 'kdf_iterations', 'auto_lock_minutes']);
});

test('a user has only one vault', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    app(SetUpVault::class)->handle($user, vaultPayload());

    expect(fn () => app(SetUpVault::class)->handle($user, vaultPayload()))->toThrow(ValidationException::class)
        ->and(Vault::query()->count())->toBe(1);
});

test('setup refuses values that are not the stored shapes', function (array $overrides) {
    $user = User::factory()->create();
    $this->actingAs($user);

    expect(fn () => app(SetUpVault::class)->handle($user, vaultPayload($overrides)))->toThrow(ValidationException::class)
        ->and(Vault::query()->count())->toBe(0);
})->with([
    'too few rounds' => [['kdf_iterations' => 100_000]],
    'absurd rounds' => [['kdf_iterations' => 50_000_000]],
    'unknown kdf' => [['kdf' => 'md5']],
    'unknown version' => [['version' => 'v2']],
    'short salt' => [['salt' => base64_encode(random_bytes(8))]],
    'salt not base64' => [['salt' => 'not base64 at all!!']],
    'same salt twice' => [['salt' => 'AAAAAAAAAAAAAAAAAAAAAA==', 'recovery_salt' => 'AAAAAAAAAAAAAAAAAAAAAA==']],
    'plain text key' => [['wrapped_key' => 'my password']],
    'wrong key length' => [['wrapped_key' => VaultFactory::ciphertext(32)]],
    'wrong iv length' => [['wrapped_key' => 'v1.'.base64_encode(random_bytes(16)).'.'.base64_encode(random_bytes(48))]],
    'missing recovery key' => [['recovery_wrapped_key' => null]],
]);

test('the master password can be changed; the recovery key stays', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $vault = Vault::factory()->create();
    $recovery = $vault->recovery_wrapped_key;
    $payload = rewrapPayload();

    app(RewrapVaultKey::class)->handle($user, $payload);

    expect($vault->fresh())
        ->wrapped_key->toBe($payload['wrapped_key'])
        ->salt->toBe($payload['salt'])
        ->recovery_wrapped_key->toBe($recovery);
});

test('changing the password needs a vault and valid data', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    expect(fn () => app(RewrapVaultKey::class)->handle($user, rewrapPayload()))->toThrow(ValidationException::class);

    $vault = Vault::factory()->create();
    $before = $vault->wrapped_key;

    expect(fn () => app(RewrapVaultKey::class)->handle($user, rewrapPayload(['wrapped_key' => 'junk'])))->toThrow(ValidationException::class)
        ->and($vault->fresh()->wrapped_key)->toBe($before);
});

test('password changes are limited per minute', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    Vault::factory()->create();

    foreach (range(1, RewrapVaultKey::PER_MINUTE) as $i) {
        app(RewrapVaultKey::class)->handle($user, rewrapPayload());
    }

    expect(fn () => app(RewrapVaultKey::class)->handle($user, rewrapPayload()))->toThrow(ValidationException::class);

    RateLimiter::clear('vault-rewrap:'.$user->id);
});

test('auto-lock accepts 1, 5 or 15 minutes only', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $vault = Vault::factory()->create();

    app(UpdateVaultSettings::class)->handle($user, ['auto_lock_minutes' => 15]);
    expect($vault->fresh()->auto_lock_minutes)->toBe(15);

    expect(fn () => app(UpdateVaultSettings::class)->handle($user, ['auto_lock_minutes' => 60]))->toThrow(ValidationException::class)
        ->and($vault->fresh()->auto_lock_minutes)->toBe(15);
});

test('reset needs the login password and deletes the vault', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    Vault::factory()->create();

    expect(fn () => app(ResetVault::class)->handle($user, 'wrong'))->toThrow(ValidationException::class)
        ->and(Vault::query()->count())->toBe(1);

    app(ResetVault::class)->handle($user, 'password');

    expect(Vault::query()->count())->toBe(0);
});

test('the vault is invisible to another user', function () {
    assertInvisibleToOtherUser(fn (User $owner) => Vault::factory()->create());
});

test('another user can never reach or change someone else\'s vault', function () {
    [$owner, $intruder] = User::factory()->count(2)->create();
    $this->actingAs($owner);
    $vault = Vault::factory()->create();
    $snapshot = $vault->fresh()->getAttributes();

    $this->actingAs($intruder);

    expect(Vault::of($intruder))->toBeNull()
        ->and(Vault::of($owner))->toBeNull();

    foreach ([
        fn () => app(RewrapVaultKey::class)->handle($intruder, rewrapPayload()),
        fn () => app(UpdateVaultSettings::class)->handle($intruder, ['auto_lock_minutes' => 1]),
    ] as $call) {
        expect($call)->toThrow(ValidationException::class);
    }
    app(ResetVault::class)->handle($intruder, 'password');

    // The intruder's own setup creates their own vault, never touching the owner's.
    app(SetUpVault::class)->handle($intruder, vaultPayload());

    expect(DB::table('vaults')->where('id', $vault->id)->first())->toEqual((object) $snapshot)
        ->and(DB::table('vaults')->count())->toBe(2);
});

test('the policy answers 404 for someone else\'s vault', function () {
    [$owner, $intruder] = User::factory()->count(2)->create();
    $this->actingAs($owner);
    $vault = Vault::factory()->create();

    foreach (['view', 'update', 'delete'] as $ability) {
        expect(fn () => Gate::forUser($intruder)->authorize($ability, $vault))
            ->toThrow(fn (AuthorizationException $e) => expect($e->status())->toBe(404));
    }
});

describe('Settings → Vault page', function () {
    test('guests are sent to log in', function () {
        $this->get(route('vault-settings.edit'))->assertRedirect(route('login'));
    });

    test('without a vault it shows the setup', function () {
        $this->actingAs(User::factory()->create());

        $this->get(route('vault-settings.edit'))
            ->assertOk()
            ->assertSee('data-test="vault-setup"', false)
            ->assertDontSee('data-test="vault-change-password"', false);
    });

    test('with a vault it shows auto-lock, change password and reset', function () {
        $this->actingAs(User::factory()->create());
        Vault::factory()->create();

        $this->get(route('vault-settings.edit'))
            ->assertOk()
            ->assertSee('data-test="vault-auto-lock"', false)
            ->assertSee('data-test="vault-change-password"', false)
            ->assertSee('data-test="vault-reset"', false)
            ->assertDontSee('data-test="vault-setup"', false);
    });

    test('setting up from the page stores the vault', function () {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test('pages::settings.vault')
            ->call('setUp', vaultPayload())
            ->assertHasNoErrors()
            ->assertSet('vault.kdf_iterations', 600_000);

        expect(Vault::of($user))->not->toBeNull();
    });

    test('auto-lock and reset work from the page', function () {
        $user = User::factory()->create();
        $this->actingAs($user);
        Vault::factory()->create();

        Livewire::test('pages::settings.vault')
            ->set('auto_lock_minutes', 1)
            ->assertHasNoErrors()
            ->assertDispatched('vault-auto-lock', minutes: 1)
            ->set('reset_password', 'wrong')
            ->call('resetVault')
            ->assertHasErrors('reset_password')
            ->assertSet('reset_password', '')
            ->set('reset_password', 'password')
            ->call('resetVault')
            ->assertDispatched('vault-reset')
            ->assertSet('vault', null);

        expect(Vault::of($user))->toBeNull();
    });

    test('the stored vault data cannot be changed from the browser', function () {
        $this->actingAs(User::factory()->create());
        Vault::factory()->create();

        Livewire::test('pages::settings.vault')->set('vault', ['salt' => 'x']);
    })->throws(CannotUpdateLockedPropertyException::class);
});
