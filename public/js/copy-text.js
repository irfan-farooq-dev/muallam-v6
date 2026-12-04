/**
 * copyText(text): copies text to the clipboard and resolves to true when it worked.
 * navigator.clipboard exists only on HTTPS pages (and localhost), so plain-HTTP sites such as
 * muallam-v6.test fall back to the older copy command, and as a last resort show the text to copy by hand.
 */
window.copyText = async function (text) {
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
            return true;
        }
    } catch (error) {
        // Blocked by the browser: try the fallback below.
    }

    const field = Object.assign(document.createElement('textarea'), { value: text });
    field.setAttribute('readonly', '');
    field.style.position = 'fixed';
    field.style.opacity = '0';
    document.body.appendChild(field);
    field.select();
    let worked = false;
    try {
        worked = document.execCommand('copy');
    } catch (error) {
        worked = false;
    }
    field.remove();

    if (!worked) {
        window.showCopyDialog ? window.showCopyDialog(text) : window.prompt('Copy this:', text);
    }

    return worked;
};
