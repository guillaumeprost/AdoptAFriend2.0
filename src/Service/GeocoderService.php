<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Address → coordinates, through Nominatim (OpenStreetMap). Results are cached
 * for 30 days, as Nominatim's usage policy asks; a failure returns null.
 */
final class GeocoderService
{
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return array{lat: float, lng: float}|null */
    public function geocode(string $query): ?array
    {
        $query = trim(preg_replace('/\s+/', ' ', $query) ?? '');
        if ($query === '') {
            return null;
        }

        return $this->cache->get('geocode_' . md5(mb_strtolower($query)), function (ItemInterface $item) use ($query): ?array {
            $item->expiresAfter(30 * 24 * 3600);
            try {
                $data = $this->http->request('GET', 'https://nominatim.openstreetmap.org/search', [
                    'query' => ['q' => $query, 'format' => 'json', 'limit' => 1, 'countrycodes' => 'fr'],
                    'headers' => ['User-Agent' => 'AdoptAFriend/1.0'],
                    'timeout' => 8,
                ])->toArray(false);
            } catch (ExceptionInterface $e) {
                $this->logger->warning('Geocoding failed: {message}', ['message' => $e->getMessage()]);
                $item->expiresAfter(60); // retry soon

                return null;
            }

            if (!isset($data[0]['lat'], $data[0]['lon'])) {
                return null;
            }

            return ['lat' => (float) $data[0]['lat'], 'lng' => (float) $data[0]['lon']];
        });
    }
}
