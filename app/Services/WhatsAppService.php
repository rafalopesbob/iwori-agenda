<?php

namespace App\Services;

use App\Enums\WhatsappConnection;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Envio de mensagens pela WhatsApp Cloud API (Meta), sempre a partir do
 * número do próprio profissional. Não existe número do sistema: cada um
 * conecta o seu WhatsApp na tela WhatsApp, e as credenciais ficam no
 * cadastro dele (token criptografado).
 */
class WhatsAppService
{
    protected const GRAPH_URL = 'https://graph.facebook.com';

    /**
     * Modelo de cobrança que o sistema cria e usa quando o profissional
     * não escolhe outro. Corpo com 3 variáveis: cliente, valor e período.
     */
    public const DEFAULT_TEMPLATE = 'cobranca_iwori';

    /**
     * Texto do modelo de cobrança enviado para aprovação da Meta.
     *
     * O app não recebe as respostas (não há webhook) e o número ligado à API
     * não está em nenhum celular: o texto não pode convidar o cliente a
     * responder por aqui.
     */
    public const DEFAULT_TEMPLATE_BODY = 'Olá, {{1}}! O valor das suas sessões é {{2}}, referente a {{3}}. '
        .'Esta é uma mensagem automática e as respostas por aqui não são lidas. '
        .'Para tirar dúvidas, fale comigo pelo contato de sempre.';

    /**
     * Modelo padrão de quem conectou com coexistência: o número continua no
     * app WhatsApp Business do profissional, então a resposta chega a ele.
     */
    public const REPLY_TEMPLATE = 'cobranca_iwori_resposta';

    public const REPLY_TEMPLATE_BODY = 'Olá, {{1}}! O valor das suas sessões é {{2}}, referente a {{3}}. '
        .'Se tiver alguma dúvida, é só responder esta mensagem.';

    /**
     * Modelo padrão para o jeito como o WhatsApp foi conectado.
     */
    public static function defaultTemplateFor(?WhatsappConnection $connection): string
    {
        return $connection === WhatsappConnection::Coexistence ? self::REPLY_TEMPLATE : self::DEFAULT_TEMPLATE;
    }

    /**
     * Texto do modelo padrão para o jeito como o WhatsApp foi conectado.
     */
    public static function defaultTemplateBodyFor(?WhatsappConnection $connection): string
    {
        return $connection === WhatsappConnection::Coexistence ? self::REPLY_TEMPLATE_BODY : self::DEFAULT_TEMPLATE_BODY;
    }

    /**
     * Envio automático liberado neste ambiente (desligado na demonstração).
     */
    public function isEnabled(): bool
    {
        return (bool) config('services.whatsapp.enabled', true);
    }

    /**
     * Botão "Conectar com a Meta" disponível: o app do Iwori na Meta está
     * configurado (ID, chave secreta e configuração do login).
     */
    public function isEmbeddedSignupAvailable(): bool
    {
        return $this->isEnabled()
            && filled(config('services.whatsapp.app_id'))
            && filled(config('services.whatsapp.app_secret'))
            && filled(config('services.whatsapp.config_id'));
    }

    /**
     * O profissional conectou o WhatsApp dele e o envio está liberado?
     */
    public function isConfiguredFor(?User $user): bool
    {
        return $this->isEnabled() && $user !== null && $user->hasWhatsapp();
    }

    /**
     * Envia um modelo aprovado pela Meta do número do profissional para o
     * número do cliente (E.164, sem +).
     *
     * Mensagens fora da janela de 24h exigem modelo aprovado, por isso a
     * cobrança usa sempre modelo.
     *
     * @param  array<int, string|int|float>  $params  Parâmetros do corpo, na ordem do modelo.
     * @return string|null ID da mensagem na Meta (wamid), ou null quando nada foi enviado.
     */
    public function sendTemplate(User $user, string $to, string $template, array $params = []): ?string
    {
        if (! $this->isConfiguredFor($user)) {
            return null;
        }

        return $this->client($user->whatsapp_token)
            ->post($this->url($user->whatsapp_phone_number_id.'/messages'), [
                'messaging_product' => 'whatsapp',
                'to' => $to,
                'type' => 'template',
                'template' => [
                    'name' => $template,
                    'language' => ['code' => 'pt_BR'],
                    'components' => [
                        [
                            'type' => 'body',
                            'parameters' => array_map(
                                fn ($param) => ['type' => 'text', 'text' => (string) $param],
                                array_values($params),
                            ),
                        ],
                    ],
                ],
            ])
            ->throw()
            ->json('messages.0.id');
    }

    /**
     * Confere na Meta o número e o token informados pelo profissional.
     *
     * @return array{display_phone: string, verified_name: ?string}
     *
     * @throws WhatsAppConnectionException quando a Meta recusa ou não responde.
     */
    public function verify(string $phoneNumberId, string $token): array
    {
        try {
            $data = $this->client($token)
                ->get($this->url($phoneNumberId), ['fields' => 'display_phone_number,verified_name'])
                ->throw()
                ->json();
        } catch (RequestException $e) {
            throw new WhatsAppConnectionException($this->metaError($e));
        } catch (ConnectionException) {
            throw new WhatsAppConnectionException('A Meta não respondeu. Tente de novo em alguns minutos.');
        }

        if (empty($data['display_phone_number'])) {
            throw new WhatsAppConnectionException('A Meta não reconheceu este ID de número.');
        }

        return [
            'display_phone' => (string) $data['display_phone_number'],
            'verified_name' => $data['verified_name'] ?? null,
        ];
    }

    /**
     * Situação do modelo de cobrança na conta do profissional: 'APPROVED',
     * 'PENDING', 'REJECTED' etc., 'missing' quando não existe, ou null
     * quando não deu para consultar.
     */
    public function templateStatus(User $user): ?string
    {
        if (! $this->isConfiguredFor($user) || blank($user->whatsapp_business_account_id)) {
            return null;
        }

        try {
            $templates = $this->client($user->whatsapp_token)
                ->get($this->url($user->whatsapp_business_account_id.'/message_templates'), [
                    'name' => $user->whatsappTemplate(),
                    'fields' => 'name,status,language',
                ])
                ->throw()
                ->json('data', []);
        } catch (RequestException|ConnectionException) {
            return null;
        }

        $template = collect($templates)
            ->first(fn (array $template) => ($template['name'] ?? null) === $user->whatsappTemplate()
                && ($template['language'] ?? 'pt_BR') === 'pt_BR');

        return $template['status'] ?? 'missing';
    }

    /**
     * Envia o modelo de cobrança padrão para aprovação na conta do
     * profissional: o que convida a responder na coexistência, o outro nos
     * demais casos.
     *
     * @throws WhatsAppConnectionException quando a Meta recusa ou não responde.
     */
    public function createChargeTemplate(User $user): void
    {
        $connection = $user->whatsappConnection();

        $this->call(fn () => $this->client($user->whatsapp_token)
            ->post($this->url($user->whatsapp_business_account_id.'/message_templates'), [
                'name' => self::defaultTemplateFor($connection),
                'language' => 'pt_BR',
                'category' => 'UTILITY',
                'components' => [[
                    'type' => 'BODY',
                    'text' => self::defaultTemplateBodyFor($connection),
                    'example' => ['body_text' => [['Ana', 'R$ 480,00', '01/07/2026 a 31/07/2026']]],
                ]],
            ]));
    }

    // ── Botão "Conectar com a Meta" (Embedded Signup) ──────────────────

    /**
     * Troca o código devolvido pela janela da Meta (vale 5 minutos) pelo
     * token da conta do profissional. Só servidor com servidor: a chave
     * secreta do app nunca vai para o navegador.
     *
     * @throws WhatsAppConnectionException
     */
    public function exchangeCode(string $code): string
    {
        $token = $this->call(fn () => Http::acceptJson()->timeout(15)
            ->get($this->url('oauth/access_token'), [
                'client_id' => config('services.whatsapp.app_id'),
                'client_secret' => config('services.whatsapp.app_secret'),
                'code' => $code,
            ]))->json('access_token');

        if (blank($token)) {
            throw new WhatsAppConnectionException('A Meta não devolveu o acesso à conta. Tente conectar de novo.');
        }

        return $token;
    }

    /**
     * Quando o token da conta do profissional vence, pela própria Meta
     * (debug_token). Null quando não vence ou a Meta não informou.
     */
    public function tokenExpiresAt(string $token): ?Carbon
    {
        $expiresAt = $this->call(fn () => Http::acceptJson()->timeout(15)
            ->get($this->url('debug_token'), [
                'input_token' => $token,
                'access_token' => config('services.whatsapp.app_id').'|'.config('services.whatsapp.app_secret'),
            ]))->json('data.expires_at');

        return is_numeric($expiresAt) && (int) $expiresAt > 0 ? Carbon::createFromTimestamp((int) $expiresAt) : null;
    }

    /**
     * Descobre pelo próprio token qual conta do WhatsApp e qual número o
     * profissional compartilhou com o Iwori. Serve quando a janela da Meta
     * não devolve essas informações: quem já tinha autorizado o app (ao
     * reconectar, por exemplo) só confirma o vínculo, sem as etapas.
     *
     * Prefere a conta e o número que o profissional já usava; senão, exige
     * que haja um só de cada, para não conectar o número errado.
     *
     * @return array{waba_id: string, phone_number_id: string, registered: bool}
     *
     * @throws WhatsAppConnectionException
     */
    public function discoverSharedNumber(string $token, ?string $preferredWaba = null, ?string $preferredPhone = null): array
    {
        $scopes = $this->call(fn () => Http::acceptJson()->timeout(15)
            ->get($this->url('debug_token'), [
                'input_token' => $token,
                'access_token' => config('services.whatsapp.app_id').'|'.config('services.whatsapp.app_secret'),
            ]))->json('data.granular_scopes', []);

        $wabaIds = collect($scopes)
            ->firstWhere('scope', 'whatsapp_business_management')['target_ids'] ?? [];
        $wabaIds = array_values(array_map('strval', (array) $wabaIds));

        if ($wabaIds === []) {
            throw new WhatsAppConnectionException('A Meta não informou a conta do WhatsApp compartilhada. Tente conectar de novo e escolha a conta e o número na janela da Meta.');
        }

        $wabaId = in_array($preferredWaba, $wabaIds, true) ? $preferredWaba : (count($wabaIds) === 1 ? $wabaIds[0] : null);

        if ($wabaId === null) {
            throw new WhatsAppConnectionException('Há mais de uma conta do WhatsApp compartilhada com o Agenda Iwori. Na Meta, remova o Agenda Iwori das integrações comerciais e conecte de novo escolhendo só a conta certa.');
        }

        $phones = $this->call(fn () => $this->client($token)
            ->get($this->url($wabaId.'/phone_numbers'), ['fields' => 'id,display_phone_number,platform_type']))
            ->json('data', []);

        $phone = collect($phones)->firstWhere('id', $preferredPhone)
            ?? (count($phones) === 1 ? $phones[0] : null);

        if ($phone === null) {
            throw new WhatsAppConnectionException($phones === []
                ? 'A conta do WhatsApp compartilhada ainda não tem número. Conecte de novo e adicione o número na janela da Meta.'
                : 'A conta do WhatsApp compartilhada tem mais de um número. Conecte de novo e escolha o número na janela da Meta.');
        }

        return [
            'waba_id' => $wabaId,
            'phone_number_id' => (string) $phone['id'],
            'registered' => ($phone['platform_type'] ?? null) === 'CLOUD_API',
        ];
    }

    /**
     * A Meta recusou o token: venceu, foi revogado ou o app perdeu o acesso
     * (OAuthException, código 190, ou HTTP 401). Tentar de novo não adianta.
     */
    public static function isAuthError(RequestException $e): bool
    {
        return $e->response?->status() === 401
            || (int) $e->response?->json('error.code') === 190;
    }

    /**
     * Inscreve o app do Iwori nos avisos (webhooks) da conta do WhatsApp do
     * profissional: situação dos envios, respostas e mudanças na conta.
     *
     * @throws WhatsAppConnectionException
     */
    public function subscribeApp(string $wabaId, string $token): void
    {
        $this->call(fn () => $this->client($token)->post($this->url($wabaId.'/subscribed_apps')));
    }

    /**
     * Registra na Cloud API um número novo (fora da coexistência), com o PIN
     * da verificação em duas etapas.
     *
     * @throws WhatsAppConnectionException
     */
    public function registerPhone(string $phoneNumberId, string $token, string $pin): void
    {
        $this->call(fn () => $this->client($token)->post($this->url($phoneNumberId.'/register'), [
            'messaging_product' => 'whatsapp',
            'pin' => $pin,
        ]));
    }

    /**
     * Coexistência: a Meta exige pedir, em até 24 horas, a sincronização dos
     * contatos e do histórico do app WhatsApp Business, senão desfaz a
     * conexão. O Iwori pede, mas não assina esses avisos nem guarda nada:
     * as conversas ficam só no celular do profissional (LGPD, art. 6º, III).
     *
     * @throws WhatsAppConnectionException
     */
    public function requestCoexistenceSync(string $phoneNumberId, string $token): void
    {
        foreach (['smb_app_state_sync', 'history'] as $syncType) {
            $this->call(fn () => $this->client($token)->post($this->url($phoneNumberId.'/smb_app_data'), [
                'messaging_product' => 'whatsapp',
                'sync_type' => $syncType,
            ]));
        }
    }

    /**
     * Confere a assinatura (X-Hub-Signature-256) de um aviso da Meta: HMAC
     * SHA-256 do corpo cru com a chave secreta do app.
     */
    public function hasValidSignature(string $payload, ?string $signature): bool
    {
        $secret = (string) config('services.whatsapp.app_secret');

        if ($secret === '' || blank($signature) || ! str_starts_with($signature, 'sha256=')) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $payload, $secret), $signature);
    }

    /**
     * Faz a chamada à Meta e traduz as falhas para o profissional.
     *
     * @param  callable(): Response  $request
     *
     * @throws WhatsAppConnectionException
     */
    protected function call(callable $request): Response
    {
        try {
            return $request()->throw();
        } catch (RequestException $e) {
            throw new WhatsAppConnectionException($this->metaError($e));
        } catch (ConnectionException) {
            throw new WhatsAppConnectionException('A Meta não respondeu. Tente de novo em alguns minutos.');
        }
    }

    protected function client(string $token): PendingRequest
    {
        return Http::withToken($token)->acceptJson()->timeout(15);
    }

    protected function url(string $path): string
    {
        return self::GRAPH_URL.'/'.config('services.whatsapp.api_version').'/'.$path;
    }

    /**
     * Mensagem de erro da Meta, para mostrar ao profissional.
     */
    protected function metaError(RequestException $e): string
    {
        $message = $e->response?->json('error.message');

        return $message
            ? 'A Meta recusou: '.$message
            : 'A Meta recusou a solicitação (erro '.$e->response?->status().').';
    }
}
