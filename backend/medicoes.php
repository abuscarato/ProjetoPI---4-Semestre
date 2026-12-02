
<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/conexao.php';

try {

    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        echo json_encode(['error' => 'Método não permitido.']);
        exit;
    }

    $machineId = filter_input(INPUT_GET, 'machineId', FILTER_VALIDATE_INT);

    if (!$machineId || $machineId <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'ID da máquina inválido.']);
        exit;
    }

    // BUSCAR TODAS AS MEDIÇÕES DA MÁQUINA
    // O índice comparativo é calculado com o consumo estimado cadastrado.

    $sql = "
        SELECT
            me.Cd_Medicao AS id,
            me.Id_Maquina AS machineId,
            me.Data_Medicao AS measurementDate,
            me.Valor_Medicao AS measurementValue,
            me.Calculo_Medicao AS calculation,
            me.Potencia_Nominal AS power,
            me.Horas_Operacao AS operatingHours,
            me.Consumo_Medicao AS consumption,

            CASE
                WHEN me.Consumo_Medicao > 0
                THEN (m.consumo_estimado / me.Consumo_Medicao) * 100
                ELSE NULL
            END AS efficiency

        FROM medicao_energia AS me

        INNER JOIN maquina AS m
            ON m.Id_Maquina = me.Id_Maquina

        WHERE me.Id_Maquina = :machineId

        ORDER BY me.Data_Medicao DESC, me.Cd_Medicao DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':machineId' => $machineId]);

    $measurements = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // BUSCAR INDICADORES DA DATA MAIS RECENTE

    $sqlSummary = "
        SELECT
            COUNT(*) AS readingsCount,

            COALESCE(SUM(me.Consumo_Medicao), 0) AS consumptionKwh,

            CASE
                WHEN SUM(me.Consumo_Medicao) > 0
                THEN (
                    MAX(m.consumo_estimado) /
                    SUM(me.Consumo_Medicao)
                ) * 100
                ELSE NULL
            END AS efficiencyPercent,

            SUM(me.Horas_Operacao) AS activeHours,

            MAX(me.Data_Medicao) AS latestMeasurementAt

        FROM medicao_energia AS me

        INNER JOIN maquina AS m
            ON m.Id_Maquina = me.Id_Maquina

        WHERE me.Id_Maquina = :machineId

        AND DATE(me.Data_Medicao) = (
            SELECT MAX(DATE(me2.Data_Medicao))
            FROM medicao_energia AS me2
            WHERE me2.Id_Maquina = :machineIdDate
        )
    ";

    $stmtSummary = $pdo->prepare($sqlSummary);

    $stmtSummary->execute([
        ':machineId' => $machineId,
        ':machineIdDate' => $machineId
    ]);

    $summary = $stmtSummary->fetch(PDO::FETCH_ASSOC);

    // FORMATAR OS VALORES NUMÉRICOS

    foreach ($measurements as &$measurement) {

        $measurement['id'] = (int) $measurement['id'];

        $measurement['machineId'] = (int) $measurement['machineId'];

        $measurement['measurementValue'] =
            (float) $measurement['measurementValue'];

        $measurement['calculation'] =
            (float) $measurement['calculation'];

        $measurement['power'] =
            (float) $measurement['power'];

        $measurement['operatingHours'] =
            (float) $measurement['operatingHours'];

        $measurement['consumption'] =
            (float) $measurement['consumption'];

        $measurement['efficiency'] =
            $measurement['efficiency'] !== null
                ? (float) $measurement['efficiency']
                : null;
    }

    unset($measurement);

    // RETORNAR OS DADOS EM JSON

    echo json_encode([
        'machineId' => (int) $machineId,

        'readingsCount' => (int) $summary['readingsCount'],

        'consumptionKwh' =>
            (float) $summary['consumptionKwh'],

        'efficiencyPercent' =>
            $summary['efficiencyPercent'] !== null
                ? (float) $summary['efficiencyPercent']
                : null,

        'activeHours' =>
            $summary['activeHours'] !== null
                ? (float) $summary['activeHours']
                : null,

        'latestMeasurementAt' =>
            $summary['latestMeasurementAt'],

        'measurements' => $measurements

    ], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {

    http_response_code(500);

    error_log('Erro ao consultar medições: ' . $e->getMessage());

    echo json_encode([
        'error' => 'Erro ao consultar medições.'
    ], JSON_UNESCAPED_UNICODE);
}
