document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy]');

    if (!button) {
        return;
    }

    const selector = button.dataset.copy;
    const target = selector ? document.querySelector(selector) : null;
    const value = target?.value ?? target?.textContent ?? button.dataset.copyValue;

    if (!value) {
        return;
    }

    try {
        await navigator.clipboard.writeText(value.trim());

        const original = button.dataset.originalLabel ?? button.textContent;
        button.dataset.originalLabel = original;
        button.textContent = 'Copied';
        button.classList.add('text-emerald-300');

        window.setTimeout(() => {
            button.textContent = original;
            button.classList.remove('text-emerald-300');
        }, 1600);
    } catch {
        // Clipboard access can be denied; the value stays selectable in the input.
    }
});
