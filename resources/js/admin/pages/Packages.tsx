import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { IconName } from '../icons';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { Card, Chip, Field, Icon, Sheet, State, Switch, Tabs } from '../ui';

const TABS = ['packages', 'addons', 'filters'] as const;

type Names = Record<'ms' | 'en' | 'zh', string | null>;
type Plan = { key: 'basic' | 'double' | 'corporate' | 'camera'; name: string; about: string; features: string[]; price: number; was: number | null; days: number; events: number; recommended: boolean; on: boolean; names: Names | null; defaults: Names | null };
type Addon = { key: 'hall' | 'extend' | 'print' | 'video'; price: number | null; on: boolean };
type Tone = { key: string; name: string; on: boolean };
type Props = { tab: (typeof TABS)[number]; plans: Plan[]; addons: Addon[]; tones: Tone[]; photo: string };

const PLAN_ICONS: Record<Plan['key'], IconName> = { basic: 'cam', double: 'copy', corporate: 'users', camera: 'cam' };
const ADDON_ICONS: Record<Addon['key'], IconName> = { hall: 'eye', extend: 'log', print: 'grid', video: 'play' };
/* Sama dengan [data-tone] dalam resources/css/app.css, yang tidak dimuatkan oleh panel. */
const TONE_LOOKS: Record<string, string> = { classic: 'sepia(.22) hue-rotate(16deg) saturate(.8) contrast(.95) brightness(1.08)', mono: 'grayscale(1) contrast(1.16)' };

const whole = (value: string) => (value === '' ? null : Number(value));

function PlanSheet({ plan, onClose }: { plan: Plan; onClose: () => void }) {
    const { t } = useText();
    const { data, setData, put, processing, errors } = useForm({ price: plan.price as number | null, was: plan.was, days: plan.days as number | null, events: plan.events as number | null, recommended: plan.recommended, on: plan.on, name_ms: plan.names?.ms ?? '', name_en: plan.names?.en ?? '', name_zh: plan.names?.zh ?? '' });

    return (
        <Sheet title={plan.name} onClose={onClose}>
            <p>{t('packages.site_note')}</p>
            <form
                className="fields"
                onSubmit={(event) => {
                    event.preventDefault();
                    put(`/packages/${plan.key}`, { preserveScroll: true, onSuccess: onClose });
                }}
            >
                {plan.key === 'camera' && (
                    <>
                        <Switch label={t('packages.on')} about={t('packages.sell_about')} checked={data.on} onChange={(on) => setData('on', on)} />
                        {(['ms', 'en', 'zh'] as const).map((locale) => (
                            <Field key={locale} label={t(`packages.name_${locale}`)} maxLength={40} placeholder={plan.defaults?.[locale] ?? ''} hint={locale === 'zh' ? t('packages.name_hint') : undefined} value={data[`name_${locale}`]} error={errors[`name_${locale}`]} onChange={(event) => setData(`name_${locale}`, event.target.value)} />
                        ))}
                    </>
                )}
                <Field label={t('packages.price')} type="number" min={1} required value={data.price ?? ''} error={errors.price} onChange={(event) => setData('price', whole(event.target.value))} />
                <Field label={t('packages.was')} type="number" min={1} hint={t('packages.was_hint')} value={data.was ?? ''} error={errors.was} onChange={(event) => setData('was', whole(event.target.value))} />
                <Field label={t('packages.days')} type="number" min={1} required value={data.days ?? ''} error={errors.days} onChange={(event) => setData('days', whole(event.target.value))} />
                {plan.key === 'corporate' && <Field label={t('packages.events')} type="number" min={1} required value={data.events ?? ''} error={errors.events} onChange={(event) => setData('events', whole(event.target.value))} />}
                {plan.key !== 'camera' && <Switch label={t('packages.recommended')} about={t('packages.recommended_about')} disabled={plan.recommended} checked={data.recommended} onChange={(on) => setData('recommended', on)} />}
                <div className="row">
                    <button className="button primary" disabled={processing}>{t('common.save')}</button>
                </div>
            </form>
        </Sheet>
    );
}

function AddonSheet({ addon, onClose }: { addon: Addon; onClose: () => void }) {
    const { t } = useText();
    const { data, setData, put, processing, errors } = useForm({ price: addon.price, on: addon.on });

    return (
        <Sheet title={t(`packages.${addon.key}.name`)} onClose={onClose}>
            <p>{t(`packages.${addon.key}.about`)}</p>
            <form
                className="fields"
                onSubmit={(event) => {
                    event.preventDefault();
                    put(`/packages/addons/${addon.key}`, { preserveScroll: true, onSuccess: onClose });
                }}
            >
                <Field label={t('packages.price')} type="number" min={1} value={data.price ?? ''} error={errors.price} onChange={(event) => setData('price', whole(event.target.value))} />
                <Switch label={t('packages.on')} about={t('packages.addon_about')} checked={data.on} onChange={(on) => setData('on', on)} />
                <div className="row">
                    <button className="button primary" disabled={processing}>{t('common.save')}</button>
                </div>
            </form>
        </Sheet>
    );
}

function Filters({ tones, photo, locked }: { tones: Tone[]; photo: string; locked: boolean }) {
    const { t } = useText();
    const { data, setData, put, processing, errors } = useForm({ tones: tones.filter((tone) => tone.on).map((tone) => tone.key) });

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                put('/packages/filters', { preserveScroll: true });
            }}
        >
            <Card title={t('packages.tones')} icon="cam" footer={<span>{t('packages.tones_about')}</span>}>
                <div className="box">
                    <div className="tones">
                        {tones.map((tone) => (
                            <div key={tone.key}>
                                <img src={photo} alt="" style={{ filter: TONE_LOOKS[tone.key] }} />
                                <Switch label={tone.name} disabled={locked} checked={data.tones.includes(tone.key)} onChange={(on) => setData('tones', on ? [...data.tones, tone.key] : data.tones.filter((other) => other !== tone.key))} />
                            </div>
                        ))}
                    </div>
                    {errors.tones && <p className="error">{errors.tones}</p>}
                    {!locked && (
                        <div className="row" style={{ marginTop: 14 }}>
                            <button className="button primary" disabled={processing}>{t('common.save')}</button>
                        </div>
                    )}
                </div>
            </Card>
        </form>
    );
}

export default function Packages({ tab, plans, addons, tones, photo }: Props) {
    const { t } = useText();
    const me = useMe();
    const mayEdit = me.may('packages.edit');
    const [open, setOpen] = useState<string | null>(null);
    const plan = plans.find((entry) => entry.key === open);
    const addon = addons.find((entry) => entry.key === open);

    return (
        <Page
            title={t('modules.packages.name')}
            about={t('modules.packages.about')}
            tabs={<Tabs current={tab} items={TABS.map((key) => ({ key, label: t(`packages.tabs.${key}`), href: `/packages?tab=${key}` }))} />}
        >
            {tab === 'packages' && (
                <div className="plans">
                    {plans.map((entry) => (
                        <Card key={entry.key} className="plan">
                            <div className="box">
                                <div className="row">
                                    <Chip icon={PLAN_ICONS[entry.key]} tone="accent" />
                                    {entry.recommended && <span className="tag">{t('packages.recommended')}</span>}
                                    {!entry.on && <State kind="off">{t('packages.off')}</State>}
                                </div>
                                <h2>{entry.name}</h2>
                                <small>{entry.about}</small>
                                <p className="price">
                                    RM{entry.price}
                                    {entry.was && <s>RM{entry.was}</s>}
                                </p>
                                <ul>
                                    {entry.features.map((feature) => (
                                        <li key={feature}>
                                            <Icon name="check" />
                                            {feature}
                                        </li>
                                    ))}
                                </ul>
                                {entry.key === 'camera' && entry.on && me.may('orders.add') && (
                                    <Link className="link" href="/orders/create?plan=camera" style={{ marginBottom: 14 }}>{t('packages.book')}</Link>
                                )}
                                {mayEdit && (
                                    <button type="button" className="button" onClick={() => setOpen(entry.key)}>
                                        <Icon name="pen" />
                                        {t('packages.edit')}
                                    </button>
                                )}
                            </div>
                        </Card>
                    ))}
                </div>
            )}

            {tab === 'addons' && (
                <Card className="fill">
                    <div className="list" style={{ '--columns': '1fr 130px 110px 20px' } as React.CSSProperties}>
                        {addons.map((entry) => (
                            <button key={entry.key} type="button" className="list-row" disabled={!mayEdit} onClick={() => setOpen(entry.key)}>
                                <span className="main">
                                    <Chip icon={ADDON_ICONS[entry.key]} />
                                    <span className="twin">
                                        <b>{t(`packages.${entry.key}.name`)}</b>
                                        <small>{t(`packages.${entry.key}.about`)}</small>
                                    </span>
                                </span>
                                <span className="quiet">{entry.price === null ? t('packages.no_price') : `RM${entry.price}`}</span>
                                <State kind={entry.on ? 'ok' : 'off'}>{t(entry.on ? 'packages.on' : 'packages.off')}</State>
                                {mayEdit && <span className="go"><Icon name="go" /></span>}
                            </button>
                        ))}
                    </div>
                </Card>
            )}

            {tab === 'filters' && <Filters tones={tones} photo={photo} locked={!mayEdit} />}

            {plan && <PlanSheet plan={plan} onClose={() => setOpen(null)} />}
            {addon && <AddonSheet addon={addon} onClose={() => setOpen(null)} />}
        </Page>
    );
}

Packages.layout = inShell;
