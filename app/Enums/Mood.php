<?php

namespace App\Enums;

/**
 * How a journal entry's day felt (journal_entries.mood, D-084). Optional.
 */
enum Mood: string
{
    case Great = 'great';
    case Good = 'good';
    case Okay = 'okay';
    case Low = 'low';
    case Bad = 'bad';

    public function label(): string
    {
        return match ($this) {
            self::Great => 'Great',
            self::Good => 'Good',
            self::Okay => 'Okay',
            self::Low => 'Low',
            self::Bad => 'Bad',
        };
    }

    public function face(): string
    {
        return match ($this) {
            self::Great => '😄',
            self::Good => '🙂',
            self::Okay => '😐',
            self::Low => '😕',
            self::Bad => '😢',
        };
    }

    /**
     * For the browser: [{value, label, face}], in order.
     *
     * @return list<array{value: string, label: string, face: string}>
     */
    public static function choices(): array
    {
        return array_map(fn (self $mood) => [
            'value' => $mood->value,
            'label' => __($mood->label()),
            'face' => $mood->face(),
        ], self::cases());
    }
}
