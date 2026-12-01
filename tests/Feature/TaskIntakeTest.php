<?php

use App\Assistant\Ai\TaskInterpreterAgent;
use App\Assistant\Exceptions\InterpretationFailed;
use App\Assistant\Intake\TaskIntake;
use App\Enums\TaskStatus;
use App\Models\AiInterpretation;
use App\Models\Task;
use Carbon\CarbonImmutable;

/**
 * Testy calego lancucha: odpowiedz AI -> walidacja -> przeliczenie terminu
 * -> zapis. Zadne z nich nie wola prawdziwego modelu - odpowiedzi sa
 * zafake'owane, wiec testy sa szybkie, darmowe i powtarzalne, a przy tym
 * sprawdzaja to, co faktycznie trzeba sprawdzic: jak aplikacja zachowa sie
 * przy KAZDEJ odpowiedzi, takze przy zlej.
 */

/** Odpowiedz modelu podstawiona pod nastepne zapytanie. */
function aiReturns(array $structured): void
{
    TaskInterpreterAgent::fake([$structured]);
}

function capture(string $input, ?string $now = null, string $source = 'cli')
{
    return app(TaskIntake::class)->capture(
        $input,
        $source,
        $now !== null ? CarbonImmutable::parse($now, 'Asia/Tokyo') : null,
    );
}

function localDueOf(Task $task): ?string
{
    return $task->dueAtLocal()?->format('Y-m-d H:i');
}

// --- sciezka szczesliwa -------------------------------------------------

it('zamienia polecenie z terminem na zadanie gotowe do zrobienia', function () {
    aiReturns([
        'title' => 'Zadzwonić do Kasi',
        'due' => ['anchor' => 'next_weekday', 'weekday' => 5],
        'confidence' => 'high',
        'note' => null,
    ]);

    // wtorek 1 grudnia 2026
    $result = capture('przypomnij mi w piątek, żebym zadzwonił do Kasi', '2026-12-01 10:00');

    expect($result->task->title)->toBe('Zadzwonić do Kasi')
        ->and(localDueOf($result->task))->toBe('2026-12-04 09:00')
        ->and($result->task->status)->toBe(TaskStatus::Open)
        ->and($result->task->review_reason)->toBeNull()
        ->and($result->task->original_input)->toBe('przypomnij mi w piątek, żebym zadzwonił do Kasi');
});

it('rozumie "w piatek" powiedziane w piatek jako dzisiaj, gdy godzina nie minela', function () {
    aiReturns([
        'title' => 'Zadzwonić do Kasi',
        'due' => ['anchor' => 'next_weekday', 'weekday' => 5, 'part_of_day' => 'after_work'],
        'confidence' => 'high',
    ]);

    // piatek 4 grudnia, 9:00 - do 17:00 jeszcze daleko
    $result = capture('w piątek po pracy zadzwonić do Kasi', '2026-12-04 09:00');

    expect(localDueOf($result->task))->toBe('2026-12-04 17:00')
        ->and($result->task->status)->toBe(TaskStatus::Open);
});

it('rozumie "w piatek" powiedziane w piatek wieczorem jako piatek za tydzien', function () {
    aiReturns([
        'title' => 'Zadzwonić do Kasi',
        'due' => ['anchor' => 'next_weekday', 'weekday' => 5, 'part_of_day' => 'after_work'],
        'confidence' => 'high',
    ]);

    // piatek 4 grudnia, 22:00 - 17:00 juz bylo
    $result = capture('w piątek po pracy zadzwonić do Kasi', '2026-12-04 22:00');

    expect(localDueOf($result->task))->toBe('2026-12-11 17:00');
});

it('tlumaczy pore dnia na godzine z konfiguracji uzytkownika', function () {
    aiReturns([
        'title' => 'Zapłacić za prąd',
        'due' => ['anchor' => 'tomorrow', 'part_of_day' => 'morning'],
        'confidence' => 'high',
    ]);

    $result = capture('jutro rano zapłacić za prąd', '2026-12-01 20:00');

    expect(localDueOf($result->task))->toBe('2026-12-02 08:00')
        ->and($result->task->due_has_time)->toBeTrue()
        // w bazie UTC - 8:00 w Tokio to poprzedni dzien o 23:00
        ->and($result->task->due_at->format('Y-m-d H:i'))->toBe('2026-12-01 23:00');
});

// --- zadanie bez terminu ------------------------------------------------

it('nie wymysla daty dla zadania bez terminu', function () {
    aiReturns([
        'title' => 'Zadzwonić do hydraulika',
        'due' => null,
        'confidence' => 'high',
    ]);

    $result = capture('zadzwonić do hydraulika', '2026-12-01 10:00');

    expect($result->task->due_at)->toBeNull()
        ->and($result->task->due_has_time)->toBeFalse()
        // brak terminu to poprawny stan, a nie powod do weryfikacji
        ->and($result->task->status)->toBe(TaskStatus::Open)
        ->and($result->task->review_reason)->toBeNull();
});

// --- data niemozliwa ----------------------------------------------------

it('nie zapisuje daty, ktorej nie ma w kalendarzu', function () {
    aiReturns([
        'title' => 'Spotkanie',
        'due' => ['anchor' => 'absolute', 'date' => '2027-02-31', 'time' => '15:00'],
        'confidence' => 'high',
    ]);

    $result = capture('spotkanie 31 lutego o 15', '2026-12-01 10:00');

    expect($result->task->due_at)->toBeNull()
        ->and($result->task->status)->toBe(TaskStatus::NeedsReview)
        ->and($result->task->review_reason)->toContain('2027-02-31')
        ->and($result->task->review_reason)->toContain('nie istnieje')
        ->and($result->task->clarifying_question)->not->toBeNull()
        // zadanie nie przepada - tytul i oryginalne polecenie zostaja
        ->and($result->task->title)->toBe('Spotkanie')
        ->and($result->task->original_input)->toBe('spotkanie 31 lutego o 15');
});

it('nie pozwala modelowi po cichu poprawic niemozliwej daty na istniejaca', function () {
    // Gdyby model "pomogl" i zwrocil 28 lutego, data bylaby POPRAWNA
    // technicznie, ale nie ta, ktora podal uzytkownik. Ten test pilnuje,
    // ze przy dacie nieistniejacej aplikacja pyta, a nie zgaduje.
    aiReturns([
        'title' => 'Spotkanie',
        'due' => ['anchor' => 'absolute', 'date' => '2027-02-31'],
        'confidence' => 'high',
    ]);

    $result = capture('spotkanie 31 lutego', '2026-12-01 10:00');

    expect(Task::whereNotNull('due_at')->count())->toBe(0)
        ->and($result->task->needsReview())->toBeTrue();
});

// --- bledne odpowiedzi modelu -------------------------------------------

it('przyjmuje polecenie, gdy model nie zwroci tytulu', function () {
    aiReturns([
        'due' => ['anchor' => 'tomorrow'],
        'confidence' => 'high',
    ]);

    $result = capture('kup mleko jutro', '2026-12-01 10:00');

    expect($result->task->status)->toBe(TaskStatus::NeedsReview)
        // tytul przepisany doslownie z polecenia - nic nie ginie
        ->and($result->task->title)->toBe('kup mleko jutro')
        ->and($result->task->due_at)->toBeNull()
        ->and($result->task->review_reason)->toContain('tytulu');
});

it('odrzuca nieznany rodzaj odniesienia do czasu', function () {
    aiReturns([
        'title' => 'Kupić mleko',
        'due' => ['anchor' => 'kiedys_tam'],
        'confidence' => 'high',
    ]);

    $result = capture('kup mleko kiedyś', '2026-12-01 10:00');

    expect($result->task->status)->toBe(TaskStatus::NeedsReview)
        ->and($result->task->due_at)->toBeNull()
        ->and($result->interpretation->validation_errors)->toHaveKey('due.anchor');
});

it('odrzuca odpowiedz bez pola confidence', function () {
    aiReturns([
        'title' => 'Kupić mleko',
        'due' => null,
    ]);

    $result = capture('kup mleko', '2026-12-01 10:00');

    expect($result->task->status)->toBe(TaskStatus::NeedsReview)
        ->and($result->interpretation->validation_errors)->toHaveKey('confidence');
});

it('odrzuca dzien tygodnia poza zakresem', function () {
    aiReturns([
        'title' => 'Siłownia',
        'due' => ['anchor' => 'next_weekday', 'weekday' => 9],
        'confidence' => 'high',
    ]);

    $result = capture('siłownia w dziewiątek', '2026-12-01 10:00');

    expect($result->task->status)->toBe(TaskStatus::NeedsReview)
        ->and($result->interpretation->validation_errors)->toHaveKey('due.weekday');
});

it('ignoruje pola, ktorych model dolozyl od siebie', function () {
    aiReturns([
        'title' => 'Kupić mleko',
        'due' => null,
        'confidence' => 'high',
        'status' => 'done',          // probuje ustawic status
        'id' => 999,                 // probuje ustawic klucz glowny
        'review_reason' => 'bo tak', // probuje wpisac powod weryfikacji
    ]);

    $result = capture('kup mleko', '2026-12-01 10:00');

    expect($result->task->status)->toBe(TaskStatus::Open)
        ->and($result->task->id)->not->toBe(999)
        ->and($result->task->review_reason)->toBeNull();
});

// --- model zglasza niepewnosc -------------------------------------------

it('oznacza do weryfikacji, gdy model sam nie jest pewny', function () {
    aiReturns([
        'title' => 'Spotkanie z zespołem',
        'due' => ['anchor' => 'tomorrow'],
        'confidence' => 'low',
        'note' => 'Nie wiem, czy chodzi o jutro, czy o wtorek za tydzień.',
    ]);

    $result = capture('spotkanie jutro albo we wtorek', '2026-12-01 10:00');

    expect($result->task->status)->toBe(TaskStatus::NeedsReview)
        // termin ZOSTAJE - jest policzony poprawnie, tylko niepewny
        ->and(localDueOf($result->task))->toBe('2026-12-02 09:00')
        ->and($result->task->review_reason)->toBe('Nie wiem, czy chodzi o jutro, czy o wtorek za tydzień.')
        ->and($result->task->clarifying_question)->toBe('Nie wiem, czy chodzi o jutro, czy o wtorek za tydzień.');
});

// --- normalizacja tytulu ------------------------------------------------

it('obcina "przypomnij mi, zebym" takze wtedy, gdy model tego nie zrobil', function () {
    aiReturns([
        'title' => 'Przypomnij mi, żebym zadzwonił do Kasi.',
        'due' => null,
        'confidence' => 'high',
    ]);

    $result = capture('przypomnij mi, żebym zadzwonił do Kasi', '2026-12-01 10:00');

    expect($result->task->title)->toBe('Zadzwonił do Kasi');
});

// --- dziennik AI --------------------------------------------------------

it('zapisuje w dzienniku kazde zapytanie, takze odrzucone', function () {
    aiReturns(['due' => ['anchor' => 'tomorrow']]); // brak title i confidence

    $result = capture('coś tam jutro', '2026-12-01 10:00');

    $log = AiInterpretation::sole();

    expect($log->input)->toBe('coś tam jutro')
        ->and($log->raw_response)->toBe(['due' => ['anchor' => 'tomorrow']])
        ->and($log->validation_errors)->not->toBeEmpty()
        ->and($log->task_id)->toBe($result->task->id)
        ->and($log->wasClean())->toBeFalse()
        ->and($log->duration_ms)->not->toBeNull();
});

it('zapisuje w dzienniku takze zapytanie, ktore sie udalo', function () {
    aiReturns(['title' => 'Kupić mleko', 'due' => null, 'confidence' => 'high']);

    capture('kup mleko', '2026-12-01 10:00');

    expect(AiInterpretation::sole()->wasClean())->toBeTrue();
});

// --- awaria providera ---------------------------------------------------

it('nie tworzy zadania, gdy zapytanie do modelu w ogole nie doszlo', function () {
    TaskInterpreterAgent::fake(function (): never {
        throw new RuntimeException('401 Unauthorized - brak klucza API');
    });

    expect(fn () => capture('kup mleko', '2026-12-01 10:00'))
        ->toThrow(InterpretationFailed::class);

    // zadnego zadania - nie znamy nawet tytulu...
    expect(Task::count())->toBe(0);

    // ...ale slad po probie zostaje, razem z poleceniem uzytkownika
    $log = AiInterpretation::sole();

    expect($log->input)->toBe('kup mleko')
        ->and($log->error)->toContain('401 Unauthorized')
        ->and($log->task_id)->toBeNull();
});

// --- zrodlo polecenia ---------------------------------------------------

it('zapamietuje, skad przyszlo polecenie', function () {
    aiReturns(['title' => 'Odpisać na maila', 'due' => null, 'confidence' => 'high']);

    $result = capture('odpisz na maila od Kowalskiego', '2026-12-01 10:00', source: 'mail');

    expect($result->task->source)->toBe('mail')
        ->and($result->interpretation->source)->toBe('mail');
});

// --- jakosc pytania doprecyzowujacego ----------------------------------

it('pyta slowami modelu, gdy ten sam sformulowal watpliwosc', function () {
    aiReturns([
        'title' => 'Spotkać się',
        'due' => ['anchor' => 'absolute', 'date' => '2027-02-31', 'time' => '15:00'],
        'confidence' => 'low',
        'note' => 'Czy chodziło Ci o 31 lutego, mimo że taka data nie istnieje?',
    ]);

    $result = capture('spotkanie 31 lutego o 15', '2026-12-01 10:00');

    // pytanie od modelu zna kontekst polecenia, wiec jest lepsze od naszego
    expect($result->task->clarifying_question)
        ->toBe('Czy chodziło Ci o 31 lutego, mimo że taka data nie istnieje?')
        // powod techniczny nadal zapisany osobno
        ->and($result->task->review_reason)->toContain('nie istnieje')
        ->and($result->task->due_at)->toBeNull();
});

it('zadaje ogolne pytanie, gdy model nie podal zadnego', function () {
    aiReturns([
        'title' => 'Spotkanie',
        'due' => ['anchor' => 'absolute', 'date' => '2027-02-31'],
        'confidence' => 'high',
        'note' => null,
    ]);

    $result = capture('spotkanie 31 lutego', '2026-12-01 10:00');

    expect($result->task->clarifying_question)->toBe('Na kiedy mam ustawic termin?');
});

// --- zagajenie asystenta -----------------------------------------------

it('nie wpuszcza zagajenia do tytulu, nawet gdy model je przepisze', function () {
    // Imie bierzemy z konfiguracji, zeby test przezyl kazda zmiane nazwy.
    $name = config('assistant.name');

    // Model zignorowal prompt i zwrocil tytul z zagajeniem. Normalizator
    // w kodzie jest siatka bezpieczenstwa dokladnie na taki przypadek.
    aiReturns([
        'title' => "Hej {$name}, odebrać paczkę",
        'due' => ['anchor' => 'tomorrow', 'part_of_day' => 'after_work'],
        'confidence' => 'high',
    ]);

    $result = capture("hej {$name}, jutro po pracy odebrać paczkę", '2026-12-01 10:00');

    expect($result->task->title)->toBe('Odebrać paczkę')
        ->and(localDueOf($result->task))->toBe('2026-12-02 17:00')
        // oryginalne polecenie zachowuje zagajenie - to jest zapis tego,
        // co uzytkownik faktycznie powiedzial
        ->and($result->task->original_input)->toBe("hej {$name}, jutro po pracy odebrać paczkę");
});

it('zostawia imie w tytule, gdy zadanie dotyczy czlowieka', function () {
    $name = config('assistant.name');

    aiReturns([
        'title' => "Zadzwonić do {$name}a",
        'due' => ['anchor' => 'next_weekday', 'weekday' => 5],
        'confidence' => 'high',
    ]);

    $result = capture("hej {$name}, przypomnij mi w piątek o telefonie do {$name}a", '2026-12-01 10:00');

    expect($result->task->title)->toBe("Zadzwonić do {$name}a");
});
