<?php

namespace App\Http\Controllers;

use App\Assistant\Exceptions\InterpretationFailed;
use App\Assistant\Intake\TaskIntake;
use App\Assistant\Support\TaskPresenter;
use App\Enums\TaskStatus;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    public function __construct(private readonly TaskPresenter $presenter) {}

    public function index(): Response
    {
        return Inertia::render('Tasks', [
            'tasks' => Task::query()
                ->byDueDate()
                ->get()
                ->map(fn (Task $task): array => $this->presenter->toArray($task))
                ->values(),

            'today' => now()
                ->setTimezone(config('assistant.timezone'))
                ->locale('pl')
                ->isoFormat('dddd, D MMMM'),

            'assistantName' => config('assistant.name'),
            'timezone' => config('assistant.timezone'),
        ]);
    }

    /**
     * Dodanie zadania przechodzi dokladnie ta sama droga, co w terminalu:
     * TaskIntake -> AI -> walidacja -> przeliczenie terminu. Formularz to
     * kolejne zrodlo polecen, a nie druga implementacja logiki.
     */
    public function store(Request $request, TaskIntake $intake): RedirectResponse
    {
        $validated = $request->validate([
            'command' => ['required', 'string', 'min:2', 'max:1000'],
        ], [
            'command.required' => 'Napisz, co mam zapamietac.',
            'command.max' => 'To polecenie jest za dlugie.',
        ]);

        try {
            $result = $intake->capture($validated['command'], source: 'web');
        } catch (InterpretationFailed $e) {
            // Awaria providera, nie blad uzytkownika - polecenie wraca do
            // formularza, zeby nie trzeba bylo pisac go od nowa.
            return back()->withInput()->withErrors([
                'command' => $e->getMessage().' Twoje polecenie nie przepadlo - popraw i wyslij ponownie.',
            ]);
        }

        return back()->with('created', $this->presenter->toArray($result->task));
    }

    /**
     * Odpowiedz na pytanie asystenta. Zadanie nie powstaje na nowo - to samo
     * zadanie zostaje poprawione, a dialog idzie do modelu jako historia
     * rozmowy.
     */
    public function clarify(Request $request, Task $task, TaskIntake $intake): RedirectResponse
    {
        $validated = $request->validate([
            'answer' => ['required', 'string', 'min:1', 'max:1000'],
        ], [
            'answer.required' => 'Napisz odpowiedz, zebym mial co zrozumiec.',
        ]);

        if (! $task->needsReview()) {
            // Ktos odpowiada na pytanie, ktore zdazylo zostac rozwiazane
            // w innej karcie. Nic nie psujemy i nie wolamy modelu po nic.
            return back();
        }

        try {
            $intake->clarify($task, $validated['answer']);
        } catch (InterpretationFailed $e) {
            return back()->withInput()->withErrors([
                "clarify.{$task->id}" => $e->getMessage(),
            ]);
        }

        return back();
    }

    public function toggle(Task $task): RedirectResponse
    {
        $task->status === TaskStatus::Done
            ? $task->reopen()
            : $task->markDone();

        return back();
    }

    public function destroy(Task $task): RedirectResponse
    {
        $task->delete();

        return back();
    }
}
