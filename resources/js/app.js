import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import camera from './camera';
import { drape } from './drape';
import { buybar, copy, counter, gather, help, jemputan, kad, keluarga, navbar, offer, order, queue, rsvp, shop, stage, sunting, tetamu, thread, voice } from './widgets';
import { liveOnView, playOnView, riseOnView } from './motion';

Alpine.plugin(collapse);
Object.entries({ buybar, camera, copy, counter, drape, gather, help, jemputan, kad, keluarga, navbar, offer, order, queue, rsvp, shop, stage, sunting, tetamu, thread, voice }).forEach(([name, data]) => Alpine.data(name, data));

riseOnView();
playOnView();
liveOnView();
Alpine.start();
