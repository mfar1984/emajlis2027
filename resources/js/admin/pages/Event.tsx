import { Album, CardTab, Details, Payment, RsvpTab, Seating } from '../event-tabs';
import type { AlbumData, CardData, DetailsData, EventHead, RsvpData, SeatingData } from '../event-tabs';
import { inShell, Page } from '../layout';
import { useText } from '../lib';
import { EventState } from '../sales';
import type { Contact, OrderRow } from '../sales';
import { Icon, Tabs } from '../ui';

const TABS = { details: 'pen', card: 'card', rsvp: 'check', album: 'cam', seating: 'plan', payment: 'pay' } as const;

type Props = { event: EventHead; customer: Contact } & (
    | { tab: 'details'; data: DetailsData }
    | { tab: 'card'; data: CardData }
    | { tab: 'rsvp'; data: RsvpData }
    | { tab: 'album'; data: AlbumData | null }
    | { tab: 'seating'; data: SeatingData }
    | { tab: 'payment'; data: { orders: OrderRow[] } | null }
);

export default function Event(props: Props) {
    const { t, format } = useText();
    const { event, customer, tab } = props;
    const about = [event.type, event.camera_only && t('events.camera_only'), event.at && format(event.at, { weekday: 'short', day: 'numeric', month: 'long', year: 'numeric' }), event.venue].filter(Boolean).join(', ');

    return (
        <Page
            title={event.name}
            about={about}
            back={{ href: '/events', label: t('modules.events.name') }}
            action={<EventState event={event} />}
            tabs={<Tabs current={tab} items={(Object.keys(TABS) as (keyof typeof TABS)[]).filter((key) => !event.camera_only || key === tab || !['card', 'rsvp', 'seating'].includes(key)).map((key) => ({ key, label: t(`events.tabs.${key}`), href: `/events/${event.id}?tab=${key}`, mark: <Icon name={TABS[key]} /> }))} />}
        >
            {props.tab === 'details' && <Details key={event.id} event={event} customer={customer} data={props.data} />}
            {props.tab === 'card' && <CardTab event={event} data={props.data} />}
            {props.tab === 'rsvp' && <RsvpTab event={event} data={props.data} />}
            {props.tab === 'album' && <Album event={event} data={props.data} />}
            {props.tab === 'seating' && <Seating event={event} data={props.data} />}
            {props.tab === 'payment' && <Payment event={event} data={props.data} />}
        </Page>
    );
}

Event.layout = inShell;
