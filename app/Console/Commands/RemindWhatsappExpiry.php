<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\WhatsappAccessExpiring;
use Illuminate\Console\Command;

/**
 * Avisa, uma vez, quem conectou o WhatsApp pelo botão da Meta e tem o
 * acesso vencendo nos próximos dias. Roda todo dia (bootstrap/app.php).
 */
class RemindWhatsappExpiry extends Command
{
    /**
     * Com quantos dias de antecedência avisar.
     */
    public const DAYS_BEFORE = 7;

    /**
     * @var string
     */
    protected $signature = 'whatsapp:remind-expiry';

    /**
     * @var string
     */
    protected $description = 'Avisa os profissionais cujo acesso ao WhatsApp (botão da Meta) vence em breve';

    public function handle(): int
    {
        $users = User::query()
            ->whereNotNull('whatsapp_token')
            ->whereNotNull('whatsapp_token_expires_at')
            ->whereNull('whatsapp_expiry_notified_at')
            ->whereBetween('whatsapp_token_expires_at', [now(), now()->addDays(self::DAYS_BEFORE)])
            ->get();

        foreach ($users as $user) {
            $user->notify(new WhatsappAccessExpiring($user->whatsapp_token_expires_at));
            $user->forceFill(['whatsapp_expiry_notified_at' => now()])->save();
        }

        $this->info("Avisos de vencimento do WhatsApp: {$users->count()}");

        return self::SUCCESS;
    }
}
