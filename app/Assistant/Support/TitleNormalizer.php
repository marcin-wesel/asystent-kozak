<?php

namespace App\Assistant\Support;

use Illuminate\Support\Str;

/**
 * Siatka bezpieczenstwa dla tytulu zadania.
 *
 * Prompt juz prosi model o krotki tytul w bezokoliczniku, ale "prosi" to nie
 * "gwarantuje". Regula, ktora da sie zapisac w kodzie, nalezy do kodu -
 * tutaj jest deterministyczna i pokryta testami, a nie zalezna od humoru
 * modelu.
 */
class TitleNormalizer
{
    /**
     * Zwroty, ktorymi ludzie zaczynaja polecenia, a ktore nie naleza do
     * nazwy zadania. Dopasowanie bez wzgledu na wielkosc liter, tylko na
     * poczatku tekstu.
     */
    private const PREFIXES = [
        'przypomnij mi, zebym',
        'przypomnij mi, żebym',
        'przypomnij mi zebym',
        'przypomnij mi żebym',
        'przypomnij mi, ze mam',
        'przypomnij mi, że mam',
        'przypomnij mi o tym, zebym',
        'przypomnij mi o tym, żebym',
        'przypomnij mi o',
        'przypomnij mi',
        'przypomnij',
        'pamietaj, zebym',
        'pamiętaj, żebym',
        'pamietaj zebym',
        'pamiętaj żebym',
        'nie zapomnij',
        'musze',
        'muszę',
        'mam',
        'trzeba',
        'zadanie:',
        'todo:',
    ];

    /**
     * Ile razy obcinamy zagajenie z poczatku tytulu.
     *
     * Wiecej niz raz, bo zwroty sie lancuchuja: "hej Kozak, przypomnij mi,
     * zebym zadzwonil do Kasi" to dwa zwroty pod rzad. Limit chroni przed
     * zjedzeniem calego tytulu przy nietypowym wejsciu.
     */
    private const MAX_STRIP_ROUNDS = 3;

    /** @var list<string> */
    private readonly array $wakePhrases;

    /**
     * @param  list<string>  $wakeGreetings
     */
    public function __construct(
        private readonly int $maxLength,
        string $assistantName = '',
        array $wakeGreetings = [],
    ) {
        $this->wakePhrases = $this->buildWakePhrases($assistantName, $wakeGreetings);
    }

    public static function fromConfig(): self
    {
        return new self(
            maxLength: config('assistant.title.max_length'),
            assistantName: config('assistant.name', ''),
            wakeGreetings: config('assistant.wake_greetings', []),
        );
    }

    public function normalize(string $title): string
    {
        $title = trim(preg_replace('/\s+/u', ' ', $title));

        $title = $this->stripLeadingPhrases($title);

        // Kropka na koncu jednozdaniowego tytulu to szum; wykrzyknik
        // i pytajnik zostawiamy, bo niosa informacje.
        $title = rtrim($title, " \t.,;:");

        if ($title === '') {
            return '';
        }

        $title = Str::limit($title, $this->maxLength, '');

        return Str::ucfirst($title);
    }

    /**
     * Zwroty wywolania asystenta: "hej Kozak", "ok Kozak", "Kozak,".
     *
     * Samego imienia bez zagajenia i bez przecinka NIE ma na liscie celowo -
     * imie asystenta bywa takze trescia zadania. Przy imieniu "Kozak" sa na
     * to dwa osobne powody: "kozaki" to butty ("kupic kozaki na zime"),
     * a Kozak to czeste nazwisko ("zadzwonic do Kozaka").
     *
     * @param  list<string>  $greetings
     * @return list<string>
     */
    private function buildWakePhrases(string $name, array $greetings): array
    {
        if ($name === '') {
            return [];
        }

        $name = Str::lower($name);

        $phrases = [];

        foreach ($greetings as $greeting) {
            $greeting = Str::lower($greeting);

            $phrases[] = $greeting.' '.$name;
            $phrases[] = $greeting.', '.$name;
        }

        // Przecinek po imieniu jest tu jedynym dowodem, ze to wolacz,
        // a nie podmiot zdania.
        $phrases[] = $name.',';

        return $phrases;
    }

    private function stripLeadingPhrases(string $title): string
    {
        for ($round = 0; $round < self::MAX_STRIP_ROUNDS; $round++) {
            $stripped = $this->stripOnce($title);

            if ($stripped === $title) {
                break;
            }

            $title = $stripped;
        }

        return $title;
    }

    private function stripOnce(string $title): string
    {
        // Zagajenie najpierw: "hej <imie>, przypomnij mi..." trzeba zdjac
        // od zewnatrz, zeby odslonic zwrot pod nim.
        foreach ([...$this->wakePhrases, ...self::PREFIXES] as $prefix) {
            if (! Str::startsWith(Str::lower($title), $prefix)) {
                continue;
            }

            $remainder = ltrim(mb_substr($title, mb_strlen($prefix)), " \t,:");

            // Gdyby po obcieciu nie zostalo nic sensownego, lepiej zachowac
            // oryginal niz zwrocic pusty tytul.
            return $remainder === '' ? $title : $remainder;
        }

        return $title;
    }
}
