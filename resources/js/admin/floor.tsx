import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import type { CSSProperties, KeyboardEvent, PointerEvent, ReactNode } from 'react';
import { arrange, bodyOf, clamp, clash, isTable, MOST, NAME, named, place, SHAPES, shortage, sizeOf, spaceOf, STEP, textWidth, TONES } from './floor-plan';
import type { Colour, FloorItem, Marker, Shape, Table } from './floor-plan';
import { useText } from './lib';
import type { Translate } from './lib';
import { Card, Field, Icon, Select, Switch } from './ui';

export type { FloorItem, Shape, Table } from './floor-plan';
export { SHAPES } from './floor-plan';
export type FloorDefaults = Record<`${Shape}_seats`, number> & { markers: string[]; seat_numbers: boolean; lock_reserved: boolean };

const ROLES = ['guest', 'vip', 'main'] as const;
const ZOOMS = [0.25, 0.35, 0.5, 0.65, 0.8, 1, 1.25, 1.6, 2];

const COLOURS = Object.keys(TONES) as Colour[];

/** "Meja M5", atau nama itu sendiri jika pelanggan menaip nama penuh seperti "Keluarga pengantin". */
export const tableName = (table: Table, t: Translate) => (table.label.length > 5 ? table.label : t('halls.table_title', { name: table.label }));
const markerName = (marker: Marker, t: Translate) => marker.name?.trim() || t(`halls.marker.${marker.what}`);

/** Nama di setiap kerusi. Kerusi kosong tiada nama. */
export type Sitting = (string | undefined)[];

function Seats({ table, taken, people, numbered, picked }: { table: Table; taken: number; people?: Sitting; numbered?: boolean; picked?: Set<number> }) {
    const [width, height] = bodyOf(table);
    const spots: [number, number][] = [];

    if (table.shape === 'round') {
        for (let i = 0; i < table.seats; i++) {
            const angle = (i / table.seats) * Math.PI * 2 - Math.PI / 2;
            spots.push([Math.cos(angle) * (width / 2 + 9), Math.sin(angle) * (width / 2 + 9)]);
        }
    } else if (table.shape === 'half') {
        for (let i = 0; i < table.seats; i++) {
            const angle = ((i + 0.5) / table.seats) * Math.PI;
            spots.push([-Math.cos(angle) * (width / 2 + 9), Math.sin(angle) * (width / 2 + 9) - height / 2]);
        }
    } else {
        // Segi empat berkerusi pada empat sisi, meja panjang pada dua sisi sahaja.
        const sides = table.shape === 'square' ? 4 : 2;

        for (let side = 0; side < sides; side++) {
            const count = Math.floor(table.seats / sides) + (side < table.seats % sides ? 1 : 0);

            for (let i = 0; i < count; i++) {
                const along = ((i + 0.5) / count - 0.5) * (side < 2 ? width : height);
                const out = (side < 2 ? height : width) / 2 + 9;
                const sign = side % 2 ? 1 : -1;
                spots.push(side < 2 ? [along, out * sign] : [out * sign, along]);
            }
        }
    }

    const filled = (i: number) => (people ? Boolean(people[i]) : i < taken);

    return spots.map(([x, y], i) => (
        <g key={i} data-seat={numbered ? i : undefined}>
            {/* Sasaran jari yang lebih besar daripada kerusi yang dilukis. */}
            {numbered && <circle className="reach" cx={x} cy={y} r="13" />}
            <circle className={`seat ${filled(i) ? 'taken' : ''} ${picked?.has(i) ? 'picked' : ''}`} cx={x} cy={y} r={numbered ? 9 : 6}>{people?.[i] && <title>{`${i + 1}. ${people[i]}`}</title>}</circle>
            {numbered && <text className={filled(i) ? 'seat-no taken' : 'seat-no'} transform={`rotate(${-table.turn} ${x} ${y})`} x={x} y={y + 3.5}>{i + 1}</text>}
        </g>
    ));
}

/** Warna sama untuk tag yang sama, supaya setiap kumpulan mudah dilihat pada pelan besar. */
const TAG_TONES = Object.values(TONES);
const tonesOf = (items: FloorItem[]) => new Map([...new Set(items.map((item) => (isTable(item) && item.tag?.trim()) || '').filter(Boolean))].map((tag, i): [string, string] => [tag, TAG_TONES[i % TAG_TONES.length]]));

/** Teks dipecahkan kepada baris pendek supaya muat di bawah meja. */
function tagLines(tag: string, most = 2) {
    const lines = [''];

    for (const word of tag.split(/\s+/)) {
        const last = lines[lines.length - 1];

        if (last && last.length + word.length > 15) lines.push(word);
        else lines[lines.length - 1] = last ? `${last} ${word}` : word;
    }

    const short = lines.length > most ? [...lines.slice(0, most - 1), `${lines[most - 1]}…`] : lines;

    return short.map((line) => (line.length > 18 ? `${line.slice(0, 17)}…` : line));
}

/** Nama yang pendek ditulis di dalam meja, yang panjang di bawahnya. */
function fits(table: Table, note: string) {
    const [width, height] = bodyOf(table);
    const inline = table.shape === 'long' && !table.turn;
    const room = table.shape === 'half' ? (table.turn % 180 ? height : width * 0.7) : table.turn % 180 ? height : width;

    return textWidth(inline ? `${table.label}  ${note}` : table.label, 18) <= room - 8;
}

export function Drawing({ item, bare, taken, tones, people, numbered, picked }: { item: FloorItem; bare?: boolean; taken?: number; tones: Map<string, string>; people?: Sitting; numbered?: boolean; picked?: Set<number> }) {
    const { t } = useText();
    const [width, height] = bodyOf(item);

    if (item.kind === 'marker') {
        return (
            <>
                <rect className="marker" transform={`rotate(${item.turn})`} x={-width / 2} y={-height / 2} width={width} height={height} rx="5" />
                <text transform={`rotate(${item.turn ? -90 : 0})`} dy="6">{markerName(item, t)}</text>
            </>
        );
    }

    const tone = item.colour ? TONES[item.colour] : tones.get(item.tag?.trim() ?? '');
    const note = item.reserved ? t('events.reserved') : taken === undefined ? String(item.seats) : `${taken}/${item.seats}`;
    const look = `top ${item.role} ${item.reserved ? 'reserved' : taken && taken >= item.seats ? 'full' : ''}`;

    const inline = item.shape === 'long' && !item.turn;
    const inside = fits(item, note);
    const below = [
        ...(inside ? [] : tagLines(item.label).map((line) => ({ line, className: 'tag label' }))),
        ...(item.tag ? tagLines(item.tag, inside ? 2 : 1).map((line) => ({ line, className: 'tag' })) : []),
    ];

    return (
        <>
            <g className={tone && `tagged-top ${item.colour ? 'coloured' : ''}`} style={{ '--tag': tone } as CSSProperties} transform={`rotate(${item.turn})`}>
                <Seats table={item} taken={taken ?? 0} people={people} numbered={numbered} picked={picked} />
                {item.shape === 'round' ? <circle className={look} r={width / 2} /> : item.shape === 'half' ? (
                    <path className={look} d={`M${-width / 2} ${-height / 2}h${width}a${width / 2} ${width / 2} 0 0 1 ${-width} 0z`} />
                ) : <rect className={look} x={-width / 2} y={-height / 2} width={width} height={height} rx="5" />}
            </g>
            {!bare && (
                <>
                    {inside && <text className={look.replace('top', 'name')} dy={inline ? 6 : item.shape === 'half' ? -4 : 0}>{item.label}{inline && `  ${note}`}</text>}
                    {(!inside || !inline) && <text className={look.replace('top', 'number')} dy={inside ? (item.shape === 'half' ? 15 : 19) : 6}>{note}</text>}
                    {below.map(({ line, className }, i) => <text key={i} className={className} style={className === 'tag' ? { fill: tone } : undefined} y={spaceOf(item)[1] / 2 + 13 + i * 16}>{line}</text>)}
                </>
            )}
        </>
    );
}

/** Lakaran kecil untuk senarai. */
export const FloorSketch = ({ items, box }: { items: FloorItem[]; box?: string }) => (
    <svg className="floor sketch" viewBox={box ?? `0 0 ${sizeOf(items).join(' ')}`} aria-hidden="true">
        {items.map((item) => (
            <g key={item.id} transform={`translate(${item.x} ${item.y})`}>
                <Drawing item={item} tones={tonesOf(items)} bare />
            </g>
        ))}
    </svg>
);

/** Pelan penuh dengan nama meja, untuk dicetak. */
export const FloorPlan = ({ items, taken, people }: { items: FloorItem[]; taken: Record<string, number>; people: Record<string, Sitting> }) => (
    <svg className="floor" viewBox={`0 0 ${sizeOf(items).join(' ')}`} role="img">
        {items.map((item) => (
            <g key={item.id} transform={`translate(${item.x} ${item.y})`}>
                <Drawing item={item} tones={tonesOf(items)} taken={taken[item.id] ?? 0} people={people[item.id] ?? []} />
            </g>
        ))}
    </svg>
);

/** Untuk majlis sebenar: tetamu di setiap kerusi, dan orang yang sedang dipilih untuk dipindahkan. */
export type Seating = {
    taken: Record<string, number>;
    people: Record<string, Sitting>;
    picked: { count: number; seats: Record<string, Set<number>> } | null;
    onSeat: (table: Table, seat: number | null) => void;
    onPick: (table: Table, seat: number) => void;
    onDrag: (from: Table, seat: number, to: Table, target: number | null) => boolean;
    onClear: () => void;
    panel: (table: Table) => ReactNode;
    found: Set<string> | null;
};

/** Jangkaan tetamu dan kerusi setiap meja, untuk mengira berapa meja diperlukan. */
export type Need = { guests: number | null; seats: number | null };

type EditorProps = { items: FloorItem[]; defaults: FloorDefaults; locked: boolean; error?: string; seating?: Seating; need: Need; onNeed: (need: Need) => void; aside?: ReactNode; onChange: (items: FloorItem[]) => void; children?: ReactNode };

export function FloorEditor({ items, defaults, locked, error, seating, need, onNeed, aside, onChange, children }: EditorProps) {
    const { t } = useText();
    const [chosen, setChosen] = useState<string | null>(null);
    const [past, setPast] = useState<FloorItem[][]>([]);
    const [shape, setShape] = useState<Shape>('round');
    const [count, setCount] = useState('1');
    const [full, setFull] = useState(false);
    const [zoom, setZoom] = useState<number | 'all' | null>(null);
    const [wide, setWide] = useState(false);
    const [room, setRoom] = useState<[number, number]>([1200, 700]);
    // Semasa menyeret, skala dibekukan supaya pelan yang membesar tidak lari dari jari.
    const [frozen, setFrozen] = useState<number | null>(null);
    const svg = useRef<SVGSVGElement>(null);
    const view = useRef<HTMLDivElement>(null);
    const held = useRef<{ id: string; dx: number; dy: number; before: FloorItem[]; moved: boolean } | null>(null);
    const pulled = useRef<{ table: Table; seat: number; x: number; y: number; moved: boolean } | null>(null);
    // Nama yang mengikut jari semasa seorang tetamu diseret ke kerusi lain.
    const [ghost, setGhost] = useState<{ name: string; x: number; y: number } | null>(null);
    const typing = useRef<string | null>(null);
    const selected = items.find((item) => item.id === chosen) ?? null;
    const tables = items.filter(isTable);
    const picking = Boolean(seating?.picked);
    const [width, height] = sizeOf(items);
    // Seluruh dewan jika masih jelas, jika tidak lebar penuh. Pada telefon pelan kekal boleh dibaca dan digerakkan dengan jari.
    const all = Math.min(1.6, room[0] / width, room[1] / height);
    const fit = all >= 0.75 ? all : Math.min(1.6, Math.max(room[0] < 600 ? 0.65 : 0.5, room[0] / width));
    const scale = frozen ?? (zoom === 'all' ? all : zoom ?? fit);
    const tones = useMemo(() => tonesOf(items), [items]);
    const clashing = useMemo(() => new Set(items.flatMap((a, i) => items.slice(i + 1).filter((b) => clash(a, b)).flatMap((b) => [a.id, b.id]))), [items]);
    const [seats, setSeats] = useState(String(need.seats ?? defaults.round_seats));
    const each = Math.min(30, Math.max(1, Number(seats) || 1));
    const sum = need.guests ? shortage(need.guests, each, items) : null;

    useLayoutEffect(() => {
        const box = view.current!;
        const measure = () => setRoom([box.clientWidth, box.clientHeight]);
        const watcher = new ResizeObserver(measure);
        measure();
        watcher.observe(box);

        return () => watcher.disconnect();
    }, []);

    useEffect(() => {
        if (!wide || picking) return;

        const leave = (event: globalThis.KeyboardEvent) => event.key === 'Escape' && setWide(false);
        document.body.style.overflow = 'hidden';
        window.addEventListener('keydown', leave);

        return () => {
            document.body.style.overflow = '';
            window.removeEventListener('keydown', leave);
        };
    }, [wide, picking]);

    const clear = useRef(() => {});
    clear.current = () => seating?.onClear();
    useEffect(() => {
        if (!picking) return;

        const leave = (event: globalThis.KeyboardEvent) => event.key === 'Escape' && clear.current();
        window.addEventListener('keydown', leave);

        return () => window.removeEventListener('keydown', leave);
    }, [picking]);

    const step = (way: 1 | -1) => setZoom((way > 0 ? ZOOMS.find((value) => value > scale + 0.01) : ZOOMS.findLast((value) => value < scale - 0.01)) ?? scale);

    const remember = (state: FloorItem[]) => setPast((list) => [...list.slice(-39), state]);

    // Menaip dalam medan yang sama ialah satu langkah untuk dibuat asal, bukan satu langkah setiap huruf.
    const change = (next: FloorItem[], field: string | null = null) => {
        if (!field || typing.current !== field) remember(items);
        typing.current = field;
        setFull(false);
        onChange(next);
    };

    const write = (id: string, field: 'label' | 'tag' | 'name', value: string) => change(items.map((item) => (item.id === id ? clamp({ ...item, [field]: value } as FloorItem) : item)), `${field}-${id}`);

    const patch = (changes: Partial<Table> & Partial<Marker>) => {
        if (selected) change(items.map((item) => (item.id === selected.id ? clamp({ ...item, ...changes } as FloorItem) : item)));
    };

    const add = (fresh: FloorItem[], prefix?: string) => {
        const space = MOST - items.length;
        const list = named(fresh.slice(0, space), items, prefix);

        if (list.length) {
            // Pelan yang masih kosong terus disusun kemas. Selepas itu, meja yang sudah diletakkan tidak disentuh.
            change(tables.length === 0 && list.some(isTable) ? arrange([...items, ...list]) : place(list, items));
            setChosen(list.filter(isTable).length < 2 ? list[list.length - 1].id : null);
        }

        setFull(fresh.length > space);
    };

    const marker = (what: string): Marker => ({ id: '', kind: 'marker', what, x: 0, y: 0, turn: 0 });

    const addTables = (total: number) => {
        const fresh: FloorItem[] = Array.from({ length: Math.min(MOST, Math.max(1, total || 1)) }, () => ({ id: '', kind: 'table', shape, label: '', seats: each, role: 'guest', x: 0, y: 0, turn: 0 }));

        add(items.length ? fresh : [...['pelamin', 'entrance'].filter((what) => defaults.markers.includes(what)).map(marker), ...fresh]);
    };

    const duplicate = () => {
        if (selected) add([{ ...selected }], isTable(selected) ? selected.label.replace(/\d+$/, '') || 'M' : undefined);
    };

    const remove = () => {
        if (!selected) return;

        change(items.filter((item) => item.id !== selected.id));
        setChosen(null);
    };

    const undo = () => {
        const last = past[past.length - 1];

        if (!last) return;

        setPast(past.slice(0, -1));
        typing.current = null;
        setFull(false);
        onChange(last);
    };

    const point = (event: PointerEvent) => new DOMPoint(event.clientX, event.clientY).matrixTransform(svg.current!.getScreenCTM()!.inverse());

    const free = (item: FloorItem) => Boolean(seating?.picked && item.kind === 'table' && !item.reserved && item.seats - (seating.taken[item.id] ?? 0) >= seating.picked.count);
    // Nombor kerusi ditunjukkan pada meja yang dipilih, dan pada semua meja semasa seorang tetamu dipindahkan.
    const numbered = (item: FloorItem) => Boolean(seating) && item.kind === 'table' && (item.id === chosen || (!item.reserved && Boolean(ghost || seating?.picked)));
    const seatUnder = (target: Element | null) => {
        const spot = target?.closest('[data-seat]')?.getAttribute('data-seat');

        return spot == null ? null : Number(spot);
    };

    // Apabila seseorang dipilih, ketikan pada meja mendudukkan mereka dan bukan menggerakkan meja.
    const seat = (item: FloorItem, spot: number | null = null) => {
        if (!seating?.picked || item.kind !== 'table') return false;

        setChosen(item.id);
        seating.onSeat(item, spot);

        return true;
    };

    const grab = (event: PointerEvent<SVGGElement>, item: FloorItem) => {
        const spot = seatUnder(event.target as Element);

        if (!locked && event.button === 0 && seating && item.kind === 'table' && spot !== null && seating.people[item.id]?.[spot]) {
            event.currentTarget.setPointerCapture(event.pointerId);
            setFrozen(scale);
            pulled.current = { table: item, seat: spot, x: event.clientX, y: event.clientY, moved: false };

            return;
        }

        if (!locked && seat(item, spot)) return;

        setChosen(item.id);
        if (locked || event.button !== 0) return;

        const at = point(event);
        event.currentTarget.setPointerCapture(event.pointerId);
        setFrozen(scale);
        held.current = { id: item.id, dx: at.x - item.x, dy: at.y - item.y, before: items, moved: false };
    };

    const drag = (event: PointerEvent) => {
        const pull = pulled.current;

        if (pull) {
            pull.moved ||= Math.hypot(event.clientX - pull.x, event.clientY - pull.y) > 6;
            if (pull.moved) setGhost({ name: seating!.people[pull.table.id]![pull.seat]!, ...(({ x, y }) => ({ x, y }))(point(event)) });

            return;
        }

        const grip = held.current;

        if (!grip) return;

        const at = point(event);
        const snap = (value: number) => Math.round(value / STEP) * STEP;
        const next = items.map((item) => (item.id === grip.id ? clamp({ ...item, x: snap(at.x - grip.dx), y: snap(at.y - grip.dy) }) : item));
        const [now, then] = [next, items].map((list) => list.find((item) => item.id === grip.id)!);

        if (now.x === then.x && now.y === then.y) return;

        grip.moved = true;
        onChange(next);
    };

    // Satu seretan ialah satu langkah untuk dibuat asal.
    const drop = (event: PointerEvent) => {
        const pull = pulled.current;

        if (pull) {
            pulled.current = null;
            setGhost(null);
            setFrozen(null);
            if (event.type === 'pointercancel') return;

            if (!pull.moved) {
                if (!seat(pull.table, pull.seat)) {
                    setChosen(pull.table.id);
                    seating!.onPick(pull.table, pull.seat);
                }

                return;
            }

            const under = document.elementFromPoint(event.clientX, event.clientY);
            const to = items.find((item) => item.id === under?.closest('[data-item]')?.getAttribute('data-item'));
            if (to?.kind === 'table' && seating!.onDrag(pull.table, pull.seat, to, seatUnder(under))) setChosen(to.id);

            return;
        }

        if (held.current?.moved) remember(held.current.before);
        held.current = null;
        typing.current = null;
        setFrozen(null);
    };

    const keys = (event: KeyboardEvent, item: FloorItem) => {
        const move = ({ ArrowLeft: [-STEP, 0], ArrowRight: [STEP, 0], ArrowUp: [0, -STEP], ArrowDown: [0, STEP] } as Record<string, [number, number]>)[event.key];

        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            if (locked || !seat(item)) setChosen(item.id);
        } else if (!locked && move) {
            event.preventDefault();
            setChosen(item.id);
            change(items.map((other) => (other.id === item.id ? clamp({ ...other, x: other.x + move[0], y: other.y + move[1] }) : other)));
        } else if (!locked && (event.key === 'Delete' || event.key === 'Backspace')) {
            event.preventDefault();
            change(items.filter((other) => other.id !== item.id));
            setChosen(null);
        }
    };

    return (
        <div className={wide ? 'seating wide' : 'seating'}>
            <div className="stack">
            <Card
                className="hall-plan"
                title={t('halls.plan')}
                icon="plan"
                aside={!locked && (
                    <span className="row">
                        {aside}
                        <button type="button" className="button" disabled={tables.length === 0} onClick={() => change(arrange(items))}>
                            <Icon name="grid" />
                            {t('halls.arrange')}
                        </button>
                        <button type="button" className="button" disabled={past.length === 0} onClick={undo}>
                            <Icon name="undo" />
                            {t('halls.undo')}
                        </button>
                    </span>
                )}
                footer={
                    <>
                        <span>
                            {t('halls.summary', { tables: tables.length, seats: tables.reduce((total, table) => total + table.seats, 0) })}
                            {seating && `, ${t('events.taken', { n: Object.values(seating.taken).reduce((total, taken) => total + taken, 0) })}`}
                            {locked && need.guests && `, ${t('halls.expected', { n: need.guests })}`}
                        </span>
                        {full ? <b className="error">{t('halls.full')}</b> : clashing.size > 0 && <b className="error">{t('halls.overlap')}</b>}
                        <span className="zoom">
                            <button type="button" className="icon-button" aria-label={t('halls.zoom_out')} title={t('halls.zoom_out')} disabled={scale <= ZOOMS[0]} onClick={() => step(-1)}><Icon name="minus" /></button>
                            <b>{Math.round(scale * 100)}%</b>
                            <button type="button" className="icon-button" aria-label={t('halls.zoom_in')} title={t('halls.zoom_in')} disabled={scale >= 2} onClick={() => step(1)}><Icon name="plus" /></button>
                            <button type="button" className="button" aria-pressed={zoom === 'all'} onClick={() => setZoom(zoom === 'all' ? null : 'all')}>{t('halls.zoom_all')}</button>
                            <button type="button" className="button" aria-pressed={wide} onClick={() => setWide(!wide)}><Icon name="wide" />{t(wide ? 'halls.shrink' : 'halls.enlarge')}</button>
                        </span>
                    </>
                }
            >
                {error && <p className="error" style={{ margin: 0, padding: '10px 16px' }}>{error}</p>}
                <div className="floor-scroll" ref={view}>
                    <svg ref={svg} className="floor" style={{ width: width * scale, height: height * scale }} viewBox={`0 0 ${width} ${height}`} role="group" aria-label={t('halls.plan')}>
                        <defs>
                            <pattern id="dots" width="20" height="20" patternUnits="userSpaceOnUse">
                                <circle cx="1" cy="1" r="1" fill="#dcdce0" />
                            </pattern>
                        </defs>
                        <rect width={width} height={height} fill="url(#dots)" onClick={() => {
                            setChosen(null);
                            seating?.onClear();
                        }} />
                        {items.map((item) => (
                            <g
                                key={item.id}
                                data-item={item.id}
                                className={`item ${item.id === chosen ? 'on' : ''} ${clashing.has(item.id) ? 'clash' : ''} ${free(item) ? 'free' : ''} ${seating?.found && !seating.found.has(item.id) ? 'dim' : ''}`}
                                transform={`translate(${item.x} ${item.y})`}
                                tabIndex={0}
                                role="button"
                                aria-pressed={item.id === chosen}
                                aria-label={item.kind === 'table' ? `${[tableName(item, t), item.tag].filter(Boolean).join(', ')}, ${seating ? `${seating.taken[item.id] ?? 0}/` : ''}${item.seats}` : markerName(item, t)}
                                onPointerDown={(event) => grab(event, item)}
                                onPointerMove={drag}
                                onPointerUp={drop}
                                onPointerCancel={drop}
                                onKeyDown={(event) => keys(event, item)}
                            >
                                <Drawing item={item} tones={tones} taken={seating && (seating.taken[item.id] ?? 0)} people={seating && (seating.people[item.id] ?? [])} numbered={numbered(item)} picked={seating?.picked?.seats[item.id]} />
                            </g>
                        ))}
                        {ghost && (
                            <g className="ghost" transform={`translate(${ghost.x} ${ghost.y - 26 / scale}) scale(${1 / scale})`}>
                                <rect x={-textWidth(ghost.name, 14) / 2 - 12} y="-15" width={textWidth(ghost.name, 14) + 24} height="30" rx="15" />
                                <text dy="5">{ghost.name}</text>
                            </g>
                        )}
                    </svg>
                </div>
            </Card>
            {tables.length > 0 && (
                <Card className="tags" title={t('halls.tags')} icon="tag" footer={<span>{t('halls.tags_about')}</span>}>
                    <div className="tag-list">
                        {tables.map((table) => (
                            <label key={table.id}>
                                <button type="button" className="link" onClick={() => setChosen(table.id)}>{table.label}</button>
                                <input className="text" maxLength={NAME} disabled={locked} aria-label={`${t('halls.tag')} ${table.label}`} placeholder={locked ? '' : t('halls.tag_example')} value={table.tag ?? ''} onChange={(event) => write(table.id, 'tag', event.target.value)} />
                                <small>{seating ? `${seating.taken[table.id] ?? 0}/` : ''}{table.seats}</small>
                            </label>
                        ))}
                    </div>
                </Card>
            )}
            </div>

            <div className={tables.length ? 'stack' : 'stack fresh'}>
                {children}
                {locked && seating && (
                    <Card className={selected ? 'chosen' : ''} title={selected ? (isTable(selected) ? tableName(selected, t) : markerName(selected, t)) : t('halls.selected')} icon="ring">
                        <div className="box">
                            {selected && isTable(selected) ? seating.panel(selected) : <p className="note" style={{ margin: 0 }}>{t('halls.look_hint')}</p>}
                        </div>
                    </Card>
                )}
                {!locked && (
                    <>
                        <Card className={selected ? 'chosen' : ''} title={selected?.kind === 'table' ? tableName(selected, t) : selected ? markerName(selected, t) : t('halls.selected')} icon="pen">
                            <div className="box">
                                {!selected && <p className="note" style={{ margin: 0 }}>{t('halls.select_hint')}</p>}
                                {selected && (
                                    <div className="fields">
                                        {selected.kind === 'table' && (
                                            <>
                                                {seating?.panel(selected)}
                                                <div className="even">
                                                    <Field label={t('halls.label')} maxLength={NAME} value={selected.label} onChange={(event) => write(selected.id, 'label', event.target.value)} />
                                                    <Field label={t('halls.tag')} maxLength={NAME} value={selected.tag ?? ''} onChange={(event) => write(selected.id, 'tag', event.target.value)} />
                                                </div>
                                                <div className="swatches" role="group" aria-label={t('halls.colour')}>
                                                    <span>{t('halls.colour')}</span>
                                                    <button type="button" className="none" aria-pressed={!selected.colour} aria-label={t('halls.no_colour')} title={t('halls.no_colour')} onClick={() => patch({ colour: null })} />
                                                    {COLOURS.map((key) => <button key={key} type="button" style={{ background: TONES[key] }} aria-pressed={selected.colour === key} aria-label={t(`halls.colours.${key}`)} title={t(`halls.colours.${key}`)} onClick={() => patch({ colour: key })} />)}
                                                </div>
                                                <div className="stepper">
                                                    <span>{t('halls.seats')}</span>
                                                    <button type="button" className="button" aria-label={t('halls.fewer')} disabled={selected.seats <= 1} onClick={() => patch({ seats: selected.seats - 1 })}><Icon name="minus" /></button>
                                                    <b aria-live="polite">{selected.seats}</b>
                                                    <button type="button" className="button" aria-label={t('halls.more')} disabled={selected.seats >= 30} onClick={() => patch({ seats: selected.seats + 1 })}><Icon name="plus" /></button>
                                                </div>
                                                <div className="even">
                                                    <Select label={t('halls.shape')} value={selected.shape} onChange={(value) => patch({ shape: value as Shape, turn: 0 })}>
                                                        {SHAPES.map((key) => <option key={key} value={key}>{t(`halls.shapes.${key}`)}</option>)}
                                                    </Select>
                                                    <Select label={t('halls.role')} value={selected.role} onChange={(value) => patch({ role: value as Table['role'] })}>
                                                        {ROLES.map((key) => <option key={key} value={key}>{t(`halls.roles.${key}`)}</option>)}
                                                    </Select>
                                                </div>
                                                {seating && (
                                                    <Switch label={t('events.reserve')} about={t('events.reserve_about')} checked={Boolean(selected.reserved)} onChange={(on) => patch({ reserved: on })} />
                                                )}
                                            </>
                                        )}
                                        {selected.kind === 'marker' && <Field label={t('halls.marker_name')} maxLength={NAME} placeholder={t(`halls.marker.${selected.what}`)} value={selected.name ?? ''} onChange={(event) => write(selected.id, 'name', event.target.value)} />}
                                        <div className="row">
                                            {(selected.kind === 'marker' || selected.shape === 'long' || selected.shape === 'half') && (
                                                <button type="button" className="button" onClick={() => patch({ turn: isTable(selected) && selected.shape === 'half' ? (selected.turn + 90) % 360 : selected.turn ? 0 : 90 })}>
                                                    <Icon name="turn" />
                                                    {t('halls.turn')}
                                                </button>
                                            )}
                                            <button type="button" className="button" onClick={duplicate}>
                                                <Icon name="copy" />
                                                {t('halls.duplicate')}
                                            </button>
                                            <button type="button" className="button danger" onClick={remove}>
                                                <Icon name="trash" />
                                                {t('halls.remove')}
                                            </button>
                                        </div>
                                    </div>
                                )}
                            </div>
                        </Card>

                        <Card className="add-tables" title={t('halls.add_tables')} icon="plus">
                            <div className="box fields">
                                <div className="even">
                                    <Select label={t('halls.shape')} value={shape} onChange={(value) => {
                                        setShape(value as Shape);
                                        setSeats(String(defaults[`${value as Shape}_seats`]));
                                        onNeed({ ...need, seats: null });
                                    }}>
                                        {SHAPES.map((key) => <option key={key} value={key}>{t(`halls.shapes.${key}`)}</option>)}
                                    </Select>
                                    <Field label={t('halls.seats_each')} type="number" min={1} max={30} value={seats} onChange={(event) => {
                                        setSeats(event.target.value);
                                        onNeed({ ...need, seats: Number(event.target.value) || null });
                                    }} />
                                </div>
                                <Field label={t('halls.guests')} type="number" min={1} max={20000} value={need.guests ?? ''} onChange={(event) => onNeed({ ...need, guests: Number(event.target.value) || null })} />
                                {sum && (
                                    <div className="need" role="status">
                                        <p>
                                            <b>{t('halls.need', { guests: need.guests!, n: sum.need })}</b>
                                            {sum.have > 0 && ` ${t('halls.need_have', { n: sum.have })}`}
                                            {sum.add === 0 && ` ${t('halls.need_done')}`}
                                        </p>
                                        {sum.add > 0 && (
                                            <button type="button" className="button primary" onClick={() => addTables(sum.add)}>
                                                <Icon name="plus" />
                                                {t('halls.need_add', { n: sum.add })}
                                            </button>
                                        )}
                                    </div>
                                )}
                                <div className="count">
                                    <Field label={t('halls.or_count')} type="number" min={1} max={MOST} value={count} onChange={(event) => setCount(event.target.value)} />
                                    <button type="button" className="button" onClick={() => addTables(Number(count))}>
                                        <Icon name="plus" />
                                        {t('halls.add_tables')}
                                    </button>
                                </div>
                                <div className="bundle" role="group" aria-label={t('halls.add_marker')}>
                                    {t('halls.add_marker')}
                                    <div className="row" style={{ marginTop: 8 }}>
                                        {[...defaults.markers, 'other'].map((what) => (
                                            <button key={what} type="button" className="button" onClick={() => add([marker(what)])}>
                                                {t(`halls.marker.${what}`)}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            </div>
                        </Card>
                    </>
                )}
            </div>
        </div>
    );
}
