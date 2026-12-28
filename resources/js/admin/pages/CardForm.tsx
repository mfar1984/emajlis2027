import { Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { CSSProperties } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { Card, Field, Icon, Select, Sheet, Switch, TextArea } from '../ui';

type Values = {
    code: string;
    names: Record<string, string>;
    stories: Record<string, string>;
    price: number | '';
    theme: string;
    events: string[];
    font: string;
    opening: string;
    top: number | '';
    bottom: number | '';
    colours: Record<string, string>;
    active: boolean;
};

type Props = {
    card: { slug: string; name: string; animated: boolean; removable: boolean; preview: string } | null;
    from: string | null;
    values: Values;
    cover: string | null;
    fallback: string;
    sample: { name: string; kind: string };
    starts: { slug: string; name: string }[];
    themes: Record<string, string>;
    events: Record<string, string>;
    fonts: string[];
    openings: string[];
    locales: Record<string, string>;
};

/** Gambaran ringkas muka depan. Kad sebenar dibuka melalui pautan pratonton. */
function Sample({ values, cover, fallback, sample }: { values: Values; cover: string | null; fallback: string; sample: Props['sample'] }) {
    const { colours } = values;
    const style = {
        backgroundColor: cover ? colours.dinding : colours.kertas,
        backgroundImage: cover ? `url("${cover}")` : undefined,
        '--top': `${values.top || 0}%`,
        '--bottom': `${values.bottom || 0}%`,
    } as CSSProperties;

    return (
        <div className={`cover sample ${cover ? '' : 'framed'}`} style={style}>
            {!cover && <span className="photo" style={{ backgroundImage: `url("${fallback}")` }} />}
            <span className="face" style={{ color: cover ? colours.muka : colours.tulisan }}>
                <small>{sample.kind}</small>
                {cover ? sample.name.replace(' & ', '\n&\n') : sample.name}
            </span>
        </div>
    );
}

export default function CardForm({ card, from, values, cover, fallback, sample, starts, themes, events, fonts, openings, locales }: Props) {
    const { t } = useText();
    const me = useMe();
    const [deleting, setDeleting] = useState(false);
    const [picked, setPicked] = useState<string | null>(null);
    const { data, setData, post, processing, errors: typed } = useForm<Values & { cover: File | null; from: string }>({ ...values, cover: null, from: from ?? '' });
    const errors = typed as Record<string, string>;
    const locked = !me.may(card ? 'cards.edit' : 'cards.add');
    const number = (value: string): number | '' => (value === '' ? '' : Number(value));

    useEffect(() => () => {
        if (picked) URL.revokeObjectURL(picked);
    }, [picked]);

    const choose = (file: File | null) => {
        setData('cover', file);
        setPicked(file ? URL.createObjectURL(file) : null);
    };

    return (
        <Page title={card ? card.name : t('cards.add')} about={card ? undefined : t('cards.add_about')} back={{ href: '/cards', label: t('modules.cards.name') }}
            action={card && (
                <a className="button" href={card.preview} target="_blank" rel="noopener">
                    <Icon name="eye" />
                    {t('cards.open')}
                </a>
            )}
        >
            <form
                style={{ display: 'contents' }}
                onSubmit={(event) => {
                    event.preventDefault();
                    post(card ? `/cards/${card.slug}` : '/cards', { preserveScroll: true, preserveState: 'errors' });
                }}
            >
                <div className="duo">
                    <fieldset className="stack plain" disabled={locked}>
                        <Card title={t('cards.details')} icon="pen">
                            <div className="box fields">
                                {!card && (
                                    <div>
                                        {/* Reka bentuk lain membawa warna lain, jadi borang dimuat semula. Teks yang sudah ditaip dikekalkan. */}
                                        <Select
                                            label={t('cards.from')}
                                            value={data.from}
                                            onChange={(slug) => router.get('/cards/create', { from: slug }, {
                                                preserveState: true,
                                                preserveScroll: true,
                                                onSuccess: (page) => {
                                                    const next = (page.props as unknown as Props).values;
                                                    setData((current) => ({ ...current, from: slug, font: next.font, opening: next.opening, top: next.top, bottom: next.bottom, colours: next.colours }));
                                                },
                                            })}
                                        >
                                            {starts.map((start) => <option key={start.slug} value={start.slug}>{start.name}</option>)}
                                        </Select>
                                        <small>{t('cards.from_hint')}</small>
                                    </div>
                                )}
                                <div className="trio">
                                    {Object.entries(locales).map(([code, name]) => (
                                        <Field key={code} label={`${t('cards.names')}, ${name}`} lang={code} required maxLength={60} value={data.names[code]} error={errors[`names.${code}`]} onChange={(event) => setData('names', { ...data.names, [code]: event.target.value })} />
                                    ))}
                                    {Object.entries(locales).map(([code, name]) => (
                                        <TextArea key={code} label={`${t('cards.stories')}, ${name}`} value={data.stories[code]} error={errors[`stories.${code}`]} onChange={(value) => setData('stories', { ...data.stories, [code]: value })} />
                                    ))}
                                    <Select label={t('cards.theme')} value={data.theme} error={errors.theme} onChange={(value) => setData('theme', value)}>
                                        {Object.entries(themes).map(([key, name]) => <option key={key} value={key}>{name}</option>)}
                                    </Select>
                                    <Field label={t('cards.code')} maxLength={12} hint={card ? undefined : t('cards.code_hint')} value={data.code} error={errors.code} onChange={(event) => setData('code', event.target.value.toUpperCase())} />
                                    <Field label={t('cards.price')} type="number" min={0} max={9999} required hint={t('cards.price_hint')} value={data.price} error={errors.price} onChange={(event) => setData('price', number(event.target.value))} />
                                </div>
                                <div className="bundle" role="group" aria-label={t('cards.events')}>
                                    {t('cards.events')}
                                    <div className="choices">
                                        {Object.entries(events).map(([key, name]) => (
                                            <label key={key}>
                                                <input type="checkbox" className="check" checked={data.events.includes(key)} onChange={(event) => setData('events', event.target.checked ? [...data.events, key] : data.events.filter((other) => other !== key))} />
                                                {name}
                                                {data.events[0] === key && <span className="tag">{t('cards.main')}</span>}
                                            </label>
                                        ))}
                                    </div>
                                    {errors.events ? <p className="error">{errors.events}</p> : <small>{t('cards.events_hint')}</small>}
                                </div>
                            </div>
                        </Card>

                        <Card title={t('cards.look')} icon="eye">
                            <div className="box fields">
                                <div className="field">
                                    <label htmlFor="cover">{t('cards.cover')}</label>
                                    <input id="cover" className="file" type="file" accept="image/jpeg,image/png,image/webp" aria-invalid={Boolean(errors.cover)} onChange={(event) => choose(event.target.files?.[0] ?? null)} />
                                    {errors.cover ? <p className="error">{errors.cover}</p> : <small>{t('cards.cover_hint')} {card?.animated && t('cards.cover_still')}</small>}
                                </div>
                                <div className="columns-2 fields">
                                    <Select label={t('cards.font')} value={data.font} error={errors.font} onChange={(value) => setData('font', value)}>
                                        {fonts.map((font) => <option key={font} value={font}>{t(`cards.fonts.${font}`)}</option>)}
                                    </Select>
                                    <Select label={t('cards.opening')} value={data.opening} error={errors.opening} onChange={(value) => setData('opening', value)}>
                                        {openings.map((opening) => <option key={opening} value={opening}>{t(`cards.openings.${opening}`)}</option>)}
                                    </Select>
                                    <Field label={t('cards.top')} type="number" min={0} max={80} required value={data.top} error={errors.top} onChange={(event) => setData('top', number(event.target.value))} />
                                    <Field label={t('cards.bottom')} type="number" min={0} max={80} required value={data.bottom} error={errors.bottom} onChange={(event) => setData('bottom', number(event.target.value))} />
                                </div>
                                <div className="bundle" role="group" aria-label={t('cards.colours')}>
                                    {t('cards.colours')}
                                    <div className="swatches" style={{ marginTop: 8 }}>
                                        {Object.entries(data.colours).map(([name, colour]) => (
                                            <label key={name}>
                                                <input type="color" value={colour} onChange={(event) => setData('colours', { ...data.colours, [name]: event.target.value })} />
                                                {t(`cards.colour.${name}`)}
                                            </label>
                                        ))}
                                    </div>
                                </div>
                            </div>
                        </Card>
                    </fieldset>

                    <div className="stack sticky">
                        <Card title={t('cards.preview')} icon="card" footer={<span>{t('cards.preview_about')}</span>}>
                            <div className="box">
                                <Sample values={data} cover={picked ?? cover} fallback={fallback} sample={sample} />
                                <Switch label={t('cards.active')} about={t('cards.active_about')} disabled={locked} checked={data.active} onChange={(on) => setData('active', on)} />
                                {errors.active && <p className="error">{errors.active}</p>}
                            </div>
                        </Card>
                    </div>
                </div>

                {!locked && (
                    <div className="savebar">
                        {card?.removable && me.may('cards.delete') && (
                            <button type="button" className="button danger push" onClick={() => setDeleting(true)}>
                                <Icon name="trash" />
                                {t('common.delete')}
                            </button>
                        )}
                        <Link className="button" href="/cards">{t('common.cancel')}</Link>
                        <button className="button primary" disabled={processing}>{t('common.save')}</button>
                    </div>
                )}
            </form>

            {deleting && card && (
                <Sheet title={t('common.delete')} onClose={() => setDeleting(false)}>
                    <p>{t('cards.delete_confirm', { name: card.name })}</p>
                    <div className="row after">
                        <button type="button" className="button danger primary" onClick={() => router.delete(`/cards/${card.slug}`)}>{t('common.delete')}</button>
                        <button type="button" className="button" onClick={() => setDeleting(false)}>{t('common.cancel')}</button>
                    </div>
                </Sheet>
            )}
        </Page>
    );
}

CardForm.layout = inShell;
