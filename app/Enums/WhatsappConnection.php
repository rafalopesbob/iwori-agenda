<?php

namespace App\Enums;

/**
 * Como o profissional conectou o WhatsApp dele ao Agenda Iwori.
 */
enum WhatsappConnection: string
{
    /**
     * Formulário com os IDs e o token de um app da Meta do próprio
     * profissional. O Iwori não recebe os avisos (webhooks) desse app.
     */
    case Manual = 'manual';

    /**
     * Botão "Conectar com a Meta" com um número novo, que passa a ser usado
     * só pela API: as respostas dos clientes chegam só no Iwori.
     */
    case Meta = 'meta';

    /**
     * Botão "Conectar com a Meta" com o número do app WhatsApp Business
     * (coexistência): o número continua no celular, e as respostas chegam lá.
     */
    case Coexistence = 'coexistencia';

    /**
     * Conectado pelo botão da Meta, com o app do Iwori: a Meta avisa o Iwori
     * (webhook) da situação dos envios e das respostas.
     */
    public function viaMeta(): bool
    {
        return $this !== self::Manual;
    }

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Conexão manual (IDs e token)',
            self::Meta => 'Conectado com a Meta',
            self::Coexistence => 'Conectado com a Meta, junto com o app WhatsApp Business',
        };
    }
}
