<?php

namespace Tests\Feature;

use App\Jobs\RemoveGoogleCalendarEvents;
use App\Jobs\SendWhatsappMessage;
use App\Mail\ClientChargeMail;
use App\Mail\SessionScheduledMail;
use App\Models\Charge;
use App\Models\Client;
use App\Models\ClientSession;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Notifications\ResetPasswordQueued;
use App\Notifications\VerifyEmailQueued;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Direitos do titular e retenção (LGPD, arts. 16 e 18): exportar e excluir os
 * dados da conta e de um cliente, limpeza automática e fila criptografada.
 */
class PersonalDataTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Profissional com um cliente ativo e um removido, cada um com sessão e
     * cobrança com comprovante. Retorna [user, ativo, removido].
     *
     * @return array{0: User, 1: Client, 2: Client}
     */
    private function profissionalComDados(): array
    {
        $disk = Storage::fake(config('filesystems.uploads'));
        $user = User::factory()->create();

        $active = Client::factory()->for($user)->create(['name' => 'Ana Beatriz Souza', 'notes' => 'Anotação do cliente ativo']);
        $removed = Client::factory()->for($user)->create(['name' => 'Bruno Removido', 'notes' => 'Anotação do cliente removido']);

        foreach ([$active, $removed] as $client) {
            ClientSession::factory()->for($client)->create(['notes' => 'Sessão de '.$client->name]);

            $receipt = "receipts/{$user->id}/".$client->id.'.pdf';
            $disk->put($receipt, 'comprovante');

            Charge::factory()->for($user)->for($client)->create([
                'receipt_path' => $receipt,
                'notes' => 'Pago no Pix por '.$client->name,
            ]);
        }

        $removed->delete();

        return [$user, $active, $removed];
    }

    // ── Exportar os dados da conta ────────────────────────────────────

    public function test_exportacao_da_conta_traz_clientes_sessoes_cobrancas_e_anotacoes(): void
    {
        [$user] = $this->profissionalComDados();
        EmailTemplate::factory()->for($user)->charge()->create(['body' => 'Texto próprio de cobrança']);
        Client::factory()->create(['name' => 'Cliente de Outro Profissional']);

        $response = $this->actingAs($user)->get(route('profile.export'))->assertOk();

        $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));
        $data = $response->json();

        $this->assertSame($user->email, $data['conta']['email']);
        $this->assertSame(config('legal.version'), $data['conta']['termos_aceitos']['versao']);
        $this->assertCount(2, $data['clientes']);
        $this->assertSame(['Ana Beatriz Souza', 'Bruno Removido'], array_column($data['clientes'], 'nome'));
        $this->assertSame('Anotação do cliente ativo', $data['clientes'][0]['anotacoes']);
        $this->assertNotNull($data['clientes'][1]['removido_em']);
        $this->assertSame('Sessão de Ana Beatriz Souza', $data['clientes'][0]['sessoes'][0]['anotacoes']);
        $this->assertSame('Pago no Pix por Ana Beatriz Souza', $data['clientes'][0]['cobrancas'][0]['observacoes']);
        $this->assertTrue($data['clientes'][0]['cobrancas'][0]['tem_comprovante']);
        $this->assertSame('Texto próprio de cobrança', $data['textos_das_mensagens'][0]['texto']);

        $content = $response->getContent();
        $this->assertStringNotContainsString('Cliente de Outro Profissional', $content);
        $this->assertStringNotContainsString($user->password, $content);
    }

    public function test_exportacao_nao_traz_chaves_de_acesso(): void
    {
        $user = User::factory()->create();
        $user->forceFill([
            'google_refresh_token' => 'refresh-secreto',
            'whatsapp_phone_number_id' => '123',
            'whatsapp_token' => 'token-secreto-da-meta',
            'whatsapp_display_phone' => '+55 11 98765-4321',
        ])->save();

        $content = $this->actingAs($user)->get(route('profile.export'))->assertOk()->getContent();

        $this->assertStringNotContainsString('refresh-secreto', $content);
        $this->assertStringNotContainsString('token-secreto-da-meta', $content);
        $this->assertStringContainsString('+55 11 98765-4321', $content);
    }

    // ── Excluir a conta ───────────────────────────────────────────────

    public function test_exclusao_da_conta_exige_a_senha(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from(route('profile.edit'))
            ->delete(route('profile.destroy'), ['delete_password' => 'senha-errada'])
            ->assertSessionHasErrorsIn('deleteAccount', 'delete_password');

        $this->assertModelExists($user);
        $this->assertAuthenticated();
    }

    public function test_exclusao_da_conta_apaga_clientes_sessoes_cobrancas_e_arquivos(): void
    {
        [$user, $active, $removed] = $this->profissionalComDados();
        $disk = Storage::disk(config('filesystems.uploads'));
        $disk->put("avatars/{$user->id}/foto.jpg", 'foto');
        $other = Client::factory()->create(['name' => 'Cliente de Outro Profissional']);

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['delete_password' => 'password'])
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertModelMissing($user);
        $this->assertDatabaseMissing('clients', ['id' => $active->id]);
        $this->assertDatabaseMissing('clients', ['id' => $removed->id]);
        $this->assertDatabaseMissing('client_sessions', ['client_id' => $active->id]);
        $this->assertDatabaseMissing('charges', ['user_id' => $user->id]);
        $this->assertSame([], $disk->allFiles("receipts/{$user->id}"));
        $disk->assertMissing("avatars/{$user->id}/foto.jpg");
        $this->assertModelExists($other);
    }

    public function test_conta_criada_pelo_google_confirma_a_exclusao_pelo_email(): void
    {
        $user = User::factory()->create(['email' => 'ana@teste.com', 'password' => null]);

        $this->actingAs($user)->from(route('profile.edit'))
            ->delete(route('profile.destroy'), ['delete_email' => 'outra@teste.com'])
            ->assertSessionHasErrorsIn('deleteAccount', 'delete_email');
        $this->assertModelExists($user);

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['delete_email' => ' Ana@Teste.com '])
            ->assertRedirect(route('login'));
        $this->assertModelMissing($user);
    }

    public function test_conta_demo_nao_pode_ser_excluida(): void
    {
        config(['demo.enabled' => true]);
        $user = User::factory()->create();

        $this->actingAs($user)->from(route('profile.edit'))
            ->delete(route('profile.destroy'), ['delete_password' => 'password']);

        $this->assertModelExists($user);
    }

    public function test_perfil_mostra_exportar_e_excluir(): void
    {
        $this->actingAs(User::factory()->create())->get(route('profile.edit'))->assertOk()
            ->assertSee('Seus dados')
            ->assertSee(route('profile.export'), false)
            ->assertSee('Excluir minha conta');
    }

    // ── Dados de um cliente ───────────────────────────────────────────

    public function test_exportacao_de_um_cliente(): void
    {
        [$user, $active, $removed] = $this->profissionalComDados();

        $data = $this->actingAs($user)->get(route('clients.export', $active))->assertOk()->json();
        $this->assertSame('Ana Beatriz Souza', $data['cliente']['nome']);
        $this->assertSame('Anotação do cliente ativo', $data['cliente']['anotacoes']);
        $this->assertCount(1, $data['cliente']['sessoes']);

        // Cliente removido também pode ser exportado, a pedido do titular.
        $this->actingAs($user)->get(route('clients.export', $removed))->assertOk()
            ->assertJsonPath('cliente.nome', 'Bruno Removido');
    }

    public function test_nao_exporta_cliente_de_outro_profissional(): void
    {
        $client = Client::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('clients.export', $client))
            ->assertForbidden();
    }

    public function test_exclusao_definitiva_apaga_cliente_sessoes_cobrancas_e_comprovante(): void
    {
        [$user, $active, $removed] = $this->profissionalComDados();
        $receipt = $active->charges()->first()->receipt_path;

        $this->actingAs($user)->delete(route('clients.purge', $active))
            ->assertRedirect(route('clients.index'))
            ->assertSessionHas('status', 'Os dados de Ana Beatriz Souza foram excluídos definitivamente.');

        $this->assertDatabaseMissing('clients', ['id' => $active->id]);
        $this->assertDatabaseMissing('client_sessions', ['client_id' => $active->id]);
        $this->assertDatabaseMissing('charges', ['client_id' => $active->id]);
        Storage::disk(config('filesystems.uploads'))->assertMissing($receipt);

        // O outro cliente do profissional continua intacto.
        $this->assertSoftDeleted($removed);
        $this->assertDatabaseHas('charges', ['client_id' => $removed->id]);
    }

    public function test_exclusao_definitiva_funciona_para_cliente_ja_removido(): void
    {
        [$user, , $removed] = $this->profissionalComDados();

        $this->actingAs($user)->delete(route('clients.purge', $removed))->assertRedirect(route('clients.index'));

        $this->assertDatabaseMissing('clients', ['id' => $removed->id]);
    }

    public function test_exclusao_definitiva_tira_os_eventos_do_google_agenda(): void
    {
        Queue::fake();
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'segredo']);

        $user = User::factory()->create();
        $user->forceFill(['google_refresh_token' => 'refresh'])->save();
        $client = Client::factory()->for($user)->create();
        ClientSession::factory()->for($client)->create(['google_event_id' => 'evt-1']);
        ClientSession::factory()->for($client)->create(['google_event_id' => null]);

        $this->actingAs($user)->delete(route('clients.purge', $client));

        Queue::assertPushed(RemoveGoogleCalendarEvents::class, fn ($job) => $job->eventIds === ['evt-1']
            && $job->user->is($user));
    }

    public function test_nao_exclui_cliente_de_outro_profissional(): void
    {
        $client = Client::factory()->create();

        $this->actingAs(User::factory()->create())
            ->delete(route('clients.purge', $client))
            ->assertForbidden();

        $this->assertModelExists($client);
    }

    public function test_filtro_removidos_mostra_so_os_clientes_removidos(): void
    {
        [$user] = $this->profissionalComDados();

        $this->actingAs($user)->get(route('clients.index', ['situation' => 'removed']))->assertOk()
            ->assertSee('Bruno Removido')
            ->assertSee('Removido em')
            ->assertDontSee('Ana Beatriz Souza');

        $this->actingAs($user)->get(route('clients.index'))->assertOk()
            ->assertSee('Ana Beatriz Souza')
            ->assertDontSee('Bruno Removido');
    }

    public function test_ficha_do_cliente_tem_exportar_e_excluir(): void
    {
        [$user, $active] = $this->profissionalComDados();

        $this->actingAs($user)->get(route('clients.show', $active))->assertOk()
            ->assertSee(route('clients.export', $active), false)
            ->assertSee(route('clients.purge', $active), false)
            // O rótulo não pode herdar variáveis da ficha (ex.: $label dos laços).
            ->assertSee('">Excluir definitivamente</button>', false);
    }

    // ── Retenção ──────────────────────────────────────────────────────

    public function test_limpeza_apaga_os_clientes_removidos_ha_mais_tempo_que_a_retencao(): void
    {
        config(['legal.retention.removed_clients_days' => 30]);
        [$user, $active, $old] = $this->profissionalComDados();
        $receipt = $old->charges()->first()->receipt_path;
        $old->forceFill(['deleted_at' => now()->subDays(40)])->saveQuietly();

        $recent = Client::factory()->for($user)->create();
        $recent->delete();

        $this->artisan('model:prune', ['--model' => [Client::class]])->assertSuccessful();

        $this->assertDatabaseMissing('clients', ['id' => $old->id]);
        $this->assertDatabaseMissing('charges', ['client_id' => $old->id]);
        Storage::disk(config('filesystems.uploads'))->assertMissing($receipt);
        $this->assertSoftDeleted($recent);
        $this->assertNotSoftDeleted($active);
    }

    public function test_retencao_zero_desliga_a_limpeza(): void
    {
        config(['legal.retention.removed_clients_days' => 0]);
        [, , $old] = $this->profissionalComDados();
        $old->forceFill(['deleted_at' => now()->subYears(10)])->saveQuietly();

        $this->artisan('model:prune', ['--model' => [Client::class]])->assertSuccessful();

        $this->assertSoftDeleted($old);
    }

    public function test_agendador_roda_as_limpezas_de_retencao(): void
    {
        // O withSchedule só registra as tarefas quando o Artisan inicia.
        $this->artisan('schedule:list')
            ->expectsOutputToContain('model:prune')
            ->expectsOutputToContain('queue:prune-failed --hours=168')
            ->expectsOutputToContain('auth:clear-resets')
            ->assertSuccessful();
    }

    // ── Fila e minimização ────────────────────────────────────────────

    public function test_mensagens_com_dados_pessoais_ficam_criptografadas_na_fila(): void
    {
        foreach ([SendWhatsappMessage::class, ClientChargeMail::class, SessionScheduledMail::class, ResetPasswordQueued::class, VerifyEmailQueued::class] as $class) {
            $this->assertContains(ShouldBeEncrypted::class, class_implements($class), $class);
        }
    }

    public function test_whatsapp_na_fila_do_banco_nao_fica_legivel(): void
    {
        config(['queue.default' => 'database']);
        $user = User::factory()->create();

        SendWhatsappMessage::dispatch($user, '5511987654321', 'cobranca_iwori', ['Ana Beatriz', 'R$ 200,00']);

        $payload = DB::table('jobs')->value('payload');
        $this->assertNotNull($payload);
        $this->assertStringNotContainsString('5511987654321', $payload);
        $this->assertStringNotContainsString('Ana Beatriz', $payload);
    }

    public function test_nome_curto_para_o_google_agenda(): void
    {
        $this->assertSame('Ana S.', (new Client(['name' => 'Ana Beatriz Souza']))->shortName());
        $this->assertSame('Maria', (new Client(['name' => 'Maria']))->shortName());
        $this->assertSame('João É.', (new Client(['name' => '  João   da   élida ']))->shortName());
    }
}
