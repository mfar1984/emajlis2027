import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { IconName } from '../icons';
import { inShell, Page } from '../layout';
import { useText } from '../lib';
import { iconOf, toneOf, useLogText } from '../logs';
import { EventState, moodIcon, money, OrderList, packageIcon } from '../sales';
import type { EventBrief, OrderRow } from '../sales';
import type { LogRow } from '../types';
import { Avatar, Card, Chip, Icon, State } from '../ui';
import type { Tone } from '../ui';

type Day = { date: string; now: number; before: number };
type Step = { key: string; done: boolean; link: string };

type Props = {
    sales: Day[] | null;
    packages: { key: string; count: number; total: number }[] | null;
    orders: { paid: number; pending: number; cancelled: number; owed: number; waiting: number; latest: OrderRow[] } | null;
    events: { today: number; month: number; later: number; next: EventBrief[] } | null;
    tickets: { new: number; replied: number; resolved: number; oldest: string | null } | null;
    cards: { total: number; min: number | null; max: number | null; themes: number[] } | null;
    attention: { webhooks: number; signins: number; connections: { failed: string[]; old: string[] } };
    staff: { id: number; name: string; role: string; seen: string }[] | null;
    activity: LogRow[] | null;
    security: LogRow[] | null;
    setup: Step[] | null;
};

const sum = (values: number[]) => values.reduce((total, value) => total + value, 0);

function Kpi({ icon, tone, label, value, about, meter, href }: {
    icon: IconName;
    tone: Tone;
    label: string;
    value: ReactNode;
    about: string;
    meter: { size: number; tone: string }[];
    href?: string;
}) {
    const content = (
        <>
            <span>
                <Chip icon={icon} tone={tone} />
                {label}
            </span>
            <b>{value}</b>
            <small>{about}</small>
            <span className="meter" aria-hidden="true">
                {(sum(meter.map((part) => part.size)) ? meter : [{ size: 1, tone: '' }]).filter((part) => part.size > 0).map((part, index) => (
                    <i key={index} className={part.tone} style={{ flex: part.size }} />
                ))}
            </span>
        </>
    );

    return href ? (
        <Link className="card kpi" href={href}>
            {content}
        </Link>
    ) : (
        <div className="card kpi">{content}</div>
    );
}

/** Langkah paksi yang bulat, dalam ringgit: 1, 2 atau 5 darab gandaan sepuluh. */
function stepFor(highest: number) {
    const raw = Math.max(highest / 100, 40) / 4;
    const base = 10 ** Math.floor(Math.log10(raw));

    return ([1, 2, 2.5, 5].find((size) => size * base >= raw) ?? 10) * base * 100;
}

function Sales({ days }: { days: Day[] }) {
    const { t, format } = useText();
    const step = stepFor(Math.max(...days.map((day) => Math.max(day.now, day.before))));
    const top = step * 4;

    return (
        <Card
            title={t('overview.daily')}
            icon="chart"
            aside={
                <span className="legend">
                    <span><i className="sale-fill" />{t('overview.this_period')}</span>
                    <span><i className="was" />{t('overview.before')}</span>
                </span>
            }
        >
            <div className="plot money">
                <div className="grid" aria-hidden="true">
                    {[4, 3, 2, 1, 0].map((line) => (
                        <span key={line} style={{ bottom: `${line * 25}%` }}>{money(step * line)}</span>
                    ))}
                </div>
                <div className="columns">
                    {days.map((day) => {
                        const name = format(`${day.date}T12:00:00+08:00`, { day: 'numeric', month: 'long' });
                        const words = [`${t('overview.this_period')}: ${money(day.now)}`, `${t('overview.before')}: ${money(day.before)}`];

                        return (
                            <div key={day.date} className="column" tabIndex={0} role="img" aria-label={`${name}. ${words.join(', ')}`}>
                                <i className="sale-fill" data-zero={!day.now} style={{ height: `${(day.now / top) * 100}%` }} />
                                {day.before > 0 && <u style={{ bottom: `${(day.before / top) * 100}%` }} />}
                                <span>{Number(day.date.slice(8))}</span>
                                <div className="tip">
                                    <b>{name}</b>
                                    {words.map((word) => <em key={word}>{word}</em>)}
                                </div>
                            </div>
                        );
                    })}
                </div>
            </div>
        </Card>
    );
}

function Packages({ packages }: { packages: NonNullable<Props['packages']> }) {
    const { t } = useText();
    const count = sum(packages.map((item) => item.count));
    const total = sum(packages.map((item) => item.total));
    const highest = Math.max(1, ...packages.map((item) => item.total));

    return (
        <Card
            title={t('overview.packages')}
            icon="tag"
            footer={count > 0 && <><span>{t('overview.sold', { n: count })}</span><span>{t('overview.average', { total: money(Math.round(total / count / 100) * 100) })}</span></>}
        >
            {count > 0 ? (
                <div className="shares">
                    {packages.map((item) => (
                        <div key={item.key}>
                            <Chip icon={packageIcon(item.key === 'card' ? 'card' : 'plan', item.key)} />
                            <span><b>{t(item.key === 'card' ? 'events.card_only' : `orders.plans.${item.key}`)}</b><small>{t('overview.sold', { n: item.count })}</small></span>
                            <b>{money(item.total)}</b>
                            <span className="bar-line" aria-hidden="true"><i style={{ width: `${(item.total / highest) * 100}%` }} /></span>
                        </div>
                    ))}
                </div>
            ) : (
                <p className="nil">{t('overview.no_sales')}</p>
            )}
        </Card>
    );
}

function LogCard({ title, icon, logs, href }: { title: string; icon: IconName; logs: LogRow[]; href: string }) {
    const { t, ago } = useText();
    const { actor, sentence } = useLogText();

    return (
        <Card title={title} icon={icon} aside={<Link className="link" href={href}>{t('common.view_all')}</Link>}>
            {logs.length ? (
                <div className="lines">
                    {logs.map((log) => (
                        <div key={log.id}>
                            <Chip icon={iconOf(log)} tone={toneOf(log)} />
                            <span className="words">
                                <b>{actor(log)}</b>
                                <small>{sentence(log)}</small>
                            </span>
                            <time dateTime={log.at}>{ago(log.at)}</time>
                        </div>
                    ))}
                </div>
            ) : (
                <p className="nil">{t('overview.no_activity')}</p>
            )}
        </Card>
    );
}

type Alert = { icon: IconName; tone: Tone; title: string; about: string; href: string };

function useAlerts({ tickets, orders, attention }: Props): Alert[] {
    const { t, ago } = useText();
    const names = (services: string[]) => services.map((service) => t(`integrations.tabs.${service}`)).join(', ');
    const alerts: (Alert | false | null)[] = [
        tickets && tickets.new > 0 && { icon: 'tick', tone: 'red', title: t('overview.alerts.tickets', { n: tickets.new }), about: t('overview.alerts.tickets_about', { time: ago(tickets.oldest) }), href: '/tickets' },
        attention.webhooks > 0 && { icon: 'alert', tone: 'red', title: t('overview.alerts.webhooks', { n: attention.webhooks }), about: t('overview.alerts.webhooks_about'), href: '/transactions?tab=webhook' },
        attention.signins > 0 && { icon: 'shield', tone: 'red', title: t('overview.alerts.signins', { n: attention.signins }), about: t('overview.alerts.signins_about'), href: '/logs?tab=security' },
        attention.connections.failed.length > 0 && { icon: 'plug', tone: 'red', title: t('overview.alerts.connections', { names: names(attention.connections.failed) }), about: t('overview.alerts.connections_about'), href: `/integrations?tab=${attention.connections.failed[0]}` },
        attention.connections.old.length > 0 && { icon: 'lock', tone: 'warn', title: t('overview.alerts.old_keys', { names: names(attention.connections.old) }), about: t('overview.alerts.old_keys_about'), href: '/settings?tab=keys' },
        orders && orders.waiting > 0 && { icon: 'cart', tone: 'warn', title: t('overview.alerts.orders', { n: orders.waiting }), about: t('overview.alerts.orders_about', { total: money(orders.owed) }), href: '/orders?tab=pending' },
    ];

    return alerts.filter((alert) => !!alert);
}

export default function Overview(props: Props) {
    const { sales, packages, orders, events, tickets, cards, staff, activity, security, setup } = props;
    const { t, format, ago } = useText();
    const alerts = useAlerts(props);
    const now = sales ? sum(sales.map((day) => day.now)) : 0;
    const before = sales ? sum(sales.map((day) => day.before)) : 0;
    const watching = Boolean(orders || tickets || sales || activity || alerts.length);
    const left = setup?.filter((step) => !step.done).length ?? 0;
    const empty = !watching && !events && !staff;

    return (
        <Page title={t('modules.overview.name')} about={format(new Date(), { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}>
            <div className="kpis">
                {sales && <Kpi icon="chart" tone="accent" label={t('overview.sales')} value={money(now)} about={t('overview.sales_about', { total: money(before) })} href="/transactions" meter={[{ size: now, tone: 'a1' }, { size: before, tone: '' }]} />}
                {orders && <Kpi icon="pay" tone="warn" label={t('overview.owed')} value={money(orders.owed)} about={t('overview.owed_about', { n: orders.waiting })} href="/orders?tab=pending" meter={[{ size: orders.paid, tone: 'green' }, { size: orders.pending, tone: 'warn' }, { size: orders.cancelled, tone: 'red' }]} />}
                {events && <Kpi icon="cal" tone="blue" label={t('overview.events')} value={events.today + events.month} about={t('overview.events_about', { n: events.today })} href="/events" meter={[{ size: events.today, tone: 'green' }, { size: events.month, tone: 'a2' }, { size: events.later, tone: '' }]} />}
                {tickets && <Kpi icon="tick" tone={tickets.new ? 'red' : 'green'} label={t('overview.tickets')} value={tickets.new} about={tickets.oldest ? t('overview.alerts.tickets_about', { time: ago(tickets.oldest) }) : t('tickets.none.new')} href="/tickets" meter={[{ size: tickets.new, tone: 'red' }, { size: tickets.replied, tone: 'warn' }, { size: tickets.resolved, tone: 'green' }]} />}
                {cards && !(sales && orders && events && tickets) && <Kpi icon="card" tone="accent" label={t('overview.cards')} value={cards.total} about={cards.total ? t('overview.cards_about', { min: cards.min ?? 0, max: cards.max ?? 0 }) : t('common.nothing')} href="/cards" meter={cards.themes.map((size, index) => ({ size, tone: `a${(index % 3) + 1}` }))} />}
            </div>

            {!empty && (
                <div className="dash wide">
                    {sales && <Sales days={sales} />}
                    {watching && (
                        <Card title={t('overview.attention')} icon="bell" aside={alerts.length > 0 && <span className="tag">{alerts.length}</span>}>
                            {alerts.length ? (
                                <div className="lines">
                                    {alerts.map((alert) => (
                                        <Link key={alert.href} href={alert.href}>
                                            <Chip icon={alert.icon} tone={alert.tone} />
                                            <span className="words"><b>{alert.title}</b><small>{alert.about}</small></span>
                                            <Icon name="go" />
                                        </Link>
                                    ))}
                                </div>
                            ) : (
                                <p className="nil">{t('overview.all_clear')}</p>
                            )}
                        </Card>
                    )}
                    {orders && (
                        <Card title={t('overview.latest_orders')} icon="cart" aside={<Link className="link" href="/orders">{t('common.view_all')}</Link>}>
                            <OrderList brief="short" orders={orders.latest} empty={t('orders.none')} />
                        </Card>
                    )}
                    {packages && <Packages packages={packages} />}
                    {events && (
                        <Card title={t('overview.next_events')} icon="ring" aside={<Link className="link" href="/events?tab=upcoming">{t('common.view_all')}</Link>}>
                            <div className="lines">
                                {events.next.map((event) => (
                                    <Link key={event.id} href={`/events/${event.id}`}>
                                        {event.thumb ? <img className="thumb" src={event.thumb} alt="" /> : <Chip icon={moodIcon(event.mood)} />}
                                        <span className="words"><b>{event.name}</b><small>{[event.type, event.at && format(event.at, { weekday: 'long', day: 'numeric', month: 'long' }), event.venue].filter(Boolean).join(', ')}</small></span>
                                        <EventState event={event} />
                                    </Link>
                                ))}
                                {events.next.length === 0 && <p className="nil">{t('events.none_upcoming')}</p>}
                            </div>
                        </Card>
                    )}
                    {setup && left > 0 && (
                        <Card title={t('overview.checklist')} icon="tick" aside={<span className="tag">{t('overview.steps_left', { done: setup.length - left, total: setup.length })}</span>}>
                            <div className="lines">
                                {setup.map((step) => (
                                    <Link key={step.key} href={`/${step.link}`}>
                                        <span className="words">
                                            <b>{t(`overview.steps.${step.key}.name`)}</b>
                                            {!step.done && <small>{t(`overview.steps.${step.key}.todo`)}</small>}
                                        </span>
                                        {step.done && <State kind="ok">{t('overview.done')}</State>}
                                        {!step.done && <Icon name="go" />}
                                    </Link>
                                ))}
                            </div>
                        </Card>
                    )}
                    {activity && <LogCard title={t('overview.activity')} icon="pen" logs={activity} href="/logs" />}
                    {staff && (
                        <Card title={t('overview.online')} icon="user" aside={<Link className="link" href="/users">{t('common.view_all')}</Link>}>
                            <Recent people={staff} />
                        </Card>
                    )}
                    {security && <LogCard title={t('overview.security')} icon="shield" logs={security} href="/logs?tab=security" />}
                </div>
            )}

            {empty && (
                <Card className="fill">
                    <div className="soon" style={{ flex: 1 }}>
                        <Chip icon="home" tone="accent" />
                        <p>{t('overview.welcome')}</p>
                    </div>
                </Card>
            )}
        </Page>
    );
}

function Recent({ people }: { people: NonNullable<Props['staff']> }) {
    const { ago } = useText();

    return (
        <div className="lines">
            {people.map((person) => (
                <div key={person.id}>
                    <Avatar name={person.name} />
                    <span className="words">
                        <b>{person.name}</b>
                        <small>{person.role}</small>
                    </span>
                    <time dateTime={person.seen}>{ago(person.seen)}</time>
                </div>
            ))}
        </div>
    );
}

Overview.layout = inShell;
