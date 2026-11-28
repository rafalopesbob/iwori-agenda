<?php

namespace App\Mail;

use App\Enums\EmailTemplateType;
use App\Models\ClientSession;
use App\Services\EmailTemplateService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Criptografado na fila (ShouldBeEncrypted): o texto já renderizado (nome do
 * cliente, data e hora) não fica legível nas tabelas jobs e failed_jobs.
 */
class SessionScheduledMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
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
     */
    public function __construct(
        public ClientSession $session,
    ) {
        $templates = app(EmailTemplateService::class);

        $rendered = $templates->renderFor(
            $session->client->user,
            EmailTemplateType::SessionScheduled,
            $templates->sessionVariables($session),
        );

        $this->renderedSubject = $rendered['subject'];
        $this->renderedBody = $rendered['body'];
        $this->whatsappOptOutUrl = $session->client->whatsappOptOutUrl();
    }

    /**
     * Get the message envelope.
     *
     * Sai do endereço do sistema com o nome do profissional; as respostas
     * do cliente vão para o e-mail que o profissional escolheu no Perfil.
     */
    public function envelope(): Envelope
    {
        $professional = $this->session->client->user;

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
            markdown: 'emails.session-scheduled',
            with: [
                'professionalName' => $this->session->client->user->name,
                'whatsappOptOutUrl' => $this->whatsappOptOutUrl,
            ],
        );
    }
}
