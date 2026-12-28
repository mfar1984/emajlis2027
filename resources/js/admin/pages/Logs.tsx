import { router } from '@inertiajs/react';
import { Fragment } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { iconOf, toneOf, useLogText } from '../logs';
import type { LogRow } from '../types';
import { Card, Chip, Icon, Pager, Tabs } from '../ui';

type Props = {
    tab: 'activity' | 'security';
    staffId: number | null;
    staff: { id: number; name: string }[];
    logs: LogRow[];
    total: number;
    from: number | null;
    to: number | null;
    previous: string | null;
    next: string | null;
};

function Detail({ log }: { log: LogRow }) {
    const { label, value } = useLogText();

    if (log.changes.length === 0) {
        return <span className="diff">{[log.device, log.ip].filter(Boolean).join(', ')}</span>;
    }

    return (
        <span className="diff">
            {log.changes.map((change) => (
                <span key={change.field}>
                    {label(change.field, log.event)}: {value(change, 'old')}
                    {value(change, 'old') && value(change, 'new') && <span className="arrow">→</span>}
                    <b>{value(change, 'new')}</b>
                </span>
            ))}
        </span>
    );
}

export default function Logs({ tab, staffId, staff, logs, total, from, to, previous, next }: Props) {
    const { t, lines, day, dayKey, time } = useText();
    const { actor, sentence } = useLogText();
    const me = useMe();
    const query = new URLSearchParams({ tab, ...(staffId ? { staff: String(staffId) } : {}) });
    const tabUrl = (key: string) => `/logs?${new URLSearchParams({ tab: key, ...(staffId ? { staff: String(staffId) } : {}) })}`;

    return (
        <Page
            title={t('modules.logs.name')}
            about={t('modules.logs.about')}
            action={
                me.may('special.export') && (
                    <a className="button" href={`/logs/export?${query}`} download>
                        <Icon name="down" />
                        {t('logs.export')}
                    </a>
                )
            }
            tabs={<Tabs current={tab} items={(['activity', 'security'] as const).map((key, index) => ({ key, label: lines('modules.logs.tabs')[index], href: tabUrl(key) }))} />}
        >
            <Card
                className="fill"
                footer={<Pager page={{ total, from, to, previous, next }} />}
            >
                <div className="tools">
                    <select aria-label={t('logs.filter_staff')} value={staffId ?? ''} onChange={(event) => router.get('/logs', { tab, ...(event.target.value ? { staff: event.target.value } : {}) }, { preserveState: true })}>
                        <option value="">{t('logs.all_staff')}</option>
                        {staff.map((person) => (
                            <option key={person.id} value={person.id}>{person.name}</option>
                        ))}
                    </select>
                </div>
                <div className="list">
                    {logs.map((log, index) => (
                        <Fragment key={log.id}>
                            {(index === 0 || dayKey(logs[index - 1].at) !== dayKey(log.at)) && <h2 className="day">{day(log.at)}</h2>}
                            <article className="log">
                                <Chip icon={iconOf(log)} tone={toneOf(log)} />
                                <time dateTime={log.at}>{time(log.at)}</time>
                                <b>{actor(log)}</b>
                                <span>{sentence(log)}</span>
                                <Detail log={log} />
                            </article>
                        </Fragment>
                    ))}
                    {logs.length === 0 && <p className="nil">{t('common.nothing')}</p>}
                </div>
            </Card>
        </Page>
    );
}

Logs.layout = inShell;
