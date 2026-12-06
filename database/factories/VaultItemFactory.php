<?php

namespace Database\Factories;

use App\Models\VaultItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Random bytes in the stored shape; they don't decrypt to anything.
 *
 * @extends Factory<VaultItem>
 */
class VaultItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payload' => VaultFactory::ciphertext(120),
        ];
    }
}
