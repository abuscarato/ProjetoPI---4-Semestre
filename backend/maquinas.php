
<?php

// CRUD e relatórios para o esquema MariaDB importado pelo XAMPP.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function readJsonBody(): array
{
    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody === false ? '' : $rawBody, true);

    if (!is_array($payload)) {
        respond(400, ['error' => 'Envie os dados em formato JSON válido.']);
    }

    return $payload;
}

function textLength(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }

    $length = preg_match_all('/./us', $value, $unused);
    return $length === false ? strlen($value) : $length;
}

function normalizeMachine(array $payload): array
{
    $name = trim($payload['name'] ?? '');
    $code = trim($payload['machineCode'] ?? '');
    $sector = trim($payload['sector'] ?? '');
    $power = $payload['nominalPowerKw'] ?? null;
    $estimatedConsumption = $payload['estimatedConsumptionKwh'] ?? 0;

    if ($name === '' || textLength($name) > 100) {
        respond(422, ['error' => 'Informe o nome da máquina.']);
    }

    if ($code === '' || textLength($code) > 30) {
        respond(422, ['error' => 'Informe o código do equipamento.']);
    }

    if ($sector === '' || textLength($sector) > 100) {
        respond(422, ['error' => 'Informe o setor.']);
    }

    if (!is_numeric($power) || (float)$power <= 0) {
        respond(422, ['error' => 'Informe uma potência válida.']);
    }

    if (!is_numeric($estimatedConsumption) || (float)$estimatedConsumption < 0) {
        respond(422, ['error' => 'Informe um consumo estimado válido (zero ou maior).']);
    }

    return [
        'name' => $name,
        'machineCode' => $code,
        'sector' => $sector,
        'nominalPowerKw' => (float)$power,
        'estimatedConsumptionKwh' => (float)$estimatedConsumption
    ];
}

function machineIdFromPayload(array $payload): int
{
    $id = filter_var(
        $payload['id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if ($id === false || $id === null || $id <= 0) {
        respond(422, ['error' => 'Informe um ID de máquina válido.']);
    }

    return $id;
}

function dbConfig(): array
{
    return [
        'host' => '127.0.0.1',
        'port' => '3306',
        'name' => 'sistema monitoramento',
        'user' => 'root',
        'password' => '',
    ];
}

function formatDateRange(string $period, DateTimeZone $timeZone): array
{
    $today = new DateTimeImmutable('today', $timeZone);

    switch ($period) {
        case 'daily':
            $start = $today;
            break;

        case 'weekly':
            $start = $today->modify('-6 days');
            break;

        case 'monthly':
            $start = $today->modify('-29 days');
            break;

        case 'quarterly':
            $start = $today->modify('-3 months');
            break;

        case 'semiannual':
            $start = $today->modify('-6 months');
            break;

        case 'annual':
            $start = $today->modify('-1 year');
            break;

        default:
            throw new InvalidArgumentException('Período inválido.');
    }

    return [
        $start->format('Y-m-d'),
        $today->format('Y-m-d')
    ];
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if (!in_array($method, ['GET', 'POST', 'PUT', 'DELETE'], true)) {
    header('Allow: GET, POST, PUT, DELETE');
    respond(405, ['error' => 'Método não permitido.']);
}

if (!extension_loaded('pdo_mysql')) {
    respond(503, ['error' => 'O PHP precisa da extensão pdo_mysql habilitada para acessar o MariaDB do XAMPP.']);
}

$machineIdLockAcquired = false;

try {
    $config = dbConfig();

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $config['host'],
        $config['port'],
        $config['name']
    );

    $pdo = new PDO($dsn, $config['user'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    // CONSULTAS GET
    if ($method === 'GET') {

        // ANÁLISE DE CONSUMO DE UMA MÁQUINA
        if (isset($_GET['analysis']) && $_GET['analysis'] === '1') {

            $machineId = filter_var(
                $_GET['machineId'] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($machineId === false || $machineId === null || $machineId <= 0) {
                respond(422, [
                    'error' => 'Informe um ID de máquina válido para realizar a análise.'
                ]);
            }

            // Busca os dados cadastrais e o consumo estimado da máquina.
            $machineStatement = $pdo->prepare(
            'SELECT
                Id_Maquina AS id,
                Cd_Equipamento AS machineCode,
                Nm_Maquina AS name,
                Setor AS sector,
                Potencia_Nominal AS nominalPowerKw,
                (consumo_estimado) AS estimatedConsumptionKwh
                FROM maquina
                WHERE Id_Maquina = :machine_id
                LIMIT 1'
            );

            $machineStatement->execute([
                'machine_id' => $machineId
            ]);

            $machine = $machineStatement->fetch();

            if (!$machine) {
                respond(404, [
                    'error' => 'Máquina não encontrada.'
                ]);
            }

            // Busca todas as medições registradas para a máquina.
            $measurementStatement = $pdo->prepare(
                'SELECT
                    Cd_Medicao AS measurementId,
                    DATE_FORMAT(Data_Medicao, "%Y-%m-%d") AS measurementDate,
                    Consumo_Medicao AS consumptionKwh
                 FROM medicao_energia
                 WHERE Id_Maquina = :machine_id
                 ORDER BY Data_Medicao ASC, Cd_Medicao ASC'
            );

            $measurementStatement->execute([
                'machine_id' => $machineId
            ]);

            $measurements = $measurementStatement->fetchAll();

            // Converte os valores numéricos para o formato esperado pelo JavaScript.
            $machine['id'] = (int)$machine['id'];

            $machine['nominalPowerKw'] = (float)$machine['nominalPowerKw'];

            $machine['estimatedConsumptionKwh'] =
                $machine['estimatedConsumptionKwh'] === null
                    ? 0.0
                    : (float)$machine['estimatedConsumptionKwh'];

            foreach ($measurements as &$measurement) {
                $measurement['measurementId'] =
                    (int)$measurement['measurementId'];

                $measurement['consumptionKwh'] =
                    (float)$measurement['consumptionKwh'];
            }

            unset($measurement);

            respond(200, [
                'success' => true,
                'machine' => $machine,
                'measurements' => $measurements
            ]);
        }


        $reportPeriod = isset($_GET['report']) && is_string($_GET['report'])
            ? trim($_GET['report'])
            : 'daily';

        $machineCode = isset($_GET['machineCode']) && is_string($_GET['machineCode'])
            ? trim($_GET['machineCode'])
            : '';

        // Consulta de medições de uma máquina específica.
        if ($machineCode !== '') {

            $date = (new DateTimeImmutable(
                'today',
                new DateTimeZone(getenv('REPORT_TIME_ZONE') ?: 'America/Sao_Paulo')
            ))->format('Y-m-d');

            $statement = $pdo->prepare(
                'SELECT
                    m.Cd_Equipamento AS machineCode,
                    m.Nm_Maquina AS machineName,
                    m.consumo_estimado AS estimatedConsumptionKwh,
                    COALESCE(SUM(me.Consumo_Medicao), 0) AS consumptionKwh,
                    AVG(me.Eficiencia) AS efficiencyPercent,
                    SUM(me.Horas_Operacao) AS activeHours,
                    MAX(me.Data_Medicao) AS latestMeasurementAt,
                    COUNT(me.Cd_Medicao) AS readingsCount
                 FROM maquina AS m
                 LEFT JOIN medicao_energia AS me
                    ON me.Id_Maquina = m.Id_Maquina
                    AND me.Data_Medicao = :measurement_date
                 WHERE m.Cd_Equipamento = :machine_code
                 GROUP BY
                    m.Id_Maquina,
                    m.Cd_Equipamento,
                    m.Nm_Maquina,
                    m.consumo_estimado'
            );

            $statement->execute([
                'measurement_date' => $date,
                'machine_code' => $machineCode
            ]);

            $reading = $statement->fetch();

            if (!$reading) {
                respond(404, ['error' => 'Máquina não encontrada no banco.']);
            }

            $reading['consumptionKwh'] = (float)$reading['consumptionKwh'];
            $reading['estimatedConsumptionKwh'] = (float)$reading['estimatedConsumptionKwh'];

            $reading['efficiencyPercent'] = $reading['efficiencyPercent'] === null
                ? null
                : (float)$reading['efficiencyPercent'];

            $reading['activeHours'] = $reading['activeHours'] === null
                ? null
                : (float)$reading['activeHours'];

            $reading['readingsCount'] = (int)$reading['readingsCount'];

            respond(200, $reading);
        }

        // Relatórios: executados somente quando o parâmetro report for enviado.
        if (isset($_GET['report'])) {

            $validPeriods = [
                'daily',
                'weekly',
                'monthly',
                'quarterly',
                'semiannual',
                'annual'
            ];

            if (!in_array($reportPeriod, $validPeriods, true)) {
                respond(400, ['error' => 'Período inválido.']);
            }

            try {
                $timeZone = new DateTimeZone(
                    getenv('REPORT_TIME_ZONE') ?: 'America/Sao_Paulo'
                );
            } catch (Throwable) {
                respond(500, ['error' => 'O fuso horário do relatório está configurado incorretamente.']);
            }

            [$startDate, $endDate] = formatDateRange($reportPeriod, $timeZone);

            $statement = $pdo->prepare(
                'SELECT
                    m.Id_Maquina AS id,
                    m.Cd_Equipamento AS machineCode,
                    m.Nm_Maquina AS name,
                    m.Setor AS sector,
                    m.Potencia_Nominal AS nominalPowerKw,
                    m.consumo_estimado AS estimatedConsumptionKwh,
                    COALESCE(SUM(me.Consumo_Medicao), 0) AS consumptionKwh,
                    AVG(me.Eficiencia) AS efficiencyPercent,
                    SUM(me.Horas_Operacao) AS activeHours,
                    COUNT(DISTINCT me.Data_Medicao) AS daysInUse,
                    COUNT(me.Cd_Medicao) AS readingsCount
                 FROM maquina AS m
                 LEFT JOIN medicao_energia AS me
                    ON me.Id_Maquina = m.Id_Maquina
                    AND me.Data_Medicao >= :start_date
                    AND me.Data_Medicao < DATE_ADD(:end_date, INTERVAL 1 DAY)
                 GROUP BY
                    m.Id_Maquina,
                    m.Cd_Equipamento,
                    m.Nm_Maquina,
                    m.Setor,
                    m.Potencia_Nominal,
                    m.consumo_estimado
                 ORDER BY m.Nm_Maquina, m.Id_Maquina'
            );

            $statement->execute([
                'start_date' => $startDate,
                'end_date' => $endDate
            ]);

            $reportMachines = $statement->fetchAll();

            $totalConsumption = 0.0;
            $totalActiveHours = 0.0;
            $peakPower = null;
            $efficiencyWeightedSum = 0.0;
            $efficiencyCount = 0;

            foreach ($reportMachines as &$machine) {
                $machine['id'] = (int)$machine['id'];
                $machine['nominalPowerKw'] = (float)$machine['nominalPowerKw'];
                $machine['estimatedConsumptionKwh'] = (float)$machine['estimatedConsumptionKwh'];
                $machine['consumptionKwh'] = (float)$machine['consumptionKwh'];

                $machine['efficiencyPercent'] = $machine['efficiencyPercent'] === null
                    ? null
                    : (float)$machine['efficiencyPercent'];

                $machine['activeHours'] = $machine['activeHours'] === null
                    ? null
                    : (float)$machine['activeHours'];

                $machine['daysInUse'] = (int)$machine['daysInUse'];
                $machine['readingsCount'] = (int)$machine['readingsCount'];

                $totalConsumption += $machine['consumptionKwh'];

                $peakPower = max(
                    $peakPower ?? 0,
                    $machine['nominalPowerKw']
                );

                if ($machine['activeHours'] !== null) {
                    $totalActiveHours += $machine['activeHours'];
                }

                if ($machine['efficiencyPercent'] !== null) {
                    $efficiencyWeightedSum +=
                        $machine['efficiencyPercent'] * $machine['readingsCount'];

                    $efficiencyCount += $machine['readingsCount'];
                }
            }

            unset($machine);

            respond(200, [
                'success' => true,
                'period' => $reportPeriod,
                'startDate' => $startDate,
                'endDate' => $endDate,
                'totalConsumptionKwh' => $totalConsumption,
                'averageEfficiencyPercent' => $efficiencyCount > 0
                    ? $efficiencyWeightedSum / $efficiencyCount
                    : null,
                'activeHours' => $totalActiveHours,
                'peakPowerKw' => $peakPower,
                'machines' => $reportMachines,
            ]);
        }

        // Listagem normal das máquinas, incluindo consumo estimado.
        $statement = $pdo->query(
            'SELECT
                Id_Maquina AS id,
                Cd_Equipamento AS machineCode,
                Nm_Maquina AS name,
                Setor AS sector,
                Potencia_Nominal AS nominalPowerKw,
                consumo_estimado AS estimatedConsumptionKwh
             FROM maquina
             ORDER BY Id_Maquina ASC'
        );

        $machines = $statement->fetchAll();

        foreach ($machines as &$machine) {
            $machine['id'] = (int)$machine['id'];
            $machine['nominalPowerKw'] = (float)$machine['nominalPowerKw'];
            $machine['estimatedConsumptionKwh'] = (float)$machine['estimatedConsumptionKwh'];
        }

        unset($machine);

        respond(200, ['machines' => $machines]);
    }

    // CADASTRO POST
    $payload = readJsonBody();

    if ($method === 'POST') {

        $machine = normalizeMachine($payload);

        // Impede o cadastro de uma máquina com código de equipamento já utilizado.
        $duplicateCode = $pdo->prepare(
            'SELECT Id_Maquina
             FROM maquina
             WHERE Cd_Equipamento = :machine_code
             LIMIT 1'
        );

        $duplicateCode->execute([
            'machine_code' => $machine['machineCode']
        ]);

        if ($duplicateCode->fetch()) {
            respond(409, [
                'error' => 'Já existe uma máquina cadastrada com esse código de equipamento.'
            ]);
        }

        $pdo->beginTransaction();

        $autoIncrement = $pdo->prepare(
            'SELECT EXTRA
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME = :table_name
             AND COLUMN_NAME = :column_name'
        );

        $autoIncrement->execute([
            'table_name' => 'maquina',
            'column_name' => 'Id_Maquina'
        ]);

        $hasAutoIncrement = str_contains(
            (string)$autoIncrement->fetchColumn(),
            'auto_increment'
        );

        $values = [
            'name' => $machine['name'],
            'machine_code' => $machine['machineCode'],
            'sector' => $machine['sector'],
            'power' => $machine['nominalPowerKw'],
            'estimated_consumption' => $machine['estimatedConsumptionKwh'],
        ];

        if ($hasAutoIncrement) {

            $statement = $pdo->prepare(
                'INSERT INTO maquina
                    (Nm_Maquina, Cd_Equipamento, Setor, Potencia_Nominal, consumo_estimado)
                 VALUES
                    (:name, :machine_code, :sector, :power, :estimated_consumption)'
            );

            $statement->execute($values);
            $id = (int)$pdo->lastInsertId();

        } else {

            $lock = $pdo->query(
                "SELECT GET_LOCK('ecmonitor_maquina_insert', 10)"
            )->fetchColumn();

            if ((int)$lock !== 1) {
                throw new RuntimeException(
                    'Não foi possível reservar um ID para a nova máquina.'
                );
            }

            $machineIdLockAcquired = true;

            $id = (int)$pdo->query(
                'SELECT COALESCE(MAX(Id_Maquina), 0) + 1 FROM maquina'
            )->fetchColumn();

            $statement = $pdo->prepare(
                'INSERT INTO maquina
                    (Id_Maquina, Nm_Maquina, Cd_Equipamento, Setor, Potencia_Nominal, consumo_estimado)
                 VALUES
                    (:id, :name, :machine_code, :sector, :power, :estimated_consumption)'
            );

            $statement->execute(['id' => $id] + $values);
        }

        $pdo->commit();

        if ($machineIdLockAcquired) {
            $pdo->query("SELECT RELEASE_LOCK('ecmonitor_maquina_insert')");
            $machineIdLockAcquired = false;
        }

        respond(201, [
            'machine' => [
                'id' => $id,
                'name' => $machine['name'],
                'machineCode' => $machine['machineCode'],
                'sector' => $machine['sector'],
                'nominalPowerKw' => $machine['nominalPowerKw'],
                'estimatedConsumptionKwh' => $machine['estimatedConsumptionKwh'],
            ]
        ]);
    }

    // ATUALIZAÇÃO PUT
    $id = machineIdFromPayload($payload);

    if ($method === 'PUT') {

        $machine = normalizeMachine($payload);

        // Impede que a edição utilize o código de outra máquina.
        $duplicateCode = $pdo->prepare(
            'SELECT Id_Maquina
             FROM maquina
             WHERE Cd_Equipamento = :machine_code
               AND Id_Maquina <> :id
             LIMIT 1'
        );

        $duplicateCode->execute([
            'machine_code' => $machine['machineCode'],
            'id' => $id
        ]);

        if ($duplicateCode->fetch()) {
            respond(409, [
                'error' => 'Já existe outra máquina cadastrada com esse código de equipamento.'
            ]);
        }

        $statement = $pdo->prepare(
            'UPDATE maquina
             SET Nm_Maquina = :name,
                 Cd_Equipamento = :machine_code,
                 Setor = :sector,
                 Potencia_Nominal = :power,
                 consumo_estimado = :estimated_consumption
             WHERE Id_Maquina = :id'
        );

        $statement->execute([
            'name' => $machine['name'],
            'machine_code' => $machine['machineCode'],
            'sector' => $machine['sector'],
            'power' => $machine['nominalPowerKw'],
            'estimated_consumption' => $machine['estimatedConsumptionKwh'],
            'id' => $id,
        ]);

        if ($statement->rowCount() === 0) {
            $exists = $pdo->prepare(
                'SELECT 1 FROM maquina WHERE Id_Maquina = :id'
            );

            $exists->execute(['id' => $id]);

            if (!$exists->fetchColumn()) {
                respond(404, ['error' => 'Máquina não encontrada.']);
            }
        }

        respond(200, [
            'machine' => ['id' => $id] + $machine
        ]);
    }

    // EXCLUSÃO DELETE
    $statement = $pdo->prepare(
        'DELETE FROM maquina WHERE Id_Maquina = :id'
    );

    $statement->execute(['id' => $id]);

    if ($statement->rowCount() === 0) {
        respond(404, ['error' => 'Máquina não encontrada.']);
    }

    respond(200, ['message' => 'Máquina excluída com sucesso.']);

} catch (PDOException $error) {

    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($machineIdLockAcquired && isset($pdo) && $pdo instanceof PDO) {
        $pdo->query("SELECT RELEASE_LOCK('ecmonitor_maquina_insert')");
    }

    error_log('Falha no CRUD MariaDB de máquinas: ' . $error->getMessage());

    $driverErrorCode = (int)($error->errorInfo[1] ?? 0);

    if ($driverErrorCode === 1062) {
        respond(409, ['error' => 'Já existe uma máquina com esse código.']);
    }

    if ($driverErrorCode === 1451) {
        respond(409, ['error' => 'A máquina possui medições ou otimizações vinculadas e não pode ser excluída.']);
    }

    respond(500, [
        'error' => 'Falha na operação com o banco MariaDB.',
        'details' => $error->getMessage(),
        'sqlState' => $error->getCode(),
        'driverCode' => $driverErrorCode
    ]);

} catch (Throwable $error) {

    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($machineIdLockAcquired && isset($pdo) && $pdo instanceof PDO) {
        $pdo->query("SELECT RELEASE_LOCK('ecmonitor_maquina_insert')");
    }

    error_log('Falha no endpoint MariaDB: ' . $error->getMessage());

    respond(500, ['error' => 'Erro interno ao processar a solicitação.']);
}
