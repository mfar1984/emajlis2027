import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import type { IconName } from './icons';
import { useMe, useText } from './lib';
import type { Shared } from './types';
import { Avatar, Icon, Logo, Sheet, showToast, Toast } from './ui';

export const urlOf = (module: string) => (module === 'overview' ? '/' : `/${module}`);

function useCurrentModule() {
    const path = usePage<Shared>().url.split('?')[0].split('/')[1];

    return path || 'overview';
}

function Sidebar({ onNavigate, onProfile }: { onNavigate: () => void; onProfile: () => void }) {
    const { t } = useText();
    const { nav, site } = usePage<Shared>().props;
    const me = useMe();
    const current = useCurrentModule();

    const item = (key: string, icon: IconName) => (
        <Link key={key} href={urlOf(key)} title={t(`modules.${key}.name`)} aria-current={current === key ? 'page' : undefined} onClick={onNavigate}>
            <Icon name={icon} />
            <span>{t(`modules.${key}.name`)}</span>
        </Link>
    );

    return (
        <aside className="side">
            <div className="brand">
                <Logo />
                <b>{site.name}</b>
                <button type="button" className="icon-button close" aria-label={t('common.close')} onClick={onNavigate}>
                    <Icon name="x" />
                </button>
            </div>
            <nav aria-label={t('shell.menu')}>
                {item('overview', 'home')}
                {nav.map((group) => (
                    <div key={group.group}>
                        <h2>{t(`groups.${group.group}`)}</h2>
                        {group.items.map((entry) => item(entry.key, entry.icon))}
                    </div>
                ))}
            </nav>
            <button type="button" className="me" onClick={onProfile}>
                <Avatar name={me.name} />
                <span>
                    <b>{me.name}</b>
                    <small>{me.role}</small>
                </span>
                <Icon name="dots" />
            </button>
        </aside>
    );
}

function MenuSearch({ onClose }: { onClose: () => void }) {
    const { t } = useText();
    const { nav } = usePage<Shared>().props;
    const [query, setQuery] = useState('');
    const menus: { key: string; icon: IconName }[] = [{ key: 'overview', icon: 'home' }, ...nav.flatMap((group) => group.items), { key: 'account', icon: 'lock' }];
    const found = menus.filter((menu) => t(`modules.${menu.key}.name`).toLowerCase().includes(query.trim().toLowerCase()));

    return (
        <Sheet title={t('shell.search')} onClose={onClose}>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    if (found[0]) router.visit(urlOf(found[0].key), { onFinish: onClose });
                }}
            >
                <input className="text" type="search" autoFocus value={query} placeholder={t('shell.search_hint')} aria-label={t('shell.search_hint')} onChange={(event) => setQuery(event.target.value)} />
            </form>
            <div className="menu after">
                {found.map((menu) => (
                    <Link key={menu.key} href={urlOf(menu.key)} onClick={onClose}>
                        <Icon name={menu.icon} />
                        {t(`modules.${menu.key}.name`)}
                    </Link>
                ))}
                {found.length === 0 && <p className="nil">{t('common.no_match')}</p>}
            </div>
        </Sheet>
    );
}

export function LanguageButtons() {
    const { t } = useText();
    const { locale, locales } = usePage<Shared>().props;

    return (
        <div className="languages" role="group" aria-label={t('common.language')}>
            {Object.entries(locales).map(([code, name]) => (
                <button key={code} type="button" lang={code} aria-pressed={code === locale} onClick={() => router.post('/language', { locale: code }, { preserveScroll: true, preserveState: true })}>
                    {name}
                </button>
            ))}
        </div>
    );
}

function Profile({ onClose }: { onClose: () => void }) {
    const { t } = useText();
    const { site } = usePage<Shared>().props;
    const me = useMe();

    return (
        <Sheet title={me.name} onClose={onClose}>
            <p>{me.role}</p>
            <div className="after">
                <LanguageButtons />
            </div>
            <div className="menu after">
                <Link href="/account" onClick={onClose}>
                    <Icon name="user" />
                    {t('shell.account')}
                </Link>
                <a href={site.url} target="_blank" rel="noopener">
                    <Icon name="globe" />
                    {t('shell.view_site')}
                </a>
                <button type="button" onClick={() => router.post('/logout')}>
                    <Icon name="out" />
                    {t('shell.sign_out')}
                </button>
            </div>
        </Sheet>
    );
}

const CHECK_EVERY = 60_000;

/**
 * Halaman yang ditinggalkan terbuka turut dikeluarkan, bukan hanya apabila butang seterusnya ditekan.
 * Menaip dan mengklik dilaporkan sebagai penggunaan, supaya borang panjang tidak terputus. Pelayan yang memutuskan.
 */
function useIdle(minutes: number) {
    useEffect(() => {
        if (!minutes) return;

        let used = false;
        let soon: number | undefined;
        const mark = () => {
            used = true;
        };
        const check = async () => {
            const report = used;
            used = false;

            const reply = await fetch(report ? '/active?used=1' : '/active', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).catch(() => null);

            if (reply?.status === 401) window.location.assign('/login');
            if (!reply?.ok) {
                used ||= report;

                return;
            }

            const { left } = (await reply.json()) as { left: number };
            window.clearTimeout(soon);
            if (left * 1000 < CHECK_EVERY) soon = window.setTimeout(check, left * 1000 + 500);
        };
        const wake = () => {
            if (document.visibilityState === 'visible') void check();
        };
        const timer = window.setInterval(check, CHECK_EVERY);
        const signs = ['pointerdown', 'keydown', 'wheel', 'touchmove'];

        signs.forEach((sign) => window.addEventListener(sign, mark, { passive: true }));
        document.addEventListener('visibilitychange', wake);

        return () => {
            window.clearInterval(timer);
            window.clearTimeout(soon);
            signs.forEach((sign) => window.removeEventListener(sign, mark));
            document.removeEventListener('visibilitychange', wake);
        };
    }, [minutes]);
}

export function Shell({ children }: { children: ReactNode }) {
    const { t } = useText();
    const { nav, site, locale, idle } = usePage<Shared>().props;
    const { url, props } = usePage();
    const me = useMe();
    const current = useCurrentModule();
    const group = nav.find((entry) => entry.items.some((item) => item.key === current))?.group;
    const [mini, setMini] = useState(() => localStorage.getItem('admin-mini') === '1');
    const [open, setOpen] = useState(false);
    const [sheet, setSheet] = useState<'search' | 'profile' | null>(null);
    const main = useRef<HTMLDivElement>(null);

    useIdle(idle);

    useEffect(() => {
        document.documentElement.lang = locale;
    }, [locale]);

    useEffect(() => {
        main.current?.scrollTo(0, 0);
    }, [url]);

    useEffect(() => {
        if (props.errors.session) showToast('errors.session');
    }, [props.errors]);

    const toggle = () => {
        if (window.matchMedia('(max-width: 860px)').matches) {
            setOpen(!open);
        } else {
            localStorage.setItem('admin-mini', mini ? '0' : '1');
            setMini(!mini);
        }
    };

    return (
        <div className={`shell ${mini ? 'mini' : ''} ${open ? 'open' : ''}`}>
            <a className="skip" href="#content">
                {t('shell.skip')}
            </a>
            <Sidebar
                onNavigate={() => setOpen(false)}
                onProfile={() => {
                    setOpen(false);
                    setSheet('profile');
                }}
            />
            <div className="scrim" onClick={() => setOpen(false)} />
            <div className="body">
                <header className="bar">
                    <button type="button" className="icon-button" aria-label={t('shell.toggle')} onClick={toggle}>
                        <Icon name="menu" />
                    </button>
                    <div className="path">
                        {group && t(`groups.${group}`) !== t(`modules.${current}.name`) && (
                            <>
                                <span>{t(`groups.${group}`)}</span>
                                <span>/</span>
                            </>
                        )}
                        <b>{t(`modules.${current}.name`)}</b>
                    </div>
                    <button type="button" className="find" aria-label={t('shell.search')} onClick={() => setSheet('search')}>
                        <Icon name="find" />
                        <span>{t('shell.search')}</span>
                    </button>
                    <a className="icon-button site" href={site.url} target="_blank" rel="noopener" aria-label={t('shell.view_site')} title={t('shell.view_site')}>
                        <Icon name="globe" />
                    </a>
                    <button type="button" className="avatar" aria-label={t('shell.account')} onClick={() => setSheet('profile')}>
                        {me.name.charAt(0).toUpperCase()}
                    </button>
                </header>
                <div className="scroll" ref={main}>
                    {children}
                </div>
            </div>
            {sheet === 'search' && <MenuSearch onClose={() => setSheet(null)} />}
            {sheet === 'profile' && <Profile onClose={() => setSheet(null)} />}
            <Toast />
        </div>
    );
}

export const inShell = (page: ReactNode) => <Shell>{page}</Shell>;

export function Page({ title, about, back, action, tabs, children }: {
    title: string;
    about?: string;
    back?: { href: string; label: string };
    action?: ReactNode;
    tabs?: ReactNode;
    children: ReactNode;
}) {
    return (
        <div className="panel">
            <Head title={title} />
            <div className="head">
                <div className="title">
                    <div>
                        {back && (
                            <Link className="crumb" href={back.href}>
                                <Icon name="back" />
                                {back.label}
                            </Link>
                        )}
                        <h1>{title}</h1>
                        {about && <p>{about}</p>}
                    </div>
                    {action}
                </div>
                {tabs}
            </div>
            <main className="content" id="content" tabIndex={-1}>
                {children}
            </main>
        </div>
    );
}

/** Halaman sebelum log masuk. */
export function Gate({ title, about, children }: { title: string; about?: string; children: ReactNode }) {
    const { t } = useText();
    const { site, locale } = usePage<Shared>().props;

    useEffect(() => {
        document.documentElement.lang = locale;
    }, [locale]);

    return (
        <div className="gate">
            <Head title={title} />
            <aside>
                <div className="brand">
                    <Logo />
                    <b>{site.name}</b>
                </div>
                <svg className="frame" viewBox="0 0 28 28" fill="none" stroke="currentColor" strokeWidth=".5" strokeLinecap="round" aria-hidden="true">
                    <path d="M3 9V6a3 3 0 0 1 3-3h3M19 3h3a3 3 0 0 1 3 3v3M25 19v3a3 3 0 0 1-3 3h-3M9 25H6a3 3 0 0 1-3-3v-3" />
                    <circle cx="14" cy="14" r="2.6" stroke="none" />
                </svg>
                <p>{t('common.panel')}</p>
            </aside>
            <main>
                <div>
                    <h1>{title}</h1>
                    <p>{about}</p>
                    {children}
                </div>
                <LanguageButtons />
            </main>
        </div>
    );
}
