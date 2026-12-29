import { useState } from 'react';
import { useText } from './lib';
import { Chip, Icon } from './ui';

export type MailRow = { id: number; kind: string; email: string; status: 'sent' | 'failed' | 'off'; reason: string | null; detail: string | null; staff: string | null; at: string };

/** Satu e-mel yang cuba dihantar, dengan sebabnya jika gagal. "dated" untuk senarai yang tidak dibahagikan mengikut hari. */
export function MailEntry({ mail, dated }: { mail: MailRow; dated?: boolean }) {
    const { t, time, format } = useText();
    const [open, setOpen] = useState(false);
    const bad = mail.status !== 'sent';

    return (
        <article className="entry">
            <button type="button" className={`log${dated ? ' short' : ''}`} aria-expanded={open} onClick={() => setOpen(!open)}>
                <Chip icon={bad ? 'alert' : 'mail'} tone={bad ? 'red' : ''} />
                <time dateTime={mail.at}>{dated ? format(mail.at, { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', hour12: true }) : time(mail.at)}</time>
                <span>{t(`mails.${mail.status}`, { kind: t(`mails.kinds.${mail.kind}`), email: mail.email })}</span>
                {!dated && <small>{mail.staff}</small>}
                <Icon name="go" />
            </button>
            {open && (
                <div className={`detail${dated ? ' short' : ''}`}>
                    <dl>
                        {bad && <div><dt>{t('mails.reason')}</dt><dd>{t(mail.status === 'off' ? 'mails.off_about' : `mails.reasons.${mail.reason ?? 'other'}`)}</dd></div>}
                        {mail.detail && <div><dt>{t('mails.reply')}</dt><dd><code>{mail.detail}</code></dd></div>}
                        <div><dt>{t('mails.by')}</dt><dd>{mail.staff ?? t('logs.system')}</dd></div>
                    </dl>
                    {!bad && <p>{t('mails.about')}</p>}
                </div>
            )}
        </article>
    );
}
