/** Video ringkasan majlis. Lukisan, pilihan gambar dan pembinaan fail berada dalam resources/js/video/. */
import { fonts, painter, plan, SIZES } from './video/lukis';
import { choose, judge } from './video/pilih';

const LEAST = 3;
const AHEAD = 5; // Saat gambar penuh dimuat lebih awal semasa membina
const ROWS = 90;

export default (data) => {
    // Gambar dan lagu berada di luar keadaan Alpine, kerana proksinya memperlahankan kanvas.
    const thumbs = new Map(), judged = new Map(), full = new Map();
    const star = Object.fromEntries(data.choices.map((photo) => [photo.id, photo.star]));
    let film, paint, tune = null, tuneId = null, sound = null, player = null, room = null, begun = 0, wait = null, frame = 0, stop = false, file = null, saving = Promise.resolve();

    const url = (id, small) => (typeof id === 'string' ? id : data.urls.photo.replace(/0$/, id) + (small ? '?small=1' : ''));
    const load = async (id) => {
        if (thumbs.has(id)) return;
        const image = new Image();
        image.src = url(id, true);
        try {
            await image.decode();
            thumbs.set(id, image);
        } catch { /* Gambar yang gagal dibuka tidak dimasukkan */ }
    };
    /** Empat serentak sahaja, kerana setiap gambar memakai satu proses pada pelayan kongsi. */
    const loadAll = async (ids) => {
        const queue = [...ids];
        await Promise.all(Array.from({ length: 4 }, async () => { while (queue.length) await load(queue.shift()); }));
    };

    return {
        ready: false, busy: false, playing: false, time: 0, length: 0, part: 0, link: null, shares: false, error: null, unsaved: false,
        photos: [], song: data.saved.song ?? '', shape: data.saved.shape, title: data.saved.title, ending: data.saved.ending, size: 'medium', rows: ROWS,
        demo: ! data.choices.length, choices: data.choices.map((photo) => photo.id),

        async init() {
            this.demo ||= data.choices.length < LEAST;
            if (this.demo) this.photos = data.samples;
            else if (data.saved.photos?.length >= LEAST) this.photos = data.saved.photos;
            await fonts(data.look, this.title + this.ending + data.kicker);
            if (this.photos.length) await loadAll(this.photos);
            else await this.auto(this.size, false);
            this.build();
            this.ready = true;
            ['title', 'ending', 'shape'].forEach((field) => this.$watch(field, () => this.changed()));
            this.$watch('song', () => { this.pause(); this.changed(); });
            this.$nextTick(() => this.seek(2.6));
        },
        destroy() { this.pause(); },

        thumb: (id) => url(id, true),
        has(id) { return this.photos.includes(id); },

        /** Pilihan automatik daripada calon yang dihantar oleh pelayan. */
        async auto(size, keep = true) {
            this.size = size;
            if (this.demo) return;
            this.busy = true;
            const pool = data.choices.filter((photo) => photo.pool);
            await loadAll(pool.map((photo) => photo.id));
            pool.forEach(({ id }) => { if (thumbs.has(id) && ! judged.has(id)) judged.set(id, judge(thumbs.get(id))); });
            this.photos = choose(pool.filter(({ id }) => judged.has(id)).map((photo) => ({ ...photo, ...judged.get(photo.id) })), data.sizes[size]);
            this.busy = false;
            if (keep) this.changed();
        },
        async toggle(id) {
            if (this.has(id)) this.photos = this.photos.filter((each) => each !== id);
            else if (this.photos.length < data.most) {
                await load(id);
                if (thumbs.has(id) && ! this.has(id)) this.photos = [...this.photos, id].sort((a, b) => a - b);
            }
            this.changed();
        },

        /** Susun semula filem, lukis semula, dan simpan pilihan sebentar lagi. */
        changed() {
            this.forget();
            this.build();
            clearTimeout(wait);
            if (! this.demo && data.edit) wait = setTimeout(() => this.save().catch(() => {}), 900);
        },
        build() {
            const photos = this.photos.filter((id) => thumbs.has(id)).map((id) => ({ id, star: star[id] ?? false, r: thumbs.get(id).naturalWidth / thumbs.get(id).naturalHeight }));
            const rhythm = tune && tuneId === this.song ? tune.beat : null;
            if (! photos.length) return void (film = null);
            film = plan(photos, this.shape, rhythm);
            const view = { look: data.look, text: { ...data.text, kicker: data.kicker, date: data.date, venue: data.venue, brand: data.brand, title: this.title.trim(), ending: this.ending.trim() } };
            const [w, h] = SIZES[this.shape], canvas = this.$refs.canvas;
            Object.assign(canvas, { width: w / 1.5, height: h / 1.5 });
            canvas.getContext('2d').scale(1 / 1.5, 1 / 1.5);
            paint = { view, see: painter(film, { ...view, image: (id) => thumbs.get(id), sample: ! data.paid || this.demo }) };
            this.length = film.length;
            sound = null;
            fonts(data.look, this.title + this.ending).then(() => this.draw());
            this.draw();
        },
        draw() { if (film) paint.see.draw(this.$refs.canvas.getContext('2d'), Math.min(this.time, film.length - .01)); },
        seek(time) {
            const on = this.playing;
            this.pause();
            this.time = Math.max(0, Math.min(Number(time), this.length));
            this.draw();
            if (on) this.play();
        },

        /** Buka lagu yang dipilih dan padankan pertukaran gambar dengan rentaknya. */
        async listen() {
            if (! this.song) { tune = tuneId = null; return null; }
            if (tuneId !== this.song) {
                const wanted = this.song, { open, beat } = await import('./video/lagu');
                const opened = await open(data.songs[wanted]);
                opened.beat = beat(opened);
                [tune, tuneId] = [opened, wanted];
                const at = this.time;
                this.build();
                this.time = Math.min(at, this.length);
            }
            if (! sound) sound = await (await import('./video/lagu')).mix(tune, film.length);
            return sound;
        },
        async play() {
            if (! film || this.busy) return;
            if (this.playing) return this.pause();
            this.error = null;
            // Dibuka dalam sentuhan ini juga, kerana iPhone menolak bunyi yang bermula kemudian.
            room ??= new AudioContext();
            room.resume();
            this.busy = true;
            const heard = await this.listen().catch(() => { this.error = 'song'; return null; });
            this.busy = false;
            if (this.time >= this.length - .1 || this.time === 2.6) this.time = 0;
            this.playing = true;
            begun = room.currentTime + .05 - this.time;
            if (heard) {
                player = room.createBufferSource();
                player.buffer = heard;
                player.connect(room.destination);
                player.start(room.currentTime + .05, this.time);
            }
            const step = () => {
                this.time = Math.max(0, room.currentTime - begun);
                if (this.time >= this.length) { this.time = this.length; this.pause(); }
                this.draw();
                if (this.playing) frame = requestAnimationFrame(step);
            };
            frame = requestAnimationFrame(step);
        },
        pause() {
            this.playing = false;
            cancelAnimationFrame(frame);
            try { player?.stop(); } catch { /* sudah berhenti */ }
            player = null;
        },

        /** Satu penyimpanan pada satu masa, supaya pilihan lama tidak menulis ganti yang baharu. */
        save() {
            clearTimeout(wait);
            const run = async () => {
                const reply = await fetch(data.urls.save, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': data.token }, body: JSON.stringify({ photos: this.photos, song: this.song || null, shape: this.shape, title: this.title.trim().slice(0, 60), ending: this.ending.trim().slice(0, 80) }) });
                this.unsaved = ! reply.ok;
                if (! reply.ok) throw new Error(reply.status);
                return (await reply.json()).photos;
            };
            const now = saving.catch(() => {}).then(run);
            saving = now;
            now.catch(() => { this.unsaved = true; });
            return now;
        },

        /** Gambar penuh untuk beberapa saat ke hadapan. Yang sudah lepas dibuang, supaya telefon tidak kehabisan memori. */
        async fetchFull(maker, time) {
            const need = maker.needs(time, AHEAD), now = maker.needs(time, .3);
            for (const [id, held] of full) {
                if (need.has(id)) continue;
                full.delete(id);
                maker.forget(id);
                held.then((image) => image.close?.(), () => {});
            }
            for (const id of need) {
                if (! full.has(id)) {
                    const job = this.open(id);
                    job.catch(() => {});
                    full.set(id, job);
                }
            }
            for (const id of now) maker.held.set(id, await full.get(id));
            for (const id of maker.held.keys()) if (! need.has(id)) maker.held.delete(id);
        },
        async open(id, tries = 3) {
            try {
                const reply = await fetch(url(id, false));
                if (! reply.ok) throw new Error(reply.status);
                const image = await createImageBitmap(await reply.blob()), k = 2200 / Math.max(image.width, image.height);
                if (k >= 1) return image;
                const less = await createImageBitmap(image, { resizeWidth: Math.round(image.width * k), resizeHeight: Math.round(image.height * k), resizeQuality: 'high' });
                image.close();
                return less;
            } catch (error) {
                if (tries < 2) throw error;
                await new Promise((go) => setTimeout(go, 1200));
                return this.open(id, tries - 1);
            }
        },

        async make() {
            if (this.busy || this.demo || ! data.paid) return;
            this.pause();
            this.forget();
            this.error = null;
            if (this.photos.length < LEAST) return void (this.error = 'few');
            [this.busy, this.part, stop] = [true, .001, false];
            const guard = (event) => event.preventDefault();
            let lock = null;
            addEventListener('beforeunload', guard);
            try {
                const { able, record } = await import('./video/rakam');
                if (! await able(this.shape)) return void (this.error = 'unsupported');
                lock = await navigator.wakeLock?.request('screen').catch(() => null);
                // Pelayan memulangkan gambar yang masih ada. Yang disorok atau dipadam sebentar tadi tidak masuk.
                if (data.edit) this.photos = await this.save();
                if (this.photos.length < LEAST) return void (this.error = 'few');
                this.build();
                const heard = await this.listen().catch(() => { this.error = 'song'; });
                if (this.error) return;
                const held = new Map(), maker = Object.assign(painter(film, { ...paint.view, image: (id) => held.get(id), sample: false }), { held });
                const blob = await record({ film, painter: maker, sound: heard, ready: (time) => this.fetchFull(maker, time), progress: (part) => { this.part = Math.max(.001, part); }, stopped: () => stop });
                if (! blob) return;
                file = new File([blob], `${data.file}.mp4`, { type: 'video/mp4' });
                this.link = URL.createObjectURL(file);
                this.shares = navigator.canShare?.({ files: [file] }) ?? false;
            } catch (error) {
                console.error(error);
                this.error = 'failed';
            } finally {
                removeEventListener('beforeunload', guard);
                lock?.release().catch(() => {});
                full.forEach((image) => image.then((each) => each.close?.(), () => {}));
                full.clear();
                [this.busy, this.part] = [false, 0];
                this.draw();
            }
        },
        halt() { stop = true; },
        share() { navigator.share({ files: [file] }).catch(() => {}); },
        /** Fail yang siap tidak lagi sama dengan pilihan yang baru diubah. */
        forget() {
            if (this.link) URL.revokeObjectURL(this.link);
            [this.link, file] = [null, null];
        },
        clock: (time) => `${Math.floor(time / 60)}:${String(Math.floor(time % 60)).padStart(2, '0')}`,
    };
};
