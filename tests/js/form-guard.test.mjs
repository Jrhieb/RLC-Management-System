import assert from "node:assert/strict";
import test from "node:test";
import { fillForm, formValues, readFormDraft } from "../../Frontend/js/form-guard.js";

function field(name, type, value = "", checked = false) {
    return { name, type, value, checked, changes: 0, matches: () => true, dispatchEvent(event) { if (event.type === "change") this.changes++; } };
}

function memory() {
    const kept = new Map();
    return { getItem: key => kept.get(key) ?? null, setItem: (key, value) => kept.set(key, value), removeItem: key => kept.delete(key) };
}

test("a kept form leaves out passwords, files, tokens and other hidden values", () => {
    const form = { elements: [
        field("_token", "hidden", "secret"), field("password", "password", "secret"), field("photo", "file", "C:\\a.jpg"),
        field("title", "text", "Bible class"), field("consent", "checkbox", "1", true),
    ] };
    assert.deepEqual(formValues(form), [["title", "Bible class", false], ["consent", "1", true]]);
});

test("restoring matches repeated names by position and only announces real changes", () => {
    const first = field("remarks", "textarea"), second = field("remarks", "textarea"), same = field("title", "text", "Same");
    const yes = field("answer", "radio", "yes"), no = field("answer", "radio", "no", true);
    fillForm({ elements: [first, second, same, yes, no] }, [
        ["remarks", "one", false], ["remarks", "two", false], ["title", "Same", false], ["answer", "yes", true], ["answer", "no", false], ["removed", "x", false],
    ]);
    assert.deepEqual([first.value, second.value, yes.checked, no.checked], ["one", "two", true, false]);
    assert.equal(same.changes, 0);
    assert.equal(first.changes, 1);
});

test("a kept form is dropped after twelve hours", () => {
    const original = globalThis.window;
    globalThis.window = { sessionStorage: memory() };
    try {
        window.sessionStorage.setItem("rlc-form-draft", JSON.stringify({ user: "1", at: 1_000, values: [] }));
        assert.equal(readFormDraft(2_000).user, "1");
        assert.equal(readFormDraft(1_000 + 12 * 3_600_000), null);
        assert.equal(window.sessionStorage.getItem("rlc-form-draft"), null);
    } finally {
        globalThis.window = original;
    }
});
