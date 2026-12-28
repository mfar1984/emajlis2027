import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { inShell, Page } from '../layout';
import { useText } from '../lib';
import { EventFields, Finder, PersonLine } from '../people';
import type { EventType, Person } from '../people';
import { Card, Icon } from '../ui';

type Props = { customer: Person | null; order: { id: number; number: string; left: number } | null; types: EventType[] };

export default function EventForm({ customer, order, types }: Props) {
    const { t } = useText();
    const [person, setPerson] = useState(customer);
    const { data, setData, transform, post, processing, errors: raw } = useForm({ name: '', type: types[0].key, date: '', time: '11:00', venue: '' });
    const errors = raw as Record<string, string | undefined>;

    transform((values) => ({ ...values, customer_id: person?.id ?? null, order_id: order?.id ?? null }));

    return (
        <Page title={t('events.add')} about={t(order ? 'events.add_covered' : 'events.add_about', { number: order?.number ?? '' })} back={{ href: '/events', label: t('modules.events.name') }}>
            <form
                style={{ display: 'contents' }}
                onSubmit={(event) => {
                    event.preventDefault();
                    post('/events');
                }}
            >
                {errors.order_id && <p className="alert"><Icon name="alert" />{errors.order_id}</p>}
                <Card title={t('orders.customer')} icon="user">
                    <div className="box fields">
                        {person ? <PersonLine person={person} onChange={order ? undefined : () => setPerson(null)} /> : <Finder url="/events/customers" onPick={setPerson} />}
                        {errors.customer_id && <p className="error">{errors.customer_id}</p>}
                    </div>
                </Card>
                <Card title={t('orders.event')} icon="ring">
                    <div className="box">
                        <EventFields data={data} types={types} errors={errors} onChange={setData} />
                    </div>
                </Card>
                <div className="savebar">
                    <Link className="button" href="/events">{t('common.cancel')}</Link>
                    <button className="button primary" disabled={processing || !person}>{t('common.save')}</button>
                </div>
            </form>
        </Page>
    );
}

EventForm.layout = inShell;
