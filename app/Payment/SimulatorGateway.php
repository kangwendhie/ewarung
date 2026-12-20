<?php
declare(strict_types=1);

namespace App\Payment;

use App\Database;

/**
 * Gateway tiruan untuk pengembangan & demo. Membuat QRIS dinamis berformat EMVCo
 * (bisa dipindai, tapi tidak bisa dibayar sungguhan) dan menyediakan halaman
 * "simulasi bayar" yang mengirim notifikasi bertanda tangan ke webhook yang sama
 * dengan yang dipakai gateway asli.
 */
final class SimulatorGateway implements GatewayInterface
{
    public function name(): string
    {
        return 'simulator';
    }

    public function frontend(): array
    {
        return [];
    }

    public function createQris(array $order, array $items, string $reference, int $expiryMinutes): array
    {
        return [
            'transaction_id' => 'SIM-' . strtoupper(bin2hex(random_bytes(6))),
            'qr_string'      => self::buildQris((int) $order['total'], $reference),
            'qr_url'         => null,
            'expires_at'     => date('Y-m-d H:i:s', time() + $expiryMinutes * 60),
            'raw'            => ['simulator' => true],
        ];
    }

    public function createCheckout(array $order, array $items, string $reference, int $expiryMinutes): array
    {
        return [
            'token'        => null,
            'redirect_url' => url('payment/simulator.php?ref=' . rawurlencode($reference)),
            'expires_at'   => date('Y-m-d H:i:s', time() + $expiryMinutes * 60),
            'raw'          => ['simulator' => true],
        ];
    }

    public function status(string $reference): array
    {
        $p = Database::one('SELECT status, transaction_id, amount, expires_at FROM payments WHERE reference = ?', [$reference]);
        $status = $p['status'] ?? 'pending';
        if ($status === 'pending' && $p && $p['expires_at'] && strtotime($p['expires_at']) < time()) {
            $status = 'expired';
        }
        return ['status' => $status, 'transaction_id' => $p['transaction_id'] ?? null, 'amount' => isset($p['amount']) ? (int) $p['amount'] : null, 'raw' => ['simulator' => true]];
    }

    public static function sign(string $body): string
    {
        return hash_hmac('sha256', $body, (string) config('app.key'));
    }

    public function parseNotification(string $body, array $headers): array
    {
        $data = json_decode($body, true) ?: [];
        $sig = $headers['x-simulator-signature'] ?? '';
        $valid = is_string($sig) && $sig !== '' && hash_equals(self::sign($body), $sig);
        return [
            'valid'          => $valid,
            'reference'      => $data['reference'] ?? null,
            'status'         => in_array($data['status'] ?? '', ['paid', 'failed', 'expired'], true) ? $data['status'] : 'pending',
            'transaction_id' => $data['transaction_id'] ?? null,
            'amount'         => isset($data['amount']) ? (int) $data['amount'] : null,
            'raw'            => $data,
        ];
    }

    // ---------- QRIS (EMVCo MPM) ----------

    private static function tlv(string $id, string $value): string
    {
        return $id . str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT) . $value;
    }

    public static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        for ($i = 0, $n = strlen($data); $i < $n; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($b = 0; $b < 8; $b++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }
        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    public static function buildQris(int $amount, string $reference): string
    {
        $merchant = substr(preg_replace('/[^A-Za-z0-9 ]/', '', (string) config('app.name', 'EWARUNG')) ?: 'EWARUNG', 0, 25);
        $city = substr(strtoupper((string) config('store.city', 'JAKARTA')), 0, 15);
        $payload = self::tlv('00', '01')
            . self::tlv('01', '12') // 12 = dinamis (sekali pakai)
            . self::tlv('26', self::tlv('00', 'ID.CO.EWARUNG.SIMULATOR') . self::tlv('01', '936000000000000000') . self::tlv('02', 'SIMULATOR') . self::tlv('03', 'UMI'))
            . self::tlv('52', '5411')
            . self::tlv('53', '360')
            . self::tlv('54', (string) $amount)
            . self::tlv('58', 'ID')
            . self::tlv('59', strtoupper($merchant))
            . self::tlv('60', $city)
            . self::tlv('62', self::tlv('01', substr($reference, 0, 25)))
            . '6304';
        return $payload . self::crc16($payload);
    }
}
