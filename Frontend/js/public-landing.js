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

export function initializeLanding(root) {
    initializeGuide(root);
    animateFigures(root.querySelector(".landing-impact"));
}
