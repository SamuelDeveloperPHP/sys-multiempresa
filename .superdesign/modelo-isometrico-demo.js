const slides = [
    {
        id: 'corrective',
        title: 'Manutenção corretiva',
        duration: 3000,
        documentTitle: 'Ordem de serviço',
        record: 'OS-2026-014 · Sistema de freios',
        status: 'Em execução',
        fields: [['Veículo', 'Mercedes · FR-04'], ['Tipo de atendimento', 'Manutenção corretiva'], ['Responsável', 'Equipe da oficina'], ['Próxima ação', 'Concluir o reparo']],
        insight: 'Consulte a situação de cada atendimento e o histórico do veículo para acompanhar o reparo até a conclusão.',
    },
    {
        id: 'preventive',
        title: 'Manutenção preventiva',
        duration: 5000,
        documentTitle: 'Plano de manutenção',
        record: 'MP-2026-028 · Revisão periódica',
        status: 'Pendente',
        fields: [['Veículo', 'Ducato · FR-02'], ['Referência da revisão', '128.000 km'], ['Odômetro atual', '128.450 km'], ['Próxima ação', 'Organizar a revisão']],
        insight: 'A Ducato está 450 km acima da referência deste exemplo. Organize a revisão e acompanhe as próximas preventivas.',
    },
    {
        id: 'checklist',
        title: 'Checklist do veículo',
        duration: 5000,
        documentTitle: 'Inspeção do veículo',
        record: 'CK-2026-031 · Vistoria de entrada',
        status: 'Em análise',
        fields: [['Veículo', 'Renault Master · FR-01'], ['Itens verificados', '03 verificações'], ['Resultado', '02 conformes · 01 atenção'], ['Próxima ação', 'Conferir níveis de fluidos']],
        insight: 'O checklist deste exemplo apontou um item que exige atenção. Consulte o registro antes de concluir a verificação do veículo.',
    },
];

const carousel = document.querySelector('#demonstracao');
const stage = carousel.querySelector('[data-carousel-stage]');
const orbit = carousel.querySelector('[data-card-orbit]');
const template = carousel.querySelector('[data-card-template]');
const toggle = carousel.querySelector('[data-carousel-toggle]');
const dots = [...carousel.querySelectorAll('[data-carousel-index]')];
const motionPreference = matchMedia('(prefers-reduced-motion: reduce)');
let activeIndex = 0;
let manuallyPaused = motionPreference.matches;
let visible = true;
let remaining = slides[0].duration;
let deadline = 0;
let timer;
let progressAnimation;
let swipeStart;

const cards = slides.map((slide, index) => {
    const card = template.content.firstElementChild.cloneNode(true);
    card.dataset.card = slide.id;
    card.querySelector('[data-slide-title]').textContent = slide.title;
    card.querySelector('[data-document-title]').textContent = slide.documentTitle;
    card.querySelector('[data-record-id]').textContent = slide.record;
    const status = card.querySelector('[data-record-status]');
    status.textContent = slide.status;
    status.dataset.kind = slide.id;
    card.querySelector('[data-record-fields]').innerHTML = slide.fields.map(([label, value]) => `
        <div class="record-field"><dt>${label}</dt><dd>${value}</dd></div>
    `).join('');
    card.querySelector('[data-insight]').textContent = slide.insight;
    card.querySelector('[data-record-panel]').setAttribute('aria-label', (index + 1) + ' de ' + slides.length + ' — ' + slide.title);
    card.addEventListener('click', () => {
        if (index !== activeIndex) showSlide(index);
    });
    orbit.append(card);
    return card;
});
let panel = cards[0].querySelector('[data-record-panel]');

function positionCards() {
    const width = stage.clientWidth;
    const step = Math.min(300, width * 0.6);
    stage.style.height = Math.max(...cards.map(card => card.offsetHeight)) + 48 + 'px';
    cards.forEach((card, index) => {
        let offset = (index - activeIndex + slides.length) % slides.length;
        if (offset > slides.length / 2) offset -= slides.length;
        const distance = Math.abs(offset);
        const active = distance === 0;
        card.style.transform = `translate(-50%, -50%) translateX(${offset * step}px) translateZ(${-distance * 170}px) rotateY(${-offset * 38}deg) scale(${active ? 1 : 0.88})`;
        card.style.opacity = active ? '1' : '0.82';
        card.style.filter = active ? 'none' : 'brightness(.93)';
        card.style.zIndex = String(10 - distance);
        card.style.cursor = active ? 'default' : 'pointer';
        card.setAttribute('aria-hidden', String(!active));
        const content = card.querySelector('[data-record-panel]');
        content.tabIndex = active ? 0 : -1;
        content.setAttribute('aria-live', 'off');
        content.removeAttribute('id');
    });
    panel = cards[activeIndex].querySelector('[data-record-panel]');
    panel.id = 'demo-panel';
}

const resize = new ResizeObserver(positionCards);
resize.observe(stage);
cards.forEach(card => resize.observe(card));

function stopTimer() {
    if (timer !== undefined) {
        remaining = Math.max(0, deadline - performance.now());
        clearTimeout(timer);
        timer = undefined;
    }
    progressAnimation?.pause();
}

function synchronizePlayback() {
    stopTimer();
    const interacting = carousel.contains(document.activeElement) && document.activeElement !== toggle;
    const paused = manuallyPaused || interacting || document.hidden || !visible;
    toggle.textContent = manuallyPaused ? 'Reproduzir' : 'Pausar';
    toggle.setAttribute('aria-label', manuallyPaused ? 'Reproduzir carrossel' : 'Pausar carrossel');
    panel.setAttribute('aria-live', paused ? 'polite' : 'off');
    carousel.querySelector('[data-carousel-status]').textContent = paused ? 'Reprodução pausada' : 'Reprodução automática';
    if (paused) return;
    deadline = performance.now() + remaining;
    progressAnimation?.play();
    timer = setTimeout(() => {
        timer = undefined;
        showSlide((activeIndex + 1) % slides.length);
    }, remaining);
}

function showSlide(index) {
    stopTimer();
    activeIndex = (index + slides.length) % slides.length;
    const slide = slides[activeIndex];
    remaining = slide.duration;
    carousel.dataset.slide = slide.id;
    positionCards();
    dots.forEach((dot, dotIndex) => dot.setAttribute('aria-current', String(dotIndex === activeIndex)));
    progressAnimation?.cancel();
    progressAnimation = cards[activeIndex].querySelector('[data-carousel-progress]').animate(
        [{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }],
        { duration: slide.duration, fill: 'forwards' },
    );
    progressAnimation.pause();
    synchronizePlayback();
}

carousel.querySelector('[data-carousel-previous]').addEventListener('click', () => showSlide(activeIndex - 1));
carousel.querySelector('[data-carousel-next]').addEventListener('click', () => showSlide(activeIndex + 1));
dots.forEach(dot => dot.addEventListener('click', () => showSlide(Number(dot.dataset.carouselIndex))));
toggle.addEventListener('click', () => {
    manuallyPaused = !manuallyPaused;
    synchronizePlayback();
});
carousel.addEventListener('focusin', synchronizePlayback);
carousel.addEventListener('focusout', () => queueMicrotask(synchronizePlayback));
carousel.addEventListener('keydown', event => {
    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
    event.preventDefault();
    const focusWasInPanel = panel.contains(document.activeElement);
    showSlide(activeIndex + (event.key === 'ArrowRight' ? 1 : -1));
    if (focusWasInPanel) panel.focus({ preventScroll: true });
});
stage.addEventListener('pointerdown', event => {
    if (!event.isPrimary || event.button !== 0) return;
    swipeStart = {
        x: event.clientX,
        y: event.clientY,
        index: activeIndex,
        cardIndex: cards.indexOf(event.target.closest('[data-card]')),
    };
    stage.setPointerCapture(event.pointerId);
});
stage.addEventListener('pointerup', event => {
    if (!swipeStart) return;
    const start = swipeStart;
    swipeStart = undefined;
    const deltaX = event.clientX - start.x;
    const deltaY = event.clientY - start.y;
    if (Math.abs(deltaX) > 40 && Math.abs(deltaX) > Math.abs(deltaY)) {
        showSlide(start.index + (deltaX < 0 ? 1 : -1));
    } else if (Math.abs(deltaX) < 8 && Math.abs(deltaY) < 8 && start.cardIndex >= 0 && start.cardIndex !== activeIndex) {
        showSlide(start.cardIndex);
    }
});
stage.addEventListener('pointercancel', () => { swipeStart = undefined; });
document.addEventListener('visibilitychange', synchronizePlayback);
motionPreference.addEventListener('change', event => {
    manuallyPaused = event.matches;
    synchronizePlayback();
});
if ('IntersectionObserver' in window) {
    new IntersectionObserver(entries => {
        visible = entries[0].isIntersecting;
        synchronizePlayback();
    }).observe(carousel);
}
document.querySelectorAll('[data-open-demo]').forEach(button => {
    button.addEventListener('click', event => {
        event.preventDefault();
        showSlide(slides.findIndex(slide => slide.id === button.dataset.openDemo));
        manuallyPaused = true;
        panel.focus({ preventScroll: true });
        synchronizePlayback();
        carousel.scrollIntoView({ behavior: motionPreference.matches ? 'instant' : 'smooth', block: 'start' });
    });
});
showSlide(0);

const frame = document.querySelector('[data-godot-frame]');
const startButton = document.querySelector('[data-start-godot]');
const poster = document.querySelector('.godot-yard > img');
const assetBase = location.protocol === 'file:' ? 'http://127.0.0.1:8016' : location.origin;
poster.src = assetBase + '/imagens/patio-godot.png';
startButton.addEventListener('click', () => {
    frame.src = assetBase + '/godot/patio/index.html';
    frame.hidden = false;
    startButton.hidden = true;
});
