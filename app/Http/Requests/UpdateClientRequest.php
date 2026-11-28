<?php

namespace App\Http\Requests;

use App\Enums\BillingChannel;
use App\Enums\PaymentCycle;
use App\Enums\WhatsappOptInMethod;
use App\Rules\BrazilianMobilePhone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateClientRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('client'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // Menor de idade (LGPD, art. 14): o responsável legal é obrigatório.
            'is_minor' => ['boolean'],
            'guardian_name' => ['nullable', 'string', 'max:255', 'required_if_accepted:is_minor'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20', Rule::when($this->sendsWhatsapp(), ['required', new BrazilianMobilePhone])],
            'session_value' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'active' => ['boolean'],
            'payment_cycle' => ['required', Rule::enum(PaymentCycle::class)],
            'payment_day' => ['nullable', 'required_if:payment_cycle,monthly', 'integer', 'min:1', 'max:31'],
            'payment_interval_days' => ['nullable', 'required_if:payment_cycle,interval', 'integer', 'min:1', 'max:365'],
            'billing_channel' => ['required', Rule::enum(BillingChannel::class)],
            'whatsapp_opt_in' => ['boolean', Rule::when($this->sendsWhatsapp(), ['accepted'])],
            // Prova da autorização: obrigatória ao autorizar agora. Autorizações
            // anteriores a este campo seguem valendo sem ela.
            'whatsapp_opt_in_method' => [
                'nullable',
                Rule::enum(WhatsappOptInMethod::class),
                Rule::requiredIf(fn () => $this->boolean('whatsapp_opt_in') && $this->route('client')?->whatsapp_opt_in_at === null),
            ],
        ];
    }

    /**
     * O canal escolhido envia cobranças por WhatsApp?
     */
    protected function sendsWhatsapp(): bool
    {
        return BillingChannel::tryFrom((string) $this->input('billing_channel'))?->sendsWhatsapp() ?? false;
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'active' => $this->boolean('active'),
            'is_minor' => $this->boolean('is_minor'),
            // Sem a marcação de menor, não guarda nome de responsável.
            'guardian_name' => $this->boolean('is_minor') ? $this->input('guardian_name') : null,
            'whatsapp_opt_in' => $this->boolean('whatsapp_opt_in'),
        ]);
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.required' => 'Informe o celular para cobrar por WhatsApp.',
            'whatsapp_opt_in.accepted' => 'Confirme que o cliente autorizou receber cobranças por WhatsApp.',
            'whatsapp_opt_in_method.required' => 'Informe como o cliente autorizou receber cobranças por WhatsApp.',
            'guardian_name.required_if_accepted' => 'Informe o responsável legal do cliente menor de idade.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'guardian_name' => 'responsável legal',
            'payment_cycle' => 'ciclo de pagamento',
            'payment_day' => 'dia de pagamento',
            'payment_interval_days' => 'intervalo em dias',
            'billing_channel' => 'canal de cobrança',
        ];
    }
}
