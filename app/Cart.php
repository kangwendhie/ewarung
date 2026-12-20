<?php
declare(strict_types=1);

namespace App;

final class Cart
{
    public static function items(int $userId, ?array $onlyIds = null): array
    {
        $sql = 'SELECT c.id AS cart_id, c.qty, p.*, cat.name AS category_name
                FROM cart_items c
                JOIN products p ON p.id = c.product_id
                LEFT JOIN categories cat ON cat.id = p.category_id
                WHERE c.user_id = ?';
        $params = [$userId];
        if ($onlyIds !== null) {
            $onlyIds = array_values(array_filter(array_map('intval', $onlyIds)));
            if (!$onlyIds) {
                return [];
            }
            $sql .= ' AND c.id IN (' . implode(',', array_fill(0, count($onlyIds), '?')) . ')';
            $params = array_merge($params, $onlyIds);
        }
        $sql .= ' ORDER BY c.created_at DESC';
        return Database::all($sql, $params);
    }

    public static function count(int $userId): int
    {
        return (int) Database::value('SELECT COALESCE(SUM(qty),0) FROM cart_items WHERE user_id = ?', [$userId]);
    }

    /** @return int id baris cart */
    public static function add(int $userId, int $productId, int $qty): int
    {
        $product = Database::one('SELECT id, stock, is_active FROM products WHERE id = ?', [$productId]);
        if (!$product || !$product['is_active']) {
            throw new \RuntimeException('Produk tidak tersedia.');
        }
        $qty = max(1, $qty);
        $existing = (int) Database::value('SELECT qty FROM cart_items WHERE user_id = ? AND product_id = ?', [$userId, $productId]);
        $newQty = min($existing + $qty, (int) $product['stock']);
        if ($newQty < 1) {
            throw new \RuntimeException('Stok produk habis.');
        }
        Database::exec(
            'INSERT INTO cart_items (user_id, product_id, qty) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE qty = VALUES(qty)',
            [$userId, $productId, $newQty]
        );
        return (int) Database::value('SELECT id FROM cart_items WHERE user_id = ? AND product_id = ?', [$userId, $productId]);
    }

    public static function update(int $userId, int $cartId, int $qty): void
    {
        if ($qty < 1) {
            self::remove($userId, $cartId);
            return;
        }
        Database::exec(
            'UPDATE cart_items c JOIN products p ON p.id = c.product_id
             SET c.qty = LEAST(?, GREATEST(p.stock, 1)) WHERE c.id = ? AND c.user_id = ?',
            [$qty, $cartId, $userId]
        );
    }

    public static function remove(int $userId, int $cartId): void
    {
        Database::exec('DELETE FROM cart_items WHERE id = ? AND user_id = ?', [$cartId, $userId]);
    }
}
