// ALTCHA widget, strict-CSP build: styles from our bundle, SHA worker served from /build.
import 'altcha/external';
import 'altcha/altcha.css';
import ShaWorker from 'altcha/workers/sha?worker';

globalThis.$altcha.algorithms.set('SHA-256', () => new ShaWorker());
