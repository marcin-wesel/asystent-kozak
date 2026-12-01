<?php

namespace App\Console\Commands;

use App\Enums\TaskStatus;
use App\Models\Task;
use Illuminate\Console\Command;

class TaskDoneCommand extends Command
{
    protected $signature = 'task:done {id* : Numery zadan do odhaczenia}';

    protected $description = 'Oznacz zadanie jako zrobione';

    public function handle(): int
    {
        $this->newLine();

        $missing = [];

        foreach ($this->argument('id') as $id) {
            $task = Task::find($id);

            if ($task === null) {
                $missing[] = $id;

                continue;
            }

            if ($task->status === TaskStatus::Done) {
                $this->line('  <fg=gray>#'.$task->id.' '.$task->title.' - juz bylo zrobione.</>');

                continue;
            }

            $task->markDone();

            $this->line('  <fg=green>zrobione</> #'.$task->id.' '.$task->title);
        }

        foreach ($missing as $id) {
            $this->line('  <fg=red>nie ma zadania o numerze '.$id.'.</>');
        }

        $this->newLine();

        return $missing === [] ? self::SUCCESS : self::FAILURE;
    }
}
