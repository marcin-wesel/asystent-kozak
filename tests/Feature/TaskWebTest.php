<?php

use App\Assistant\Ai\TaskInterpreterAgent;
use App\Enums\TaskStatus;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Warstwa HTTP dla frontendu.
 *
 * Testy sprawdzaja to, co React faktycznie dostaje - w szczegolnosci gotowe
 * napisy terminow. Gdyby formatowanie przeniosło sie do JavaScriptu, liczyloby
 * sie w strefie przegladarki i te testy przestalyby cokolwiek chronic.
 */
beforeEach(function () {
    // wtorek 1 grudnia 2026, 10:00 w Tokio
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-01 10:00', 'Asia/Tokyo'));
});

afterEach(function () {
    Carbon::setTestNow();
});

it('strona glowna podaje zadania z gotowymi etykietami terminow', function () {
    Task::create([
        'title' => 'Zapłacić za prąd',
        'original_input' => 'jutro rano zapłacić za prąd',
        'due_at' => CarbonImmutable::parse('2026-12-02 08:00', 'Asia/Tokyo')->utc(),
        'due_has_time' => true,
    ]);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->component('Tasks')
        ->where('timezone', 'Asia/Tokyo')
        ->has('tasks', 1)
        ->where('tasks.0.title', 'Zapłacić za prąd')
        ->where('tasks.0.group', 'tomorrow')
        ->where('tasks.0.date_label', 'śr, 2 grudnia')
        ->where('tasks.0.time_label', '08:00')
        ->where('tasks.0.relative_label', 'za 22 godziny')
    );
});

it('nie podaje godziny, gdy uzytkownik jej nie podal', function () {
    Task::create([
        'title' => 'Kupić prezent',
        'original_input' => 'za dwa tygodnie kupić prezent',
        'due_at' => CarbonImmutable::parse('2026-12-15 09:00', 'Asia/Tokyo')->utc(),
        'due_has_time' => false,
    ]);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        // godzina techniczna nie wycieka do interfejsu
        ->where('tasks.0.time_label', null)
        ->where('tasks.0.relative_label', 'za 2 tygodnie')
    );
});

it('przypisuje zadania do grup, w ktorych czlowiek o nich mysli', function () {
    $cases = [
        'overdue' => CarbonImmutable::parse('2026-11-28 09:00', 'Asia/Tokyo'),
        'today' => CarbonImmutable::parse('2026-12-01 18:00', 'Asia/Tokyo'),
        'tomorrow' => CarbonImmutable::parse('2026-12-02 09:00', 'Asia/Tokyo'),
        'upcoming' => CarbonImmutable::parse('2026-12-20 09:00', 'Asia/Tokyo'),
    ];

    foreach ($cases as $group => $due) {
        Task::create([
            'title' => $group,
            'original_input' => 'x',
            'due_at' => $due->utc(),
            'due_has_time' => true,
        ]);
    }

    Task::create(['title' => 'someday', 'original_input' => 'x']);

    $response = $this->get('/');

    foreach ([...array_keys($cases), 'someday'] as $group) {
        $response->assertInertia(fn (Assert $page) => $page
            ->where(
                'tasks',
                fn ($tasks) => collect($tasks)->firstWhere('title', $group)['group'] === $group,
            )
        );
    }
});

it('zadanie zrobione trafia do grupy zrobionych', function () {
    $task = Task::create(['title' => 'Kupić mleko', 'original_input' => 'x']);
    $task->markDone();

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('tasks.0.group', 'done')
        ->where('tasks.0.is_done', true)
    );
});

it('podaje powod weryfikacji i pytanie, zeby bylo co pokazac', function () {
    Task::create([
        'title' => 'Spotkanie',
        'original_input' => 'spotkanie 31 lutego o 15',
        'status' => TaskStatus::NeedsReview,
        'review_reason' => 'Data 2027-02-31 nie istnieje w kalendarzu.',
        'clarifying_question' => 'Na który dzień mam ustawić spotkanie?',
    ]);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('tasks.0.needs_review', true)
        ->where('tasks.0.has_due', false)
        ->where('tasks.0.review_reason', 'Data 2027-02-31 nie istnieje w kalendarzu.')
        ->where('tasks.0.clarifying_question', 'Na który dzień mam ustawić spotkanie?')
        // oryginalne polecenie widoczne w interfejsie, zeby bylo do czego wrocic
        ->where('tasks.0.original_input', 'spotkanie 31 lutego o 15')
    );
});

// --- dodawanie z przegladarki -------------------------------------------

it('dodaje zadanie ta sama droga, co terminal', function () {
    TaskInterpreterAgent::fake([[
        'title' => 'Zadzwonić do Kasi',
        'due' => ['anchor' => 'next_weekday', 'weekday' => 5],
        'confidence' => 'high',
    ]]);

    $this->post('/tasks', ['command' => 'przypomnij mi w piątek, żebym zadzwonił do Kasi'])
        ->assertRedirect();

    $task = Task::sole();

    expect($task->title)->toBe('Zadzwonić do Kasi')
        ->and($task->dueAtLocal()->format('Y-m-d H:i'))->toBe('2026-12-04 09:00')
        // zrodlo rozni polecenie z przegladarki od tego z terminala
        ->and($task->source)->toBe('web');
});

it('zapisuje zadanie do weryfikacji takze przy dodawaniu z przegladarki', function () {
    TaskInterpreterAgent::fake([[
        'title' => 'Spotkanie',
        'due' => ['anchor' => 'absolute', 'date' => '2027-02-31', 'time' => '15:00'],
        'confidence' => 'high',
    ]]);

    $this->post('/tasks', ['command' => 'spotkanie 31 lutego o 15'])->assertRedirect();

    $task = Task::sole();

    expect($task->due_at)->toBeNull()
        ->and($task->status)->toBe(TaskStatus::NeedsReview);
});

it('odrzuca puste polecenie bez wolania modelu', function () {
    TaskInterpreterAgent::fake()->preventStrayPrompts();

    $this->post('/tasks', ['command' => ''])
        ->assertSessionHasErrors('command');

    expect(Task::count())->toBe(0);
});

it('oddaje polecenie z powrotem, gdy model jest nieosiagalny', function () {
    TaskInterpreterAgent::fake(function (): never {
        throw new RuntimeException('401 Unauthorized');
    });

    $this->post('/tasks', ['command' => 'kup mleko'])
        ->assertSessionHasErrors('command')
        // polecenie wraca do formularza, zeby nie pisac go od nowa
        ->assertSessionHasInput('command', 'kup mleko');

    expect(Task::count())->toBe(0);
});

// --- odhaczanie ---------------------------------------------------------

it('odhacza i przywraca zadanie tym samym przyciskiem', function () {
    $task = Task::create(['title' => 'Kupić mleko', 'original_input' => 'x']);

    $this->patch("/tasks/{$task->id}/toggle")->assertRedirect();

    expect($task->refresh()->status)->toBe(TaskStatus::Done)
        ->and($task->completed_at)->not->toBeNull();

    $this->patch("/tasks/{$task->id}/toggle")->assertRedirect();

    expect($task->refresh()->status)->toBe(TaskStatus::Open)
        ->and($task->completed_at)->toBeNull();
});

it('przywraca zadanie do stanu otwartego, a nie do weryfikacji', function () {
    // Zadanie bylo do weryfikacji, czlowiek je obejrzal i odhaczyl.
    // Cofniecie nie powinno go znowu zglaszac do weryfikacji.
    $task = Task::create([
        'title' => 'Spotkanie',
        'original_input' => 'x',
        'status' => TaskStatus::NeedsReview,
        'review_reason' => 'bo tak',
    ]);

    $this->patch("/tasks/{$task->id}/toggle");
    $this->patch("/tasks/{$task->id}/toggle");

    expect($task->refresh()->status)->toBe(TaskStatus::Open);
});

it('usuwa zadanie', function () {
    $task = Task::create(['title' => 'Kupić mleko', 'original_input' => 'x']);

    $this->delete("/tasks/{$task->id}")->assertRedirect();

    expect(Task::count())->toBe(0);
});

it('zwraca 404 dla zadania, ktorego nie ma', function () {
    $this->patch('/tasks/404/toggle')->assertNotFound();
    $this->delete('/tasks/404')->assertNotFound();
});
