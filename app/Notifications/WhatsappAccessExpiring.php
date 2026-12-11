<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * O acesso que o profissional deu ao Iwori pelo botão "Conectar com a Meta"
 * vence em poucos dias: conectar de novo mantém as cobranças no WhatsApp.
 */
class WhatsappAccessExpiring extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public Carbon $expiresAt,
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
        $date = $this->expiresAt->timezone('America/Sao_Paulo')->format('d/m/Y');

        return (new MailMessage)
            ->subject('Conecte o WhatsApp de novo até '.$date)
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line('O acesso que você deu ao Agenda Iwori para enviar as cobranças pelo seu WhatsApp vence em '.$date.'. É uma regra da Meta.')
            ->line('Para as cobranças continuarem saindo pelo WhatsApp, abra a tela WhatsApp e clique em "Conectar com a Meta". Leva menos de um minuto, e o número continua o mesmo.')
            ->action('Conectar de novo', route('whatsapp.edit'))
            ->line('Se o acesso vencer, as cobranças voltam a ir por e-mail até você conectar de novo.');
    }
}
