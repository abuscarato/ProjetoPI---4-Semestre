<?php
declare(strict_types=1);

require_once __DIR__ . '/conexao.php';

try {
    $pdo->beginTransaction();

    $consulta = $pdo->query(
        'SELECT Id_Usuario, Senha FROM usuario'
    );

    $usuarios = $consulta->fetchAll();

    $atualizados = 0;

    $atualizar = $pdo->prepare(
        'UPDATE usuario
         SET Senha = :senha
         WHERE Id_Usuario = :id'
    );

    foreach ($usuarios as $usuario) {
        $senhaAtual = $usuario['Senha'];

        // Evita criptografar novamente uma senha que já possui hash.
        $informacoes = password_get_info($senhaAtual);

        if ($informacoes['algo'] !== null) {
            continue;
        }

        $senhaHash = password_hash(
            $senhaAtual,
            PASSWORD_DEFAULT
        );

        $atualizar->execute([
            'senha' => $senhaHash,
            'id' => $usuario['Id_Usuario']
        ]);

        $atualizados++;
    }

    $pdo->commit();

    echo "Migração concluída com sucesso!<br>";
    echo "Senhas atualizadas: " . $atualizados;

} catch (Throwable $erro) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Erro na migração de senhas: ' . $erro->getMessage());

    http_response_code(500);
    echo 'Não foi possível concluir a migração.';
}
