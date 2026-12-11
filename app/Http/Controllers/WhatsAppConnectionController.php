<?php

namespace App\Http\Controllers;

use App\Enums\WhatsappConnection;
use App\Models\WhatsappMessage;
use App\Services\WhatsAppConnectionException;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tela WhatsApp: cada profissional conecta o próprio número (WhatsApp
 * Cloud API da Meta), e o envio automático das cobranças sai dele.
 */
class WhatsAppConnectionController extends Controller
{
    public function __construct(
        private WhatsAppService $whatsapp,
    ) {}

    /**
     * Situação da conexão, formulário e passo a passo.
     */
    public function edit(Request $request): View
    {
        $user = $request->user();
        $connection = $user->whatsappConnection();

        return view('whatsapp.edit', [
            'user' => $user,
            'enabled' => $this->whatsapp->isEnabled(),
            'connected' => $this->whatsapp->isConfiguredFor($user),
            'connection' => $connection,
            // Consulta a Meta só quando há conexão; falha vira "não deu para consultar".
            'templateStatus' => $this->whatsapp->templateStatus($user),
            'defaultTemplate' => WhatsAppService::defaultTemplateFor($connection),
            'defaultTemplateBody' => WhatsAppService::defaultTemplateBodyFor($connection),
            'manualTemplate' => WhatsAppService::DEFAULT_TEMPLATE,
            'manualTemplateBody' => WhatsAppService::DEFAULT_TEMPLATE_BODY,
            'embeddedSignup' => $this->whatsapp->isEmbeddedSignupAvailable(),
            'meta' => [
                'appId' => config('services.whatsapp.app_id'),
                'configId' => config('services.whatsapp.config_id'),
                'version' => config('services.whatsapp.api_version'),
            ],
            // Número só da API: as respostas chegam só aqui (na coexistência, no celular).
            'replies' => $connection !== null && $connection !== WhatsappConnection::Coexistence
                ? $user->whatsappMessages()->where('direction', WhatsappMessage::IN)->with('client')->latest()->limit(10)->get()
                : collect(),
        ]);
    }

    /**
     * Fim da janela "Conectar com a Meta": troca o código pelo acesso à conta
     * do profissional, inscreve o Iwori nos avisos da conta, registra o
     * número (fora da coexistência) e cria o modelo de cobrança.
     */
    public function embedded(Request $request): JsonResponse
    {
        abort_unless($this->whatsapp->isEmbeddedSignupAvailable(), 404);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:2000'],
            // A janela da Meta pode não devolver a conta e o número: quem já tinha
            // autorizado o app (ao reconectar, por exemplo) só confirma o vínculo.
            // Aí o Iwori descobre os dois pelo próprio token.
            'phone_number_id' => ['nullable', 'string', 'regex:/^\d{5,30}$/'],
            'waba_id' => ['nullable', 'string', 'regex:/^\d{5,30}$/'],
            'coexistence' => ['nullable', 'boolean'],
            // Botão usado: número do app WhatsApp Business ou número novo.
            'mode' => ['nullable', 'in:coexistence,new'],
        ]);

        $user = $request->user();
        $current = $user->whatsappConnection();

        try {
            $token = $this->whatsapp->exchangeCode($validated['code']);

            if (filled($validated['phone_number_id'] ?? null) && filled($validated['waba_id'] ?? null)) {
                // A janela completa informou tudo.
                $phoneId = $validated['phone_number_id'];
                $wabaId = $validated['waba_id'];
                $coexistence = (bool) ($validated['coexistence'] ?? false);
                $registered = false;
            } else {
                $found = $this->whatsapp->discoverSharedNumber($token, $user->whatsapp_business_account_id, $user->whatsapp_phone_number_id);
                $phoneId = $found['phone_number_id'];
                $wabaId = $found['waba_id'];
                $registered = $found['registered'];
                // Mesmo número de antes: mantém o jeito de conectar. Senão, vale o botão usado.
                $coexistence = $current?->viaMeta() && $user->whatsapp_phone_number_id === $phoneId
                    ? $current === WhatsappConnection::Coexistence
                    : ($validated['mode'] ?? null) === 'coexistence';
            }

            $samePhone = $current?->viaMeta() && $user->whatsapp_phone_number_id === $phoneId;
            $pin = $samePhone ? $user->whatsapp_pin : null;

            $this->whatsapp->subscribeApp($wabaId, $token);

            if ($coexistence && ! $samePhone) {
                // Melhor esforço: sem a sincronização, a Meta desfaz a conexão em
                // 24 horas, e o profissional vê isso aqui e conecta de novo.
                rescue(fn () => $this->whatsapp->requestCoexistenceSync($phoneId, $token));
            } elseif (! $coexistence && ! $registered && ! $samePhone) {
                $pin = (string) random_int(100000, 999999);
                $this->whatsapp->registerPhone($phoneId, $token, $pin);
            }

            $number = $this->whatsapp->verify($phoneId, $token);
        } catch (WhatsAppConnectionException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        // Melhor esforço: sem a data, o aviso antes de vencer não sai, mas a
        // recusa do token no envio ainda desfaz a conexão e avisa o profissional.
        $expiresAt = rescue(fn () => $this->whatsapp->tokenExpiresAt($token), report: false);

        $user->forceFill([
            'whatsapp_phone_number_id' => $phoneId,
            'whatsapp_business_account_id' => $wabaId,
            'whatsapp_token' => $token,
            'whatsapp_display_phone' => $number['display_phone'],
            'whatsapp_verified_name' => $number['verified_name'],
            // Ao reconectar o mesmo número, o modelo escolhido continua.
            'whatsapp_template' => $samePhone ? $user->whatsapp_template : null,
            'whatsapp_connection' => $coexistence ? WhatsappConnection::Coexistence : WhatsappConnection::Meta,
            'whatsapp_pin' => $pin,
            'whatsapp_connected_at' => now(),
            'whatsapp_token_expires_at' => $expiresAt,
            'whatsapp_expiry_notified_at' => null,
            'whatsapp_access_lost_at' => null,
            'whatsapp_access_lost_reason' => null,
        ])->save();

        // O modelo já sai para aprovação. Se a Meta recusar (ou ele já existir),
        // a tela mostra a situação e o botão para tentar de novo.
        $templateSent = rescue(function () use ($user) {
            $this->whatsapp->createChargeTemplate($user);

            return true;
        }, false, report: false);

        session()->flash('status', 'WhatsApp conectado: as cobranças automáticas vão sair do número '.$number['display_phone'].'.'
            .($templateSent ? ' O modelo de cobrança foi enviado para aprovação da Meta.' : ''));

        return response()->json(['redirect' => route('whatsapp.edit')]);
    }

    /**
     * Conecta (ou atualiza) o número do profissional, conferindo na Meta
     * antes de salvar. Token em branco mantém o token já salvo.
     */
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'whatsapp_phone_number_id' => ['required', 'string', 'regex:/^\d{5,30}$/'],
            'whatsapp_business_account_id' => ['required', 'string', 'regex:/^\d{5,30}$/'],
            'whatsapp_token' => [$user->whatsapp_token ? 'nullable' : 'required', 'string', 'min:20', 'max:1000'],
            'whatsapp_template' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9_]+$/'],
        ], [
            'whatsapp_phone_number_id.regex' => 'O ID do número tem só dígitos (está em "Configuração da API" no painel da Meta).',
            'whatsapp_business_account_id.regex' => 'O ID da conta tem só dígitos (está em "Configuração da API" no painel da Meta).',
            'whatsapp_template.regex' => 'O nome do modelo usa só letras minúsculas, números e _ (como na Meta).',
        ], [
            'whatsapp_phone_number_id' => 'ID do número',
            'whatsapp_business_account_id' => 'ID da conta do WhatsApp Business',
            'whatsapp_token' => 'token de acesso',
            'whatsapp_template' => 'modelo de cobrança',
        ]);

        $token = $validated['whatsapp_token'] ?? $user->whatsapp_token;

        try {
            $number = $this->whatsapp->verify($validated['whatsapp_phone_number_id'], $token);
        } catch (WhatsAppConnectionException $e) {
            return back()->withInput($request->except('whatsapp_token'))
                ->withErrors(['whatsapp_token' => $e->getMessage()]);
        }

        $user->forceFill([
            'whatsapp_phone_number_id' => $validated['whatsapp_phone_number_id'],
            'whatsapp_business_account_id' => $validated['whatsapp_business_account_id'],
            'whatsapp_token' => $token,
            'whatsapp_display_phone' => $number['display_phone'],
            'whatsapp_verified_name' => $number['verified_name'],
            'whatsapp_template' => ($validated['whatsapp_template'] ?? null) ?: null,
            'whatsapp_connection' => WhatsappConnection::Manual,
            'whatsapp_pin' => null,
            'whatsapp_connected_at' => now(),
            // O token permanente do usuário do sistema não vence.
            'whatsapp_token_expires_at' => null,
            'whatsapp_expiry_notified_at' => null,
            'whatsapp_access_lost_at' => null,
            'whatsapp_access_lost_reason' => null,
        ])->save();

        return redirect()->route('whatsapp.edit')
            ->with('status', 'WhatsApp conectado: as cobranças automáticas vão sair do número '.$number['display_phone'].'.');
    }

    /**
     * Desconecta: o envio automático para, e os botões "WhatsApp" continuam.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->user()->disconnectWhatsapp();

        return redirect()->route('whatsapp.edit')
            ->with('status', 'WhatsApp desconectado. As cobranças automáticas voltam a ir por e-mail; os botões “WhatsApp” continuam funcionando.');
    }

    /**
     * Envia o modelo de cobrança padrão para aprovação na conta do profissional.
     */
    public function template(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $this->whatsapp->isConfiguredFor($user)) {
            return redirect()->route('whatsapp.edit')->with('status', 'Conecte o seu número antes de criar o modelo.');
        }

        try {
            $this->whatsapp->createChargeTemplate($user);
        } catch (WhatsAppConnectionException $e) {
            return redirect()->route('whatsapp.edit')->with('status', $e->getMessage());
        }

        // O modelo criado é sempre o padrão: passa a ser o usado na cobrança.
        $user->forceFill(['whatsapp_template' => null])->save();

        return redirect()->route('whatsapp.edit')
            ->with('status', 'Modelo enviado para a Meta. A aprovação costuma levar de minutos a algumas horas; a situação aparece aqui.');
    }
}
