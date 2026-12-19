<?php
/**
 * MediMax - Razorpay Payment Gateway Service
 *
 * Lightweight wrapper over Razorpay REST API v1 (Orders, Payments) and
 * HMAC-SHA256 payment signature verification using native PHP cURL & OpenSSL/hash_hmac.
 */
class RazorpayService {

    private const API_BASE = 'https://api.razorpay.com/v1';

    private string $keyId;
    private string $keySecret;
    private string $currency;
    /** @var callable|null */
    private $httpTransport;

    public function __construct(?string $keyId = null, ?string $keySecret = null, ?string $currency = null, ?callable $httpTransport = null) {
        $this->keyId     = trim((string)($keyId ?? (defined('RAZORPAY_KEY_ID') ? RAZORPAY_KEY_ID : '')));
        $this->keySecret = trim((string)($keySecret ?? (defined('RAZORPAY_KEY_SECRET') ? RAZORPAY_KEY_SECRET : '')));
        $this->currency  = strtoupper(trim((string)($currency ?? (defined('RAZORPAY_CURRENCY') ? RAZORPAY_CURRENCY : 'INR')))) ?: 'INR';
        $this->httpTransport = $httpTransport;
    }

    public function getKeyId(): string {
        return $this->keyId;
    }

    public function getCurrency(): string {
        return $this->currency;
    }

    public function isConfigured(): bool {
        return $this->keyId !== '' && $this->keySecret !== '';
    }

    /**
     * Create a Razorpay Order in paise for the given INR amount.
     *
     * @return array{ok: bool, order: ?array, error: string}
     */
    public function createOrder(float $amountInr, string $receipt, array $notes = []): array {
        if (!$this->isConfigured()) {
            return [
                'ok'    => false,
                'order' => null,
                'error' => 'Razorpay API keys are not configured. Set RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET in .env.'
            ];
        }

        $amountPaise = (int)round($amountInr * 100);
        if ($amountPaise < 100) {
            return [
                'ok'    => false,
                'order' => null,
                'error' => 'Online payment requires a minimum payable amount of ₹1.00.'
            ];
        }

        $payload = [
            'amount'          => $amountPaise,
            'currency'        => $this->currency,
            'receipt'         => mb_substr($receipt, 0, 40),
            'payment_capture' => 1,
        ];
        if (!empty($notes)) {
            $payload['notes'] = $notes;
        }

        $resp = $this->request('POST', '/orders', $payload);
        if (!$resp['ok']) {
            return ['ok' => false, 'order' => null, 'error' => $resp['error']];
        }

        $order = $resp['data'];
        if (empty($order['id'])) {
            return ['ok' => false, 'order' => null, 'error' => 'Invalid response received from Razorpay Orders API.'];
        }

        return ['ok' => true, 'order' => $order, 'error' => ''];
    }

    /**
     * Fetch a payment object from Razorpay API to inspect captured status & payment instrument details.
     *
     * @return array{ok: bool, payment: ?array, error: string}
     */
    public function fetchPayment(string $paymentId): array {
        $paymentId = trim($paymentId);
        if (!$this->isConfigured() || $paymentId === '') {
            return ['ok' => false, 'payment' => null, 'error' => 'Invalid payment lookup configuration.'];
        }

        $resp = $this->request('GET', '/payments/' . rawurlencode($paymentId));
        if (!$resp['ok']) {
            return ['ok' => false, 'payment' => null, 'error' => $resp['error']];
        }

        return ['ok' => true, 'payment' => $resp['data'], 'error' => ''];
    }

    /**
     * Verify Checkout payment signature using HMAC-SHA256 (constant-time comparison).
     */
    public function verifySignature(string $razorpayOrderId, string $razorpayPaymentId, string $razorpaySignature): bool {
        if ($this->keySecret === '' || $razorpayOrderId === '' || $razorpayPaymentId === '' || $razorpaySignature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $razorpayOrderId . '|' . $razorpayPaymentId, $this->keySecret);
        return hash_equals($expected, trim($razorpaySignature));
    }

    /**
     * Build a human-readable payment summary from a verified Razorpay payment payload.
     */
    public static function formatPaymentSummary(string $orderId, string $paymentId, ?array $paymentData = null): string {
        $parts = ["Razorpay Payment ID: {$paymentId}", "Order ID: {$orderId}"];

        if (is_array($paymentData)) {
            $method = strtolower((string)($paymentData['method'] ?? ''));
            if ($method === 'upi' && !empty($paymentData['vpa'])) {
                $parts[] = 'Method: UPI (' . $paymentData['vpa'] . ')';
            } elseif ($method === 'card' && !empty($paymentData['card']) && is_array($paymentData['card'])) {
                $network = $paymentData['card']['network'] ?? 'Card';
                $last4   = $paymentData['card']['last4'] ?? '****';
                $parts[] = "Method: {$network} Card ending in {$last4}";
            } elseif ($method === 'netbanking' && !empty($paymentData['bank'])) {
                $parts[] = 'Method: Net Banking (' . $paymentData['bank'] . ')';
            } elseif ($method !== '') {
                $detail = !empty($paymentData['wallet']) ? ($method . ' - ' . $paymentData['wallet']) : strtoupper($method);
                $parts[] = 'Method: ' . $detail;
            }
        }

        return implode(' | ', $parts);
    }

    /**
     * Execute an authenticated HTTP request to Razorpay REST API.
     *
     * @return array{ok: bool, status: int, data: array, error: string}
     */
    private function request(string $method, string $path, ?array $body = null): array {
        $url = self::API_BASE . $path;

        if ($this->httpTransport !== null) {
            return ($this->httpTransport)($method, $url, $this->keyId, $this->keySecret, $body);
        }

        if (!function_exists('curl_init')) {
            return ['ok' => false, 'status' => 0, 'data' => [], 'error' => 'PHP cURL extension is required for Razorpay payments.'];
        }

        $ch = curl_init($url);
        $headers = ['Accept: application/json'];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD        => $this->keyId . ':' . $this->keySecret,
            CURLOPT_HTTPAUTH       => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
        ];

        if (strtoupper($method) === 'POST') {
            $jsonBody = json_encode($body ?? []);
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = $jsonBody;
        }

        $opts[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opts);

        $rawBody  = curl_exec($ch);
        $curlErr  = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($rawBody === false || $curlErr !== '') {
            return ['ok' => false, 'status' => $httpCode, 'data' => [], 'error' => 'Could not connect to Razorpay gateway: ' . $curlErr];
        }

        $decoded = json_decode($rawBody, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'status' => $httpCode, 'data' => [], 'error' => 'Unexpected non-JSON response from Razorpay.'];
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $apiMsg = $decoded['error']['description'] ?? $decoded['error']['reason'] ?? ('Razorpay API error (HTTP ' . $httpCode . ')');
            return ['ok' => false, 'status' => $httpCode, 'data' => $decoded, 'error' => $apiMsg];
        }

        return ['ok' => true, 'status' => $httpCode, 'data' => $decoded, 'error' => ''];
    }
}
