<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\GoogleCalendarService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\SerializesModels;

/**
 * Apaga eventos do Google Agenda do profissional a partir dos IDs, quando as
 * sessões de origem já foram excluídas de vez (cliente excluído definitivamente).
 */
class RemoveGoogleCalendarEvents implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [60, 300];

    /**
     * Conta excluída nesse meio tempo: não há mais acesso ao Google, o job sai da fila.
     */
    public bool $deleteWhenMissingModels = true;

    /**
     * @param  array<int, string>  $eventIds
     */
    public function __construct(
        public User $user,
        public array $eventIds,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(GoogleCalendarService $calendar): void
    {
        foreach ($this->eventIds as $eventId) {
            $calendar->deleteEventById($this->user, $eventId);
        }
    }
}
