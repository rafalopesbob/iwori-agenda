<?php

namespace App\Http\Controllers;

use App\Enums\ActivityAction;
use App\Models\Client;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * O cliente (titular dos dados) para de receber cobranças por WhatsApp pelo
 * link que vai nos e-mails (LGPD, art. 18, IX: revogação a qualquer tempo).
 *
 * Público, sem login: o link é assinado (middleware 'signed') e só serve
 * para o cliente dele. A página não mostra nome nem telefone do cliente.
 */
class WhatsappOptOutController extends Controller
{
    /**
     * Confirmação antes de sair (um GET não muda nada: leitores de e-mail
     * costumam abrir os links sozinhos para checar se são seguros).
     */
    public function show(Client $client): View
    {
        return view('whatsapp.optout', [
            'professional' => $client->user->name,
            'done' => $client->whatsapp_opt_in_at === null,
            'action' => URL::signedRoute('whatsapp.optout.store', ['client' => $client->getKey()]),
        ]);
    }

    /**
     * Registra o pedido: a autorização cai e as cobranças seguem por e-mail.
     */
    public function store(Client $client, ActivityLogger $activity): View
    {
        if ($client->whatsapp_opt_in_at !== null) {
            $client->revokeWhatsappOptIn()->save();
            $activity->log(ActivityAction::WhatsappOptOut, $client->user, $client);
        }

        return view('whatsapp.optout', [
            'professional' => $client->user->name,
            'done' => true,
            'action' => null,
        ]);
    }
}
