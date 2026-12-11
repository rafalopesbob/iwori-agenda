@extends('layouts.app')

@section('title', 'WhatsApp — Agenda Iwori')

@php
    $input = 'w-full rounded-xl border border-line-strong bg-white px-3.5 py-2.5 text-[15px] text-ink placeholder:text-subtle focus:outline-none focus:border-accent focus:ring-2 focus:ring-accent/25';
    $viaMeta = $connection?->viaMeta() ?? false;
@endphp

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <div>
        <h1 class="text-3xl font-semibold tracking-tight text-ink">WhatsApp</h1>
        <p class="text-sm text-muted mt-1">
            Conecte o <strong class="font-semibold text-ink">seu</strong> número de WhatsApp: as cobranças automáticas
            saem dele para os clientes que autorizaram. Cada profissional conecta o próprio número.
        </p>
    </div>

    @if (session('status'))
        <div role="status" class="rounded-xl border border-accent/20 bg-accent-tint px-4 py-3 text-sm font-medium text-accent-ink">
            {{ session('status') }}
        </div>
    @endif

    @unless ($enabled)
        <div class="rounded-xl bg-warn-tint px-4 py-3 text-sm text-warn-ink">
            O envio automático por WhatsApp fica desligado no ambiente de demonstração.
        </div>
    @endunless

    @if (! $connected && $user->whatsapp_access_lost_at)
        <div role="alert" class="rounded-xl bg-warn-tint px-4 py-3 text-sm text-warn-ink">
            @if ($user->whatsapp_access_lost_reason === 'removed')
                O Agenda Iwori foi desconectado do seu WhatsApp na Meta em {{ $user->whatsapp_access_lost_at->timezone('America/Sao_Paulo')->format('d/m/Y') }}.
            @else
                A Meta encerrou o acesso do Agenda Iwori ao seu WhatsApp em {{ $user->whatsapp_access_lost_at->timezone('America/Sao_Paulo')->format('d/m/Y') }}:
                o acesso vence de tempos em tempos ou foi revogado na Meta.
            @endif
            Até você conectar de novo, as cobranças vão por e-mail.
        </div>
    @endif

    {{-- Situação --}}
    <div class="bg-white rounded-2xl border border-line p-6 sm:p-8">
        <div class="flex items-start gap-3">
            <span class="mt-1.5 size-2.5 rounded-full shrink-0 {{ $connected ? 'bg-accent' : 'bg-line-strong' }}"></span>
            <div class="min-w-0 flex-1">
                @if ($connected)
                    <h2 class="text-lg font-semibold tracking-tight text-ink">Conectado: {{ $user->whatsapp_display_phone }}</h2>
                    <p class="text-sm text-muted mt-1">
                        {{ $connection->label() }} ·
                        @if ($user->whatsapp_verified_name)
                            Nome na Meta: {{ $user->whatsapp_verified_name }} ·
                        @endif
                        conferido em {{ $user->whatsapp_connected_at?->format('d/m/Y H:i') }}.
                    </p>

                    @if ($connection === App\Enums\WhatsappConnection::Coexistence)
                        <p class="text-sm text-muted mt-2">
                            O número continua no app WhatsApp Business do seu celular, e as respostas dos clientes chegam lá.
                        </p>
                    @elseif ($connection === App\Enums\WhatsappConnection::Meta)
                        <p class="text-sm text-muted mt-2">
                            Este número é usado só pelo envio automático: as respostas dos clientes aparecem aqui, em
                            <a href="#respostas" class="font-medium text-brand hover:underline">Respostas recebidas</a>,
                            e na ficha de cada cliente, e você recebe um aviso por e-mail.
                        </p>
                    @endif

                    <div class="mt-4 rounded-xl bg-canvas px-4 py-3 text-sm">
                        <p class="font-medium text-ink">Modelo de cobrança: <span class="font-mono text-[13px]">{{ $user->whatsappTemplate() }}</span></p>
                        @switch($templateStatus)
                            @case('APPROVED')
                                <p class="mt-1 text-accent-ink">Aprovado pela Meta. As cobranças automáticas já podem sair.</p>
                                @break
                            @case('PENDING')
                            @case('IN_APPEAL')
                                <p class="mt-1 text-warn-ink">Em análise na Meta. Até a aprovação, as cobranças automáticas não saem pelo WhatsApp.</p>
                                @break
                            @case('REJECTED')
                            @case('DISABLED')
                            @case('PAUSED')
                                <p class="mt-1 text-danger-ink">A Meta recusou ou pausou este modelo. Veja o motivo no WhatsApp Manager e ajuste o texto por lá.</p>
                                @break
                            @case('missing')
                                <p class="mt-1 text-danger-ink">Este modelo não existe na sua conta do WhatsApp Business.</p>
                                @if ($user->whatsappTemplate() === $defaultTemplate)
                                    <form method="POST" action="{{ route('whatsapp.template') }}" class="mt-3">
                                        @csrf
                                        <button type="submit" class="inline-flex items-center justify-center min-h-11 px-4 rounded-xl bg-brand hover:bg-brand-dark text-white text-sm font-semibold transition-colors">
                                            Criar o modelo de cobrança na Meta
                                        </button>
                                    </form>
                                @endif
                                @break
                            @default
                                <p class="mt-1 text-muted">Não deu para consultar a situação do modelo agora. Tente recarregar a página.</p>
                        @endswitch
                    </div>

                    @if ($viaMeta && $user->whatsapp_token_expires_at)
                        @php($expiringSoon = $user->whatsapp_token_expires_at->lte(now()->addDays(App\Console\Commands\RemindWhatsappExpiry::DAYS_BEFORE)))
                        <p class="mt-4 rounded-xl px-4 py-3 text-sm {{ $expiringSoon ? 'bg-warn-tint text-warn-ink' : 'bg-canvas text-muted' }}">
                            A Meta dá este acesso com prazo: ele vence em
                            <strong class="font-semibold">{{ $user->whatsapp_token_expires_at->timezone('America/Sao_Paulo')->format('d/m/Y') }}</strong>.
                            Antes disso, conecte de novo pelo botão abaixo, com o mesmo número.
                            Você recebe um lembrete por e-mail {{ App\Console\Commands\RemindWhatsappExpiry::DAYS_BEFORE }} dias antes.
                        </p>
                    @endif

                    @if ($viaMeta)
                        <p class="mt-4 text-[13px] text-muted">
                            A Meta cobra cada cobrança enviada direto de você: cadastre uma forma de pagamento no
                            <a href="https://business.facebook.com/wa/manage/home/" target="_blank" rel="noopener" class="font-medium text-brand hover:underline">Gerenciador do WhatsApp</a>,
                            em Configurações de pagamento. As mensagens que você manda pelo celular continuam grátis.
                        </p>
                    @endif

                    <form method="POST" action="{{ route('whatsapp.destroy') }}" class="mt-4 border-t border-line pt-4"
                          onsubmit="return confirm('Desconectar o WhatsApp? As cobranças automáticas voltam a ir por e-mail.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="inline-flex items-center min-h-11 text-sm font-medium text-danger-ink hover:underline">Desconectar este número</button>
                    </form>
                @else
                    <h2 class="text-lg font-semibold tracking-tight text-ink">Ainda não conectado</h2>
                    <p class="text-sm text-muted mt-1">
                        Enquanto isso, as cobranças automáticas vão por e-mail, e os botões “WhatsApp” das cobranças e
                        das sessões abrem o WhatsApp do seu celular com a mensagem pronta.
                    </p>
                @endif
            </div>
        </div>
    </div>

    {{-- Conectar com a Meta (Embedded Signup) --}}
    @if ($embeddedSignup)
        <div class="bg-white rounded-2xl border border-line p-6 sm:p-8">
            <h2 class="text-lg font-semibold tracking-tight text-ink">{{ $connected ? 'Conectar de novo ou trocar o número' : 'Conectar com a Meta' }}</h2>
            <p class="text-sm text-muted mt-1">
                Uma janela da Meta abre: entre com o seu Facebook, escolha a empresa e o número. O Agenda Iwori faz o
                resto sozinho e já envia o modelo de cobrança para aprovação.
            </p>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div class="rounded-xl border border-line p-4">
                    <p class="text-sm font-semibold text-ink">Número do app WhatsApp Business</p>
                    <p class="text-[13px] text-muted mt-1">
                        Ele continua funcionando no celular, e as respostas dos clientes chegam lá. A Meta pede para
                        confirmar no app com um QR code (app atualizado).
                    </p>
                    <button type="button" data-meta-connect="coexistence" @disabled(! $enabled)
                            data-label="Conectar o WhatsApp Business"
                            class="mt-3 inline-flex items-center justify-center min-h-11 px-5 rounded-xl bg-brand hover:bg-brand-dark text-white text-sm font-semibold transition-colors disabled:opacity-60">
                        Conectar o WhatsApp Business
                    </button>
                </div>
                <div class="rounded-xl border border-line p-4">
                    <p class="text-sm font-semibold text-ink">Número novo, só para as cobranças</p>
                    <p class="text-[13px] text-muted mt-1">
                        Um número que não está em nenhum WhatsApp. Ele fica só com o envio automático, e as respostas
                        aparecem aqui no Agenda Iwori.
                    </p>
                    <button type="button" data-meta-connect="new" @disabled(! $enabled)
                            data-label="Conectar um número novo"
                            class="mt-3 inline-flex items-center justify-center min-h-11 px-5 rounded-xl border border-line-strong bg-white hover:bg-canvas text-sm font-semibold text-ink transition-colors disabled:opacity-60">
                        Conectar um número novo
                    </button>
                </div>
            </div>
            <p id="meta-connect-error" role="alert" hidden class="mt-3 rounded-xl bg-danger-tint px-4 py-3 text-sm text-danger-ink"></p>
        </div>

        <script>
            (() => {
                const buttons = [...document.querySelectorAll('[data-meta-connect]')];
                const errorBox = document.getElementById('meta-connect-error');
                const endpoint = @json(route('whatsapp.embedded'));
                const csrf = document.querySelector('meta[name="csrf-token"]').content;
                let button = buttons[0];
                let mode = null;
                let session = null;
                let code = null;
                let sending = false;
                let waitTimer = null;

                // Parâmetros da janela da Meta como o "Configurador de cadastro
                // incorporado" do app gera: versão 4 com as informações da sessão
                // (versão 3), que devolvem o número e a conta escolhidos. Com a
                // versão 5 a Meta não devolve essas informações para este app.
                const extrasFor = (mode) => mode === 'coexistence'
                    ? { setup: {}, featureType: 'whatsapp_business_app_onboarding', sessionInfoVersion: '3', version: 'v4' }
                    : { setup: {}, sessionInfoVersion: '3', version: 'v4' };

                const reset = () => {
                    buttons.forEach((each) => {
                        each.disabled = false;
                        each.textContent = each.dataset.label;
                    });
                };

                const fail = (message) => {
                    clearTimeout(waitTimer);
                    session = null;
                    code = null;
                    sending = false;
                    errorBox.textContent = message;
                    errorBox.hidden = false;
                    reset();
                };

                // O código (callback do login) e o número escolhido (evento da janela)
                // chegam separados, em qualquer ordem: envia quando os dois estiverem
                // aqui. Quem já tinha autorizado o app só confirma o vínculo, e a
                // janela não manda o número: aí vai só o código, e o servidor
                // descobre a conta e o número pelo token.
                const submit = async (withoutSession = false) => {
                    if (sending || ! code || (! session && ! withoutSession)) {
                        return;
                    }

                    clearTimeout(waitTimer);
                    sending = true;
                    button.textContent = 'Conferindo com a Meta…';

                    try {
                        const response = await fetch(endpoint, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ code, mode, ...(session || {}) }),
                        });
                        const body = await response.json().catch(() => ({}));

                        if (response.ok && body.redirect) {
                            window.location.assign(body.redirect);

                            return;
                        }

                        const firstError = body.errors ? Object.values(body.errors)[0]?.[0] : null;
                        fail(body.message && ! firstError ? body.message : (firstError || 'Não deu para conectar. Tente de novo.'));
                    } catch {
                        fail('Sem conexão com o Agenda Iwori. Confira a internet e tente de novo.');
                    }
                };

                window.addEventListener('message', (event) => {
                    if (! event.origin.endsWith('facebook.com')) {
                        return;
                    }

                    let data;
                    try {
                        data = typeof event.data === 'string' ? JSON.parse(event.data) : event.data;
                    } catch {
                        return;
                    }

                    if (! data || data.type !== 'WA_EMBEDDED_SIGNUP') {
                        return;
                    }

                    const info = data.data || {};

                    if (data.event === 'FINISH' || data.event === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING') {
                        session = {
                            phone_number_id: info.phone_number_id || '',
                            // Versão 5 usa messaging_account_ids no lugar do waba_id.
                            waba_id: info.waba_id || (info.messaging_account_ids || [])[0] || '',
                            coexistence: data.event === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING' || info.is_on_biz_app === true,
                        };
                        submit();
                    } else if (data.event === 'FINISH_ONLY_WABA') {
                        fail('A conta do WhatsApp foi criada, mas nenhum número foi escolhido. Clique de novo e adicione o número.');
                    } else if (data.event === 'CANCEL') {
                        fail('A conexão foi interrompida antes do fim. Clique de novo para continuar.');
                    } else if (data.event === 'ERROR') {
                        fail('A Meta informou um erro: ' + (info.error_message || 'tente de novo em alguns minutos.'));
                    }
                });

                window.fbAsyncInit = () => {
                    // Sem eventos de uso para a Meta (minimização): o SDK só abre a janela de login.
                    FB.init({ appId: @json($meta['appId']), autoLogAppEvents: false, xfbml: false, version: @json($meta['version']) });
                };

                const start = (clicked) => {
                    if (typeof FB === 'undefined') {
                        fail('A janela da Meta não carregou. Recarregue a página e tente de novo (bloqueadores de anúncio podem impedir).');

                        return;
                    }

                    button = clicked;
                    mode = clicked.dataset.metaConnect;
                    errorBox.hidden = true;
                    session = null;
                    code = null;
                    sending = false;
                    buttons.forEach((each) => { each.disabled = true; });
                    button.textContent = 'Continue na janela da Meta…';

                    FB.login((response) => {
                        if (response.authResponse && response.authResponse.code) {
                            code = response.authResponse.code;
                            submit();
                            // O evento com o número costuma chegar junto; sem ele em
                            // alguns segundos, segue só com o código (vale 5 minutos).
                            waitTimer = setTimeout(() => {
                                if (! session) {
                                    submit(true);
                                }
                            }, 3000);
                        } else if (! sending) {
                            fail('A conexão foi cancelada. Clique de novo quando quiser continuar.');
                        }
                    }, {
                        config_id: @json($meta['configId']),
                        response_type: 'code',
                        override_default_response_type: true,
                        extras: extrasFor(clicked.dataset.metaConnect),
                    });
                };

                buttons.forEach((each) => each.addEventListener('click', () => start(each)));
            })();
        </script>
        <script async defer crossorigin="anonymous" src="https://connect.facebook.net/pt_BR/sdk.js"></script>
    @endif

    {{-- Respostas recebidas (número usado só pela API) --}}
    @if ($connection === App\Enums\WhatsappConnection::Meta || $replies->isNotEmpty())
        <section id="respostas" class="bg-white rounded-2xl border border-line p-6 sm:p-8 scroll-mt-6" aria-labelledby="respostas_titulo">
            <h2 id="respostas_titulo" class="text-lg font-semibold tracking-tight text-ink">Respostas recebidas</h2>
            <p class="text-sm text-muted mt-1">As 10 mais recentes. A conversa completa de cada cliente fica na ficha dele.</p>

            @if ($replies->isEmpty())
                <p class="mt-4 text-sm text-muted">Nenhuma resposta ainda.</p>
            @else
                <ul class="mt-4 divide-y divide-line">
                    @foreach ($replies as $reply)
                        <li class="py-3">
                            <p class="text-sm font-medium text-ink">
                                @if ($reply->client)
                                    <a href="{{ route('clients.show', $reply->client) }}#whatsapp" class="text-brand hover:underline">{{ $reply->client->name }}</a>
                                @else
                                    +{{ $reply->contact_phone }} <span class="font-normal text-muted">(não está entre os seus clientes)</span>
                                @endif
                                <span class="font-normal text-muted tabular-nums">· {{ $reply->created_at->format('d/m/Y H:i') }}</span>
                            </p>
                            <p class="text-sm text-muted mt-0.5 break-words">{{ $reply->body ?? '['.$reply->typeLabel().']' }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    {{-- Conexão manual --}}
    @if ($embeddedSignup)
        <details class="group space-y-6" @if ($connection === App\Enums\WhatsappConnection::Manual || $errors->any()) open @endif>
            <summary class="cursor-pointer list-none text-sm font-medium text-brand hover:underline">
                Conexão manual (avançado): IDs e token de um app da Meta seu
            </summary>
            <div class="mt-6 space-y-6">
                @include('whatsapp._manual')
            </div>
        </details>
    @else
        @include('whatsapp._manual')
    @endif
</div>
@endsection
