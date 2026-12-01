<?php

namespace App\Providers;

use App\Assistant\Dates\DueDateResolver;
use App\Assistant\Support\TaskPresenter;
use App\Assistant\Support\TitleNormalizer;
use App\Assistant\Validation\InterpretationValidator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Klasy asystenta dostaja konfiguracje przez konstruktor, a nie czytaja
     * config() w swoim wnetrzu. Dzieki temu daja sie testowac jednostkowo
     * bez bootowania aplikacji, a tutaj jest jedyne miejsce, ktore wie,
     * skad bierze sie ich ustawienie.
     */
    public function register(): void
    {
        $this->app->singleton(DueDateResolver::class, fn () => DueDateResolver::fromConfig());
        $this->app->singleton(InterpretationValidator::class, fn () => InterpretationValidator::fromConfig());
        $this->app->singleton(TitleNormalizer::class, fn () => TitleNormalizer::fromConfig());
        $this->app->singleton(TaskPresenter::class, fn () => TaskPresenter::fromConfig());
    }

    public function boot(): void
    {
        //
    }
}
