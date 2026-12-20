<?php
declare(strict_types=1);

namespace App\Payment;

/**
 * Kontrak payment gateway. Status yang dikembalikan selalu salah satu dari:
 * pending | paid | failed | expired | refunded
 */
interface GatewayInterface
{
    public function name(): string;

    /**
     * Buat transaksi QRIS dinamis.
     * @return array{transaction_id:?string, qr_string:?string, qr_url:?string, expires_at:?string, raw:array}
     */
    public function createQris(array $order, array $items, string $reference, int $expiryMinutes): array;

    /**
     * Buat halaman/popup checkout gateway (VA, e-wallet, kartu, dll).
     * @return array{token:?string, redirect_url:?string, expires_at:?string, raw:array}
     */
    public function createCheckout(array $order, array $items, string $reference, int $expiryMinutes): array;

    /** @return array{status:string, transaction_id:?string, amount:?int, raw:array} */
    public function status(string $reference): array;

    /**
     * Verifikasi & parse notifikasi (webhook) dari gateway.
     * @return array{valid:bool, reference:?string, status:string, transaction_id:?string, amount:?int, raw:array}
     */
    public function parseNotification(string $body, array $headers): array;

    /** Data yang diperlukan front-end (mis. URL snap.js & client key). */
    public function frontend(): array;
}
