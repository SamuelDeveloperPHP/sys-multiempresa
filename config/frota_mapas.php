<?php

return [
    // Em produção, configure serviços próprios/contratados compatíveis com Nominatim e OSRM.
    // Serviços públicos são apenas o fallback do ambiente local para pontos públicos.
    'geocoder_url' => env('FROTA_GEOCODER_URL', env('APP_ENV') === 'local' ? 'https://nominatim.openstreetmap.org' : null),
    'router_url' => env('FROTA_ROUTER_URL', env('APP_ENV') === 'local' ? 'https://router.project-osrm.org' : null),
    'user_agent' => env('FROTA_MAPS_USER_AGENT', 'GestaoFrotas/1.0 (+'.env('APP_URL', 'http://localhost').')'),
    'ca_bundle' => env('FROTA_MAPS_CA_BUNDLE'),
    'tile_url' => env('FROTA_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
    'tile_attribution' => env('FROTA_TILE_ATTRIBUTION', '© OpenStreetMap contributors'),
];
