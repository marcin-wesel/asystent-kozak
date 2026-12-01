<?php

namespace App\Console\Commands;

use App\Console\Concerns\RendersTasks;
use App\Enums\TaskStatus;
use App\Models\Task;
use Illuminate\Console\Command;

class TaskListCommand extends Command
{
    use RendersTasks;

    protected $signature = 'task:list
                            {--all : Pokaz takze zadania zrobione}
                            {--review : Tylko zadania do weryfikacji}';

    protected $description = 'Pokaz zadania uporzadkowane po terminie';

    public function handle(): int
    {
        $tasks = Task::query()
            ->when(! $this->option('all'), fn ($q) => $q->notDone())
            ->when($this->option('review'), fn ($q) => $q->where('status', TaskStatus::NeedsReview))
            ->byDueDate()
            ->get();

        if ($tasks->isEmpty()) {
            $this->newLine();
            $this->line('  <fg=gray>Brak zadan.</>');
            $this->newLine();

            return self::SUCCESS;
        }

        $this->newLine();

        $this->table(
            ['#', 'Zadanie', 'Termin', 'Status'],
            $tasks->map(fn (Task $task): array => [
                $task->id,
                $this->titleCell($task),
                $this->formatDue($task),
                $this->formatStatus($task),
            ])->all(),
        );

        $review = $tasks->filter->needsReview();

        if ($review->isNotEmpty()) {
            $this->line('  <fg=yellow>'.$review->count().' zadanie/zadania czekaja na Twoja weryfikacje.</>');
            $this->line('  <fg=gray>Szczegoly: php artisan task:show '.$review->first()->id.'</>');
            $this->newLine();
        }

        return self::SUCCESS;
    }

    private function titleCell(Task $task): string
    {
        return $task->status === TaskStatus::Done
            ? '<fg=gray>'.$task->title.'</>'
            : $task->title;
    }
}
