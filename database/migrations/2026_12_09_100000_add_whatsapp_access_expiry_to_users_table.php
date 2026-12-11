<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * O acesso dado pelo botão "Conectar com a Meta" vence (60 dias na
     * configuração atual): o Iwori avisa antes e, se a Meta recusar o token,
     * desfaz a conexão e diz por quê na tela WhatsApp.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('whatsapp_token_expires_at')->nullable()->after('whatsapp_connected_at')
                ->comment('Quando o acesso dado à Meta vence (vazio: não vence ou não informado)');
            $table->timestamp('whatsapp_expiry_notified_at')->nullable()->after('whatsapp_token_expires_at')
                ->comment('Quando o profissional foi avisado de que o acesso vai vencer');
            $table->timestamp('whatsapp_access_lost_at')->nullable()->after('whatsapp_expiry_notified_at')
                ->comment('Quando o Iwori perdeu o acesso ao WhatsApp sem o profissional desconectar');
            $table->string('whatsapp_access_lost_reason', 20)->nullable()->after('whatsapp_access_lost_at')
                ->comment('expired (a Meta recusou o token) ou removed (desconectado na Meta)');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'whatsapp_token_expires_at',
                'whatsapp_expiry_notified_at',
                'whatsapp_access_lost_at',
                'whatsapp_access_lost_reason',
            ]);
        });
    }
};
