<?php
declare(strict_types=1);

namespace Cvms\Core;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * PostgreSQL PDO connection and ACID transaction manager (M-28).
 */
final class Database
{
    private PDO $pdo;
    private string $driver;

    public function __construct(PDO $pdo, string $driver = 'pgsql')
    {
        $this->pdo = $pdo;
        $this->driver = strtolower($driver);
    }

    /**
     * Builds a hardened PostgreSQL PDO connection using native prepared statements.
     */
    public static function connect(array $dbConfig): self
    {
        $driver = strtolower((string) ($dbConfig['driver'] ?? 'pgsql'));
        if ($driver !== 'pgsql') {
            throw new RuntimeException('Unsupported database driver. PostgreSQL (pgsql) is required.');
        }

        if (!extension_loaded('pdo_pgsql')) {
            throw new RuntimeException('PHP pdo_pgsql extension is not enabled in php.ini.');
        }

        $host = (string) ($dbConfig['host'] ?? '127.0.0.1');
        $port = (int) ($dbConfig['port'] ?? 5432);
        $name = (string) ($dbConfig['name'] ?? 'evisitor_db');
        $user = (string) ($dbConfig['user'] ?? 'cvms_app');
        $pass = (string) ($dbConfig['pass'] ?? '');

        $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $name);

        try {
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
            ]);
            $pdo->exec("SET TIME ZONE 'UTC'");
            return new self($pdo, 'pgsql');
        } catch (PDOException $e) {
            error_log('[CVMS DB Connection Error] ' . $e->getMessage());
            throw new RuntimeException('Database service is temporarily unavailable.', 503);
        }
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function isPostgres(): bool
    {
        return $this->driver === 'pgsql';
    }

    /**
     * Executes a callback inside an ACID database transaction.
     * Supports nested calls safely when already inside an active transaction.
     *
     * @template T
     * @param callable(self): T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $ownsTx = !$this->pdo->inTransaction();
        if ($ownsTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $result = $callback($this);
            if ($ownsTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($ownsTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function castUuid(string $placeholder): string
    {
        return $this->isPostgres() ? "CAST({$placeholder} AS UUID)" : $placeholder;
    }

    public function castInet(string $placeholder): string
    {
        return $this->isPostgres() ? "CAST({$placeholder} AS INET)" : $placeholder;
    }

    public function castJsonb(string $placeholder): string
    {
        return $this->isPostgres() ? "CAST({$placeholder} AS JSONB)" : $placeholder;
    }

    public function forUpdate(): string
    {
        return $this->isPostgres() ? ' FOR UPDATE' : '';
    }
}
