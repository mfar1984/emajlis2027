import type { FormDataConvertible } from '@inertiajs/core';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { EventHead } from './event-tabs';
import { useMe, useText } from './lib';
import { Card, Chip, Field, Icon, Select, Sheet, Switch } from './ui';

const same = (a: unknown, b: unknown) => JSON.stringify(a) === JSON.stringify(b);

/**
 * Borang tetapan majlis. Hanya medan yang diubah di sini dihantar, supaya perubahan pelanggan pada masa yang sama tidak ditulis semula.
 * 'pairs' ialah medan yang hanya bermakna bersama medan lain.
 */
export function useSettings<T extends object>(url: string, values: T, saved: (data: never) => T, pairs: (keyof T)[] = []) {
    const [data, setData] = useState(values);
    const [errors, setErrors] = useState<Record<string, string | undefined>>({});
    const [processing, setProcessing] = useState(false);

    return {
        data,
        errors,
        processing,
        set: (changes: Partial<T>) => setData((current) => ({ ...current, ...changes })),
        save: () => {
            const changed = (Object.keys(values) as (keyof T)[]).filter((field) => !same(data[field], values[field]));
            const sent = changed.some((field) => pairs.includes(field)) ? [...changed, ...pairs] : changed;
            router.put(url, Object.fromEntries(sent.map((field) => [field, data[field]])) as Record<string, FormDataConvertible>, {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: setErrors,
                onSuccess: (page) => {
                    setErrors({});
                    setData(saved(page.props.data as never));
                },
            });
        },
    };
}

/* Pakej dan skrin dewan */
export type Rights = {
    plan: string | null;
    hall: boolean;
    video: boolean;
    given: boolean;
    bought: { plan: string | null; hall: boolean; video: boolean };
    plans: { key: string; days: number }[];
    order: { id: number; number: string } | null;
};

function RightsSheet({ event, rights, onClose }: { event: EventHead; rights: Rights; onClose: () => void }) {
    const { t } = useText();
    const { data, setData, put, processing, errors } = useForm({ plan: rights.plan, hall: rights.hall, video: rights.video });
    const camera = data.plan !== null && data.plan !== 'card';

    return (
        <Sheet title={t('events.rights')} onClose={onClose}>
            <p>{t('events.rights_about')}</p>
            <form
                className="fields"
                onSubmit={(submit) => {
                    submit.preventDefault();
                    put(`/events/${event.id}/rights`, { preserveScroll: true, onSuccess: onClose });
                }}
            >
                <Select label={t('orders.package')} value={data.plan ?? ''} error={errors.plan} hint={rights.bought.plan ? t('events.plan_paid') : undefined} onChange={(plan) => setData({ plan: plan || null, hall: data.hall && plan !== '' && plan !== 'card', video: data.video && plan !== '' && plan !== 'card' })}>
                    {!rights.bought.plan && <option value="">{t('events.not_open')}</option>}
                    {(!rights.bought.plan || rights.bought.plan === 'card') && <option value="card">{t('events.card_only')}</option>}
                    {rights.plans.map((plan) => <option key={plan.key} value={plan.key}>{t('events.plan_days', { name: t(`orders.plans.${plan.key}`), n: plan.days })}</option>)}
                </Select>
                <div>
                    <Switch label={t('packages.hall.name')} about={t(rights.bought.hall ? 'events.hall_paid' : camera ? 'packages.hall.about' : 'events.hall_needs_camera')} disabled={rights.bought.hall || !camera} checked={data.hall} onChange={(hall) => setData('hall', hall)} />
                    {errors.hall && <p className="error">{errors.hall}</p>}
                </div>
                <div>
                    <Switch label={t('packages.video.name')} about={t(rights.bought.video ? 'events.hall_paid' : camera ? 'packages.video.about' : 'events.video_needs_camera')} disabled={rights.bought.video || !camera} checked={data.video} onChange={(video) => setData('video', video)} />
                    {errors.video && <p className="error">{errors.video}</p>}
                </div>
                <div className="row"><button className="button primary" disabled={processing}>{t('common.save')}</button></div>
            </form>
        </Sheet>
    );
}

export function RightsCard({ event, rights, album }: { event: EventHead; rights: Rights; album: boolean }) {
    const { t } = useText();
    const me = useMe();
    const [open, setOpen] = useState(false);
    const mayChange = me.may('events.edit') && me.may('orders.add');

    return (
        <Card title={t('events.rights')} icon="shield">
            <div className="lines">
                <div><Chip icon="cam" /><span className="words"><small>{t('orders.package')}</small><b>{event.plan ? t(`orders.plans.${event.plan}`) : t(event.active ? 'events.card_only' : 'events.unpaid')}</b></span></div>
                {!album && <div><Chip icon="cal" /><span className="words"><small>{t('events.album_until')}</small><b>{t('events.no_album')}</b></span></div>}
                <div><Chip icon="eye" /><span className="words"><small>{t('packages.hall.name')}</small><b>{t(rights.hall ? 'events.included' : 'events.not_included')}</b></span></div>
                <div><Chip icon="play" /><span className="words"><small>{t('packages.video.name')}</small><b>{t(rights.video ? 'events.included' : 'events.not_included')}</b></span></div>
            </div>
            {(rights.order || rights.given || mayChange) && (
                <div className="box divided">
                    {rights.order && <p className="note">{t('events.covered', { number: rights.order.number })}</p>}
                    {rights.given && <p className="note">{t('events.given')}</p>}
                    {mayChange && <button type="button" className="button" onClick={() => setOpen(true)}><Icon name="pen" />{t('events.rights_change')}</button>}
                </div>
            )}
            {open && <RightsSheet event={event} rights={rights} onClose={() => setOpen(false)} />}
        </Card>
    );
}

/* Masa kamera */
export type Hours = { state: 'undated' | 'before' | 'open' | 'closed'; from: string; until: string; custom: boolean; resume: boolean; note: string; steps: number[] };

export function HoursCard({ event, hours }: { event: EventHead; hours: Hours }) {
    const { t } = useText();
    const locked = !useMe().may('events.edit');
    const [editing, setEditing] = useState(false);
    const [closing, setClosing] = useState(false);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string | undefined>>({});
    const [data, setData] = useState({ from: hours.from, until: hours.until });
    const send = (values: Record<string, FormDataConvertible>) => router.post(`/events/${event.id}/hours`, values, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
        onError: (failed) => { setErrors(failed); setClosing(false); },
        onSuccess: () => { setErrors({}); setEditing(false); setClosing(false); },
    });
    const again = (n: number, what: 'extend' | 'open') => <button key={n} type="button" className="button" disabled={busy} onClick={() => send({ do: what, hours: n })}>{t(what === 'extend' ? 'events.hours.extend' : 'events.hours.reopen', { n })}</button>;

    return (
        <Card title={t('events.camera_hours')} icon="cam">
            <div className="box">
                <b>{t(`events.hours.${hours.state}`)}</b>
                <p className="note">{hours.note}</p>
                {!locked && hours.state !== 'undated' && (
                    <div className="row after-field">
                        {hours.state === 'open' && hours.steps.map((n) => again(n, 'extend'))}
                        {hours.state === 'open' && <button type="button" className="button danger" onClick={() => setClosing(true)}>{t('events.hours.close')}</button>}
                        {hours.state === 'before' && <button type="button" className="button" disabled={busy} onClick={() => send({ do: 'open' })}>{t('events.hours.open_now')}</button>}
                        {hours.resume && <button type="button" className="button" disabled={busy} onClick={() => send({ do: 'open' })}>{t('events.hours.resume')}</button>}
                        {hours.state === 'closed' && !hours.resume && hours.steps.map((n) => again(n, 'open'))}
                        <button type="button" className="button" onClick={() => setEditing(true)}><Icon name="pen" />{t('events.hours.set')}</button>
                    </div>
                )}
                {!editing && Object.values(errors).map((error) => <p key={error} className="error" role="alert">{error}</p>)}
            </div>
            {closing && (
                <Sheet title={t('events.hours.close')} onClose={() => setClosing(false)}>
                    <p>{t('events.hours.close_about')}</p>
                    <div className="row after">
                        <button type="button" className="button danger primary" disabled={busy} onClick={() => send({ do: 'close' })}>{t('events.hours.close')}</button>
                        <button type="button" className="button" onClick={() => setClosing(false)}>{t('common.cancel')}</button>
                    </div>
                </Sheet>
            )}
            {editing && (
                <Sheet title={t('events.camera_hours')} onClose={() => { setEditing(false); setErrors({}); }}>
                    <p>{t('events.hours.about')}</p>
                    <form
                        className="fields"
                        onSubmit={(submit) => {
                            submit.preventDefault();
                            send({ do: 'set', ...data });
                        }}
                    >
                        <Field label={t('events.camera_from')} type="datetime-local" required value={data.from} error={errors.from} onChange={(change) => setData({ ...data, from: change.target.value })} />
                        <Field label={t('events.camera_until')} type="datetime-local" required value={data.until} error={errors.until} onChange={(change) => setData({ ...data, until: change.target.value })} />
                        <div className="row">
                            <button className="button primary" disabled={busy}>{t('common.save')}</button>
                            {hours.custom && <button type="button" className="button" disabled={busy} onClick={() => send({ do: 'reset' })}>{t('events.hours.reset')}</button>}
                        </div>
                    </form>
                </Sheet>
            )}
        </Card>
    );
}

/* Kamera, album dan skrin dewan */
type CameraValues = { shots: number; film_tone: string; photo_stamp: boolean; photo_share: boolean; photo_frame: string; album_view: 'private' | 'live' | 'later'; album_at: string; album_review: boolean; recap_show: boolean; voice_on: boolean; screen_review: boolean; screen_wishes: boolean; screen_style: string };
export type CameraData = { values: CameraValues; shots: number[]; tones: { key: string; name: string }[]; styles: string[]; frames: string[]; video: boolean };

export function CameraCard({ event, camera, hall }: { event: EventHead; camera: CameraData; hall: boolean }) {
    const { t } = useText();
    const locked = !useMe().may('events.edit');
    const { data, set, save, errors, processing } = useSettings(`/events/${event.id}/camera`, camera.values, (fresh: { camera: CameraData }) => fresh.camera.values, ['album_view', 'album_at']);

    return (
        <Card title={t(hall ? 'events.camera_hall' : 'events.camera')} icon="cam">
            <form
                className="box fields"
                onSubmit={(submit) => {
                    submit.preventDefault();
                    save();
                }}
            >
                <div className="columns-2 fields">
                    <Select label={t('events.shots')} value={data.shots} disabled={locked} error={errors.shots} onChange={(shots) => set({ shots: Number(shots) })}>
                        {camera.shots.map((n) => <option key={n} value={n}>{t('events.n_shots', { n })}</option>)}
                    </Select>
                    <Select label={t('events.film_tone')} value={data.film_tone} disabled={locked} error={errors.film_tone} onChange={(film_tone) => set({ film_tone })}>
                        <option value="choose">{t('events.tone_choose')}</option>
                        {camera.tones.map((tone) => <option key={tone.key} value={tone.key}>{tone.name}</option>)}
                    </Select>
                    <Select label={t('events.album_view')} value={data.album_view} disabled={locked} error={errors.album_view} onChange={(view) => set({ album_view: view as CameraValues['album_view'] })}>
                        {(['private', 'live', 'later'] as const).map((view) => <option key={view} value={view}>{t(`events.album_views.${view}`)}</option>)}
                    </Select>
                    {data.album_view === 'later' && <Field label={t('events.album_at')} type="datetime-local" required disabled={locked} value={data.album_at} error={errors.album_at} onChange={(change) => set({ album_at: change.target.value })} />}
                    {data.photo_share && <Select label={t('events.photo_frame')} value={data.photo_frame} disabled={locked} error={errors.photo_frame} onChange={(photo_frame) => set({ photo_frame })}>
                        {camera.frames.map((frame) => <option key={frame} value={frame}>{t(`events.photo_frames.${frame}`)}</option>)}
                    </Select>}
                    {hall && <Select label={t('events.screen_style')} value={data.screen_style} disabled={locked} error={errors.screen_style} onChange={(screen_style) => set({ screen_style })}>
                        {camera.styles.map((style) => <option key={style} value={style}>{t(`events.screen_styles.${style}`)}</option>)}
                    </Select>}
                </div>
                <div>
                    <Switch label={t('events.photo_stamp')} about={t('events.photo_stamp_about')} disabled={locked} checked={data.photo_stamp} onChange={(photo_stamp) => set({ photo_stamp })} />
                    <Switch label={t('events.photo_share')} about={t('events.photo_share_about')} disabled={locked} checked={data.photo_share} onChange={(photo_share) => set({ photo_share })} />
                    <Switch label={t('events.album_review')} about={t('events.album_review_about')} disabled={locked} checked={data.album_review} onChange={(album_review) => set({ album_review })} />
                    <Switch label={t('events.voice_on')} about={t('events.voice_on_about')} disabled={locked} checked={data.voice_on} onChange={(voice_on) => set({ voice_on })} />
                    {camera.video && <Switch label={t('events.recap_show')} about={t('events.recap_show_about')} disabled={locked} checked={data.recap_show} onChange={(recap_show) => set({ recap_show })} />}
                    {hall && <Switch label={t('events.screen_review')} about={t('events.screen_review_about')} disabled={locked} checked={data.screen_review} onChange={(screen_review) => set({ screen_review })} />}
                    {hall && <Switch label={t('events.screen_wishes')} about={t('events.screen_wishes_about')} disabled={locked} checked={data.screen_wishes} onChange={(screen_wishes) => set({ screen_wishes })} />}
                </div>
                {!locked && <div className="row"><button className="button primary" disabled={processing}>{t('common.save')}</button></div>}
                {hall && !locked && (
                    <div className="row studio-link">
                        <a className="button" href={`/events/${event.id}/screen`}><Icon name="pen" />{t('events.screen_decor')}</a>
                        <small>{t('events.screen_decor_about')}</small>
                    </div>
                )}
                {hall && !locked && (
                    <div className="row studio-link">
                        <a className="button" href={`/events/${event.id}/draw`}><Icon name="users" />{t('events.lucky_draw')}</a>
                        <small>{t('events.lucky_draw_about')}</small>
                    </div>
                )}
            </form>
        </Card>
    );
}

/* Isi kad */
export type Line = { time: string; what: string };
export type CardText = { hosts: string | null; locale: string; ends: string | null; address: string | null; pin: string | null; programme: Line[]; gift_bank: string | null; gift_name: string | null; gift_account: string | null };
type Part = { data: CardText; errors: Record<string, string | undefined>; locked: boolean; set: (changes: Partial<CardText>) => void };

export function CardDetails({ data, errors, locked, set, locales }: Part & { locales: Record<string, string> }) {
    const { t } = useText();

    return (
        <div className="columns-2 fields">
            <Field label={t('events.hosts')} maxLength={120} disabled={locked} placeholder="Hashim & Rohana" value={data.hosts ?? ''} error={errors.hosts} onChange={(change) => set({ hosts: change.target.value || null })} />
            <Select label={t('events.locale')} value={data.locale} disabled={locked} error={errors.locale} onChange={(locale) => set({ locale })}>
                {Object.entries(locales).map(([key, name]) => <option key={key} value={key}>{name}</option>)}
            </Select>
            <Field label={t('events.address')} maxLength={300} disabled={locked} hint={t('events.address_hint')} value={data.address ?? ''} error={errors.address} onChange={(change) => set({ address: change.target.value || null })} />
            <Field label={t('events.pin')} maxLength={60} disabled={locked} placeholder="3.139003, 101.686855" hint={t('events.pin_hint')} value={data.pin ?? ''} error={errors.pin} onChange={(change) => set({ pin: change.target.value || null })} />
            <Field label={t('events.ends')} type="time" disabled={locked} value={data.ends ?? ''} error={errors.ends} onChange={(change) => set({ ends: change.target.value || null })} />
        </div>
    );
}

export function Programme({ data, errors, locked, set }: Part) {
    const { t } = useText();
    const rows = data.programme;
    const change = (at: number, line: Partial<Line>) => set({ programme: rows.map((row, i) => (i === at ? { ...row, ...line } : row)) });
    const error = Object.entries(errors).find(([field]) => field.startsWith('programme'))?.[1];

    return (
        <div className="programme">
            {rows.map((row, i) => (
                <div key={i}>
                    <input className="text" type="time" required disabled={locked} value={row.time} aria-label={`${t('events.time')} ${i + 1}`} onChange={(event) => change(i, { time: event.target.value })} />
                    <input className="text" required maxLength={80} disabled={locked} value={row.what} aria-label={`${t('events.activity')} ${i + 1}`} placeholder={t('events.activity')} onChange={(event) => change(i, { what: event.target.value })} />
                    {!locked && <button type="button" className="icon-button" aria-label={`${t('common.delete')} ${i + 1}`} onClick={() => set({ programme: rows.filter((_, at) => at !== i) })}><Icon name="x" /></button>}
                </div>
            ))}
            {rows.length === 0 && <p className="note">{t('events.no_programme')}</p>}
            {error && <p className="error">{error}</p>}
            {!locked && rows.length < 20 && <button type="button" className="button" onClick={() => set({ programme: [...rows, { time: '', what: '' }] })}><Icon name="plus" />{t('events.add_activity')}</button>}
        </div>
    );
}

export function Gift({ data, errors, locked, set }: Part) {
    const { t } = useText();

    return (
        <>
            <Field label={t('events.gift_bank')} maxLength={40} disabled={locked} placeholder="Maybank" value={data.gift_bank ?? ''} error={errors.gift_bank} onChange={(change) => set({ gift_bank: change.target.value || null })} />
            <Field label={t('events.gift_account')} maxLength={30} inputMode="numeric" disabled={locked} value={data.gift_account ?? ''} error={errors.gift_account} onChange={(change) => set({ gift_account: change.target.value || null })} />
            <Field label={t('events.gift_name')} maxLength={80} disabled={locked} value={data.gift_name ?? ''} error={errors.gift_name} onChange={(change) => set({ gift_name: change.target.value || null })} />
        </>
    );
}

/** Gambar disimpan sebaik sahaja dipilih, tanpa menunggu butang Save. */
export function EventImage({ event, field, version, locked }: { event: EventHead; field: 'photo' | 'gift_qr'; version: string | null; locked: boolean }) {
    const { t } = useText();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();
    const url = `/events/${event.id}/files/${field}`;
    const options = { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => setError(undefined), onError: (errors: Record<string, string>) => setError(errors.image) };

    return (
        <div className="field">
            <span>{t(`events.${field}`)}</span>
            <div className="picture event-image">
                {version ? <img src={`${url}?v=${version}`} alt="" /> : <span className="blank"><Icon name={field === 'photo' ? 'cam' : 'grid'} /></span>}
                {!locked && (
                    <label className="button">
                        <input
                            className="sr"
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            disabled={busy}
                            aria-label={`${t('events.choose_image')}: ${t(`events.${field}`)}`}
                            onChange={(change) => {
                                const file = change.target.files?.[0];
                                change.target.value = '';
                                if (file) router.post(url, { image: file }, { ...options, forceFormData: true });
                            }}
                        />
                        {t(busy ? 'settings.uploading' : 'events.choose_image')}
                    </label>
                )}
                {!locked && version && <button type="button" className="link" disabled={busy} onClick={() => router.delete(url, options)}>{t('common.delete')}</button>}
            </div>
            {error && <p className="error" role="alert">{error}</p>}
        </div>
    );
}
