<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * A Meta recusou o acesso do Iwori ao WhatsApp do profissional (venceu ou
 * foi revogado). A conexão foi desfeita: as próximas cobranças vão por
 * e-mail, e as que não saíram aparecem como "Falhou" na ficha do cliente.
 */
class WhatsappAccessLost extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('O WhatsApp foi desconectado do Agenda Iwori')
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line('A Meta encerrou o acesso do Agenda Iwori ao seu WhatsApp. Isso acontece quando o acesso vence ou é revogado na Meta.')
            ->line('Até você conectar de novo, as cobranças vão por e-mail. As que não saíram pelo WhatsApp aparecem como "Falhou" na ficha de cada cliente: dá para reenviar pelos botões "WhatsApp" de Cobranças.')
            ->action('Conectar de novo', route('whatsapp.edit'));
    }
}
