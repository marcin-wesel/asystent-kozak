<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dziennik kazdego zapytania do AI.
     *
     * Istnieje dla jednego celu: zebym mogl poprawiac prompt na podstawie
     * tego, co model FAKTYCZNIE zwrocil, a nie na podstawie zgadywania.
     */
    public function up(): void
    {
        Schema::create('ai_interpretations', function (Blueprint $table): void {
            $table->id();

            // Nullable celowo. Gdy odpowiedz AI nie przejdzie walidacji i nie
            // powstanie zadne zadanie, wpis w dzienniku MUSI zostac - inaczej
            // dokladnie te przypadki, ktore chce debugowac, byly niewidoczne.
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();

            $table->string('source')->default('cli');
            $table->text('input');

            $table->string('provider')->nullable();
            $table->string('model')->nullable();

            // Surowa odpowiedz modelu, bez zadnej obrobki.
            $table->json('raw_response')->nullable();

            // Co odrzucila walidacja. Pusta tablica = odpowiedz byla czysta.
            $table->json('validation_errors')->nullable();

            // Termin po przeliczeniu przez kod (UTC). Rozjazd miedzy tym,
            // co zwrocilo AI, a tym, co wyliczyl kod, widac tu na pierwszy
            // rzut oka.
            $table->dateTime('resolved_due_at')->nullable();

            // Wyjatek, gdy zapytanie w ogole nie doszlo (brak klucza,
            // timeout, model niedostepny).
            $table->text('error')->nullable();

            $table->unsignedInteger('duration_ms')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_interpretations');
    }
};
