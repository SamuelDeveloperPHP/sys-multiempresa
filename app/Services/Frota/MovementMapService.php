<?php

namespace App\Services\Frota;

use App\Helpers\CompanyContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

class MovementMapService
{
    public function settings(): array
    {
        return [
            'tileUrl' => config('frota_mapas.tile_url'),
            'attribution' => config('frota_mapas.tile_attribution'),
            'geocoderAvailable' => (bool) config('frota_mapas.geocoder_url'),
            'routerAvailable' => (bool) config('frota_mapas.router_url'),
            'publicGeocoder' => parse_url((string) config('frota_mapas.geocoder_url'), PHP_URL_HOST) === 'nominatim.openstreetmap.org',
        ];
    }

    public function geocode(array $address): array
    {
        $base = $this->base('geocoder_url');
        // Complemento e nomes de imóveis não são enviados ao provedor.
        $query = implode(', ', [$address['logradouro'].' '.$address['numero'], $address['cidade'], $address['uf'], 'Brasil']);
        $key = 'frota:geocode:'.CompanyContext::id().':'.hash('sha256', $base.$query);
        if (($cached = Cache::get($key)) !== null) return $cached;
        // Limite global conservador, compartilhado por todos os usuários da aplicação.
        abort_unless(Cache::add('frota:geocoder:slot', true, 2), 429, 'Aguarde dois segundos antes de consultar outro endereço.');
        $response = $this->get($base.'/search', ['q' => $query, 'format' => 'jsonv2', 'countrycodes' => 'br', 'limit' => 5]);
        if (!is_array($response)) throw ValidationException::withMessages(['endereco' => 'O serviço de endereços retornou uma resposta inválida.']);
        $candidates = [];
        foreach ($response as $item) {
            if (!is_array($item) || !is_numeric($item['lat'] ?? null) || !is_numeric($item['lon'] ?? null)) continue;
            $lat = (float) $item['lat']; $lng = (float) $item['lon'];
            if (abs($lat) > 90 || abs($lng) > 180) continue;
            $candidates[] = ['label' => mb_substr((string) ($item['display_name'] ?? 'Ponto encontrado'), 0, 500), 'latitude' => $lat, 'longitude' => $lng];
        }
        Cache::put($key, $candidates, now()->addDays(7));
        return $candidates;
    }

    public function route(array $origin, array $destination): array
    {
        $base = $this->base('router_url');
        $a = MovementAddress::point($origin); $b = MovementAddress::point($destination);
        if (!$a || !$b) throw ValidationException::withMessages(['rota' => 'Localize os dois endereços ou informe as coordenadas antes de calcular a rota.']);
        if ($a === $b) throw ValidationException::withMessages(['rota' => 'Origem e destino possuem o mesmo ponto. Confira as coordenadas.']);
        $key = $this->routeKey($origin, $destination);
        if ($cached = Cache::get($key)) return $cached;
        $coordinates = implode(',', $a).';'.implode(',', $b);
        $response = $this->get($base.'/route/v1/driving/'.$coordinates, ['overview' => 'full', 'geometries' => 'geojson', 'steps' => 'false', 'alternatives' => 'false', 'radiuses' => '150;150']);
        if (!is_array($response)) throw ValidationException::withMessages(['rota' => 'O serviço de rotas retornou uma resposta inválida.']);
        $route = $response['routes'][0] ?? null;
        if (($response['code'] ?? null) !== 'Ok' || !is_array($route)) throw ValidationException::withMessages(['rota' => 'Não foi encontrada uma rota viária entre esses pontos.']);
        $geometry = $route['geometry'] ?? [];
        if (!is_array($geometry)) throw ValidationException::withMessages(['rota' => 'O serviço de rotas retornou um trajeto inválido.']);
        $points = $geometry['coordinates'] ?? [];
        if (($geometry['type'] ?? '') !== 'LineString' || !is_array($points) || count($points) < 2 || count($points) > 50000 || !is_numeric($route['distance'] ?? null) || !is_numeric($route['duration'] ?? null)) {
            throw ValidationException::withMessages(['rota' => 'O serviço de rotas retornou um trajeto inválido.']);
        }
        foreach ($points as $point) {
            if (!is_array($point) || count($point) !== 2 || !is_numeric($point[0]) || !is_numeric($point[1]) || abs((float)$point[0]) > 180 || abs((float)$point[1]) > 90) {
                throw ValidationException::withMessages(['rota' => 'O serviço de rotas retornou coordenadas inválidas.']);
            }
        }
        $result = ['geometry' => $geometry, 'distance_m' => max(0, (float)$route['distance']), 'duration_s' => max(0, (float)$route['duration']), 'calculated_at' => now()->toIso8601String(), 'profile' => 'driving', 'provider' => parse_url($base, PHP_URL_HOST)];
        Cache::put($key, $result, now()->addDay());
        return $result;
    }

    public function cachedRoute(array $origin, array $destination): ?array
    {
        if (!MovementAddress::point($origin) || !MovementAddress::point($destination)) return null;
        return Cache::get($this->routeKey($origin, $destination));
    }

    private function routeKey(array $a, array $b): string
    {
        return 'frota:route:'.CompanyContext::id().':'.hash('sha256', json_encode([config('frota_mapas.router_url'), MovementAddress::point($a), MovementAddress::point($b)]));
    }

    private function base(string $key): string
    {
        $base = rtrim((string) config('frota_mapas.'.$key), '/');
        abort_unless($base && parse_url($base, PHP_URL_SCHEME) === 'https', 503, 'Serviço de mapas não configurado.');
        return $base;
    }

    private function get(string $url, array $query): mixed
    {
        try {
            $response = Http::acceptJson()->withUserAgent(config('frota_mapas.user_agent'))
                ->withOptions(['verify' => config('frota_mapas.ca_bundle') ?: true])
                ->connectTimeout(3)->timeout(12)->withoutRedirecting()->get($url, $query);
            if (!$response->successful()) throw new \RuntimeException('map_provider_unavailable');
            return $response->json();
        } catch (Throwable $exception) {
            // URLs e endereços não entram no log de falha do provedor.
            logger()->warning('Serviço de mapas indisponível', ['exception_type' => $exception::class]);
            abort(503, 'Não foi possível consultar o serviço de mapas. O endereço pode ser salvo sem rota.');
        }
    }
}
