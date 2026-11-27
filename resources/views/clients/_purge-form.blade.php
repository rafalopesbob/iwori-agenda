{{-- Exclusão definitiva do cliente (LGPD, art. 18, VI). Usado na lista e na ficha.
     Variáveis: $client e, opcional, $purgeLabel e $purgeClass. Nomes próprios porque o
     @include herda as variáveis da página (a ficha já usa $label nos seus laços). --}}
<form method="POST" action="{{ route('clients.purge', $client) }}" class="inline"
      onsubmit="return confirm(@js('Excluir definitivamente os dados de '.$client->name.'? Apaga o cadastro, as sessões, as cobranças, os comprovantes e os eventos no Google Agenda. Não dá para desfazer. Se o seu conselho profissional exige guardar registros, exporte os dados antes.'));">
    @csrf
    @method('DELETE')
    <button type="submit"
            class="{{ $purgeClass ?? 'inline-flex items-center min-h-10 px-2 font-medium text-danger-ink hover:underline cursor-pointer' }}">{{ $purgeLabel ?? 'Excluir definitivamente' }}</button>
</form>
