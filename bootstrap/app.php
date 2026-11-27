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

        // Ambiente de demonstração: a conta demo volta ao estado inicial todo dia.
        if (config('demo.enabled')) {
            $schedule->command('demo:reset')->dailyAt(config('demo.reset_at'))->timezone('America/Sao_Paulo');
        }
    })
    ->withMiddleware(function (Middleware $middleware): void {
        // Na nuvem (ex.: Render) o app fica atrás de um load balancer: confiar nos
        // headers X-Forwarded-* dá o IP real ao throttle de login e detecta o HTTPS.
        $middleware->trustProxies(at: '*');

        $middleware->append(SecurityHeaders::class);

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
