// Accessibility panel (partials/a11y.blade.php): text size 100–150 %, background theme, link
// underlines. Saved in this browser (localStorage "a11y"); partials/a11y-init.blade.php applies
// it before the first paint. Display only, nothing is sent to the server.
import { setSpeech, speechSupported } from './speech';

const KEY = 'a11y';
const SIZES = [100, 112.5, 125, 137.5, 150];
const THEMES = ['', 'white', 'cream', 'dark'];

const root = document.documentElement;

function read() {
    try {
        const s = JSON.parse(localStorage.getItem(KEY) || '{}');
        return {
            size: Number.isInteger(s.size) && s.size >= 0 && s.size < SIZES.length ? s.size : 0,
            theme: THEMES.includes(s.theme) ? s.theme : '',
            links: s.links === true,
            speech: s.speech === true,
        };
    } catch {
        return { size: 0, theme: '', links: false, speech: false };
    }
}

function save(s) {
    try {
        if (s.size === 0 && s.theme === '' && !s.links && !s.speech) localStorage.removeItem(KEY);
        else localStorage.setItem(KEY, JSON.stringify(s));
    } catch {
        // storage unavailable: settings apply to this page only
    }
}

function apply(s, widget) {
    if (s.size > 0) root.dataset.textSize = String(s.size);
    else delete root.dataset.textSize;
    if (s.theme) root.dataset.theme = s.theme;
    else delete root.dataset.theme;
    if (s.links) root.dataset.links = 'underline';
    else delete root.dataset.links;

    widget.querySelector('[data-a11y-size-value]').textContent = `${SIZES[s.size]}%`;
    widget.querySelector('[data-a11y-size="-1"]').disabled = s.size === 0;
    widget.querySelector('[data-a11y-size="1"]').disabled = s.size === SIZES.length - 1;
    widget.querySelectorAll('[data-a11y-theme]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.a11yTheme === s.theme)));
    widget.querySelector('[data-a11y-links]').checked = s.links;
    const speech = widget.querySelector('[data-a11y-speech]');
    if (speech) speech.checked = s.speech;
    setSpeech(s.speech);
}

export function initA11y(widget) {
    const panel = widget.querySelector('[data-a11y-panel]');
    const toggle = widget.querySelector('[data-a11y-toggle]');
    let state = read();

    const update = (change) => {
        state = { ...state, ...change };
        save(state);
        apply(state, widget);
    };

    const open = (show) => {
        panel.hidden = !show;
        toggle.setAttribute('aria-expanded', String(show));
        if (show) panel.querySelector('button, input')?.focus();
    };

    toggle.addEventListener('click', () => open(panel.hidden));
    widget.querySelector('[data-a11y-close]').addEventListener('click', () => {
        open(false);
        toggle.focus();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !panel.hidden) {
            open(false);
            toggle.focus();
        }
    });
    document.addEventListener('click', (e) => {
        if (!panel.hidden && !widget.contains(e.target)) open(false);
    });

    widget.querySelectorAll('[data-a11y-size]').forEach((b) =>
        b.addEventListener('click', () => {
            const size = Math.min(SIZES.length - 1, Math.max(0, state.size + Number(b.dataset.a11ySize)));
            update({ size });
        }),
    );
    widget.querySelectorAll('[data-a11y-theme]').forEach((b) =>
        b.addEventListener('click', () => update({ theme: b.dataset.a11yTheme })),
    );
    widget.querySelector('[data-a11y-links]').addEventListener('change', (e) => update({ links: e.target.checked }));
    const speech = widget.querySelector('[data-a11y-speech]');
    if (speechSupported) speech?.addEventListener('change', (e) => update({ speech: e.target.checked }));
    else speech?.closest('label')?.remove();
    widget.querySelector('[data-a11y-reset]').addEventListener('click', () => update({ size: 0, theme: '', links: false, speech: false }));

    apply(state, widget);
}
