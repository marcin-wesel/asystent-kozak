<?php

namespace App\Assistant\Support;

use App\Enums\TaskStatus;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Jedno zrodlo prawdy o tym, jak zadanie wyglada dla czlowieka.
 *
 * Korzystaja z tego i komendy w terminalu, i frontend. To nie jest wygoda,
 * tylko decyzja projektowa: gdyby React sam formatowal daty, liczylby je
 * w strefie przegladarki, a nie w strefie z config/assistant.php - i aplikacja
 * mialaby dwie rozne odpowiedzi na pytanie "czy to jest dzisiaj". Logika dat
 * zostaje w PHP, JavaScript dostaje gotowe napisy.
 */
class TaskPresenter
{
    public function __construct(private readonly string $timezone) {}

    public static function fromConfig(): self
    {
        return new self(config('assistant.timezone'));
    }

    /**
     * Grupa na liscie. Nazwy sa klucze, nie etykiety - tlumaczenie na polski
     * jest po stronie frontendu, zeby nie mieszac danych z prezentacja.
     *
     * @return 'done'|'overdue'|'today'|'tomorrow'|'upcoming'|'someday'
     */
    public function group(Task $task): string
    {
        if ($task->status === TaskStatus::Done) {
            return 'done';
        }

        $due = $task->dueAtLocal();

        if ($due === null) {
            return 'someday';
        }

        $today = $this->now()->startOfDay();

        return match (true) {
            $due->lessThan($today) => 'overdue',
            $due->isSameDay($today) => 'today',
            $due->isSameDay($today->addDay()) => 'tomorrow',
            default => 'upcoming',
        };
    }

    /** Np. "pt, 4 grudnia" - rok tylko wtedy, gdy nie jest biezacy. */
    public function dateLabel(Task $task): ?string
    {
        $due = $task->dueAtLocal();

        if ($due === null) {
            return null;
        }

        $format = $due->year === $this->now()->year
            ? 'ddd, D MMMM'
            : 'ddd, D MMMM YYYY';

        return $due->locale('pl')->isoFormat($format);
    }

    /**
     * Godzina tylko wtedy, gdy niesie informacje od uzytkownika. Przy
     * due_has_time = false w bazie lezy godzina techniczna i pokazanie jej
     * byloby obietnica, ktorej uzytkownik nie zlozyl.
     */
    public function timeLabel(Task $task): ?string
    {
        if (! $task->due_has_time) {
            return null;
        }

        return $task->dueAtLocal()?->format('H:i');
    }

    /**
     * "za 3 dni", "za 18 godzin".
     *
     * Dla terminu bez godziny liczone od doby do doby - inaczej termin za
     * dokladnie dwa tygodnie, zapisany na technicznej 9:00 i czytany po
     * poludniu, Carbon ucina w dol do "za 1 tydzien".
     */
    public function relativeLabel(Task $task): ?string
    {
        $due = $task->dueAtLocal();

        if ($due === null) {
            return null;
        }

        $now = $this->now();

        // DIFF_RELATIVE_TO_NOW jest konieczne: samo podanie daty porownania
        // przestawia Carbona w tryb porownawczy i zwraca "3 dni po"
        // zamiast "za 3 dni".
        if (! $task->due_has_time) {
            return $due->startOfDay()
                ->locale('pl')
                ->diffForHumans($now->startOfDay(), CarbonInterface::DIFF_RELATIVE_TO_NOW);
        }

        return $due->locale('pl')->diffForHumans($now, CarbonInterface::DIFF_RELATIVE_TO_NOW);
    }

    /**
     * Pelny ksztalt zadania dla frontendu.
     *
     * @return array<string, mixed>
     */
    public function toArray(Task $task): array
    {
        return [
            'id' => $task->id,
            'title' => $task->title,
            'original_input' => $task->original_input,
            'source' => $task->source,
            'status' => $task->status->value,
            'is_done' => $task->status === TaskStatus::Done,
            'needs_review' => $task->needsReview(),
            'review_reason' => $task->review_reason,
            'clarifying_question' => $task->clarifying_question,
            'group' => $this->group($task),
            'date_label' => $this->dateLabel($task),
            'time_label' => $this->timeLabel($task),
            'relative_label' => $this->relativeLabel($task),
            'has_due' => $task->due_at !== null,
        ];
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now()->setTimezone($this->timezone);
    }
}
