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
     * poczatku tekstu, i tylko raz - zeby nie zjesc tresci zadania.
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

    public function __construct(private readonly int $maxLength) {}

    public static function fromConfig(): self
    {
        return new self(config('assistant.title.max_length'));
    }

    public function normalize(string $title): string
    {
        $title = trim(preg_replace('/\s+/u', ' ', $title));

        $title = $this->stripLeadingPhrase($title);

        // Kropka na koncu jednozdaniowego tytulu to szum; wykrzyknik
        // i pytajnik zostawiamy, bo niosa informacje.
        $title = rtrim($title, " \t.,;:");

        if ($title === '') {
            return '';
        }

        $title = Str::limit($title, $this->maxLength, '');

        return Str::ucfirst($title);
    }

    private function stripLeadingPhrase(string $title): string
    {
        foreach (self::PREFIXES as $prefix) {
            if (Str::startsWith(Str::lower($title), $prefix)) {
                $stripped = ltrim(mb_substr($title, mb_strlen($prefix)), " \t,:");

                // Gdyby po obcieciu nie zostalo nic sensownego, lepiej
                // zachowac oryginal niz zwrocic pusty tytul.
                return $stripped === '' ? $title : $stripped;
            }
        }

        return $title;
    }
}
