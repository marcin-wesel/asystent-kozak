<?php

namespace App\Assistant\Dates;

use Carbon\CarbonImmutable;

/**
 * Zamienia intencje ("najblizszy piatek po pracy") na konkretny moment w UTC.
 *
 * Cala arytmetyka kalendarzowa projektu jest tutaj i tylko tutaj. AI nigdy
 * nie liczy dat - bo nie wie, ktory piatek jest najblizszy, nie wie, ze luty
 * ma 28 dni, i nie zna strefy czasowej uzytkownika. Kod wie wszystkie trzy
 * rzeczy, wiec to kod liczy.
 */
class DueDateResolver
{
    public function __construct(
        private readonly string $timezone,

        /** @var array<string, string> */
        private readonly array $partsOfDay,

        private readonly string $defaultTime,

        /** @var array<string, string> */
        private readonly array $namedDates,

        private readonly int $maxDaysInPast,
        private readonly int $maxYearsInFuture,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            timezone: config('assistant.timezone'),
            partsOfDay: config('assistant.parts_of_day'),
            defaultTime: config('assistant.default_time'),
            namedDates: config('assistant.named_dates'),
            maxDaysInPast: config('assistant.max_days_in_past'),
            maxYearsInFuture: config('assistant.max_years_in_future'),
        );
    }

    /**
     * @param  CarbonImmutable|null  $now  Punkt odniesienia; null = teraz.
     *                                     Jawny parametr, bo "w piatek"
     *                                     znaczy co innego w czwartek i co
     *                                     innego w piatek wieczorem - i to
     *                                     musi byc testowalne.
     */
    public function resolve(?DueSpec $spec, ?CarbonImmutable $now = null): ResolvedDue
    {
        if ($spec === null) {
            return ResolvedDue::none();
        }

        $now = ($now ?? CarbonImmutable::now())->setTimezone($this->timezone);

        [$time, $hasTime] = $this->resolveTime($spec);

        if ($time === null) {
            return ResolvedDue::unresolvable(
                "Nie rozumiem godziny podanej w poleceniu (time: {$spec->time}, part_of_day: {$spec->partOfDay})."
            );
        }

        $day = $this->resolveDay($spec, $now);

        if ($day instanceof ResolvedDue) {
            return $day; // nie da sie wyznaczyc dnia - powod juz w obiekcie
        }

        $due = $day->setTimeFromTimeString($time);

        // "W piatek" powiedziane w piatek: jesli godzina jeszcze nie minela,
        // chodzi o dzis; jesli minela, o piatek za tydzien. Bez tej reguly
        // polecenie wydane w piatek wieczorem ustawialoby termin w przeszlosci.
        if ($spec->anchor === DueAnchor::NextWeekday && $due->lessThanOrEqualTo($now)) {
            $due = $due->addWeek();
        }

        return $this->withinSaneBounds($due, $now)
            ?? ResolvedDue::at($due->setTimezone('UTC'), $hasTime);
    }

    /**
     * Zwraca poczatek dnia terminu, albo ResolvedDue z powodem porazki.
     */
    private function resolveDay(DueSpec $spec, CarbonImmutable $now): CarbonImmutable|ResolvedDue
    {
        $today = $now->startOfDay();

        return match ($spec->anchor) {
            DueAnchor::Today => $today,
            DueAnchor::Tomorrow => $today->addDay(),

            DueAnchor::NextWeekday => $this->nextWeekday($spec, $today),
            DueAnchor::InDays => $this->afterAmount($spec, $today, 'days'),
            DueAnchor::InWeeks => $this->afterAmount($spec, $today, 'weeks'),
            DueAnchor::InMonths => $this->afterAmount($spec, $today, 'months'),

            DueAnchor::Absolute => $this->absolute($spec),
            DueAnchor::Named => $this->named($spec, $today),

            DueAnchor::EndOfWeek => $today->endOfWeek()->startOfDay(),
            DueAnchor::EndOfMonth => $today->endOfMonth()->startOfDay(),
        };
    }

    private function nextWeekday(DueSpec $spec, CarbonImmutable $today): CarbonImmutable|ResolvedDue
    {
        if ($spec->weekday === null || $spec->weekday < 1 || $spec->weekday > 7) {
            return ResolvedDue::unresolvable(
                "Polecenie wskazuje dzien tygodnia, ale nie wiem ktory (weekday: {$spec->weekday})."
            );
        }

        // ISO: 1 = poniedzialek ... 7 = niedziela. Reszta z dzielenia przez 7
        // daje 0, gdy chodzi o dzis - wtedy decyzje dzis/za tydzien podejmuje
        // resolve(), bo zalezy od godziny.
        $daysAhead = ($spec->weekday - $today->dayOfWeekIso + 7) % 7;

        return $today->addDays($daysAhead);
    }

    private function afterAmount(DueSpec $spec, CarbonImmutable $today, string $unit): CarbonImmutable|ResolvedDue
    {
        $amount = $spec->amount;

        if ($amount === null || $amount < 0) {
            return ResolvedDue::unresolvable(
                "Polecenie mowi o terminie za jakis czas, ale nie wiem za ile ({$unit}: {$amount})."
            );
        }

        return match ($unit) {
            'days' => $today->addDays($amount),
            'weeks' => $today->addWeeks($amount),
            // NoOverflow: "za miesiac" z 31 stycznia to 28 lutego, a nie
            // 3 marca. Domyslne addMonths() przeskakuje za koniec miesiaca.
            'months' => $today->addMonthsNoOverflow($amount),
        };
    }

    private function absolute(DueSpec $spec): CarbonImmutable|ResolvedDue
    {
        if (! is_string($spec->date) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $spec->date, $m)) {
            return ResolvedDue::unresolvable(
                "Data podana w poleceniu nie ma formatu RRRR-MM-DD (otrzymano: {$spec->date})."
            );
        }

        [, $year, $month, $day] = $m;

        // Tu umiera "31 lutego". Carbon::parse sam przestawilby to na 3 marca
        // i do bazy trafilaby data, ktorej uzytkownik nigdy nie podal -
        // a nikt by sie o tym nie dowiedzial. checkdate() mowi "nie ma
        // takiego dnia" i zadanie idzie do weryfikacji.
        if (! checkdate((int) $month, (int) $day, (int) $year)) {
            $monthName = CarbonImmutable::create((int) $year, (int) $month, 1)
                ->locale('pl')
                ->translatedFormat('F');

            return ResolvedDue::unresolvable(
                "Data {$spec->date} nie istnieje w kalendarzu - {$monthName} {$year} nie ma "
                .((int) $day).' dni.'
            );
        }

        return CarbonImmutable::create((int) $year, (int) $month, (int) $day, 0, 0, 0, $this->timezone);
    }

    private function named(DueSpec $spec, CarbonImmutable $today): CarbonImmutable|ResolvedDue
    {
        $monthDay = $this->namedDates[$spec->name] ?? null;

        if ($monthDay === null) {
            return ResolvedDue::unresolvable(
                "Nie znam daty o nazwie \"{$spec->name}\". Znane: ".implode(', ', array_keys($this->namedDates)).'.'
            );
        }

        [$month, $day] = array_map('intval', explode('-', $monthDay));

        $candidate = CarbonImmutable::create($today->year, $month, $day, 0, 0, 0, $this->timezone);

        // Najblizsze PRZYSZLE wystapienie: w styczniu "przed swietami" to
        // grudzien tego roku, ale 26 grudnia - grudzien nastepnego.
        return $candidate->lessThan($today)
            ? $candidate->addYear()
            : $candidate;
    }

    /**
     * @return array{0: string|null, 1: bool} [godzina "HH:MM", czy niesie informacje od uzytkownika]
     */
    private function resolveTime(DueSpec $spec): array
    {
        // Godzina podana wprost ma pierwszenstwo nad pora dnia.
        if ($spec->time !== null) {
            return preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $spec->time)
                ? [$spec->time, true]
                : [null, false];
        }

        if ($spec->partOfDay !== null) {
            $time = $this->partsOfDay[$spec->partOfDay] ?? null;

            return $time !== null ? [$time, true] : [null, false];
        }

        // Dzien znany, godzina nie. Wypelniamy techniczna wartoscia, ale
        // hasTime = false, zeby CLI pokazalo sam dzien i nie obiecywalo
        // godziny, ktorej uzytkownik nie podal.
        return [$this->defaultTime, false];
    }

    /**
     * Termin daleko poza rozsadnym zakresem to blad modelu, nie intencja
     * uzytkownika - nikt nie planuje zadan na rok 1999 ani 2187.
     */
    private function withinSaneBounds(CarbonImmutable $due, CarbonImmutable $now): ?ResolvedDue
    {
        if ($due->lessThan($now->subDays($this->maxDaysInPast)->startOfDay())) {
            return ResolvedDue::unresolvable(
                "Wyliczony termin ({$due->format('Y-m-d H:i')}) wypada w przeszlosci."
            );
        }

        if ($due->greaterThan($now->addYears($this->maxYearsInFuture))) {
            return ResolvedDue::unresolvable(
                "Wyliczony termin ({$due->format('Y-m-d H:i')}) jest nierealnie odlegly."
            );
        }

        return null;
    }
}
