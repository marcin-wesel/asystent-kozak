<?php

namespace App\Console\Commands;

use App\Assistant\Exceptions\InterpretationFailed;
use App\Assistant\Intake\TaskIntake;
use App\Console\Concerns\RendersTasks;
use App\Enums\TaskStatus;
use App\Models\AiInterpretation;
use App\Models\Task;
use Illuminate\Console\Command;

/**
 * Kryteria akceptacji jako komenda.
 *
 * Wola prawdziwy model przez OpenRouter - jedno zapytanie na polecenie -
 * i pokazuje tabele: polecenie, tytul, termin, status. Sluzy do sprawdzenia,
 * czy prompt dziala na zywo, bo testy automatyczne (zafake'owane) sprawdzaja
 * co innego: czy aplikacja poradzi sobie z kazda odpowiedzia modelu.
 */
class AssistantDemoCommand extends Command
{
    use RendersTasks;

    protected $signature = 'assistant:demo
                            {--fresh : Wyczysc zadania i dziennik przed demo}
                            {--raw : Pokaz surowe odpowiedzi modelu}';

    protected $description = 'Uruchom polecenia z kryteriow akceptacji na prawdziwym modelu';

    /**
     * Polecenia z kryteriow akceptacji - dokladnie w tym brzmieniu.
     *
     * {name} podstawia imie asystenta z konfiguracji, zeby zmiana imienia
     * nie wymagala ruszania tego pliku.
     */
    private const COMMANDS = [
        'przypomnij mi w piątek, żebym zadzwonił do Kasi',
        'jutro rano zapłacić za prąd',
        'w poniedziałek po pracy siłownia',
        'kupić prezent na urodziny mamy za dwa tygodnie',
        'zadzwonić do hydraulika',
        'spotkanie 31 lutego o 15',
        'hej {name}, jutro po pracy odebrać paczkę',
    ];

    /** @return list<string> */
    private function commands(): array
    {
        return array_map(
            fn (string $command): string => str_replace('{name}', config('assistant.name'), $command),
            self::COMMANDS,
        );
    }

    public function handle(TaskIntake $intake): int
    {
        if ($this->option('fresh')) {
            Task::query()->delete();
            AiInterpretation::query()->delete();
        }

        $this->newLine();
        $this->line('  Asystent: <options=bold>'.config('assistant.name').'</>');
        $this->line('  Model:  <options=bold>'.config('assistant.ai.model').'</>'
            .' <fg=gray>(provider: '.config('ai.default').')</>');
        $this->line('  Strefa: <options=bold>'.config('assistant.timezone').'</>'
            .' <fg=gray>(teraz: '.now()->setTimezone(config('assistant.timezone'))
                ->locale('pl')->isoFormat('dddd, D MMMM YYYY, HH:mm').')</>');
        $this->newLine();

        $rows = [];

        foreach ($this->commands() as $input) {
            $this->line('  <fg=gray>...</> '.$input);

            try {
                $result = $intake->capture($input);
            } catch (InterpretationFailed $e) {
                $this->newLine();
                $this->error('  '.$e->getMessage());
                $this->newLine();
                $this->line('  <fg=gray>Sprawdz OPENROUTER_API_KEY w .env.</>');
                $this->newLine();

                return self::FAILURE;
            }

            $rows[] = [
                $input,
                $result->task->title,
                $this->formatDue($result->task),
                $this->formatStatus($result->task),
            ];

            if ($this->option('raw')) {
                $this->line('      <fg=gray>'.json_encode(
                    $result->interpretation->raw_response,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                ).'</>');
            }
        }

        $this->newLine();
        $this->table(['Polecenie', 'Tytul', 'Termin', 'Status'], $rows);

        $review = Task::where('status', TaskStatus::NeedsReview)->get();

        foreach ($review as $task) {
            $this->line('  <fg=yellow>#'.$task->id.' do weryfikacji:</> '.$task->review_reason);

            if ($task->clarifying_question) {
                $this->line('  <fg=cyan>  pytanie:</> '.$task->clarifying_question);
            }
        }

        $this->newLine();

        return self::SUCCESS;
    }
}
