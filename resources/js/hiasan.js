/** Skrin 16:9 yang dikecilkan. Lebarnya 100 unit, sama seperti --sk-u pada skrin sebenar. */
const WIDTH = 1600;
const SNAP = 1.2; // Peratus dari tengah sebelum logo melekat pada garis tengah

/** Gambar dikecilkan sebelum dihantar. Logo kekal lutsinar, jadi ia tidak menjadi JPEG. */
const shrink = async (file, edge, type) => {
    const image = await createImageBitmap(file);
    const scale = Math.min(1, edge / Math.max(image.width, image.height));
    const canvas = Object.assign(document.createElement('canvas'), { width: Math.max(1, Math.round(image.width * scale)), height: Math.max(1, Math.round(image.height * scale)) });
    canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
    // Safari tidak menulis WebP dan memberi PNG, yang juga lutsinar.
    const blob = await new Promise((done) => canvas.toBlob(done, type, .88));
    return new File([blob], `gambar.${blob.type.split('/')[1]}`, { type: blob.type });
};
const clamp = (value, least = 0, most = 100) => Math.min(most, Math.max(least, value));

/**
 * Latar dan logo skrin dewan. Pratonton ialah skrin sebenar dengan gambar contoh, dan pemegang lutsinar di atasnya boleh diseret.
 */
export default ({ decor, urls, token, most, sizes, textSizes, text }) => {
    let line = Promise.resolve();
    let waiting = 0;
    let holding = false;

    return {
        decor, chosen: '', asked: null, state: '', note: '', sending: '', wrong: {}, guide: { x: false, y: false }, spot: { left: 0, top: 0, width: 0, height: 0 },

        init() {
            new ResizeObserver(([{ contentRect: box }]) => {
                const width = Math.min(box.width, box.height * 16 / 9);
                this.$refs.stage.style.setProperty('--lebar', `${width}px`);
                this.$refs.stage.style.setProperty('--skala', width / WIDTH);
            }).observe(this.$refs.stage);
            // Hanya skrin sebenar tahu di mana gaya itu meletakkan tulisan acara, dan berapa besar ia.
            addEventListener('message', ({ origin, source, data }) => { if (origin === location.origin && source === this.$refs.frame.contentWindow && data?.nama) this.spot = data.nama; });
            addEventListener('beforeunload', (event) => { if (waiting || this.state === 'salah') event.preventDefault(); });
        },
        address: (id) => urls.file.replace(':id', id),
        name: (i) => text.logo.replace(':n', i + 1),
        /** Pratonton melukis latar dan logo, jadi apa yang menutupi logo di sini juga menutupinya di dewan. */
        show() {
            this.$refs.frame.contentWindow?.postMessage({ hiasan: JSON.parse(JSON.stringify(this.decor)) }, location.origin);
        },

        // Latar

        pick(back) {
            this.wrong = {};
            // Gambar belum ada, jadi latar semasa kekal sehingga satu dimuat naik.
            this.asked = back === 'photo' && ! this.decor.file ? 'photo' : null;
            if (this.asked) return;
            this.decor.back = back;
            this.save({ back });
        },
        paint(colour) {
            Object.assign(this.decor, { back: 'colour', colour });
            this.save({ back: 'colour', colour });
        },

        // Tulisan acara: diseret dan diubah saiz seperti logo, tetapi saiznya peratus saiz asal

        /** Sebelum dialihkan ia tiada kedudukan sendiri, jadi ia bermula di tempat gaya itu meletakkannya. */
        settle() {
            const { left, top, width, height } = this.spot;
            const at = (from, size) => (size < .999 ? Math.round(clamp(from / (1 - size) * 100) * 100) / 100 : 50);
            if (this.decor.text.x === null) Object.assign(this.decor.text, { x: at(left, width), y: at(top, height) });
        },
        write(change) {
            Object.assign(this.decor.text, change);
            this.save({ text: this.decor.text });
        },
        reach(item) { return item === this.decor.text ? textSizes : sizes; },
        keep(item) { this.save(item === this.decor.text ? { text: item } : { logos: [item] }); },

        // Logo

        /** Letak logo dengan sudut kiri atas pada titik ini. Yang disimpan ialah peratus ruang yang tinggal. */
        put(logo, left, top, width, height, snap = false) {
            const { offsetWidth, offsetHeight } = this.$refs.field;
            let [x, y] = [[left, offsetWidth - width], [top, offsetHeight - height]].map(([at, room]) => (room > 1 ? clamp(at / room * 100) : 50));
            this.guide = { x: snap && Math.abs(x - 50) < SNAP, y: snap && Math.abs(y - 50) < SNAP };
            if (this.guide.x) x = 50;
            if (this.guide.y) y = 50;
            Object.assign(logo, { x: Math.round(x * 100) / 100, y: Math.round(y * 100) / 100 });
            this.show();
        },
        box(logo) {
            const el = this.$refs.field.querySelector(`[data-logo="${logo.id ?? 'teks'}"]`);
            const field = this.$refs.field.getBoundingClientRect();
            const { left, top, width, height } = el.getBoundingClientRect();
            return { el, left: left - field.left, top: top - field.top, width, height };
        },
        drag(event, logo, resize = false) {
            if (event.button) return;
            event.preventDefault();
            const { el, left, top, width, height } = this.box(logo);
            const [startX, startY, before, first] = [event.clientX, event.clientY, JSON.stringify(logo), logo.size];
            el.focus({ preventScroll: true });
            this.chosen = logo.id ?? 'teks';
            holding = true;
            el.setPointerCapture(event.pointerId);
            const move = (now) => {
                const [dx, dy] = [now.clientX - startX, now.clientY - startY];
                if (! resize) {
                    // Blok tulisan boleh bertukar bentuk apabila ia mula dialihkan.
                    const box = logo.id ? { width, height } : this.box(logo);
                    return this.put(logo, left + dx, top + dy, box.width, box.height, ! now.altKey);
                }
                // Sudut kiri atas kekal di tempatnya semasa bucu ditarik.
                const scale = (width + Math.max(dx, dy * width / height)) / width;
                logo.size = Math.round(clamp(first * scale, ...this.reach(logo)) * 10) / 10;
                this.put(logo, left, top, width * logo.size / first, height * logo.size / first);
            };
            el.addEventListener('pointermove', move);
            el.addEventListener('lostpointercapture', () => {
                el.removeEventListener('pointermove', move);
                holding = false;
                this.guide = { x: false, y: false };
                if (JSON.stringify(logo) !== before) this.keep(logo);
            }, { once: true });
        },
        nudge(event, logo) {
            const step = event.shiftKey ? 5 : .5;
            const bit = logo.id ? 1 : 5;
            const way = { ArrowLeft: ['x', -step], ArrowRight: ['x', step], ArrowUp: ['y', -step], ArrowDown: ['y', step], '+': ['size', bit], '=': ['size', bit], '-': ['size', -bit] }[event.key];
            if (event.key === 'Delete') { event.preventDefault(); return void (logo.id ? this.drop(logo) : this.write({ on: false })); }
            if (! way) return;
            event.preventDefault();
            if (! logo.id) this.settle();
            logo[way[0]] = way[0] === 'size' ? clamp(logo.size + way[1], ...this.reach(logo)) : clamp(logo[way[0]] + way[1]);
            this.keep(logo);
        },
        /** Gelangsar saiz membesarkan logo dari tengahnya. */
        grow(logo, size) {
            const { left, top, width, height } = this.box(logo);
            const [wide, tall] = [width, height].map((side) => side * size / logo.size);
            logo.size = size;
            this.put(logo, left + (width - wide) / 2, top + (height - tall) / 2, wide, tall);
        },
        drop(logo) {
            this.decor.logos = this.decor.logos.filter((each) => each.id !== logo.id);
            this.save({ remove: logo.id });
        },

        // Simpan

        /** Satu simpanan pada satu masa. Jawapan pelayan hanya diterima apabila tiada perubahan lain sedang menunggu. */
        save(change) {
            const file = change instanceof FormData;
            const content = file ? change : JSON.stringify(change);
            waiting++;
            this.say('', text.saving);
            if (! file) this.show();
            return line = line.then(async () => {
                try {
                    const reply = await fetch(urls.save, { method: 'POST', body: content, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token, ...file ? {} : { 'Content-Type': 'application/json' } } });
                    const answer = await reply.json().catch(() => ({}));
                    if (reply.status === 422) {
                        this.wrong = Object.fromEntries(Object.entries(answer.errors ?? {}).map(([field, [message]]) => [field, message]));
                        waiting--;
                        return void this.say('', '');
                    }
                    if (! reply.ok) throw new Error(reply.status);
                    waiting--;
                    if (waiting || holding) {
                        // Logo baharu ditambah tanpa mengusik yang sedang diseret.
                        this.decor.logos.push(...answer.decor.logos.filter((logo) => file && ! this.decor.logos.some((each) => each.id === logo.id)));
                    } else {
                        this.decor = answer.decor;
                        this.show();
                    }
                    this.say('', text.saved);
                } catch {
                    waiting--;
                    this.say('salah', text.lost);
                }
            });
        },
        say(state, note) {
            Object.assign(this, { state, note });
        },
        async upload(field, input) {
            const room = field === 'logo_file' ? most - this.decor.logos.length : 1;
            const files = [...input.files];
            input.value = '';
            if (! files.length) return;
            this.wrong = files.length > room ? { [field]: text.full } : {};
            this.sending = field;
            for (const file of files.slice(0, room)) {
                try {
                    const data = new FormData();
                    data.set(field, await (field === 'logo_file' ? shrink(file, 1000, 'image/webp') : shrink(file, 1920, 'image/jpeg')));
                    await this.save(data);
                } catch {
                    this.wrong = { [field]: text.unreadable };
                }
            }
            this.asked = null;
            this.sending = '';
        },
    };
};
