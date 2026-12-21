import assert from "node:assert/strict";
import test from "node:test";
import { delay, staffBrowser } from "./support/staff-browser.mjs";

// Sa browser sinusubok ang focus restoration dahil nakadepende ito sa actual keyboard at DOM behavior.
const binary = process.env.STAFF_UI_BROWSER;
const fixtures = process.env.STAFF_UI_FIXTURES;

test("Applications task list exposes stage groups and keyboard-accessible next actions", { skip: !binary || !fixtures }, async () => {
    const ui = await staffBrowser(binary, fixtures);
    const firstAction = "document.querySelector('a[href$=\"#next-application-action\"]')";
    try {
        for (const width of [1440, 390]) {
            await ui.viewport(width, 844);
            await ui.navigate("project_director", "current", "/ppi-applications");
            assert.match(await ui.evaluate("document.querySelector('th[scope=rowgroup]').textContent"), /Screening & shortlist/);
            assert.equal(await ui.evaluate("document.querySelector('select[name=stage]').options.length"), 6);
            await ui.evaluate(`${firstAction}.focus()`);
            assert.equal(await ui.evaluate(`document.activeElement === ${firstAction}`), true);
            assert.equal(await ui.evaluate("document.documentElement.scrollWidth <= innerWidth"), true);
        }
    } finally {
        await ui.close();
    }
});

test("My Caseload folders fit desktop and mobile and are reachable by keyboard", { skip: !binary || !fixtures }, async () => {
    const ui = await staffBrowser(binary, fixtures);
    try {
        for (const [width, theme] of [[1440, "light"], [390, "dark"]]) {
            await ui.viewport(width, 844);
            await ui.navigate("caseworker", "current", "/my-caseload/folders");
            await ui.theme(theme);
            await ui.evaluate("document.querySelector('a[data-caseload=beneficiaries]').focus()");
            assert.equal(await ui.evaluate("new URL(document.activeElement.href).pathname"), "/my-caseload");
            await ui.key("Tab");
            assert.equal(await ui.evaluate("new URL(document.activeElement.href).pathname"), "/assigned-applications");
            assert.ok(await ui.evaluate("document.documentElement.scrollWidth <= innerWidth"));
        }
    } finally {
        await ui.close();
    }
});

test("Caseworker details show labeled forms and locally scrollable private history", { skip: !binary || !fixtures }, async () => {
    const ui = await staffBrowser(binary, fixtures);
    const contactRegion = "document.querySelector('[role=region][aria-labelledby=case-contact-history-title]')";
    const notes = `${contactRegion}.querySelector('details')`;
    try {
        for (const [width, theme] of [[1440, "light"], [390, "dark"]]) {
            await ui.viewport(width, 844);
            await ui.navigate("caseworker", "current", "/caseworker-application");
            await ui.theme(theme);
            assert.equal(await ui.evaluate("document.querySelector('#case-contact-form input[name=contact_at]').type"), "datetime-local");
            assert.equal(await ui.evaluate(`${contactRegion}.querySelectorAll('th[scope=col]').length`), 6);
            assert.ok(await ui.evaluate("document.documentElement.scrollWidth <= innerWidth"));
            if (width === 390) {
                const region = await ui.evaluate(`(() => {
                    const region = ${contactRegion};
                    return { scrollWidth: region.scrollWidth, width: region.clientWidth, overflow: getComputedStyle(region).overflowX };
                })()`);
                assert.equal(region.overflow, "auto");
                assert.ok(region.scrollWidth > region.width, JSON.stringify(region));
            }
            assert.equal(await ui.evaluate(`${notes}.open`), false);
            await ui.evaluate(`${notes}.querySelector('summary').focus()`);
            await ui.key("Enter");
            await ui.until(`${notes}.open`);
            assert.match(await ui.evaluate(`${notes}.textContent`), /Synthetic private note/);
        }
    } finally {
        await ui.close();
    }
});

test("Schedule calendar previews and expands an activity in place", { skip: !binary || !fixtures }, async () => {
    const ui = await staffBrowser(binary, fixtures);
    const date = "document.querySelector('button[aria-controls=calendar-preview-2031-04-28]')";
    const preview = "document.querySelector('#calendar-preview-2031-04-28')";

    try {
        for (const width of [1440, 390]) {
            await ui.viewport(width, 844);
            await ui.navigate();
            await ui.evaluate(`${date}.focus()`);
            await ui.key("Enter");
            await ui.until(`${date}.getAttribute('aria-pressed') === 'true' && ${preview}.checkVisibility()`);
            await ui.evaluate(`${preview}.querySelector('summary').focus()`);
            await ui.key("Enter");
            await ui.until(`${preview}.querySelector('details').open`);
            assert.equal(await ui.evaluate(`${preview}.querySelector('p').textContent`), "Calendar test location");
            assert.equal(await ui.evaluate("location.pathname"), "/dashboard");
        }
    } finally {
        await ui.close();
    }
});

test("PPI row options open above the table and respect reduced motion", { skip: !binary || !fixtures }, async () => {
    const ui = await staffBrowser(binary, fixtures);
    const trigger = "document.querySelector('tr:has(ui-submenu) .ppi-row-trigger')";

    try {
        for (const [width, motion] of [[1440, "no-preference"], [390, "reduce"]]) {
            await ui.viewport(width, 844);
            await ui.command("Emulation.setEmulatedMedia", { features: [{ name: "prefers-reduced-motion", value: motion }] });
            await ui.navigate("project_director", "current", "/ppi-applications");
            await ui.evaluate(`${trigger}.focus()`);
            await ui.key("Enter");
            await ui.until("!!document.querySelector('.ppi-row-menu:popover-open')");
            assert.equal(await ui.evaluate("getComputedStyle(document.querySelector('.ppi-row-menu:popover-open')).transitionDuration.split(',')[0]"), motion === "reduce" ? "0s" : "0.25s");
            await ui.evaluate("document.querySelector('.ppi-row-menu:popover-open ui-submenu button').focus()");
            await ui.key("Enter");
            await ui.until("!!document.querySelector('.ppi-row-menu:popover-open ui-submenu ui-menu:popover-open')");
            assert.equal(await ui.evaluate("getComputedStyle(document.querySelector('.ppi-row-menu:popover-open')).overflow"), "visible");
            assert.match(await ui.evaluate("document.querySelector('ui-submenu ui-menu:popover-open').textContent"), /Fixture Caseworker/);
            await ui.key("Escape");
            if (await ui.evaluate("!!document.querySelector('.ppi-row-menu:popover-open')")) await ui.key("Escape");
            await ui.until("!document.querySelector('.ppi-row-menu:popover-open')");
            await ui.until(`document.activeElement === ${trigger}`);
        }
    } finally {
        await ui.close();
    }
});

test("Applications breakdown keeps filtered totals and returns keyboard focus", { skip: !binary || !fixtures }, async () => {
    const ui = await staffBrowser(binary, fixtures);
    const trigger = "Array.from(document.querySelectorAll('button')).find(button => button.textContent.trim() === 'Status Breakdown')";
    try {
        for (const width of [1440, 390]) {
            await ui.viewport(width, 844);
            await ui.navigate("project_director", "current", "/ppi-applications");
            await ui.evaluate(`${trigger}.focus()`);
            await ui.key("Enter");
            await ui.until("document.querySelector('dialog[open] #application-breakdown-title')");
            assert.match(await ui.evaluate("document.querySelector('dialog[open]').textContent"), /26 applications matching the current filters/);
            await ui.key("Escape");
            await ui.until("!document.querySelector('dialog[open]')");
            await ui.until(`document.activeElement === ${trigger}`);
            const layout = await ui.evaluate(`({
                width: innerWidth, scrollWidth: document.documentElement.scrollWidth,
                overflowing: [...document.querySelectorAll('body *')].filter(el => el.getBoundingClientRect().right > innerWidth && !el.closest('table')).slice(0, 16).map(el => [el.tagName, el.getAttribute('class')?.slice(0, 140), el.getBoundingClientRect().right])
            })`);
            assert.ok(layout.scrollWidth <= width, JSON.stringify(layout));
        }
    } finally {
        await ui.close();
    }
});

test("staff sidebar keeps its role links and desktop preference across navigation", { skip: !binary || !fixtures }, async () => {
    const ui = await staffBrowser(binary, fixtures);
    const { evaluate, until, key } = ui;
    const sidebar = "document.querySelector('[data-flux-sidebar]')";
    const collapse = "document.querySelector('[data-logo-sidebar-toggle] button')";
    const logo = "document.querySelector('.rlc-brand-toggle img')";
    const iconVisible = `getComputedStyle(${collapse}.querySelector('svg')).opacity === '1'`;
    const systemTrigger = "document.querySelector('[data-system-menu-trigger]')";
    const systemMenu = "document.querySelector('[data-system-menu]')";
    const displayLink = `${systemMenu}.querySelector('a[href$="/settings/appearance"]')`;
    try {
        await ui.viewport(1440);
        await ui.navigate("project_director");
        await until(`${sidebar}.getBoundingClientRect().width === 250`);
        const links = await evaluate(`Object.fromEntries([...(${sidebar}).querySelectorAll('a[data-flux-sidebar-item]')].map(link => [link.getAttribute('aria-label'), new URL(link.href).pathname]))`);
        assert.equal(links.Applications, "/ppi-applications");
        assert.equal(links.Caseworkers, "/account-requests");
        assert.equal(links["Beneficiary Registry"], "/beneficiaries");
        assert.equal(links.Activities, "/activities");
        await until(`getComputedStyle(${logo}).opacity === '1' && !(${iconVisible})`);
        const point = await evaluate(`(() => { const rect = ${logo}.getBoundingClientRect(); return {x: rect.x + rect.width / 2, y: rect.y + rect.height / 2}; })()`);
        await ui.command("Input.dispatchMouseEvent", { type: "mouseMoved", ...point });
        await until(`getComputedStyle(${logo}).opacity === '0' && (${iconVisible})`);
        await ui.command("Input.dispatchMouseEvent", { type: "mouseMoved", x: 300, y: 100 });
        await until(`getComputedStyle(${logo}).opacity === '1' && !(${iconVisible})`);
        await ui.command("Input.dispatchMouseEvent", { type: "mousePressed", button: "left", clickCount: 1, ...point });
        await ui.command("Input.dispatchMouseEvent", { type: "mouseReleased", button: "left", clickCount: 1, ...point });
        await until(`${sidebar}.getBoundingClientRect().width === 76`);
        await ui.command("Input.dispatchMouseEvent", { type: "mouseMoved", x: 300, y: 100 });
        await key("Tab");
        await evaluate(`${collapse}.focus()`);
        await until(`${collapse}.getAttribute('aria-label') === 'Toggle sidebar' && (${iconVisible})`);
        await key(" ");
        await until(`${sidebar}.getBoundingClientRect().width === 250`);
        await key("Enter");
        await until(`${sidebar}.getBoundingClientRect().width === 76`);
        await evaluate(`${systemTrigger}.focus()`);
        await key("Enter");
        await until(`${systemMenu}.matches(':popover-open')`);
        const menuItems = await evaluate(`[...${systemMenu}.querySelectorAll('[data-flux-menu-item]')].map(item => item.textContent.trim())`);
        assert.deepEqual(menuItems, ["Records Retention", "Settings and Privacy", "Display and Accessibility", "Logout"]);
        await evaluate(`${displayLink}.click()`);
        await until("location.pathname === '/settings/appearance'");
        await until(`${sidebar}.getBoundingClientRect().width === 76 && ${displayLink}.getAttribute('aria-current') === 'page'`);
        await ui.navigate("caseworker");
        await until(`${sidebar}.getBoundingClientRect().width === 76`);
        assert.equal(await evaluate(`new URL(${sidebar}.querySelector('a[aria-label="Applications"]').href).pathname`), "/assigned-applications");
        assert.equal(await evaluate(`!!${sidebar}.querySelector('a[aria-label="Caseworkers"]')`), false);
        await ui.viewport(390, 844);
        await ui.navigate("caseworker");
        assert.equal(await evaluate("!!document.querySelector('[data-flux-header] [data-flux-profile]')"), false);
        assert.equal(await evaluate("document.querySelector('.rlc-dashboard-header-search').getBoundingClientRect().top >= document.querySelector('.rlc-notification-button').getBoundingClientRect().bottom"), true);
        const mobileToggle = "document.querySelector('[data-flux-header] [data-flux-sidebar-toggle]')";
        await evaluate(`${mobileToggle}.focus()`);
        await key("Enter");
        await until(`!${sidebar}.hasAttribute('data-flux-sidebar-collapsed-mobile')`);
        await until(`${sidebar}.contains(document.activeElement)`);
        assert.equal(await evaluate(`${sidebar}.getBoundingClientRect().width`), 250);
        await evaluate(`${systemTrigger}.click()`);
        await until(`${systemMenu}.matches(':popover-open')`);
        await key("Escape");
        await until(`!${systemMenu}.matches(':popover-open') && document.activeElement === ${systemTrigger}`);
        assert.equal(await evaluate(`${sidebar}.hasAttribute('data-flux-sidebar-collapsed-mobile')`), false);
        await key("Escape");
        await until(`${sidebar}.hasAttribute('data-flux-sidebar-collapsed-mobile')`);
        await until(`document.activeElement === ${mobileToggle}`);
        assert.equal(await evaluate("document.documentElement.scrollWidth <= innerWidth"), true);
    } finally {
        await ui.close();
    }
});
test("staff dashboard exposes working overview controls at desktop and mobile widths", { skip: !binary || !fixtures }, async () => {
    const ui = await staffBrowser(binary, fixtures);
    const { evaluate, until } = ui;
    try {
        for (const [width, role, theme] of [[1440, "project_director", "light"], [390, "caseworker", "dark"]]) {
            await ui.viewport(width, 900);
            await ui.navigate(role);
            await ui.theme(theme);
            assert.equal(await evaluate("document.querySelectorAll('.rlc-staff-metric').length"), 4);
            assert.equal(await evaluate("document.documentElement.scrollWidth <= innerWidth"), true);
            await evaluate("document.querySelector('.rlc-chart-values summary').click()");
            assert.equal(await evaluate("document.querySelector('.rlc-chart-values').open"), true);
            await evaluate("document.querySelector('.rlc-chart-values summary').click()");
            const menu = "document.querySelector('[data-flux-menu]:popover-open')";
            for (const [trigger, urls] of [
                ["[aria-label^='Participation range']", ["range=3", "range=6", "range=12"]],
                [".rlc-staff-tools ui-dropdown button", ["area=spiritual"]],
                [".rlc-activity-actions button", ["/activities/9200", "/activities/9200/edit"]],
            ]) {
                await evaluate(`document.querySelector(${JSON.stringify(trigger)}).click()`);
                await until(`!!${menu}`);
                const links = await evaluate(`[...${menu}.querySelectorAll('a')].map(link => link.href)`);
                assert.ok(urls.every(url => links.some(link => link.includes(url))), JSON.stringify(links));
                await evaluate(`${menu}.hidePopover()`);
            }
            await evaluate("document.querySelector('[data-dashboard-add-activity]').click()");
            await until("!!document.querySelector('dialog[open] #dashboard-add-activity-title')");
            assert.equal(await evaluate("new URL(document.querySelector('dialog[open] form').action).pathname"), "/activities");
            await ui.key("Escape");
            await until("!document.querySelector('dialog[open] #dashboard-add-activity-title')");
            await evaluate("document.querySelector('.rlc-staff-toolbar a[href*=\"tab=upcoming\"]').click()");
            await until("new URLSearchParams(location.search).get('tab') === 'upcoming'");
        }
    } finally {
        await ui.close();
    }
});

const geometry = `(() => {
    const selectors = '[data-flux-sidebar], [data-flux-header], .rlc-brand, .rlc-brand-mark, .rlc-dashboard, .rlc-toolbar, .rlc-welcome, .rlc-stats, .rlc-stat, .rlc-panels, .rlc-caseload-panels, .rlc-panel, .rlc-panel-heading, .rlc-chart, .rlc-bar-slot, .rlc-bar, .rlc-caseload-preview li, .rlc-button, .rlc-search, .rlc-date';
    return [...document.querySelectorAll(selectors)].map(el => {
        const box = el.getBoundingClientRect(), css = getComputedStyle(el);
        return { tag: el.tagName, rect: [box.x, box.y, box.width, box.height].map(n => Math.round(n * 10) / 10), padding: css.padding, gap: css.gap, columns: css.gridTemplateColumns, order: css.order };
    });
})()`;
const content = `(() => {
    const main = document.querySelector('.rlc-dashboard');
    return { text: main.textContent.replace(/\\s+/g, ' ').trim(),
        links: [...main.querySelectorAll('a[href]')].map(el => [el.textContent.trim(), el.getAttribute('href')]),
        navigation: [...document.querySelectorAll('[data-flux-sidebar-item]')].map(el => [el.textContent.trim(), el.getAttribute('href')]),
        hooks: [...main.querySelectorAll('[id], [x-data], [data-endpoint], [data-caseload-count]')].map(el => [el.id, el.getAttribute('x-data'), el.getAttribute('data-endpoint'), el.getAttribute('data-caseload-count')]),
        artwork: document.querySelector('.rlc-landscape svg')?.innerHTML || null };
})()`;
const contrast = `(() => {
    const rgb = value => (value.match(/[\\d.]+/g) || []).map(Number);
    const luminance = color => color.slice(0,3).map(n => { n /= 255; return n <= .04045 ? n / 12.92 : ((n + .055) / 1.055) ** 2.4; }).reduce((sum,n,i) => sum + n * [.2126,.7152,.0722][i], 0);
    const background = el => { for (; el; el=el.parentElement) { const color=rgb(getComputedStyle(el).backgroundColor); if (color.length===3 || color[3]===1) return color; } return [255,255,255]; };
    const selectors = '.rlcp-dashboard-brand h1, .rlcp-dashboard-brand h2, .rlcp-dashboard-brand p, .rlcp-dashboard-brand .rlc-button, .rlcp-dashboard-brand .rlc-text-link, .rlcp-dashboard-brand .rlc-tag, .rlcp-dashboard-brand .rlc-calendar-tile, .rlcp-dashboard-brand .rlc-calendar-tile strong, .rlc-brand small, [data-flux-sidebar-item], [data-flux-sidebar-group] > div:first-child';
    return [...document.querySelectorAll(selectors)].filter(el => el.getClientRects().length && el.textContent.trim()).map(el => {
        const css = getComputedStyle(el), front = luminance(rgb(css.color)), back = luminance(background(el));
        return { text: el.textContent.trim().slice(0,45), ratio: (Math.max(front,back)+.05)/(Math.min(front,back)+.05), required: parseFloat(css.fontSize)>=24 || (parseFloat(css.fontSize)>=18.66 && parseFloat(css.fontWeight)>=700) ? 3 : 4.5 };
    });
})()`;

test("Registry drawer and archive cancellation work by keyboard at phone and desktop widths", { skip: !binary || !fixtures }, async () => {
    const ui = await staffBrowser(binary, fixtures);
    const { evaluate, until, key } = ui;
    try {
        for (const width of [375, 1440]) {
            await ui.viewport(width);
            await ui.navigate("registry");
            await ui.theme(width === 375 ? "dark" : "light");
            await evaluate("document.querySelector('summary[aria-label=\"Actions for Angel Reyes\"]').focus()");
            await key("Enter");
            await until("document.querySelector('.rlcr-menu [data-registry-preview]')?.getClientRects().length");
            await evaluate("document.querySelector('.rlcr-menu [data-registry-preview]').focus()");
            await key("Enter");
            await until("document.querySelector('[data-registry-drawer][open] #beneficiary-name')?.textContent === 'Angel Reyes'");
            await key("Escape");
            assert.equal(await evaluate("document.activeElement.getAttribute('aria-label')"), "Actions for Angel Reyes");
            await key("Enter");
            await until("document.querySelector('[data-registry-archive]')?.getClientRects().length");
            await evaluate("document.querySelector('[data-registry-archive]').focus()");
            await key("Enter");
            await until("document.querySelector('[data-record-archive-dialog][open] [data-record-archive-name]')?.textContent === 'Angel Reyes'");
            await key("Escape");
            assert.equal(await evaluate("document.activeElement.getAttribute('aria-label')"), "Actions for Angel Reyes");
            assert.equal(await evaluate("!!document.querySelector('[data-record-archive-dialog][open]')"), false);
            const registryUrl = await evaluate("location.href");
            await evaluate("document.querySelector('[data-registry-record-row] td[data-label=Age]').click()");
            await until("document.querySelector('[data-registry-drawer][open] #beneficiary-name')?.textContent === 'Angel Reyes'");
            await evaluate("document.querySelector('[data-drawer-record] .rlcr-detail-tabs a[href*=\"tab=attendance\"]').click()");
            await until("document.querySelector('[data-drawer-record] .rlcr-detail-tabs [aria-current=page]')?.href.includes('tab=attendance')");
            assert.equal(await evaluate("location.href"), registryUrl);
            await key("Escape");
            assert.equal(await evaluate("document.activeElement.classList.contains('rlcr-person-link')"), true);
        }
        assert.deepEqual(ui.errors, []);
    } finally {
        await ui.close();
    }
});

test("dashboard theme toggle works by keyboard without changing the responsive layout", { skip: !binary || !fixtures }, async () => {
    const ui = await staffBrowser(binary, fixtures);
    const button = "document.querySelector('.rlc-dashboard-theme')";
    try {
        for (const [role, width] of [["caseworker", 375], ["project_director", 1440]]) {
            await ui.viewport(width);
            await ui.navigate(role);
            await ui.theme("light");
            await ui.until(`${button}.getAttribute('aria-checked') === 'false'`);
            await ui.evaluate(`${button}.focus()`);
            await ui.key("Enter");
            await ui.until(`document.documentElement.classList.contains('dark') && ${button}.getAttribute('aria-checked') === 'true'`);
            assert.equal(await ui.evaluate(`document.activeElement === ${button}`), true);
            assert.equal(await ui.evaluate("document.documentElement.scrollWidth <= innerWidth"), true);
            assert.equal(await ui.evaluate("localStorage.getItem('flux.appearance')"), "dark");
            await ui.evaluate("document.querySelector('.rlc-staff-toolbar a[href*=\"tab=upcoming\"]').click()");
            await ui.until("new URLSearchParams(location.search).get('tab') === 'upcoming'");
            await ui.until(`${button}.getAttribute('aria-checked') === 'true'`);
            await ui.navigate(role);
            await ui.until(`document.documentElement.classList.contains('dark') && ${button}.getAttribute('aria-checked') === 'true'`);
            await ui.evaluate(`${button}.focus()`);
            await ui.key(" ");
            await ui.until(`!document.documentElement.classList.contains('dark') && ${button}.getAttribute('aria-checked') === 'false'`);
        }
        assert.deepEqual(ui.errors, []);
    } finally {
        await ui.close();
    }
});

test("dashboard search shortcut and notification menus return keyboard focus", { skip: !binary || !fixtures }, async () => {
    const ui = await staffBrowser(binary, fixtures);
    const { evaluate, until, key } = ui;
    try {
        await ui.navigate("project_director");
        await evaluate("window.dispatchEvent(new KeyboardEvent('keydown', {key: 'k', ctrlKey: true, cancelable: true}))");
        assert.equal(await evaluate("document.activeElement.id"), "dashboard-beneficiary-search");
        await evaluate("document.querySelector('.rlc-notification-button').focus()");
        await key("Enter");
        await until("document.querySelector('.rlc-notification-button').getAttribute('aria-expanded') === 'true' && document.querySelector('.rlc-notification-item')");
        await evaluate("document.querySelector('[aria-label=\"Notification actions\"]').focus()");
        await key("Enter");
        await until("document.querySelector('[data-flux-menu]:popover-open')?.textContent.includes('Mark all as read')");
        await key("Escape");
        await until("!document.querySelector('[data-flux-menu]:popover-open')");
        assert.equal(await evaluate("document.querySelector('.rlc-notification-button').getAttribute('aria-expanded')"), "true");
        await evaluate("document.querySelector('[aria-label=\"Actions for Synthetic notification\"]').focus()");
        await key("Enter");
        await until("document.querySelector('[data-flux-menu]:popover-open')?.textContent.includes('Mark as read')");
        await key("Escape");
        await key("Escape");
        assert.equal(await evaluate("document.activeElement.classList.contains('rlc-notification-button')"), true);
        assert.deepEqual(ui.errors, []);
    } finally {
        await ui.close();
    }
});

test(
    "staff branding preserves the existing dashboards using isolated browser fixtures",
    { skip: !binary || !fixtures, timeout: 240000 },
    async (t) => {
        const ui = await staffBrowser(binary, fixtures);
        const { evaluate, until, key } = ui;
        const comparisons = [];
        async function controls(width, role) {
            await evaluate(
                "(() => { const input = document.getElementById('dashboard-beneficiary-search'); input.focus(); input.value = 'Synthetic'; input.dispatchEvent(new Event('input', {bubbles:true})); })()",
            );
            await until(
                "document.querySelectorAll('.rlc-search-result').length === 1 && document.getElementById('dashboard-beneficiary-search').getAttribute('aria-expanded') === 'true'",
            );
            await key("ArrowDown");
            assert.equal(
                await evaluate(
                    "document.getElementById('dashboard-beneficiary-search').getAttribute('aria-activedescendant')",
                ),
                "rlc-search-option-0",
            );
            await key("Escape");
            assert.equal(
                await evaluate(
                    "document.getElementById('dashboard-beneficiary-search').getAttribute('aria-expanded')",
                ),
                "false",
            );
            assert.equal(
                await evaluate("document.activeElement.id"),
                "dashboard-beneficiary-search",
            );
            await evaluate("document.querySelector('.rlc-notification-button').focus()");
            await key("Enter");
            await until(
                "document.querySelector('#rlc-notification-panel').textContent.includes('Synthetic notification')",
            );
            assert.equal(
                await evaluate(
                    "document.querySelector('.rlc-notification-button').getAttribute('aria-expanded')",
                ),
                "true",
            );
            await evaluate("document.querySelector('[aria-label=\"Notification actions\"]').click()");
            await until("document.querySelector('[data-flux-menu]:popover-open')");
            await evaluate("[...document.querySelectorAll('[data-flux-menu]:popover-open [role=menuitem]')].find(item => item.textContent.includes('Refresh notifications')).click()");
            await key("Escape");
            await until(
                "document.querySelector('.rlc-notification-button').getAttribute('aria-expanded') === 'false'",
            );
            if (width < 1024) {
                assert.equal(await evaluate("document.querySelector('[data-flux-header] [data-flux-profile]')"), null);
                await evaluate(
                    "document.querySelector('[data-flux-header] [data-flux-sidebar-toggle]').focus()",
                );
                await key("Enter");
                await until(
                    "!document.querySelector('[data-flux-sidebar]').hasAttribute('data-flux-sidebar-collapsed-mobile')",
                );
                assert.equal(
                    await evaluate(
                        "document.querySelector('[data-flux-sidebar]').getBoundingClientRect().left >= 0",
                    ),
                    true,
                );
            }
            const trigger =
                width >= 1024
                    ? '[data-test="sidebar-menu-button"]'
                    : "[data-system-menu-trigger]";
            await evaluate(`document.querySelector(${JSON.stringify(trigger)}).focus()`);
            await key("Enter");
            await until("!!document.querySelector('[data-flux-menu]:popover-open')");
            await key("Escape");
            await until("!document.querySelector('[data-flux-menu]:popover-open')");
            assert.equal(
                await evaluate(`document.activeElement.matches(${JSON.stringify(trigger)})`),
                true,
            );
            if (width < 1024) {
                await key("Escape");
                await until(
                    "document.querySelector('[data-flux-sidebar]').hasAttribute('data-flux-sidebar-collapsed-mobile')",
                );
            }
            if (role === "caseworker") {
                const before = ui.requests.filter((path) => path === "/dashboard/caseload").length;
                await evaluate(
                    "document.querySelector('[data-caseload-dashboard] button').click()",
                );
                await until(
                    "document.querySelector('[data-caseload-dashboard] button').getAttribute('aria-busy') === 'false'",
                );
                assert.ok(
                    ui.requests.filter((path) => path === "/dashboard/caseload").length > before,
                );
            }
        }
        try {
            for (const role of ["project_director", "caseworker"]) {
                for (const theme of ["light", "dark"]) {
                    for (const width of [1440, 768, 390]) {
                        await t.test(
                            `${role}, ${theme}, ${width}px: identical layout and controls`,
                            async () => {
                                await ui.viewport(width, width === 390 ? 844 : 1000);
                                await ui.navigate(role, "baseline");
                                await ui.theme(theme);
                                const before = await evaluate(geometry),
                                    beforeContent = await evaluate(content);
                                if (width !== 768)
                                    await ui.screenshot(`before-${role}-${theme}-${width}`);
                                await ui.navigate(role);
                                await ui.theme(theme);
                                const after = await evaluate(geometry);
                                assert.deepEqual(
                                    after,
                                    before,
                                    "Every measured position, size, gap, padding, grid and order must stay unchanged",
                                );
                                assert.deepEqual(
                                    await evaluate(content),
                                    beforeContent,
                                    "Labels, data, links, bindings and geometric artwork must stay unchanged",
                                );
                                assert.equal(
                                    await evaluate(
                                        "document.documentElement.scrollWidth > innerWidth",
                                    ),
                                    false,
                                );
                                assert.equal(
                                    await evaluate(
                                        "document.querySelector('.rlc-brand img').complete && document.querySelector('.rlc-brand img').naturalWidth === 300",
                                    ),
                                    true,
                                );
                                assert.equal(
                                    await evaluate(
                                        "(() => { const b = document.querySelector('.rlc-brand img').getBoundingClientRect(); return b.width === b.height; })()",
                                    ),
                                    true,
                                );
                                for (const item of await evaluate(contrast))
                                    assert.ok(
                                        item.ratio >= item.required,
                                        `${item.text}: ${item.ratio.toFixed(2)} contrast`,
                                    );
                                if (width !== 768) {
                                    await ui.screenshot(`${role}-${theme}-${width}`);
                                    await controls(width, role);
                                }
                                comparisons.push({
                                    role,
                                    theme,
                                    width,
                                    measuredElements: after.length,
                                    maximumGeometryChange: 0,
                                    contentUnchanged: true,
                                    horizontalOverflow: false,
                                });
                            },
                        );
                    }
                }
            }
            await t.test(
                "existing appearance settings still switch light, dark and system",
                async () => {
                    for (const width of [1440, 390]) {
                        await ui.viewport(width, 844);
                        await ui.navigate("project_director", "current", "/settings/appearance");
                        for (const value of ["light", "dark", "light"]) {
                            await evaluate(
                                `document.querySelector('ui-radio[value="${value}"]').click()`,
                            );
                            await until(
                                `document.documentElement.classList.contains('dark') === ${value === "dark"}`,
                            );
                            assert.equal(
                                await evaluate("localStorage.getItem('flux.appearance')"),
                                value,
                            );
                        }
                        await ui.command("Emulation.setEmulatedMedia", {
                            features: [{ name: "prefers-color-scheme", value: "dark" }],
                        });
                        await evaluate("document.querySelector('ui-radio[value=system]').click()");
                        await until("document.documentElement.classList.contains('dark')");
                        assert.equal(
                            await evaluate("localStorage.getItem('flux.appearance')"),
                            null,
                        );
                    }
                },
            );
            await t.test(
                "staff module content inherits branding while retaining geometry",
                async () => {
                    const probe = `(() => { const el=document.querySelector('[data-style-probe]'); return [el, el.querySelector('.rlc-panel'), el.querySelector('.rlc-button')].map(node => {const s=getComputedStyle(node),b=node.getBoundingClientRect(); return { color:s.color,background:s.backgroundColor,image:s.backgroundImage,border:s.borderColor,rect:[b.x,b.y,b.width,b.height] };}); })()`;
                    for (const theme of ["light", "dark"]) {
                        await ui.viewport(1440);
                        await ui.navigate("project_director", "baseline", "/scope-probe");
                        await ui.theme(theme);
                        const before = await evaluate(probe);
                        await ui.navigate("project_director", "current", "/scope-probe");
                        await ui.theme(theme);
                        const after = await evaluate(probe);
                        assert.deepEqual(after.map(item => item.rect), before.map(item => item.rect));
                        assert.notDeepEqual(after.map(item => item.background), before.map(item => item.background));
                        assert.equal(after[2].color, "rgb(255, 255, 255)");
                        assert.equal(after[2].background, "rgb(185, 28, 28)");
                    }
                },
            );
            await t.test(
                "reduced motion and narrow mobile layout retain existing behavior",
                async () => {
                    await ui.command("Emulation.setEmulatedMedia", {
                        features: [{ name: "prefers-reduced-motion", value: "reduce" }],
                    });
                    for (const role of ["project_director", "caseworker"]) {
                        await ui.viewport(320, 640);
                        await ui.navigate(role);
                        assert.equal(
                            await evaluate("document.documentElement.scrollWidth > innerWidth"),
                            false,
                        );
                        assert.equal(
                            await evaluate(
                                "[...document.querySelectorAll('.rlc-enter,.rlc-bar,.rlc-wave')].every(el=>getComputedStyle(el).animationName==='none')",
                            ),
                            true,
                        );
                    }
                },
            );
            assert.deepEqual(ui.errors, []);
            await ui.report({ comparisons });
        } finally {
            await ui.close();
        }
    },
);
