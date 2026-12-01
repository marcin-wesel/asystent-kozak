<?php

namespace App\Console\Concerns;

use App\Assistant\Support\TaskPresenter;
use App\Enums\TaskStatus;
use App\Models\Task;

/**
 * Formatowanie zadania dla terminala.
 *
 * Same napisy bierze z TaskPresenter - tego samego, z ktorego korzysta
 * frontend. Tutaj dokladamy wylacznie kolory, zeby termin w terminalu
 * i termin w przegladarce nie mogly sie rozjechac.
 */
trait RendersTasks
{
    protected function formatDue(Task $task): string
    {
        $presenter = app(TaskPresenter::class);

        if ($task->due_at === null) {
            return '<fg=gray>bez terminu</>';
        }

        $date = $presenter->dateLabel($task);
        $time = $presenter->timeLabel($task);

        return trim($date.' '.$time)
            .' <fg=gray>('.$presenter->relativeLabel($task).')</>';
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
