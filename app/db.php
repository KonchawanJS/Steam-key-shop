<?php
declare(strict_types=1);
function config(string $key, string $default = ''): string {
    static $values;
    if ($values === null) {
        $file = dirname(__DIR__) . '/config/config.php';
        $values = is_file($file) ? require $file : [];
    }
    $env = getenv(strtoupper($key));
    return $env !== false ? $env : (string)($values[$key] ?? $default);
}
function db(): PDO {
    static $pdo;
    if (!$pdo) {
        foreach (['db_host', 'db_name', 'db_user', 'db_password'] as $key) {
            if (config($key) === '') throw new RuntimeException('Missing database configuration');
        }
        foreach (['db_host','db_name','db_port'] as $key) {
            if (preg_match('/[;\s]/', config($key))) throw new RuntimeException('Invalid DSN configuration');
        }
        $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s;sslmode=require;connect_timeout=10',
            config('db_host'), config('db_port', '5432'), config('db_name'));
        $pdo = new PDO($dsn, config('db_user'), config('db_password'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => false,
        ]);
        $pdo->exec("SET TIME ZONE 'Asia/Bangkok'");
    }
    return $pdo;
}
function query(string $sql, array $args = []): PDOStatement {
    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    return $stmt;
}
function one(string $sql, array $args = []): ?array { return query($sql, $args)->fetch() ?: null; }
