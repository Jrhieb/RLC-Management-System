import assert from "node:assert/strict";
import test from "node:test";
import { fieldMessage, stepOfErrors } from "../../Frontend/js/form-steps.js";

test("a missing field is named in the message", () => {
    assert.equal(fieldMessage({ validity: { valueMissing: true }, validationMessage: "" }, "\n  Beneficiary ID *\n"), "Enter the beneficiary ID.");
    assert.equal(fieldMessage({ validity: { valueMissing: false }, validationMessage: "Too long" }, "School"), "Too long");
});

test("the form opens on the earliest step the server refused", () => {
    const steps = { full_name: 0, guardian_contact: 1, nfc_uid: 3 };
    assert.equal(stepOfErrors(["nfc_uid", "guardian_contact"], steps), 1);
    assert.equal(stepOfErrors(["unknown"], steps), 0);
    assert.equal(stepOfErrors([], steps), 0);
});
