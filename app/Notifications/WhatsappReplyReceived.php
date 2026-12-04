<?php

namespace App\Notifications;

use App\Models\Client;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Aviso ao profissional de que um cliente respondeu pelo WhatsApp. Só nos
 * números usados apenas pela API: na coexistência a resposta já chega no
 * celular dele.
 *
 * O texto da resposta não vai no e-mail (LGPD, art. 6º, III): o profissional
 * lê no Iwori. Criptografado na fila, como as demais mensagens com dados
 * pessoais.
 */
class WhatsappReplyReceived extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /**
     * Cliente excluído de vez enquanto o aviso esperava na fila: não há mais
     * o que avisar.
     */
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public ?Client $client = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $name = $this->client?->name;

        return (new MailMessage)
            ->subject($name ? $name.' respondeu no WhatsApp' : 'Nova mensagem no seu WhatsApp')
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line($name
                ? $name.' respondeu pelo WhatsApp ao número conectado ao Agenda Iwori.'
                : 'Um número que não está entre os seus clientes mandou mensagem para o WhatsApp conectado ao Agenda Iwori.')
            ->line('O número conectado é usado só pelo envio automático, então as respostas aparecem apenas no Agenda Iwori. Por segurança, o texto não vem neste e-mail.')
            ->action('Ver a mensagem', $this->client
                ? route('clients.show', $this->client).'#whatsapp'
                : route('whatsapp.edit').'#respostas');
    }
}
