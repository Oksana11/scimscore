// ALTCHA widget, strict-CSP build: styles from our bundle, SHA worker served from /build.
import 'altcha/external';
import 'altcha/altcha.css';
// Inline (blob) worker: inherits the page's COEP, so it works whatever headers static files get.
import ShaWorker from 'altcha/workers/sha?worker&inline';

globalThis.$altcha.algorithms.set('SHA-256', () => new ShaWorker());
