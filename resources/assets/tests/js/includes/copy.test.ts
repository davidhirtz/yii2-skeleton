import {afterEach, describe, expect, it, vi} from 'vitest';
import copy from '../../../src/js/includes/copy';

const render = () => {
    document.body.innerHTML = '<input id="url" value=" https://www.example.com/mcp " readonly>'
        + '<button data-copy="#url" data-copy-success="Copied" aria-label="Copy"><span class="fas fa-clipboard"></span></button>'
        + '<div class="tooltip"><div class="tooltip-inner">Copy</div></div>';

    const $button = document.querySelector('button')!;
    copy($button);

    return $button;
};

const settle = () => new Promise((resolve) => setTimeout(resolve));

describe('copy', () => {
    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    it('copies the value and shows a check for a moment', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        vi.stubGlobal('navigator', {clipboard: {writeText}});

        const $button = render();
        $button.click();
        await settle();

        expect(writeText).toHaveBeenCalledWith('https://www.example.com/mcp');
        expect($button.querySelector('span')!.className).toBe('fas fa-check');
        expect($button.getAttribute('aria-label')).toBe('Copied');
        expect(document.querySelector('.tooltip-inner')!.textContent).toBe('Copied');

        vi.useFakeTimers();
        $button.click();
        await vi.advanceTimersByTimeAsync(2000);

        expect($button.querySelector('span')!.className).toBe('fas fa-clipboard');
        expect($button.getAttribute('aria-label')).toBe('Copy');
        expect(document.querySelector('.tooltip-inner')!.textContent).toBe('Copy');
    });

    it('selects the value when the clipboard refuses', async () => {
        vi.stubGlobal('navigator', {clipboard: {writeText: vi.fn().mockRejectedValue(new Error('denied'))}});

        const $button = render();
        const $input = document.querySelector('input')!;
        $button.click();
        await settle();

        expect($input.selectionEnd! - $input.selectionStart!).toBe($input.value.length);
        expect($button.querySelector('span')!.className).toBe('fas fa-clipboard');
    });
});
