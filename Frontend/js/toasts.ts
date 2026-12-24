type Tone = "good" | "bad" | "info" | "busy";
export type ToastOptions = {
    /** A new toast with the same id replaces the old one, such as a finished export or a repeated error. */
    id?: string;
    tone: Tone;
    title: string;
    text?: string;
    action?: { label: string; run: () => void };
};

const LIFE = 4000;
/** Undo needs time to read and reach. */
const ACTION_LIFE = 8000;
const SHOWN = 3;
const ring = '<circle class="rlc-toast-ring" cx="12" cy="12" r="9"/>';
const icons: Record<Tone, string> = {
    good: ring + '<path class="rlc-toast-mark" d="m8 12.5 2.7 2.7L16 9.5"/>',
    bad: ring + '<path class="rlc-toast-mark" d="M12 7.5v5.5M12 16.4v.1"/>',
    info: ring + '<path class="rlc-toast-mark" d="M12 11v5.5M12 7.6v.1"/>',
    busy: '<circle class="rlc-toast-spin" cx="12" cy="12" r="9"/>',
};
const timers = new WeakMap<Element, { left: number; since: number; handle: number }>();

/** An open drawer covers the page and blocks clicks on it, so its messages live inside it. */
function host() {
    const drawers = document.querySelectorAll<HTMLElement>('[data-slot="sheet-content"][data-state="open"], dialog[open]');
    const parent = drawers[drawers.length - 1] ?? document.body;
    const found = parent.querySelector<HTMLElement>(":scope > .rlc-toasts");
    if (found) return found;
    const list = document.createElement("ol");
    list.className = "rlc-toasts";
    list.setAttribute("aria-label", "Notifications");
    const open = (value: boolean) => {
        list.classList.toggle("is-open", value);
        living(list).forEach(value ? pause : resume);
        arrange(list);
    };
    list.addEventListener("pointerover", () => open(true));
    list.addEventListener("pointerleave", () => open(false));
    list.addEventListener("focusin", () => open(true));
    list.addEventListener("focusout", event => { if (!list.contains(event.relatedTarget as Node | null)) open(false); });
    parent.append(list);
    return list;
}

const living = (list: Element) => [...list.children].filter(item => !item.classList.contains("is-gone")) as HTMLElement[];

function arrange(list: HTMLElement) {
    const open = list.classList.contains("is-open");
    let offset = 0;
    living(list).reverse().forEach((item, index) => {
        item.style.setProperty("--offset", (open ? offset : index * 10) + "px");
        item.style.setProperty("--size", String(open ? 1 : 1 - Math.min(index, SHOWN) * .05));
        item.style.zIndex = String(100 - index);
        item.classList.toggle("is-behind", index >= SHOWN);
        offset += item.offsetHeight + 8;
    });
}

function pause(item: Element) {
    const timer = timers.get(item);
    if (!timer?.handle) return;
    window.clearTimeout(timer.handle);
    timer.left -= Date.now() - timer.since;
    timer.handle = 0;
}

function resume(item: Element) {
    const timer = timers.get(item);
    if (!timer || timer.handle) return;
    timer.since = Date.now();
    timer.handle = window.setTimeout(() => close(item), Math.max(timer.left, 0));
}

function close(item: Element) {
    pause(item);
    timers.delete(item);
    const list = item.parentElement;
    if (!list || item.classList.contains("is-gone")) return;
    item.classList.add("is-gone");
    arrange(list);
    window.setTimeout(() => {
        item.remove();
        if (!list.children.length) list.remove();
    }, 220);
}

function button(label: string, className: string, run: () => void) {
    const element = document.createElement("button");
    element.type = "button";
    element.className = className;
    element.textContent = label;
    // A USB card reader types into the focused field, so a click here must not move the focus.
    element.addEventListener("mousedown", event => event.preventDefault());
    element.addEventListener("click", run);
    return element;
}

export function closeToast(id: string) {
    document.querySelectorAll(`.rlc-toast[data-toast-id="${CSS.escape(id)}"]`).forEach(close);
}

export function showToast({ id, tone, title, text, action }: ToastOptions) {
    const list = host();
    const old = id ? living(list).find(item => item.dataset.toastId === id) : undefined;
    const item = old ?? document.createElement("li");
    if (old) {
        pause(old);
        timers.delete(old);
    } else {
        item.className = "rlc-toast is-new";
        if (id) item.dataset.toastId = id;
    }
    item.dataset.tone = tone;
    item.setAttribute("role", tone === "bad" ? "alert" : "status");
    item.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true">${icons[tone]}</svg><div><strong></strong></div>`;
    item.querySelector("strong")!.textContent = title;
    if (text) {
        const detail = document.createElement("p");
        detail.textContent = text;
        item.querySelector("div")!.append(detail);
    }
    const buttons = document.createElement("span");
    if (action) buttons.append(button(action.label, "rlc-toast-action", () => { close(item); action.run(); }));
    const dismiss = button("✕", "rlc-toast-close", () => close(item));
    dismiss.setAttribute("aria-label", "Close message");
    buttons.append(dismiss);
    item.append(buttons);
    if (!old) list.append(item);

    // Errors and running work stay until they are closed or replaced.
    if (tone === "good" || tone === "info") {
        const clock = document.createElement("i");
        const life = action ? ACTION_LIFE : LIFE;
        clock.style.animationDuration = life + "ms";
        item.append(clock);
        timers.set(item, { left: life, since: 0, handle: 0 });
        if (!list.classList.contains("is-open")) resume(item);
    }
    item.getBoundingClientRect();
    item.classList.remove("is-new");
    arrange(list);
}

/** Messages the server saved for this page. Without JavaScript they stay in the page as plain text. */
function showSaved() {
    document.querySelectorAll<HTMLElement>("[data-rlc-toast]").forEach(message => {
        const title = message.textContent?.trim();
        message.removeAttribute("data-rlc-toast");
        message.hidden = true;
        if (title) showToast({ tone: message.getAttribute("role") === "alert" ? "bad" : "good", title });
    });
}

if (typeof document !== "undefined") {
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", showSaved);
    else showSaved();
    document.addEventListener("livewire:navigated", showSaved);
    // Flux::toast() in the Settings pages sends this event. Layouts with the Flux toast show it themselves.
    document.addEventListener("toast-show", event => {
        if (document.querySelector("ui-toast-group")) return;
        const { slots = {}, dataset = {} } = (event as CustomEvent).detail ?? {};
        showToast({
            tone: dataset.variant === "danger" ? "bad" : dataset.variant === "success" ? "good" : "info",
            title: slots.heading || slots.text || "",
            text: slots.heading ? slots.text : undefined,
        });
    });
}
