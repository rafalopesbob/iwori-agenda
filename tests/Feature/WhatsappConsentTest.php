<?php

namespace Tests\Feature;

use App\Enums\ActivityAction;
use App\Enums\BillingChannel;
use App\Enums\WhatsappOptInMethod;
use App\Mail\ClientChargeMail;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Autorização para cobranças por WhatsApp: prova de como o cliente autorizou
 * (LGPD, art. 8º, § 2º) e saída pelo próprio cliente (art. 18, IX).
 */
class WhatsappConsentTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $extra = []): array
    {
        return $extra + [
            'name' => 'Ana Beatriz Souza',
            'email' => 'ana@cliente.com',
            'phone' => '(11) 98765-4321',
            'session_value' => '150.00',
            'payment_cycle' => 'monthly',
            'payment_day' => '5',
            'billing_channel' => 'both',
            'whatsapp_opt_in' => '1',
        ];
    }

    public function test_autorizar_exige_dizer_como_o_cliente_autorizou(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/clients', $this->payload())
            ->assertSessionHasErrors('whatsapp_opt_in_method');

        $this->actingAs($user)->post('/clients', $this->payload(['whatsapp_opt_in_method' => 'documento']))
            ->assertSessionHasNoErrors();

        $client = Client::firstWhere('name', 'Ana Beatriz Souza');
        $this->assertNotNull($client->whatsapp_opt_in_at);
        $this->assertSame(WhatsappOptInMethod::Document, $client->whatsapp_opt_in_method);
    }

    public function test_autorizacao_antiga_nao_exige_a_forma_na_edicao(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->for($user)->channelBoth()->create(['phone' => '(11) 98765-4321']);

        $this->actingAs($user)->put(route('clients.update', $client), $this->payload(['name' => $client->name]))
            ->assertSessionHasNoErrors();

        $this->assertNotNull($client->fresh()->whatsapp_opt_in_at);
    }

    public function test_desmarcar_apaga_a_forma_da_autorizacao(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->for($user)->channelBoth()->create(['whatsapp_opt_in_method' => 'pessoalmente']);

        $this->actingAs($user)->put(route('clients.update', $client), $this->payload([
            'name' => $client->name,
            'billing_channel' => 'email',
            'whatsapp_opt_in' => '0',
        ]))->assertSessionHasNoErrors();

        $this->assertNull($client->fresh()->whatsapp_opt_in_at);
        $this->assertNull($client->fresh()->whatsapp_opt_in_method);
    }

    public function test_email_de_cobranca_leva_o_link_para_sair_do_whatsapp(): void
    {
        $withWhatsapp = Client::factory()->channelBoth()->create();
        $emailOnly = Client::factory()->withoutWhatsappOptIn()->create();

        $html = (new ClientChargeMail($withWhatsapp, collect(), 100.0, now(), now()))->render();
        $this->assertStringContainsString('/whatsapp/sair/'.$withWhatsapp->id, $html);
        $this->assertStringContainsString('signature=', $html);

        $html = (new ClientChargeMail($emailOnly, collect(), 100.0, now(), now()))->render();
        $this->assertStringNotContainsString('/whatsapp/sair/', $html);
    }

    public function test_abrir_o_link_so_mostra_a_confirmacao(): void
    {
        $client = Client::factory()->channelBoth()->create();

        $this->get($client->whatsappOptOutUrl())->assertOk()
            ->assertSee('Não quero mais receber por WhatsApp')
            ->assertSee($client->user->name)
            ->assertDontSee($client->phone);

        // Leitores de e-mail abrem links sozinhos: o GET não pode tirar a autorização.
        $this->assertNotNull($client->fresh()->whatsapp_opt_in_at);
    }

    public function test_confirmar_tira_a_autorizacao_e_registra_o_pedido(): void
    {
        $client = Client::factory()->channelBoth()->create(['email' => 'ana@cliente.com']);

        $this->post(URL::signedRoute('whatsapp.optout.store', ['client' => $client->id]))
            ->assertOk()
            ->assertSee('Pronto');

        $client->refresh();
        $this->assertNull($client->whatsapp_opt_in_at);
        $this->assertNotNull($client->whatsapp_opt_out_at);
        $this->assertSame(BillingChannel::Email, $client->chargeDeliveryChannel(true));
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $client->user_id,
            'action' => ActivityAction::WhatsappOptOut->value,
            'subject_id' => $client->id,
        ]);
    }

    public function test_link_sem_assinatura_ou_de_outro_cliente_e_recusado(): void
    {
        $client = Client::factory()->channelBoth()->create();
        $other = Client::factory()->channelBoth()->create();

        $this->get(route('whatsapp.optout', $client))->assertForbidden();
        $this->post(route('whatsapp.optout.store', $client))->assertForbidden();

        $forged = str_replace('/whatsapp/sair/'.$client->id, '/whatsapp/sair/'.$other->id, $client->whatsappOptOutUrl());
        $this->get($forged)->assertForbidden();

        $this->assertNotNull($other->fresh()->whatsapp_opt_in_at);
    }

    public function test_ficha_e_formulario_mostram_que_o_cliente_pediu_para_sair(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->for($user)->channelBoth()->create();
        $client->revokeWhatsappOptIn()->save();

        $this->actingAs($user)->get(route('clients.show', $client))->assertOk()
            ->assertSee('O cliente pediu para sair em');
        $this->actingAs($user)->get(route('clients.edit', $client))->assertOk()
            ->assertSee('pediu pelo link do e-mail para não receber');
    }
}
