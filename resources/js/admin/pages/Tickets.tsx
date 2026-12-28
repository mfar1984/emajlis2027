import { Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { CSSProperties } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { CustomerFields, Finder, PersonLine } from '../people';
import type { Person } from '../people';
import { TicketState } from '../tickets';
import type { TicketRow } from '../tickets';
import { Avatar, Card, Field, Icon, Pager, Search, Select, Sheet, Tabs, TextArea } from '../ui';
import type { Paged } from '../ui';
import type { Shared } from '../types';

const TABS = ['new', 'replied', 'resolved', 'corporate'] as const;

type Props = { tab: (typeof TABS)[number]; query: string; counts: Record<(typeof TABS)[number], number>; tickets: Paged<TicketRow>; locales: Record<string, string>; kinds: string[] };

function NewSheet({ locales, kinds, onClose }: { locales: Record<string, string>; kinds: string[]; onClose: () => void }) {
    const { t } = useText();
    const { site } = usePage<Shared>().props;
    const me = useMe();
    const [person, setPerson] = useState<Person | null>(null);
    const { data, setData, post, processing, errors } = useForm({ customer_id: null as number | null, name: '', email: '', phone: '', locale: site.locale, kind: kinds[0], subject: '', body: '' });
    const pick = (next: Person | null) => {
        setPerson(next);
        setData('customer_id', next?.id ?? null);
    };

    return (
        <Sheet title={t('tickets.add')} onClose={onClose}>
            <p>{t('tickets.add_about')}</p>
            <form
                className="fields narrow"
                onSubmit={(event) => {
                    event.preventDefault();
                    post('/tickets');
                }}
            >
                {person ? (
                    <PersonLine person={person} onChange={() => pick(null)} />
                ) : (
                    <>
                        {me.may('customers.view') && <Finder url="/tickets/customers" onPick={pick} />}
                        <CustomerFields data={data} locales={locales} errors={errors} onChange={(value) => setData((form) => ({ ...form, ...value }))} />
                    </>
                )}
                <Select label={t('tickets.kind')} value={data.kind} error={errors.kind} onChange={(value) => setData('kind', value)}>
                    {kinds.map((kind) => <option key={kind} value={kind}>{t(`tickets.kinds.${kind}`)}</option>)}
                </Select>
                <Field label={t('tickets.subject')} required maxLength={120} value={data.subject} error={errors.subject} onChange={(event) => setData('subject', event.target.value)} />
                <TextArea label={t('tickets.question')} rows={5} value={data.body} error={errors.body} onChange={(value) => setData('body', value)} />
                <div className="row"><button className="button primary" disabled={processing}>{t('common.save')}</button></div>
            </form>
        </Sheet>
    );
}

export default function Tickets({ tab, query, counts, tickets, locales, kinds }: Props) {
    const { t, ago } = useText();
    const me = useMe();
    const [adding, setAdding] = useState(false);

    return (
        <Page
            title={t('modules.tickets.name')}
            about={t('modules.tickets.about')}
            action={me.may('tickets.add') && <button type="button" className="button primary" onClick={() => setAdding(true)}><Icon name="plus" />{t('tickets.add')}</button>}
            tabs={<Tabs current={tab} items={TABS.map((key) => ({ key, label: t(`tickets.tabs.${key}`), count: counts[key], href: `/tickets?${new URLSearchParams({ tab: key, ...(query ? { q: query } : {}) })}` }))} />}
        >
            <Card className="fill" footer={<Pager page={tickets} />}>
                <div className="tools">
                    <Search key={tab} url="/tickets" tab={tab} query={query} label={t('tickets.search')} />
                </div>
                <div className="list" style={{ '--columns': '1.5fr 2fr 1fr 130px 60px 112px' } as CSSProperties}>
                    <div className="list-head">
                        <span>{t('tickets.ticket')}</span>
                        <span>{t('tickets.message')}</span>
                        <span>{t('tickets.from')}</span>
                        <span>{t(tab === 'new' ? 'tickets.waiting' : 'tickets.last')}</span>
                        <span>{t('tickets.number')}</span>
                        <span>{t('common.status')}</span>
                    </div>
                    {tickets.rows.map((ticket) => (
                        <Link key={ticket.id} className="list-row" href={`/tickets/${ticket.id}`}>
                            <span className="main"><Avatar name={ticket.name} /><span>{ticket.subject}</span></span>
                            <span className="quiet">{ticket.excerpt}</span>
                            <span className="quiet">{ticket.name}</span>
                            <span className="quiet">{ago(ticket.at)}</span>
                            <span className="quiet">{ticket.number}</span>
                            <TicketState status={ticket.status} />
                        </Link>
                    ))}
                    {tickets.rows.length === 0 && <p className="nil">{t(query ? 'common.no_match' : `tickets.none.${tab}`)}</p>}
                </div>
            </Card>
            {adding && <NewSheet locales={locales} kinds={kinds} onClose={() => setAdding(false)} />}
        </Page>
    );
}

Tickets.layout = inShell;
