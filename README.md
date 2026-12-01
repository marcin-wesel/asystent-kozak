# Asystent

Zamienia polecenie w naturalnym języku na zadanie w bazie danych — z poprawnie
zrozumianym terminem, i bez zapisywania śmieci, gdy model się pomyli.

To pierwszy etap większego projektu. Celowo nie ma tu panelu, logowania ani
frontendu — tylko obsługa z terminala.

## Jak to działa

Podział pracy między AI i kodem jest tu najważniejszą decyzją projektową.

**AI dostaje** polecenie, dzisiejszą datę i dzień tygodnia. **AI zwraca** tylko to,
czego kod nie potrafi — rozumienie języka — w postaci ustrukturyzowanej
(`response_format: json_schema`, `strict: true`):

```json
{
  "title": "Zadzwonić do Kasi",
  "due": { "anchor": "next_weekday", "weekday": 5, "time": null, "part_of_day": null },
  "confidence": "high",
  "note": null
}
```

**AI nie liczy dat.** Nie wie, który piątek jest najbliższy, nie wie, że luty ma
28 dni, i nie zna strefy czasowej użytkownika. Rozpoznaje tylko *rodzaj*
odniesienia do czasu (`anchor`). Datę wylicza `DueDateResolver` — Carbon,
strefa z konfiguracji, `checkdate()` na datach podanych wprost.

Konsekwencja, która robi całą różnicę: na polecenie „spotkanie 31 lutego"
prompt każe modelowi **przepisać datę dosłownie**, zamiast ją po cichu
poprawiać. Dzięki temu niemożliwą datę wyłapuje kod i zadaje pytanie —
a nie model, który „pomógłby", zapisując 28 lutego, czego nikt by nie zauważył.

Odpowiedź AI przechodzi przez walidację dokładnie tak samo jak dane
z formularza. `strict` u providera gwarantuje *kształt*, nie *sens*.

```
polecenie ─▶ TaskIntake ─▶ AI (schemat) ─▶ walidacja ─▶ DueDateResolver ─▶ Task
                 │                            │              │
                 └────────── dziennik AI ◀────┴──────────────┘
```

### Trzy drogi do `needs_review`

Żadna nie zapisuje błędnej daty:

| sytuacja | co się dzieje |
|---|---|
| odpowiedź modelu nie przeszła walidacji | zadanie z tytułem przepisanym dosłownie z polecenia, `due_at = NULL` |
| terminu nie da się wyliczyć (np. 31 lutego) | tytuł zostaje, `due_at = NULL`, powód zapisany |
| model sam zgłasza niepewność (`confidence: low`) | termin **zostaje** (jest policzony poprawnie), zadanie tylko oznaczone |

Gdy zapytanie do modelu w ogóle nie dojdzie (brak klucza, timeout), zadanie
**nie powstaje** — nie znamy nawet jego tytułu — ale wpis w dzienniku z Twoim
poleceniem zostaje, więc nic nie ginie.

## Uruchomienie

```bash
composer install
php artisan migrate
```

W `.env` ustaw klucz z [openrouter.ai/keys](https://openrouter.ai/keys):

```ini
AI_PROVIDER=openrouter
OPENROUTER_API_KEY=sk-or-v1-...
ASSISTANT_AI_MODEL=google/gemini-2.5-flash
ASSISTANT_TIMEZONE=Asia/Tokyo
```

Klucze API żyją wyłącznie w `.env`, który jest w `.gitignore`.

## Komendy

```bash
# dodanie zadania z polecenia w naturalnym języku
php artisan task:add "przypomnij mi w piątek, żebym zadzwonił do Kasi"
php artisan task:add "jutro rano zapłacić za prąd" --raw   # + surowa odpowiedź modelu

# lista uporządkowana po terminie (zadania bez terminu na końcu)
php artisan task:list
php artisan task:list --review      # tylko do weryfikacji
php artisan task:list --all         # razem ze zrobionymi

# odhaczenie
php artisan task:done 3
php artisan task:done 3 4 5

# co AI zwróciło i dlaczego zadanie ma taki status
php artisan task:show 3

# dziennik zapytań do modelu
php artisan task:log
php artisan task:log --problems     # tylko błędy i odrzucone odpowiedzi

# kryteria akceptacji na prawdziwym modelu
php artisan assistant:demo --fresh
```

`task:add` zwraca kod wyjścia `2`, gdy zadanie wymaga weryfikacji — żeby dało
się to sensownie użyć w skrypcie.

## Konfiguracja

`config/assistant.php` — wszystko, co zależy od nawyków użytkownika, a nie od
logiki aplikacji:

- `timezone` — terminy liczone i wyświetlane w tej strefie, w bazie UTC
- `parts_of_day` — na jaką godzinę tłumaczyć „rano" (8:00), „po pracy" (17:00)
- `named_dates` — „przed świętami" → 23.12
- `max_days_in_past` / `max_years_in_future` — granice zdrowego rozsądku; termin
  poza nimi traktujemy jako błąd modelu, nie intencję użytkownika

Prompt: `resources/views/prompts/task_interpreter.blade.php`. Lista `anchor`ów
i pory dnia są do niego wstrzykiwane z tej samej konfiguracji, z której korzysta
resolver — prompt nie może się rozjechać z implementacją.

## Testy

```bash
./vendor/bin/pest
```

65 testów, **zero zapytań do prawdziwego AI** — odpowiedzi modelu są
zafake'owane przez `TaskInterpreterAgent::fake()`. Dzięki temu testy sprawdzają
też te odpowiedzi, których od prawdziwego modelu trudno się doczekać: brak
tytułu, nieznany `anchor`, dzień tygodnia numer 9, próbę ustawienia statusu
zadania przez model, awarię providera.

Przypadki brzegowe z kryteriów akceptacji:

- „w piątek" powiedziane w piątek — przed i po godzinie docelowej
- polecenie bez daty → `due_at = NULL` i status *otwarte*, **nie** do weryfikacji
- „31 lutego" → `due_at` zostaje `NULL`, powód zapisany, zadanie nie przepada
- model próbujący po cichu poprawić niemożliwą datę → nadal pytamy

## Struktura

```
app/Assistant/
  Intake/TaskIntake.php          jedno wejście dla wszystkich źródeł
  Ai/TaskInterpreterAgent.php    agent laravel/ai + schemat structured output
  Dates/DueDateResolver.php      cała arytmetyka kalendarzowa
  Dates/DueAnchor.php            zamknięty zbiór odniesień do czasu
  Validation/                    odpowiedź AI jako niezaufane dane
  Support/TitleNormalizer.php    reguły tytułu w kodzie, nie w promptcie
config/assistant.php
resources/views/prompts/task_interpreter.blade.php
```

Komendy CLI to cienka skorupa nad `TaskIntake`. Kolumna `source` na zadaniu
istnieje od początku — gdy dojdzie skrzynka mailowa albo transkrypcja rozmowy,
zawołają to samo wejście i odziedziczą te same zabezpieczenia.
