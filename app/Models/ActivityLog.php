<?php

namespace App\Models;

use App\Enums\ActivityAction;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Registro de um acesso ou de uma operação com dados pessoais.
 *
 * Só é gravado pelo ActivityLogger. Não tem chave estrangeira para a conta:
 * o registro de acesso fica pelo prazo legal (Marco Civil da Internet, art. 15)
 * mesmo depois que a conta é excluída, e some no model:prune.
 */
class ActivityLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /**
     * Fuso em que os horários aparecem na tela (o app grava em UTC).
     */
    public const DISPLAY_TIMEZONE = 'America/Sao_Paulo';

    protected $guarded = ['id'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => ActivityAction::class,
            'created_at' => 'datetime',
        ];
    }

    /**
     * Retenção: registros com mais de legal.retention.activity_log_months meses.
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths((int) config('legal.retention.activity_log_months')));
    }

    /**
     * Data e hora no fuso de Brasília, para mostrar ao profissional.
     */
    public function localTime(): CarbonInterface
    {
        return $this->created_at->copy()->setTimezone(self::DISPLAY_TIMEZONE);
    }

    /**
     * Navegador e sistema em poucas palavras ("Chrome no Windows"), a partir do User-Agent.
     */
    public function deviceLabel(): string
    {
        $agent = (string) $this->user_agent;

        if ($agent === '') {
            return 'Dispositivo desconhecido';
        }

        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Navegador',
        };

        $system = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iPhone/iPad',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $system ? "{$browser} no {$system}" : $browser;
    }
}
