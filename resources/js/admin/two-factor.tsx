import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useText } from './lib';
import { Card, CopyButton, Field, Icon, Sheet, State } from './ui';

export type TwoFactorState = {
    on: boolean;
    required: boolean;
    codesLeft: number;
    setup: { secret: string; qr: { size: number; path: string } } | null;
};

type Action = 'start' | 'codes' | 'off';

/** Kata laluan diminta sekali lagi, supaya komputer yang ditinggalkan terbuka tidak boleh mengubah perlindungan akaun. */
function PasswordSheet({ action, onClose }: { action: Action; onClose: () => void }) {
    const { t } = useText();
    const { data, setData, post, delete: destroy, processing, errors } = useForm({ current_password: '' });
    const options = { preserveScroll: true, onSuccess: onClose };

    return (
        <Sheet title={t(`two_factor.${action}`)} onClose={onClose}>
            <p>{t(`two_factor.${action}_about`)}</p>
            <form
                className="fields after"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (action === 'off') destroy('/account/two-factor', options);
                    else post(action === 'codes' ? '/account/two-factor/codes' : '/account/two-factor', options);
                }}
            >
                <Field label={t('account.current')} type="password" autoComplete="current-password" autoFocus required value={data.current_password} error={errors.current_password} onChange={(event) => setData('current_password', event.target.value)} />
                <div className="row">
                    <button className={`button primary ${action === 'off' ? 'danger' : ''}`} disabled={processing}>{t(action === 'off' ? 'two_factor.off' : 'two_factor.continue')}</button>
                    <button type="button" className="button" onClick={onClose}>{t('common.cancel')}</button>
                </div>
            </form>
        </Sheet>
    );
}

function SetupSheet({ setup }: { setup: NonNullable<TwoFactorState['setup']> }) {
    const { t } = useText();
    const { data, setData, post, processing, errors } = useForm({ code: '' });
    const cancel = () => router.post('/account/two-factor/cancel', {}, { preserveScroll: true });

    return (
        <Sheet title={t('two_factor.start')} onClose={cancel}>
            <ol className="steps">
                <li>{t('two_factor.step_app')}</li>
                <li>
                    {t('two_factor.step_scan')}
                    <svg className="qr" viewBox={`-3 -3 ${setup.qr.size + 6} ${setup.qr.size + 6}`} role="img" aria-label={t('two_factor.qr')} shapeRendering="crispEdges">
                        <path d={setup.qr.path} />
                    </svg>
                    <small>{t('two_factor.by_hand')}</small>
                    <p className="private">{setup.secret.match(/.{4}/g)?.join(' ')}</p>
                </li>
                <li>{t('two_factor.step_code')}</li>
            </ol>
            <form
                className="fields"
                onSubmit={(event) => {
                    event.preventDefault();
                    post('/account/two-factor/confirm', { preserveScroll: true });
                }}
            >
                <Field label={t('two_factor.code')} inputMode="numeric" autoComplete="one-time-code" maxLength={7} required value={data.code} error={errors.code} onChange={(event) => setData('code', event.target.value)} />
                <div className="row">
                    <button className="button primary" disabled={processing}>{t('two_factor.finish')}</button>
                    <button type="button" className="button" onClick={cancel}>{t('common.cancel')}</button>
                </div>
            </form>
        </Sheet>
    );
}

function CodesSheet({ codes, onClose }: { codes: string[]; onClose: () => void }) {
    const { t } = useText();
    const { site } = usePage().props;
    const file = `data:text/plain;charset=utf-8,${encodeURIComponent([`${site.name}: ${t('two_factor.codes_title')}`, '', ...codes, ''].join('\r\n'))}`;

    return (
        <Sheet title={t('two_factor.codes_title')} onClose={onClose}>
            <p>{t('two_factor.codes_save')}</p>
            <p className="private codes">{codes.map((code) => <span key={code}>{code}</span>)}</p>
            <div className="row">
                <CopyButton text={codes.join('\n')} label={t('two_factor.copy')} />
                <a className="button" href={file} download="recovery-codes.txt">
                    <Icon name="down" />
                    {t('two_factor.download')}
                </a>
            </div>
            <p className="after">{t('two_factor.codes_once')}</p>
            <div className="row after">
                <button type="button" className="button" onClick={onClose}>{t('two_factor.saved')}</button>
            </div>
        </Sheet>
    );
}

export function TwoFactorCard({ state }: { state: TwoFactorState }) {
    const { t } = useText();
    const { flash } = usePage();
    const [asking, setAsking] = useState<Action | null>(null);
    const [closed, setClosed] = useState<string>();
    const codes = flash.codes && flash.codes[0] !== closed ? flash.codes : null;

    return (
        <Card title={t('two_factor.title')} icon="shield">
            <div className="box">
                <State kind={state.on ? 'ok' : 'off'}>{t(state.on ? 'two_factor.is_on' : 'two_factor.is_off')}</State>
                <p className="note">{t(state.on ? 'two_factor.on_about' : 'two_factor.about')}</p>
                {state.on && state.codesLeft < 3 && <p className="error">{t('two_factor.few_codes', { n: state.codesLeft })}</p>}
                <div className="row">
                    {!state.on && <button type="button" className="button primary" onClick={() => setAsking('start')}>{t('two_factor.start')}</button>}
                    {state.on && <button type="button" className="button" onClick={() => setAsking('codes')}>{t('two_factor.codes')}</button>}
                    {state.on && !state.required && <button type="button" className="button danger" onClick={() => setAsking('off')}>{t('two_factor.off')}</button>}
                </div>
                {state.on && state.required && <small>{t('two_factor.required_on')}</small>}
            </div>
            {asking && <PasswordSheet key={asking} action={asking} onClose={() => setAsking(null)} />}
            {!asking && state.setup && <SetupSheet setup={state.setup} />}
            {!asking && codes && <CodesSheet key={codes[0]} codes={codes} onClose={() => setClosed(codes[0])} />}
        </Card>
    );
}

/** Untuk Settings, tab Security: keadaan akaun sendiri dan bilangan staf yang dilindungi. */
export function TwoFactorSummary({ mine, protectedStaff, staff }: { mine: boolean; protectedStaff: number; staff: number }) {
    const { t } = useText();

    return (
        <>
            <State kind={mine ? 'ok' : 'off'}>{t(mine ? 'two_factor.mine_on' : 'two_factor.mine_off')}</State>
            <p className="note">{t('two_factor.coverage', { on: protectedStaff, total: staff })}</p>
            <div className="row">
                <Link className="button" href="/account">{t(mine ? 'two_factor.manage' : 'two_factor.start')}</Link>
            </div>
        </>
    );
}
