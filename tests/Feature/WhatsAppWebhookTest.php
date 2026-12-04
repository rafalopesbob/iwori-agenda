<?php

namespace Tests\Feature;

use App\Enums\WhatsappConnection;
use App\Jobs\SendWhatsappMessage;
use App\Models\Client;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Notifications\WhatsappReplyReceived;
use App\Services\PersonalDataEraser;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Avisos da Meta (webhook): situação das cobranças enviadas, respostas dos
 * clientes (só nos números usados apenas pela API) e desconexão na Meta.
 */
class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'segredo-do-app';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config([
            'services.whatsapp.app_secret' => self::SECRET,
            'services.whatsapp.webhook_verify_token' => 'token-de-verificacao',
        ]);
    }

    protected function connectedUser(WhatsappConnection $connection = WhatsappConnection::Meta): User
    {
        $user = User::factory()->create();
        $user->forceFill([
            'whatsapp_phone_number_id' => '111222333444555',
            'whatsapp_business_account_id' => '666777888999000',
            'whatsapp_token' => 'EAAG-token-do-negocio-123456',
            'whatsapp_display_phone' => '+55 11 98765-4321',
            'whatsapp_connection' => $connection,
            'whatsapp_connected_at' => now(),
        ])->save();

        return $user;
    }

    /**
     * @param  array<int, array<string, mixed>>  $changes
     */
    protected function webhook(array $changes, ?string $signature = null, string $entryId = '666777888999000'): TestResponse
    {
        $body = json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [['id' => $entryId, 'changes' => $changes]],
        ]);

        return $this->call('POST', route('webhooks.whatsapp'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature ?? 'sha256='.hash_hmac('sha256', $body, self::SECRET),
        ], $body);
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    protected function messagesChange(array $value): array
    {
        return ['field' => 'messages', 'value' => $value + [
            'messaging_product' => 'whatsapp',
            'metadata' => ['display_phone_number' => '5511987654321', 'phone_number_id' => '111222333444555'],
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    protected function textMessage(string $from, string $text, string $id = 'wamid.resposta1'): array
    {
        return ['from' => $from, 'id' => $id, 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => $text]];
    }

    // ── Verificação do endereço ───────────────────────────────────────

    public function test_verificacao_devolve_o_desafio_com_o_token_certo(): void
    {
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=token-de-verificacao&hub.challenge=1158201444')
            ->assertOk()
            ->assertSeeText('1158201444');

        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=errado&hub.challenge=1')->assertForbidden();
    }

    public function test_sem_token_configurado_a_verificacao_e_recusada(): void
    {
        config(['services.whatsapp.webhook_verify_token' => null]);

        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=&hub.challenge=1')->assertForbidden();
    }

    // ── Assinatura ────────────────────────────────────────────────────

    public function test_aviso_sem_a_assinatura_da_meta_e_recusado(): void
    {
        $user = $this->connectedUser();

        $this->webhook([$this->messagesChange(['messages' => [$this->textMessage('5511912345678', 'oi')]])], 'sha256=forjada')
            ->assertForbidden();

        $this->assertSame(0, WhatsappMessage::count());
        $this->assertTrue($user->fresh()->hasWhatsapp());
    }

    public function test_aviso_sem_chave_secreta_configurada_e_recusado(): void
    {
        config(['services.whatsapp.app_secret' => null]);

        $this->webhook([], 'sha256='.hash_hmac('sha256', '{}', ''))->assertForbidden();
    }

    // ── Situação das cobranças enviadas ───────────────────────────────

    public function test_envio_guarda_o_id_da_meta_e_os_avisos_atualizam_a_situacao(): void
    {
        $user = $this->connectedUser();
        $client = Client::factory()->for($user)->create(['phone' => '(11) 91234-5678']);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.cobranca1']]])]);

        (new SendWhatsappMessage($user, '5511912345678', 'cobranca_iwori', ['Ana', 'R$ 180,00', 'out/2026'], $client->id))
            ->handle(app(WhatsAppService::class));

        $message = WhatsappMessage::firstWhere('wa_message_id', 'wamid.cobranca1');
        $this->assertSame($client->id, $message->client_id);
        $this->assertSame('accepted', $message->status);

        $status = fn (string $value, array $extra = []) => $this->messagesChange(['statuses' => [$extra + [
            'id' => 'wamid.cobranca1', 'status' => $value, 'timestamp' => (string) now()->timestamp, 'recipient_id' => '5511912345678',
        ]]]);

        $this->webhook([$status('delivered')])->assertOk();
        $this->assertSame('delivered', $message->fresh()->status);

        $this->webhook([$status('read')])->assertOk();
        // Aviso atrasado não faz a situação voltar.
        $this->webhook([$status('delivered')])->assertOk();
        $this->assertSame('read', $message->fresh()->status);

        $this->actingAs($user)->get(route('clients.show', $client))
            ->assertSee('Cobrança enviada')
            ->assertSee('Lida');
    }

    public function test_falha_guarda_o_motivo(): void
    {
        $user = $this->connectedUser();
        $message = WhatsappMessage::create([
            'user_id' => $user->id, 'direction' => WhatsappMessage::OUT, 'wa_message_id' => 'wamid.cobranca2',
            'contact_phone' => '5511912345678', 'type' => 'template', 'status' => 'accepted',
        ]);

        $this->webhook([$this->messagesChange(['statuses' => [[
            'id' => 'wamid.cobranca2', 'status' => 'failed', 'timestamp' => (string) now()->timestamp,
            'errors' => [['code' => 131026, 'title' => 'Message undeliverable', 'error_data' => ['details' => 'O destinatário não tem WhatsApp.']]],
        ]]])])->assertOk();

        $this->assertSame('failed', $message->fresh()->status);
        $this->assertSame('O destinatário não tem WhatsApp. (131026)', $message->fresh()->error);
    }

    // ── Respostas dos clientes ────────────────────────────────────────

    public function test_resposta_de_cliente_fica_guardada_criptografada_e_avisa_o_profissional(): void
    {
        Notification::fake();
        $user = $this->connectedUser();
        // Cadastrado com o nono dígito; o WhatsApp do cliente é antigo, sem ele.
        $client = Client::factory()->for($user)->create(['name' => 'Ana Souza', 'phone' => '(11) 91234-5678']);

        $this->webhook([$this->messagesChange([
            'contacts' => [['profile' => ['name' => 'Ana'], 'wa_id' => '551112345678']],
            'messages' => [$this->textMessage('551112345678', 'Já paguei pelo Pix, obrigada!')],
        ])])->assertOk();

        $message = WhatsappMessage::firstWhere('wa_message_id', 'wamid.resposta1');
        $this->assertSame($client->id, $message->client_id);
        $this->assertSame(WhatsappMessage::IN, $message->direction);
        $this->assertSame('Já paguei pelo Pix, obrigada!', $message->body);
        $this->assertNotSame('Já paguei pelo Pix, obrigada!', DB::table('whatsapp_messages')->value('body'));

        Notification::assertSentTo($user, WhatsappReplyReceived::class, fn (WhatsappReplyReceived $notice) => $notice->client->is($client));

        // O e-mail não leva o texto da resposta.
        $mail = (new WhatsappReplyReceived($client))->toMail($user);
        $this->assertStringNotContainsString('Pix', implode(' ', $mail->introLines));
        $this->assertStringContainsString('Ana Souza', $mail->subject);

        $this->actingAs($user)->get(route('clients.show', $client))
            ->assertSee('Resposta de Ana Souza')
            ->assertSee('Já paguei pelo Pix, obrigada!');
        $this->actingAs($user)->get(route('whatsapp.edit'))->assertSee('Já paguei pelo Pix, obrigada!');
    }

    public function test_aviso_repetido_pela_meta_nao_duplica_nem_avisa_de_novo(): void
    {
        Notification::fake();
        $user = $this->connectedUser();
        Client::factory()->for($user)->create(['phone' => '(11) 91234-5678']);
        $change = $this->messagesChange(['messages' => [$this->textMessage('5511912345678', 'oi')]]);

        $this->webhook([$change])->assertOk();
        $this->webhook([$change])->assertOk();
        // Outra mensagem do mesmo cliente logo depois: guarda, mas não manda outro e-mail.
        $this->webhook([$this->messagesChange(['messages' => [$this->textMessage('5511912345678', 'tudo bem?', 'wamid.resposta2')]])])->assertOk();

        $this->assertSame(2, WhatsappMessage::count());
        Notification::assertSentTimes(WhatsappReplyReceived::class, 1);
    }

    public function test_numero_que_nao_e_cliente_fica_sem_cliente(): void
    {
        Notification::fake();
        $user = $this->connectedUser();

        $this->webhook([$this->messagesChange(['messages' => [[
            'from' => '5521999998888', 'id' => 'wamid.foto', 'timestamp' => (string) now()->timestamp,
            'type' => 'image', 'image' => ['id' => 'media-1', 'mime_type' => 'image/jpeg', 'caption' => 'comprovante'],
        ]]])])->assertOk();

        $message = WhatsappMessage::firstWhere('wa_message_id', 'wamid.foto');
        $this->assertNull($message->client_id);
        $this->assertSame('image', $message->type);
        // Da foto, só a legenda: o arquivo não é baixado.
        $this->assertSame('comprovante', $message->body);
        Http::assertNothingSent();

        Notification::assertSentTo($user, WhatsappReplyReceived::class, fn (WhatsappReplyReceived $notice) => $notice->client === null);
    }

    public function test_na_coexistencia_as_conversas_nao_sao_guardadas(): void
    {
        Notification::fake();
        $user = $this->connectedUser(WhatsappConnection::Coexistence);
        Client::factory()->for($user)->create(['phone' => '(11) 91234-5678']);

        $this->webhook([$this->messagesChange(['messages' => [$this->textMessage('5511912345678', 'conversa particular')]])])
            ->assertOk();

        $this->assertSame(0, WhatsappMessage::count());
        Notification::assertNothingSent();
    }

    public function test_numero_de_outro_app_e_ignorado(): void
    {
        $this->connectedUser();

        $this->webhook([['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => '999999999999999'],
            'messages' => [$this->textMessage('5511912345678', 'oi')],
        ]]])->assertOk();

        $this->assertSame(0, WhatsappMessage::count());
    }

    // ── Desconexão na Meta ────────────────────────────────────────────

    public function test_desconectar_o_iwori_na_meta_desfaz_a_conexao(): void
    {
        $user = $this->connectedUser(WhatsappConnection::Coexistence);

        $this->webhook([['field' => 'account_update', 'value' => [
            'event' => 'PARTNER_REMOVED',
            'waba_info' => ['waba_id' => '666777888999000', 'owner_business_id' => '1'],
        ]]], entryId: '2957006394674759')->assertOk();

        $this->assertFalse($user->fresh()->hasWhatsapp());
        $this->assertNull($user->fresh()->whatsapp_connection);
    }

    public function test_conexao_manual_nao_e_desfeita_por_aviso_da_meta(): void
    {
        $user = $this->connectedUser(WhatsappConnection::Manual);

        $this->webhook([['field' => 'account_update', 'value' => ['event' => 'ACCOUNT_DELETED']]])->assertOk();

        $this->assertTrue($user->fresh()->hasWhatsapp());
    }

    // ── LGPD ──────────────────────────────────────────────────────────

    public function test_mensagens_saem_na_exportacao_e_somem_com_o_cliente(): void
    {
        $user = $this->connectedUser();
        $client = Client::factory()->for($user)->create(['phone' => '(11) 91234-5678']);
        WhatsappMessage::create([
            'user_id' => $user->id, 'client_id' => $client->id, 'direction' => WhatsappMessage::IN,
            'wa_message_id' => 'wamid.x', 'contact_phone' => '5511912345678', 'type' => 'text', 'body' => 'Pode ser na quinta?',
        ]);

        $this->actingAs($user)->get(route('clients.export', $client))->assertOk()
            ->assertJsonPath('cliente.mensagens_whatsapp.0.texto', 'Pode ser na quinta?')
            ->assertJsonPath('cliente.mensagens_whatsapp.0.direcao', 'recebida');

        app(PersonalDataEraser::class)->eraseClient($client);

        $this->assertSame(0, WhatsappMessage::count());
    }

    public function test_mensagens_antigas_sao_apagadas_pelo_prune(): void
    {
        $user = $this->connectedUser();
        WhatsappMessage::create([
            'user_id' => $user->id, 'direction' => WhatsappMessage::IN, 'wa_message_id' => 'wamid.velha',
            'contact_phone' => '5511912345678', 'type' => 'text', 'body' => 'antiga', 'created_at' => now()->subMonths(13),
        ]);
        WhatsappMessage::create([
            'user_id' => $user->id, 'direction' => WhatsappMessage::IN, 'wa_message_id' => 'wamid.nova',
            'contact_phone' => '5511912345678', 'type' => 'text', 'body' => 'nova',
        ]);

        $this->artisan('model:prune', ['--model' => [WhatsappMessage::class]])->assertSuccessful();

        $this->assertSame(['wamid.nova'], WhatsappMessage::pluck('wa_message_id')->all());
    }
}
