<?php

namespace App\Assistant\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Zapytanie do modelu w ogole nie doszlo - brak klucza, timeout, model
 * niedostepny. To awaria infrastruktury, nie niejasne polecenie, wiec nie
 * tworzymy zadania "do weryfikacji": nie wiemy nawet, jaki ma miec tytul.
 * Polecenie uzytkownika jest w wyjatku, zeby CLI mogl je wyswietlic
 * i zeby nic nie przepadlo.
 */
class InterpretationFailed extends RuntimeException
{
    public function __construct(public readonly string $input, Throwable $previous)
    {
        parent::__construct(
            'Nie udalo sie zapytac modelu: '.$previous->getMessage(),
            previous: $previous,
        );
    }
}
