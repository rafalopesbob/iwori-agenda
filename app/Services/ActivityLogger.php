<?php

namespace App\Services;

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Charge;
use App\Models\Client;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Grava o histórico de atividade da conta: acessos (Marco Civil da Internet,
 * art. 15) e operações com dados pessoais (LGPD, art. 37), com data, hora,
 * IP e navegador. O profissional vê o próprio histórico em Meu perfil.
 *
 * Na demonstração não grava nada: a conta é fictícia e compartilhada, e
 * guardar o IP de quem só está conhecendo o app seria coleta sem finalidade.
 */
class ActivityLogger
{
    /**
     * Tipos de registro relacionados, pelo nome curto gravado no banco.
     *
     * @var array<class-string<Model>, string>
     */
    protected const SUBJECT_TYPES = [
        Client::class => 'client',
        Charge::class => 'charge',
    ];

    public function log(ActivityAction $action, ?User $user, ?Model $subject = null): void
    {
        if (config('demo.enabled')) {
            return;
        }

        $request = request();

        ActivityLog::create([
            'user_id' => $user?->getKey(),
            'action' => $action,
            'subject_type' => $subject ? (self::SUBJECT_TYPES[$subject::class] ?? null) : null,
            'subject_id' => $subject?->getKey(),
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, '') ?: null,
        ]);
    }
}
