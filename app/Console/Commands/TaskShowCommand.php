<?php

namespace App\Console\Commands;

use App\Console\Concerns\RendersTasks;
use App\Models\Task;
use Illuminate\Console\Command;

/**
 * Widok dla developera: co uzytkownik powiedzial, co AI z tego zrobilo
 * i dlaczego zadanie ma taki wlasnie status. Sluzy do poprawiania promptu
 * na podstawie faktow, nie przeczucia.
 */
class TaskShowCommand extends Command
{
    use RendersTasks;

    protected $signature = 'task:show {id : Numer zadania}';

    protected $description = 'Pokaz zadanie wraz z tym, co zwrocilo AI';

    public function handle(): int
    {
        $task = Task::with('interpretations')->find($this->argument('id'));

        if ($task === null) {
            $this->newLine();
            $this->line('  <fg=red>Nie ma zadania o numerze '.$this->argument('id').'.</>');
            $this->newLine();

            return self::FAILURE;
        }

        $this->newLine();
        $this->line('  <options=bold>#'.$task->id.'  '.$task->title.'</>');
        $this->newLine();
        $this->line('  polecenie:  '.$task->original_input);
        $this->line('  zrodlo:     '.$task->source);
        $this->line('  termin:     '.$this->formatDue($task));
        $this->line('  w bazie:    '.$this->rawDueCell($task));
        $this->line('  status:     '.$this->formatStatus($task));

        if ($task->review_reason) {
            $this->newLine();
            $this->line('  <fg=yellow>dlaczego do weryfikacji:</>');
            $this->line('  '.$task->review_reason);
        }

        if ($task->clarifying_question) {
            $this->line('  <fg=cyan>pytanie:</> '.$task->clarifying_question);
        }

        foreach ($task->interpretations as $log) {
            $this->newLine();
            $this->line('  <fg=gray>--- '
                .($log->is_clarification ? 'doprecyzowanie' : 'pierwsze zrozumienie')
                .' ('.($log->provider ?? '?').' / '
                .($log->model ?? '?').', '.($log->duration_ms ?? '?').' ms) ---</>');

            if ($log->is_clarification) {
                $this->line('  <fg=gray>twoja odpowiedz:</> '.$log->input);
            }

            $this->line(collect(explode("\n", json_encode(
                $log->raw_response,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            )))->map(fn (string $line): string => '  '.$line)->implode("\n"));

            if (filled($log->validation_errors)) {
                $this->line('  <fg=red>odrzucone przez walidacje:</>');

                foreach ($log->validation_errors as $field => $messages) {
                    foreach ((array) $messages as $message) {
                        $this->line('  - '.$field.': '.$message);
                    }
                }
            }

            if ($log->error) {
                $this->line('  <fg=red>blad zapytania:</> '.$log->error);
            }
        }

        $this->newLine();

        return self::SUCCESS;
    }

    /**
     * Dokladnie to, co lezy w kolumnie due_at - w UTC, bez upiekszania.
     * Rozjazd miedzy strefa uzytkownika i zapisem w bazie ma byc widoczny
     * na pierwszy rzut oka, bo tam mieszkaja bledy stref czasowych.
     */
    private function rawDueCell(Task $task): string
    {
        if ($task->due_at === null) {
            return '<fg=gray>NULL (zadanie bez terminu)</>';
        }

        return $task->due_at->format('Y-m-d H:i').' UTC'.($task->due_has_time
            ? '  <fg=gray>(godzina od uzytkownika)</>'
            : '  <fg=gray>(godzina techniczna - CLI jej nie pokazuje)</>');
    }
}
