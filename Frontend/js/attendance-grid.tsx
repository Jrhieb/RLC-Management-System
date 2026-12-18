import { useEffect, useMemo, useState } from "react";
import { type ColumnDef, useTable } from "@tanstack/react-table";
import { DataGrid, dataGridFeatures } from "@/components/reui/data-grid/data-grid";
import { DataGridTable } from "@/components/reui/data-grid/data-grid-table";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { WorkspaceSelect } from "./workspace-select";
import { manilaDate, workspaceRequest } from "./activity-workspace-api";

type Person = { id: number; name: string; reference: string; group: string; statuses: Record<number, string> };
type Column = { id: number; title: string; date: string; week: string };
type GridData = {
    columns: Column[];
    rows: Person[];
    pages: number;
    hasNextWeeks: boolean;
    canFilterCaseworkers: boolean;
    caseworkers: { id: number; name: string }[];
};

function Status({ status }: { status?: string }) {
    if (status === "present") return <span className="text-success-foreground" aria-label="Present" title="Present">✓</span>;
    if (!status || status === "unmarked") return <span className="text-muted-foreground" aria-label="Unmarked" title="Unmarked">—</span>;
    return <span className="capitalize">{status.replaceAll("_", " ")}</span>;
}

function Group({ name, rows, columns, list }: { name: string; rows: Person[]; columns: Column[]; list: boolean }) {
    const definitions = useMemo<ColumnDef<typeof dataGridFeatures, Person>[]>(() => {
        const display: ColumnDef<typeof dataGridFeatures, Person> = {
            accessorKey: "name", header: "Beneficiary",
            cell: ({ row }) => <div className="flex flex-col"><strong>{row.original.name}</strong><span className="text-xs text-muted-foreground">{row.original.reference}</span></div>,
        };
        if (list) return [display, {
            id: "attendance", header: "Attendance by activity",
            cell: ({ row }) => <ul className="flex flex-wrap gap-3">{columns.map(column => <li key={column.id} className="flex gap-2">
                <span>{column.title} · {column.date.slice(5)}</span><Status status={row.original.statuses[column.id]} />
            </li>)}</ul>,
        }];
        const weeks = Map.groupBy(columns, column => column.week);
        return [display, ...Array.from(weeks, ([week, activities]) => ({
            id: week, header: "Week of " + week,
            columns: activities.map(column => ({
                id: String(column.id),
                header: () => <span className="whitespace-normal">{column.title}<br /><small className="text-xs">{column.date.slice(5)}</small></span>,
                cell: ({ row }: { row: { original: Person } }) => <Status status={row.original.statuses[column.id]} />,
            })),
        }))];
    }, [columns, list]);
    const table = useTable({ features: dataGridFeatures, columns: definitions, data: rows, getRowId: row => String(row.id) });
    return <section className="flex flex-col gap-2" aria-label={name}>
        <h3 className="font-semibold">{name}</h3>
        <div className="overflow-auto"><DataGrid table={table} recordCount={rows.length} tableLayout={{ dense: true, cellBorder: true, width: "auto" }}>
            <DataGridTable />
        </DataGrid></div>
    </section>;
}

export function AttendanceGrid({ node }: { node: HTMLElement }) {
    const query = new URLSearchParams(location.search);
    const [month, setMonth] = useState(query.get("month") || node.dataset.month || manilaDate(new Date()).slice(0, 7));
    const [week, setWeek] = useState(1);
    const [page, setPage] = useState(1);
    const [activity, setActivity] = useState(node.dataset.activity || "all");
    const [worker, setWorker] = useState("all");
    const [sort, setSort] = useState("asc");
    const [list, setList] = useState(false);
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
        const params = new URLSearchParams({ format: "grid", month, week_page: String(week), roster_page: String(page), sort });
        if (activity !== "all") params.set("activity_id", activity);
        if (worker !== "all") params.set("caseworker", worker);
        const search = new URLSearchParams(location.search).get("search");
        if (search) params.set("search", search);
        setLoading(true);
        setError("");
        workspaceRequest<GridData>(node.dataset.url + "?" + params, { signal: controller.signal })
            .then(setData)
            .catch(error => { if (!controller.signal.aborted) setError(error.message); })
            .finally(() => { if (!controller.signal.aborted) setLoading(false); });
        return () => controller.abort();
    }, [node, month, week, page, activity, worker, sort, revision]);

    const options = JSON.parse(node.dataset.activities || "[]") as { id: number; title: string; date: string }[];
    const displayed = options.filter(option => option.date.startsWith(month));
    const groups = Map.groupBy(data?.rows || [], row => row.group);

    return <section aria-label="Attendance roster" aria-busy={loading} className="rlc-panel flex min-w-0 flex-col gap-4 p-4">
        <div className="flex flex-wrap items-end gap-3">
            <label className="flex flex-col gap-1 text-xs">Month<Input type="month" value={month} onChange={event => {
                if (!event.target.value) return;
                setMonth(event.target.value); setWeek(1); setPage(1); setActivity("all");
            }} /></label>
            <WorkspaceSelect label="Activity" value={activity} options={[
                { value: "all", label: "All activities" },
                ...displayed.map(option => ({ value: String(option.id), label: option.title + " · " + option.date.slice(5) })),
            ]} onChange={value => { setActivity(value); setPage(1); }} />
            {data?.canFilterCaseworkers && <WorkspaceSelect label="Caseworker" value={worker} options={[
                { value: "all", label: "All caseworkers" },
                ...data.caseworkers.map(option => ({ value: String(option.id), label: option.name })),
            ]} onChange={value => { setWorker(value); setPage(1); }} />}
            <WorkspaceSelect label="Sort beneficiaries" value={sort} options={[
                { value: "asc", label: "A–Z" }, { value: "desc", label: "Z–A" },
            ]} onChange={value => { setSort(value); setPage(1); }} />
            <div className="flex gap-1">
                <Button type="button" size="sm" variant={!list ? "default" : "outline"} aria-pressed={!list} onClick={() => setList(false)}>Matrix</Button>
                <Button type="button" size="sm" variant={list ? "default" : "outline"} aria-pressed={list} onClick={() => setList(true)}>List</Button>
            </div>
        </div>
        {activity !== "all" && activity !== node.dataset.activity && <div>
            <Button size="sm" variant="outline" asChild><a href={node.dataset.url + "?" + new URLSearchParams({ activity_id: activity, month })}>Open scanner for selected activity</a></Button>
        </div>}
        <div className="flex flex-wrap items-center gap-2">
            <Button type="button" variant="outline" size="sm" disabled={week === 1} onClick={() => { setWeek(1); setPage(1); }}>Previous weeks</Button>
            <span className="text-sm">{week === 1 ? "First three weeks" : "Remaining weeks"}</span>
            <Button type="button" variant="outline" size="sm" disabled={week === 2 || !data?.hasNextWeeks} onClick={() => { setWeek(2); setPage(1); }}>Next weeks</Button>
        </div>
        {error && <div role="alert" className="flex flex-wrap items-center gap-2">{error} <Button type="button" size="sm" onClick={() => setRevision(value => value + 1)}>Retry</Button></div>}
        {loading && data && <p role="status" className="text-xs text-muted-foreground">Updating…</p>}
        {loading && !data ? <div role="status"><span className="sr-only">Loading attendance…</span><Skeleton className="h-28 w-full" /></div> :
            !data ? null :
            groups.size === 0 ?  <div className="flex flex-wrap items-center gap-2"><p>No attendance matches these filters.</p><Button type="button" variant="outline" onClick={() => { setActivity("all"); setWorker("all"); setPage(1); }}>Clear filters</Button></div> :
            [...groups].map(([name, rows]) => <Group key={name} name={name} rows={rows} columns={data?.columns || []} list={list} />)}
        {data && data.pages > 1 && <div className="flex flex-wrap items-center gap-2">
            <Button type="button" size="sm" variant="outline" disabled={page === 1} onClick={() => setPage(page - 1)}>Previous roster page</Button>
            <span className="text-sm">Page {page} of {data.pages}</span>
            <Button type="button" size="sm" variant="outline" disabled={page >= data.pages} onClick={() => setPage(page + 1)}>Next roster page</Button>
        </div>}
    </section>;
}
