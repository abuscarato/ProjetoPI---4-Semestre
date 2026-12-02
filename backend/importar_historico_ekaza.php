<?php

declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/conexao.php';

// ==========================================
// CONFIGURAÇÕES
// ==========================================

$idMaquina = 8;

// Histórico diário em kWh
$historico = [
    '2026-11-23' => 1.86,
    '2026-11-24' => 1.62,
    '2026-11-25' => 1.53,
    '2026-11-26' => 1.53,
    '2026-11-27' => 1.25,
    '2026-11-28' => 1.81,
    '2026-11-29' => 1.82,
    '2026-11-30' => 1.80
];

$bloqueio = null;

try {

    // ==========================================
    // 1. VERIFICAR MÁQUINA
    // ==========================================

    $sqlMaquina = "
        SELECT Id_Maquina, Nm_Maquina, Potencia_Nominal
        FROM maquina
        WHERE Id_Maquina = :id
        LIMIT 1
    ";

    $stmtMaquina = $pdo->prepare($sqlMaquina);

    $stmtMaquina->execute([
        ':id' => $idMaquina
    ]);

    $maquina = $stmtMaquina->fetch();

    if (!$maquina) {
        throw new Exception(
            'Máquina não encontrada no cadastro.'
        );
    }

    $potenciaNominal = (float) $maquina['Potencia_Nominal'];

    // ==========================================
    // 2. BLOQUEAR EXECUÇÕES SIMULTÂNEAS
    // ==========================================

    $arquivoBloqueio = __DIR__ . '/importacao_historico.lock';

    $bloqueio = fopen($arquivoBloqueio, 'c');

    if ($bloqueio === false) {
        throw new Exception(
            'Não foi possível criar o arquivo de bloqueio.'
        );
    }

    if (!flock($bloqueio, LOCK_EX | LOCK_NB)) {
        throw new Exception(
            'Já existe uma importação em andamento.'
        );
    }

    // ==========================================
    // 3. INICIAR TRANSAÇÃO
    // ==========================================

    $pdo->beginTransaction();

    $inseridos = [];
    $ignorados = [];

    // Obter próximo código disponível
    $stmtCodigo = $pdo->query("
        SELECT COALESCE(MAX(Cd_Medicao), 0) + 1
        FROM medicao_energia
    ");

    $proximoCodigo = (int) $stmtCodigo->fetchColumn();

    // ==========================================
    // 4. PREPARAR CONSULTA
    // ==========================================

    $sqlExiste = "
        SELECT Cd_Medicao
        FROM medicao_energia
        WHERE Id_Maquina = :maquina
          AND Data_Medicao = :data
        LIMIT 1
    ";

    $stmtExiste = $pdo->prepare($sqlExiste);

    $sqlInserir = "
        INSERT INTO medicao_energia (
            Cd_Medicao,
            Id_Maquina,
            Data_Medicao,
            Valor_Medicao,
            Calculo_Medicao,
            Potencia_Nominal,
            Horas_Operacao,
            Consumo_Medicao,
            Eficiencia
        ) VALUES (
            :codigo,
            :maquina,
            :data,
            :valor,
            :calculo,
            :nominal,
            :horas,
            :consumo,
            :eficiencia
        )
    ";

    $stmtInserir = $pdo->prepare($sqlInserir);

    // ==========================================
    // 5. IMPORTAR HISTÓRICO
    // ==========================================

    foreach ($historico as $data => $consumoKwh) {

        $stmtExiste->execute([
            ':maquina' => $idMaquina,
            ':data' => $data
        ]);

        $registroExistente = $stmtExiste->fetch();

        if ($registroExistente) {

            $ignorados[] = [
                'data' => $data,
                'motivo' => 'Já existe uma medição para esse dia.'
            ];

            continue;
        }

        // Converter kWh para Wh
        $consumoWh = $consumoKwh * 1000;

        $stmtInserir->execute([
            ':codigo' => $proximoCodigo,
            ':maquina' => $idMaquina,
            ':data' => $data,

            // Consumo diário informado pelo aplicativo, em Wh
            ':valor' => $consumoWh,
            ':calculo' => $consumoWh,

            ':nominal' => $potenciaNominal,

            // Dados não disponíveis no histórico
            ':horas' => 0,
            ':eficiencia' => 0,

            // Consumo diário em kWh
            ':consumo' => $consumoKwh
        ]);

        $inseridos[] = [
            'codigo' => $proximoCodigo,
            'data' => $data,
            'consumo_kwh' => $consumoKwh
        ];

        $proximoCodigo++;
    }

    // ==========================================
    // 6. CONFIRMAR IMPORTAÇÃO
    // ==========================================

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Histórico EKAZA importado com sucesso.',
        'maquina' => $maquina['Nm_Maquina'],
        'id_maquina' => $idMaquina,
        'registros_inseridos' => count($inseridos),
        'registros_ignorados' => count($ignorados),
        'dados_inseridos' => $inseridos,
        'dados_ignorados' => $ignorados
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} catch (Throwable $erro) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => $erro->getMessage()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} finally {

    if (is_resource($bloqueio)) {
        flock($bloqueio, LOCK_UN);
        fclose($bloqueio);
    }
}
