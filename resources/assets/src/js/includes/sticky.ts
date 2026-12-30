const metrics = new WeakMap<HTMLElement, {reclaim: number; offset: number}>();
const gaps = new WeakMap<HTMLElement, {$before: Element | null; gap: number}>();
const items = new Set<HTMLElement>();
let bound = false;
let wasKeyboardOpen = false;
let resizeTimeout = 0;

// Taller than any browser toolbar, shorter than any on-screen keyboard.
const KEYBOARD_MIN_HEIGHT = 150;

// Measures how much height the element reclaims when it collapses (the `.sticky` styling) and its
// document offset, both read in the expanded state with transitions suppressed so the values are exact.
const measure = ($el: HTMLElement): void => {
    if ($el.dataset.sticky === 'bottom') {
        gaps.delete($el);
        return;
    }

    const wasSticky = $el.classList.contains('sticky');
    const transition = $el.style.transition;

    $el.style.transition = 'none';
    $el.classList.remove('sticky');

    const expanded = $el.offsetHeight;
    const offset = $el.getBoundingClientRect().top + window.scrollY;

    $el.classList.add('sticky');

    const collapsed = $el.offsetHeight;

    $el.classList.toggle('sticky', wasSticky);
    $el.style.transition = transition;

    metrics.set($el, {reclaim: Math.max(0, expanded - collapsed), offset});
};

const hasBox = ($el: Element): boolean => $el.getClientRects().length > 0;

const getElementBefore = ($el: HTMLElement): Element | null => {
    let $before = $el.previousElementSibling;

    while ($before && !hasBox($before)) {
        $before = $before.previousElementSibling;
    }

    return $before;
};

// Compared with the content above it and never with `window.innerHeight`: iOS resizes the viewport while its toolbar
// collapses, and the two disagree for as long as that takes.
const isStuckToBottom = ($el: HTMLElement): boolean => {
    const $before = getElementBefore($el);

    const getGap = (): number => $el.getBoundingClientRect().top
        - ($before?.getBoundingClientRect().bottom ?? $el.parentElement?.getBoundingClientRect().top ?? 0);

    let natural = gaps.get($el);

    if (!natural || natural.$before !== $before) {
        const position = $el.style.position;

        $el.style.position = 'static';
        natural = {$before, gap: getGap()};
        $el.style.position = position;

        gaps.set($el, natural);
    }

    return getGap() < natural.gap - 1;
};

const update = (): void => {
    const viewport = window.innerHeight;
    const maxScroll = document.documentElement.scrollHeight - viewport;

    items.forEach(($el) => {
        if (!$el.isConnected) {
            items.delete($el);
            return;
        }

        if ($el.dataset.sticky === 'bottom') {
            if (hasBox($el)) {
                $el.classList.toggle('sticky', isStuckToBottom($el));
            }

            return;
        }

        const rect = $el.getBoundingClientRect();

        // Only collapse when the page can still be scrolled to the stick point after the header
        // reclaims its height — otherwise collapsing would shorten the page below that point and flicker.
        const {reclaim, offset} = metrics.get($el) ?? {reclaim: 0, offset: 0};
        const stuck = $el.classList.contains('sticky');
        const hasRoom = maxScroll + (stuck ? reclaim : 0) - reclaim >= offset;

        $el.classList.toggle('sticky', hasRoom && rect.top <= 0);
    });
};

const remeasure = (): void => {
    items.forEach(($el) => $el.isConnected && measure($el));
    update();
};

// A resize fires continuously through a drag, and running `update()` on each one collapses and expands
// the element as the wrapped content changes the page height under it — a .2s transition replayed for
// the whole drag. Both the measurement and the state are therefore deferred to the end of it.
const onResize = (): void => {
    window.clearTimeout(resizeTimeout);
    resizeTimeout = window.setTimeout(remeasure, 150);
};

// iOS lifts a bottom bar above the keyboard, where it covers the field being typed in.
const onViewportResize = (): void => {
    const {height, scale} = window.visualViewport!;
    const $root = document.documentElement;
    const isOpen = $root.clientHeight - height * scale > KEYBOARD_MIN_HEIGHT;

    if ($root.toggleAttribute('data-keyboard', isOpen) !== wasKeyboardOpen) {
        wasKeyboardOpen = isOpen;
        update();
    }
};

const updateWithoutTransition = (): void => {
    const transitions = [...items].map(($el): [HTMLElement, string] => [$el, $el.style.transition]);

    transitions.forEach(([$el]) => $el.style.transition = 'none');
    update();
    transitions.forEach(([$el, transition]) => {
        $el.getBoundingClientRect();
        $el.style.transition = transition;
    });
};

// A jump the page makes for a swap is not the user scrolling: the header takes its state at once.
export const jump = ($target: Element): void => {
    $target.scrollIntoView(true);
    updateWithoutTransition();
};

export const jumpTo = (top: number): void => {
    window.scrollTo({top, behavior: 'instant'});
    updateWithoutTransition();
};

export default ($el: HTMLElement): void => {
    items.add($el);
    measure($el);

    if (!bound) {
        document.addEventListener('scroll', update, {passive: true});
        window.addEventListener('resize', onResize);
        window.visualViewport?.addEventListener('resize', onViewportResize);

        // An element a `:has()` rule reveals fires no event of its own, and a `ResizeObserver` reports no box
        // for one that had none when `observe()` was called — so the change that flips the rule is the signal.
        document.addEventListener('change', update);
        bound = true;
    }

    // Apply the initial state with the transition suppressed, so a page that loads already scrolled
    // doesn't animate the collapse on load; the reflow commits it before transitions are restored.
    updateWithoutTransition();
};
