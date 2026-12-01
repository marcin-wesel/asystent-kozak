import { Head } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import AddTask from '../Components/AddTask';
import { MoonIcon, SparkIcon, SunIcon } from '../Components/Icons';
import TaskItem from '../Components/TaskItem';

/**
 * Kolejność grup to kolejność, w jakiej człowiek o zadaniach myśli:
 * najpierw to, co się spóźnia, na końcu to, co nie ma terminu.
 *
 * Etykiety są tutaj, a klucze przychodzą z PHP — dane osobno od prezentacji,
 * więc zmiana napisu nie wymaga dotykania backendu.
 */
const GROUPS = [
    { key: 'overdue', label: 'Zaległe', accent: 'text-red-600 dark:text-red-400' },
    { key: 'today', label: 'Dzisiaj', accent: 'text-indigo-600 dark:text-indigo-400' },
    { key: 'tomorrow', label: 'Jutro', accent: 'text-neutral-500 dark:text-neutral-400' },
    { key: 'upcoming', label: 'Nadchodzące', accent: 'text-neutral-500 dark:text-neutral-400' },
    { key: 'someday', label: 'Bez terminu', accent: 'text-neutral-500 dark:text-neutral-400' },
];

export default function Tasks({ tasks, today, timezone }) {
    const [newIds, setNewIds] = useState([]);
    const [showDone, setShowDone] = useState(false);

    const grouped = useMemo(() => {
        const open = tasks.filter((task) => !task.is_done);

        return GROUPS.map((group) => ({
            ...group,
            tasks: open.filter((task) => task.group === group.key),
        })).filter((group) => group.tasks.length > 0);
    }, [tasks]);

    const done = useMemo(() => tasks.filter((task) => task.is_done), [tasks]);
    const review = useMemo(() => tasks.filter((task) => task.needs_review && !task.is_done), [tasks]);
    const openCount = tasks.length - done.length;

    // Świeżo dodane zadanie dostaje animację wejścia — raz, przez chwilę.
    function markNew(task) {
        setNewIds((current) => [...current, task.id]);
        setTimeout(() => setNewIds((current) => current.filter((id) => id !== task.id)), 600);
    }

    return (
        <>
            <Head title="Zadania" />

            <div className="mx-auto min-h-full max-w-2xl px-5 pt-10 pb-24 sm:px-6 sm:pt-16">
                <header className="mb-8 flex items-start justify-between gap-4">
                    <div>
                        <h1 className="flex items-center gap-2 text-[26px] font-semibold tracking-tight text-neutral-900 dark:text-white">
                            Asystent
                        </h1>

                        <p className="mt-1 text-[13.5px] text-neutral-500 dark:text-neutral-400">
                            <span className="capitalize">{today}</span>
                            <span className="mx-1.5 text-neutral-300 dark:text-neutral-600">·</span>
                            {openCount === 0
                                ? 'nic nie czeka'
                                : `${openCount} ${pluralize(openCount, 'zadanie', 'zadania', 'zadań')}`}
                            {review.length > 0 && (
                                <>
                                    <span className="mx-1.5 text-neutral-300 dark:text-neutral-600">·</span>
                                    <span className="text-amber-600 dark:text-amber-500">
                                        {review.length} do weryfikacji
                                    </span>
                                </>
                            )}
                        </p>
                    </div>

                    <ThemeToggle />
                </header>

                <AddTask onCreated={markNew} />

                {review.length > 0 && <ReviewNotice tasks={review} />}

                <div className="mt-8 space-y-7">
                    {grouped.length === 0 && done.length === 0 && <EmptyState />}

                    {grouped.map((group) => (
                        <section key={group.key}>
                            <h2 className="mb-1 flex items-baseline gap-2 px-3 text-[12px] font-semibold uppercase tracking-wider">
                                <span className={group.accent}>{group.label}</span>
                                <span className="text-neutral-300 dark:text-neutral-600">{group.tasks.length}</span>
                            </h2>

                            <ul className="divide-y divide-neutral-100 dark:divide-neutral-800/70">
                                {group.tasks.map((task) => (
                                    <TaskItem key={task.id} task={task} isNew={newIds.includes(task.id)} />
                                ))}
                            </ul>
                        </section>
                    ))}

                    {done.length > 0 && (
                        <section>
                            <button
                                type="button"
                                onClick={() => setShowDone((value) => !value)}
                                className="mb-1 flex items-baseline gap-2 px-3 text-[12px] font-semibold tracking-wider text-neutral-400 uppercase transition-colors hover:text-neutral-600 dark:hover:text-neutral-300"
                            >
                                Zrobione
                                <span className="text-neutral-300 dark:text-neutral-600">{done.length}</span>
                                <span className="text-[10px] font-normal normal-case">
                                    {showDone ? 'ukryj' : 'pokaż'}
                                </span>
                            </button>

                            {showDone && (
                                <ul className="divide-y divide-neutral-100 dark:divide-neutral-800/70">
                                    {done.map((task) => (
                                        <TaskItem key={task.id} task={task} />
                                    ))}
                                </ul>
                            )}
                        </section>
                    )}
                </div>

                <footer className="mt-16 px-3 text-[12px] text-neutral-400 dark:text-neutral-600">
                    Terminy liczone w strefie {timezone}. W bazie zapisane w UTC.
                </footer>
            </div>
        </>
    );
}

/**
 * Zadania do weryfikacji dostają osobną ramkę nad listą, bo to jedyne
 * miejsce, w którym aplikacja czegoś od użytkownika chce. Na liście byłyby
 * jednym z wielu wierszy.
 */
function ReviewNotice({ tasks }) {
    return (
        <div className="mt-5 rounded-2xl border border-amber-200/80 bg-amber-50/60 p-4 dark:border-amber-500/20 dark:bg-amber-500/[0.07]">
            <p className="text-[13px] font-semibold text-amber-800 dark:text-amber-400">
                Nie zapisałem terminu, bo nie byłem pewny
            </p>

            <ul className="mt-2.5 space-y-2.5">
                {tasks.map((task) => (
                    <li key={task.id} className="text-[13px] leading-5">
                        <span className="font-medium text-neutral-800 dark:text-neutral-200">{task.title}</span>
                        <span className="mx-1.5 text-amber-300 dark:text-amber-700">—</span>
                        <span className="text-amber-800/80 dark:text-amber-400/80">{task.review_reason}</span>

                        <div className="mt-0.5 text-[12.5px] text-neutral-500 dark:text-neutral-400">
                            twoje polecenie: „{task.original_input}"
                        </div>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function EmptyState() {
    return (
        <div className="rounded-2xl border border-dashed border-neutral-200 px-6 py-14 text-center dark:border-neutral-800">
            <SparkIcon className="mx-auto size-7 text-neutral-300 dark:text-neutral-700" />

            <p className="mt-3 text-[15px] font-medium text-neutral-700 dark:text-neutral-300">Czysto</p>

            <p className="mx-auto mt-1 max-w-sm text-[13.5px] leading-5 text-neutral-500 dark:text-neutral-500">
                Napisz polecenie zwykłym zdaniem — na przykład „przypomnij mi w piątek, żebym zadzwonił do Kasi".
            </p>
        </div>
    );
}

function ThemeToggle() {
    const [dark, setDark] = useState(() => document.documentElement.classList.contains('dark'));

    useEffect(() => {
        document.documentElement.classList.toggle('dark', dark);
        localStorage.setItem('theme', dark ? 'dark' : 'light');
    }, [dark]);

    return (
        <button
            type="button"
            onClick={() => setDark((value) => !value)}
            aria-label={dark ? 'Przełącz na jasny motyw' : 'Przełącz na ciemny motyw'}
            className="rounded-xl border border-neutral-200 bg-white p-2 text-neutral-500 transition-colors hover:text-neutral-900 dark:border-neutral-800 dark:bg-neutral-900 dark:text-neutral-400 dark:hover:text-white"
        >
            {dark ? <SunIcon className="size-4" /> : <MoonIcon className="size-4" />}
        </button>
    );
}

/** Polska odmiana: 1 zadanie, 2-4 zadania, 5+ zadań. */
function pluralize(count, one, few, many) {
    if (count === 1) {
        return one;
    }

    const mod10 = count % 10;
    const mod100 = count % 100;

    if (mod10 >= 2 && mod10 <= 4 && (mod100 < 10 || mod100 >= 20)) {
        return few;
    }

    return many;
}
