<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Registro de acessos e de operações com dados pessoais (LGPD, art. 37;
     * Marco Civil da Internet, art. 15). Fica 6 meses e é apagado pelo
     * model:prune (ActivityLog::prunable).
     */
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            // Sem chave estrangeira de propósito: o registro de acesso precisa
            // continuar pelo prazo legal mesmo depois que a conta é excluída.
            $table->unsignedBigInteger('user_id')->nullable()->index()
                ->comment('Conta em que a ação aconteceu');
            $table->string('action', 40)->comment('ActivityAction');
            $table->string('subject_type', 20)->nullable()->comment('client ou charge');
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
