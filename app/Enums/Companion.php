<?php

namespace App\Enums;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * The companion character a user picks (users.companion). It sets the app's
 * colours: ink (headers, text), paper (light background) and accent (fills).
 *
 * These hex values are the single source of truth for each palette. The
 * layout writes them as CSS variables, and app.css works out the rest.
 */
enum Companion: string
{
    case Cat = 'cat';
    case Dog = 'dog';
    case Bunny = 'bunny';
    case Frog = 'frog';
    case Spirit = 'spirit';
    case Ghost = 'ghost';

    /**
     * The logged-in user's companion, or the cat for guests.
     */
    public static function current(): self
    {
        $user = Auth::user();

        return $user instanceof User ? $user->companion : self::Cat;
    }

    public function label(): string
    {
        return match ($this) {
            self::Cat => 'Black cat',
            self::Dog => 'Floppy-ear dog',
            self::Bunny => 'Bunny',
            self::Frog => 'Frog',
            self::Spirit => 'Forest spirit',
            self::Ghost => 'Little ghost',
        };
    }

    public function blurb(): string
    {
        return match ($this) {
            self::Cat => 'Curious and a little dramatic.',
            self::Dog => 'Loyal and always happy to see you.',
            self::Bunny => 'Soft, quick and a little shy.',
            self::Frog => 'Calm, and loves a rainy day.',
            self::Spirit => 'A tiny seedling sprite that grows with you.',
            self::Ghost => 'Floats around and keeps you company at night.',
        };
    }

    /**
     * Suggested name, used when the user doesn't give one.
     */
    public function defaultName(): string
    {
        return match ($this) {
            self::Cat => 'Mochi',
            self::Dog => 'Biscuit',
            self::Bunny => 'Puff',
            self::Frog => 'Pickle',
            self::Spirit => 'Moss',
            self::Ghost => 'Boo',
        };
    }

    /**
     * @return array{ink: string, paper: string, accent: string}
     */
    public function palette(): array
    {
        return match ($this) {
            self::Cat => ['ink' => '#1B1A33', 'paper' => '#FFFFFF', 'accent' => '#F9B98A'],
            self::Dog => ['ink' => '#3A2A22', 'paper' => '#FFF8EE', 'accent' => '#F2B84B'],
            self::Bunny => ['ink' => '#3B2340', 'paper' => '#FFF4F7', 'accent' => '#F4A6C0'],
            self::Frog => ['ink' => '#1F3A2B', 'paper' => '#F7FBEF', 'accent' => '#B6E07A'],
            self::Spirit => ['ink' => '#2E3436', 'paper' => '#F5F7F2', 'accent' => '#8FC79A'],
            self::Ghost => ['ink' => '#172447', 'paper' => '#FFFFFF', 'accent' => '#9CC7F4'],
        };
    }

    /**
     * Browser/status-bar colour for the installed app (the ink).
     */
    public function themeColor(): string
    {
        return $this->palette()['ink'];
    }

    /**
     * Inline CSS variables for an element with data-companion.
     */
    public function cssVariables(): string
    {
        $p = $this->palette();

        return "--c-ink: {$p['ink']}; --c-paper: {$p['paper']}; --c-accent: {$p['accent']};";
    }
}
