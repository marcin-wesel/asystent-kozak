<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Open = 'open';
    case Done = 'done';

    /**
     * Zadanie zapisane, ale z terminem, ktoremu nie ufamy - albo bez terminu,
     * ktory uzytkownik wyraznie chcial podac. Lepiej miec zadanie z pytaniem
     * niz zadanie z bledna data.
     */
    case NeedsReview = 'needs_review';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'otwarte',
            self::Done => 'zrobione',
            self::NeedsReview => 'do weryfikacji',
        };
    }
}
