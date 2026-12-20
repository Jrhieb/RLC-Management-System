import assert from "node:assert/strict";
import { spawn } from "node:child_process";
import { mkdir, mkdtemp, readFile, realpath, rm, writeFile } from "node:fs/promises";
import os from "node:os";
import path from "node:path";
import { fileURLToPath } from "node:url";
import test from "node:test";

// Offline CDP checks with an existing Chromium browser; no browser dependencies.
// Every page request is intercepted. Only the isolated PHP fixture and allowlisted
// public build/image files can be read. The running Laravel app is never contacted.
// Public fixtures ang gamit para ma-check ang navigation at page behavior sa isolated browser.
const binary = process.env.HOMEPAGE_UI_BROWSER;
const fixtureDirectory = process.env.HOMEPAGE_UI_FIXTURES;
const workspace = fileURLToPath(new URL("../../", import.meta.url));
const origin = "http://rlcp-homepage.test";
const delay = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

test("public homepage in an isolated browser", { skip: !binary || !fixtureDirectory, timeout: 240000 }, async (t) => {
    const temporaryRoot = await realpath(os.tmpdir());
    const fixtures = await realpath(fixtureDirectory);
    assert.ok(fixtures.toLowerCase().startsWith(temporaryRoot.toLowerCase() + path.sep));
    assert.ok(path.basename(fixtures).startsWith("rlcp-public-ui-"));
    const html = await readFile(path.join(fixtures, "homepage.html"));
    const manifest = JSON.parse(await readFile(path.join(workspace, "public/build/manifest.json"), "utf8"));
    const publicRoot = await realpath(path.join(workspace, "public"));
    const screenshots = process.env.HOMEPAGE_UI_SCREENSHOTS || path.join(workspace, "docs/qa/public-homepage");
    const profile = await mkdtemp(path.join(temporaryRoot, "rlcp-homepage-browser-"));
    const pending = new Map();
    const errors = [];
    const requests = [];
    const cancelled = new Set();
    const expiredRequests = [];
    let browser, socket, nextId = 0, browserError = "";
    function command(method, params = {}) {
        return new Promise((resolve, reject) => {
            const id = ++nextId;
            const timer = setTimeout(() => { pending.delete(id); reject(new Error(`CDP timeout: ${method}`)); }, 10000);
            pending.set(id, { resolve, reject, timer });
            socket.send(JSON.stringify({ id, method, params }));
        });
    }
    async function evaluate(expression) {
        const result = await command("Runtime.evaluate", { expression, returnByValue: true, awaitPromise: true });
        if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description ?? result.exceptionDetails.text);
        return result.result.value;
    }
    async function until(expression) {
        for (let attempt = 0; attempt < 100; attempt++) {
            if (await evaluate(expression)) return;
            await delay(50);
        }
        const state = await evaluate("({ path: location.pathname, ready: document.readyState, initialized: document.body.dataset.publicInitialized, active: document.activeElement?.id || document.activeElement?.tagName, dialogs: [...document.querySelectorAll('dialog[open]')].map(dialog => dialog.id), inert: document.querySelectorAll('[inert]').length })");
        throw new Error(`Browser state not reached: ${expression}; ${JSON.stringify(state)}; errors: ${errors.join(', ')}`);
    }
    async function viewport(width, height = 900) {
        await command("Emulation.setDeviceMetricsOverride", { width, height, deviceScaleFactor: 1, mobile: false });
        await delay(80);
    }
    async function key(keyName, options = {}) {
        const codes = { Tab: 9, Enter: 13, Escape: 27, " ": 32, Home: 36, End: 35, ArrowLeft: 37, ArrowRight: 39 };
        const text = keyName === "Enter" ? "\r" : keyName === " " ? " " : undefined;
        await command("Input.dispatchKeyEvent", { type: text ? "keyDown" : "rawKeyDown", key: keyName, code: keyName === " " ? "Space" : keyName, windowsVirtualKeyCode: codes[keyName], text, unmodifiedText: text, ...options });
        await command("Input.dispatchKeyEvent", { type: "keyUp", key: keyName, code: keyName === " " ? "Space" : keyName, windowsVirtualKeyCode: codes[keyName], ...options });
    }
    async function navigate(hash = "", pathname = "/about") {
        await command("Page.navigate", { url: origin + pathname + hash });
        await until("document.readyState === 'complete' && !!document.querySelector('[data-public-home]')");
    }
    async function loadAllImages() {
        await evaluate("document.querySelectorAll('img').forEach(image => image.loading = 'eager')");
        await until("[...document.images].every(image => image.complete && image.naturalWidth > 0)");
        await evaluate("Promise.all([...document.images].map(image => image.decode())).then(() => true)");
        await evaluate("document.fonts.ready.then(() => true)");
    }
    async function screenshot(name) {
        await loadAllImages();
        // Exercise lazy/reveal behavior throughout the page before the full capture.
        const height = await evaluate("document.documentElement.scrollHeight");
        for (let y = 0; y < height; y += 750) {
            await evaluate(`window.scrollTo({ top: ${y}, behavior: 'instant' })`);
            await delay(20);
        }
        await evaluate("window.scrollTo({ top: 0, behavior: 'instant' })");
        await delay(550);
        const size = (await command("Page.getLayoutMetrics")).cssContentSize;
        // Chromium removes the scrollbar while capturing; retain the full viewport
        // width so the right edge is not clipped by the former scrollbar gutter.
        const captureWidth = Math.max(size.width, await evaluate("innerWidth"));
        const result = await command("Page.captureScreenshot", { format: "png", captureBeyondViewport: true, clip: { x: 0, y: 0, width: captureWidth, height: size.height, scale: 1 } });
        await writeFile(path.join(screenshots, name + ".png"), Buffer.from(result.data, "base64"));
    }
    async function intercept(params) {
        const url = new URL(params.request.url);
        const pathname = decodeURIComponent(url.pathname);
        requests.push({ path: pathname, method: params.request.method });
        let body, type = "text/html; charset=utf-8";
        const bootstrapAsset = url.origin === "http://localhost" && pathname.startsWith("/build/");
        if ((url.origin !== origin && !bootstrapAsset) || params.request.method !== "GET") {
            throw new Error("A page attempted a request outside the isolated public fixture.");
        }
        if (pathname === "/") body = await readFile(path.join(fixtures, "landing.html"));
        else if (/^\/livewire-[a-f0-9]+\/livewire\.min\.js$/.test(pathname)) {
            body = await readFile(path.join(workspace, "vendor/livewire/livewire/dist/livewire.min.js"));
            type = "text/javascript";
        }
        else if (pathname === "/contact") body = await readFile(path.join(fixtures, "contact.html"));
        else if (pathname === "/about") body = await readFile(path.join(fixtures, "about.html"));
        else if (pathname === "/staff/sign-in-code") body = await readFile(path.join(fixtures, "staff-email-challenge.html"));
        else if (pathname === "/programs") body = await readFile(path.join(fixtures, "programs.html"));
        else if (pathname === "/community/activities") body = await readFile(path.join(fixtures, "activities.html"));
        else if (pathname === "/application") body = await readFile(path.join(fixtures, "application.html"));
        else if (pathname === "/favicon.ico") body = Buffer.alloc(0);
        else if (pathname === "/scope-probe") {
            body = Buffer.from('<!doctype html><html><head><title>Scope probe</title></head><body><main><h1>Staff scope probe</h1><button id="probe">Staff action</button><nav id="public-navigation">Unrelated navigation</nav></main></body></html>');
        } else if (pathname.startsWith("/build/") || pathname.startsWith("/images/homepage/") || pathname.startsWith("/images/Image assets/") || pathname.startsWith("/images/about-posts/") || pathname === "/images/branding/rlc-logo.png") {
            const target = path.resolve(publicRoot, "." + pathname);
            assert.ok(target.startsWith(publicRoot + path.sep));
            const realTarget = await realpath(target);
            assert.ok(realTarget.startsWith(publicRoot + path.sep));
            body = await readFile(realTarget);
            type = ({ ".css": "text/css", ".js": "text/javascript", ".svg": "image/svg+xml", ".png": "image/png", ".jpg": "image/jpeg", ".woff": "font/woff", ".woff2": "font/woff2" })[path.extname(target)] || "application/octet-stream";
        } else throw new Error(`Unexpected request: ${pathname}`);
        await command("Fetch.fulfillRequest", { requestId: params.requestId, responseCode: 200, responseHeaders: [{ name: "Content-Type", value: type }, { name: "Access-Control-Allow-Origin", value: origin }], body: body.toString("base64") });
    }
    try {
        await mkdir(screenshots, { recursive: true });
        browser = spawn(binary, ["--headless=new", "--disable-gpu", "--disable-extensions", "--disable-background-networking", "--disable-component-update", "--no-first-run", "--no-default-browser-check", "--remote-debugging-port=0", `--user-data-dir=${profile}`, "about:blank"], { windowsHide: true, stdio: ["ignore", "ignore", "pipe"] });
        browser.on("error", (error) => { browserError = error.message; });
        browser.stderr.on("data", () => {});
        let port;
        for (let attempt = 0; attempt < 150 && !port; attempt++) {
            if (browserError || browser.exitCode !== null) break;
            try { port = Number((await readFile(path.join(profile, "DevToolsActivePort"), "utf8")).split("\n")[0]); }
            catch { await delay(100); }
        }
        assert.ok(port, `Installed Chromium browser must start: ${browserError}`);
        const pages = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
        socket = new WebSocket(pages.find((page) => page.type === "page").webSocketDebuggerUrl);
        await new Promise((resolve, reject) => { socket.addEventListener("open", resolve, { once: true }); socket.addEventListener("error", reject, { once: true }); });
        socket.addEventListener("message", (event) => {
            const message = JSON.parse(event.data);
            if (message.method === "Network.loadingFailed" && message.params.canceled) {
                cancelled.add(message.params.requestId);
            }
            if (message.method === "Fetch.requestPaused") {
                intercept(message.params).catch(async (error) => {
                    // Chromium may cancel in-flight image requests when a test navigates away.
                    if (error.message === "Invalid InterceptionId." && message.params.networkId) {
                        expiredRequests.push(message.params);
                        return;
                    }
                    errors.push(error.message);
                    await command("Fetch.failRequest", { requestId: message.params.requestId, errorReason: "BlockedByClient" }).catch(() => {});
                });
            }
            if (message.method === "Runtime.exceptionThrown") errors.push(message.params.exceptionDetails.text);
            if (message.method === "Runtime.consoleAPICalled" && message.params.type === "error") errors.push("Console error");
            if (message.method === "Log.entryAdded" && message.params.entry.level === "error") errors.push(message.params.entry.text);
            const item = pending.get(message.id);
            if (!item) return;
            clearTimeout(item.timer); pending.delete(message.id);
            if (message.error) item.reject(new Error(message.error.message)); else item.resolve(message.result);
        });
        await command("Page.enable");
        await command("Network.enable");
        await command("Runtime.enable");
        await command("Log.enable");
        await command("Fetch.enable", { patterns: [{ urlPattern: "*" }] });
        await viewport(1440);
        await navigate();
        await until("document.body.dataset.publicInitialized === 'true'");
        await loadAllImages();

        await t.test("desktop, tablet and mobile layouts load images without overflow", async () => {
            for (const width of [1440, 1024, 768, 390, 320]) {
                await viewport(width);
                const layout = await evaluate(`({ width: innerWidth, clientWidth: document.documentElement.clientWidth, scrollWidth: document.documentElement.scrollWidth, contentWidth: document.querySelector('.public-container').getBoundingClientRect().width, heroVisible: getComputedStyle(document.querySelector('h1')).opacity, columns: getComputedStyle(document.querySelector('.public-card-grid')).gridTemplateColumns.split(' ').length })`);
                assert.ok(layout.scrollWidth <= layout.clientWidth, `No horizontal overflow at ${width}px: ${JSON.stringify(layout)}`);
                assert.ok(layout.contentWidth <= 1200);
                assert.equal(layout.heroVisible, "1");
                assert.equal(layout.columns, width <= 700 ? 1 : 3);
            }
            const header = "document.querySelector('[data-public-header]')";
            assert.equal(await evaluate(`getComputedStyle(${header}).backdropFilter`), "blur(8px)");
            await evaluate("window.scrollTo({ top: 240, behavior: 'instant' })");
            await until(`getComputedStyle(${header}).backdropFilter === 'blur(20px)'`);
            assert.equal(await evaluate(`${header}.getBoundingClientRect().top`), 12);
            await evaluate("window.scrollTo({ top: 0, behavior: 'instant' })");
            await viewport(1440);
            await screenshot("desktop");
            await viewport(768, 1024);
            await screenshot("tablet");
            await viewport(390, 844);
            await screenshot("mobile");
        });

        await t.test("keyboard mobile menu, Escape, focus, outside dismissal and resize", async () => {
            assert.equal(await evaluate("document.querySelector('[data-menu-toggle]').getAttribute('aria-expanded')"), "false");
            assert.equal(await evaluate("document.getElementById('public-navigation').hidden"), true);
            await evaluate("document.querySelector('[data-menu-toggle]').focus()");
            await key("Enter");
            assert.equal(await evaluate("document.querySelector('[data-menu-toggle]').getAttribute('aria-expanded')"), "true");
            await key("Tab");
            assert.equal(await evaluate("new URL(document.activeElement.href).pathname"), "/");
            assert.equal(await evaluate("getComputedStyle(document.activeElement).outlineStyle"), "solid");
            await key("Escape");
            assert.equal(await evaluate("document.activeElement.matches('[data-menu-toggle]')"), true);
            assert.equal(await evaluate("document.getElementById('public-navigation').hidden"), true);
            await key("Enter");
            await key("Tab");
            await key("Tab");
            await key("Tab");
            await key("Tab");
            await key("Enter");
            await until("location.pathname === '/community/activities' && document.body?.dataset.publicInitialized === 'true'");
            await evaluate("Promise.all([...document.querySelectorAll('.feature-slide img')].map(img => { img.loading = 'eager'; return img.decode(); })).then(() => true)");
            await navigate("#contact");
            await until("document.body.dataset.publicInitialized === 'true'");
            await evaluate("document.querySelector('[data-menu-toggle]').click(); document.querySelector('[data-public-navigation] a[href$=\"/contact\"]').click()");
            await until("location.pathname === '/contact' && document.body?.dataset.publicInitialized === 'true'");
            assert.equal(await evaluate("document.getElementById('public-navigation').hidden"), true);
            await evaluate("document.querySelector('[data-menu-toggle]').click(); document.querySelector('h1').click()");
            assert.equal(await evaluate("document.getElementById('public-navigation').hidden"), true);
            await viewport(1440);
            assert.equal(await evaluate("document.getElementById('public-navigation').hidden"), false);
            await evaluate("document.querySelector('#public-navigation a').focus()");
            await viewport(390, 844);
            assert.equal(await evaluate("document.activeElement.matches('[data-menu-toggle]')"), true);
            assert.equal(await evaluate("document.querySelector('[data-menu-toggle]').getAttribute('aria-expanded')"), "false");
        });

        await t.test("tabs support arrows, Home, End, Space, click and direct fragments", async () => {
            await navigate();
            await until("document.body.dataset.publicInitialized === 'true'");
            await evaluate("document.getElementById('tab-story').focus()");
            await key("ArrowRight");
            assert.equal(await evaluate("document.activeElement.id"), "tab-mission");
            assert.equal(await evaluate("document.getElementById('our-mission').hidden"), false);
            assert.equal(await evaluate("document.getElementById('tab-mission').getAttribute('aria-selected')"), "true");
            await key("End");
            assert.equal(await evaluate("document.activeElement.id"), "tab-vision");
            await key("Home");
            assert.equal(await evaluate("document.activeElement.id"), "tab-story");
            await key("ArrowLeft");
            await key(" ");
            assert.equal(await evaluate("document.getElementById('our-vision').hidden"), false);
            assert.equal(await evaluate("document.querySelectorAll('[role=tab][tabindex=\"0\"]').length"), 1);
            await key("Tab");
            assert.equal(await evaluate("document.activeElement.id"), "our-vision");
            await evaluate("document.getElementById('tab-story').click()");
            assert.equal(await evaluate("document.getElementById('our-story').hidden"), false);
            await evaluate("location.hash = '#our-mission'");
            await until("document.getElementById('tab-mission').getAttribute('aria-selected') === 'true'");
            await navigate("#our-vision");
            await until("document.getElementById('our-vision').hidden === false");
        });

        await t.test("CTAs resolve and program details work with the keyboard", async () => {
            const invalid = await evaluate(`Array.from(document.querySelectorAll('a')).filter(link => link.hash === '#staff-login' && link.matches('[data-staff-login-open]') ? !document.getElementById('staff-login-dialog') : link.hash ? !document.getElementById(link.hash.slice(1)) : !['/', '/login', '/register', '/register/policy/privacy', '/register/policy/terms', '/forgot-password', '/application', '/about', '/programs', '/community/activities', '/sitemap', '/contact'].includes(new URL(link.href).pathname)).map(link => link.getAttribute('href'))`);
            assert.deepEqual(invalid, []);
            await evaluate("document.querySelector('summary').focus()");
            await key("Enter");
            assert.equal(await evaluate("document.querySelector('details').open"), true);
            await key("Enter");
            assert.equal(await evaluate("document.querySelector('details').open"), false);
            const links = await evaluate("[...document.querySelectorAll('a.public-button[href^=\"#\"]')].map(link => link.getAttribute('href'))");
            for (const href of links) {
                await evaluate(`document.querySelector('a.public-button[href="${href}"]').click()`);
                await until(`location.hash === '${href}'`);
            }
        });

        await t.test("public theme works with keyboard and leaves staff appearance unchanged", async () => {
            await viewport(1440); await navigate();
            await evaluate("localStorage.setItem('flux.appearance', 'light'); document.querySelector('[data-public-theme-toggle]').focus()");
            const previous = await evaluate("document.body.dataset.publicTheme");
            await key(" ");
            assert.notEqual(await evaluate("document.body.dataset.publicTheme"), previous);
            assert.equal(await evaluate("document.querySelector('[data-public-theme-toggle]').getAttribute('aria-pressed')"), previous === "light" ? "true" : "false");
            assert.equal(await evaluate("localStorage.getItem('flux.appearance')"), "light");
            const next = await evaluate("document.body.dataset.publicTheme");
            await navigate();
            assert.equal(await evaluate("document.body.dataset.publicTheme"), next);
            await screenshot("desktop-dark");
            await evaluate("document.querySelector('[data-public-theme-toggle]').click()");
        });

        await t.test("Log In retains the existing dialog, named-route fallback and focus behavior", async () => {
            await evaluate("document.querySelector('.public-nav-login').focus()");
            assert.equal(await evaluate("new URL(document.querySelector('.public-nav-login').href).pathname"), "/login");
            await key("Enter");
            await until("document.querySelector('#staff-login-dialog').open");
            assert.equal(await evaluate("document.activeElement.id"), "staff-login-email");
            await evaluate("document.querySelector('#staff-login-dialog').addEventListener('close', event => event.target.dataset.testClosed = 'true', { once: true })");
            await key("Escape");
            await until("!document.querySelector('#staff-login-dialog').open && document.querySelector('#staff-login-dialog').dataset.testClosed === 'true'");
            assert.equal(await evaluate("document.activeElement.matches('.public-nav-login')"), true);
        });

        await t.test("Staff password form submits through browser navigation", async () => {
            await navigate("", "/");
            await until("document.body.dataset.publicInitialized === 'true'");
            await evaluate("document.querySelector('.public-nav-login').click()");
            await until("document.querySelector('#staff-login-dialog').open");
            const result = await evaluate(`(() => {
                const button = document.querySelector('[data-login-submit]');
                const form = button.form;
                form.elements.email.value = 'staff@example.test';
                form.elements.password.value = 'test-password';
                const submissions = [];
                // Observe the navigation submit without sending credentials out of the fixture.
                form.addEventListener('submit', event => {
                    submissions.push({ native: !event.defaultPrevented, busy: form.getAttribute('aria-busy') });
                    event.preventDefault();
                });
                form.requestSubmit();
                form.requestSubmit();
                return { submissions, disabled: button.disabled, returnTo: form.elements.login_return_to.value };
            })()`);
            assert.deepEqual(result, {
                submissions: [{ native: true, busy: "true" }, { native: false, busy: "true" }],
                disabled: true,
                returnTo: "/",
            });
            await navigate();
        });

        await t.test("every public page opens its login popup from the header on desktop and mobile", async () => {
            for (const width of [1440, 390]) {
                await viewport(width);
                for (const pathname of ["/", "/about", "/programs", "/community/activities", "/application"]) {
                    await navigate("", pathname);
                    await until("document.body.dataset.publicInitialized === 'true'");
                    assert.equal(await evaluate("document.querySelectorAll('#staff-login-dialog').length"), 1, `${pathname} includes one login popup`);
                    const links = await evaluate("[...document.querySelectorAll('a')].filter(link => new URL(link.href).pathname === '/login' && !link.closest('dialog')).length");
                    assert.ok(links >= 1, `${pathname} exposes a login link`);
                    assert.equal(await evaluate("document.querySelector('footer [data-staff-login-open], footer [data-registration-open]')"), null);
                    for (let index = 0; index < links; index++) {
                        if (width === 390 && index === 0) {
                            await evaluate("document.querySelector('[data-menu-toggle]').click()");
                        }
                        await evaluate(`[...document.querySelectorAll('a')].filter(link => new URL(link.href).pathname === '/login' && !link.closest('dialog'))[${index}].focus()`);
                        await key("Enter");
                        await until("document.querySelector('#staff-login-dialog')?.open");
                        assert.equal(await evaluate("location.pathname"), pathname);
                        assert.equal(await evaluate("document.activeElement.id"), "staff-login-email");
                        if (pathname === "/" && index === 0) {
                            assert.equal(await evaluate("document.querySelector('#staff-auth-login-title').textContent"), "Log In");
                            assert.equal(await evaluate("getComputedStyle(document.querySelector('.staff-login-art')).display === 'none'"), width === 390);
                            assert.equal(await evaluate("document.querySelector('#staff-login-dialog').scrollWidth <= document.querySelector('#staff-login-dialog').clientWidth"), true);
                            if (width === 1440) {
                                await until("[...document.querySelectorAll('.staff-login-art img')].every(img => img.complete && img.naturalWidth > 0)");
                                await evaluate("Promise.all([...document.querySelectorAll('.staff-login-art img')].map(img => img.decode())).then(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(() => resolve(true)))) )");
                            }
                            await evaluate("Promise.all(document.querySelector('#staff-login-dialog').getAnimations().map(animation => animation.finished)).then(() => true)");
                            const clip = await evaluate("(() => { const { x, y, width, height } = document.querySelector('#staff-login-dialog').getBoundingClientRect(); return { x, y, width, height, scale: 1 }; })()");
                            const capture = await command("Page.captureScreenshot", { format: "png", clip });
                            await writeFile(path.join(screenshots, "staff-login-" + width + ".png"), Buffer.from(capture.data, "base64"));
                        }
                        // Wait for the close handler to restore focus before testing another opener.
                        await evaluate("document.querySelector('#staff-login-dialog').addEventListener('close', event => event.target.dataset.testClosed = 'true', { once: true }); delete document.querySelector('#staff-login-dialog').dataset.testClosed");
                        await key("Escape");
                        await until("!document.querySelector('#staff-login-dialog').open && document.querySelector('#staff-login-dialog').dataset.testClosed === 'true'");
                        const focusTarget = width === 390 && index === 0
                            ? "document.querySelector('[data-menu-toggle]')"
                            : `[...document.querySelectorAll('a')].filter(link => new URL(link.href).pathname === '/login' && !link.closest('dialog'))[${index}]`;
                        try {
                            await until(`document.activeElement === ${focusTarget}`);
                        } catch (error) {
                            const focused = await evaluate("document.activeElement.outerHTML");
                            throw new Error(`Login focus at ${width}px on ${pathname}: ${focused}`, { cause: error });
                        }
                    }
                }
            }
            await viewport(1440);
            await navigate();
        });

        await t.test("Staff email codes submit once and show verification progress", async () => {
            await command("Emulation.setFocusEmulationEnabled", { enabled: true });
            const dialog = "document.querySelector('#staff-login-dialog')";
            const dialogSize = `[${dialog}.offsetWidth, ${dialog}.offsetHeight]`;
            for (const width of [1440, 390]) {
                await viewport(width);
                await navigate("", "/");
                await evaluate("document.querySelector('.public-nav-login').click()");
                await until(`${dialog}.open`);
                const loginSize = await evaluate(dialogSize);
                if (width === 1440) {
                    await until("[...document.querySelectorAll('.staff-login-art img')].every(image => image.complete && image.naturalWidth > 0)");
                }
                await navigate("", "/staff/sign-in-code");
                await until("document.querySelector('[data-code-enhanced]') && document.activeElement.id === 'staff-email-verify-code'");
                const form = "document.querySelector('[data-staff-code-form]')";
                const submit = `${form}.querySelector('button[type=submit]')`;
                assert.deepEqual(await evaluate(dialogSize), loginSize);
                assert.equal(await evaluate("document.querySelector('#staff-email-code-help strong').textContent"), "j***@example.test");
                assert.equal(await evaluate("getComputedStyle(document.querySelector('.staff-login-art')).display === 'none'"), width === 390);
                if (width === 1440) {
                    await until("document.querySelector('.staff-code-devices').naturalWidth > 0");
                }
                assert.equal(await evaluate("document.querySelectorAll('.staff-code-slots span').length"), 6);
                const highlightedSlots = "[...document.querySelectorAll('.staff-code-slots span')].flatMap((slot, index) => getComputedStyle(slot).outlineStyle === 'solid' ? [index] : [])";
                assert.equal(await evaluate("getComputedStyle(document.querySelector('.staff-code-slots')).outlineStyle"), "none");
                assert.deepEqual(await evaluate(highlightedSlots), [0]);
                assert.equal(await evaluate("document.querySelector('#staff-login-dialog').scrollWidth <= document.querySelector('#staff-login-dialog').clientWidth"), true);
                assert.equal(await evaluate(`${submit}.disabled`), true);
                await evaluate(`window.codeSubmissions = []; ${form}.addEventListener('submit', event => {
                    if (!event.defaultPrevented) codeSubmissions.push(new FormData(event.target).get('code'));
                    event.preventDefault();
                }); true`);
                await command("Input.insertText", { text: "01234" });
                assert.deepEqual(await evaluate("codeSubmissions"), []);
                assert.equal(await evaluate(`${submit}.disabled`), true);
                assert.deepEqual(await evaluate(highlightedSlots), [5]);
                if (width === 1440) {
                    await key("ArrowLeft");
                    await until(`JSON.stringify(${highlightedSlots}) === '[4]'`);
                    await key("ArrowRight");
                    await until(`JSON.stringify(${highlightedSlots}) === '[5]'`);
                    await command("Input.insertText", { text: "5" });
                } else {
                    await evaluate(`(() => {
                        const clipboardData = new DataTransfer();
                        clipboardData.setData('text/plain', '012 345');
                        document.activeElement.dispatchEvent(new ClipboardEvent('paste', { clipboardData, cancelable: true }));
                        return true;
                    })()`);
                }
                await until(`${form}.getAttribute('aria-busy') === 'true'`);
                await evaluate(`${form}.requestSubmit()`);
                assert.deepEqual(await evaluate("codeSubmissions"), ["012345"]);
                assert.equal(await evaluate(`${submit}.disabled && !${submit}.querySelector('[data-login-submit-pending]').hidden`), true);
            }
            await viewport(1440);
            await navigate();
        });

        await t.test("Login links open the registration overlay", async () => {
            for (const width of [1440, 390]) {
                await viewport(width);
                for (const pathname of ["/", "/about", "/programs", "/community/activities", "/application"]) {
                    await navigate("", pathname);
                    await until("document.body.dataset.publicInitialized === 'true'");
                    assert.equal(await evaluate("document.querySelectorAll('[data-registration-dialog]').length"), 1, `${pathname} includes one registration popup`);
                    if (width === 390) await evaluate("document.querySelector('[data-menu-toggle]').click()");
                    await evaluate("document.querySelector('.public-nav-login').focus()");
                    await key("Enter");
                    await until("document.querySelector('#staff-login-dialog').open");
                    assert.equal(await evaluate("document.querySelector('.staff-login-apply a').textContent"), "Create an account");
                    assert.equal(await evaluate("new URL(document.querySelector('.staff-login-apply a').href).pathname"), "/register");
                    assert.equal(await evaluate("document.querySelector('.staff-login-apply a').hasAttribute('data-registration-open')"), true);
                    await evaluate("document.querySelector('.staff-login-apply a').click()");
                    await until("document.querySelector('[data-registration-dialog]').open && !document.querySelector('#staff-login-dialog').open");
                    await key("Escape");
                    await until("!document.querySelector('[data-registration-dialog]').open");
                    const focusTarget = width === 390 ? "[data-menu-toggle]" : ".public-nav-login";
                    await until(`document.activeElement.matches('${focusTarget}')`);
                    assert.equal(await evaluate("document.querySelectorAll('[inert]').length"), 0);
                }
            }
            await viewport(1440);
            await navigate();
        });

        await t.test("Home hero and dashboard preview work on desktop and mobile", async () => {
            await viewport(1440);
            await navigate("", "/");
            assert.equal(await evaluate("document.querySelector('h1').textContent"), "Risen Lord Church Management System");
            assert.equal(await evaluate("document.querySelector('[data-public-navigation] [aria-current]').textContent.trim()"), "Home");
            await until("document.querySelector('.landing-hero img').naturalWidth > 0");
            await evaluate("document.querySelector('[data-public-theme-toggle]').click()");
            assert.equal(await evaluate("getComputedStyle(document.querySelector('.landing-hero')).backgroundColor"), "rgb(33, 25, 22)");
            await evaluate("document.querySelector('[data-public-theme-toggle]').click()");

            await viewport(390, 844);
            assert.equal(await evaluate("document.documentElement.scrollWidth <= innerWidth"), true);
            await command("Emulation.setScriptExecutionDisabled", { value: true });
            await command("Page.reload", { ignoreCache: true });
            await until("document.readyState === 'complete' && !document.body.dataset.publicInitialized");
            assert.equal(await evaluate("document.querySelector('.landing-stories')"), null);
            assert.equal(await evaluate("!!document.querySelector('.staff-showcase')"), true);
            await command("Emulation.setScriptExecutionDisabled", { value: false });
            await viewport(1440);
            await navigate();
        });

        await t.test("Home reveals follow scroll and respect reduced motion", async () => {
            await viewport(1440, 900);
            await command("Emulation.setEmulatedMedia", { features: [{ name: "prefers-reduced-motion", value: "no-preference" }] });
            await navigate("", "/");
            for (const selector of [".landing-support", ".home-guide"]) {
                await evaluate("window.scrollTo({top: 0, behavior: 'instant'})");
                await until(`getComputedStyle(document.querySelector('${selector}')).opacity === '0'`);
                await evaluate(`document.querySelector('${selector}').scrollIntoView({block: 'start', behavior: 'instant'})`);
                await until(`getComputedStyle(document.querySelector('${selector}')).opacity === '1'`);
            }
            const photoTransform = "getComputedStyle(document.querySelector('.support-art:first-child')).transform";
            await evaluate("window.scrollTo({top: 0, behavior: 'instant'})");
            await until(`Math.abs(new DOMMatrix(${photoTransform}).a - 0.98) < 0.001`);
            await evaluate("document.querySelector('.support-gallery').scrollIntoView({block: 'start', behavior: 'instant'})");
            await until(`${photoTransform} === 'matrix(1, 0, 0, 1, 0, 0)'`);

            await command("Emulation.setEmulatedMedia", { features: [{ name: "prefers-reduced-motion", value: "reduce" }] });
            assert.equal(await evaluate(photoTransform), "none");
            assert.equal(await evaluate("[...document.querySelectorAll('.landing-support, .home-guide')].every(section => getComputedStyle(section).animationName === 'none' && getComputedStyle(section).opacity === '1')"), true);
            await command("Emulation.setEmulatedMedia", { features: [] });
        });

        await t.test("Home programs, preparation and FAQ stay usable across widths", async () => {
            await navigate("", "/");
            for (const width of [320, 390, 768, 1024, 1366, 1920]) {
                await viewport(width);
                assert.equal(await evaluate("document.documentElement.scrollWidth <= innerWidth"), true);
                assert.equal(await evaluate("document.querySelector('.public-nav-apply').getBoundingClientRect().right <= innerWidth"), true);
            }
            await viewport(390, 844);
            for (const topic of ["learning", "heart", "church"]) {
                await evaluate(`document.querySelector('[data-topic="${topic}"] summary').click()`);
                await until(`[...document.querySelectorAll('.support-art')].filter(i => getComputedStyle(i).visibility === 'visible').map(i => i.dataset.art).join() === '${topic}'`);
            }
            await evaluate("document.querySelectorAll('.home-checklist input').forEach(box => box.click())");
            assert.equal(await evaluate("document.querySelector('.home-checklist progress').position"), 1);
            await evaluate("document.querySelector('.home-faq input').value = 'consent'; document.querySelector('.home-faq input').dispatchEvent(new Event('input'))");
            assert.equal(await evaluate("document.querySelectorAll('.home-faq details:not([hidden])').length"), 1);
            await viewport(1440);
            await navigate();
        });

        await t.test("About preserves section anchors", async () => {
            await navigate("#care", "/about");
            await until("location.pathname === '/about' && document.body?.dataset.publicInitialized === 'true'");
            assert.equal(await evaluate("document.querySelector('main > section:first-child h1').id"), "hero-title");
            assert.equal(await evaluate("location.hash"), "#care");
            await command("Page.reload", { ignoreCache: true });
            await until("document.readyState === 'complete' && document.body.dataset.publicInitialized === 'true'");
            assert.equal(await evaluate("document.querySelector('[data-public-navigation] [aria-current]').textContent.trim()"), "About");
            assert.equal(await evaluate("document.querySelectorAll('[data-public-navigation] [aria-current]').length"), 1);
            assert.equal(await evaluate("document.querySelectorAll('main button, video, iframe, main form').length"), 0);
            assert.equal(await evaluate("document.querySelectorAll('.about-post').length"), 0);
            assert.equal(await evaluate("[...document.querySelectorAll('[role=img]')].every(image => image.getAttribute('aria-label'))"), true);
            for (const href of await evaluate("[...document.querySelectorAll('a')].filter(link => !link.closest('.about-post')).map(link => link.href)")) {
                const url = new URL(href);
                assert.equal(url.origin, origin);
                assert.ok(["/", "/about", "/programs", "/community/activities", "/application", "/login", "/register", "/register/policy/privacy", "/register/policy/terms", "/forgot-password", "/sitemap", "/contact"].includes(url.pathname));
                if (url.hash && url.pathname === "/") assert.ok(html.includes(`id="${url.hash.slice(1)}"`), href);
                if (url.hash && url.pathname === "/about") assert.equal(await evaluate(`!!document.getElementById(${JSON.stringify(url.hash.slice(1))})`), true);
            }
            for (const [width, name] of [[1440, "desktop"], [1024, null], [768, "tablet"], [390, "mobile"], [320, null]]) {
                await viewport(width, width < 640 ? 844 : 950);
                const overflow = await evaluate("[...document.body.querySelectorAll('*')].filter(element => { const rect = element.getBoundingClientRect(); return rect.width && (rect.right > document.documentElement.clientWidth + 1 || rect.left < -1); }).map(element => ({ tag: element.tagName, class: element.className, width: element.getBoundingClientRect().width, left: element.getBoundingClientRect().left })).slice(0, 12)");
                assert.equal(await evaluate("document.documentElement.scrollWidth > document.documentElement.clientWidth"), false, `About overflow at ${width}px: ${JSON.stringify(overflow)}`);
                if (name) await screenshot(`about-${name}`);
            }
            await evaluate("document.querySelector('[data-menu-toggle]').focus()");
            await key("Enter");
            assert.equal(await evaluate("document.querySelector('[data-menu-toggle]').getAttribute('aria-expanded')"), "true");
            await key("Tab");
            assert.equal(await evaluate("getComputedStyle(document.activeElement).outlineStyle"), "solid");
            await key("Escape");
            assert.equal(await evaluate("document.activeElement.matches('[data-menu-toggle]')"), true);
            await viewport(1440);
            await evaluate("document.querySelector('[data-public-theme-toggle]').focus()");
            await key(" ");
            assert.equal(await evaluate("document.body.dataset.publicTheme"), "dark");
            await screenshot("about-dark");
            await evaluate("document.querySelector('[data-public-theme-toggle]').click()");
            await command("Emulation.setEmulatedMedia", { features: [{ name: "prefers-reduced-motion", value: "reduce" }] });
            assert.equal(await evaluate("getComputedStyle(document.querySelector('[data-public-reveal]')).animationName"), "none");
            await command("Emulation.setEmulatedMedia", { features: [] });
            await command("Emulation.setScriptExecutionDisabled", { value: true });
            await command("Page.reload", { ignoreCache: true });
            await until("document.readyState === 'complete' && !document.body.dataset.publicInitialized");
            assert.equal(await evaluate("document.querySelector('[data-public-navigation]').hidden"), false);
            assert.equal(await evaluate("document.querySelector('[data-public-navigation] [aria-current]').textContent.trim()"), "About");
            await viewport(320, 844);
            assert.equal(await evaluate("document.documentElement.scrollWidth > document.documentElement.clientWidth"), false);
            await command("Emulation.setScriptExecutionDisabled", { value: false });
            await viewport(1440);
            await navigate();
        });

        await t.test("Programs navigation, article previews and responsive layouts work without submissions", async () => {
            await evaluate("[...document.querySelectorAll('[data-public-navigation] a')].find(link => link.textContent.trim() === 'Programs').focus()");
            await key("Enter");
            await until("location.pathname === '/programs' && document.body?.dataset.publicInitialized === 'true'");
            await command("Page.reload", { ignoreCache: true });
            await until("document.readyState === 'complete' && document.body.dataset.publicInitialized === 'true'");
            assert.equal(await evaluate("document.querySelector('[data-public-navigation] [aria-current]').textContent.trim()"), "Programs");
            assert.equal(await evaluate("document.querySelectorAll('[data-public-navigation] [aria-current]').length"), 1);
            assert.equal(await evaluate("document.querySelectorAll('details.programs-article-preview').length"), 3);
            assert.equal(await evaluate("document.querySelectorAll('main form, iframe, video').length"), 0);
            assert.equal(await evaluate("[...document.querySelectorAll('[role=img]')].every(image => image.getAttribute('aria-label'))"), true);
            for (const href of await evaluate("[...document.querySelectorAll('a')].map(link => link.href)")) {
                const url = new URL(href);
                assert.equal(url.origin, origin);
                assert.ok(["/", "/about", "/programs", "/community/activities", "/application", "/login", "/register", "/register/policy/privacy", "/register/policy/terms", "/forgot-password", "/sitemap", "/contact"].includes(url.pathname));
                if (url.hash && url.pathname === "/") assert.ok(html.includes(`id="${url.hash.slice(1)}"`), href);
                if (url.hash && url.pathname === "/programs") assert.equal(await evaluate(`!!document.getElementById(${JSON.stringify(url.hash.slice(1))})`), true);
            }
            assert.equal(await evaluate("document.querySelector('.programs-hero h1').textContent"), "Risen Lord Programs");
            assert.equal(await evaluate("document.querySelector('.programs-hero .banner-action, #program-search')"), null);
            for (const [width, name] of [[1440, "desktop"], [1024, null], [768, "tablet"], [390, "mobile"], [320, null]]) {
                await viewport(width, width < 640 ? 844 : 950);
                assert.equal(await evaluate("document.querySelector('.programs-hero img').offsetWidth"), await evaluate("document.documentElement.clientWidth"));
                const overflow = await evaluate("[...document.body.querySelectorAll('*')].filter(element => { const rect = element.getBoundingClientRect(); return rect.width && (rect.right > document.documentElement.clientWidth + 1 || rect.left < -1); }).map(element => ({ tag: element.tagName, class: element.className, width: element.getBoundingClientRect().width })).slice(0, 12)");
                assert.equal(await evaluate("document.documentElement.scrollWidth > document.documentElement.clientWidth"), false, `Programs overflow at ${width}px: ${JSON.stringify(overflow)}`);
                if (name) {
                    await evaluate("document.activeElement.blur()");
                    await screenshot(`programs-${name}`);
                }
                const requestsBefore = requests.length;
                for (let index = 0; index < 3; index++) {
                    await evaluate(`document.querySelectorAll('.programs-article-preview summary')[${index}].focus()`);
                    assert.equal(await evaluate("getComputedStyle(document.activeElement).outlineStyle"), "solid");
                    await key("Enter");
                    assert.equal(await evaluate(`document.querySelectorAll('.programs-article-preview')[${index}].open`), true);
                    assert.notEqual(await evaluate(`getComputedStyle(document.querySelectorAll('.programs-read-less')[${index}]).display`), "none");
                    assert.equal(await evaluate("document.documentElement.scrollWidth > document.documentElement.clientWidth"), false, `Open article overflow at ${width}px`);
                    if (width === 390 && index === 0) await screenshot("programs-article-mobile");
                    await key(" ");
                    assert.equal(await evaluate(`document.querySelectorAll('.programs-article-preview')[${index}].open`), false);
                }
                assert.equal(requests.length, requestsBefore, "Articles must open locally without network requests");
            }
            await evaluate("document.querySelector('[data-menu-toggle]').focus()");
            await key("Enter");
            assert.equal(await evaluate("document.querySelector('[data-menu-toggle]').getAttribute('aria-expanded')"), "true");
            await key("Tab");
            await key("Escape");
            assert.equal(await evaluate("document.activeElement.matches('[data-menu-toggle]')"), true);
            await viewport(1440);
            await evaluate("document.querySelector('[data-public-theme-toggle]').focus()");
            await key(" ");
            assert.equal(await evaluate("document.body.dataset.publicTheme"), "dark");
            await screenshot("programs-dark");
            await evaluate("document.querySelector('[data-public-theme-toggle]').click()");
            await command("Emulation.setEmulatedMedia", { features: [{ name: "prefers-reduced-motion", value: "reduce" }] });
            assert.equal(await evaluate("getComputedStyle(document.querySelector('[data-public-reveal]')).animationName"), "none");
            await command("Emulation.setEmulatedMedia", { features: [] });
            await command("Emulation.setScriptExecutionDisabled", { value: true });
            await command("Page.reload", { ignoreCache: true });
            await until("document.readyState === 'complete' && !document.body.dataset.publicInitialized");
            await viewport(320, 844);
            assert.equal(await evaluate("document.documentElement.scrollWidth > document.documentElement.clientWidth"), false);
            assert.equal(await evaluate("document.querySelector('.programs-hero .banner-action')"), null);
            await evaluate("document.querySelector('.programs-article-preview summary').focus()");
            await key("Enter");
            assert.equal(await evaluate("document.querySelector('.programs-article-preview').open"), true);
            await key(" ");
            assert.equal(await evaluate("document.querySelector('.programs-article-preview').open"), false);
            await command("Emulation.setScriptExecutionDisabled", { value: false });
            await evaluate("document.querySelector('.programs-application a').click()");
            await until("location.pathname === '/application' && !!document.querySelector('[data-ppi-application]')");
            await viewport(1440);
            await navigate();
        });

        await t.test("Activities shows the stories and links to Contact on desktop and mobile", async () => {
            for (const width of [1440, 390]) {
                await viewport(width, 844);
                await navigate("", "/community/activities");
                await until("document.body.dataset.publicInitialized === 'true'");
                assert.equal(await evaluate("document.querySelector('h1').textContent"), "Risen Lord Activities");
                assert.equal(await evaluate("document.querySelector('[data-public-navigation] [aria-current]').textContent.trim()"), "Activities");
                assert.equal(await evaluate("document.querySelector('#story-grid, .activity-tools, .activity-pages')"), null);
                assert.equal(await evaluate("document.querySelector('.activity-featured').nextElementSibling.classList.contains('activities-contact')"), true);
                assert.equal(await evaluate("document.documentElement.scrollWidth > document.documentElement.clientWidth"), false);
                await screenshot(width === 1440 ? "activities-desktop" : "activities-mobile");
                if (width < 960) await evaluate("document.querySelector('[data-menu-toggle]').click()");
                await evaluate("[...document.querySelectorAll('[data-public-navigation] a')].find(link => link.textContent.trim() === 'Contact').click()");
                await until("location.pathname === '/contact' && !!document.querySelector('#contact-heading')");
            }
            await viewport(1440);
            await navigate();
        });

        await t.test("Activities banner searches public stories and returns to results", async () => {
            await navigate("", "/community/activities");
            await until("document.querySelector('.activities-hero button')?.hidden === false");
            await evaluate("document.querySelector('.activities-hero button').click()");
            await until("document.activeElement.matches('#activity-search input')");
            assert.equal(await evaluate("document.querySelectorAll('.search-matches button').length"), 31);
            const search = term => evaluate(`(() => {
                const input = document.querySelector('#activity-search input');
                input.value = ${JSON.stringify(term)};
                input.dispatchEvent(new Event('input'));
                return document.querySelectorAll('.search-matches button').length;
            })()`);
            assert.equal(await search("zzzzzz"), 0);
            assert.equal(await search("dental health"), 1);
            await key("Enter");
            await until("document.querySelector('.activity-preview').open");
            assert.equal(await evaluate("document.querySelector('#preview-title').textContent"), "Free Dental Care Workshop");
            await key("Escape");
            await until("document.activeElement.matches('.search-matches button')");
            assert.equal(await evaluate("document.querySelector('#activity-search input').value"), "dental health");
            await key("Escape");
            await until("!document.querySelector('#activity-search').open");
        });

        await t.test("Featured activities autoplay without controls and respect reduced motion", async () => {
            await viewport(1440);
            await navigate("", "/community/activities");
            await until("document.querySelector('.activity-featured')?.hidden === false");
            await command("Input.dispatchMouseEvent", { type: "mouseMoved", x: 1, y: 1 });
            await evaluate("document.querySelector('.activity-featured').scrollIntoView({block:'center', behavior:'instant'})");
            await until("document.querySelector('.feature-intro [aria-live]').getAttribute('aria-live') === 'off'");
            const current = () => evaluate("document.querySelector('.feature-intro h2').textContent");
            assert.equal(await current(), "32 Years of Faithfulness");
            const left = () => evaluate("document.querySelector('.feature-slide').getBoundingClientRect().left");
            let previous = await left();
            for (let sample = 0; sample < 4; sample++) {
                await delay(350);
                const next = await left();
                assert.ok(next > previous, "Posters should glide right without user input");
                previous = next;
            }
            await until("document.querySelector('.feature-slide:last-of-type').dataset.offset === '0'");
            assert.equal(await current(), "Liwayway Camp 2025");
            const aligned = () => evaluate(`(() => {
                const center = element => {
                    const rect = element.getBoundingClientRect();
                    return rect.left + rect.width / 2;
                };
                const axis = center(document.querySelector('.feature-stage'));
                const distance = element => Math.abs(center(element) - axis);
                const nearest = [...document.querySelectorAll('.feature-slide')].sort((a, b) => distance(a) - distance(b))[0];
                const heading = document.querySelector('.feature-intro h2');
                return distance(heading) < 1 && heading.textContent === nearest.querySelector('img').alt
                    && document.querySelector('.feature-intro p').textContent === nearest.dataset.summary;
            })()`);
            assert.equal(await aligned(), true);
            await until(`(() => {
                const stage = document.querySelector('.feature-stage').getBoundingClientRect();
                const card = document.querySelector('.feature-slide:last-of-type').getBoundingClientRect();
                return Math.abs(card.left + card.width / 2 - stage.left - stage.width / 2) < 8;
            })()`);
            assert.equal(await aligned(), true);
            await command("Emulation.setEmulatedMedia", { features: [{ name: "prefers-reduced-motion", value: "reduce" }] });
            await until("document.querySelector('.feature-intro [aria-live]').getAttribute('aria-live') === 'polite'");
            const stopped = await left();
            await delay(500);
            assert.equal(await left(), stopped);
            assert.equal(await current(), "Liwayway Camp 2025");
            await command("Emulation.setEmulatedMedia", { features: [] });
            await evaluate("document.querySelector('.feature-explore').focus()");
            await key("Enter");
            await until("document.querySelector('.activity-preview').open");
            await key("Escape");
            await until("document.activeElement.matches('.feature-explore')");
            const resumed = await left();
            await delay(500);
            assert.ok(await left() > resumed, "Autoplay resumes after Escape restores focus to View story");
        });

        await t.test("Activities carousel and stats open public stories without the gallery", async () => {
            await navigate("", "/community/activities");
            await until("document.querySelector('.activity-featured')?.hidden === false");
            const click = selector => evaluate(`document.querySelector(${JSON.stringify(selector)}).click()`);
            assert.deepEqual(await evaluate("[...document.querySelectorAll('.activity-stats strong')].map(el => el.textContent)"),
                ["All Activities", "Education", "Health & Wellness", "Faith & Community"]);
            for (const width of [1440, 1024, 768, 390, 320]) {
                await viewport(width);
                assert.equal(await evaluate("document.documentElement.scrollWidth <= innerWidth"), true);
                assert.equal(await evaluate("getComputedStyle(document.querySelector('.activity-stats')).gridTemplateColumns.split(' ').length"),
                    width > 1024 ? 4 : 2);
            }
            assert.equal(await evaluate("document.querySelectorAll('.feature-slide').length"), 7);
            assert.equal(await evaluate("document.querySelectorAll('.feature-controls, .feature-playback').length"), 0);
            const dragPoster = async distance => {
                const { x, y } = await evaluate(`(() => {
                    const stage = document.querySelector('.feature-stage');
                    stage.scrollIntoView({ block: 'center', behavior: 'instant' });
                    const rect = stage.getBoundingClientRect();
                    return { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 };
                })()`);
                await evaluate("new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(() => resolve(true))))");
                await command("Input.dispatchMouseEvent", { type: "mouseMoved", x, y });
                await command("Input.dispatchMouseEvent", { type: "mousePressed", x, y, button: "left", buttons: 1, clickCount: 1 });
                for (const fraction of [0.25, 0.5, 1]) {
                    await command("Input.dispatchMouseEvent", { type: "mouseMoved", x: x + distance * fraction, y, button: "left", buttons: 1 });
                }
                assert.equal(await evaluate("document.querySelector('.feature-stage').classList.contains('is-dragging')"), true);
                await command("Input.dispatchMouseEvent", { type: "mouseReleased", x: x + distance, y, button: "left", clickCount: 1 });
                assert.equal(await evaluate("document.querySelector('.activity-preview').open"), false);
            };
            await dragPoster(80);
            await evaluate("document.querySelector('.feature-slide[tabindex=\"0\"]').focus()");
            await key("Enter");
            await until("document.querySelector('.activity-preview').open");
            assert.equal(await evaluate("document.querySelector('#preview-title').textContent"), "Liwayway Camp 2025");
            await key("Escape");
            await until("!document.querySelector('.activity-preview').open");
            await key("ArrowRight");
            await dragPoster(-80);
            await until("document.querySelector('.feature-intro h2').textContent === 'Momentum Youth Fellowship'");
            for (const [topic, count] of [["All", 31], ["Education", 4], ["Faith & Community", 25], ["Health", 2]]) {
                await evaluate(`document.querySelector('[data-stat="${topic}"]').focus()`);
                await key("Enter");
                await until("document.querySelector('.activity-preview').open");
                assert.equal(await evaluate("document.querySelector('[data-stat][aria-expanded=true]').dataset.stat"), topic);
                assert.equal(await evaluate("document.querySelector('.preview-nav span').textContent"), "1 / " + count);
                await key("Escape");
                await until("document.activeElement.matches('[data-stat][aria-expanded=false]')");
                assert.equal(await evaluate("document.activeElement.dataset.stat"), topic);
            }
            await click('[data-stat="Health"]');
            await key("ArrowRight");
            assert.equal(await evaluate("document.querySelector('#preview-title').textContent"), "Free Dental Care Workshop");
            await click(".activity-preview [data-save]");
            await key("Escape");
            await navigate("", "/community/activities");
            await until("document.querySelector('.activity-featured')?.hidden === false");
            await click('[data-stat="Health"]');
            await key("ArrowRight");
            assert.equal(await evaluate("document.querySelector('.activity-preview [data-save]').getAttribute('aria-pressed')"), "true");
            await click(".activity-preview [data-save]");
            await key("Escape");
            await viewport(1440);
            await navigate();
        });

        const fillPpiDetails = () => evaluate(`(() => {
            const form = document.querySelector('[data-ppi-application]');
            const details = { child_first_name: 'Sample', child_last_name: 'Child', child_date_of_birth: '2016-03-15',
                guardian_name: 'Sample Guardian', guardian_relationship: 'Parent', contact_number: '09171234567',
                barangay: 'Sample Barangay', city_municipality: 'Sample City', complete_address: '123 Sample Street' };
            for (const [name, value] of Object.entries(details)) form.elements.namedItem(name).value = value;
            form.querySelector('[name=contact_preference][value=phone]').checked = true;
            form.querySelector('[name=child_sex][value=female]').checked = true;
            form.querySelector('[data-ppi-step="0"] [data-ppi-next]').click();
        })()`);

        const answerPpiQuestions = () => evaluate(`(() => {
            for (let index = 0; index < 10; index++) {
                const question = document.querySelector('[data-ppi-question]:not([hidden])');
                const select = question.querySelector('select');
                if (select) select.selectedIndex = 1;
                else question.querySelector('input[type=radio]').click();
                document.querySelector('[data-ppi-step="1"] [data-ppi-next]').click();
            }
        })()`);

        await t.test("Start an Application opens the responsive four-step PPI form", async () => {
            await evaluate("document.querySelector('.public-nav-apply').click()");
            await until("location.pathname === '/application' && !!document.querySelector('[data-ppi-application] > fieldset:enabled')");
            assert.equal(await evaluate("document.querySelectorAll('h1').length"), 1);
            assert.equal(await evaluate("document.querySelectorAll('.ppi-steps li').length"), 4);
            assert.equal(await evaluate("document.querySelector('[data-ppi-application]').hasAttribute('action')"), false);
            for (const [width, name] of [[1440, "desktop"], [768, "tablet"], [390, "mobile"], [320, "narrow"]]) {
                await viewport(width, width < 640 ? 844 : 950);
                assert.equal(await evaluate("document.documentElement.scrollWidth > innerWidth"), false);
                assert.equal(await evaluate("document.querySelector('[data-public-header]').getBoundingClientRect().bottom <= document.querySelector('main h1').getBoundingClientRect().top"), true);
                if (name !== "narrow") await screenshot("application-" + name);
            }
            await viewport(1440);
            await evaluate("document.querySelector('[data-public-theme-toggle]').click()");
            await screenshot("application-dark");
            await evaluate("document.querySelector('[data-public-theme-toggle]').click()");
        });

        await t.test("PPI preview validates, retains edits, and never sends an application", async () => {
            const requestsBefore = requests.length;
            await evaluate("document.querySelector('[data-ppi-next]').click()");
            assert.equal(await evaluate("document.activeElement.name"), "child_first_name");
            await fillPpiDetails();
            await evaluate("document.querySelector('[data-ppi-step=\"1\"] [data-ppi-next]').click()");
            assert.match(await evaluate("document.querySelector('[data-ppi-error]').textContent"), /Choose an answer/);
            await answerPpiQuestions();
            await evaluate("document.querySelector('[data-skip-members]').click()");
            assert.match(await evaluate("document.querySelector('[data-ppi-summary=\"2\"]').textContent"), /No members listed/);
            await evaluate("document.querySelector('[data-ppi-edit=\"2\"]').click(); document.querySelector('[data-add-member]').click(); document.querySelector('[data-ppi-step=\"2\"] [data-ppi-next]').click()");
            assert.equal(await evaluate("document.activeElement.dataset.memberField"), "name");
            await evaluate("document.querySelector('[data-member-field=name]').value='Sample Member'; document.querySelector('[data-ppi-step=\"2\"] [data-ppi-next]').click()");
            assert.match(await evaluate("document.querySelector('[data-ppi-summary=\"2\"]').textContent"), /Sample Member/);
            await evaluate("document.querySelector('[data-ppi-edit=\"0\"]').click()");
            assert.equal(await evaluate("document.querySelector('[name=guardian_name]').value"), "Sample Guardian");
            await fillPpiDetails();
            assert.equal(await evaluate("document.querySelectorAll('[data-ppi-summary=\"1\"] dd').length"), 10);
            await evaluate("document.querySelector('[data-ppi-application]').requestSubmit()");
            assert.match(await evaluate("document.querySelector('[data-ppi-error]').textContent"), /Acknowledge/);
            await evaluate("document.querySelector('[name=privacy_acknowledgment]').checked=true; document.querySelector('[data-ppi-application]').requestSubmit()");
            assert.match(await evaluate("document.querySelector('[data-result-message]').textContent"), /No application was submitted/);
            assert.equal(requests.length, requestsBefore);
            await command("Emulation.setScriptExecutionDisabled", { value: true });
            await command("Page.reload", { ignoreCache: true });
            await until("document.readyState === 'complete' && !document.body.dataset.publicInitialized");
            assert.equal(await evaluate("document.querySelector('[data-ppi-application] > fieldset').disabled"), true);
            await command("Emulation.setScriptExecutionDisabled", { value: false });
            await navigate();
        });


        await t.test("reduced motion disables animation and smooth scrolling", async () => {
            await command("Emulation.setEmulatedMedia", { features: [{ name: "prefers-reduced-motion", value: "reduce" }] });
            const styles = await evaluate(`({ scroll: getComputedStyle(document.documentElement).scrollBehavior, animation: getComputedStyle(document.querySelector('[data-public-reveal]')).animationName, transition: getComputedStyle(document.querySelector('.public-button')).transitionDuration, opacity: getComputedStyle(document.querySelector('[data-public-reveal]')).opacity })`);
            assert.deepEqual(styles, { scroll: "auto", animation: "none", transition: "0s", opacity: "1" });
        });

        await t.test("all navigation and about copy remain usable with JavaScript disabled", async () => {
            await command("Emulation.setScriptExecutionDisabled", { value: true });
            await command("Page.reload", { ignoreCache: true });
            await until("document.readyState === 'complete' && !document.body.dataset.publicInitialized");
            assert.equal(await evaluate("document.querySelector('[data-menu-toggle]').hidden"), true);
            assert.equal(await evaluate("document.getElementById('public-navigation').hidden"), false);
            assert.equal(await evaluate("[...document.querySelectorAll('[data-about-panel]')].every(panel => !panel.hidden && panel.getBoundingClientRect().height > 0)"), true);
            assert.equal(await evaluate("[...document.querySelectorAll('[data-public-reveal]')].every(el => getComputedStyle(el).opacity === '1')"), true);
            assert.ok(await evaluate("document.documentElement.scrollWidth <= innerWidth"));
            await command("Emulation.setScriptExecutionDisabled", { value: false });
        });

        await t.test("homepage CSS and JS do not affect a page without the homepage scope", async () => {
            await command("Page.navigate", { url: origin + "/scope-probe" });
            await until("document.readyState === 'complete' && !!document.getElementById('probe')");
            const snapshot = "JSON.stringify([document.body, document.getElementById('probe'), document.getElementById('public-navigation')].map(el => ({color: getComputedStyle(el).color, display: getComputedStyle(el).display, margin: getComputedStyle(el).margin, font: getComputedStyle(el).font, width: el.getBoundingClientRect().width, hidden: el.hidden})))";
            const before = await evaluate(snapshot);
            await evaluate(`Promise.all([new Promise(resolve => { const link = document.createElement('link'); link.rel = 'stylesheet'; link.href = '/build/${manifest['Frontend/css/public-home.css'].file}'; link.onload = resolve; document.head.append(link); }), new Promise(resolve => { const script = document.createElement('script'); script.type = 'module'; script.src = '/build/${manifest['Frontend/js/public-home.js'].file}'; script.onload = resolve; document.head.append(script); })]).then(() => true)`);
            assert.equal(await evaluate(snapshot), before);
            assert.equal(await evaluate("document.body.hasAttribute('data-public-initialized')"), false);
        });
        assert.deepEqual(expiredRequests.filter(request => !cancelled.has(request.networkId)).map(request => request.request.url), [],
            "Only requests cancelled by Chromium can expire during navigation");
        assert.deepEqual(errors, [], "No page errors or unexpected network requests");
        assert.ok(requests.every((request) => request.method === "GET"));
        await writeFile(path.join(screenshots, "browser-results.json"), JSON.stringify({ viewportWidths: [1440, 1024, 768, 390, 320], consoleErrors: errors, requestCount: requests.length, source: "Isolated PHP public render; all browser requests intercepted; no live application access", screenshots: ["desktop.png", "tablet.png", "mobile.png", "desktop-dark.png", "application-desktop.png", "application-tablet.png", "application-mobile.png", "application-dark.png", "about-desktop.png", "about-tablet.png", "about-mobile.png", "about-dark.png", "programs-desktop.png", "programs-tablet.png", "programs-mobile.png", "programs-dark.png", "programs-article-mobile.png", "activities-desktop.png", "activities-tablet.png", "activities-mobile.png", "activities-dark.png"] }, null, 2) + "\n");
    } finally {
        if (socket?.readyState === WebSocket.OPEN) {
            await command("Browser.close").catch(() => {});
            socket.close();
        }
        for (const item of pending.values()) clearTimeout(item.timer);
        pending.clear();
        if (browser && browser.exitCode === null) { await delay(250); if (browser.exitCode === null) browser.kill(); }
        const target = await realpath(profile);
        assert.equal(path.dirname(target), temporaryRoot);
        assert.ok(path.basename(target).startsWith("rlcp-homepage-browser-"));
        await rm(target, { recursive: true, force: true, maxRetries: 10, retryDelay: 200 });
    }
});
