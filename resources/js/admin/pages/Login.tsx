import { useForm, usePage } from '@inertiajs/react';
import { Gate } from '../layout';
import { useText } from '../lib';
import { Field } from '../ui';

export default function Login({ mayRemember }: { mayRemember: boolean }) {
    const { t } = useText();
    const { data, setData, post, processing, errors, reset } = useForm({ email: '', password: '', remember: false });

    // Digantung semasa masih log masuk, atau halaman tamat tempoh: mesejnya datang bersama halaman, bukan borang.
    const arrived = usePage().props.errors;

    return (
        <Gate title={t('login.title')} about={t('login.intro')}>
            <form
                className="fields"
                onSubmit={(event) => {
                    event.preventDefault();
                    post('/login', { onError: () => reset('password') });
                }}
            >
                <Field label={t('login.email')} type="email" autoComplete="username" autoFocus required value={data.email} error={errors.email ?? arrived.email ?? arrived.session} onChange={(event) => setData('email', event.target.value)} />
                <Field label={t('login.password')} type="password" autoComplete="current-password" required value={data.password} error={errors.password} onChange={(event) => setData('password', event.target.value)} />
                {mayRemember && (
                    <label className="tick">
                        <input type="checkbox" className="check" checked={data.remember} onChange={(event) => setData('remember', event.target.checked)} />
                        {t('login.remember')}
                    </label>
                )}
                <button className="button primary" disabled={processing}>
                    {t('login.submit')}
                </button>
                <small>{t('login.forgot')}</small>
            </form>
        </Gate>
    );
}
