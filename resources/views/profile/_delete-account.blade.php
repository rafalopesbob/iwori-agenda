{{-- Exclusão da conta (LGPD, art. 18, VI). Fica fechado até a pessoa abrir.
     Quem tem senha confirma com ela; quem entra só pelo Google digita o e-mail. --}}
@php $user = auth()->user(); @endphp

@if (config('demo.enabled'))
    <p class="text-sm text-muted">A conta de demonstração não pode ser excluída.</p>
@else
    <details class="group rounded-xl border border-danger/30 open:bg-danger-tint/40" @if ($errors->deleteAccount->any()) open @endif>
        <summary class="flex items-center min-h-11 px-4 cursor-pointer text-sm font-semibold text-danger-ink">Excluir minha conta</summary>

        <form method="POST" action="{{ route('profile.destroy') }}" class="px-4 pb-4 space-y-4"
              onsubmit="return confirm('Excluir a conta e todos os dados dos seus clientes? Não dá para desfazer.');">
            @csrf
            @method('DELETE')

            <p class="text-sm text-ink/85">
                Apaga na hora a sua conta, os clientes, as sessões, as cobranças, os comprovantes, a foto e os textos das
                mensagens. <strong class="font-semibold">Não dá para desfazer.</strong> Exporte seus dados antes, se quiser guardar uma cópia.
                Os eventos já criados no seu Google Agenda continuam lá.
            </p>

            @if ($user->hasPassword())
                <div>
                    <label for="delete_password" class="block text-sm font-medium text-ink mb-1.5">Confirme sua senha *</label>
                    <x-password-input id="delete_password" name="delete_password" required autocomplete="current-password" />
                    @error('delete_password', 'deleteAccount')
                        <p class="text-sm text-danger-ink mt-1.5">{{ $message }}</p>
                    @enderror
                </div>
            @else
                <div>
                    <label for="delete_email" class="block text-sm font-medium text-ink mb-1.5">Digite o e-mail da conta ({{ $user->email }}) *</label>
                    <input id="delete_email" type="email" name="delete_email" required autocomplete="off"
                           class="w-full rounded-xl border border-line-strong bg-white px-3.5 py-2.5 text-[15px] text-ink focus:outline-none focus:border-accent focus:ring-2 focus:ring-accent/25">
                    @error('delete_email', 'deleteAccount')
                        <p class="text-sm text-danger-ink mt-1.5">{{ $message }}</p>
                    @enderror
                </div>
            @endif

            <button type="submit" class="inline-flex items-center justify-center min-h-11 px-5 rounded-xl bg-danger-ink hover:opacity-90 text-white text-sm font-semibold transition-opacity">
                Excluir conta e dados
            </button>
        </form>
    </details>
@endif
