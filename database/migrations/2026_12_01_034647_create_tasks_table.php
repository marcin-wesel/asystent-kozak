<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();

            $table->string('title');

            // Oryginalne polecenie uzytkownika - zawsze, bez wyjatkow.
            // Gdy AI zrozumie cos zle, to jest jedyne zrodlo prawdy o tym,
            // co uzytkownik naprawde powiedzial.
            $table->text('original_input');

            // Skad przyszlo zadanie. Dzis zawsze 'cli', ale kolumna istnieje
            // od poczatku, zeby mail/telefon/webhook nie wymagaly migracji
            // i zmiany zapytan.
            $table->string('source')->default('cli');

            // Termin w UTC. NULL znaczy "zadanie bez terminu" i jest
            // poprawnym, zamierzonym stanem - nie brakiem danych.
            $table->dateTime('due_at')->nullable();

            // Czy godzina niesie informacje od uzytkownika, czy jest tylko
            // technicznym wypelnieniem. "jutro rano" => true, "za tydzien"
            // => false. Bez tego nie da sie odroznic terminu calodniowego
            // od spotkania o 9:00.
            $table->boolean('due_has_time')->default(false);

            $table->string('status')->default('open'); // open | done | needs_review

            // Dlaczego zadanie czeka na weryfikacje - po polsku, dla mnie.
            $table->text('review_reason')->nullable();

            // Pytanie, ktore asystent chcialby zadac, zeby domknac sprawe.
            $table->text('clarifying_question')->nullable();

            $table->dateTime('completed_at')->nullable();

            $table->timestamps();

            $table->index(['status', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
