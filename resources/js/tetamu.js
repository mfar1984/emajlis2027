/** Satu titik seorang sehingga 200 orang. Selepas itu satu titik mewakili beberapa orang, jadi petaknya tidak membesar. */
const scale = (people) => (people <= 200 ? 1 : [5, 10, 20, 50, 100].find((n) => people / n <= 130) ?? 200);
const ORDER = ['yes', 'maybe', 'wait', 'unsent', 'no'];

/** Senarai tetamu: Kad atau Senarai, satu borang untuk semua keluarga, dan giliran menghantar WhatsApp. */
export const tetamu = (rows, { store, limit, edit: allowed, messages }, text) => {
    const wide = matchMedia('(min-width: 1300px)');

    return {
        rows, text, find: '', state: '', sort: 'new', most: 60, view: rows.length > 60 ? 'senarai' : 'kad', wide: wide.matches,
        now: null, form: { people: [] }, before: '', held: null, error: '', busy: false, sure: false, key: 0, queue: null, said: '', timer: 0,
        init() {
            try { this.view = localStorage.getItem('tetamu-rupa') ?? this.view; } catch { /* pelayar tanpa storan */ }
            wide.addEventListener('change', () => {
                this.wide = wide.matches;
                if (! this.$refs.borang?.open) return;
                // Apa yang sedang ditaip dibawa bersama apabila tetingkap mengecil.
                if (this.dirty || this.beside) this.place(); else this.shut();
            });
            if (this.beside && rows.length) this.$nextTick(() => this.show(this.shown[0], false));
        },

        /* Jumlah */
        of(state) { return this.rows.filter((row) => row.state === state); },
        get total() {
            const sum = (list, field) => list.reduce((all, row) => all + row[field], 0);

            return { yes: sum(this.of('yes'), 'pax'), maybe: sum(this.of('maybe'), 'pax'), open: sum(this.of('wait'), 'max') + sum(this.of('unsent'), 'max'), unseated: sum(this.rows, 'unseated') };
        },
        get invited() { return this.total.yes + this.total.maybe + this.total.open; },
        get whole() {
            const over = limit ? this.invited - limit : 0;

            return text.if.replace(':n', this.num(this.invited)) + (over > 0 ? ` ${text.over.replace(':n', this.num(over))}` : '');
        },
        get per() { return scale(Math.max(limit ?? 0, this.invited)); },
        get dots() {
            const { yes, maybe, open } = this.total;
            const ends = [yes, yes + maybe, yes + maybe + open].map((n) => Math.round(n / this.per));

            return Array.from({ length: Math.ceil(Math.max(limit ?? 0, this.invited) / this.per) }, (_, i) => ['yes', 'maybe', 'open'][ends.findIndex((end) => i < end)] ?? 'free');
        },
        get legend() {
            const { yes, maybe, open } = this.total;

            return Object.entries({ yes, maybe, open, free: Math.max(0, (limit ?? 0) - this.invited) }).filter(([, n]) => n);
        },
        get due() { return this.of('wait').filter((row) => row.days).sort((a, b) => b.days - a.days); },

        /* Teks */
        num: (n) => n.toLocaleString('en'),
        many(forms, n) { return forms[n === 1 ? 0 : 1].replace(':n', this.num(n)); },
        names(list) {
            const first = list.slice(0, 2).map((row) => row.name).join(', ');

            return list.length > 2 ? text.more.replace(':names', () => first).replace(':n', this.num(list.length - 2)) : first;
        },
        company(row) {
            const names = row.people.slice(1).filter((person) => person.coming).map((person) => person.name);

            // Staf boleh merekod jumlah tanpa nama setiap orang.
            return names.length ? text.with.replace(':names', () => names.join(', ')) : row.pax > 1 ? this.many(text.people, row.pax) : text.alone;
        },
        faces(row) {
            const list = row.pax ? row.people.filter((person) => person.coming) : [];
            const all = (list.length ? list : [row]).map((person) => [...person.name][0]?.toUpperCase());

            return row.pax > 4 && all.length > 4 ? [...all.slice(0, 4), `+${row.pax - 4}`] : all;
        },
        note(row) {
            if (row.table) return text.table.replace(':name', () => row.table);
            if (row.unseated) return text.notable;

            return this.when(row);
        },
        when: (row) => row.fresh ? row.sent : row.sent ? text.sent.replace(':when', row.sent) : row.answered ? text.answered.replace(':when', row.answered) : '',

        /* Senarai */
        get shown() {
            const find = this.find.trim().toLowerCase();
            const list = this.rows.filter((row) => (! this.state || row.state === this.state) && (! find || [row.name, row.phone, row.table, ...row.people.map((person) => person.name)].join(' ').toLowerCase().includes(find)));

            return this.sort === 'new' ? list : list.sort({
                name: (a, b) => a.name.localeCompare(b.name, text.locale),
                pax: (a, b) => b.pax - a.pax || b.max - a.max,
                state: (a, b) => ORDER.indexOf(a.state) - ORDER.indexOf(b.state),
            }[this.sort]);
        },
        get page() { return this.shown.slice(0, this.most); },
        filter(state) {
            this.state = this.state === state ? '' : state;
            this.most = 60;
        },
        look(view) {
            this.guard(() => {
                this.shut();
                this.view = view;
                try { localStorage.setItem('tetamu-rupa', view); } catch { /* pelayar tanpa storan */ }
                if (this.beside && this.shown.length) this.show(this.shown[0], false);
            });
        },

        /* Borang */
        get beside() { return allowed && this.wide && this.view === 'senarai'; },
        get typed() {
            const { name, phone, max, reply, lead, unwish, people } = this.form;

            return JSON.stringify([name, phone ?? '', max, reply, lead, unwish, people.map((person) => [person.name, person.coming])]);
        },
        get dirty() { return this.typed !== this.before; },
        /** Perubahan di sebelah senarai tidak hilang hanya kerana keluarga lain ditekan. Alpine menjalankan fungsi yang dipulangkan ungkapan, jadi `held` hanya boleh dibandingkan dalam paparan. */
        guard(next) {
            if (! this.now || ! this.beside || ! this.dirty) return next();
            this.held = next;
            this.$refs.borang.scrollTop = 0;
        },
        drop() {
            const next = this.held;
            this.held = null;
            this.before = this.typed;
            next();
        },
        /** Di sebelah senarai jika ada ruang; jika tidak, helaian di atas halaman. */
        place() {
            const box = this.$refs.borang;
            const beside = this.beside && this.form.id;
            if (box.open && box.matches(':modal') === ! beside) return;
            if (box.open) box.close();
            if (beside) box.setAttribute('open', ''); else box.showModal();
        },
        show({ people, ...row }, focus = true) {
            this.form = {
                save: store, ...row, title: row.name, unwish: false, lead: people[0]?.coming ?? true,
                people: people.slice(1).map(({ name, coming }) => ({ name, coming, key: this.key++ })),
            };
            Object.assign(this, { before: this.typed, now: row.id, error: '', held: null, sure: false });
            this.place();
            this.$refs.borang.scrollTop = 0;
            if (focus && row.id) this.$nextTick(() => document.getElementById('tajuk-borang').focus({ preventScroll: true }));
        },
        add() {
            this.guard(() => this.show({ id: null, name: '', phone: '', max: 4, reply: 'wait', people: [{ name: '', coming: true }] }));
            if (! this.held) this.$refs.borang.querySelector('[name=name]').focus();
        },
        edit(row) {
            if (row.id !== this.now) this.guard(() => this.show(row));
        },
        shut() {
            const id = this.now;
            this.$refs.borang?.close();
            this.now = null;
            if (id) this.$nextTick(() => document.querySelector(`[data-row="${id}"]`)?.focus({ preventScroll: true }));
        },
        more() {
            this.form.people.push({ name: '', coming: true, key: this.key++ });
        },
        member: (i) => text.member.replace(':n', i + 2),
        async ask(url, body) {
            Object.assign(this, { busy: true, error: '' });
            try {
                const reply = await fetch(url, { method: 'POST', body, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': text.token } });
                const answer = await reply.json().catch(() => ({}));
                if (reply.ok) return answer;
                this.error = reply.status === 422 ? Object.values(answer.errors ?? {})[0]?.[0] ?? answer.message : text.failed;
            } catch {
                this.error = text.failed;
            } finally {
                this.busy = false;
            }
            this.$refs.borang.scrollTop = 0;

            return null;
        },
        async keep({ target, submitter }) {
            const { id } = this.form;
            const next = this.held;
            const answer = await this.ask(this.form.save, new FormData(target));
            if (! answer) return;
            if (id) this.rows = this.rows.map((row) => (row.id === id ? answer.row : row)); else this.rows.unshift(answer.row);
            this.say(answer.done);
            this.before = this.typed;
            if (next) { this.held = null; next(); }
            else if (submitter?.value === 'again') this.add();
            else if (this.beside) this.show(answer.row, false);
            else this.shut();
        },
        async remove() {
            const { id, save } = this.form;
            const body = new FormData();
            body.append('_method', 'DELETE');
            const answer = await this.ask(save, body);
            if (! answer) return;
            this.rows = this.rows.filter((row) => row.id !== id);
            this.say(answer.done);
            this.shut();
        },
        say(line) {
            this.said = line;
            clearTimeout(this.timer);
            this.timer = setTimeout(() => { this.said = ''; }, 3000);
        },

        /* WhatsApp */
        start(kind) {
            this.queue = { kind, at: 0, opened: 0, ids: (kind === 'wait' ? this.due : this.of(kind)).map((row) => row.id) };
            this.$refs.giliran.showModal();
        },
        get turn() { return this.queue && this.rows.find((row) => row.id === this.queue.ids[this.queue.at]); },
        get message() { return this.turn ? messages[this.turn.state === 'unsent' ? 'unsent' : 'wait'].replace(':url', () => this.turn.url) : ''; },
        /** Ditanda selepas pelayar mengambil alamat borang. Jika tidak, WhatsApp dibuka untuk keluarga seterusnya. */
        sent({ id }, queued = false) {
            setTimeout(() => {
                const fresh = { state: 'wait', sent: text.now, days: 0, fresh: true };
                Object.assign(this.rows.find((row) => row.id === id), fresh);
                if (this.form.id === id) Object.assign(this.form, fresh);
                if (queued && this.queue) { this.queue.at++; this.queue.opened++; }
            });
        },
    };
};
