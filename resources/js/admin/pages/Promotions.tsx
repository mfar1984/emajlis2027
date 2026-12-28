import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { CSSProperties } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { money } from '../sales';
import { Card, Chip, Field, Icon, Pager, Search, Select, Sheet, State, Switch, Tabs } from '../ui';
import type { Paged } from '../ui';

const TABS = ['codes', 'referrals'] as const;
const KINDS = ['percent', 'amount'] as const;
const APPLIES = ['all', 'card', 'plan'] as const;
const PARTNERS = ['customer', 'business'] as const;
const STATES = { live: 'ok', scheduled: 'wait', paused: 'off', ended: 'off', full: 'off' } as const;

type Tab = (typeof TABS)[number];
type Partner = (typeof PARTNERS)[number];
type Promotion = {
    id: number; code: string; kind: (typeof KINDS)[number]; value: number; applies_to: (typeof APPLIES)[number]; occasion: string | null; event: string | null;
    starts_on: string | null; ends_on: string | null; max_uses: number | null; once: boolean; active: boolean; partner_kind: Partner | null; partner: string | null; reward: number;
    state: keyof typeof STATES; uses: number; earning: number; owed: number; paid: number; locked: boolean;
};
type Occasion = { key: string; name: string; items: { key: string; name: string }[] };
type Props = { tab: Tab; query: string; counts: Record<Tab, number>; promotions: Paged<Promotion>; occasions: Occasion[]; days: number };

function Payout({ promotion, onDone }: { promotion: Promotion; onDone: () => void }) {
    const { t } = useText();
    const { data, setData, post, processing, errors } = useForm({ amount: String(promotion.owed / 100), reference: '', paid: promotion.paid });

    return (
        <form
            className="fields"
            onSubmit={(event) => {
                event.preventDefault();
                post(`/promotions/${promotion.id}/payouts`, { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <Field label={t('promotions.amount')} type="number" min="0.01" step="0.01" max={promotion.owed / 100} required value={data.amount} error={errors.amount} onChange={(event) => setData('amount', event.target.value)} />
            <Field label={t('promotions.reference')} hint={t('common.optional')} maxLength={120} value={data.reference} error={errors.reference} onChange={(event) => setData('reference', event.target.value)} />
            <div className="row">
                <button className="button" disabled={processing}><Icon name="pay" />{t('promotions.pay')}</button>
            </div>
        </form>
    );
}

function Remove({ promotion, onDone }: { promotion: Promotion; onDone: () => void }) {
    const { t } = useText();
    const { errors } = usePage().props;
    const [asking, setAsking] = useState(false);

    if (!asking) {
        return <button type="button" className="button danger" onClick={() => setAsking(true)}><Icon name="trash" />{t('common.delete')}</button>;
    }

    return (
        <div className="ask">
            <p>{t('promotions.delete_confirm', { name: promotion.code })}</p>
            {errors.record && <p className="error">{errors.record}</p>}
            <div className="row">
                <button type="button" className="button danger primary" onClick={() => router.delete(`/promotions/${promotion.id}`, { preserveScroll: true, onSuccess: onDone })}>{t('common.delete')}</button>
                <button type="button" className="button" onClick={() => setAsking(false)}>{t('common.cancel')}</button>
            </div>
        </div>
    );
}

function PromotionSheet({ promotion, referral, occasions, days, onClose }: { promotion: Promotion | null; referral: boolean; occasions: Occasion[]; days: number; onClose: () => void }) {
    const { t } = useText();
    const me = useMe();
    const { data, setData, post, put, processing, errors } = useForm({
        code: promotion?.code ?? '',
        kind: promotion?.kind ?? 'percent',
        value: promotion ? String(promotion.kind === 'percent' ? promotion.value : promotion.value / 100) : '',
        applies_to: promotion?.applies_to ?? 'all',
        occasion: promotion?.occasion ?? '',
        starts_on: promotion?.starts_on ?? '',
        ends_on: promotion?.ends_on ?? '',
        max_uses: promotion?.max_uses ? String(promotion.max_uses) : '',
        once: promotion?.once ?? true,
        active: promotion?.active ?? true,
        partner_kind: referral ? (promotion?.partner_kind ?? 'customer') : null,
        partner: promotion?.partner ?? '',
        reward: referral ? String((promotion?.reward ?? 1000) / 100) : '',
    });
    const locked = Boolean(promotion && !me.may('promotions.edit'));

    return (
        <Sheet title={promotion ? promotion.code : t(referral ? 'promotions.add_referral' : 'promotions.add')} onClose={onClose}>
            {promotion && promotion.locked && me.may('orders.view') && <p><Link className="link" href={`/orders?q=${encodeURIComponent(promotion.code)}`}>{t('promotions.orders')}</Link></p>}
            {promotion && referral && (
                <>
                    <p>{t('promotions.owed_about', { owed: money(promotion.owed), paid: money(promotion.paid) })} {t('promotions.test_note')}</p>
                    {promotion.owed > 0 && !locked && <><Payout key={promotion.paid} promotion={promotion} onDone={onClose} /><hr /></>}
                </>
            )}
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    if (promotion) put(`/promotions/${promotion.id}`, { preserveScroll: true, onSuccess: onClose });
                    else post('/promotions', { preserveScroll: true, onSuccess: onClose });
                }}
            >
                <fieldset className="fields bare" disabled={locked}>
                    {referral && (
                        <>
                            <Field label={t('promotions.partner')} required maxLength={80} value={data.partner} error={errors.partner} onChange={(event) => setData('partner', event.target.value)} />
                            <Select label={t('promotions.partner_kind')} value={data.partner_kind ?? ''} error={errors.partner_kind} onChange={(value) => setData('partner_kind', value as Partner)}>
                                {PARTNERS.map((kind) => <option key={kind} value={kind}>{t(`promotions.partners.${kind}`)}</option>)}
                            </Select>
                            <Field label={t('promotions.reward')} type="number" min="0" step="0.01" required hint={t('promotions.reward_hint')} value={data.reward} error={errors.reward} onChange={(event) => setData('reward', event.target.value)} />
                        </>
                    )}
                    <Field label={t('promotions.code')} required minLength={3} maxLength={20} autoComplete="off" autoCapitalize="characters" spellCheck={false} disabled={promotion?.locked} hint={t(promotion?.locked ? 'promotions.code_used' : 'promotions.code_hint')} value={data.code} error={errors.code} onChange={(event) => setData('code', event.target.value.toUpperCase().replace(/\s/g, ''))} />
                    <div className="fields columns-2">
                        <Select label={t('promotions.kind')} value={data.kind} error={errors.kind} onChange={(value) => setData('kind', value as Promotion['kind'])}>
                            {KINDS.map((kind) => <option key={kind} value={kind}>{t(`promotions.kinds.${kind}`)}</option>)}
                        </Select>
                        <Field label={t(`promotions.value_${data.kind}`)} type="number" min="1" max={data.kind === 'percent' ? 100 : undefined} step={data.kind === 'percent' ? 1 : '0.01'} required value={data.value} error={errors.value} onChange={(event) => setData('value', event.target.value)} />
                    </div>
                    <Select label={t('promotions.applies_to')} hint={t(`promotions.applies_hint.${data.applies_to}`)} value={data.applies_to} error={errors.applies_to} onChange={(value) => setData('applies_to', value as Promotion['applies_to'])}>
                        {APPLIES.map((key) => <option key={key} value={key}>{t(`promotions.applies.${key}`)}</option>)}
                    </Select>
                    <Select label={t('promotions.occasion')} value={data.occasion} error={errors.occasion} onChange={(value) => setData('occasion', value)}>
                        <option value="">{t('promotions.any_occasion')}</option>
                        {occasions.map((group) => (
                            <optgroup key={group.key} label={group.name}>
                                <option value={group.key}>{t('promotions.all_of', { name: group.name })}</option>
                                {group.items.map((item) => <option key={item.key} value={item.key}>{item.name}</option>)}
                            </optgroup>
                        ))}
                    </Select>
                    <div className="fields columns-2">
                        <Field label={t('promotions.starts_on')} type="date" hint={t('promotions.dates_hint')} value={data.starts_on} error={errors.starts_on} onChange={(event) => setData('starts_on', event.target.value)} />
                        <Field label={t('promotions.ends_on')} type="date" min={data.starts_on || undefined} value={data.ends_on} error={errors.ends_on} onChange={(event) => setData('ends_on', event.target.value)} />
                    </div>
                    <Field label={t('promotions.max_uses')} type="number" min="1" hint={t('promotions.max_uses_hint', { n: days })} value={data.max_uses} error={errors.max_uses} onChange={(event) => setData('max_uses', event.target.value)} />
                    <Switch label={t('promotions.once')} about={t('promotions.once_about')} checked={data.once} onChange={(on) => setData('once', on)} />
                    <Switch label={t('promotions.active')} about={t('promotions.active_about')} checked={data.active} onChange={(on) => setData('active', on)} />
                    {!locked && (
                        <div className="row">
                            <button className="button primary" disabled={processing}>{t('common.save')}</button>
                        </div>
                    )}
                </fieldset>
            </form>
            {promotion && !promotion.locked && me.may('promotions.delete') && (
                <>
                    <hr />
                    <Remove promotion={promotion} onDone={onClose} />
                </>
            )}
        </Sheet>
    );
}

export default function Promotions({ tab, query, counts, promotions, occasions, days }: Props) {
    const { t, format } = useText();
    const me = useMe();
    const [open, setOpen] = useState<{ id: number | null } | null>(null);
    const referral = tab === 'referrals';
    const date = (value: string) => format(value, { day: 'numeric', month: 'short', year: 'numeric' });
    const offer = (promotion: Promotion) => t('promotions.off', { amount: promotion.kind === 'percent' ? `${promotion.value}%` : money(promotion.value) });

    const validity = ({ state, starts_on: from, ends_on: to }: Promotion) => {
        if (to && state === 'ended') return t('promotions.ended_on', { date: date(to) });
        if (from && to && state === 'scheduled') return t('promotions.between', { from: date(from), to: date(to) });
        if (from && state === 'scheduled') return t('promotions.from', { date: date(from) });

        return to ? t('promotions.until', { date: date(to) }) : t('promotions.always');
    };

    const heads = referral
        ? [t('promotions.partner'), t('promotions.code'), t('promotions.offer'), t('promotions.paid_orders'), t('promotions.owed'), t('common.status')]
        : [t('promotions.code'), t('promotions.applies_to'), t('promotions.offer'), t('promotions.validity'), t('promotions.uses'), t('common.status')];
    const status = (promotion: Promotion) => <State kind={STATES[promotion.state]}>{t(`promotions.state.${promotion.state}`)}</State>;

    return (
        <Page
            title={t('modules.promotions.name')}
            about={t('modules.promotions.about')}
            action={me.may('promotions.add') && (
                <button type="button" className="button primary" onClick={() => setOpen({ id: null })}>
                    <Icon name="plus" />
                    {t(referral ? 'promotions.add_referral' : 'promotions.add')}
                </button>
            )}
            tabs={<Tabs current={tab} items={TABS.map((key) => ({ key, label: t(`promotions.tabs.${key}`), href: `/promotions?tab=${key}`, count: counts[key] }))} />}
        >
            <Card className="fill" footer={<Pager page={promotions} />}>
                {counts[tab] > 0 && (
                    <div className="tools">
                        <Search key={tab} url="/promotions" tab={tab} query={query} label={t(referral ? 'promotions.search_referral' : 'promotions.search')} />
                    </div>
                )}
                <div className="list" style={{ '--columns': '1.2fr 1.2fr 1fr 1.3fr 90px 120px 20px' } as CSSProperties}>
                    {promotions.rows.length > 0 && <div className="list-head">{heads.map((head) => <span key={head}>{head}</span>)}</div>}
                    {promotions.rows.map((promotion) => (
                        <button key={promotion.id} type="button" className="list-row" onClick={() => setOpen({ id: promotion.id })}>
                            {referral ? (
                                <>
                                    <span className="main">
                                        <Chip icon={promotion.partner_kind === 'business' ? 'build' : 'user'} />
                                        <span className="twin"><b>{promotion.partner}</b><small>{t(`promotions.partners.${promotion.partner_kind}`)}</small></span>
                                    </span>
                                    <span>{promotion.code}</span>
                                    <span className="quiet">{offer(promotion)}</span>
                                    <span className="quiet" data-label={t('promotions.paid_orders')}>{promotion.earning}</span>
                                    <b className="quiet" data-label={t('promotions.owed')}>{money(promotion.owed)}</b>
                                </>
                            ) : (
                                <>
                                    <span className="main"><Chip icon="tag" /><span>{promotion.code}</span></span>
                                    <span className="twin quiet"><span>{t(`promotions.applies.${promotion.applies_to}`)}</span>{promotion.event && <small>{t('promotions.only', { name: promotion.event })}</small>}</span>
                                    <span>{offer(promotion)}</span>
                                    <span className="quiet">{validity(promotion)}</span>
                                    <span className="quiet" data-label={t('promotions.uses')}>{promotion.max_uses ? `${promotion.uses} / ${promotion.max_uses}` : promotion.uses}</span>
                                </>
                            )}
                            {status(promotion)}
                            <span className="go"><Icon name="go" /></span>
                        </button>
                    ))}
                    {promotions.rows.length === 0 && <p className="nil">{t(query ? 'common.no_match' : referral ? 'promotions.empty_referral' : 'promotions.empty')}</p>}
                </div>
            </Card>

            {open && <PromotionSheet promotion={promotions.rows.find((promotion) => promotion.id === open.id) ?? null} referral={referral} occasions={occasions} days={days} onClose={() => setOpen(null)} />}
        </Page>
    );
}

Promotions.layout = inShell;
