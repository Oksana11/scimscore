// Live progress, section subtotals and running total while filling in the SCIM questionnaire,
// the SCIM IV transfer checklist (item 10), and highlighting of unanswered items on submit.
// Display only: the server validates and recalculates everything.

const CONFIRM_SWITCH = 'Switching the SCIM version clears the answers entered on this page. Continue?';

function transferScore(map, count) {
    return map[Math.max(0, Math.min(map.length - 1, count))] ?? 0;
}

export function initScimForm(root) {
    const form = root.closest('form') ?? document;
    const answered = form.querySelector('[data-scim-answered]');
    const progress = form.querySelector('[data-scim-progress]');
    const totalEls = form.querySelectorAll('[data-scim-total]');
    const transfer = root.querySelector('[data-transfer]');
    const scoreMap = transfer ? JSON.parse(transfer.dataset.scoreMap || '[]') : [];

    const transferType = () => transfer?.querySelector('[data-transfer-type]:checked')?.value ?? null;

    const activePanel = () => {
        const type = transferType();
        return type ? transfer.querySelector(`[data-transfer-panel="${CSS.escape(type)}"]`) : null;
    };

    // Item 10 score: 0 until a patient type is chosen.
    const currentTransferScore = () => {
        const panel = activePanel();
        if (!panel) return 0;
        return transferScore(scoreMap, panel.querySelectorAll('[data-transfer-mark]:checked').length);
    };

    const showPanel = (reset) => {
        const type = transferType();
        transfer.querySelector('[data-transfer-badge]')?.toggleAttribute('hidden', type !== null);
        transfer.querySelectorAll('[data-transfer-panel]').forEach((panel) => {
            const active = panel.dataset.transferPanel === type;
            panel.hidden = !active;
            panel.querySelectorAll('[data-transfer-mark]').forEach((box) => {
                // Different patient types have different activities: changing the type clears the marks.
                if (reset) box.checked = false;
                box.disabled = !active;
            });
        });
    };

    const update = () => {
        let total = 0;
        let count = 0;
        root.querySelectorAll('[data-scim-section]').forEach((section) => {
            let sum = 0;
            section.querySelectorAll('input[type="radio"][name^="answers["]:checked').forEach((r) => {
                sum += parseInt(r.value, 10) || 0;
                count += 1;
            });
            if (transfer && section.contains(transfer)) {
                sum += currentTransferScore();
                if (transferType()) count += 1;
            }
            const out = section.querySelector('[data-section-sum]');
            if (out) out.textContent = String(sum);
            total += sum;
        });
        if (transfer) {
            const score = String(currentTransferScore());
            activePanel()?.querySelectorAll('[data-transfer-score]').forEach((el) => (el.textContent = score));
        }
        totalEls.forEach((el) => (el.textContent = String(total)));
        if (answered) answered.textContent = String(count);
        if (progress) progress.value = count;
    };

    const itemDone = (fieldset) =>
        fieldset.matches('[data-transfer]')
            ? transferType() !== null
            : fieldset.querySelector('input[type="radio"]:checked') !== null;

    const markItem = (fieldset, missing) => {
        let msg = fieldset.querySelector(':scope > [data-missing-error]');
        if (!missing) {
            msg?.remove();
            if (!fieldset.querySelector(':scope > .field-error')) fieldset.removeAttribute('aria-invalid');
            return;
        }
        fieldset.setAttribute('aria-invalid', 'true');
        if (!msg) {
            msg = document.createElement('p');
            msg.className = 'field-error';
            msg.dataset.missingError = '';
            msg.textContent = fieldset.matches('[data-transfer]') ? 'Choose a patient type.' : 'Please answer this item.';
            fieldset.append(msg);
        }
    };

    root.addEventListener('change', (e) => {
        if (e.target.matches?.('[data-transfer-type]')) showPanel(true);
        const fieldset = e.target.closest?.('[data-scim-item]');
        if (fieldset && itemDone(fieldset)) {
            markItem(fieldset, false);
            fieldset.querySelectorAll(':scope > .field-error').forEach((el) => el.remove());
            fieldset.removeAttribute('aria-invalid');
        }
        update();
    });

    // "Current" column header follows the assessment date (ISO value of the native date input).
    const date = form.querySelector('input[name="assessed_on"]');
    date?.addEventListener('change', () => {
        const d = date.value ? new Date(`${date.value}T00:00:00`) : null;
        const text = d && !Number.isNaN(d.getTime())
            ? d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
            : '';
        root.querySelectorAll('[data-transfer-date]').forEach((el) => (el.textContent = text));
    });

    // Completing needs every item; a draft can be saved with empty items.
    form.addEventListener?.('submit', (e) => {
        if (e.submitter?.hasAttribute('data-scim-draft')) return;
        const missing = [...root.querySelectorAll('[data-scim-item]')].filter((f) => !itemDone(f));
        root.querySelectorAll('[data-scim-item]').forEach((f) => markItem(f, missing.includes(f)));
        if (missing.length === 0) return;
        e.preventDefault();
        missing[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
        missing[0].querySelector('input:not([disabled])')?.focus({ preventScroll: true });
    });

    // Switching the version reloads the page without the current answers: ask first.
    document.querySelectorAll('[data-version-switch]').forEach((link) => {
        link.addEventListener('click', (e) => {
            const dirty = root.querySelector('input[type="radio"]:checked, [data-transfer-mark]:checked');
            if (dirty && !window.confirm(CONFIRM_SWITCH)) e.preventDefault();
        });
    });

    // Local development only (button rendered when APP_ENV=local): random answers.
    form.querySelector('[data-scim-demo]')?.addEventListener('click', () => {
        const names = new Set([...root.querySelectorAll('input[type="radio"]')].map((r) => r.name));
        names.forEach((name) => {
            const options = root.querySelectorAll(`input[type="radio"][name="${CSS.escape(name)}"]`);
            options[Math.floor(Math.random() * options.length)].checked = true;
        });
        if (transfer) {
            showPanel(true);
            activePanel()?.querySelectorAll('[data-transfer-mark]').forEach((box) => (box.checked = Math.random() < 0.5));
        }
        update();
    });

    if (transfer) showPanel(false);
    update();
}
