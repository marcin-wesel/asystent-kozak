<?php

namespace App\Console\Concerns;

use App\Enums\TaskStatus;
use App\Models\Task;
use Carbon\CarbonInterface;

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

        return $label.' <fg=gray>('.$this->relativeTo($task, $due).')</>';
    }

    /**
     * Dla terminu bez godziny liczymy odleglosc od doby do doby.
     *
     * Inaczej "za dwa tygodnie" zapisane na 15.12 o technicznej 9:00, czytane
     * 1.12 po poludniu, daje 13 dni i 20 godzin - a Carbon ucina to w dol do
     * "za 1 tydzien". Uzytkownik powiedzial "dwa tygodnie" i tyle ma zobaczyc.
     */
    private function relativeTo(Task $task, CarbonInterface $due): string
    {
        $now = now()->setTimezone(config('assistant.timezone'));

        // DIFF_RELATIVE_TO_NOW jest tu konieczne: samo podanie daty
        // porownania przestawia Carbona w tryb porownawczy i zwraca
        // "3 dni po" zamiast "za 3 dni".
        if (! $task->due_has_time) {
            return $due->copy()->startOfDay()
                ->locale('pl')
                ->diffForHumans($now->startOfDay(), CarbonInterface::DIFF_RELATIVE_TO_NOW);
        }

        return $due->locale('pl')->diffForHumans($now, CarbonInterface::DIFF_RELATIVE_TO_NOW);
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
