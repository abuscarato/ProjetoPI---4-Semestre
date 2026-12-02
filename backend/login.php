
<?php

session_start();

require_once __DIR__ . '/conexao.php';

// Receber os dados do formulário
$email = trim($_POST['email'] ?? '');
$senha = $_POST['password'] ?? '';

if (empty($email) || empty($senha)) {
    die("Preencha o e-mail e a senha.");
}

try {

    // Consultar o usuário pelo e-mail
    $sql = "SELECT Id_Usuario, Nm_Usuario, Email, Senha
            FROM usuario
            WHERE Email = :email
            LIMIT 1";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':email' => $email
    ]);

    $usuario = $stmt->fetch();

    // Validar a senha
    if ($usuario && password_verify($senha, $usuario['Senha'])) {

        // Renovar o identificador da sessão após autenticação
        session_regenerate_id(true);

        // Criar sessão do usuário
        $_SESSION['id_usuario'] = $usuario['Id_Usuario'];
        $_SESSION['nome_usuario'] = $usuario['Nm_Usuario'];
        $_SESSION['email_usuario'] = $usuario['Email'];

        // Redirecionar para o sistema
        header('Location: ../Páginas_PI/otimizacoes.html');
        exit;

    } else {

        echo "<script>
            alert('E-mail ou senha inválidos.');
            window.location.href = '../Páginas_PI/Projeto_PI.html';
        </script>";

    }

} catch (PDOException $e) {

    die("Erro ao realizar login: " . $e->getMessage());

}
