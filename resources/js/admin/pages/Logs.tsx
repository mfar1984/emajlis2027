import { router } from '@inertiajs/react';
import { Fragment, useState } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { iconOf, toneOf, useLogText } from '../logs';
import type { LogRow } from '../types';
import { Card, Chip, Icon, Pager, Search, State, Tabs } from '../ui';

type Props = {
    tab: 'activity' | 'security';
    kind: string | null;
    kinds: string[];
    search: string;
    look: number;
    /** Alamat yang sedang disekat, dan alamat staf ini sendiri. */
    blocked: string[];
    mine: string | null;
    staffId: number | null;
    staff: { id: number; name: string }[];
    logs: LogRow[];
    total: number;
    from: number | null;
    to: number | null;
    previous: string | null;
    next: string | null;
};

function Detail({ log, blocked, mine }: { log: LogRow; blocked: string[]; mine: string | null }) {
    const { t } = useText();
    const { label, value } = useLogText();
    const me = useMe();
    const [busy, setBusy] = useState(false);
    // Hanya rekod yang mencurigakan, dan bukan alamat staf ini sendiri.
    const suspect = log.address && log.address !== mine && (log.status === 'bad' || log.event.startsWith('attack_'));

    return (
        <div className="detail">
            <dl>
                {log.changes.map((change) => (
                    <div key={change.field}>
                        <dt>{label(change.field, log.event)}</dt>
                        <dd className="diff">{value(change, 'old')}{value(change, 'old') && value(change, 'new') && <span className="arrow">→</span>}<b>{value(change, 'new')}</b></dd>
                    </div>
                ))}
                {log.device && <div><dt>{t('logs.device')}</dt><dd>{log.device}</dd></div>}
                {log.ip && <div><dt>{t('logs.ip')}</dt><dd>{log.ip}</dd></div>}
            </dl>
            {suspect && blocked.includes(log.address!) && <State kind="ok">{t('logs.is_blocked', { ip: log.ip! })}</State>}
            {suspect && !blocked.includes(log.address!) && me.may('settings.edit') && (
                <button type="button" className="button danger" disabled={busy} onClick={() => router.post('/settings/blocked', { ip: log.ip }, { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>
                    {t('logs.block', { ip: log.ip! })}
                </button>
            )}
        </div>
    );
}

export default function Logs({ tab, kind, kinds, search, look, blocked, mine, staffId, staff, logs, total, from, to, previous, next }: Props) {
    const { t, lines, day, dayKey, time } = useText();
    const { actor, sentence } = useLogText();
    const me = useMe();
    const [open, setOpen] = useState<number | null>(null);
    const urlOf = (change: { tab?: string; kind?: string | null; staff?: string }) => {
        const query = { tab, kind, staff: staffId ? String(staffId) : '', q: search, ...change };

        return `/logs?${new URLSearchParams(Object.entries(query).filter((entry): entry is [string, string] => Boolean(entry[1])))}`;
    };

    return (
        <Page
            title={t('modules.logs.name')}
            about={t('modules.logs.about')}
            action={
                me.may('special.export') && (
                    <a className="button" href={urlOf({}).replace('/logs?', '/logs/export?')} download>
                        <Icon name="down" />
                        {t('logs.export')}
                    </a>
                )
            }
            tabs={<Tabs current={tab} items={(['activity', 'security', 'emails'] as const).map((key, index) => ({ key, label: lines('modules.logs.tabs')[index], href: key === 'emails' ? '/logs?tab=emails' : urlOf({ tab: key, kind: null }) }))} />}
        >
            {tab === 'security' && !kind && look > 0 && (
                <div className="alert">
                    <Icon name="alert" />
                    <span className="words"><b>{t('logs.look_today', { n: look })}</b> {t('logs.look_about')}</span>
                    <button type="button" className="button" onClick={() => router.get(urlOf({ kind: 'look' }))}>{t('logs.show')}</button>
                </div>
            )}
            <Card className="fill" footer={<Pager page={{ total, from, to, previous, next }} />}>
                <div className="tools">
                    <Search key={`${tab}-${kind}-${staffId}`} url="/logs" with={{ tab, ...(kind ? { kind } : {}), ...(staffId ? { staff: String(staffId) } : {}) }} query={search} label={t('logs.search')} />
                    <select aria-label={t('logs.filter_staff')} value={staffId ?? ''} onChange={(event) => router.get(urlOf({ staff: event.target.value }), {}, { preserveState: true })}>
                        <option value="">{t('logs.all_staff')}</option>
                        {staff.map((person) => (
                            <option key={person.id} value={person.id}>{person.name}</option>
                        ))}
                    </select>
                    <div className="filters">
                        {[null, ...kinds].map((key) => <button key={key ?? 'all'} type="button" aria-pressed={kind === key} onClick={() => router.get(urlOf({ kind: key }), {}, { preserveState: true, preserveScroll: true })}>{t(`logs.kinds.${key ?? 'all'}`)}</button>)}
                    </div>
                </div>
                <div className="list">
                    {logs.map((log, index) => (
                        <Fragment key={log.id}>
                            {(index === 0 || dayKey(logs[index - 1].at) !== dayKey(log.at)) && <h2 className="day">{day(log.at)}</h2>}
                            <article className="entry">
                                <button type="button" className="log" aria-expanded={open === log.id} onClick={() => setOpen(open === log.id ? null : log.id)}>
                                    <Chip icon={iconOf(log)} tone={toneOf(log)} />
                                    <time dateTime={log.at}>{time(log.at)}</time>
                                    <span><b>{actor(log)}</b> {sentence(log)}</span>
                                    <small>{log.device ?? log.ip}</small>
                                    <Icon name="go" />
                                </button>
                                {open === log.id && <Detail log={log} blocked={blocked} mine={mine} />}
                            </article>
                        </Fragment>
                    ))}
                    {logs.length === 0 && <p className="nil">{t(kind || search || staffId ? 'logs.no_match' : 'common.nothing')}</p>}
                </div>
            </Card>
        </Page>
    );
}

Logs.layout = inShell;
