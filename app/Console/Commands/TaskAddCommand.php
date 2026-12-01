<?php

namespace App\Console\Commands;

use App\Assistant\Exceptions\InterpretationFailed;
use App\Assistant\Intake\IntakeResult;
use App\Assistant\Intake\TaskIntake;
use App\Console\Concerns\RendersTasks;
use Illuminate\Console\Command;

class TaskAddCommand extends Command
{
    use RendersTasks;

    protected $signature = 'task:add
                            {polecenie* : Polecenie w naturalnym jezyku}
                            {--source=cli : Zrodlo polecenia}
                            {--raw : Pokaz surowa odpowiedz modelu}';

    protected $description = 'Zamien polecenie w naturalnym jezyku na zadanie';

    public function handle(TaskIntake $intake): int
    {
        // Argument tablicowy, zeby dzialalo i w cudzyslowach, i bez nich.
        $input = implode(' ', $this->argument('polecenie'));

        $this->newLine();
        $this->line('  <fg=gray>polecenie:</> '.$input);

        try {
            $result = $intake->capture($input, $this->option('source'));
        } catch (InterpretationFailed $e) {
            return $this->reportFailure($e);
        }

        $this->renderResult($result);

        if ($this->option('raw')) {
            $this->renderRawResponse($result);
        }

        // Kod wyjscia rozni zadanie gotowe od zadania wymagajacego uwagi,
        // zeby dalo sie to sensownie uzyc w skrypcie.
        return $result->task->needsReview() ? self::INVALID : self::SUCCESS;
    }

    private function renderResult(IntakeResult $result): void
    {
        $task = $result->task;

        $this->newLine();
        $this->line('  <options=bold>#'.$task->id.'  '.$task->title.'</>');
        $this->line('  termin:  '.$this->formatDue($task));
        $this->line('  status:  '.$this->formatStatus($task));

        if ($task->review_reason) {
            $this->newLine();
            $this->line('  <fg=yellow>dlaczego do weryfikacji:</>');
            $this->line('  '.$task->review_reason);
        }

        if ($task->clarifying_question) {
            $this->newLine();
            $this->line('  <fg=cyan>pytanie:</> '.$task->clarifying_question);
        }

        $this->newLine();
    }

    private function renderRawResponse(IntakeResult $result): void
    {
        $this->line('  <fg=gray>surowa odpowiedz modelu ('.
            ($result->interpretation->model ?? '?').', '.
            ($result->interpretation->duration_ms ?? '?').' ms):</>');

        $this->line(collect(explode("\n", json_encode(
            $result->interpretation->raw_response,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        )))->map(fn (string $line): string => '  '.$line)->implode("\n"));

        if (filled($result->interpretation->validation_errors)) {
            $this->newLine();
            $this->line('  <fg=red>odrzucone przez walidacje:</>');

            foreach ($result->interpretation->validation_errors as $field => $messages) {
                foreach ((array) $messages as $message) {
                    $this->line('  - '.$field.': '.$message);
                }
            }
        }

        $this->newLine();
    }

    private function reportFailure(InterpretationFailed $e): int
    {
        $this->newLine();
        $this->error('  '.$e->getMessage());
        $this->newLine();
        $this->line('  Zadanie NIE zostalo zapisane - bez odpowiedzi modelu nie znam nawet jego tytulu.');
        $this->line('  Twoje polecenie: <options=bold>'.$e->input.'</>');
        $this->newLine();
        $this->line('  <fg=gray>Sprawdz OPENROUTER_API_KEY w .env oraz dziennik: php artisan task:log</>');
        $this->newLine();

        return self::FAILURE;
    }
}
