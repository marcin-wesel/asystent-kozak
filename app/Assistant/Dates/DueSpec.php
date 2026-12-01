<?php

namespace App\Assistant\Dates;

/**
 * Opis terminu tak, jak go zrozumialo AI - jeszcze nie data.
 *
 * To granica miedzy "rozumieniem jezyka" i "liczeniem kalendarza". Po tej
 * stronie nie ma zadnej arytmetyki na datach; sa tylko intencje wyrazone
 * w zamknietym zbiorze pojec.
 */
final readonly class DueSpec
{
    public function __construct(
        public DueAnchor $anchor,

        /** Dzien tygodnia ISO (1 = poniedzialek, 7 = niedziela) dla NextWeekday. */
        public ?int $weekday = null,

        /** Liczba dni/tygodni/miesiecy dla anchorow InDays / InWeeks / InMonths. */
        public ?int $amount = null,

        /** Data "YYYY-MM-DD" dla Absolute - doslownie jak powiedzial uzytkownik. */
        public ?string $date = null,

        /** Nazwa z config('assistant.named_dates') dla anchora Named. */
        public ?string $name = null,

        /** Godzina "HH:MM", tylko jesli uzytkownik ja podal. */
        public ?string $time = null,

        /** Pora dnia z config('assistant.parts_of_day'), np. "morning". */
        public ?string $partOfDay = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Dane PO walidacji.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            anchor: DueAnchor::from($data['anchor']),
            weekday: isset($data['weekday']) ? (int) $data['weekday'] : null,
            amount: isset($data['amount']) ? (int) $data['amount'] : null,
            date: $data['date'] ?? null,
            name: $data['name'] ?? null,
            time: $data['time'] ?? null,
            partOfDay: $data['part_of_day'] ?? null,
        );
    }
}
