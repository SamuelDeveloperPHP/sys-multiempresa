import { useEffect, useRef, useState } from 'react';
import 'leaflet/dist/leaflet.css';
import { addressPoint, addressText, addressPairKey } from '@/Pages/Admin/Frota/Locacoes/movement-address';

export default function MovementRouteMap({ origin, destination, routeData, settings = {}, onPointChange }) {
    const container = useRef(null), mapRef = useRef(null);
    const [error, setError] = useState('');
    const key = addressPairKey(origin, destination);
    useEffect(() => {
        let cancelled = false, resize;
        setError('');
        const a = addressPoint(origin), b = addressPoint(destination);
        if (!a && !b) return;
        import('leaflet').then(({ default: L }) => {
            if (cancelled || !container.current) return;
            const map = L.map(container.current, { scrollWheelZoom: false }).setView(a || b, 15);
            mapRef.current = map;
            const attribution = document.createElement('a'); attribution.href = 'https://www.openstreetmap.org/copyright'; attribution.textContent = settings.attribution || '© OpenStreetMap contributors';
            const tiles = L.tileLayer(settings.tileUrl || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: attribution.outerHTML }).addTo(map);
            tiles.on('tileerror', () => { if (!cancelled) setError('O mapa de fundo está indisponível. Os endereços e o trajeto salvo continuam preservados.'); });
            const points = [];
            [[a, origin, 'A', 'origem_endereco', '#1554be'], [b, destination, 'B', 'destino_endereco', '#00856f']].forEach(([point, address, label, field, color]) => {
                if (!point) return;
                const icon = L.divIcon({ className: '', html: `<span style="display:grid;place-items:center;width:32px;height:32px;border:3px solid white;border-radius:50%;background:${color};color:white;font-weight:700;box-shadow:0 2px 6px #17324d55">${label}</span>`, iconSize: [32, 32], iconAnchor: [16, 16] });
                const marker = L.marker(point, { icon, draggable: !!onPointChange, title: `${label}: ${addressText(address)}` }).addTo(map);
                const text = document.createElement('span'); text.textContent = `${label}: ${addressText(address)}`; marker.bindPopup(text);
                if (onPointChange) marker.on('dragend', () => { const p = marker.getLatLng(); onPointChange(field, { ...address, latitude: Number(p.lat.toFixed(6)), longitude: Number(p.lng.toFixed(6)) }); });
                points.push(point);
            });
            if (routeData?.geometry?.type === 'LineString') {
                const line = L.geoJSON(routeData.geometry, { style: { color: '#1554be', weight: 5, opacity: .9 } }).addTo(map);
                map.fitBounds(line.getBounds(), { padding: [35, 35], maxZoom: 16, animate: false });
            } else if (points.length === 2) map.fitBounds(points, { padding: [45, 45], maxZoom: 16, animate: false });
            resize = new ResizeObserver(() => map.invalidateSize()); resize.observe(container.current);
        }).catch(() => { if (!cancelled) setError('Não foi possível carregar o mapa. Atualize a página para tentar novamente.'); });
        return () => { cancelled = true; resize?.disconnect(); mapRef.current?.remove(); mapRef.current = null; };
    }, [key, routeData, settings.tileUrl, settings.attribution]);
    return <div className="space-y-3">
        <div ref={container} aria-label="Mapa da movimentação: origem A e destino B" className="relative z-0 h-[360px] sm:h-[420px] w-full rounded-lg border border-[#dce6f4] bg-[#edf4fb] overflow-hidden">
            {!addressPoint(origin) && !addressPoint(destination) && <div className="h-full grid place-items-center text-center p-6 text-[#5e7594]">Localize os endereços ou informe as coordenadas para visualizar os pontos no mapa.</div>}
        </div>
        {error && <p role="alert" className="text-sm text-amber-800">{error}</p>}
        {routeData && <div className="flex flex-wrap gap-x-8 gap-y-2 text-base"><strong>{(routeData.distance_m / 1000).toLocaleString('pt-BR', {maximumFractionDigits: 1})} km</strong><span>Tempo estimado: {Math.max(1, Math.round(routeData.duration_s / 60))} min</span></div>}
        <p className="text-sm text-[#5e7594]">Rota sugerida para circulação geral. Não considera trânsito em tempo real, peso, altura ou restrições específicas de caminhões.</p>
    </div>;
}

export function MovementRoutePlanner({ origin, destination, routeData, settings, onRoute, onPointChange }) {
    const [busy, setBusy] = useState(false), [error, setError] = useState('');
    const pending = useRef(null), currentKey = useRef('');
    const key = addressPairKey(origin, destination); currentKey.current = key;
    useEffect(() => { pending.current?.abort(); setBusy(false); setError(''); return () => pending.current?.abort(); }, [key]);
    const calculate = async () => {
        const controller = new AbortController(); pending.current?.abort(); pending.current = controller;
        const requestedKey = key; setBusy(true); setError('');
        try {
            const { data } = await window.axios.post(route('admin.frota.locacoes.mapas.rota'), { origem_endereco: origin, destino_endereco: destination }, { signal: controller.signal, feedback: false });
            if (!controller.signal.aborted && currentKey.current === requestedKey) onRoute(data.rota);
        } catch (e) {
            if (!controller.signal.aborted) setError(Object.values(e.response?.data?.errors || {}).flat()[0] || 'Não foi possível calcular o trajeto. Você pode salvar os endereços e tentar novamente depois.');
        } finally { if (!controller.signal.aborted) setBusy(false); }
    };
    return <section className="bg-white rounded-lg border border-[#dce6f4] p-5 space-y-4">
        <div className="flex flex-wrap justify-between items-center gap-3"><h2 className="text-xl font-semibold">Trajeto da movimentação</h2><button type="button" onClick={calculate} disabled={busy || !settings.routerAvailable || !addressPoint(origin) || !addressPoint(destination)} className="min-h-11 rounded-md px-4 py-2 bg-[#1554be] text-white font-semibold disabled:opacity-50">{busy ? 'Calculando…' : 'Calcular rota pelas ruas'}</button></div>
        <p className="text-sm text-[#5e7594]">A consulta envia as coordenadas ao serviço de rotas. O endereço e o complemento ficam registrados nesta movimentação.</p>
        {!settings.routerAvailable && <p role="status" className="text-sm text-amber-800">O serviço de rotas precisa ser configurado. O cadastro de endereços continua disponível.</p>}
        {error && <p role="alert" className="text-red-700">{error}</p>}
        <MovementRouteMap origin={origin} destination={destination} routeData={routeData} settings={settings} onPointChange={onPointChange} />
    </section>;
}
