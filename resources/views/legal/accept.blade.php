@extends('layouts.app')

@section('title', 'Termos e privacidade — Agenda Iwori')

@section('content')
<div class="max-w-xl mx-auto bg-white rounded-2xl border border-line p-6 sm:p-8">
    <h1 class="text-2xl font-semibold tracking-tight text-ink">
        {{ $updated ? 'Atualizamos os Termos e a Política de Privacidade' : 'Termos de Uso e Política de Privacidade' }}
    </h1>
    <p class="text-[15px] text-muted mt-2">
        Para continuar usando o Agenda Iwori, leia e aceite os dois documentos. Em resumo:
    </p>

    <ul class="mt-4 space-y-2 text-[15px] text-ink/85 list-disc pl-5">
        <li>Os dados dos seus clientes são seus: você decide o que cadastrar, e nós só os tratamos para prestar o serviço.</li>
        <li>Nada é vendido nem usado para publicidade. Anotações e chaves de acesso ficam criptografadas.</li>
        <li>Os dados ficam em fornecedores fora do Brasil (hospedagem, banco, e-mail), listados na política.</li>
        <li>Você pode exportar tudo ou excluir a conta quando quiser, em Meu perfil → Seus dados.</li>
    </ul>

    <form method="POST" action="{{ route('legal.accept.store') }}" class="mt-6 space-y-5">
        @csrf

        @include('legal._accept-checkbox')

        <button type="submit" class="inline-flex w-full items-center justify-center gap-2 min-h-11 px-5 rounded-xl bg-brand hover:bg-brand-dark text-white text-sm font-semibold transition-colors">
            Aceitar e continuar
        </button>
    </form>

    <div class="mt-8 border-t border-line pt-6 space-y-3">
        <p class="text-sm font-semibold text-ink">Não concorda?</p>
        <p class="text-sm text-muted">Você pode levar os seus dados e excluir a conta.</p>
        <a href="{{ route('profile.export') }}"
           class="inline-flex items-center min-h-11 px-4 rounded-xl border border-line-strong bg-white hover:bg-canvas text-sm font-semibold transition-colors">Exportar meus dados</a>

        @include('profile._delete-account')

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="inline-flex items-center min-h-11 text-sm font-medium text-muted hover:text-ink hover:underline">Sair</button>
        </form>
    </div>
</div>
@endsection
