import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import type { CSSProperties } from 'react';
import { FloorEditor, FloorSketch, tableName } from './floor';
import type { FloorDefaults, FloorItem, Table } from './floor';
import type { IconName } from './icons';
import { CameraCard, CardDetails, EventImage, Gift, Programme, RightsCard, useSettings } from './event-settings';
import type { CameraData, CardText, Rights } from './event-settings';
import { useMe, useText } from './lib';
import { EventFields } from './people';
import type { EventType, NewEvent } from './people';
import { OrderList, phoneText, Tagged, useWhen } from './sales';
import type { Contact, EventBrief, OrderRow } from './sales';
import { Card, Chip, Field, Icon, Pager, Select, Sheet, State, Switch, TextArea } from './ui';
import type { Paged, Tone } from './ui';

export type EventHead = EventBrief & { card: string | null };

type Reply = 'yes' | 'maybe' | 'no' | 'wait';
export type Party = { id: number; name: string; phone: string | null; reply: Reply; pax: number; members: string[]; wish: string | null; table: string | null; order: number | null; tableName: string | null };

const REPLY_KIND = { yes: 'ok', maybe: 'wait', no: 'off', wait: 'wait' } as const;

/* Butiran */
export type DetailsData = {
    values: NewEvent & { guest_limit: number | null; open_max: number };
    types: EventType[];
    rights: Rights;
    camera: CameraData | null;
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
export const inOrder = (parties: Party[], order: (party: Party) => number | null = (party) => party.order) =>
    [...parties].sort((a, b) => (order(a) ?? Infinity) - (order(b) ?? Infinity) || 0);

/** Nama bagi setiap kerusi. Orang yang tidak dinamakan ditulis "Faiz +1". Wakil yang tidak hadir tidak diberi kerusi. */
export const peopleOf = (party: Party) => {
    const names = party.members.length >= party.pax ? party.members.slice(0, party.pax) : [party.name, ...party.members];

    return [...names, ...Array.from({ length: party.pax - names.length }, (_, i) => `${party.name} +${i + 1}`)];
};

/** Pelan yang sama untuk staf dan pelanggan. Hanya alamat simpanannya berbeza. */
export function SeatingPlan({ url, locked, data }: { url: string; locked: boolean; data: SeatingData }) {
    const { t } = useText();
    const [picked, setPicked] = useState<number | null>(null);
    const [notice, setNotice] = useState('');
    const [choosing, setChoosing] = useState(false);
    const [query, setQuery] = useState('');
    const fresh = () => ({ items: data.items, expected: data.expected, table_seats: data.tableSeats, seats: Object.fromEntries(data.parties.map((party) => [party.id, party.table])) as Record<number, string | null>, order: Object.fromEntries(data.parties.map((party) => [party.id, party.order])) as Record<number, number | null> });
    const form = useForm(fresh());
    // Pelan yang terakhir diterima daripada pelayan, untuk membezakan perubahan di sini daripada perubahan orang lain.
    const [base, setBase] = useState(() => ({ ...fresh(), stamp: data.stamp }));
    const [saves, setSaves] = useState(0);
    useEffect(() => {
        if (!saves) return;
        form.setDefaults(fresh());
        form.setData(fresh());
        setBase({ ...fresh(), stamp: data.stamp });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [saves]);
    const errors = form.errors as Record<string, string | undefined>;
    const { items, seats, order } = form.data;
    const tables = useMemo(() => new Map(items.filter((item): item is Table => item.kind === 'table').map((table) => [table.id, table])), [items]);
    const seatOf = (party: Party) => (seats[party.id] && tables.has(seats[party.id]!) ? seats[party.id] : null);
    const taken: Record<string, number> = {};
    const people: Record<string, string[]> = {};
    const at: Record<string, Party[]> = {};

    for (const party of data.parties) {
        const table = seatOf(party);
        if (table) (at[table] ??= []).push(party);
    }

    for (const [table, sitting] of Object.entries(at)) {
        at[table] = inOrder(sitting, (party) => order[party.id] ?? null);
        people[table] = at[table].flatMap(peopleOf);
        taken[table] = people[table].length;
    }

    const leftAt = (table: Table) => table.seats - (taken[table.id] ?? 0);
    // Giliran ditulis semula untuk seluruh meja, jadi nombornya sentiasa 0, 1, 2.
    const seatIn = (table: Table, parties: Party[]) => form.setData((current) => ({
        ...current,
        seats: { ...current.seats, ...Object.fromEntries(parties.map((party) => [party.id, table.id])) },
        order: { ...current.order, ...Object.fromEntries(parties.map((party, i) => [party.id, i])) },
    }));
    const sit = (party: Party, table: Table) => {
        seatIn(table, [...(at[table.id] ?? []), party]);
        setPicked(null);
        setNotice(t('events.seated', { party: party.name, name: table.label }));
    };
    const stand = (party: Party) => form.setData((current) => ({ ...current, seats: { ...current.seats, [party.id]: null }, order: { ...current.order, [party.id]: null } }));

    const waiting = data.parties.filter((party) => !seatOf(party));
    const chosen = data.parties.find((party) => party.id === picked) ?? null;
    const words = query.trim().toLowerCase();
    const matches = (...texts: (string | null | undefined)[]) => texts.some((text) => text?.toLowerCase().includes(words));
    const listed = words ? waiting.filter((party) => matches(party.name, ...party.members)) : waiting;
    // Carian menonjolkan meja dengan nombor, tag atau tetamu yang sepadan pada pelan.
    const found = words ? new Set([
        ...[...tables.values()].filter((table) => matches(table.label, table.tag)).map((table) => table.id),
        ...data.parties.filter((party) => matches(party.name, ...party.members)).map((party) => seatOf(party) ?? ''),
    ]) : null;
    found?.delete('');

    const onSeat = (table: Table) => {
        if (!chosen) return;

        const left = leftAt(table);

        if (table.reserved) return setNotice(t('events.is_reserved', { name: table.label }));
        if (left < chosen.pax) return setNotice(t('events.too_small', { party: chosen.name, need: chosen.pax, name: table.label, left }));

        sit(chosen, table);
    };

    const panel = (table: Table) => {
        const here = at[table.id] ?? [];
        const others = locked ? [] : [...tables.values()].filter((other) => other.id !== table.id && !other.reserved);
        const fitting = locked || table.reserved ? [] : waiting.filter((party) => party.pax <= leftAt(table));
        const swap = (from: number, to: number) => {
            const next = [...here];
            [next[from], next[to]] = [next[to], next[from]];
            seatIn(table, next);
        };
        let seat = 1;

        return (
            <div className="sitters">
                <h3>{t('events.sitting_here')} <small>{taken[table.id] ?? 0}/{table.seats}</small></h3>
                {here.map((party, i) => {
                    const names = peopleOf(party);
                    const first = seat;
                    seat += names.length;

                    return (
                        <div key={party.id}>
                            <b className="seats">{names.length > 1 ? `${first}–${seat - 1}` : first}</b>
                            <div>
                                <b>{party.name}</b>
                                {names.length > 1 && <small>{names.filter((name) => name !== party.name).join(', ')}</small>}
                            </div>
                            {!locked && (
                                <div className="row">
                                    <select value="" aria-label={t('events.move_party', { party: party.name })} onChange={(event) => sit(party, tables.get(event.target.value)!)}>
                                        <option value="" disabled>{t('events.move_to')}</option>
                                        {others.map((other) => <option key={other.id} value={other.id} disabled={leftAt(other) < party.pax}>{[tableName(other, t), other.tag].filter(Boolean).join(', ')} ({taken[other.id] ?? 0}/{other.seats})</option>)}
                                    </select>
                                    <button type="button" className="icon-button" disabled={i === 0} aria-label={t('events.seat_earlier', { party: party.name })} title={t('events.seat_earlier', { party: party.name })} onClick={() => swap(i, i - 1)}><Icon name="up" /></button>
                                    <button type="button" className="icon-button" disabled={i === here.length - 1} aria-label={t('events.seat_later', { party: party.name })} title={t('events.seat_later', { party: party.name })} onClick={() => swap(i, i + 1)}><Icon name="under" /></button>
                                    <button type="button" className="link" onClick={() => stand(party)}>{t('halls.remove')}</button>
                                </div>
                            )}
                        </div>
                    );
                })}
                {here.length === 0 && <p className="note">{table.reserved ? t('events.reserved') : t('events.table_empty')}</p>}
                {!locked && here.length > 1 && <p className="note">{t('events.seat_order_about')}</p>}
                {fitting.length > 0 && (
                    <Select label={t('events.seat_someone')} value="" onChange={(id) => sit(fitting.find((party) => String(party.id) === id)!, table)}>
                        <option value="" disabled>{t('events.choose_name')}</option>
                        {fitting.map((party) => <option key={party.id} value={party.id}>{party.name} ({party.pax})</option>)}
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
                form.transform((values) => ({ ...values, before: { stamp: base.stamp, moved: JSON.stringify(values.items) !== JSON.stringify(base.items), seats: base.seats, order: base.order, expected: base.expected, table_seats: base.table_seats } }));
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
                seating={{ taken, people, picked: chosen, onSeat, panel, found }}
                aside={data.layouts.length > 0 && <button type="button" className="button" onClick={() => setChoosing(true)}><Icon name="plan" />{t('events.layout')}</button>}
                onChange={(next) => form.setData('items', next)}
            >
                <Card title={t('events.unseated')} icon="users" aside={<small>{t('events.n_people', { n: waiting.reduce((sum, party) => sum + party.pax, 0) })}</small>}>
                    <div className="box">
                        {data.parties.length > 0 && <input className="text find-seat" type="search" value={query} placeholder={t('events.find')} aria-label={t('events.find')} onChange={(event) => setQuery(event.target.value)} />}
                        <div className="waiting">
                            {listed.map((party) => (
                                <button key={party.id} type="button" className="button" disabled={locked} aria-pressed={party.id === picked} onClick={() => {
                                    setPicked(party.id === picked ? null : party.id);
                                    setNotice('');
                                }}>
                                    {party.name}
                                    <b>{party.pax}</b>
                                </button>
                            ))}
                        </div>
                        <p className="note" role="status" style={{ margin: waiting.length ? '12px 0 0' : 0 }}>
                            {found && found.size === 0 && listed.length === 0 ? t('events.no_find') : notice || (locked && waiting.length ? t('halls.look_hint') : chosen ? t('events.tap_table', { party: chosen.name }) : t(waiting.length ? 'events.tap_name' : data.parties.length ? 'events.all_seated' : 'events.no_guests'))}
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
