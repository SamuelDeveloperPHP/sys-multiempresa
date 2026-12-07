async function loadYard(root, focusPlayback = false) {
    const launch = root.querySelector('[data-yard-launch]');
    const message = root.querySelector('[data-yard-message]');
    if (launch.disabled) return;

    launch.disabled = true;
    message.textContent = 'Carregando o pátio 3D…';
    try {
        const { createSimulation } = await import('./fleet-yard.js');
        createSimulation(root);
        if (focusPlayback) root.querySelector('[data-yard-playback]').focus();
        message.textContent = '';
    } catch (error) {
        console.warn('A simulação 3D do pátio está indisponível.', error);
        message.textContent = 'O 3D não abriu neste navegador. A imagem do pátio continua disponível.';
        launch.disabled = false;
    }
}

for (const root of document.querySelectorAll('[data-fleet-yard]')) {
    const launch = root.querySelector('[data-yard-launch]');
    launch.hidden = false;
    launch.addEventListener('click', () => loadYard(root, true));

    if (matchMedia('(prefers-reduced-motion: reduce)').matches) continue;
    if (!('IntersectionObserver' in window)) {
        loadYard(root);
        continue;
    }
    const observer = new IntersectionObserver(entries => {
        if (!entries.some(entry => entry.isIntersecting)) return;
        observer.disconnect();
        loadYard(root);
    });
    observer.observe(root);
}
