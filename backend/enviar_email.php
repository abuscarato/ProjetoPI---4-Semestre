
<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';

function enviarEmail(string $destinatario, string $assunto, string $mensagem): bool
{
    $mail = new PHPMailer(true);

    try {

        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;

        $mail->Username = 'alexandre.buscarato@gmail.com';
        $mail->Password = 'pyqvwvcnuvrxseby';

        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;

        $mail->CharSet = 'UTF-8';

        $mail->setFrom('SEU_EMAIL@gmail.com', 'Sistema monitoramento');
        $mail->addAddress($destinatario);

        $mail->isHTML(true);
        $mail->Subject = $assunto;
        $mail->Body = $mensagem;

        $mail->send();

        return true;

    } catch (Exception $e) {

        error_log('Erro ao enviar e-mail: ' . $mail->ErrorInfo);

        return false;
    }
}
