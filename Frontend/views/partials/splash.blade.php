{{-- Splash screen ng staff pages: isang beses kada bukas ng tab. Inline para lumabas bago mag-load ang ibang assets. --}}
<div id="rlc-splash" aria-hidden="true" hidden>
    <div class="rlc-splash-bg"></div>
    <div class="rlc-splash-logo">
        <i></i>
        <img src="{{ asset('images/branding/rlc-logo.png') }}" alt="" width="160" height="160">
        <img class="rlc-splash-ring" src="{{ asset('images/branding/rlc-logo.png') }}" alt="" width="160" height="160">
    </div>
    <p class="rlc-splash-name"><span>RISEN LORD CHURCH</span></p>
    <b class="rlc-splash-line"></b>
</div>
<style>
    #rlc-splash:not([hidden]) { position: fixed; inset: 0; z-index: 9999; display: grid; place-content: center; justify-items: center; gap: 14px; overflow: hidden; }
    .rlc-splash-bg { position: absolute; inset: 0; background: #fff; }
    .rlc-splash-logo { position: relative; width: 160px; height: 160px; }
    .rlc-splash-logo > * { position: absolute; inset: 0; width: 100%; height: 100%; max-width: none; transform-origin: 50% 51.5%; animation: rlc-splash-pop .7s .1s cubic-bezier(.16, 1, .3, 1) both; }
    .rlc-splash-logo > img { mask-image: radial-gradient(ellipse closest-side at 50% 52%, black 63%, transparent 65%); }
    .rlc-splash-logo > .rlc-splash-ring { mask-image: radial-gradient(ellipse closest-side at 50% 52%, transparent 63%, black 65%); animation: rlc-splash-turn .95s cubic-bezier(.16, 1, .3, 1) both; }
    .rlc-splash-name { position: relative; margin: 0; overflow: hidden; color: #aa122c; font-size: 28px; font-weight: 700; line-height: 1.2; white-space: nowrap; }
    .rlc-splash-name > span { display: block; animation: rlc-splash-rise .5s .5s cubic-bezier(.16, 1, .3, 1) both; }
    .rlc-splash-line { position: relative; width: 72px; height: 4px; background: #aa122c; animation: rlc-splash-draw .45s .7s cubic-bezier(.16, 1, .3, 1) both; }
    .dark .rlc-splash-bg { background: #181818; }
    .dark .rlc-splash-logo > i { background: radial-gradient(ellipse closest-side at 50% 52%, #fff 63%, transparent 65%); }
    .dark .rlc-splash-ring { filter: brightness(0) invert(1); }
    .dark .rlc-splash-name { color: #fff; }
    /* Reduced motion: the logo stays still and only fades out. */
    @media (prefers-reduced-motion: reduce) { #rlc-splash * { animation: none; } }
    @keyframes rlc-splash-pop { from { opacity: 0; transform: scale(.82); } }
    @keyframes rlc-splash-turn { from { opacity: 0; transform: rotate(-100deg); } }
    @keyframes rlc-splash-rise { from { transform: translateY(110%); } }
    @keyframes rlc-splash-draw { from { transform: scaleX(0); } }
</style>
<script>
    (() => {
        const splash = document.getElementById('rlc-splash');
        try {
            if (sessionStorage.getItem('rlc-splash')) return splash.remove();
            sessionStorage.setItem('rlc-splash', '1');
        } catch {
            return splash.remove();
        }
        splash.hidden = false;
        const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
        const started = performance.now();
        const part = name => splash.querySelector('.rlc-splash-' + name);
        const skip = () => splash.remove();
        splash.addEventListener('click', skip);
        document.addEventListener('keydown', skip, { once: true });

        // Moves a part onto its real place in the page header, wherever this screen size puts it.
        const land = (element, to, scaleY) => {
            const from = element.getBoundingClientRect();
            const x = to.width / from.width;
            element.animate(
                { transformOrigin: ['0 0', '0 0'], transform: ['none', `translate(${to.left - from.left}px, ${to.top - from.top}px) scale(${x}, ${scaleY ?? x})`] },
                { duration: 700, easing: 'cubic-bezier(.76, 0, .24, 1)', fill: 'forwards' },
            );
        };
        const leave = () => {
            if (!splash.isConnected) return;
            const bar = document.querySelector('.wla-topbar');
            const mark = bar?.querySelector('.wla-brand-mark img');
            // The header is drawn by React: wait for it, but never hold the page back for long.
            if (!mark && performance.now() - started < 5000) return setTimeout(leave, 50);
            if (mark && !still) {
                const name = document.createRange();
                name.selectNodeContents(bar.querySelector('.wla-brand'));
                const box = bar.getBoundingClientRect();
                const height = parseFloat(getComputedStyle(bar).borderBottomWidth);
                land(part('logo'), mark.getBoundingClientRect());
                land(part('name'), name.getBoundingClientRect());
                land(part('line'), { left: box.left, top: box.bottom - height, width: box.width }, height / 4);
                part('logo').firstElementChild.animate({ opacity: [1, 0] }, { duration: 700, fill: 'forwards' });
            }
            (mark && !still ? part('bg') : splash).animate({ opacity: [1, 0] }, { delay: mark && !still ? 450 : 0, duration: 350, fill: 'forwards' })
                .finished.then(skip, skip);
        };
        setTimeout(leave, still ? 1000 : 1450);
    })();
</script>
