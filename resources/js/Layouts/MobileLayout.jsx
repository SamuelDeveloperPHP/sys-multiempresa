// resources/js/Layouts/MobileLayout.jsx
// -----------------------------------------------------------------------------
// Layout mobile-first usado em /mobile/*. Diferente do AuthenticatedLayout
// (desktop com sidebar fixa), este é otimizado para telas pequenas:
//   - Header compacto com voltar + título + indicador online + botão sync
//   - Bottom nav opcional para módulos principais
//   - Sem sidebar — navegação via cards/links nas pages
//
// Visual "Pátio" (alto contraste para usar no sol e de luva): cabeçalho preto,
// fundo claro, amarelo só no que é ação principal. Cores e fontes em
// tailwind.config.js (patio-*, font-patio, font-patio-cond).
// -----------------------------------------------------------------------------

import { Link, usePage, router } from '@inertiajs/react';
import { useContext, useState, useEffect } from 'react';
// Fonte do visual "Pátio", só no app de campo. Subconjunto latino (cobre o
// português) e só os pesos usados, para o cache offline continuar pequeno.
import '@fontsource/barlow/latin-400.css';
import '@fontsource/barlow/latin-500.css';
import '@fontsource/barlow/latin-600.css';
import '@fontsource/barlow/latin-700.css';
import '@fontsource/barlow-condensed/latin-700.css';
import { GrantedModules } from '@/offline/MobileContext';
import ActiveContextSelector from '@/Components/ActiveContextSelector';
import { allows } from '@/offline/modulePermissions';
import OnlineIndicator from '@/Components/Mobile/OnlineIndicator';
import NetworkStatusBar from '@/Components/Mobile/NetworkStatusBar';
import SyncButton from '@/Components/Mobile/SyncButton';
import InstallPrompt from '@/Components/Mobile/InstallPrompt';
import OpenCyclesBanner from '@/Components/Mobile/OpenCyclesBanner';
import useSyncStatus from '@/offline/hooks/useSyncStatus';
import { reconcileSwResults } from '@/offline/syncQueue';
import { warmupMobileCache } from '@/offline/warmupCache';
import { setAuthMarker } from '@/offline/authMarker';
import { ensurePersistentStorage } from '@/offline/offlineAuth';
import { logoutSafely } from '@/offline/logout';
import AvisoRomaneioPronto from '@/Components/Mobile/AvisoRomaneioPronto';

export default function MobileLayout({ header, backUrl, children, hideBottomNav = false, hideCyclesBanner = false, hideRomaneioAviso = false, hideBack = false }) {
    const grants = useContext(GrantedModules);
    const { auth } = usePage().props;
    const { user } = auth || {};
    const [menuOpen, setMenuOpen] = useState(false);
    useEffect(() => {
        setAuthMarker(user);
        ensurePersistentStorage().catch(() => {});
        warmupMobileCache().catch(() => {});
        reconcileSwResults().catch(() => {});
    }, [user?.id]);

    const handleBack = () => {
        if (backUrl) {
            router.visit(backUrl);
        } else if (window.history.length > 1) {
            window.history.back();
        } else {
            router.visit('/mobile/veiculos');
        }
    };

    return (
        <div className="min-h-screen bg-patio-bg text-patio-ink font-patio flex flex-col">
            {/* ============= HEADER ============= */}
            <header className="sticky top-0 z-40 bg-patio-ink text-white">
                <div className="flex items-center gap-1.5 px-2 h-16">
                    {hideBack ? <span className="w-1.5" aria-hidden="true" /> : (
                        <button
                            onClick={handleBack}
                            className="w-11 h-11 flex items-center justify-center rounded-md hover:bg-white/10"
                            title="Voltar"
                            aria-label="Voltar"
                        >
                            <i className="fa-solid fa-arrow-left text-lg" />
                        </button>
                    )}

                    <div className="flex-1 min-w-0">
                        <h1 className="font-patio-cond text-[24px] font-bold uppercase tracking-wide leading-none truncate">
                            {typeof header === 'string' ? header : header || 'Painel'}
                        </h1>
                    </div>

                    <OnlineIndicator compact />
                    <SyncButton compact />

                    <button
                        onClick={() => setMenuOpen(true)}
                        className="w-11 h-11 flex items-center justify-center rounded-md hover:bg-white/10"
                        title="Menu"
                        aria-label="Menu"
                    >
                        <i className="fa-solid fa-bars text-lg" />
                    </button>
                </div>
                {/* O cabeçalho é texto branco; o seletor é campo branco com texto escuro. */}
                <div className="px-3 pb-2.5 text-patio-ink"><ActiveContextSelector className="w-full" /></div>
            </header>

            {/* ============= BANNER DE STATUS DE REDE ============= */}
            {/* Aparece automaticamente quando o app detecta offline ou quando o
                usuário forçou modo offline manualmente. Substitui o antigo
                requisito de "ativar modo avião" para usar offline. */}
            <NetworkStatusBar />

            {/* ============= BANNER DE CICLOS ABERTOS ============= */}
            {allows(grants, 'frota.diario', 'list') && !hideCyclesBanner && <OpenCyclesBanner />}

            {/* ============= ROMANEIO PRONTO ============= */}
            {/* Busca romaneios novos sozinho e avisa o motorista (faixa + celular). */}
            {allows(grants, 'frota.romaneios-recebimentos', 'list') && !hideRomaneioAviso && <AvisoRomaneioPronto />}

            {/* ============= MAIN ============= */}
            <main className="flex-1 overflow-y-auto pb-28">
                {children}
            </main>

            {/* ============= BOTTOM NAV ============= */}
            {!hideBottomNav && <BottomNav onMenuClick={() => setMenuOpen(true)} />}

            {/* ============= DRAWER LATERAL ============= */}
            {menuOpen && (
                <>
                    <div
                        className="fixed inset-0 bg-black/40 z-50"
                        onClick={() => setMenuOpen(false)}
                    />
                    <div className="fixed top-0 right-0 bottom-0 w-72 bg-white z-50 shadow-2xl flex flex-col">
                        <div className="p-4 border-b border-gray-200 flex items-center gap-3">
                            <Link
                                href="/mobile/perfil"
                                onClick={() => setMenuOpen(false)}
                                className="flex items-center gap-3 flex-1 min-w-0 group"
                                title="Ver meu perfil"
                            >
                                <img
                                    src={
                                        user?.profile_photo_url ||
                                        `https://ui-avatars.com/api/?name=${encodeURIComponent(user?.name || 'U')}&background=557bbb&color=fff&bold=true`
                                    }
                                    alt={user?.name || 'Usuário'}
                                    className="w-12 h-12 rounded-full object-cover ring-2 ring-transparent group-hover:ring-[#557bbb]/30 transition-all"
                                />
                                <div className="flex-1 min-w-0">
                                    <p className="font-semibold text-sm text-gray-800 truncate group-hover:text-[#557bbb]">
                                        {user?.name || 'Usuário'}
                                    </p>
                                    <p className="text-[11px] text-gray-500 truncate">{user?.email}</p>
                                </div>
                            </Link>
                            <button
                                onClick={() => setMenuOpen(false)}
                                className="w-8 h-8 flex items-center justify-center rounded-md text-gray-500 hover:bg-gray-100"
                            >
                                <i className="fa-solid fa-xmark" />
                            </button>
                        </div>

                        <div className="p-3">
                            <SyncButton />
                        </div>

                        <nav className="flex-1 overflow-y-auto px-2 py-2">
                            <DrawerLink href="/mobile/dashboard" icon="fa-house" label="Início" />
                            <DrawerLink href="/mobile/veiculos" icon="fa-truck-front" label="Veículos" />
                            <DrawerLink href="/mobile/abastecimentos" icon="fa-gas-pump" label="Abastecimentos" />
                            <DrawerLink href="/mobile/diario-bordo" icon="fa-book" label="Diário de Bordo" />
                            <DrawerLink href="/mobile/checklists" icon="fa-clipboard-check" label="Checklists" />
                            <DrawerLink href="/mobile/locacoes" icon="fa-handshake" label="Locações" />
                            {allows(grants, 'frota.romaneios-recebimentos', 'list') && <DrawerLink href="/mobile/romaneios" icon="fa-truck-ramp-box" label="Romaneios" />}
                            <div className="border-t border-gray-200 my-2" />
                            <DrawerLink href="/mobile/perfil" icon="fa-user-gear" label="Meu Perfil" />
                            <DrawerLink href="/dashboard" icon="fa-desktop" label="Versão Desktop" />
                            {/* Logout safe-offline: não tenta POST quando sem
                                internet (evita loop de ERR_INTERNET_DISCONNECTED) */}
                            <DrawerButton
                                icon="fa-right-from-bracket"
                                label="Sair"
                                className="text-red-600"
                                onClick={() => logoutSafely()}
                            />
                        </nav>

                        <div className="p-3 border-t border-gray-200 text-[10px] text-gray-400 text-center">
                            &copy; {new Date().getFullYear()}
                        </div>
                    </div>
                </>
            )}

            <InstallPrompt />
        </div>
    );
}

function BottomNavLink({ href, icon, label }) {
    const current = typeof window !== 'undefined' && window.location.pathname.startsWith(href);
    return (
        <Link
            href={href}
            aria-current={current ? 'page' : undefined}
            className={`relative flex flex-col items-center justify-center gap-1 h-full text-[12px] ${
                current ? 'text-patio-ink font-bold' : 'text-patio-cinza font-semibold'
            }`}
        >
            {current && <span className="absolute top-0 inset-x-4 h-1 bg-patio-ink" />}
            <i className={`fa-solid ${icon} text-[20px]`} />
            <span>{label}</span>
        </Link>
    );
}

function BottomNavAction({ onClick, icon, label, color = 'text-patio-cinza', badge }) {
    return (
        <button onClick={onClick} className={`relative flex flex-col items-center justify-center gap-1 h-full text-[12px] font-semibold ${color}`}>
            <i className={`fa-solid ${icon} text-[20px]`} />
            <span>{label}</span>
            {badge > 0 && (
                <span className="absolute top-2 right-1/4 min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold flex items-center justify-center">
                    {badge > 99 ? '99+' : badge}
                </span>
            )}
        </button>
    );
}

function BottomNav({ onMenuClick }) {
    const { pendingCount } = useSyncStatus();
    return (
        <nav
            aria-label="Navegação principal"
            className="fixed bottom-0 left-0 right-0 bg-white border-t-2 border-patio-ink z-30 pb-[env(safe-area-inset-bottom)]"
        >
            <div className="grid grid-cols-5 items-center max-w-md mx-auto h-[68px]">
                <BottomNavLink href="/mobile/dashboard" icon="fa-house"       label="Início" />
                <BottomNavLink href="/mobile/veiculos"  icon="fa-truck-front" label="Veículos" />
                {/* Ação principal: abre a câmera na lista de veículos para ler a placa */}
                <Link
                    href="/mobile/veiculos?scan=1"
                    aria-label="Escanear placa"
                    className="justify-self-center -mt-8 w-[66px] h-[66px] rounded-xl bg-patio-amarelo border-2 border-patio-ink text-patio-ink flex flex-col items-center justify-center gap-0.5 active:scale-95 transition-transform"
                >
                    <i className="fa-solid fa-camera text-[24px]" />
                    <span className="text-[11px] font-bold uppercase">Placa</span>
                </Link>
                <BottomNavLink href="/mobile/diario-bordo" icon="fa-book" label="Diário" />
                <BottomNavAction
                    onClick={onMenuClick}
                    icon="fa-bars"
                    label="Menu"
                    color={pendingCount > 0 ? 'text-amber-700' : 'text-patio-cinza'}
                    badge={pendingCount}
                />
            </div>
        </nav>
    );
}

function DrawerLink({ href, icon, label, method, className = '', onClick }) {
    return (
        <Link
            href={href}
            method={method}
            as={method ? 'button' : 'a'}
            onClick={onClick}
            className={`flex items-center gap-3 px-3 py-3 rounded-md hover:bg-patio-bg text-[15px] font-semibold text-patio-ink w-full text-left ${className}`}
        >
            <i className={`fa-solid ${icon} w-5 text-center text-patio-cinza`} />
            <span>{label}</span>
        </Link>
    );
}

// Para ações que não navegam (ex: logout safe-offline) — não usa Inertia Link.
function DrawerButton({ icon, label, className = '', onClick }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={`flex items-center gap-3 px-3 py-3 rounded-md hover:bg-patio-bg text-[15px] font-semibold text-patio-ink w-full text-left ${className}`}
        >
            <i className={`fa-solid ${icon} w-5 text-center text-patio-cinza`} />
            <span>{label}</span>
        </button>
    );
}
