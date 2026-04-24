<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use PDOException;
use RuntimeException;

class Database
{
    private ?PDO $pdo = null;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(private readonly array $config)
    {
    }

    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            try {
                $this->pdo = new PDO(
                    $this->config['dsn'],
                    $this->config['user'],
                    $this->config['pass'],
                    $this->config['options']
                );
            } catch (PDOException $exception) {
                throw new RuntimeException(
                    'Database connection failed. Ensure a PDO driver is installed and the database is reachable.',
                    0,
                    $exception
                );
            }
        }

        return $this->pdo;
    }

    public function prepare(string $sql): \PDOStatement
    {
        $statement = $this->pdo()->prepare($sql);

        if (!$statement instanceof \PDOStatement) {
            throw new RuntimeException('Failed to prepare SQL statement.');
        }

        return $statement;
    }

    public function query(string $sql): \PDOStatement
    {
        $statement = $this->pdo()->query($sql);

        if (!$statement instanceof \PDOStatement) {
            throw new RuntimeException('Failed to execute SQL query.');
        }

        return $statement;
    }
}
