/**
 * A button with `data-copy` (a selector) copies that input's value or element's text, showing a check and
 * `data-copy-success` as its name for a moment. Without the clipboard (an insecure origin) the text is selected.
 */
export default ($button: HTMLElement): void => {
    const $icon = $button.querySelector<HTMLElement>('.fas');
    const icon = $icon?.className ?? '';
    const label = $button.getAttribute('aria-label') ?? '';
    let timeout: ReturnType<typeof setTimeout> | undefined;

    $button.addEventListener('click', async () => {
        const $source = document.querySelector<HTMLElement>($button.dataset.copy ?? '');

        if (!$source) {
            return;
        }

        const isInput = $source instanceof HTMLInputElement || $source instanceof HTMLTextAreaElement;

        try {
            await navigator.clipboard.writeText((isInput ? $source.value : $source.textContent ?? '').trim());
        } catch {
            if (isInput) {
                $source.select();
            } else {
                window.getSelection()?.selectAllChildren($source);
            }

            return;
        }

        // The tooltip `tooltips.ts` made of the title follows the button while it is shown, and is shown again later.
        const $tooltip = $button.nextElementSibling?.querySelector<HTMLElement>('.tooltip-inner');
        const success = $button.dataset.copySuccess ?? label;

        $icon?.setAttribute('class', 'fas fa-check');
        $button.setAttribute('aria-label', success);

        if ($tooltip) {
            $tooltip.textContent = success;
        }

        clearTimeout(timeout);

        timeout = setTimeout(() => {
            $icon?.setAttribute('class', icon);
            $button.setAttribute('aria-label', label);

            if ($tooltip) {
                $tooltip.textContent = label;
            }
        }, 2000);
    });
};
