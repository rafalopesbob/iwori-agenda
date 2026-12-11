<?php

namespace Tests\Feature;

use App\Enums\WhatsappConnection;
use App\Jobs\SendWhatsappMessage;
use App\Models\Client;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Notifications\WhatsappAccessExpiring;
use App\Notifications\WhatsappAccessLost;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * O acesso dado pelo botão "Conectar com a Meta" vence: o Iwori guarda a
 * data, avisa antes e, se a Meta recusar o token, desfaz a conexão, avisa o
 * profissional e registra a falha na ficha do cliente.
 */
class WhatsAppAccessExpiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    protected function connectedUser(array $extra = []): User
    {
        $user = User::factory()->create();
        $user->forceFill($extra + [
            'whatsapp_phone_number_id' => '111222333444555',
            'whatsapp_business_account_id' => '666777888999000',
            'whatsapp_token' => 'EAAG-token-do-negocio-123456',
            'whatsapp_display_phone' => '+55 11 98765-4321',
            'whatsapp_connection' => WhatsappConnection::Coexistence,
            'whatsapp_connected_at' => now(),
            'whatsapp_token_expires_at' => now()->addDays(60),
        ])->save();

        return $user;
    }

    protected function job(User $user, ?int $clientId = null): SendWhatsappMessage
    {
        return new SendWhatsappMessage($user, '5511912345678', 'cobranca_iwori_resposta', ['Ana', 'R$ 180,00', 'out/2026'], $clientId);
    }

    // ── Configuração ──────────────────────────────────────────────────

    public function test_basta_a_chave_secreta_para_o_botao_aparecer(): void
    {
        // ID do app, ID da configuração e token do webhook já têm padrão.
        $this->assertNotEmpty(config('services.whatsapp.app_id'));
        $this->assertNotEmpty(config('services.whatsapp.config_id'));
        $this->assertNotEmpty(config('services.whatsapp.webhook_verify_token'));

        $whatsapp = app(WhatsAppService::class);
        $this->assertFalse($whatsapp->isEmbeddedSignupAvailable());

        config(['services.whatsapp.app_secret' => 'segredo-do-app']);
        $this->assertTrue($whatsapp->isEmbeddedSignupAvailable());
    }

    public function test_webhook_verifica_com_o_token_padrao(): void
    {
        $token = config('services.whatsapp.webhook_verify_token');

        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token='.$token.'&hub.challenge=42')
            ->assertOk()
            ->assertSeeText('42');
    }

    // ── Data de vencimento ────────────────────────────────────────────

    public function test_ao_conectar_guarda_quando_o_acesso_vence(): void
    {
        config(['services.whatsapp.app_secret' => 'segredo-do-app']);
        $expiresAt = now()->addDays(60)->startOfSecond();
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'EAAG-token-do-negocio-123456']),
            'graph.facebook.com/*/debug_token*' => Http::response(['data' => ['expires_at' => $expiresAt->timestamp, 'is_valid' => true]]),
            'graph.facebook.com/*/subscribed_apps' => Http::response(['success' => true]),
            'graph.facebook.com/*/smb_app_data' => Http::response(['request_id' => 'x']),
            'graph.facebook.com/*/message_templates*' => Http::response(['id' => '1']),
            'graph.facebook.com/*' => Http::response(['display_phone_number' => '+55 11 98765-4321']),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('whatsapp.embedded'), [
            'code' => 'codigo', 'phone_number_id' => '111222333444555', 'waba_id' => '666777888999000', 'coexistence' => true,
        ])->assertOk();

        $this->assertTrue($expiresAt->equalTo($user->fresh()->whatsapp_token_expires_at));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/debug_token')
            && $request['input_token'] === 'EAAG-token-do-negocio-123456'
            && $request['access_token'] === config('services.whatsapp.app_id').'|segredo-do-app');

        $this->actingAs($user)->get(route('whatsapp.edit'))
            ->assertSee('vence em')
            ->assertSee($expiresAt->timezone('America/Sao_Paulo')->format('d/m/Y'))
            ->assertSee('conecte de novo pelo botão abaixo');
    }

    public function test_lembrete_sai_uma_vez_quando_faltam_poucos_dias(): void
    {
        Notification::fake();
        $soon = $this->connectedUser(['whatsapp_token_expires_at' => now()->addDays(5)]);
        $later = $this->connectedUser(['whatsapp_token_expires_at' => now()->addDays(30)]);

        $this->artisan('whatsapp:remind-expiry')->assertSuccessful();
        $this->artisan('whatsapp:remind-expiry')->assertSuccessful();

        Notification::assertSentToTimes($soon, WhatsappAccessExpiring::class, 1);
        Notification::assertNotSentTo($later, WhatsappAccessExpiring::class);
        $this->assertNotNull($soon->fresh()->whatsapp_expiry_notified_at);

        $mail = (new WhatsappAccessExpiring($soon->whatsapp_token_expires_at))->toMail($soon);
        $this->assertStringContainsString('Conectar com a Meta', implode(' ', $mail->introLines));
    }

    // ── Token recusado no envio ───────────────────────────────────────

    public function test_token_recusado_desfaz_a_conexao_avisa_e_registra_a_falha(): void
    {
        Notification::fake();
        $user = $this->connectedUser();
        $client = Client::factory()->for($user)->create(['phone' => '(11) 91234-5678']);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => [
            'message' => 'Error validating access token: Session has expired.', 'type' => 'OAuthException', 'code' => 190,
        ]], 400)]);

        $this->job($user, $client->id)->handle(app(WhatsAppService::class));

        $user->refresh();
        $this->assertFalse($user->hasWhatsapp());
        $this->assertSame('expired', $user->whatsapp_access_lost_reason);
        Notification::assertSentToTimes($user, WhatsappAccessLost::class, 1);

        $failed = WhatsappMessage::firstWhere('client_id', $client->id);
        $this->assertSame('failed', $failed->status);
        $this->assertStringContainsString('recusou o acesso', $failed->error);

        // As cobranças que ainda estavam na fila também ficam registradas, sem outro e-mail.
        $this->job($user, $client->id)->handle(app(WhatsAppService::class));
        $this->assertSame(2, WhatsappMessage::where('status', 'failed')->count());
        Notification::assertSentToTimes($user, WhatsappAccessLost::class, 1);
        Http::assertSentCount(1);

        $this->actingAs($user)->get(route('whatsapp.edit'))
            ->assertSee('A Meta encerrou o acesso')
            ->assertSee('Ainda não conectado');
        $this->actingAs($user)->get(route('clients.show', $client))->assertSee('Falhou');
    }

    public function test_outras_falhas_da_meta_continuam_sendo_refeitas_pela_fila(): void
    {
        $user = $this->connectedUser();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Temporary', 'code' => 2]], 500)]);

        try {
            $this->job($user)->handle(app(WhatsAppService::class));
            $this->fail('A falha passageira deveria voltar para a fila.');
        } catch (RequestException) {
            // A fila tenta de novo (tries/backoff do job).
        }

        $this->assertTrue($user->fresh()->hasWhatsapp());
        $this->assertSame(0, WhatsappMessage::count());
    }

    public function test_desconectado_na_meta_explica_o_motivo_na_tela(): void
    {
        $user = $this->connectedUser();

        $user->loseWhatsappAccess('removed');

        $this->actingAs($user)->get(route('whatsapp.edit'))
            ->assertSee('foi desconectado do seu WhatsApp na Meta');

        // Conectar de novo (ou desconectar) apaga o aviso.
        $user->disconnectWhatsapp();
        $this->assertNull($user->fresh()->whatsapp_access_lost_at);
    }
}
