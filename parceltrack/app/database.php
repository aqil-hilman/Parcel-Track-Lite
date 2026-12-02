<?php
declare(strict_types=1);

function db(): PDO
{
    static $connection;
    if (!$connection) {
        $connection = new PDO('mysql:host=' . config('db_host') . ';port=' . config('db_port', 3306)
            . ';dbname=' . config('db_name') . ';charset=utf8mb4', config('db_user'), config('db_password'), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
            ]);
        $connection->exec("SET time_zone = '+00:00'");
    }
    return $connection;
}

function query(string $sql, array $parameters = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($parameters);
    return $statement;
}

function audit(string $event, string $outcome = 'success', ?int $userId = null, ?int $parcelId = null): void
{
    query('INSERT INTO audit_logs (actor_user_id, parcel_id, event_type, outcome) VALUES (?, ?, ?, ?)',
        [$userId, $parcelId, $event, $outcome]);
}
