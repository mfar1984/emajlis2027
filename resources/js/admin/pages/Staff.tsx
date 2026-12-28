import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { LinkSheet } from '../people';
import { Avatar, Card, Field, Icon, Select, Sheet, State, Tabs } from '../ui';

type Person = {
    id: number;
    name: string;
    email: string;
    role: string;
    roleId: number;
    status: 'active' | 'invited' | 'suspended';
    seen: string | null;
    expires: string | null;
    twoFactor: boolean;
    isMe: boolean;
    manageable: boolean;
};

type Role = { id: number; name: string };
type Props = { tab: Person['status']; counts: Record<Person['status'], number>; staff: Person[]; roles: Role[] };

const TABS = ['active', 'invited', 'suspended'] as const;
const STATE = { active: 'ok', invited: 'wait', suspended: 'bad' } as const;

function StaffForm({ person, roles, onClose }: { person?: Person; roles: Role[]; onClose: () => void }) {
    const { t } = useText();
    const { data, setData, post, put, processing, errors } = useForm({ name: person?.name ?? '', email: person?.email ?? '', role_id: person?.roleId ?? ('' as number | '') });

    return (
        <form
            className="fields"
            onSubmit={(event) => {
                event.preventDefault();
                if (person) put(`/users/${person.id}`, { preserveScroll: true, onSuccess: onClose });
                else post('/users', { onSuccess: onClose });
            }}
        >
            <Field label={t('staff.name')} required maxLength={80} autoFocus={!person} value={data.name} error={errors.name} onChange={(event) => setData('name', event.target.value)} />
            <Field label={t('staff.email')} type="email" required value={data.email} error={errors.email} onChange={(event) => setData('email', event.target.value)} />
            <Select label={t('staff.role')} value={data.role_id} error={errors.role_id} onChange={(value) => setData('role_id', value ? Number(value) : '')}>
                <option value="">{t('staff.choose_role')}</option>
                {roles.map((role) => (
                    <option key={role.id} value={role.id}>{role.name}</option>
                ))}
            </Select>
            <div className="row">
                <button className="button primary" disabled={processing}>
                    {t(person ? 'common.save' : 'staff.send')}
                </button>
            </div>
        </form>
    );
}

function PersonSheet({ person, roles, onClose }: { person: Person; roles: Role[]; onClose: () => void }) {
    const { t } = useText();
    const me = useMe();
    const { errors } = usePage().props;
    const [confirming, setConfirming] = useState<'suspend' | 'delete' | 'reset' | null>(null);
    const post = (action: string) => router.post(`/users/${person.id}/${action}`, {}, { preserveScroll: true, onSuccess: onClose });

    const confirmLabel = t(confirming === 'delete' ? 'common.delete' : `staff.${confirming}`);

    if (confirming) {
        return (
            <Sheet title={confirmLabel} onClose={onClose}>
                <p>{t(`staff.${confirming}_confirm`, { name: person.name })}</p>
                {errors.staff && <p className="error">{errors.staff}</p>}
                <div className="row after">
                    <button
                        type="button"
                        className="button danger primary"
                        onClick={() => (confirming === 'delete' ? router.delete(`/users/${person.id}`, { preserveScroll: true, onSuccess: onClose }) : post(confirming === 'reset' ? 'reset-two-factor' : 'suspend'))}
                    >
                        {confirmLabel}
                    </button>
                    <button type="button" className="button" onClick={() => setConfirming(null)}>
                        {t('common.cancel')}
                    </button>
                </div>
            </Sheet>
        );
    }

    return (
        <Sheet title={person.name} onClose={onClose}>
            <State kind={STATE[person.status]}>{t(`staff.${person.status}`)}</State>
            {me.may('users.edit') && <StaffForm person={person} roles={roles} onClose={onClose} />}
            <hr />
            <div className="row">
                {me.may('users.edit') && person.status !== 'suspended' && (
                    <button type="button" className="button" onClick={() => post('link')}>
                        <Icon name="link" />
                        {t(person.status === 'invited' ? 'staff.new_invite' : 'staff.new_password')}
                    </button>
                )}
                {me.may('users.edit') && person.status === 'suspended' && (
                    <button type="button" className="button" onClick={() => post('activate')}>
                        <Icon name="check" />
                        {t('staff.activate')}
                    </button>
                )}
                {me.may('users.edit') && person.twoFactor && (
                    <button type="button" className="button" onClick={() => setConfirming('reset')}>
                        <Icon name="shield" />
                        {t('staff.reset')}
                    </button>
                )}
                {me.may('users.edit') && person.status !== 'suspended' && (
                    <button type="button" className="button danger" onClick={() => setConfirming('suspend')}>
                        <Icon name="cross" />
                        {t('staff.suspend')}
                    </button>
                )}
                {me.may('users.delete') && (
                    <button type="button" className="button danger" onClick={() => setConfirming('delete')}>
                        <Icon name="trash" />
                        {t('common.delete')}
                    </button>
                )}
            </div>
        </Sheet>
    );
}

export default function Staff({ tab, counts, staff, roles }: Props) {
    const { t, ago, format } = useText();
    const me = useMe();
    const { flash } = usePage();
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState<'invite' | Person | null>(null);
    const [closedLink, setClosedLink] = useState<string>();
    const link = flash.link && flash.link.url !== closedLink ? flash.link : null;
    const shown = staff.filter((person) => `${person.name} ${person.email} ${person.role}`.toLowerCase().includes(query.trim().toLowerCase()));
    const editable = (person: Person) => person.manageable && (me.may('users.edit') || me.may('users.delete'));

    const seen = (person: Person) => {
        if (person.status !== 'invited') return ago(person.seen);
        if (!person.expires || new Date(person.expires) < new Date()) return t('staff.expired');

        return t('staff.expires', { date: format(person.expires, { day: 'numeric', month: 'short' }) });
    };

    return (
        <Page
            title={t('modules.users.name')}
            about={t('modules.users.about')}
            action={
                me.may('users.add') && (
                    <button type="button" className="button primary" onClick={() => setOpen('invite')}>
                        <Icon name="plus" />
                        {t('staff.invite')}
                    </button>
                )
            }
            tabs={<Tabs current={tab} items={TABS.map((key) => ({ key, label: t(`staff.${key}`), count: counts[key], href: key === 'active' ? '/users' : `/users?tab=${key}` }))} />}
        >
            <Card className="fill" footer={<span>{shown.length === 1 ? t('common.record') : t('common.records', { n: shown.length })}</span>}>
                <div className="tools">
                    <input className="text" type="search" value={query} placeholder={t('common.filter')} aria-label={t('common.filter')} onChange={(event) => setQuery(event.target.value)} />
                </div>
                <div className="list" style={{ '--columns': '1.7fr 1.5fr 1.1fr 1fr 110px 20px' } as React.CSSProperties}>
                    <div className="list-head">
                        <span>{t('staff.name')}</span>
                        <span>{t('staff.email')}</span>
                        <span>{t('staff.role')}</span>
                        <span>{t('staff.seen')}</span>
                        <span>{t('common.status')}</span>
                    </div>
                    {shown.map((person) => (
                        <button
                            key={person.id}
                            type="button"
                            className="list-row"
                            style={{ opacity: 1 }}
                            disabled={!person.isMe && !editable(person)}
                            title={person.isMe || person.manageable ? undefined : t('staff.not_yours')}
                            onClick={() => (person.isMe ? router.visit('/account') : setOpen(person))}
                        >
                            <span className="main">
                                <Avatar name={person.name} />
                                <span>{person.name}</span>
                                {person.twoFactor && <i className="tag" style={{ fontStyle: 'normal' }} title={t('two_factor.title')}>2FA</i>}
                                {person.isMe && <i className="tag" style={{ fontStyle: 'normal' }}>{t('staff.you')}</i>}
                            </span>
                            <span className="quiet">{person.email}</span>
                            <span className="quiet">{person.role}</span>
                            <span className="quiet">{seen(person)}</span>
                            <State kind={STATE[person.status]}>{t(`staff.${person.status}`)}</State>
                            {(person.isMe || editable(person)) && <span className="go"><Icon name="go" /></span>}
                        </button>
                    ))}
                    {shown.length === 0 && <p className="nil">{query ? t('common.no_match') : t(tab === 'active' ? 'common.nothing' : `staff.empty_${tab}`)}</p>}
                </div>
            </Card>

            {open === 'invite' && (
                <Sheet title={t('staff.invite')} onClose={() => setOpen(null)}>
                    <p>{t('staff.invite_about')}</p>
                    <StaffForm roles={roles} onClose={() => setOpen(null)} />
                </Sheet>
            )}
            {open && open !== 'invite' && <PersonSheet key={open.id} person={open} roles={roles} onClose={() => setOpen(null)} />}
            {!open && link && <LinkSheet key={link.url} link={link} onClose={() => setClosedLink(link.url)} />}
        </Page>
    );
}

Staff.layout = inShell;
