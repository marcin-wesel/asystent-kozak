<?php

namespace App\Console\Commands;

use App\Models\AiInterpretation;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Dziennik wszystkich zapytan do modelu - takze tych, po ktorych nie powstalo
 * zadne zadanie. Wlasnie te wpisy sa najciekawsze przy poprawianiu promptu.
 */
class TaskLogCommand extends Command
{
    protected $signature = 'task:log
                            {--limit=20 : Ile ostatnich wpisow}
                            {--problems : Tylko wpisy z bledem lub odrzucone przez walidacje}';

    protected $description = 'Pokaz dziennik zapytan do AI';

    public function handle(): int
    {
        $logs = AiInterpretation::query()
            ->when($this->option('problems'), fn ($q) => $q
                ->whereNotNull('error')
                ->orWhereNotNull('validation_errors'))
            ->latest('id')
            ->limit((int) $this->option('limit'))
            ->get();

        if ($logs->isEmpty()) {
            $this->newLine();
            $this->line('  <fg=gray>Dziennik jest pusty.</>');
            $this->newLine();

            return self::SUCCESS;
        }

        $this->newLine();

        $this->table(
            ['#', 'Wejscie', 'Runda', 'Zadanie', 'Model', 'ms', 'Wynik'],
            $logs->map(fn (AiInterpretation $log): array => [
                $log->id,
                Str::limit($log->input, 36),
                $log->is_clarification
                    ? '<fg=cyan>doprecyzowanie</>'
                    : '<fg=gray>polecenie</>',
                $log->task_id ?? '<fg=red>brak</>',
                Str::limit((string) $log->model, 24),
                $log->duration_ms,
                $this->outcome($log),
            ])->all(),
        );

        return self::SUCCESS;
    }

    private function outcome(AiInterpretation $log): string
    {
        return match (true) {
            filled($log->error) => '<fg=red>blad zapytania</>',
            filled($log->validation_errors) => '<fg=yellow>walidacja odrzucila</>',
            default => '<fg=green>ok</>',
        };
    }
}
