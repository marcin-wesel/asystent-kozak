<?php

namespace App\Assistant\Ai;

use App\Assistant\Dates\DueAnchor;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Agent, ktory zamienia polecenie w naturalnym jezyku na ustrukturyzowany
 * opis zadania.
 *
 * Robi dokladnie jedna rzecz, ktorej kod nie potrafi: rozumie polski.
 * Nie liczy dat, nie zapisuje niczego do bazy, nie decyduje o statusie
 * zadania. Jego odpowiedz jest danymi wejsciowymi do walidacji - tak samo
 * niezaufanymi jak dane z formularza.
 */
class TaskInterpreterAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    public function __construct(private readonly ?CarbonImmutable $now = null) {}

    /**
     * Instrukcje mieszkaja w osobnym pliku Blade, zeby dalo sie je czytac
     * i poprawiac jak tekst, a nie jak kod. Lista anchorow i pory dnia sa
     * wstrzykiwane z tych samych zrodel, z ktorych korzysta resolver -
     * prompt nie moze sie rozjechac z implementacja.
     */
    public function instructions(): Stringable|string
    {
        return view('prompts.task_interpreter', [
            'now' => ($this->now ?? CarbonImmutable::now())
                ->setTimezone(config('assistant.timezone'))
                ->locale('pl'),
            'assistantName' => config('assistant.name'),
            'timezone' => config('assistant.timezone'),
            'partsOfDay' => config('assistant.parts_of_day'),
            'namedDates' => config('assistant.named_dates'),
            'maxTitleLength' => config('assistant.title.max_length'),
        ])->render();
    }

    /**
     * Schemat wymuszany po stronie providera (OpenRouter: response_format
     * json_schema). Model nie moze zwrocic wolnego tekstu ani pola, ktorego
     * tu nie ma - a to, co zwroci, i tak przechodzi przez walidacje,
     * bo "strict" u providera nie jest gwarancja sensownosci wartosci.
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()
                ->max(config('assistant.title.max_length'))
                ->description('Krotkie nazwanie czynnosci w bezokoliczniku, bez "przypomnij mi" i bez daty.')
                ->required(),

            'due' => $schema->object([
                'anchor' => $schema->string()
                    ->enum(DueAnchor::values())
                    ->description('Rodzaj odniesienia do czasu. NIE licz daty - wybierz typ.')
                    ->required(),

                'weekday' => $schema->integer()->min(1)->max(7)
                    ->description('Dzien tygodnia ISO (1=poniedzialek) dla anchor=next_weekday.')
                    ->nullable(),

                'amount' => $schema->integer()->min(0)
                    ->description('Liczba dni/tygodni/miesiecy dla anchorow in_n_*.')
                    ->nullable(),

                'date' => $schema->string()
                    ->description('RRRR-MM-DD dla anchor=absolute. Przepisz doslownie, nie poprawiaj niemozliwych dat.')
                    ->nullable(),

                'name' => $schema->string()
                    ->enum(array_keys(config('assistant.named_dates')))
                    ->description('Nazwa stalej daty dla anchor=named.')
                    ->nullable(),

                'time' => $schema->string()
                    ->description('HH:MM, tylko gdy uzytkownik podal konkretna godzine.')
                    ->nullable(),

                'part_of_day' => $schema->string()
                    ->enum(array_keys(config('assistant.parts_of_day')))
                    ->description('Pora dnia, gdy padlo nieostre okreslenie zamiast godziny.')
                    ->nullable(),
            ])
                ->description('null, gdy polecenie nie zawiera zadnego odniesienia do czasu.')
                ->nullable(),

            'confidence' => $schema->string()
                ->enum(['high', 'low'])
                ->description('low, gdy cokolwiek jest niejasne, sprzeczne lub zgadywane.')
                ->required(),

            'note' => $schema->string()
                ->description('Przy confidence=low: jedno zdanie po polsku, co budzi watpliwosc.')
                ->nullable(),
        ];
    }
}
