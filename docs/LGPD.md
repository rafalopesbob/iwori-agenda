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
| Profissional | tokens do Google e do WhatsApp | `users` | criptografados (`APP_KEY`) |
| Profissional | IP e navegador | `sessions` | apagados pela coleta de lixo da sessão |
| Cliente | nome, e-mail, celular, valor e ciclo de pagamento, canal de cobrança, autorização do WhatsApp | `clients` | isolamento por profissional (policies) |
| Cliente | anotações | `clients.notes`, `client_sessions.notes`, `charges.notes` | criptografadas (`APP_KEY`) |
| Cliente | sessões (data, presença, falta, valor) e cobranças | `client_sessions`, `charges` | isolamento por profissional |
| Cliente | comprovantes de pagamento | disco de uploads (`receipts/{user_id}`) | privados, só o dono baixa |
| Cliente | nome, celular e valores dentro das mensagens na fila | `jobs`, `failed_jobs` | payload criptografado (`ShouldBeEncrypted`) |

## 3. Fornecedores e transferência internacional

| Fornecedor | Uso | Dados | País |
|---|---|---|---|
| Render | hospedagem | todos | EUA |
| TiDB Cloud (PingCAP) na AWS | banco | todos | EUA (us-east-1) |
| Cloudflare R2 | arquivos | fotos e comprovantes | global |
| Brevo | e-mail | destinatário e conteúdo | França |
| Google | login e Google Agenda (opcional) | primeiro nome e inicial do cliente, horário | EUA |
| Meta | WhatsApp automático (opcional, conta do profissional) | celular, nome, valor | EUA |
| Have I Been Pwned | senha vazada | 5 caracteres do hash, sem dado pessoal | global |

Toda transferência sai do Brasil (art. 33). A Política diz que ela se apoia nas cláusulas contratuais dos fornecedores: **isso precisa ser verdade antes de publicar** (seção 5).

## 4. O que o app faz

| Exigência | Onde |
|---|---|
| Transparência (arts. 6º e 9º) | `/termos` e `/privacidade`, com links no cadastro, no rodapé e no perfil |
| Prova do aceite (art. 8º) | `users.terms_version` e `users.terms_accepted_at`; [EnsureTermsAccepted](../app/Http/Middleware/EnsureTermsAccepted.php) pede novo aceite quando `legal.version` muda e para contas criadas pelo Google |
| Acesso e portabilidade (art. 18, II e V) | Meu perfil → Seus dados → Exportar (JSON); ficha do cliente → Exportar dados ([PersonalDataExporter](../app/Services/PersonalDataExporter.php)) |
| Eliminação (art. 18, VI) | Excluir minha conta; Excluir definitivamente o cliente, também na lista em Situação → Removidos ([PersonalDataEraser](../app/Services/PersonalDataEraser.php)) |
| Retenção (art. 16) | `model:prune` apaga clientes removidos há mais de `LGPD_REMOVED_CLIENT_RETENTION_DAYS` (padrão 5 anos); `queue:prune-failed` e `auth:clear-resets` diários ([bootstrap/app.php](../bootstrap/app.php)) |
| Minimização | Google Agenda recebe "Sessão — Ana S.", sem nome completo, anotações ou valores |
| Segurança (art. 46) | criptografia das anotações, tokens e fila; HTTPS, HSTS, TLS no banco; isolamento por profissional |

Para mudar os textos: edite as views em `resources/views/legal`, troque `version` e `updated_at` em `config/legal.php` e faça o deploy. No próximo acesso, todos aceitam a nova versão.

## 5. Pendências fora do código

1. **Contratos com os fornecedores:** aceitar o DPA (acordo de tratamento de dados) de Render, PingCAP (TiDB Cloud), Cloudflare e Brevo e conferir se ele traz cláusulas para transferência internacional compatíveis com a Resolução CD/ANPD nº 19/2024.
2. **Revisão jurídica** dos Termos e da Política, com o CNPJ e o endereço em `LEGAL_CONTROLLER_*`.
3. **Canal do titular:** definir `LEGAL_CONTACT_EMAIL` no Render (de preferência um e-mail do domínio próprio) e decidir se indica um encarregado. A Resolução CD/ANPD nº 2/2022 dispensa o agente de pequeno porte, mas não em tratamento de alto risco, e dados de saúde pesam nessa avaliação.
4. **RIPD** (art. 38), recomendado pelo volume de dados de saúde. Este arquivo é o ponto de partida.
5. **Plano de incidentes:** quem avalia, como avisa os profissionais e a ANPD em até 3 dias úteis (Resolução CD/ANPD nº 15/2024).
6. **Registros de acesso (Marco Civil da Internet, art. 15):** quando o app for operado por empresa, guardar IP, data e hora dos acessos por 6 meses. Hoje eles só existem na sessão e nos logs do Render.
7. **Backups do TiDB Cloud:** confirmar por quanto tempo ficam e citar o prazo na Política.
8. **Produção:** confirmar que o `UPLOADS_DISK` está em `r2`. No disco local do Render, comprovantes somem a cada reinício.

## 6. Pendências no código (prioridade média e baixa)

- Usuário do banco só com acesso aos dados, no lugar do `root` da instância.
- `trustProxies('*')` deixa o IP ser forjado, o que afeta os logs e o limite de tentativas.
- Escopo do Google Agenda: `calendar.events` vale para todas as agendas; dá para restringir.
- Autorização do WhatsApp: guardar como o cliente autorizou e permitir que ele revogue.
- Registro de operações (art. 37): quem acessou, exportou ou excluiu dados de cliente.
- E-mail no link de redefinição de senha (vai para os logs de acesso).
- Rotação da `APP_KEY` com `APP_PREVIOUS_KEYS`, sem perder os dados criptografados.
- Cabeçalho CSP.
- Responsável legal de clientes menores de idade (art. 14).

## 7. Como atender a um pedido de titular

- **Profissional (dono da conta):** ele mesmo exporta ou exclui em Meu perfil → Seus dados. Por e-mail, responder em até 15 dias.
- **Cliente de um profissional:** encaminhar ao profissional, que é o controlador. Ele usa Exportar dados ou Excluir definitivamente na ficha do cliente (ou em Clientes → Situação → Removidos).
