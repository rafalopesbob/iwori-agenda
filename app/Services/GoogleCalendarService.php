<?php

namespace App\Services;

use App\Models\ClientSession;
use App\Models\User;
use Illuminate\Support\Facades\Http;

class GoogleCalendarService
{
    protected const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    protected const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    protected const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    protected const CALENDARS_URL = 'https://www.googleapis.com/calendar/v3/calendars';

    /**
     * Único escopo pedido, o mínimo (LGPD, art. 6º, III): criar agendas
     * secundárias e mexer só nos eventos delas. O Iwori cria a "Agenda Iwori"
     * e não enxerga nem altera nenhuma outra agenda do profissional.
     */
    public const SCOPE = 'https://www.googleapis.com/auth/calendar.app.created';

    /**
     * Escopo das conexões antigas (eventos de todas as agendas). Quem conectou
     * com ele segue na agenda principal até desconectar e conectar de novo.
     */
    public const LEGACY_SCOPE = 'https://www.googleapis.com/auth/calendar.events';

    /**
     * Nome da agenda criada no Google do profissional.
     */
    public const CALENDAR_NAME = 'Agenda Iwori';

    /**
     * Credenciais do Google configuradas no ambiente?
     */
    public function isConfigured(): bool
    {
        return (bool) config('services.google.client_id')
            && (bool) config('services.google.client_secret');
    }

    /**
     * Fuso em que os horários das sessões são digitados e gravados.
     *
     * O app roda em UTC, mas o scheduled_at guarda o horário de parede do
     * consultório (14:00 digitado = 14:00 gravado). O Google precisa saber
     * desse fuso para não deslocar o evento.
     */
    public function timezone(): string
    {
        return config('services.google.timezone') ?: 'America/Sao_Paulo';
    }

    /**
     * URL de consentimento OAuth. O state protege o callback contra CSRF.
     */
    public function authUrl(string $state): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => route('google.callback'),
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    /**
     * Troca o código de autorização pelos tokens e os guarda no profissional.
     *
     * Na tela de consentimento o Google deixa a pessoa desmarcar a permissão
     * da agenda. Sem ela nenhum evento seria criado, então a conexão é
     * recusada (retorna false) e o token recebido é revogado.
     */
    public function connect(User $user, string $code): bool
    {
        $tokens = Http::asForm()->post(self::TOKEN_URL, [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => route('google.callback'),
        ])->throw()->json();

        // O Google devolve em "scope" o que foi de fato concedido.
        if (isset($tokens['scope']) && ! in_array(self::SCOPE, explode(' ', $tokens['scope']), true)) {
            Http::asForm()->post(self::REVOKE_URL, ['token' => $tokens['access_token']]);

            return false;
        }

        $user->forceFill([
            'google_access_token' => $tokens['access_token'],
            'google_refresh_token' => $tokens['refresh_token'] ?? $user->google_refresh_token,
            'google_token_expires_at' => now()->addSeconds($tokens['expires_in'] ?? 3600),
        ])->save();

        $this->ensureCalendar($user);

        return true;
    }

    /**
     * Garante a "Agenda Iwori" no Google do profissional: reaproveita a de uma
     * conexão anterior, se ainda existir, ou cria uma nova.
     */
    protected function ensureCalendar(User $user): void
    {
        if ($user->google_calendar_id) {
            $existing = Http::withToken($this->accessToken($user))
                ->get(self::CALENDARS_URL.'/'.rawurlencode($user->google_calendar_id));

            if ($existing->successful()) {
                return;
            }
        }

        $calendar = Http::withToken($this->accessToken($user))
            ->post(self::CALENDARS_URL, [
                'summary' => self::CALENDAR_NAME,
                'description' => 'Sessões agendadas no Iwori Agenda.',
                'timeZone' => $this->timezone(),
            ])
            ->throw()
            ->json();

        $user->forceFill(['google_calendar_id' => $calendar['id']])->save();
    }

    /**
     * Revoga o acesso no Google (melhor esforço) e limpa os tokens.
     *
     * O ID da "Agenda Iwori" fica guardado: ela continua no Google do
     * profissional e é reaproveitada se ele conectar de novo.
     */
    public function disconnect(User $user): void
    {
        if ($user->google_refresh_token) {
            Http::asForm()->post(self::REVOKE_URL, ['token' => $user->google_refresh_token]);
        }

        $user->forceFill([
            'google_access_token' => null,
            'google_refresh_token' => null,
            'google_token_expires_at' => null,
        ])->save();
    }

    /**
     * Endereço dos eventos: a "Agenda Iwori" ou, nas conexões antigas (sem
     * agenda própria), a agenda principal.
     */
    protected function eventsUrl(User $user): string
    {
        return self::CALENDARS_URL.'/'.rawurlencode($user->google_calendar_id ?? 'primary').'/events';
    }

    /**
     * Cria o evento da sessão no calendário do profissional.
     */
    public function createEvent(ClientSession $session): void
    {
        $user = $session->client->user;

        if (! $this->isConfigured() || ! $user->hasGoogleCalendar()) {
            return;
        }

        $event = Http::withToken($this->accessToken($user))
            ->post($this->eventsUrl($user), $this->eventPayload($session))
            ->throw()
            ->json();

        $session->forceFill(['google_event_id' => $event['id']])->save();
    }

    /**
     * Atualiza o evento existente da sessão (reagendamento).
     * Se o evento sumiu no Google, recria.
     */
    public function updateEvent(ClientSession $session): void
    {
        $user = $session->client->user;

        if (! $session->google_event_id || ! $this->isConfigured() || ! $user->hasGoogleCalendar()) {
            return;
        }

        $response = Http::withToken($this->accessToken($user))
            ->patch($this->eventsUrl($user).'/'.$session->google_event_id, $this->eventPayload($session));

        if (in_array($response->status(), [404, 410])) {
            $session->forceFill(['google_event_id' => null])->save();
            $this->createEvent($session);

            return;
        }

        $response->throw();
    }

    /**
     * Remove o evento da sessão do calendário (ex.: cancelamento).
     */
    public function deleteEvent(ClientSession $session): void
    {
        $user = $session->client->user;

        if (! $session->google_event_id || ! $this->isConfigured() || ! $user->hasGoogleCalendar()) {
            return;
        }

        $this->deleteEventById($user, $session->google_event_id);

        $session->forceFill(['google_event_id' => null])->save();
    }

    /**
     * Remove um evento pelo ID, sem precisar da sessão (ex.: sessões que já
     * foram excluídas de vez junto com o cliente).
     */
    public function deleteEventById(User $user, string $eventId): void
    {
        if (! $this->isConfigured() || ! $user->hasGoogleCalendar()) {
            return;
        }

        $response = Http::withToken($this->accessToken($user))
            ->delete($this->eventsUrl($user).'/'.$eventId);

        // 404/410 significam que o evento já não existe no Google — ok.
        if ($response->successful() || in_array($response->status(), [404, 410])) {
            return;
        }

        $response->throw();
    }

    /**
     * Token de acesso válido, renovando pelo refresh token quando expirado.
     */
    protected function accessToken(User $user): string
    {
        if ($user->google_token_expires_at?->isFuture() && $user->google_access_token) {
            return $user->google_access_token;
        }

        $tokens = Http::asForm()->post(self::TOKEN_URL, [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'refresh_token' => $user->google_refresh_token,
            'grant_type' => 'refresh_token',
        ])->throw()->json();

        $user->forceFill([
            'google_access_token' => $tokens['access_token'],
            'google_token_expires_at' => now()->addSeconds($tokens['expires_in'] ?? 3600),
        ])->save();

        return $tokens['access_token'];
    }

    /**
     * Monta o corpo do evento a partir da sessão.
     *
     * @return array<string, mixed>
     */
    protected function eventPayload(ClientSession $session): array
    {
        // Horário de parede, sem offset, acompanhado do fuso do consultório.
        // Mandar o offset do app (UTC) deslocaria o evento em 3 horas.
        $format = 'Y-m-d\TH:i:s';

        return [
            // Nome curto (Ana S.): o evento fica numa conta de terceiros e pode
            // aparecer em notificações e agendas compartilhadas (LGPD, minimização).
            'summary' => 'Sessão — '.$session->client->shortName(),
            // Sem anotações nem valores: o evento fica numa conta de terceiros.
            'description' => "Agendado pelo Iwori Agenda.\nAbrir a sessão: ".route('sessions.edit', $session),
            'start' => [
                'dateTime' => $session->scheduled_at->format($format),
                'timeZone' => $this->timezone(),
            ],
            'end' => [
                'dateTime' => $session->scheduled_at->addMinutes($session->duration_minutes)->format($format),
                'timeZone' => $this->timezone(),
            ],
        ];
    }
}
