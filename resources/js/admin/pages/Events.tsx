import { Link } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { EventState, moodIcon, packageIcon, Tagged } from '../sales';
import type { EventBrief } from '../sales';
import { Card, Chip, Icon, Pager, Search, Tabs } from '../ui';
import type { Paged } from '../ui';

const TABS = ['today', 'upcoming', 'past'] as const;

type Row = EventBrief & { customer: string; guests: number; limit: number | null };
type Props = { tab: (typeof TABS)[number]; query: string; counts: Record<(typeof TABS)[number], number>; events: Paged<Row>; camera: boolean };

export default function Events({ tab, query, counts, events, camera }: Props) {
    const { t, format } = useText();
    const me = useMe();

    return (
        <Page
            title={t('modules.events.name')}
            about={t('modules.events.about')}
            action={
                <div className="row fit">
                    {me.may('orders.add') && camera && (
                        <Link className="button" href="/orders/create?plan=camera">
                            <Icon name="cam" />
                            {t('orders.add_camera')}
                        </Link>
                    )}
                    {me.may('events.add') && (
                        <Link className="button primary" href="/events/create">
                            <Icon name="plus" />
                            {t('events.add')}
                        </Link>
                    )}
                </div>
            }
            tabs={<Tabs current={tab} items={TABS.map((key) => ({ key, label: t(`events.lists.${key}`), count: counts[key], href: `/events?${new URLSearchParams({ tab: key, ...(query ? { q: query } : {}) })}` }))} />}
        >
            <Card className="fill" footer={<Pager page={events} />}>
                <div className="tools">
                    <Search key={tab} url="/events" tab={tab} query={query} label={t('events.search')} />
                </div>
                <div className="list" style={{ '--columns': '1.5fr 1fr 112px 1.4fr 1.1fr 130px 124px' } as CSSProperties}>
                    <div className="list-head">
                        <span>{t('orders.event')}</span>
                        <span>{t('events.type')}</span>
                        <span>{t('events.date')}</span>
                        <span>{t('events.venue')}</span>
                        <span>{t('orders.package')}</span>
                        <span>{t('events.guests')}</span>
                        <span>{t('common.status')}</span>
                    </div>
                    {events.rows.map((event) => (
                        <Link key={event.id} className="list-row" href={`/events/${event.id}`}>
                            <span className="main">
                                {event.thumb ? <img className="thumb" src={event.thumb} alt="" /> : <Chip icon={moodIcon(event.mood)} />}
                                <span className="twin"><b>{event.name}</b><small>{event.customer}</small></span>
                            </span>
                            <span className="quiet"><Tagged icon={moodIcon(event.mood)}>{event.type}</Tagged></span>
                            <span className="quiet">{event.at ? format(event.at, { day: 'numeric', month: 'short', year: 'numeric' }) : t('orders.no_date')}</span>
                            <span className="quiet">{event.venue}</span>
                            <span className="quiet"><Tagged icon={packageIcon(event.plan ? 'plan' : 'card', event.plan)}>{t(event.plan ? `orders.plans.${event.plan}` : 'events.card_only')}</Tagged></span>
                            <span className="guests">
                                {event.limit !== null && <i><i style={{ width: `${Math.min(100, (event.guests / event.limit) * 100)}%` }} /></i>}
                                {event.guests}{event.limit !== null && `/${event.limit}`}
                            </span>
                            <EventState event={event} />
                        </Link>
                    ))}
                    {events.rows.length === 0 && <p className="nil">{t(query ? 'common.no_match' : `events.none_${tab}`)}</p>}
                </div>
            </Card>
        </Page>
    );
}

Events.layout = inShell;
