<?php

namespace App\Tests\E2e;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Stands in for every outgoing HTTP call in the "e2e" environment, so the
 * end-to-end tests never depend on Nominatim (or any other external service).
 * Knows a few cities; anything else is "not found".
 */
final class FakeNominatim
{
    private const CITIES = [
        'lyon' => ['lat' => '45.7578', 'lon' => '4.8320'],
        'paris' => ['lat' => '48.8566', 'lon' => '2.3522'],
        'marseille' => ['lat' => '43.2965', 'lon' => '5.3698'],
    ];

    /** @param array<string, mixed> $options */
    public function __invoke(string $method, string $url, array $options = []): ResponseInterface
    {
        $query = mb_strtolower(urldecode($url . ' ' . json_encode($options['query'] ?? [])));
        foreach (self::CITIES as $city => $point) {
            if (str_contains($query, $city)) {
                return new MockResponse(json_encode([$point]), ['response_headers' => ['content-type' => 'application/json']]);
            }
        }

        return new MockResponse('[]', ['response_headers' => ['content-type' => 'application/json']]);
    }
}
