<?php

namespace Database\Factories;

use App\Enums\Mood;
use App\Models\JournalEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JournalEntry>
 */
class JournalEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'entry_on' => now('Asia/Manila')->toDateString(),
            'is_locked' => false,
            'title' => fake()->sentence(3),
            'body' => fake()->paragraph(),
            'mood' => fake()->randomElement(Mood::cases()),
            'payload' => null,
        ];
    }

    /** Encrypted in the browser: random bytes in the stored shape. */
    public function locked(): static
    {
        return $this->state(fn () => [
            'is_locked' => true,
            'title' => null,
            'body' => null,
            'mood' => null,
            'payload' => VaultFactory::ciphertext(200),
        ]);
    }
}
