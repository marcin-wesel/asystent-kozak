<?php

use App\Assistant\Dates\DueAnchor;
use App\Assistant\Dates\DueDateResolver;
use App\Assistant\Dates\DueSpec;
use App\Assistant\Dates\ResolvedDue;
use Carbon\CarbonImmutable;

/**
 * Testy czystej logiki kalendarzowej - bez Laravela, bez bazy, bez AI.
 *
 * Resolver dostaje konfiguracje przez konstruktor, wiec te testy nie zaleza
 * od config/assistant.php. Sprawdzaja regule, nie ustawienie.
 */
function resolver(): DueDateResolver
{
    return new DueDateResolver(
        timezone: 'Asia/Tokyo',
        partsOfDay: [
            'morning' => '08:00',
            'after_work' => '17:00',
            'evening' => '19:00',
        ],
        defaultTime: '09:00',
        namedDates: ['before_christmas' => '12-23'],
        maxDaysInPast: 1,
        maxYearsInFuture: 5,
    );
}

/** Pomocnik: moment w strefie uzytkownika, zeby testy czytaly sie po ludzku. */
function tokyo(string $datetime): CarbonImmutable
{
    return CarbonImmutable::parse($datetime, 'Asia/Tokyo');
}

/** Termin z powrotem w strefie uzytkownika - w bazie jest UTC. */
function localDue(ResolvedDue $due): string
{
    return $due->dueAt->setTimezone('Asia/Tokyo')->format('Y-m-d H:i');
}

it('zadanie bez terminu nie dostaje wymyslonej daty', function () {
    $due = resolver()->resolve(null, tokyo('2026-12-01 10:00'));

    expect($due->hasDate())->toBeFalse()
        ->and($due->isUnresolvable())->toBeFalse()
        ->and($due->dueAt)->toBeNull();
});

it('rozumie "w piatek" powiedziane w czwartek jako nastepny dzien', function () {
    // czwartek 3 grudnia 2026
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::NextWeekday, weekday: 5),
        tokyo('2026-12-03 14:00'),
    );

    expect(localDue($due))->toBe('2026-12-04 09:00')
        ->and($due->hasTime)->toBeFalse();
});

it('rozumie "w piatek" powiedziane w piatek przed czasem jako dzisiaj', function () {
    // piatek 4 grudnia, 8:00 - "w piatek po pracy" znaczy dzis o 17:00
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::NextWeekday, weekday: 5, partOfDay: 'after_work'),
        tokyo('2026-12-04 08:00'),
    );

    expect(localDue($due))->toBe('2026-12-04 17:00')
        ->and($due->hasTime)->toBeTrue();
});

it('rozumie "w piatek" powiedziane w piatek po czasie jako piatek za tydzien', function () {
    // piatek 4 grudnia, 20:00 - 17:00 juz minelo, wiec chodzi o nastepny piatek
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::NextWeekday, weekday: 5, partOfDay: 'after_work'),
        tokyo('2026-12-04 20:00'),
    );

    expect(localDue($due))->toBe('2026-12-11 17:00');
});

it('tlumaczy "jutro rano" na konkretna godzine ze konfiguracji', function () {
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::Tomorrow, partOfDay: 'morning'),
        tokyo('2026-12-01 22:00'),
    );

    expect(localDue($due))->toBe('2026-12-02 08:00')
        ->and($due->hasTime)->toBeTrue();
});

it('zapisuje termin w UTC, licząc go w strefie uzytkownika', function () {
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::Tomorrow, partOfDay: 'morning'),
        tokyo('2026-12-01 22:00'),
    );

    // 8:00 w Tokio to 23:00 UTC dnia POPRZEDNIEGO - rozjazd dat, nie tylko godzin
    expect($due->dueAt->format('Y-m-d H:i T'))->toBe('2026-12-01 23:00 UTC');
});

it('oznacza termin bez godziny, zeby CLI nie obiecywalo godziny', function () {
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::InWeeks, amount: 2),
        tokyo('2026-12-01 10:00'),
    );

    expect(localDue($due))->toBe('2026-12-15 09:00')
        ->and($due->hasTime)->toBeFalse();
});

it('godzina podana wprost wygrywa z pora dnia', function () {
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::Tomorrow, time: '06:30', partOfDay: 'evening'),
        tokyo('2026-12-01 10:00'),
    );

    expect(localDue($due))->toBe('2026-12-02 06:30')
        ->and($due->hasTime)->toBeTrue();
});

it('nie przeskakuje za koniec miesiaca przy "za miesiac"', function () {
    // 31 stycznia + miesiac to 28 lutego, nie 3 marca
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::InMonths, amount: 1),
        tokyo('2027-01-31 10:00'),
    );

    expect(localDue($due))->toBe('2027-02-28 09:00');
});

it('odrzuca date, ktora nie istnieje w kalendarzu', function () {
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::Absolute, date: '2027-02-31', time: '15:00'),
        tokyo('2026-12-01 10:00'),
    );

    expect($due->isUnresolvable())->toBeTrue()
        ->and($due->hasDate())->toBeFalse()
        ->and($due->problem)->toContain('2027-02-31')
        ->and($due->problem)->toContain('nie istnieje');
});

it('przyjmuje poprawna date podana wprost', function () {
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::Absolute, date: '2027-02-28', time: '15:00'),
        tokyo('2026-12-01 10:00'),
    );

    expect(localDue($due))->toBe('2027-02-28 15:00')
        ->and($due->hasTime)->toBeTrue();
});

it('odrzuca date w formacie, ktorego nie rozumie', function () {
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::Absolute, date: '31 lutego'),
        tokyo('2026-12-01 10:00'),
    );

    expect($due->isUnresolvable())->toBeTrue()
        ->and($due->problem)->toContain('RRRR-MM-DD');
});

it('znajduje najblizsze przyszle wystapienie daty nazwanej', function () {
    $resolver = resolver();

    expect(localDue($resolver->resolve(
        new DueSpec(anchor: DueAnchor::Named, name: 'before_christmas'),
        tokyo('2026-12-01 10:00'),
    )))->toBe('2026-12-23 09:00');

    // po swietach "przed swietami" znaczy juz nastepny rok
    expect(localDue($resolver->resolve(
        new DueSpec(anchor: DueAnchor::Named, name: 'before_christmas'),
        tokyo('2026-12-27 10:00'),
    )))->toBe('2027-12-23 09:00');
});

it('odrzuca nazwe daty, ktorej nie zna', function () {
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::Named, name: 'dzien_swistaka'),
        tokyo('2026-12-01 10:00'),
    );

    expect($due->isUnresolvable())->toBeTrue()
        ->and($due->problem)->toContain('dzien_swistaka');
});

it('odrzuca dzien tygodnia bez wskazania ktory', function () {
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::NextWeekday, weekday: null),
        tokyo('2026-12-01 10:00'),
    );

    expect($due->isUnresolvable())->toBeTrue()
        ->and($due->problem)->toContain('dzien tygodnia');
});

it('odrzuca "za jakis czas" bez liczby', function () {
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::InDays, amount: null),
        tokyo('2026-12-01 10:00'),
    );

    expect($due->isUnresolvable())->toBeTrue();
});

it('odrzuca godzine, ktora nie istnieje', function () {
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::Tomorrow, time: '25:99'),
        tokyo('2026-12-01 10:00'),
    );

    expect($due->isUnresolvable())->toBeTrue()
        ->and($due->problem)->toContain('godziny');
});

it('odrzuca termin wyliczony w przeszlosci', function () {
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::Absolute, date: '2020-01-01'),
        tokyo('2026-12-01 10:00'),
    );

    expect($due->isUnresolvable())->toBeTrue()
        ->and($due->problem)->toContain('przeszlosci');
});

it('odrzuca termin nierealnie odlegly', function () {
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::Absolute, date: '2187-01-01'),
        tokyo('2026-12-01 10:00'),
    );

    expect($due->isUnresolvable())->toBeTrue()
        ->and($due->problem)->toContain('odlegly');
});

it('traktuje "dzisiaj" jako dzisiaj, nawet gdy pora dnia juz minela', function () {
    // o 20:00 "dzisiaj po pracy" (17:00) jest juz za nami, ale uzytkownik
    // powiedzial wyraznie "dzisiaj" - nie przesuwamy mu tego na jutro
    $due = resolver()->resolve(
        new DueSpec(anchor: DueAnchor::Today, partOfDay: 'after_work'),
        tokyo('2026-12-01 20:00'),
    );

    expect(localDue($due))->toBe('2026-12-01 17:00')
        ->and($due->isUnresolvable())->toBeFalse();
});
