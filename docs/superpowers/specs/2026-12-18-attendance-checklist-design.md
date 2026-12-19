# Attendance checklist with live NFC sidebar — design

Date: 2026-12-18
Status: draft, awaiting approval

## Intent

Staff at a check-in desk need one screen where the roster of beneficiaries is a readable checklist and NFC scans update it at once. Today the roster is a matrix that shows 25 beneficiaries per page, and the NFC scanner is a popup behind the "Scan panel" button. Scanning someone should visibly tick their row without a reload, so staff trust the scan happened.

## Goals

- Roster checklist shows 10 beneficiaries per page.
- NFC scanner is a persistent sidebar beside the checklist on desktop.
- A confirmed scan marks that beneficiary present in the checklist without a page reload.
- Grid and sidebar use ReUI components (`data-grid`, Badge, Button, Skeleton) per the project's ReUI rules.

## Non-goals

- No change to the check-in records list (already a 10-row ReUI grid).
- No change to scan rules, duplicate protection, NFC UID handling, or the attendance data model.
- No new routes. No migration.
- No rewrite of the scanner in React. Scanner JS stays in `Frontend/js/attendance-workspace.js`.

## Anti-goals

- The checklist must never show "present" before the server confirms the scan. A failed scan must not tick a row.
- A scan must not move or hide the roster page the staff member is on.

## Constraints

- Existing JSON contract: `attendance.index` with `format=grid` returns roster rows, columns, `pages`, and `hasNextWeeks`. The React `AttendanceGrid` reads it.
- Roster pagination uses `roster_page`, currently `paginate(25)` in `ProgramActivityController::attendanceGrid` (line 265 and the matrix path at line 317). Change both to 10.
- Live refresh already exists in two places: `AttendanceGrid` listens for `rlcp:attendance-updated` and refetches. `attendance-workspace.js` dispatches that event after a successful `refreshRecords()`.
- ReUI rules apply: dense `data-grid`, skeleton loading, empty and error states with actions, no motion beyond the existing one.

## Approaches

1. **Reuse the existing live path (chosen).** Scanner stays in `attendance-workspace.js`. On a confirmed scan it already calls `refreshRecords()`, which dispatches `rlcp:attendance-updated`. The grid already refetches on that event. Change the layout, the page size, and the sidebar. Smallest change, uses paths already tested.
2. **Move the scanner into React.** Own state in one React tree. Cleaner in theory, but it duplicates the duplicate-protection, queue, retry, and audio logic in the 921-line `attendance-workspace.js`. High risk for a layout change.
3. **Poll the grid every few seconds.** Simple, but a scan can take seconds to show, and it adds load for every open screen. Rejected.

## Design

### Data

- `ProgramActivityController::attendanceGrid` and the matrix path: `paginate(25)` becomes `paginate(10)` for `roster_page`. The `pages` count in the response follows automatically.
- No new fields. Each roster row keeps `id`, `name`, `reference`, `group`, `statuses`.

### Layout

- `activities/show.blade.php`: the `rlca-sheet-layout` region becomes two columns on `lg` and up.
  - Left (`min-w-0`): the React `AttendanceGrid` mount (checklist).
  - Right, width fixed at `lg:w-80`: the scanner panel. Contents are the existing scanner markup (scan status, UID field, beneficiary search, scanning control) moved out of the `<dialog id="attendance-scanner-panel">`.
- Below `lg`: the sidebar stacks under the checklist. The "Scan panel" toggle button is hidden on `lg` and up, shown below.
- The `<dialog>` markup is kept for narrow screens so the existing toggle still works there. The sidebar and the dialog share one set of IDs, so the scanner JS binds to one copy only: the sidebar is the copy on `lg`, the dialog is hidden by CSS on `lg`.

  *Caveat:* two copies of the scanner markup with the same IDs is fragile. See "Open calls".

### Live update

1. Staff scans a card. `attendance-workspace.js` posts the scan.
2. Server confirms the check-in (existing code path).
3. JS calls `refreshRecords()`, which dispatches `rlcp:attendance-updated`.
4. `AttendanceGrid` refetches its JSON and re-renders. The beneficiary's status cell shows "Present".
5. On a failed scan, no event fires for a successful check-in; the sidebar shows its existing error announcement and the grid does not change.

No new event, no new endpoint.

### States

- Checklist: loading (Skeleton in the real grid layout), empty ("No attendance matches these filters", action "Clear filters", existing), error (existing message with Retry).
- Sidebar: idle, scanning, success, error. These already exist in the scanner markup. Keep them.

### Motion

None added. The one existing entrance stays as is.

## Testing

- Feature test: `attendance.index` with `format=grid` returns at most 10 roster rows and `pages` reflects 10 per page. Update any existing test that asserts 25.
- Feature test: a confirmed scan still fires the existing response, unchanged.
- Manual: scan a test card on a 1280px viewport and a 390px viewport; confirm the row ticks without reload on desktop and the dialog path still opens on mobile.
- Not verified until run in a browser.

## Open calls (builder)

- Sidebar width: `lg:w-80` (320px). Chosen by me; change if the table cannot fit 3 week columns at 1024px.
- Breakpoint: `lg` (1024px). Chosen by me.
- Duplicate scanner markup for the dialog on mobile: chosen as "keep the dialog, hide it on `lg`". If the builder finds a single responsive copy is simpler, use that instead.

## What's left to the builder

- Exact Tailwind classes for the two-column layout within the existing `rlca-*` styles.
- Whether the duplicate-ID problem is solved by moving the scanner to one responsive element instead of two copies.
