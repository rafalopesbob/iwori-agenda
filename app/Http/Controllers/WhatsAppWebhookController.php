<?php

namespace App\Http\Controllers;

use App\Services\WhatsAppService;
use App\Services\WhatsAppWebhookHandler;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Avisos da Meta (webhook) sobre o WhatsApp dos profissionais conectados pelo
 * botão "Conectar com a Meta". Cadastrado no app do Iwori na Meta
 * (DEPLOY.md, 4.6.3).
 */
class WhatsAppWebhookController extends Controller
{
    public function __construct(
        private WhatsAppService $whatsapp,
        private WhatsAppWebhookHandler $handler,
    ) {}

    /**
     * Verificação do endereço: a Meta manda o token combinado e espera o
     * hub.challenge de volta. O PHP troca o "." dos nomes por "_".
     */
    public function verify(Request $request): Response
    {
        $expected = (string) config('services.whatsapp.webhook_verify_token');

        abort_unless(
            $expected !== ''
                && $request->query('hub_mode') === 'subscribe'
                && hash_equals($expected, (string) $request->query('hub_verify_token')),
            403,
        );

        return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    /**
     * Um aviso da Meta. Só vale com a assinatura do app (X-Hub-Signature-256).
     * Responde 200 mesmo quando não há o que fazer, senão a Meta repete o
     * aviso por dias.
     */
    public function handle(Request $request): Response
    {
        abort_unless($this->whatsapp->hasValidSignature($request->getContent(), $request->header('X-Hub-Signature-256')), 403);

        $payload = json_decode($request->getContent(), true);

        if (is_array($payload) && ($payload['object'] ?? null) === 'whatsapp_business_account') {
            $this->handler->handle($payload);
        }

        return response('', 200);
    }
}
