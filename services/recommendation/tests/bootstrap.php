<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

$connection = getenv('DB_CONNECTION') ?: 'pgsql';
$database = getenv('DB_DATABASE') ?: 'recommendation_test';

if ($connection !== 'pgsql' || $database === ':memory:') {
    return;
}

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '5435';
$username = getenv('DB_USERNAME') ?: 'admin';
$password = getenv('DB_PASSWORD') ?: 'secret';

$dsn = sprintf('pgsql:host=%s;port=%s;dbname=postgres', $host, $port);

try {
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    $statement = $pdo->prepare('select 1 from pg_database where datname = :name');
    $statement->execute(['name' => $database]);

    if ($statement->fetchColumn() === false) {
        $pdo->exec(sprintf('create database "%s"', str_replace('"', '""', $database)));
    }
} catch (PDOException $exception) {
    fwrite(STDERR, sprintf(
        "Unable to ensure PostgreSQL test database [%s]: %s\n",
        $database,
        $exception->getMessage(),
    ));

    throw $exception;
}
