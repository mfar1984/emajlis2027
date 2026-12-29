import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useId, useState } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { MailTest } from '../mail-test';
import { PaymentTest, type TestPayment } from '../payment-test';
import { PasswordCheck, Row, Rows, SaveBar } from '../settings';
import type { Status } from '../types';
import { Card, Field, Icon, State, Tabs } from '../ui';

const TABS = ['chip', 'r2', 'smtp', 'whatsapp'] as const;

type Name = (typeof TABS)[number];
type Values = Record<string, string | number | null>;
type Summary = { key: Name; state: Status['state'] };

/** Butiran perkhidmatan pada tab yang dibuka. */
type Service = {
    confirm: boolean;
    values: Values;
    hasSecret: boolean;
    ending: string | null;
    status: Status;
    sender: { name: string | null; address: string | null } | null;
    webhook: { connected: boolean; byHand: boolean; savedAt: string | null; last: { event: string; at: string } | null; url: string } | null;
    payment: TestPayment | null;
};

type Props = { tab: Name; services: Summary[] } & Service;

const STATE_KIND = { off: 'off', untested: 'wait', connected: 'ok', failed: 'bad' } as const;

/* Medan rahsia ialah yang terakhir. Namanya mesti sama dengan App\Support\Settings::SECRETS. */
const FIELDS: Record<Name, { name: string; label?: string; hint?: string; type?: string }[]> = {
    chip: [{ name: 'brand_id' }, { name: 'secret' }],
    r2: [{ name: 'account_id', hint: 'account_id_hint' }, { name: 'bucket' }, { name: 'key' }, { name: 'secret', label: 'r2_secret' }],
    smtp: [{ name: 'host' }, { name: 'port', hint: 'port_hint', type: 'number' }, { name: 'username' }, { name: 'password' }],
    whatsapp: [{ name: 'phone_id' }, { name: 'token' }],
};

const check = (only: Name, onBusy?: (busy: boolean) => void) => router.post('/integrations/check', { only }, { preserveScroll: true, onStart: () => onBusy?.(true), onFinish: () => onBusy?.(false) });

/* Perkara ketiga yang diperlukan oleh CHIP, selepas API key dan Brand ID. */
function Webhook({ webhook, ready, locked, confirm }: { webhook: NonNullable<Service['webhook']>; ready: boolean; locked: boolean; confirm: boolean }) {
    const { t, day, time } = useText();
    const [editing, setEditing] = useState(false);
    const { errors } = usePage().props;
    const [busy, setBusy] = useState(false);
    const [asking, setAsking] = useState(false);
    const form = useForm({ public_key: '' });
    const id = useId();

    const save = (password = '') => {
        form.transform((data) => ({ ...data, current_password: password }));
        form.put('/integrations/chip/webhook', { preserveScroll: true, onSuccess: () => { form.reset(); setAsking(false); setEditing(false); }, onError: (errors) => errors.public_key && setAsking(false) });
    };

    return (
        <Card title={t('integrations.webhook.title')} aside={<State kind={!webhook.connected ? 'off' : webhook.last ? 'ok' : 'wait'}>{t(`integrations.webhook.${!webhook.connected ? 'off' : webhook.last ? 'on' : 'unproven'}`)}</State>}>
            <p className="note lead">{t(webhook.connected ? 'integrations.webhook.about' : 'integrations.webhook.about_new')}</p>
            <div className="rows">
                <Row label={t('integrations.webhook.url')} hint={t('integrations.webhook.mode')}>
                    <div className="join">
                        <input className="text" value={webhook.url} readOnly aria-label={t('integrations.webhook.url')} onFocus={(event) => event.target.select()} />
                        {/* Untuk webhook yang ditampal, butang ini akan mencipta webhook kedua di CHIP dan menggantikan kuncinya. */}
                        {ready && !locked && !webhook.byHand && (
                            <button type="button" className={`button ${webhook.connected ? '' : 'primary'}`} disabled={busy} onClick={() => router.post('/transactions/webhook', {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>
                                {t(webhook.connected ? 'transactions.reconnect' : 'transactions.connect')}
                            </button>
                        )}
                    </div>
                    {errors.webhook && <p className="error" role="alert">{errors.webhook}</p>}
                    {!ready && <p className="note">{t('integrations.webhook.after')}</p>}
                </Row>
                {webhook.connected && (
                    <>
                        <Row label={t('integrations.webhook.public_key')} hint={t('integrations.webhook.key_hint')}>
                            <div className="join">
                                <span className="mask">{'•'.repeat(10)}</span>
                                {ready && !locked && <button type="button" className="button" aria-expanded={editing} onClick={() => setEditing(!editing)}>{t(editing ? 'common.cancel' : 'integrations.change_key')}</button>}
                            </div>
                            <p className="note">
                                {t(`integrations.webhook.${webhook.byHand ? 'pasted' : 'registered'}`)}
                                {webhook.savedAt && `, ${day(webhook.savedAt)}, ${time(webhook.savedAt)}`}
                            </p>
                        </Row>
                        <Row label={t('integrations.webhook.last')} hint={t('integrations.webhook.last_hint')}>
                            {webhook.last ? <span className="twin"><b>{webhook.last.event}</b><small>{day(webhook.last.at)}, {time(webhook.last.at)}</small></span> : t('integrations.webhook.none')}
                        </Row>
                    </>
                )}
            </div>
            {ready && !locked && (!webhook.connected || editing) && (
                <details className="by-hand" open={editing || undefined}>
                    <summary>{t('integrations.webhook.by_hand')}</summary>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            if (confirm) setAsking(true);
                            else save();
                        }}
                    >
                        <p className="note">{t('integrations.webhook.by_hand_about')}</p>
                        <div className="field">
                            <label htmlFor={id}>{t('integrations.webhook.public_key')}</label>
                            <textarea id={id} rows={5} required spellCheck={false} placeholder="-----BEGIN PUBLIC KEY-----" aria-invalid={Boolean(form.errors.public_key)} value={form.data.public_key} onChange={(event) => form.setData('public_key', event.target.value)} />
                            {form.errors.public_key && <p className="error">{form.errors.public_key}</p>}
                        </div>
                        <button className="button" disabled={form.processing}>{t('integrations.webhook.save')}</button>
                    </form>
                </details>
            )}
            {asking && <PasswordCheck ask title={t('integrations.confirm')} about={t('integrations.confirm_about')} action={t('integrations.webhook.save')} busy={form.processing} onClose={() => setAsking(false)} onConfirm={save} />}
        </Card>
    );
}

/** Keputusan ujian terakhir, dalam ayat biasa. */
function Result({ name, status }: { name: Name; status: Status }) {
    const { t, day, time } = useText();

    if (!status.at) return <span>{t('integrations.not_tested')}</span>;

    return (
        <div className="reply">
            {status.state === 'connected' && name === 'smtp' && !status.detail ? t('integrations.signed_in') : (
                <>
                    <small>{t(status.state === 'connected' ? `integrations.result.${name}` : 'integrations.problem')}</small>
                    {status.detail}
                </>
            )}
            {status.reason && <p>{t(`integrations.reasons.${status.reason}`)}</p>}
            <small>{t('integrations.tested', { time: `${day(status.at)}, ${time(status.at)}` })}</small>
        </div>
    );
}

function ServiceTab({ name, service }: { name: Name; service: Service }) {
    const { t } = useText();
    const { confirm, values, hasSecret, ending, status, sender, webhook, payment } = service;
    const me = useMe();
    const { url } = usePage();
    const id = useId();
    const locked = !me.may('integrations.edit');
    const label = t(`integrations.tabs.${name}`);
    const fields = FIELDS[name];
    const secret = fields[fields.length - 1].name;
    const form = useForm<Values>({ ...values, [secret]: '' });
    const { data, setData, errors } = form;
    const [changing, setChanging] = useState(!hasSecret || new URLSearchParams(url.split('?')[1]).get('change') === '1');
    const [asking, setAsking] = useState<'save' | 'leave' | null>(null);
    const [busy, setBusy] = useState(false);
    const [mailing, setMailing] = useState(false);
    const open = changing || Boolean(errors[secret]);

    const save = (password = '') => {
        form.transform((now) => ({ ...now, current_password: password }));
        form.put(`/integrations/${name}`, {
            preserveScroll: true,
            preserveState: 'errors',
            // Kunci baharu terus diuji, supaya kesilapan diketahui sekarang dan bukan oleh pelanggan.
            onSuccess: () => check(name),
            onError: (failed) => !failed.current_password && setAsking(null),
        });
    };

    const leave = (password: string) => router.delete(`/integrations/${name}`, { data: { current_password: password }, preserveScroll: true, preserveState: 'errors', onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <>
            {status.state === 'failed' && (
                <p className="alert">
                    <Icon name="alert" />
                    <span><b>{t('integrations.broken', { name: label })}</b> {t(`integrations.broken_about.${name}`)}</span>
                </p>
            )}
            <form
                id={id}
                className="stack"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (confirm) setAsking('save');
                    else save();
                }}
            >
                <Rows
                    title={t('integrations.details', { name: label })}
                    aside={<State kind={STATE_KIND[status.state]}>{t(`integrations.states.${status.state}`)}</State>}
                    note={t(`integrations.about.${name}`)}
                    footer={locked ? <span>{t('settings.read_only')}</span> : undefined}
                >
                    {fields.map((field) => {
                        const title = t(`integrations.${field.label ?? field.name}`);

                        if (field.name === secret && !open) {
                            return (
                                <Row key={field.name} label={title} hint={t('integrations.encrypted')}>
                                    <div className="join">
                                        <span className="mask">{'•'.repeat(10)}{ending}</span>
                                        {!locked && <button type="button" className="button" onClick={() => setChanging(true)}>{t('integrations.change_key')}</button>}
                                    </div>
                                </Row>
                            );
                        }

                        return (
                            <Field
                                key={field.name}
                                label={title}
                                type={field.name === secret ? 'password' : field.type}
                                autoComplete={field.name === secret ? 'new-password' : 'off'}
                                spellCheck={false}
                                disabled={locked}
                                autoFocus={field.name === secret && hasSecret && changing}
                                required={field.name !== secret || !hasSecret}
                                hint={field.name === secret ? t(hasSecret ? 'integrations.saved' : 'integrations.encrypted') : field.hint && t(`integrations.${field.hint}`)}
                                value={data[field.name] ?? ''}
                                error={errors[field.name]}
                                onChange={(event) => setData(field.name, field.type === 'number' ? (event.target.value ? Number(event.target.value) : null) : event.target.value.trimStart())}
                            />
                        );
                    })}
                </Rows>
            </form>

            {hasSecret && (
                <Rows title={t('integrations.test')} note={t(`integrations.test_about.${name}`)}>
                    <Row label={t('integrations.last_test')} top>
                        <Result name={name} status={status} />
                        {!locked && (
                            <div className="row">
                                <button type="button" className="button" disabled={busy} onClick={() => check(name, setBusy)}><Icon name="plug" />{t(busy ? 'integrations.testing' : 'integrations.test_now')}</button>
                                {name === 'smtp' && <button type="button" className="button" onClick={() => setMailing(true)}><Icon name="mail" />{t('integrations.mail.open')}</button>}
                            </div>
                        )}
                    </Row>
                    {name === 'chip' && <Row label={t('integrations.payment_row')} hint={t('integrations.payment.intro')} top>{!payment && locked && t('integrations.never_paid')}<PaymentTest payment={payment} may={!locked && Boolean(values.brand_id)} /></Row>}
                    {sender && <Row label={t('integrations.sender')} hint={t('integrations.sender_hint')}><div className="row"><span className="twin"><b>{sender.name}</b><small>{sender.address}</small></span>{me.may('settings.view') && <Link className="button" href="/settings?tab=email">{t('common.edit')}</Link>}</div></Row>}
                </Rows>
            )}

            {webhook && <Webhook webhook={webhook} ready={hasSecret && Boolean(values.brand_id)} locked={locked} confirm={confirm} />}

            {hasSecret && !locked && (
                <section className="card leave">
                    <span><b>{t('integrations.disconnect')}</b><small>{t(`integrations.disconnect_about.${name}`)}</small></span>
                    <button type="button" className="button danger" onClick={() => setAsking('leave')}>{t('integrations.disconnect')}</button>
                </section>
            )}

            <SaveBar form={id} shown={!locked && form.isDirty} busy={form.processing} onUndo={() => { form.reset(); form.clearErrors(); setChanging(!hasSecret); }} />

            {mailing && <MailTest status={status} host={String(values.host ?? '')} sender={sender?.address ?? ''} onClose={() => setMailing(false)} />}
            {asking === 'save' && <PasswordCheck ask={confirm} title={t('integrations.confirm')} about={t('integrations.confirm_about')} action={t('integrations.confirm_save')} busy={form.processing} onClose={() => setAsking(null)} onConfirm={save} />}
            {asking === 'leave' && <PasswordCheck danger ask={confirm} title={t('integrations.disconnect')} about={t('integrations.disconnect_confirm', { name: label })} action={t('integrations.disconnect')} busy={busy} onClose={() => setAsking(null)} onConfirm={leave} />}
        </>
    );
}

export default function Integrations({ tab, services, ...service }: Props) {
    const { t } = useText();

    return (
        <Page
            title={t('modules.integrations.name')}
            about={t('modules.integrations.about')}
            tabs={
                <Tabs
                    current={tab}
                    items={services.map(({ key, state }) => ({ key, label: t(`integrations.tabs.${key}`), href: `/integrations?tab=${key}`, mark: <span className={`dot ${state}`} role="img" aria-label={t(`integrations.states.${state}`)} /> }))}
                />
            }
        >
            <ServiceTab key={tab} name={tab} service={service} />
        </Page>
    );
}

Integrations.layout = inShell;
