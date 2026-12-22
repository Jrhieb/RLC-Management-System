function initializeGuide(root) {
    const checklist = root.querySelector(".home-checklist");
    const items = [...checklist.querySelectorAll("input")];
    const progress = checklist.querySelector("progress");
    const output = checklist.querySelector("output");
    progress.hidden = output.hidden = false;
    progress.max = items.length;
    function update() {
        progress.value = items.filter(item => item.checked).length;
        output.textContent = progress.value + " of " + items.length + " ready";
    }
    checklist.addEventListener("change", update);
    update();

    const faq = root.querySelector(".home-faq");
    const search = faq.querySelector("input");
    const questions = [...faq.querySelectorAll("details")];
    function filter() {
        const query = search.value.trim().toLowerCase();
        for (const question of questions) question.hidden = !question.textContent.toLowerCase().includes(query);
        faq.querySelector("[role=status]").hidden = questions.some(question => !question.hidden);
    }
    search.hidden = false;
    search.addEventListener("input", filter);
    filter();
}

function animateFigures(section) {
    if (!window.IntersectionObserver || matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    const observer = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) return;
        observer.disconnect();
        const figures = [...section.querySelectorAll("dd")].map(element => ({
            element, original: element.textContent, value: parseInt(element.textContent.replaceAll(",", ""), 10),
        }));
        const start = performance.now();
        function frame(now) {
            const fraction = Math.min(1, Math.max(0, (now - start) / 700));
            for (const {element, original, value} of figures) {
                element.textContent = fraction === 1 ? original : Math.round(value * (1 - (1 - fraction) ** 3)).toLocaleString("en-US");
            }
            if (fraction < 1) requestAnimationFrame(frame);
        }
        requestAnimationFrame(frame);
    });
    observer.observe(section);
}

function initializeHeroVideo(figure) {
    const video = figure.querySelector("video");
    const button = figure.querySelector("button");
    // Safari and every iPhone browser play this WebM without its transparency, so they keep the still image.
    if (navigator.vendor.startsWith("Apple")) return;
    // With reduced motion nothing plays by itself, but the speaker button still works.
    const reduced = matchMedia("(prefers-reduced-motion: reduce)").matches;

    function setSound(on) {
        video.muted = !on;
        video.loop = !on;
        button.setAttribute("aria-pressed", String(on));
        button.title = button.ariaLabel = on ? "Mute video" : "Play video with sound";
    }
    video.addEventListener("playing", () => {
        figure.classList.add("is-playing");
        button.hidden = false;
    });
    // The voice plays once, then the banner goes back to its silent loop (or to the still image).
    video.addEventListener("ended", () => {
        setSound(false);
        if (reduced) figure.classList.remove("is-playing");
        else video.play().catch(() => {});
    });
    button.addEventListener("click", () => {
        const on = video.muted;
        setSound(on);
        if (!on && reduced) {
            video.pause();
            figure.classList.remove("is-playing");
            return;
        }
        if (on) video.currentTime = 0;
        video.play().catch(() => setSound(false));
    });
    video.muted = true;
    video.src = video.dataset.src;
    if (reduced) button.hidden = false;
    else video.play().catch(() => {});
}

export function initializeLanding(root) {
    initializeHeroVideo(root.querySelector(".landing-hero__art"));
    initializeGuide(root);
    animateFigures(root.querySelector(".landing-impact"));
}
