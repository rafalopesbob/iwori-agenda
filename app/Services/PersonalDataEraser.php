<?php

namespace App\Services;

use App\Jobs\RemoveGoogleCalendarEvents;
use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Eliminação definitiva de dados pessoais (LGPD, arts. 16 e 18, VI).
 *
 * O banco apaga as linhas filhas pelas chaves estrangeiras (cascadeOnDelete):
 * cliente → sessões e cobranças; profissional → clientes, cobranças e textos
 * das mensagens. O que fica fora do banco é apagado aqui: comprovantes e
 * fotos no disco de uploads e os eventos no Google Agenda.
 */
class PersonalDataEraser
{
    public function __construct(
        private GoogleCalendarService $calendar,
    ) {}

    /**
     * Exclui de vez o cliente, com sessões, cobranças, comprovantes e os
     * eventos dele no Google Agenda do profissional.
     */
    public function eraseClient(Client $client): void
    {
        $this->releaseClientFiles($client);

        $client->forceDelete();
    }

    /**
     * Apaga o que é do cliente fora do banco. Usado antes da exclusão
     * definitiva, inclusive pela limpeza automática (Client::pruning).
     */
    public function releaseClientFiles(Client $client): void
    {
        $receipts = $client->charges()->whereNotNull('receipt_path')->pluck('receipt_path')->all();

        if ($receipts !== []) {
            Storage::disk(config('filesystems.uploads'))->delete($receipts);
        }

        $eventIds = $client->sessions()->withTrashed()->whereNotNull('google_event_id')->pluck('google_event_id')->all();
        $user = $client->user;

        // O job leva só os IDs dos eventos, não as sessões, que já não vão existir.
        if ($eventIds !== [] && $user !== null && $user->hasGoogleCalendar() && $this->calendar->isConfigured()) {
            RemoveGoogleCalendarEvents::dispatch($user, $eventIds);
        }
    }

    /**
     * Exclui de vez a conta do profissional e tudo o que está nela.
     *
     * Os eventos já criados no Google Agenda ficam na agenda do próprio
     * profissional: o acesso do app é revogado e ele decide o que fazer.
     */
    public function eraseUser(User $user): void
    {
        // Melhor esforço: se o Google não responder, a conta é excluída mesmo assim.
        rescue(fn () => $this->calendar->disconnect($user), report: false);

        $disk = Storage::disk(config('filesystems.uploads'));

        DB::transaction(function () use ($user) {
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();

            $user->delete();
        });

        $disk->deleteDirectory("avatars/{$user->id}");
        $disk->deleteDirectory("receipts/{$user->id}");
    }
}
