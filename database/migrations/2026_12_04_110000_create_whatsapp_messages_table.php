<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Mensagens de WhatsApp do profissional com os clientes: as cobranças
     * enviadas (com a situação que a Meta informa: entregue, lida, falhou) e
     * as respostas recebidas pelo webhook nos números usados só pela API.
     * Saem junto com o cliente ou a conta (chaves estrangeiras) e, depois de
     * legal.retention.whatsapp_messages_months, pelo model:prune.
     */
    public function up(): void
    {
        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('direction', 3)->comment('out: enviada pelo Iwori; in: resposta recebida');
            $table->string('wa_message_id', 191)->unique()->comment('ID da mensagem na Meta (wamid)');
            $table->string('contact_phone', 20)->comment('Número do cliente, só dígitos (wa_id)');
            $table->string('type', 30)->comment('template, text, image, audio...');
            $table->string('template', 100)->nullable();
            $table->text('body')->nullable()->comment('Texto da resposta, criptografado');
            $table->string('status', 20)->nullable()->comment('Envio: accepted, sent, delivered, read ou failed');
            $table->string('error')->nullable();
            $table->timestamp('status_at')->nullable();
            $table->timestamps();

            $table->index(['client_id', 'created_at']);
            $table->index(['user_id', 'direction', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
    }
};
