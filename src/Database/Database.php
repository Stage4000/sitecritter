<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use PDOException;
use RuntimeException;

class Database
{
    private ?PDO $pdo = null;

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
}
