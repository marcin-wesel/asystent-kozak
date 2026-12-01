<?php

namespace App\Models;

use App\Enums\TaskStatus;
use Carbon\CarbonInterface;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    /**
     * Wartosci domyslne powtorzone za migracja celowo: swiezo utworzony model
     * ma wtedy poprawny status jeszcze przed odczytem z bazy, wiec kod nie
     * musi pamietac o ->refresh() ani lapac nulla.
     */
    protected $attributes = [
        'status' => TaskStatus::Open->value,
        'source' => 'cli',
        'due_has_time' => false,
    ];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'completed_at' => 'datetime',
            'due_has_time' => 'boolean',
            'status' => TaskStatus::class,
        ];
    }

    /** @return HasMany<AiInterpretation, $this> */
    public function interpretations(): HasMany
    {
        return $this->hasMany(AiInterpretation::class);
    }

    /**
     * Kolejnosc dla listy: najpilniejsze na gorze, zadania bez terminu na
     * koncu. SQLite i MySQL sortuja NULL-e inaczej, wiec kolejnosc wymuszamy
     * jawnie, a nie liczymy na domyslne zachowanie bazy.
     */
    public function scopeByDueDate(Builder $query): Builder
    {
        return $query
            ->orderByRaw('due_at is null')
            ->orderBy('due_at')
            ->orderBy('id');
    }

    public function scopeNotDone(Builder $query): Builder
    {
        return $query->whereIn('status', [TaskStatus::Open, TaskStatus::NeedsReview]);
    }

    public function markDone(): void
    {
        $this->update([
            'status' => TaskStatus::Done,
            'completed_at' => now(),
        ]);
    }

    /**
     * Odhaczenie przez pomylke musi dac sie cofnac. Zadanie wraca do stanu
     * otwartego, a nie do weryfikacji - powod weryfikacji, jesli byl, zostal
     * juz raz obejrzany przez czlowieka.
     */
    public function reopen(): void
    {
        $this->update([
            'status' => TaskStatus::Open,
            'completed_at' => null,
        ]);
    }

    /**
     * Termin w strefie uzytkownika. W bazie trzymamy UTC, czlowiekowi
     * pokazujemy jego wlasna godzine - przeliczenie jest w jednym miejscu.
     */
    public function dueAtLocal(): ?CarbonInterface
    {
        return $this->due_at?->copy()->setTimezone(config('assistant.timezone'));
    }

    public function needsReview(): bool
    {
        return $this->status === TaskStatus::NeedsReview;
    }
}
