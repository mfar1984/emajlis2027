import { Link, useForm } from '@inertiajs/react';
import { Gate } from '../layout';
import { usePasswordHint, useText } from '../lib';
import type { PasswordRule } from '../types';
import { Field } from '../ui';

type Props = { token: string; rule: PasswordRule; staff: { name: string; email: string; isNew: boolean } | null };

export default function Invitation({ token, rule, staff }: Props) {
    const { t } = useText();
    const hint = usePasswordHint(rule);
    const { data, setData, post, processing, errors } = useForm({ password: '', password_confirmation: '' });

    if (!staff) {
        return (
            <Gate title={t('invitation.expired')} about={t('invitation.expired_about')}>
                <Link className="button primary" href="/login">
                    {t('invitation.to_login')}
                </Link>
            </Gate>
        );
    }

    return (
        <Gate title={t(staff.isNew ? 'invitation.title_new' : 'invitation.title_reset', { name: staff.name })} about={t('invitation.intro', { email: staff.email })}>
            <form
                className="fields"
                onSubmit={(event) => {
                    event.preventDefault();
                    post(`/invitation/${token}`);
                }}
            >
                <input type="email" className="sr" autoComplete="username" tabIndex={-1} aria-hidden="true" readOnly value={staff.email} />
                <Field label={t('invitation.password')} type="password" autoComplete="new-password" autoFocus required minLength={rule.min} hint={hint} value={data.password} error={errors.password} onChange={(event) => setData('password', event.target.value)} />
                <Field label={t('invitation.confirm')} type="password" autoComplete="new-password" required value={data.password_confirmation} onChange={(event) => setData('password_confirmation', event.target.value)} />
                <button className="button primary" disabled={processing}>
                    {t('invitation.submit')}
                </button>
            </form>
        </Gate>
    );
}
