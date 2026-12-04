<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Conexão pelo botão "Conectar com a Meta" (Embedded Signup), com o app do
     * Iwori como Tech Provider. Vazio nas conexões antigas, todas manuais.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('whatsapp_connection', 20)->nullable()->after('whatsapp_template')
                ->comment('manual, meta ou coexistencia (App\Enums\WhatsappConnection)');
            $table->text('whatsapp_pin')->nullable()->after('whatsapp_connection')
                ->comment('PIN da verificação em duas etapas do número registrado pelo Iwori, criptografado');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_connection', 'whatsapp_pin']);
        });
    }
};
