<?php

namespace Tests\Feature;

use App\Enums\WhatsappConnection;
use App\Models\User;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Botão "Conectar com a Meta" (Embedded Signup): o Iwori troca o código pelo
 * acesso à conta, inscreve-se nos avisos, registra o número novo (ou pede a
 * sincronização da coexistência) e cria o modelo de cobrança.
 */
class WhatsAppEmbeddedSignupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    protected function configureMeta(): void
    {
        config([
            'services.whatsapp.app_id' => '1570581494964067',
            'services.whatsapp.app_secret' => 'segredo-do-app',
            'services.whatsapp.config_id' => '555444333222111',
        ]);
    }

    protected function fakeMeta(): void
    {
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'EAAG-token-do-negocio-123456', 'token_type' => 'bearer']),
            'graph.facebook.com/*/subscribed_apps' => Http::response(['success' => true]),
            'graph.facebook.com/*/register' => Http::response(['success' => true]),
            'graph.facebook.com/*/smb_app_data' => Http::response(['request_id' => 'abc']),
            'graph.facebook.com/*/message_templates*' => Http::response(['id' => '1', 'status' => 'PENDING']),
            'graph.facebook.com/*' => Http::response([
                'display_phone_number' => '+55 11 98765-4321',
                'verified_name' => 'Consultório Kátia',
            ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function payload(array $extra = []): array
    {
        return $extra + [
            'code' => 'codigo-da-janela-da-meta',
            'phone_number_id' => '111222333444555',
            'waba_id' => '666777888999000',
            'coexistence' => false,
        ];
    }

    public function test_sem_o_app_da_meta_configurado_so_existe_a_conexao_manual(): void
    {
        Http::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('whatsapp.edit'))->assertOk()
            ->assertDontSee('connect.facebook.net', false)
            ->assertSee('Conectar e conferir');

        $this->actingAs($user)->postJson(route('whatsapp.embedded'), $this->payload())->assertNotFound();
    }

    public function test_com_o_app_configurado_a_tela_mostra_o_botao_e_libera_o_sdk_so_nela(): void
    {
        Http::fake();
        $this->configureMeta();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('whatsapp.edit'))->assertOk()
            ->assertSee('Conectar com a Meta')
            ->assertSee('https://connect.facebook.net/pt_BR/sdk.js', false)
            // Como o configurador da Meta gera para o app: versão 4 com as
            // informações da sessão (que devolvem o número escolhido).
            ->assertSee("sessionInfoVersion: '3', version: 'v4'", false)
            ->assertSee("featureType: 'whatsapp_business_app_onboarding'", false)
            ->assertDontSee("version: 'v5'", false)
            ->assertSee('Conectar o WhatsApp Business')
            ->assertSee('Conectar um número novo')
            ->assertSee('555444333222111')
            // A conexão manual continua, recolhida.
            ->assertSee('Conexão manual (avançado)');

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('script-src', $csp);
        $this->assertStringContainsString('https://connect.facebook.net', $csp);
        $this->assertStringContainsString('frame-src https://*.facebook.com', $csp);

        // As outras telas continuam só com o próprio app.
        $dashboardCsp = $this->actingAs($user)->get(route('dashboard'))->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('facebook', $dashboardCsp);
    }

    public function test_numero_novo_e_registrado_e_o_modelo_vai_para_aprovacao(): void
    {
        $this->configureMeta();
        $this->fakeMeta();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('whatsapp.embedded'), $this->payload())
            ->assertOk()
            ->assertJson(['redirect' => route('whatsapp.edit')]);

        $user->refresh();
        $this->assertSame('111222333444555', $user->whatsapp_phone_number_id);
        $this->assertSame('666777888999000', $user->whatsapp_business_account_id);
        $this->assertSame('EAAG-token-do-negocio-123456', $user->whatsapp_token);
        $this->assertSame(WhatsappConnection::Meta, $user->whatsapp_connection);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $user->whatsapp_pin);
        $this->assertSame('+55 11 98765-4321', $user->whatsapp_display_phone);
        $this->assertSame(WhatsAppService::DEFAULT_TEMPLATE, $user->whatsappTemplate());

        // A chave secreta só vai do servidor para a Meta.
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/oauth/access_token')
            && $request['client_id'] === '1570581494964067'
            && $request['client_secret'] === 'segredo-do-app'
            && $request['code'] === 'codigo-da-janela-da-meta');
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/666777888999000/subscribed_apps')
            && $request->header('Authorization')[0] === 'Bearer EAAG-token-do-negocio-123456');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/111222333444555/register')
            && $request['pin'] === $user->whatsapp_pin);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'smb_app_data'));
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && str_contains($request->url(), '/666777888999000/message_templates')
            && $request['name'] === WhatsAppService::DEFAULT_TEMPLATE);

        $this->actingAs($user)->get(route('whatsapp.edit'))
            ->assertSee('Conectado com a Meta')
            ->assertSee('Respostas recebidas');
    }

    public function test_coexistencia_nao_registra_o_numero_e_usa_o_modelo_que_aceita_respostas(): void
    {
        $this->configureMeta();
        $this->fakeMeta();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('whatsapp.embedded'), $this->payload(['coexistence' => true]))
            ->assertOk();

        $user->refresh();
        $this->assertSame(WhatsappConnection::Coexistence, $user->whatsapp_connection);
        $this->assertNull($user->whatsapp_pin);
        $this->assertSame(WhatsAppService::REPLY_TEMPLATE, $user->whatsappTemplate());

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/register'));
        // A Meta exige pedir a sincronização em até 24 horas.
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/111222333444555/smb_app_data')
            && $request['sync_type'] === 'smb_app_state_sync');
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/111222333444555/smb_app_data')
            && $request['sync_type'] === 'history');
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && str_contains($request->url(), '/message_templates')
            && $request['name'] === WhatsAppService::REPLY_TEMPLATE
            && str_contains($request['components'][0]['text'], 'é só responder esta mensagem'));
    }

    public function test_recusa_da_meta_volta_como_mensagem_e_nada_e_salvo(): void
    {
        $this->configureMeta();
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['error' => ['message' => 'This authorization code has expired.']], 400),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('whatsapp.embedded'), $this->payload())
            ->assertStatus(422)
            ->assertJson(['message' => 'A Meta recusou: This authorization code has expired.']);

        $this->assertFalse($user->fresh()->hasWhatsapp());
    }

    public function test_ids_invalidos_sao_recusados(): void
    {
        $this->configureMeta();
        Http::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('whatsapp.embedded'), $this->payload(['waba_id' => 'xyz', 'phone_number_id' => 'abc', 'mode' => 'outro']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['waba_id', 'phone_number_id', 'mode']);

        Http::assertNothingSent();
    }

    // ── Janela sem o número (app já autorizado, ou reconexão) ─────────

    /**
     * Meta quando a janela só confirma o vínculo: a conta compartilhada vem
     * do debug_token e o número da lista de números da conta.
     *
     * @param  array<int, string>  $wabaIds
     */
    protected function fakeMetaWithoutSession(array $wabaIds = ['666777888999000'], string $platform = 'CLOUD_API'): void
    {
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'EAAG-token-do-negocio-123456']),
            'graph.facebook.com/*/debug_token*' => Http::response(['data' => [
                'expires_at' => now()->addDays(60)->timestamp,
                'granular_scopes' => [
                    ['scope' => 'whatsapp_business_management', 'target_ids' => $wabaIds],
                    ['scope' => 'whatsapp_business_messaging', 'target_ids' => $wabaIds],
                ],
            ]]),
            'graph.facebook.com/*/phone_numbers*' => Http::response(['data' => [
                ['id' => '111222333444555', 'display_phone_number' => '+55 11 98765-4321', 'platform_type' => $platform],
            ]]),
            'graph.facebook.com/*/subscribed_apps' => Http::response(['success' => true]),
            'graph.facebook.com/*/register' => Http::response(['success' => true]),
            'graph.facebook.com/*/smb_app_data' => Http::response(['request_id' => 'abc']),
            'graph.facebook.com/*/message_templates*' => Http::response(['id' => '1']),
            'graph.facebook.com/*' => Http::response(['display_phone_number' => '+55 11 98765-4321', 'verified_name' => 'Consultório Kátia']),
        ]);
    }

    public function test_sem_o_numero_na_janela_descobre_a_conta_e_o_numero_pelo_token(): void
    {
        $this->configureMeta();
        $this->fakeMetaWithoutSession();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('whatsapp.embedded'), ['code' => 'codigo', 'mode' => 'new'])->assertOk();

        $user->refresh();
        $this->assertSame('111222333444555', $user->whatsapp_phone_number_id);
        $this->assertSame('666777888999000', $user->whatsapp_business_account_id);
        $this->assertSame(WhatsappConnection::Meta, $user->whatsapp_connection);
        // Já registrado na Cloud API: não registra de novo.
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/register'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/666777888999000/subscribed_apps'));
    }

    public function test_sem_o_numero_na_janela_registra_o_numero_novo_ainda_fora_da_api(): void
    {
        $this->configureMeta();
        $this->fakeMetaWithoutSession(platform: 'NOT_APPLICABLE');
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('whatsapp.embedded'), ['code' => 'codigo', 'mode' => 'new'])->assertOk();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/111222333444555/register'));
        $this->assertMatchesRegularExpression('/^\d{6}$/', $user->fresh()->whatsapp_pin);
    }

    public function test_sem_o_numero_na_janela_o_botao_do_whatsapp_business_vale_como_coexistencia(): void
    {
        $this->configureMeta();
        $this->fakeMetaWithoutSession();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('whatsapp.embedded'), ['code' => 'codigo', 'mode' => 'coexistence'])->assertOk();

        $this->assertSame(WhatsappConnection::Coexistence, $user->fresh()->whatsapp_connection);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/register'));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/smb_app_data'));
    }

    public function test_reconectar_o_mesmo_numero_mantem_o_jeito_de_conectar_e_o_modelo(): void
    {
        $this->configureMeta();
        $this->fakeMetaWithoutSession();
        $user = User::factory()->create();
        $user->forceFill([
            'whatsapp_phone_number_id' => '111222333444555',
            'whatsapp_business_account_id' => '666777888999000',
            'whatsapp_token' => 'EAAG-token-antigo-vencendo-123',
            'whatsapp_connection' => WhatsappConnection::Coexistence,
            'whatsapp_template' => 'cobranca_consultorio',
            'whatsapp_connected_at' => now()->subDays(55),
            'whatsapp_token_expires_at' => now()->addDays(5),
            'whatsapp_expiry_notified_at' => now()->subDay(),
        ])->save();

        // Botão de "número novo" por engano: o número já conhecido manda.
        $this->actingAs($user)->postJson(route('whatsapp.embedded'), ['code' => 'codigo', 'mode' => 'new'])->assertOk();

        $user->refresh();
        $this->assertSame(WhatsappConnection::Coexistence, $user->whatsapp_connection);
        $this->assertSame('cobranca_consultorio', $user->whatsapp_template);
        $this->assertSame('EAAG-token-do-negocio-123456', $user->whatsapp_token);
        $this->assertTrue($user->whatsapp_token_expires_at->gt(now()->addDays(50)));
        $this->assertNull($user->whatsapp_expiry_notified_at);
        // Reconexão: nada de registrar o número nem pedir a sincronização de novo.
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/register') || str_contains($request->url(), '/smb_app_data'));
    }

    public function test_mais_de_uma_conta_compartilhada_sem_pista_pede_para_escolher(): void
    {
        $this->configureMeta();
        $this->fakeMetaWithoutSession(['111', '222']);
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('whatsapp.embedded'), ['code' => 'codigo', 'mode' => 'new'])
            ->assertStatus(422)
            ->assertJson(['message' => 'Há mais de uma conta do WhatsApp compartilhada com o Agenda Iwori. Na Meta, remova o Agenda Iwori das integrações comerciais e conecte de novo escolhendo só a conta certa.']);

        $this->assertFalse($user->fresh()->hasWhatsapp());
    }

    public function test_desligado_na_demonstracao(): void
    {
        config(['demo.enabled' => true]);
        $this->configureMeta();
        // O AppServiceProvider zera as chaves da Meta na demo; aqui o envio fica desligado.
        config(['services.whatsapp.enabled' => false]);
        Http::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('whatsapp.edit'))->assertDontSee('connect.facebook.net', false);
        $this->actingAs($user)->postJson(route('whatsapp.embedded'), $this->payload())->assertForbidden();

        Http::assertNothingSent();
    }
}
