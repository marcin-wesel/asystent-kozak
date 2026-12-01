import { router } from '@inertiajs/react';
import { useState } from 'react';
import { AlertIcon, CalendarIcon, CheckIcon, ClockIcon, TrashIcon } from './Icons';

/**
 * Jedno zadanie na liście.
 *
 * Odhaczenie jest optymistyczne: kółko zapełnia się natychmiast, a żądanie
 * leci w tle. Czekanie na odpowiedź serwera przy kliknięciu checkboxa
 * psuje wrażenie — a tu nie ma czego cofać, bo błąd i tak przywraca stan.
 */
export default function TaskItem({ task, isNew }) {
    const [done, setDone] = useState(task.is_done);
    const [removing, setRemoving] = useState(false);

    function toggle() {
        const next = !done;

        setDone(next);

        router.patch(`/tasks/${task.id}/toggle`, {}, {
            preserveScroll: true,
            preserveState: true,
            onError: () => setDone(!next),
        });
    }

    function destroy() {
        setRemoving(true);

        router.delete(`/tasks/${task.id}`, {
            preserveScroll: true,
            onError: () => setRemoving(false),
        });
    }

    if (removing) {
        return null;
    }

    return (
        <li
            className={`group relative flex gap-3 rounded-xl px-3 py-2.5 transition-colors hover:bg-white dark:hover:bg-neutral-900/70 ${
                isNew ? 'animate-task-enter' : ''
            }`}
        >
            <button
                type="button"
                onClick={toggle}
                aria-label={done ? 'Przywróć zadanie' : 'Oznacz jako zrobione'}
                className={`mt-0.5 flex size-[19px] shrink-0 items-center justify-center rounded-full border-[1.5px] transition-all duration-150 ${
                    done
                        ? 'border-indigo-500 bg-indigo-500 text-white'
                        : task.needs_review
                          ? 'border-amber-400 text-transparent hover:border-amber-500 hover:bg-amber-50 dark:hover:bg-amber-500/10'
                          : 'border-neutral-300 text-transparent hover:border-indigo-500 hover:bg-indigo-50 dark:border-neutral-600 dark:hover:bg-indigo-500/10'
                }`}
            >
                <CheckIcon className={`size-3 transition-transform duration-150 ${done ? 'scale-100' : 'scale-50'}`} />
            </button>

            <div className="min-w-0 flex-1">
                <div className="flex items-start gap-2">
                    <span
                        className={`text-[14.5px] leading-6 transition-all ${
                            done
                                ? 'text-neutral-400 line-through decoration-neutral-300 dark:text-neutral-600 dark:decoration-neutral-700'
                                : 'text-neutral-800 dark:text-neutral-100'
                        }`}
                    >
                        {task.title}
                    </span>

                    {task.needs_review && !done && (
                        <span className="mt-1 inline-flex shrink-0 items-center gap-1 rounded-md bg-amber-100 px-1.5 py-0.5 text-[11px] font-medium text-amber-700 dark:bg-amber-500/15 dark:text-amber-400">
                            <AlertIcon className="size-3" />
                            do weryfikacji
                        </span>
                    )}
                </div>

                {!done && (task.has_due || task.needs_review) && (
                    <div className="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1">
                        {task.has_due && <DueChip task={task} />}

                        {task.needs_review && task.clarifying_question && (
                            <span className="text-[12.5px] text-amber-700/90 dark:text-amber-500/90">
                                {task.clarifying_question}
                            </span>
                        )}
                    </div>
                )}
            </div>

            <button
                type="button"
                onClick={destroy}
                aria-label="Usuń zadanie"
                className="mt-0.5 shrink-0 rounded-md p-1 text-neutral-300 opacity-0 transition-all hover:bg-red-50 hover:text-red-500 focus:opacity-100 group-hover:opacity-100 dark:text-neutral-600 dark:hover:bg-red-500/10"
            >
                <TrashIcon className="size-4" />
            </button>
        </li>
    );
}

/**
 * Termin. Zegarek pokazujemy tylko wtedy, gdy godzina niesie informację od
 * użytkownika — przy „za dwa tygodnie" w bazie leży godzina techniczna
 * i pokazanie jej byłoby obietnicą, której nikt nie złożył.
 */
function DueChip({ task }) {
    const overdue = task.group === 'overdue';
    const soon = task.group === 'today' || task.group === 'tomorrow';

    return (
        <span
            className={`inline-flex items-center gap-1.5 text-[12.5px] font-medium ${
                overdue
                    ? 'text-red-600 dark:text-red-400'
                    : soon
                      ? 'text-indigo-600 dark:text-indigo-400'
                      : 'text-neutral-500 dark:text-neutral-400'
            }`}
        >
            {task.time_label ? <ClockIcon className="size-3.5" /> : <CalendarIcon className="size-3.5" />}

            {task.date_label}
            {task.time_label && <span className="font-semibold">{task.time_label}</span>}

            <span className="font-normal text-neutral-400 dark:text-neutral-500">· {task.relative_label}</span>
        </span>
    );
}
