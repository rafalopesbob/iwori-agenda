# LGPD no Iwori Agenda

Registro do que o app trata, de onde vem cada proteção e o que ainda falta. Serve de base para o relatório de impacto (RIPD) e para a revisão jurídica. Os textos públicos ficam em [resources/views/legal](../resources/views/legal), e a versão deles em [config/legal.php](../config/legal.php).

> Não é parecer jurídico. Os Termos e a Política foram escritos a partir do código e precisam ser revisados por um advogado antes de valer para clientes pagantes.

## 1. Papéis

| Dados | Quem decide (controlador) | Papel do Iwori |
|---|---|---|
| Conta do profissional | Iwori | Controlador |
| Clientes, sessões, cobranças e anotações | O profissional | Operador (acordo na seção 4 dos Termos de Uso) |

O app atende atendimento clínico (psicologia, terapias). A agenda e as anotações podem revelar dados de saúde, que são **sensíveis** (art. 11).

## 2. Inventário

| Titular | Dados | Onde | Proteção |
|---|---|---|---|
| Profissional | nome, e-mail, senha, foto, `google_id`, e-mail para respostas, aceite dos termos | `users`, disco de uploads (`avatars/{id}`) | senha com hash; foto privada |
| Profissional | tokens do Google e do WhatsApp, PIN do número registrado pelo Iwori | `users` | criptografados (`APP_KEY`) |
| Profissional | IP e navegador | `sessions` | apagados pela coleta de lixo da sessão |
| Cliente | nome, e-mail, celular, valor e ciclo de pagamento, canal de cobrança, autorização do WhatsApp | `clients` | isolamento por profissional (policies) |
| Cliente | anotações | `clients.notes`, `client_sessions.notes`, `charges.notes` | criptografadas (`APP_KEY`) |
| Cliente | sessões (data, presença, falta, valor) e cobranças | `client_sessions`, `charges` | isolamento por profissional |
| Cliente | comprovantes de pagamento | disco de uploads (`receipts/{user_id}`) | privados, só o dono baixa |
| Cliente | nome, celular e valores dentro das mensagens na fila | `jobs`, `failed_jobs` | payload criptografado (`ShouldBeEncrypted`) |
| Cliente | cobranças enviadas por WhatsApp (situação da entrega) e, nos números só da API, as respostas recebidas pelo webhook | `whatsapp_messages` | texto criptografado (`APP_KEY`); na coexistência nada das conversas é guardado; apagadas em 12 meses (`LGPD_WHATSAPP_MESSAGES_RETENTION_MONTHS`) ou com o cliente |

## 3. Fornecedores e transferência internacional

| Fornecedor | Uso | Dados | País |
|---|---|---|---|
| Render | hospedagem | todos | EUA |
| TiDB Cloud (PingCAP) na AWS | banco | todos | EUA (us-east-1) |
| Cloudflare R2 | arquivos | fotos e comprovantes | global |
| Brevo | e-mail | destinatário e conteúdo | França |
| Google | login e Google Agenda (opcional) | primeiro nome e inicial do cliente, horário | EUA |
| Meta | WhatsApp automático (opcional, conta do profissional); com o botão "Conectar com a Meta", o Iwori atua como *Tech Provider* e recebe os avisos (webhook) de entrega e das respostas | celular, nome, valor | EUA |
| Have I Been Pwned | senha vazada | 5 caracteres do hash, sem dado pessoal | global |

Toda transferência sai do Brasil (art. 33). A Política diz que ela se apoia nas cláusulas contratuais dos fornecedores: **isso precisa ser verdade antes de publicar** (seção 5).

## 4. O que o app faz

| Exigência | Onde |
|---|---|
| Transparência (arts. 6º e 9º) | `/termos` e `/privacidade`, com links no cadastro, no rodapé e no perfil |
| Prova do aceite (art. 8º) | `users.terms_version` e `users.terms_accepted_at`; [EnsureTermsAccepted](../app/Http/Middleware/EnsureTermsAccepted.php) pede novo aceite quando `legal.version` muda e para contas criadas pelo Google |
| Acesso e portabilidade (art. 18, II e V) | Meu perfil → Seus dados → Exportar (JSON); ficha do cliente → Exportar dados ([PersonalDataExporter](../app/Services/PersonalDataExporter.php)) |
| Eliminação (art. 18, VI) | Excluir minha conta; Excluir definitivamente o cliente, também na lista em Situação → Removidos ([PersonalDataEraser](../app/Services/PersonalDataEraser.php)) |
| Retenção (art. 16) | `model:prune` apaga clientes removidos há mais de `LGPD_REMOVED_CLIENT_RETENTION_DAYS` (padrão 5 anos) e mensagens de WhatsApp com mais de `LGPD_WHATSAPP_MESSAGES_RETENTION_MONTHS` (padrão 12 meses); `queue:prune-failed` e `auth:clear-resets` diários ([bootstrap/app.php](../bootstrap/app.php)) |
| Minimização no WhatsApp | na coexistência (número que continua no app WhatsApp Business) o Iwori pede a sincronização exigida pela Meta, mas não assina os avisos de histórico e não guarda conversas; das respostas recebidas guarda só o texto, sem baixar fotos, áudios ou arquivos; o e-mail que avisa o profissional não leva o texto ([WhatsAppWebhookHandler](../app/Services/WhatsAppWebhookHandler.php)) |
| Minimização | Google Agenda recebe "Sessão — Ana S.", sem nome completo, anotações ou valores, numa agenda própria ("Agenda Iwori") com a permissão mínima `calendar.app.created`: o app não enxerga as outras agendas. Conexões antigas (`calendar.events`, agenda principal) recebem aviso no perfil para reconectar |
| Registro das operações (art. 37) e de acesso (Marco Civil, art. 15) | tabela `activity_logs` ([ActivityLogger](../app/Services/ActivityLogger.php)): entradas na conta, aceite dos termos, troca de senha e e-mail, exportações, remoção e exclusão de cliente, abertura de comprovante e pedido do cliente para sair do WhatsApp, com data, hora, IP e navegador. Fica 6 meses, inclusive após a exclusão da conta, e o profissional vê em Meu perfil → Atividade da conta. Não grava na demonstração |
| Prova e revogação do consentimento do WhatsApp (arts. 8º e 18, IX) | o profissional informa como o cliente autorizou (`clients.whatsapp_opt_in_method`); os e-mails ao cliente levam um link assinado para ele sair sozinho (`whatsapp_opt_out_at`), e a cobrança segue por e-mail |
| Segurança (art. 46) | criptografia das anotações, tokens e fila; HTTPS, HSTS, TLS no banco; isolamento por profissional; CSP que só deixa carregar e enviar dados para o próprio app ([SecurityHeaders](../app/Http/Middleware/SecurityHeaders.php)); troca da `APP_KEY` sem perder dados (`php artisan data:reencrypt`, [DEPLOY.md](../DEPLOY.md) passo 4.8) |
| Minimização nos logs | o link de "esqueci minha senha" leva o e-mail depois do `#`, que o navegador não envia ao servidor: não fica nos logs de acesso |
| Crianças e adolescentes (art. 14) | o cliente pode ser marcado como menor de idade, com o responsável legal obrigatório (`clients.is_minor`, `clients.guardian_name`); o formulário orienta a usar os contatos do responsável |
| Resposta a incidentes (art. 48) | [docs/INCIDENTES.md](INCIDENTES.md) |

Para mudar os textos: edite as views em `resources/views/legal`, troque `version` e `updated_at` em `config/legal.php` e faça o deploy. No próximo acesso, todos aceitam a nova versão.

## 5. Pendências fora do código

1. **Contratos com os fornecedores:** aceitar o DPA (acordo de tratamento de dados) de Render, PingCAP (TiDB Cloud), Cloudflare e Brevo e conferir se ele traz cláusulas para transferência internacional compatíveis com a Resolução CD/ANPD nº 19/2024.
2. **Revisão jurídica** dos Termos e da Política, com o CNPJ e o endereço em `LEGAL_CONTROLLER_*`.
3. **Canal do titular:** definir `LEGAL_CONTACT_EMAIL` no Render (de preferência um e-mail do domínio próprio) e decidir se indica um encarregado. A Resolução CD/ANPD nº 2/2022 dispensa o agente de pequeno porte, mas não em tratamento de alto risco, e dados de saúde pesam nessa avaliação.
4. **RIPD** (art. 38), recomendado pelo volume de dados de saúde. Este arquivo é o ponto de partida.
5. **Plano de incidentes:** o roteiro está em [INCIDENTES.md](INCIDENTES.md); falta definir quem é o responsável e onde ficam os registros (fora do repositório, por 5 anos).
6. **Usuário do banco sem `root`:** criar o usuário `iwori_app` no TiDB Cloud e trocar `DB_USERNAME`/`DB_PASSWORD` no Render ([DEPLOY.md](../DEPLOY.md), passo 4.2.1).
7. **Backups do TiDB Cloud:** confirmar por quanto tempo ficam e citar o prazo na Política.
8. **Produção:** confirmar que o `UPLOADS_DISK` está em `r2`. No disco local do Render, comprovantes somem a cada reinício.
9. **IP no Render:** em Meu perfil → Atividade da conta, conferir se "Seu IP neste acesso" é o da sua internet. Se aparecer um IP do Render ou da Cloudflare, a lista de proxies em `bootstrap/app.php` precisa de mais uma faixa.
10. **Google Agenda:** quem conectou antes da permissão mínima (inclusive você) deve desconectar e conectar de novo em Meu perfil → Conexões.
11. **Remetente dos e-mails:** hoje é um Gmail pessoal verificado na Brevo. Com um domínio próprio, troque o remetente e o `LEGAL_CONTACT_EMAIL` por endereços do domínio: quem recebe identifica melhor quem trata os dados, e os e-mails caem menos no spam.

## 6. Pendências no código

Os itens de prioridade alta, média e baixa do levantamento estão resolvidos. Sobram melhorias opcionais:

- **CSP mais rígida:** tirar `'unsafe-inline'` e `'unsafe-eval'` do `script-src` exige o build CSP do Alpine.js e trocar as confirmações `onsubmit`/`onchange` por atributos tratados no `app.js`.
- **Saída do WhatsApp sem e-mail:** o link para o cliente parar de receber cobranças pelo WhatsApp vai no rodapé dos e-mails. Quem só recebe pelo WhatsApp, sem e-mail cadastrado, precisa pedir ao profissional. Com o webhook, dá para tratar uma resposta como "SAIR" e revogar a autorização.
- **Responder pelo Iwori:** nos números só da API, o profissional lê as respostas no Iwori mas ainda não responde por ele (mensagem livre na janela de 24 horas).

## 7. Como atender a um pedido de titular

- **Profissional (dono da conta):** ele mesmo exporta ou exclui em Meu perfil → Seus dados. Por e-mail, responder em até 15 dias.
- **Cliente de um profissional:** encaminhar ao profissional, que é o controlador. Ele usa Exportar dados ou Excluir definitivamente na ficha do cliente (ou em Clientes → Situação → Removidos).
