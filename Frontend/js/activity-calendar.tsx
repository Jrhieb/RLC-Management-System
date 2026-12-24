import { ActionMenu, useBottomSheet } from "@/components/bottom-drawer";
import { useEffect, useMemo, useState, type FormEvent, type ReactNode } from "react";
import { flushSync } from "react-dom";
import { type ColumnDef, useTable } from "@tanstack/react-table";
import { TZDate } from "@date-fns/tz";
import { addDays, addMinutes, addMonths, startOfMonth, endOfMonth, format } from "date-fns";
import { ArrowLeft, ArrowRight, BookOpen, CalendarDays, Columns3, Dumbbell, HeartHandshake, List, MoreHorizontal, Plus, Search, Sparkles, Users } from "lucide-react";
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuSeparator, DropdownMenuSub, DropdownMenuSubContent, DropdownMenuSubTrigger, DropdownMenuTrigger } from "@/components/ui/dropdown-menu";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { Badge } from "@/components/reui/badge";
import { DataGrid, dataGridFeatures, type DataGridFeatures } from "@/components/reui/data-grid/data-grid";
import { DataGridTable } from "@/components/reui/data-grid/data-grid-table";
import { EventCalendar } from "@/components/reui/event-calendar/event-calendar";
import { EventCalendarContent } from "@/components/reui/event-calendar/event-calendar-content";
import { EventCalendarNav } from "@/components/reui/event-calendar/event-calendar-nav";
import type { CalendarEvent, CalendarView, EventCalendarSlotDraft } from "@/components/reui/event-calendar/event-calendar-types";
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogTitle } from "@/components/ui/alert-dialog";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { SkeletonLines } from "@/components/loading-rows";
import { WorkspaceSelect } from "./workspace-select";
import { manilaDate, manilaTime, workspaceRequest } from "./activity-workspace-api";
import { showToast } from "./toasts";
import { WorkspaceTabs } from "./workspace-tabs";

const zone = "Asia/Manila";
const areas = [
    { value: "physical", label: "Physical", color: "var(--activity-physical)", icon: Dumbbell, description: "Health, fitness, and active development." },
    { value: "cognitive", label: "Cognitive", color: "var(--activity-cognitive)", icon: BookOpen, description: "Learning, skills, and knowledge building." },
    { value: "socio_emotional", label: "Socio-emotional", color: "var(--activity-social)", icon: HeartHandshake, description: "Social, emotional, and relationship skills." },
    { value: "spiritual", label: "Spiritual", color: "var(--activity-spiritual)", icon: Sparkles, description: "Values, reflection, and faith-based activities." },
];
const views: { value: CalendarView; label: string }[] = [
    { value: "month", label: "Month" }, { value: "week", label: "Week" }, { value: "day", label: "Day" },
    { value: "days", label: "N-Day" }, { value: "agenda", label: "Agenda" }, { value: "resource", label: "Resource" },
];
const statuses = [
    { value: "to_do", label: "To Do", variant: "primary-light" },
    { value: "in_progress", label: "In Progress", variant: "info-light" },
    { value: "in_review", label: "In Review", variant: "warning-light" },
    { value: "complete", label: "Complete", variant: "success-light" },
] satisfies { value: string; label: string; variant: "primary-light" | "info-light" | "warning-light" | "success-light" }[];

const sections = [["list", "List", List], ["calendar", "Calendar", CalendarDays], ["board", "Board", Columns3]] as const;
const scheduleFormat = new Intl.DateTimeFormat("en-PH", { timeZone: zone, month: "short", day: "numeric", year: "numeric" });
const timeFormat = new Intl.DateTimeFormat("en-PH", { timeZone: zone, hour: "numeric", minute: "2-digit", hour12: true });
const monthFormat = new Intl.DateTimeFormat("en-PH", { timeZone: zone, month: "long", year: "numeric" });

type Activity = { id: number; title: string; date: string; startTime: string | null; endTime: string | null; area: string; location: string | null; description: string | null; frequency: string | null; url: string; status: string; hasAttendance: boolean };
type Overdue = Pick<Activity, "id" | "title" | "date">;
type Result = { activities: Activity[]; canArchive: boolean; overdue: Overdue[] };
type Draft = { id?: number; title: string; activity_date: string; start_time: string; end_time: string; development_area: string; location: string; description: string; frequency: string; occurrences: number; scope: string; series?: boolean; workflow_status: string; hasAttendance?: boolean };

function toInstant(date: string, time = "00:00") {
    return new TZDate(date + "T" + time + ":00+08:00", zone);
}

function toDraft(activity: Activity): Draft {
    return {
        id: activity.id, title: activity.title, activity_date: activity.date, start_time: activity.startTime || "",
        end_time: activity.endTime || "", development_area: activity.area, location: activity.location || "",
        description: activity.description || "", frequency: "none", occurrences: 4, scope: "event", series: Boolean(activity.frequency),
        workflow_status: activity.status, hasAttendance: activity.hasAttendance,
    };
}

function ActivitySchedule({ activity }: { activity: Activity }) {
    return <div className="flex flex-col gap-0.5 tabular-nums">
        <time dateTime={activity.date}>{scheduleFormat.format(toInstant(activity.date))}</time>
        {activity.startTime && <time className="text-xs text-muted-foreground" dateTime={activity.startTime}>
            {timeFormat.format(toInstant(activity.date, activity.startTime))}
            {activity.endTime && ` – ${timeFormat.format(toInstant(activity.date, activity.endTime))}`}
        </time>}
    </div>;
}

function ActivityStatus({ status }: { status: string }) {
    const entry = statuses.find(item => item.value === status);
    return entry ? <Badge variant={entry.variant}>{entry.label}</Badge> : null;
}

function ActivityList({ activities, archived, actions, loading, emptyMessage }: {
    activities: Activity[];
    archived: boolean;
    actions: (activity: Activity) => ReactNode;
    loading: boolean;
    emptyMessage: ReactNode;
}) {
    const columns: ColumnDef<DataGridFeatures, Activity>[] = [
        {
            id: "activity", accessorKey: "title", header: "Activity",
            cell: ({ row }) => <div className="flex min-w-0 flex-col items-start gap-1 whitespace-normal">
                <div className="flex w-full items-start justify-between gap-2">
                    <a className="min-w-0 break-words font-semibold underline-offset-4 hover:underline" href={row.original.url}>{row.original.title}</a>
                    <div className="shrink-0 sm:hidden">{actions(row.original)}</div>
                </div>
                <span className="text-xs text-muted-foreground">{areas.find(area => area.value === row.original.area)?.label}</span>
                <div className="flex flex-col items-start gap-1 text-xs sm:hidden">
                    <ActivitySchedule activity={row.original} />
                    {archived ? <Badge variant="outline">Archived</Badge> : <ActivityStatus status={row.original.status} />}
                </div>
            </div>,
            meta: { skeleton: <Skeleton className="h-8 w-32" /> },
        },
        {
            id: "schedule", header: "Schedule (PHT)", cell: ({ row }) => <ActivitySchedule activity={row.original} />,
            meta: { headerClassName: "hidden sm:table-cell", cellClassName: "hidden sm:table-cell", skeleton: <Skeleton className="h-8 w-24" /> },
        },
        {
            id: "location", header: "Location", accessorKey: "location",
            cell: ({ row }) => <span className="whitespace-normal break-words">{row.original.location || "Unassigned"}</span>,
            meta: { headerClassName: "hidden lg:table-cell", cellClassName: "hidden lg:table-cell", skeleton: <Skeleton className="h-4 w-24" /> },
        },
        {
            id: "status", header: "Status",
            cell: ({ row }) => archived ? <Badge variant="outline">Archived</Badge> : <ActivityStatus status={row.original.status} />,
            meta: { headerClassName: "hidden sm:table-cell", cellClassName: "hidden sm:table-cell", skeleton: <Skeleton className="h-5 w-16" /> },
        },
        {
            id: "actions", header: "Actions", cell: ({ row }) => <div className="flex justify-end">{actions(row.original)}</div>,
            meta: { headerClassName: "hidden sm:table-cell", cellClassName: "hidden sm:table-cell", skeleton: <Skeleton className="h-7 w-24" /> },
        },
    ];
    const table = useTable({ features: dataGridFeatures, columns, data: activities, getRowId: activity => String(activity.id) });

    return <DataGrid table={table} recordCount={activities.length} isLoading={loading} emptyMessage={emptyMessage}
        tableLayout={{ dense: true, rowBorder: true, headerBackground: true }}>
        <div className="min-w-0 overflow-auto"><DataGridTable /></div>
    </DataGrid>;
}

export function ActivityCalendar({ node }: { node: HTMLElement }) {
    const [date, setDate] = useState<Date>(() => new TZDate(new Date(), zone));
    const [view, setView] = useState<CalendarView>("month");
    const [tab, setTab] = useState<string>("list");
    const [result, setResult] = useState<Result>({ activities: [], canArchive: false, overdue: [] });
    const [draft, setDraft] = useState<Draft>();
    const [archiveCandidate, setArchiveCandidate] = useState<Activity>();
    const [deleteCandidate, setDeleteCandidate] = useState<Activity>();
    const [search, setSearch] = useState("");
    const [status, setStatus] = useState("all");
    const [area, setArea] = useState("all");
    const [fromDate, setFromDate] = useState("");
    const [toDate, setToDate] = useState("");
    const [draggedId, setDraggedId] = useState<number>();
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [revision, setRevision] = useState(0);
    const [error, setError] = useState("");
    const [formError, setFormError] = useState("");
    const archived = tab === "archived";
    const month = manilaDate(date).slice(0, 7);
    const base = node.dataset.url || "";
    const canCreate = node.dataset.canCreate?.trim() === "true";
    const endpoint = (id: number, action: string) => (node.dataset.activityUrl || "").replace("/0/", "/" + id + "/").replace(/schedule$/, action);
    const refresh = () => setRevision(value => value + 1);
    const filtered = useMemo(() => result.activities.filter(activity =>
        (activity.title + " " + (activity.location || "")).toLowerCase().includes(search.trim().toLowerCase())
        && (status === "all" || activity.status === status) && (area === "all" || activity.area === area)
        && (!fromDate || activity.date >= fromDate) && (!toDate || activity.date <= toDate),
    ), [result.activities, search, status, area, fromDate, toDate]);

    function switchTab(next: string) {
        if (next === tab) return;
        if (archived !== (next === "archived")) setLoading(true);
        if (archived || next === "archived" || loading || !document.startViewTransition
            || window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
            setTab(next);
            return;
        }
        const nameCalendarEvents = () => {
            const named = new Set<string>();
            node.querySelectorAll<HTMLElement>("button[data-calendar-event-id]").forEach(chip => {
                const id = chip.dataset.calendarEventId;
                if (!id || named.has(id) || !chip.getClientRects().length) return;
                chip.style.viewTransitionName = "activity-" + id;
                named.add(id);
            });
        };
        nameCalendarEvents();
        const transition = document.startViewTransition(() => {
            flushSync(() => setTab(next));
            nameCalendarEvents();
        });
        void transition.finished.finally(() => {
            node.querySelectorAll<HTMLElement>("button[style*='view-transition-name']").forEach(chip => {
                chip.style.removeProperty("view-transition-name");
            });
        });
    }

    useEffect(() => {
        const controller = new AbortController();
        const anchor = toInstant(month + "-01");
        const from = archived ? startOfMonth(anchor) : addDays(startOfMonth(anchor), -7);
        const to = archived ? endOfMonth(anchor) : addDays(endOfMonth(anchor), 45);
        const params = new URLSearchParams({ from: manilaDate(from), to: manilaDate(to), archived: archived ? "1" : "0" });
        setLoading(true);
        setError("");
        workspaceRequest<Result>(base + "?" + params, { signal: controller.signal })
            .then(setResult)
            .catch(error => { if (!controller.signal.aborted) setError(error.message); })
            .finally(() => { if (!controller.signal.aborted) setLoading(false); });
        return () => controller.abort();
    }, [archived, month, revision, base]);

    const events = useMemo<CalendarEvent<Activity>[]>(() => filtered.map(activity => {
        const start = toInstant(activity.date, activity.startTime || undefined);
        const end = activity.endTime ? toInstant(activity.date, activity.endTime) : activity.startTime ? addMinutes(start, 60) : addDays(start, 1);
        return {
            id: String(activity.id), title: activity.title, start, end, allDay: !activity.startTime,
            resourceId: activity.location || "unassigned", data: activity,
            color: areas.find(area => area.value === activity.area)?.color,
        };
    }), [filtered]);

    const resources = useMemo(() => {
        const venues = new Set(result.activities.map(activity => activity.location).filter((venue): venue is string => Boolean(venue)));
        return [...Array.from(venues).sort().map(venue => ({ id: venue, title: venue })), { id: "unassigned", title: "Unassigned location" }];
    }, [result.activities]);

    function create(slot?: Pick<EventCalendarSlotDraft, "start" | "end" | "allDay" | "resourceId">) {
        setFormError("");
        setDraft({
            title: "", activity_date: manilaDate(slot?.start || date), start_time: slot && !slot.allDay ? manilaTime(slot.start) : "",
            end_time: slot && !slot.allDay && manilaDate(slot.start) === manilaDate(slot.end) ? manilaTime(slot.end) : "",
            development_area: "physical", location: slot?.resourceId && slot.resourceId !== "unassigned" ? slot.resourceId : "",
            description: "", frequency: "none", occurrences: 4, scope: "event", workflow_status: "to_do",
        });
    }

    function edit(activity: Activity) {
        setFormError("");
        setDraft(toDraft(activity));
    }

    async function save(next: Draft) {
        setSaving(true);
        setFormError("");
        try {
            const { id, series, hasAttendance, frequency, occurrences, workflow_status, ...fields } = next;
            const previousStatus = result.activities.find(activity => activity.id === id)?.status;
            await workspaceRequest(id ? endpoint(id, "schedule") : base, {
                method: id ? "PATCH" : "POST",
                body: JSON.stringify({
                    ...fields,
                    ...(!id || workflow_status !== previousStatus ? { workflow_status } : {}),
                    ...(!id && frequency !== "none" ? { frequency, occurrences } : {}),
                }),
            });
            setDraft(undefined);
            if (next.activity_date.slice(0, 7) !== month) setDate(toInstant(next.activity_date));
            refresh();
        } catch (error) {
            setFormError((error as Error).message);
        } finally {
            setSaving(false);
        }
    }

    async function changeStatus(activity: Activity, next: string) {
        if (saving || activity.status === next) return;
        setSaving(true);
        setError("");
        try {
            await workspaceRequest(endpoint(activity.id, "status"), { method: "PATCH", body: JSON.stringify({ workflow_status: next }) });
            showToast({ id: "activity-status", tone: "good", title: activity.title + ": " + statuses.find(item => item.value === next)?.label });
            refresh();
        } catch (failure) {
            setError((failure as Error).message);
        } finally {
            setSaving(false);
        }
    }

    async function markAll(items: Overdue[], next: "complete" | "to_do") {
        setSaving(true);
        try {
            const { changed } = await workspaceRequest<{ changed: number[] }>(base.replace(/calendar$/, "statuses"), {
                method: "PATCH", body: JSON.stringify({ ids: items.map(item => item.id), workflow_status: next }),
            });
            showToast(next === "to_do" ? { id: "activity-status", tone: "info", title: "Change undone" } : {
                id: "activity-status", tone: "good", title: changed.length === 1 && items.length === 1 ? items[0].title + " completed" : changed.length + " activities completed",
                action: changed.length ? { label: "Undo", run: () => void markAll(items.filter(item => changed.includes(item.id)), "to_do") } : undefined,
            });
        } catch (failure) {
            showToast({ id: "activity-status", tone: "bad", title: "Status not saved", text: (failure as Error).message });
        } finally {
            setSaving(false);
            refresh();
        }
    }

    async function remove(activity: Activity) {
        setSaving(true);
        setError("");
        try {
            await workspaceRequest(endpoint(activity.id, "remove"), { method: "DELETE", body: "{}" });
            refresh();
        } catch (failure) {
            setError((failure as Error).message);
        } finally {
            setDeleteCandidate(undefined);
            setSaving(false);
        }
    }

    async function archive(activity: Activity) {
        setSaving(true);
        try {
            await workspaceRequest(endpoint(activity.id, "archive"), { method: "PATCH", body: JSON.stringify({ archived: !archived }) });
            setArchiveCandidate(undefined); refresh();
        } catch (error) {
            setError((error as Error).message);
            setArchiveCandidate(undefined);
        } finally {
            setSaving(false);
        }
    }

    const upcoming = filtered.filter(activity => activity.date >= manilaDate(new Date())).slice(0, 5);
    const listed = filtered.filter(activity => activity.date.startsWith(month));
    const hasFilters = Boolean(search || fromDate || toDate || status !== "all" || area !== "all");
    const editedActivity = result.activities.find(activity => activity.id === draft?.id);
    const resetFilters = () => { setSearch(""); setStatus("all"); setArea("all"); setFromDate(""); setToDate(""); };
    const phone = useBottomSheet();
    const actions = (activity: Activity, inEditor = false) => (!archived || result.canArchive) && (phone ? <ActionMenu title={activity.title}
            trigger={<Button type="button" size="icon-sm" variant="ghost" disabled={saving} aria-label={`Actions for ${activity.title}`}><MoreHorizontal aria-hidden="true" /></Button>}
            entries={[
                ...(!archived && node.dataset.attendanceUrl ? [{ key: "attendance", label: "Attendance", icon: <Users aria-hidden="true" />, href: `${node.dataset.attendanceUrl.replace(/\/0$/, "/" + activity.id)}?month=${activity.date.slice(0, 7)}` }] : []),
                ...(!archived && !inEditor ? [
                    { key: "edit", label: "Edit", onSelect: () => edit(activity) },
                    ...statuses.map((option, index) => ({ key: "status-" + option.value, label: "Status: " + option.label, current: option.value === activity.status, separated: !index,
                        onSelect: () => { if (option.value !== activity.status) void changeStatus(activity, option.value); } })),
                ] : []),
                ...(result.canArchive ? [
                    { key: "archive", label: archived ? "Restore" : "Archive", separated: !archived, onSelect: () => { if (inEditor) setDraft(undefined); setArchiveCandidate(activity); } },
                    ...(!activity.hasAttendance ? [{ key: "delete", label: "Delete", destructive: true, onSelect: () => { if (inEditor) setDraft(undefined); setDeleteCandidate(activity); } }] : []),
                ] : []),
            ]} /> : <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button type="button" size="icon-sm" variant="ghost" disabled={saving} aria-label={`Actions for ${activity.title}`}><MoreHorizontal aria-hidden="true" /></Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="rlcp-scheduling">
                {!archived && node.dataset.attendanceUrl && <DropdownMenuItem asChild>
                    <a href={`${node.dataset.attendanceUrl.replace(/\/0$/, "/" + activity.id)}?month=${activity.date.slice(0, 7)}`}><Users aria-hidden="true" /> Attendance</a>
                </DropdownMenuItem>}
                {!archived && !inEditor && <>
                    <DropdownMenuItem onSelect={() => edit(activity)}>Edit</DropdownMenuItem>
                    <DropdownMenuSub>
                        <DropdownMenuSubTrigger>Change status</DropdownMenuSubTrigger>
                        <DropdownMenuSubContent className="rlcp-scheduling">
                            <DropdownMenuRadioGroup value={activity.status} onValueChange={next => void changeStatus(activity, next)}>
                                {statuses.map(option => <DropdownMenuRadioItem key={option.value} value={option.value}>{option.label}</DropdownMenuRadioItem>)}
                            </DropdownMenuRadioGroup>
                        </DropdownMenuSubContent>
                    </DropdownMenuSub>
                </>}
                {result.canArchive && <>
                    {!archived && <DropdownMenuSeparator />}
                    <DropdownMenuItem onSelect={() => { if (inEditor) setDraft(undefined); setArchiveCandidate(activity); }}>{archived ? "Restore" : "Archive"}</DropdownMenuItem>
                    {!activity.hasAttendance && <DropdownMenuItem className="text-destructive" onSelect={() => { if (inEditor) setDraft(undefined); setDeleteCandidate(activity); }}>Delete</DropdownMenuItem>}
                </>}
            </DropdownMenuContent>
        </DropdownMenu>);

    const filters = <div className="grid min-w-0 grid-cols-2 items-center gap-2 lg:flex lg:flex-wrap" role="group" aria-label="Activity filters">
            <label className="col-span-2 flex min-w-0 items-center gap-2 lg:flex-1">
                <Search className="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                <Input type="search" aria-label="Search activities" placeholder="Search by title or location" value={search} onChange={event => setSearch(event.target.value)} />
            </label>
            <WorkspaceSelect label="Filter by status" value={status} options={[{ value: "all", label: "All statuses" }, ...statuses]} onChange={setStatus} />
            <WorkspaceSelect label="Filter by development area" value={area} options={[{ value: "all", label: "All areas" }, ...areas]} onChange={setArea} />
            <Popover>
                <PopoverTrigger asChild>
                    <Button type="button" size="sm" variant="outline"><CalendarDays aria-hidden="true" />
                        {fromDate || toDate ? `${fromDate || "Any date"} – ${toDate || "Any date"}` : "Date range"}
                    </Button>
                </PopoverTrigger>
                <PopoverContent align="end" className="rlcp-scheduling grid gap-3">
                    <label className="grid gap-1 text-sm">From<Input type="date" max={toDate || undefined} value={fromDate} onChange={event => { setFromDate(event.target.value); if (event.target.value) setDate(toInstant(event.target.value)); }} /></label>
                    <label className="grid gap-1 text-sm">Through<Input type="date" min={fromDate || undefined} value={toDate} onChange={event => setToDate(event.target.value)} /></label>
                </PopoverContent>
            </Popover>
            {hasFilters && <Button type="button" size="sm" variant="ghost" onClick={resetFilters}>Clear filters</Button>}
        </div>;

    return <section className="activity-panel flex min-w-0 flex-col gap-4" aria-label="Activity scheduling">
        <header>
            <h1>Activities</h1>
            <WorkspaceTabs node={node} url={node.dataset.pageUrl} label="Activity views" />
        </header>
        <div className="flex flex-wrap items-center justify-between gap-3">
            <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Activity layout">
            <div className="flex flex-wrap gap-1 rounded-lg border border-border bg-card p-1">
                {sections.map(([value, label, Icon]) => <Button key={value} type="button" size="sm"
                    variant={tab === value ? "default" : "ghost"} aria-pressed={tab === value} onClick={() => switchTab(value)}><Icon aria-hidden="true" /> {label}</Button>)}
            </div>
            <Button type="button" size="sm" variant={archived ? "default" : "link"} aria-pressed={archived} onClick={() => switchTab("archived")}>Archived</Button>
            </div>
            {canCreate && <Button type="button" className="ml-auto" onClick={() => create()}><Plus aria-hidden="true" /> Add Activity</Button>}
        </div>
        {error && <div role="alert" className="flex items-center gap-2">{error}<Button size="sm" type="button" onClick={refresh}>Retry</Button></div>}
        {!archived && result.overdue.length > 0 && <section className="activity-overdue" aria-labelledby="activity-overdue-title">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="activity-overdue-title">{result.overdue.length === 1 ? "1 past activity is still To Do" : result.overdue.length + " past activities are still To Do"}</h2>
                    <p>The date has passed. Mark the finished ones as complete.</p>
                </div>
                <Button type="button" size="sm" disabled={saving} onClick={() => void markAll(result.overdue, "complete")}>
                    {result.overdue.length === 1 ? "Mark as complete" : `Mark all ${result.overdue.length} as complete`}
                </Button>
            </div>
            {result.overdue.length > 1 && <details>
                <summary>Choose one by one</summary>
                <ul>{result.overdue.map(item => <li key={item.id}>
                    <span><strong>{item.title}</strong><small>{format(toInstant(item.date), "MMM d, yyyy")}</small></span>
                    <Button type="button" size="sm" variant="outline" disabled={saving} aria-label={"Mark " + item.title + " as complete"}
                        onClick={() => void markAll([item], "complete")}>Mark complete</Button>
                </li>)}</ul>
            </details>}
        </section>}
        <div className="activity-view min-w-0">
        {tab === "calendar" ? <div className="grid min-w-0 gap-4 xl:grid-cols-[minmax(0,1fr)_16rem]">
            <div className="rlc-panel min-w-0 p-3">
                <div className="mb-3">{filters}</div>
                <EventCalendar<Activity> timeZone={zone} events={events} date={date} onDateChange={setDate}
                    view={view} onViewChange={setView} dayCount={3} resources={resources}
                    onEventClick={occurrence => { if (occurrence.event.data) edit(occurrence.event.data); }}
                    onSelectSlot={canCreate ? create : undefined}
                    onSlotClick={canCreate ? slot => create({ start: slot.date, end: slot.end || addMinutes(slot.date, 60), allDay: slot.allDay, resourceId: slot.resourceId }) : undefined}
                    onEventUpdate={update => {
                        const found = update.event.data;
                        if (!found || found.hasAttendance || saving) return false;
                        const next = toDraft(found);
                        next.activity_date = manilaDate(update.start);
                        next.start_time = update.allDay ? "" : manilaTime(update.start);
                        next.end_time = update.allDay || manilaDate(update.start) !== manilaDate(update.end) ? "" : manilaTime(update.end);
                        if (update.resourceId !== undefined) next.location = update.resourceId === "unassigned" ? "" : update.resourceId;
                        setFormError("");
                        setDraft(next);
                        return false;
                    }}>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <EventCalendarNav showViewSwitcher={false} />
                        <WorkspaceSelect label="Calendar view" value={view} options={views} onChange={value => setView(value as CalendarView)} />
                    </div>
                    {loading ? <SkeletonLines label="Loading activities…" rows={6} /> :
                        <div className="mt-3 min-w-0 overflow-auto"><EventCalendarContent /></div>}
                </EventCalendar>
            </div>
            <aside className="rlc-panel flex flex-col gap-4 p-4">
                <section className="grid gap-2">
                    <h2 className="font-semibold">Upcoming activities</h2>
                    {loading ? <SkeletonLines /> : upcoming.length ? <ul className="divide-y divide-border">{upcoming.map(activity => {
                        const category = areas.find(area => area.value === activity.area);
                        const Icon = category?.icon ?? CalendarDays;
                        const day = toInstant(activity.date);
                        return <li key={activity.id} className="flex items-start gap-2 py-2">
                            <time dateTime={activity.date} aria-label={scheduleFormat.format(day)} className="grid min-w-10 shrink-0 place-items-center rounded-md border border-border px-1 py-1 leading-tight">
                                <span className="text-xs uppercase text-muted-foreground">{day.toLocaleString("en-PH", { month: "short", timeZone: zone })}</span>
                                <span className="text-sm font-semibold tabular-nums">{day.getDate()}</span>
                            </time>
                            <Icon className="mt-1 size-4 shrink-0" aria-hidden="true" />
                            <div className="grid min-w-0 gap-1">
                                <a href={activity.url} className="break-words text-sm font-medium hover:underline">{activity.title}</a>
                                <p className="text-xs text-muted-foreground">{activity.startTime ? timeFormat.format(toInstant(activity.date, activity.startTime)) : "Time not set"}</p>
                                {category && <div><Badge variant="outline"><span className="size-1.5 rounded-full" style={{ backgroundColor: category.color }} aria-hidden="true" />{category.label}</Badge></div>}
                            </div>
                        </li>;
                    })}</ul> : <p className="text-sm text-muted-foreground">No upcoming activities in this period.</p>}
                </section>
                <section className="grid gap-2 border-t border-border pt-4">
                    <h2 className="font-semibold">Activity types</h2>
                    <ul className="grid gap-2">{areas.map(area => <li key={area.value} className="flex items-start gap-2 text-xs">
                        <span className="mt-1 size-2 shrink-0 rounded-full" style={{ backgroundColor: area.color }} aria-hidden="true" />
                        <div><strong className="font-semibold">{area.label}</strong> <span className="text-muted-foreground">{area.description}</span></div>
                    </li>)}</ul>
                </section>
            </aside>
        </div> : <div className="rlc-panel flex flex-col gap-3 p-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-col gap-0.5">
                    <h2 className="text-lg font-semibold tracking-tight">{monthFormat.format(date)}</h2>
                    {!loading && <p className="text-xs tabular-nums text-muted-foreground" role="status">{listed.length} {listed.length === 1 ? "activity" : "activities"}</p>}
                </div>
                <div className="flex items-center gap-1">
                    <Button type="button" size="icon-sm" variant="outline" aria-label="Previous month" onClick={() => setDate(addMonths(date, -1))}><ArrowLeft aria-hidden="true" /></Button>
                    <Button type="button" size="icon-sm" variant="outline" aria-label="Next month" onClick={() => setDate(addMonths(date, 1))}><ArrowRight aria-hidden="true" /></Button>
                </div>
            </div>
            {filters}
            {tab === "board" ? loading ? <SkeletonLines label="Loading activities…" /> :
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">{statuses.map(column => {
                    const cards = listed.filter(activity => activity.status === column.value);
                    return <section key={column.value} className="flex min-w-0 flex-col gap-3 border bg-muted/30 p-3"
                        onDragOver={event => { if (draggedId !== undefined && !saving) event.preventDefault(); }}
                        onDrop={event => {
                            event.preventDefault();
                            const activity = listed.find(item => item.id === draggedId);
                            setDraggedId(undefined);
                            if (activity) void changeStatus(activity, column.value);
                        }}>
                        <h2 className="flex items-center gap-2 text-sm font-semibold">
                            <Badge variant={column.variant}>{column.label}</Badge>
                            <span className="tabular-nums text-muted-foreground">({cards.length})</span>
                        </h2>
                        {!cards.length && <p className="text-sm text-muted-foreground">No activities</p>}
                        {cards.map(activity => <article key={activity.id} draggable={!saving}
                            onDragStart={event => { event.dataTransfer.effectAllowed = "move"; event.dataTransfer.setData("text/plain", String(activity.id)); setDraggedId(activity.id); }}
                            onDragEnd={() => setDraggedId(undefined)}
                            style={{ viewTransitionName: "activity-" + activity.id }} className="flex min-w-0 flex-col gap-2 border bg-card p-3 text-sm">
                            <div className="flex items-start justify-between gap-2">
                                <a className="min-w-0 break-words font-semibold hover:underline" href={activity.url}>{activity.title}</a>
                                <div className="shrink-0">{actions(activity)}</div>
                            </div>
                            <p className="text-xs text-muted-foreground">{scheduleFormat.format(toInstant(activity.date))}{activity.startTime && `, ${timeFormat.format(toInstant(activity.date, activity.startTime))}`} · {activity.location || "Unassigned location"}</p>
                        </article>)}
                    </section>;
                })}</div> : <ActivityList activities={listed} archived={archived} actions={actions} loading={loading}
                    emptyMessage={<div className="flex min-h-[clamp(14rem,42dvh,28rem)] flex-col items-center justify-center gap-2">
                        <p className="text-sm text-muted-foreground">{error ? "Activities could not load." : `No ${archived ? "archived " : ""}activities match this month.`}</p>
                        {!error && (hasFilters
                            ? <Button type="button" size="sm" variant="outline" onClick={resetFilters}>Clear filters</Button>
                            : !archived && canCreate && <Button type="button" size="sm" variant="outline" onClick={() => create()}>Add Activity</Button>)}
                    </div>} />}
        </div>}
        </div>
        <Dialog open={Boolean(draft)} onOpenChange={open => { if (!open && !saving) setDraft(undefined); }}>
            {draft && <DialogContent className="max-h-[90dvh] overflow-auto rlcp-scheduling">
                <DialogTitle>{draft.id ? "Edit Activity" : "Create Activity"}</DialogTitle>
                <DialogDescription>{draft.id ? "Update the schedule and venue." : "Schedule a program activity."}</DialogDescription>
                <form className="flex flex-col gap-3" onSubmit={(event: FormEvent) => { event.preventDefault(); void save(draft); }}>
                    <label className="flex flex-col gap-1 text-sm">Activity title<Input required maxLength={255} value={draft.title} onChange={event => setDraft({ ...draft, title: event.target.value })} /></label>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <label className="flex flex-col gap-1 text-sm">Date<Input required readOnly={draft.hasAttendance} type="date" value={draft.activity_date} onChange={event => setDraft({ ...draft, activity_date: event.target.value })} /></label>
                        <label className="flex flex-col gap-1 text-sm">Start time<Input readOnly={draft.hasAttendance} type="time" value={draft.start_time} onChange={event => setDraft({ ...draft, start_time: event.target.value })} /></label>
                        <label className="flex flex-col gap-1 text-sm">End time<Input readOnly={draft.hasAttendance} type="time" value={draft.end_time} onChange={event => setDraft({ ...draft, end_time: event.target.value })} /></label>
                    </div>
                    {draft.hasAttendance && <p className="text-xs text-muted-foreground">Attendance history locks the schedule.</p>}
                    <div className="flex flex-wrap gap-3">
                        <div className="flex flex-col gap-1 text-sm"><span>Development area</span><WorkspaceSelect label="Development area" value={draft.development_area} options={areas} onChange={value => setDraft({ ...draft, development_area: value })} /></div>
                        {!draft.id && <div className="flex flex-col gap-1 text-sm"><span>Recurrence</span><WorkspaceSelect label="Recurrence" value={draft.frequency} options={[
                            { value: "none", label: "Does not repeat" }, { value: "daily", label: "Daily" }, { value: "weekly", label: "Weekly" }, { value: "monthly", label: "Monthly" },
                        ]} onChange={value => setDraft({ ...draft, frequency: value })} /></div>}
                        <div className="flex flex-col gap-1 text-sm"><span>Status</span><WorkspaceSelect label="Activity status" value={draft.workflow_status} options={statuses} onChange={value => setDraft({ ...draft, workflow_status: value })} /></div>
                        {draft.series && !draft.hasAttendance && <div className="flex flex-col gap-1 text-sm"><span>Apply changes to</span><WorkspaceSelect label="Apply changes to" value={draft.scope} options={[
                            { value: "event", label: "This event" }, { value: "future", label: "This and future events" },
                        ]} onChange={value => setDraft({ ...draft, scope: value })} /></div>}
                    </div>
                    {draft.frequency !== "none" && <label className="flex flex-col gap-1 text-sm">Number of occurrences<Input required type="number" min={2} max={52} value={draft.occurrences} onChange={event => setDraft({ ...draft, occurrences: Number(event.target.value) })} /></label>}
                    <label className="flex flex-col gap-1 text-sm">Location or venue<Input maxLength={255} value={draft.location} onChange={event => setDraft({ ...draft, location: event.target.value })} /></label>
                    <label className="flex flex-col gap-1 text-sm">Description<textarea className="rounded-md border bg-background p-2" rows={3} maxLength={5000} value={draft.description} onChange={event => setDraft({ ...draft, description: event.target.value })} /></label>
                    {formError && <p role="alert" className="text-destructive">{formError}</p>}
                    {editedActivity && <div className="flex flex-wrap items-center gap-2">
                        <a className="text-sm underline" href={editedActivity.url}>View activity details</a>
                        <div className="ml-auto">{actions(editedActivity, true)}</div>
                    </div>}
                    <DialogFooter><Button type="button" variant="outline" disabled={saving} onClick={() => setDraft(undefined)}>Cancel</Button><Button type="submit" disabled={saving}>{saving ? "Saving…" : "Save Changes"}</Button></DialogFooter>
                </form>
            </DialogContent>}
        </Dialog>
        <AlertDialog open={Boolean(archiveCandidate)} onOpenChange={open => { if (!open && !saving) setArchiveCandidate(undefined); }}>
            <AlertDialogContent className="rlcp-scheduling">
                <AlertDialogTitle>{archived ? "Restore activity?" : "Archive activity?"}</AlertDialogTitle>
                <AlertDialogDescription>{archiveCandidate?.title}. Existing attendance stays in the Attendance sheet.</AlertDialogDescription>
                <div className="flex justify-end gap-2">
                    <AlertDialogCancel disabled={saving}>Cancel</AlertDialogCancel>
                    <AlertDialogAction disabled={saving} onClick={event => { event.preventDefault(); if (archiveCandidate) void archive(archiveCandidate); }}>{archived ? "Restore" : "Archive"}</AlertDialogAction>
                </div>
            </AlertDialogContent>
        </AlertDialog>
        <AlertDialog open={Boolean(deleteCandidate)} onOpenChange={open => { if (!open && !saving) setDeleteCandidate(undefined); }}>
            <AlertDialogContent className="rlcp-scheduling">
                <AlertDialogTitle>Delete activity?</AlertDialogTitle>
                <AlertDialogDescription>{deleteCandidate?.title} will be permanently deleted.</AlertDialogDescription>
                <div className="flex justify-end gap-2">
                    <AlertDialogCancel disabled={saving}>Cancel</AlertDialogCancel>
                    <AlertDialogAction disabled={saving} onClick={event => { event.preventDefault(); if (deleteCandidate) void remove(deleteCandidate); }}>Delete</AlertDialogAction>
                </div>
            </AlertDialogContent>
        </AlertDialog>
    </section>;
}
