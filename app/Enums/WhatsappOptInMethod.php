<?php

namespace App\Enums;

/**
 * Como o cliente autorizou receber cobranças por WhatsApp. Fica gravado junto
 * com a data, como prova da autorização (LGPD, art. 8º, § 2º).
 */
enum WhatsappOptInMethod: string
{
    case InPerson = 'pessoalmente';
    case Written = 'por_escrito';
    case Document = 'documento';

    /**
     * Rótulo em português para o formulário e a ficha do cliente.
     */
    public function label(): string
    {
        return match ($this) {
            self::InPerson => 'Pessoalmente ou por telefone',
            self::Written => 'Por escrito (mensagem, e-mail ou WhatsApp)',
            self::Document => 'Em contrato ou ficha assinada',
        };
    }
}
