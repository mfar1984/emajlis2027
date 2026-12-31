import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import adegan from './adegan';
import album from './album';
import cabutan from './cabutan';
import camera from './camera';
import { drape } from './drape';
import kamera from './kamera';
import kongsi from './kamera/kongsi';
import ringkasan from './ringkasan';
import hiasan from './hiasan';
import papan from './papan';
import { buybar, copy, counter, gather, help, jemputan, kad, keluarga, navbar, offer, order, qrkod, queue, rsvp, shop, stage, thread, voice } from './widgets';
import studio from './studio';
import tempat from './tempat';
import { watchIdle } from './admin/idle';
import { tetamu } from './tetamu';
import { liveOnView, playOnView, riseOnView } from './motion';

Alpine.plugin(collapse);
Object.entries({ adegan, album, buybar, cabutan, camera, copy, counter, drape, gather, help, hiasan, jemputan, kad, kamera, keluarga, kongsi, navbar, offer, order, papan, qrkod, queue, ringkasan, rsvp, shop, stage, staf: () => ({ init: watchIdle }), studio, tempat, tetamu, thread, voice }).forEach(([name, data]) => Alpine.data(name, data));

riseOnView();
playOnView();
liveOnView();
Alpine.start();
