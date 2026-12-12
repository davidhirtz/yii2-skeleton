/**
 * A button with `data-copy` (a selector) copies that element's text; `data-copy-success` replaces its label for a
 * moment. Without the clipboard (an insecure origin) the text is selected for the user to copy.
 */
export default ($button: HTMLElement): void => {
    $button.addEventListener('click', async () => {
        const $source = document.querySelector<HTMLElement>($button.dataset.copy ?? '');

        if (!$source) {
            return;
        }

        try {
            await navigator.clipboard.writeText($source.textContent?.trim() ?? '');
        } catch {
            const range = document.createRange();
            range.selectNodeContents($source);
            window.getSelection()?.removeAllRanges();
            window.getSelection()?.addRange(range);
            return;
        }

        const $label = $button.querySelector<HTMLElement>('.icon-text > :last-child') ?? $button;
        const label = $label.dataset.copyLabel ?? $label.textContent ?? '';

        $label.dataset.copyLabel = label;
        $label.textContent = $button.dataset.copySuccess ?? label;

        setTimeout(() => {
            $label.textContent = label;
            delete $label.dataset.copyLabel;
        }, 2000);
    });
};
