import { DrawerGrip, useBottomSheet } from "@/components/bottom-drawer";
import { CalendarDays, ChevronLeft, ChevronRight, Download, Gift, Plus, UserRound } from "lucide-react";
import { useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from "react";
import { type ColumnDef, useTable } from "@tanstack/react-table";
import { Badge } from "@/components/reui/badge";
import { DataGrid, dataGridFeatures } from "@/components/reui/data-grid/data-grid";
import { DataGridTable } from "@/components/reui/data-grid/data-grid-table";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from "@/components/ui/sheet";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { SkeletonLines } from "@/components/loading-rows";
import { WorkspaceSelect } from "./workspace-select";
import { manilaDate, workspaceRequest } from "./activity-workspace-api";

type Person = { id: number; name: string; reference: string; group: string; registeredOn?: string | null; active?: boolean; statuses: Record<number, string>; versions?: Record<number, string | null> };
type Column = { id: number; title: string; date: string; week: string; closed?: boolean };
type GridData = {
    columns: Column[];
    rows: Person[];
    pages: number;
    canFilterCaseworkers: boolean;
    caseworkers: { id: number; name: string }[];
};

type DateHeader = { date: string; column?: Column };
type ActivityOption = { id: number; title: string; date: string };

type Details = {
    profile: { photoUrl: string | null; status: string; registeredOn: string | null; caseworker: string | null; assistanceUrl: string };
    assistance: { id: number; item: string; category: string; quantity: number; releasedAt: string }[];
    checkIns: { id: number; activity: string; date: string; location: string | null; time: string; source: string; staff: string | null }[];
    statuses: { id: number; title: string; activity_date: string; location: string | null; status: string; corrected_at: string | null; staff: string | null }[];
};

type ActivityDetails = {
    location: string | null; description: string | null; status: string; canRename: boolean;
    present: { data: Pick<Person, "id" | "name" | "reference">[]; current_page: number; last_page: number; total: number };
};

function ActivityDetailsSheet({ header, url, close, rename, renameEditor, cancelRename }: {
    header: DateHeader; url?: string; close: () => void; rename: (column: Column) => void; renameEditor?: ReactNode; cancelRename: () => void;
}) {
    const [page, setPage] = useState(1);
    const [result, setResult] = useState<ActivityDetails>();
    const [error, setError] = useState("");
    const [retry, setRetry] = useState(0);
    useEffect(() => {
        if (!url) return;
        const request = new AbortController();
        setResult(undefined);
        setError("");
        workspaceRequest<ActivityDetails>(url + "?page=" + page, { signal: request.signal })
            .then(setResult).catch(error => { if (!request.signal.aborted) setError(error.message); });
        return () => request.abort();
    }, [url, page, retry]);
    const dateLabel = new Date(header.date + "T00:00:00Z").toLocaleDateString("en-PH", { dateStyle: "full", timeZone: "UTC" });
    return <Sheet open onOpenChange={open => { if (!open) close(); }}>
        <SheetContent className="rlcp-beneficiary-profile rlcp-scheduling min-h-0 overflow-auto"
            onEscapeKeyDown={event => { if (renameEditor) { event.preventDefault(); cancelRename(); } }}>
            <SheetHeader className="rlcp-beneficiary-profile-header pe-12">
                <SheetTitle>{header.column?.title ?? "Attendance details"}</SheetTitle>
                <SheetDescription>{dateLabel}</SheetDescription>
            </SheetHeader>
            <div className="flex flex-col gap-4 px-4 pb-4 text-sm">
                {!header.column ? <p className="text-muted-foreground">No activity scheduled for this date.</p> :
                    error ? <div role="alert" className="flex flex-wrap items-center gap-2">{error} <Button type="button" size="sm" onClick={() => setRetry(value => value + 1)}>Retry</Button></div> :
                    !result ? <SkeletonLines label="Loading activity details" /> :
                    <>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <Badge variant="secondary">{result.status}</Badge>
                            {result.canRename && !renameEditor && <Button type="button" size="sm" variant="outline" onClick={() => { if (header.column) rename(header.column); }}>Rename activity</Button>}
                        </div>
                        {renameEditor}
                        {result.location && <p><span className="text-muted-foreground">Location </span>{result.location}</p>}
                        {result.description && <p className="whitespace-pre-wrap">{result.description}</p>}
                        <section className="flex flex-col gap-3 border-t border-border pt-3" aria-label="Present beneficiaries">
                            <h3 className="font-semibold">Present ({result.present.total})</h3>
                            {result.present.data.length ? <ul className="divide-y divide-border">
                                {result.present.data.map(person => <li key={person.id} className="flex items-baseline justify-between gap-3 py-2">
                                    <span className="min-w-0 break-words font-medium">{person.name}</span><span className="text-xs tabular-nums text-muted-foreground">{person.reference}</span>
                                </li>)}
                            </ul> : <p className="text-muted-foreground">No beneficiaries are marked present.</p>}
                            {result.present.last_page > 1 && <nav className="flex items-center gap-2" aria-label="Present list pages">
                                <Button type="button" size="sm" variant="outline" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
                                <span>Page {result.present.current_page} of {result.present.last_page}</span>
                                <Button type="button" size="sm" variant="outline" disabled={page >= result.present.last_page} onClick={() => setPage(page + 1)}>Next</Button>
                            </nav>}
                        </section>
                    </>}
            </div>
        </SheetContent>
    </Sheet>;
}

export function BeneficiaryDetails({ person, node, close, showAssistanceLink = true, checkIn, revision = 0 }: {
    person: Pick<Person, "id" | "name" | "reference" | "group">; node: HTMLElement; close: () => void; showAssistanceLink?: boolean;
    checkIn?: ReactNode; revision?: number;
}) {
    const [tab, setTab] = useState("Overview");
    const [data, setData] = useState<Details>();
    const [error, setError] = useState("");
    const [retry, setRetry] = useState(0);
    const [photoFailed, setPhotoFailed] = useState(false);
    useEffect(() => {
        const request = new AbortController();
        const url = node.dataset.historyUrl?.replace(/\/0\/history$/, "/" + person.id + "/history");
        if (!url) return;
        setError("");
        workspaceRequest<Details>(url, { signal: request.signal }).then(setData).catch(error => {
            if (!request.signal.aborted) setError(error.message);
        });
        return () => request.abort();
    }, [person.id, node, retry, revision]);
    const phone = useBottomSheet();
    const tabs = [
        { label: "Overview", icon: UserRound },
        { label: "Attendance History", icon: CalendarDays },
        { label: "Assistance", icon: Gift },
    ];
    const initials = person.name.trim().split(/\s+/).slice(0, 2).map(part => part[0]).join("").toUpperCase();
    const profile = data?.profile;
    return <Sheet open onOpenChange={open => { if (!open) close(); }}>
        <SheetContent side={phone ? "bottom" : "right"} className={"rlcp-beneficiary-profile rlcp-scheduling min-h-0 overflow-auto" + (phone ? " rlc-drawer" : "")}>
            <DrawerGrip enabled={phone} onClose={close}><SheetHeader className="rlcp-beneficiary-profile-header flex-row items-center gap-4 pe-12">
                {profile?.photoUrl && !photoFailed
                    ? <img src={profile.photoUrl} alt="" onError={() => setPhotoFailed(true)} className="rlcp-beneficiary-portrait size-20 shrink-0 object-cover" />
                    : <span aria-hidden="true" className="rlcp-beneficiary-portrait grid size-20 shrink-0 place-items-center text-2xl font-semibold text-primary">{initials}</span>}
                <div className="flex min-w-0 flex-col items-start gap-2">
                    <SheetTitle className="break-words text-xl font-semibold tracking-tight">{person.name}</SheetTitle>
                    <SheetDescription className="text-sm">Program beneficiary · ID {person.reference}</SheetDescription>
                    {profile && <Badge variant={profile.status === "Active" ? "success-light" : "secondary"}>{profile.status}</Badge>}
                </div>
            </SheetHeader></DrawerGrip>
            <div className="flex flex-col gap-4 px-4 pb-4 text-sm">
                {checkIn}
                <div className="rlcp-beneficiary-tabs flex flex-wrap gap-1 border-b border-border" role="group" aria-label="Beneficiary details">
                    {tabs.map(({ label, icon: Icon }) => <Button key={label} type="button" size="sm" variant="ghost" aria-pressed={tab === label} onClick={() => setTab(label)}>
                        <Icon aria-hidden="true" /> {label}
                    </Button>)}
                </div>
                {error ? <div role="alert" className="flex flex-wrap items-center gap-2">{error} <Button type="button" size="sm" onClick={() => setRetry(value => value + 1)}>Retry</Button></div> :
                    !data ? <SkeletonLines label="Loading beneficiary details" /> :
                    tab === "Overview" ? <div className="flex flex-col gap-4">
                        <dl className="rlcp-beneficiary-facts grid grid-cols-2 divide-x divide-border border border-border bg-card">
                            <div className="flex min-w-0 flex-col gap-1 p-3">
                                <dt className="flex items-center gap-2 text-xs text-muted-foreground"><CalendarDays className="size-4 text-primary" aria-hidden="true" /> Recent check-ins</dt>
                                <dd className="text-xl font-semibold tabular-nums">{data.checkIns.length}</dd>
                            </div>
                            <div className="flex min-w-0 flex-col gap-1 p-3">
                                <dt className="flex items-center gap-2 text-xs text-muted-foreground"><Gift className="size-4 text-primary" aria-hidden="true" /> Recent releases</dt>
                                <dd className="text-xl font-semibold tabular-nums">{data.assistance.length}</dd>
                            </div>
                        </dl>
                        <section className="rlcp-beneficiary-facts border border-border bg-card" aria-labelledby="attendance-profile-details">
                            <h3 id="attendance-profile-details" className="border-b border-border p-3 font-semibold">Program details</h3>
                            <dl className="grid grid-cols-2 gap-3 p-3">
                                <dt className="text-muted-foreground">Group</dt><dd>{person.group}</dd>
                                <dt className="text-muted-foreground">Caseworker</dt><dd className="break-words">{data.profile.caseworker ?? "Unassigned"}</dd>
                                <dt className="text-muted-foreground">Registered on</dt><dd>{data.profile.registeredOn ?? "Unavailable"}</dd>
                            </dl>
                        </section>
                    </div> :
                    tab === "Attendance History" ? <div className="flex flex-col gap-4">
                        {data.checkIns.length ? <ul className="flex flex-col gap-3">{data.checkIns.map(row => <li key={row.id}>
                            <strong>{row.activity}</strong>
                            <p className="text-muted-foreground">{formatTime(row.time)} · {row.source.replaceAll("_", " ")} · {row.staff || "Staff unavailable"}</p>
                            {row.location && <p className="text-muted-foreground">{row.location}</p>}
                        </li>)}</ul> : <p className="text-muted-foreground">No check-ins recorded.</p>}
                        {data.statuses.length > 0 && <details className="border-t border-border pt-3">
                            <summary className="cursor-pointer font-medium">Attendance sheet statuses and corrections</summary>
                            <ul className="mt-3 flex flex-col gap-3">{data.statuses.map(row => <li key={row.id}>
                                <strong>{row.title}</strong>
                                <p className="text-muted-foreground">{row.activity_date} · {row.location || "No venue"} · <Status status={row.status} /></p>
                                {row.corrected_at && <p className="text-muted-foreground">Corrected by {row.staff || "Staff unavailable"} · {formatTime(row.corrected_at)}</p>}
                            </li>)}</ul>
                        </details>}
                    </div> : <div className="flex flex-col items-start gap-3">
                        {data.assistance.length ? <ul className="flex flex-col gap-3">{data.assistance.map(release => <li key={release.id}>
                            <strong>{release.item}</strong>
                            <p className="text-muted-foreground capitalize">{release.category.replaceAll("_", " ")} · Qty {release.quantity}</p>
                            <p className="text-muted-foreground">{formatTime(release.releasedAt)}</p>
                        </li>)}</ul> : <p className="text-muted-foreground">No assistance releases recorded.</p>}
                        {showAssistanceLink && data.assistance.length > 0 && <Button asChild type="button" size="sm" variant="outline">
                            <a href={data.profile.assistanceUrl}>View all assistance</a>
                        </Button>}
                    </div>}
            </div>
        </SheetContent>
    </Sheet>;
}

function formatTime(value: string | null) {
    if (!value) return "Time unavailable";
    const timestamp = new Date(value.includes("T") ? value : value.replace(" ", "T") + "Z");
    return Number.isNaN(timestamp.getTime()) ? value : timestamp.toLocaleString("en-PH", { timeZone: "Asia/Manila", dateStyle: "medium", timeStyle: "short" });
}

type Mark = "present" | "absent" | "pending";
type Edit = { person: Person; column: Column; previous: Mark; next: Mark; version: string | null };
const marks: { value: Mark; label: string }[] = [
    { value: "present", label: "Present" }, { value: "absent", label: "Absent" }, { value: "pending", label: "Unmarked" },
];

const activityAreas = [
    { value: "physical", label: "Physical" },
    { value: "cognitive", label: "Cognitive" },
    { value: "socio_emotional", label: "Socio-emotional" },
    { value: "spiritual", label: "Spiritual" },
];
const emptyDayWidth = 88;
const activityDayWidth = 112;

function monthWeeks(month: string) {
    const first = new Date(month + "-01T00:00:00Z");
    first.setUTCDate(first.getUTCDate() - first.getUTCDay());
    return Array.from({ length: 6 }, (_, index) => {
        const days = Array.from({ length: 7 }, (_, day) => {
            const date = new Date(first);
            date.setUTCDate(first.getUTCDate() + index * 7 + day);
            return date.toISOString().slice(0, 10);
        }).filter(date => date.startsWith(month));
        return days;
    }).filter(week => week.length);
}

function Status({ status }: { status?: string }) {
    if (status === "present") return <span className="text-success-foreground font-semibold" aria-label="Present" title="Present">&#10003;</span>;
    if (status === "absent") return <span className="text-destructive font-semibold" aria-label="Absent" title="Absent">&#215;</span>;
    return <span className="text-warning-foreground font-semibold" aria-label="Unmarked" title="Unmarked">&#9675;</span>;
}
const rosterGroups = ["Girls", "Boys", "Unspecified"];
const minimumGroupRows = 5;

function WeeklyRoster({ groups, columns, list, days, today, selected, toggle, open, edit, addActivity, clickHeader, locked }: {
    groups: Map<string, Person[]>; columns: Column[]; list: boolean; days: string[]; today: string;
    selected: Set<number>; toggle: (id: number, checked: boolean) => void;
    open: (person: Person) => void; edit: (edit: Edit) => void; addActivity?: (date: string) => void; clickHeader: (header: DateHeader) => void; locked: boolean;
}) {
    const mark = (person: Person, column: Column) => {
        const status = person.statuses[column.id];
        if (!status) {
            if (!column.closed && person.active && person.registeredOn && person.registeredOn <= column.date) return <Status status="pending" />;
            return <span className="text-muted-foreground" aria-label="No attendance record" title="No attendance record">–</span>;
        }
        if (!column.closed || (status !== "present" && status !== "absent" && status !== "pending")) return <Status status={status} />;
        return <Button type="button" variant="ghost" size="sm" disabled={locked} aria-label={person.name + ", " + column.title + ": " + status + ". Correct attendance"}
            onClick={() => edit({ person, column, previous: status, next: status === "present" ? "absent" : "present", version: person.versions?.[column.id] ?? null })}><Status status={status} /></Button>;
    };
    type GridColumn = ColumnDef<typeof dataGridFeatures, Person>;
    const identifiers: GridColumn[] = [
        { id: "select", size: 32, meta: { cellClassName: "[&_[role=checkbox]]:mx-auto" }, cell: ({ row }) => {
            const person = row.original;
            if (person.id > 0) return <Checkbox aria-label={"Select " + person.name} checked={selected.has(person.id)}
                onCheckedChange={checked => toggle(person.id, checked === true)} />;
            const members = groups.get(person.group);
            if (!members) return null;
            const checkedCount = members.filter(member => selected.has(member.id)).length;
            return <Checkbox aria-label={"Select all in " + person.group}
                checked={checkedCount === members.length ? true : checkedCount > 0 ? "indeterminate" : false}
                onCheckedChange={checked => members.forEach(member => toggle(member.id, checked === true))} />;
        } },
        { accessorKey: "reference", header: "ID", size: 80,
            cell: ({ row }) => row.original.id > 0 ? <span className="tabular-nums">{row.original.reference}</span> : null },
        { accessorKey: "name", header: "Beneficiary Name", size: 212,
            cell: ({ row }) => row.original.id < 0 ? (row.original.group && <h3 className="text-sm font-medium text-muted-foreground">{row.original.group}</h3>) :
                <Button type="button" variant="link" size="sm" onClick={() => open(row.original)}>{row.original.name}</Button> },
    ];
    const definitions: GridColumn[] = list ? [...identifiers, {
        id: "attendance", size: 340, header: "Attendance by activity", cell: ({ row }) => row.original.id < 0 ? null : <ul className="flex flex-wrap gap-3">{columns.filter(column => days.includes(column.date)).map(column => <li key={column.id}>
            {column.title} · {column.date.slice(5)} {mark(row.original, column)}</li>)}</ul>,
    }] : [...identifiers, ...days.flatMap<GridColumn>(date => {
        const dayLabel = new Date(date + "T00:00:00Z").toLocaleDateString("en-PH", { weekday: "short", timeZone: "UTC" });
        const scheduled = columns.filter(column => column.date === date);
        const isToday = date === today;
        const todayClass = isToday ? "bg-primary/10" : "";
        const dateHeading = (column?: Column, showAdd = true) => <div className="rlcp-attendance-date-heading flex items-center justify-between gap-1">
            <button type="button" className="min-w-0 flex-1 cursor-pointer text-start hover:underline focus-visible:underline"
                aria-current={isToday ? "date" : undefined}
                aria-label={column ? "View details for " + column.title + " on " + date : "View attendance for " + date}
                title={column?.title} onClick={() => clickHeader({ date, column })}>
                {dayLabel} {date.slice(8)}
            </button>
            {addActivity && showAdd && <Button type="button" variant="ghost" size="icon-xs" className="rlcp-attendance-add"
                aria-label={"Add activity on " + date} title="Add activity"
                onClick={() => addActivity(date)}><Plus aria-hidden="true" /></Button>}
        </div>;
        return scheduled.length ? scheduled.map((column, index) => ({
            id: String(column.id), size: activityDayWidth,
            meta: { cellClassName: "text-center " + todayClass },
            header: () => dateHeading(column, index === scheduled.length - 1),
            cell: ({ row }) => row.original.id < 0 ? null : mark(row.original, column),
        })) : [{
            id: date, size: emptyDayWidth, meta: { cellClassName: "text-center text-muted-foreground " + todayClass },
            header: () => dateHeading(),
            cell: ({ row }) => row.original.id < 0 ? null : <span aria-label="No session" title="No session">–</span>,
        }];
    })];
    const displayRows = useMemo(() => rosterGroups.flatMap((group, index) => {
        const members = groups.get(group) ?? [];
        return [
            { id: -(index + 1), name: "", reference: "", group, statuses: {} },
            ...members,
            ...Array.from({ length: Math.max(0, minimumGroupRows - members.length) }, (_, slot) => ({
                id: -(rosterGroups.length + index * minimumGroupRows + slot + 1),
                name: "", reference: "", group: "", statuses: {},
            })),
        ];
    }), [groups]);
    const table = useTable({
        features: dataGridFeatures,
        state: { columnPinning: { start: list ? [] : ["select", "reference"], end: [] } },
        columns: definitions,
        data: displayRows,
        manualPagination: true,
        getRowId: row => row.id > 0 ? String(row.id) : row.group ? "group-" + row.group : "blank-" + Math.abs(row.id),
    });
    return <DataGrid table={table} recordCount={displayRows.length}
        tableLayout={{ dense: true, cellBorder: true, width: "fixed" }}
        tableClassNames={{ bodyRow: "h-9", headerRow: "text-foreground" }}>
        <DataGridTable />
    </DataGrid>;
}

export function AttendanceGrid({ node }: { node: HTMLElement }) {
    const query = new URLSearchParams(location.search);
    const [today, setToday] = useState(() => manilaDate(new Date()));
    const focusDate = query.get("attendance_date") || "";
    const [searchInput, setSearchInput] = useState(query.get("search") || "");
    const [search, setSearch] = useState(searchInput);
    const [selected, setSelected] = useState(new Set<number>());
    const [person, setPerson] = useState<Person>();
    const [pendingEdit, setPendingEdit] = useState<Edit>();
    const [undo, setUndo] = useState<Edit>();
    const [saving, setSaving] = useState(false);
    const [saveError, setSaveError] = useState("");
    const [month, setMonth] = useState(() => query.get("month")
        || (/^\d{4}-(0[1-9]|1[0-2])-\d{2}$/.test(focusDate) ? focusDate.slice(0, 7) : "")
        || (node.dataset.activity && node.dataset.activity !== "all" ? node.dataset.month : "")
        || today.slice(0, 7));
    const options = useMemo(() => JSON.parse(node.dataset.activities || "[]") as ActivityOption[], [node]);
    const weekForActivity = (id: string) => {
        const date = options.find(option => String(option.id) === id)?.date;
        return date ? monthWeeks(month).findIndex(days => days.includes(date)) : -1;
    };
    const [week, setWeek] = useState(() => {
        const weeks = monthWeeks(month);
        const focusedWeek = weeks.findIndex(days => days.includes(focusDate));
        const activityWeek = weekForActivity(node.dataset.activity || "all");
        if (focusedWeek >= 0) return focusedWeek;
        if (activityWeek >= 0) return activityWeek;
        return Math.max(0, weeks.findIndex(days => days.includes(today)));
    });
    const [activityDetails, setActivityDetails] = useState<DateHeader>();
    const [renameDraft, setRenameDraft] = useState<{ column: Column; title: string }>();
    const [renaming, setRenaming] = useState(false);
    const [renameError, setRenameError] = useState("");
    const [renamedTitles, setRenamedTitles] = useState<Record<number, string>>({});
    const [activityDraft, setActivityDraft] = useState<{ title: string; date: string; area: string }>();
    const [creatingActivity, setCreatingActivity] = useState(false);
    const [activityError, setActivityError] = useState("");
    const weeks = monthWeeks(month);
    const days = weeks[week] ?? weeks[0];
    const weekStart = days[0];
    const [page, setPage] = useState(1);
    const [activity, setActivity] = useState(node.dataset.activity || "all");
    const [worker, setWorker] = useState("all");
    const [sort, setSort] = useState("asc");
    const [list, setList] = useState(false);
    const reportFilters = new URLSearchParams({ month, sort });
    if (activity !== "all") reportFilters.set("activity_id", activity);
    if (worker !== "all") reportFilters.set("caseworker", worker);
    if (search) reportFilters.set("search", search);
    const reportUrl = node.dataset.url + "?" + reportFilters;
    const printUrl = reportUrl + "&report=print";

    useEffect(() => {
        const printReport = (event: KeyboardEvent) => {
            if (event.defaultPrevented || event.repeat || event.altKey || event.shiftKey
                || !(event.ctrlKey || event.metaKey) || event.key.toLowerCase() !== "p") return;
            event.preventDefault();
            window.open(printUrl, "_blank", "noopener");
        };
        window.addEventListener("keydown", printReport);
        return () => window.removeEventListener("keydown", printReport);
    }, [printUrl]);
    const rosterViewport = useRef<HTMLDivElement>(null);
    useEffect(() => {
        let timer: number;
        const updateToday = () => {
            window.clearTimeout(timer);
            const now = new Date();
            const date = manilaDate(now);
            setToday(date);
            const midnight = new Date(date + "T00:00:00+08:00").getTime();
            timer = window.setTimeout(updateToday, midnight + 24 * 60 * 60 * 1000 - now.getTime());
        };
        updateToday();
        window.addEventListener("focus", updateToday);
        window.addEventListener("pageshow", updateToday);
        return () => {
            window.clearTimeout(timer);
            window.removeEventListener("focus", updateToday);
            window.removeEventListener("pageshow", updateToday);
        };
    }, []);
    useEffect(() => {
        const viewport = rosterViewport.current;
        const roster = viewport?.closest<HTMLElement>(".rlcp-attendance-roster");
        const heading = viewport?.querySelector("thead");
        if (!viewport || !roster || !heading) return;
        const workspace = roster.closest(".rlc-attendance-workspace");

        const fitRoster = () => {
            const bounds = viewport.getBoundingClientRect();
            const footer = roster.getBoundingClientRect().bottom - bounds.bottom;
            const top = bounds.top + window.scrollY;
            const bottomGap = workspace ? parseFloat(getComputedStyle(workspace).paddingBlockEnd) : 15;
            viewport.style.setProperty("--attendance-rows-max-height", Math.max(160, window.innerHeight - top - footer - bottomGap) + "px");
            viewport.style.setProperty("--attendance-heading-height", heading.getBoundingClientRect().height + "px");
        };
        fitRoster();
        const observer = new ResizeObserver(fitRoster);
        observer.observe(roster);
        observer.observe(heading);
        if (workspace) observer.observe(workspace);
        window.addEventListener("resize", fitRoster);

        const scrollMatrix = (event: WheelEvent) => {
            if (list || viewport.scrollHeight > viewport.clientHeight || event.ctrlKey || event.metaKey
                || event.shiftKey || Math.abs(event.deltaX) >= Math.abs(event.deltaY)) return;
            const maxScroll = viewport.scrollWidth - viewport.clientWidth;
            const atEdge = event.deltaY > 0 ? viewport.scrollLeft >= maxScroll - 1 : viewport.scrollLeft <= 0;
            if (maxScroll <= 1 || atEdge || !event.cancelable) return;
            const multiplier = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? viewport.clientWidth : 1;
            event.preventDefault();
            viewport.scrollLeft += event.deltaY * multiplier;
        };

        viewport.addEventListener("wheel", scrollMatrix, { passive: false });
        return () => {
            observer.disconnect();
            window.removeEventListener("resize", fitRoster);
            viewport.removeEventListener("wheel", scrollMatrix);
        };
    }, [list]);
    const [revision, setRevision] = useState(0);
    const [data, setData] = useState<GridData>();
    const [error, setError] = useState("");
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        const refresh = () => setRevision(value => value + 1);
        document.addEventListener("rlcp:attendance-updated", refresh);
        return () => document.removeEventListener("rlcp:attendance-updated", refresh);
    }, []);

    useEffect(() => {
        const controller = new AbortController();
        const params = new URLSearchParams({ format: "grid", month, week_start: weekStart, roster_page: String(page), sort });
        if (activity !== "all") params.set("activity_id", activity);
        if (worker !== "all") params.set("caseworker", worker);

        if (search) params.set("search", search);
        setLoading(true);
        setError("");
        workspaceRequest<GridData>(node.dataset.url + "?" + params, { signal: controller.signal })
            .then(setData)
            .catch(error => { if (!controller.signal.aborted) setError(error.message); })
            .finally(() => { if (!controller.signal.aborted) setLoading(false); });
        return () => controller.abort();
    }, [node, month, weekStart, page, activity, worker, sort, revision, search]);

    function toggleSelected(id: number, checked: boolean) {
        setSelected(previous => {
            const next = new Set(previous);
            if (checked) next.add(id); else next.delete(id);
            return next;
        });
    }

    function detailsUrl(column: Column) {
        return node.dataset.activityDetailsUrl?.replace(/\/0\/details$/, "/" + column.id + "/details");
    }

    function beginRename(column: Column) {
        setRenameError("");
        setRenameDraft({ column, title: column.title });
    }

    async function renameActivity(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!renameDraft || renaming) return;
        const title = renameDraft.title.trim();
        if (!title) {
            setRenameError("Enter an activity name.");
            return;
        }
        if (title === renameDraft.column.title) {
            setRenameDraft(undefined);
            return;
        }
        const url = detailsUrl(renameDraft.column);
        if (!url) return;
        setRenaming(true);
        setRenameError("");
        try {
            const result = await workspaceRequest<{ title: string }>(url, {
                method: "PATCH", headers: { "X-CSRF-TOKEN": node.dataset.csrf || "" },
                body: JSON.stringify({ title }),
            });
            setRenamedTitles(previous => ({ ...previous, [renameDraft.column.id]: result.title }));
            setActivityDetails(previous => previous?.column?.id === renameDraft.column.id
                ? { ...previous, column: { ...previous.column, title: result.title } } : previous);
            setRenameDraft(undefined);
        } catch (error) {
            setRenameError((error as Error).message);
        } finally {
            setRenaming(false);
        }
    }

    async function createActivity(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!activityDraft || !node.dataset.activityCreateUrl || creatingActivity) return;
        setCreatingActivity(true);
        setActivityError("");
        try {
            await workspaceRequest(node.dataset.activityCreateUrl, {
                method: "POST",
                headers: { "X-CSRF-TOKEN": node.dataset.csrf || "" },
                body: JSON.stringify({ title: activityDraft.title.trim(), activity_date: activityDraft.date, development_area: activityDraft.area }),
            });
            const destination = new URL(node.dataset.url || location.href, location.href);
            destination.search = new URLSearchParams({ month: activityDraft.date.slice(0, 7), attendance_date: activityDraft.date }).toString();
            if (search) destination.searchParams.set("search", search);
            location.assign(destination);
        } catch (error) {
            setActivityError((error as Error).message);
            setCreatingActivity(false);
        }
    }

    async function save(edit: Edit, undoing = false) {
        const url = node.dataset.correctionUrl?.replace(/\/0\/sheet\/0$/, "/" + edit.column.id + "/sheet/" + edit.person.id);
        if (!url || saving) return;
        setSaving(true);
        setSaveError("");
        try {
            const result = await workspaceRequest<{ status: string; version: string | null }>(url, {
                method: "PATCH", headers: { "X-CSRF-TOKEN": node.dataset.csrf || "" },
                body: JSON.stringify({ status: edit.next, expected: edit.previous, status_version: edit.version }),
            });
            setUndo(undoing ? undefined : { ...edit, previous: edit.next, next: edit.previous, version: result.version });
            setPendingEdit(undefined);
            document.dispatchEvent(new CustomEvent("rlcp:attendance-updated"));
        } catch (error) {
            setSaveError((error as Error).message);
            setRevision(value => value + 1);
        } finally {
            setSaving(false);
        }
    }

    const displayed = options.filter(option => option.date.startsWith(month));
    const groups = Map.groupBy(data?.rows || [], row => row.group);
    const formatDay = (date: string) => new Date(date + "T00:00:00Z").toLocaleDateString("en-PH", {
        month: "short", day: "numeric", timeZone: "UTC",
    });
    const matrixDateWidth = days.reduce((width, date) => {
        const sessions = data?.columns.filter(column => column.date === date).length ?? 0;
        return width + (sessions ? sessions * activityDayWidth : emptyDayWidth);
    }, 0);

    return <section aria-label="Attendance roster" aria-busy={loading} className="rlc-panel rlcp-attendance-roster flex min-w-0 flex-col gap-3">
        <div className="rlcp-attendance-toolbar flex flex-wrap items-center gap-3">
            <form role="search" className="flex min-w-0 flex-1 basis-64 items-center gap-2" onSubmit={event => { event.preventDefault(); setPage(1); setSelected(new Set()); setSearch(searchInput.trim()); }}>
                <label className="min-w-0 flex-1"><span className="sr-only">Search beneficiaries</span>
                    <Input type="search" value={searchInput} maxLength={100} onChange={event => setSearchInput(event.target.value)} placeholder="Name or beneficiary ID" />
                </label>
                <Button type="submit" variant="outline" size="sm">Search</Button>
            </form>
            <label><span className="sr-only">Month</span><Input type="month" value={month} onChange={event => {
                if (!event.target.value) return;
                setMonth(event.target.value); setWeek(0); setPage(1); setActivity("all");
            }} /></label>
            <WorkspaceSelect label="Activity" value={activity} options={[
                { value: "all", label: "All activities" },
                ...displayed.map(option => ({ value: String(option.id), label: (renamedTitles[option.id] ?? option.title) + " · " + option.date.slice(5) })),
            ]} onChange={value => {
                setActivity(value);
                const destination = weekForActivity(value);
                if (destination >= 0) setWeek(destination);
                setPage(1);
            }} />
            {data?.canFilterCaseworkers && <WorkspaceSelect label="Caseworker" value={worker} options={[
                { value: "all", label: "All caseworkers" },
                ...data.caseworkers.map(option => ({ value: String(option.id), label: option.name })),
            ]} onChange={value => { setWorker(value); setPage(1); }} />}
            <WorkspaceSelect label="Sort beneficiaries" value={sort} options={[
                { value: "asc", label: "A–Z" }, { value: "desc", label: "Z–A" },
            ]} onChange={value => { setSort(value); setPage(1); }} />
            <div className="rlcp-attendance-view inline-flex shrink-0" role="group" aria-label="Attendance view">
                <Button type="button" size="sm" variant={!list ? "default" : "ghost"} aria-pressed={!list} onClick={() => setList(false)}>Matrix</Button>
                <Button type="button" size="sm" variant={list ? "default" : "ghost"} aria-pressed={list} onClick={() => setList(true)}>List</Button>
            </div>
            <Button variant="outline" size="icon" asChild>
                <a href={reportUrl + "&report=pdf"} download aria-label="Download monthly attendance PDF" title="Download monthly attendance PDF">
                    <Download aria-hidden="true" />
                </a>
            </Button>
        </div>
        {Boolean(selected.size) && <p className="text-xs text-muted-foreground" role="status">{selected.size} selected</p>}
        {activity !== "all" && activity !== node.dataset.activity && <div>
            <Button size="sm" variant="outline" asChild><a href={node.dataset.url + "?" + new URLSearchParams({ activity_id: activity, month, scanner: "1" })}>Open scanner for selected activity</a></Button>
        </div>}
        <div className="flex flex-wrap items-center justify-between gap-3 border-y border-border py-2">
            <nav className="flex items-center gap-2" aria-label="Attendance week">
                <Button type="button" variant="outline" size="sm" aria-label="Previous week" disabled={week === 0}
                    onClick={() => { setWeek(week - 1); setPage(1); }}><ChevronLeft aria-hidden="true" /></Button>
                <span className="text-sm font-semibold tabular-nums" aria-live="polite">
                    {formatDay(days[0])}{days.length > 1 && " – " + formatDay(days[days.length - 1])}
                </span>
                <Button type="button" variant="outline" size="sm" aria-label="Next week" disabled={week >= weeks.length - 1}
                    onClick={() => { setWeek(week + 1); setPage(1); }}><ChevronRight aria-hidden="true" /></Button>
                <Button type="button" variant="ghost" size="sm" onClick={() => {
                    const date = manilaDate(new Date());
                    const currentMonth = date.slice(0, 7);
                    const currentWeeks = monthWeeks(currentMonth);
                    const currentWeek = currentWeeks.findIndex(days => days.includes(date));
                    const activityDate = options.find(option => String(option.id) === activity)?.date;
                    setToday(date);
                    setMonth(currentMonth);
                    setWeek(currentWeek);
                    setPage(1);
                    if (activityDate && !currentWeeks[currentWeek].includes(activityDate)) setActivity("all");
                }}>Today</Button>
            </nav>
            <ul className="flex flex-wrap items-center gap-3 text-xs text-muted-foreground" aria-label="Attendance status legend">
                <li className="flex items-center gap-1"><Status status="present" /> Present</li>
                <li className="flex items-center gap-1"><Status status="pending" /> Unmarked</li>
                <li className="flex items-center gap-1"><Status status="absent" /> Absent</li>
                <li>– No session</li>
            </ul>
        </div>
        {error && <div role="alert" className="flex flex-wrap items-center gap-2">{error} <Button type="button" size="sm" onClick={() => setRevision(value => value + 1)}>Retry</Button></div>}
        {loading && <div role="status" className="text-xs text-muted-foreground">
            {data ? "Updating attendance…" : "Loading attendance…"}
            {!data && <Skeleton className="mt-2 h-2 w-24" />}
        </div>}
        {!loading && !error && data && !groups.size && <div className="flex flex-wrap items-center gap-2 text-sm" role="status">
            {search || activity !== "all" || worker !== "all" ? <>
                No beneficiaries match these filters.
                <Button type="button" size="sm" variant="outline" onClick={() => { setSearchInput(""); setSearch(""); setActivity("all"); setWorker("all"); setPage(1); }}>Clear filters</Button>
            </> : "No beneficiaries were registered by the end of this week."}
        </div>}
        <div ref={rosterViewport} className={list ? "rlcp-attendance-list" : "rlcp-attendance-matrix"}
            role="region" aria-label={list ? "Attendance list" : "Attendance matrix"}
            tabIndex={0}
            onKeyDown={event => {
                if (list || event.target !== event.currentTarget || !["ArrowLeft", "ArrowRight"].includes(event.key)) return;
                event.preventDefault();
                event.currentTarget.scrollLeft += event.key === "ArrowRight" ? 48 : -48;
            }}>
            <div className="rlcp-weekly-roster" style={list ? undefined : { minWidth: matrixDateWidth + 324 }}>
                <WeeklyRoster groups={groups} columns={(data?.columns || []).map(column => ({ ...column, title: renamedTitles[column.id] ?? column.title }))} list={list} days={days} today={today}
                    selected={selected} toggle={toggleSelected} open={setPerson} edit={edit => { setSaveError(""); setPendingEdit(edit); }}
                    addActivity={node.dataset.activityCreateUrl ? date => { setActivityError(""); setActivityDraft({ title: "", date, area: "physical" }); } : undefined}
                    clickHeader={setActivityDetails} locked={loading || Boolean(error) || saving} />
            </div>
        </div>
        <Dialog open={Boolean(activityDraft)} onOpenChange={open => { if (!open && !creatingActivity) setActivityDraft(undefined); }}>
            {activityDraft && <DialogContent className="rlcp-scheduling">
                <DialogTitle>Add activity</DialogTitle>
                <DialogDescription>Save a scheduled activity to add its column to Attendance.</DialogDescription>
                <form className="flex flex-col gap-3" onSubmit={createActivity}>
                    <label className="flex flex-col gap-1 text-sm">Activity name
                        <Input required maxLength={255} value={activityDraft.title} disabled={creatingActivity}
                            onChange={event => setActivityDraft({ ...activityDraft, title: event.target.value })} />
                    </label>
                    <label className="flex flex-col gap-1 text-sm">Activity date
                        <Input required type="date" value={activityDraft.date} disabled={creatingActivity}
                            onChange={event => setActivityDraft({ ...activityDraft, date: event.target.value })} />
                    </label>
                    <div className="flex flex-col items-start gap-1 text-sm">
                        <span>Development area</span>
                        <WorkspaceSelect label="Development area" value={activityDraft.area} options={activityAreas}
                            onChange={area => setActivityDraft({ ...activityDraft, area })} />
                    </div>
                    {activityError && <p role="alert" className="text-destructive">{activityError}</p>}
                    <DialogFooter>
                        <Button type="button" variant="outline" disabled={creatingActivity} onClick={() => setActivityDraft(undefined)}>Cancel</Button>
                        <Button type="submit" disabled={creatingActivity || !activityDraft.title.trim() || !activityDraft.date}>
                            {creatingActivity ? "Saving…" : "Save activity"}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>}
        </Dialog>
        {activityDetails && <ActivityDetailsSheet key={activityDetails.column?.id ?? activityDetails.date} header={activityDetails}
            url={activityDetails.column ? detailsUrl(activityDetails.column) : undefined}
            close={() => { if (!renaming) { setActivityDetails(undefined); setRenameDraft(undefined); } }}
            rename={beginRename} cancelRename={() => { if (!renaming) setRenameDraft(undefined); }}
            renameEditor={renameDraft && <form className="flex flex-col gap-2" onSubmit={renameActivity}>
                <label className="flex flex-col gap-1 text-sm font-medium">Activity name
                    <Input autoFocus maxLength={255} value={renameDraft.title} readOnly={renaming}
                        aria-describedby={renameError ? "attendance-rename-error" : undefined}
                        onFocus={event => event.currentTarget.select()}
                        onChange={event => { setRenameError(""); setRenameDraft({ ...renameDraft, title: event.target.value }); }} />
                </label>
                {renameError && <p id="attendance-rename-error" role="alert" className="text-sm text-destructive">{renameError}</p>}
                <div className="flex flex-wrap gap-2">
                    <Button type="submit" size="sm" disabled={renaming || !renameDraft.title.trim()}>{renaming ? "Saving…" : "Save name"}</Button>
                    <Button type="button" size="sm" variant="outline" disabled={renaming} onClick={() => setRenameDraft(undefined)}>Cancel</Button>
                </div>
            </form>} />}
        {person && <BeneficiaryDetails key={person.id} person={person} node={node} close={() => setPerson(undefined)} />}
        {undo && <div role="status" className="flex flex-wrap items-center gap-2">Attendance updated.
            <Button type="button" size="sm" variant="outline" disabled={saving} onClick={() => void save(undo, true)}>Undo</Button>
        </div>}
        {!pendingEdit && saveError && <p role="alert" className="text-destructive">{saveError}</p>}
        <Dialog open={Boolean(pendingEdit)} onOpenChange={open => { if (!open && !saving) setPendingEdit(undefined); }}>
            {pendingEdit && <DialogContent className="rlcp-scheduling">
                <DialogTitle>Confirm attendance correction</DialogTitle>
                <DialogDescription>{pendingEdit.person.name} · {pendingEdit.column.title} · {pendingEdit.column.date}</DialogDescription>
                <WorkspaceSelect label="New attendance status" value={pendingEdit.next} options={marks}
                    onChange={value => setPendingEdit({ ...pendingEdit, next: value as Mark })} />
                {saveError && <p role="alert" className="text-destructive">{saveError}</p>}
                <DialogFooter>
                    <Button type="button" variant="outline" disabled={saving} onClick={() => setPendingEdit(undefined)}>Cancel</Button>
                    <Button type="button" disabled={saving || pendingEdit.next === pendingEdit.previous} onClick={() => void save(pendingEdit)}>{saving ? "Saving…" : "Confirm"}</Button>
                </DialogFooter>
            </DialogContent>}
        </Dialog>
        {data && data.pages > 1 && <div className="flex flex-wrap items-center gap-2">
            <Button type="button" size="sm" variant="outline" disabled={page === 1} onClick={() => setPage(page - 1)}>Previous roster page</Button>
            <span className="text-sm">Page {page} of {data.pages}</span>
            <Button type="button" size="sm" variant="outline" disabled={page >= data.pages} onClick={() => setPage(page + 1)}>Next roster page</Button>
        </div>}
    </section>;
}
