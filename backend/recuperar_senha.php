<?php

require_once __DIR__ . '/conexao.php';
require_once __DIR__ . '/enviar_email.php';

function responder($status, $titulo, $mensagem)
{
    http_response_code($status);

    echo '<!DOCTYPE html>
    <html lang="pt-BR">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>' . htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') . '</title>
    </head>
    <body>
        <h2>' . htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') . '</h2>
        <p>' . htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') . '</p>
        <a href="../Páginas_PI/recuperar_senha.html">Voltar</a>
    </body>
    </html>';

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(405, 'Método não permitido', 'Método de solicitação inválido.');
}

$email = trim($_POST['email'] ?? '');

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    responder(400, 'E-mail inválido', 'Informe um endereço de e-mail válido.');
}

try {

    $sql = "SELECT Id_Usuario, Nm_Usuario, Email
            FROM usuario
            WHERE Email = :email
            LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':email' => $email]);

    $usuario = $stmt->fetch();

    $mensagemFinal = 'Se o endereço informado estiver cadastrado, você receberá as instruções para redefinir sua senha.';

    if ($usuario) {

        $token = bin2hex(random_bytes(32));

        $tokenHash = hash('sha256', $token);

        $dataExpiracao = date('Y-m-d H:i:s', strtotime('+30 minutes'));

        $pdo->beginTransaction();

        $sql = "UPDATE recuperacao_senha
                SET Utilizado = 1
                WHERE Id_Usuario = :id_usuario
                AND Utilizado = 0";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id_usuario' => $usuario['Id_Usuario']
        ]);

        $sql = "INSERT INTO recuperacao_senha
                (Id_Usuario, Token, Data_Expiracao, Utilizado)
                VALUES
                (:id_usuario, :token, :data_expiracao, 0)";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id_usuario' => $usuario['Id_Usuario'],
            ':token' => $tokenHash,
            ':data_expiracao' => $dataExpiracao
        ]);

        $pdo->commit();

        $link = 'http://localhost/Projeto_PI/P%C3%A1ginas_PI/redefinir_senha.html?token=' . urlencode($token);

        $assunto = 'Recuperação de senha - Sistema de Monitoramento';

        $mensagem = '
            <h2>Olá, ' . htmlspecialchars($usuario['Nm_Usuario'], ENT_QUOTES, 'UTF-8') . '!</h2>

            <p>Recebemos uma solicitação para redefinir a senha da sua conta.</p>

            <p>Para cadastrar uma nova senha, clique no link abaixo:</p>

            <p>
                <a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">
                    Redefinir minha senha
                </a>
            </p>

            <p>Este link é válido por 30 minutos e pode ser utilizado apenas uma vez.</p>

            <p>Se você não solicitou esta alteração, ignore este e-mail.</p>

            <p>Sistema de Monitoramento e Otimização de Eficiência Energética</p>
        ';

        if (!enviarEmail($usuario['Email'], $assunto, $mensagem)) {

            $sql = "UPDATE recuperacao_senha
                    SET Utilizado = 1
                    WHERE Token = :token";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':token' => $tokenHash
            ]);

            error_log('Falha ao enviar e-mail de recuperação de senha.');
        }
    }

    responder(
        200,
        'Solicitação recebida',
        $mensagemFinal
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Erro na recuperação de senha: ' . $e->getMessage());

    responder(
        500,
        'Erro na solicitação',
        'Não foi possível processar sua solicitação no momento. Tente novamente mais tarde.'
    );
}