import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { moodIcon, money, OrderState, packageIcon, PaymentState, phoneText, useMethod, useWhen } from '../sales';
import type { Contact, EventBrief, OrderRow, PaymentRow } from '../sales';
import { Avatar, Card, Chip, CopyButton, Field, Icon, Select, Sheet, TextArea } from '../ui';

type Item = { id: number; kind: string; item: string; name: string; list: number; price: number };
type Refundable = PaymentRow & { refundable: number };
type Props = {
    order: OrderRow & { items: Item[]; discount: number; promoCode: string | null; promoDiscount: number; note: string | null; staff: string | null; paidAt: string | null; cancelledAt: string | null; expiresAt: string | null; url: string; eventsLeft: number };
    customer: Contact;
    event: EventBrief;
    payments: Refundable[];
    chip: boolean;
    mail: boolean;
    methods: string[];
};

function PaySheet({ order, methods, onClose }: { order: Props['order']; methods: string[]; onClose: () => void }) {
    const { t } = useText();
    const { data, setData, post, processing, errors } = useForm({ method: methods[0], reference: '' });

    return (
        <Sheet title={t('orders.record')} onClose={onClose}>
            <p>{t('orders.record_about', { total: money(order.total) })}</p>
            <form className="fields" onSubmit={(event) => {
                event.preventDefault();
                post(`/orders/${order.id}/pay`, { preserveScroll: true, onSuccess: onClose });
            }}>
                <Select label={t('transactions.method')} value={data.method} error={errors.method} onChange={(value) => setData('method', value)}>
                    {methods.map((method) => <option key={method} value={method}>{t(`transactions.methods.${method}`)}</option>)}
                </Select>
                <Field label={t('orders.reference')} hint={t('common.optional')} maxLength={120} value={data.reference} error={errors.reference} onChange={(event) => setData('reference', event.target.value)} />
                <div className="row">
                    <button className="button primary" disabled={processing}>{t('orders.record')}</button>
                </div>
            </form>
        </Sheet>
    );
}

function RefundSheet({ payment, onClose }: { payment: Refundable; onClose: () => void }) {
    const { t } = useText();
    const { data, setData, post, processing, errors } = useForm({ amount: String(payment.refundable / 100), reason: '' });

    return (
        <Sheet title={t('orders.refund')} onClose={onClose}>
            <p>{t(payment.provider === 'chip' ? 'orders.refund_chip' : 'orders.refund_manual', { max: money(payment.refundable) })}</p>
            <form className="fields" onSubmit={(event) => {
                event.preventDefault();
                post(`/orders/payments/${payment.id}/refund`, { preserveScroll: true, onSuccess: onClose });
            }}>
                <Field label={t('orders.refund_amount')} type="number" step="0.01" min="0.01" max={payment.refundable / 100} required value={data.amount} error={errors.amount} onChange={(event) => setData('amount', event.target.value)} />
                <Field label={t('transactions.reason')} required maxLength={160} value={data.reason} error={errors.reason} onChange={(event) => setData('reason', event.target.value)} />
                <div className="row">
                    <button className="button danger primary" disabled={processing}>{t('orders.refund')}</button>
                </div>
            </form>
        </Sheet>
    );
}

function Note({ id, note }: { id: number; note: string | null }) {
    const { t } = useText();
    const mayEdit = useMe().may('orders.edit');
    const { data, setData, put, processing, errors, isDirty } = useForm({ note: note ?? '' });

    return (
        <form onSubmit={(event) => {
            event.preventDefault();
            put(`/orders/${id}/note`, { preserveScroll: true, preserveState: 'errors' });
        }}>
            <TextArea label={t('orders.note')} value={data.note} disabled={!mayEdit} error={errors.note} onChange={(value) => setData('note', value)} />
            {isDirty && <button className="button after-field" disabled={processing}>{t('common.save')}</button>}
        </form>
    );
}

export default function Order({ order, customer, event, payments, chip, mail, methods }: Props) {
    const { t, format } = useText();
    const me = useMe();
    const when = useWhen();
    const method = useMethod();
    const { errors } = usePage().props;
    const [sheet, setSheet] = useState<'pay' | 'cancel' | Refundable | null>(null);
    const mayEdit = me.may('orders.edit');
    const post = (path: string) => router.post(`/orders/${path}`, {}, { preserveScroll: true });
    const received = payments.filter((payment) => !payment.isRefund && payment.status === 'done').reduce((sum, payment) => sum + payment.amount, 0);
    const linked = (module: string, href: string, children: ReactNode) => (me.may(`${module}.view`) ? <Link href={href}>{children}<Icon name="go" /></Link> : <div>{children}</div>);

    return (
        <Page
            title={order.number}
            about={t('orders.created', { time: when(order.at), by: order.staff ?? t('orders.website') })}
            back={{ href: '/orders', label: t('modules.orders.name') }}
            action={<OrderState status={order.status} />}
        >
            {errors.order && <p className="alert" role="alert"><Icon name="alert" />{errors.order}</p>}
            {received > order.total && <p className="warning"><Icon name="alert" />{t('orders.overpaid', { extra: money(received - order.total) })}</p>}

            <div className="duo">
                <div className="stack">
                    <Card title={t('orders.items')} icon="cart">
                        <div className="receipt">
                            {order.items.map((item) => (
                                <div key={item.id}>
                                    <Chip icon={packageIcon(item.kind, item.item)} tone={item.kind === 'plan' ? 'accent' : ''} />
                                    <span>{item.name}</span>
                                    <b>{item.price < item.list ? <><s>{money(item.list)}</s> {t('orders.free')}</> : money(item.price)}</b>
                                </div>
                            ))}
                            {order.discount > 0 && <div><span>{t('orders.discount')}</span><b>-{money(order.discount)}</b></div>}
                            {order.promoCode && <div><span>{t('orders.promo_line', { code: order.promoCode })}</span><b>-{money(order.promoDiscount)}</b></div>}
                            <div className="total"><span>{t('orders.total')}</span><b>{money(order.total)}</b></div>
                        </div>
                    </Card>

                    <Card title={t('orders.payments')} icon="pay">
                        <div className="lines">
                            {payments.map((payment) => (
                                <div key={payment.id} className="payment">
                                    <Chip icon={payment.isRefund ? 'undo' : 'pay'} tone={payment.status === 'done' ? (payment.isRefund ? 'warn' : 'green') : payment.status === 'failed' ? 'red' : ''} />
                                    <span className="words">
                                        <b>{payment.isRefund ? '-' : ''}{money(payment.amount)}, {payment.isRefund ? payment.reason : method(payment)}{payment.isTest && <i className="tag">{t('transactions.test')}</i>}</b>
                                        <small>{[when(payment.at), payment.staff, payment.reference].filter(Boolean).join(', ')}</small>
                                        {payment.detail && <small>{payment.detail}</small>}
                                    </span>
                                    <PaymentState payment={payment} />
                                    {payment.provider === 'chip' && payment.status === 'pending' && mayEdit && (
                                        <button type="button" className="button" onClick={() => post(`payments/${payment.id}/check`)}>{t('orders.check')}</button>
                                    )}
                                    {payment.refundable > 0 && me.may('special.refund') && (
                                        <button type="button" className="button" onClick={() => setSheet(payment)}>
                                            <Icon name="undo" />
                                            {t('orders.refund')}
                                        </button>
                                    )}
                                </div>
                            ))}
                            {payments.length === 0 && <p className="nil">{t(order.total ? 'orders.no_payment' : 'orders.no_charge')}</p>}
                        </div>
                    </Card>
                </div>

                <div className="stack">
                    {order.status === 'pending' && (
                        <Card title={t('orders.waiting')} icon="link">
                            <div className="box">
                                <p className="note" style={{ margin: 0 }}>{t(chip ? 'orders.link_about' : 'orders.link_no_chip')}</p>
                                {chip && !customer.email && <p className="error">{t('orders.needs_email')}</p>}
                                <p className="private">{order.url}</p>
                                <div className="row">
                                    <CopyButton text={order.url} label={t('staff.copy')} />
                                    {customer.phone && (
                                        <a className="button" target="_blank" rel="noopener noreferrer" href={`https://wa.me/${customer.phone}?text=${encodeURIComponent(t('orders.whatsapp', { name: customer.name, event: event.name, url: order.url }))}`}>
                                            <Icon name="chat" />
                                            WhatsApp
                                        </a>
                                    )}
                                </div>
                                {mayEdit && (
                                    <div className="row after-field">
                                        <button type="button" className="button" onClick={() => setSheet('pay')}>
                                            <Icon name="check" />
                                            {t('orders.record')}
                                        </button>
                                        <button type="button" className="button danger" onClick={() => setSheet('cancel')}>{t('orders.cancel')}</button>
                                    </div>
                                )}
                                {order.expiresAt && <small className="after-field block">{t('orders.expires', { date: format(order.expiresAt, { day: 'numeric', month: 'long' }) })}</small>}
                            </div>
                        </Card>
                    )}

                    <Card title={t('orders.for')} icon="ring">
                        <div className="lines">
                            {linked('customers', `/customers/${customer.id}`, (
                                <>
                                    <Avatar name={customer.name} />
                                    <span className="words"><b>{customer.name}</b><small>{[phoneText(customer.phone), customer.email].filter(Boolean).join(', ')}</small></span>
                                </>
                            ))}
                            {linked('events', `/events/${event.id}`, (
                                <>
                                    {event.thumb ? <img className="thumb" src={event.thumb} alt="" /> : <Chip icon={moodIcon(event.mood)} />}
                                    <span className="words"><b>{event.name}</b><small>{event.type}, {event.at ? format(event.at, { day: 'numeric', month: 'long', year: 'numeric' }) : t('orders.no_date')}</small></span>
                                </>
                            ))}
                        </div>
                        {order.eventsLeft > 0 && (
                            <div className="box divided">
                                <p className="note" style={{ margin: '0 0 12px' }}>{t('orders.events_left', { n: order.eventsLeft })}</p>
                                {me.may('events.add') && <Link className="button" href={`/events/create?order=${order.id}`}><Icon name="plus" />{t('orders.use_left')}</Link>}
                            </div>
                        )}
                    </Card>

                    {order.status === 'paid' && (
                        <Card title={t('orders.receipt')} icon="mail">
                            <div className="box">
                                <p className="note" style={{ margin: '0 0 14px' }}>{t(!customer.email ? 'orders.receipt_no_email' : mail ? 'orders.receipt_about' : 'orders.receipt_no_mail', { email: customer.email ?? '' })}</p>
                                <div className="row">
                                    {mayEdit && mail && customer.email && <button type="button" className="button" onClick={() => post(`${order.id}/receipt`)}><Icon name="mail" />{t('orders.resend')}</button>}
                                    <a className="button" href={order.url} target="_blank" rel="noopener noreferrer"><Icon name="eye" />{t('orders.open')}</a>
                                </div>
                            </div>
                        </Card>
                    )}

                    <Card>
                        <div className="box"><Note key={order.note} id={order.id} note={order.note} /></div>
                    </Card>
                </div>
            </div>

            {sheet === 'pay' && <PaySheet order={order} methods={methods} onClose={() => setSheet(null)} />}
            {sheet === 'cancel' && (
                <Sheet title={t('orders.cancel')} onClose={() => setSheet(null)}>
                    <p>{t('orders.cancel_confirm', { number: order.number })}</p>
                    <div className="row after">
                        <button type="button" className="button danger primary" onClick={() => router.post(`/orders/${order.id}/cancel`, {}, { preserveScroll: true, onFinish: () => setSheet(null) })}>{t('orders.cancel')}</button>
                        <button type="button" className="button" onClick={() => setSheet(null)}>{t('common.back')}</button>
                    </div>
                </Sheet>
            )}
            {sheet && typeof sheet === 'object' && <RefundSheet payment={sheet} onClose={() => setSheet(null)} />}
        </Page>
    );
}

Order.layout = inShell;
