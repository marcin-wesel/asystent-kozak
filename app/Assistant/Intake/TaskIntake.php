<?php

namespace App\Assistant\Intake;

use App\Assistant\Ai\TaskInterpreterAgent;
use App\Assistant\Dates\DueDateResolver;
use App\Assistant\Dates\DueSpec;
use App\Assistant\Dates\ResolvedDue;
use App\Assistant\Exceptions\InterpretationFailed;
use App\Assistant\Support\TitleNormalizer;
use App\Assistant\Validation\InterpretationValidator;
use App\Enums\TaskStatus;
use App\Models\AiInterpretation;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Throwable;

/**
 * Jedno wejscie dla wszystkich zrodel polecen.
 *
 * Dzis wolaja je komendy CLI i formularz w przegladarce. Kiedy dojdzie
 * skrzynka mailowa albo transkrypcja rozmowy telefonicznej, zawolaja to samo -
 * zmieni sie tylko wartosc $source. Caly lancuch decyzyjny (AI -> walidacja ->
 * przeliczenie terminu -> status) zostaje w jednym miejscu, wiec kazde nowe
 * zrodlo dziedziczy te same zabezpieczenia.
 */
class TaskIntake
{
    public function __construct(
        private readonly InterpretationValidator $validator,
        private readonly DueDateResolver $resolver,
        private readonly TitleNormalizer $titles,
    ) {}

    /**
     * Nowe polecenie - powstaje nowe zadanie.
     *
     * @param  string  $source  Skad przyszlo polecenie ('cli', 'web', 'mail'...).
     * @param  CarbonImmutable|null  $now  Punkt odniesienia dla terminow relatywnych.
     *
     * @throws InterpretationFailed Gdy w ogole nie udalo sie zapytac modelu.
     */
    public function capture(string $input, string $source = 'cli', ?CarbonImmutable $now = null): IntakeResult
    {
        $now ??= CarbonImmutable::now();

        $attempt = $this->interpret($input, $source, $now);

        $task = $this->newTaskFrom($input, $source, $attempt);

        $task->save();

        $attempt->log->fill([
            'task_id' => $task->id,
            'validation_errors' => $attempt->interpretation->errors ?: null,
            'resolved_due_at' => $attempt->due->dueAt,
        ])->save();

        return new IntakeResult($task, $attempt->log, $attempt->interpretation, $attempt->due);
    }

    /**
     * Odpowiedz na pytanie asystenta - istniejace zadanie zostaje poprawione.
     *
     * Model dostaje trzy wiadomosci: pierwotne polecenie, swoje wlasne pytanie
     * i odpowiedz uzytkownika. To prawdziwy dialog, nie sklejony napis -
     * dzieki temu interpretuje polecenie na nowo, a nie traktuje odpowiedzi
     * jako osobnego zadania.
     *
     * @throws InterpretationFailed Gdy w ogole nie udalo sie zapytac modelu.
     */
    public function clarify(Task $task, string $answer, ?CarbonImmutable $now = null): IntakeResult
    {
        $now ??= CarbonImmutable::now();

        $history = [
            new UserMessage($task->original_input),
            new AssistantMessage($task->clarifying_question ?? 'Nie zrozumialem terminu. Na kiedy go ustawic?'),
        ];

        $attempt = $this->interpret($answer, $task->source, $now, $history, isClarification: true);

        $this->applyClarification($task, $attempt);

        $task->save();

        $attempt->log->fill([
            'task_id' => $task->id,
            'validation_errors' => $attempt->interpretation->errors ?: null,
            'resolved_due_at' => $attempt->due->dueAt,
        ])->save();

        return new IntakeResult($task, $attempt->log, $attempt->interpretation, $attempt->due);
    }

    /**
     * Zapytanie do modelu plus walidacja i przeliczenie terminu. Wspolne dla
     * obu drog - zadne zrodlo ani zadna runda nie moze tego ominac.
     *
     * @param  list<UserMessage|AssistantMessage>  $history
     *
     * @throws InterpretationFailed
     */
    private function interpret(
        string $input,
        string $source,
        CarbonImmutable $now,
        array $history = [],
        bool $isClarification = false,
    ): InterpretationAttempt {
        $startedAt = microtime(true);

        $log = new AiInterpretation([
            'source' => $source,
            'is_clarification' => $isClarification,
            'input' => $input,
            'model' => config('assistant.ai.model'),
        ]);

        try {
            $response = $this->ask($input, $now, $history);
        } catch (Throwable $e) {
            // Zapytanie nie doszlo (brak klucza, timeout, model niedostepny).
            // Wpis w dzienniku zostaje, zeby bylo widac, co sie stalo.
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

        return new InterpretationAttempt($log, $interpretation, $due);
    }

    /**
     * @param  list<UserMessage|AssistantMessage>  $history
     */
    private function ask(string $input, CarbonImmutable $now, array $history): StructuredAgentResponse
    {
        $agent = new TaskInterpreterAgent($now);

        if ($history !== []) {
            $agent = $agent->withMessages($history);
        }

        /** @var StructuredAgentResponse $response */
        $response = $agent->prompt(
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
    private function newTaskFrom(string $input, string $source, InterpretationAttempt $attempt): Task
    {
        $task = new Task([
            'original_input' => $input,
            'source' => $source,
        ]);

        $interpretation = $attempt->interpretation;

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

        $task->fill([
            'title' => $title !== ''
                ? $title
                : Str::limit($input, config('assistant.title.max_length'), ''),
        ]);

        return $this->applyDue($task, $attempt);
    }

    /**
     * Zastosowanie wyniku rundy doprecyzowania do istniejacego zadania.
     *
     * Rozni sie od pierwszego zrozumienia dwiema zasadami bezpieczenstwa:
     * odpowiedz uzytkownika nigdy nie staje sie tytulem (to fragment
     * informacji, nie nazwa zadania), a nieudana runda nie kasuje tego,
     * co bylo juz ustalone.
     */
    private function applyClarification(Task $task, InterpretationAttempt $attempt): void
    {
        $interpretation = $attempt->interpretation;

        if (! $interpretation->passed) {
            $task->fill([
                'review_reason' => 'Nie zrozumialem odpowiedzi modelu na doprecyzowanie. '
                    .$interpretation->errorSummary(),
                'clarifying_question' => 'Spróbuj napisać termin inaczej - na przykład "28 lutego o 15".',
            ]);

            return;
        }

        // Tytul aktualizujemy tylko wtedy, gdy model faktycznie go zmienil
        // na podstawie odpowiedzi. Pusty albo rowny odpowiedzi uzytkownika
        // zostawiamy w spokoju.
        $title = $this->titles->normalize($interpretation->title);

        if ($title !== '') {
            $task->fill(['title' => $title]);
        }

        $this->applyDue($task, $attempt);
    }

    /**
     * Wspolne dla obu drog: zapisanie terminu i wynikajacego z niego statusu.
     */
    private function applyDue(Task $task, InterpretationAttempt $attempt): Task
    {
        $interpretation = $attempt->interpretation;
        $due = $attempt->due;

        // Model wskazal termin, ale nie da sie go wyliczyc - najczesciej data,
        // ktorej nie ma w kalendarzu. Bledna data NIE wchodzi do bazy.
        if ($due->isUnresolvable()) {
            return $task->fill([
                'due_at' => null,
                'due_has_time' => false,
                'status' => TaskStatus::NeedsReview,
                'review_reason' => $due->problem,
                // Gdy model sam sformulowal watpliwosc, jego pytanie jest
                // zwykle lepsze od naszego ogolnego - zna kontekst polecenia.
                'clarifying_question' => $interpretation->note
                    ?? 'Na kiedy mam ustawic termin?',
            ]);
        }

        $task->fill([
            'due_at' => $due->dueAt,
            'due_has_time' => $due->hasTime,
        ]);

        // Termin policzony poprawnie, ale model sam zglasza watpliwosc.
        // Zadanie zostaje z terminem, tylko oznaczone do przejrzenia.
        if ($interpretation->isUncertain()) {
            return $task->fill([
                'status' => TaskStatus::NeedsReview,
                'review_reason' => $interpretation->note
                    ?? 'Model nie byl pewny interpretacji tego polecenia.',
                'clarifying_question' => $interpretation->note,
            ]);
        }

        // Wszystko sie zgadza - zadanie jest gotowe, a slady watpliwosci
        // czyscimy, zeby interfejs nie pokazywal pytania, na ktore juz
        // odpowiedziano.
        return $task->fill([
            'status' => TaskStatus::Open,
            'review_reason' => null,
            'clarifying_question' => null,
        ]);
    }

    private function elapsed(float $startedAt): int
    {
        return (int) round((microtime(true) - $startedAt) * 1000);
    }
}
