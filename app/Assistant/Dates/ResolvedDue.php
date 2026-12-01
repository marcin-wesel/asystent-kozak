<?php

namespace App\Assistant\Dates;

use Carbon\CarbonImmutable;

/**
 * Wynik przeliczenia terminu. Trzy stany, wszystkie poprawne:
 *
 *  - resolved    - mamy konkretny moment w czasie
 *  - none        - zadanie swiadomie bez terminu ("zadzwonic do hydraulika")
 *  - unresolvable - nie da sie wyliczyc sensownej daty; zadanie pojdzie do
 *                   weryfikacji Z POWODEM, zamiast dostac date wymyslona
 *
 * Brak daty i bledna data to dwie rozne rzeczy i kod musi je rozroznic.
 */
final readonly class ResolvedDue
{
    private function __construct(
        public ?CarbonImmutable $dueAt,
        public bool $hasTime,
        public ?string $problem,
    ) {}

    public static function at(CarbonImmutable $dueAtUtc, bool $hasTime): self
    {
        return new self($dueAtUtc, $hasTime, null);
    }

    public static function none(): self
    {
        return new self(null, false, null);
    }

    public static function unresolvable(string $problem): self
    {
        return new self(null, false, $problem);
    }

    public function isUnresolvable(): bool
    {
        return $this->problem !== null;
    }

    public function hasDate(): bool
    {
        return $this->dueAt !== null;
    }
}
