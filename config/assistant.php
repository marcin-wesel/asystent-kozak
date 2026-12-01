<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Imie asystenta
    |--------------------------------------------------------------------------
    |
    | Uzywane w interfejsie, w promptcie i do rozpoznawania zagajenia. Zmiana
    | imienia to zmiana jednej zmiennej - nie trzeba szukac go po szablonach.
    |
    */

    'name' => env('ASSISTANT_NAME', 'Stefan'),

    /*
    |--------------------------------------------------------------------------
    | Zagajenie
    |--------------------------------------------------------------------------
    |
    | Slowa, po ktorych moze pasc imie asystenta: "hej Stefan", "ok Stefan".
    | Z tej listy i imienia powstaja zwroty obcinane z tytulu zadania - bo
    | "hej Stefan" to wywolanie asystenta, nie tresc zadania.
    |
    | Samo imie bez zagajenia NIE jest obcinane, zeby nie zepsuc zadan,
    | w ktorych Stefan jest czlowiekiem ("Stefan ma urodziny w piatek").
    |
    */

    'wake_greetings' => ['hej', 'hey', 'ej', 'ok', 'okej', 'siema', 'cześć', 'czesc', 'słuchaj', 'sluchaj'],

    /*
    |--------------------------------------------------------------------------
    | Strefa czasowa uzytkownika
    |--------------------------------------------------------------------------
    |
    | Terminy sa LICZONE i WYSWIETLANE w tej strefie, a w bazie zapisywane
    | w UTC. Dzieki temu "jutro rano" znaczy jutro rano u mnie, niezaleznie
    | od tego, gdzie stoi serwer.
    |
    */

    'timezone' => env('ASSISTANT_TIMEZONE', 'Asia/Tokyo'),

    /*
    |--------------------------------------------------------------------------
    | Pory dnia
    |--------------------------------------------------------------------------
    |
    | Na te godziny tlumaczone sa nieostre okreslenia ("rano", "po pracy").
    | AI tylko rozpoznaje, ktore okreslenie padlo - godzine wybiera kod,
    | wedlug tej tabeli. Zmiana nawykow = zmiana jednej liczby tutaj.
    |
    */

    'parts_of_day' => [
        'morning' => '08:00',
        'midday' => '12:00',
        'afternoon' => '15:00',
        'after_work' => '17:00',
        'evening' => '19:00',
        'night' => '22:00',
    ],

    /*
    |--------------------------------------------------------------------------
    | Godzina domyslna
    |--------------------------------------------------------------------------
    |
    | Uzywana, gdy polecenie wskazuje dzien, ale ani godziny, ani pory dnia
    | ("za dwa tygodnie"). Zadanie dostaje wtedy flage due_has_time = false,
    | wiec CLI pokaze sam dzien - godzina jest tylko technicznym punktem
    | w czasie, nie obietnica dla uzytkownika.
    |
    */

    'default_time' => '09:00',

    /*
    |--------------------------------------------------------------------------
    | Daty nazwane
    |--------------------------------------------------------------------------
    |
    | Swieta i inne stale punkty w roku, do ktorych odwoluje sie mowa
    | potoczna ("przed swietami"). Format MM-DD. Kod wybiera najblizsze
    | przyszle wystapienie, wiec w styczniu "przed swietami" to grudzien
    | tego samego roku, a w listopadzie - rowniez tego samego roku.
    |
    */

    'named_dates' => [
        'before_christmas' => '12-23',
        'christmas' => '12-24',
        'new_year' => '12-31',
    ],

    /*
    |--------------------------------------------------------------------------
    | Granice zdrowego rozsadku dla terminu
    |--------------------------------------------------------------------------
    |
    | Termin poza tym zakresem traktujemy jako blad modelu, nie intencje
    | uzytkownika. Zadanie trafia do weryfikacji zamiast do kalendarza.
    |
    */

    'max_days_in_past' => 1,
    'max_years_in_future' => 5,

    /*
    |--------------------------------------------------------------------------
    | Tytul zadania
    |--------------------------------------------------------------------------
    */

    'title' => [
        'max_length' => 120,
    ],

    /*
    |--------------------------------------------------------------------------
    | AI
    |--------------------------------------------------------------------------
    |
    | Model przekazywany do laravel/ai przy kazdym zapytaniu. Provider
    | ustawia config/ai.php ('default' => AI_PROVIDER).
    |
    */

    'ai' => [
        'model' => env('ASSISTANT_AI_MODEL', 'google/gemini-2.5-flash'),
        'timeout' => (int) env('ASSISTANT_AI_TIMEOUT', 30),
    ],

];
