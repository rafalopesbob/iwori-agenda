<?php

namespace App\Models;

use App\Enums\BillingChannel;
use App\Enums\PaymentCycle;
use App\Enums\WhatsappOptInMethod;
use App\Services\PersonalDataEraser;
use Carbon\CarbonImmutable;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;

// user_id fica fora do Fillable de propósito: o vínculo com o profissional
// deve ser feito via relacionamento ($user->clients()->create(...)), nunca
// vindo do request. whatsapp_opt_in_at idem: só via setWhatsappOptIn().
#[Fillable(['name', 'is_minor', 'guardian_name', 'email', 'phone', 'session_value', 'notes', 'active', 'payment_cycle', 'payment_day', 'payment_interval_days', 'billing_channel'])]
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory, Prunable, SoftDeletes;

    /**
     * Retenção (LGPD, art. 16): clientes removidos há mais tempo que
     * legal.retention.removed_clients_days são apagados de vez pelo
     * model:prune agendado, com sessões, cobranças e comprovantes.
     * Zero desliga a limpeza.
     */
    public function prunable(): Builder
    {
        $days = (int) config('legal.retention.removed_clients_days');

        return static::onlyTrashed()
            ->when(
                $days > 0,
                fn (Builder $query) => $query->where('deleted_at', '<=', now()->subDays($days)),
                fn (Builder $query) => $query->whereRaw('1 = 0'),
            );
    }

    /**
     * Antes de apagar a linha: comprovantes no disco e eventos no Google Agenda.
     */
    protected function pruning(): void
    {
        app(PersonalDataEraser::class)->releaseClientFiles($this);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'session_value' => 'decimal:2',
            'active' => 'boolean',
            'is_minor' => 'boolean',
            'notes' => 'encrypted',
            'payment_cycle' => PaymentCycle::class,
            'billing_channel' => BillingChannel::class,
            'last_charged_at' => 'datetime',
            'whatsapp_opt_in_at' => 'datetime',
            'whatsapp_opt_in_method' => WhatsappOptInMethod::class,
            'whatsapp_opt_out_at' => 'datetime',
        ];
    }

    /**
     * Profissional responsável pelo cliente.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Sessões de atendimento do cliente.
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(ClientSession::class);
    }

    /**
     * Cobranças registradas do cliente (período e avulsas).
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }

    /**
     * Mensagens de WhatsApp com o cliente (cobranças enviadas e respostas).
     */
    public function whatsappMessages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class);
    }

    /**
     * Apenas clientes ativos.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /**
     * Período coberto por uma cobrança feita na data de referência:
     * da última cobrança (exclusiva) — ou um ciclo para trás — até o
     * fim do dia de referência.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable}
     */
    public function currentChargePeriod(?CarbonImmutable $date = null): array
    {
        $end = ($date ?? CarbonImmutable::now())->endOfDay();

        $start = $this->last_charged_at
            ? CarbonImmutable::createFromInterface($this->last_charged_at)->addDay()->startOfDay()
            : $this->cycleStart($end);

        return ['start' => $start, 'end' => $end];
    }

    /**
     * A cobrança do cliente vence nesta data?
     */
    public function isChargeDueOn(CarbonImmutable $date): bool
    {
        if (! $this->active || $this->alreadyChargedOn($date)) {
            return false;
        }

        return match ($this->payment_cycle) {
            // Clamp para meses curtos: dia 31 cobra no último dia de fevereiro etc.
            PaymentCycle::Monthly => $this->payment_day !== null
                && $date->day === min($this->payment_day, $date->daysInMonth),
            PaymentCycle::Weekly => $this->dueByInterval($date, 7),
            PaymentCycle::Interval => $this->payment_interval_days
                ? $this->dueByInterval($date, $this->payment_interval_days)
                : false,
        };
    }

    /**
     * Nome curto para lugares fora do app, como o Google Agenda: o primeiro
     * nome e a inicial do último sobrenome ("Ana Beatriz Souza" vira "Ana S.").
     */
    public function shortName(): string
    {
        $parts = preg_split('/\s+/u', trim($this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($parts) <= 1) {
            return $parts[0] ?? '';
        }

        return $parts[0].' '.mb_strtoupper(mb_substr(end($parts), 0, 1)).'.';
    }

    /**
     * Número do WhatsApp em formato E.164 (assume Brasil quando sem DDI).
     */
    public function whatsappNumber(): ?string
    {
        if (! $this->phone) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $this->phone);

        if ($digits === '' || strlen($digits) < 10) {
            return null;
        }

        return str_starts_with($digits, '55') && strlen($digits) >= 12
            ? $digits
            : '55'.$digits;
    }

    /**
     * O número que a Meta informa (wa_id, só dígitos com DDI) é o celular do
     * cliente? Celulares brasileiros cadastrados no WhatsApp antes do nono
     * dígito chegam sem ele (55 + DDD + 8 dígitos).
     */
    public function matchesWhatsapp(string $waId): bool
    {
        $mine = $this->whatsappNumber();
        $theirs = preg_replace('/\D+/', '', $waId);

        if ($mine === null || $theirs === '') {
            return false;
        }

        if ($mine === $theirs) {
            return true;
        }

        if (! str_starts_with($mine, '55') || ! str_starts_with($theirs, '55')) {
            return false;
        }

        [$long, $short] = strlen($mine) > strlen($theirs) ? [$mine, $theirs] : [$theirs, $mine];

        // 55 + DDD + 9 + 8 dígitos  ×  55 + DDD + 8 dígitos
        return strlen($long) === 13 && strlen($short) === 12
            && $long[4] === '9'
            && substr($long, 0, 4).substr($long, 5) === $short;
    }

    /**
     * Cobrança por WhatsApp liberada: o cliente autorizou e tem número.
     */
    public function canReceiveWhatsapp(): bool
    {
        return $this->whatsapp_opt_in_at !== null && $this->whatsappNumber() !== null;
    }

    /**
     * Canal pelo qual a cobrança sai de fato. Quando o WhatsApp não pode ser
     * usado (desligado no servidor, sem autorização ou sem celular válido),
     * a cobrança vai por e-mail, para o cliente não ficar sem aviso.
     * Null quando não há como avisar o cliente.
     */
    public function chargeDeliveryChannel(bool $whatsappEnabled): ?BillingChannel
    {
        $whatsapp = $this->billing_channel->sendsWhatsapp() && $whatsappEnabled && $this->canReceiveWhatsapp();
        $email = ($this->billing_channel->sendsEmail() || ! $whatsapp) && filled($this->email);

        return match (true) {
            $email && $whatsapp => BillingChannel::Both,
            $whatsapp => BillingChannel::Whatsapp,
            $email => BillingChannel::Email,
            default => null,
        };
    }

    /**
     * Registra ou revoga a autorização para cobranças por WhatsApp,
     * preservando a data original (e a forma, se nenhuma nova vier)
     * enquanto ela continuar valendo.
     */
    public function setWhatsappOptIn(bool $granted, ?WhatsappOptInMethod $method = null): static
    {
        return $this->forceFill([
            'whatsapp_opt_in_at' => $granted ? ($this->whatsapp_opt_in_at ?? now()) : null,
            'whatsapp_opt_in_method' => $granted ? ($method ?? $this->whatsapp_opt_in_method) : null,
        ]);
    }

    /**
     * O próprio cliente pediu para sair (link dos e-mails): a autorização
     * cai e a data do pedido fica registrada. As cobranças seguem por e-mail.
     */
    public function revokeWhatsappOptIn(): static
    {
        return $this->forceFill([
            'whatsapp_opt_in_at' => null,
            'whatsapp_opt_in_method' => null,
            'whatsapp_opt_out_at' => now(),
        ]);
    }

    /**
     * Link para o cliente parar as cobranças por WhatsApp, ou null quando ele
     * não as recebe. Assinado e sem validade: vai em todos os e-mails.
     */
    public function whatsappOptOutUrl(): ?string
    {
        return $this->whatsapp_opt_in_at !== null
            ? URL::signedRoute('whatsapp.optout', ['client' => $this->getKey()])
            : null;
    }

    /**
     * Início do período quando o cliente nunca foi cobrado: um ciclo para trás.
     */
    protected function cycleStart(CarbonImmutable $end): CarbonImmutable
    {
        return match ($this->payment_cycle) {
            PaymentCycle::Weekly => $end->subWeek()->addDay()->startOfDay(),
            PaymentCycle::Monthly => $end->subMonth()->addDay()->startOfDay(),
            PaymentCycle::Interval => $end->subDays(max(1, (int) $this->payment_interval_days))->addDay()->startOfDay(),
        };
    }

    /**
     * Evita cobrança dupla no mesmo dia (reexecução do agendador).
     */
    protected function alreadyChargedOn(CarbonImmutable $date): bool
    {
        return $this->last_charged_at !== null
            && $this->last_charged_at->isSameDay($date);
    }

    /**
     * Ciclos por intervalo: vence quando passou o intervalo desde a última
     * cobrança; sem cobrança anterior, vence se há sessões faturáveis.
     */
    protected function dueByInterval(CarbonImmutable $date, int $days): bool
    {
        if ($this->last_charged_at === null) {
            return $this->sessions()
                ->billable()
                ->where('scheduled_at', '<=', $date->endOfDay())
                ->exists();
        }

        return CarbonImmutable::createFromInterface($this->last_charged_at)
            ->addDays($days)
            ->lessThanOrEqualTo($date->endOfDay());
    }
}
