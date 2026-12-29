import { Link } from '@inertiajs/react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { OrderList } from '../sales';
import type { OrderRow } from '../sales';
import { Card, Icon, Pager, Search, Tabs } from '../ui';
import type { Paged } from '../ui';

const TABS = ['all', 'pending', 'paid', 'cancelled'] as const;

type Props = { tab: (typeof TABS)[number]; query: string; counts: Record<(typeof TABS)[number], number>; orders: Paged<OrderRow>; camera: boolean };

export default function Orders({ tab, query, counts, orders, camera }: Props) {
    const { t } = useText();
    const me = useMe();
    const params = (key: string) => new URLSearchParams({ tab: key, ...(query ? { q: query } : {}) });

    return (
        <Page
            title={t('modules.orders.name')}
            about={t('modules.orders.about')}
            action={
                <div className="row fit">
                    {me.may('special.export') && (
                        <a className="button" href={`/orders/export?${params(tab)}`}>
                            <Icon name="down" />
                            {t('common.export')}
                        </a>
                    )}
                    {me.may('orders.add') && camera && (
                        <Link className="button" href="/orders/create?plan=camera">
                            <Icon name="cam" />
                            {t('orders.add_camera')}
                        </Link>
                    )}
                    {me.may('orders.add') && (
                        <Link className="button primary" href="/orders/create">
                            <Icon name="plus" />
                            {t('orders.add')}
                        </Link>
                    )}
                </div>
            }
            tabs={<Tabs current={tab} items={TABS.map((key) => ({ key, label: t(`orders.tabs.${key}`), count: counts[key], href: `/orders?${params(key)}` }))} />}
        >
            <Card className="fill" footer={<Pager page={orders} />}>
                <div className="tools">
                    <Search key={tab} url="/orders" tab={tab} query={query} label={t('orders.search')} />
                </div>
                <OrderList orders={orders.rows} empty={t(query ? 'common.no_match' : 'orders.none')} />
            </Card>
        </Page>
    );
}

Orders.layout = inShell;
