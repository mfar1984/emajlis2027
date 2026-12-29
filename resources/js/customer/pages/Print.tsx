import { seatAll } from '../../admin/event-tabs';
import type { SeatingData } from '../../admin/event-tabs';
import { FloorPlan, tableName } from '../../admin/floor';
import type { Table } from '../../admin/floor';
import { useText } from '../../admin/lib';

/** Pelan dan senarai nama setiap meja, untuk dicetak dan diletakkan di pintu masuk. */
export default function Print({ name, back, data }: { name: string; back: string; data: SeatingData }) {
    const { t } = useText();
    const tables = data.items.filter((item): item is Table => item.kind === 'table').sort((a, b) => a.label.localeCompare(b.label, undefined, { numeric: true }));
    const { at } = seatAll(data.parties, Object.fromEntries(data.parties.map((party) => [party.id, party.people])), new Map(tables.map((table) => [table.id, table])));
    const people = Object.fromEntries(tables.map((table) => [table.id, Array.from(at[table.id] ?? [], (guest) => guest?.name)]));
    const taken = Object.fromEntries(tables.map((table) => [table.id, people[table.id].filter(Boolean).length]));

    return (
        <div className="cetak">
            <div className="row" style={{ marginBottom: 20 }}>
                <a className="button" href={back}>{t('events.print_back')}</a>
                <button type="button" className="button primary" onClick={() => window.print()}>{t('events.print')}</button>
            </div>
            <h1>{name}</h1>
            <FloorPlan items={data.items} taken={taken} people={people} />
            <div className="cetak-meja">
                {tables.map((table) => (
                    <section key={table.id}>
                        <h2>{tableName(table, t)} {table.tag && <span>{table.tag}</span>} <small>{table.reserved ? t('events.reserved') : `${taken[table.id]}/${table.seats}`}</small></h2>
                        <ul>
                            {(at[table.id] ?? []).map((guest) => guest && (
                                <li key={guest.key}>{guest.seat! + 1}. <b>{guest.name}</b>{guest.name !== guest.party.name && ` (${guest.party.name})`}</li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>
        </div>
    );
}
