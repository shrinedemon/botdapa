<?php
require_once __DIR__ . '/../config/config.php';

/**
 * Memanggil Google Gemini API menggunakan PHP Native cURL.
 * Jika $expectJson = true, memaksa output JSON terstruktur.
 */
function callGeminiAPI(string $prompt, bool $expectJson = false, float $temperature = 0.4): array {
    if (empty(GEMINI_API_KEY) || GEMINI_API_KEY === 'MASUKKAN_GEMINI_API_KEY_ANDA_DISINI') {
        return [
            'success' => false,
            'error'   => 'GEMINI_API_KEY belum diisi di file config/config.php.'
        ];
    }

    $url = sprintf(
        'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
        urlencode(GEMINI_MODEL),
        urlencode(GEMINI_API_KEY)
    );

    $generationConfig = [
        'temperature' => $temperature,
    ];
    if ($expectJson) {
        $generationConfig['responseMimeType'] = 'application/json';
    }

    $payload = [
        'contents' => [
            [
                'parts' => [
                    ['text' => $prompt]
                ]
            ]
        ],
        'generationConfig' => $generationConfig
    ];

    $maxRetries = 2;
    $response = '';
    $curlErr  = '';
    $httpCode = 0;

    for ($attempt = 0; $attempt <= $maxRetries; $attempt++) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 90,
            CURLOPT_SSL_VERIFYPEER => CURL_VERIFY_SSL,
        ]);

        $response = curl_exec($ch);
        $curlErr  = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!$curlErr && $httpCode !== 429 && $httpCode !== 503) {
            break;
        }
        if ($attempt < $maxRetries) {
            usleep(1500000); // 1.5 detik sebelum retry
        }
    }

    if ($curlErr) {
        return [
            'success' => false,
            'error'   => 'cURL Error: ' . $curlErr
        ];
    }

    $decoded = json_decode($response, true);
    if ($httpCode < 200 || $httpCode >= 300) {
        $apiMsg = $decoded['error']['message'] ?? ('HTTP ' . $httpCode);
        return [
            'success' => false,
            'error'   => 'Gemini API Error: ' . $apiMsg
        ];
    }

    $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
    if ($text === '') {
        return [
            'success' => false,
            'error'   => 'AI tidak mengembalikan jawaban teks.'
        ];
    }

    if ($expectJson) {
        $clean = trim($text);
        $clean = preg_replace('/^```json\s*/i', '', $clean);
        $clean = preg_replace('/^```\s*/', '', $clean);
        $clean = preg_replace('/\s*```$/', '', $clean);
        $json = json_decode($clean, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return [
                'success' => false,
                'error'   => 'Gagal parse JSON dari AI: ' . json_last_error_msg(),
                'raw'     => $text
            ];
        }
        return [
            'success' => true,
            'data'    => $json
        ];
    }

    return [
        'success' => true,
        'text'    => $text
    ];
}
