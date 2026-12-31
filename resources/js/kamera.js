/** Kamera tetamu. Gambar disimpan dalam telefon dahulu, kemudian dihantar sendiri apabila ada talian. */

import { quarters, sense, turned } from './kamera/arah';
import { SECONDS, SHOTS, freeze, grab, seen, sheet } from './kamera/booth';
import { drawStamp, loadStampFont, stampPlace, stampTime } from './kamera/cap';
import { LEVELS, PARTS, createEffects } from './kamera/kesan';
import { crop, gap, lens, level, place, step } from './kamera/zum';

const EDGE = 2560;
/** Masa untuk kamera menyesuaikan pendedahan selepas lampu menyala, dalam milisaat. */
const SETTLE = 700;
/** Butang hilang selepas skrin tidak disentuh, dan peringatan pertama hilang sendiri, dalam milisaat. */
const REST = 4000, REMIND = 8000;
/** Gambar menunggu ucapan selama ini sebelum dihantar tanpanya: semasa kad kecil dipaparkan, dan sejak kali terakhir tetamu menaip. */
const ASK = 10000, TYPING = 180000;
const random = (length) => {
    const letters = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    return Array.from(crypto.getRandomValues(new Uint8Array(length)), (byte) => letters[byte % letters.length]).join('');
};
const remember = {
    get(key) { try { return JSON.parse(localStorage.getItem(`kamera:${key}`)); } catch { return null; } },
    set(key, value) { try { localStorage.setItem(`kamera:${key}`, JSON.stringify(value)); } catch { /* Mod peribadi */ } },
};

/** Giliran gambar dalam IndexedDB. Jika pelayar tidak membenarkannya, giliran kekal dalam ingatan sehingga halaman ditutup. */
const store = (() => {
    const memory = new Map();
    let opening;
    const open = () => opening ??= new Promise((done, fail) => {
        const request = indexedDB.open('e-majlis-kamera', 1);
        request.onupgradeneeded = () => request.result.createObjectStore('giliran', { keyPath: 'key' });
        request.onsuccess = () => done(request.result);
        request.onerror = () => fail(request.error);
    });
    const run = async (mode, work) => {
        const db = await open();
        return new Promise((done, fail) => {
            const change = db.transaction('giliran', mode);
            const request = work(change.objectStore('giliran'));
            change.oncomplete = () => done(request.result);
            change.onerror = change.onabort = () => fail(change.error);
        });
    };
    return {
        async all(slug) {
            const saved = await run('readonly', (box) => box.getAll()).catch(() => []);
            return [...saved, ...memory.values()].filter((item) => item.slug === slug).sort((a, b) => a.at - b.at);
        },
        /** True jika ia akan kekal selepas halaman ditutup. */
        async put(item) {
            // Safari lama gagal menyimpan Blob, jadi baitnya yang disimpan.
            try {
                await run('readwrite', (box) => box.put(item));
                return true;
            } catch {
                memory.set(item.key, item);
                return false;
            }
        },
        async drop(key) {
            memory.delete(key);
            await run('readwrite', (box) => box.delete(key)).catch(() => {});
        },
    };
})();

const toBlob = (canvas, quality) => new Promise((done, fail) => canvas.toBlob((blob) => (blob ? done(blob) : fail(new Error('canvas'))), 'image/jpeg', quality));

/** Lukis gambar pada saiz yang diterima pelayan. Kualiti diturunkan sehingga fail muat dalam had muat naik hosting. */
async function squeeze(source, width, height, limit) {
    let edge = Math.min(EDGE, Math.max(width, height));
    for (;;) {
        const scale = edge / Math.max(width, height);
        const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(width * scale), height: Math.round(height * scale) });
        canvas.getContext('2d').drawImage(source, 0, 0, canvas.width, canvas.height);
        for (const quality of [.9, .82, .72]) {
            const blob = await toBlob(canvas, quality);
            if (blob.size <= limit) return { blob, canvas };
        }
        edge = Math.round(edge * .75);
    }
}

export default (setup) => {
    // Di luar data Alpine: strim dan perakam tidak boleh dibungkus sebagai proxy.
    let stream = null, recorder = null, chunks = [], timer = 0, retry = 0, sending = false, wait = 4000, clip = null, turn = 0, round = 0;
    const { slug, text } = setup;
    const device = remember.get('telefon') ?? random(32);
    remember.set('telefon', device);
    let effects = null, turning = null, clock = 0, deadline = Infinity, before = 'nama', kept = '', held = null, asking = 0, rest = 0, reminding = 0;
    // Lampu dan zoom telefon dihantar bersama, supaya satu tidak membatalkan yang lain. `reach` kosong sehingga zoom telefon dipakai.
    let glass = null, beam = false, reach = 0, aiming = false, pinch = null;
    const count = (kind) => remember.get(`${slug}:${kind}`) ?? 0;

    return {
        step: 'nama', name: '', taken: '', checking: false, tone: setup.tones[0], tones: setup.tones, live: false, blocked: false, back: true, busy: false,
        used: count('photo'), spoken: count('voice'), pending: 0, offline: ! navigator.onLine, note: '', closing: '', until: '', roll: [], view: null,
        // Kesan "Cantik". Kamera tetap berfungsi seperti biasa apabila ia tertutup, belum siap atau gagal.
        retouch: Boolean(setup.retouch), level: 'off', look: { ...LEVELS.off, blur: 0 }, part: 'smoothing', effect: 'idle', painted: false, slow: false,
        // Paparan bersih: butang lain hanya muncul apabila skrin disentuh. Peringatan dipaparkan sekali sahaja pada setiap telefon.
        awake: false, remind: ! remember.get(`${slug}:peringatan`),
        // Panel yang terapung di atas kamera: '', 'cantik' atau 'tona'.
        panel: '',
        // Lampu: 'off', 'on' (menyala apabila gambar diambil) atau 'hold' (kekal menyala). Kamera depan memakai cahaya skrin.
        light: 'off', torch: false, firing: false,
        // Zoom: 'optical' bermaksud telefon sendiri yang mengezum. Selain itu, bahagian tengah bingkai dibesarkan.
        zoom: 1, optical: false, low: 1, top: 1,
        // Jarak jari dari tengah tombol slider zoom semasa ia diseret, atau null.
        grip: null,
        // Gambar yang baru diambil dan masih boleh diberi ucapan, atau null.
        fresh: null, wish: '', nameless: false,
        // Photo booth: 'taken' ialah bilangan gambar yang sudah diambil dalam pusingan ini, 'count' ialah kiraan yang sedang dipaparkan.
        booth: false, sideways: false, running: false, taken: 0, count: 0,
        recording: false, time: 0, sound: '', heard: 0, player: null, canRecord: Boolean(window.MediaRecorder && navigator.mediaDevices?.getUserMedia),

        get left() { return Math.max(0, setup.shots - this.used); },
        get voiceLeft() { return Math.max(0, setup.voices - this.spoken); },
        get status() {
            if (setup.preview) return text.preview;
            if (this.pending) return text[this.offline ? 'waiting' : 'sending'].replace(':n', this.pending);
            return this.roll.some((shot) => shot.state === 'sent') ? text.sent : '';
        },
        /** Mesej di atas kamera. 'Semua sudah dihantar' tidak perlu menutup paparan. */
        get message() {
            if (this.note) return this.note;
            if (this.booth && ! this.roll.length) return text.booth;
            return ! this.fresh && (setup.preview || this.pending) ? this.status : '';
        },
        /** Butang kekal kelihatan jika tiada paparan kamera untuk ditutupnya. */
        get bare() { return ! this.blocked && this.left > 0 && ! this.awake && ! this.panel; },
        /** Photo booth menyalakan lampu sepanjang kiraan, supaya ia tidak berkelip empat kali. */
        get lit() { return this.live && this.left > 0 && (this.light === 'hold' || (this.light === 'on' && this.running)); },
        /** Pembesaran pada skrin. Gambar dipotong dengan nilai yang sama. */
        get digital() { return this.optical ? 1 : this.zoom; },
        /** Tempat tombol pada slider zoom, dari 0 di bawah hingga 1 di atas. */
        get slid() { return place(this.zoom, this.low, this.top); },
        get zoomed() { return `${Number(this.zoom.toFixed(1))}×`; },
        get lightNote() { return text[this.back ? (this.torch ? 'lightback' : 'lightnone') : 'lightfront']; },
        get effectNote() {
            if (! PARTS.some((part) => this.look[part] > 0)) return text.original;
            return text[{ failed: 'effectfailed', ready: this.slow ? 'effectslow' : 'original' }[this.effect] ?? 'effectloading'];
        },

        async init() {
            if (! setup.open && setup.preview) return;
            const hash = new URLSearchParams(location.hash.slice(1));
            this.name = remember.get(`${slug}:nama`) ?? (hash.get('name') ?? '').slice(0, 80);
            kept = this.name;
            const tone = remember.get(`${slug}:tona`);
            if (setup.tones.includes(tone)) this.tone = tone;
            if (this.retouch) this.wake();
            if (setup.stamp) loadStampFont();
            setInterval(() => { this.sideways = this.live && quarters(this.$refs.video) % 2 === 1; }, 400);
            this.$watch('lit', () => this.shine());
            if (setup.open && setup.quick) {
                this.step = 'kamera';
                this.$nextTick(() => this.start());
            }

            if (setup.hours) {
                this.heed(setup.hours);
                setInterval(() => this.watch(), 5000);
                setInterval(() => { if (! document.hidden) this.ask(); }, 60000);
            }
            if (! setup.preview) {
                const waiting = await store.all(slug);
                this.pending = waiting.length;
                waiting.filter((item) => item.kind === 'photo').forEach((item) => this.keep(item, 'waiting'));
                addEventListener('online', () => { this.offline = false; wait = 4000; this.send(); });
                addEventListener('offline', () => { this.offline = true; });
                this.send();
            }
            document.addEventListener('visibilitychange', () => {
                if (setup.hours && ! document.hidden) {
                    this.watch();
                    this.ask();
                }
                // Tetamu mungkin tidak kembali, jadi gambarnya tidak menunggu ucapan lagi.
                if (document.hidden) this.release();
                if (this.step !== 'kamera') return;
                // iPhone membekukan kamera apabila tetamu bertukar aplikasi.
                document.hidden ? this.close() : this.start();
                if (! document.hidden) this.send();
            });
        },

        /** Tuan rumah boleh menutup kamera atau melanjutkan masanya pada bila-bila masa. Tanpa talian, masa tutup yang terakhir diketahui dipakai. */
        async ask() {
            try {
                const reply = await fetch(setup.hours.url, { credentials: 'omit', headers: { Accept: 'application/json' } });
                if (reply.ok) this.heed(await reply.json());
            } catch { /* Tiada talian */ }
        },
        heed(hours) {
            if (! hours) return;
            // Halaman yang dibuka semasa kamera ditutup tidak mempunyai kamera, jadi ia dimuat semula.
            if (hours.open && ! setup.open) return void location.reload();
            deadline = hours.open ? Date.now() + hours.left * 1000 : 0;
            this.until = hours.until;
            this.watch();
        },
        watch() {
            if (! setup.open) return;
            const left = deadline - Date.now();
            this.closing = left > 0 && left < 15 * 60000 ? text.closing.replace(':date', this.until) : '';
            if (left <= 0 && this.step !== 'tutup') {
                before = this.step;
                this.step = 'tutup';
                this.release();
                this.close();
            } else if (left > 0 && this.step === 'tutup') {
                this.note = '';
                this.step = before;
                if (before === 'kamera') this.$nextTick(() => this.start());
            }
        },

        /** Butang bulat mengambil gambar sahaja. Sentuhan lain memunculkan butang. Dipanggil selepas ketikan selesai, supaya ketikan itu tidak menekan butang yang baru muncul. */
        touched({ type, target }) {
            if (type === 'click') sense(true);
            if (type !== 'focusin') this.reminded();
            if (! target.closest('.km-shot')) this.reveal();
        },
        reveal() {
            this.awake = true;
            clearTimeout(rest);
            rest = setTimeout(() => (this.panel || this.grip !== null ? this.reveal() : this.awake = false), REST);
        },
        reminded() {
            if (! this.remind) return;
            clearTimeout(reminding);
            this.remind = false;
            remember.set(`${slug}:peringatan`, true);
        },
        /** Nama yang sudah diterima pada telefon ini tidak ditanya lagi. Tanpa jawapan dalam 4 saat, tetamu diteruskan supaya talian dewan tidak menghalang kamera. */
        async free() {
            this.taken = '';
            if (! setup.names || ! this.name || this.name === remember.get(`${slug}:nama`)) return true;
            const stop = new AbortController(), late = setTimeout(() => stop.abort(), 4000);
            this.checking = true;
            try {
                const reply = await fetch(setup.names, { method: 'POST', body: new URLSearchParams({ name: this.name, device }), credentials: 'omit', headers: { Accept: 'application/json' }, signal: stop.signal });
                if (reply.ok && (await reply.json()).free === false) this.taken = text.taken.replace(':name', () => this.name);
            } catch { /* Tiada talian */ }
            clearTimeout(late);
            this.checking = false;
            return ! this.taken;
        },
        /** `mine`: tetamu mengesahkan nama itu miliknya, contohnya selepas bertukar pelayar atau telefon. */
        async enter(mine = false) {
            if (this.checking) return;
            sense(true);
            this.name = this.name.trim();
            if (! this.name) return void (this.note = text.name);
            // Kamera mungkin ditutup oleh tuan rumah sementara nama disemak.
            if ((mine !== true && ! await this.free()) || this.step !== 'nama') return;
            this.taken = '';
            this.note = '';
            remember.set(`${slug}:nama`, this.name);
            this.step = 'kamera';
            this.start();
        },

        /** Nama ialah pilihan apabila kamera terbuka terus. Ia dipakai untuk gambar seterusnya. */
        async sign(mine = false) {
            if (this.checking) return;
            const name = this.name = this.name.trim();
            if (mine !== true && ! await this.free()) return;
            // Helaian ditutup sementara nama disemak: nama lama kekal.
            if (! this.$refs.siapa.open) return;
            kept = name;
            remember.set(`${slug}:nama`, name);
            this.$refs.siapa.close();
        },
        /** Nama yang belum disimpan tidak dipakai pada gambar. */
        unsign() {
            this.name = kept;
            this.taken = '';
        },

        /** Setiap gambar mempunyai ucapannya sendiri. Gambar sudah selamat dalam telefon, dan hanya penghantarannya yang menunggu. */
        offer(item) {
            this.release();
            held = item;
            this.wish = '';
            this.fresh = this.roll[0];
            this.linger(ASK);
        },
        linger(time = TYPING) {
            clearTimeout(asking);
            asking = setTimeout(() => this.release(), time);
        },
        write() {
            if (! this.fresh) return;
            this.linger();
            this.nameless = ! kept;
            this.$refs.ucapan.showModal();
        },
        /** Ucapan di skrin dewan berakhir dengan nama, jadi tetamu yang belum menulis nama menulisnya di sini sekali sahaja. */
        async say(mine = false) {
            if (this.checking) return;
            const item = held, wish = this.wish.trim().replace(/\s+/g, ' '), name = this.name = this.name.trim();
            if (wish && this.nameless) {
                if (mine !== true && ! await this.free()) return;
                // Dilangkau sementara nama disemak.
                if (held !== item) return;
                kept = name;
                remember.set(`${slug}:nama`, name);
            }
            await this.release(wish);
        },
        /** Hantar gambar yang menunggu, dengan atau tanpa ucapan. Tanpa ucapan, ia selesai serta-merta supaya gambar seterusnya boleh diambil. */
        async release(wish = '') {
            if (! this.fresh) return;
            const item = held;
            clearTimeout(asking);
            this.fresh = null;
            if (wish && ! setup.preview) await store.put({ ...item, wish, guest: kept });
            if (held === item) held = null;
            if (this.$refs.ucapan.open) {
                this.$refs.ucapan.close();
                this.unsign();
            }
            this.send();
        },

        async start() {
            this.close();
            sense();
            const mine = turn;
            if (! navigator.mediaDevices?.getUserMedia) return void (this.blocked = true);
            const ask = (more) => navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: this.back ? 'environment' : 'user', width: { ideal: 2560 }, height: { ideal: 1920 }, ...more } });
            try {
                // Chrome hanya membuka zoom telefon jika ia diminta bersama kamera. Jika permintaan itu bermasalah, kamera dibuka tanpanya.
                const next = await (navigator.mediaDevices.getSupportedConstraints?.().zoom ? ask({ zoom: true }).catch((error) => {
                    if (error.name === 'NotAllowedError' || mine !== turn) throw error;
                    return ask();
                }) : ask());
                if (mine !== turn || document.hidden) return void next.getTracks().forEach((track) => track.stop());
                stream = next;
                this.$refs.video.srcObject = stream;
                await this.$refs.video.play().catch(() => {});
                this.live = true;
                this.blocked = false;
                if (this.remind) {
                    clearTimeout(reminding);
                    reminding = setTimeout(() => this.reminded(), REMIND);
                }
                this.gear();
                // Sesetengah telefon Android melaporkan zoomnya lewat sedikit.
                setTimeout(() => { if (mine === turn && this.live && ! this.optical && this.zoom === 1) this.gear(); }, 1200);
                this.shine();
                this.beautify();
                this.showStamp();
            } catch {
                if (mine === turn) this.blocked = true;
            }
        },
        close() {
            // Permintaan kamera yang masih berjalan menjadi lapuk, dan strimnya dihentikan apabila tiba.
            turn++;
            clearTimeout(reminding);
            this.running = false;
            stream?.getTracks().forEach((track) => track.stop());
            stream = null;
            this.live = false;
            clearInterval(clock);
        },
        /** Lampu belakang mengikut `lit`. Had lain tidak boleh disertakan, kerana Chrome menolak campuran itu. */
        async shine(on = this.lit) {
            const [track] = stream?.getVideoTracks() ?? [];
            this.torch = Boolean(this.back && track?.getCapabilities?.().torch);
            beam = on;
            if (! this.torch) return;
            try {
                await track.applyConstraints({ advanced: [this.aim()] });
            } catch {
                if (track.readyState === 'live') this.torch = false;
            }
        },
        aim() { return { ...this.torch ? { torch: beam } : {}, ...reach ? { zoom: reach } : {} }; },
        /** Had zoom kamera yang baru dibuka. Setiap kamera bermula pada 1×. */
        gear() {
            glass = lens(stream?.getVideoTracks()[0]);
            reach = 0;
            pinch = this.grip = null;
            this.zoom = 1;
            this.optical = Boolean(glass);
            ({ low: this.low, top: this.top } = glass ?? crop(this.$refs.video));
        },
        async zoomTo(level) {
            if (! this.live) return;
            this.zoom = Math.min(this.top, Math.max(this.low, level));
            if (! glass) return;
            reach = this.zoom * glass.unit;
            // Jari bergerak lebih pantas daripada kamera, jadi hanya nilai yang terakhir dihantar.
            if (aiming) return;
            aiming = true;
            const [track] = stream.getVideoTracks();
            try {
                for (let sent = 0; reach && sent !== reach && track.readyState === 'live';) {
                    sent = reach;
                    await track.applyConstraints({ advanced: [this.aim()] });
                }
            } catch {
                // Telefon menolak zoomnya sendiri: pakai zoom digital.
                if (track === stream?.getVideoTracks()[0] && track.readyState === 'live' && ! document.hidden) {
                    glass = null;
                    reach = 0;
                    this.optical = false;
                    ({ low: this.low, top: this.top } = crop(this.$refs.video));
                    this.zoom = Math.min(this.top, Math.max(this.low, this.zoom));
                }
            }
            aiming = false;
        },
        zoomBy(way) { this.zoomTo(step(this.zoom, way)); },
        /** Seret slider ke atas untuk zoom dekat. Tombol yang dipegang tidak melompat, dan ketikan pada landasan membawanya ke situ. touchstart dihalang, kerana Chrome mengabaikan ketikan pertama selepas seretan yang laju. */
        slide({ type, target, currentTarget, clientY, pointerId, button }) {
            const rail = currentTarget.querySelector('div').getBoundingClientRect(), knob = currentTarget.querySelector('b').getBoundingClientRect();
            if (type === 'pointerdown') {
                if (button) return;
                currentTarget.setPointerCapture(pointerId);
                this.grip = target.tagName === 'B' ? clientY - (knob.top + knob.height / 2) : 0;
            }
            if (this.grip === null || pinch) return;
            const at = (rail.bottom - knob.height / 2 - (clientY - this.grip)) / (rail.height - knob.height);
            this.zoomTo(level(at, this.low, this.top));
        },
        /** Cubit dengan dua jari. Satu jari masih menggerakkan slider dan pilihan dalam panel. */
        pinching(event) {
            if (event.touches.length !== 2 || ! this.live) return void (pinch = null);
            if (event.cancelable) event.preventDefault();
            const wide = gap(event.touches);
            this.reminded();
            this.reveal();
            pinch ??= { wide: Math.max(wide, 1), zoom: this.zoom };
            this.zoomTo(pinch.zoom * wide / pinch.wide);
        },
        openLight() {
            // Sesetengah telefon Android hanya melaporkan lampunya sejurus selepas kamera terbuka, jadi ia disemak semula.
            this.shine();
            this.panel = 'flash';
        },
        flip() {
            this.back = ! this.back;
            this.start();
        },
        choose(tone) {
            this.tone = tone;
            remember.set(`${slug}:tona`, tone);
        },

        /** Pilihan tetamu diingat dalam telefonnya. Pada mulanya ia tertutup, supaya gambar kekal asli sehingga tetamu memilih kesan. */
        wake() {
            effects = createEffects(remember, (state) => {
                this.effect = state;
                // WebGL yang hilang dibina semula jika kamera masih terbuka.
                if (state === 'idle' && this.live) this.$nextTick(() => effects.prepare(this.look));
            });
            const saved = remember.get('cantik');
            const level = effects.crashed ? 'off' : [...Object.keys(LEVELS), 'own'].includes(saved?.level) ? saved.level : 'off';
            const value = (part) => Math.min(100, Math.max(0, Number(saved?.look?.[part]) || 0));
            this.level = level;
            this.look = level === 'own' ? Object.fromEntries(PARTS.map((part) => [part, value(part)])) : { ...LEVELS[level], blur: level === 'off' ? 0 : value('blur') };
        },
        setLevel(level) {
            this.level = level;
            this.look = { ...LEVELS[level], blur: level === 'off' ? 0 : this.look.blur };
            this.tuned();
        },
        tune(part, value) {
            this.look[part] = Number(value);
            if (part !== 'blur' || this.level === 'off') this.level = PARTS.some((each) => this.look[each] > 0) ? 'own' : 'off';
            this.tuned();
        },
        tuned() {
            remember.set('cantik', { level: this.level, look: { ...this.look } });
            effects.retry();
            effects.prepare(this.look);
        },
        beautify() {
            if (! effects) return;
            const mine = turn;
            effects.prepare(this.look);
            effects.watch(this.$refs.video, this.$refs.kesan, {
                alive: () => mine === turn && this.live && ! this.slow,
                look: () => (this.busy ? null : this.look),
                shown: (on) => { if (mine === turn) this.painted = on; },
                slow: () => { this.slow = true; },
            });
        },

        /** Cap pada pemidang tilik, supaya tetamu tahu rupanya sebelum gambar diambil. */
        async showStamp() {
            if (! setup.stamp) return;
            const mine = turn, { cap } = this.$refs;
            await loadStampFont();
            let shown = '';
            const draw = () => {
                const { clientWidth: width, clientHeight: height } = cap.parentElement, time = stampTime(new Date(), setup.stamp.zone);
                if (! width || shown === `${time}${width}x${height}`) return;
                shown = `${time}${width}x${height}`;
                const image = drawStamp(width * 2, height * 2, setup.stamp.name, time);
                image.style.cssText = stampPlace(image, width * 2, height * 2);
                cap.replaceChildren(image);
            };
            if (mine !== turn) return;
            draw();
            clearInterval(clock);
            clock = setInterval(draw, 1000);
            // Telefon yang dipusing mengubah saiz dan arah cap serta-merta.
            turning?.disconnect();
            turning = new ResizeObserver(draw);
            turning.observe(cap.parentElement);
        },

        async shoot() {
            if (this.booth) return void (this.running ? this.stop() : this.series());
            const { video } = this.$refs;
            if (! this.live || this.busy || this.firing || ! this.left || ! video.videoWidth) return;
            const mine = turn, brief = this.light === 'on' && (! this.back || this.torch);
            if (brief) {
                this.firing = true;
                this.shine(true);
                await new Promise((done) => setTimeout(done, SETTLE));
                this.firing = false;
                // Kamera ditukar atau ditutup sementara menunggu.
                if (mine !== turn) return;
            }
            this.busy = true;
            this.flash();
            // Bingkai dibekukan sekarang, kerana memampatkannya mengambil masa sedikit.
            const frame = turned(freeze(video, ! this.back, seen(video, this.digital)), quarters(video));
            if (brief) this.shine();
            await this.save(frame, frame.width, frame.height);
        },
        flash() {
            if (! matchMedia('(prefers-reduced-motion: reduce)').matches) this.$refs.flash.animate([{ opacity: .9 }, { opacity: 0 }], 380);
            navigator.vibrate?.(12);
        },

        /** Empat gambar dengan kiraan 3, 2, 1 sebelum setiap satu. Ia menjadi satu gambar, jadi ia memakai satu filem sahaja. */
        async series() {
            const { video } = this.$refs;
            if (! this.live || this.busy || ! this.left || ! video.videoWidth) return;
            const mine = turn, run = ++round, going = () => this.running && mine === turn && run === round;
            this.running = true;
            this.taken = 0;
            this.note = '';
            this.panel = '';
            const frames = [];
            while (frames.length < SHOTS) {
                for (this.count = SECONDS; this.count > 0; this.count--) {
                    await new Promise((done) => setTimeout(done, 1000));
                    if (! going()) return;
                }
                this.flash();
                frames.push(grab(video, ! this.back, this.digital, quarters(video)));
                this.taken = frames.length;
            }
            this.busy = true;
            this.running = false;
            await this.keepSeries(frames);
            this.busy = false;
        },
        stop() {
            this.running = false;
            this.count = this.taken = 0;
        },
        async keepSeries(frames) {
            const at = new Date();
            try {
                const [nice, plain] = [sheet(), sheet()];
                let changed = false;
                for (const [n, frame] of frames.entries()) {
                    const made = await this.retouched(frame, frame.width, frame.height);
                    changed ||= Boolean(made);
                    nice.put(made?.canvas ?? frame, n);
                    plain.put(frame, n);
                }
                await this.store(nice.canvas, changed ? plain.canvas : null, at, { booth: true });
            } catch {
                this.note = text.failed;
            }
        },

        /** Pelayar dalam WhatsApp atau TikTok kadang-kadang menyekat kamera. Aplikasi kamera telefon dipakai sebagai ganti. */
        async pick({ target }) {
            const [file] = target.files;
            if (! file || this.busy || ! this.left) return;
            this.busy = true;
            const url = URL.createObjectURL(file);
            try {
                const image = Object.assign(new Image(), { src: url });
                await image.decode();
                await this.save(image, image.naturalWidth, image.naturalHeight);
            } catch {
                this.busy = false;
                this.note = text.failed;
            }
            URL.revokeObjectURL(url);
            target.value = '';
        },
        async save(source, width, height) {
            const at = new Date();
            try {
                const made = await this.retouched(source, width, height);
                await this.store(made?.canvas ?? source, made?.base, at);
            } catch {
                this.note = text.failed;
            }
            this.busy = false;
        },
        /** Dua fail berkongsi had satu permintaan. Gambar tanpa kesan disimpan sebagai salinan asal untuk tuan rumah. */
        async store(photo, base, at, more = {}) {
            const { blob, canvas } = await squeeze(photo, photo.naturalWidth ?? photo.width, photo.naturalHeight ?? photo.height, base ? setup.pair : setup.bytes);
            const original = base && (await squeeze(base, base.width, base.height, setup.pair)).blob;
            this.used++;
            this.note = '';
            await this.queue({ kind: 'photo', tone: this.tone, bytes: await blob.arrayBuffer(), ...await this.stamped(canvas, at), original: original ? await original.arrayBuffer() : undefined, type: 'image/jpeg', ...more });
        },

        /** Cap dihantar berasingan. Pelayan menampalnya selepas tona, dan gambar asal kekal tanpanya. */
        async stamped({ width, height }, at) {
            if (! setup.stamp) return {};
            try {
                await loadStampFont();
                const canvas = drawStamp(width, height, setup.stamp.name, stampTime(at, setup.stamp.zone));
                const png = await new Promise((done) => canvas.toBlob(done, 'image/png'));
                return { cap: await png.arrayBuffer(), place: stampPlace(canvas, width, height), ratio: width / height };
            } catch {
                return {};
            }
        },
        async retouched(source, width, height) {
            if (effects?.state !== 'ready' || ! effects.active(this.look)) return null;
            const scale = Math.min(1, EDGE / Math.max(width, height));
            const base = Object.assign(document.createElement('canvas'), { width: Math.round(width * scale), height: Math.round(height * scale) });
            base.getContext('2d').drawImage(source, 0, 0, base.width, base.height);
            const canvas = await effects.apply(base, { ...this.look });
            return canvas && { canvas, base };
        },

        async queue(item) {
            const full = { ...item, key: random(24), slug, at: Date.now(), guest: this.name, table: setup.table };
            if (item.kind === 'photo') this.keep(full, setup.preview ? 'sent' : 'waiting');
            if (item.kind === 'photo' && setup.wish) this.offer(full);
            if (setup.preview) return;
            this.pending++;
            // Kiraan hanya diingat jika gambarnya juga selamat. Selain itu, pelayan membetulkannya selepas dihantar.
            if (await store.put(full)) remember.set(`${slug}:${item.kind}`, item.kind === 'photo' ? this.used : this.spoken);
            this.send();
        },
        keep(item, state) {
            this.roll.unshift({ key: item.key, tone: item.tone, state, url: URL.createObjectURL(new Blob([item.bytes], { type: item.type })), cap: item.cap ? URL.createObjectURL(new Blob([item.cap], { type: 'image/png' })) : '', place: item.place, ratio: item.ratio, booth: Boolean(item.booth) });
        },
        async send() {
            if (sending || setup.preview) return;
            sending = true;
            clearTimeout(retry);
            for (const item of await this.ready()) {
                const body = new FormData();
                Object.entries({ kind: item.kind, guest: item.guest, wish: item.wish, device, key: item.key, tone: item.tone, seconds: item.seconds, table: item.table, age: Math.max(0, Math.round((Date.now() - item.at) / 1000)) })
                    .forEach(([field, value]) => { if (value !== undefined && value !== null) body.append(field, value); });
                body.append('file', new Blob([item.bytes], { type: item.type }), item.kind === 'photo' ? 'gambar.jpg' : 'suara');
                if (item.original) body.append('original', new Blob([item.original], { type: item.type }), 'asal.jpg');
                if (item.cap) body.append('stamp', new Blob([item.cap], { type: 'image/png' }), 'cap.png');
                let reply = null;
                try {
                    reply = await fetch(setup.post, { method: 'POST', body, credentials: 'omit', headers: { Accept: 'application/json' } });
                } catch { /* Tiada talian */ }
                // Masalah talian atau pelayan: cuba lagi kemudian. Selain itu, menghantar semula tidak akan membantu.
                if (! reply || reply.status === 429 || reply.status >= 500) {
                    this.offline = ! reply;
                    retry = setTimeout(() => this.send(), wait);
                    wait = Math.min(wait * 2, 60000);
                    sending = false;
                    return;
                }
                wait = 4000;
                this.offline = false;
                await store.drop(item.key);
                this.pending = Math.max(0, this.pending - 1);
                const answer = await reply.json().catch(() => ({}));
                const shot = this.roll.find((each) => each.key === item.key);
                if (shot) shot.state = reply.ok ? 'sent' : 'lost';
                if (! reply.ok) this.note = answer.closed ? text.closed : answer.full ? text.full : text.failed;
                this.heed(answer.hours);
                if (answer.left !== undefined) this.recount(item.kind, answer.left);
            }
            sending = false;
            if ((await this.ready()).length) this.send();
        },
        /** Giliran tanpa gambar yang masih menunggu ucapan. */
        async ready() { return (await store.all(slug)).filter((item) => item.key !== held?.key); },
        /** Pelayan memegang kiraan sebenar, contohnya selepas tuan rumah mengubah bilangan gambar. */
        async recount(kind, left) {
            const queued = (await store.all(slug)).filter((item) => item.kind === kind).length;
            const used = Math.max(0, (kind === 'photo' ? setup.shots : setup.voices) - left + queued);
            this[kind === 'photo' ? 'used' : 'spoken'] = used;
            remember.set(`${slug}:${kind}`, used);
        },

        openVoice() {
            this.discard();
            this.$refs.suara.showModal();
        },
        async record() {
            if (this.recording) return void recorder?.stop();
            this.discard();
            try {
                const mic = await navigator.mediaDevices.getUserMedia({ audio: true });
                const type = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/webm'].find((each) => MediaRecorder.isTypeSupported(each));
                recorder = new MediaRecorder(mic, { ...type ? { mimeType: type } : {}, audioBitsPerSecond: 64000 });
                chunks = [];
                const began = Date.now();
                recorder.ondataavailable = (event) => { if (event.data.size) chunks.push(event.data); };
                recorder.onstop = () => {
                    clearInterval(timer);
                    mic.getTracks().forEach((track) => track.stop());
                    this.recording = false;
                    clip = { blob: new Blob(chunks, { type: recorder.mimeType }), seconds: Math.max(1, Math.min(setup.seconds, Math.round((Date.now() - began) / 1000))) };
                    if (! clip.blob.size) return void this.discard();
                    this.time = clip.seconds;
                    this.sound = URL.createObjectURL(clip.blob);
                };
                recorder.start();
                this.recording = true;
                timer = setInterval(() => {
                    this.time = Math.min(setup.seconds, Math.floor((Date.now() - began) / 1000));
                    if (Date.now() - began >= setup.seconds * 1000) recorder.stop();
                }, 200);
            } catch {
                this.note = text.nomic;
                this.$refs.suara.close();
            }
        },
        discard() {
            if (this.recording) {
                recorder.onstop = () => recorder.stream.getTracks().forEach((track) => track.stop());
                recorder.stop();
                clearInterval(timer);
                this.recording = false;
            }
            if (this.sound) URL.revokeObjectURL(this.sound);
            clip = null;
            this.sound = '';
            this.time = 0;
        },
        async sendVoice() {
            if (! clip || ! this.voiceLeft) return;
            const { blob, seconds } = clip;
            this.spoken++;
            this.$refs.suara.close();
            await this.queue({ kind: 'voice', bytes: await blob.arrayBuffer(), type: blob.type.split(';')[0], seconds });
        },
    };
};
