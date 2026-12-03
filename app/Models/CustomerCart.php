<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;
use Throwable;

final class CustomerCart
{
    public function __construct(private readonly PDO $connection)
    {
    }

    public static function normalizeSessionItems(mixed $items): array
    {
        if (!is_array($items)) {
            return [];
        }

        $normalized = [];
        foreach ($items as $cartKey => $quantity) {
            $key = (string) $cartKey;
            if (preg_match('/\A[1-9][0-9]*(?::v[1-9][0-9]*)?\z/', $key) === 1
                && strlen($key) <= 64
                && is_int($quantity)
                && $quantity > 0
                && $quantity <= 4294967295) {
                $normalized[$key] = $quantity;
            }
        }

        return $normalized;
    }

    public function findForCustomer(string $userId): array
    {
        $statement = $this->connection->prepare(
            'SELECT cart_key, quantity FROM customer_cart_items WHERE user_id = :user_id'
        );
        $statement->execute(['user_id' => $userId]);

        $items = [];
        foreach ($statement->fetchAll() as $item) {
            $cartKey = (string) $item['cart_key'];
            $quantity = (int) $item['quantity'];
            $this->validateItem($cartKey, $quantity);
            $items[$cartKey] = $quantity;
        }

        return $items;
    }

    public function mergeForCustomer(string $userId, array $items): void
    {
        if ($items === []) {
            return;
        }

        $this->connection->beginTransaction();
        try {
            $statement = $this->connection->prepare(
                'INSERT INTO customer_cart_items (user_id, cart_key, quantity)'
                . ' VALUES (:user_id, :cart_key, :quantity)'
                . ' ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)'
            );
            foreach ($items as $cartKey => $quantity) {
                $this->validateItem((string) $cartKey, $quantity);
                $statement->execute([
                    'user_id' => $userId,
                    'cart_key' => (string) $cartKey,
                    'quantity' => $quantity,
                ]);
            }
            $this->connection->commit();
        } catch (Throwable $exception) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }

    public function addForCustomer(string $userId, string $cartKey, int $quantity): void
    {
        $this->validateItem($cartKey, $quantity);
        $statement = $this->connection->prepare(
            'INSERT INTO customer_cart_items (user_id, cart_key, quantity)'
            . ' VALUES (:user_id, :cart_key, :quantity)'
            . ' ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)'
        );
        $statement->execute([
            'user_id' => $userId,
            'cart_key' => $cartKey,
            'quantity' => $quantity,
        ]);
    }

    public function setForCustomer(string $userId, string $cartKey, int $quantity): void
    {
        $this->validateItem($cartKey, $quantity);
        $statement = $this->connection->prepare(
            'INSERT INTO customer_cart_items (user_id, cart_key, quantity)'
            . ' VALUES (:user_id, :cart_key, :quantity)'
            . ' ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)'
        );
        $statement->execute([
            'user_id' => $userId,
            'cart_key' => $cartKey,
            'quantity' => $quantity,
        ]);
    }

    public function removeForCustomer(string $userId, string $cartKey): void
    {
        $this->validateItem($cartKey, 1);
        $statement = $this->connection->prepare(
            'DELETE FROM customer_cart_items WHERE user_id = :user_id AND cart_key = :cart_key'
        );
        $statement->execute([
            'user_id' => $userId,
            'cart_key' => $cartKey,
        ]);
    }

    public function clearForCustomer(string $userId): void
    {
        $statement = $this->connection->prepare(
            'DELETE FROM customer_cart_items WHERE user_id = :user_id'
        );
        $statement->execute(['user_id' => $userId]);
    }

    private function validateItem(string $cartKey, mixed $quantity): void
    {
        if (preg_match('/\A[1-9][0-9]*(?::v[1-9][0-9]*)?\z/', $cartKey) !== 1
            || strlen($cartKey) > 64
            || !is_int($quantity)
            || $quantity < 1
            || $quantity > 4294967295) {
            throw new RuntimeException('Invalid customer cart item.');
        }
    }
}
