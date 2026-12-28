import { router, useForm, usePage } from '@inertiajs/react';
import { useId, useState } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { MailTest } from '../mail-test';
import type { ConnectionState, Status } from '../types';
import { PaymentTest, type TestPayment } from '../payment-test';
import { Card, Field, Icon, Sheet, State, Tabs } from '../ui';

const TABS = ['chip', 'r2', 'smtp', 'whatsapp'] as const;

type Service = (typeof TABS)[number];
type Values = Record<string, string | number | null>;

type Props = {
    tab: Service;
    values: Values;
    hasSecret: boolean;
    status: Status;
    states: Record<Service, ConnectionState>;
    sender: string | null;
    webhook: { connected: boolean; byHand: boolean; url: string } | null;
    payment: TestPayment | null;
};

const STATE_KIND = { off: 'off', untested: 'wait', connected: 'ok', failed: 'bad' } as const;

/* Medan rahsia ialah yang terakhir. Namanya mesti sama dengan App\Support\Settings::SECRETS. */
const FIELDS: Record<Service, { name: string; label?: string; hint?: string; type?: string }[]> = {
    chip: [{ name: 'brand_id' }, { name: 'secret' }],
    r2: [{ name: 'account_id', hint: 'account_id_hint' }, { name: 'bucket' }, { name: 'key' }, { name: 'secret', label: 'r2_secret' }],
    smtp: [{ name: 'host' }, { name: 'port', hint: 'port_hint', type: 'number' }, { name: 'username' }, { name: 'password' }],
    whatsapp: [{ name: 'phone_id' }, { name: 'token' }],
};

function ServiceForm({ service, values, hasSecret, locked }: { service: Service; values: Values; hasSecret: boolean; locked: boolean }) {
    const { t } = useText();
    const fields = FIELDS[service];
    const secret = fields[fields.length - 1].name;
    const { data, setData, put, processing, errors } = useForm<Values>({ ...values, [secret]: '' });

    return (
        <form
            className="fields columns-2"
            onSubmit={(event) => {
                event.preventDefault();
                put(`/integrations/${service}`, { preserveScroll: true, preserveState: 'errors' });
            }}
        >
            {fields.map((field) => (
                <Field
                    key={field.name}
                    label={t(`integrations.${field.label ?? field.name}`)}
                    type={field.name === secret ? 'password' : field.type}
                    autoComplete={field.name === secret ? 'new-password' : 'off'}
                    spellCheck={false}
                    disabled={locked}
                    required={field.name !== secret || !hasSecret}
                    hint={field.name === secret ? t(hasSecret ? 'integrations.saved' : 'integrations.encrypted') : field.hint && t(`integrations.${field.hint}`)}
                    value={data[field.name] ?? ''}
                    error={errors[field.name]}
                    onChange={(event) => setData(field.name, field.type === 'number' ? (event.target.value ? Number(event.target.value) : null) : event.target.value.trimStart())}
                />
            ))}
            {!locked && (
                <div className="row whole">
                    <button className="button primary" disabled={processing}>{t('common.save')}</button>
                </div>
            )}
        </form>
    );
}

/* Perkara ketiga yang diperlukan oleh CHIP, selepas API key dan Brand ID. */
function Webhook({ webhook, ready, locked }: { webhook: NonNullable<Props['webhook']>; ready: boolean; locked: boolean }) {
    const { t } = useText();
    const { errors } = usePage().props;
    const [busy, setBusy] = useState(false);
    const form = useForm({ public_key: '' });
    const id = useId();

    return (
        <Card title={t('integrations.webhook.title')} icon="plug" aside={<State kind={webhook.connected ? 'ok' : 'off'}>{t(`integrations.webhook.${webhook.connected ? 'on' : 'off'}`)}</State>}>
            <div className="box">
                <p className="note" style={{ margin: '0 0 16px' }}>{t('integrations.webhook.about')}</p>
                <Field label={t('integrations.webhook.url')} value={webhook.url} readOnly onFocus={(event) => event.target.select()} hint={t('integrations.webhook.mode')} />
                {errors.webhook && <p className="error">{errors.webhook}</p>}
                {!ready && <p className="note">{t('integrations.webhook.after')}</p>}
                {ready && !locked && (
                    <>
                        <div className="row" style={{ marginTop: 16 }}>
                            <button type="button" className={`button ${webhook.connected ? '' : 'primary'}`} disabled={busy} onClick={() => router.post('/transactions/webhook', {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>
                                <Icon name="plug" />
                                {t(webhook.connected ? 'transactions.reconnect' : 'transactions.connect')}
                            </button>
                        </div>
                        <details style={{ marginTop: 20 }} open={webhook.byHand || undefined}>
                            <summary>{t('integrations.webhook.by_hand')}</summary>
                            <form
                                style={{ marginTop: 12 }}
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    form.put('/integrations/chip/webhook', { preserveScroll: true, onSuccess: () => form.reset() });
                                }}
                            >
                                <p className="note" style={{ margin: '0 0 14px' }}>{t('integrations.webhook.by_hand_about')}</p>
                                <div className="field">
                                    <label htmlFor={id}>{t('integrations.webhook.public_key')}</label>
                                    <textarea id={id} rows={5} required spellCheck={false} placeholder="-----BEGIN PUBLIC KEY-----" aria-invalid={Boolean(form.errors.public_key)} value={form.data.public_key} onChange={(event) => form.setData('public_key', event.target.value)} />
                                    {form.errors.public_key && <p className="error">{form.errors.public_key}</p>}
                                </div>
                                <div className="row" style={{ marginTop: 12 }}><button className="button" disabled={form.processing}>{t('integrations.webhook.save')}</button></div>
                            </form>
                        </details>
                    </>
                )}
            </div>
        </Card>
    );
}

export default function Integrations({ tab, values, hasSecret, status, states, sender, webhook, payment }: Props) {
    const { t, day, time } = useText();
    const me = useMe();
    const [testing, setTesting] = useState(false);
    const [leaving, setLeaving] = useState(false);
    const [mailing, setMailing] = useState(false);
    const mayEdit = me.may('integrations.edit');
    const name = t(`integrations.tabs.${tab}`);

    return (
        <Page
            title={t('modules.integrations.name')}
            about={t('modules.integrations.about')}
            tabs={
                <Tabs
                    current={tab}
                    items={TABS.map((key) => ({ key, label: t(`integrations.tabs.${key}`), href: `/integrations?tab=${key}`, mark: <span className={`dot ${states[key]}`} role="img" aria-label={t(`integrations.states.${states[key]}`)} /> }))}
                />
            }
        >
            <div className="duo">
                <Card title={name} icon="plug" aside={<State kind={STATE_KIND[status.state]}>{t(`integrations.states.${status.state}`)}</State>} footer={mayEdit ? undefined : <span>{t('settings.read_only')}</span>}>
                    <div className="box">
                        <p className="note" style={{ margin: '0 0 16px' }}>{t(`integrations.about.${tab}`)}</p>
                        <ServiceForm key={tab} service={tab} values={values} hasSecret={hasSecret} locked={!mayEdit} />
                    </div>
                </Card>

                <Card title={t('integrations.test')} icon="shield" className={webhook ? 'tall' : ''}>
                    <div className="box">
                        <p className="note" style={{ margin: 0 }}>{hasSecret ? t(`integrations.test_about.${tab}`) : t('integrations.test_first')}</p>
                        {hasSecret && (
                            <div className="reply">
                                {status.at ? (
                                    <>
                                        <small>{t(status.state === 'connected' ? `integrations.result.${tab}` : 'integrations.problem')}</small>
                                        {status.detail}
                                        {status.reason && <p style={{ margin: '8px 0 0' }}>{t(`integrations.reasons.${status.reason}`)}</p>}
                                        <small style={{ margin: '8px 0 0' }}>{t('integrations.tested', { time: `${day(status.at)}, ${time(status.at)}` })}</small>
                                    </>
                                ) : (
                                    t('integrations.not_tested')
                                )}
                            </div>
                        )}
                        {tab === 'chip' && hasSecret && <PaymentTest payment={payment} may={mayEdit && Boolean(values.brand_id)} />}
                        {hasSecret && mayEdit && (
                            <div className="row">
                                <button
                                    type="button"
                                    className="button"
                                    disabled={testing}
                                    onClick={() => tab === 'smtp' ? setMailing(true) : router.post(`/integrations/${tab}/test`, {}, { preserveScroll: true, onStart: () => setTesting(true), onFinish: () => setTesting(false) })}
                                >
                                    <Icon name={tab === 'smtp' ? 'mail' : 'plug'} />
                                    {t(tab === 'smtp' ? 'integrations.mail.open' : testing ? 'integrations.testing' : 'integrations.test_now')}
                                </button>
                                <button type="button" className="button danger" onClick={() => setLeaving(true)}>
                                    {t('integrations.disconnect')}
                                </button>
                            </div>
                        )}
                    </div>
                </Card>
                {webhook && <Webhook webhook={webhook} ready={hasSecret && Boolean(values.brand_id)} locked={!mayEdit} />}
            </div>

            {mailing && tab === 'smtp' && <MailTest status={status} host={String(values.host ?? '')} sender={sender ?? ''} onClose={() => setMailing(false)} />}

            {leaving && (
                <Sheet title={t('integrations.disconnect')} onClose={() => setLeaving(false)}>
                    <p>{t('integrations.disconnect_confirm', { name })}</p>
                    <div className="row after">
                        <button type="button" className="button danger primary" onClick={() => router.delete(`/integrations/${tab}`, { preserveScroll: true, preserveState: false })}>
                            {t('integrations.disconnect')}
                        </button>
                        <button type="button" className="button" onClick={() => setLeaving(false)}>
                            {t('common.cancel')}
                        </button>
                    </div>
                </Sheet>
            )}
        </Page>
    );
}

Integrations.layout = inShell;
