import { Link } from '@inertiajs/react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { Card, Chip, Icon, State } from '../ui';

type Role = { id: number; name: string; locked: boolean; staff: number; modules: string[]; special: string[] };

export default function Roles({ roles, total }: { roles: Role[]; total: number }) {
    const { t } = useText();
    const me = useMe();

    return (
        <Page
            title={t('modules.roles.name')}
            about={t('modules.roles.about')}
            action={
                me.may('roles.add') && (
                    <Link className="button primary" href="/roles/create">
                        <Icon name="plus" />
                        {t('roles.add')}
                    </Link>
                )
            }
        >
            <Card className="fill" footer={<span>{roles.length === 1 ? t('common.record') : t('common.records', { n: roles.length })}</span>}>
                <div className="list" style={{ '--columns': '1.3fr 1fr 1.8fr 80px 120px 20px' } as React.CSSProperties}>
                    <div className="list-head">
                        <span>{t('staff.role')}</span>
                        <span>{t('roles.access')}</span>
                        <span>{t('special.title')}</span>
                        <span>{t('roles.staff')}</span>
                        <span>{t('common.status')}</span>
                    </div>
                    {roles.map((role) => (
                        <Link key={role.id} className="list-row" href={`/roles/${role.id}`}>
                            <span className="main">
                                <Chip icon={role.locked ? 'shield' : 'grid'} tone={role.locked ? 'accent' : ''} />
                                <span>{role.name}</span>
                            </span>
                            <span className="quiet">{role.locked ? t('roles.all_menus') : t('roles.menus', { n: role.modules.length, total })}</span>
                            <span className="quiet">{role.locked ? t('roles.all') : role.special.map((name) => t(`special.${name}.name`)).join(', ') || t('common.none')}</span>
                            <span className="quiet count">
                                <Icon name="user" />
                                {role.staff}
                            </span>
                            <State kind={role.locked ? 'lock' : 'ok'}>{t(role.locked ? 'roles.locked' : 'staff.active')}</State>
                            <span className="go">
                                <Icon name="go" />
                            </span>
                        </Link>
                    ))}
                </div>
            </Card>
        </Page>
    );
}

Roles.layout = inShell;
