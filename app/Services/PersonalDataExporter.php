<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Charge;
use App\Models\Client;
use App\Models\ClientSession;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Models\WhatsappMessage;

/**
 * Monta a cópia dos dados pessoais para portabilidade e acesso (LGPD, art. 18,
 * II e V): da conta inteira do profissional ou de um cliente só.
 *
 * Sai em JSON, com as anotações já descriptografadas e os nomes dos campos em
 * português, para ser lido por gente e por outros sistemas. Chaves de acesso
 * (Google, WhatsApp), senha e tokens nunca entram.
 */
class PersonalDataExporter
{
    /**
     * Tudo o que a conta do profissional guarda, incluindo clientes removidos.
     *
     * @return array<string, mixed>
     */
    public function forUser(User $user): array
    {
        $clients = $user->clients()
            ->withTrashed()
            ->with([
                'sessions' => fn ($query) => $query->withTrashed()->orderBy('scheduled_at'),
                'charges' => fn ($query) => $query->orderBy('period_start'),
                'whatsappMessages' => fn ($query) => $query->orderBy('created_at'),
            ])
            ->orderBy('name')
            ->get();

        return [
            'gerado_em' => now()->toIso8601String(),
            'conta' => [
                'nome' => $user->name,
                'email' => $user->email,
                'email_confirmado_em' => $user->email_verified_at?->toIso8601String(),
                'email_para_respostas' => $user->reply_to_email,
                'entra_com_google' => $user->google_id !== null,
                'google_agenda_conectado' => $user->hasGoogleCalendar(),
                'whatsapp_conectado' => $user->hasWhatsapp() ? $user->whatsapp_display_phone : null,
                'tem_foto_de_perfil' => $user->photo_path !== null,
                'termos_aceitos' => [
                    'versao' => $user->terms_version,
                    'em' => $user->terms_accepted_at?->toIso8601String(),
                ],
                'criada_em' => $user->created_at?->toIso8601String(),
            ],
            'clientes' => $clients->map(fn (Client $client) => $this->client($client))->all(),
            // Mensagens de números que não estão entre os clientes.
            'mensagens_whatsapp_sem_cliente' => $user->whatsappMessages()
                ->whereNull('client_id')
                ->orderBy('created_at')
                ->get()
                ->map(fn (WhatsappMessage $message) => [
                    'data_hora' => $message->created_at?->toIso8601String(),
                    'numero' => $message->contact_phone,
                    'tipo' => $message->type,
                    'texto' => $message->body,
                ])->all(),
            'atividade_da_conta' => $user->activityLogs()
                ->latest('created_at')
                ->get()
                ->map(fn (ActivityLog $log) => [
                    'data_hora' => $log->created_at->toIso8601String(),
                    'acao' => $log->action->label(),
                    'ip' => $log->ip_address,
                    'navegador' => $log->deviceLabel(),
                ])
                ->all(),
            'textos_das_mensagens' => $user->emailTemplates()
                ->get()
                ->map(fn (EmailTemplate $template) => [
                    'canal' => $template->channel?->value,
                    'tipo' => $template->type?->value,
                    'nome' => $template->name,
                    'assunto' => $template->subject,
                    'texto' => $template->body,
                ])
                ->all(),
        ];
    }

    /**
     * Os dados de um cliente, para atender a um pedido do próprio titular.
     *
     * @return array<string, mixed>
     */
    public function forClient(Client $client): array
    {
        $client->load([
            'sessions' => fn ($query) => $query->withTrashed()->orderBy('scheduled_at'),
            'charges' => fn ($query) => $query->orderBy('period_start'),
            'whatsappMessages' => fn ($query) => $query->orderBy('created_at'),
        ]);

        return [
            'gerado_em' => now()->toIso8601String(),
            'profissional' => $client->user->name,
            'cliente' => $this->client($client),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function client(Client $client): array
    {
        return [
            'nome' => $client->name,
            'menor_de_idade' => $client->is_minor,
            'responsavel_legal' => $client->guardian_name,
            'email' => $client->email,
            'celular' => $client->phone,
            'valor_da_sessao' => (float) $client->session_value,
            'ciclo_de_pagamento' => $client->payment_cycle?->value,
            'dia_de_pagamento' => $client->payment_day,
            'intervalo_em_dias' => $client->payment_interval_days,
            'canal_de_cobranca' => $client->billing_channel?->value,
            'whatsapp_autorizado_em' => $client->whatsapp_opt_in_at?->toIso8601String(),
            'anotacoes' => $client->notes,
            'ativo' => $client->active,
            'cadastrado_em' => $client->created_at?->toIso8601String(),
            'removido_em' => $client->deleted_at?->toIso8601String(),
            'sessoes' => $client->sessions->map(fn (ClientSession $session) => [
                'data_hora' => $session->scheduled_at->format('Y-m-d H:i'),
                'duracao_minutos' => $session->duration_minutes,
                'situacao' => $session->status->value,
                'valor' => (float) $session->value,
                'anotacoes' => $session->notes,
            ])->all(),
            'cobrancas' => $client->charges->map(fn (Charge $charge) => [
                'periodo_inicio' => $charge->period_start->toDateString(),
                'periodo_fim' => $charge->period_end->toDateString(),
                'valor' => (float) $charge->amount,
                'situacao' => $charge->status->value,
                'canal' => $charge->channel?->value,
                'enviada_em' => $charge->sent_at?->toIso8601String(),
                'paga_em' => $charge->paid_at?->toIso8601String(),
                'tem_comprovante' => $charge->receipt_path !== null,
                'observacoes' => $charge->notes,
            ])->all(),
            'mensagens_whatsapp' => $client->whatsappMessages->map(fn (WhatsappMessage $message) => [
                'data_hora' => $message->created_at?->toIso8601String(),
                'direcao' => $message->isIncoming() ? 'recebida' : 'enviada',
                'tipo' => $message->type,
                'modelo' => $message->template,
                'texto' => $message->body,
                'situacao' => $message->status,
            ])->all(),
        ];
    }
}
