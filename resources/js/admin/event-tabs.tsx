import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import type { CSSProperties } from 'react';
import { FloorEditor, FloorSketch, tableName } from './floor';
import type { FloorDefaults, FloorItem, Table } from './floor';
import type { IconName } from './icons';
import { CameraCard, CardDetails, EventImage, Gift, HoursCard, Programme, RightsCard, useSettings } from './event-settings';
import type { CameraData, CardText, Hours, Rights } from './event-settings';
import { useMe, useText } from './lib';
import { EventFields } from './people';
import type { EventType, NewEvent } from './people';
import { OrderList, phoneText, Tagged, useWhen } from './sales';
import type { Contact, EventBrief, OrderRow } from './sales';
import { Card, Chip, Field, Icon, Pager, Select, Sheet, State, Switch, TextArea } from './ui';
import type { Paged, Tone } from './ui';

export type EventHead = EventBrief & { card: string | null };

type Reply = 'yes' | 'maybe' | 'no' | 'wait';
/** Seorang tetamu dan kerusinya. Kerusi dikira dari 0. */
export type Place = { name: string; table: string | null; seat: number | null };
export type Party = { id: number; name: string; phone: string | null; reply: Reply; pax: number; members: string[]; wish: string | null; people: Place[]; tableName: string | null };

const REPLY_KIND = { yes: 'ok', maybe: 'wait', no: 'off', wait: 'wait' } as const;

/* Butiran */
export type DetailsData = {
    values: NewEvent & { guest_limit: number | null; open_max: number };
    types: EventType[];
    rights: Rights;
    camera: CameraData | null;
    hours: Hours | null;
    album: AlbumPeriod | null;
    deletable: boolean;
};

type AlbumPeriod = {
    first: string | null; until: string | null; keep: boolean; on: boolean; any: boolean; grace: number;
    keptUntil: string | null; warnedAt: string | null; lastWarnedAt: string | null; deletedAt: string | null;
    obstacle: 'mail' | 'email' | 'unverified' | 'blocked' | null;
};

const LONG = { day: 'numeric', month: 'long', year: 'numeric' } as const;

/** Bila album tamat, bila gambarnya dipadam, dan sama ada tuan rumah sudah diberi amaran. */
function AlbumPeriodCard({ event, album }: { event: EventHead; album: AlbumPeriod }) {
    const { t, format } = useText();
    const me = useMe();
    const [open, setOpen] = useState(false);
    const { data, setData, put, processing, errors } = useForm({ until: album.until, keep: album.keep });
    const gone = album.deletedAt !== null && !album.any;
    const deletes = album.on && !album.keep && album.until !== null;
    const kept = gone ? t('events.album_deleted', { date: format(album.deletedAt!, LONG) })
        : !deletes ? t('events.album_no_end')
        : album.keptUntil ? format(album.keptUntil, LONG)
        : t('events.album_waiting', { n: album.grace });
    const notes = [
        album.warnedAt && t('events.album_warned', { date: format(album.warnedAt, LONG) }),
        album.lastWarnedAt && t('events.album_last_warned', { date: format(album.lastWarnedAt, LONG) }),
        deletes && album.any && album.obstacle && (album.obstacle !== 'mail' || !album.lastWarnedAt) && t(`events.album_obstacle.${album.obstacle}`),
    ].filter(Boolean);

    return (
        <Card title={t('events.album_period')} icon="cam">
            <div className="lines">
                <div><Chip icon="cal" /><span className="words"><small>{t('events.album_open')}</small><b>{album.until ? format(album.until, LONG) : t('events.undated')}</b></span></div>
                <div><Chip icon="trash" /><span className="words"><small>{t('events.album_kept')}</small><b style={{ whiteSpace: 'normal' }}>{kept}</b></span></div>
            </div>
            {(notes.length > 0 || me.may('events.edit')) && (
                <div className="box divided">
                    {notes.map((note) => <p key={String(note)} className="note">{note}</p>)}
                    {me.may('events.edit') && !gone && <button type="button" className="button" onClick={() => setOpen(true)}>{t('events.album_change')}</button>}
                </div>
            )}
            {open && (
                <Sheet title={t('events.album_period')} onClose={() => setOpen(false)}>
                    <p>{t('events.album_change_about')}</p>
                    <form
                        className="fields"
                        onSubmit={(submit) => {
                            submit.preventDefault();
                            put(`/events/${event.id}/album`, { preserveScroll: true, onSuccess: () => setOpen(false) });
                        }}
                    >
                        <Field label={t('events.album_open')} type="date" required={album.first !== null} disabled={album.first === null} min={album.first ?? undefined} hint={album.first ? t('events.album_first', { date: format(album.first, LONG) }) : t('events.album_undated')} value={data.until ?? ''} error={errors.until} onChange={(change) => setData('until', change.target.value)} />
                        <Switch label={t('events.album_keep')} about={t('events.album_keep_about')} checked={data.keep} onChange={(on) => setData('keep', on)} />
                        <div className="row"><button className="button primary" disabled={processing}>{t('common.save')}</button></div>
                    </form>
                </Sheet>
            )}
        </Card>
    );
}

export function Details({ event, customer, data }: { event: EventHead; customer: Contact; data: DetailsData }) {
    const { t } = useText();
    const me = useMe();
    const locked = !me.may('events.edit');
    const { errors: pageErrors } = usePage().props;
    const form = useForm(data.values);
    const errors = form.errors as Record<string, string | undefined>;
    const [deleting, setDeleting] = useState(false);
    const { rights } = data;

    return (
        <div className="duo">
            <div className="stack">
                <Card title={t('events.tabs.details')} icon="pen">
                    <form
                        className="box fields"
                        onSubmit={(submit) => {
                            submit.preventDefault();
                            form.put(`/events/${event.id}`, { preserveScroll: true, preserveState: true, onSuccess: (page) => form.setData((page.props.data as DetailsData).values) });
                        }}
                    >
                        <EventFields data={form.data} types={data.types} errors={errors} disabled={locked} onChange={(values) => form.setData((current) => ({ ...current, ...values }))} />
                        <div className="columns-2 fields">
                            <Field label={t('events.limit')} type="number" min={1} max={10000} hint={t('events.limit_hint')} disabled={locked} value={form.data.guest_limit ?? ''} error={errors.guest_limit} onChange={(change) => form.setData('guest_limit', change.target.value ? Number(change.target.value) : null)} />
                            <Field label={t('events.open_max')} type="number" min={1} max={30} required hint={t('events.open_max_hint')} disabled={locked} value={form.data.open_max || ''} error={errors.open_max} onChange={(change) => form.setData('open_max', Number(change.target.value))} />
                        </div>
                        {!locked && <div className="row"><button className="button primary" disabled={form.processing}>{t('common.save')}</button></div>}
                    </form>
                </Card>
                {data.camera && <CameraCard event={event} camera={data.camera} hall={rights.hall} />}
            </div>
            <div className="stack">
                <RightsCard event={event} rights={rights} album={data.album !== null} />
                {data.hours && <HoursCard key={`${data.hours.from}${data.hours.until}${data.hours.state}`} event={event} hours={data.hours} />}
                {data.album && <AlbumPeriodCard key={`${data.album.until}${data.album.keep}`} event={event} album={data.album} />}
                <Card title={t('orders.customer')} icon="user">
                    <div className="box">
                        <b>{customer.name}</b>
                        <p className="note">{[phoneText(customer.phone), customer.email].filter(Boolean).join(', ')}</p>
                        <div className="row after-field">
                            {me.may('customers.view') && <Link className="button" href={`/customers/${customer.id}`}>{t('events.open_customer')}</Link>}
                            {customer.phone && <a className="button" href={`https://wa.me/${customer.phone}`} target="_blank" rel="noopener noreferrer"><Icon name="chat" />WhatsApp</a>}
                        </div>
                    </div>
                </Card>
                {me.may('events.delete') && data.deletable && (
                    <div className="row"><button type="button" className="button danger" onClick={() => setDeleting(true)}><Icon name="trash" />{t('events.delete')}</button></div>
                )}
            </div>
            {deleting && (
                <Sheet title={t('events.delete')} onClose={() => setDeleting(false)}>
                    <p>{t('events.delete_confirm', { name: event.name })}</p>
                    {pageErrors.event && <p className="error">{pageErrors.event}</p>}
                    <div className="row after">
                        <button type="button" className="button danger primary" onClick={() => router.delete(`/events/${event.id}`)}>{t('common.delete')}</button>
                        <button type="button" className="button" onClick={() => setDeleting(false)}>{t('common.cancel')}</button>
                    </div>
                </Sheet>
            )}
        </div>
    );
}

/* Kad */
type CardValues = CardText & { card: string | null; song_id: number | null } & Record<(typeof SHOWN)[number], boolean>;

export type CardData = {
    values: CardValues;
    locales: Record<string, string>;
    files: { photo: string | null; gift_qr: string | null };
    cards: { slug: string; name: string; code: string; thumb: string | null }[];
    current: { name: string; code: string; art: string | null } | null;
    songs: { id: number; title: string }[];
    views: number;
};

const SHOWN = ['rsvp_on', 'wishes_on', 'map_on', 'count_on', 'gift_on'] as const;

export function CardTab({ event, data }: { event: EventHead; data: CardData }) {
    const { t } = useText();
    const locked = !useMe().may('events.edit');
    const form = useSettings(`/events/${event.id}/card`, data.values, (fresh: CardData) => fresh.values);
    const { data: values, errors, set } = form;
    const chosen = data.cards.find((card) => card.slug === values.card);
    const part = { data: values, errors, locked, set };

    return (
        <form
            className="card-tab"
            onSubmit={(submit) => {
                submit.preventDefault();
                form.save();
            }}
        >
            <div>
                {chosen?.thumb || data.current?.art ? <img src={chosen?.thumb && values.card !== data.values.card ? chosen.thumb : (data.current?.art ?? chosen?.thumb ?? '')} alt="" /> : <span className="blank"><Icon name="card" /></span>}
            </div>
            <div className="stack">
                <Card title={chosen?.name ?? data.current?.name ?? t('events.no_card')} icon="card" aside={<Tagged icon="eye">{t('events.views', { n: data.views })}</Tagged>}>
                    <div className="box fields">
                        {!locked && data.current && (
                            <div className="row studio-link">
                                <a className="button primary" href={`/events/${event.id}/studio`}><Icon name="pen" />{t('events.studio')}</a>
                                <small>{t('events.studio_about')}</small>
                            </div>
                        )}
                        <div className="columns-2 fields">
                            <Select label={t('events.design')} value={values.card ?? ''} disabled={locked} error={errors.card} onChange={(value) => set({ card: value || null })}>
                                <option value="">{t('events.no_card')}</option>
                                {data.current && !data.cards.some((card) => card.slug === data.values.card) && <option value={data.values.card!}>{data.current.name}</option>}
                                {data.cards.map((card) => <option key={card.slug} value={card.slug}>{card.name}, {card.code}</option>)}
                            </Select>
                            <Select label={t('events.song')} value={values.song_id ?? ''} disabled={locked} error={errors.song_id} onChange={(value) => set({ song_id: value ? Number(value) : null })}>
                                <option value="">{t('events.no_song')}</option>
                                {data.songs.map((song) => <option key={song.id} value={song.id}>{song.title}</option>)}
                            </Select>
                        </div>
                        <CardDetails {...part} locales={data.locales} />
                        <EventImage event={event} field="photo" version={data.files.photo} locked={locked} />
                    </div>
                </Card>
                <div className="pair">
                    <Card title={t('events.programme')} icon="log"><div className="box"><Programme {...part} /></div></Card>
                    <Card title={t('events.shown')} icon="eye">
                        <div className="box">
                            {SHOWN.map((field) => <Switch key={field} label={t(`events.${field}`)} about={t(`events.${field.replace('_on', '_about')}`)} disabled={locked} checked={values[field]} onChange={(on) => set({ [field]: on })} />)}
                        </div>
                    </Card>
                </div>
                <Card title={t('events.gift')} icon="pay">
                    <div className="box fields">
                        <div className="trio"><Gift {...part} /></div>
                        <EventImage event={event} field="gift_qr" version={data.files.gift_qr} locked={locked} />
                    </div>
                </Card>
                {!locked && <div className="row"><button className="button primary" disabled={form.processing}>{t('common.save')}</button></div>}
            </div>
        </form>
    );
}

/* RSVP */
export type RsvpData = { parties: Party[]; limit: number | null; totals: { yes: number; maybe: number; no: number; wait: number; unseated: number } };

function PartySheet({ eventId, party, onClose }: { eventId: number; party: Party | null; onClose: () => void }) {
    const { t } = useText();
    const { data, setData, transform, post, put, processing, errors: raw } = useForm({
        name: party?.name ?? '', phone: party ? phoneText(party.phone) : '', reply: party?.reply ?? ('yes' as Reply), pax: party?.pax ?? 1, members: (party?.members ?? []).join('\n'), wish: party?.wish ?? '',
    });
    const errors = raw as Record<string, string | undefined>;
    const names = data.members.split('\n').map((name) => name.trim()).filter(Boolean);

    transform((values) => ({ ...values, members: names, pax: Math.max(values.pax, names.length + 1) }));

    return (
        <Sheet title={t(party ? 'events.edit_party' : 'events.add_party')} onClose={onClose}>
            <form
                className="fields"
                onSubmit={(submit) => {
                    submit.preventDefault();
                    const options = { preserveScroll: true, onSuccess: onClose };

                    if (party) put(`/events/${eventId}/rsvps/${party.id}`, options);
                    else post(`/events/${eventId}/rsvps`, options);
                }}
            >
                <Field label={t('events.party')} hint={t('events.party_hint')} required maxLength={80} value={data.name} error={errors.name} onChange={(event) => setData('name', event.target.value)} />
                <Field label={t('customers.phone')} type="tel" value={data.phone} error={errors.phone} onChange={(event) => setData('phone', event.target.value)} />
                <Select label={t('events.reply')} value={data.reply} error={errors.reply} onChange={(value) => setData('reply', value as Reply)}>
                    {(['yes', 'maybe', 'no', 'wait'] as const).map((reply) => <option key={reply} value={reply}>{t(`events.replies.${reply}`)}</option>)}
                </Select>
                <TextArea label={t('events.members')} value={data.members} error={errors.members ?? errors['members.0']} onChange={(value) => setData('members', value)} />
                <Field label={t('events.pax')} type="number" min={names.length + 1} max={30} required value={Math.max(data.pax, names.length + 1)} error={errors.pax} onChange={(event) => setData('pax', Number(event.target.value))} />
                <TextArea label={t('events.wish')} rows={2} value={data.wish} error={errors.wish} onChange={(value) => setData('wish', value)} />
                <div className="row">
                    <button className="button primary" disabled={processing}>{t('common.save')}</button>
                    {party && <button type="button" className="button danger" onClick={() => router.delete(`/events/${eventId}/rsvps/${party.id}`, { preserveScroll: true, onSuccess: onClose })}><Icon name="trash" />{t('common.delete')}</button>}
                </div>
            </form>
        </Sheet>
    );
}

export function RsvpTab({ event, data }: { event: EventHead; data: RsvpData }) {
    const { t } = useText();
    const mayEdit = useMe().may('events.edit');
    const [open, setOpen] = useState<Party | 'new' | null>(null);
    const [filter, setFilter] = useState('');
    const { totals, limit } = data;
    const shown = data.parties.filter((party) => `${party.name} ${party.members.join(' ')}`.toLowerCase().includes(filter.trim().toLowerCase()));

    const figures: [IconName, Tone, string, number | string, string][] = [
        ['check', 'green', t('events.replies.yes'), totals.yes, limit ? t('events.of_limit', { n: limit }) : t('events.people')],
        ['log', 'warn', t('events.replies.maybe'), totals.maybe, t('events.people')],
        ['cross', '', t('events.replies.no'), totals.no, t('events.families')],
        ['plan', 'accent', t('events.unseated'), totals.unseated, t('events.people')],
    ];

    return (
        <>
            <div className="kpis">
                {figures.map(([icon, tone, label, value, about]) => (
                    <section key={label} className="card kpi">
                        <span><Chip icon={icon} tone={tone} />{label}</span>
                        <b>{value}</b>
                        <small>{about}</small>
                    </section>
                ))}
            </div>
            <Card
                className="fill"
                title={t('events.by_family')}
                icon="users"
                aside={mayEdit && <button type="button" className="button" onClick={() => setOpen('new')}><Icon name="plus" />{t('events.add_party')}</button>}
                footer={<span>{shown.length === 1 ? t('common.record') : t('common.records', { n: shown.length })}{totals.wait > 0 && `, ${t('events.n_waiting', { n: totals.wait })}`}</span>}
            >
                <div className="tools">
                    <input className="text" type="search" value={filter} placeholder={t('common.filter')} aria-label={t('common.filter')} onChange={(change) => setFilter(change.target.value)} />
                </div>
                <div className="list" style={{ '--columns': '1.1fr 2.2fr 70px 90px 124px' } as CSSProperties}>
                    <div className="list-head">
                        <span>{t('events.party')}</span>
                        <span>{t('events.with')}</span>
                        <span>{t('events.pax_short')}</span>
                        <span>{t('events.table')}</span>
                        <span>{t('events.reply')}</span>
                    </div>
                    {shown.map((party) => (
                        <button key={party.id} type="button" className="list-row" style={{ opacity: 1 }} disabled={!mayEdit} onClick={() => setOpen(party)}>
                            <span className="main"><span>{party.name}</span></span>
                            <span className="quiet">{party.members.join(', ') || party.wish}</span>
                            <span>{party.reply === 'no' || party.reply === 'wait' ? '' : party.pax}</span>
                            <span className="quiet">{party.tableName}</span>
                            <State kind={REPLY_KIND[party.reply]}>{t(`events.replies.${party.reply}`)}</State>
                        </button>
                    ))}
                    {shown.length === 0 && <p className="nil">{t(filter ? 'common.no_match' : 'events.no_replies')}</p>}
                </div>
            </Card>
            {open && <PartySheet eventId={event.id} party={open === 'new' ? null : open} onClose={() => setOpen(null)} />}
        </>
    );
}

/* Album */
type Shot = { id: number; kind: 'photo' | 'video' | 'voice'; guest: string | null; table: string | null; hidden: boolean; hasThumb: boolean; at: string };
export type AlbumData = { kind: Shot['kind'] | null; counts: Partial<Record<Shot['kind'], number>>; size: number; media: Paged<Shot> };

const KIND_ICON = { photo: 'cam', video: 'play', voice: 'mic' } as const;

export function Album({ event, data }: { event: EventHead; data: AlbumData | null }) {
    const { t } = useText();
    const me = useMe();
    const when = useWhen();
    const [open, setOpen] = useState<Shot | null>(null);

    if (!data) {
        return (
            <section className="card fill soon">
                <Chip icon="lock" />
                <h2>{t('events.album_locked')}</h2>
                <p>{t('events.album_locked_about')}</p>
            </section>
        );
    }

    const url = (shot: Shot, thumb = false) => `/events/${event.id}/media/${shot.id}${thumb ? '?thumb=1' : ''}`;
    const total = Object.values(data.counts).reduce((sum, count) => sum + count, 0);

    return (
        <Card className="fill" footer={<Pager page={data.media} />}>
            <div className="tools">
                {[null, 'photo', 'video', 'voice'].map((kind) => (
                    <Link key={kind} preserveScroll className={`button ${data.kind === kind ? 'on' : ''}`} href={`/events/${event.id}?tab=album${kind ? `&kind=${kind}` : ''}`}>
                        {t(`events.media.${kind ?? 'all'}`)} {kind ? (data.counts[kind as Shot['kind']] ?? 0) : total}
                    </Link>
                ))}
                <span className="note push">{t('events.storage', { n: (data.size / 1_048_576).toFixed(data.size > 104_857_600 ? 0 : 1) })}</span>
            </div>
            <div className="shots">
                {data.media.rows.map((shot) => (
                    <button key={shot.id} type="button" className={shot.hidden ? 'hidden' : ''} aria-label={[t(`events.media.${shot.kind}`), shot.guest, shot.table].filter(Boolean).join(', ')} onClick={() => setOpen(shot)}>
                        {shot.hasThumb ? <img src={url(shot, true)} alt="" loading="lazy" /> : <Icon name={KIND_ICON[shot.kind]} />}
                        {shot.table && <i className="tag">{shot.table}</i>}
                    </button>
                ))}
            </div>
            {data.media.rows.length === 0 && <p className="nil">{t(event.plan ? 'events.no_media' : 'events.no_camera')}</p>}
            {open && (
                <Sheet title={open.guest ?? t(`events.media.${open.kind}`)} onClose={() => setOpen(null)}>
                    <p>{[when(open.at), open.table && t('halls.table_title', { name: open.table })].filter(Boolean).join(', ')}</p>
                    <div className="after viewer">
                        {open.kind === 'photo' && <img src={url(open)} alt="" />}
                        {open.kind === 'video' && <video src={url(open)} controls playsInline />}
                        {open.kind === 'voice' && <audio src={url(open)} controls />}
                    </div>
                    <div className="row after">
                        {me.may('events.edit') && (
                            <button type="button" className="button" onClick={() => router.post(`${url(open)}/hide`, {}, { preserveScroll: true, onSuccess: () => setOpen(null) })}>
                                <Icon name="eye" />
                                {t(open.hidden ? 'events.show' : 'events.hide')}
                            </button>
                        )}
                        {me.may('events.delete') && (
                            <button type="button" className="button danger" onClick={() => router.delete(url(open), { preserveScroll: true, onSuccess: () => setOpen(null) })}>
                                <Icon name="trash" />
                                {t('events.delete_media')}
                            </button>
                        )}
                    </div>
                    <p className="after">{t('events.hide_about')}</p>
                </Sheet>
            )}
        </Card>
    );
}

/* Meja */
export type SeatingData = { items: FloorItem[]; parties: Party[]; floor: FloorDefaults; expected: number | null; tableSeats: number | null; stamp: string; layouts: { id: number; name: string; items: FloorItem[] }[] };

export function Seating({ event, data }: { event: EventHead; data: SeatingData }) {
    const { t } = useText();
    const locked = !useMe().may('events.edit');

    return (
        <>
            <p className="note" style={{ margin: 0 }}>{t(locked ? (data.items.length ? 'events.plan_view_only' : 'events.no_plan') : 'events.plan_shared')}</p>
            {(!locked || data.items.length > 0) && <SeatingPlan key={event.id} url={`/events/${event.id}/seating`} locked={locked} data={data} />}
        </>
    );
}

/** Keluarga di sebuah meja, mengikut giliran kerusi. Yang belum disusun kekal mengikut senarai asal. */
export type Guest = { key: string; name: string; party: Party; table: string | null; seat: number | null };

/** Setiap orang di kerusinya. Jika meja dikecilkan, yang kehilangan kerusi mendapat kerusi kosong pertama di meja itu. */
export function seatAll(parties: Party[], places: Record<number, Place[]>, tables: Map<string, Table>) {
    const guests: Guest[] = parties.flatMap((party) => (places[party.id] ?? []).map((place, i) => ({ key: `${party.id}:${i}`, name: place.name, party, table: place.table && tables.has(place.table) ? place.table : null, seat: place.seat })));
    const at: Record<string, (Guest | undefined)[]> = {};
    const late: Guest[] = [];

    for (const guest of guests) {
        if (!guest.table) {
            guest.seat = null;
            continue;
        }

        const row = (at[guest.table] ??= []);
        if (guest.seat !== null && guest.seat < tables.get(guest.table)!.seats && !row[guest.seat]) row[guest.seat] = guest;
        else late.push(guest);
    }

    for (const guest of late) {
        const row = at[guest.table!];
        guest.seat = firstFree(row);
        row[guest.seat] = guest;
    }

    return { guests, at };
}

const firstFree = (row: (Guest | undefined)[], from = 0) => {
    let seat = from;
    while (row[seat]) seat++;

    return seat;
};

/** Pelan yang sama untuk staf dan pelanggan. Hanya alamat simpanannya berbeza. */
export function SeatingPlan({ url, locked, data }: { url: string; locked: boolean; data: SeatingData }) {
    const { t } = useText();
    const [picked, setPicked] = useState<string[]>([]);
    const [together, setTogether] = useState(false);
    const [notice, setNotice] = useState('');
    const [choosing, setChoosing] = useState(false);
    const [query, setQuery] = useState('');
    const fresh = () => ({ items: data.items, expected: data.expected, table_seats: data.tableSeats, places: Object.fromEntries(data.parties.map((party) => [party.id, party.people])) as Record<number, Place[]> });
    const form = useForm(fresh());
    // Pelan yang terakhir diterima daripada pelayan, untuk membezakan perubahan di sini daripada perubahan orang lain.
    const [base, setBase] = useState(() => ({ ...fresh(), stamp: data.stamp }));
    const [saves, setSaves] = useState(0);
    useEffect(() => {
        if (!saves) return;
        form.setDefaults(fresh());
        form.setData(fresh());
        setBase({ ...fresh(), stamp: data.stamp });
        setPicked([]);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [saves]);
    const errors = form.errors as Record<string, string | undefined>;
    const { items, places } = form.data;
    const tables = useMemo(() => new Map(items.filter((item): item is Table => item.kind === 'table').map((table) => [table.id, table])), [items]);
    const { guests, at } = useMemo(() => seatAll(data.parties, places, tables), [data.parties, places, tables]);
    const sitting = (table: string) => (at[table] ?? []).filter((guest): guest is Guest => Boolean(guest));
    const taken = Object.fromEntries(Object.keys(at).map((table) => [table, sitting(table).length]));
    const people = Object.fromEntries(Object.entries(at).map(([table, row]) => [table, Array.from(row, (guest) => guest?.name)]));
    const asPlaces = (list: Guest[]) => {
        const next: Record<number, Place[]> = Object.fromEntries(data.parties.map((party) => [party.id, []]));
        for (const { party, name, table, seat } of list) next[party.id].push({ name, table, seat });

        return next;
    };
    const put = (moves: Map<string, Pick<Guest, 'table' | 'seat'>>) => form.setData('places', asPlaces(guests.map((guest) => ({ ...guest, ...moves.get(guest.key) }))));

    const chosen = guests.filter((guest) => picked.includes(guest.key));
    const nameOf = (group: Guest[]) => (group.length === 1 ? group[0].name : group[0].party.name);
    const leftAt = (table: Table) => table.seats - (taken[table.id] ?? 0);

    // Seorang boleh bertukar tempat dengan orang di kerusi itu. Satu keluarga mengisi kerusi yang kosong sahaja.
    const move = (group: Guest[], table: Table, seat: number | null = null) => {
        if (!group.length) return false;

        const coming = group.filter((guest) => guest.table !== table.id);
        const say = (key: string, more = {}) => {
            setNotice(t(key, { party: nameOf(group), name: table.label, ...more }));

            return false;
        };

        if (table.reserved && coming.length) return say('events.is_reserved');

        const moves = new Map<string, Pick<Guest, 'table' | 'seat'>>();
        const [one] = group;
        const there = seat === null ? undefined : at[table.id]?.[seat];
        const row = [...(at[table.id] ?? [])];

        if (group.length === 1 && seat !== null && (!there || one.table || leftAt(table) > 0)) {
            moves.set(one.key, { table: table.id, seat });
            if (there && there.key !== one.key) moves.set(there.key, one.table ? { table: one.table, seat: one.seat } : { table: table.id, seat: firstFree(row) });
        } else {
            if (leftAt(table) < coming.length) return say('events.too_small', { need: coming.length, left: Math.max(0, leftAt(table)) });

            for (const guest of coming) {
                let free = firstFree(row, seat ?? 0);
                if (free >= table.seats) free = firstFree(row);
                row[free] = guest;
                moves.set(guest.key, { table: table.id, seat: free });
            }
        }

        if (moves.size) put(moves);
        setPicked([]);
        say('events.seated');

        return true;
    };
    const stand = (group: Guest[]) => {
        put(new Map(group.map((guest) => [guest.key, { table: null, seat: null }])));
        setPicked([]);
        setNotice('');
    };
    const pick = (group: Guest[]) => {
        const keys = group.map((guest) => guest.key);
        setPicked(keys.join() === picked.join() ? [] : keys);
        setNotice('');
    };
    // Dengan suis "seluruh keluarga", ahli keluarga di meja yang sama bergerak bersama.
    const groupOf = (guest: Guest) => (together ? sitting(guest.table!).filter((other) => other.party.id === guest.party.id) : [guest]);

    const waiting = data.parties.map((party) => ({ party, group: [] as Guest[] }));
    const byParty = new Map(waiting.map((row) => [row.party.id, row.group]));
    for (const guest of guests) if (!guest.table) byParty.get(guest.party.id)!.push(guest);
    const unseated = waiting.filter(({ group }) => group.length > 0);
    const words = query.trim().toLowerCase();
    const matches = (...texts: (string | null | undefined)[]) => texts.some((text) => text?.toLowerCase().includes(words));
    const listed = words ? unseated.filter(({ party, group }) => matches(party.name, ...group.map((guest) => guest.name))) : unseated;
    const family = chosen.length ? unseated.find(({ party }) => party.id === chosen[0].party.id && !chosen[0].table) : undefined;
    // Carian menonjolkan meja dengan nombor, tag atau tetamu yang sepadan pada pelan.
    const found = words ? new Set([
        ...[...tables.values()].filter((table) => matches(table.label, table.tag)).map((table) => table.id),
        ...guests.filter((guest) => guest.table && matches(guest.name, guest.party.name)).map((guest) => guest.table!),
    ]) : null;

    const marked: Record<string, Set<number>> = {};
    for (const guest of chosen) if (guest.table) (marked[guest.table] ??= new Set()).add(guest.seat!);

    const seating = {
        taken,
        people,
        picked: chosen.length ? { count: chosen.length, seats: marked } : null,
        onSeat: (table: Table, seat: number | null) => {
            if (seat !== null && chosen.some((guest) => guest === at[table.id]?.[seat])) return setPicked([]);
            move(chosen, table, seat);
        },
        onPick: (table: Table, seat: number) => {
            const guest = at[table.id]?.[seat];
            if (guest) pick(groupOf(guest));
        },
        onDrag: (from: Table, seat: number, to: Table, target: number | null) => {
            const guest = at[from.id]?.[seat];

            // Dilepaskan di atas mejanya sendiri, bukan pada kerusi: tiada apa yang berubah.
            return Boolean(guest) && !(from.id === to.id && target === null) && move([guest!], to, target);
        },
        onClear: () => setPicked([]),
        found,
    };

    const panel = (table: Table) => {
        const here = sitting(table.id);
        const others = locked ? [] : [...tables.values()].filter((other) => other.id !== table.id && !other.reserved);
        const offer = !locked && !table.reserved && leftAt(table) > 0 ? unseated : [];
        const families = new Set(here.map((guest) => guest.party.id)).size < here.length;

        return (
            <div className="sitters">
                <h3>{t('events.sitting_here')} <small>{taken[table.id] ?? 0}/{table.seats}</small></h3>
                {!locked && here.length > 0 && <p className="note">{t('events.move_hint')}</p>}
                {!locked && families && <Switch label={t('events.together')} checked={together} onChange={(on) => { setTogether(on); setPicked([]); }} />}
                {here.map((guest) => {
                    const group = groupOf(guest);

                    return (
                        <div key={guest.key}>
                            <b className="seats">{guest.seat! + 1}</b>
                            <div>
                                {locked ? <b>{guest.name}</b> : <button type="button" className="who" aria-pressed={picked.includes(guest.key)} onClick={() => pick(group)}>{guest.name}</button>}
                                {guest.name !== guest.party.name && <small>{guest.party.name}</small>}
                            </div>
                            {!locked && (
                                <>
                                    <select value="" aria-label={t('events.move_party', { party: nameOf(group) })} onChange={(event) => {
                                        const [kind, id] = [event.target.value.slice(0, 1), event.target.value.slice(1)];
                                        move(group, kind === 's' ? table : tables.get(id)!, kind === 's' ? Number(id) : null);
                                    }}>
                                        <option value="" disabled>{t('events.move_to')}</option>
                                        {group.length === 1 && (
                                            <optgroup label={t('events.this_table')}>
                                                {Array.from({ length: table.seats }, (_, seat) => seat !== guest.seat && <option key={seat} value={`s${seat}`}>{t('events.seat_n', { n: seat + 1 })}{at[table.id]?.[seat] && `, ${at[table.id][seat]!.name}`}</option>)}
                                            </optgroup>
                                        )}
                                        <optgroup label={t('events.other_tables')}>
                                            {others.map((other) => <option key={other.id} value={`t${other.id}`} disabled={leftAt(other) < group.length}>{[tableName(other, t), other.tag].filter(Boolean).join(', ')} ({taken[other.id] ?? 0}/{other.seats})</option>)}
                                        </optgroup>
                                    </select>
                                    <button type="button" className="icon-button" aria-label={`${t('halls.remove')} ${nameOf(group)}`} title={t('halls.remove')} onClick={() => stand(group)}><Icon name="x" /></button>
                                </>
                            )}
                        </div>
                    );
                })}
                {here.length === 0 && <p className="note">{table.reserved ? t('events.reserved') : t('events.table_empty')}</p>}
                {!locked && (notice || chosen.length > 0) && <p className="note said">{notice || t('events.tap_table', { party: nameOf(chosen) })}</p>}
                {offer.length > 0 && (
                    <Select label={t('events.seat_someone')} value="" onChange={(id) => move(id.includes(':') ? guests.filter((guest) => guest.key === id) : byParty.get(Number(id))!, table)}>
                        <option value="" disabled>{t('events.choose_name')}</option>
                        {offer.map(({ party, group }) => (group.length === 1 ? <option key={party.id} value={group[0].key}>{group[0].name}{group[0].name !== party.name && ` (${party.name})`}</option> : (
                            <optgroup key={party.id} label={party.name}>
                                <option value={party.id} disabled={leftAt(table) < group.length}>{t('events.whole_family', { n: group.length })}</option>
                                {group.map((guest) => <option key={guest.key} value={guest.key}>{guest.name}</option>)}
                            </optgroup>
                        )))}
                    </Select>
                )}
            </div>
        );
    };

    const useLayout = (layout: FloorItem[]) => {
        form.setData('items', layout);
        setChoosing(false);
    };

    return (
        <form
            style={{ display: 'contents' }}
            onSubmit={(submit) => {
                submit.preventDefault();
                form.transform((values) => ({ ...values, places: asPlaces(guests), before: { stamp: base.stamp, moved: JSON.stringify(values.items) !== JSON.stringify(base.items), places: base.places, expected: base.expected, table_seats: base.table_seats } }));
                form.put(url, { preserveScroll: true, onSuccess: () => setSaves((count) => count + 1) });
            }}
        >
            {errors.seats && <p className="alert" role="alert"><Icon name="alert" />{errors.seats}</p>}
            <FloorEditor
                items={items}
                defaults={data.floor}
                locked={locked}
                error={Object.entries(errors).find(([field]) => field.startsWith('items'))?.[1]}
                need={{ guests: form.data.expected, seats: form.data.table_seats }}
                onNeed={(need) => form.setData((current) => ({ ...current, expected: need.guests, table_seats: need.seats }))}
                seating={{ ...seating, panel }}
                aside={data.layouts.length > 0 && <button type="button" className="button" onClick={() => setChoosing(true)}><Icon name="plan" />{t('events.layout')}</button>}
                onChange={(next) => form.setData('items', next)}
            >
                <Card title={t('events.unseated')} icon="users" aside={<small>{t('events.n_people', { n: unseated.reduce((sum, { group }) => sum + group.length, 0) })}</small>}>
                    <div className="box">
                        {data.parties.length > 0 && <input className="text find-seat" type="search" value={query} placeholder={t('events.find')} aria-label={t('events.find')} onChange={(event) => setQuery(event.target.value)} />}
                        <div className="waiting">
                            {listed.map(({ party, group }) => (
                                <button key={party.id} type="button" className="button" disabled={locked} aria-pressed={family?.party.id === party.id} onClick={() => pick(group)}>
                                    {group.length === 1 ? group[0].name : party.name}
                                    <b>{group.length}</b>
                                </button>
                            ))}
                        </div>
                        {family && family.group.length > 1 && (
                            <div className="waiting one" role="group" aria-label={t('events.only_one')}>
                                <span>{t('events.only_one')}</span>
                                {family.group.map((guest) => <button key={guest.key} type="button" className="button" aria-pressed={chosen.length === 1 && chosen[0].key === guest.key} onClick={() => pick([guest])}>{guest.name}</button>)}
                            </div>
                        )}
                        <p className="note" role="status" style={{ margin: unseated.length ? '12px 0 0' : 0 }}>
                            {found && found.size === 0 && listed.length === 0 ? t('events.no_find') : notice || (locked && unseated.length ? t('halls.look_hint') : chosen.length ? t('events.tap_table', { party: nameOf(chosen) }) : t(unseated.length ? 'events.tap_name' : data.parties.length ? 'events.all_seated' : 'events.no_guests'))}
                        </p>
                    </div>
                </Card>
            </FloorEditor>
            {!locked && (
                <div className="savebar">
                    {form.isDirty && <span className="note push">{t('events.unsaved')}</span>}
                    <button className="button primary" disabled={form.processing}>{t('common.save')}</button>
                </div>
            )}
            {choosing && (
                <Sheet title={t('events.layout')} onClose={() => setChoosing(false)}>
                    <p>{t(items.length ? 'events.layout_replace' : 'events.layout_about')}</p>
                    <div className="layouts after">
                        {data.layouts.map((layout) => (
                            <button key={layout.id} type="button" onClick={() => useLayout(layout.items)}>
                                <FloorSketch items={layout.items} />
                                <b>{layout.name}</b>
                            </button>
                        ))}
                    </div>
                </Sheet>
            )}
        </form>
    );
}

/* Bayaran */
export function Payment({ event, data }: { event: EventHead; data: { orders: OrderRow[] } | null }) {
    const { t } = useText();
    const me = useMe();

    if (!data) {
        return (
            <section className="card fill soon">
                <Chip icon="lock" />
                <h2>{t('events.payment_locked')}</h2>
            </section>
        );
    }

    return (
        <Card
            className="fill"
            title={t('modules.orders.name')}
            icon="cart"
            aside={me.may('orders.add') && <Link className="button" href={`/orders/create?event=${event.id}`}><Icon name="plus" />{t('orders.add')}</Link>}
        >
            <OrderList brief="own" orders={data.orders} empty={t('events.no_orders')} />
        </Card>
    );
}
