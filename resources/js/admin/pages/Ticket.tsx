import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { phoneText, useWhen } from '../sales';
import type { Contact } from '../sales';
import { TicketLines, TicketState } from '../tickets';
import type { TicketRow } from '../tickets';
import { Avatar, Card, CopyButton, Icon, Sheet, TextArea } from '../ui';

type Message = { id: number; fromStaff: boolean; name: string | null; body: string; emailed: boolean; at: string };
type Props = {
    ticket: TicketRow & { email: string | null; phone: string | null; locale: string; created: string; staff: string | null; url: string };
    messages: Message[];
    customer: Contact | null;
    others: TicketRow[];
    mail: boolean;
    language: string;
};

function Reply({ ticket, mail, language }: Pick<Props, 'ticket' | 'mail' | 'language'>) {
    const { t } = useText();
    const { data, setData, post, processing, errors, reset } = useForm({ body: '' });

    return (
        <form
            className="box divided fields"
            onSubmit={(event) => {
                event.preventDefault();
                post(`/tickets/${ticket.id}/reply`, { preserveScroll: true, onSuccess: () => reset() });
            }}
        >
            <TextArea label={t('tickets.reply')} rows={5} value={data.body} error={errors.body} onChange={(value) => setData('body', value)} />
            <p className="note" style={{ margin: 0 }}>
                {ticket.email ? t(mail ? 'tickets.will_email' : 'tickets.no_mail', { email: ticket.email }) : t('tickets.no_email')} {t('tickets.language', { language })}
            </p>
            <div className="row"><button className="button primary" disabled={processing || !data.body.trim()}><Icon name="mail" />{t('tickets.send')}</button></div>
        </form>
    );
}

export default function Ticket({ ticket, messages, customer, others, mail, language }: Props) {
    const { t } = useText();
    const me = useMe();
    const when = useWhen();
    const [deleting, setDeleting] = useState(false);
    const resolved = ticket.status === 'resolved';

    return (
        <Page
            title={ticket.subject}
            about={`${ticket.number}, ${t(`tickets.kinds.${ticket.kind}`)}. ${t(ticket.staff ? 'tickets.recorded' : 'tickets.sent', { time: when(ticket.created), name: ticket.staff ?? '' })}`}
            back={{ href: `/tickets?tab=${ticket.kind === 'corporate' ? 'corporate' : ticket.status}`, label: t('modules.tickets.name') }}
            action={<TicketState status={ticket.status} />}
        >
            <div className="duo">
                <Card title={t('tickets.conversation')} icon="chat">
                    <div className="talks">
                        {messages.map((message) => (
                            <article key={message.id} className={message.fromStaff ? 'ours' : ''}>
                                <header>
                                    <b>{message.name ?? t('tickets.former')}</b>
                                    <time dateTime={message.at}>{when(message.at)}</time>
                                    {message.fromStaff && <small>{t(message.emailed ? 'tickets.emailed' : 'tickets.not_emailed')}</small>}
                                </header>
                                <p>{message.body}</p>
                            </article>
                        ))}
                    </div>
                    {me.may('tickets.edit') && <Reply ticket={ticket} mail={mail} language={language} />}
                </Card>

                <div className="stack">
                    <Card title={t('tickets.who')} icon="user">
                        <div className="lines">
                            {customer && me.may('customers.view') ? (
                                <Link href={`/customers/${customer.id}`}>
                                    <Avatar name={customer.name} />
                                    <span className="words"><b>{customer.name}</b><small>{t('tickets.matched')}</small></span>
                                    <Icon name="go" />
                                </Link>
                            ) : (
                                <div><Avatar name={ticket.name} /><span className="words"><b>{ticket.name}</b><small>{t('tickets.someone_new')}</small></span></div>
                            )}
                            {ticket.email && <div><Icon name="mail" /><span className="words">{ticket.email}</span></div>}
                            {ticket.phone && <div><Icon name="chat" /><span className="words">{phoneText(ticket.phone)}</span></div>}
                        </div>
                    </Card>
                    <Card title={t('tickets.link')} icon="link">
                        <div className="box">
                            <p className="note" style={{ margin: 0 }}>{t('tickets.link_about')}</p>
                            <p className="private">{ticket.url}</p>
                            <div className="row">
                                <CopyButton text={ticket.url} label={t('staff.copy')} />
                                {ticket.phone && (
                                    <a className="button" target="_blank" rel="noopener noreferrer" href={`https://wa.me/${ticket.phone}?text=${encodeURIComponent(t('tickets.whatsapp', { name: ticket.name, subject: ticket.subject, url: ticket.url }))}`}>
                                        <Icon name="chat" />
                                        WhatsApp
                                    </a>
                                )}
                            </div>
                        </div>
                    </Card>
                    {others.length > 0 && <Card title={t('tickets.others')} icon="tick"><TicketLines tickets={others} /></Card>}
                    <div className="row">
                        {me.may('tickets.edit') && (
                            <button type="button" className="button" onClick={() => router.post(`/tickets/${ticket.id}/resolve`, {}, { preserveScroll: true })}>
                                <Icon name={resolved ? 'undo' : 'check'} />
                                {t(resolved ? 'tickets.reopen' : 'tickets.resolve')}
                            </button>
                        )}
                        {me.may('tickets.delete') && <button type="button" className="button danger" onClick={() => setDeleting(true)}><Icon name="trash" />{t('common.delete')}</button>}
                    </div>
                </div>
            </div>

            {deleting && (
                <Sheet title={t('tickets.delete')} onClose={() => setDeleting(false)}>
                    <p>{t('tickets.delete_confirm', { number: ticket.number })}</p>
                    <div className="row after">
                        <button type="button" className="button danger primary" onClick={() => router.delete(`/tickets/${ticket.id}`)}>{t('common.delete')}</button>
                        <button type="button" className="button" onClick={() => setDeleting(false)}>{t('common.cancel')}</button>
                    </div>
                </Sheet>
            )}
        </Page>
    );
}

Ticket.layout = inShell;
