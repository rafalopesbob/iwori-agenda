<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Exclusão da conta: quem tem senha confirma com ela; quem entra só pelo
 * Google digita o e-mail da conta. Assim uma sessão esquecida aberta num
 * computador compartilhado não basta para apagar tudo.
 */
class DeleteAccountRequest extends FormRequest
{
    /**
     * Erros isolados no bloco de exclusão da tela de perfil.
     */
    protected $errorBag = 'deleteAccount';

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->user()->hasPassword()) {
            return [
                'delete_password' => ['required', 'string', 'current_password'],
            ];
        }

        return [
            'delete_email' => ['required', 'string', Rule::in([$this->user()->email])],
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('delete_email')) {
            $this->merge(['delete_email' => mb_strtolower(trim((string) $this->input('delete_email')))]);
        }
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'delete_email.in' => 'O e-mail não é o desta conta.',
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
            'delete_password' => 'senha',
            'delete_email' => 'e-mail',
        ];
    }
}
