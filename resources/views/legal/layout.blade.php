{{-- Moldura das páginas de Termos e de Privacidade: texto corrido, legível no celular. --}}
@extends('layouts.app')

@section('content')
@php
    $controller = config('legal.controller');
    $contact = config('legal.contact_email');
    // Nome, CNPJ e endereço, só com o que estiver preenchido.
    $identification = collect([
        $controller['name'],
        $controller['document'] ? 'CNPJ '.$controller['document'] : null,
        $controller['address'],
    ])->filter()->implode(', ');
@endphp

<article class="max-w-3xl mx-auto bg-white rounded-2xl border border-line p-6 sm:p-10 text-[15px] leading-relaxed text-ink/90
                [&_h2]:mt-10 [&_h2]:mb-3 [&_h2]:text-xl [&_h2]:font-semibold [&_h2]:tracking-tight [&_h2]:text-ink
                [&_h3]:mt-6 [&_h3]:mb-1 [&_h3]:font-semibold [&_h3]:text-ink
                [&_p]:mt-3 [&_ul]:mt-3 [&_ul]:list-disc [&_ul]:pl-5 [&_ul]:space-y-1.5
                [&_a]:font-medium [&_a]:text-brand [&_a]:underline [&_strong]:font-semibold [&_strong]:text-ink
                [&_table]:w-full [&_table]:min-w-[36rem] [&_table]:text-sm
                [&_th]:py-2 [&_th]:pr-4 [&_th]:text-left [&_th]:font-medium [&_th]:text-muted [&_th]:border-b [&_th]:border-line
                [&_td]:py-2.5 [&_td]:pr-4 [&_td]:align-top [&_td]:border-b [&_td]:border-line">
    <h1 class="text-3xl font-semibold tracking-tight text-ink">@yield('legal_title')</h1>
    <p class="!mt-2 text-sm text-muted">Versão de {{ config('legal.updated_at') }}</p>

    @yield('legal')

    <h2>Contato</h2>
    <p>
        {{ $identification }}.
        @if ($contact)
            E-mail: <a href="mailto:{{ $contact }}">{{ $contact }}</a>. É por ele que você fala com o encarregado pelo
            tratamento de dados pessoais e exerce os seus direitos.
        @endif
    </p>

    <p class="!mt-10 border-t border-line pt-6 text-sm text-muted">
        @if (request()->routeIs('legal.terms'))
            Leia também a <a href="{{ route('legal.privacy') }}">Política de Privacidade</a>.
        @else
            Leia também os <a href="{{ route('legal.terms') }}">Termos de Uso</a>.
        @endif
    </p>
</article>
@endsection
