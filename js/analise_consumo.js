
const API_URL = '../backend/maquinas.php';

let consumptionChart = null;

const machineSelect = document.getElementById('machineSelect');
const loadingMessage = document.getElementById('loadingMessage');
const errorMessage = document.getElementById('errorMessage');
const analysisArea = document.getElementById('analysisArea');

// Fundo com faixas verticais alternadas no gráfico.
const chartBackgroundPlugin = {
    id: 'alternatingBackground',

    beforeDraw(chart) {
        const { ctx, chartArea, scales } = chart;

        if (!chartArea || !scales.x) return;

        const { top, bottom, right } = chartArea;
        const xScale = scales.x;
        const count = xScale.ticks.length;

        ctx.save();

        for (let i = 0; i < count; i++) {
            if (i % 2 === 0) {
                const start = xScale.getPixelForTick(i);
                const next = i < count - 1
                    ? xScale.getPixelForTick(i + 1)
                    : right;

                ctx.fillStyle = 'rgba(148, 163, 184, 0.09)';

                ctx.fillRect(
                    start,
                    top,
                    Math.max(0, next - start),
                    bottom - top
                );
            }
        }

        ctx.restore();
    }
};

// Formatação numérica brasileira.
function formatNumber(value) {
    return Number(value || 0).toLocaleString('pt-BR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

// Formatação de porcentagem.
function formatPercentage(value) {
    return `${formatNumber(value)}%`;
}

// Formatação de datas.
function formatDate(value) {
    if (!value) return '-';

    const datePart = String(value).substring(0, 10);
    const parts = datePart.split('-');

    if (parts.length !== 3) return value;

    return `${parts[2]}/${parts[1]}/${parts[0]}`;
}

// Calcula o índice comparativo.
// Retorna null quando não existe consumo real.
function calculateComparativeIndex(real, estimated) {
    if (real <= 0) {
        return null;
    }

    return (estimated / real) * 100;
}

// Classificação individual do consumo.
function classifyConsumption(real, estimated) {
    if (estimated <= 0 || real <= 0) {
        return {
            label: 'Não calculado',
            className: '',
            percentage: null
        };
    }

    const percentage = (real / estimated) * 100;

    if (percentage < 90) {
        return {
            label: 'Abaixo do estimado',
            className: 'below-status',
            percentage
        };
    }

    if (percentage <= 110) {
        return {
            label: 'Na média',
            className: 'average-status',
            percentage
        };
    }

    return {
        label: 'Consumo elevado',
        className: 'high-status',
        percentage
    };
}

// Exibe mensagens de erro.
function showError(message) {
    loadingMessage.hidden = true;
    analysisArea.hidden = true;
    errorMessage.textContent = message;
    errorMessage.hidden = false;
}

function clearError() {
    errorMessage.textContent = '';
    errorMessage.hidden = true;
}

// Consulta a API PHP e valida o JSON.
async function requestJson(url) {
    const response = await fetch(url, {
        method: 'GET',
        headers: {
            Accept: 'application/json'
        },
        cache: 'no-store'
    });

    const text = await response.text();

    let data;

    try {
        data = JSON.parse(text);
    } catch {
        throw new Error(
            'O PHP não retornou JSON válido. Verifique o caminho da API e os erros do servidor.'
        );
    }

    if (!response.ok) {
        throw new Error(
            data.error || 'Não foi possível consultar os dados.'
        );
    }

    return data;
}

// Carrega as máquinas cadastradas no MariaDB.
async function loadMachines() {
    machineSelect.innerHTML = '';
    machineSelect.add(new Option('Carregando máquinas...', ''));

    loadingMessage.hidden = false;
    loadingMessage.textContent = 'Conectando ao banco de dados...';

    clearError();

    try {
        const data = await requestJson(API_URL);

        if (!Array.isArray(data.machines)) {
            throw new Error(
                'A API não retornou a lista de máquinas esperada.'
            );
        }

        const machines = data.machines;

        machineSelect.innerHTML = '';

        if (machines.length === 0) {
            machineSelect.add(
                new Option('Nenhuma máquina cadastrada', '')
            );

            loadingMessage.textContent =
                'Não existem máquinas cadastradas no banco de dados.';

            return;
        }

        machineSelect.add(
            new Option('Selecione uma máquina', '')
        );

        machines.forEach(machine => {
            const label =
                `${machine.machineCode} - ${machine.name}`;

            machineSelect.add(
                new Option(label, machine.id)
            );
        });

        loadingMessage.textContent =
            `${machines.length} máquina(s) carregada(s) com sucesso.`;

    } catch (error) {
        machineSelect.innerHTML = '';

        machineSelect.add(
            new Option('Falha ao carregar máquinas', '')
        );

        showError(`Erro ao conectar as máquinas: ${error.message}`);

        console.error('Erro ao carregar máquinas:', error);
    }
}

// Atualiza os dados de identificação da máquina.
function updateMachineInformation(data) {
    document.getElementById('machineName').textContent =
        `${data.machine.machineCode} - ${data.machine.name}`;

    document.getElementById('machineDetails').textContent =
        `Setor: ${data.machine.sector || '-'} | Potência nominal: ${formatNumber(data.machine.nominalPowerKw)} kW`;

    document.getElementById('estimatedValue').textContent =
        `${formatNumber(data.machine.estimatedConsumptionKwh)} kWh`;
}

// Atualiza os indicadores de consumo.
function updateSummary(measurements, estimated) {
    const total = measurements.reduce(
        (sum, item) => sum + Number(item.consumptionKwh),
        0
    );

    const average = measurements.length > 0
        ? total / measurements.length
        : 0;

    document.getElementById('totalConsumption').textContent =
        `${formatNumber(total)} kWh`;

    document.getElementById('averageConsumption').textContent =
        `${formatNumber(average)} kWh`;

    document.getElementById('readingsCount').textContent =
        measurements.length;

    const latest = measurements.length > 0
        ? measurements[measurements.length - 1]
        : null;

    if (!latest) {
        document.getElementById('latestStatus').textContent =
            'Sem dados';

        document.getElementById('latestDate').textContent =
            'Nenhuma medição registrada';

        return;
    }

    const status = classifyConsumption(
        Number(latest.consumptionKwh),
        estimated
    );

    document.getElementById('latestStatus').textContent =
        status.label;

    document.getElementById('latestDate').textContent =
        `Última medição: ${formatDate(latest.measurementDate)}`;
}

// Cria ou atualiza o gráfico.
function createChart(measurements, estimated) {
    const canvas = document.getElementById('consumptionChart');

    if (consumptionChart) {
        consumptionChart.destroy();
    }

    const labels = measurements.map(item =>
        formatDate(item.measurementDate)
    );

    const realValues = measurements.map(item =>
        Number(item.consumptionKwh)
    );

    const estimatedValues = measurements.map(() => estimated);

    const upperLimitValues = measurements.map(() =>
        estimated * 1.10
    );

    consumptionChart = new Chart(canvas, {
        type: 'line',

        data: {
            labels,

            datasets: [
                {
                    label: 'Consumo real',
                    data: realValues,
                    borderColor: '#2563eb',
                    backgroundColor: 'rgba(37, 99, 235, 0.12)',
                    borderWidth: 3,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    pointBackgroundColor: '#2563eb',
                    tension: 0.3,
                    fill: false
                },
                {
                    label: 'Consumo estimado',
                    data: estimatedValues,
                    borderColor: '#f59e0b',
                    backgroundColor: 'transparent',
                    borderWidth: 2,
                    borderDash: [7, 5],
                    pointRadius: 0,
                    tension: 0,
                    fill: false
                },
                {
                    label: 'Limite de 110%',
                    data: upperLimitValues,
                    borderColor: '#059669',
                    backgroundColor: 'transparent',
                    borderWidth: 2,
                    borderDash: [4, 4],
                    pointRadius: 0,
                    tension: 0,
                    fill: false
                }
            ]
        },

        plugins: [chartBackgroundPlugin],

        options: {
            responsive: true,
            maintainAspectRatio: false,

            interaction: {
                intersect: false,
                mode: 'index'
            },

            plugins: {
                legend: {
                    display: false
                },

                tooltip: {
                    callbacks: {
                        label(context) {
                            return `${context.dataset.label}: ${formatNumber(context.parsed.y)} kWh`;
                        }
                    }
                }
            },

            scales: {
                x: {
                    grid: {
                        display: false
                    },

                    ticks: {
                        color: '#64748b',
                        maxRotation: 0,
                        autoSkip: true
                    },

                    title: {
                        display: true,
                        text: 'Data das medições',
                        color: '#475569'
                    }
                },

                y: {
                    beginAtZero: true,

                    grid: {
                        color: 'rgba(148, 163, 184, 0.22)'
                    },

                    ticks: {
                        color: '#64748b'
                    },

                    title: {
                        display: true,
                        text: 'Consumo (kWh)',
                        color: '#475569'
                    }
                }
            }
        }
    });
}

// Preenche a tabela de histórico.
function updateHistoryTable(measurements, estimated) {
    const tbody = document.getElementById('historyTableBody');

    tbody.replaceChildren();

    if (measurements.length === 0) {
        const row = tbody.insertRow();
        const cell = row.insertCell();

        cell.colSpan = 6;

        cell.textContent =
            'Nenhuma medição encontrada para esta máquina.';

        return;
    }

    measurements.slice().reverse().forEach(item => {
        const real = Number(item.consumptionKwh);

        const status = classifyConsumption(real, estimated);

        const comparativeIndex =
            calculateComparativeIndex(real, estimated);

        const row = tbody.insertRow();

        // Data.
        const dateCell = row.insertCell();

        dateCell.textContent =
            formatDate(item.measurementDate);

        // Consumo real.
        const realCell = row.insertCell();

        realCell.textContent =
            `${formatNumber(real)} kWh`;

        // Consumo estimado.
        const estimatedCell = row.insertCell();

        estimatedCell.textContent =
            `${formatNumber(estimated)} kWh`;

        // Variação do consumo.
        const variationCell = row.insertCell();

        if (status.percentage === null) {
            variationCell.textContent = 'Não calculada';
        } else {
            variationCell.textContent =
                `${formatNumber(status.percentage - 100)}%`;
        }

        // Índice comparativo.
        const comparativeCell = row.insertCell();

        if (comparativeIndex === null) {
            comparativeCell.textContent = 'Não calculado';
        } else {
            comparativeCell.textContent =
                formatPercentage(comparativeIndex);
        }

        // Classificação.
        const statusCell = row.insertCell();

        const badge = document.createElement('span');

        badge.className =
            `status-indicator ${status.className}`;

        badge.textContent = status.label;

        statusCell.appendChild(badge);
    });
}

// Busca as medições da máquina selecionada.
async function loadAnalysis(machineId) {
    clearError();

    if (!machineId) {
        analysisArea.hidden = true;
        loadingMessage.hidden = false;

        loadingMessage.textContent =
            'Selecione uma máquina para visualizar a análise.';

        if (consumptionChart) {
            consumptionChart.destroy();
            consumptionChart = null;
        }

        return;
    }

    loadingMessage.hidden = false;

    loadingMessage.textContent =
        'Consultando medições da máquina...';

    analysisArea.hidden = true;

    try {
        const data = await requestJson(
            `${API_URL}?analysis=1&machineId=${encodeURIComponent(machineId)}`
        );

        if (!data.machine) {
            throw new Error(
                'A API não retornou os dados da máquina selecionada.'
            );
        }

        const machine = data.machine;

        const measurements = data.measurements || [];

        const estimated =
            Number(machine.estimatedConsumptionKwh || 0);

        updateMachineInformation(data);

        updateSummary(measurements, estimated);

        createChart(measurements, estimated);

        updateHistoryTable(measurements, estimated);

        analysisArea.hidden = false;

        if (measurements.length > 0) {
            loadingMessage.hidden = true;
        } else {
            loadingMessage.hidden = false;

            loadingMessage.textContent =
                'Esta máquina ainda não possui medições registradas.';
        }

    } catch (error) {
        showError(error.message);

        console.error('Erro na análise de consumo:', error);
    }
}

// Evento de seleção da máquina.
machineSelect.addEventListener('change', () => {
    loadAnalysis(machineSelect.value);
});

// Inicializa a tela.
loadMachines();
