<?php
declare(strict_types=1);

/*
 * Conexão com o banco de dados MySQL do XAMPP.
 */

$host = '127.0.0.1';
$port = '3306';
$banco = 'sistema monitoramento';
$usuario = 'root';
$senha = '';

$dsn = "mysql:host={$host};port={$port};dbname={$banco};charset=utf8mb4";

$pdo = new PDO($dsn, $usuario, $senha, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false
]);
