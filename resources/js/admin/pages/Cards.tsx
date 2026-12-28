import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { Card, Chip, Field, Icon, Sheet, Tabs } from '../ui';

const TABS = ['published', 'drafts', 'themes', 'occasions'] as const;

type Tab = (typeof TABS)[number];
type Tile = { slug: string; code: string; name: string; price: number; theme: string; thumb: string | null; animated: boolean; colours: { wall: string; paper: string; ink: string; line: string } };
type Theme = { key: string; name: string; names: Record<string, string>; cards: number; min: number | null; max: number | null; removable: boolean };
type Occasion = { key: string; name: string; group: string; image: string; cards: number; url: string };
type Props = { tab: Tab; counts: Partial<Record<Tab, number>>; cards: Tile[]; themes: Theme[]; occasions: Occasion[]; locales: Record<string, string> };

function ThemeSheet({ theme, locales, onClose }: { theme: Theme | null; locales: Record<string, string>; onClose: () => void }) {
    const { t } = useText();
    const me = useMe();
    const [deleting, setDeleting] = useState(false);
    const { data, setData, post, put, processing, errors } = useForm({ names: theme?.names ?? Object.fromEntries(Object.keys(locales).map((code) => [code, ''])) });

    if (deleting && theme) {
        return (
            <Sheet title={t('common.delete')} onClose={onClose}>
                <p>{t('cards.theme_delete_confirm', { name: theme.name })}</p>
                <div className="row after">
                    <button type="button" className="button danger primary" onClick={() => router.delete(`/cards/themes/${theme.key}`, { onSuccess: onClose })}>{t('common.delete')}</button>
                    <button type="button" className="button" onClick={() => setDeleting(false)}>{t('common.cancel')}</button>
                </div>
            </Sheet>
        );
    }

    return (
        <Sheet title={t(theme ? 'cards.theme_edit' : 'cards.theme_add')} onClose={onClose}>
            <form
                className="fields"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (theme) put(`/cards/themes/${theme.key}`, { onSuccess: onClose });
                    else post('/cards/themes', { onSuccess: onClose });
                }}
            >
                {Object.entries(locales).map(([code, name]) => (
                    <Field key={code} label={name} lang={code} required maxLength={40} value={data.names[code] ?? ''} error={(errors as Record<string, string>)[`names.${code}`]} onChange={(event) => setData('names', { ...data.names, [code]: event.target.value })} />
                ))}
                <div className="row">
                    <button className="button primary" disabled={processing}>{t('common.save')}</button>
                    {theme?.removable && me.may('cards.delete') && (
                        <button type="button" className="button danger" onClick={() => setDeleting(true)}>
                            <Icon name="trash" />
                            {t('common.delete')}
                        </button>
                    )}
                </div>
            </form>
        </Sheet>
    );
}

export default function Cards({ tab, counts, cards, themes, occasions, locales }: Props) {
    const { t } = useText();
    const me = useMe();
    const [query, setQuery] = useState('');
    const [theme, setTheme] = useState<Theme | 'new' | null>(null);
    const words = query.trim().toLowerCase();
    const shown = cards.filter((card) => `${card.name} ${card.code} ${card.theme}`.toLowerCase().includes(words));
    const gallery = tab === 'published' || tab === 'drafts';

    return (
        <Page
            title={t('modules.cards.name')}
            about={t('modules.cards.about')}
            action={
                me.may('cards.add') &&
                (tab === 'themes' ? (
                    <button type="button" className="button primary" onClick={() => setTheme('new')}>
                        <Icon name="plus" />
                        {t('cards.theme_add')}
                    </button>
                ) : (
                    <Link className="button primary" href="/cards/create">
                        <Icon name="plus" />
                        {t('cards.add')}
                    </Link>
                ))
            }
            tabs={<Tabs current={tab} items={TABS.map((key) => ({ key, label: t(`cards.tabs.${key}`), href: `/cards?tab=${key}`, count: counts[key] }))} />}
        >
            {gallery && (
                <Card className="fill">
                    <div className="tools">
                        <input className="text" type="search" value={query} placeholder={t('cards.search')} aria-label={t('cards.search')} onChange={(event) => setQuery(event.target.value)} />
                    </div>
                    {shown.length > 0 ? (
                        <div className="gallery">
                            {shown.map((card) => (
                                <Link key={card.slug} href={`/cards/${card.slug}`}>
                                    <span className="cover" style={{ backgroundColor: card.colours.wall }}>
                                        {card.thumb ? <img src={card.thumb} alt="" loading="lazy" /> : <span className="paper" style={{ background: card.colours.paper, color: card.colours.ink, borderColor: card.colours.line }}>{card.name}</span>}
                                        {card.animated && <i className="tag" style={{ fontStyle: 'normal' }}>{t('cards.animated')}</i>}
                                    </span>
                                    <span className="words">
                                        <b>{card.name}</b>
                                        <b>RM{card.price}</b>
                                        <small>{card.code}, {card.theme}</small>
                                    </span>
                                </Link>
                            ))}
                        </div>
                    ) : (
                        <p className="nil">{words ? t('common.no_match') : t('cards.empty_drafts')}</p>
                    )}
                </Card>
            )}

            {tab === 'themes' && (
                <Card className="fill">
                    <div className="list" style={{ '--columns': '1.4fr 1fr 1fr 20px' } as React.CSSProperties}>
                        <div className="list-head">
                            <span>{t('cards.theme')}</span>
                            <span>{t('cards.theme_column')}</span>
                            <span>{t('cards.price_range')}</span>
                        </div>
                        {themes.map((entry) => (
                            <button key={entry.key} type="button" className="list-row" disabled={!me.may('cards.edit')} onClick={() => setTheme(entry)}>
                                <span className="main">
                                    <Chip icon="tag" />
                                    <span>{entry.name}</span>
                                </span>
                                <span className="quiet">{t('cards.count', { n: entry.cards })}</span>
                                <span className="quiet">{entry.min === null ? '' : entry.min === entry.max ? `RM${entry.min}` : `RM${entry.min} – RM${entry.max}`}</span>
                                {me.may('cards.edit') && <span className="go"><Icon name="go" /></span>}
                            </button>
                        ))}
                    </div>
                </Card>
            )}

            {tab === 'occasions' && (
                <Card className="fill" footer={<span>{t('cards.occasions_about')}</span>}>
                    <div className="list" style={{ '--columns': '1.4fr 1fr 1fr 20px' } as React.CSSProperties}>
                        <div className="list-head">
                            <span>{t('cards.occasion')}</span>
                            <span>{t('cards.mood')}</span>
                            <span>{t('cards.theme_column')}</span>
                        </div>
                        {occasions.map((entry) => (
                            <a key={entry.key} className="list-row" href={entry.url} target="_blank" rel="noopener">
                                <span className="main">
                                    <img className="thumb" src={entry.image} alt="" />
                                    <span>{entry.name}</span>
                                </span>
                                <span className="quiet">{entry.group}</span>
                                <span className="quiet">{t('cards.count', { n: entry.cards })}</span>
                                <span className="go"><Icon name="globe" /></span>
                            </a>
                        ))}
                    </div>
                </Card>
            )}

            {theme && <ThemeSheet key={theme === 'new' ? 'new' : theme.key} theme={theme === 'new' ? null : theme} locales={locales} onClose={() => setTheme(null)} />}
        </Page>
    );
}

Cards.layout = inShell;
