/*
 | Bunga api, konfeti dan kilat kamera pada kanvas lutsinar, supaya latar tuan rumah kelihatan di belakangnya.
 | Kilatan sengaja lembut dan berjarak: letupan besar tidak lebih kerap daripada kira-kira dua kali sesaat, dan tiada
 | kilat yang memenuhi skrin, kerana kelipan laju boleh mencetuskan sawan.
 */
const TAU = Math.PI * 2;
const rand = (least, most) => least + Math.random() * (most - least);
const pick = (list) => list[Math.floor(Math.random() * list.length)];

/** Titik bercahaya yang dilukis sekali bagi setiap warna, kerana bayang pada kanvas terlalu perlahan. */
const glows = new Map();
const glow = (colour) => {
    if (! glows.has(colour)) {
        const dot = Object.assign(document.createElement('canvas'), { width: 64, height: 64 });
        const pen = dot.getContext('2d');
        const fill = pen.createRadialGradient(32, 32, 0, 32, 32, 32);
        fill.addColorStop(0, '#fff');
        fill.addColorStop(.16, colour);
        fill.addColorStop(.4, `${colour}55`);
        fill.addColorStop(1, `${colour}00`);
        pen.fillStyle = fill;
        pen.fillRect(0, 0, 64, 64);
        glows.set(colour, dot);
    }
    return glows.get(colour);
};

/**
 * Gelung lukisan. Ia berhenti sendiri apabila gaya ditukar dan kanvas dibuang.
 * Ukuran dalam unit yang sama pada setiap skrin: tinggi skrin sentiasa 100.
 */
const loop = (canvas, move, frame) => {
    const pen = canvas.getContext('2d');
    let last = performance.now();
    let still = '';
    const run = (now) => {
        if (! canvas.isConnected) return;
        requestAnimationFrame(run);
        const gap = now - last;
        if (gap < 15) return;
        const high = Math.min(900, innerHeight);
        const wide = Math.round(high * innerWidth / innerHeight);
        const resized = canvas.width !== wide || canvas.height !== high;
        if (resized) Object.assign(canvas, { width: wide, height: high });
        last = now;
        // Tanpa gerakan, satu lukisan yang pegun sudah cukup.
        const pose = move() ? '' : `${wide}x${high}`;
        if (pose && pose === still) return;
        still = pose;
        const unit = high / 100;
        pen.setTransform(1, 0, 0, 1, 0, 0);
        pen.clearRect(0, 0, wide, high);
        pen.setTransform(unit, 0, 0, unit, 0, 0);
        frame(pen, Math.min(.05, gap / 1000), wide / unit, !! pose);
    };
    requestAnimationFrame(run);
};

const SPARKS = [['#ffd36b', '#fff1c4'], ['#ff5d73', '#ffd36b'], ['#59c8ff', '#dff5ff'], ['#c58bff', '#ff9be0'], ['#5ff0b0', '#fff1c4'], ['#ff9440', '#ffe08a']];
const MOST = 2800;

/**
 * @param {HTMLCanvasElement} canvas
 * @param {{ move: () => boolean, moment: () => string|undefined }} view moment ialah keadaan kiraan detik: wait, last atau done
 */
export const fireworks = (canvas, { move, moment }) => {
    let sparks = [];
    let shells = [];
    let halos = [];
    let next = .2;
    let side = 0;
    let past = moment();

    const burst = (x, y, size = 1, kind = pick(['bulat', 'bulat', 'juntai', 'gelang'])) => {
        const [one, two] = kind === 'juntai' ? ['#ffc861', '#ffedb8'] : pick(SPARKS);
        const count = Math.round((kind === 'gelang' ? 54 : 120) * Math.min(1.4, size));
        halos.push({ x, y, size: 42 * size, colour: one, age: 0 });
        for (let i = 0; i < count && sparks.length < MOST; i++) {
            const at = kind === 'gelang' ? i / count * TAU : rand(0, TAU);
            const speed = (kind === 'gelang' ? 36 : 41 * Math.sqrt(rand(.05, 1))) * size;
            const flat = kind === 'gelang' ? .55 : 1;
            sparks.push({ x, y, vx: Math.cos(at) * speed, vy: Math.sin(at) * speed * flat, age: 0, life: kind === 'juntai' ? rand(2.2, 3.4) : rand(1.3, 2.2), drag: kind === 'juntai' ? 1.5 : 1.9, fall: kind === 'juntai' ? 9 : 6, colour: i % 4 ? one : two, twinkle: Math.random() < .3, dot: rand(1.1, 1.9) * Math.sqrt(size) });
        }
    };
    /** Roket naik dari kaki langit dan meletup di ketinggian y. */
    const launch = (x, y, size, time = rand(.9, 1.25), kind = undefined) => shells.push({ x: x + rand(-5, 5), y: 88, to: y, aim: x, size, age: 0, time, kind });

    const pace = (dt, wide) => {
        const now = moment();
        // Tepat pada saat sifar, seluruh langit meletup serentak tanpa menunggu roket naik.
        if (now === 'done' && past === 'last') {
            [[.5, 24, 2.4], [.15, 36, 1.8], [.85, 36, 1.8]].forEach(([x, y, size]) => burst(x * wide, y, size, 'bulat'));
            next = .1;
        }
        past = now;
        next -= dt;
        if (next > 0) return;
        if (now === 'done') {
            // Tiga roket sampai serentak, jadi dewan melihat satu kilauan dan bukan tiga kelipan.
            [[.06, .26, 'juntai'], [.36, .64, 'bulat'], [.74, .94, 'juntai']].forEach(([from, to, kind]) => launch(rand(from, to) * wide, rand(12, kind === 'bulat' ? 24 : 50), rand(1.4, 2), 1, Math.random() < .25 ? 'gelang' : kind));
            next = .85;
            return;
        }
        // Kiri dan kanan bergilir, kerana gambar besar menutup bahagian tengah.
        side = 1 - side;
        const x = (side ? rand(.76, .95) : rand(.05, .24)) * wide;
        // Bahagian kiri atas milik nama majlis, jadi letupan di kiri lebih rendah.
        launch(x, now === 'last' || side ? rand(13, 38) : rand(36, 56), now === 'last' ? rand(1.05, 1.4) : rand(.7, 1.15));
        next = now === 'last' ? 1 : rand(.9, 1.9);
    };

    loop(canvas, move, (pen, dt, wide, still) => {
        if (still) {
            [sparks, shells, halos] = [[], [], []];
            [[.13, 46, 1.1, 'bulat'], [.88, 20, 1.2, 'juntai'], [.27, 14, .6, 'gelang'], [.76, 46, .7, 'bulat']].forEach(([x, y, size, kind]) => burst(x * wide, y, size, kind));
            for (let i = 0; i < 18; i++) advance(.04);
        } else {
            pace(dt, wide);
            advance(dt);
        }
        pen.globalCompositeOperation = 'lighter';
        halos.forEach((halo) => {
            const fade = Math.min(1, halo.age * 5) * Math.max(0, 1 - halo.age / 1.3);
            pen.globalAlpha = fade * .3;
            pen.drawImage(glow(halo.colour), halo.x - halo.size, halo.y - halo.size, halo.size * 2, halo.size * 2);
        });
        shells.forEach((shell) => {
            const up = Math.min(1, shell.age / shell.time);
            for (let i = 0; i < 7; i++) {
                const at = 1 - (1 - Math.max(0, up - i * .022)) ** 2;
                pen.globalAlpha = (1 - i / 7) * .8;
                const size = 1.5 - i * .15;
                pen.drawImage(glow('#ffd36b'), shell.x + (shell.aim - shell.x) * at - size / 2, 88 + (shell.to - 88) * at - size / 2, size, size);
            }
        });
        pen.lineCap = 'round';
        sparks.forEach((spark) => {
            const left = 1 - spark.age / spark.life;
            const shine = left ** 1.3 * (spark.twinkle && left < .5 ? .55 + .45 * Math.sin(spark.age * 14) : 1);
            pen.globalAlpha = shine * .75;
            pen.strokeStyle = spark.colour;
            pen.lineWidth = .16 * spark.dot;
            pen.beginPath();
            pen.moveTo(spark.x - spark.vx * .09, spark.y - spark.vy * .09);
            pen.lineTo(spark.x, spark.y);
            pen.stroke();
            pen.globalAlpha = shine;
            pen.drawImage(glow(spark.colour), spark.x - spark.dot, spark.y - spark.dot, spark.dot * 2, spark.dot * 2);
        });
        pen.globalAlpha = 1;
    });

    function advance(dt) {
        shells = shells.filter((shell) => {
            shell.age += dt;
            if (shell.age < shell.time) return true;
            burst(shell.aim, shell.to, shell.size, shell.kind);
            return false;
        });
        halos = halos.filter((halo) => (halo.age += dt) < 1.3);
        sparks = sparks.filter((spark) => {
            spark.age += dt;
            const slow = Math.exp(-spark.drag * dt);
            spark.vx *= slow;
            spark.vy = spark.vy * slow + spark.fall * dt;
            spark.x += spark.vx * dt;
            spark.y += spark.vy * dt;
            return spark.age < spark.life;
        });
    }

    return {
        /** Sambutan apabila gambar tiba di tengah: satu letupan di setiap sisi, dan lebih besar bagi gambar baharu. */
        greet(fresh) {
            if (! move()) return;
            const wide = canvas.width / canvas.height * 100;
            launch(wide * .14, rand(38, 50), fresh ? 1.5 : 1);
            launch(wide * .86, rand(18, 30), fresh ? 1.5 : 1);
            next = 1.6;
        },
    };
};

const PAPER = ['#ffcf3f', '#ff5a4f', '#36b6ff', '#ffffff', '#4fd68b', '#ff8ac2'];

/** Konfeti dan kilat kamera kecil dalam kalangan penonton. */
export const stadium = (canvas, { move, moment }) => {
    let papers = [];
    let flashes = [];
    let next = 0;
    let wait = 0;
    const drop = (x, y, vx, vy) => papers.length < 420 && papers.push({ x, y, vx, vy, turn: rand(0, TAU), spin: rand(-5, 5), roll: rand(0, TAU), size: rand(.9, 1.8), colour: pick(PAPER) });
    const pop = (count) => {
        const wide = canvas.width / canvas.height * 100;
        for (let i = 0; i < count; i++) {
            const right = i % 2;
            drop(right ? wide + 1 : -1, rand(58, 66), (right ? -1 : 1) * rand(18, 78), -rand(38, 92));
        }
    };

    loop(canvas, move, (pen, dt, wide, still) => {
        const party = ['last', 'done'].includes(moment());
        if (still) {
            papers = Array.from({ length: 46 }, (_, i) => ({ x: (i * 61.8 % 100) / 100 * wide, y: i * 37.7 % 70, turn: i, roll: i * 1.7, size: .7 + i % 5 * .16, colour: PAPER[i % PAPER.length] }));
            flashes = Array.from({ length: 9 }, (_, i) => ({ x: (i * 38.2 % 100) / 100 * wide, y: 47 + i * 5 % 13, age: .15, size: 2 }));
        } else {
            next -= dt;
            if (next <= 0) { drop(rand(0, wide), -2, rand(-2, 2), rand(5, 9)); next = party ? .02 : .22; }
            wait -= dt;
            if (wait <= 0) { flashes.push({ x: rand(0, wide), y: rand(46, 60), age: 0, size: rand(1.6, 3.2) }); wait = rand(.25, .6); }
            flashes = flashes.filter((flash) => (flash.age += dt) < .7);
            papers = papers.filter((paper) => {
                const slow = Math.exp(-1.5 * dt);
                paper.vx *= slow;
                paper.vy = paper.vy > 9 ? 9 : paper.vy * (paper.vy < 0 ? slow : 1) + 26 * dt;
                paper.x += (paper.vx + Math.sin(paper.roll) * 3) * dt;
                paper.y += paper.vy * dt;
                paper.turn += paper.spin * dt;
                paper.roll += 4 * dt;
                return paper.y < 104;
            });
        }
        flashes.forEach((flash) => {
            pen.globalAlpha = Math.min(1, flash.age * 7) * Math.max(0, 1 - flash.age / .7);
            pen.drawImage(glow('#dff1ff'), flash.x - flash.size, flash.y - flash.size, flash.size * 2, flash.size * 2);
        });
        pen.globalAlpha = 1;
        papers.forEach((paper) => {
            pen.save();
            pen.translate(paper.x, paper.y);
            pen.rotate(paper.turn);
            pen.scale(1, Math.cos(paper.roll));
            pen.fillStyle = paper.colour;
            pen.fillRect(-paper.size / 2, -paper.size / 3.4, paper.size, paper.size / 1.7);
            pen.restore();
        });
    });

    return { greet(fresh) { if (move()) pop(fresh ? 190 : 70); } };
};
