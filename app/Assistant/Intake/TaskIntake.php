<?php

namespace App\Assistant\Intake;

use App\Assistant\Ai\TaskInterpreterAgent;
use App\Assistant\Dates\DueDateResolver;
use App\Assistant\Dates\DueSpec;
use App\Assistant\Dates\ResolvedDue;
use App\Assistant\Exceptions\InterpretationFailed;
use App\Assistant\Support\TitleNormalizer;
use App\Assistant\Validation\InterpretationValidator;
use App\Assistant\Validation\ValidatedInterpretation;
use App\Enums\TaskStatus;
use App\Models\AiInterpretation;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Throwable;

/**
 * Jedno wejscie dla wszystkich zrodel polecen.
 *
 * Dzis wola je komenda CLI. Kiedy dojdzie skrzynka mailowa, webhook albo
 * transkrypcja rozmowy telefonicznej, zawolaja dokladnie to samo - zmieni
 * sie tylko wartosc $source. Caly lancuch decyzyjny (AI -> walidacja ->
 * przeliczenie terminu -> status) zostaje w jednym miejscu, wiec kazde
 * nowe zrodlo dziedziczy te same zabezpieczenia.
 */
class TaskIntake
{
    public function __construct(
        private readonly InterpretationValidator $validator,
        private readonly DueDateResolver $resolver,
        private readonly TitleNormalizer $titles,
    ) {}

    /**
     * @param  string  $source  Skad przyszlo polecenie ('cli', 'mail', 'phone'...).
     * @param  CarbonImmutable|null  $now  Punkt odniesienia dla terminow relatywnych.
     *
     * @throws InterpretationFailed Gdy w ogole nie udalo sie zapytac modelu.
     */
    public function capture(string $input, string $source = 'cli', ?CarbonImmutable $now = null): IntakeResult
    {
        $now ??= CarbonImmutable::now();
        $startedAt = microtime(true);

        $log = new AiInterpretation([
            'source' => $source,
            'input' => $input,
            'model' => config('assistant.ai.model'),
        ]);

        try {
            $response = $this->ask($input, $now);
        } catch (Throwable $e) {
            // Zapytanie nie doszlo (brak klucza, timeout, model niedostepny).
            // Nie tworzymy zadania - nie znamy nawet tytulu - ale wpis
            // w dzienniku zostaje, zeby bylo widac, co sie stalo.
            $log->fill([
                'error' => $e->getMessage(),
                'duration_ms' => $this->elapsed($startedAt),
            ])->save();

            throw new InterpretationFailed($input, $e);
        }

        $raw = $response->toArray();

        $log->fill([
            'provider' => $response->meta->provider,
            'model' => $response->meta->model ?? config('assistant.ai.model'),
            'raw_response' => $raw,
            'duration_ms' => $this->elapsed($startedAt),
        ]);

        $interpretation = $this->validator->validate($raw);

        $due = $interpretation->passed
            ? $this->resolver->resolve(
                $interpretation->due !== null ? DueSpec::fromArray($interpretation->due) : null,
                $now,
            )
            : ResolvedDue::none();

        $task = $this->buildTask($input, $source, $interpretation, $due);

        $task->save();

        $log->fill([
            'task_id' => $task->id,
            'validation_errors' => $interpretation->errors ?: null,
            'resolved_due_at' => $due->dueAt,
        ])->save();

        return new IntakeResult($task, $log, $interpretation, $due);
    }

    private function ask(string $input, CarbonImmutable $now): StructuredAgentResponse
    {
        /** @var StructuredAgentResponse $response */
        $response = (new TaskInterpreterAgent($now))->prompt(
            $input,
            model: config('assistant.ai.model'),
            timeout: config('assistant.ai.timeout'),
        );

        return $response;
    }

    /**
     * Tu podejmowana jest jedyna decyzja, ktora ma znaczenie dla uzytkownika:
     * czy zadanie jest gotowe, czy wymaga jego oka. Zadne z rozgalezien nie
     * zapisuje terminu, ktorego nie dalo sie wyliczyc.
     */
    private function buildTask(
        string $input,
        string $source,
        ValidatedInterpretation $interpretation,
        ResolvedDue $due,
    ): Task {
        $task = new Task([
            'original_input' => $input,
            'source' => $source,
        ]);

        // 1. Odpowiedz modelu nie przeszla walidacji. Zadanie i tak powstaje -
        //    polecenie uzytkownika nie moze zniknac - ale z tytulem przepisanym
        //    doslownie z wejscia i bez cienia wymyslonego terminu.
        if (! $interpretation->passed) {
            return $task->fill([
                'title' => Str::limit($input, config('assistant.title.max_length'), ''),
                'due_at' => null,
                'due_has_time' => false,
                'status' => TaskStatus::NeedsReview,
                'review_reason' => 'Nie zrozumialem odpowiedzi modelu. '.$interpretation->errorSummary(),
                'clarifying_question' => 'Zapisalem Twoje polecenie doslownie. Jak mam je rozumiec?',
            ]);
        }

        $title = $this->titles->normalize($interpretation->title);

        if ($title === '') {
            $title = Str::limit($input, config('assistant.title.max_length'), '');
        }

        $task->fill(['title' => $title]);

        // 2. Model wskazal termin, ale nie da sie go wyliczyc - najczesciej
        //    data, ktorej nie ma w kalendarzu. Bledna data NIE wchodzi do bazy.
        if ($due->isUnresolvable()) {
            return $task->fill([
                'due_at' => null,
                'due_has_time' => false,
                'status' => TaskStatus::NeedsReview,
                'review_reason' => $due->problem,
                // Gdy model sam sformulowal watpliwosc, jego pytanie jest
                // zwykle lepsze od naszego ogolnego - zna kontekst polecenia.
                // Dlatego pytamy jego slowami, a powod techniczny zostaje
                // w review_reason.
                'clarifying_question' => $interpretation->note
                    ?? 'Na kiedy mam ustawic termin?',
            ]);
        }

        $task->fill([
            'due_at' => $due->dueAt,
            'due_has_time' => $due->hasTime,
        ]);

        // 3. Termin policzony poprawnie, ale model sam zglasza watpliwosc.
        //    Zadanie zostaje z terminem, tylko oznaczone do przejrzenia -
        //    z pytaniem modelu, jesli je sformulowal.
        if ($interpretation->isUncertain()) {
            return $task->fill([
                'status' => TaskStatus::NeedsReview,
                'review_reason' => $interpretation->note
                    ?? 'Model nie byl pewny interpretacji tego polecenia.',
                'clarifying_question' => $interpretation->note,
            ]);
        }

        return $task->fill(['status' => TaskStatus::Open]);
    }

    private function elapsed(float $startedAt): int
    {
        return (int) round((microtime(true) - $startedAt) * 1000);
    }
}
