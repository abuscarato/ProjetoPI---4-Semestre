
<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {

    require_once __DIR__ . '/conexao.php';

    // ==========================================
    // CARREGAR EQUIPAMENTOS PARA O FILTRO
    // ==========================================

    if (isset($_GET['machines']) && $_GET['machines'] === '1') {

        $sqlMaquinas = "
            SELECT
                Id_Maquina AS id,
                Nm_Maquina AS name,
                Cd_Equipamento AS machineCode
            FROM maquina
            ORDER BY Nm_Maquina ASC
        ";

        $consultaMaquinas = $pdo->query($sqlMaquinas);
        $maquinas = $consultaMaquinas->fetchAll(PDO::FETCH_ASSOC);

        foreach ($maquinas as &$maquina) {
            $maquina['id'] = (int) $maquina['id'];
        }

        unset($maquina);

        echo json_encode([
            'success' => true,
            'machines' => $maquinas
        ], JSON_UNESCAPED_UNICODE |
           JSON_UNESCAPED_SLASHES |
           JSON_INVALID_UTF8_SUBSTITUTE);

        exit;
    }

    // ==========================================
    // VALIDAR PERÍODO
    // ==========================================

    $periodo = $_GET['report'] ?? 'daily';

    $periodosValidos = [
        'daily',
        'weekly',
        'monthly',
        'quarterly',
        'semiannual',
        'annual'
    ];

    if (!in_array($periodo, $periodosValidos, true)) {

        http_response_code(400);

        echo json_encode([
            'success' => false,
            'message' => 'Período inválido.'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    // ==========================================
    // VALIDAR FILTRO DE EQUIPAMENTO
    // ==========================================

    $machineId = null;

    if (isset($_GET['machineId']) && $_GET['machineId'] !== '') {

        $machineId = filter_var(
            $_GET['machineId'],
            FILTER_VALIDATE_INT
        );

        if ($machineId === false || $machineId <= 0) {

            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Identificador de equipamento inválido.'
            ], JSON_UNESCAPED_UNICODE);

            exit;
        }
    }

    // ==========================================
    // DEFINIR INTERVALO DE DATAS
    // ==========================================

    $timezone = new DateTimeZone('America/Sao_Paulo');
    $hoje = new DateTimeImmutable('today', $timezone);

    switch ($periodo) {

        case 'daily':
            $inicio = $hoje;
            break;

        case 'weekly':
            $inicio = $hoje->modify('-6 days');
            break;

        case 'monthly':
            $inicio = $hoje->modify('-29 days');
            break;

        case 'quarterly':
            $inicio = $hoje->modify('-3 months');
            break;

        case 'semiannual':
            $inicio = $hoje->modify('-6 months');
            break;

        case 'annual':
            $inicio = $hoje->modify('-1 year');
            break;

        default:
            $inicio = $hoje;
            break;
    }

    $dataInicio = $inicio->format('Y-m-d');
    $dataFim = $hoje->format('Y-m-d');

    // Inclui todo o dia final do período.
    $dataFimExclusiva = $hoje
        ->modify('+1 day')
        ->format('Y-m-d');

    // ==========================================
    // CONSULTAR EQUIPAMENTOS E MEDIÇÕES
    // ==========================================

    $sql = "
        SELECT
            m.Id_Maquina AS id,
            m.Nm_Maquina AS name,
            m.Cd_Equipamento AS machineCode,
            m.Setor AS sector,
            m.Potencia_Nominal AS nominalPowerKw,

            COALESCE(
                SUM(me.Consumo_Medicao),
                0
            ) AS consumptionKwh,

            AVG(me.Eficiencia) AS efficiencyPercent,

            COALESCE(
                SUM(me.Horas_Operacao),
                0
            ) AS activeHours,

            COUNT(DISTINCT me.Data_Medicao) AS daysInUse,

            COUNT(me.Cd_Medicao) AS readingsCount,

            COUNT(me.Eficiencia) AS efficiencyReadingsCount

        FROM maquina AS m

        LEFT JOIN medicao_energia AS me
            ON me.Id_Maquina = m.Id_Maquina
            AND me.Data_Medicao >= :dataInicio
            AND me.Data_Medicao < :dataFimExclusiva
    ";

    if ($machineId !== null) {
        $sql .= "
            WHERE m.Id_Maquina = :machineId
        ";
    }

    $sql .= "
        GROUP BY
            m.Id_Maquina,
            m.Nm_Maquina,
            m.Cd_Equipamento,
            m.Setor,
            m.Potencia_Nominal

        ORDER BY
            m.Nm_Maquina ASC
    ";

    $consulta = $pdo->prepare($sql);

    $consulta->bindValue(
        ':dataInicio',
        $dataInicio,
        PDO::PARAM_STR
    );

    $consulta->bindValue(
        ':dataFimExclusiva',
        $dataFimExclusiva,
        PDO::PARAM_STR
    );

    if ($machineId !== null) {
        $consulta->bindValue(
            ':machineId',
            $machineId,
            PDO::PARAM_INT
        );
    }

    $consulta->execute();

    $maquinas = $consulta->fetchAll(PDO::FETCH_ASSOC);

    // ==========================================
    // INICIALIZAR INDICADORES
    // ==========================================

    $consumoTotal = 0;
    $horasTotais = 0;
    $maiorPotencia = null;

    $somaEficiencia = 0;
    $totalLeiturasEficiencia = 0;

    // ==========================================
    // PROCESSAR DADOS DOS EQUIPAMENTOS
    // ==========================================

    foreach ($maquinas as &$maquina) {

        $maquina['id'] = (int) $maquina['id'];

        $maquina['nominalPowerKw'] =
            $maquina['nominalPowerKw'] !== null
                ? (float) $maquina['nominalPowerKw']
                : null;

        $maquina['consumptionKwh'] =
            (float) $maquina['consumptionKwh'];

        $maquina['efficiencyPercent'] =
            $maquina['efficiencyPercent'] !== null
                ? (float) $maquina['efficiencyPercent']
                : null;

        $maquina['activeHours'] =
            (float) $maquina['activeHours'];

        $maquina['daysInUse'] =
            (int) $maquina['daysInUse'];

        $maquina['readingsCount'] =
            (int) $maquina['readingsCount'];

        $maquina['efficiencyReadingsCount'] =
            (int) $maquina['efficiencyReadingsCount'];

        $consumoTotal += $maquina['consumptionKwh'];

        $horasTotais += $maquina['activeHours'];

        if ($maquina['nominalPowerKw'] !== null) {

            $maiorPotencia = max(
                $maiorPotencia ?? 0,
                $maquina['nominalPowerKw']
            );
        }

        // Eficiência ponderada somente pelas medições válidas.
        if (
            $maquina['efficiencyPercent'] !== null
            && $maquina['efficiencyReadingsCount'] > 0
        ) {

            $somaEficiencia +=
                $maquina['efficiencyPercent']
                * $maquina['efficiencyReadingsCount'];

            $totalLeiturasEficiencia +=
                $maquina['efficiencyReadingsCount'];
        }
    }

    unset($maquina);

    // ==========================================
    // CALCULAR EFICIÊNCIA MÉDIA GERAL
    // ==========================================

    $eficienciaMedia = $totalLeiturasEficiencia > 0
        ? $somaEficiencia / $totalLeiturasEficiencia
        : null;

    // ==========================================
    // RETORNAR RESULTADO
    // ==========================================

    echo json_encode([

        'success' => true,

        'period' => $periodo,

        'machineId' => $machineId,

        'startDate' => $dataInicio,

        'endDate' => $dataFim,

        'totalConsumptionKwh' => $consumoTotal,

        'averageEfficiencyPercent' => $eficienciaMedia,

        'activeHours' => $horasTotais,

        'peakPowerKw' => $maiorPotencia,

        'machines' => $maquinas

    ], JSON_UNESCAPED_UNICODE |
       JSON_UNESCAPED_SLASHES |
       JSON_INVALID_UTF8_SUBSTITUTE);

} catch (Throwable $e) {

    error_log('Erro no relatório: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([

        'success' => false,

        'message' => 'Ocorreu um erro ao consultar os relatórios.'

    ], JSON_UNESCAPED_UNICODE |
       JSON_INVALID_UTF8_SUBSTITUTE);
}
