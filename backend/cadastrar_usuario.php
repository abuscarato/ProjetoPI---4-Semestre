<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/conexao.php';

function responder(int $status, string $mensagem): void
{
    http_response_code($status);

    echo json_encode(
        ['sucesso' => $status >= 200 && $status < 300, 'mensagem' => $mensagem],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(405, 'Método não permitido.');
}

$nome = trim($_POST['nome'] ?? '');
$email = trim($_POST['email'] ?? '');
$senha = $_POST['senha'] ?? '';

if ($nome === '' || $email === '' || $senha === '') {
    responder(400, 'Preencha todos os campos.');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    responder(400, 'Informe um e-mail válido.');
}

if (strlen($senha) < 6) {
    responder(400, 'A senha deve ter pelo menos 6 caracteres.');
}

try {
    // Verifica se o e-mail já está cadastrado.
    $consulta = $pdo->prepare(
        'SELECT Id_Usuario FROM usuario WHERE Email = :email LIMIT 1'
    );

    $consulta->execute(['email' => $email]);

    if ($consulta->fetch()) {
        responder(409, 'Esse e-mail já está cadastrado.');
    }

    // Criptografa a senha antes de armazená-la.
    $senhaHash = password_hash($senha, PASSWORD_DEFAULT);

    // Insere o novo usuário.
    $inserir = $pdo->prepare(
        'INSERT INTO usuario (Nm_Usuario, Email, Senha)
         VALUES (:nome, :email, :senha)'
    );

    $inserir->execute([
        'nome' => $nome,
        'email' => $email,
        'senha' => $senhaHash
    ]);

    responder(201, 'Cadastro realizado com sucesso! Faça login para continuar.');

} catch (PDOException $erro) {
    error_log('Erro ao cadastrar usuário: ' . $erro->getMessage());

    responder(500, 'Não foi possível realizar o cadastro. Verifique os dados e tente novamente.');
}
