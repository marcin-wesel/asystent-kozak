<?php

namespace App\Console\Commands;

use App\Assistant\Exceptions\InterpretationFailed;
use App\Assistant\Intake\TaskIntake;
use App\Console\Concerns\RendersTasks;
use App\Models\Task;
use Illuminate\Console\Command;

/**
 * Odpowiedz na pytanie, ktore asystent zadal przy zadaniu do weryfikacji.
 *
 * Istnieje po to, zeby terminal mial te sama mozliwosc co przegladarka -
 * domkniecie dialogu nie moze byc funkcja dostepna tylko w jednym interfejsie.
 */
class TaskAnswerCommand extends Command
{
    use RendersTasks;

    protected $signature = 'task:answer
                            {id : Numer zadania do weryfikacji}
                            {odpowiedz?* : Twoja odpowiedz na pytanie asystenta}';

    protected $description = 'Odpowiedz na pytanie asystenta i popraw termin zadania';

    public function handle(TaskIntake $intake): int
    {
        $task = Task::find($this->argument('id'));

        if ($task === null) {
            $this->newLine();
            $this->line('  <fg=red>Nie ma zadania o numerze '.$this->argument('id').'.</>');
            $this->newLine();

            return self::FAILURE;
        }

        if (! $task->needsReview()) {
            $this->newLine();
            $this->line('  <fg=gray>Zadanie #'.$task->id.' nie czeka na weryfikacje.</>');
            $this->newLine();

            return self::INVALID;
        }

        $this->newLine();
        $this->line('  <fg=gray>polecenie:</> '.$task->original_input);
        $this->line('  <fg=cyan>pytanie:</>   '.$task->clarifying_question);
        $this->newLine();

        $answer = implode(' ', $this->argument('odpowiedz'));

        if (trim($answer) === '') {
            $answer = (string) $this->ask('  Twoja odpowiedz');
        }

        if (trim($answer) === '') {
            $this->line('  <fg=gray>Bez odpowiedzi nie mam czego zrozumiec.</>');
            $this->newLine();

            return self::INVALID;
        }

        try {
            $intake->clarify($task, $answer);
        } catch (InterpretationFailed $e) {
            $this->newLine();
            $this->error('  '.$e->getMessage());
            $this->newLine();

            return self::FAILURE;
        }

        $task->refresh();

        $this->newLine();
        $this->line('  <options=bold>#'.$task->id.'  '.$task->title.'</>');
        $this->line('  termin:  '.$this->formatDue($task));
        $this->line('  status:  '.$this->formatStatus($task));

        if ($task->needsReview()) {
            $this->newLine();
            $this->line('  <fg=yellow>nadal do weryfikacji:</> '.$task->review_reason);

            if ($task->clarifying_question) {
                $this->line('  <fg=cyan>pytanie:</> '.$task->clarifying_question);
            }
        }

        $this->newLine();

        return $task->needsReview() ? self::INVALID : self::SUCCESS;
    }
}
