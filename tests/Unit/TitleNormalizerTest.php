<?php

use App\Assistant\Support\TitleNormalizer;

/**
 * Tytul zadania to regula, ktora da sie zapisac w kodzie - wiec jest w kodzie,
 * deterministyczna i przetestowana, a nie zalezna od tego, czy model
 * posluchal promptu.
 */
function titles(): TitleNormalizer
{
    return new TitleNormalizer(maxLength: 40);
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
