<?php

namespace App\Assistant\Validation;

use App\Assistant\Dates\DueAnchor;
use Illuminate\Support\Facades\Validator;

/**
 * Odpowiedz AI przechodzi przez walidacje dokladnie tak samo, jak dane
 * z formularza. Provider wymusza schemat (json_schema strict), ale to nie
 * jest gwarancja: model moze zwrocic poprawny strukturalnie obiekt
 * z bezsensowna wartoscia, a awaria providera, zmiana modelu albo fallback
 * na inny silnik moga przyniesc cokolwiek.
 *
 * Nic nie trafia do bazy przed tym krokiem.
 */
class InterpretationValidator
{
    public function __construct(private readonly int $maxTitleLength) {}

    public static function fromConfig(): self
    {
        return new self(config('assistant.title.max_length'));
    }

    public function validate(mixed $raw): ValidatedInterpretation
    {
        if (! is_array($raw)) {
            return ValidatedInterpretation::invalid([
                'response' => ['Model nie zwrocil obiektu (otrzymano '.get_debug_type($raw).').'],
            ]);
        }

        $validator = Validator::make($raw, [
            'title' => ['required', 'string', 'min:1', 'max:'.($this->maxTitleLength * 2)],

            // Brak terminu to poprawna odpowiedz, nie brak danych.
            'due' => ['nullable', 'array'],
            'due.anchor' => ['required_with:due', 'string', 'in:'.implode(',', DueAnchor::values())],
            'due.weekday' => ['nullable', 'integer', 'between:1,7'],
            'due.amount' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'due.date' => ['nullable', 'string', 'max:32'],
            'due.name' => ['nullable', 'string', 'in:'.implode(',', array_keys(config('assistant.named_dates')))],
            'due.time' => ['nullable', 'string', 'max:5'],
            'due.part_of_day' => ['nullable', 'string', 'in:'.implode(',', array_keys(config('assistant.parts_of_day')))],

            'confidence' => ['required', 'string', 'in:high,low'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'title.required' => 'Model nie zwrocil tytulu zadania.',
            'due.anchor.required_with' => 'Model podal termin bez rodzaju odniesienia (anchor).',
            'due.anchor.in' => 'Model zwrocil nieznany rodzaj odniesienia do czasu.',
            'confidence.required' => 'Model nie okreslil, na ile jest pewny interpretacji.',
        ]);

        if ($validator->fails()) {
            return ValidatedInterpretation::invalid($validator->errors()->toArray());
        }

        // Po walidacji bierzemy tylko znane pola. Gdyby model dolozyl cos
        // od siebie, nie przedostanie sie dalej.
        $data = $validator->validated();

        return ValidatedInterpretation::valid(
            title: $data['title'],
            due: $data['due'] ?? null,
            confidence: $data['confidence'],
            note: $data['note'] ?? null,
        );
    }
}
