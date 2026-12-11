<?php

use App\Http\Middleware\DisabledInDemo;
use App\Http\Middleware\EnsureTermsAccepted;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        // Cobranças dos ciclos de pagamento que vencem no dia, em horário
        // comercial de Brasília (o app roda em UTC).
        $schedule->command('charges:dispatch')->dailyAt('09:00')->timezone('America/Sao_Paulo');

        // LGPD (retenção): apaga de vez os clientes removidos há mais tempo que
        // legal.retention.removed_clients_days (com sessões, cobranças e
        // comprovantes), as mensagens com falha guardadas na fila e os links de
        // redefinição de senha vencidos. Logo depois da cobrança, porque no
        // Render Free o app só está acordado nessa janela (DEPLOY.md, 4.7).
        $schedule->command('model:prune')->dailyAt('09:01')->timezone('America/Sao_Paulo');
        $schedule->command('queue:prune-failed', ['--hours' => config('legal.retention.failed_jobs_hours')])
            ->dailyAt('09:01')->timezone('America/Sao_Paulo');
        $schedule->command('auth:clear-resets')->dailyAt('09:01')->timezone('America/Sao_Paulo');

        // Acesso ao WhatsApp pelo botão da Meta vencendo em breve: avisa o profissional.
        $schedule->command('whatsapp:remind-expiry')->dailyAt('09:01')->timezone('America/Sao_Paulo');

        // Ambiente de demonstração: a conta demo volta ao estado inicial todo dia.
        if (config('demo.enabled')) {
            $schedule->command('demo:reset')->dailyAt(config('demo.reset_at'))->timezone('America/Sao_Paulo');
        }
    })
    ->withMiddleware(function (Middleware $middleware): void {
        // Na nuvem (ex.: Render) o app fica atrás de um load balancer: confiar nos
        // headers X-Forwarded-* dá o IP real ao throttle de login e ao histórico
        // de atividade, e detecta o HTTPS.
        //
        // No Render a cadeia é cliente → Cloudflare → load balancer → app. Confiamos
        // só em quem conecta direto no app (REMOTE_ADDR), nos saltos internos (redes
        // privadas) e nas faixas publicadas da Cloudflare (https://www.cloudflare.com/ips/).
        // O IP do cliente é o último da cadeia que não é proxy; um X-Forwarded-For
        // forjado pelo próprio cliente fica à esquerda e é ignorado (ActivityLogTest).
        // Não use '*': nesta versão do Laravel ele confia em qualquer IP, e aí o
        // cliente escolhe o próprio IP pelo header.
        $middleware->trustProxies(at: [
            'REMOTE_ADDR',
            '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', 'fc00::/7',
            '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
            '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
            '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
            '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
            '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
            '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
        ]);

        $middleware->append(SecurityHeaders::class);

        // A Meta não tem token CSRF: o webhook confere a assinatura dela.
        $middleware->validateCsrfTokens(except: ['webhooks/whatsapp']);

        $middleware->alias([
            'not-demo' => DisabledInDemo::class,
            'terms' => EnsureTermsAccepted::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
