// Binabantayan ang mga form na may data-rlc-form: may tanong bago umalis, at naibabalik ang tinype kapag nag-expire ang login.
const storageKey = "rlc-form-draft";
const lifetimeMs = 12 * 60 * 60 * 1000;

function storage(action, value) {
    try {
        if (action === "read") return JSON.parse(window.sessionStorage.getItem(storageKey));
        if (action === "write") window.sessionStorage.setItem(storageKey, JSON.stringify(value));
        else window.sessionStorage.removeItem(storageKey);
    } catch { /* Forms still work when storage is blocked. */ }
    return null;
}

export function readFormDraft(now = Date.now()) {
    const draft = storage("read");
    if (!draft) return null;
    if (now - draft.at < lifetimeMs) return draft;
    storage("clear");
    return null;
}

// Never keep passwords, files, tokens, or other hidden values.
function keepable(form) {
    return [...form.elements].filter(input => input.name && input.matches?.("input, select, textarea")
        && !["hidden", "password", "file", "submit", "button"].includes(input.type));
}

export function formValues(form) {
    return keepable(form).map(input => [input.name, input.value, Boolean(input.checked)]);
}

export function fillForm(form, values) {
    const seen = {};
    const inputs = Object.groupBy ? Object.groupBy(keepable(form), input => input.name) : keepable(form).reduce((all, input) => {
        (all[input.name] ??= []).push(input);
        return all;
    }, {});
    for (const [name, value, checked] of values) {
        const position = seen[name] = (seen[name] ?? -1) + 1;
        const input = inputs[name]?.[position];
        if (!input) continue;
        if (["radio", "checkbox"].includes(input.type)) {
            if (input.value !== value || input.checked === checked) continue;
            input.checked = checked;
        } else {
            if (input.value === value) continue;
            input.value = value;
        }
        input.dispatchEvent(new Event("input", { bubbles: true }));
        input.dispatchEvent(new Event("change", { bubbles: true }));
    }
}

export function askToLeave(leave) {
    if (document.querySelector(".rlc-leave[open]")) return;
    const dialog = document.createElement("dialog");
    dialog.className = "rlc-leave";
    dialog.setAttribute("role", "alertdialog");
    dialog.setAttribute("aria-labelledby", "rlc-leave-title");
    dialog.setAttribute("aria-describedby", "rlc-leave-text");
    dialog.innerHTML = `<h2 id="rlc-leave-title">Leave without saving?</h2>
        <p id="rlc-leave-text">What you typed in this form will be lost.</p>
        <div><button type="button" data-leave>Leave</button><button type="button" data-stay autofocus>Keep editing</button></div>`;
    dialog.addEventListener("close", () => dialog.remove());
    dialog.querySelector("[data-stay]").addEventListener("click", () => dialog.close());
    dialog.querySelector("[data-leave]").addEventListener("click", () => { dialog.close(); leave(); });
    document.body.append(dialog);
    dialog.showModal();
}

export function watchForm(form, ask = askToLeave) {
    const lifetime = new AbortController();
    const { signal } = lifetime;
    const snapshot = () => JSON.stringify([...new FormData(form)].map(([key, value]) => {
        if (typeof value === "string") return [key, value];
        // FormData creates a new empty File, including a new timestamp, for an unselected input.
        return [key, !value.name && value.size === 0 ? null : [value.name, value.size, value.lastModified]];
    }));
    let initial = snapshot();
    let done = false;
    const dirty = () => !done && initial !== snapshot();
    form.addEventListener("beneficiary-form-prefilled", () => { initial = snapshot(); }, { signal });
    window.addEventListener("beforeunload", event => {
        if (!dirty()) return;
        event.preventDefault();
        event.returnValue = "";
    }, { signal });
    window.addEventListener("pageshow", () => { done = false; }, { signal });
    document.addEventListener("livewire:navigate", event => {
        if (!dirty()) return;
        event.preventDefault();
        ask(() => { done = true; window.Livewire.navigate(String(event.detail.url)); });
    }, { signal });
    document.addEventListener("click", event => {
        const link = event.target.closest?.("a[href]");
        if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        if (link.hasAttribute("wire:navigate") || (link.target && link.target !== "_self") || link.hasAttribute("download")) return;
        if (!/^https?:$/.test(link.protocol) || (link.hash && link.href.split("#")[0] === window.location.href.split("#")[0]) || !dirty()) return;
        event.preventDefault();
        ask(() => { done = true; window.location.assign(link.href); });
    }, { signal });
    form.addEventListener("submit", event => {
        if (event.defaultPrevented) return;
        done = true;
        const user = form.dataset?.rlcForm;
        if (user) storage("write", { user, action: form.getAttribute("action"), at: Date.now(), values: formValues(form) });
    }, { signal });
    return () => lifetime.abort();
}

function note(form, text) {
    const message = document.createElement("p");
    message.className = "rlc-form-note";
    message.setAttribute("role", "status");
    message.textContent = text;
    form.prepend(message);
}

// The page after a submit decides: the login panel means the session expired, any other page means the server answered.
export function settleFormDraft() {
    const draft = readFormDraft();
    if (!draft) return;
    const login = document.querySelector("form.staff-login-form");
    if (login) {
        storage("write", { ...draft, expired: true });
        const message = document.createElement("p");
        message.className = "staff-login-status";
        message.setAttribute("role", "status");
        message.textContent = "Your session expired. Log in to continue. What you typed is kept in this tab.";
        login.before(message);
        return;
    }
    if (!draft.expired) return storage("clear");
    const form = [...document.querySelectorAll("form[data-rlc-form]")].find(item => item.getAttribute("action") === draft.action);
    if (!form) return;
    storage("clear");
    if (form.dataset.rlcForm !== draft.user) return;
    fillForm(form, draft.values);
    const files = form.querySelector('input[type="file"]');
    note(form, "Your entries are back. Check them, then save." + (files ? " Choose any photo or file again." : ""));
    const modal = form.closest("dialog:not([open])");
    if (modal?.dataset.modal && window.Flux) window.Flux.modal(modal.dataset.modal).show();
    else modal?.showModal();
}

export function guardForms() {
    const watched = new Map();
    const initialize = () => {
        // Livewire repeats this on the first load, so a form already watched keeps its starting values.
        for (const [form, stop] of watched) {
            if (form.isConnected) continue;
            stop();
            watched.delete(form);
        }
        for (const form of document.querySelectorAll("form[data-rlc-form]")) {
            if (!watched.has(form)) watched.set(form, watchForm(form));
        }
        settleFormDraft();
    };
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", initialize, { once: true });
    else initialize();
    document.addEventListener("livewire:navigated", initialize);
    document.addEventListener("submit", event => {
        if (/\/logout$/.test(event.target.getAttribute?.("action") ?? "")) storage("clear");
    }, true);
}
