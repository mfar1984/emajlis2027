import { Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { inShell, Page } from '../layout';
import { useText } from '../lib';
import { CustomerFields, EventFields, Finder, PersonLine } from '../people';
import type { EventType, NewCustomer, NewEvent, OwnEvent, Person } from '../people';
import { moodIcon, money } from '../sales';
import { Card, Chip, Field, Icon, TextArea } from '../ui';
import type { Shared } from '../types';

type Design = { slug: string; name: string; code: string; price: number; thumb: string | null };
type Plan = { key: string; price: number; days: number; events: number };
type Props = { customer: Person | null; event: OwnEvent | null; types: EventType[]; cards: Design[]; plans: Plan[]; addons: { key: string; price: number }[]; locales: Record<string, string>; start: 'camera' | null };

type Form = {
    customer_id: number | null; customer: NewCustomer; event_id: number | null; event: NewEvent;
    card: string | null; plan: string | null; addons: string[]; discount: string; promo_code: string; note: string;
};

export default function OrderForm({ customer, event, types, cards, plans, addons, locales, start }: Props) {
    const { t, format } = useText();
    const { site } = usePage<Shared>().props;
    const [person, setPerson] = useState(customer);
    const [filter, setFilter] = useState('');
    const { data, setData, post, processing, errors: raw } = useForm<Form>({
        customer_id: customer?.id ?? null,
        customer: { name: '', email: '', phone: '', locale: site.locale },
        event_id: event?.id ?? null,
        event: { name: '', type: start ? 'countdown' : types[0].key, type_name: '', date: '', time: '11:00', venue: '' },
        card: event?.card ?? null,
        plan: start,
        addons: [],
        discount: '0',
        promo_code: '',
        note: '',
    });
    const errors = raw as Record<string, string | undefined>;
    const design = cards.find((card) => card.slug === data.card);
    const plan = plans.find((item) => item.key === data.plan);
    const chosen = person?.events.find((item) => item.id === data.event_id);
    // Kamera sahaja tiada kad: pakejnya mencipta acara tanpa kad, dan acara begitu tidak menerima kad.
    const cameraOnly = chosen ? chosen.camera_only : data.plan === 'camera';
    const lines = [
        ...(plan ? [{ name: t(`orders.plans.${plan.key}`), list: plan.price, price: plan.price }] : []),
        ...(design ? [{ name: design.name, list: design.price, price: plan ? 0 : design.price }] : []),
        ...addons.filter((addon) => data.addons.includes(addon.key)).map((addon) => ({ name: t(`packages.${addon.key}.name`), list: addon.price, price: addon.price })),
    ];
    const discount = Number(data.discount) || 0;
    const total = lines.reduce((sum, line) => sum + line.price, 0) - discount;

    const pick = (next: Person | null) => {
        setPerson(next);
        setData((form) => ({ ...form, customer_id: next?.id ?? null, event_id: null }));
    };

    const choosePlan = (key: string | null) => setData((form) => {
        const camera = key === 'camera';
        const keep = !camera || !chosen || chosen.camera_only;
        const fresh = camera !== (form.plan === 'camera');

        return { ...form, plan: key, card: camera ? null : form.card, event_id: keep ? form.event_id : null, event: fresh ? { ...form.event, type: camera ? 'countdown' : types[0].key } : form.event };
    });

    const chooseEvent = (item: OwnEvent) => setData((form) => ({ ...form, event_id: item.id, card: item.camera_only ? null : form.card ?? item.card, plan: item.camera_only || form.plan !== 'camera' ? form.plan : null }));

    return (
        <Page title={t(start ? 'orders.add_camera' : 'orders.add')} about={t(start ? 'orders.camera_about' : 'orders.add_about')} back={{ href: '/orders', label: t('modules.orders.name') }}>
            <form
                style={{ display: 'contents' }}
                onSubmit={(submit) => {
                    submit.preventDefault();
                    post('/orders', { preserveScroll: true });
                }}
            >
                <div className="duo">
                    <div className="stack">
                        <Card title={t('orders.customer')} icon="user">
                            <div className="box fields">
                                {person ? (
                                    <PersonLine person={person} onChange={() => pick(null)} />
                                ) : (
                                    <>
                                        <Finder url="/orders/customers" onPick={pick} />
                                        <p className="note">{t('orders.or_new')}</p>
                                        <CustomerFields data={data.customer} locales={locales} errors={errors} prefix="customer." onChange={(value) => setData('customer', value)} />
                                    </>
                                )}
                                {errors.customer_id && <p className="error">{errors.customer_id}</p>}
                            </div>
                        </Card>

                        <Card title={t('orders.event')} icon="ring">
                            <div className="box fields">
                                {person && person.events.length > 0 && (
                                    <div className="choices" style={{ margin: 0 }}>
                                        {person.events.map((item) => (
                                            <label key={item.id}>
                                                <input type="radio" name="event" checked={data.event_id === item.id} onChange={() => chooseEvent(item)} />
                                                {item.name}
                                            </label>
                                        ))}
                                        <label>
                                            <input type="radio" name="event" checked={data.event_id === null} onChange={() => setData('event_id', null)} />
                                            {t('orders.new_event')}
                                        </label>
                                    </div>
                                )}
                                {chosen ? (
                                    <div className="picked">
                                        {chosen.thumb ? <img className="thumb" src={chosen.thumb} alt="" /> : <Chip icon={moodIcon(chosen.mood)} />}
                                        <span className="twin">
                                            <b>{chosen.name}</b>
                                            <small>{[chosen.type, chosen.at && format(chosen.at, { day: 'numeric', month: 'long', year: 'numeric' }), chosen.plan && t(`orders.plans.${chosen.plan}`)].filter(Boolean).join(', ')}</small>
                                        </span>
                                    </div>
                                ) : (
                                    <EventFields data={data.event} types={types} errors={errors} prefix="event." dated={cameraOnly} onChange={(value) => setData('event', value)} />
                                )}
                                {errors.event_id && <p className="error">{errors.event_id}</p>}
                            </div>
                        </Card>

                        <Card title={t('orders.package')} icon="cam">
                            <div className="box">
                                <div className="choices" style={{ margin: 0 }}>
                                    <label>
                                        <input type="radio" name="plan" checked={data.plan === null} onChange={() => choosePlan(null)} />
                                        {t('orders.no_camera')}
                                    </label>
                                    {plans.map((item) => (
                                        <label key={item.key}>
                                            <input type="radio" name="plan" checked={data.plan === item.key} onChange={() => choosePlan(item.key)} />
                                            {t(`orders.plans.${item.key}`)}, {money(item.price * 100)}
                                        </label>
                                    ))}
                                </div>
                                {addons.length > 0 && (
                                    <div className="choices">
                                        {addons.map((addon) => (
                                            <label key={addon.key}>
                                                <input type="checkbox" checked={data.addons.includes(addon.key)} onChange={(change) => setData('addons', change.target.checked ? [...data.addons, addon.key] : data.addons.filter((key) => key !== addon.key))} />
                                                {t(`packages.${addon.key}.name`)}, {money(addon.price * 100)}
                                            </label>
                                        ))}
                                    </div>
                                )}
                                {errors.addons && <p className="error">{errors.addons}</p>}
                            </div>
                        </Card>

                        {!cameraOnly && <Card title={t('orders.card')} icon="card" aside={data.card && <button type="button" className="link" onClick={() => setData('card', null)}>{t('orders.no_card')}</button>}>
                            <div className="box">
                                {errors.card && <p className="error" style={{ margin: '0 0 10px' }}>{errors.card}</p>}
                                <input className="text" type="search" value={filter} placeholder={t('orders.find_card')} aria-label={t('orders.find_card')} style={{ margin: 0 }} onChange={(change) => setFilter(change.target.value)} onKeyDown={(key) => key.key === 'Enter' && key.preventDefault()} />
                                <div className="designs">
                                    {cards.filter((card) => `${card.name} ${card.code}`.toLowerCase().includes(filter.trim().toLowerCase())).map((card) => (
                                        <label key={card.slug}>
                                            <input type="radio" name="card" className="sr" checked={data.card === card.slug} onChange={() => setData('card', card.slug)} />
                                            {card.thumb ? <img src={card.thumb} alt="" loading="lazy" /> : <span className="blank"><Icon name="card" /></span>}
                                            <b>{card.name}</b>
                                            <small>RM{card.price}</small>
                                        </label>
                                    ))}
                                </div>
                            </div>
                        </Card>}
                    </div>

                    <div className="stack sticky">
                        <Card title={t('orders.summary')} icon="cart">
                            <div className="receipt">
                                {lines.map((line) => (
                                    <div key={line.name}>
                                        <span>{line.name}</span>
                                        <b>{line.price < line.list ? <><s>{money(line.list * 100)}</s> {t('orders.free')}</> : money(line.price * 100)}</b>
                                    </div>
                                ))}
                                {lines.length === 0 && <p className="note">{t('orders.nothing_yet')}</p>}
                                {discount > 0 && <div><span>{t('orders.discount')}</span><b>-{money(discount * 100)}</b></div>}
                                <div className="total"><span>{t('orders.total')}</span><b>{money(Math.max(0, total) * 100)}</b></div>
                            </div>
                            <div className="box divided fields">
                                <Field label={t('orders.discount_rm')} type="number" min="0" step="0.01" value={data.discount} error={errors.discount} hint={t('orders.discount_hint')} onChange={(change) => setData('discount', change.target.value)} />
                                <Field label={t('orders.promo_code')} maxLength={20} autoCapitalize="characters" autoComplete="off" value={data.promo_code} error={errors.promo_code} hint={t('orders.promo_hint')} onChange={(change) => setData('promo_code', change.target.value.toUpperCase())} />
                                <TextArea label={t('orders.note')} rows={2} value={data.note} error={errors.note} onChange={(value) => setData('note', value)} />
                            </div>
                        </Card>
                    </div>
                </div>

                <div className="savebar">
                    <Link className="button" href="/orders">{t('common.cancel')}</Link>
                    <button className="button primary" disabled={processing || lines.length === 0}>{t('orders.create')}</button>
                </div>
            </form>
        </Page>
    );
}

OrderForm.layout = inShell;
