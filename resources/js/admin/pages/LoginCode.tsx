import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Gate } from '../layout';
import { useText } from '../lib';
import { Field } from '../ui';

export default function LoginCode({ email }: { email: string }) {
    const { t } = useText();
    const [recovery, setRecovery] = useState(false);
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({ code: '' });

    return (
        <Gate title={t('login.code_title')} about={t(recovery ? 'login.recovery_intro' : 'login.code_intro', { email })}>
            <form
                className="fields"
                onSubmit={(event) => {
                    event.preventDefault();
                    post('/login/code', { onError: () => reset('code') });
                }}
            >
                <Field
                    key={String(recovery)}
                    label={t(recovery ? 'login.recovery' : 'two_factor.code')}
                    inputMode={recovery ? 'text' : 'numeric'}
                    autoComplete={recovery ? 'off' : 'one-time-code'}
                    autoCapitalize="none"
                    spellCheck={false}
                    placeholder={recovery ? 'xxxx-xxxx-xxxx' : undefined}
                    autoFocus
                    required
                    value={data.code}
                    error={errors.code}
                    onChange={(event) => setData('code', event.target.value)}
                />
                <button className="button primary" disabled={processing}>
                    {t('login.submit')}
                </button>
                <button
                    type="button"
                    className="link"
                    onClick={() => {
                        setRecovery(!recovery);
                        reset('code');
                        clearErrors();
                    }}
                >
                    {t(recovery ? 'login.use_app' : 'login.use_recovery')}
                </button>
                <small>{t('login.code_help')}</small>
                <Link className="link" href="/login">{t('login.other_account')}</Link>
            </form>
        </Gate>
    );
}
