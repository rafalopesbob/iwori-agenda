<?php

namespace App\Services;

use App\Enums\WhatsappConnection;
use App\Models\Client;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Notifications\WhatsappReplyReceived;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Trata os avisos da Meta (webhook do WhatsApp):
 *
 * - statuses: situação das cobranças enviadas (enviada, entregue, lida, falhou);
 * - messages: respostas dos clientes, guardadas só nos números usados apenas
 *   pela API, porque não chegam em mais nenhum lugar. Na coexistência o
 *   profissional vê tudo no app WhatsApp Business, e o Iwori não guarda as
 *   conversas dele (LGPD, art. 6º, III);
 * - account_update: o profissional desconectou o Iwori na Meta ou a conta
 *   foi apagada.
 *
 * Os demais avisos (modelos, ecos e histórico do app Business) não têm o que
 * guardar: a situação dos modelos é consultada na hora, na tela WhatsApp.
 */
class WhatsAppWebhookHandler
{
    /**
     * account_update: o Iwori perdeu o acesso à conta do WhatsApp.
     */
    private const REMOVAL_EVENTS = ['PARTNER_REMOVED', 'PARTNER_APP_UNINSTALLED', 'ACCOUNT_DELETED'];

    /**
     * Um aviso por cliente a cada meia hora, mesmo que ele mande várias mensagens.
     */
    private const NOTICE_MINUTES = 30;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(array $payload): void
    {
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = is_array($change['value'] ?? null) ? $change['value'] : [];

                match ($change['field'] ?? null) {
                    'messages' => $this->messages($value),
                    'account_update' => $this->accountUpdate($entry, $value),
                    default => null,
                };
            }
        }
    }

    /**
     * @param  array<string, mixed>  $value
     */
    protected function messages(array $value): void
    {
        $phoneNumberId = $value['metadata']['phone_number_id'] ?? null;
        $user = $phoneNumberId ? User::where('whatsapp_phone_number_id', (string) $phoneNumberId)->first() : null;

        if ($user === null) {
            return;
        }

        foreach ($value['statuses'] ?? [] as $status) {
            $this->status($user, $status);
        }

        if ($user->whatsappConnection() === WhatsappConnection::Coexistence) {
            return;
        }

        foreach ($value['messages'] ?? [] as $incoming) {
            $this->incoming($user, $incoming);
        }
    }

    /**
     * @param  array<string, mixed>  $status
     */
    protected function status(User $user, array $status): void
    {
        $message = WhatsappMessage::where('user_id', $user->id)
            ->where('wa_message_id', (string) ($status['id'] ?? ''))
            ->first();

        if ($message === null) {
            return;
        }

        $error = $status['errors'][0] ?? null;

        $message->applyStatus(
            (string) ($status['status'] ?? ''),
            $error ? trim(($error['error_data']['details'] ?? $error['message'] ?? $error['title'] ?? 'Erro').' ('.($error['code'] ?? '?').')') : null,
            $this->time($status['timestamp'] ?? null),
        );
    }

    /**
     * @param  array<string, mixed>  $incoming
     */
    protected function incoming(User $user, array $incoming): void
    {
        $id = (string) ($incoming['id'] ?? '');
        $from = preg_replace('/\D+/', '', (string) ($incoming['from'] ?? ''));
        $type = (string) ($incoming['type'] ?? 'unknown');

        if ($id === '' || $from === '' || $type === 'system') {
            return;
        }

        $client = $this->findClient($user, $from);

        $message = WhatsappMessage::firstOrCreate(['wa_message_id' => $id], [
            'user_id' => $user->id,
            'client_id' => $client?->id,
            'direction' => WhatsappMessage::IN,
            'contact_phone' => mb_substr($from, 0, 20),
            'type' => mb_substr($type, 0, 30),
            'body' => $this->text($incoming),
            'created_at' => $this->time($incoming['timestamp'] ?? null) ?? now(),
        ]);

        // A Meta repete o aviso quando não recebe resposta a tempo: só avisa uma vez.
        if ($message->wasRecentlyCreated
            && Cache::add('whatsapp-reply-notice:'.$user->id.':'.($client?->id ?? 'unknown'), true, now()->addMinutes(self::NOTICE_MINUTES))) {
            $user->notify(new WhatsappReplyReceived($client));
        }
    }

    /**
     * Cliente do profissional com esse celular. O filtro pelos 4 últimos
     * dígitos só evita carregar todos os clientes; quem decide é
     * Client::matchesWhatsapp (que trata o nono dígito).
     */
    protected function findClient(User $user, string $from): ?Client
    {
        return $user->clients()
            ->where('phone', 'like', '%'.substr($from, -4).'%')
            ->get()
            ->first(fn (Client $client) => $client->matchesWhatsapp($from));
    }

    /**
     * Texto da resposta. De fotos, áudios e documentos o Iwori não baixa o
     * arquivo: guarda só a legenda, quando há.
     *
     * @param  array<string, mixed>  $incoming
     */
    protected function text(array $incoming): ?string
    {
        $type = $incoming['type'] ?? null;

        $text = match ($type) {
            'text' => $incoming['text']['body'] ?? null,
            'button' => $incoming['button']['text'] ?? null,
            'interactive' => $incoming['interactive']['button_reply']['title'] ?? $incoming['interactive']['list_reply']['title'] ?? null,
            'reaction' => $incoming['reaction']['emoji'] ?? null,
            default => is_string($type) ? ($incoming[$type]['caption'] ?? null) : null,
        };

        return is_string($text) && $text !== '' ? mb_substr($text, 0, 4096) : null;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  array<string, mixed>  $value
     */
    protected function accountUpdate(array $entry, array $value): void
    {
        if (! in_array($value['event'] ?? null, self::REMOVAL_EVENTS, true)) {
            return;
        }

        $wabaId = (string) ($value['waba_info']['waba_id'] ?? $entry['id'] ?? '');

        if ($wabaId === '') {
            return;
        }

        // Só quem conectou pelo botão da Meta: na conexão manual o token é do
        // app do próprio profissional, e não depende do Iwori.
        User::where('whatsapp_business_account_id', $wabaId)->get()
            ->filter(fn (User $user) => $user->whatsappConnection()?->viaMeta())
            ->each(fn (User $user) => $user->loseWhatsappAccess('removed'));
    }

    protected function time(mixed $timestamp): ?Carbon
    {
        return is_numeric($timestamp) ? Carbon::createFromTimestamp((int) $timestamp) : null;
    }
}
