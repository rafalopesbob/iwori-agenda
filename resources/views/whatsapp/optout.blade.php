@extends('layouts.app')

@section('title', 'Cobranças por WhatsApp — Agenda Iwori')

@section('content')
<div class="max-w-md mx-auto bg-white rounded-2xl border border-line p-6 sm:p-8 mt-8">
    @if ($done)
        <h1 class="text-2xl font-semibold tracking-tight text-ink">Pronto</h1>
        <p class="text-[15px] text-muted mt-2">
            Você não vai mais receber cobranças de {{ $professional }} pelo WhatsApp. Os avisos continuam chegando
            por e-mail. Se mudar de ideia, é só falar com {{ $professional }}.
        </p>
    @else
        <h1 class="text-2xl font-semibold tracking-tight text-ink">Parar as cobranças por WhatsApp</h1>
        <p class="text-[15px] text-muted mt-2">
            Você recebe as cobranças de {{ $professional }} também pelo WhatsApp. Se preferir não receber mais por lá,
            confirme abaixo. Os avisos continuam chegando por e-mail.
        </p>

        <form method="POST" action="{{ $action }}" class="mt-6">
            @csrf
            <button type="submit" class="inline-flex w-full items-center justify-center min-h-11 px-5 rounded-xl bg-brand hover:bg-brand-dark text-white text-sm font-semibold transition-colors">
                Não quero mais receber por WhatsApp
            </button>
        </form>
    @endif

    <p class="mt-6 text-[13px] text-muted">
        Saiba como seus dados são tratados na <a href="{{ route('legal.privacy') }}" class="font-medium text-brand underline">Política de Privacidade</a>.
    </p>
</div>
@endsection
