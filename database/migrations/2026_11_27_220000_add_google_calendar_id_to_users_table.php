<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Agenda própria do Iwori no Google ("Agenda Iwori"), criada ao conectar
     * com a permissão mínima (calendar.app.created). Vazio em conexões
     * antigas, que seguem na agenda principal até o profissional reconectar.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('google_calendar_id')->nullable()->after('google_token_expires_at')
                ->comment('ID da agenda "Agenda Iwori" no Google do profissional');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('google_calendar_id');
        });
    }
};
