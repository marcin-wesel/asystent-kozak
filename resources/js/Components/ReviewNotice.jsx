import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { AlertIcon, SparkIcon } from './Icons';

/**
 * Zadania do weryfikacji dostają osobną ramkę nad listą — to jedyne miejsce,
 * w którym aplikacja czegoś od użytkownika chce. Na liście byłyby jednym
 * z wielu wierszy.
 *
 * Tu zamyka się dialog: asystent zadał pytanie, użytkownik odpowiada w tym
 * samym miejscu, w którym pytanie przeczytał.
 */
export default function ReviewNotice({ tasks }) {
    return (
        <div className="mt-5 overflow-hidden rounded-2xl border border-amber-200/80 bg-amber-50/60 dark:border-amber-500/20 dark:bg-amber-500/[0.07]">
            <div className="flex items-center gap-2 border-b border-amber-200/60 px-4 py-2.5 dark:border-amber-500/15">
                <AlertIcon className="size-3.5 text-amber-600 dark:text-amber-500" />

                <p className="text-[12.5px] font-semibold text-amber-800 dark:text-amber-400">
                    {tasks.length === 1
                        ? 'Nie zapisałem terminu, bo nie byłem pewny'
                        : `${tasks.length} zadania czekają na doprecyzowanie`}
                </p>
            </div>

            <ul className="divide-y divide-amber-200/50 dark:divide-amber-500/10">
                {tasks.map((task) => (
                    <ReviewItem key={task.id} task={task} />
                ))}
            </ul>
        </div>
    );
}

function ReviewItem({ task }) {
    return (
        <li className="px-4 py-3.5">
            <p className="text-[14px] font-medium text-neutral-800 dark:text-neutral-200">{task.title}</p>

            <p className="mt-0.5 text-[12.5px] leading-5 text-amber-800/75 dark:text-amber-400/75">
                {task.review_reason}
            </p>

            <p className="mt-1.5 text-[12.5px] text-neutral-500 dark:text-neutral-400">
                twoje polecenie: <span className="text-neutral-600 dark:text-neutral-300">„{task.original_input}"</span>
            </p>

            {task.clarifying_question && (
                <p className="mt-2.5 text-[13.5px] leading-5 font-medium text-neutral-800 dark:text-neutral-200">
                    {task.clarifying_question}
                </p>
            )}

            <ClarifyForm task={task} />
        </li>
    );
}

function ClarifyForm({ task }) {
    const [answered, setAnswered] = useState(false);

    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        answer: '',
    });

    // Błąd jest kluczowany po zadaniu, bo na stronie może być kilka
    // otwartych pytań i komunikat musi trafić pod właściwe.
    const error = errors[`clarify.${task.id}`];

    function submit(event) {
        event.preventDefault();

        if (data.answer.trim() === '' || processing) {
            return;
        }

        post(`/tasks/${task.id}/clarify`, {
            preserveScroll: true,
            onSuccess: () => {
                reset();

                // Zadanie zniknie z tej ramki, jeśli model zrozumiał
                // odpowiedź. Jeśli nie — zostaje z nowym pytaniem, więc
                // trzeba dać znać, że odpowiedź doszła.
                setAnswered(true);
                setTimeout(() => setAnswered(false), 2500);
            },
        });
    }

    return (
        <form onSubmit={submit} className="mt-2">
            <div
                className={`flex items-center gap-2 rounded-xl border bg-white/80 px-3 py-2 transition-all dark:bg-neutral-900/60 ${
                    error
                        ? 'border-red-300 dark:border-red-900'
                        : 'border-amber-200 focus-within:border-amber-400 focus-within:ring-4 focus-within:ring-amber-500/10 dark:border-amber-500/25 dark:focus-within:border-amber-500/60'
                }`}
            >
                <SparkIcon
                    className={`size-4 shrink-0 ${
                        processing
                            ? 'animate-pulse text-amber-500'
                            : 'text-amber-400/70 dark:text-amber-500/60'
                    }`}
                />

                <input
                    type="text"
                    value={data.answer}
                    disabled={processing}
                    onChange={(event) => {
                        setData('answer', event.target.value);
                        clearErrors();
                    }}
                    placeholder={
                        processing ? 'Czytam odpowiedź…' : answered ? 'Odpowiedź przyjęta' : 'Odpowiedz, np. „28 lutego o 15"'
                    }
                    className="w-full bg-transparent text-[13.5px] text-neutral-900 placeholder:text-neutral-400 focus:outline-none disabled:opacity-60 dark:text-neutral-100 dark:placeholder:text-neutral-500"
                    autoComplete="off"
                />

                <button
                    type="submit"
                    disabled={processing || data.answer.trim() === ''}
                    className="shrink-0 rounded-lg bg-amber-600 px-2.5 py-1 text-[12px] font-medium text-white transition-all hover:bg-amber-700 disabled:opacity-0 dark:bg-amber-500 dark:text-neutral-950 dark:hover:bg-amber-400"
                >
                    Popraw
                </button>
            </div>

            {error && <p className="mt-1.5 text-[12.5px] text-red-600 dark:text-red-400">{error}</p>}
        </form>
    );
}
