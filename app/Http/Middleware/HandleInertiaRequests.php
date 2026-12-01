<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * Dane dostepne na kazdej stronie.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),

            // Swiezo dodane zadanie - frontend uzywa go tylko do animacji
            // wejscia; zrodlem prawdy o liscie pozostaje props 'tasks'.
            'flash' => [
                'created' => fn () => $request->session()->get('created'),
            ],
        ];
    }
}
