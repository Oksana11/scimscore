// "Read aloud" (accessibility panel): the browser's own speech synthesis, nothing leaves the
// device. When on: a speaker button on every questionnaire item reads the item, its description
// and the answer options; choosing an answer reads it back; clicking text reads that text.
const supported = 'speechSynthesis' in window && 'SpeechSynthesisUtterance' in window;
let enabled = false;
let current = null;

const clean = (text) => text.replace(/\*/g, '').replace(/\s+/g, ' ').replace(/\s+([.,:])/g, '$1').replace(/\.{2,}/g, '.').trim();

// "3: Dresses with…" → "Score 3. Dresses with…"
const option = (label) => (label ?? '').trim().replace(/^(\d+):\s*/, 'Score $1. ');

function voice() {
    const voices = window.speechSynthesis.getVoices();
    return voices.find((v) => v.lang === 'en-GB') ?? voices.find((v) => v.lang?.startsWith('en')) ?? null;
}

export function speak(text, button = null) {
    if (!supported) return;
    const synth = window.speechSynthesis;
    const again = current && current.button === button && button !== null && synth.speaking;
    synth.cancel();
    current?.button?.setAttribute('aria-pressed', 'false');
    current = null;
    if (again || !text) return; // second click on the same button stops

    const u = new SpeechSynthesisUtterance(clean(text));
    u.lang = 'en-GB';
    u.rate = 0.95;
    const v = voice();
    if (v) u.voice = v;
    u.onend = u.onerror = () => {
        button?.setAttribute('aria-pressed', 'false');
        if (current?.utterance === u) current = null;
    };
    current = { utterance: u, button };
    button?.setAttribute('aria-pressed', 'true');
    synth.speak(u);
}

export function stop() {
    if (supported) window.speechSynthesis.cancel();
    current?.button?.setAttribute('aria-pressed', 'false');
    current = null;
}

// Text of a questionnaire item: number and title, description, then the options.
function itemText(fieldset) {
    const parts = [];
    if (fieldset.matches('[data-transfer]')) {
        parts.push(fieldset.querySelector('legend')?.textContent ?? '');
        fieldset.querySelectorAll(':scope > p').forEach((p) => parts.push(p.textContent));
        fieldset.querySelectorAll('[data-transfer-type]').forEach((r) => parts.push(`Option: ${r.closest('label')?.textContent ?? ''}.`));
        const panel = [...fieldset.querySelectorAll('[data-transfer-panel]')].find((p) => !p.hidden);
        if (panel) {
            parts.push('Activities:');
            panel.querySelectorAll('tbody tr td:first-child').forEach((td) => parts.push(`${td.textContent}.`));
        }
        return parts.join(' ');
    }
    const group = fieldset.closest('[data-scim-group]');
    if (group) {
        parts.push(`${group.querySelector('[data-scim-group-title]')?.textContent ?? ''}.`);
        const about = group.querySelector('[data-scim-group-title] ~ p');
        if (about) parts.push(`${about.textContent}.`);
    }
    parts.push(`${fieldset.querySelector('legend')?.textContent ?? ''}.`);
    fieldset.querySelectorAll(':scope > p:not(.field-error)').forEach((p) => parts.push(p.textContent));
    fieldset.querySelectorAll('input[type="radio"]').forEach((r) => {
        parts.push(`${option(r.closest('label')?.textContent)}.`);
    });
    return parts.join(' ');
}

function addItemButtons() {
    document.querySelectorAll('[data-scim-item]').forEach((fieldset) => {
        if (fieldset.querySelector(':scope > [data-speak-item]')) return;
        const b = document.createElement('button');
        b.type = 'button';
        b.dataset.speakItem = '';
        b.className = 'mb-2 inline-flex items-center gap-1 rounded-lg border border-line bg-white px-2.5 py-1 text-sm font-semibold text-brand hover:bg-slate-50 aria-pressed:border-brand';
        b.setAttribute('aria-pressed', 'false');
        b.setAttribute('aria-label', 'Read this item aloud');
        b.textContent = '🔊 Read';
        const anchor = fieldset.matches('[data-transfer]') ? fieldset.querySelector(':scope > div') : fieldset.querySelector('legend');
        anchor?.after(b);
        b.addEventListener('click', () => speak(itemText(fieldset), b));
    });
}

function removeItemButtons() {
    document.querySelectorAll('[data-speak-item]').forEach((b) => b.remove());
}

const READABLE = 'h1, h2, h3, h4, p, li, td, th, dt, dd, legend, label, blockquote';

function onClick(e) {
    if (!enabled) return;
    const t = e.target;
    if (!(t instanceof Element) || t.closest('[data-a11y], [data-speak-item], input, select, textarea, a, button')) return;
    if (t.closest('label')?.querySelector('input[type="radio"], input[type="checkbox"]')) return; // read on change
    const el = t.closest(READABLE);
    if (el) speak(el.textContent);
}

function onChange(e) {
    if (!enabled) return;
    const r = e.target;
    if (r instanceof HTMLInputElement && r.type === 'radio' && r.checked && r.closest('[data-scim-item]')) {
        speak(`Selected. ${option(r.closest('label')?.textContent)}`);
    }
}

document.addEventListener('click', onClick);
document.addEventListener('change', onChange);
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') stop();
});

export function setSpeech(on) {
    enabled = supported && on;
    if (enabled) addItemButtons();
    else {
        removeItemButtons();
        stop();
    }
}

export const speechSupported = supported;
