<?php

namespace App\Enums;

/**
 * products.type.
 */
enum ProductType: string
{
    case Skincare = 'skincare';
    case Makeup = 'makeup';
    case Vitamin = 'vitamin';

    public function label(): string
    {
        return match ($this) {
            self::Skincare => 'Skincare',
            self::Makeup => 'Makeup',
            self::Vitamin => 'Vitamins',
        };
    }

    /**
     * The Flux icon on the product's card (D-072).
     */
    public function icon(): string
    {
        return match ($this) {
            self::Skincare => 'sparkles',
            self::Makeup => 'paint-brush',
            self::Vitamin => 'beaker',
        };
    }
}
