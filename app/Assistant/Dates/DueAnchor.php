<?php

namespace App\Assistant\Dates;

/**
 * Punkt zaczepienia terminu - jedyne "rozumienie czasu", jakiego oczekujemy
 * od AI. Model rozpoznaje, o KTORY typ odniesienia chodzi; samo liczenie
 * (ktory piatek, ile dni ma luty) nalezy do DueDateResolver.
 *
 * Ta lista jest jednoczesnie schematem dla AI (enum w JSON Schema) i
 * wyczerpujacym switchem w resolverze - nie da sie dodac przypadku w jednym
 * miejscu i zapomniec o drugim, bo PHP wywali blad na niepelnym matchu.
 */
enum DueAnchor: string
{
    case Today = 'today';
    case Tomorrow = 'tomorrow';

    /** "w piatek", "w poniedzialek" - najblizsze wystapienie dnia tygodnia. */
    case NextWeekday = 'next_weekday';

    /** "za trzy dni" */
    case InDays = 'in_n_days';

    /** "za tydzien", "za dwa tygodnie" */
    case InWeeks = 'in_n_weeks';

    /** "za miesiac" */
    case InMonths = 'in_n_months';

    /** "15 stycznia", "31 lutego" - data podana wprost, przepisana doslownie. */
    case Absolute = 'absolute';

    case EndOfWeek = 'end_of_week';
    case EndOfMonth = 'end_of_month';

    /** "przed swietami" i inne stale punkty w roku z config/assistant.php. */
    case Named = 'named';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
