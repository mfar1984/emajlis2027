import { inOrder, peopleOf } from '../../admin/event-tabs';
import type { SeatingData } from '../../admin/event-tabs';
import { FloorPlan, tableName } from '../../admin/floor';
import type { Table } from '../../admin/floor';
import { useText } from '../../admin/lib';

/** Pelan dan senarai nama setiap meja, untuk dicetak dan diletakkan di pintu masuk. */
export default function Print({ name, back, data }: { name: string; back: string; data: SeatingData }) {
    const { t } = useText();
    const tables = data.items.filter((item): item is Table => item.kind === 'table').sort((a, b) => a.label.localeCompare(b.label, undefined, { numeric: true }));
    const at = (table: Table) => inOrder(data.parties.filter((party) => party.table === table.id));
    const taken = Object.fromEntries(tables.map((table) => [table.id, at(table).reduce((sum, party) => sum + party.pax, 0)]));

    return (
        <div className="cetak">
            <div className="row" style={{ marginBottom: 20 }}>
                <a className="button" href={back}>{t('events.print_back')}</a>
                <button type="button" className="button primary" onClick={() => window.print()}>{t('events.print')}</button>
            </div>
            <h1>{name}</h1>
            <FloorPlan items={data.items} taken={taken} />
            <div className="cetak-meja">
                {tables.map((table) => (
                    <section key={table.id}>
                        <h2>{tableName(table, t)} {table.tag && <span>{table.tag}</span>} <small>{table.reserved ? t('events.reserved') : `${taken[table.id]}/${table.seats}`}</small></h2>
                        <ul>
                            {at(table).map((party) => {
                                const others = peopleOf(party).filter((name) => name !== party.name);

                                return <li key={party.id}><b>{party.name}</b>{others.length > 0 && `, ${others.join(', ')}`}</li>;
                            })}
                        </ul>
                    </section>
                ))}
            </div>
        </div>
    );
}
