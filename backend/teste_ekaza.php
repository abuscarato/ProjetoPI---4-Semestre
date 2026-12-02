<?php

declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');

if (PHP_SAPI !== 'cli') {
    header('Content-Type: application/json; charset=utf-8');
}

// ==========================================
// CONFIGURAÇÕES TUYA
// ==========================================

define('TUYA_ACCESS_ID', '7rnke4pscdck8t99sr4a');
define('TUYA_ACCESS_SECRET', '858f66af0673426993e435f06a3c8072');

define('TUYA_BASE_URL', 'https://openapi.tuyaus.com');

define('TUYA_DEVICE_ID', 'eb98f30e8b27596199obqi');

// ==========================================
// CONFIGURAÇÕES DA MEDIÇÃO
// ==========================================

define('ID_MAQUINA', 8);

// Potência retornada pela Tuya:
// valor bruto / 10 = watts

// ==========================================
// RESPOSTA JSON
// ==========================================

function responder(
    bool $sucesso,
    string $mensagem,
    $dados = null,
    int $status = 200
): void {

    http_response_code($status);

    echo json_encode([
        'success' => $sucesso,
        'message' => $mensagem,
        'data' => $dados
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    exit;
}

// ==========================================
// REQUISIÇÃO TUYA
// ==========================================

function requisicaoTuya(
    string $metodo,
    string $caminho,
    ?string $token = null
): array {

    $timestamp = (string) round(microtime(true) * 1000);

    $nonce = bin2hex(random_bytes(16));

    $corpo = '';

    $hashCorpo = hash('sha256', $corpo);

    $stringAssinatura =
        strtoupper($metodo) . "\n" .
        $hashCorpo . "\n" .
        "\n" .
        $caminho;

    $textoAssinatura =
        TUYA_ACCESS_ID .
        ($token ?? '') .
        $timestamp .
        $nonce .
        $stringAssinatura;

    $assinatura = strtoupper(
        hash_hmac(
            'sha256',
            $textoAssinatura,
            TUYA_ACCESS_SECRET
        )
    );

    $cabecalhos = [
        'client_id: ' . TUYA_ACCESS_ID,
        't: ' . $timestamp,
        'sign_method: HMAC-SHA256',
        'nonce: ' . $nonce,
        'sign: ' . $assinatura
    ];

    if ($token !== null) {
        $cabecalhos[] = 'access_token: ' . $token;
    }

    $curl = curl_init(TUYA_BASE_URL . $caminho);

    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $cabecalhos,
        CURLOPT_CUSTOMREQUEST => strtoupper($metodo),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_TIMEOUT => 30
    ]);

    $resposta = curl_exec($curl);

    if ($resposta === false) {

        $erro = curl_error($curl);

        curl_close($curl);

        throw new Exception(
            'Falha na comunicação HTTPS: ' . $erro
        );
    }

    $codigoHTTP = curl_getinfo(
        $curl,
        CURLINFO_HTTP_CODE
    );

    curl_close($curl);

    $dados = json_decode($resposta, true);

    if (!is_array($dados)) {
        throw new Exception(
            'Resposta inválida da API Tuya.'
        );
    }

    return [
        'http' => $codigoHTTP,
        'dados' => $dados
    ];
}

// ==========================================
// SALVAR ESTADO DE FORMA SEGURA
// ==========================================

function salvarEstado(string $arquivo, array $estado): void
{
    $json = json_encode(
        $estado,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    );

    if ($json === false) {
        throw new Exception(
            'Não foi possível converter o estado para JSON.'
        );
    }

    $temporario = $arquivo . '.tmp';

    if (file_put_contents($temporario, $json, LOCK_EX) === false) {
        throw new Exception(
            'Não foi possível salvar o arquivo de estado.'
        );
    }

    if (!rename($temporario, $arquivo)) {
        @unlink($temporario);

        throw new Exception(
            'Não foi possível atualizar o arquivo de estado.'
        );
    }
}

// ==========================================
// EXECUÇÃO PRINCIPAL
// ==========================================

$diretorioPrivado = __DIR__ . '/dados_privados';

$arquivoEstado = $diretorioPrivado . '/estado_ekaza.json';

$arquivoBloqueio = $diretorioPrivado . '/execucao.lock';

$bloqueio = null;

try {

    // 1. Validar credenciais

    if (
        TUYA_ACCESS_ID === 'SEU_ACCESS_ID' ||
        TUYA_ACCESS_SECRET === 'SEU_ACCESS_SECRET'
    ) {
        throw new Exception(
            'Configure as credenciais Tuya no arquivo PHP.'
        );
    }

    // 2. Preparar diretório privado

    if (
        !is_dir($diretorioPrivado) &&
        !mkdir($diretorioPrivado, 0755, true) &&
        !is_dir($diretorioPrivado)
    ) {
        throw new Exception(
            'Não foi possível criar o diretório privado.'
        );
    }

    // Impedir acesso HTTP direto aos arquivos de estado.

    $arquivoHtaccess = $diretorioPrivado . '/.htaccess';

    if (!file_exists($arquivoHtaccess)) {
        file_put_contents(
            $arquivoHtaccess,
            "Require all denied\n"
        );
    }

    // 3. Impedir duas execuções simultâneas

    $bloqueio = fopen($arquivoBloqueio, 'c');

    if ($bloqueio === false) {
        throw new Exception(
            'Não foi possível criar o controle de execução.'
        );
    }

    if (!flock($bloqueio, LOCK_EX | LOCK_NB)) {
        responder(
            true,
            'Já existe uma execução em andamento.',
            null,
            200
        );
    }

    // 4. Conectar ao banco

    require_once __DIR__ . '/conexao.php';

    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new Exception(
            'A conexão PDO não foi encontrada.'
        );
    }

    // 5. Obter token Tuya

    $respostaToken = requisicaoTuya(
        'GET',
        '/v1.0/token?grant_type=1'
    );

    if (
        $respostaToken['http'] !== 200 ||
        empty($respostaToken['dados']['success']) ||
        empty($respostaToken['dados']['result']['access_token'])
    ) {
        throw new Exception(
            'Não foi possível autenticar na API Tuya.'
        );
    }

    $token = $respostaToken['dados']['result']['access_token'];

    // 6. Consultar tomada

    $caminho =
        '/v1.0/iot-03/devices/' .
        TUYA_DEVICE_ID .
        '/status';

    $respostaDispositivo = requisicaoTuya(
        'GET',
        $caminho,
        $token
    );

    if (
        $respostaDispositivo['http'] !== 200 ||
        empty($respostaDispositivo['dados']['success'])
    ) {
        throw new Exception(
            'Não foi possível consultar a tomada EKAZA.'
        );
    }

    // 7. Organizar leituras

    $leituras = [];

    foreach (
        $respostaDispositivo['dados']['result']
        as $item
    ) {
        $leituras[$item['code']] = $item['value'];
    }

    if (
        !isset($leituras['cur_power']) ||
        !is_numeric($leituras['cur_power'])
    ) {
        throw new Exception(
            'A potência atual não foi recebida da Tuya.'
        );
    }

    // 8. Converter potência para watts

    $potenciaAtual = max(
        0,
        (float) $leituras['cur_power'] / 10
    );

    $agora = microtime(true);

    $dataAtual = date('Y-m-d');

    // 9. Consultar cadastro da máquina

    $sqlMaquina = "
        SELECT
            Id_Maquina,
            Nm_Maquina,
            Potencia_Nominal
        FROM maquina
        WHERE Id_Maquina = :id
        LIMIT 1
    ";

    $stmtMaquina = $pdo->prepare($sqlMaquina);

    $stmtMaquina->execute([
        ':id' => ID_MAQUINA
    ]);

    $maquina = $stmtMaquina->fetch();

    if (!$maquina) {
        throw new Exception(
            'A máquina de ID ' . ID_MAQUINA .
            ' não foi encontrada.'
        );
    }

    $potenciaNominal = (float) $maquina['Potencia_Nominal'];

    // 10. Recuperar estado anterior

    $estadoAnterior = [];

    if (file_exists($arquivoEstado)) {

        $conteudo = file_get_contents($arquivoEstado);

        $estadoAnterior = json_decode(
            $conteudo,
            true
        );

        if (!is_array($estadoAnterior)) {
            $estadoAnterior = [];
        }
    }

    $estadoDoDia = (
        ($estadoAnterior['data'] ?? null) === $dataAtual
    );

    // 11. Iniciar transação

    $pdo->beginTransaction();

    // 12. Procurar medição do dia

    $sqlMedicao = "
        SELECT *
        FROM medicao_energia
        WHERE Id_Maquina = :id
          AND Data_Medicao = :data
        ORDER BY Cd_Medicao ASC
        LIMIT 1
        FOR UPDATE
    ";

    $stmtMedicao = $pdo->prepare($sqlMedicao);

    $stmtMedicao->execute([
        ':id' => ID_MAQUINA,
        ':data' => $dataAtual
    ]);

    $medicao = $stmtMedicao->fetch();

    // 13. Recuperar acumulados

    if ($estadoDoDia) {

        $consumoAcumulado = max(
            0,
            (float) ($estadoAnterior['consumo_kwh'] ?? 0)
        );

        $horasAcumuladas = max(
            0,
            (float) ($estadoAnterior['horas_operacao'] ?? 0)
        );

        $potenciaAnterior = isset(
            $estadoAnterior['ultima_potencia_w']
        )
            ? (float) $estadoAnterior['ultima_potencia_w']
            : null;

        $timestampAnterior = isset(
            $estadoAnterior['ultimo_timestamp']
        )
            ? (float) $estadoAnterior['ultimo_timestamp']
            : null;

    } else {

        // Se o estado não existir, utilizar os valores
        // que já estão registrados no banco.

        $consumoAcumulado = $medicao
            ? (float) $medicao['Consumo_Medicao']
            : 0;

        $horasAcumuladas = $medicao
            ? (float) $medicao['Horas_Operacao']
            : 0;

        // Sem leitura anterior confiável, iniciar
        // um novo intervalo de cálculo.

        $potenciaAnterior = null;

        $timestampAnterior = null;
    }

    // 14. Calcular consumo do intervalo

    $consumoIntervaloWh = 0;

    $consumoIntervaloKwh = 0;

    $horasIntervalo = 0;

    if (
        $potenciaAnterior !== null &&
        $timestampAnterior !== null
    ) {

        $tempoDecorrido = $agora - $timestampAnterior;

        if (
            $tempoDecorrido > 0 &&
            $potenciaAnterior > 0 &&
            $potenciaAtual > 0
        ) {

            $horasIntervalo = $tempoDecorrido / 3600;

            $potenciaMedia = (
                $potenciaAnterior + $potenciaAtual
            ) / 2;

            $consumoIntervaloWh =
                $potenciaMedia * $horasIntervalo;

            $consumoIntervaloKwh =
                $consumoIntervaloWh / 1000;

            $consumoAcumulado += $consumoIntervaloKwh;

            $horasAcumuladas += $horasIntervalo;
        }
    }

    // 15. Criar registro se ainda não existir

    if (!$medicao) {

        $stmtMax = $pdo->query("
            SELECT COALESCE(MAX(Cd_Medicao), 0) + 1
            FROM medicao_energia
        ");

        $novoCodigo = (int) $stmtMax->fetchColumn();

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

        $stmtInserir->execute([
            ':codigo' => $novoCodigo,
            ':maquina' => ID_MAQUINA,
            ':data' => $dataAtual,
            ':valor' => $potenciaAtual,
            ':calculo' => $consumoIntervaloWh,
            ':nominal' => $potenciaNominal,
            ':horas' => $horasAcumuladas,
            ':consumo' => $consumoAcumulado,
            ':eficiencia' => 0
        ]);

        $codigoMedicao = $novoCodigo;

    } else {

        $codigoMedicao = (int) $medicao['Cd_Medicao'];

        // 16. Atualizar o registro existente

        $sqlAtualizar = "
            UPDATE medicao_energia
            SET
                Valor_Medicao = :valor,
                Calculo_Medicao = :calculo,
                Potencia_Nominal = :nominal,
                Horas_Operacao = :horas,
                Consumo_Medicao = :consumo,
                Eficiencia = :eficiencia
            WHERE Cd_Medicao = :codigo
        ";

        $stmtAtualizar = $pdo->prepare($sqlAtualizar);

        $stmtAtualizar->execute([
            ':valor' => $potenciaAtual,
            ':calculo' => $consumoIntervaloWh,
            ':nominal' => $potenciaNominal,
            ':horas' => $horasAcumuladas,
            ':consumo' => $consumoAcumulado,
            ':eficiencia' => 0,
            ':codigo' => $codigoMedicao
        ]);
    }

    // 17. Confirmar gravação

    $pdo->commit();

    // 18. Salvar estado para a próxima execução

    salvarEstado($arquivoEstado, [
        'data' => $dataAtual,
        'ultima_potencia_w' => $potenciaAtual,
        'ultimo_timestamp' => $agora,
        'consumo_kwh' => $consumoAcumulado,
        'horas_operacao' => $horasAcumuladas
    ]);

    // 19. Retornar resultado

    responder(
        true,
        'Medição diária atualizada com sucesso!',
        [
            'maquina' => $maquina['Nm_Maquina'],
            'id_maquina' => ID_MAQUINA,
            'codigo_medicao' => $codigoMedicao,
            'data' => $dataAtual,

            'potencia_atual_w' => round($potenciaAtual, 2),

            'consumo_intervalo_wh' => round(
                $consumoIntervaloWh,
                4
            ),

            'consumo_intervalo_kwh' => round(
                $consumoIntervaloKwh,
                8
            ),

            'consumo_acumulado_kwh' => round(
                $consumoAcumulado,
                6
            ),

            'horas_operacao' => round(
                $horasAcumuladas,
                4
            ),

            'consumo_em_funcionamento' =>
                $potenciaAtual > 0,

            'switch_1' => $leituras['switch_1'] ?? null,

            'status_http' => $respostaDispositivo['http']
        ]
    );

} catch (Throwable $erro) {

    if (
        isset($pdo) &&
        $pdo instanceof PDO &&
        $pdo->inTransaction()
    ) {
        $pdo->rollBack();
    }

    responder(
        false,
        $erro->getMessage(),
        null,
        500
    );

} finally {

    if (is_resource($bloqueio)) {
        flock($bloqueio, LOCK_UN);
        fclose($bloqueio);
    }
}
