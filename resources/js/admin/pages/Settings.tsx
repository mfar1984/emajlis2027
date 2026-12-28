import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import type { IconName } from '../icons';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { iconOf, toneOf, useLogText } from '../logs';
import { Frame, PasswordCheck, Row, Rows } from '../settings';
import type { LogRow, Shared } from '../types';
import { Avatar, Card, Chip, Field, Icon, Logo, Select, State, Switch, Tabs, TextArea } from '../ui';

const TABS = ['general', 'languages', 'email', 'albums', 'security', 'keys', 'attacks'] as const;

type Tab = (typeof TABS)[number];
type Nullable<Key extends string> = Record<Key, string | null>;
type General = { name: string; maintenance: boolean } & Nullable<'whatsapp' | 'tiktok' | 'instagram' | 'facebook' | 'description' | 'notice' | 'company' | 'ssm' | 'address' | 'email' | 'hours'>;
type Languages = { default_locale: string; site_locale: string; hidden_locales: string[] };
type Email = Nullable<'from_name' | 'from_address' | 'reply_to'>;
type Albums = { delete_albums: boolean; album_grace: number };
type Security = { require_two_factor: boolean; login_attempts: number; lock_minutes: number; idle_minutes: number; password_min: number; password_mixed: boolean; password_numbers: boolean; password_symbols: boolean };
type Keys = { confirm_password: boolean; mail_changes: boolean; daily_check: boolean; remind_months: number };
type Attacks = { auto_block: boolean; block_after: number; block_hours: number; trap: boolean; alarm: boolean };

type ImageKind = 'logo' | 'icon' | 'share';
type Brand = { images: Record<ImageKind, { url: string | null; own: boolean }>; title: string; description: string; language: string; notice: string };
type AlbumFacts = { mail: boolean; waiting: number; notice: number; last: number };
type SecurityFacts = { mine: boolean; protected: number; staff: number; lockChoices: number[]; idleChoices: number[] };
type KeyFacts = { services: { key: string; saved: boolean; ending: string | null; changed: string | null; due: string | null }[] | null; recent: LogRow[] | null; remindChoices: number[] };
type AttackFacts = {
    days: { date: string; count: number }[];
    kinds: { key: string; count: number }[];
    blocked: { id: number; address: string; reason: string; actor: string | null; until: string | null }[];
    mine: string;
    afterChoices: number[];
    hourChoices: number[];
    alarmAt: number;
    alarmHours: number;
};

type Props = {
    tab: Tab;
    values: General | Languages | Email | Albums | Security | Keys | Attacks;
    siteLocales: Record<string, string>;
    brand: Brand | null;
    album: AlbumFacts | null;
    security: SecurityFacts | null;
    keys: KeyFacts | null;
    attacks: AttackFacts | null;
};

const SERVICE_ICONS: Record<string, IconName> = { chip: 'pay', r2: 'cam', smtp: 'mail', whatsapp: 'chat' };

const saving = { preserveScroll: true, preserveState: 'errors' } as const;

/** Kunci borang bagi staf yang hanya boleh melihat. */
const useLocked = () => !useMe().may('settings.edit');

/** Dimuat naik sebaik dipilih, berasingan daripada butang Simpan. */
function ImageRow({ kind, image, children }: { kind: ImageKind; image: Brand['images'][ImageKind]; children: ReactNode }) {
    const { t } = useText();
    const locked = useLocked();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();
    const options = { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => setError(undefined), onError: (errors: Record<string, string>) => setError(errors.image) };

    return (
        <Row label={t(`settings.${kind}`)} hint={t(`settings.${kind}_hint`)} top>
            <div className="picture">
                {children}
                {!locked && (
                    <label className="button">
                        <input
                            className="sr"
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            disabled={busy}
                            aria-label={`${t('settings.change_image')}: ${t(`settings.${kind}`)}`}
                            onChange={(event) => {
                                const file = event.target.files?.[0];
                                event.target.value = '';
                                if (file) router.post(`/settings/images/${kind}`, { image: file }, { ...options, forceFormData: true });
                            }}
                        />
                        {t(busy ? 'settings.uploading' : 'settings.change_image')}
                    </label>
                )}
                {!locked && image.own && <button type="button" className="link" disabled={busy} onClick={() => router.delete(`/settings/images/${kind}`, options)}>{t('settings.original_image')}</button>}
            </div>
            {error && <p className="error" role="alert">{error}</p>}
        </Row>
    );
}

function GeneralTab({ values, brand }: { values: General; brand: Brand }) {
    const { t } = useText();
    const { site } = usePage<Shared>().props;
    const locked = useLocked();
    const form = useForm<General>(values);
    const { data, setData, errors } = form;
    const text = (key: Exclude<keyof General, 'maintenance'>) => ({ disabled: locked, value: data[key] ?? '', error: errors[key] });
    const type = (key: Exclude<keyof General, 'maintenance'>) => ({ ...text(key), onChange: (event: { target: { value: string } }) => setData(key, event.target.value) });
    const { logo, icon, share } = brand.images;

    return (
        <Frame form={form} submit={() => form.put('/settings/general', saving)}>
            <Rows title={t('settings.identity')}>
                <Field label={t('settings.name')} required maxLength={40} hint={t('settings.name_hint')} {...type('name')} />
                <ImageRow kind="logo" image={logo}>
                    <span className="logo-box">{logo.url ? <img src={logo.url} alt={data.name} /> : <><Logo /><b>{data.name}</b></>}</span>
                </ImageRow>
                <ImageRow kind="icon" image={icon}>
                    <span className="tab-box"><img src={icon.url ?? ''} alt="" /><span>{data.name}</span><Icon name="x" /></span>
                </ImageRow>
                <TextArea label={t('settings.description')} hint={t('settings.description_hint', { language: brand.language })} placeholder={brand.description} maxLength={300} {...text('description')} onChange={(value) => setData('description', value)} />
                <Row label={t('settings.google')} hint={t('settings.live')} top>
                    <div className="google"><small>{site.url}</small><b>{`${brand.title} | ${data.name}`}</b><p>{data.description || brand.description}</p></div>
                </Row>
                <ImageRow kind="share" image={share}>
                    <img className="share-box" src={share.url ?? ''} alt="" />
                </ImageRow>
            </Rows>
            <Rows title={t('settings.contact')}>
                <Field label={t('settings.whatsapp')} type="tel" hint={t('settings.whatsapp_hint')} {...type('whatsapp')} />
                <Field label={t('settings.email')} type="email" hint={t('settings.email_hint')} {...type('email')} />
                <Field label={t('settings.hours')} maxLength={120} placeholder={t('settings.hours_example')} {...type('hours')} />
                {(['tiktok', 'instagram', 'facebook'] as const).map((key) => <Field key={key} label={t(`settings.${key}`)} type="url" placeholder="https://" hint={t('settings.link_hint')} {...type(key)} />)}
            </Rows>
            <Rows title={t('settings.company_card')}>
                <Field label={t('settings.company')} maxLength={120} hint={t('settings.company_hint')} {...type('company')} />
                <Field label={t('settings.ssm')} maxLength={60} {...type('ssm')} />
                <TextArea label={t('settings.address')} maxLength={300} {...text('address')} onChange={(value) => setData('address', value)} />
                <Row label={t('settings.footer')} hint={t('settings.footer_about')} top>
                    <div className="footer-preview">
                        <b>{data.name}</b>
                        {(['company', 'ssm', 'address', 'email', 'whatsapp', 'hours'] as const).map((key) => <span key={key} className={data[key] ? '' : 'empty'}>{data[key] || `[${t(`settings.${key}`)}]`}</span>)}
                    </div>
                </Row>
            </Rows>
            <Rows title={t('settings.public')}>
                <Switch label={t('settings.maintenance')} about={t('settings.maintenance_about')} disabled={locked} checked={data.maintenance} onChange={(on) => setData('maintenance', on)} />
                {data.maintenance && <TextArea label={t('settings.notice')} hint={t('settings.notice_hint')} placeholder={brand.notice} rows={2} maxLength={500} {...text('notice')} onChange={(value) => setData('notice', value)} />}
            </Rows>
        </Frame>
    );
}

function LanguagesTab({ values, siteLocales }: { values: Languages; siteLocales: Record<string, string> }) {
    const { t } = useText();
    const { locales } = usePage<Shared>().props;
    const locked = useLocked();
    const form = useForm<Languages>(values);
    const { data, setData, errors } = form;

    return (
        <Frame form={form} submit={() => form.put('/settings/languages', saving)}>
            <Rows title={t('settings.public')} footer={<span>{t('settings.site_locales_about')}</span>}>
                <Select
                    label={t('settings.site_locale')}
                    hint={t('settings.site_locale_hint')}
                    disabled={locked}
                    value={data.site_locale}
                    error={errors.site_locale}
                    onChange={(value) => setData((now) => ({ ...now, site_locale: value, hidden_locales: now.hidden_locales.filter((code) => code !== value) }))}
                >
                    {Object.entries(siteLocales).map(([code, name]) => <option key={code} value={code}>{name}</option>)}
                </Select>
                {Object.entries(siteLocales).map(([code, name]) => (
                    <Switch
                        key={code}
                        label={name}
                        about={code === data.site_locale ? t('settings.always_on') : undefined}
                        disabled={locked || code === data.site_locale}
                        checked={!data.hidden_locales.includes(code)}
                        onChange={(on) => setData('hidden_locales', on ? data.hidden_locales.filter((other) => other !== code) : [...data.hidden_locales, code])}
                    />
                ))}
            </Rows>
            <Rows title={t('settings.panel_language')}>
                <Select label={t('settings.default_locale')} hint={t('settings.default_locale_hint')} disabled={locked} value={data.default_locale} error={errors.default_locale} onChange={(value) => setData('default_locale', value)}>
                    {Object.entries(locales).map(([code, name]) => <option key={code} value={code}>{name}</option>)}
                </Select>
            </Rows>
        </Frame>
    );
}

function EmailTab({ values }: { values: Email }) {
    const { t } = useText();
    const me = useMe();
    const locked = useLocked();
    const form = useForm<Email>(values);
    const { data, setData, errors } = form;
    const type = (key: keyof Email) => ({ disabled: locked, value: data[key] ?? '', error: errors[key], onChange: (event: { target: { value: string } }) => setData(key, event.target.value) });

    return (
        <Frame
            form={form}
            submit={() => form.put('/settings/email', saving)}
            after={me.may('integrations.view') && (
                <Rows title={t('settings.mail_server')}>
                    <Row label={t('settings.connection')} hint={t('settings.connection_hint')}><Link className="button" href="/integrations?tab=smtp">{t('settings.manage')}</Link></Row>
                </Rows>
            )}
        >
            <Rows title={t('settings.sender')}>
                <Field label={t('settings.from_name')} required maxLength={80} {...type('from_name')} />
                <Field label={t('settings.from_address')} type="email" required hint={t('settings.from_address_hint')} {...type('from_address')} />
                <Field label={t('settings.reply_to')} type="email" hint={t('settings.reply_to_hint')} {...type('reply_to')} />
                <Row label={t('settings.preview')} top>
                    <div className="mail-preview">
                        <Avatar name={data.from_name || '?'} />
                        <span><b>{data.from_name}</b><small>{data.from_address}</small>{t('settings.preview_subject')}</span>
                    </div>
                </Row>
            </Rows>
        </Frame>
    );
}

function AlbumsTab({ values, facts }: { values: Albums; facts: AlbumFacts }) {
    const { t, lines } = useText();
    const locked = useLocked();
    const form = useForm<Albums>(values);
    const { data, setData, errors } = form;
    const steps = { notice: facts.notice, end: 0, last: facts.last, gone: data.album_grace };

    return (
        <Frame form={form} submit={() => form.put('/settings/albums', saving)}>
            <Rows title={t('settings.auto_delete')} footer={<span>{t(data.delete_albums ? 'settings.album_safe' : 'settings.album_off')}</span>}>
                <Switch label={t('settings.delete_albums')} about={t('settings.delete_albums_about')} disabled={locked} checked={data.delete_albums} onChange={(on) => setData('delete_albums', on)} />
                {data.delete_albums && (
                    <>
                        <Field label={t('settings.album_grace')} type="number" min={14} max={365} required disabled={locked} hint={t('settings.album_grace_hint')} value={data.album_grace || ''} error={errors.album_grace} onChange={(event) => setData('album_grace', Number(event.target.value))} />
                        <Row label={t('settings.album_steps')} top>
                            <ol className="timeline">
                                {(Object.keys(steps) as (keyof typeof steps)[]).map((key) => {
                                    const [title, about] = lines(`settings.album_step.${key}`);

                                    return <li key={key}><b>{title}</b><small>{about.replace(':n', String(steps[key]))}</small></li>;
                                })}
                            </ol>
                        </Row>
                    </>
                )}
            </Rows>
        </Frame>
    );
}

function SecurityTab({ values, facts }: { values: Security; facts: SecurityFacts }) {
    const { t } = useText();
    const locked = useLocked();
    const form = useForm<Security>(values);
    const { data, setData, errors } = form;

    return (
        <Frame form={form} submit={() => form.put('/settings/security', saving)}>
            <Rows title={t('settings.sign_in')}>
                <Field label={t('settings.login_attempts')} type="number" min={3} max={20} required disabled={locked} hint={t('settings.login_attempts_hint')} value={data.login_attempts || ''} error={errors.login_attempts} onChange={(event) => setData('login_attempts', Number(event.target.value))} />
                <Select label={t('settings.lock_minutes')} disabled={locked} hint={t('settings.lock_minutes_hint')} value={data.lock_minutes} error={errors.lock_minutes} onChange={(value) => setData('lock_minutes', Number(value))}>
                    {facts.lockChoices.map((n) => <option key={n} value={n}>{t('settings.minutes', { n })}</option>)}
                </Select>
                <Select label={t('settings.idle_minutes')} disabled={locked} hint={t('settings.idle_minutes_hint')} value={data.idle_minutes} error={errors.idle_minutes} onChange={(value) => setData('idle_minutes', Number(value))}>
                    {facts.idleChoices.map((n) => <option key={n} value={n}>{n ? t('settings.idle_after', { n }) : t('logs.fields.no')}</option>)}
                </Select>
            </Rows>
            <Rows title={t('settings.passwords')} note={t('settings.passwords_about')}>
                <Field label={t('settings.password_min')} type="number" min={8} max={64} required disabled={locked} hint={t('settings.password_min_hint')} value={data.password_min || ''} error={errors.password_min} onChange={(event) => setData('password_min', Number(event.target.value))} />
                {(['password_mixed', 'password_numbers', 'password_symbols'] as const).map((key) => <Switch key={key} label={t(`settings.${key}`)} disabled={locked} checked={data[key]} onChange={(on) => setData(key, on)} />)}
            </Rows>
            <Rows title={t('two_factor.title')} footer={<span>{t('two_factor.coverage', { on: facts.protected, total: facts.staff })}</span>}>
                <Row label={t('settings.my_account')} hint={t('two_factor.about')}>
                    <div className="row">
                        <State kind={facts.mine ? 'ok' : 'off'}>{t(facts.mine ? 'two_factor.is_on' : 'two_factor.is_off')}</State>
                        <Link className="button" href="/account">{t(facts.mine ? 'two_factor.manage' : 'two_factor.start')}</Link>
                    </div>
                </Row>
                <Switch label={t('settings.require_two_factor')} about={t(facts.mine || data.require_two_factor ? 'settings.require_two_factor_about' : 'settings.require_two_factor_self')} disabled={locked || (!facts.mine && !values.require_two_factor)} checked={data.require_two_factor} onChange={(on) => setData('require_two_factor', on)} />
                {errors.require_two_factor && <p className="error">{errors.require_two_factor}</p>}
            </Rows>
        </Frame>
    );
}

function KeysTab({ values, facts }: { values: Keys; facts: KeyFacts }) {
    const { t, day, time, format } = useText();
    const { actor, sentence } = useLogText();
    const me = useMe();
    const locked = useLocked();
    const form = useForm<Keys>(values);
    const { data, setData, errors } = form;
    const [asking, setAsking] = useState(false);
    const date = (value: string) => format(value, { day: 'numeric', month: 'short', year: 'numeric' });

    const save = (password = '') => {
        form.transform((now) => ({ ...now, current_password: password }));
        form.put('/settings/keys', saving);
    };

    return (
        <>
            <Frame
                form={form}
                // Sesiapa di komputer yang terbuka boleh mematikan perlindungan ini, jadi kata laluan diminta untuk mematikannya.
                submit={() => (values.confirm_password && !data.confirm_password ? setAsking(true) : save())}
                before={
                    <Card title={t('settings.saved_keys')} footer={<span>{t(facts.services ? 'settings.saved_keys_about' : 'settings.no_integrations')}</span>}>
                        {facts.services && (
                            <div className="lines">
                                {facts.services.map((service) => {
                                    const label = t(`integrations.${{ chip: 'secret', r2: 'r2_secret', smtp: 'password', whatsapp: 'token' }[service.key]}`);

                                    return (
                                        <div key={service.key}>
                                            <Chip icon={SERVICE_ICONS[service.key]} />
                                            <span className="words">
                                                <b>{t(`integrations.tabs.${service.key}`)}</b>
                                                <small>{!service.saved ? t('settings.no_key') : service.ending ? t('settings.key_ending', { name: label, end: service.ending }) : t('settings.key_saved', { name: label })}</small>
                                            </span>
                                            {service.changed && (
                                                <span className="dates">
                                                    <small>{t('settings.changed_on', { date: date(service.changed) })}</small>
                                                    {service.due && (new Date(service.due) < new Date() ? <State kind="wait">{t('settings.due_now')}</State> : <small>{t('settings.due_on', { date: date(service.due) })}</small>)}
                                                </span>
                                            )}
                                            {me.may('integrations.edit') && <Link className="button" href={`/integrations?tab=${service.key}&change=1`} aria-label={`${t(service.saved ? 'settings.change' : 'settings.connect')}: ${t(`integrations.tabs.${service.key}`)}`}>{t(service.saved ? 'settings.change' : 'settings.connect')}</Link>}
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </Card>
                }
                after={facts.recent && (
                    <Card
                        title={t('settings.recent_keys')}
                        aside={<Link className="link" href="/logs?tab=security&kind=access">{t('common.view_all')}</Link>}
                        footer={<><span>{t('settings.who_may')}</span>{me.may('roles.view') && <Link className="link" href="/roles">{t('settings.manage_roles')}</Link>}</>}
                    >
                        <div className="lines">
                            {facts.recent.map((log) => <div key={log.id}><Chip icon={iconOf(log)} tone={toneOf(log)} /><span className="words"><b>{actor(log)} {sentence(log)}</b><small>{day(log.at)}, {time(log.at)}</small></span></div>)}
                            {facts.recent.length === 0 && <p className="nil">{t('common.nothing')}</p>}
                        </div>
                    </Card>
                )}
            >
                <Rows title={t('settings.protect_keys')}>
                    {(['confirm_password', 'mail_changes', 'daily_check'] as const).map((key) => <Switch key={key} label={t(`settings.${key}`)} about={t(`settings.${key}_hint`)} disabled={locked} checked={data[key]} onChange={(on) => setData(key, on)} />)}
                    <Switch label={t('settings.signed_calls')} about={t('settings.signed_calls_hint')} disabled checked onChange={() => {}} />
                    <Select label={t('settings.remind_months')} hint={t('settings.remind_months_hint')} disabled={locked} value={data.remind_months} error={errors.remind_months} onChange={(value) => setData('remind_months', Number(value))}>
                        {facts.remindChoices.map((n) => <option key={n} value={n}>{n ? t('settings.every_months', { n }) : t('settings.never')}</option>)}
                    </Select>
                </Rows>
            </Frame>
            {asking && <PasswordCheck ask title={t('integrations.confirm')} about={t('integrations.confirm_about')} action={t('common.save')} busy={form.processing} onClose={() => setAsking(false)} onConfirm={save} />}
        </>
    );
}

function BlockedCard({ facts }: { facts: AttackFacts }) {
    const { t, day, time } = useText();
    const locked = useLocked();
    const form = useForm({ ip: '' });
    const [opening, setOpening] = useState<number | null>(null);

    return (
        <Card title={t('settings.blocked')} footer={<span>{t('settings.blocked_about', { ip: facts.mine })}</span>}>
            <div className="lines">
                {facts.blocked.map((row) => (
                    <div key={row.id}>
                        <span className="words">
                            <b>{row.address}</b>
                            <small>{row.actor ? t('settings.blocked_by', { name: row.actor }) : t(`settings.kinds.${row.reason}`)}. {row.until ? t('settings.until', { time: `${day(row.until)}, ${time(row.until)}` }) : t('settings.until_opened')}</small>
                        </span>
                        {!locked && <button type="button" className="button" disabled={opening === row.id} aria-label={`${t('settings.unblock')} ${row.address}`} onClick={() => router.delete(`/settings/blocked/${row.id}`, { preserveScroll: true, preserveState: true, onStart: () => setOpening(row.id), onFinish: () => setOpening(null) })}>{t('settings.unblock')}</button>}
                    </div>
                ))}
                {facts.blocked.length === 0 && <p className="nil">{t('settings.blocked_none')}</p>}
            </div>
            {!locked && (
                <form
                    className="rows add"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post('/settings/blocked', { preserveScroll: true, preserveState: true, onSuccess: () => form.reset() });
                    }}
                >
                    <Row label={t('settings.block_other')}>
                        <div className="join">
                            <input className="text" aria-label={t('settings.block_other')} placeholder="203.0.113.10" autoComplete="off" required maxLength={45} value={form.data.ip} aria-invalid={Boolean(form.errors.ip)} onChange={(event) => form.setData('ip', event.target.value.trim())} />
                            <button className="button" disabled={form.processing}>{t('settings.block')}</button>
                        </div>
                        {form.errors.ip && <p className="error" role="alert">{form.errors.ip}</p>}
                    </Row>
                </form>
            )}
        </Card>
    );
}

function AttacksTab({ values, facts }: { values: Attacks; facts: AttackFacts }) {
    const { t, lines, format } = useText();
    const me = useMe();
    const locked = useLocked();
    const form = useForm<Attacks>(values);
    const { data, setData, errors } = form;
    const total = facts.days.reduce((sum, one) => sum + one.count, 0);
    const peak = Math.max(1, ...facts.days.map((one) => one.count));
    const most = Math.max(1, ...facts.kinds.map((one) => one.count));

    return (
        <Frame
            form={form}
            submit={() => form.put('/settings/attacks', saving)}
            before={
                <Card title={t('settings.blocked_attempts')} aside={me.may('logs.view') && <Link className="link" href="/logs?tab=security&kind=attacks">{t('settings.open_log')}</Link>}>
                    <div className="attempts">
                        <div className="total"><b>{total}</b><span>{t(total ? 'settings.attempts_some' : 'settings.attempts_none')}</span></div>
                        <ol className="week">
                            {facts.days.map((one) => <li key={one.date}><b>{one.count}</b><i style={{ height: Math.round((one.count / peak) * 92) }} /><small>{format(`${one.date}T12:00:00+08:00`, { day: 'numeric', month: 'numeric' })}</small></li>)}
                        </ol>
                        <ul className="tally">
                            {facts.kinds.map((one) => <li key={one.key}><span>{t(`settings.kinds.${one.key}`)}</span><b>{one.count}</b><i><u style={{ width: `${(one.count / most) * 100}%` }} /></i></li>)}
                        </ul>
                    </div>
                </Card>
            }
            after={
                <>
                    <BlockedCard facts={facts} />
                    <Card title={t('settings.base')} aside={<small>{t('settings.base_about')}</small>}>
                        <div className="base">
                            {['sql', 'xss', 'csrf'].map((key) => {
                                const [title, about] = lines(`settings.base_items.${key}`);

                                return <div key={key}><State kind="ok">{title}</State><small>{about}</small></div>;
                            })}
                        </div>
                    </Card>
                </>
            }
        >
            <Rows title={t('settings.auto')}>
                <Switch label={t('settings.auto_block')} about={t('settings.auto_block_hint')} disabled={locked} checked={data.auto_block} onChange={(on) => setData('auto_block', on)} />
                {data.auto_block && (
                    <Select label={t('settings.block_after')} hint={t('settings.block_after_hint')} disabled={locked} value={data.block_after} error={errors.block_after} onChange={(value) => setData('block_after', Number(value))}>
                        {facts.afterChoices.map((n) => <option key={n} value={n}>{t('settings.attempts', { n })}</option>)}
                    </Select>
                )}
                <Switch label={t('settings.trap')} about={t('settings.trap_hint')} disabled={locked} checked={data.trap} onChange={(on) => setData('trap', on)} />
                {(data.auto_block || data.trap) && (
                    <Select label={t('settings.block_hours')} disabled={locked} value={data.block_hours} error={errors.block_hours} onChange={(value) => setData('block_hours', Number(value))}>
                        {facts.hourChoices.map((n) => <option key={n} value={n}>{n > 24 ? t('settings.days_n', { n: n / 24 }) : t('settings.hours_n', { n })}</option>)}
                    </Select>
                )}
                <Switch label={t('settings.alarm')} about={t('settings.alarm_hint', { n: facts.alarmAt, hours: facts.alarmHours })} disabled={locked} checked={data.alarm} onChange={(on) => setData('alarm', on)} />
            </Rows>
        </Frame>
    );
}

export default function Settings({ tab, values, siteLocales, brand, album, security, keys, attacks }: Props) {
    const { t } = useText();

    return (
        <Page
            title={t('modules.settings.name')}
            about={t('modules.settings.about')}
            tabs={<Tabs current={tab} items={TABS.map((key) => ({ key, label: t(`settings.tabs.${key}`), href: `/settings?tab=${key}` }))} />}
        >
            {tab === 'general' && (values as General).maintenance && (
                <p className="warning">
                    <Icon name="alert" />
                    {t('settings.maintenance_on')}
                </p>
            )}
            {tab === 'albums' && album && (values as Albums).delete_albums && (!album.mail || album.waiting > 0) && (
                <p className="warning">
                    <Icon name="alert" />
                    <span>{[!album.mail && t('settings.album_no_mail'), album.waiting > 0 && t('settings.album_stuck', { n: album.waiting })].filter(Boolean).join(' ')}</span>
                </p>
            )}
            {tab === 'general' && brand && <GeneralTab key={tab} values={values as General} brand={brand} />}
            {tab === 'languages' && <LanguagesTab key={tab} values={values as Languages} siteLocales={siteLocales} />}
            {tab === 'email' && <EmailTab key={tab} values={values as Email} />}
            {tab === 'albums' && album && <AlbumsTab key={tab} values={values as Albums} facts={album} />}
            {tab === 'security' && security && <SecurityTab key={tab} values={values as Security} facts={security} />}
            {tab === 'keys' && keys && <KeysTab key={tab} values={values as Keys} facts={keys} />}
            {tab === 'attacks' && attacks && <AttacksTab key={tab} values={values as Attacks} facts={attacks} />}
        </Page>
    );
}

Settings.layout = inShell;
