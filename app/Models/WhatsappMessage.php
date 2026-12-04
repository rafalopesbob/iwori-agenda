<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mensagem de WhatsApp entre o profissional e um cliente: cobrança enviada
 * pelo Iwori (direction out) ou resposta recebida pelo webhook (in).
 *
 * O texto das respostas fica criptografado (LGPD, art. 46). Das conversas no
 * app WhatsApp Business (coexistência), o Iwori não guarda nada: o
 * profissional já vê tudo no celular.
 */
class WhatsappMessage extends Model
{
    use MassPrunable;

    public const OUT = 'out';

    public const IN = 'in';

    /**
     * Ordem da situação dos envios: um aviso atrasado da Meta ("entregue"
     * depois de "lida") não faz a situação voltar.
     */
    private const STATUS_RANK = ['accepted' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];

    protected $fillable = [
        'user_id',
        'client_id',
        'direction',
        'wa_message_id',
        'contact_phone',
        'type',
        'template',
        'body',
        'status',
        'error',
        'status_at',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'body' => 'encrypted',
            'status_at' => 'datetime',
        ];
    }

    /**
     * LGPD (retenção): apagadas depois de legal.retention.whatsapp_messages_months.
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<=', now()->subMonths(config('legal.retention.whatsapp_messages_months')));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function isIncoming(): bool
    {
        return $this->direction === self::IN;
    }

    /**
     * Aplica a situação informada pela Meta, sem voltar atrás. Falha vale
     * sempre e guarda o motivo.
     */
    public function applyStatus(string $status, ?string $error = null, mixed $at = null): void
    {
        if ($status === 'failed') {
            $this->forceFill(['status' => 'failed', 'error' => $error ? mb_substr($error, 0, 255) : null, 'status_at' => $at ?? now()])->save();

            return;
        }

        if (! array_key_exists($status, self::STATUS_RANK) || $this->status === 'failed') {
            return;
        }

        if (self::STATUS_RANK[$status] > (self::STATUS_RANK[$this->status] ?? -1)) {
            $this->forceFill(['status' => $status, 'status_at' => $at ?? now()])->save();
        }
    }

    /**
     * Situação do envio em palavras.
     */
    public function statusLabel(): string
    {
        return match ($this->status) {
            'accepted' => 'Enviada à Meta',
            'sent' => 'Enviada',
            'delivered' => 'Entregue',
            'read' => 'Lida',
            'failed' => 'Falhou',
            default => '—',
        };
    }

    /**
     * Classes do selo da situação.
     */
    public function statusClasses(): string
    {
        return match ($this->status) {
            'delivered', 'read' => 'bg-accent-tint text-accent-ink',
            'failed' => 'bg-danger-tint text-danger-ink',
            default => 'bg-neutral-tint text-muted',
        };
    }

    /**
     * O que mostrar quando a resposta não é texto (foto, áudio...).
     */
    public function typeLabel(): string
    {
        return match ($this->type) {
            'template' => 'Cobrança',
            'text' => 'Texto',
            'image' => 'Foto',
            'audio' => 'Áudio',
            'video' => 'Vídeo',
            'document' => 'Documento',
            'sticker' => 'Figurinha',
            'location' => 'Localização',
            'contacts' => 'Contato',
            'button', 'interactive' => 'Resposta rápida',
            'reaction' => 'Reação',
            default => 'Mensagem',
        };
    }
}
