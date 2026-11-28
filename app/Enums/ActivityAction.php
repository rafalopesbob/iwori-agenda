<?php

namespace App\Enums;

/**
 * Ações registradas no histórico de atividade da conta (ActivityLog).
 */
enum ActivityAction: string
{
    case Login = 'login';
    case TermsAccepted = 'terms_accepted';
    case PasswordChanged = 'password_changed';
    case EmailChanged = 'email_changed';
    case AccountExported = 'account_exported';
    case AccountDeleted = 'account_deleted';
    case ClientExported = 'client_exported';
    case ClientRemoved = 'client_removed';
    case ClientPurged = 'client_purged';
    case ReceiptViewed = 'receipt_viewed';
    case WhatsappOptOut = 'whatsapp_opt_out';

    /**
     * Rótulo em português para a tela de atividade.
     */
    public function label(): string
    {
        return match ($this) {
            self::Login => 'Entrou na conta',
            self::TermsAccepted => 'Aceitou os Termos e a Política de Privacidade',
            self::PasswordChanged => 'Trocou a senha',
            self::EmailChanged => 'Trocou o e-mail da conta',
            self::AccountExported => 'Exportou os dados da conta',
            self::AccountDeleted => 'Excluiu a conta',
            self::ClientExported => 'Exportou os dados de um cliente',
            self::ClientRemoved => 'Removeu um cliente',
            self::ClientPurged => 'Excluiu definitivamente um cliente',
            self::ReceiptViewed => 'Abriu um comprovante',
            self::WhatsappOptOut => 'Um cliente pediu para não receber cobranças por WhatsApp',
        };
    }
}
