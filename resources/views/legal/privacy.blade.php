@extends('legal.layout')

@section('title', 'Política de Privacidade — Agenda Iwori')
@section('legal_title', 'Política de Privacidade')

@section('legal')
@php
    $contact = config('legal.contact_email');
    $retentionDays = (int) config('legal.retention.removed_clients_days');
    $retentionYears = intdiv($retentionDays, 365);
    $retentionText = $retentionDays <= 0
        ? null
        : ($retentionDays % 365 === 0
            ? $retentionYears.' '.($retentionYears === 1 ? 'ano' : 'anos')
            : $retentionDays.' dias');
    $failedJobsDays = max(1, intdiv((int) config('legal.retention.failed_jobs_hours'), 24));
    $whatsappMonths = (int) config('legal.retention.whatsapp_messages_months');
@endphp

<p>
    Esta política explica como tratamos dados pessoais no Agenda Iwori, o serviço on-line em que profissionais
    organizam a agenda, as presenças e as cobranças dos seus clientes. Ela segue a Lei Geral de Proteção de Dados
    Pessoais (Lei nº 13.709/2018, a LGPD). Quem responde pelo serviço está identificado em “Contato”, no fim da página.
</p>

<h2>1. Quem responde por quais dados</h2>
<ul>
    <li><strong>Dados da sua conta de profissional</strong> (nome, e-mail, senha e o que está na seção 2): nós somos o
        <strong>controlador</strong>.</li>
    <li><strong>Dados dos seus clientes</strong> (pacientes, alunos, mentorados) que você cadastra: <strong>você é o
        controlador</strong>, porque decide quem cadastrar, para quê e por quanto tempo. Nós somos o
        <strong>operador</strong>: tratamos esses dados só para prestar o serviço, seguindo as suas instruções e a seção
        “Dados dos seus clientes” dos <a href="{{ route('legal.terms') }}">Termos de Uso</a>.</li>
    <li><strong>Se você é cliente de um profissional que usa o Iwori</strong>, fale primeiro com ele. Se escrever para
        nós, encaminhamos o pedido ao profissional e o ajudamos a responder.</li>
</ul>

<h2>2. Quais dados tratamos</h2>
<h3>Da sua conta</h3>
<ul>
    <li>Nome, e-mail e senha. A senha é guardada só como hash, um resumo que não permite descobri-la.</li>
    <li>Foto de perfil e e-mail para respostas dos clientes, se você informar.</li>
    <li>Se você entrar com o Google: o identificador da sua conta Google, o nome e o e-mail.</li>
    <li>Se você conectar o Google Agenda ou o WhatsApp: as chaves de acesso a essas contas, guardadas criptografadas.</li>
    <li>O registro do seu aceite destes documentos (versão e data).</li>
    <li>Registros de acesso e das ações importantes na conta (data, hora, endereço IP e navegador), para manter você
        conectado, proteger a conta e cumprir o Marco Civil da Internet. Você vê esse histórico em Meu perfil → Atividade da conta.</li>
</ul>
<h3>Dos seus clientes, cadastrados por você</h3>
<ul>
    <li>Nome, e-mail, celular, valor e ciclo de pagamento e canal de cobrança. Para o WhatsApp, a data e a forma em que o
        cliente autorizou receber cobranças por lá e, se for o caso, a data em que pediu para sair.</li>
    <li>Se o cliente for menor de idade, essa informação e o nome do responsável legal.</li>
    <li>Agenda: data, horário, duração, valor e situação de cada sessão (realizada, falta ou cancelada).</li>
    <li>Cobranças: período, valor, situação, data do pagamento e o comprovante, se você anexar.</li>
    <li>WhatsApp: as cobranças enviadas pelo envio automático e a situação da entrega (enviada, entregue, lida ou com
        falha). Se o número conectado for usado só pelo envio automático, também as respostas que o cliente manda para
        ele, com o texto guardado criptografado; fotos, áudios e arquivos não são baixados.</li>
    <li>Anotações sobre o cliente, as sessões e os pagamentos, guardadas criptografadas.</li>
</ul>
<p>
    <strong>Dados sensíveis.</strong> Em atendimentos de saúde, como psicologia e terapias, a própria agenda pode revelar
    que uma pessoa faz tratamento, e as anotações podem conter informações de saúde. A LGPD trata esses dados como
    sensíveis (art. 11). Registre no Iwori só o necessário para a agenda e a cobrança: o Iwori não é prontuário.
</p>

<h2>3. Para que usamos e com qual base legal</h2>
<div class="overflow-x-auto">
    <table>
        <thead>
            <tr><th>Finalidade</th><th>Base legal na LGPD</th></tr>
        </thead>
        <tbody>
            <tr><td>Criar e manter a sua conta e prestar o serviço</td><td>Execução de contrato (art. 7º, V)</td></tr>
            <tr><td>Enviar os e-mails do sistema, como confirmação de conta e redefinição de senha</td><td>Execução de contrato (art. 7º, V)</td></tr>
            <tr><td>Segurança: limitar tentativas de login, recusar senhas vazadas, registrar as ações importantes na conta, proteger contra acesso indevido</td><td>Legítimo interesse e prevenção à fraude (art. 7º, IX, e art. 11, II, g)</td></tr>
            <tr><td>Guardar os registros de acesso por 6 meses (Marco Civil da Internet, art. 15) e outros registros exigidos por lei</td><td>Cumprimento de obrigação legal (art. 7º, II)</td></tr>
            <tr><td>Tratar os dados dos seus clientes: agenda, confirmações e cobranças</td><td>Definida por você, como controlador. Em geral, a execução do contrato com o cliente e, para dados de saúde, a tutela da saúde em procedimento feito por profissional de saúde (art. 11, II, f)</td></tr>
        </tbody>
    </table>
</div>
<p>Não vendemos dados, não os usamos para publicidade e não tomamos decisões automatizadas sobre pessoas.</p>

<h2>4. Com quem compartilhamos</h2>
<p>Usamos os fornecedores abaixo para operar o serviço. Cada um recebe só o necessário para a sua função.</p>
<div class="overflow-x-auto">
    <table>
        <thead>
            <tr><th>Fornecedor</th><th>Para quê</th><th>O que recebe</th><th>Onde</th></tr>
        </thead>
        <tbody>
            <tr><td>Render</td><td>Hospedagem do app</td><td>Todos os dados, enquanto são processados</td><td>EUA</td></tr>
            <tr><td>TiDB Cloud (PingCAP), na Amazon Web Services</td><td>Banco de dados</td><td>Todos os dados gravados</td><td>EUA</td></tr>
            <tr><td>Cloudflare R2</td><td>Armazenamento de arquivos</td><td>Fotos de perfil e comprovantes</td><td>Rede global da Cloudflare</td></tr>
            <tr><td>Brevo</td><td>Envio de e-mails</td><td>Nome e e-mail de quem recebe e o conteúdo da mensagem, como datas e valores das sessões</td><td>França (União Europeia)</td></tr>
            <tr><td>Google</td><td>Login com Google e Google Agenda, só se você usar</td><td>No Google Agenda: primeiro nome e inicial do sobrenome do cliente, data e horário da sessão, numa agenda própria (“Agenda Iwori”). O Iwori não acessa as suas outras agendas</td><td>EUA</td></tr>
            <tr><td>Meta (WhatsApp)</td><td>Envio automático de cobranças pelo seu número, só se você conectar, e os avisos de entrega e das respostas</td><td>Celular e nome do cliente, valor e período da cobrança</td><td>EUA</td></tr>
            <tr><td>Have I Been Pwned</td><td>Conferir se uma senha nova já vazou</td><td>Só os 5 primeiros caracteres de um resumo (hash) da senha, sem nenhum dado pessoal</td><td>Global</td></tr>
        </tbody>
    </table>
</div>
<p>
    No envio automático por WhatsApp, a mensagem sai da sua própria conta na Meta, sob os termos que você aceitou com
    ela. Os botões “WhatsApp” do app só abrem a conversa no seu celular: quem envia é você.
</p>
<p>
    Se você conectar pelo botão “Conectar com a Meta”, o Iwori acessa a sua conta do WhatsApp Business como provedor de
    tecnologia da Meta, só para enviar as cobranças, criar o modelo de mensagem e receber os avisos de entrega e as
    respostas. Se o número continuar no app WhatsApp Business do seu celular, as suas conversas ficam lá: o Iwori não
    guarda as mensagens que você troca pelo app.
</p>
<p>Também podemos compartilhar dados quando a lei ou uma ordem judicial exigir.</p>

<h2>5. Transferência internacional</h2>
<p>
    Como os fornecedores acima ficam fora do Brasil, os dados são transferidos para outros países. Fazemos essa
    transferência com base no art. 33 da LGPD, apoiados nas cláusulas contratuais de proteção de dados desses
    fornecedores, conforme a regulamentação da Autoridade Nacional de Proteção de Dados (ANPD).
</p>

<h2>6. Cookies</h2>
<p>
    Usamos só cookies essenciais: o de sessão, que mantém você conectado, e o de proteção contra formulários falsos
    (XSRF). Não há cookies de publicidade nem de análise de comportamento, e as páginas não carregam scripts de terceiros,
    com uma exceção: na tela WhatsApp, o botão “Conectar com a Meta” carrega o script da Meta (Facebook), que abre a
    janela de login dela e segue a política de privacidade da Meta.
</p>

<h2>7. Segurança</h2>
<ul>
    <li>Conexão HTTPS no app e conexão criptografada com o banco de dados.</li>
    <li>Anotações, observações de pagamento, respostas recebidas pelo WhatsApp e as chaves do Google e do WhatsApp
        guardadas criptografadas; senhas só como hash.</li>
    <li>Cada profissional acessa apenas os próprios clientes.</li>
    <li>Fotos e comprovantes em armazenamento privado, entregues só a quem é dono deles.</li>
    <li>Mensagens na fila de envio guardadas criptografadas.</li>
    <li>Registro dos acessos e das operações com dados pessoais, que você acompanha em Meu perfil → Atividade da conta.</li>
    <li>Senha de pelo menos 10 caracteres, recusa de senhas que já vazaram e limite de tentativas de login.</li>
</ul>
<p>
    Nenhum sistema é totalmente seguro. Se um incidente puder trazer risco ou dano relevante, avisamos você e a ANPD,
    como manda a lei (art. 48).
</p>

<h2>8. Por quanto tempo guardamos</h2>
<ul>
    <li><strong>Conta e dados dos clientes:</strong> enquanto a conta existir.</li>
    <li><strong>Cliente removido:</strong>
        @if ($retentionText)
            fica guardado por {{ $retentionText }} depois da remoção, para manter o histórico financeiro e permitir que
            você cumpra prazos de guarda de registros, como o mínimo de 5 anos exigido pelo Conselho Federal de
            Psicologia. Depois disso, é apagado automaticamente, com as sessões, as cobranças e os comprovantes.
        @else
            fica guardado até você excluí-lo definitivamente.
        @endif
        Você pode excluir definitivamente antes, a qualquer momento.</li>
    <li><strong>Conta excluída:</strong> apagamos na hora a conta, os clientes, as sessões, as cobranças, os modelos de
        mensagem, a foto e os comprovantes. Ficam só os registros de acesso, pelo prazo abaixo. Cópias de segurança do
        banco de dados são substituídas no ciclo normal do fornecedor.</li>
    <li><strong>Registros de acesso e de atividade:</strong> 6 meses, inclusive depois da exclusão da conta, como exige o
        Marco Civil da Internet (art. 15). Depois, são apagados automaticamente.</li>
    <li><strong>Mensagens de WhatsApp</strong> (cobranças enviadas e respostas): {{ $whatsappMonths }}
        {{ $whatsappMonths === 1 ? 'mês' : 'meses' }}, ou menos, se o cliente for excluído antes.</li>
    <li><strong>Mensagens que falharam na fila de envio:</strong> {{ $failedJobsDays }} {{ $failedJobsDays === 1 ? 'dia' : 'dias' }}.</li>
    <li><strong>Links de redefinição de senha:</strong> valem 60 minutos e são apagados todos os dias.</li>
</ul>

<h2>9. Seus direitos</h2>
<p>
    A LGPD (art. 18) garante: confirmação de que tratamos seus dados e acesso a eles; correção; anonimização, bloqueio
    ou eliminação de dados desnecessários ou excessivos; portabilidade; eliminação; informação sobre com quem
    compartilhamos; e revogação do consentimento, quando ele for a base do tratamento.
</p>
<ul>
    <li><strong>No app:</strong> corrija seus dados em Meu perfil. Em <strong>Meu perfil → Seus dados</strong>, exporte tudo
        num arquivo ou exclua a conta.</li>
    <li><strong>Dados de um cliente:</strong> na ficha do cliente, use <strong>Exportar dados</strong> ou
        <strong>Excluir definitivamente</strong>.</li>
    <li><strong>Cobranças por WhatsApp:</strong> o cliente pode parar quando quiser, pelo link que vai nos e-mails ou
        pedindo ao profissional. As cobranças seguem por e-mail.</li>
    @if ($contact)
        <li><strong>Por e-mail:</strong> <a href="mailto:{{ $contact }}">{{ $contact }}</a>. Respondemos em até 15 dias.</li>
    @endif
</ul>
<p>Você também pode reclamar à ANPD, em <a href="https://www.gov.br/anpd" target="_blank" rel="noopener">gov.br/anpd</a>.</p>

<h2>10. Crianças e adolescentes</h2>
<p>
    O Iwori é feito para profissionais adultos. O profissional pode cadastrar clientes menores de idade e, nesse caso,
    é responsável por tratar os dados no melhor interesse deles e por se relacionar com os pais ou responsáveis (art. 14).
    No cadastro, ele marca que o cliente é menor, informa o responsável legal e usa os contatos do responsável, para que
    confirmações e cobranças cheguem a ele.
</p>

<h2>11. Mudanças nesta política</h2>
<p>Quando mudarmos esta política de forma relevante, avisamos no app e pedimos um novo aceite.</p>
@endsection
