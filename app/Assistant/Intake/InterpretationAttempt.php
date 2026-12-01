<?php

namespace App\Assistant\Intake;

use App\Assistant\Dates\ResolvedDue;
use App\Assistant\Validation\ValidatedInterpretation;
use App\Models\AiInterpretation;

/**
 * Wynik jednego zapytania do modelu, juz zwalidowany i z przeliczonym
 * terminem - ale jeszcze przed decyzja, co z tym zrobic.
 *
 * Istnieje, zeby pierwsze zrozumienie polecenia i runda doprecyzowania
 * dzielily dokladnie te sama droge przez AI, walidacje i resolver,
 * a roznily sie tylko tym, co pozniej robia z wynikiem.
 */
final readonly class InterpretationAttempt
{
    public function __construct(
        public AiInterpretation $log,
        public ValidatedInterpretation $interpretation,
        public ResolvedDue $due,
    ) {}
}
