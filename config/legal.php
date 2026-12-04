<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Versão dos Termos de Uso e da Política de Privacidade
    |--------------------------------------------------------------------------
    |
    | Fica no código, e não no .env, porque acompanha o texto das páginas em
    | resources/views/legal. Ao mudar o texto de forma relevante, troque a
    | versão (e a data abaixo): no próximo acesso, cada profissional precisa
    | aceitar de novo (middleware EnsureTermsAccepted).
    |
    */

    'version' => '2026-12-04',

    'updated_at' => '04/12/2026',

    /*
    |--------------------------------------------------------------------------
    | Quem responde pelo Agenda Iwori (controlador dos dados das contas)
    |--------------------------------------------------------------------------
    |
    | Aparece nas páginas de Termos e de Privacidade. O CNPJ e o endereço só
    | aparecem quando preenchidos.
    |
    */

    'controller' => [
        'name' => env('LEGAL_CONTROLLER_NAME', env('APP_NAME', 'Agenda Iwori')),
        'document' => env('LEGAL_CONTROLLER_DOCUMENT'),
        'address' => env('LEGAL_CONTROLLER_ADDRESS'),
    ],

    // Canal para os titulares exercerem os direitos da LGPD (art. 18) e falar
    // com o encarregado. Sem valor próprio, usa o remetente dos e-mails.
    'contact_email' => env('LEGAL_CONTACT_EMAIL', env('MAIL_FROM_ADDRESS')),

    /*
    |--------------------------------------------------------------------------
    | Retenção
    |--------------------------------------------------------------------------
    |
    | removed_clients_days: por quantos dias um cliente removido (com sessões,
    | cobranças e comprovantes) fica guardado antes de ser apagado de vez pelo
    | model:prune. O padrão de 5 anos acompanha o prazo mínimo de guarda de
    | registros de conselhos como o CFP e o prazo de cobrança de dívidas.
    | Zero desliga a exclusão automática.
    |
    | failed_jobs_hours: por quanto tempo as mensagens que falharam na fila
    | ficam guardadas para diagnóstico.
    |
    | activity_log_months: histórico de acessos e operações (ActivityLog). Os
    | 6 meses são o prazo de guarda dos registros de acesso do Marco Civil da
    | Internet (art. 15); não diminua sem falar com o jurídico.
    |
    | whatsapp_messages_months: cobranças enviadas por WhatsApp (com a
    | situação da entrega) e respostas dos clientes (WhatsappMessage).
    |
    */

    'retention' => [
        'removed_clients_days' => (int) env('LGPD_REMOVED_CLIENT_RETENTION_DAYS', 1825),
        'failed_jobs_hours' => (int) env('LGPD_FAILED_JOBS_RETENTION_HOURS', 168),
        'activity_log_months' => 6,
        'whatsapp_messages_months' => (int) env('LGPD_WHATSAPP_MESSAGES_RETENTION_MONTHS', 12),
    ],

];
