<x-mail::message>
# Sessão confirmada 🌿

{!! nl2br(e($renderedBody)) !!}

<x-mail::panel>
**Data:** {{ $session->scheduled_at->locale('pt_BR')->translatedFormat('l, d \d\e F \d\e Y') }}<br>
**Horário:** {{ $session->scheduled_at->format('H:i') }}<br>
**Duração:** {{ $session->duration_minutes }} minutos
</x-mail::panel>

Caso precise remarcar, entre em contato com {{ $professionalName }}.

Até lá!<br>
{{ config('app.name') }}

@if ($whatsappOptOutUrl ?? null)
<x-mail::subcopy>
Você também recebe as cobranças pelo WhatsApp. Para não receber mais por lá, [clique aqui]({{ $whatsappOptOutUrl }}).
</x-mail::subcopy>
@endif
</x-mail::message>
