// resources/js/offline/geolocalizacao.js
// -----------------------------------------------------------------------------
// Posição do aparelho para registros de campo. O GPS funciona sem internet.
// Nunca lança: devolve { latitude, longitude, precisao_m } ou { erro } com o
// motivo em português (vai para o servidor em geo_erro).
// -----------------------------------------------------------------------------

const MENSAGENS = {
    1: 'Permissão de localização negada no aparelho.',
    2: 'Localização indisponível (sem sinal de GPS).',
    3: 'O GPS demorou demais para responder.',
};

const arred = (n, casas) => Math.round(n * 10 ** casas) / 10 ** casas;

export function obterPosicao({ timeout = 20000, maximumAge = 60000 } = {}) {
    return new Promise((resolve) => {
        if (typeof navigator === 'undefined' || !('geolocation' in navigator)) {
            resolve({ erro: 'Este aparelho ou navegador não informa a localização.' });
            return;
        }
        if (typeof window !== 'undefined' && window.isSecureContext === false) {
            resolve({ erro: 'A localização só funciona com o sistema aberto em HTTPS.' });
            return;
        }
        navigator.geolocation.getCurrentPosition(
            (p) => resolve({
                latitude: arred(p.coords.latitude, 7),
                longitude: arred(p.coords.longitude, 7),
                precisao_m: arred(p.coords.accuracy ?? 0, 2),
            }),
            (e) => resolve({ erro: (MENSAGENS[e?.code] || e?.message || 'Não foi possível obter a localização.').slice(0, 191) }),
            { enableHighAccuracy: true, timeout, maximumAge },
        );
    });
}

export default obterPosicao;
