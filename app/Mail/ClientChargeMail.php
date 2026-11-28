<?php

namespace App\Mail;

use App\Enums\EmailTemplateType;
use App\Models\Client;
use App\Models\ClientSession;
use App\Services\ChargeEmailTracker;
use App\Services\EmailTemplateService;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Criptografado na fila (ShouldBeEncrypted): o assunto e o corpo já
 * renderizados (nome do cliente, sessões e valores) não ficam legíveis nas
 * tabelas jobs e failed_jobs.
 */
class ClientChargeMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * Cliente, sessão ou conta excluídos de vez enquanto o job esperava na
     * fila (LGPD): não há mais o que enviar, o job sai da fila sem erro.
     */
    public bool $deleteWhenMissingModels = true;

    public string $renderedSubject;

    public string $renderedBody;

    /**
     * Link para o cliente parar as cobranças por WhatsApp (null se não recebe).
     */
    public ?string $whatsappOptOutUrl;

    /**
     * Create a new message instance.
     *
     * Assunto e corpo são renderizados aqui (momento do dispatch) a partir
     * do template do profissional, com fallback para o padrão do sistema.
     *
     * @param  Collection<int, ClientSession>  $sessions
     * @param  int|null  $chargeId  Cobrança registrada; com ela, o envio e a falha
     *                              ficam marcados na cobrança (ChargeEmailTracker).
     */
    public function __construct(
        public Client $client,
        public Collection $sessions,
        public float $total,
        public CarbonInterface $start,
        public CarbonInterface $end,
        public ?int $chargeId = null,
    ) {
        $templates = app(EmailTemplateService::class);

        $rendered = $templates->renderFor(
            $client->user,
            EmailTemplateType::Charge,
            $templates->chargeVariables($client, $sessions, $total, $start, $end),
        );

        $this->renderedSubject = $rendered['subject'];
        $this->renderedBody = $rendered['body'];
        $this->whatsappOptOutUrl = $client->whatsappOptOutUrl();
    }

    /**
     * Get the message envelope.
     *
     * Sai do endereço do sistema com o nome do profissional; as respostas
     * do cliente vão para o e-mail que o profissional escolheu no Perfil.
     */
    public function envelope(): Envelope
    {
        $professional = $this->client->user;

        return new Envelope(
            from: new Address(config('mail.from.address'), $professional->name),
            replyTo: [new Address($professional->replyToAddress(), $professional->name)],
            subject: $this->renderedSubject,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'emails.client-charge',
            with: [
                'professionalName' => $this->client->user->name,
                'whatsappOptOutUrl' => $this->whatsappOptOutUrl,
            ],
        );
    }

    /**
     * Chamado pela fila quando todas as tentativas de envio falharam.
     */
    public function failed(Throwable $exception): void
    {
        if ($this->chargeId) {
            app(ChargeEmailTracker::class)->failed($this->chargeId);
        }
    }
}
