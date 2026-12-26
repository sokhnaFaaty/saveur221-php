<?php

declare(strict_types=1);

namespace Core;

use PDO;
use PDOException;
use Exceptions\ValidationException;

class Database
{
    private static ?PDO $pdo = null;

    private function __construct()
    {
    }

    public static function connect(): PDO
    {
        if (self::$pdo === null) {
            $dsn = sprintf(
                'pgsql:host=%s;port=%s;dbname=%s',
                $_ENV['DB_HOST'] ?? '127.0.0.1',
                $_ENV['DB_PORT'] ?? '5432',
                $_ENV['DB_NAME'] ?? 'saveur221'
            );

            try {
                self::$pdo = new PDO($dsn, $_ENV['DB_USER'] ?? 'postgres', $_ENV['DB_PASSWORD'] ?? '', [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ, 
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                self::$pdo->exec("SET client_encoding TO 'UTF8'");
                self::$pdo->exec("SET NAMES 'UTF8'");
            } catch (PDOException $e) {
                throw new PDOException('Echec de connexion a la base : ' . $e->getMessage());
            }
        }

        return self::$pdo;
    }

    // Pour faire les requetes SELECT (renvoie un tableau d'objets)
    public static function executeSelect(string $sql, array $params = []): array
    {
        return self::executer($sql, $params)->fetchAll();
    }

    // Pour faire les requetes INSERT, UPDATE, DELETE (renvoie true ou false)
    public static function executeUpdate(string $sql, array $params = []): bool
    {
        self::executer($sql, $params);
        return true;
    }

    /**
     * Execute $action dans une transaction : tout est enregistre, ou rien.
     * Si une transaction est deja ouverte, $action s'y ajoute simplement.
     */
    public static function transaction(callable $action): mixed
    {
        $pdo = self::connect();
        if ($pdo->inTransaction()) {
            return $action();
        }

        $pdo->beginTransaction();
        try {
            $resultat = $action();
            $pdo->commit();
            return $resultat;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    // Les refus de PostgreSQL dus a la saisie deviennent un message clair au lieu d'une erreur 500.
    private static function executer(string $sql, array $params): \PDOStatement
    {
        try {
            $stmt = self::connect()->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch (PDOException $e) {
            $message = match ((string) $e->getCode()) {
                '23505' => 'Cette valeur est deja utilisee (verifiez aussi la corbeille).',
                '23503' => 'Suppression impossible : cet element est encore utilise ailleurs.',
                '22001' => 'Un des textes saisis est trop long.',
                '22003' => 'Un des nombres saisis est trop grand.',
                '22021', '22P02' => 'Une des valeurs saisies est illisible.',
                default => null,
            };
            throw $message === null ? $e : new ValidationException($message);
        }
    }
}