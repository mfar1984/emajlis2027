import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { useText } from './lib';
import { money } from './sales';
import { Field, Icon, Sheet, State } from './ui';

export type TestPayment = {
    open: boolean;
    amount: number;
    isTest: boolean;
    status: 'pending' | 'done' | 'failed' | 'cancelled';
    method: string | null;
    detail: string | null;
    webhook: 'off' | 'received' | 'waiting' | 'missing';
    url: string | null;
    at: string;
};

const STATUS_KIND = { pending: 'wait', done: 'ok', failed: 'bad', cancelled: 'off' } as const;
const WEBHOOK_KIND = { off: 'bad', received: 'ok', waiting: 'wait', missing: 'bad' } as const;

const EVERY = 4_000;
const TIMES = 45;

const refresh = () => router.reload({ only: ['payment'] });

/* Keputusan dalam popup. Selagi ada yang ditunggu, ia menyemak sendiri. */
function Result({ payment, may, onAgain }: { payment: TestPayment; may: boolean; onAgain: () => void }) {
    const { t } = useText();
    const waiting = payment.status === 'pending' || (payment.status === 'done' && payment.webhook === 'waiting');

    useEffect(() => {
        if (!waiting) return;

        let left = TIMES;
        const timer = window.setInterval(() => (left-- > 0 ? refresh() : window.clearInterval(timer)), EVERY);

        return () => window.clearInterval(timer);
    }, [waiting]);

    return (
        <>
            <div className="outcome" role="status">
                <div>
                    <State kind={payment.isTest ? 'ok' : 'wait'}>{t(`integrations.payment.${payment.isTest ? 'test_key' : 'live_key'}`)}</State>
                    <small>{t(`integrations.payment.${payment.isTest ? 'test_about' : 'live_about'}`)}</small>
                </div>
                <div>
                    <State kind={STATUS_KIND[payment.status]}>{t(`integrations.payment.status.${payment.status}`)}</State>
                    <small>{[money(payment.amount), payment.method?.toUpperCase(), payment.detail].filter(Boolean).join(', ')}</small>
                </div>
                {payment.status === 'done' && (
                    <div>
                        <State kind={WEBHOOK_KIND[payment.webhook]}>{t(`integrations.payment.webhook.${payment.webhook}`)}</State>
                        <small>{t(`integrations.payment.webhook_about.${payment.webhook}`)}</small>
                    </div>
                )}
            </div>
            <div className="row">
                {payment.status === 'pending' && payment.url && (
                    <a className="button primary" href={payment.url}>
                        <Icon name="pay" />
                        {t(`integrations.payment.${payment.isTest ? 'pay' : 'pay_live'}`, { amount: money(payment.amount) })}
                    </a>
                )}
                {(waiting || (payment.status === 'done' && payment.webhook === 'missing')) && <button type="button" className="button" onClick={refresh}>{t('integrations.payment.check')}</button>}
                {!waiting && may && <button type="button" className="button" onClick={onAgain}>{t('integrations.payment.again')}</button>}
            </div>
        </>
    );
}

function Amount({ onCancel, onDone }: { onCancel: () => void; onDone: () => void }) {
    const { t } = useText();
    const { data, setData, post, processing, errors } = useForm({ amount: '1.00' });
    const failed = (errors as Record<string, string>).payment;

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                post('/integrations/chip/payment', { preserveScroll: true, preserveState: true, onSuccess: onDone });
            }}
        >
            <p style={{ marginBottom: 16 }}>{t('integrations.payment.intro')}</p>
            <Field label={t('integrations.payment.amount')} inputMode="decimal" autoComplete="off" required value={data.amount} error={errors.amount} hint={t('integrations.payment.amount_hint')} onChange={(event) => setData('amount', event.target.value.replace(',', '.'))} />
            {failed && <p className="alert" role="alert" style={{ marginTop: 14, color: 'inherit' }}>{failed}</p>}
            <div className="row after">
                <button className="button primary" disabled={processing}>{t(processing ? 'integrations.payment.creating' : 'integrations.payment.create')}</button>
                <button type="button" className="button" onClick={onCancel}>{t('common.cancel')}</button>
            </div>
        </form>
    );
}

export function PaymentTest({ payment, may }: { payment: TestPayment | null; may: boolean }) {
    const { t, day, time } = useText();
    const [asking, setAsking] = useState(false);
    const shown = asking || Boolean(payment?.open);

    const close = () => {
        setAsking(false);

        // Tanpa ini, memuat semula halaman membuka semula popup yang sudah ditutup.
        if (payment?.open) router.get('/integrations?tab=chip', {}, { replace: true, preserveScroll: true, preserveState: true });
    };

    return (
        <>
            {payment && (
                <div className="reply">
                    <small>{t('integrations.payment.last')}</small>
                    {money(payment.amount)}, {t(`integrations.payment.${payment.isTest ? 'test_key' : 'live_key'}`)}, {t(`integrations.payment.status.${payment.status}`)}
                    <small style={{ margin: '8px 0 0' }}>{`${day(payment.at)}, ${time(payment.at)}`}</small>
                </div>
            )}
            {may && (
                <div className="row" style={{ marginBottom: 10 }}>
                    <button type="button" className="button primary" onClick={() => setAsking(true)}>
                        <Icon name="pay" />
                        {t('integrations.payment.button')}
                    </button>
                </div>
            )}
            {shown && (
                <Sheet popup title={t('integrations.payment.title')} onClose={close}>
                    {asking || !payment ? <Amount onCancel={close} onDone={() => setAsking(false)} /> : <Result payment={payment} may={may} onAgain={() => setAsking(true)} />}
                </Sheet>
            )}
        </>
    );
}
