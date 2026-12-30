import { router } from '@inertiajs/react';
import { Fragment } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { MailEntry } from '../mails';
import type { MailRow } from '../mails';
import { Card, Icon, Pager, Search, Tabs } from '../ui';
import type { Paged } from '../ui';

type Props = { status: 'failed' | null; search: string; failed: number; mails: Paged<MailRow> };

export default function Mails({ status, search, failed, mails }: Props) {
    const { t, lines, day, dayKey } = useText();
    const me = useMe();
    const urlOf = (path: string, only: string | null) => `${path}?${new URLSearchParams({ tab: 'emails', ...(only ? { status: only } : {}), ...(search ? { q: search } : {}) })}`;

    return (
        <Page
            title={t('modules.logs.name')}
            about={t('mails.about')}
            action={me.may('special.export') && <a className="button" href={urlOf('/logs/export', status)} download><Icon name="down" />{t('logs.export')}</a>}
            tabs={<Tabs current="emails" items={['activity', 'security', 'emails'].map((key, index) => ({ key, label: lines('modules.logs.tabs')[index], href: `/logs?tab=${key}` }))} />}
        >
            {!status && failed > 0 && (
                <div className="alert">
                    <Icon name="alert" />
                    <span className="words"><b>{t('mails.failed_today', { n: failed })}</b></span>
                    <button type="button" className="button" onClick={() => router.get('/logs?tab=emails&status=failed')}>{t('logs.show')}</button>
                </div>
            )}
            <Card className="fill" footer={<Pager page={mails} />}>
                <div className="tools">
                    <Search key={status ?? 'all'} url="/logs" with={{ tab: 'emails', ...(status ? { status } : {}) }} query={search} label={t('mails.search')} />
                    <div className="filters">
                        {([null, 'failed'] as const).map((key) => <button key={key ?? 'all'} type="button" aria-pressed={status === key} onClick={() => router.get(urlOf('/logs', key), {}, { preserveState: true, preserveScroll: true })}>{t(key ? 'mails.not_sent' : 'mails.all')}</button>)}
                    </div>
                </div>
                <div className="list">
                    {mails.rows.map((mail, index) => (
                        <Fragment key={mail.id}>
                            {(index === 0 || dayKey(mails.rows[index - 1].at) !== dayKey(mail.at)) && <h2 className="day">{day(mail.at)}</h2>}
                            <MailEntry mail={mail} />
                        </Fragment>
                    ))}
                    {mails.rows.length === 0 && <p className="nil">{t(status || search ? 'logs.no_match' : 'mails.none')}</p>}
                </div>
            </Card>
        </Page>
    );
}

Mails.layout = inShell;
