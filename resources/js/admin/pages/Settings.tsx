import { useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { TwoFactorSummary } from '../two-factor';
import type { Shared } from '../types';
import { Avatar, Card, Chip, Field, Icon, Select, Switch, Tabs, TextArea } from '../ui';

const TABS = ['general', 'security', 'company', 'languages', 'albums', 'email'] as const;

type Tab = (typeof TABS)[number];
type General = { name: string; whatsapp: string | null; tiktok: string | null; instagram: string | null; maintenance: boolean };
type Company = Record<'company' | 'ssm' | 'address' | 'email' | 'hours', string | null>;
type Languages = { default_locale: string; site_locale: string; hidden_locales: string[] };
type Email = { from_name: string | null; from_address: string | null; reply_to: string | null };
type Albums = { delete_albums: boolean; album_grace: number };
type AlbumFacts = { mail: boolean; waiting: number; notice: number; last: number };
type Security = { require_two_factor: boolean; login_attempts: number; lock_minutes: number; idle_minutes: number; password_min: number; password_mixed: boolean; password_numbers: boolean; password_symbols: boolean };
type SecurityFacts = { mine: boolean; protected: number; staff: number; lockChoices: number[]; idleChoices: number[] };
type Values = General | Security | Company | Languages | Albums | Email;

/** Borang di kiri, kesan atau pratontonnya di kanan. */
function Frame({ tab, processing, main, side, submit }: { tab: Tab; processing: boolean; main: ReactNode; side: ReactNode; submit: () => void }) {
    const { t } = useText();
    const mayEdit = useMe().may('settings.edit');

    return (
        <form
            className="duo"
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <Card title={t(`settings.tabs.${tab}`)} icon="cog" footer={mayEdit ? undefined : <span>{t('settings.read_only')}</span>}>
                <div className="box">
                    {main}
                    {mayEdit && (
                        <div className="row" style={{ marginTop: 18 }}>
                            <button className="button primary" disabled={processing}>{t('common.save')}</button>
                        </div>
                    )}
                </div>
            </Card>
            {side}
        </form>
    );
}

/** Kunci borang bagi staf yang hanya boleh melihat. */
const useLocked = () => !useMe().may('settings.edit');

function GeneralTab({ values }: { values: General }) {
    const { t } = useText();
    const locked = useLocked();
    const { data, setData, put, processing, errors } = useForm(values);

    return (
        <Frame
            tab="general"
            processing={processing}
            submit={() => put('/settings/general', { preserveScroll: true, preserveState: 'errors' })}
            main={
                <div className="fields columns-2">
                    <Field label={t('settings.name')} required maxLength={40} disabled={locked} value={data.name} error={errors.name} onChange={(event) => setData('name', event.target.value)} />
                    <Field label={t('settings.whatsapp')} type="tel" disabled={locked} hint={t('settings.whatsapp_hint')} value={data.whatsapp ?? ''} error={errors.whatsapp} onChange={(event) => setData('whatsapp', event.target.value)} />
                    <Field label={t('settings.tiktok')} type="url" disabled={locked} hint={t('settings.link_hint')} value={data.tiktok ?? ''} error={errors.tiktok} onChange={(event) => setData('tiktok', event.target.value)} />
                    <Field label={t('settings.instagram')} type="url" disabled={locked} hint={t('settings.link_hint')} value={data.instagram ?? ''} error={errors.instagram} onChange={(event) => setData('instagram', event.target.value)} />
                </div>
            }
            side={
                <Card title={t('settings.public')} icon="globe">
                    <div className="box">
                        <Switch label={t('settings.maintenance')} about={t('settings.maintenance_about')} disabled={locked} checked={data.maintenance} onChange={(on) => setData('maintenance', on)} />
                    </div>
                </Card>
            }
        />
    );
}

function SecurityTab({ values, facts }: { values: Security; facts: SecurityFacts }) {
    const { t } = useText();
    const locked = useLocked();
    const { data, setData, put, processing, errors } = useForm(values);

    return (
        <Frame
            tab="security"
            processing={processing}
            submit={() => put('/settings/security', { preserveScroll: true, preserveState: 'errors' })}
            main={
                <>
                    <h2>{t('settings.sign_in')}</h2>
                    <div className="fields columns-2 after-field">
                        <Field label={t('settings.login_attempts')} type="number" min={3} max={20} required disabled={locked} hint={t('settings.login_attempts_hint')} value={data.login_attempts || ''} error={errors.login_attempts} onChange={(event) => setData('login_attempts', Number(event.target.value))} />
                        <Select label={t('settings.lock_minutes')} disabled={locked} hint={t('settings.lock_minutes_hint')} value={data.lock_minutes} error={errors.lock_minutes} onChange={(value) => setData('lock_minutes', Number(value))}>
                            {facts.lockChoices.map((n) => <option key={n} value={n}>{t('settings.minutes', { n })}</option>)}
                        </Select>
                        <div className="whole">
                            <Select label={t('settings.idle_minutes')} disabled={locked} hint={t('settings.idle_minutes_hint')} value={data.idle_minutes} error={errors.idle_minutes} onChange={(value) => setData('idle_minutes', Number(value))}>
                                {facts.idleChoices.map((n) => <option key={n} value={n}>{n ? t('settings.idle_after', { n }) : t('logs.fields.no')}</option>)}
                            </Select>
                        </div>
                    </div>
                    <h2 style={{ marginTop: 26 }}>{t('settings.passwords')}</h2>
                    <p className="note">{t('settings.passwords_about')}</p>
                    <Field label={t('settings.password_min')} type="number" min={8} max={64} required disabled={locked} hint={t('settings.password_min_hint')} value={data.password_min || ''} error={errors.password_min} onChange={(event) => setData('password_min', Number(event.target.value))} />
                    <div className="after-field">
                        {(['password_mixed', 'password_numbers', 'password_symbols'] as const).map((key) => (
                            <Switch key={key} label={t(`settings.${key}`)} disabled={locked} checked={data[key]} onChange={(on) => setData(key, on)} />
                        ))}
                    </div>
                </>
            }
            side={
                <Card title={t('two_factor.title')} icon="shield">
                    <div className="box">
                        <TwoFactorSummary mine={facts.mine} protectedStaff={facts.protected} staff={facts.staff} />
                        <hr />
                        <Switch label={t('settings.require_two_factor')} about={t(facts.mine || data.require_two_factor ? 'settings.require_two_factor_about' : 'settings.require_two_factor_self')} disabled={locked || (!facts.mine && !values.require_two_factor)} checked={data.require_two_factor} onChange={(on) => setData('require_two_factor', on)} />
                        {errors.require_two_factor && <p className="error">{errors.require_two_factor}</p>}
                    </div>
                </Card>
            }
        />
    );
}

function CompanyTab({ values }: { values: Company }) {
    const { t } = useText();
    const { site } = usePage<Shared>().props;
    const locked = useLocked();
    const { data, setData, put, processing, errors } = useForm(values);

    return (
        <Frame
            tab="company"
            processing={processing}
            submit={() => put('/settings/company', { preserveScroll: true, preserveState: 'errors' })}
            main={
                <div className="fields columns-2">
                    <Field label={t('settings.company')} maxLength={120} disabled={locked} value={data.company ?? ''} error={errors.company} onChange={(event) => setData('company', event.target.value)} />
                    <Field label={t('settings.ssm')} maxLength={60} disabled={locked} value={data.ssm ?? ''} error={errors.ssm} onChange={(event) => setData('ssm', event.target.value)} />
                    <div className="whole">
                        <TextArea label={t('settings.address')} disabled={locked} value={data.address ?? ''} error={errors.address} onChange={(value) => setData('address', value)} />
                    </div>
                    <Field label={t('settings.email')} type="email" disabled={locked} value={data.email ?? ''} error={errors.email} onChange={(event) => setData('email', event.target.value)} />
                    <Field label={t('settings.hours')} maxLength={120} disabled={locked} placeholder={t('settings.hours_example')} value={data.hours ?? ''} error={errors.hours} onChange={(event) => setData('hours', event.target.value)} />
                </div>
            }
            side={
                <Card title={t('settings.footer')} icon="eye">
                    <div className="box">
                        <p className="note" style={{ margin: 0 }}>{t('settings.footer_about')}</p>
                        <div className="footer-preview">
                            <b>{site.name}</b>
                            {(['company', 'ssm', 'address', 'email', 'hours'] as const).map((key) => (
                                <span key={key} className={data[key] ? '' : 'empty'}>{data[key] || `[${t(`settings.${key}`)}]`}</span>
                            ))}
                        </div>
                    </div>
                </Card>
            }
        />
    );
}

function LanguagesTab({ values, siteLocales }: { values: Languages; siteLocales: Record<string, string> }) {
    const { t } = useText();
    const { locales } = usePage<Shared>().props;
    const locked = useLocked();
    const { data, setData, put, processing, errors } = useForm(values);

    return (
        <Frame
            tab="languages"
            processing={processing}
            submit={() => put('/settings/languages', { preserveScroll: true, preserveState: 'errors' })}
            main={
                <>
                    <Select label={t('settings.default_locale')} disabled={locked} value={data.default_locale} error={errors.default_locale} onChange={(value) => setData('default_locale', value)}>
                        {Object.entries(locales).map(([code, name]) => (
                            <option key={code} value={code}>{name}</option>
                        ))}
                    </Select>
                    <small>{t('settings.default_locale_hint')}</small>
                </>
            }
            side={
                <Card title={t('settings.site_locales')} icon="globe" footer={<span>{t('settings.site_locales_about')}</span>}>
                    <div className="box">
                        <Select
                            label={t('settings.site_locale')}
                            disabled={locked}
                            value={data.site_locale}
                            error={errors.site_locale}
                            onChange={(value) => setData((form) => ({ ...form, site_locale: value, hidden_locales: form.hidden_locales.filter((code) => code !== value) }))}
                        >
                            {Object.entries(siteLocales).map(([code, name]) => (
                                <option key={code} value={code}>{name}</option>
                            ))}
                        </Select>
                        <small>{t('settings.site_locale_hint')}</small>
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
                    </div>
                </Card>
            }
        />
    );
}

function AlbumsTab({ values, facts }: { values: Albums; facts: AlbumFacts }) {
    const { t, lines } = useText();
    const locked = useLocked();
    const { data, setData, put, processing, errors } = useForm(values);
    const steps = { notice: ['mail', facts.notice], end: ['cal', 0], last: ['mail', facts.last], gone: ['trash', data.album_grace] } as const;

    return (
        <Frame
            tab="albums"
            processing={processing}
            submit={() => put('/settings/albums', { preserveScroll: true, preserveState: 'errors' })}
            main={
                <div className="fields">
                    <Switch label={t('settings.delete_albums')} about={t('settings.delete_albums_about')} disabled={locked} checked={data.delete_albums} onChange={(on) => setData('delete_albums', on)} />
                    <Field label={t('settings.album_grace')} type="number" min={14} max={365} required disabled={locked} hint={t('settings.album_grace_hint')} value={data.album_grace || ''} error={errors.album_grace} onChange={(event) => setData('album_grace', Number(event.target.value))} />
                </div>
            }
            side={
                <Card title={t('settings.album_steps')} icon="cal" footer={<span>{t(data.delete_albums ? 'settings.album_safe' : 'settings.album_off')}</span>}>
                    {data.delete_albums && (
                        <div className="lines">
                            {(Object.keys(steps) as (keyof typeof steps)[]).map((key) => {
                                const [title, about] = lines(`settings.album_step.${key}`);

                                return <div key={key}><Chip icon={steps[key][0]} /><span className="words"><b>{title}</b><small>{about.replace(':n', String(steps[key][1]))}</small></span></div>;
                            })}
                        </div>
                    )}
                </Card>
            }
        />
    );
}

function EmailTab({ values }: { values: Email }) {
    const { t } = useText();
    const locked = useLocked();
    const { data, setData, put, processing, errors } = useForm(values);

    return (
        <Frame
            tab="email"
            processing={processing}
            submit={() => put('/settings/email', { preserveScroll: true, preserveState: 'errors' })}
            main={
                <div className="fields columns-2">
                    <Field label={t('settings.from_name')} required maxLength={80} disabled={locked} value={data.from_name ?? ''} error={errors.from_name} onChange={(event) => setData('from_name', event.target.value)} />
                    <Field label={t('settings.from_address')} type="email" required disabled={locked} hint={t('settings.from_address_hint')} value={data.from_address ?? ''} error={errors.from_address} onChange={(event) => setData('from_address', event.target.value)} />
                    <Field label={t('settings.reply_to')} type="email" disabled={locked} hint={t('settings.reply_to_hint')} value={data.reply_to ?? ''} error={errors.reply_to} onChange={(event) => setData('reply_to', event.target.value)} />
                </div>
            }
            side={
                <Card title={t('settings.preview')} icon="mail" footer={<span>{t('settings.preview_about')}</span>}>
                    <div className="box">
                        <div className="mail-preview" style={{ marginTop: 0 }}>
                            <Avatar name={data.from_name || '?'} />
                            <span>
                                <b>{data.from_name}</b>
                                <small>{data.from_address}</small>
                                {t('settings.preview_subject')}
                            </span>
                        </div>
                    </div>
                </Card>
            }
        />
    );
}

export default function Settings({ tab, values, siteLocales, album, security }: { tab: Tab; values: Values; siteLocales: Record<string, string>; album: AlbumFacts | null; security: SecurityFacts | null }) {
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
            {tab === 'general' && <GeneralTab key={tab} values={values as General} />}
            {tab === 'security' && security && <SecurityTab key={tab} values={values as Security} facts={security} />}
            {tab === 'company' && <CompanyTab key={tab} values={values as Company} />}
            {tab === 'languages' && <LanguagesTab key={tab} values={values as Languages} siteLocales={siteLocales} />}
            {tab === 'albums' && album && <AlbumsTab key={tab} values={values as Albums} facts={album} />}
            {tab === 'email' && <EmailTab key={tab} values={values as Email} />}
        </Page>
    );
}

Settings.layout = inShell;
