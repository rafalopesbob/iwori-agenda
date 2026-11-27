<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Termos de Uso, Política de Privacidade e o registro do aceite (LGPD).
 */
class LegalTermsTest extends TestCase
{
    use RefreshDatabase;

    public function test_termos_e_privacidade_sao_publicos_e_mostram_o_canal_do_titular(): void
    {
        config(['legal.contact_email' => 'privacidade@iwori.test']);

        $this->get(route('legal.terms'))->assertOk()
            ->assertSee('Termos de Uso')
            ->assertSee('acordo de tratamento de dados')
            ->assertSee('privacidade@iwori.test');

        $this->get(route('legal.privacy'))->assertOk()
            ->assertSee('Política de Privacidade')
            ->assertSee('Transferência internacional')
            ->assertSee('Brevo')
            ->assertSee('privacidade@iwori.test');
    }

    public function test_privacidade_mostra_a_retencao_configurada(): void
    {
        config(['legal.retention.removed_clients_days' => 1825]);
        $this->get(route('legal.privacy'))->assertSee('fica guardado por 5 anos');

        config(['legal.retention.removed_clients_days' => 0]);
        $this->get(route('legal.privacy'))->assertSee('fica guardado até você excluí-lo definitivamente');
    }

    public function test_cadastro_sem_aceite_e_recusado(): void
    {
        $this->from('/register')->post('/register', [
            'name' => 'Ana Teste',
            'email' => 'ana@teste.com',
            'password' => 'Senha-Forte-123!',
            'password_confirmation' => 'Senha-Forte-123!',
        ])->assertSessionHasErrors('terms');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'ana@teste.com']);
    }

    public function test_cadastro_registra_a_versao_e_a_data_do_aceite(): void
    {
        $this->post('/register', [
            'name' => 'Ana Teste',
            'email' => 'ana@teste.com',
            'password' => 'Senha-Forte-123!',
            'password_confirmation' => 'Senha-Forte-123!',
            'terms' => '1',
        ])->assertRedirect(route('dashboard'));

        $user = User::where('email', 'ana@teste.com')->firstOrFail();
        $this->assertSame(config('legal.version'), $user->terms_version);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertTrue($user->hasAcceptedCurrentTerms());
    }

    public function test_tela_de_cadastro_tem_a_caixa_de_aceite_com_os_links(): void
    {
        $this->get('/register')->assertOk()
            ->assertSee('name="terms"', false)
            ->assertSee(route('legal.terms'), false)
            ->assertSee(route('legal.privacy'), false);
    }

    public function test_conta_sem_aceite_vai_para_a_tela_de_aceite(): void
    {
        $user = User::factory()->withoutTermsAccepted()->create();

        $this->actingAs($user)->get(route('clients.index'))
            ->assertRedirect(route('legal.accept'));

        $this->actingAs($user)->get(route('legal.accept'))->assertOk()
            ->assertSee('Aceitar e continuar')
            ->assertSee('Exportar meus dados');
    }

    public function test_aceite_fica_registrado_e_volta_para_a_pagina_pedida(): void
    {
        $user = User::factory()->withoutTermsAccepted()->create();

        $this->actingAs($user)->get(route('clients.index'));

        $this->actingAs($user)->post(route('legal.accept.store'), ['terms' => '1'])
            ->assertRedirect(route('clients.index'));

        $this->assertTrue($user->fresh()->hasAcceptedCurrentTerms());
        $this->actingAs($user)->get(route('clients.index'))->assertOk();
    }

    public function test_aceite_exige_marcar_a_caixa(): void
    {
        $user = User::factory()->withoutTermsAccepted()->create();

        $this->actingAs($user)->from(route('legal.accept'))
            ->post(route('legal.accept.store'))
            ->assertSessionHasErrors('terms');

        $this->assertFalse($user->fresh()->hasAcceptedCurrentTerms());
    }

    public function test_nova_versao_dos_termos_pede_novo_aceite(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        config(['legal.version' => '2099-01-01']);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('legal.accept'));
        $this->actingAs($user)->get(route('legal.accept'))->assertSee('Atualizamos os Termos');
    }

    public function test_sem_aceite_ainda_da_para_exportar_os_dados_e_sair(): void
    {
        $user = User::factory()->withoutTermsAccepted()->create();

        $this->actingAs($user)->get(route('profile.export'))->assertOk();
        $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_pedido_json_sem_aceite_recebe_403(): void
    {
        $user = User::factory()->withoutTermsAccepted()->create();

        $this->actingAs($user)->getJson(route('clients.index'))->assertForbidden();
    }

    public function test_quem_ja_aceitou_volta_da_tela_de_aceite_para_o_painel(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('legal.accept'))
            ->assertRedirect(route('dashboard'));
    }
}
