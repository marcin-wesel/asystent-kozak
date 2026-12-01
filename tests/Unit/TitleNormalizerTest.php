<?php

use App\Assistant\Support\TitleNormalizer;

/**
 * Tytul zadania to regula, ktora da sie zapisac w kodzie - wiec jest w kodzie,
 * deterministyczna i przetestowana, a nie zalezna od tego, czy model
 * posluchal promptu.
 */
function titles(): TitleNormalizer
{
    return new TitleNormalizer(
        maxLength: 40,
        assistantName: 'Stefan',
        wakeGreetings: ['hej', 'hey', 'ok', 'cześć'],
    );
}

it('obcina zwroty, ktore nie naleza do nazwy zadania', function (string $input, string $expected) {
    expect(titles()->normalize($input))->toBe($expected);
})->with([
    ['Przypomnij mi, żebym zadzwonił do Kasi', 'Zadzwonił do Kasi'],
    ['przypomnij mi zebym kupil mleko', 'Kupil mleko'],
    ['Przypomnij mi o wizycie u dentysty', 'Wizycie u dentysty'],
    ['Pamiętaj, żebym zapłacił za prąd', 'Zapłacił za prąd'],
    ['Muszę kupić prezent', 'Kupić prezent'],
    ['Trzeba wynieść śmieci', 'Wynieść śmieci'],
    ['TODO: oddać książkę', 'Oddać książkę'],
]);

it('nie rusza tytulu, ktory jest juz w porzadku', function () {
    expect(titles()->normalize('Zadzwonić do Kasi'))->toBe('Zadzwonić do Kasi');
});

it('usuwa kropke na koncu, ale zostawia znaki, ktore niosa informacje', function () {
    expect(titles()->normalize('Zapłacić za prąd.'))->toBe('Zapłacić za prąd')
        ->and(titles()->normalize('Zapłacić za prąd!'))->toBe('Zapłacić za prąd!')
        ->and(titles()->normalize('Czy zapłaciłem za prąd?'))->toBe('Czy zapłaciłem za prąd?');
});

it('scala nadmiarowe biale znaki', function () {
    expect(titles()->normalize("  Zadzwonić   do \n Kasi  "))->toBe('Zadzwonić do Kasi');
});

it('zaczyna tytul wielka litera, takze przy polskich znakach', function () {
    expect(titles()->normalize('ścinać włosy'))->toBe('Ścinać włosy');
});

it('skraca zbyt dlugi tytul do ustawionej dlugosci', function () {
    $title = titles()->normalize(str_repeat('a', 100));

    expect(mb_strlen($title))->toBe(40);
});

it('zwraca pusty tytul, gdy nie ma z czego go zrobic', function () {
    // TaskIntake podstawi wtedy oryginalne polecenie - lepiej miec
    // doslowny tekst uzytkownika niz zadanie bez nazwy
    expect(titles()->normalize('   '))->toBe('');
});

it('nie zjada tresci, gdy caly tytul jest samym zwrotem wstepnym', function () {
    expect(titles()->normalize('przypomnij mi'))->toBe('Przypomnij mi');
});

// --- zagajenie asystenta ("hej Stefan") ---------------------------------

it('obcina zagajenie asystenta z poczatku tytulu', function (string $input, string $expected) {
    expect(titles()->normalize($input))->toBe($expected);
})->with([
    ['hej Stefan, odebrać paczkę', 'Odebrać paczkę'],
    ['Hej Stefan odebrać paczkę', 'Odebrać paczkę'],
    ['hey Stefan, kupić mleko', 'Kupić mleko'],
    ['ok Stefan, zapłacić za prąd', 'Zapłacić za prąd'],
    ['cześć Stefan, wynieść śmieci', 'Wynieść śmieci'],
    // imie z przecinkiem to wolacz, wiec tez zagajenie
    ['Stefan, umyć auto', 'Umyć auto'],
]);

it('obcina zagajenie i zwrot pod nim, gdy wystapia razem', function () {
    // "hej Stefan" + "przypomnij mi, zebym" to dwa zwroty pod rzad -
    // normalizator musi zdjac oba, nie tylko zewnetrzny
    expect(titles()->normalize('hej Stefan, przypomnij mi, żebym zadzwonił do Kasi'))
        ->toBe('Zadzwonił do Kasi');
});

it('NIE obcina imienia, gdy Stefan jest czlowiekiem w zadaniu', function (string $input, string $expected) {
    expect(titles()->normalize($input))->toBe($expected);
})->with([
    // bez zagajenia i bez przecinka imie jest trescia zadania
    ['Stefan ma urodziny w piątek', 'Stefan ma urodziny w piątek'],
    ['zadzwonić do Stefana', 'Zadzwonić do Stefana'],
    ['Stefanowi oddać wiertarkę', 'Stefanowi oddać wiertarkę'],
    ['spotkanie ze Stefanem', 'Spotkanie ze Stefanem'],
]);

it('zostawia zadanie o Stefanie, gdy zagajenie dotyczy asystenta', function () {
    // pierwsze "Stefan" to wywolanie aplikacji, drugie to czlowiek
    expect(titles()->normalize('hej Stefan, zadzwonić do Stefana'))
        ->toBe('Zadzwonić do Stefana');
});

it('nie zjada tytulu, gdy sklada sie wylacznie z zagajenia', function () {
    expect(titles()->normalize('hej Stefan'))->toBe('Hej Stefan');
});

it('dziala bez skonfigurowanego imienia', function () {
    $titles = new TitleNormalizer(maxLength: 40);

    expect($titles->normalize('Stefan ma urodziny'))->toBe('Stefan ma urodziny')
        ->and($titles->normalize('przypomnij mi, żebym kupił mleko'))->toBe('Kupił mleko');
});

// --- kolizje specyficzne dla imienia "Kozak" ----------------------------

/**
 * "Kozak" ma dwie pulapki, ktorych zwykle imie nie ma: "kozaki" to butty,
 * a Kozak to czeste nazwisko. Dlatego samo imie bez zagajenia i bez
 * przecinka nie moze byc obcinane - te testy tego pilnuja.
 */
function kozak(): TitleNormalizer
{
    return new TitleNormalizer(
        maxLength: 40,
        assistantName: 'Kozak',
        wakeGreetings: ['hej', 'hey', 'ok', 'cześć'],
    );
}

it('obcina zagajenie "hej Kozak"', function (string $input, string $expected) {
    expect(kozak()->normalize($input))->toBe($expected);
})->with([
    ['hej Kozak, odebrać paczkę', 'Odebrać paczkę'],
    ['Hej Kozak zapłacić rachunki', 'Zapłacić rachunki'],
    ['ok Kozak, umyć auto', 'Umyć auto'],
    ['Kozak, wynieść śmieci', 'Wynieść śmieci'],
]);

it('NIE rusza zadania o kozakach jako butach', function (string $input, string $expected) {
    expect(kozak()->normalize($input))->toBe($expected);
})->with([
    ['kupić kozaki na zimę', 'Kupić kozaki na zimę'],
    ['Kozaki do szewca', 'Kozaki do szewca'],
    ['oddać kozaki do naprawy', 'Oddać kozaki do naprawy'],
]);

it('NIE rusza zadania o czlowieku o nazwisku Kozak', function (string $input, string $expected) {
    expect(kozak()->normalize($input))->toBe($expected);
})->with([
    ['zadzwonić do Kozaka', 'Zadzwonić do Kozaka'],
    ['spotkanie z panem Kozakiem', 'Spotkanie z panem Kozakiem'],
    ['Kozak ma urodziny w piątek', 'Kozak ma urodziny w piątek'],
]);

it('rozroznia zagajenie od nazwiska w jednym zdaniu', function () {
    expect(kozak()->normalize('hej Kozak, zadzwonić do Kozaka'))->toBe('Zadzwonić do Kozaka');
});
