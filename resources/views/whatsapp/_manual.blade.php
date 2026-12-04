{{-- Conexão manual: IDs e token de um app da Meta do próprio profissional. --}}
<div class="bg-white rounded-2xl border border-line p-6 sm:p-8">
    <h2 class="text-lg font-semibold tracking-tight text-ink">{{ $connected ? 'Dados da conexão' : 'Conectar o seu número' }}</h2>
    <p class="text-sm text-muted mt-1 mb-5">
        Os dados vêm do painel da Meta (veja o passo a passo abaixo). Ao salvar, o Agenda Iwori confere com a Meta
        qual é o número antes de conectar.
    </p>

    <form method="POST" action="{{ route('whatsapp.update') }}" class="space-y-5" autocomplete="off">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="whatsapp_phone_number_id" class="block text-sm font-medium text-ink mb-1.5">ID do número *</label>
                <input id="whatsapp_phone_number_id" name="whatsapp_phone_number_id" inputmode="numeric" required
                       value="{{ old('whatsapp_phone_number_id', $user->whatsapp_phone_number_id) }}" placeholder="Ex.: 123456789012345" class="{{ $input }}">
                <p class="text-[13px] text-muted mt-1.5">“Identificação do número de telefone” (Phone number ID).</p>
                @error('whatsapp_phone_number_id') <p class="text-sm text-danger-ink mt-1.5">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="whatsapp_business_account_id" class="block text-sm font-medium text-ink mb-1.5">ID da conta do WhatsApp Business *</label>
                <input id="whatsapp_business_account_id" name="whatsapp_business_account_id" inputmode="numeric" required
                       value="{{ old('whatsapp_business_account_id', $user->whatsapp_business_account_id) }}" placeholder="Ex.: 987654321098765" class="{{ $input }}">
                <p class="text-[13px] text-muted mt-1.5">“Identificação da conta do WhatsApp Business” (WABA ID).</p>
                @error('whatsapp_business_account_id') <p class="text-sm text-danger-ink mt-1.5">{{ $message }}</p> @enderror
            </div>
        </div>

        <div>
            <label for="whatsapp_token" class="block text-sm font-medium text-ink mb-1.5">Token de acesso {{ $user->whatsapp_token ? '' : '*' }}</label>
            {{-- O token salvo nunca volta para a tela. --}}
            <input id="whatsapp_token" name="whatsapp_token" type="password" autocomplete="new-password" @unless ($user->whatsapp_token) required @endunless
                   placeholder="{{ $user->whatsapp_token ? 'Token salvo. Deixe em branco para manter.' : 'Token permanente do usuário do sistema' }}" class="{{ $input }}">
            <p class="text-[13px] text-muted mt-1.5">Fica guardado criptografado e não aparece de novo nesta tela.</p>
            @error('whatsapp_token') <p class="text-sm text-danger-ink mt-1.5">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="whatsapp_template" class="block text-sm font-medium text-ink mb-1.5">Modelo de cobrança (opcional)</label>
            <input id="whatsapp_template" name="whatsapp_template" value="{{ old('whatsapp_template', $user->whatsapp_template) }}"
                   placeholder="{{ $manualTemplate }}" class="{{ $input }} font-mono">
            <p class="text-[13px] text-muted mt-1.5">
                Em branco, usamos o <span class="font-mono">{{ $manualTemplate }}</span>, que dá para criar por aqui depois de conectar.
                Se usar outro modelo seu, ele precisa estar em português e ter 3 variáveis, nesta ordem: cliente, valor e período.
            </p>
            @error('whatsapp_template') <p class="text-sm text-danger-ink mt-1.5">{{ $message }}</p> @enderror
        </div>

        <div class="flex flex-wrap items-center gap-3 pt-1">
            <button type="submit" @disabled(! $enabled)
                    class="inline-flex items-center justify-center min-h-11 px-5 rounded-xl bg-brand hover:bg-brand-dark text-white text-sm font-semibold transition-colors disabled:opacity-50">
                {{ $connected ? 'Salvar e conferir' : 'Conectar e conferir' }}
            </button>
        </div>
    </form>
</div>

<div class="bg-white rounded-2xl border border-line p-6 sm:p-8">
    <h2 class="text-lg font-semibold tracking-tight text-ink">Passo a passo na Meta</h2>

    <div class="mt-4 rounded-xl bg-warn-tint px-4 py-3 text-sm text-warn-ink">
        <strong class="font-semibold">Antes de começar:</strong> o número conectado por aqui passa a ser usado pela Meta
        e <strong class="font-semibold">deixa de funcionar no app do WhatsApp</strong> do celular. Use um número só para as
        cobranças (um chip do consultório, por exemplo).
        @if ($embeddedSignup)
            Para continuar usando o mesmo número no app WhatsApp Business, use o botão “Conectar com a Meta”.
        @else
            Para usar o mesmo número no app e no envio automático, vai existir o botão oficial “Conectar com a Meta”,
            que ainda não está disponível.
        @endif
    </div>

    <ol class="mt-5 space-y-4 text-sm text-ink list-decimal pl-5 marker:font-semibold marker:text-muted">
        <li>
            Crie (ou use) uma conta empresarial da Meta em
            <a href="https://business.facebook.com" target="_blank" rel="noopener" class="font-medium text-brand hover:underline">business.facebook.com</a>.
        </li>
        <li>
            Em <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener" class="font-medium text-brand hover:underline">developers.facebook.com/apps</a>,
            crie um app do tipo <em>Empresa</em> ligado a essa conta e adicione o produto <strong class="font-semibold">WhatsApp</strong>.
        </li>
        <li>
            No app, abra <strong class="font-semibold">WhatsApp → Configuração da API</strong>, adicione o seu número e confirme
            com o código que chega por SMS ou ligação.
        </li>
        <li>
            Na mesma tela, copie a <strong class="font-semibold">Identificação do número de telefone</strong> e a
            <strong class="font-semibold">Identificação da conta do WhatsApp Business</strong>.
        </li>
        <li>
            Gere um token que não expira: em <strong class="font-semibold">Configurações do negócio → Usuários do sistema</strong>,
            crie um usuário do sistema, dê a ele acesso ao app e à conta do WhatsApp e gere um token com as permissões
            <span class="font-mono text-[13px]">whatsapp_business_messaging</span> e
            <span class="font-mono text-[13px]">whatsapp_business_management</span>, com validade “Nunca”.
        </li>
        <li>
            Cadastre uma forma de pagamento na conta do WhatsApp Business. A Meta cobra as mensagens de cobrança direto
            de você, por mensagem enviada.
        </li>
        <li>Cole os dois IDs e o token no formulário acima e clique em <strong class="font-semibold">Conectar e conferir</strong>.</li>
        <li>
            Clique em <strong class="font-semibold">Criar o modelo de cobrança na Meta</strong> e aguarde a aprovação
            (costuma levar de minutos a algumas horas). O texto enviado para aprovação é:
            <span class="block mt-2 rounded-xl bg-canvas px-4 py-3 text-muted">{{ $manualTemplateBody }}</span>
            <span class="block mt-1 text-[13px] text-muted">({{ '{' }}{1}} é o nome do cliente, {{ '{' }}{2}} o valor e {{ '{' }}{3}} o período.)</span>
        </li>
        <li>
            Nos clientes que vão receber pelo WhatsApp: canal de cobrança “WhatsApp” ou “E-mail + WhatsApp”, celular
            preenchido e a autorização do cliente marcada.
        </li>
    </ol>
</div>
