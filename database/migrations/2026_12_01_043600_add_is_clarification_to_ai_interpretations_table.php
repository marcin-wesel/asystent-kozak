<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_interpretations', function (Blueprint $table): void {
            // Odrozenia pierwsze zrozumienie polecenia od ponownego, po
            // odpowiedzi uzytkownika na pytanie asystenta. Bez tej flagi
            // dwa wpisy dla jednego zadania wygladaja w dzienniku identycznie,
            // a przy poprawianiu promptu to wlasnie ta roznica jest ciekawa:
            // czy model nie zrozumial od razu, czy nie poradzil sobie
            // z doprecyzowaniem.
            $table->boolean('is_clarification')->default(false)->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('ai_interpretations', function (Blueprint $table): void {
            $table->dropColumn('is_clarification');
        });
    }
};
