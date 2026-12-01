<?php

namespace App\Console\Concerns;

use App\Enums\TaskStatus;
use App\Models\Task;

/**
 * Wspolne formatowanie zadania dla wszystkich komend - zeby termin wygladal
 * tak samo przy dodawaniu, na liscie i w szczegolach.
 */
trait RendersTasks
{
    /**
     * Zadanie bez terminu i zadanie z terminem calodniowym to dwie rozne
     * rzeczy, i tak samo sie je pokazuje. due_has_time decyduje, czy godzina
     * jest informacja od uzytkownika, czy tylko technicznym wypelnieniem -
     * w drugim przypadku jej nie pokazujemy, zeby nie obiecywac czegos,
     * czego uzytkownik nie powiedzial.
     */
    protected function formatDue(Task $task): string
    {
        $due = $task->dueAtLocal();

        if ($due === null) {
            return '<fg=gray>bez terminu</>';
        }

        $format = $task->due_has_time ? 'D, d.m.Y H:i' : 'D, d.m.Y';

        $label = $due->locale('pl')->translatedFormat($format);

        return $label.' <fg=gray>('.$due->locale('pl')->diffForHumans().')</>';
    }

    protected function formatStatus(Task $task): string
    {
        return match ($task->status) {
            TaskStatus::Open => '<fg=green>otwarte</>',
            TaskStatus::Done => '<fg=gray>zrobione</>',
            TaskStatus::NeedsReview => '<fg=yellow>do weryfikacji</>',
        };
    }
}
