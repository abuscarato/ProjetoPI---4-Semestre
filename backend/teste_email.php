
<?php

require_once __DIR__ . '/enviar_email.php';

$destinatario = 'alexandre.buscarato@alunos.fho.edu.br';

$assunto = 'Teste de envio - Sistema de Monitoramento';

$mensagem = '
    <h2>Teste de envio de e-mail</h2>
    <p>O sistema de monitoramento conseguiu enviar um e-mail utilizando o Gmail e o PHPMailer.</p>
    <p>Configuração SMTP realizada com sucesso!</p>
';

if (enviarEmail($destinatario, $assunto, $mensagem)) {

    echo "E-mail enviado com sucesso!";

} else {

    echo "Não foi possível enviar o e-mail.";
}
