import { Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { FloorSketch, SHAPES } from '../floor';
import type { FloorDefaults, FloorItem, Shape } from '../floor';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { Card, Field, Icon, State, Switch, Tabs } from '../ui';

const TABS = ['layouts', 'tables', 'markers', 'protocol'] as const;

type Plan = { id: number; name: string; tables: number; seats: number; published: boolean; items: FloorItem[] };
type Props = { tab: (typeof TABS)[number]; plans: Plan[]; floor: FloorDefaults; markers: string[] };

function Defaults({ values, children }: { values: Partial<FloorDefaults>; children: (data: Partial<FloorDefaults>, set: (changes: Partial<FloorDefaults>) => void, locked: boolean, errors: Record<string, string>) => ReactNode }) {
    const { t } = useText();
    const mayEdit = useMe().may('halls.edit');
    const { data, setData, put, processing, errors } = useForm(values);

    return (
        <form
            className="stack"
            onSubmit={(event) => {
                event.preventDefault();
                put('/admin/halls/defaults', { preserveScroll: true });
            }}
        >
            {children(data, (changes) => setData((current) => ({ ...current, ...changes })), !mayEdit, errors as Record<string, string>)}
            {mayEdit && (
                <div className="row">
                    <button className="button primary" disabled={processing}>{t('common.save')}</button>
                </div>
            )}
        </form>
    );
}

export default function Halls({ tab, plans, floor, markers }: Props) {
    const { t } = useText();
    const me = useMe();
    const sample = (shape: Shape, seats: number): FloorItem[] => [{ id: 'm1', kind: 'table', shape, label: 'M1', seats, role: 'guest', x: 0, y: 0, turn: 0 }];

    return (
        <Page
            title={t('modules.halls.name')}
            about={t('modules.halls.about')}
            action={me.may('halls.add') && tab === 'layouts' && (
                <Link className="button primary" href="/admin/halls/create">
                    <Icon name="plus" />
                    {t('halls.add')}
                </Link>
            )}
            tabs={<Tabs current={tab} items={TABS.map((key) => ({ key, label: t(`halls.tabs.${key}`), href: `/admin/halls?tab=${key}`, count: key === 'layouts' ? plans.length : undefined }))} />}
        >
            {tab === 'layouts' && (
                <div className="plans">
                    {plans.map((plan) => (
                        <Card key={plan.id} className="hall">
                            <Link href={`/admin/halls/${plan.id}`}>
                                <FloorSketch items={plan.items} />
                            </Link>
                            <div className="box">
                                <div className="line">
                                    <h2><Link href={`/admin/halls/${plan.id}`}>{plan.name}</Link></h2>
                                    <State kind={plan.published ? 'ok' : 'off'}>{t(plan.published ? 'halls.published' : 'halls.draft')}</State>
                                </div>
                                <small>{t('halls.summary', { tables: plan.tables, seats: plan.seats })}</small>
                                <div className="row" style={{ marginTop: 14 }}>
                                    {me.may('halls.edit') && (
                                        <Link className="button" href={`/admin/halls/${plan.id}`}>
                                            <Icon name="pen" />
                                            {t('actions.edit')}
                                        </Link>
                                    )}
                                    {me.may('halls.add') && (
                                        <Link className="button" href={`/admin/halls/create?from=${plan.id}`}>
                                            <Icon name="copy" />
                                            {t('halls.copy')}
                                        </Link>
                                    )}
                                </div>
                            </div>
                        </Card>
                    ))}
                    {plans.length === 0 && <p className="nil">{t('halls.empty')}</p>}
                </div>
            )}

            {tab === 'tables' && (
                <Defaults key={tab} values={{ round_seats: floor.round_seats, half_seats: floor.half_seats, square_seats: floor.square_seats, long_seats: floor.long_seats }}>
                    {(data, set, locked, errors) => (
                        <>
                            <p className="note">{t('halls.defaults_about')}</p>
                            <div className="plans">
                                {SHAPES.map((shape) => {
                                    const field = `${shape}_seats` as const;
                                    const seats = Number(data[field]) || 0;

                                    return (
                                        <Card key={shape} className="hall">
                                            <FloorSketch items={sample(shape, Math.min(30, Math.max(1, seats)))} box="-170 -110 340 220" />
                                            <div className="box fields">
                                                <h2>{t(`halls.${field}`)}</h2>
                                                <Field label={t('halls.default_seats')} type="number" min={1} max={30} required disabled={locked} value={data[field] || ''} error={errors[field]} onChange={(event) => set({ [field]: Number(event.target.value) })} />
                                            </div>
                                        </Card>
                                    );
                                })}
                            </div>
                        </>
                    )}
                </Defaults>
            )}

            {tab === 'markers' && (
                <Defaults key={tab} values={{ markers: floor.markers }}>
                    {(data, set, locked) => (
                        <Card title={t('halls.markers')} icon="plan" footer={<span>{t('halls.markers_about')}</span>}>
                            <div className="box">
                                {markers.map((what) => (
                                    <Switch key={what} label={t(`halls.marker.${what}`)} about={t(`halls.marker_about.${what}`)} disabled={locked} checked={data.markers!.includes(what)} onChange={(on) => set({ markers: on ? [...data.markers!, what] : data.markers!.filter((other) => other !== what) })} />
                                ))}
                            </div>
                        </Card>
                    )}
                </Defaults>
            )}

            {tab === 'protocol' && (
                <Defaults key={tab} values={{ seat_numbers: floor.seat_numbers, lock_reserved: floor.lock_reserved }}>
                    {(data, set, locked) => (
                        <Card title={t('halls.order_title')} icon="ring">
                            <div className="box">
                                <p className="note" style={{ margin: '0 0 12px' }}>{t('halls.order_about')}</p>
                                <ol className="order">{[7, 5, 3, 1, 2, 4, 6].map((rank) => <li key={rank} className={rank === 1 ? 'first' : ''}>{rank}</li>)}</ol>
                                <Switch label={t('halls.seat_numbers')} about={t('halls.seat_numbers_about')} disabled={locked} checked={Boolean(data.seat_numbers)} onChange={(on) => set({ seat_numbers: on })} />
                                <Switch label={t('halls.lock_reserved')} about={t('halls.lock_reserved_about')} disabled={locked} checked={Boolean(data.lock_reserved)} onChange={(on) => set({ lock_reserved: on })} />
                            </div>
                        </Card>
                    )}
                </Defaults>
            )}
        </Page>
    );
}

Halls.layout = inShell;
