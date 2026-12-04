<?php

namespace App\Http\Controllers;

use App\Enums\ActivityAction;
use App\Enums\BillingChannel;
use App\Enums\SessionStatus;
use App\Enums\WhatsappOptInMethod;
use App\Http\Requests\StoreClientRequest;
use App\Http\Requests\UpdateClientRequest;
use App\Models\Client;
use App\Services\ActivityLogger;
use App\Services\ClientHistoryService;
use App\Services\PersonalDataEraser;
use App\Services\PersonalDataExporter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ClientController extends Controller
{
    /**
     * Lista os clientes do profissional autenticado.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Client::class);

        $search = trim((string) $request->query('q'));
        // "removed" lista os clientes removidos (soft delete), para exportar ou
        // excluir de vez os dados deles a pedido do titular.
        $situation = in_array($request->query('situation'), ['active', 'inactive', 'removed'], true)
            ? (string) $request->query('situation')
            : null;
        $channel = BillingChannel::tryFrom((string) $request->query('channel'));

        // Busca por nome, e-mail ou celular (o celular também só com os dígitos).
        $digits = preg_replace('/\D+/', '', $search);

        $clients = $request->user()
            ->clients()
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search, $digits) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like);

                if (strlen($digits) >= 4) {
                    $query->orWhereRaw(
                        "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', ''), '+', '') like ?",
                        ['%'.$digits.'%'],
                    );
                }
            }))
            ->when($situation === 'removed', fn ($query) => $query->onlyTrashed())
            ->when(in_array($situation, ['active', 'inactive'], true), fn ($query) => $query->where('active', $situation === 'active'))
            ->when($channel, fn ($query) => $query->where('billing_channel', $channel->value))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('clients.index', [
            'clients' => $clients,
            'search' => $search,
            'situation' => $situation,
            'channel' => $channel,
            'filtered' => $search !== '' || $situation !== null || $channel !== null,
        ]);
    }

    /**
     * Exibe o formulário de cadastro.
     */
    public function create(): View
    {
        $this->authorize('create', Client::class);

        return view('clients.create');
    }

    /**
     * Cadastra um novo cliente vinculado ao profissional autenticado.
     */
    public function store(StoreClientRequest $request): RedirectResponse
    {
        $request->user()->clients()
            ->make($request->safe()->except(['whatsapp_opt_in', 'whatsapp_opt_in_method']))
            ->setWhatsappOptIn($request->boolean('whatsapp_opt_in'), $this->optInMethod($request))
            ->save();

        return redirect()->route('clients.index')
            ->with('status', 'Cliente cadastrado com sucesso.');
    }

    /**
     * Exibe os dados de um cliente.
     */
    public function show(Request $request, Client $client, ClientHistoryService $history): View
    {
        $this->authorize('view', $client);

        // Filtro da lista de sessões por situação.
        $sessionStatus = SessionStatus::tryFrom((string) $request->query('situacao'));

        // Duas listas paginadas na mesma página: cada uma com o seu parâmetro
        // de página e voltando para a própria seção (âncora).
        $sessions = $client->sessions()
            ->when($sessionStatus, fn ($query) => $query->where('status', $sessionStatus->value))
            ->orderByDesc('scheduled_at')
            ->paginate(10, ['*'], 'sessoes')
            ->withQueryString()
            ->fragment('sessoes');

        $charges = $client->charges()
            ->latest('sent_at')
            ->paginate(10, ['*'], 'cobrancas')
            ->withQueryString()
            ->fragment('cobrancas');

        // Cobranças enviadas por WhatsApp (com a situação da entrega) e respostas.
        $whatsappMessages = $client->whatsappMessages()
            ->latest()
            ->limit(20)
            ->get();

        return view('clients.show', [
            'client' => $client,
            'summary' => $history->summary($client),
            'months' => $history->monthly($client),
            'sessions' => $sessions,
            'sessionStatus' => $sessionStatus,
            'charges' => $charges,
            'whatsappMessages' => $whatsappMessages,
        ]);
    }

    /**
     * Exibe o formulário de edição.
     */
    public function edit(Client $client): View
    {
        $this->authorize('update', $client);

        return view('clients.edit', compact('client'));
    }

    /**
     * Atualiza os dados do cliente.
     */
    public function update(UpdateClientRequest $request, Client $client): RedirectResponse
    {
        $client->fill($request->safe()->except(['whatsapp_opt_in', 'whatsapp_opt_in_method']))
            ->setWhatsappOptIn($request->boolean('whatsapp_opt_in'), $this->optInMethod($request))
            ->save();

        return redirect()->route('clients.index')
            ->with('status', 'Cliente atualizado com sucesso.');
    }

    /**
     * Remove o cliente (soft delete, preservando o histórico).
     */
    public function destroy(Client $client): RedirectResponse
    {
        $this->authorize('delete', $client);

        $client->delete();
        app(ActivityLogger::class)->log(ActivityAction::ClientRemoved, $client->user, $client);

        return redirect()->route('clients.index')
            ->with('status', 'Cliente removido com sucesso.');
    }

    /**
     * Baixa os dados do cliente em JSON, para atender a um pedido de acesso ou
     * portabilidade do próprio cliente (LGPD, art. 18, II e V). Vale também
     * para clientes removidos.
     */
    public function export(Client $client, PersonalDataExporter $exporter, ActivityLogger $activity): JsonResponse
    {
        $this->authorize('view', $client);

        $activity->log(ActivityAction::ClientExported, $client->user, $client);

        return response()->json(
            $exporter->forClient($client),
            200,
            [
                'Content-Disposition' => 'attachment; filename="'.$this->exportFilename($client).'"',
                'Cache-Control' => 'private, no-store',
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * Exclui de vez o cliente, com sessões, cobranças, comprovantes e os
     * eventos no Google Agenda (LGPD, art. 18, VI). Diferente do "Remover",
     * que preserva o histórico.
     */
    public function purge(Client $client, PersonalDataEraser $eraser, ActivityLogger $activity): RedirectResponse
    {
        $this->authorize('forceDelete', $client);

        $name = $client->name;
        // Antes de apagar: o histórico guarda só o número do cliente, nunca o nome.
        $activity->log(ActivityAction::ClientPurged, $client->user, $client);
        $eraser->eraseClient($client);

        return redirect()->route('clients.index')
            ->with('status', 'Os dados de '.$name.' foram excluídos definitivamente.');
    }

    /**
     * Como o cliente autorizou o WhatsApp, quando o formulário informou.
     */
    protected function optInMethod(FormRequest $request): ?WhatsappOptInMethod
    {
        return WhatsappOptInMethod::tryFrom((string) $request->validated('whatsapp_opt_in_method'));
    }

    /**
     * Nome do arquivo exportado: sem acentos nem espaços, para abrir em qualquer sistema.
     */
    protected function exportFilename(Client $client): string
    {
        return 'iwori-cliente-'.(Str::slug($client->name) ?: $client->id).'-'.now()->format('Y-m-d').'.json';
    }
}
