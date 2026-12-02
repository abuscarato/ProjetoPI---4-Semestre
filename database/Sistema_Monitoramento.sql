-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3307
-- Tempo de geração: 04/11/2026 às 01:46
-- Versão do servidor: 10.4.32-MariaDB
-- Versão do PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Banco de dados: `sistema de monitoramento`
--

-- --------------------------------------------------------

--
-- Estrutura para tabela `maquinas`
--

CREATE TABLE `maquinas` (
  `Id_Maquina` int(10) NOT NULL AUTO_INCREMENT,
  `Nm_Maquina` varchar(100) NOT NULL,
  `Cd_Equipamento` varchar(30) NOT NULL,
  `Setor` varchar(100) NOT NULL,
  `Potencia` int(10) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Despejando dados para a tabela `maquinas`
--

INSERT INTO `maquinas` (`Id_Maquina`, `Nm_Maquina`, `Cd_Equipamento`, `Setor`, `Potencia`) VALUES
(1, 'Fresadora', 'CMP-001', 'Produção', 15),
(2, 'Compressor', 'CMP-002', 'Produção', 12),
(3, 'Torno', 'CMP-003', 'Manufatura', 18);

-- --------------------------------------------------------

--
-- Estrutura para tabela `medicao_energia`
--

CREATE TABLE `medicao_energia` (
  `Cd_Medicao` int(10) NOT NULL,
  `Id_Maquina` int(10) NOT NULL,
  `Data_Medicao` date NOT NULL,
  `Valor_Medicao` double(10,2) NOT NULL,
  `Calculo_Medicao` double(10,2) NOT NULL,
  `Potencia` int(10) NOT NULL,
  `Horas_Medicao` double(10,2) NOT NULL,
  `Consumo_Medicao` double(10,2) NOT NULL,
  `Eficiencia` decimal(5,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Despejando dados para a tabela `medicao_energia`
--

INSERT INTO `medicao_energia` (`Cd_Medicao`, `Id_Maquina`, `Data_Medicao`, `Valor_Medicao`, `Calculo_Medicao`, `Potencia`, `Horas_Medicao`, `Consumo_Medicao`, `Eficiencia`) VALUES
(1, 1, '2026-10-06', 1420.00, 1420.00, 15, 14.00, 1420.00, 78.00),
(2, 2, '2026-10-06', 980.00, 980.00, 12, 11.00, 980.00, 86.00),
(3, 3, '2026-10-06', 1760.00, 1760.00, 18, 16.00, 1760.00, 71.00);

-- --------------------------------------------------------

--
-- Estrutura para tabela `otimizacao_energia`
--

CREATE TABLE `otimizacao_energia` (
  `Cd_Otimizacao` int(10) NOT NULL,
  `Id_Maquina` int(10) NOT NULL,
  `Data_Otimizacao` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Despejando dados para a tabela `otimizacao_energia`
--

INSERT INTO `otimizacao_energia` (`Cd_Otimizacao`, `Id_Maquina`, `Data_Otimizacao`) VALUES
(1, 1, '2026-10-06'),
(2, 2, '2026-10-06'),
(3, 3, '2026-10-06');

-- --------------------------------------------------------

--
-- Estrutura para tabela `usuário`
--

CREATE TABLE `usuário` (
  `Id_Usuario` int(10) NOT NULL,
  `Nm_Usuario` varchar(100) NOT NULL,
  `Email` varchar(150) NOT NULL,
  `Senha` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Despejando dados para a tabela `usuário`
--

INSERT INTO `usuário` (`Id_Usuario`, `Nm_Usuario`, `Email`, `Senha`) VALUES
(1, 'Joao Ricardo', 'jtonettocorrea@alunos.fho.edu.br', '123456'),
(2, 'Alexandre Buscarato', 'alexandre.buscarato@alunos.fho.edu.br', '123456');

--
-- Índices para tabelas despejadas
--

--
-- Índices de tabela `maquinas`
--
ALTER TABLE `maquinas`
  ADD PRIMARY KEY (`Id_Maquina`),
  ADD UNIQUE KEY `Id_Maquina` (`Cd_Equipamento`);

--
-- Índices de tabela `medicao_energia`
--
ALTER TABLE `medicao_energia`
  ADD PRIMARY KEY (`Cd_Medicao`),
  ADD KEY `Id_Maquina` (`Id_Maquina`);

--
-- Índices de tabela `otimizacao_energia`
--
ALTER TABLE `otimizacao_energia`
  ADD PRIMARY KEY (`Cd_Otimizacao`),
  ADD KEY `Id_Maquina` (`Id_Maquina`);

--
-- Índices de tabela `usuário`
--
ALTER TABLE `usuário`
  ADD PRIMARY KEY (`Id_Usuario`),
  ADD UNIQUE KEY `Id_Usuario` (`Email`);

--
-- AUTO_INCREMENT para tabelas despejadas
--

--
-- AUTO_INCREMENT de tabela `usuário`
--
ALTER TABLE `usuário`
  MODIFY `Id_Usuario` int(10) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- Restrições para tabelas despejadas
--

--
-- Restrições para tabelas `medicao_energia`
--
ALTER TABLE `medicao_energia`
  ADD CONSTRAINT `medicao_energia_ibfk_1` FOREIGN KEY (`Id_Maquina`) REFERENCES `maquinas` (`Id_Maquina`);

--
-- Restrições para tabelas `otimizacao_energia`
--
ALTER TABLE `otimizacao_energia`
  ADD CONSTRAINT `otimizacao_energia_ibfk_1` FOREIGN KEY (`Id_Maquina`) REFERENCES `maquinas` (`Id_Maquina`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
