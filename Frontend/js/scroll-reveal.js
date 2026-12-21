// Share one observer across public, registration and staff entry points.
const targets = '[data-public-reveal], article, figure, .rlc-panel, [data-slot="card"], h1, h2, h3, p, main img, main dd';
const excluded = 'nav, dialog, [role="dialog"], [aria-live], [role="alert"], [role="status"], table, button, label, [data-flux-sidebar], .landing-hero__art, .landing-hero__copy, .sr-only';
const controls = 'input, select, textarea, button, [contenteditable], [role="button"], a[href]';

function startReveals() {
    if (!window.IntersectionObserver || !Element.prototype.animate || !window.matchMedia) return;
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const seen = new WeakSet();
    const active = new Map();
    const observer = new IntersectionObserver(entries => {
        const groups = new Map();
        for (const {target, isIntersecting} of entries) {
            if (!isIntersecting || !target.isConnected) continue;
            observer.unobserve(target);
            if (seen.has(target)) continue;
            seen.add(target);
            if (reduced.matches || target.matches(':focus-within') || target.querySelector(controls)) continue;
            const group = target.closest('section, main, form') || target.parentElement;
            const index = groups.get(group) || 0;
            groups.set(group, index + 1);
            const animation = target.animate([
                { opacity: 0, scale: '0.95', translate: '0 16px' },
                { opacity: 1, scale: '1', translate: '0 0' },
            ], {
                duration: 550, delay: Math.min(index, 3) * 130,
                easing: 'cubic-bezier(.22, 1, .36, 1)', fill: 'backwards',
            });
            active.set(target, animation);
            animation.onfinish = animation.oncancel = () => active.delete(target);
        }
    });

    function scan(root) {
        function register(element) {
            if (seen.has(element) || element.closest(excluded) || element.querySelector(controls)) return;
            // Animate a card as a unit, or its text when it contains controls.
            const parent = element.parentElement?.closest(targets);
            if (parent && !parent.querySelector(controls)) return;
            observer.observe(element);
        }
        if (root.matches(targets)) register(root);
        root.querySelectorAll(targets).forEach(register);
    }

    function cancel() {
        active.forEach(animation => animation.cancel());
    }
    reduced.addEventListener('change', cancel);
    document.addEventListener('focusin', event => {
        active.forEach((animation, element) => {
            if (element.contains(event.target) || event.target.contains(element)) animation.cancel();
        });
    });
    document.addEventListener('livewire:navigating', () => {
        cancel();
        observer.disconnect();
    });
    document.addEventListener('livewire:navigated', () => scan(document.body));
    new MutationObserver(records => {
        for (const record of records) {
            for (const node of record.addedNodes) {
                if (node instanceof HTMLElement) scan(node);
            }
            for (const node of record.removedNodes) {
                if (!(node instanceof HTMLElement) || node.isConnected) continue;
                observer.unobserve(node);
                node.querySelectorAll(targets).forEach(element => observer.unobserve(element));
            }
        }
    }).observe(document.documentElement, { childList: true, subtree: true });
    scan(document.body);
}

if (typeof document !== 'undefined') startReveals();
