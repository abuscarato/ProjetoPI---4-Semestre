
<?php

require_once __DIR__ . '/conexao.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método não permitido.');
}

$token = trim($_POST['token'] ?? '');
$novaSenha = $_POST['nova_senha'] ?? '';
$confirmarSenha = $_POST['confirmar_senha'] ?? '';

// Verifica se o token possui o formato esperado.
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    exit('Link de recuperação inválido.');
}

// Verifica se as senhas foram preenchidas.
if (empty($novaSenha) || empty($confirmarSenha)) {
    exit('Preencha os dois campos de senha.');
}

// Verifica o tamanho mínimo da senha.
if (strlen($novaSenha) < 8) {
    exit('A senha deve possuir pelo menos 8 caracteres.');
}

// Verifica se as senhas são iguais.
if ($novaSenha !== $confirmarSenha) {
    exit('As senhas informadas não coincidem.');
}

try {

    $pdo->beginTransaction();

    // Gera o hash do token recebido.
    $tokenHash = hash('sha256', $token);

    // Procura um token válido, não utilizado e não expirado.
    $sql = "SELECT Id_Recuperacao, Id_Usuario
            FROM recuperacao_senha
            WHERE Token = :token
            AND Utilizado = 0
            AND Data_Expiracao > NOW()
            FOR UPDATE";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':token' => $tokenHash
    ]);

    $recuperacao = $stmt->fetch();

    if (!$recuperacao) {
        $pdo->rollBack();

        exit('Este link é inválido, expirou ou já foi utilizado.');
    }

    // Cria o hash seguro da nova senha.
    $senhaHash = password_hash($novaSenha, PASSWORD_DEFAULT);

    // Atualiza a senha do usuário.
    $sql = "UPDATE usuario
            SET Senha = :senha
            WHERE Id_Usuario = :id_usuario";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':senha' => $senhaHash,
        ':id_usuario' => $recuperacao['Id_Usuario']
    ]);

    // Marca o token como utilizado.
    $sql = "UPDATE recuperacao_senha
            SET Utilizado = 1
            WHERE Id_Recuperacao = :id_recuperacao";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':id_recuperacao' => $recuperacao['Id_Recuperacao']
    ]);

    // Confirma as alterações no banco.
    $pdo->commit();

    echo '
        <!DOCTYPE html>
        <html lang="pt-BR">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Senha redefinida</title>
        </head>
        <body>
            <h2>Senha redefinida com sucesso!</h2>
            <p>Sua nova senha foi cadastrada.</p>
            <a href="../Páginas_PI/Projeto_PI.html">
                Voltar para o login
            </a>
        </body>
        </html>
    ';

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Erro ao redefinir senha: ' . $e->getMessage());

    http_response_code(500);

    echo 'Não foi possível redefinir sua senha. Tente novamente mais tarde.';
}
