<?php

namespace App\Services;

class PublicHttp
{
    public function send(string $url, string $method = 'GET', array $headers = [], ?string $body = null, int $timeout = 10): array
    {
        $target = app(PublicTarget::class)->resolve($url);
        $curl = curl_init($url);
        $size = 0;
        $limit = app(PlatformSettings::class)->get()['max_response_bytes'];
        $ip = str_contains($target['ip'], ':') ? '['.$target['ip'].']' : $target['ip'];
        curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_CONNECTTIMEOUT => min(5, $timeout), CURLOPT_TIMEOUT => $timeout,
            CURLOPT_PROXY => '', CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_FRESH_CONNECT => true, CURLOPT_FORBID_REUSE => true,
            CURLOPT_RESOLVE => [$target['host'].':'.$target['port'].':'.$ip], CURLOPT_HTTPHEADER => array_map(fn ($k, $v) => "$k: $v", array_keys($headers), array_values($headers)),
            CURLOPT_WRITEFUNCTION => function ($handle, string $chunk) use (&$size, $limit) {
                $size += strlen($chunk);

                return $size > $limit ? 0 : strlen($chunk);
            },
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        try {
            curl_exec($curl);
            $errno = curl_errno($curl);
            $code = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

            return ['status_code' => $code ?: null, 'response_time_ms' => (int) round(curl_getinfo($curl, CURLINFO_TOTAL_TIME) * 1000), 'response_size' => $size,
                'error' => $errno ? ($size > $limit ? 'Response exceeded size limit.' : ($errno === CURLE_OPERATION_TIMEDOUT ? 'Request timed out.' : 'Connection or TLS failure.')) : null];
        } finally {
            curl_close($curl);
        }
    }
}
