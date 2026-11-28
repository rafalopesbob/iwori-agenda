<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Prova da autorização para cobranças por WhatsApp (como o cliente
     * autorizou) e o registro de quando ele pediu para sair pelo link dos
     * e-mails. Autorizações antigas ficam sem a forma até a próxima edição.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('whatsapp_opt_in_method', 20)->nullable()->after('whatsapp_opt_in_at')
                ->comment('Como o cliente autorizou (WhatsappOptInMethod)');
            $table->timestamp('whatsapp_opt_out_at')->nullable()->after('whatsapp_opt_in_method')
                ->comment('Quando o cliente pediu para não receber mais por WhatsApp');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_opt_in_method', 'whatsapp_opt_out_at']);
        });
    }
};
