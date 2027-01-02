<?php

declare(strict_types=1);

namespace Chat;

use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;

/** A thin layer over PDO: plain SQL in, rows out. */
final class Database
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function connect(Env $env): self
    {
        $host = $env->get('MYSQL_HOST');
        $user = $env->get('MYSQL_USER');
        $database = $env->get('MYSQL_DATABASE');
        if ($host === null || $user === null || $database === null) {
            throw new RuntimeException('The database is not configured.');
        }
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
            PDO::MYSQL_ATTR_FOUND_ROWS => true,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00', "
                . "sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
        ];
        $local = in_array($host, ['localhost', '127.0.0.1'], true);
        if ($env->truthy('MYSQL_SSL') || (!$local && !$env->falsy('MYSQL_SSL'))) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = $env->get('MYSQL_SSL_CA')
                ?? openssl_get_cert_locations()['default_cert_file'];
        }
        return new self(new PDO(
            sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $host,
                (int) ($env->get('MYSQL_PORT') ?? 3306),
                $database,
            ),
            $user,
            $env->secret('MYSQL_PASSWORD') ?? '',
            $options,
        ));
    }

    /** @param list<mixed> $params */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        foreach ($params as $index => $value) {
            $statement->bindValue($index + 1, is_bool($value) ? (int) $value : $value, match (true) {
                $value === null => PDO::PARAM_NULL,
                is_int($value), is_bool($value) => PDO::PARAM_INT,
                default => PDO::PARAM_STR,
            });
        }
        $statement->execute();
        return $statement;
    }

    /** Statements the server will not prepare, such as schema changes. */
    public function exec(string $sql): void
    {
        $this->pdo->exec($sql);
    }

    /**
     * @param list<mixed> $params
     * @return array<string, mixed>|null
     */
    public function one(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string, mixed>>
     */
    public function all(string $sql, array $params = []): array
    {
        return array_values($this->run($sql, $params)->fetchAll());
    }

    /** @param list<mixed> $params */
    public function value(string $sql, array $params = []): mixed
    {
        $value = $this->run($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /** @param list<mixed> $params */
    public function insert(string $sql, array $params = []): int
    {
        $this->run($sql, $params);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        if ($this->inTransaction()) {
            return $work();
        }
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    /** @phpstan-impure */
    private function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    public static function isDuplicate(Throwable $error): bool
    {
        return $error instanceof PDOException && ($error->errorInfo[1] ?? null) === 1062;
    }
}
