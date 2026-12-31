/** Pemapar album. Dashboard boleh menanda, menyorok dan memadam; tetamu hanya melihat. */
export default (shots, text = {}) => ({
    shots, at: null, failed: false, sure: false, turning: false,
    get now() { return this.at === null ? null : this.shots[this.at]; },
    open(id) {
        const at = this.shots.findIndex((shot) => shot.id === id);
        if (at < 0) return;
        this.go(at);
        this.$refs.papar.showModal();
    },
    go(at) {
        this.at = (at + this.shots.length) % this.shots.length;
        this.failed = this.sure = false;
    },
    key(event) {
        const step = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
        if (step) this.go(this.at + step);
    },
    of(id) { return this.shots.find((shot) => shot.id === id); },
    async ask(shot, method, body, more = '') {
        this.failed = false;
        try {
            const reply = await fetch(shot.url + more, { method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': text.token }, body: body && JSON.stringify(body) });
            if (! reply.ok) throw new Error(reply.status);
            return await reply.json();
        } catch {
            this.failed = true;
            return null;
        }
    },
    async mark(field, shot = this.now) {
        const answer = await this.ask(shot, 'POST', { [field]: ! shot[field] });
        if (answer) Object.assign(shot, answer);
    },
    /** Alamat gambar berubah selepas ia dipusing, supaya pelayar tidak memaparkan yang lama. */
    picture: (shot, small = false) => (shot ? `${shot.url}?${small ? 'small=1&' : ''}v=${shot.v ?? ''}` : ''),
    async rotate(shot = this.now) {
        if (this.turning) return;
        this.turning = true;
        const answer = await this.ask(shot, 'POST', undefined, '/turn');
        if (answer) shot.v = answer.v;
        this.turning = false;
    },
    /** Tekan sekali untuk bertanya, sekali lagi untuk memadam. */
    async remove(shot = this.now) {
        if (this.sure !== shot.id) return void (this.sure = shot.id);
        if (! await this.ask(shot, 'DELETE')) return;
        this.shots = this.shots.filter((each) => each.id !== shot.id);
        if (! this.shots.length || this.at === null) {
            this.$refs.papar?.close();
            this.at = null;
            return;
        }
        this.go(Math.min(this.at, this.shots.length - 1));
    },
});
