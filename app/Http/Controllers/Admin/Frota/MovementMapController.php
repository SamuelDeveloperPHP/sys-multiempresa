<?php

namespace App\Http\Controllers\Admin\Frota;

use App\Http\Controllers\Controller;
use App\Services\Frota\MovementAddress;
use App\Services\Frota\MovementMapService;
use Illuminate\Http\Request;

class MovementMapController extends Controller
{
    public function geocode(Request $request, MovementMapService $maps)
    {
        $data = $request->validate(MovementAddress::rules('endereco'));
        if ($maps->settings()['publicGeocoder']) {
            $request->validate(['public_place' => 'accepted']);
        }
        return response()->json(['candidates' => $maps->geocode($data['endereco'])]);
    }

    public function route(Request $request, MovementMapService $maps)
    {
        $data = $request->validate([...MovementAddress::rules('origem_endereco'), ...MovementAddress::rules('destino_endereco')]);
        return response()->json(['rota' => $maps->route($data['origem_endereco'], $data['destino_endereco'])]);
    }
}
