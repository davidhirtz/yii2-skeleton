import {afterEach, describe, expect, it, vi} from 'vitest';
import copy from '../../../src/js/includes/copy';

const render = () => {
    document.body.innerHTML = '<pre id="url"> https://www.example.com/mcp </pre>'
        + '<button data-copy="#url" data-copy-success="Copied"><div class="icon-text"><i></i><div>Copy</div></div></button>';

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

    it('copies the text and shows the success label for a moment', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        vi.stubGlobal('navigator', {clipboard: {writeText}});

        const $button = render();
        $button.click();
        await settle();

        expect(writeText).toHaveBeenCalledWith('https://www.example.com/mcp');
        expect($button.textContent).toBe('Copied');

        vi.useFakeTimers();
        $button.click();
        await vi.advanceTimersByTimeAsync(2000);

        expect($button.textContent).toBe('Copy');
    });

    it('selects the text when the clipboard refuses', async () => {
        vi.stubGlobal('navigator', {clipboard: {writeText: vi.fn().mockRejectedValue(new Error('denied'))}});

        const $button = render();
        $button.click();
        await settle();

        expect(window.getSelection()?.toString().trim()).toBe('https://www.example.com/mcp');
        expect($button.textContent).toBe('Copy');
    });
});
