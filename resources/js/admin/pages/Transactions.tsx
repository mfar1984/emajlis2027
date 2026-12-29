import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { CSSProperties } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { money, PaymentState, useMethod, useWhen } from '../sales';
import type { PaymentRow } from '../sales';
import { Card, Chip, Icon, Pager, Search, State, Tabs } from '../ui';
import type { Paged } from '../ui';

const TABS = ['payments', 'refunds', 'webhook'] as const;
const CALL_KIND = { done: 'ok', failed: 'bad', ignored: 'off' } as const;

type Call = { id: number; event: string; reference: string | null; orderId: number | null; order: string | null; status: keyof typeof CALL_KIND; attempts: number; error: string | null; at: string };
type Payment = PaymentRow & { customer: string };
type Props = { tab: (typeof TABS)[number]; query: string; counts: Record<(typeof TABS)[number], number>; rows: Paged<Payment | Call>; webhook: { connected: boolean; byHand: boolean; chip: boolean; url: string } };

function Payments({ rows, refunds, empty }: { rows: Payment[]; refunds: boolean; empty: string }) {
    const { t } = useText();
    const mayOpen = useMe().may('orders.view');
    const when = useWhen();
    const method = useMethod();

    return (
        <div className="list" style={{ '--columns': '1.3fr 1.3fr 1.4fr 1.2fr 80px 124px' } as CSSProperties}>
            <div className="list-head">
                <span>{t('transactions.reference')}</span>
                <span>{t('transactions.for')}</span>
                <span>{t(refunds ? 'transactions.reason' : 'transactions.method')}</span>
                <span>{t('orders.time')}</span>
                <span className="end">{t('orders.total')}</span>
                <span>{t('common.status')}</span>
            </div>
            {rows.map((payment) => {
                const cells = (
                    <>
                        <span className="main">
                            <span>{payment.reference ?? t(`transactions.${payment.provider}`)}</span>
                            {payment.isTest && <i className="tag">{t('transactions.test')}</i>}
                        </span>
                        <span>{payment.order}, {payment.customer}</span>
                        <span className="quiet">{refunds ? payment.reason : method(payment)}</span>
                        <span className="quiet">{when(payment.at)}</span>
                        <b className="end">{money(payment.amount)}</b>
                        <PaymentState payment={payment} />
                    </>
                );

                return mayOpen ? <Link key={payment.id} className="list-row" href={`/orders/${payment.orderId}`}>{cells}</Link> : <div key={payment.id} className="list-row">{cells}</div>;
            })}
            {rows.length === 0 && <p className="nil">{empty}</p>}
        </div>
    );
}

function Calls({ rows }: { rows: Call[] }) {
    const { t } = useText();
    const me = useMe();
    const when = useWhen();

    return (
        <div className="list" style={{ '--columns': '1.4fr 1fr 2fr 1.1fr 100px 124px' } as CSSProperties}>
            <div className="list-head">
                <span>{t('transactions.call')}</span>
                <span>{t('transactions.for')}</span>
                <span>{t('transactions.result')}</span>
                <span>{t('orders.time')}</span>
                <span />
                <span>{t('common.status')}</span>
            </div>
            {rows.map((call) => (
                <div key={call.id} className="list-row">
                    <span className="main"><span>{call.event}</span></span>
                    <span>{call.orderId ? me.may('orders.view') ? <Link className="link" href={`/orders/${call.orderId}`}>{call.order}</Link> : call.order : ''}</span>
                    <span className="quiet" title={call.error ?? undefined}>{call.error ?? t(call.status === 'ignored' ? 'transactions.ignored_about' : 'transactions.attempts', { n: call.attempts })}</span>
                    <span className="quiet">{when(call.at)}</span>
                    <span>
                        {call.status === 'failed' && me.may('orders.edit') && (
                            <button type="button" className="button" onClick={() => router.post(`/transactions/webhook/${call.id}/retry`, {}, { preserveScroll: true })}>
                                {t('transactions.retry')}
                            </button>
                        )}
                    </span>
                    <State kind={CALL_KIND[call.status]}>{t(`transactions.calls.${call.status}`)}</State>
                </div>
            ))}
            {rows.length === 0 && <p className="nil">{t('transactions.no_calls')}</p>}
        </div>
    );
}

export default function Transactions({ tab, query, counts, rows, webhook }: Props) {
    const { t } = useText();
    const me = useMe();
    const { errors } = usePage().props;
    const [busy, setBusy] = useState(false);
    const params = (key: string) => new URLSearchParams({ tab: key, ...(query ? { q: query } : {}) });

    return (
        <Page
            title={t('modules.transactions.name')}
            about={t('modules.transactions.about')}
            action={
                me.may('special.export') && tab !== 'webhook' && (
                    <a className="button" href={`/transactions/export?${params(tab)}`}>
                        <Icon name="down" />
                        {t('common.export')}
                    </a>
                )
            }
            tabs={<Tabs current={tab} items={TABS.map((key) => ({ key, label: t(`transactions.tabs.${key}`), count: key === 'webhook' ? counts[key] || undefined : counts[key], href: `/transactions?${params(key)}` }))} />}
        >
            {tab === 'webhook' && (
                <Card>
                    <div className="box banner">
                        <Chip icon="plug" tone={webhook.connected ? 'green' : 'warn'} />
                        <div>
                            <h2>{t(webhook.connected ? 'transactions.connected' : 'transactions.not_connected')}</h2>
                            <p className="note">{t(webhook.connected ? 'transactions.connected_about' : webhook.chip ? 'transactions.connect_about' : 'transactions.chip_first')}</p>
                            {errors.webhook && <p className="error">{errors.webhook}</p>}
                            {errors.call && <p className="error">{errors.call}</p>}
                        </div>
                        {me.may('integrations.edit') && !webhook.byHand && (webhook.chip ? (
                            <button type="button" className={`button ${webhook.connected ? '' : 'primary'}`} disabled={busy} onClick={() => router.post('/transactions/webhook', {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>
                                {t(webhook.connected ? 'transactions.reconnect' : 'transactions.connect')}
                            </button>
                        ) : (
                            <Link className="button" href="/integrations">{t('transactions.open_chip')}</Link>
                        ))}
                    </div>
                </Card>
            )}
            <Card className="fill" footer={<Pager page={rows} />}>
                {tab === 'webhook' ? (
                    <Calls rows={rows.rows as Call[]} />
                ) : (
                    <>
                        <div className="tools">
                            <Search key={tab} url="/transactions" tab={tab} query={query} label={t('transactions.search')} />
                        </div>
                        <Payments rows={rows.rows as Payment[]} refunds={tab === 'refunds'} empty={t(query ? 'common.no_match' : tab === 'refunds' ? 'transactions.no_refunds' : 'transactions.no_payments')} />
                    </>
                )}
            </Card>
        </Page>
    );
}

Transactions.layout = inShell;
