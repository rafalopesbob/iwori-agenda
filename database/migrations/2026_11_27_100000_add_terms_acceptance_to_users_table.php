<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Registro do aceite dos Termos de Uso e da Política de Privacidade.
     * Contas que já existiam ficam sem aceite e são levadas à tela de aceite
     * no próximo acesso.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('terms_version', 20)->nullable()->after('email_verified_at')
                ->comment('Versão dos Termos e da Política aceita (config legal.version)');
            $table->timestamp('terms_accepted_at')->nullable()->after('terms_version')
                ->comment('Quando o profissional aceitou essa versão');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['terms_version', 'terms_accepted_at']);
        });
    }
};
