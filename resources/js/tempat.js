/**
 * Pemilih lokasi majlis. Setiap perubahan pin menghantar "change" pada medannya, jadi borang di sekelilingnya
 * (contohnya simpanan automatik editor kad) tidak perlu mengenal komponen ini.
 */
/** Pautan peta dalam teks. Corak yang sama ada dalam app/Support/MapPlace.php. */
const LINK = /(?<![\w.@/-])(?:https?:\/\/)?(?:maps\.app\.goo\.gl|goo\.gl\/maps|maps\.google\.[a-z.]{2,6}|(?:www\.)?google\.[a-z.]{2,6}\/maps)(?![\w.-])\S*/i;

export default ({ pin, url, tiles, text }) => {
    // Objek Leaflet tidak boleh dibungkus oleh Alpine, jadi ia berada di luar data.
    let map = null;

    return {
        pin, sought: '', busy: false, wrong: '', places: [], draft: null, doubt: false, note: pin ? text.set : text.tap,
        init() {
            // Peta hanya dimuatkan apabila bahagian ini dibuka, kerana pelayan petanya percuma dan dikongsi ramai.
            const seen = new IntersectionObserver(async ([entry]) => {
                if (! entry.isIntersecting) return;
                seen.disconnect();
                try {
                    const { peta } = await import('./peta');
                    if (! this.$root.isConnected) return;
                    map = peta(this.$refs.map, { tiles, title: text.pin, pin: this.pin, moved: (at) => this.set(at) });
                    if (this.draft) map.show(this.draft, true);
                } catch {
                    this.wrong = text.map;
                }
            });
            seen.observe(this.$refs.map);
            // Pin lama boleh membawa tetamu ke tempat yang salah selepas nama tempat ditukar.
            const form = this.$root.closest('form');
            const words = ({ name }) => ['venue', 'address'].includes(name);
            // Ramai menampal pautan peta terus ke ruang alamat. Ia dibaca di sini, sebelum ruang itu memotongnya atau menyimpannya.
            form?.addEventListener('paste', (event) => {
                const link = words(event.target) && event.clipboardData?.getData('text').match(LINK)?.[0];
                if (! link) return;
                event.preventDefault();
                this.read(link);
            });
            form?.addEventListener('input', ({ target, isTrusted }) => {
                const link = words(target) && target.value.match(LINK)?.[0];
                if (link) {
                    target.value = target.value.replace(link, '').trim();
                    return void this.read(link);
                }
                if (isTrusted && this.pin && ['venue', 'address'].includes(target.name)) this.say(text.moved, true);
            });
        },
        read(link) {
            this.sought = link;
            this.find();
            this.$root.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        },
        say(note, doubt = false) {
            Object.assign(this, { note, doubt });
        },
        set(at) {
            this.pin = at;
            this.wrong = '';
            this.places = [];
            this.draft = null;
            this.say(at ? text.set : text.tap);
            this.$refs.pin.value = at ?? '';
            this.$refs.pin.dispatchEvent(new Event('change', { bubbles: true }));
        },
        clear() {
            this.set(null);
            map?.show(null);
        },
        choose({ name, about, pin: at }) {
            this.fill('venue', name);
            this.fill('address', about);
            this.sought = '';
            this.set(at);
            map?.show(at);
        },
        /** Pautan tanpa titik tepat hanya membuka peta di kawasannya. Pin menunggu tuan rumah memilihnya. */
        offer({ places, near, view }) {
            this.places = places;
            if (! near) return;
            if (view) {
                // Tengah paparan peta mungkin tempat yang dimaksudkan, atau hanya berdekatan. Ia disimpan selepas disahkan.
                this.draft = near;
                this.say(text.view, true);
                return void map?.show(near, true);
            }
            this.say(text.near, true);
            map?.look(near);
        },
        /** Apa yang sudah ditulis oleh tuan rumah tidak pernah diganti. */
        fill(name, value) {
            const field = this.$root.closest('form')?.elements[name];
            if (! field || ! value || field.value.trim()) return;
            field.value = field.maxLength > 0 ? value.slice(0, field.maxLength) : value;
            field.dispatchEvent(new Event('input', { bubbles: true }));
        },
        pasted() {
            // Pautan yang ditampal terus dibaca, tanpa menekan Cari.
            setTimeout(() => { if (/https?:\/\/|goo\.gl\//i.test(this.sought)) this.find(); });
        },
        async find() {
            if (this.busy || ! this.sought.trim()) return;
            this.busy = true;
            this.wrong = '';
            this.places = [];
            if (this.draft) {
                this.draft = null;
                this.say(this.pin ? text.set : text.tap);
                map?.show(this.pin);
            }
            try {
                const { _token: { value: token }, venue } = this.$root.closest('form').elements;
                const reply = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify({ text: this.sought, venue: venue?.value }) });
                const answer = await reply.json().catch(() => ({}));
                if (answer.place) this.choose(answer.place);
                else if (answer.places) this.offer(answer);
                else this.wrong = answer.errors?.text?.[0] ?? text.busy;
            } catch {
                this.wrong = text.busy;
            }
            this.busy = false;
        },
    };
};
