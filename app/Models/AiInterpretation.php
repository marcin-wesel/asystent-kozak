<?php

namespace App\Models;

use Database\Factories\AiInterpretationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiInterpretation extends Model
{
    /** @use HasFactory<AiInterpretationFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_clarification' => 'boolean',
            'raw_response' => 'array',
            'validation_errors' => 'array',
            'resolved_due_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function wasClean(): bool
    {
        return blank($this->validation_errors) && blank($this->error);
    }
}
