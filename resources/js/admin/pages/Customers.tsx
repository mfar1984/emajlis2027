import { Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { CSSProperties } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { CustomerFields } from '../people';
import { money, phoneText } from '../sales';
import type { Contact } from '../sales';
import { Avatar, Card, Icon, Pager, Search, Sheet, State, Tabs } from '../ui';
import type { Paged } from '../ui';
import type { Shared } from '../types';

const TABS = ['all', 'blocked'] as const;

type Row = Contact & { event: string | null; events: number; spent: number; joined: string; blocked: boolean };
type Props = { tab: (typeof TABS)[number]; query: string; counts: Record<(typeof TABS)[number], number>; customers: Paged<Row>; locales: Record<string, string> };

function NewSheet({ locales, onClose }: { locales: Record<string, string>; onClose: () => void }) {
    const { t } = useText();
    const { site } = usePage<Shared>().props;
    const { data, setData, post, processing, errors } = useForm({ name: '', email: '', phone: '', locale: site.locale });

    return (
        <Sheet title={t('customers.add')} onClose={onClose}>
            <form
                className="fields narrow"
                onSubmit={(event) => {
                    event.preventDefault();
                    post('/customers');
                }}
            >
                <CustomerFields data={data} locales={locales} errors={errors} onChange={setData} />
                <div className="row"><button className="button primary" disabled={processing}>{t('common.save')}</button></div>
            </form>
        </Sheet>
    );
}

export default function Customers({ tab, query, counts, customers, locales }: Props) {
    const { t, format } = useText();
    const me = useMe();
    const [adding, setAdding] = useState(false);
    const params = (key: string) => new URLSearchParams({ tab: key, ...(query ? { q: query } : {}) });

    return (
        <Page
            title={t('modules.customers.name')}
            about={t('modules.customers.about')}
            action={
                <div className="row fit">
                    {me.may('special.export') && <a className="button" href={`/customers/export?${params(tab)}`}><Icon name="down" />{t('common.export')}</a>}
                    {me.may('customers.add') && <button type="button" className="button primary" onClick={() => setAdding(true)}><Icon name="plus" />{t('customers.add')}</button>}
                </div>
            }
            tabs={<Tabs current={tab} items={TABS.map((key) => ({ key, label: t(`customers.tabs.${key}`), count: counts[key], href: `/customers?${params(key)}` }))} />}
        >
            <Card className="fill" footer={<Pager page={customers} />}>
                <div className="tools">
                    <Search key={tab} url="/customers" tab={tab} query={query} label={t('customers.search')} />
                </div>
                <div className="list" style={{ '--columns': '1.2fr 1fr 1.4fr 1.5fr 1fr 80px 112px' } as CSSProperties}>
                    <div className="list-head">
                        <span>{t('orders.customer')}</span>
                        <span>{t('customers.phone')}</span>
                        <span>{t('customers.email')}</span>
                        <span>{t('orders.event')}</span>
                        <span>{t('customers.joined')}</span>
                        <span className="end">{t('customers.spent')}</span>
                        <span>{t('common.status')}</span>
                    </div>
                    {customers.rows.map((customer) => (
                        <Link key={customer.id} className="list-row" href={`/customers/${customer.id}`}>
                            <span className="main"><Avatar name={customer.name} /><span>{customer.name}</span></span>
                            <span className="quiet">{phoneText(customer.phone)}</span>
                            <span className="quiet">{customer.email}</span>
                            <span className="quiet">{customer.event ? customer.events > 1 ? t('customers.and_more', { name: customer.event, n: customer.events - 1 }) : customer.event : t('customers.no_events')}</span>
                            <span className="quiet">{format(customer.joined, { day: 'numeric', month: 'short', year: 'numeric' })}</span>
                            <b className="end">{money(customer.spent)}</b>
                            <State kind={customer.blocked ? 'bad' : 'ok'}>{t(customer.blocked ? 'customers.blocked' : 'customers.active')}</State>
                        </Link>
                    ))}
                    {customers.rows.length === 0 && <p className="nil">{t(query ? 'common.no_match' : tab === 'blocked' ? 'customers.none_blocked' : 'customers.none')}</p>}
                </div>
            </Card>
            {adding && <NewSheet locales={locales} onClose={() => setAdding(false)} />}
        </Page>
    );
}

Customers.layout = inShell;
