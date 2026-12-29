import { Link } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import type { IconName } from './icons';
import { useText } from './lib';
import { Icon, State } from './ui';

/** Jumlah disimpan dalam sen. */
export const money = (sen: number) => `RM${(sen / 100).toLocaleString('en', { minimumFractionDigits: sen % 100 ? 2 : 0, maximumFractionDigits: 2 })}`;

/** 60123456789 menjadi 012-345 6789, dan nombor luar negara kekal dengan +. */
export const phoneText = (phone: string | null) => {
    if (!phone) return '';
    if (!phone.startsWith('60')) return `+${phone}`;

    const local = phone.slice(1);
    const area = /^0(1|8)/.test(local) ? 3 : 2;

    return `${local.slice(0, area)}-${local.slice(area, -4)} ${local.slice(-4)}`;
};

export type Contact = { id: number; name: string; email: string | null; phone: string | null; locale: string };
export type EventBrief = { id: number; name: string; type: string; mood: string; at: string | null; venue: string | null; thumb: string | null; plan: string | null; camera_only: boolean; active: boolean; camera: boolean };
export type OrderRow = { id: number; number: string; status: OrderStatus; customer: string; event: string; package: string | null; kind: string | null; plan: string | null; total: number; at: string };
export type OrderStatus = 'pending' | 'paid' | 'cancelled' | 'refunded';
export type PaymentStatus = 'pending' | 'done' | 'failed' | 'cancelled';
export type PaymentRow = {
    id: number; orderId: number; order: string; isRefund: boolean; provider: 'chip' | 'manual'; reference: string | null; status: PaymentStatus; amount: number;
    method: string | null; reason: string | null; detail: string | null; staff: string | null; isTest: boolean; at: string;
};

const ORDER_KIND = { pending: 'wait', paid: 'ok', cancelled: 'off', refunded: 'off' } as const;
const PAYMENT_KIND = { pending: 'wait', done: 'ok', failed: 'bad', cancelled: 'off' } as const;
const MOODS: Record<string, IconName> = { wedding: 'ring', engagement: 'ring', aqiqah: 'moon', graduation: 'cap', party: 'cake', corporate: 'build', gathering: 'glass' };

export const moodIcon = (mood: string): IconName => MOODS[mood] ?? 'cal';
export const packageIcon = (kind: string | null, plan: string | null): IconName => (plan === 'corporate' ? 'build' : kind === 'plan' ? 'cam' : kind === 'addon' ? 'plus' : 'card');

export function OrderState({ status }: { status: OrderStatus }) {
    const { t } = useText();

    return <State kind={ORDER_KIND[status]}>{t(`orders.status.${status}`)}</State>;
}

export function PaymentState({ payment }: { payment: PaymentRow }) {
    const { t } = useText();

    return <State kind={PAYMENT_KIND[payment.status]}>{t(`transactions.status.${payment.isRefund ? 'refund_' : ''}${payment.status}`)}</State>;
}

export const Tagged = ({ icon, children }: { icon: IconName; children: string }) => (
    <span className="tagged">
        <Icon name={icon} />
        <span>{children}</span>
    </span>
);

/** Kaedah CHIP tiba sebagai kod, contohnya fpx atau razer_tng. */
export function useMethod() {
    const { t } = useText();

    return (payment: PaymentRow) => {
        if (!payment.method) return payment.provider === 'chip' ? 'CHIP' : '';

        const name = t(`transactions.methods.${payment.method}`);

        return name.startsWith('transactions.') ? payment.method.replace(/_/g, ' ').toUpperCase() : name;
    };
}

export function useWhen() {
    const { t, format, dayKey, time } = useText();

    return (value: string) => {
        const today = new Date();
        const key = dayKey(value);
        const label = key === dayKey(today) ? t('common.today') : key === dayKey(new Date(today.getTime() - 86_400_000)) ? t('common.yesterday') : format(value, { day: 'numeric', month: 'short', year: key.slice(0, 4) === dayKey(today).slice(0, 4) ? undefined : 'numeric' });

        return `${label}, ${time(value)}`;
    };
}

/** own: dalam halaman pelanggan atau majlis itu sendiri. short: di Ringkasan. */
const COLUMNS = { full: '84px 1fr 1.4fr 1.3fr 1.2fr 80px 112px', own: '84px 1.4fr 1.3fr 80px 112px', short: '84px 1fr 1.4fr 72px 112px' };

export function OrderList({ orders, empty, brief }: { orders: OrderRow[]; empty: string; brief?: 'own' | 'short' }) {
    const { t } = useText();
    const when = useWhen();

    return (
        <div className="list" style={{ '--columns': COLUMNS[brief ?? 'full'] } as CSSProperties}>
            <div className="list-head">
                <span>{t('orders.number')}</span>
                {brief !== 'own' && <span>{t('orders.customer')}</span>}
                {!brief && <span>{t('orders.event')}</span>}
                <span>{t('orders.package')}</span>
                {brief !== 'short' && <span>{t('orders.time')}</span>}
                <span className="end">{t('orders.total')}</span>
                <span>{t('common.status')}</span>
            </div>
            {orders.map((order) => (
                <Link key={order.id} className="list-row" href={`/orders/${order.id}`}>
                    <span className="main"><span>{order.number}</span></span>
                    {brief !== 'own' && <span>{order.customer}</span>}
                    {!brief && <span className="quiet">{order.event}</span>}
                    <span className="quiet"><Tagged icon={packageIcon(order.kind, order.plan)}>{order.package ?? ''}</Tagged></span>
                    {brief !== 'short' && <span className="quiet">{when(order.at)}</span>}
                    <b className="end">{money(order.total)}</b>
                    <OrderState status={order.status} />
                </Link>
            ))}
            {orders.length === 0 && <p className="nil">{empty}</p>}
        </div>
    );
}

/** Berapa hari lagi, mengikut hari di Malaysia. */
export function useDaysTo() {
    const { dayKey } = useText();

    return (value: string) => Math.round((Date.parse(dayKey(value)) - Date.parse(dayKey(new Date()))) / 86_400_000);
}

export function EventState({ event }: { event: EventBrief }) {
    const { t } = useText();
    const daysTo = useDaysTo();

    if (!event.active) return <State kind="wait">{t('events.unpaid')}</State>;
    if (!event.at) return <State kind="wait">{t('events.undated')}</State>;

    // Kamera boleh terbuka selepas hari acara, jadi acara itu belum tamat.
    if (event.camera) return <State kind="ok">{t('events.camera_open')}</State>;

    const days = daysTo(event.at);

    if (days === 0) return <State kind="ok">{t('common.today')}</State>;
    if (days < 0) return <State kind="off">{t('events.ended')}</State>;

    return <State kind={days < 8 ? 'wait' : 'ok'}>{t(days === 1 ? 'events.tomorrow' : 'events.days', { n: days })}</State>;
}
