import { router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { CSSProperties, ReactNode } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { Card, Chip, Field, Icon, Select, Sheet, State, Switch, Tabs } from '../ui';

const TABS = ['songs', 'categories', 'licences'] as const;

type Tab = (typeof TABS)[number];
type Song = { id: number; title: string; style: string | null; category: string; categoryId: number; licenceId: number | null; seconds: number; published: boolean; licensed: boolean; audio: string };
type Category = { id: number; name: string; names: Record<string, string>; songs: number };
type Licence = { id: number; name: string; holder: string | null; reference: string | null; expires_on: string | null; valid: boolean; songs: number };
type Props = { tab: Tab; counts: Record<Tab, number>; songs: Song[]; categories: Category[]; licences: Licence[]; locales: Record<string, string> };

const clock = (seconds: number) => `${Math.floor(seconds / 60)}:${String(Math.round(seconds % 60)).padStart(2, '0')}`;

/** Panjang lagu dalam saat, atau null jika pelayar tidak dapat memainkannya. */
const lengthOf = (file: File) =>
    new Promise<number | null>((resolve) => {
        const audio = new Audio();
        const url = URL.createObjectURL(file);
        const finish = (seconds: number | null) => {
            URL.revokeObjectURL(url);
            resolve(seconds);
        };

        audio.preload = 'metadata';
        audio.onloadedmetadata = () => finish(Number.isFinite(audio.duration) ? Math.max(1, Math.round(audio.duration)) : null);
        audio.onerror = () => finish(null);
        audio.src = url;
    });

/** Butang padam yang bertanya sekali sebelum memadam. */
function Remove({ url, name, onDone }: { url: string; name: string; onDone: () => void }) {
    const { t } = useText();
    const { errors } = usePage().props;
    const [asking, setAsking] = useState(false);

    if (!asking) {
        return (
            <button type="button" className="button danger" onClick={() => setAsking(true)}>
                <Icon name="trash" />
                {t('common.delete')}
            </button>
        );
    }

    return (
        <div className="ask">
            <p>{t('songs.delete_confirm', { name })}</p>
            {errors.record && <p className="error">{errors.record}</p>}
            <div className="row">
                <button type="button" className="button danger primary" onClick={() => router.delete(url, { preserveScroll: true, onSuccess: onDone })}>{t('common.delete')}</button>
                <button type="button" className="button" onClick={() => setAsking(false)}>{t('common.cancel')}</button>
            </div>
        </div>
    );
}

function SongForm({ song, categories, licences, onClose }: { song: Song | null; categories: Category[]; licences: Licence[]; onClose: () => void }) {
    const { t } = useText();
    const me = useMe();
    const [unreadable, setUnreadable] = useState(false);
    const { data, setData, post, processing, progress, errors } = useForm({
        title: song?.title ?? '',
        style: song?.style ?? '',
        song_category_id: song?.categoryId ?? categories[0]?.id ?? '',
        song_licence_id: song?.licenceId ?? ('' as number | ''),
        seconds: song?.seconds ?? (null as number | null),
        published: song?.published ?? false,
        audio: null as File | null,
    });

    const choose = async (file: File | null) => {
        const seconds = file ? await lengthOf(file) : null;

        setUnreadable(Boolean(file) && seconds === null);
        setData((current) => ({
            ...current,
            audio: seconds === null ? null : file,
            seconds: seconds ?? song?.seconds ?? null,
            title: current.title || (file?.name.replace(/\.\w+$/, '') ?? ''),
        }));
    };

    return (
        <Sheet title={t(song ? 'songs.edit' : 'songs.add')} onClose={onClose}>
            <form
                className="fields"
                onSubmit={(event) => {
                    event.preventDefault();
                    post(song ? `/songs/${song.id}` : '/songs', { preserveScroll: true, onSuccess: onClose });
                }}
            >
                <Field label={t('songs.audio')} type="file" className="file" accept=".mp3,.m4a,audio/mpeg,audio/mp4" required={!song} hint={song ? t('songs.audio_keep') : t('songs.audio_hint')} error={unreadable ? t('songs.unreadable') : (errors.audio ?? errors.seconds)} onChange={(event) => choose(event.target.files?.[0] ?? null)} />
                {data.seconds !== null && <p className="note">{t('songs.length')} {clock(data.seconds)}</p>}
                <Field label={t('songs.title')} required maxLength={100} value={data.title} error={errors.title} onChange={(event) => setData('title', event.target.value)} />
                <Field label={t('songs.style')} maxLength={100} placeholder={t('songs.style_example')} value={data.style} error={errors.style} onChange={(event) => setData('style', event.target.value)} />
                <Select label={t('songs.song_category_id')} value={data.song_category_id} error={errors.song_category_id} onChange={(value) => setData('song_category_id', Number(value))}>
                    {categories.map((category) => <option key={category.id} value={category.id}>{category.name}</option>)}
                </Select>
                <Select label={t('songs.song_licence_id')} value={data.song_licence_id} error={errors.song_licence_id} onChange={(value) => setData('song_licence_id', value ? Number(value) : '')}>
                    <option value="">{t('songs.no_licence')}</option>
                    {licences.map((licence) => <option key={licence.id} value={licence.id}>{licence.name}</option>)}
                </Select>
                <Switch label={t('songs.published')} about={t('songs.published_about')} checked={data.published} onChange={(on) => setData('published', on)} />
                <div className="row">
                    <button className="button primary" disabled={processing || unreadable}>{progress ? `${progress.percentage}%` : t('common.save')}</button>
                </div>
            </form>
            {song && me.may('songs.delete') && (
                <>
                    <hr />
                    <Remove url={`/songs/${song.id}`} name={song.title} onDone={onClose} />
                </>
            )}
        </Sheet>
    );
}

function CategoryForm({ category, locales, onClose }: { category: Category | null; locales: Record<string, string>; onClose: () => void }) {
    const { t } = useText();
    const me = useMe();
    const { data, setData, post, put, processing, errors } = useForm({ names: category?.names ?? Object.fromEntries(Object.keys(locales).map((code) => [code, ''])) });

    return (
        <Sheet title={t(category ? 'songs.category_edit' : 'songs.category_add')} onClose={onClose}>
            <form
                className="fields"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (category) put(`/songs/categories/${category.id}`, { onSuccess: onClose });
                    else post('/songs/categories', { onSuccess: onClose });
                }}
            >
                {Object.entries(locales).map(([code, name]) => (
                    <Field key={code} label={name} lang={code} required maxLength={40} value={data.names[code] ?? ''} error={(errors as Record<string, string>)[`names.${code}`]} onChange={(event) => setData('names', { ...data.names, [code]: event.target.value })} />
                ))}
                <div className="row">
                    <button className="button primary" disabled={processing}>{t('common.save')}</button>
                </div>
            </form>
            {category && me.may('songs.delete') && (
                <>
                    <hr />
                    <Remove url={`/songs/categories/${category.id}`} name={category.name} onDone={onClose} />
                </>
            )}
        </Sheet>
    );
}

function LicenceForm({ licence, onClose }: { licence: Licence | null; onClose: () => void }) {
    const { t } = useText();
    const me = useMe();
    const { data, setData, post, put, processing, errors } = useForm({ name: licence?.name ?? '', holder: licence?.holder ?? '', reference: licence?.reference ?? '', expires_on: licence?.expires_on ?? '' });

    return (
        <Sheet title={t(licence ? 'songs.licence_edit' : 'songs.licence_add')} onClose={onClose}>
            <form
                className="fields"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (licence) put(`/songs/licences/${licence.id}`, { onSuccess: onClose });
                    else post('/songs/licences', { onSuccess: onClose });
                }}
            >
                <Field label={t('songs.name')} required maxLength={120} placeholder={t('songs.name_example')} value={data.name} error={errors.name} onChange={(event) => setData('name', event.target.value)} />
                <Field label={t('songs.holder')} maxLength={120} value={data.holder} error={errors.holder} onChange={(event) => setData('holder', event.target.value)} />
                <Field label={t('songs.reference')} maxLength={200} value={data.reference} error={errors.reference} onChange={(event) => setData('reference', event.target.value)} />
                <Field label={t('songs.expires_on')} type="date" hint={t('songs.expires_hint')} value={data.expires_on} error={errors.expires_on} onChange={(event) => setData('expires_on', event.target.value)} />
                <div className="row">
                    <button className="button primary" disabled={processing}>{t('common.save')}</button>
                </div>
            </form>
            {licence && me.may('songs.delete') && (
                <>
                    <hr />
                    <Remove url={`/songs/licences/${licence.id}`} name={licence.name} onDone={onClose} />
                </>
            )}
        </Sheet>
    );
}

export default function Songs({ tab, counts, songs, categories, licences, locales }: Props) {
    const { t, format } = useText();
    const me = useMe();
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState<{ id: number | null } | null>(null);
    const [playing, setPlaying] = useState<number | null>(null);
    const player = useRef<HTMLAudioElement>(null);
    const words = query.trim().toLowerCase();
    const shown = songs.filter((song) => `${song.title} ${song.style ?? ''} ${song.category}`.toLowerCase().includes(words));
    const mayEdit = me.may('songs.edit');
    const ADD = { songs: 'songs.add', categories: 'songs.category_add', licences: 'songs.licence_add' };
    const close = () => setOpen(null);

    // Tukar tab atau padam lagu yang sedang dimainkan: muzik berhenti.
    useEffect(() => {
        if (playing && !songs.some((song) => song.id === playing)) setPlaying(null);
    }, [songs, playing]);

    const toggle = (song: Song) => {
        if (playing === song.id) {
            player.current?.pause();
            setPlaying(null);
        } else if (player.current) {
            player.current.src = song.audio;
            player.current.play().catch(() => setPlaying(null));
            setPlaying(song.id);
        }
    };

    const list = (columns: string, heads: string[], rows: ReactNode, empty: string | false) => (
        <div className="list" style={{ '--columns': columns } as CSSProperties}>
            {!empty && <div className="list-head">{heads.map((head) => <span key={head}>{head}</span>)}</div>}
            {rows}
            {empty && <p className="nil">{empty}</p>}
        </div>
    );

    return (
        <Page
            title={t('modules.songs.name')}
            about={t('modules.songs.about')}
            action={me.may('songs.add') && (
                <button type="button" className="button primary" onClick={() => setOpen({ id: null })}>
                    <Icon name="plus" />
                    {t(ADD[tab])}
                </button>
            )}
            tabs={<Tabs current={tab} items={TABS.map((key) => ({ key, label: t(`songs.tabs.${key}`), href: `/songs?tab=${key}`, count: counts[key] }))} />}
        >
            <audio ref={player} onEnded={() => setPlaying(null)} />
            <Card className="fill">
                {tab === 'songs' && songs.length > 0 && (
                    <div className="tools">
                        <input className="text" type="search" value={query} placeholder={t('songs.search')} aria-label={t('songs.search')} onChange={(event) => setQuery(event.target.value)} />
                    </div>
                )}
                {tab === 'songs' &&
                    list('36px 1.6fr 1fr 70px 130px 36px', ['', t('songs.title'), t('songs.song_category_id'), t('songs.length'), t('common.status')], shown.map((song) => (
                        <div key={song.id} className="list-row song">
                            <button type="button" className="icon-button" aria-label={t(playing === song.id ? 'songs.pause' : 'songs.play', { title: song.title })} onClick={() => toggle(song)}>
                                <Icon name={playing === song.id ? 'pause' : 'play'} />
                            </button>
                            <span className="twin">
                                <b>{song.title}</b>
                                <small>{song.style}</small>
                            </span>
                            <span className="quiet">{song.category}</span>
                            <span className="quiet">{clock(song.seconds)}</span>
                            <State kind={song.published ? (song.licensed ? 'ok' : 'bad') : 'off'}>{t(song.published ? (song.licensed ? 'songs.published' : 'songs.licence_ended') : 'songs.draft')}</State>
                            {mayEdit && (
                                <button type="button" className="icon-button" aria-label={`${t('songs.edit')}: ${song.title}`} onClick={() => setOpen({ id: song.id })}>
                                    <Icon name="pen" />
                                </button>
                            )}
                        </div>
                    )), shown.length === 0 && t(words ? 'common.no_match' : 'songs.empty'))}

                {tab === 'categories' &&
                    list('1.6fr 1fr 20px', [t('songs.name'), t('songs.tabs.songs')], categories.map((category) => (
                        <button key={category.id} type="button" className="list-row" disabled={!mayEdit} onClick={() => setOpen({ id: category.id })}>
                            <span className="main"><Chip icon="tag" /><span>{category.name}</span></span>
                            <span className="quiet">{t('songs.count', { n: category.songs })}</span>
                            {mayEdit && <span className="go"><Icon name="go" /></span>}
                        </button>
                    )), categories.length === 0 && t('common.nothing'))}

                {tab === 'licences' &&
                    list('1.4fr 1fr 80px 1fr 110px 20px', [t('songs.name'), t('songs.holder'), t('songs.tabs.songs'), t('songs.expires_on'), t('common.status')], licences.map((licence) => (
                        <button key={licence.id} type="button" className="list-row" disabled={!mayEdit} onClick={() => setOpen({ id: licence.id })}>
                            <span className="main"><Chip icon="shield" /><span>{licence.name}</span></span>
                            <span className="quiet">{licence.holder}</span>
                            <span className="quiet">{t('songs.count', { n: licence.songs })}</span>
                            <span className="quiet">{licence.expires_on ? format(licence.expires_on, { day: 'numeric', month: 'long', year: 'numeric' }) : t('songs.no_expiry')}</span>
                            <State kind={licence.valid ? 'ok' : 'bad'}>{t(licence.valid ? 'songs.valid' : 'songs.ended')}</State>
                            {mayEdit && <span className="go"><Icon name="go" /></span>}
                        </button>
                    )), licences.length === 0 && t('songs.licence_empty'))}
            </Card>

            {open && tab === 'songs' && <SongForm song={songs.find((song) => song.id === open.id) ?? null} categories={categories} licences={licences} onClose={close} />}
            {open && tab === 'categories' && <CategoryForm category={categories.find((category) => category.id === open.id) ?? null} locales={locales} onClose={close} />}
            {open && tab === 'licences' && <LicenceForm licence={licences.find((licence) => licence.id === open.id) ?? null} onClose={close} />}
        </Page>
    );
}

Songs.layout = inShell;
