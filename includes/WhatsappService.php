<?php
declare(strict_types=1);

/**
 * Service pengiriman notifikasi WhatsApp via cURL.
 * Mendukung gateway lokal Indonesia (Fonnte, Wablas) maupun server Baileys/WA-Gateway mandiri.
 */
class WhatsappService
{
    private string $apiUrl;
    private string $apiToken;
    private int $timeout;

    public function __construct(string $apiUrl, string $apiToken, int $timeout = 8)
    {
        $this->apiUrl   = trim($apiUrl);
        $this->apiToken = trim($apiToken);
        $this->timeout  = $timeout;
    }

    /**
     * Konversi nomor HP Indonesia ke format 628xxx.
     */
    public static function normalizeNumber(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string)($phone ?? ''));
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }
        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }
        return $digits;
    }

    /**
     * Kirim pesan WhatsApp ke satu nomor tujuan.
     * Tidak pernah melempar exception agar proses utama tidak terganggu bila server WA offline.
     */
    public function send(string $phone, string $message): array
    {
        $target = self::normalizeNumber($phone);
        if ($target === '' || $this->apiUrl === '') {
            return ['ok' => false, 'error' => 'Nomor tujuan atau URL API WA kosong.'];
        }
        if (!function_exists('curl_init')) {
            error_log('WhatsappService: ekstensi PHP cURL tidak aktif.');
            return ['ok' => false, 'error' => 'Ekstensi PHP cURL tidak aktif.'];
        }

        try {
            $isFormGateway = str_contains(strtolower($this->apiUrl), 'fonnte.com')
                || str_contains(strtolower($this->apiUrl), 'wablas.com');

            $payload = [
                'target'  => $target, // Fonnte
                'phone'   => $target, // Wablas / banyak gateway Baileys
                'number'  => $target, // Alternatif gateway Baileys
                'message' => $message,
            ];

            $headers = [];
            if ($this->apiToken !== '') {
                $headers[] = 'Authorization: ' . $this->apiToken;
            }

            $ch = curl_init($this->apiUrl);
            if ($ch === false) {
                return ['ok' => false, 'error' => 'Gagal inisialisasi cURL.'];
            }

            if ($isFormGateway) {
                $body = http_build_query($payload);
            } else {
                $headers[] = 'Content-Type: application/json';
                $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
            }

            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT        => $this->timeout,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);

            $resp     = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr  = curl_error($ch);
            curl_close($ch);

            if ($resp === false || $curlErr !== '') {
                error_log("WhatsappService cURL error ($target): $curlErr");
                return ['ok' => false, 'error' => $curlErr ?: 'Koneksi ke server WA gagal.'];
            }

            $ok = $httpCode >= 200 && $httpCode < 300;
            if (!$ok) {
                error_log("WhatsappService HTTP $httpCode ($target): " . substr((string)$resp, 0, 200));
            }
            return ['ok' => $ok, 'http_code' => $httpCode, 'response' => $resp];
        } catch (Throwable $t) {
            error_log('WhatsappService exception: ' . $t->getMessage());
            return ['ok' => false, 'error' => $t->getMessage()];
        }
    }
}
