import assert from "node:assert/strict";
import { mkdtemp, realpath, rm } from "node:fs/promises";
import os from "node:os";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { build } from "vite-plus";

// Gumagamit ng empty temporary envDir para parehong walang project .env na ilo-load ang Vite at Laravel plugin.
const root = fileURLToPath(new URL("../", import.meta.url));
const temporaryRoot = await realpath(os.tmpdir());
const directory = await mkdtemp(path.join(temporaryRoot, "rlcp-public-build-"));
try {
    await build({ root, configFile: path.join(root, "vite.config.js"), envDir: directory });
} finally {
    // I-check muna ang resolved path at prefix para ang temporary folder lang ng build ang malinis.
    const target = await realpath(directory);
    assert.equal(path.dirname(target), temporaryRoot);
    assert.ok(path.basename(target).startsWith("rlcp-public-build-"));
    await rm(target, { recursive: true, force: true });
}
