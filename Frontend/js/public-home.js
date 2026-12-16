// Ikinokonekta ang public navigation, program tabs, at links sa current page state.
import "./registration-ui.js";
import "./staff-login-dialog.js";
import { initializePublicTheme } from "./public-theme.js";
import { initializeApplicationDraft } from "./public-application.js";
import { initializePpiApplication } from "./ppi-application.js";

// Homepage navigation never fetches operational application data.
export function initializePublicHome(root) {
    if (!root || root.dataset.publicInitialized) return;
    const view = root.ownerDocument.defaultView;
    const doc = root.ownerDocument;
    root.dataset.publicInitialized = "true";
    initializePublicTheme(root);
    initializeApplicationDraft(root.querySelector("[data-application-draft]"));
    initializePpiApplication(root.querySelector("[data-ppi-application]"));

    const slider = root.querySelector("[data-landing-slider]");
    if (slider) {
        const track = slider.querySelector("[data-landing-slides]");
        const slides = [...track.children];
        const controls = slider.querySelector("[data-landing-controls]");
        const indicators = [...controls.querySelectorAll("[data-landing-slide]")];
        const [previous, next] = controls.querySelectorAll("[data-landing-direction]");
        let active = 0;

        function setActive(index) {
            active = index;
            indicators.forEach((button, position) => button.setAttribute("aria-current", position === active ? "true" : "false"));
            previous.setAttribute("aria-disabled", String(active === 0));
            next.setAttribute("aria-disabled", String(active === slides.length - 1));
        }

        function goTo(index) {
            if (index < 0 || index >= slides.length) return;
            track.scrollTo({ left: slides[index].offsetLeft - slides[0].offsetLeft });
            setActive(index);
        }

        controls.addEventListener("click", (event) => {
            const button = event.target.closest("button");
            if (!button) return;
            goTo(button.hasAttribute("data-landing-slide") ? Number(button.dataset.landingSlide) : active + Number(button.dataset.landingDirection));
        });

        slider.addEventListener("keydown", (event) => {
            if (event.key !== "ArrowLeft" && event.key !== "ArrowRight") return;
            if (!controls.contains(event.target) && event.target !== track) return;
            event.preventDefault();
            goTo(active + (event.key === "ArrowRight" ? 1 : -1));
        });

        track.addEventListener("scrollend", () => {
            const index = slides.findIndex((slide) => Math.abs(slide.offsetLeft - slides[0].offsetLeft - track.scrollLeft) < 4);
            if (index >= 0) setActive(index);
        });

        track.classList.add("is-enhanced");
        track.tabIndex = 0;
        controls.hidden = false;
        setActive(0);
    }

    const activityPopup = root.querySelector("[data-public-activity-popup]");
    if (typeof activityPopup?.showModal === "function") {
        activityPopup.querySelector("[data-public-activity-close]").addEventListener("click", () => {
            activityPopup.close();
        });

        const openActivity = root.querySelector("[data-public-activity-open]");
        openActivity.hidden = false;
        openActivity.addEventListener("click", () => {
            view.clearTimeout(autoOpen);
            activityPopup.showModal();
        });

        const autoOpen = view.setTimeout(() => {
            if (!doc.hidden && !doc.querySelector('dialog[open], [aria-modal="true"]:not([hidden])')) {
                activityPopup.showModal();
            }
        }, 5_000);
    }

    const toggle = root.querySelector("[data-menu-toggle]");
    const navigation = root.querySelector("[data-public-navigation]");
    const header = root.querySelector("[data-public-header]");
    if (toggle && navigation && header) {
        const compact = view.matchMedia("(max-width: 960px)");
        const label = toggle.querySelector("[data-menu-label]");
        let expanded = false;
        function setMenu(open, returnFocus = false) {
            expanded = compact.matches && open;
            navigation.hidden = compact.matches && !expanded;
            toggle.setAttribute("aria-expanded", String(!navigation.hidden));
            if (label) label.textContent = expanded ? "Close" : "Menu";
            if (returnFocus) toggle.focus();
        }
        toggle.addEventListener("click", () => setMenu(!expanded));
        header.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && expanded) {
                event.preventDefault();
                setMenu(false, true);
            }
        });
        navigation.addEventListener("click", (event) => {
            const link = event.target.closest("a");
            if (!link) return;
            if (compact.matches) setMenu(false);
            const href = link.getAttribute("href");
            if (href?.startsWith("#")) {
                const target = doc.getElementById(href.slice(1));
                if (target) {
                    target.setAttribute("tabindex", "-1");
                    target.focus({ preventScroll: true });
                }
            }
        });
        header.addEventListener("focusout", (event) => {
            if (expanded && event.relatedTarget && !header.contains(event.relatedTarget)) setMenu(false);
        });
        doc.addEventListener("click", (event) => {
            if (expanded && !header.contains(event.target)) setMenu(false);
        });
        compact.addEventListener("change", () => {
            const focusedInside = navigation.contains(doc.activeElement);
            setMenu(false, compact.matches && focusedInside);
        });
        root.classList.add("has-public-menu");
        const updateHeader = () => root.classList.toggle("public-nav-scrolled", view.scrollY > 32);
        view.addEventListener("scroll", updateHeader, { passive: true });
        updateHeader();
        toggle.hidden = false;
        setMenu(false);
    }

    const about = root.querySelector("[data-about-tabs]");
    if (about) {
        const tablist = about.querySelector("[data-tab-list]");
        const tabs = [...about.querySelectorAll("[data-about-tab]")];
        const panels = tabs.map((tab) => doc.getElementById(tab.hash.slice(1)));
        if (tablist && tabs.length && panels.every(Boolean)) {
            function selectTab(index, focus = false) {
                tabs.forEach((tab, current) => {
                    const selected = index === current;
                    tab.setAttribute("aria-selected", String(selected));
                    tab.tabIndex = selected ? 0 : -1;
                    panels[current].hidden = !selected;
                });
                if (focus) tabs[index].focus();
            }
            tabs.forEach((tab, index) => {
                tab.setAttribute("role", "tab");
                tab.setAttribute("aria-controls", panels[index].id);
                panels[index].setAttribute("role", "tabpanel");
                panels[index].setAttribute("aria-labelledby", tab.id);
                panels[index].tabIndex = 0;
                tab.addEventListener("click", (event) => {
                    event.preventDefault();
                    selectTab(index);
                });
                tab.addEventListener("keydown", (event) => {
                    const directions = { ArrowRight: 1, ArrowLeft: -1 };
                    let next;
                    if (event.key in directions) next = (index + directions[event.key] + tabs.length) % tabs.length;
                    else if (event.key === "Home") next = 0;
                    else if (event.key === "End") next = tabs.length - 1;
                    else if (event.key === " ") next = index;
                    else return;
                    event.preventDefault();
                    selectTab(next, true);
                });
            });
            tablist.setAttribute("role", "tablist");
            about.classList.add("is-enhanced");
            const hashTab = () => tabs.findIndex((tab) => tab.hash === view.location.hash);
            selectTab(Math.max(0, hashTab()));
            view.addEventListener("hashchange", () => {
                const index = hashTab();
                if (index >= 0) selectTab(index);
            });
        }
    }

    const sectionLinks = [...root.querySelectorAll('[data-public-navigation] > a[href^="#"]')];
    function updateCurrentLink() {
        const hash = view.location.hash || "#home";
        sectionLinks.forEach((link) => {
            if (link.hash === hash) link.setAttribute("aria-current", "location");
            else link.removeAttribute("aria-current");
        });
    }
    updateCurrentLink();
    view.addEventListener("hashchange", updateCurrentLink);

    // Visibility never depends on IntersectionObserver or successful JavaScript.
    if (view.IntersectionObserver && !view.matchMedia("(prefers-reduced-motion: reduce)").matches) {
        const observer = new view.IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add("is-revealed");
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0, rootMargin: "0px 0px -24px 0px" });
        root.querySelectorAll("[data-public-reveal]").forEach((element) => {
            if (element.matches(".public-program-card")) {
                const index = [...element.parentElement.children].indexOf(element);
                element.style.animationDelay = Math.min(index, 2) * 45 + "ms";
            }
            observer.observe(element);
        });
    }
}

if (typeof document !== "undefined") initializePublicHome(document.querySelector("[data-public-home]"));
