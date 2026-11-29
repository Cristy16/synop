<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\Companion;
use App\Enums\Currency;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use NotificationChannels\WebPush\HasPushSubscriptions;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string $timezone
 * @property Currency $currency
 * @property Money $safety_buffer_cents
 * @property int $payments_due_days
 * @property list<int>|null $paydays
 * @property string|null $morning_summary_time
 * @property CarbonImmutable|null $morning_summary_sent_on
 * @property bool $care_reminders dose and routine pushes (D-075)
 * @property bool $care_alerts the daily low-stock / expiring push (D-075)
 * @property Companion $companion
 * @property string|null $companion_name
 * @property CarbonImmutable|null $onboarded_at
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Defaults for a new User object, matching the column defaults in the database.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'timezone' => 'Asia/Manila',
        'currency' => 'PHP',
        'safety_buffer_cents' => 0,
        'payments_due_days' => 7,
        'companion' => 'cat',
        'care_reminders' => true,
        'care_alerts' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'currency' => Currency::class,
            'safety_buffer_cents' => MoneyCast::class,
            'payments_due_days' => 'integer',
            'paydays' => 'array',
            'morning_summary_sent_on' => 'immutable_date',
            'care_reminders' => 'boolean',
            'care_alerts' => 'boolean',
            'onboarded_at' => 'datetime',
        ];
    }

    /**
     * The companion (VARCHAR + backed enum, rule 14). An unknown stored value
     * (a removed companion, a manual edit) reads as the cat instead of crashing
     * every page, so the user can still open Settings and pick again.
     *
     * @return Attribute<Companion, Companion|string>
     */
    protected function companion(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => Companion::tryFrom((string) $value) ?? Companion::Cat,
            set: fn (Companion|string $value) => $value instanceof Companion ? $value->value : Companion::from($value)->value,
        );
    }

    /**
     * The companion's name: the one the user gave, or the companion's suggested name.
     */
    public function companionName(): string
    {
        return $this->companion_name ?? $this->companion->defaultName();
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
