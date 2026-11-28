# Plano de resposta a incidentes de segurança

O que fazer quando dados pessoais do Iwori Agenda podem ter sido expostos, alterados, perdidos ou acessados por quem não devia. Base: LGPD, art. 48, e Resolução CD/ANPD nº 15/2024. Revise com o jurídico quando houver CNPJ e encarregado definidos.

> Na dúvida se é incidente, trate como incidente: registrar e avaliar custa pouco; perder o prazo custa caro.

## Prazos

| O quê | Prazo |
|---|---|
| Avisar os profissionais afetados (eles são os controladores dos dados dos clientes, e os Termos de Uso, seção 4, prometem aviso sem demora) | Assim que confirmar que dados de clientes foram afetados |
| Comunicar a ANPD e os titulares, quando houver risco ou dano relevante | **3 dias úteis** a partir de quando se soube que o incidente afetou dados pessoais |
| Guardar o registro do incidente (mesmo os que não forem comunicados) | Pelo menos **5 anos** |

**Risco ou dano relevante** é quando o incidente pode afetar de forma significativa os interesses e direitos das pessoas **e** envolve pelo menos um destes pontos: dados sensíveis (saúde, presente em atendimentos clínicos), dados de crianças, adolescentes ou idosos, dados financeiros (cobranças e comprovantes), dados de autenticação (senhas, tokens), dados protegidos por sigilo, ou grande volume de titulares. No Iwori, quase todo vazamento de dados de clientes cai aqui.

## 1. Detectar e registrar (primeira hora)

- Abra o registro do incidente (modelo no fim) com data e hora em que soube e por qual meio.
- Não apague logs nem dados. Salve o que for útil: logs do Render, a tabela `activity_logs` (acessos e operações dos últimos 6 meses) e a `failed_jobs`.

## 2. Conter

Escolha o que se aplica:

- **Tirar o app do ar:** no Render, abra o serviço → *Settings* → *Suspend Service*. O plano grátis não tem terminal para rodar `php artisan down`. Para voltar, *Resume Service*.
- **Conta de profissional invadida:** troque a senha dela pelo "Esqueci minha senha" ou, no banco, apague as sessões (`DELETE FROM sessions WHERE user_id = ?`) e o `remember_token`.
- **Segredo vazado:** gere outro no provedor e atualize no Render:
  - banco: nova senha no TiDB Cloud (`ALTER USER`);
  - e-mail: nova chave SMTP na Brevo e revogação da antiga;
  - arquivos: novo token do R2 e revogação do antigo;
  - Google: novo client secret no Google Cloud Console;
  - WhatsApp: cada profissional gera um novo token na Meta e reconecta.
- **`APP_KEY` vazada:** ela decifra anotações, tokens e a fila. Troque-a pelo passo 4.8 do [DEPLOY.md](../DEPLOY.md): a antiga vai para `APP_PREVIOUS_KEYS` e o comando `data:reencrypt` regrava os dados com a nova. Nunca troque a chave direto: os dados ficam ilegíveis. Depois, os tokens do Google e da Meta também devem ser renovados (desconectar e conectar de novo), porque quem tinha a chave pode ter lido os tokens.

## 3. Avaliar

Responda no registro:

- Quais dados? (conta dos profissionais, clientes, anotações, comprovantes, tokens)
- De quantos profissionais e quantos clientes? (consulta por `user_id` no banco)
- Os dados estavam criptografados? Anotações, observações, tokens e fila ficam cifrados com a `APP_KEY`; nome, e-mail e celular dos clientes, não.
- Houve acesso de fato ou só exposição? O que os logs mostram?
- Há risco ou dano relevante (critério acima)?

## 4. Comunicar

- **Profissionais afetados:** e-mail com o que aconteceu, quais dados, o que já foi feito e o que eles precisam fazer, por exemplo avisar os próprios clientes. Para os dados dos clientes, quem decide comunicar a ANPD e os titulares é o profissional; o Iwori apoia com as informações.
- **ANPD:** pelo formulário de comunicação de incidente de segurança no site da ANPD ([gov.br/anpd](https://www.gov.br/anpd)), quando o Iwori for controlador (contas dos profissionais) ou quando o profissional pedir apoio.
- **Titulares:** linguagem simples, com o que aconteceu, os dados envolvidos, os riscos, as medidas tomadas e o contato do canal do titular (`LEGAL_CONTACT_EMAIL`).

## 5. Corrigir e aprender

- Corrija a causa (código, configuração, acesso) e registre a correção no incidente.
- Atualize este plano, o [LGPD.md](LGPD.md) e o [DEPLOY.md](../DEPLOY.md) se algo neles estava errado ou faltando.

## Modelo de registro

Guarde cada incidente num documento próprio, fora do repositório (contém dados do caso), por pelo menos 5 anos.

```
Incidente nº:
Data e hora em que soube:              Por qual meio:
Data e hora em que aconteceu (se souber):
Descrição:
Dados afetados:                        Titulares afetados (quantidade):
Dados estavam criptografados?
Medidas de contenção (o quê e quando):
Risco ou dano relevante? Por quê?
Profissionais avisados em:             ANPD comunicada em:            Titulares avisados em:
Causa e correção:
Responsável pelo registro:
```
