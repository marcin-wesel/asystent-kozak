<?php

namespace App\Assistant\Validation;

final readonly class ValidatedInterpretation
{
    private function __construct(
        public bool $passed,
        public ?string $title,

        /** @var array<string, mixed>|null */
        public ?array $due,

        public ?string $confidence,
        public ?string $note,

        /** @var array<string, list<string>> */
        public array $errors,
    ) {}

    /** @param  array<string, mixed>|null  $due */
    public static function valid(string $title, ?array $due, string $confidence, ?string $note): self
    {
        return new self(true, $title, $due, $confidence, $note, []);
    }

    /** @param  array<string, list<string>>  $errors */
    public static function invalid(array $errors): self
    {
        return new self(false, null, null, null, null, $errors);
    }

    public function isUncertain(): bool
    {
        return $this->confidence === 'low';
    }

    /** Pierwszy komunikat bledu - do pokazania czlowiekowi. */
    public function firstError(): ?string
    {
        foreach ($this->errors as $messages) {
            return $messages[0] ?? null;
        }

        return null;
    }

    public function errorSummary(): string
    {
        return collect($this->errors)
            ->flatten()
            ->implode(' ');
    }
}
