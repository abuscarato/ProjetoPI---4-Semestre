
<?php

session_start();

// Limpa todas as variáveis da sessão.
$_SESSION = [];

// Remove o cookie da sessão.
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Encerra a sessão.
session_destroy();

// Redireciona para a tela inicial.
header('Location: ../Páginas_PI/Projeto_PI.html');
exit;
