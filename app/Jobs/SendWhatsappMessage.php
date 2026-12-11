<?php

namespace App\Jobs;

use App\Models\Client;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Notifications\WhatsappAccessLost;
use App\Services\WhatsAppService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * Criptografado na fila (ShouldBeEncrypted): o celular e o nome do cliente e
 * o valor da cobrança não ficam em texto puro nas tabelas jobs e failed_jobs.
 */
class SendWhatsappMessage implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * Cliente, sessão ou conta excluídos de vez enquanto o job esperava na
     * fila (LGPD): não há mais o que enviar, o job sai da fila sem erro.
     */
    public bool $deleteWhenMissingModels = true;

    /**
     * Tentativas antes de desistir: falhas da Cloud API costumam ser passageiras.
     */
    public int $tries = 3;

    /**
     * Espera entre as tentativas, em segundos.
     *
     * @var array<int, int>
     */
    public array $backoff = [60, 300, 900];

    /**
     * Create a new job instance.
     *
     * Job próprio para que uma falha na Meta seja refeita sozinha, sem
     * reenviar o e-mail disparado pela mesma cobrança. A mensagem sai do
     * WhatsApp do profissional ($user), nunca de um número do sistema.
     *
     * @param  array<int, string>  $params  Parâmetros do corpo, na ordem do modelo.
     * @param  int|null  $clientId  Cliente que recebe, para o histórico de mensagens.
     */
    public function __construct(
        public User $user,
        public string $to,
        public string $template,
        public array $params = [],
        public ?int $clientId = null,
    ) {}

    /**
     * Execute the job.
     *
     * Guarda o envio com o ID que a Meta devolveu: é por ele que os avisos
     * do webhook (entregue, lida, falhou) chegam à mensagem certa.
     */
    public function handle(WhatsAppService $whatsapp): void
    {
        // Desconectado entre a cobrança e o envio (inclusive porque a Meta
        // recusou o acesso num envio anterior): a falha fica na ficha do
        // cliente, para o profissional ver e reenviar.
        if (! $whatsapp->isConfiguredFor($this->user)) {
            if ($whatsapp->isEnabled()) {
                $this->record(null, 'failed', 'O WhatsApp não estava conectado na hora do envio.');
            }

            return;
        }

        try {
            $messageId = $whatsapp->sendTemplate($this->user, $this->to, $this->template, $this->params);
        } catch (RequestException $e) {
            if (! WhatsAppService::isAuthError($e)) {
                throw $e;
            }

            // Token vencido ou revogado: tentar de novo não adianta. Desfaz a
            // conexão (as próximas cobranças vão por e-mail) e avisa uma vez.
            if ($this->user->loseWhatsappAccess('expired')) {
                $this->user->notify(new WhatsappAccessLost);
            }

            $this->record(null, 'failed', 'A Meta recusou o acesso ao WhatsApp (venceu ou foi revogado).');

            return;
        }

        if ($messageId !== null) {
            $this->record($messageId, 'accepted');
        }
    }

    /**
     * Guarda o envio com o ID que a Meta devolveu: é por ele que os avisos
     * do webhook (entregue, lida, falhou) chegam à mensagem certa. Sem ID
     * (falha antes da Meta), um ID próprio do Iwori.
     */
    protected function record(?string $messageId, string $status, ?string $error = null): void
    {
        WhatsappMessage::firstOrCreate(['wa_message_id' => $messageId ?? 'iwori-falha-'.Str::uuid()], [
            'user_id' => $this->user->id,
            // O cliente pode ter sido excluído enquanto o job esperava na fila.
            'client_id' => $this->clientId !== null && Client::withTrashed()->whereKey($this->clientId)->exists() ? $this->clientId : null,
            'direction' => WhatsappMessage::OUT,
            'contact_phone' => $this->to,
            'type' => 'template',
            'template' => $this->template,
            'status' => $status,
            'error' => $error,
            'status_at' => now(),
        ]);
    }
}
