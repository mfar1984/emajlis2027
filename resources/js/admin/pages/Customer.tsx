import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { MailEntry } from '../mails';
import type { MailRow } from '../mails';
import { CustomerFields, LinkSheet } from '../people';
import { EventState, moodIcon, money, OrderList, phoneText } from '../sales';
import type { Contact, EventBrief, OrderRow } from '../sales';
import { TicketLines } from '../tickets';
import type { TicketRow } from '../tickets';
import { Card, Chip, Icon, Sheet, State, TextArea } from '../ui';

type Props = {
    customer: Contact & { note: string | null; verified: boolean; blocked: string | null; joined: string; spent: number };
    events: EventBrief[] | null;
    orders: OrderRow[] | null;
    tickets: TicketRow[] | null;
    mails: MailRow[];
    locales: Record<string, string>;
    deletable: boolean;
};

export default function Customer({ customer, events, orders, tickets, mails, locales, deletable }: Props) {
    const { t, format } = useText();
    const me = useMe();
    const locked = !me.may('customers.edit');
    const [asking, setAsking] = useState<'block' | 'delete' | 'verify' | null>(null);
    const { data, setData, put, processing, errors } = useForm({ name: customer.name, email: customer.email ?? '', phone: phoneText(customer.phone), locale: customer.locale, note: customer.note ?? '' });
    const { flash } = usePage();
    const [closedLink, setClosedLink] = useState<string>();
    const pageErrors = usePage().props.errors;
    const verify = () => router.post(`/customers/${customer.id}/verify`, { email: customer.email }, { preserveScroll: true, onSuccess: () => setAsking(null) });
    const [sending, setSending] = useState(false);
    const sendVerification = () => router.post(`/customers/${customer.id}/send-verification`, {}, { preserveScroll: true, onStart: () => setSending(true), onFinish: () => setSending(false) });
    const block = () => router.post(`/customers/${customer.id}/block`, {}, { preserveScroll: true, onSuccess: () => setAsking(null) });

    return (
        <Page
            title={customer.name}
            about={t('customers.since', { date: format(customer.joined, { day: 'numeric', month: 'long', year: 'numeric' }), spent: money(customer.spent) })}
            back={{ href: '/customers', label: t('modules.customers.name') }}
            action={<State kind={customer.blocked ? 'bad' : 'ok'}>{t(customer.blocked ? 'customers.blocked' : 'customers.active')}</State>}
        >
            <div className="duo">
                <div className="stack">
                    {events && (
                        <Card
                            title={t('modules.events.name')}
                            icon="ring"
                            aside={me.may('events.add') && !customer.blocked && <Link className="button" href={`/events/create?customer=${customer.id}`}><Icon name="plus" />{t('events.add')}</Link>}
                        >
                            <div className="lines">
                                {events.map((event) => (
                                    <Link key={event.id} href={`/events/${event.id}`}>
                                        {event.thumb ? <img className="thumb" src={event.thumb} alt="" /> : <Chip icon={moodIcon(event.mood)} />}
                                        <span className="words"><b>{event.name}</b><small>{[event.type, event.at ? format(event.at, { day: 'numeric', month: 'long', year: 'numeric' }) : t('orders.no_date')].join(', ')}</small></span>
                                        <EventState event={event} />
                                    </Link>
                                ))}
                                {events.length === 0 && <p className="nil">{t('customers.no_events')}</p>}
                            </div>
                        </Card>
                    )}
                    {orders && (
                        <Card
                            title={t('modules.orders.name')}
                            icon="cart"
                            aside={me.may('orders.add') && !customer.blocked && <Link className="button" href={`/orders/create?customer=${customer.id}`}><Icon name="plus" />{t('orders.add')}</Link>}
                        >
                            <OrderList brief="own" orders={orders} empty={t('orders.none')} />
                        </Card>
                    )}
                    {tickets && tickets.length > 0 && <Card title={t('modules.tickets.name')} icon="tick"><TicketLines tickets={tickets} /></Card>}
                    {mails.length > 0 && <Card title={t('customers.mails')} icon="mail"><div className="list">{mails.map((mail) => <MailEntry key={mail.id} mail={mail} dated />)}</div></Card>}
                </div>
                <div className="stack">
                    <Card title={t('customers.details')} icon="user" aside={customer.email && <State kind={customer.verified ? 'ok' : 'wait'}>{t(customer.verified ? 'customers.verified' : 'customers.unverified')}</State>}>
                        <form
                            className="box fields narrow"
                            onSubmit={(event) => {
                                event.preventDefault();
                                put(`/customers/${customer.id}`, { preserveScroll: true, preserveState: 'errors' });
                            }}
                        >
                            <CustomerFields data={data} locales={locales} errors={errors} disabled={locked} onChange={(values) => setData((current) => ({ ...current, ...values }))} />
                            <TextArea label={t('orders.note')} value={data.note} disabled={locked} error={errors.note} onChange={(value) => setData('note', value)} />
                            {!locked && <div className="row"><button className="button primary" disabled={processing}>{t('common.save')}</button></div>}
                        </form>
                    </Card>
                    <div className="row">
                        {customer.phone && <a className="button" href={`https://wa.me/${customer.phone}`} target="_blank" rel="noopener noreferrer"><Icon name="chat" />WhatsApp</a>}
                        {!locked && customer.email && !customer.verified && <button type="button" className="button" disabled={sending} onClick={sendVerification}><Icon name="mail" />{t('customers.send_verify')}</button>}
                        {!locked && customer.email && !customer.verified && <button type="button" className="button" onClick={() => setAsking('verify')}><Icon name="check" />{t('customers.verify')}</button>}
                        {!locked && customer.email && <button type="button" className="button" onClick={() => router.post(`/customers/${customer.id}/link`, {}, { preserveScroll: true })}><Icon name="link" />{t('customers.link')}</button>}
                        {!locked && (customer.blocked ? (
                            <button type="button" className="button" onClick={block}><Icon name="check" />{t('customers.unblock')}</button>
                        ) : (
                            <button type="button" className="button danger" onClick={() => setAsking('block')}><Icon name="cross" />{t('customers.block')}</button>
                        ))}
                        {me.may('customers.delete') && deletable && <button type="button" className="button danger" onClick={() => setAsking('delete')}><Icon name="trash" />{t('common.delete')}</button>}
                    </div>
                    {pageErrors.mail && <p className="error" role="alert">{pageErrors.mail}</p>}
                </div>
            </div>

            {flash.link && flash.link.url !== closedLink && <LinkSheet key={flash.link.url} link={flash.link} onClose={() => setClosedLink(flash.link?.url)} />}

            {asking === 'verify' && (
                <Sheet popup title={t('customers.verify')} onClose={() => setAsking(null)}>
                    <p>{t('customers.verify_confirm', { name: customer.name, email: customer.email ?? '' })}</p>
                    <p className="after">{t('customers.verify_album')}</p>
                    {pageErrors.verify && <p className="error" role="alert">{pageErrors.verify}</p>}
                    <div className="row after">
                        <button type="button" className="button primary" onClick={verify}>{t('customers.verify')}</button>
                        <button type="button" className="button" onClick={() => setAsking(null)}>{t('common.cancel')}</button>
                    </div>
                </Sheet>
            )}

            {(asking === 'block' || asking === 'delete') && (
                <Sheet title={t(asking === 'block' ? 'customers.block' : 'common.delete')} onClose={() => setAsking(null)}>
                    <p>{t(`customers.${asking}_confirm`, { name: customer.name })}</p>
                    <div className="row after">
                        <button type="button" className="button danger primary" onClick={() => (asking === 'block' ? block() : router.delete(`/customers/${customer.id}`))}>{t(asking === 'block' ? 'customers.block' : 'common.delete')}</button>
                        <button type="button" className="button" onClick={() => setAsking(null)}>{t('common.cancel')}</button>
                    </div>
                </Sheet>
            )}
        </Page>
    );
}

Customer.layout = inShell;
