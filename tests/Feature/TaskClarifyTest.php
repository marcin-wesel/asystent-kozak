<?php

use App\Assistant\Ai\TaskInterpreterAgent;
use App\Assistant\Intake\TaskIntake;
use App\Enums\TaskStatus;
use App\Models\AiInterpretation;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * Domkniecie petli weryfikacji.
 *
 * Asystent zadal pytanie - uzytkownik odpowiada - zadanie zostaje poprawione.
 * Model dostaje trzy wiadomosci (polecenie, pytanie, odpowiedz), wiec musi
 * zinterpretowac PIERWOTNE polecenie na nowo, a nie potraktowac odpowiedzi
 * jako nowego zadania.
 */
beforeEach(function () {
    // wtorek 1 grudnia 2026, 10:00 w Tokio
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-01 10:00', 'Asia/Tokyo'));
});

afterEach(function () {
    Carbon::setTestNow();
});

/** Zadanie w stanie, w ktorym asystent o cos zapytal. */
function taskAwaitingAnswer(array $overrides = []): Task
{
    return Task::create([
        'title' => 'Spotkanie',
        'original_input' => 'spotkanie 31 lutego o 15',
        'status' => TaskStatus::NeedsReview,
        'review_reason' => 'Data 2027-02-31 nie istnieje w kalendarzu - luty 2027 nie ma 31 dni.',
        'clarifying_question' => '31 lutego nie jest poprawną datą — czy chodziło o inny dzień?',
        ...$overrides,
    ]);
}

it('poprawia zadanie po odpowiedzi i zdejmuje je z weryfikacji', function () {
    $task = taskAwaitingAnswer();

    TaskInterpreterAgent::fake([[
        'title' => 'Spotkanie',
        'due' => ['anchor' => 'absolute', 'date' => '2027-02-28', 'time' => '15:00'],
        'confidence' => 'high',
    ]]);

    app(TaskIntake::class)->clarify($task, 'chodziło o 28 lutego');

    $task->refresh();

    expect($task->status)->toBe(TaskStatus::Open)
        ->and($task->dueAtLocal()->format('Y-m-d H:i'))->toBe('2027-02-28 15:00')
        ->and($task->due_has_time)->toBeTrue()
        // slady watpliwosci zniknely, bo pytanie zostalo rozwiazane
        ->and($task->review_reason)->toBeNull()
        ->and($task->clarifying_question)->toBeNull();
});

it('nie tworzy nowego zadania, tylko poprawia istniejace', function () {
    $task = taskAwaitingAnswer();

    TaskInterpreterAgent::fake([[
        'title' => 'Spotkanie',
        'due' => ['anchor' => 'absolute', 'date' => '2027-02-28', 'time' => '15:00'],
        'confidence' => 'high',
    ]]);

    app(TaskIntake::class)->clarify($task, '28 lutego');

    expect(Task::count())->toBe(1)
        ->and(Task::sole()->id)->toBe($task->id)
        // pierwotne polecenie zostaje nietkniete - to do niego mozna wrocic
        ->and(Task::sole()->original_input)->toBe('spotkanie 31 lutego o 15');
});

it('wysyla modelowi caly dialog, nie samą odpowiedz', function () {
    $task = taskAwaitingAnswer();

    $seen = null;

    // Fake dostaje tylko ostatnia wiadomosc uzytkownika, wiec historie
    // sprawdzamy inaczej: gdyby jej nie bylo, model nie mialby z czego
    // odtworzyc tytulu ani pory dnia. Tu notujemy, co przyszlo jako prompt.
    TaskInterpreterAgent::fake(function (string $prompt) use (&$seen): array {
        $seen = $prompt;

        return [
            'title' => 'Spotkanie',
            'due' => ['anchor' => 'absolute', 'date' => '2027-02-28', 'time' => '15:00'],
            'confidence' => 'high',
        ];
    });

    app(TaskIntake::class)->clarify($task, '28 lutego');

    // Ostatnia wiadomosc to odpowiedz uzytkownika - polecenie i pytanie
    // ida jako historia rozmowy, nie sklejone w jeden napis.
    expect($seen)->toBe('28 lutego');
});

it('odpowiedz uzytkownika nigdy nie staje sie tytulem zadania', function () {
    $task = taskAwaitingAnswer();

    // Model zwraca pusty tytul - nie wolno go podmienic na "28 lutego",
    // bo to fragment informacji o terminie, a nie nazwa zadania.
    TaskInterpreterAgent::fake([[
        'title' => '',
        'due' => ['anchor' => 'absolute', 'date' => '2027-02-28', 'time' => '15:00'],
        'confidence' => 'high',
    ]]);

    app(TaskIntake::class)->clarify($task, '28 lutego');

    expect($task->refresh()->title)->toBe('Spotkanie');
});

it('zostawia zadanie w weryfikacji, gdy odpowiedz nadal nie wystarcza', function () {
    $task = taskAwaitingAnswer();

    TaskInterpreterAgent::fake([[
        'title' => 'Spotkanie',
        'due' => ['anchor' => 'absolute', 'date' => '2027-02-30'],
        'confidence' => 'low',
        'note' => '30 lutego też nie istnieje — podaj dzień z zakresu 1-28.',
    ]]);

    app(TaskIntake::class)->clarify($task, 'to 30 lutego');

    $task->refresh();

    expect($task->status)->toBe(TaskStatus::NeedsReview)
        ->and($task->due_at)->toBeNull()
        ->and($task->review_reason)->toContain('2027-02-30')
        // nowe pytanie, nie powtorzenie starego
        ->and($task->clarifying_question)->toBe('30 lutego też nie istnieje — podaj dzień z zakresu 1-28.');
});

it('nie kasuje ustalonego terminu, gdy odpowiedz modelu jest bledna', function () {
    // Zadanie bylo do weryfikacji, ale termin mialo policzony poprawnie
    // (model zglaszal tylko niepewnosc). Nieudana runda nie moze go stracic.
    $task = taskAwaitingAnswer([
        'due_at' => CarbonImmutable::parse('2026-12-10 15:00', 'Asia/Tokyo')->utc(),
        'due_has_time' => true,
        'review_reason' => 'Nie bylem pewny, czy chodzi o ten tydzien.',
    ]);

    TaskInterpreterAgent::fake([[
        // brak title i confidence - odpowiedz nie przejdzie walidacji
        'due' => ['anchor' => 'tomorrow'],
    ]]);

    app(TaskIntake::class)->clarify($task, 'yhm');

    $task->refresh();

    expect($task->dueAtLocal()->format('Y-m-d H:i'))->toBe('2026-12-10 15:00')
        ->and($task->title)->toBe('Spotkanie')
        ->and($task->status)->toBe(TaskStatus::NeedsReview)
        ->and($task->review_reason)->toContain('doprecyzowanie');
});

it('zapisuje runde doprecyzowania osobno w dzienniku', function () {
    $task = taskAwaitingAnswer();

    TaskInterpreterAgent::fake([[
        'title' => 'Spotkanie',
        'due' => ['anchor' => 'absolute', 'date' => '2027-02-28', 'time' => '15:00'],
        'confidence' => 'high',
    ]]);

    app(TaskIntake::class)->clarify($task, '28 lutego');

    $log = AiInterpretation::sole();

    expect($log->is_clarification)->toBeTrue()
        ->and($log->input)->toBe('28 lutego')
        ->and($log->task_id)->toBe($task->id)
        ->and($log->resolved_due_at)->not->toBeNull();
});

// --- przegladarka -------------------------------------------------------

it('pole odpowiedzi poprawia zadanie przez HTTP', function () {
    $task = taskAwaitingAnswer();

    TaskInterpreterAgent::fake([[
        'title' => 'Spotkanie',
        'due' => ['anchor' => 'absolute', 'date' => '2027-02-28', 'time' => '15:00'],
        'confidence' => 'high',
    ]]);

    $this->post("/tasks/{$task->id}/clarify", ['answer' => 'chodziło o 28 lutego'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($task->refresh()->status)->toBe(TaskStatus::Open);
});

it('nie wola modelu dla zadania, ktore nie czeka na weryfikacje', function () {
    $task = Task::create(['title' => 'Kupić mleko', 'original_input' => 'kup mleko']);

    TaskInterpreterAgent::fake()->preventStrayPrompts();

    $this->post("/tasks/{$task->id}/clarify", ['answer' => 'cokolwiek'])
        ->assertRedirect();

    expect(AiInterpretation::count())->toBe(0)
        ->and($task->refresh()->title)->toBe('Kupić mleko');
});

it('odrzuca pusta odpowiedz bez wolania modelu', function () {
    $task = taskAwaitingAnswer();

    TaskInterpreterAgent::fake()->preventStrayPrompts();

    $this->post("/tasks/{$task->id}/clarify", ['answer' => ''])
        ->assertSessionHasErrors('answer');

    expect(AiInterpretation::count())->toBe(0);
});

it('zglasza blad pod wlasciwym zadaniem, gdy model jest nieosiagalny', function () {
    $task = taskAwaitingAnswer();

    TaskInterpreterAgent::fake(function (): never {
        throw new RuntimeException('401 Unauthorized');
    });

    $this->post("/tasks/{$task->id}/clarify", ['answer' => '28 lutego'])
        // klucz bledu zawiera numer zadania, bo na stronie moze byc
        // kilka otwartych pytan naraz
        ->assertSessionHasErrors("clarify.{$task->id}");

    expect($task->refresh()->status)->toBe(TaskStatus::NeedsReview);
});

// --- terminal -----------------------------------------------------------

it('task:answer domyka dialog z terminala', function () {
    $task = taskAwaitingAnswer();

    TaskInterpreterAgent::fake([[
        'title' => 'Spotkanie',
        'due' => ['anchor' => 'absolute', 'date' => '2027-02-28', 'time' => '15:00'],
        'confidence' => 'high',
    ]]);

    $this->artisan('task:answer', ['id' => $task->id, 'odpowiedz' => ['chodziło', 'o', '28', 'lutego']])
        ->expectsOutputToContain('28 lutego 2027 15:00')
        ->assertSuccessful();

    expect($task->refresh()->status)->toBe(TaskStatus::Open);
});

it('task:answer zwraca inny kod, gdy zadanie nadal wymaga weryfikacji', function () {
    $task = taskAwaitingAnswer();

    TaskInterpreterAgent::fake([[
        'title' => 'Spotkanie',
        'due' => ['anchor' => 'absolute', 'date' => '2027-02-30'],
        'confidence' => 'low',
        'note' => 'Nadal niemożliwa data.',
    ]]);

    $this->artisan('task:answer', ['id' => $task->id, 'odpowiedz' => ['30 lutego']])
        ->expectsOutputToContain('nadal do weryfikacji')
        ->assertExitCode(2);
});

it('task:answer nie rusza zadania, ktore nie czeka na weryfikacje', function () {
    $task = Task::create(['title' => 'Kupić mleko', 'original_input' => 'kup mleko']);

    TaskInterpreterAgent::fake()->preventStrayPrompts();

    $this->artisan('task:answer', ['id' => $task->id, 'odpowiedz' => ['cokolwiek']])
        ->expectsOutputToContain('nie czeka na weryfikacje')
        ->assertExitCode(2);
});
