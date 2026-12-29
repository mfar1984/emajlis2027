import { useEffect, useState } from 'react';
import { useText } from './lib';
import { phoneText } from './sales';
import type { Contact, EventBrief } from './sales';
import type { PrivateLink } from './types';
import { Avatar, Field, Icon, Select, Sheet } from './ui';

export type NewCustomer = { name: string; email: string; phone: string; locale: string };
export type NewEvent = { name: string; type: string; type_name: string; date: string; time: string; venue: string };
export type EventType = { key: string; name: string; mood: string };

export type OwnEvent = EventBrief & { card: string | null };
export type Person = Contact & { events: OwnEvent[] };

type Errors = Record<string, string | undefined>;

export function CustomerFields({ data, locales, errors, prefix = '', disabled, onChange }: { data: NewCustomer; locales: Record<string, string>; errors: Errors; prefix?: string; disabled?: boolean; onChange: (data: NewCustomer) => void }) {
    const { t } = useText();

    return (
        <div className="fields columns-2">
            <Field label={t('customers.name')} required maxLength={80} disabled={disabled} value={data.name} error={errors[`${prefix}name`]} onChange={(event) => onChange({ ...data, name: event.target.value })} />
            <Field label={t('customers.phone')} type="tel" disabled={disabled} placeholder="012-345 6789" value={data.phone} error={errors[`${prefix}phone`]} onChange={(event) => onChange({ ...data, phone: event.target.value })} />
            <Field label={t('customers.email')} type="email" disabled={disabled} hint={t('customers.email_hint')} value={data.email} error={errors[`${prefix}email`]} onChange={(event) => onChange({ ...data, email: event.target.value })} />
            <Select label={t('customers.locale')} value={data.locale} disabled={disabled} error={errors[`${prefix}locale`]} onChange={(value) => onChange({ ...data, locale: value })}>
                {Object.entries(locales).map(([key, name]) => <option key={key} value={key}>{name}</option>)}
            </Select>
        </div>
    );
}

export function EventFields({ data, types, errors, prefix = '', disabled, dated, onChange }: { data: NewEvent; types: EventType[]; errors: Errors; prefix?: string; disabled?: boolean; dated?: boolean; onChange: (data: NewEvent) => void }) {
    const { t } = useText();

    return (
        <div className="fields columns-2">
            <Field label={t('events.name')} required maxLength={120} disabled={disabled} placeholder={t('events.name_example')} value={data.name} error={errors[`${prefix}name`]} onChange={(event) => onChange({ ...data, name: event.target.value })} />
            <Select label={t('events.type')} value={data.type} disabled={disabled} error={errors[`${prefix}type`]} onChange={(value) => onChange({ ...data, type: value })}>
                {types.map((type) => <option key={type.key} value={type.key}>{type.name}</option>)}
            </Select>
            {data.type === 'lain' && (
                <div className="whole">
                    <Field label={t('events.type_name')} required maxLength={40} disabled={disabled} placeholder={t('events.type_example')} value={data.type_name} error={errors[`${prefix}type_name`]} onChange={(event) => onChange({ ...data, type_name: event.target.value })} />
                </div>
            )}
            <Field label={t('events.date')} type="date" required={dated} disabled={disabled} value={data.date} error={errors[`${prefix}date`]} onChange={(event) => onChange({ ...data, date: event.target.value })} />
            <Field label={t('events.time')} type="time" disabled={disabled} value={data.time} error={errors[`${prefix}time`]} onChange={(event) => onChange({ ...data, time: event.target.value })} />
            <div className="whole">
                <Field label={t('events.venue')} maxLength={200} disabled={disabled} value={data.venue} error={errors[`${prefix}venue`]} onChange={(event) => onChange({ ...data, venue: event.target.value })} />
            </div>
        </div>
    );
}

/** Cari pelanggan sedia ada, supaya seorang pelanggan tidak didaftarkan dua kali. */
export function Finder({ url, onPick }: { url: string; onPick: (person: Person) => void }) {
    const { t } = useText();
    const [text, setText] = useState('');
    const [found, setFound] = useState<Person[] | null>(null);

    useEffect(() => {
        const query = text.trim();

        if (query.length < 2) {
            setFound(null);

            return;
        }

        const abort = new AbortController();
        const wait = setTimeout(() => {
            fetch(`${url}?q=${encodeURIComponent(query)}`, { signal: abort.signal, headers: { Accept: 'application/json' } })
                .then((reply) => (reply.ok ? reply.json() : []))
                .then(setFound, () => undefined);
        }, 250);

        return () => {
            clearTimeout(wait);
            abort.abort();
        };
    }, [text, url]);

    return (
        <>
            <input className="text" type="search" value={text} placeholder={t('orders.find_customer')} aria-label={t('orders.find_customer')} onChange={(event) => setText(event.target.value)} onKeyDown={(event) => event.key === 'Enter' && event.preventDefault()} />
            {found && (
                <div className="picks">
                    {found.map((person) => (
                        <button key={person.id} type="button" onClick={() => onPick(person)}>
                            <Avatar name={person.name} />
                            <span className="twin"><b>{person.name}</b><small>{[phoneText(person.phone), person.email].filter(Boolean).join(', ')}</small></span>
                        </button>
                    ))}
                    {found.length === 0 && <p className="note">{t('orders.not_found')}</p>}
                </div>
            )}
        </>
    );
}

export function PersonLine({ person, onChange }: { person: Contact; onChange?: () => void }) {
    const { t } = useText();

    return (
        <div className="picked">
            <Avatar name={person.name} />
            <span className="twin"><b>{person.name}</b><small>{[phoneText(person.phone), person.email].filter(Boolean).join(', ')}</small></span>
            {onChange && <button type="button" className="button" onClick={onChange}>{t('orders.change')}</button>}
        </div>
    );
}

/** Pautan kata laluan staf atau pelanggan. Dipaparkan sekali sahaja. */
export function LinkSheet({ link, onClose }: { link: PrivateLink; onClose: () => void }) {
    const { t } = useText();
    const [copied, setCopied] = useState(false);

    // Papan keratan hanya wujud pada HTTPS dan localhost. Tanpanya, pautan masih boleh dipilih dan disalin sendiri.
    const copy = () => navigator.clipboard?.writeText(link.url).then(() => setCopied(true), () => setCopied(false));

    return (
        <Sheet title={t('staff.link_title', { name: link.name })} onClose={onClose}>
            <p>{t(link.sent ? 'staff.link_sent' : link.mail ? 'staff.link_failed' : 'staff.link_send')}</p>
            <p className="private">{link.url}</p>
            <div className="row">
                {'clipboard' in navigator && (
                    <button type="button" className="button primary" onClick={copy}>
                        <Icon name={copied ? 'check' : 'copy'} />
                        {t(copied ? 'staff.copied' : 'staff.copy')}
                    </button>
                )}
            </div>
            <p className="after">{t('staff.link_once')}</p>
        </Sheet>
    );
}
