<?php
declare(strict_types=1);

namespace App\Payment;

/**
 * Integrasi Midtrans:
 *  - QRIS  : Core API  POST /v2/charge  (payment_type = qris) -> QR ditampilkan langsung di halaman kita
 *  - Lainnya: Snap     POST /snap/v1/transactions -> popup Snap (VA bank, e-wallet, kartu, dll)
 *  - Status : GET /v2/{order_id}/status
 *  - Webhook: Payment Notification URL, diverifikasi dengan signature_key
 *            sha512(order_id + status_code + gross_amount + server_key)
 */
final class MidtransGateway implements GatewayInterface
{
    public function __construct(
        private readonly string $serverKey,
        private readonly string $clientKey,
        private readonly bool $production = false,
        private readonly string $qrisAcquirer = 'gopay',
    ) {
        if ($serverKey === '' || str_contains($serverKey, 'xxxx')) {
            throw new PaymentException('Server key Midtrans belum diisi di config/config.php.');
        }
    }

    public function name(): string
    {
        return 'midtrans';
    }

    private function apiBase(): string
    {
        return $this->production ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
    }

    private function snapBase(): string
    {
        return $this->production ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com';
    }

    public function frontend(): array
    {
        return [
            'snap_js'    => $this->snapBase() . '/snap/snap.js',
            'client_key' => $this->clientKey,
        ];
    }

    private function payload(array $order, array $items, string $reference): array
    {
        $details = [];
        foreach ($items as $it) {
            $details[] = [
                'id'       => 'P' . ($it['product_id'] ?? $it['id']),
                'price'    => (int) $it['price'],
                'quantity' => (int) $it['qty'],
                'name'     => mb_substr($it['product_name'], 0, 50),
            ];
        }
        if ((int) $order['shipping_cost'] > 0) {
            $details[] = ['id' => 'ONGKIR', 'price' => (int) $order['shipping_cost'], 'quantity' => 1, 'name' => mb_substr('Ongkir ' . $order['shipping_name'], 0, 50)];
        }
        return [
            'transaction_details' => ['order_id' => $reference, 'gross_amount' => (int) $order['total']],
            'item_details'        => $details,
            'customer_details'    => [
                'first_name' => mb_substr($order['recipient_name'], 0, 50),
                'email'      => $order['customer_email'] ?? null,
                'phone'      => $order['phone'],
                'shipping_address' => [
                    'first_name' => mb_substr($order['recipient_name'], 0, 50),
                    'phone'      => $order['phone'],
                    'address'    => mb_substr($order['address'], 0, 200),
                    'country_code' => 'IDN',
                ],
            ],
        ];
    }

    public function createQris(array $order, array $items, string $reference, int $expiryMinutes): array
    {
        $body = $this->payload($order, $items, $reference) + [
            'payment_type'  => 'qris',
            'qris'          => ['acquirer' => $this->qrisAcquirer],
            'custom_expiry' => ['expiry_duration' => $expiryMinutes, 'unit' => 'minute'],
        ];
        $res = $this->request('POST', $this->apiBase() . '/v2/charge', $body);
        if (!in_array((string) ($res['status_code'] ?? ''), ['200', '201'], true)) {
            throw new PaymentException('Midtrans: ' . ($res['status_message'] ?? 'gagal membuat QRIS'));
        }
        $qrUrl = null;
        foreach ($res['actions'] ?? [] as $a) {
            if (($a['name'] ?? '') === 'generate-qr-code') {
                $qrUrl = $a['url'];
            }
        }
        return [
            'transaction_id' => $res['transaction_id'] ?? null,
            'qr_string'      => $res['qr_string'] ?? null,
            'qr_url'         => $qrUrl,
            'expires_at'     => isset($res['expiry_time']) ? date('Y-m-d H:i:s', strtotime($res['expiry_time'])) : date('Y-m-d H:i:s', time() + $expiryMinutes * 60),
            'raw'            => $res,
        ];
    }

    public function createCheckout(array $order, array $items, string $reference, int $expiryMinutes): array
    {
        $body = $this->payload($order, $items, $reference) + [
            'expiry'    => ['start_time' => date('Y-m-d H:i:s O'), 'unit' => 'minutes', 'duration' => $expiryMinutes],
            'callbacks' => ['finish' => url('payment/finish.php?order=' . rawurlencode($order['order_number']))],
        ];
        $res = $this->request('POST', $this->snapBase() . '/snap/v1/transactions', $body, true);
        if (empty($res['token'])) {
            $msg = isset($res['error_messages']) ? implode('; ', (array) $res['error_messages']) : 'gagal membuat transaksi Snap';
            throw new PaymentException('Midtrans: ' . $msg);
        }
        return [
            'token'        => $res['token'],
            'redirect_url' => $res['redirect_url'] ?? null,
            'expires_at'   => date('Y-m-d H:i:s', time() + $expiryMinutes * 60),
            'raw'          => $res,
        ];
    }

    public function status(string $reference): array
    {
        $res = $this->request('GET', $this->apiBase() . '/v2/' . rawurlencode($reference) . '/status');
        if ((string) ($res['status_code'] ?? '') === '404') {
            // Snap: transaksi belum dibuat sampai pembeli memilih metode di popup.
            return ['status' => 'pending', 'transaction_id' => null, 'amount' => null, 'raw' => $res];
        }
        return [
            'status'         => self::mapStatus($res['transaction_status'] ?? '', $res['fraud_status'] ?? null),
            'transaction_id' => $res['transaction_id'] ?? null,
            'amount'         => isset($res['gross_amount']) ? (int) round((float) $res['gross_amount']) : null,
            'raw'            => $res,
        ];
    }

    public function parseNotification(string $body, array $headers): array
    {
        $data = json_decode($body, true);
        if (!is_array($data) || empty($data['order_id'])) {
            return ['valid' => false, 'reference' => null, 'status' => 'pending', 'transaction_id' => null, 'amount' => null, 'raw' => ['body' => $body]];
        }
        $expected = hash('sha512', ($data['order_id'] ?? '') . ($data['status_code'] ?? '') . ($data['gross_amount'] ?? '') . $this->serverKey);
        $valid = is_string($data['signature_key'] ?? null) && hash_equals($expected, $data['signature_key']);
        return [
            'valid'          => $valid,
            'reference'      => (string) $data['order_id'],
            'status'         => self::mapStatus($data['transaction_status'] ?? '', $data['fraud_status'] ?? null),
            'transaction_id' => $data['transaction_id'] ?? null,
            'amount'         => isset($data['gross_amount']) ? (int) round((float) $data['gross_amount']) : null,
            'raw'            => $data,
        ];
    }

    public static function mapStatus(string $tx, ?string $fraud): string
    {
        return match ($tx) {
            'capture'    => ($fraud === null || $fraud === 'accept') ? 'paid' : 'pending',
            'settlement' => 'paid',
            'deny', 'cancel', 'failure' => 'failed',
            'expire'     => 'expired',
            'refund', 'partial_refund', 'chargeback', 'partial_chargeback' => 'refunded',
            default      => 'pending',
        };
    }

    private function request(string $method, string $url, ?array $body = null, bool $isSnap = false): array
    {
        $ch = curl_init($url);
        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Basic ' . base64_encode($this->serverKey . ':'),
        ];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 30,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($resp === false) {
            throw new PaymentException('Tidak dapat terhubung ke Midtrans: ' . $err);
        }
        $data = json_decode((string) $resp, true);
        if (!is_array($data)) {
            throw new PaymentException("Respons Midtrans tidak valid (HTTP $code).");
        }
        if ($isSnap && $code >= 400) {
            $msg = isset($data['error_messages']) ? implode('; ', (array) $data['error_messages']) : "HTTP $code";
            throw new PaymentException('Midtrans Snap: ' . $msg);
        }
        if ($code === 401) {
            throw new PaymentException('Midtrans menolak server key (401). Periksa server key & mode sandbox/production.');
        }
        return $data;
    }
}
