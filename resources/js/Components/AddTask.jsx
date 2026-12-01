import { useForm } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { SparkIcon } from './Icons';

const EXAMPLES = [
    'przypomnij mi w piątek, żebym zadzwonił do Kasi',
    'hej {name}, jutro po pracy odebrać paczkę',
    'jutro rano zapłacić za prąd',
    'w poniedziałek po pracy siłownia',
    'kupić prezent na urodziny mamy za dwa tygodnie',
    'zadzwonić do hydraulika',
];

/**
 * Pole dodawania przyjmuje zdanie, nie formularz.
 *
 * Nie ma tu osobnego pola na datę i godzinę — to jest cała teza tej
 * aplikacji: termin wychodzi ze zdania. Dlatego placeholder pokazuje
 * przykłady, a nie etykietę „nazwa zadania".
 */
export default function AddTask({ onCreated, assistantName }) {
    const input = useRef(null);
    // Przyklady trzymaja {name} jako miejsce na imie, zeby zmiana imienia
    // w konfiguracji nie wymagala ruszania tego pliku.
    const examples = useMemo(
        () => EXAMPLES.map((example) => example.replace('{name}', assistantName)),
        [assistantName],
    );

    const [placeholder, setPlaceholder] = useState(examples[0]);

    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        command: '',
    });

    // Placeholder się zmienia tylko gdy pole jest puste i nieaktywne —
    // podmiana pod palcami piszącego byłaby irytująca.
    useEffect(() => {
        if (data.command !== '') {
            return;
        }

        const id = setInterval(() => {
            setPlaceholder((current) => {
                const next = examples.indexOf(current) + 1;

                return examples[next % examples.length];
            });
        }, 4200);

        return () => clearInterval(id);
    }, [data.command, examples]);

    // Cmd/Ctrl+K ustawia kursor w polu — skrót z Linear, tu w jednym miejscu.
    useEffect(() => {
        const onKey = (event) => {
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                input.current?.focus();
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, []);

    function submit(event) {
        event.preventDefault();

        if (data.command.trim() === '' || processing) {
            return;
        }

        post('/tasks', {
            preserveScroll: true,
            onSuccess: (page) => {
                reset();
                input.current?.focus();

                const created = page.props.flash?.created;

                if (created) {
                    onCreated?.(created);
                }
            },
        });
    }

    return (
        <form onSubmit={submit} className="relative">
            <div
                className={`group relative rounded-2xl border bg-white shadow-sm transition-all dark:bg-neutral-900 ${
                    errors.command
                        ? 'border-red-300 dark:border-red-900'
                        : 'border-neutral-200 focus-within:border-indigo-400 focus-within:ring-4 focus-within:ring-indigo-500/10 dark:border-neutral-800 dark:focus-within:border-indigo-500'
                }`}
            >
                <div className="flex items-center gap-3 px-4 py-3.5">
                    <SparkIcon
                        className={`size-5 shrink-0 transition-colors ${
                            processing
                                ? 'animate-pulse text-indigo-500'
                                : 'text-neutral-300 group-focus-within:text-indigo-500 dark:text-neutral-600'
                        }`}
                    />

                    <input
                        ref={input}
                        type="text"
                        value={data.command}
                        disabled={processing}
                        onChange={(event) => {
                            setData('command', event.target.value);
                            clearErrors('command');
                        }}
                        placeholder={processing ? 'Czytam polecenie…' : placeholder}
                        className="w-full bg-transparent text-[15px] text-neutral-900 placeholder:text-neutral-400 focus:outline-none disabled:opacity-60 dark:text-neutral-100 dark:placeholder:text-neutral-500"
                        autoComplete="off"
                        spellCheck="false"
                    />

                    <kbd className="hidden shrink-0 rounded-md border border-neutral-200 bg-neutral-50 px-1.5 py-0.5 font-sans text-[11px] font-medium text-neutral-400 sm:block dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-500">
                        ⌘K
                    </kbd>

                    <button
                        type="submit"
                        disabled={processing || data.command.trim() === ''}
                        className="shrink-0 rounded-xl bg-neutral-900 px-3.5 py-1.5 text-[13px] font-medium text-white transition-all hover:bg-neutral-700 disabled:opacity-0 dark:bg-white dark:text-neutral-900 dark:hover:bg-neutral-200"
                    >
                        Dodaj
                    </button>
                </div>
            </div>

            {errors.command && (
                <p className="mt-2 px-1 text-[13px] text-red-600 dark:text-red-400">{errors.command}</p>
            )}

            <p className="mt-2 px-1 text-[12.5px] text-neutral-400 dark:text-neutral-500">
                Pisz zwykłym zdaniem — termin wyjmę z tekstu. Możesz zacząć od „hej {assistantName}".
            </p>
        </form>
    );
}
