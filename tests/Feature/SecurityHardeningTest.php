<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Client;
use App\Models\ClientSession;
use App\Models\User;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Itens de prioridade baixa do levantamento de LGPD: CSP, troca da APP_KEY,
 * e-mail fora do link de redefinição e cliente menor de idade.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    // ── CSP ───────────────────────────────────────────────────────────

    public function test_paginas_saem_com_content_security_policy(): void
    {
        $csp = $this->get('/login')->assertOk()->headers->get('Content-Security-Policy');

        $this->assertNotNull($csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("connect-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        // Os botões "WhatsApp" enviam um formulário que redireciona para o wa.me.
        $this->assertStringContainsString("form-action 'self' https://wa.me", $csp);
    }

    // ── Link de redefinição de senha ──────────────────────────────────

    public function test_tela_de_nova_senha_le_o_email_do_fragmento_do_link(): void
    {
        $this->get(route('password.reset', ['token' => 'abc']))->assertOk()
            ->assertSee('location.hash.match(/email=', false)
            ->assertSee('history.replaceState', false);
    }

    // ── Troca da APP_KEY ──────────────────────────────────────────────

    private function useKeys(string $key, array $previous = []): void
    {
        config(['app.key' => $key, 'app.previous_keys' => $previous]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
    }

    private function newKey(): string
    {
        return 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher')));
    }

    public function test_data_reencrypt_passa_os_dados_para_a_chave_nova(): void
    {
        $oldKey = config('app.key');
        $user = User::factory()->create();
        $user->forceFill(['google_refresh_token' => 'refresh-secreto', 'whatsapp_token' => 'token-meta'])->save();
        $client = Client::factory()->for($user)->create(['notes' => 'Anotação do cliente']);
        $session = ClientSession::factory()->for($client)->create(['notes' => 'Anotação da sessão']);
        $charge = Charge::factory()->for($user)->for($client)->create(['notes' => 'Pago no Pix']);
        $rawBefore = DB::table('clients')->where('id', $client->id)->value('notes');

        $newKey = $this->newKey();
        $this->useKeys($newKey, [$oldKey]);

        $this->artisan('data:reencrypt')
            ->expectsOutputToContain('Falhas: 0.')
            ->assertSuccessful();

        // Sem a chave antiga, tudo ainda abre: foi regravado com a nova.
        $this->useKeys($newKey);

        $this->assertNotSame($rawBefore, DB::table('clients')->where('id', $client->id)->value('notes'));
        $this->assertSame('Anotação do cliente', $client->fresh()->notes);
        $this->assertSame('Anotação da sessão', $session->fresh()->notes);
        $this->assertSame('Pago no Pix', $charge->fresh()->notes);
        $this->assertSame('refresh-secreto', $user->fresh()->google_refresh_token);
        $this->assertSame('token-meta', $user->fresh()->whatsapp_token);
    }

    public function test_data_reencrypt_avisa_o_que_nao_abre_com_nenhuma_chave(): void
    {
        $client = Client::factory()->create();
        $unknown = new Encrypter(Encrypter::generateKey(config('app.cipher')), config('app.cipher'));
        DB::table('clients')->where('id', $client->id)->update(['notes' => $unknown->encryptString('perdida')]);

        $this->artisan('data:reencrypt')
            ->expectsOutputToContain("clients #{$client->id}, notes")
            ->assertFailed();
    }

    // ── Cliente menor de idade (LGPD, art. 14) ────────────────────────

    private function clientPayload(array $extra = []): array
    {
        return $extra + [
            'name' => 'Pedro Souza',
            'email' => 'responsavel@teste.com',
            'session_value' => '120.00',
            'payment_cycle' => 'monthly',
            'payment_day' => '5',
            'billing_channel' => 'email',
        ];
    }

    public function test_cliente_menor_exige_o_responsavel_legal(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/clients', $this->clientPayload(['is_minor' => '1']))
            ->assertSessionHasErrors('guardian_name');

        $this->actingAs($user)->post('/clients', $this->clientPayload(['is_minor' => '1', 'guardian_name' => 'Maria Souza']))
            ->assertSessionHasNoErrors();

        $client = Client::firstWhere('name', 'Pedro Souza');
        $this->assertTrue($client->is_minor);
        $this->assertSame('Maria Souza', $client->guardian_name);
    }

    public function test_sem_a_marcacao_de_menor_nao_guarda_responsavel(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->for($user)->create(['is_minor' => true, 'guardian_name' => 'Maria Souza']);

        $this->actingAs($user)->put(route('clients.update', $client), $this->clientPayload([
            'name' => $client->name,
            'is_minor' => '0',
            'guardian_name' => 'Maria Souza',
        ]))->assertSessionHasNoErrors();

        $this->assertFalse($client->fresh()->is_minor);
        $this->assertNull($client->fresh()->guardian_name);
    }

    public function test_ficha_e_exportacao_mostram_o_responsavel(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->for($user)->create(['is_minor' => true, 'guardian_name' => 'Maria Souza']);

        $this->actingAs($user)->get(route('clients.show', $client))->assertOk()
            ->assertSee('Menor de idade')
            ->assertSee('Responsável legal')
            ->assertSee('Maria Souza');

        $this->actingAs($user)->get(route('clients.export', $client))->assertOk()
            ->assertJsonPath('cliente.menor_de_idade', true)
            ->assertJsonPath('cliente.responsavel_legal', 'Maria Souza');
    }
}
