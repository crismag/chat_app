<?php

declare(strict_types=1);

namespace Chat\Http;

use CurlHandle;

/** Asks other services for several things at once. */
final class Fetch
{
    /** Kind to the other service, and still quick. */
    private const TOGETHER = 6;

    /**
     * A status of 0 means no answer arrived.
     *
     * @template K of array-key
     * @param array<K, string> $urls
     * @param list<string> $headers
     * @return array<K, array{status: int, body: string, timedOut: bool}>
     */
    public static function all(array $urls, array $headers, int $timeoutMs): array
    {
        $answers = [];
        $multi = curl_multi_init();
        foreach (array_chunk($urls, self::TOGETHER, true) as $some) {
            $waiting = array_map(
                static fn (string $url): CurlHandle => self::request($url, $headers, $timeoutMs),
                $some,
            );
            foreach ($waiting as $curl) {
                curl_multi_add_handle($multi, $curl);
            }
            $results = [];
            do {
                curl_multi_exec($multi, $running);
                while (($done = curl_multi_info_read($multi)) !== false) {
                    $results[spl_object_id($done['handle'])] = $done['result'];
                }
                if ($running > 0) {
                    curl_multi_select($multi, 0.5);
                }
            } while ($running > 0);
            foreach ($waiting as $key => $curl) {
                $result = $results[spl_object_id($curl)] ?? CURLE_RECV_ERROR;
                $answers[$key] = [
                    'status' => $result === CURLE_OK ? (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE) : 0,
                    'body' => (string) curl_multi_getcontent($curl),
                    'timedOut' => $result === CURLE_OPERATION_TIMEDOUT,
                ];
                curl_multi_remove_handle($multi, $curl);
            }
        }
        curl_multi_close($multi);
        return $answers;
    }

    /** @param list<string> $headers */
    private static function request(string $url, array $headers, int $timeoutMs): CurlHandle
    {
        $curl = curl_init($url) ?: throw new \RuntimeException('curl is not available.');
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_NOSIGNAL => true,
        ]);
        return $curl;
    }
}
