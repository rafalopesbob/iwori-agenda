<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        // Fuso dos horários das sessões ao criar os eventos no Google.
        'timezone' => env('GOOGLE_CALENDAR_TIMEZONE', 'America/Sao_Paulo'),
        // Enquanto o app não passa pela verificação do Google, a tela de
        // consentimento mostra um aviso; a página de ajuda explica como seguir.
        'verified' => (bool) env('GOOGLE_APP_VERIFIED', false),
    ],

    // WhatsApp Cloud API (Meta). Não há número do sistema: cada profissional
    // conecta o próprio WhatsApp na tela WhatsApp (credenciais no cadastro dele).
    'whatsapp' => [
        // Desligado no ambiente de demonstração (AppServiceProvider).
        'enabled' => (bool) env('WHATSAPP_ENABLED', true),
        // A Meta desliga cada versão da Graph API cerca de dois anos depois
        // da seguinte: atualize aqui quando ela anunciar o fim da versão em uso.
        'api_version' => env('WHATSAPP_API_VERSION', 'v25.0'),

        // Botão "Conectar com a Meta" (Embedded Signup), com o app do Iwori
        // como Tech Provider. O ID do app e o da configuração do login são
        // públicos (vão na página para o SDK da Meta), então o padrão já é o
        // do app do Iwori. Só a chave secreta fica no servidor: sem ela, a
        // tela oferece apenas a conexão manual.
        'app_id' => env('META_APP_ID', '1570581494964067'),
        'app_secret' => env('META_APP_SECRET'),
        'config_id' => env('META_CONFIG_ID', '4481711178759584'),

        // Avisos da Meta (webhook) em /webhooks/whatsapp: a Meta repete este
        // token só ao cadastrar o endereço. Não protege os avisos em si, que
        // valem apenas com a assinatura feita com a chave secreta do app
        // (WhatsAppService::hasValidSignature); por isso pode ter um padrão.
        'webhook_verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN', 'agenda-iwori-whatsapp-webhook'),
    ],

];
