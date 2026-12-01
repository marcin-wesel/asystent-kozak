<?php

use App\Assistant\Ai\TaskInterpreterAgent;
use App\Enums\TaskStatus;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * Testy warstwy terminalowej: czy komendy robia to, co obiecuja, i czy kod
 * wyjscia da sie uzyc w skrypcie.
 */
beforeEach(function () {
    // wtorek 1 grudnia 2026, 10:00 w Tokio
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-01 10:00', 'Asia/Tokyo'));
});

afterEach(function () {
    Carbon::setTestNow();
});

it('task:add zapisuje zadanie i pokazuje je uzytkownikowi', function () {
    TaskInterpreterAgent::fake([[
        'title' => 'Zapłacić za prąd',
        'due' => ['anchor' => 'tomorrow', 'part_of_day' => 'morning'],
        'confidence' => 'high',
    ]]);

    $this->artisan('task:add', ['polecenie' => ['jutro', 'rano', 'zapłacić', 'za', 'prąd']])
        ->expectsOutputToContain('Zapłacić za prąd')
        ->assertSuccessful();

    expect(Task::sole()->dueAtLocal()->format('Y-m-d H:i'))->toBe('2026-12-02 08:00');
});

it('task:add zwraca inny kod wyjscia, gdy zadanie wymaga weryfikacji', function () {
    TaskInterpreterAgent::fake([[
        'title' => 'Spotkanie',
        'due' => ['anchor' => 'absolute', 'date' => '2027-02-31', 'time' => '15:00'],
        'confidence' => 'high',
    ]]);

    // kod != 0 pozwala skryptowi zauwazyc, ze zadanie nie jest gotowe
    $this->artisan('task:add', ['polecenie' => ['spotkanie 31 lutego o 15']])
        ->expectsOutputToContain('nie istnieje')
        ->assertExitCode(2);

    expect(Task::sole()->due_at)->toBeNull();
});

it('task:add --raw pokazuje surowa odpowiedz modelu', function () {
    TaskInterpreterAgent::fake([[
        'title' => 'Kupić mleko',
        'due' => null,
        'confidence' => 'high',
    ]]);

    $this->artisan('task:add', ['polecenie' => ['kup mleko'], '--raw' => true])
        ->expectsOutputToContain('"title": "Kupić mleko"')
        ->assertSuccessful();
});

it('task:add bez dzialajacego modelu nie tworzy zadania i mowi dlaczego', function () {
    TaskInterpreterAgent::fake(function (): never {
        throw new RuntimeException('401 Unauthorized');
    });

    $this->artisan('task:add', ['polecenie' => ['kup mleko']])
        ->expectsOutputToContain('NIE zostalo zapisane')
        ->expectsOutputToContain('kup mleko')
        ->assertFailed();

    expect(Task::count())->toBe(0);
});

it('task:list sortuje po terminie i zostawia zadania bez terminu na koncu', function () {
    Task::create([
        'title' => 'Bez terminu',
        'original_input' => 'x',
    ]);
    Task::create([
        'title' => 'Pozniejsze',
        'original_input' => 'x',
        'due_at' => now()->addWeek(),
    ]);
    Task::create([
        'title' => 'Najpilniejsze',
        'original_input' => 'x',
        'due_at' => now()->addHour(),
    ]);

    $this->artisan('task:list')->assertSuccessful();

    // kolejnosc sprawdzamy na zapytaniu, zeby test nie zalezal od ramki tabeli
    expect(Task::byDueDate()->pluck('title')->all())
        ->toBe(['Najpilniejsze', 'Pozniejsze', 'Bez terminu']);
});

it('task:list domyslnie ukrywa zrobione, a --all je pokazuje', function () {
    $done = Task::create(['title' => 'Zrobione', 'original_input' => 'x']);
    $done->markDone();

    Task::create(['title' => 'Otwarte', 'original_input' => 'x']);

    $this->artisan('task:list')
        ->expectsOutputToContain('Otwarte')
        ->doesntExpectOutputToContain('Zrobione')
        ->assertSuccessful();

    $this->artisan('task:list', ['--all' => true])
        ->expectsOutputToContain('Zrobione')
        ->assertSuccessful();
});

it('task:list --review pokazuje tylko zadania do weryfikacji', function () {
    Task::create(['title' => 'Otwarte', 'original_input' => 'x']);
    Task::create([
        'title' => 'Watpliwe',
        'original_input' => 'x',
        'status' => TaskStatus::NeedsReview,
        'review_reason' => 'bo tak',
    ]);

    $this->artisan('task:list', ['--review' => true])
        ->expectsOutputToContain('Watpliwe')
        ->doesntExpectOutputToContain('Otwarte')
        ->assertSuccessful();
});

it('task:done odhacza zadanie', function () {
    $task = Task::create(['title' => 'Kupić mleko', 'original_input' => 'x']);

    $this->artisan('task:done', ['id' => [$task->id]])
        ->expectsOutputToContain('zrobione')
        ->assertSuccessful();

    expect($task->refresh()->status)->toBe(TaskStatus::Done)
        ->and($task->completed_at)->not->toBeNull();
});

it('task:done zglasza blad przy nieistniejacym numerze', function () {
    $this->artisan('task:done', ['id' => [404]])
        ->expectsOutputToContain('nie ma zadania')
        ->assertFailed();
});

it('task:show pokazuje zapis w UTC obok terminu w strefie uzytkownika', function () {
    TaskInterpreterAgent::fake([[
        'title' => 'Zapłacić za prąd',
        'due' => ['anchor' => 'tomorrow', 'part_of_day' => 'morning'],
        'confidence' => 'high',
    ]]);

    $this->artisan('task:add', ['polecenie' => ['jutro rano zapłacić za prąd']])->assertSuccessful();

    $this->artisan('task:show', ['id' => Task::sole()->id])
        ->expectsOutputToContain('2 grudnia 08:00')     // strefa uzytkownika
        ->expectsOutputToContain('2026-12-01 23:00 UTC') // zapis w bazie
        ->assertSuccessful();
});

it('task:log pokazuje wpisy, po ktorych nie powstalo zadanie', function () {
    TaskInterpreterAgent::fake(function (): never {
        throw new RuntimeException('timeout');
    });

    $this->artisan('task:add', ['polecenie' => ['kup mleko']])->assertFailed();

    $this->artisan('task:log', ['--problems' => true])
        ->expectsOutputToContain('blad zapytania')
        ->assertSuccessful();
});

it('pokazuje odleglosc terminu bez godziny licząc od doby do doby', function () {
    // termin za dokladnie dwa tygodnie, godzina techniczna 9:00
    Task::create([
        'title' => 'Kupić prezent',
        'original_input' => 'x',
        'due_at' => CarbonImmutable::parse('2026-12-15 09:00', 'Asia/Tokyo')->utc(),
        'due_has_time' => false,
    ]);

    // o 13:06 roznica to 13 dni 20 godzin; bez liczenia od doby do doby
    // Carbon uciałby to do "za 1 tydzien"
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-01 13:06', 'Asia/Tokyo'));

    $this->artisan('task:list')
        ->expectsOutputToContain('za 2 tygodnie')
        ->assertSuccessful();
});

it('mowi "za ile" a nie "ile po" - termin z godzina i bez', function () {
    Task::create([
        'title' => 'Z godzina',
        'original_input' => 'x',
        'due_at' => CarbonImmutable::parse('2026-12-04 17:00', 'Asia/Tokyo')->utc(),
        'due_has_time' => true,
    ]);
    Task::create([
        'title' => 'Bez godziny',
        'original_input' => 'x',
        'due_at' => CarbonImmutable::parse('2026-12-04 09:00', 'Asia/Tokyo')->utc(),
        'due_has_time' => false,
    ]);

    $this->artisan('task:list')
        ->expectsOutputToContain('za 3 dni')
        ->doesntExpectOutputToContain('dni po')
        ->assertSuccessful();
});
