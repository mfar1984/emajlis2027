/** Papan kawalan skrin dewan. Ia bertanya sendiri supaya gambar baharu muncul pada telefon tuan rumah. */
export default (board, { url, token }) => ({
    ...board, tab: board.counts.waiting ? 'waiting' : 'showing', busy: null, failed: false, sure: null, armed: 0, asked: 0, rows: 60,
    init() {
        const ask = async () => {
            if (! document.hidden && ! this.busy) await this.load();
            setTimeout(ask, 8000);
        };
        setTimeout(ask, 8000);
        document.addEventListener('visibilitychange', () => document.hidden || this.load());
    },
    async load(body) {
        const turn = ++this.asked;
        try {
            const reply = await fetch(body ? url : `${url}?rows=${this.rows}`, {
                signal: AbortSignal.timeout(15000),
                method: body ? 'POST' : 'GET', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token }, body: body && JSON.stringify({ ...body, rows: this.rows }),
            });
            if (! reply.ok) throw new Error(reply.status);
            const board = await reply.json();
            // Jawapan lama yang tiba lewat tidak boleh mengembalikan senarai lama.
            if (turn === this.asked) Object.assign(this, board, { failed: false });
        } catch {
            if (turn === this.asked) this.failed = true;
        }
    },
    more() {
        this.rows += 60;
        return this.load();
    },
    async mark(item, show) {
        if (this.busy) return;
        this.busy = item.key;
        await this.load({ kind: item.kind, id: item.id, show, stamp: item.stamp });
        this.busy = null;
    },
    /** Tekan sekali untuk bertanya, sekali lagi untuk memadam gambar dari skrin dan album. */
    async remove(item) {
        if (this.busy) return;
        if (this.sure !== item.key) return void Object.assign(this, { sure: item.key, armed: Date.now() });
        // Ketikan berganda yang tidak disengajakan bukan pengesahan.
        if (Date.now() - this.armed < 500) return;
        this.busy = item.key;
        this.sure = null;
        try {
            const reply = await fetch(item.src, { signal: AbortSignal.timeout(15000), method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token } });
            // 404: sudah dipadam dari telefon lain.
            if (! reply.ok && reply.status !== 404) throw new Error(reply.status);
            await this.load();
        } catch {
            this.failed = true;
        }
        this.busy = null;
    },
});
