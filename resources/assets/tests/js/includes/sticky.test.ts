import {beforeEach, describe, expect, it, vi} from 'vitest';
import sticky from '../../../src/js/includes/sticky';

const GAP = 32;
const BAR_HEIGHT = 72;

const visualViewport = Object.assign(new EventTarget(), {height: 700, scale: 1});
vi.stubGlobal('visualViewport', visualViewport);

let contentBottom = 0;
let viewportBottom = 0;

const setBox = ($el: HTMLElement, getTop: () => number, height: number, isVisible = () => true) => {
    $el.getBoundingClientRect = () => new DOMRect(0, getTop(), 100, height);
    $el.getClientRects = () => (isVisible() ? [$el.getBoundingClientRect()] : []) as unknown as DOMRectList;
};

const render = (isVisible = () => true) => {
    document.body.innerHTML = '<form><div id="rows"></div><input type="hidden"><div id="bar" class="sticky" data-sticky="bottom"></div></form>';

    const $bar = document.getElementById('bar')!;
    setBox(document.querySelector('input')!, () => 0, 0, () => false);

    setBox(document.getElementById('rows')!, () => contentBottom - 100, 100);
    setBox($bar, () => {
        const natural = contentBottom + GAP;
        return $bar.style.position === 'static' ? natural : Math.min(natural, viewportBottom - BAR_HEIGHT);
    }, BAR_HEIGHT, isVisible);

    sticky($bar);
    return $bar;
};

const scroll = () => document.dispatchEvent(new Event('scroll'));

describe('sticky', () => {
    beforeEach(() => {
        contentBottom = 2000;
        viewportBottom = 700;
        vi.stubGlobal('innerHeight', 700);
    });

    it('keeps a stuck bar while the viewport height is ahead of the layout', () => {
        const $bar = render();

        [780, 700.4, 620].forEach((height) => {
            vi.stubGlobal('innerHeight', height);
            scroll();
            expect($bar.classList.contains('sticky')).toBe(true);
        });
    });

    it('releases the bar where the form ends and takes it back', () => {
        const $bar = render();

        contentBottom = 500;
        scroll();
        expect($bar.classList.contains('sticky')).toBe(false);

        contentBottom = 900;
        scroll();
        expect($bar.classList.contains('sticky')).toBe(true);
    });

    it('leaves a hidden bar alone until it is shown', () => {
        let isVisible = false;
        contentBottom = 500;
        const $bar = render(() => isVisible);

        expect($bar.classList.contains('sticky')).toBe(true);

        isVisible = true;
        document.dispatchEvent(new Event('change'));
        expect($bar.classList.contains('sticky')).toBe(false);
    });

    it('marks an open keyboard, but neither a toolbar nor a pinch zoom', () => {
        Object.defineProperty(document.documentElement, 'clientHeight', {value: 700, configurable: true});
        render();

        [[400, 1, true], [620, 1, false], [350, 2, false], [200, 2, true], [700, 1, false]].forEach(([height, scale, isOpen]) => {
            Object.assign(visualViewport, {height, scale});
            visualViewport.dispatchEvent(new Event('resize'));
            expect(document.documentElement.hasAttribute('data-keyboard')).toBe(isOpen);
        });
    });

    it('leaves no inline position behind', () => {
        expect(render().style.position).toBe('');
    });
});
