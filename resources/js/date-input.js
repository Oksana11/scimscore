// European date fields (DD.MM.YYYY) with a typing mask, on top of native <input type="date">.
// The native input keeps the name and posts ISO YYYY-MM-DD, so the server is unchanged;
// it stays in the page (visually hidden) to open the browser's calendar from the button.

const ISO = /^(\d{4})-(\d{2})-(\d{2})$/;

const toEu = (iso) => {
    const m = ISO.exec(iso || '');
    return m ? `${m[3]}.${m[2]}.${m[1]}` : '';
};

// "30.11.2026" → "2026-11-30" if it is a real calendar date, else null.
const toIso = (eu) => {
    const m = /^(\d{2})\.(\d{2})\.(\d{4})$/.exec(eu);
    if (!m) return null;
    const [d, mo, y] = [Number(m[1]), Number(m[2]), Number(m[3])];
    const date = new Date(Date.UTC(y, mo - 1, d));
    if (y < 1900 || date.getUTCFullYear() !== y || date.getUTCMonth() !== mo - 1 || date.getUTCDate() !== d) return null;
    return `${m[3]}-${m[2]}-${m[1]}`;
};

// Digits typed so far → "DD.MM.YYYY" with dots inserted automatically.
const mask = (value) => {
    const digits = value.replace(/\D/g, '').slice(0, 8);
    return [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4)].filter(Boolean).join('.');
};

const SVG = 'http://www.w3.org/2000/svg';
const ICON_PATH = 'M5.75 2a.75.75 0 0 1 .75.75V4h7V2.75a.75.75 0 0 1 1.5 0V4h.25A2.75 2.75 0 0 1 18 6.75v8.5A2.75 2.75 0 0 1 15.25 18H4.75A2.75 2.75 0 0 1 2 15.25v-8.5A2.75 2.75 0 0 1 4.75 4H5V2.75A.75.75 0 0 1 5.75 2Zm-1 5.5c-.69 0-1.25.56-1.25 1.25v6.5c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25v-6.5c0-.69-.56-1.25-1.25-1.25H4.75Z';

const calendarIcon = () => {
    const svg = document.createElementNS(SVG, 'svg');
    svg.setAttribute('viewBox', '0 0 20 20');
    svg.setAttribute('fill', 'currentColor');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('class', 'size-5');
    const path = document.createElementNS(SVG, 'path');
    path.setAttribute('fill-rule', 'evenodd');
    path.setAttribute('clip-rule', 'evenodd');
    path.setAttribute('d', ICON_PATH);
    svg.append(path);
    return svg;
};

export function initDateInput(native) {
    const min = native.min;
    const max = native.max;

    const wrap = document.createElement('span');
    wrap.className = 'relative block';
    wrap.dataset.dateWrap = '';

    const text = document.createElement('input');
    text.type = 'text';
    text.className = `${native.className} pr-11`;
    text.id = native.id;
    text.placeholder = 'DD.MM.YYYY';
    text.inputMode = 'numeric';
    text.autocomplete = 'off';
    text.maxLength = 10;
    text.required = native.required;
    text.dataset.dateDisplay = '';
    text.value = toEu(native.value);
    if (native.getAttribute('aria-label')) text.setAttribute('aria-label', native.getAttribute('aria-label'));

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'absolute top-0 right-0 flex h-full w-11 items-center justify-center text-slate-500 hover:text-brand';
    button.setAttribute('aria-label', 'Open calendar');
    button.append(calendarIcon());

    native.removeAttribute('id');
    native.tabIndex = -1;
    native.setAttribute('aria-hidden', 'true');
    native.dataset.dateNative = '';
    native.className = 'pointer-events-none absolute bottom-0 left-0 size-px opacity-0';

    native.replaceWith(wrap);
    wrap.append(text, button, native);

    const check = () => {
        const value = text.value;
        let message = '';
        let iso = '';
        if (value !== '') {
            iso = toIso(value);
            if (!iso) message = 'Enter the date as DD.MM.YYYY.';
            else if (max && iso > max) message = `The date can't be after ${toEu(max)}.`;
            else if (min && iso < min) message = `The date can't be before ${toEu(min)}.`;
            if (message) iso = '';
        }
        // Report the format only once the date is complete, not while typing.
        text.setCustomValidity(message && (value.length === 10 || document.activeElement !== text) ? message : '');
        if (native.value !== iso) {
            native.value = iso;
            native.dispatchEvent(new Event('change', { bubbles: true }));
        }
    };

    text.addEventListener('input', () => {
        const masked = mask(text.value);
        if (masked !== text.value) text.value = masked;
        check();
    });
    text.addEventListener('blur', () => {
        check();
        text.dispatchEvent(new Event('change', { bubbles: true }));
    });

    // Picked in the calendar → show it in the text field.
    native.addEventListener('change', () => {
        const eu = toEu(native.value);
        if (eu && eu !== text.value) {
            text.value = eu;
            text.setCustomValidity('');
            text.dispatchEvent(new Event('input', { bubbles: true }));
        }
    });

    button.addEventListener('click', () => {
        if (min) native.min = min;
        if (max) native.max = max;
        try {
            native.showPicker();
        } catch {
            text.focus();
        }
    });

    // The native input keeps no constraints of its own: the text field reports them.
    native.removeAttribute('min');
    native.removeAttribute('max');
    native.required = false;
}
