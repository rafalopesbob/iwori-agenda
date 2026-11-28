<?php

namespace Tests\Feature;

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Charge;
use App\Models\Client;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Histórico de acessos e operações (LGPD, art. 37; Marco Civil, art. 15).
 */
class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME_WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';

    private function login(User $user, array $server = [], array $headers = []): void
    {
        $this->withServerVariables($server)
            ->withHeaders($headers + ['User-Agent' => self::CHROME_WINDOWS])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect();
    }

    public function test_entrar_fica_no_historico_com_ip_e_navegador(): void
    {
        $user = User::factory()->create();

        $this->login($user, ['REMOTE_ADDR' => '200.1.2.3']);

        $log = ActivityLog::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(ActivityAction::Login, $log->action);
        $this->assertSame('200.1.2.3', $log->ip_address);
        $this->assertSame('Chrome no Windows', $log->deviceLabel());
    }

    public function test_ip_forjado_no_x_forwarded_for_e_ignorado(): void
    {
        $user = User::factory()->create();

        // O load balancer (10.0.0.1) acrescenta o IP real (200.1.2.3) depois do
        // que o cliente mandou (6.6.6.6): vale o último antes do load balancer.
        $this->login($user, ['REMOTE_ADDR' => '10.0.0.1'], ['X-Forwarded-For' => '6.6.6.6, 200.1.2.3']);

        $this->assertSame('200.1.2.3', ActivityLog::where('user_id', $user->id)->value('ip_address'));
    }

    public function test_ip_real_atras_da_cloudflare_e_do_load_balancer_do_render(): void
    {
        $user = User::factory()->create();

        // Cliente forjou 6.6.6.6; a Cloudflare acrescentou o IP real (200.1.2.3);
        // o load balancer acrescentou a borda da Cloudflare (172.70.10.10) e
        // conecta no app pela rede interna (10.1.2.3).
        $this->login($user, ['REMOTE_ADDR' => '10.1.2.3'], ['X-Forwarded-For' => '6.6.6.6, 200.1.2.3, 172.70.10.10']);

        $this->assertSame('200.1.2.3', ActivityLog::where('user_id', $user->id)->value('ip_address'));
    }

    public function test_operacoes_com_dados_pessoais_ficam_no_historico(): void
    {
        $user = User::factory()->create();
        $removed = Client::factory()->for($user)->create();
        $purged = Client::factory()->for($user)->create();

        $this->actingAs($user)->get(route('profile.export'))->assertOk();
        $this->actingAs($user)->get(route('clients.export', $removed))->assertOk();
        $this->actingAs($user)->delete(route('clients.destroy', $removed));
        $this->actingAs($user)->delete(route('clients.purge', $purged));

        $logs = ActivityLog::where('user_id', $user->id)->orderBy('id')->get();
        $this->assertSame(
            [ActivityAction::AccountExported, ActivityAction::ClientExported, ActivityAction::ClientRemoved, ActivityAction::ClientPurged],
            $logs->pluck('action')->all(),
        );
        $this->assertSame(['client', $purged->id], [$logs->last()->subject_type, $logs->last()->subject_id]);
    }

    public function test_abrir_comprovante_fica_no_historico(): void
    {
        $disk = Storage::fake(config('filesystems.uploads'));
        $user = User::factory()->create();
        $disk->put("receipts/{$user->id}/r.pdf", 'pdf');
        $charge = Charge::factory()->for($user)->for(Client::factory()->for($user))->create(['receipt_path' => "receipts/{$user->id}/r.pdf"]);

        $this->actingAs($user)->get(route('charges.receipt', $charge))->assertOk();

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => ActivityAction::ReceiptViewed->value,
            'subject_type' => 'charge',
            'subject_id' => $charge->id,
        ]);
    }

    public function test_troca_de_senha_e_aceite_dos_termos_ficam_no_historico(): void
    {
        $user = User::factory()->withoutTermsAccepted()->create();

        $this->actingAs($user)->post(route('legal.accept.store'), ['terms' => '1']);
        $this->actingAs($user)->put(route('profile.password'), [
            'current_password' => 'password',
            'password' => 'Nova-Senha-Forte-456!',
            'password_confirmation' => 'Nova-Senha-Forte-456!',
        ])->assertSessionHasNoErrors();

        $this->assertSame(
            [ActivityAction::TermsAccepted, ActivityAction::PasswordChanged],
            ActivityLog::where('user_id', $user->id)->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_perfil_mostra_a_atividade_e_o_ip_deste_acesso(): void
    {
        $user = User::factory()->create();
        $this->login($user, ['REMOTE_ADDR' => '200.1.2.3']);

        $this->withServerVariables(['REMOTE_ADDR' => '200.1.2.3'])
            ->actingAs($user)->get(route('profile.edit'))->assertOk()
            ->assertSee('Atividade da conta')
            ->assertSee('Seu IP neste acesso')
            ->assertSee('Entrou na conta')
            ->assertSee('Chrome no Windows')
            ->assertSee('200.1.2.3');
    }

    public function test_historico_fica_depois_da_exclusao_da_conta_e_some_em_6_meses(): void
    {
        $user = User::factory()->create();
        $this->login($user);
        $userId = $user->id;

        $this->actingAs($user)->delete(route('profile.destroy'), ['delete_password' => 'password']);

        $this->assertModelMissing($user);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $userId, 'action' => ActivityAction::AccountDeleted->value]);

        ActivityLog::where('user_id', $userId)->where('action', ActivityAction::Login->value)
            ->update(['created_at' => now()->subMonths(7)]);

        $this->artisan('model:prune', ['--model' => [ActivityLog::class]])->assertSuccessful();

        $this->assertDatabaseMissing('activity_logs', ['user_id' => $userId, 'action' => ActivityAction::Login->value]);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $userId, 'action' => ActivityAction::AccountDeleted->value]);
    }

    public function test_exportacao_traz_a_atividade_da_conta(): void
    {
        $user = User::factory()->create();
        $this->login($user, ['REMOTE_ADDR' => '200.1.2.3']);

        $data = $this->actingAs($user)->get(route('profile.export'))->json();

        $this->assertContains('Entrou na conta', array_column($data['atividade_da_conta'], 'acao'));
        $this->assertContains('200.1.2.3', array_column($data['atividade_da_conta'], 'ip'));
    }

    public function test_demonstracao_nao_grava_historico(): void
    {
        config(['demo.enabled' => true]);

        app(ActivityLogger::class)->log(ActivityAction::Login, User::factory()->create());

        $this->assertSame(0, ActivityLog::count());
    }
}
