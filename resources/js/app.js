import { initInstitutionPicker } from './institution-picker';
import { initResendTimer } from './resend-timer';
import { initScimForm } from './scim-form';
import { initFormValidation } from './form-validation';
import { initDateInput } from './date-input';
import { initA11y } from './a11y';
import { initPrint } from './print';
import { initTotpQr } from './totp-qr';

document.querySelectorAll('[data-a11y]').forEach(initA11y);
document.querySelectorAll('input[type="date"]').forEach(initDateInput);
document.querySelectorAll('[data-institution-picker]').forEach(initInstitutionPicker);
document.querySelectorAll('[data-resend]').forEach(initResendTimer);
document.querySelectorAll('[data-scim-form]').forEach(initScimForm);
document.querySelectorAll('[data-print]').forEach(initPrint);
document.querySelectorAll('form').forEach(initFormValidation);
document.querySelectorAll('form[data-confirm]').forEach((f) =>
    f.addEventListener('submit', (e) => {
        if (!window.confirm(f.dataset.confirm)) e.preventDefault();
    }),
);
document.querySelectorAll('canvas[data-totp-qr]').forEach(initTotpQr);

// The page editor is large: load it only on admin page forms.
const pageEditor = document.querySelector('textarea[data-editor]');
if (pageEditor) {
    import('./page-editor').then(({ initPageEditor }) => initPageEditor(pageEditor));
}

// Contact form captcha (self-hosted proof of work): loaded only where the widget is.
if (document.querySelector('altcha-widget')) {
    import('./captcha');
}
