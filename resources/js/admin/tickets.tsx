import { Link } from '@inertiajs/react';
import { useText } from './lib';
import { useWhen } from './sales';
import { Chip, State } from './ui';

export type TicketStatus = 'new' | 'replied' | 'resolved';
export type TicketRow = { id: number; number: string; kind: 'support' | 'corporate'; status: TicketStatus; subject: string; name: string; excerpt: string | null; at: string };

const KIND = { new: 'bad', replied: 'wait', resolved: 'ok' } as const;

export function TicketState({ status }: { status: TicketStatus }) {
    const { t } = useText();

    return <State kind={KIND[status]}>{t(`tickets.status.${status}`)}</State>;
}

/** Senarai ringkas untuk halaman lain. */
export function TicketLines({ tickets }: { tickets: TicketRow[] }) {
    const when = useWhen();

    return (
        <div className="lines">
            {tickets.map((ticket) => (
                <Link key={ticket.id} href={`/tickets/${ticket.id}`}>
                    <Chip icon={ticket.kind === 'corporate' ? 'build' : 'tick'} />
                    <span className="words"><b>{ticket.subject}</b><small>{ticket.number}, {when(ticket.at)}</small></span>
                    <TicketState status={ticket.status} />
                </Link>
            ))}
        </div>
    );
}
