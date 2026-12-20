import { initializeBannerSearch } from "./public-banner-search.js";

const storageKey = "rlcp.saved-stories.v1";

function initializeFeatures(section, preview) {
    const slides = [...section.querySelectorAll(".feature-slide")];
    const title = section.querySelector("h2");
    const summary = section.querySelector(".feature-intro p");
    if (!slides.length) return;
    const stage = section.querySelector(".feature-stage");
    const motion = matchMedia("(prefers-reduced-motion: reduce)");
    const copy = title.parentElement;
    const half = Math.floor(slides.length / 2);
    const wrap = n => ((n % slides.length) + slides.length) % slides.length;
    let index = 0;
    let storyIndex = 0;
    let target = 0;
    let position = 0;
    const millisecondsPerPoster = 3000;
    let frame, autoplay, drag;
    let dragged = false;
    let visible = false;

    // Interpolate translation (% of poster width), rotation and scale along the curve.
    const desktop = [[0, 0, 1], [108, -18, 1.08], [222, -30, 1.33], [362, -36, 1.96], [610, -39, 2.3]];
    const mobile = [...desktop];
    mobile[1] = [108, -28, 1.22];
    let curve = desktop;
    function place(element, offset) {
        const distance = Math.abs(offset);
        const slot = Math.floor(distance);
        const from = curve[slot];
        const to = curve[slot + 1] || from;
        const [shift, angle, scale] = from.map((value, i) => value + (to[i] - value) * (distance - slot));
        const side = Math.sign(offset);
        element.style.transform = `translateX(${side * shift}%) perspective(calc(var(--poster-width) * 2.8)) rotateY(${side * angle}deg) scale(${scale})`;
    }

    // The outgoing poster is also entering at the opposite edge during a wrap.
    const edge = document.createElement("div");
    edge.className = "feature-edge";
    edge.setAttribute("aria-hidden", "true");
    stage.append(edge);
    let edgeSlide;
    function draw(value) {
        position = value;
        // The nearest poster supplies the heading and preview throughout the glide or drag.
        const base = Math.round(value);
        showStory(wrap(base));
        const fraction = value - base;
        for (let i = -half; i <= half; i++) place(slides[wrap(base + i)], i - fraction);
        edge.hidden = !fraction;
        if (fraction) {
            const side = Math.sign(fraction);
            const outgoing = slides[wrap(base - side * half)];
            if (edgeSlide !== outgoing) {
                edgeSlide = outgoing;
                const duplicate = outgoing.querySelector("img").cloneNode();
                duplicate.loading = "eager";
                edge.replaceChildren(duplicate);
            }
            place(edge, side * (half + 1) - fraction);
        }
    }
    new ResizeObserver(([entry]) => {
        curve = entry.contentRect.width <= 540 ? mobile : desktop;
        draw(position);
    }).observe(section);

    function schedule() {
        cancelAnimationFrame(autoplay);
        const running = visible && !drag && !motion.matches && !document.hidden
            && !document.querySelector("dialog[open]");
        copy.setAttribute("aria-live", running ? "off" : "polite");
        if (!running || frame) return;

        let last = performance.now();
        function glide(now) {
            // Keep the same pace across refresh rates without jumping after a stalled frame.
            const elapsed = Math.max(0, Math.min(now - last, 100));
            last = now;
            draw(position - elapsed / millisecondsPerPoster);
            const nearest = Math.round(position);
            if (nearest !== target) {
                const followFocus = document.activeElement === slides[index];
                select(nearest);
                if (followFocus) slides[index].focus({ preventScroll: true });
            }
            autoplay = requestAnimationFrame(glide);
        }
        autoplay = requestAnimationFrame(glide);
    }
    document.addEventListener("visibilitychange", schedule);
    const dialogs = new MutationObserver(schedule);
    document.querySelectorAll("dialog").forEach(dialog => {
        dialogs.observe(dialog, { attributes: true, attributeFilter: ["open"] });
    });
    motion.addEventListener("change", () => {
        cancelAnimationFrame(frame);
        frame = null;
        draw(target);
        schedule();
    });
    new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        schedule();
    }).observe(stage);

    function showStory(next) {
        if (storyIndex === next) return;
        storyIndex = next;
        const slide = slides[storyIndex];
        title.textContent = slide.querySelector("img").alt;
        summary.textContent = slide.dataset.summary;
        if (!motion.matches) copy.animate([{ opacity: .35 }, { opacity: 1 }], { duration: 250 });
    }

    function select(next) {
        target = next;
        index = wrap(target);
        slides.forEach((slide, i) => {
            const offset = wrap(i - index + half) - half;
            slide.dataset.offset = offset;
            slide.tabIndex = offset === 0 ? 0 : -1;
            slide.setAttribute("aria-label", (offset === 0 ? "Explore " : "Show ") + slide.querySelector("img").alt);
        });
    }

    function show(delta) {
        select(target + delta);
        cancelAnimationFrame(frame);
        frame = null;
        if (motion.matches || position === target) draw(target);
        else {
            const start = performance.now();
            const from = position;
            function tick(now) {
                const t = Math.max(0, Math.min(1, (now - start) / 460));
                draw(t === 1 ? target : from + (target - from) * (1 - (1 - t) ** 3));
                if (t < 1) frame = requestAnimationFrame(tick);
                else {
                    frame = null;
                    schedule();
                }
            }
            frame = requestAnimationFrame(tick);
        }
        schedule();
    }
    section.onclick = event => {
        const button = event.target === edge ? edgeSlide : event.target.closest("button");
        if (!button || (dragged && event.detail && button.dataset.feature)) return;
        if (button.matches(".feature-explore")) {
            preview(slides[storyIndex].dataset.feature);
        } else if (button === slides[index]) {
            preview(button.dataset.feature);
        } else if (button.dataset.feature) {
            show(Number(button.dataset.offset));
            button.focus({ preventScroll: true });
        }
    };
    section.addEventListener("keydown", event => {
        if (event.key !== "ArrowLeft" && event.key !== "ArrowRight") return;
        event.preventDefault();
        show(event.key === "ArrowRight" ? 1 : -1);
        slides[index].focus({ preventScroll: true });
    });
    stage.addEventListener("pointerdown", event => {
        if (!event.isPrimary || event.button !== 0 || drag) return;
        dragged = false;
        drag = { id: event.pointerId, x: event.clientX, y: event.clientY, time: event.timeStamp,
            width: slides[index].offsetWidth * 1.08 };
        schedule();
        // Capture on the original button so a stationary click still opens its story.
        event.target.setPointerCapture(event.pointerId);
    });
    stage.addEventListener("pointermove", event => {
        if (event.pointerId !== drag?.id) return;
        const dx = event.clientX - drag.x;
        if (!dragged && Math.abs(dx) <= Math.max(6, Math.abs(event.clientY - drag.y))) return;
        if (!dragged) {
            cancelAnimationFrame(frame);
            frame = null;
            drag.start = position;
            dragged = true;
            stage.classList.add("is-dragging");
        }
        if (!motion.matches) draw(drag.start - Math.max(-1, Math.min(1, dx / drag.width)));
    });
    function finishDrag(event) {
        if (event.pointerId !== drag?.id) return;
        const dx = event.clientX - drag.x;
        const velocity = dx / Math.max(1, event.timeStamp - drag.time);
        const advance = Math.abs(dx) >= 35 || (Math.abs(dx) >= 20 && Math.abs(velocity) > .45);
        drag = null;
        stage.classList.remove("is-dragging");
        if (!dragged) return schedule();
        show(event.type === "pointerup" && advance ? -Math.sign(dx) : 0);
        if (event.type === "pointerup" && stage.contains(document.activeElement)) {
            slides[index].focus({ preventScroll: true });
        }
    }
    stage.addEventListener("pointerup", finishDrag);
    stage.addEventListener("pointercancel", finishDrag);
    stage.addEventListener("lostpointercapture", finishDrag);
    show(0);
    section.hidden = false;
}

function animateStats(stats) {
    if (!window.IntersectionObserver || matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    const totals = [...stats.querySelectorAll("[data-count]")].map(el => [el, Number(el.textContent)]);
    const observer = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) return;
        observer.disconnect();
        const start = performance.now();
        function frame(time) {
            const amount = Math.min(1, Math.max(0, (time - start) / 550));
            for (const [el, total] of totals) el.textContent = Math.round(total * amount);
            if (amount < 1) requestAnimationFrame(frame);
        }
        requestAnimationFrame(frame);
    });
    observer.observe(stats);
}

export function initializeActivities(root) {
    const find = selector => root.querySelector(selector);
    const modal = find(".activity-preview");
    const items = JSON.parse(modal.dataset.stories).map(post => ({
        ...post, id: post.image, image: modal.dataset.imageBase + "/" + post.image,
    }));
    const featuredItems = [...root.querySelectorAll("[data-feature]")].map(slide =>
        items.find(item => item.id === slide.dataset.feature)
    );
    const saved = new Set();
    const note = find("[data-storage-note]");
    try {
        const ids = JSON.parse(localStorage.getItem(storageKey) || "[]");
        if (Array.isArray(ids)) for (const item of items) if (ids.includes(item.id)) saved.add(item.id);
    } catch { note.hidden = false; }

    let current;
    let previewItems;
    let opener;

    function updateSave(button, item) {
        const active = saved.has(item.id);
        button.setAttribute("aria-pressed", String(active));
        button.setAttribute("aria-label", (active ? "Unsave " : "Save ") + item.title);
        const label = button.querySelector("span");
        if (label) label.textContent = active ? "Saved" : "Save";
    }

    function toggleSaved(item) {
        if (saved.has(item.id)) saved.delete(item.id);
        else saved.add(item.id);
        try {
            localStorage.setItem(storageKey, JSON.stringify([...saved]));
        } catch { note.hidden = false; }
        updateSave(modal.querySelector("[data-save]"), item);
    }

    function display(item) {
        current = item;
        const poster = new Image();
        poster.alt = "";
        poster.src = item.image;
        modal.querySelector(".preview-poster").replaceChildren(poster);
        modal.querySelector("h2").textContent = item.title;
        modal.querySelector("p").textContent = item.summary;
        modal.querySelector(".activity-tag").textContent = item.category;
        modal.querySelector("a").href = item.url;
        modal.querySelector("[role=status]").textContent = "";
        updateSave(modal.querySelector("[data-save]"), item);
        const index = previewItems.indexOf(item);
        modal.querySelector(".preview-nav span").textContent = (index + 1) + " / " + previewItems.length;
        modal.querySelector("[data-step='-1']").disabled = index === 0;
        modal.querySelector("[data-step='1']").disabled = index === previewItems.length - 1;
        modal.scrollTop = 0;
    }

    function openPreview(stories, item = stories[0], trigger = document.activeElement) {
        if (!item) return;
        opener = trigger;
        previewItems = stories;
        if (!modal.showModal) return location.assign(item.url);
        display(item);
        modal.showModal();
        if (opener?.matches("[data-stat]")) opener.setAttribute("aria-expanded", "true");
    }

    function step(direction) {
        const next = previewItems[previewItems.indexOf(current) + direction];
        if (next) display(next);
    }
    modal.querySelectorAll("[data-step]").forEach(button => button.onclick = () => step(Number(button.dataset.step)));
    modal.addEventListener("keydown", event => {
        if (event.key === "ArrowRight") step(1);
        if (event.key === "ArrowLeft") step(-1);
    });
    modal.addEventListener("close", () => {
        if (opener?.matches("[data-stat]")) opener.setAttribute("aria-expanded", "false");
        opener?.focus({ preventScroll: true });
    });
    modal.querySelector("[data-save]").onclick = () => toggleSaved(current);
    modal.querySelector("[data-share]").onclick = async () => {
        const { title, url } = current;
        const status = modal.querySelector("[role=status]");
        try {
            if (navigator.share) return await navigator.share({ title, url });
            await navigator.clipboard.writeText(url);
            status.textContent = "Link copied.";
        } catch (error) {
            if (error.name !== "AbortError") status.textContent = "Copy this link: " + url;
        }
    };

    root.querySelectorAll("[data-stat]").forEach(link => {
        const topic = link.dataset.stat;
        const stories = topic === "All" ? items : items.filter(item => topic.split(" & ").includes(item.category));
        link.onclick = event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            openPreview(stories, stories[0], link);
        };
    });
    initializeBannerSearch(root, items, openPreview);
    initializeFeatures(find(".activity-featured"), id => {
        openPreview(featuredItems, featuredItems.find(item => item.id === id));
    });
    animateStats(find(".activity-stats"));
}
