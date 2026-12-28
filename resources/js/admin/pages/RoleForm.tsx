import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { IconName } from '../icons';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { Field, Icon, Sheet } from '../ui';

type Module = { key: string; icon: IconName; actions: string[] };

type Props = {
    role: { id: number; name: string; locked: boolean; staff: number; permissions: string[] } | null;
    editable: boolean;
    grantable: string[];
    groups: { group: string; modules: Module[] }[];
    actions: string[];
    special: string[];
};

export default function RoleForm({ role, editable, grantable, groups, actions, special }: Props) {
    const { t } = useText();
    const me = useMe();
    const pageErrors = usePage().props.errors;
    const [deleting, setDeleting] = useState(false);
    const { data, setData, post, put, processing, errors } = useForm({ name: role?.name ?? '', permissions: role?.permissions ?? [] });
    const ticked = new Set(data.permissions);
    const modules = groups.flatMap((entry) => entry.modules);
    const allowed = (permission: string) => editable && grantable.includes(permission);

    // Tanda atau buang beberapa kebenaran serentak. "Lihat" ikut sekali, kerana tindakan lain bergantung padanya.
    const set = (permissions: string[], on: boolean) => {
        const next = new Set(ticked);

        for (const permission of permissions.filter(allowed)) {
            const [module, action] = permission.split('.');

            if (on) {
                next.add(permission);
                if (module !== 'special') next.add(`${module}.view`);
            } else {
                next.delete(permission);
                if (action === 'view') actions.forEach((other) => next.delete(`${module}.${other}`));
            }
        }

        setData('permissions', [...next]);
    };

    const toggleAll = (permissions: string[]) => {
        const possible = permissions.filter(allowed);

        set(possible, !possible.every((permission) => ticked.has(permission)));
    };

    const box = (permission: string, label: string, className = 'check') => (
        <input type="checkbox" className={className} role={className ? undefined : 'switch'} aria-label={label} checked={ticked.has(permission)} disabled={!allowed(permission)} onChange={(event) => set([permission], event.target.checked)} />
    );

    return (
        <Page
            title={role ? role.name : t('roles.add')}
            about={role?.locked ? t('roles.locked_about') : editable ? t('roles.add_about') : t('roles.read_only')}
            back={{ href: '/roles', label: t('modules.roles.name') }}
        >
            <form
                style={{ display: 'contents' }}
                onSubmit={(event) => {
                    event.preventDefault();
                    if (role) put(`/roles/${role.id}`);
                    else post('/roles');
                }}
            >
                <div className="split">
                    <div className="stack">
                        <section className="card box">
                            <Field
                                label={t('roles.name')}
                                required
                                maxLength={60}
                                autoFocus={!role}
                                disabled={!editable}
                                placeholder={t('roles.placeholder')}
                                value={data.name}
                                error={errors.name}
                                hint={role ? t('roles.in_role', { n: role.staff }) : undefined}
                                onChange={(event) => setData('name', event.target.value)}
                            />
                        </section>

                        <section className="card">
                            <table className="matrix">
                                <thead>
                                    <tr>
                                        <th scope="col">{t('roles.menu')}</th>
                                        {actions.map((action) => (
                                            <th key={action} scope="col">
                                                <button type="button" disabled={!editable} aria-label={t('roles.tick_column', { action: t(`actions.${action}`) })} onClick={() => toggleAll(modules.filter((module) => module.actions.includes(action)).map((module) => `${module.key}.${action}`))}>
                                                    {t(`actions.${action}`)}
                                                </button>
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                {groups.map((entry) => (
                                    <tbody key={entry.group}>
                                        <tr className="group">
                                            <th colSpan={actions.length + 1} scope="rowgroup">{t(`groups.${entry.group}`)}</th>
                                        </tr>
                                        {entry.modules.map((module) => (
                                            <tr key={module.key}>
                                                <th scope="row">
                                                    <button type="button" disabled={!editable} onClick={() => toggleAll(module.actions.map((action) => `${module.key}.${action}`))}>
                                                        <Icon name={module.icon} />
                                                        {t(`modules.${module.key}.name`)}
                                                    </button>
                                                </th>
                                                {actions.map((action) => (
                                                    <td key={action}>
                                                        {module.actions.includes(action) ? box(`${module.key}.${action}`, `${t(`actions.${action}`)}: ${t(`modules.${module.key}.name`)}`) : <span aria-hidden="true">–</span>}
                                                    </td>
                                                ))}
                                            </tr>
                                        ))}
                                    </tbody>
                                ))}
                            </table>
                            {editable && <footer>{t('roles.hint')}</footer>}
                        </section>

                        <section className="card box">
                            <h2>{t('special.title')}</h2>
                            {special.map((name) => (
                                <label key={name} className="switch">
                                    <span>
                                        <b>{t(`special.${name}.name`)}</b>
                                        <small>{t(`special.${name}.about`)}</small>
                                    </span>
                                    {box(`special.${name}`, t(`special.${name}.name`), '')}
                                </label>
                            ))}
                        </section>
                    </div>

                    <aside className="preview">
                        <h2>{t('roles.preview')}</h2>
                        <p>{t('roles.preview_about')}</p>
                        <ul>
                            {modules.map((module) => (
                                <li key={module.key} className={ticked.has(`${module.key}.view`) ? '' : 'off'}>
                                    <Icon name={module.icon} />
                                    {t(`modules.${module.key}.name`)}
                                </li>
                            ))}
                        </ul>
                    </aside>
                </div>

                {editable && (
                    <div className="savebar">
                        {role && me.may('roles.delete') && (
                            <button type="button" className="button danger push" onClick={() => setDeleting(true)}>
                                <Icon name="trash" />
                                {t('common.delete')}
                            </button>
                        )}
                        <Link className="button" href="/roles">
                            {t('common.cancel')}
                        </Link>
                        <button className="button primary" disabled={processing}>
                            {t('roles.save')}
                        </button>
                    </div>
                )}
            </form>

            {deleting && role && (
                <Sheet title={t('common.delete')} onClose={() => setDeleting(false)}>
                    <p>{role.staff ? t('roles.in_use') : t('roles.delete_confirm', { name: role.name })}</p>
                    {pageErrors.role && <p className="error">{pageErrors.role}</p>}
                    <div className="row after">
                        {role.staff === 0 && (
                            <button type="button" className="button danger primary" onClick={() => router.delete(`/roles/${role.id}`)}>
                                {t('common.delete')}
                            </button>
                        )}
                        <button type="button" className="button" onClick={() => setDeleting(false)}>
                            {t(role.staff ? 'common.close' : 'common.cancel')}
                        </button>
                    </div>
                </Sheet>
            )}
        </Page>
    );
}

RoleForm.layout = inShell;
