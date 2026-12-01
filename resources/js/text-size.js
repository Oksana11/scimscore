// Text size switcher: sets html[data-text-size] (CSS scales the root font size) and remembers it
// in this browser. partials/text-size-init.blade.php applies it before the page is drawn.
const KEY = 'text-size';
const SIZES = ['', 'lg', 'xl'];

const current = () => document.documentElement.dataset.textSize ?? '';

function apply(size) {
    if (size) document.documentElement.dataset.textSize = size;
    else delete document.documentElement.dataset.textSize;
    try {
        if (size) localStorage.setItem(KEY, size);
        else localStorage.removeItem(KEY);
    } catch {
        // storage unavailable: the size still applies to this page
    }
    document.querySelectorAll('[data-text-size-set]').forEach((b) => {
        b.setAttribute('aria-pressed', String(b.dataset.textSizeSet === size));
    });
}

export function initTextSize(group) {
    group.addEventListener('click', (e) => {
        const button = e.target.closest('[data-text-size-set]');
        if (button && SIZES.includes(button.dataset.textSizeSet)) apply(button.dataset.textSizeSet);
    });
    group.querySelectorAll('[data-text-size-set]').forEach((b) => {
        b.setAttribute('aria-pressed', String(b.dataset.textSizeSet === current()));
    });
}
