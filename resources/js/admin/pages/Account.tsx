import { useForm, usePage } from '@inertiajs/react';
import { inShell, Page } from '../layout';
import { useMe, usePasswordHint, useText } from '../lib';
import { TwoFactorCard } from '../two-factor';
import type { TwoFactorState } from '../two-factor';
import type { PasswordRule, Shared } from '../types';
import { Card, Field, Icon, Select } from '../ui';

function Profile() {
    const { t } = useText();
    const me = useMe();
    const { locale, locales } = usePage<Shared>().props;
    const { data, setData, put, processing, errors } = useForm({ name: me.name, locale });

    return (
        <Card title={t('account.profile')} icon="user">
            <form
                className="fields box"
                onSubmit={(event) => {
                    event.preventDefault();
                    put('/account', { preserveScroll: true });
                }}
            >
                <Field label={t('account.name')} required maxLength={80} autoComplete="name" value={data.name} error={errors.name} onChange={(event) => setData('name', event.target.value)} />
                <Field label={t('staff.email')} disabled value={me.email} />
                <Select label={t('account.language')} value={data.locale} error={errors.locale} onChange={(value) => setData('locale', value)}>
                    {Object.entries(locales).map(([code, name]) => (
                        <option key={code} value={code}>{name}</option>
                    ))}
                </Select>
                <div className="row">
                    <button className="button primary" disabled={processing}>{t('common.save')}</button>
                </div>
            </form>
        </Card>
    );
}

function Password({ rule }: { rule: PasswordRule }) {
    const { t } = useText();
    const hint = usePasswordHint(rule);
    const { data, setData, put, processing, errors, reset } = useForm({ current_password: '', password: '', password_confirmation: '' });

    return (
        <Card title={t('account.password')} icon="lock">
            <form
                className="fields box"
                onSubmit={(event) => {
                    event.preventDefault();
                    put('/account/password', { preserveScroll: true, onSuccess: () => reset() });
                }}
            >
                <Field label={t('account.current')} type="password" autoComplete="current-password" required value={data.current_password} error={errors.current_password} onChange={(event) => setData('current_password', event.target.value)} />
                <Field label={t('account.new')} type="password" autoComplete="new-password" required minLength={rule.min} hint={hint} value={data.password} error={errors.password} onChange={(event) => setData('password', event.target.value)} />
                <Field label={t('account.confirm')} type="password" autoComplete="new-password" required value={data.password_confirmation} onChange={(event) => setData('password_confirmation', event.target.value)} />
                <div className="row">
                    <button className="button primary" disabled={processing}>{t('account.password')}</button>
                    <small>{t('account.password_about')}</small>
                </div>
            </form>
        </Card>
    );
}

export default function Account({ rule, twoFactor }: { rule: PasswordRule; twoFactor: TwoFactorState }) {
    const { t } = useText();
    const { nav } = usePage<Shared>().props;
    const me = useMe();
    const special = me.can.filter((permission) => permission.startsWith('special.')).map((permission) => t(`${permission}.name`));

    return (
        <Page title={t('modules.account.name')} about={t('modules.account.about')}>
            {twoFactor.required && !twoFactor.on && (
                <p className="warning">
                    <Icon name="alert" />
                    {t('two_factor.required')}
                </p>
            )}
            <div className="pair">
                <Profile />
                <TwoFactorCard state={twoFactor} />
                <Password rule={rule} />
                <Card title={t('account.access')} icon="grid">
                    <div className="box">
                        <h2>{me.role}</h2>
                        <p>{t('account.access_about')}</p>
                        <div className="access">
                            {[...nav.flatMap((group) => group.items.map((item) => t(`modules.${item.key}.name`))), ...special].map((name) => (
                                <span key={name} className="tag">{name}</span>
                            ))}
                        </div>
                    </div>
                </Card>
            </div>
        </Page>
    );
}

Account.layout = inShell;
