/** Cabutan bertuah pada telefon tuan rumah. Pemenang hanya ditunjukkan di sini selepas skrin dewan mendedahkannya. */
export default (board, { url, token }) => ({
    ...board, prize: '', busy: false, failed: false, sure: false, asked: 0,
    init() {
        const ask = async () => {
            if (! document.hidden && ! this.busy) await this.load();
            setTimeout(ask, 8000);
        };
        setTimeout(ask, 8000);
        document.addEventListener('visibilitychange', () => document.hidden || this.load());
        // Kiraan berjalan di sini, kemudian pemenang diambil sebaik ia didedahkan.
        setInterval(() => {
            if (this.wait > 0 && --this.wait === 0) this.load();
        }, 1000);
    },
    get live() { return this.wait ? null : this.winners.find((each) => each.shown); },
    async load(body) {
        const turn = ++this.asked;
        this.busy ||= !! body;
        try {
            const reply = await fetch(url, {
                signal: AbortSignal.timeout(20000),
                method: body ? 'POST' : 'GET', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token }, body: body && JSON.stringify(body),
            });
            if (! reply.ok) throw new Error(reply.status);
            const board = await reply.json();
            if (turn === this.asked) Object.assign(this, board, { failed: false });
        } catch {
            if (turn === this.asked) this.failed = true;
        } finally {
            if (body) this.busy = false;
        }
    },
    pick() {
        this.sure = false;
        return this.load({ do: 'pick', prize: this.prize });
    },
    reset() {
        if (! this.sure) return void (this.sure = true);
        this.sure = false;
        return this.load({ do: 'reset' });
    },
});
