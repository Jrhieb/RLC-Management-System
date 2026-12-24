// Hinahati ang mahabang form sa mga hakbang. Kapag walang JavaScript, buo pa rin ang form at gumagana.
import { formValues } from "./form-guard.js";

const ENTER_ONLY = "input:not([type=file], [type=button], [type=submit]), select";

/** @param {{ validity: { valueMissing: boolean }, validationMessage: string }} field */
export function fieldMessage(field, label) {
    const name = label.replace(/\s*\*\s*$/, "").trim();
    return field.validity.valueMissing ? "Enter the " + name.charAt(0).toLowerCase() + name.slice(1) + "." : field.validationMessage;
}

/** The first step that holds a field the server refused, or the first step. */
export function stepOfErrors(names, stepsOfFields) {
    const found = names.map(name => stepsOfFields[name]).filter(step => step !== undefined);
    return found.length ? Math.min(...found) : 0;
}

export function setUpSteps(form) {
    if (form.dataset.stepsReady) return;
    form.dataset.stepsReady = "true";
    const titles = JSON.parse(form.dataset.formSteps);
    const parts = [...form.querySelectorAll("[data-step]")];
    const last = titles.length - 1;
    const submit = form.querySelector("[type=submit]");
    const actions = submit.parentElement;
    const review = form.querySelector("dl[data-step-review]");
    const labelOf = field => form.querySelector(`label[for="${field.id}"]`)?.textContent ?? field.name;
    const stepOf = field => Number(field.closest("[data-step]")?.dataset.step ?? 0);
    let current = 0;

    const head = document.createElement("div");
    head.className = "rlc-steps";
    head.innerHTML = '<p tabindex="-1"><span></span><span class="sr-only"></span></p><div aria-hidden="true">' + "<i></i>".repeat(titles.length) + "</div>";
    form.prepend(head);

    const makeButton = (label, className) => {
        const button = document.createElement("button");
        button.type = "button";
        button.textContent = label;
        button.className = className;
        return button;
    };
    const back = makeButton("Back", "rounded-xl border border-zinc-300 px-6 py-3 text-sm font-semibold dark:border-zinc-600");
    const next = makeButton("Next", submit.className);
    actions.prepend(back, next);
    form.noValidate = true;

    function say(field, message) {
        const id = field.id + "-step-error";
        document.getElementById(id)?.remove();
        field.toggleAttribute("aria-invalid", false);
        const others = (field.getAttribute("aria-describedby") ?? "").split(" ").filter(item => item && item !== id);
        if (message) {
            const line = document.createElement("p");
            line.id = id;
            line.className = "mt-2 text-sm text-red-600 dark:text-red-400";
            line.textContent = message;
            field.after(line);
            field.setAttribute("aria-invalid", "true");
            others.push(id);
        }
        if (others.length) field.setAttribute("aria-describedby", others.join(" ")); else field.removeAttribute("aria-describedby");
    }

    function check(step) {
        const fields = [...form.elements].filter(field => field.id && field.willValidate && stepOf(field) === step);
        fields.forEach(field => say(field, field.checkValidity() ? "" : fieldMessage(field, labelOf(field))));
        const wrong = fields.find(field => !field.checkValidity());
        wrong?.focus();
        return !wrong;
    }

    function fillReview() {
        const values = formValues(form);
        review.replaceChildren(...JSON.parse(review.dataset.stepReview).map(([name, label]) => {
            const row = document.createElement("div");
            const term = document.createElement("dt");
            const value = document.createElement("dd");
            term.textContent = label;
            value.textContent = String(values[name] ?? form.elements[name]?.value ?? "").trim() || "—";
            row.append(term, value);
            return row;
        }));
    }

    function show(step, focus = true) {
        current = step;
        parts.forEach(part => { part.hidden = Number(part.dataset.step) !== step; });
        head.querySelector("span").textContent = `Step ${step + 1} of ${titles.length}`;
        head.querySelector(".sr-only").textContent = ": " + titles[step];
        head.querySelectorAll("i").forEach((bar, index) => bar.classList.toggle("is-on", index <= step));
        back.hidden = step === 0;
        next.hidden = step === last;
        submit.hidden = step !== last;
        if (step === last && review) fillReview();
        if (focus) {
            head.querySelector("p").focus({ preventScroll: true });
            head.scrollIntoView({ block: "nearest" });
        }
    }

    next.addEventListener("click", () => { if (check(current)) show(current + 1); });
    back.addEventListener("click", () => show(current - 1));
    form.addEventListener("input", event => { if (event.target.getAttribute("aria-invalid") === "true" && event.target.checkValidity()) say(event.target, ""); });
    form.addEventListener("keydown", event => {
        if (event.key !== "Enter" || current === last || !event.target.matches(ENTER_ONLY)) return;
        event.preventDefault();
        next.click();
    });
    // Runs before the other submit listeners, so a form with a missing field is never marked as sent.
    form.addEventListener("submit", event => {
        const wrong = [...form.elements].find(field => field.id && field.willValidate && !field.checkValidity());
        if (!wrong) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        show(stepOf(wrong), false);
        check(stepOf(wrong));
    }, true);
    form.addEventListener("reset", () => show(0, false));

    const stepsOfFields = Object.fromEntries([...form.elements].filter(field => field.name && field.closest("[data-step]")).map(field => [field.name, stepOf(field)]));
    show(stepOfErrors(JSON.parse(form.dataset.stepErrors || "[]"), stepsOfFields), false);
}

export function formSteps() {
    const initialize = () => document.querySelectorAll("form[data-form-steps]").forEach(setUpSteps);
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", initialize, { once: true });
    else initialize();
    document.addEventListener("livewire:navigated", initialize);
}
