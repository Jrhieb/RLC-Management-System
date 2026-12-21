// Pinapanatiling tugma ang registry results, filters, at selection habang ginagamit ang live search at record actions.
import { mountNfcRegistration } from "./nfc-registration.js";

// One version covers the debounce, request, response body, and DOM update.
export class RegistryLiveSearch {
    constructor({
        request = (...args) => globalThis.fetch(...args),
        pending,
        apply,
        failed,
        settled,
        schedule = (callback, delay) => globalThis.setTimeout(callback, delay),
        unschedule = (timer) => globalThis.clearTimeout(timer),
    }) {
        Object.assign(this, { request, pending, apply, failed, settled, schedule, unschedule });
        this.version = 0;
        this.controller = null;
        this.timer = null;
        this.url = null;
    }

    change(url, { debounce = false, composing = false } = {}) {
        this.unschedule(this.timer);
        this.controller?.abort();
        const version = ++this.version;
        this.url = url;
        this.pending();
        if (composing) return;
        if (debounce) this.timer = this.schedule(() => this.load(url, version), 250);
        else void this.load(url, version);
    }

    // Chine-check ang version ulit pagkatapos basahin ang response para hindi ma-overwrite ng stale result ang current search.
    async load(url, version) {
        if (version !== this.version) return;
        const controller = new AbortController();
        this.controller = controller;
        let applied = false;
        try {
            const response = await this.request(url, {
                signal: controller.signal,
                credentials: "same-origin",
                headers: { Accept: "text/html", "X-Registry-Fragment": "results" },
            });
            if (!response.ok || response.redirected) throw new Error("Registry request failed");
            const html = await response.text();
            if (version !== this.version) return;
            this.apply(html, url);
            applied = true;
        } catch (error) {
            if (version !== this.version || error.name === "AbortError") return;
            this.failed();
        } finally {
            if (version === this.version) this.settled(applied);
            if (this.controller === controller) this.controller = null;
        }
    }

    destroy() {
        this.unschedule(this.timer);
        this.controller?.abort();
        this.version++;
    }
}

export function registrySearchUrl(form) {
    const url = new URL(form.action);
    for (const name of ["search", "caseworker", "status", "view", "from", "tab"]) {
        const value = form.elements.namedItem(name)?.value.trim();
        if (value) url.searchParams.set(name, value);
        else url.searchParams.delete(name);
    }
    url.searchParams.delete("page");
    return url.href;
}

export function registryRestoreFilters(form, url) {
    for (const name of ["search", "caseworker", "status", "view", "from"]) {
        const filter = form.elements.namedItem(name);
        if (filter) filter.value = new URL(url).searchParams.get(name) || "";
    }
}

// Keep a per-user, per-tab draft through validation redirects. The backend still
// validates every submitted ID and permission; cached permissions only drive UI.
export class RegistrySelectionPersistence {
    constructor(storage, key) {
        Object.assign(this, { storage, key });
    }

    restore(model, completed = false) {
        try {
            if (completed) this.storage?.removeItem(this.key);
            const saved = completed ? null : JSON.parse(this.storage?.getItem(this.key) || "null");
            model.clearSelection();
            model.selecting = false;
            if (!saved?.selecting || !Array.isArray(saved.selected)) return;
            const records = {};
            const selected = [...new Set(saved.selected)]
                .filter((id) => typeof id === "string" && /^[1-9]\d*$/.test(id))
                .filter((id) => {
                    const record = saved.records?.[id];
                    if (
                        !record ||
                        typeof record.name !== "string" ||
                        typeof record.beneficiary_id !== "string" ||
                        typeof record.canArchive !== "boolean" ||
                        typeof record.canAssign !== "boolean"
                    )
                        return false;
                    records[id] = record;
                    return true;
                })
                .slice(0, model.selectionLimit);
            model.records = { ...records, ...model.records };
            model.selected = selected;
            model.selecting = true;
        } catch {
            // Storage restrictions must not prevent selecting the current page.
        }
    }

    save(model) {
        try {
            if (!model.selecting) this.storage?.removeItem(this.key);
            else
                this.storage?.setItem(
                    this.key,
                    JSON.stringify({
                        selecting: true,
                        selected: model.selected,
                        records: Object.fromEntries(
                            model.selected.map((id) => [id, model.records[id]]),
                        ),
                    }),
                );
        } catch {
            // Live updates still preserve the mounted selection without storage.
        }
    }
}

function mountRecordDialogs(root, signal) {
    const drawer = root.querySelector("[data-registry-drawer]");
    const archive = root.querySelector("[data-record-archive-dialog]");
    const archiveForm = archive?.querySelector("form");
    let opener;
    let previewUrl;
    let previewRequest;
    let cleanupNfc;

    function rememberPosition() {
        try {
            window.sessionStorage.setItem("rlcp-registry-position", JSON.stringify({
                url: window.location.href, y: window.scrollY,
            }));
        } catch {}
    }

    try {
        const position = JSON.parse(window.sessionStorage.getItem("rlcp-registry-position"));
        if (position?.url === window.location.href) {
            window.sessionStorage.removeItem("rlcp-registry-position");
            window.requestAnimationFrame(() => window.scrollTo(0, position.y));
        }
    } catch {}

    async function loadPreview(focusSection = false) {
        previewRequest?.abort();
        const request = new AbortController();
        previewRequest = request;
        const state = drawer.querySelector("[data-drawer-state]");
        const skeleton = drawer.querySelector("[data-drawer-loading]");
        const record = drawer.querySelector("[data-drawer-record]");
        const retry = drawer.querySelector("[data-drawer-retry]");
        cleanupNfc?.();
        cleanupNfc = undefined;
        state.textContent = "Loading beneficiary details…";
        skeleton.hidden = false;
        retry.hidden = record.hidden = true;
        try {
            const url = new URL(previewUrl);
            url.searchParams.set("drawer", "1");
            const response = await fetch(url, {
                signal: request.signal, headers: { Accept: "text/html" }, cache: "no-store",
            });
            if (response.status === 404) {
                state.textContent = "This beneficiary record is no longer available.";
                return;
            }
            if (!response.ok || response.redirected) throw new Error("Preview request failed");
            const html = await response.text();
            if (request.signal.aborted) return;
            const page = new DOMParser().parseFromString(html, "text/html");
            const content = page.querySelector("[data-beneficiary-record]");
            if (!content) throw new Error("Invalid beneficiary record response");
            record.replaceChildren(content);
            const nfc = content.querySelector("[data-nfc-registration]:not([hidden])");
            if (nfc) cleanupNfc = mountNfcRegistration(nfc);
            record.hidden = false;
            state.textContent = "";
            if (focusSection) {
                record.querySelector('.rlcr-detail-tabs [aria-current="page"]')?.focus();
            }
        } catch {
            if (request.signal.aborted) return;
            state.textContent = "Unable to load beneficiary details.";
            retry.hidden = false;
        } finally {
            if (!request.signal.aborted) skeleton.hidden = true;
        }
    }

    root.addEventListener("click", (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const sectionLink = event.target.closest("[data-drawer-record] a[href]");
        if (sectionLink && drawer?.open) {
            const url = new URL(sectionLink.href);
            const current = new URL(previewUrl);
            if (url.origin === current.origin && url.pathname === current.pathname && url.searchParams.has("tab")) {
                event.preventDefault();
                previewUrl = url.href;
                loadPreview(true);
            }
            return;
        }
        let control = event.target.closest("[data-registry-preview], [data-registry-archive], [data-registry-record-link]");
        if (!control && !event.target.closest("a, button, input, label, details, .is-selecting, [inert]") && !window.getSelection()?.toString()) {
            control = event.target.closest("[data-registry-record-row]")?.querySelector(".rlcr-person-link[data-registry-preview]");
        }
        if (!control) return;
        rememberPosition();
        const menu = control.closest("details");
        opener = menu?.querySelector("summary") ?? control;
        if (control.hasAttribute("data-registry-preview") && drawer) {
            event.preventDefault();
            if (menu) menu.open = false;
            previewUrl = control.href;
            drawer.scrollTop = 0;
            drawer.showModal();
            loadPreview();
        } else if (control.dataset.registryArchive && archiveForm) {
            if (menu) menu.open = false;
            archive.querySelector("[data-record-archive-name]").textContent = control.dataset.registryRecordName;
            archiveForm.action = control.dataset.registryArchive;
            archive.showModal();
        }
    }, { signal });

    const restoreFocus = () => opener?.isConnected && opener.focus({ preventScroll: true });
    drawer?.addEventListener("close", () => {
        previewRequest?.abort();
        cleanupNfc?.();
        cleanupNfc = undefined;
        drawer.querySelector("[data-drawer-record]").replaceChildren();
        drawer.querySelector("[data-drawer-loading]").hidden = true;
        restoreFocus();
    }, { signal });
    drawer?.querySelector("[data-drawer-retry]")?.addEventListener("click", () => loadPreview(true), { signal });
    archive?.addEventListener("close", restoreFocus, { signal });
    archive?.querySelector("[data-record-archive-cancel]")?.addEventListener("click", () => archive.close(), { signal });
    archiveForm?.addEventListener("submit", (event) => {
        const submit = archiveForm.querySelector("button[type=submit]");
        if (submit.disabled) event.preventDefault();
        else submit.disabled = true;
    }, { signal });
    signal.addEventListener("abort", () => {
        previewRequest?.abort();
        cleanupNfc?.();
    }, { once: true });
}

// Sinusubaybayan ang unsaved edits para makapag-confirm muna bago umalis sa form.
export function watchBeneficiaryForm(form) {
    const lifetime = new AbortController();
    const { signal } = lifetime;
    const snapshot = () => JSON.stringify([...new FormData(form)].map(([key, value]) => {
        if (typeof value === "string") return [key, value];
        // FormData creates a new empty File, including a new timestamp, for an unselected input.
        return [key, !value.name && value.size === 0 ? null : [value.name, value.size, value.lastModified]];
    }));
    let initial = snapshot();
    form.addEventListener("beneficiary-form-prefilled", () => { initial = snapshot(); }, { signal });
    let submitted = false;
    const dirty = () => !submitted && initial !== snapshot();
    window.addEventListener("beforeunload", (event) => {
        if (!dirty()) return;
        event.preventDefault();
        event.returnValue = "";
    }, { signal });
    window.addEventListener("pageshow", () => { submitted = false; }, { signal });
    document.addEventListener("livewire:navigate", (event) => {
        if (dirty() && !window.confirm("Leave without saving your changes?")) event.preventDefault();
    }, { signal });
    form.addEventListener("submit", (event) => {
        if (!event.defaultPrevented) submitted = true;
    }, { signal });
    return () => lifetime.abort();
}

export function mountRegistry(root) {
    const form = root.querySelector("form.rlcr-search-form, [data-caseload-search]");
    if (!form) return () => {};
    const caseloadView = form.querySelector("[data-caseload-default-view]");
    const input = form.elements.namedItem("search");
    const loading = root.querySelector("[data-registry-loading]");
    const error = root.querySelector("[data-registry-error]");
    const lifetime = new AbortController();
    mountRecordDialogs(root, lifetime.signal);
    const model = () => window.Alpine.$data(root);
    const listen = (target, name, handler) =>
        target.addEventListener(name, handler, { signal: lifetime.signal });
    let storage;
    try {
        storage = window.sessionStorage;
    } catch {}
    const persistence = new RegistrySelectionPersistence(
        storage,
        root.dataset.registrySelectionKey,
    );
    let selectionReady = false;
    const restoreSelection = () => {
        if (selectionReady) return;
        selectionReady = true;
        persistence.restore(
            model(),
            root.dataset.registrySelectionComplete === "true" ||
                !root.querySelector("[data-start-selection]"),
        );
        model().updatePage(
            JSON.parse(root.querySelector("[data-registry-results]").dataset.registryPage),
        );
        persistence.save(model());
        root.dataset.registrySelectionComplete = "false";
    };
    if (!caseloadView) {
        listen(root, "registry-selection-ready", restoreSelection);
        if (root._x_dataStack) restoreSelection();
        listen(root, "registry-selection-changed", () => persistence.save(model()));
        listen(window, "pageshow", (event) => {
            if (event.persisted) {
                persistence.restore(model());
                model().updatePage(
                    JSON.parse(root.querySelector("[data-registry-results]").dataset.registryPage),
                );
            }
        });
    }
    let composing = false;

    const search = new RegistryLiveSearch({
        pending() {
            model().refreshing = true;
            const results = root.querySelector("[data-registry-results]");
            results.inert = true;
            results.setAttribute("aria-busy", "true");
            loading.hidden = false;
            error.hidden = true;
        },
        apply(html, url) {
            const document = new DOMParser().parseFromString(html, "text/html");
            const next = document.querySelector(caseloadView ? "#rlcr-caseload-results[data-registry-results]" : "[data-registry-results]");
            if (!next) throw new Error("Invalid Registry response");
            if (caseloadView) {
                window.Alpine.mutateDom(() => {
                    const previous = root.querySelector("[data-registry-results]");
                    window.Alpine.destroyTree(previous);
                    previous.replaceWith(next);
                    window.Alpine.initTree(next);
                });
                caseloadView.value = new URL(url).searchParams.get("view") === "grid" ? "grid" : "list";
                form.querySelectorAll(".rlcr-view-switch button").forEach((button) => {
                    const active = button.value === caseloadView.value;
                    button.classList.toggle("is-selected", active);
                    button.setAttribute("aria-pressed", String(active));
                });
                window.history.replaceState(window.history.state, "", url);
                return;
            }
            const heading = document.querySelector("[data-registry-caseload-heading]");
            if (!heading) throw new Error("Invalid Registry response");
            const page = JSON.parse(next.dataset.registryPage);
            if (
                !Array.isArray(page.archiveIds) ||
                !Array.isArray(page.selectableIds) ||
                !page.assignmentRecords ||
                typeof page.assignmentRecords !== "object" ||
                !page.selectionRecords ||
                typeof page.selectionRecords !== "object"
            ) {
                throw new Error("Invalid Registry permissions");
            }

            // Keep the Alpine selection owner, search field, and toolbar mounted.
            const folderScroll = root.querySelector("[data-registry-folders]")?.scrollLeft;
            window.Alpine.mutateDom(() => {
                const previous = root.querySelector("[data-registry-results]");
                window.Alpine.destroyTree(previous);
                previous.replaceWith(next);
                root.querySelector("[data-registry-caseload-heading]").replaceWith(heading);
                const folders = heading.querySelector("[data-registry-folders]");
                if (folders && folderScroll !== undefined) folders.scrollLeft = folderScroll;
                const grid = new URL(url).searchParams.get("view") === "grid";
                form.elements.namedItem("view").value = grid ? "grid" : "";
                model().mode = grid ? "cards" : "list";
                model().updatePage(page);
                window.Alpine.initTree(next);
            });

            root.dispatchEvent(
                new CustomEvent("registry-page-updated", {
                    bubbles: true,
                    detail: { assignmentRecords: page.assignmentRecords },
                }),
            );
            const assignmentForm = root.querySelector("[data-assignment-form]");
            if (assignmentForm) {
                const action = new URL(assignmentForm.action);
                action.search = new URL(url).search;
                assignmentForm.action = action.href;
            }
            const create = root.querySelector("[data-registry-create]");
            if (create) create.href = page.createUrl;
            const clearFilters = root.querySelector("[data-registry-clear-filters]");
            if (clearFilters) clearFilters.href = next.dataset.registryClearUrl;
            const tab = root.querySelector("[data-registry-tab]");
            const firstPage = new URL(url);
            firstPage.searchParams.delete("page");
            const caseloadTab = root.querySelector("[data-caseload-tab]");
            let activeTab = tab;
            if (caseloadTab) {
                firstPage.searchParams.delete("caseworker");
                const inCaseload = Boolean(heading.querySelector("[data-selected-caseload]"));
                if (inCaseload) activeTab = caseloadTab;
                caseloadTab.removeAttribute("aria-current");
            }
            tab?.removeAttribute("aria-current");
            activeTab?.setAttribute("aria-current", "page");
            firstPage.searchParams.delete("status");
            if (tab) tab.href = firstPage.href;
            window.history.replaceState(window.history.state, "", url);
        },
        failed() {
            error.hidden = false;
        },
        settled(applied) {
            loading.hidden = true;
            if (applied || caseloadView) {
                model().refreshing = false;
                const results = root.querySelector("[data-registry-results]");
                results.inert = false;
                results.setAttribute("aria-busy", "false");
            }
        },
    });

    const refresh = (debounce = false) => {
        const url = new URL(registrySearchUrl(form));
        if (caseloadView) url.searchParams.set("view", caseloadView.value);
        search.change(url.href, { debounce, composing });
    };
    listen(input, "input", (event) => {
        composing = event.isComposing || composing;
        refresh(true);
    });
    listen(input, "compositionstart", () => {
        composing = true;
        refresh(true);
    });
    listen(input, "compositionend", () => {
        composing = false;
        refresh(true);
    });
    listen(input, "keydown", (event) => {
        if (event.key === "Enter" && (composing || event.isComposing || event.keyCode === 229))
            event.preventDefault();
    });
    listen(form, "change", (event) => {
        if (["caseworker", "status"].includes(event.target.name)) refresh();
    });
    listen(form, "submit", (event) => {
        event.preventDefault();
        if (composing) return;
        if (caseloadView && event.submitter?.name === "view") caseloadView.value = event.submitter.value;
        refresh();
    });
    listen(root.querySelector("[data-clear-beneficiary-search]"), "click", () => {
        composing = false;
        input.value = "";
        window.Alpine.$data(input.closest(".rlcr-search-wrap")).term = "";
        input.focus();
        refresh();
    });
    listen(root, "registry-view-change", (event) => {
        if (event.detail === model().mode || model().refreshing || composing) return;
        const url = new URL(window.location.href);
        if (event.detail === "cards") url.searchParams.set("view", "grid");
        else url.searchParams.delete("view");
        search.change(url.href);
    });
    listen(root.querySelector("[data-registry-retry]"), "click", () => search.change(search.url));
    const folders = root.querySelector("[data-registry-folders]");
    const selectedFolder = folders?.querySelector('[aria-current="true"]');
    if (selectedFolder && selectedFolder.getBoundingClientRect().right > folders.getBoundingClientRect().right) {
        folders.scrollLeft = selectedFolder.getBoundingClientRect().left - folders.getBoundingClientRect().left;
    }
    root.addEventListener("wheel", (event) => {
        const strip = event.target.closest("[data-registry-folders]");
        if (!strip || event.ctrlKey || event.shiftKey || event.deltaX || !event.deltaY) return;
        const before = strip.scrollLeft;
        const scale = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? strip.clientWidth : 1;
        strip.scrollLeft += event.deltaY * scale;
        if (strip.scrollLeft !== before) event.preventDefault();
    }, { passive: false, signal: lifetime.signal });
    listen(root, "click", (event) => {
        const link = event.target.closest(".rlcr-page-links a, [data-registry-navigation]");
        if (
            !link ||
            event.defaultPrevented ||
            event.button !== 0 ||
            event.metaKey ||
            event.ctrlKey ||
            event.shiftKey ||
            event.altKey
        )
            return;
        event.preventDefault();
        const url = new URL(link.href);
        registryRestoreFilters(form, url);
        window.Alpine.$data(input.closest(".rlcr-search-wrap")).term = input.value;
        search.change(url.href);
    });

    return () => {
        lifetime.abort();
        search.destroy();
    };
}

if (typeof document !== "undefined") {
    let cleanup;
    let activeRoot;
    let cleanupForm;
    let activeForm;
    const initialize = () => {
        const form = document.querySelector("[data-beneficiary-unsaved]");
        if (form !== activeForm) {
            cleanupForm?.();
            activeForm = form;
            cleanupForm = form ? watchBeneficiaryForm(form) : null;
        }
        const root = document.querySelector("[data-registry-selection]");
        if (root === activeRoot) return;
        cleanup?.();
        activeRoot = root;
        cleanup = root ? mountRegistry(root) : null;
    };
    if (document.readyState === "loading")
        document.addEventListener("DOMContentLoaded", initialize, { once: true });
    else initialize();
    document.addEventListener("livewire:navigated", initialize);
    document.addEventListener("livewire:navigating", () => {
        cleanup?.();
        cleanup = null;
        activeRoot = null;
    });
}
