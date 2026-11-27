{{-- Aceite dos Termos de Uso e da Política de Privacidade (cadastro e tela de aceite).
     Desmarcado por padrão: o aceite precisa ser um ato da pessoa. --}}
<div>
    <label class="flex items-start gap-3 min-h-11 py-1 text-[15px] text-ink">
        <input type="checkbox" name="terms" value="1" required @checked(old('terms'))
               class="mt-0.5 size-4 shrink-0 rounded border-line-strong accent-brand">
        <span>
            Li e aceito os
            <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener" class="font-medium text-brand underline">Termos de Uso</a>
            e a
            <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener" class="font-medium text-brand underline">Política de Privacidade</a>,
            incluindo o acordo sobre os dados dos meus clientes.
        </span>
    </label>
    @error('terms')
        <p class="text-sm text-danger-ink mt-1.5">{{ $message }}</p>
    @enderror
</div>
