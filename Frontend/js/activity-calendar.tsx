import { useEffect, useMemo, useState, type FormEvent } from "react";
import { flushSync } from "react-dom";
import { TZDate } from "@date-fns/tz";
import { addDays, addMinutes, addMonths, startOfMonth, endOfMonth } from "date-fns";
import { EventCalendar } from "@/components/reui/event-calendar/event-calendar";
import { EventCalendarContent } from "@/components/reui/event-calendar/event-calendar-content";
import { EventCalendarNav } from "@/components/reui/event-calendar/event-calendar-nav";
import type { CalendarEvent, CalendarView, EventCalendarSlotDraft } from "@/components/reui/event-calendar/event-calendar-types";
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogTitle } from "@/components/ui/alert-dialog";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { WorkspaceSelect } from "./workspace-select";
import { manilaDate, manilaTime, workspaceRequest } from "./activity-workspace-api";

const zone = "Asia/Manila";
const areas = [
    { value: "physical", label: "Physical", color: "var(--activity-physical)" },
    { value: "cognitive", label: "Cognitive", color: "var(--activity-cognitive)" },
    { value: "socio_emotional", label: "Socio-emotional", color: "var(--activity-social)" },
    { value: "spiritual", label: "Spiritual", color: "var(--activity-spiritual)" },
];
const views: { value: CalendarView; label: string }[] = [
    { value: "month", label: "Month" }, { value: "week", label: "Week" }, { value: "day", label: "Day" },
    { value: "days", label: "N-Day" }, { value: "agenda", label: "Agenda" }, { value: "resource", label: "Resource" },
];
const statuses = [
    { value: "to_do", label: "To Do" }, { value: "in_progress", label: "In Progress" },
    { value: "in_review", label: "In Review" }, { value: "complete", label: "Complete" },
];

type Activity = { id: number; title: string; date: string; startTime: string | null; endTime: string | null; area: string; location: string | null; description: string | null; frequency: string | null; url: string; status: string; hasAttendance: boolean };
type Result = { activities: Activity[]; canArchive: boolean };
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

export function ActivityCalendar({ node }: { node: HTMLElement }) {
    const [date, setDate] = useState<Date>(() => new TZDate(new Date(), zone));
    const [view, setView] = useState<CalendarView>("month");
    const [tab, setTab] = useState("calendar");
    const [result, setResult] = useState<Result>({ activities: [], canArchive: false });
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
            setResult(current => ({ ...current, activities: current.activities.map(item => item.id === activity.id ? { ...item, status: next } : item) }));
        } catch (failure) {
            setError((failure as Error).message);
        } finally {
            setSaving(false);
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
    const actions = (activity: Activity) => <div className="flex flex-wrap gap-2">
        {!archived && <Button type="button" size="sm" variant="outline" onClick={() => edit(activity)}>Edit</Button>}
        {result.canArchive && <Button type="button" size="sm" variant="outline" onClick={() => setArchiveCandidate(activity)}>{archived ? "Restore" : "Archive"}</Button>}
        {result.canArchive && !activity.hasAttendance && <Button type="button" size="sm" variant="outline" className="text-destructive" onClick={() => setDeleteCandidate(activity)}>Delete</Button>}
    </div>;

    return <section className="flex min-w-0 flex-col gap-4" aria-label="Activity scheduling">
        <header>
            <h1 className="text-3xl font-bold tracking-tight">Activities</h1>
            <p className="text-sm text-muted-foreground">Plan, schedule, and manage program activities.</p>
        </header>
        <div className="flex flex-wrap items-center justify-between gap-3">
            <div className="flex flex-wrap gap-2" aria-label="Activities sections">
                {[["calendar", "Calendar"], ["list", "Activity List"], ["board", "Board"], ["archived", "Archived"]].map(([value, label]) =>
                    <Button key={value} type="button" size="sm" variant={tab === value ? "default" : "outline"} aria-pressed={tab === value} onClick={() => switchTab(value)}>{label}</Button>)}
            </div>
            <Button type="button" onClick={() => create()}>Create Activity</Button>
        </div>
        <div className="flex flex-wrap items-end gap-3" aria-label="Activity filters">
            <label className="flex flex-col gap-1 text-sm">Search activities<Input type="search" placeholder="Title or location" value={search} onChange={event => setSearch(event.target.value)} /></label>
            <WorkspaceSelect label="Filter by status" value={status} options={[{ value: "all", label: "All statuses" }, ...statuses]} onChange={setStatus} />
            <WorkspaceSelect label="Filter by development area" value={area} options={[{ value: "all", label: "All areas" }, ...areas]} onChange={setArea} />
            <label className="flex flex-col gap-1 text-sm">From<Input type="date" max={toDate || undefined} value={fromDate} onChange={event => { setFromDate(event.target.value); if (event.target.value) setDate(toInstant(event.target.value)); }} /></label>
            <label className="flex flex-col gap-1 text-sm">Through<Input type="date" min={fromDate || undefined} value={toDate} onChange={event => setToDate(event.target.value)} /></label>
            {hasFilters && <Button type="button" size="sm" variant="ghost" onClick={resetFilters}>Clear filters</Button>}
        </div>
        {error && <div role="alert" className="flex items-center gap-2">{error}<Button size="sm" type="button" onClick={refresh}>Retry</Button></div>}
        <div className="activity-view min-w-0">
        {tab === "calendar" ? <div className="grid min-w-0 gap-4 xl:grid-cols-[minmax(0,1fr)_16rem]">
            <div className="rlc-panel min-w-0 p-3">
                <EventCalendar<Activity> timeZone={zone} events={events} date={date} onDateChange={setDate}
                    view={view} onViewChange={setView} dayCount={3} resources={resources}
                    onEventClick={occurrence => { if (occurrence.event.data) edit(occurrence.event.data); }}
                    onSelectSlot={create}
                    onSlotClick={slot => create({ start: slot.date, end: slot.end || addMinutes(slot.date, 60), allDay: slot.allDay, resourceId: slot.resourceId })}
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
                    {loading ? <div role="status"><span className="sr-only">Loading activities…</span><Skeleton className="h-48 w-full" /></div> :
                        <div className="mt-3 min-w-0 overflow-auto"><EventCalendarContent /></div>}
                </EventCalendar>
            </div>
            <aside className="rlc-panel flex flex-col gap-4 p-4">
                <h2 className="font-semibold">Activity types</h2>
                <ul className="flex flex-col gap-2 text-sm">{areas.map(area => <li key={area.value} className="flex items-center gap-2">
                    <span className="size-2 rounded-full" style={{ backgroundColor: area.color }} aria-hidden="true" />{area.label}
                </li>)}</ul>
                <h2 className="font-semibold">Upcoming activities</h2>
                {loading ? <Skeleton className="h-16 w-full" /> : upcoming.length ? <ul className="flex flex-col gap-3">{upcoming.map(activity => <li key={activity.id}>
                    <a href={activity.url} className="font-medium hover:underline">{activity.title}</a><p className="text-xs text-muted-foreground">{activity.date} {activity.startTime}</p>
                </li>)}</ul> : <p className="text-sm text-muted-foreground">No upcoming activities in this period.</p>}
            </aside>
        </div> : <div className="rlc-panel flex flex-col gap-3 p-4">
            <div className="flex flex-wrap items-center gap-2">
                <Button type="button" size="sm" variant="outline" onClick={() => setDate(addMonths(date, -1))}>Previous month</Button>
                <span>{month}</span>
                <Button type="button" size="sm" variant="outline" onClick={() => setDate(addMonths(date, 1))}>Next month</Button>
            </div>
            {loading ? <div role="status"><span className="sr-only">Loading activities…</span><Skeleton className="h-28 w-full" /></div> :
                tab === "board" ? <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">{statuses.map(column => {
                    const cards = listed.filter(activity => activity.status === column.value);
                    return <section key={column.value} className="flex min-w-0 flex-col gap-3 border bg-muted/30 p-3"
                        onDragOver={event => { if (draggedId !== undefined && !saving) event.preventDefault(); }}
                        onDrop={event => {
                            event.preventDefault();
                            const activity = listed.find(item => item.id === draggedId);
                            setDraggedId(undefined);
                            if (activity) void changeStatus(activity, column.value);
                        }}>
                        <h2 className="text-sm font-semibold">{column.label} <span className="text-muted-foreground">({cards.length})</span></h2>
                        {!cards.length && <p className="text-sm text-muted-foreground">No activities</p>}
                        {cards.map(activity => <article key={activity.id} draggable={!saving}
                            onDragStart={event => { event.dataTransfer.effectAllowed = "move"; event.dataTransfer.setData("text/plain", String(activity.id)); setDraggedId(activity.id); }}
                            onDragEnd={() => setDraggedId(undefined)}
                            style={{ viewTransitionName: "activity-" + activity.id }} className="flex min-w-0 flex-col gap-2 border bg-card p-3 text-sm">
                            <a className="break-words font-semibold hover:underline" href={activity.url}>{activity.title}</a>
                            <p className="text-xs text-muted-foreground">{activity.date} {activity.startTime} · {activity.location || "Unassigned location"}</p>
                            <WorkspaceSelect label={`Status for ${activity.title}`} value={activity.status} options={statuses} disabled={saving} onChange={next => void changeStatus(activity, next)} />
                            {actions(activity)}
                        </article>)}
                    </section>;
                })}</div> : listed.length ? <ul className="divide-y">{listed.map(activity => <li key={activity.id}
                    style={archived ? undefined : { viewTransitionName: "activity-" + activity.id }} className="flex flex-wrap items-center justify-between gap-2 py-3">
                    <div><a className="font-semibold hover:underline" href={activity.url}>{activity.title}</a><p className="text-xs text-muted-foreground">{activity.date} {activity.startTime} · {activity.location || "Unassigned location"} · {statuses.find(item => item.value === activity.status)?.label}</p></div>
                    {actions(activity)}
                </li>)}</ul> : <p className="text-sm">No {archived ? "archived " : ""}activities match this month and filters.</p>}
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
                        {result.canArchive && <Button type="button" size="sm" variant="outline" disabled={saving}
                            onClick={() => { setDraft(undefined); setArchiveCandidate(editedActivity); }}>Archive</Button>}
                        {result.canArchive && !editedActivity.hasAttendance && <Button type="button" size="sm" variant="outline" disabled={saving}
                            className="text-destructive" onClick={() => { setDraft(undefined); setDeleteCandidate(editedActivity); }}>Delete</Button>}
                    </div>}
                    <DialogFooter><Button type="button" variant="outline" disabled={saving} onClick={() => setDraft(undefined)}>Cancel</Button><Button type="submit" disabled={saving}>{saving ? "Saving…" : "Save Changes"}</Button></DialogFooter>
                </form>
            </DialogContent>}
        </Dialog>
        <AlertDialog open={Boolean(archiveCandidate)} onOpenChange={open => { if (!open && !saving) setArchiveCandidate(undefined); }}>
            <AlertDialogContent className="rlcp-scheduling">
                <AlertDialogTitle>{archived ? "Restore activity?" : "Archive activity?"}</AlertDialogTitle>
                <AlertDialogDescription>{archiveCandidate?.title}. Existing attendance stays available in reports.</AlertDialogDescription>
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
