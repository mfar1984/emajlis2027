import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { useMe, useText } from './lib';
import type { Status } from './types';
import { Field, Icon, Sheet, State } from './ui';

/* Hantar e-mel sebenar ke mana-mana alamat, dan tunjukkan jawapan pelayan dalam popup yang sama. */
export function MailTest({ status, host, sender, onClose }: { status: Status; host: string; sender: string; onClose: () => void }) {
    const { t } = useText();
    const { data, setData, post, processing, errors } = useForm({ to: useMe().email });
    const [sentTo, setSentTo] = useState<string | null>(null);
    const ok = status.state === 'connected';

    return (
        <Sheet popup title={t('integrations.mail.open')} onClose={onClose}>
            <p>{t('integrations.mail.about', { host, from: sender })}</p>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    setSentTo(null);
                    post('/integrations/smtp/test', { preserveScroll: true, preserveState: true, onSuccess: () => setSentTo(data.to) });
                }}
            >
                <Field label={t('integrations.mail.to')} type="email" required maxLength={255} autoComplete="email" hint={t('integrations.mail.to_hint')} value={data.to} error={errors.to} onChange={(event) => setData('to', event.target.value)} />
                <div className="row after">
                    <button className="button primary" disabled={processing}><Icon name="mail" />{t(processing ? 'integrations.mail.sending' : 'integrations.mail.send')}</button>
                    <button type="button" className="button" onClick={onClose}>{t('common.close')}</button>
                </div>
            </form>
            <div role="status">
                {sentTo && (
                    <div className="reply">
                        <State kind={ok ? 'ok' : 'bad'}>{ok ? t('integrations.mail.ok', { email: sentTo }) : t('integrations.mail.bad')}</State>
                        <p style={{ margin: '8px 0 0' }}>{t(ok ? 'integrations.mail.ok_about' : `integrations.reasons.${status.reason ?? 'other'}`)}</p>
                        {!ok && status.detail && <><small style={{ margin: '12px 0 2px' }}>{t('integrations.mail.reply')}</small><code>{status.detail}</code></>}
                    </div>
                )}
            </div>
        </Sheet>
    );
}
