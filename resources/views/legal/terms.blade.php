@extends('legal.layout')

@section('title', 'Termos de Uso — Agenda Iwori')
@section('legal_title', 'Termos de Uso')

@section('legal')
<p>
    Estes termos regulam o uso do Agenda Iwori. Quem oferece o serviço está identificado em “Contato”, no fim da página. Ao criar a conta ou
    continuar usando o serviço, você concorda com eles e com a <a href="{{ route('legal.privacy') }}">Política de
    Privacidade</a>. Se não concordar, não use o serviço. Você pode exportar seus dados e excluir a conta a qualquer momento.
</p>

<h2>1. O serviço</h2>
<p>
    O Iwori ajuda profissionais a organizar a agenda, as presenças, o faturamento e as cobranças dos seus clientes. Ele
    envia e-mails e, se você conectar, também usa o WhatsApp e o Google Agenda. O serviço pode mudar com o tempo e ficar
    indisponível em alguns momentos, por exemplo para manutenção. Na fase de lançamento, pode ser oferecido sem custo.
</p>

<h2>2. Sua conta</h2>
<ul>
    <li>Informe dados verdadeiros. Você declara ter 18 anos ou mais e usar o Iwori na sua atividade profissional.</li>
    <li>Guarde sua senha: você responde pelo que é feito na sua conta. Avise-nos se suspeitar de acesso indevido.</li>
    <li>Cada conta é de um profissional e não deve ser compartilhada.</li>
</ul>

<h2>3. Uso permitido</h2>
<p>Você não pode:</p>
<ul>
    <li>enviar mensagens a quem não é seu cliente ou não autorizou recebê-las, nem usar o Iwori para spam ou cobrança abusiva;</li>
    <li>cadastrar dados pessoais sem uma base legal para tratá-los;</li>
    <li>tentar acessar dados de outros profissionais, atacar ou sobrecarregar o serviço;</li>
    <li>usar o Iwori em desacordo com a lei ou com as regras do seu conselho profissional.</li>
</ul>
<p>Podemos suspender ou encerrar contas que violem estes termos, avisando antes sempre que possível.</p>

<h2>4. Dados dos seus clientes (acordo de tratamento de dados)</h2>
<p>
    Esta seção é o acordo entre você, <strong>controlador</strong> dos dados dos seus clientes, e nós,
    <strong>operador</strong>, nos termos dos arts. 37 a 40 da LGPD.
</p>
<h3>Suas responsabilidades, como controlador</h3>
<ul>
    <li>Ter base legal para tratar os dados dos seus clientes e informá-los sobre esse tratamento, inclusive sobre o uso do Iwori.</li>
    <li>Cadastrar só o necessário, com cuidado redobrado com dados de saúde. O Iwori não substitui o prontuário nem cumpre
        sozinho as regras de registro do seu conselho profissional.</li>
    <li>Só marcar que o cliente autorizou receber cobranças por WhatsApp quando ele de fato tiver autorizado, informar
        como ele autorizou e guardar a prova, e desmarcar quando ele pedir. O cliente também pode sair sozinho, pelo link
        que vai nos e-mails.</li>
    <li>Atender aos pedidos dos seus clientes sobre os dados deles, com a ajuda das ferramentas do app.</li>
    <li>No caso de clientes menores de idade, tratar os dados no melhor interesse deles, com os pais ou responsáveis.</li>
</ul>
<h3>Nossos compromissos, como operador</h3>
<ul>
    <li>Tratar os dados dos seus clientes só para prestar o serviço e conforme as suas instruções, que são as ações que
        você faz no app. Nunca para fins próprios, venda ou publicidade.</li>
    <li>Manter sigilo, com acesso restrito a quem precisa para operar e dar suporte ao serviço.</li>
    <li>Adotar as medidas de segurança descritas na Política de Privacidade.</li>
    <li>Usar só os fornecedores listados na Política de Privacidade, exigindo deles proteção equivalente, e avisar quando
        essa lista mudar de forma relevante.</li>
    <li>Comunicar a você, sem demora injustificada, qualquer incidente de segurança que afete os dados dos seus clientes,
        com as informações disponíveis, para que você possa avaliar o caso e comunicar a ANPD e os titulares no prazo legal.</li>
    <li>Ajudar você a responder aos titulares: exportar e excluir os dados de um cliente já estão no app; o que não
        estiver, você pode pedir por e-mail.</li>
    <li>Ao fim do contrato, com a exclusão da conta, eliminar os dados, salvo quando a lei exigir a guarda (art. 16).
        Antes de excluir, você pode exportar tudo.</li>
    <li>Fornecer as informações necessárias para demonstrar o cumprimento destas obrigações.</li>
</ul>

<h2>5. Mensagens enviadas em seu nome</h2>
<p>
    Os e-mails aos clientes saem do endereço do Iwori, com o seu nome como remetente, e você responde pelo conteúdo dos
    textos que editar. O envio automático por WhatsApp sai do seu número e da sua conta na Meta, sob as regras da Meta.
</p>

<h2>6. Integrações com Google e Meta</h2>
<p>
    Ao conectar o Google Agenda ou o WhatsApp, você usa as suas contas nesses serviços, sob os termos deles. Você pode
    desconectar quando quiser, em Meu perfil → Conexões.
</p>

<h2>7. Disponibilidade e responsabilidade</h2>
<p>
    Trabalhamos para manter o serviço disponível e os dados íntegros, mas não garantimos funcionamento sem interrupções.
    Guarde cópias das informações importantes; a exportação de dados serve para isso. Na medida permitida por lei, não
    respondemos por danos indiretos nem por lucros cessantes. Nada nestes termos limita direitos que a lei não permite
    limitar.
</p>

<h2>8. Encerramento</h2>
<p>
    Você pode excluir a conta quando quiser, em Meu perfil → Seus dados. A exclusão apaga a conta e os dados dos seus
    clientes, como descrito na Política de Privacidade.
</p>

<h2>9. Mudanças nestes termos</h2>
<p>Quando mudarmos estes termos de forma relevante, avisamos no app e pedimos um novo aceite.</p>

<h2>10. Lei aplicável</h2>
<p>Estes termos seguem as leis brasileiras.</p>
@endsection
