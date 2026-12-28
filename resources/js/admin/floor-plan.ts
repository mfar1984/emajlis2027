/* Ukuran dan susunan pelan dewan, tanpa paparan. MOST dan EDGE mesti sama dengan App\Support\FloorItems. */
export const MOST = 2000;
const EDGE = 20000;
export const STEP = 10;

/** Ruang di bawah meja untuk tagnya, dan di antara dua meja. */
const TAG_ROOM = 44;
const GAP = 26;
const AISLE = 90;

/** Warna meja. Kuncinya mesti sama dengan App\Support\FloorItems::COLOURS. */
export const TONES = { rust: '#a8482a', teal: '#1f7a8c', purple: '#7b3f98', green: '#2f7d4f', gold: '#a06a00', pink: '#b3315f', blue: '#3b5bb5', olive: '#5d6b1f' } as const;
export type Colour = keyof typeof TONES;

/** Huruf paling banyak dalam nama meja, tag atau penanda. */
export const NAME = 40;

export type Shape = 'round' | 'half' | 'square' | 'long';
export type Table = { id: string; kind: 'table'; shape: Shape; label: string; tag?: string; seats: number; role: 'guest' | 'vip' | 'main'; x: number; y: number; turn: number; colour?: Colour | null; reserved?: boolean };
export type Marker = { id: string; kind: 'marker'; what: string; name?: string; x: number; y: number; turn: number };
export type FloorItem = Table | Marker;

export const SHAPES: Shape[] = ['round', 'half', 'square', 'long'];
const MARKER_SIZE: Record<string, [number, number]> = { pelamin: [220, 52], stage: [200, 60], buffet: [180, 36], entrance: [110, 32] };
const FRONT = ['pelamin', 'stage', 'dj'];

export const isTable = (item: FloorItem): item is Table => item.kind === 'table';

/** Anggaran lebar teks pada pelan. Huruf Cina selebar saiznya. */
export const textWidth = (text: string, size: number) => [...text].reduce((sum, letter) => sum + (letter > '\u2e80' ? size : size * 0.6), 0);

/** Badan meja tanpa kerusinya, sebelum diputar. */
export function bodyOf(item: FloorItem): [number, number] {
    if (!isTable(item)) {
        const [width, height] = MARKER_SIZE[item.what] ?? [80, 36];

        return [Math.max(width, Math.ceil(textWidth(item.name ?? '', 17)) + 28), height];
    }

    if (item.shape === 'round') return [Math.max(56, item.seats * 6), Math.max(56, item.seats * 6)];
    if (item.shape === 'square') return [Math.max(56, Math.ceil(item.seats / 4) * 24), Math.max(56, Math.ceil(item.seats / 4) * 24)];
    // Separuh bulatan: sisi rata di atas menghadap pelamin, kerusi pada lengkungnya sahaja.
    if (item.shape === 'half') return [Math.max(100, item.seats * 13), Math.max(50, item.seats * 6.5)];

    return [Math.max(70, Math.ceil(item.seats / 2) * 21), 42];
}

/** Ruang yang diambil pada pelan, termasuk kerusi dan putaran. */
export function spaceOf(item: FloorItem): [number, number] {
    const [width, height] = bodyOf(item).map((size) => size + (isTable(item) ? 30 : 0));

    return item.turn % 180 ? [height, width] : [width, height];
}

export const clash = (a: FloorItem, b: FloorItem, gap = 0) => {
    const [aw, ah] = spaceOf(a);
    const [bw, bh] = spaceOf(b);

    if (isTable(a) && isTable(b) && a.shape === 'round' && b.shape === 'round') return Math.hypot(a.x - b.x, a.y - b.y) < (aw + bw) / 2 + gap;

    return Math.abs(a.x - b.x) < (aw + bw) / 2 + gap && Math.abs(a.y - b.y) < (ah + bh) / 2 + gap;
};

export const clamp = <Item extends FloorItem>(item: Item): Item => {
    const [width, height] = spaceOf(item);
    const fit = (value: number, size: number) => Math.round(Math.min(Math.max(value, size / 2), EDGE - size / 2));

    return { ...item, x: fit(item.x, width), y: fit(item.y, height) };
};

/** Pelan membesar mengikut isinya, dengan ruang di tepi untuk meja seterusnya. */
export function sizeOf(items: FloorItem[]): [number, number] {
    let [right, bottom] = [0, 0];

    for (const item of items) {
        const [width, height] = spaceOf(item);
        right = Math.max(right, item.x + width / 2);
        bottom = Math.max(bottom, item.y + height / 2);
    }

    return [Math.max(1200, Math.ceil((right + 60) / 50) * 50), Math.max(700, Math.ceil((bottom + 60) / 50) * 50)];
}

const newId = (used: Set<string>, letter: string, from: number) => {
    for (let n = from; ; n++) if (!used.has(letter + n)) return letter + n;
};

/** Nombor pertama yang belum dipakai: M1, M2, M3. */
const newLabel = (used: Set<string>, prefix: string) => {
    for (let n = 1; ; n++) if (!used.has(`${prefix}${n}`.toLowerCase())) return `${prefix}${n}`;
};

/** Beri id dan nombor meja kepada item baharu. */
export function named(fresh: FloorItem[], others: FloorItem[], prefix = 'M'): FloorItem[] {
    const ids = new Set(others.map((item) => item.id));
    const labels = new Set(others.filter(isTable).map((table) => table.label.toLowerCase()));

    return fresh.map((item) => {
        const id = newId(ids, isTable(item) ? 'm' : 'k', 1);
        ids.add(id);

        if (!isTable(item)) return { ...item, id };

        const label = newLabel(labels, prefix);
        labels.add(label.toLowerCase());

        return { ...item, id, label };
    });
}

/** Letak item baharu di ruang kosong pertama, sebaris demi sebaris dari atas. Pelan memanjang apabila sudah penuh. */
export function place(fresh: FloorItem[], others: FloorItem[]): FloorItem[] {
    const placed = [...others];
    const spread = Math.sqrt([...others, ...fresh].reduce((sum, item) => sum + (spaceOf(item)[0] + GAP) * (spaceOf(item)[1] + TAG_ROOM), 0) * 1.6);
    const room = Math.max(sizeOf(others)[0], spread);
    let start = 0;
    let last = '';

    for (const item of fresh) {
        const [width, height] = spaceOf(item);
        const [stepX, stepY] = [Math.ceil((width + GAP) / STEP) * STEP, Math.ceil((height + TAG_ROOM) / STEP) * STEP];
        const columns = Math.max(0, Math.floor((room - width - 2 * STEP) / stepX));
        const left = Math.round((room - columns * stepX) / 2);
        const like = `${width}x${height}`;

        // Meja yang sama saiz menyambung dari baris terakhir, jadi ratusan meja masih pantas diletakkan.
        if (like !== last) start = height / 2 + 2 * STEP;
        last = like;

        for (let y = start; ; y += stepY) {
            const spot = Array.from({ length: columns + 1 }, (_, column) => ({ ...item, x: left + column * stepX, y: Math.round(y) })).find((at) => !placed.some((other) => clash(at, other, 8)));

            if (spot) {
                placed.push(spot);
                start = y;
                break;
            }
        }
    }

    return placed;
}

/** Susun semula semuanya: pelamin di hadapan, meja utama, barisan tetamu dengan laluan tengah, dan pintu di belakang. */
export function arrange(items: FloorItem[]): FloorItem[] {
    const markers = items.filter((item) => !isTable(item)) as Marker[];
    const tables = items.filter(isTable);
    const rank = { main: 0, vip: 1, guest: 2 };
    const main = tables.filter((table) => table.role === 'main');
    const rest = tables.filter((table) => table.role !== 'main').sort((a, b) => rank[a.role] - rank[b.role]);
    const cellWidth = Math.max(0, ...rest.map((table) => spaceOf(table)[0])) + GAP;
    const cellHeight = Math.max(0, ...rest.map((table) => spaceOf(table)[1])) + TAG_ROOM;
    const ideal = Math.max(1, Math.round(Math.sqrt((rest.length * 1.7 * cellHeight) / cellWidth)));
    const columns = rest.length > 3 ? Math.max(4, Math.ceil(ideal / 2) * 2) : Math.max(1, rest.length);
    const aisle = columns > 3 ? AISLE : 0;
    const widthOf = (row: FloorItem[]) => row.reduce((sum, item) => sum + spaceOf(item)[0] + GAP, -GAP);
    const front = markers.filter((marker) => FRONT.includes(marker.what)).map((marker) => ({ ...marker, turn: 0 }));
    const back = markers.filter((marker) => !FRONT.includes(marker.what)).map((marker) => ({ ...marker, turn: 0 }));
    const width = Math.max(1200, columns * cellWidth + aisle + 120, widthOf(front) + 120, widthOf(back) + 120);
    const placed: FloorItem[] = [];
    let y = 40;

    // Meja utama yang ramai dipecahkan kepada beberapa baris.
    const centred = (list: FloorItem[], room: number) => {
        for (let rest = list; rest.length;) {
            let count = 1;
            while (count < rest.length && widthOf(rest.slice(0, count + 1)) <= width - 120) count++;

            const row = rest.slice(0, count);
            const tall = Math.max(...row.map((item) => spaceOf(item)[1]));
            let x = (width - widthOf(row)) / 2;

            for (const item of row) {
                const [wide] = spaceOf(item);
                placed.push({ ...item, x: Math.round(x + wide / 2), y: Math.round(y + tall / 2) });
                x += wide + GAP;
            }

            y += tall + room;
            rest = rest.slice(count);
        }
    };

    centred(front, 46);
    centred(main, TAG_ROOM + 10);

    const left = (width - columns * cellWidth - aisle) / 2;

    rest.forEach((table, i) => {
        const column = i % columns;
        placed.push({ ...table, x: Math.round(left + (column + 0.5) * cellWidth + (column >= columns / 2 ? aisle : 0)), y: Math.round(y + (Math.floor(i / columns) + 0.5) * cellHeight - TAG_ROOM / 2) });
    });

    y += Math.ceil(rest.length / columns) * cellHeight + 10;
    centred(back, 20);

    return items.map((item) => placed.find((other) => other.id === item.id)!);
}

/** Meja yang masih perlu ditambah supaya setiap tetamu ada kerusi. Meja yang disimpan tidak dikira. */
export function shortage(guests: number, seats: number, items: FloorItem[]) {
    const open = items.filter(isTable).filter((table) => !table.reserved);
    const missing = Math.max(0, guests - open.reduce((sum, table) => sum + table.seats, 0));

    return { need: Math.ceil(guests / seats), have: open.length, add: Math.ceil(missing / seats) };
}
