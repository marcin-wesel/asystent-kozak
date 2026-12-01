<?php

namespace App\Assistant\Intake;

use App\Assistant\Dates\ResolvedDue;
use App\Assistant\Validation\ValidatedInterpretation;
use App\Models\AiInterpretation;
use App\Models\Task;

/**
 * Wynik przyjecia polecenia: zapisane zadanie plus wszystko, co doprowadzilo
 * do takiego wlasnie zapisu. CLI korzysta z tego, zeby pokazac nie tylko
 * efekt, ale i droge - a przy --verbose takze surowa odpowiedz modelu.
 */
final readonly class IntakeResult
{
    public function __construct(
        public Task $task,
        public AiInterpretation $interpretation,
        public ValidatedInterpretation $validated,
        public ResolvedDue $due,
    ) {}
}
