<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Leva à tela de aceite quem ainda não aceitou a versão vigente dos Termos de
 * Uso e da Política de Privacidade: contas criadas antes deles, contas criadas
 * pelo Google (que não passam pelo formulário de cadastro) e todas as contas
 * quando a versão muda.
 *
 * Sair, ler os documentos, exportar os dados e excluir a conta continuam
 * liberados: quem não concordar com os termos pode ir embora levando os dados.
 */
class EnsureTermsAccepted
{
    public const MESSAGE = 'Para continuar, leia e aceite os Termos de Uso e a Política de Privacidade.';

    /**
     * Rotas liberadas sem o aceite.
     *
     * @var array<int, string>
     */
    protected const ALLOWED_ROUTES = [
        'logout',
        'legal.*',
        'profile.export',
        'profile.destroy',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->hasAcceptedCurrentTerms() || $request->routeIs(...self::ALLOWED_ROUTES)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, self::MESSAGE);
        }

        // guest() guarda a página pedida para voltar a ela depois do aceite.
        return redirect()->guest(route('legal.accept'));
    }
}
