<?php

namespace App\Http\Controllers;

use App\Enums\ActivityAction;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Termos de Uso, Política de Privacidade e o aceite dos dois.
 */
class LegalController extends Controller
{
    /**
     * Termos de Uso (inclui o acordo de tratamento dos dados dos clientes).
     */
    public function terms(): View
    {
        return view('legal.terms');
    }

    /**
     * Política de Privacidade.
     */
    public function privacy(): View
    {
        return view('legal.privacy');
    }

    /**
     * Tela de aceite para quem ainda não aceitou a versão vigente.
     */
    public function showAccept(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->hasAcceptedCurrentTerms()) {
            return redirect()->intended(route('dashboard'));
        }

        return view('legal.accept', [
            // Já aceitou uma versão anterior: a tela fala em "atualização".
            'updated' => $user->terms_accepted_at !== null,
        ]);
    }

    /**
     * Registra o aceite e volta para a página que a pessoa tinha pedido.
     */
    public function accept(Request $request, ActivityLogger $activity): RedirectResponse
    {
        $request->validate(
            ['terms' => ['accepted']],
            ['terms.accepted' => 'Para continuar, marque que leu e aceita os Termos de Uso e a Política de Privacidade.'],
        );

        $request->user()->acceptTerms()->save();
        $activity->log(ActivityAction::TermsAccepted, $request->user());

        return redirect()->intended(route('dashboard'));
    }
}
