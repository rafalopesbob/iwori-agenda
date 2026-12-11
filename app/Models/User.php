<?php

namespace App\Models;

use App\Enums\WhatsappConnection;
use App\Notifications\ResetPasswordQueued;
use App\Notifications\VerifyEmailQueued;
use App\Services\WhatsAppService;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'google_id', 'google_access_token', 'google_refresh_token', 'whatsapp_token', 'whatsapp_pin'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Envia o link de confirmação de e-mail pela fila.
     *
     * Enquanto o e-mail não for confirmado, a conta usa o app normalmente, mas
     * nenhum e-mail ou WhatsApp sai para os clientes (rotas com middleware
     * 'verified' e checagens em ClientSessionController e DispatchDueCharges).
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailQueued);
    }

    /**
     * Envia o link de "esqueci minha senha" pela fila.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordQueued($token));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'google_access_token' => 'encrypted',
            'google_refresh_token' => 'encrypted',
            'google_token_expires_at' => 'datetime',
            'whatsapp_token' => 'encrypted',
            'whatsapp_pin' => 'encrypted',
            'whatsapp_connection' => WhatsappConnection::class,
            'whatsapp_connected_at' => 'datetime',
            'whatsapp_token_expires_at' => 'datetime',
            'whatsapp_expiry_notified_at' => 'datetime',
            'whatsapp_access_lost_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
        ];
    }

    /**
     * O profissional aceitou a versão vigente dos Termos de Uso e da
     * Política de Privacidade (config legal.version)?
     */
    public function hasAcceptedCurrentTerms(): bool
    {
        return $this->terms_accepted_at !== null
            && $this->terms_version === config('legal.version');
    }

    /**
     * Registra o aceite da versão vigente. Não salva: quem chama decide.
     */
    public function acceptTerms(): static
    {
        return $this->forceFill([
            'terms_version' => config('legal.version'),
            'terms_accepted_at' => now(),
        ]);
    }

    /**
     * Indica se o profissional conectou o WhatsApp dele (Cloud API da Meta).
     * O envio automático sai sempre do número do próprio profissional.
     */
    public function hasWhatsapp(): bool
    {
        return filled($this->whatsapp_phone_number_id) && filled($this->whatsapp_token);
    }

    /**
     * Como o WhatsApp foi conectado. Conexões anteriores ao botão da Meta
     * não têm o campo e são todas manuais.
     */
    public function whatsappConnection(): ?WhatsappConnection
    {
        if (! $this->hasWhatsapp()) {
            return null;
        }

        return $this->whatsapp_connection ?? WhatsappConnection::Manual;
    }

    /**
     * Nome do modelo aprovado na Meta usado nas cobranças por WhatsApp.
     *
     * Na coexistência as respostas chegam no app WhatsApp Business do
     * profissional, então o modelo padrão convida o cliente a responder.
     */
    public function whatsappTemplate(): string
    {
        return $this->whatsapp_template ?: WhatsAppService::defaultTemplateFor($this->whatsappConnection());
    }

    /**
     * Desfaz a conexão do WhatsApp: o envio automático para, e os botões
     * "WhatsApp" (que abrem o celular) continuam. O histórico de mensagens fica.
     */
    public function disconnectWhatsapp(): void
    {
        $this->forceFill([
            'whatsapp_phone_number_id' => null,
            'whatsapp_business_account_id' => null,
            'whatsapp_token' => null,
            'whatsapp_display_phone' => null,
            'whatsapp_verified_name' => null,
            'whatsapp_template' => null,
            'whatsapp_connection' => null,
            'whatsapp_pin' => null,
            'whatsapp_connected_at' => null,
            'whatsapp_token_expires_at' => null,
            'whatsapp_expiry_notified_at' => null,
            'whatsapp_access_lost_at' => null,
            'whatsapp_access_lost_reason' => null,
        ])->save();
    }

    /**
     * O Iwori perdeu o acesso ao WhatsApp sem o profissional desconectar: o
     * token venceu ou foi recusado (expired) ou o Iwori foi desconectado na
     * Meta (removed). Desfaz a conexão, e a tela WhatsApp explica o motivo.
     *
     * @return bool Se a conexão foi desfeita agora (false se já não havia).
     */
    public function loseWhatsappAccess(string $reason): bool
    {
        if (! $this->hasWhatsapp()) {
            return false;
        }

        $this->disconnectWhatsapp();

        $this->forceFill([
            'whatsapp_access_lost_at' => now(),
            'whatsapp_access_lost_reason' => $reason,
        ])->save();

        return true;
    }

    /**
     * Mensagens de WhatsApp com os clientes (cobranças enviadas e respostas).
     */
    public function whatsappMessages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class);
    }

    /**
     * Indica se a conta tem senha. Quem se cadastrou pelo Google entra sem
     * senha até definir uma no Perfil (ou por "Esqueci minha senha").
     */
    public function hasPassword(): bool
    {
        return $this->password !== null;
    }

    /**
     * Indica se o profissional conectou o Google Calendar.
     */
    public function hasGoogleCalendar(): bool
    {
        return $this->google_refresh_token !== null;
    }

    /**
     * Conexão antiga com o Google: permissão sobre os eventos de todas as
     * agendas e sessões na agenda principal. Reconectar troca pela permissão
     * mínima, só na "Agenda Iwori".
     */
    public function usesLegacyGoogleScope(): bool
    {
        return $this->hasGoogleCalendar() && $this->google_calendar_id === null;
    }

    /**
     * Para onde vão as respostas dos clientes aos e-mails enviados pelo
     * sistema: o endereço escolhido no Perfil ou, sem ele, o e-mail de acesso.
     */
    public function replyToAddress(): string
    {
        return $this->reply_to_email ?: $this->email;
    }

    /**
     * URL da foto de perfil, quando houver. A foto é privada e sai pela rota
     * autenticada profile.photo.show; o ?v= muda a cada nova foto (cache).
     */
    public function photoUrl(): ?string
    {
        return $this->photo_path !== null
            ? route('profile.photo.show', ['v' => substr(sha1($this->photo_path), 0, 12)])
            : null;
    }

    /**
     * Clientes (pacientes/alunos) do profissional.
     */
    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    /**
     * Textos personalizados das mensagens (e-mail e WhatsApp) do profissional.
     */
    public function emailTemplates(): HasMany
    {
        return $this->hasMany(EmailTemplate::class);
    }

    /**
     * Histórico de acessos e operações da conta (LGPD, art. 37).
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /**
     * Cobranças registradas do profissional.
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }
}
