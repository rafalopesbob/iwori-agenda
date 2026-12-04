<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Adiciona headers de segurança a todas as respostas HTTP.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // HSTS somente sob HTTPS, para não travar o ambiente local em http.
        if ($request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Com o Vite em modo dev (npm run dev), os arquivos vêm de outra porta e
        // por websocket: a CSP ficaria no caminho. Em produção sempre vale.
        if (! Vite::isRunningHot()) {
            $response->headers->set('Content-Security-Policy', self::contentSecurityPolicy(
                metaSdk: $request->routeIs('whatsapp.edit'),
            ));
        }

        return $response;
    }

    /**
     * Content Security Policy (defesa em profundidade, LGPD art. 46).
     *
     * Tudo só do próprio app: scripts, estilos, imagens, fontes e conexões, o
     * que impede um script injetado de carregar código de fora ou mandar dados
     * para fora. Formulários só para o app e para o WhatsApp (os botões
     * "WhatsApp" redirecionam para wa.me). Nenhum site pode embutir o app.
     *
     * 'unsafe-inline' e 'unsafe-eval' ficam em script-src porque o Alpine.js
     * avalia as expressões das telas e há confirmações inline (onsubmit); o
     * build CSP do Alpine permitiria tirá-los, mas exige reescrever as telas.
     *
     * Só na tela WhatsApp ($metaSdk) entram os endereços da Meta: o botão
     * "Conectar com a Meta" carrega o SDK do Facebook, que conversa com a
     * janela de login da Meta.
     */
    public static function contentSecurityPolicy(bool $metaSdk = false): string
    {
        $facebook = $metaSdk ? ' https://*.facebook.com' : '';

        return implode('; ', array_filter([
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval'".($metaSdk ? ' https://connect.facebook.net' : ''),
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:".$facebook,
            "font-src 'self' data:",
            "connect-src 'self'".$facebook,
            $metaSdk ? 'frame-src https://*.facebook.com' : null,
            "form-action 'self' https://wa.me https://api.whatsapp.com",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "object-src 'none'",
        ]));
    }
}
