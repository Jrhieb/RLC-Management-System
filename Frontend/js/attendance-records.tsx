import { useEffect, useState } from "react";
import { type ColumnDef, useTable } from "@tanstack/react-table";
import { DataGrid, dataGridFeatures, type DataGridFeatures } from "@/components/reui/data-grid/data-grid";
import { DataGridPagination } from "@/components/reui/data-grid/data-grid-pagination";
import { DataGridTable } from "@/components/reui/data-grid/data-grid-table";
import { Badge } from "@/components/reui/badge";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";

type AttendanceRecord = {
    id: number;
    number: number;
    beneficiary_name: string | null;
    beneficiary_code: string | null;
    beneficiary_url: string | null;
    archived: boolean;
    checked_in_at: string;
    source: string;
    source_label: string;
    recorded_by: string;
};

type RecordsPayload = {
    rows: AttendanceRecord[];
    meta: { current_page: number; last_page: number; per_page: number; total: number; from: number | null; to: number | null };
};

function readPayload(node: HTMLElement): RecordsPayload | null {
    try {
        return JSON.parse(node.dataset.records || "null");
    } catch {
        return null;
    }
}

function Beneficiary({ record }: { record: AttendanceRecord }) {
    if (!record.beneficiary_name) {
        return <span className="text-muted-foreground">Beneficiary unavailable</span>;
    }

    return <div className="flex flex-col gap-0.5">
        <div className="flex flex-wrap items-center gap-2">
            {record.beneficiary_url
                ? <a className="font-medium underline-offset-4 hover:underline" href={record.beneficiary_url}>{record.beneficiary_name}</a>
                : <span className="font-medium">{record.beneficiary_name}</span>}
            {record.archived && <Badge variant="secondary">Archived</Badge>}
        </div>
        <span className="text-xs text-muted-foreground tabular-nums">{record.beneficiary_code ?? "—"}</span>
    </div>;
}

const columns: ColumnDef<DataGridFeatures, AttendanceRecord>[] = [
    {
        id: "number",
        accessorKey: "number",
        header: "#",
        meta: { cellClassName: "tabular-nums text-muted-foreground", skeleton: <Skeleton className="h-4 w-6" /> },
    },
    {
        id: "beneficiary",
        accessorKey: "beneficiary_name",
        header: "Beneficiary",
        cell: ({ row }) => <Beneficiary record={row.original} />,
        meta: { skeleton: <Skeleton className="h-8 w-40" /> },
    },
    {
        id: "checked_in_at",
        accessorKey: "checked_in_at",
        header: "Check-in time (PHT)",
        cell: ({ row }) => <span className="tabular-nums">{row.original.checked_in_at}</span>,
        meta: { skeleton: <Skeleton className="h-4 w-32" /> },
    },
    {
        id: "source",
        accessorKey: "source_label",
        header: "Source",
        cell: ({ row }) => <Badge variant={row.original.source === "manual" ? "secondary" : "info-light"}>{row.original.source_label}</Badge>,
        meta: { skeleton: <Skeleton className="h-5 w-16" /> },
    },
    {
        id: "recorded_by",
        accessorKey: "recorded_by",
        header: "Recorded by",
        meta: { skeleton: <Skeleton className="h-4 w-28" /> },
    },
];

function requestPage(page: number) {
    window.dispatchEvent(new CustomEvent("rlcp:attendance-page", { detail: { page } }));
}

export function AttendanceRecords({ node }: { node: HTMLElement }) {
    const [payload, setPayload] = useState<RecordsPayload | null>(() => readPayload(node));
    const [loading, setLoading] = useState(false);
    const meta = payload?.meta;
    const total = meta?.total ?? 0;
    const pagination = { pageIndex: Math.max((meta?.current_page ?? 1) - 1, 0), pageSize: meta?.per_page ?? 10 };

    useEffect(() => {
        const lifetime = new AbortController();
        window.addEventListener("rlcp:attendance-records", (event) => {
            const detail = (event as CustomEvent<RecordsPayload | null>).detail;
            if (detail) setPayload(detail);
            setLoading(false);
        }, { signal: lifetime.signal });
        return () => lifetime.abort();
    }, []);

    const table = useTable({
        features: dataGridFeatures,
        columns,
        data: payload?.rows ?? [],
        getRowId: row => String(row.id),
        manualPagination: true,
        autoResetPageIndex: false,
        rowCount: total,
        state: { pagination },
        onPaginationChange: updater => {
            const next = typeof updater === "function" ? updater(pagination) : updater;
            if (next.pageIndex === pagination.pageIndex) return;
            setLoading(true);
            requestPage(next.pageIndex + 1);
        },
    });

    if (!payload) {
        return <p className="text-sm text-muted-foreground">Select an activity to view its attendance records.</p>;
    }

    const emptyMessage = <div className="flex flex-col items-start gap-2">
        <p className="text-sm">No check-ins recorded for this activity yet, or none match the search.</p>
        <Button type="button" variant="outline" size="sm" onClick={() => requestPage(meta?.current_page ?? 1)}>Refresh records</Button>
    </div>;

    return <section aria-label="Attendance check-ins" className="flex min-w-0 flex-col gap-3">
        <p role="status" className="text-sm text-muted-foreground">
            {total.toLocaleString()} matching {total === 1 ? "record" : "records"}
        </p>
        <div className="overflow-auto">
            <DataGrid
                table={table}
                recordCount={total}
                isLoading={loading}
                emptyMessage={emptyMessage}
                tableLayout={{ dense: true, cellBorder: true, rowBorder: true, headerBackground: true }}
            >
                <DataGridTable />
                <DataGridPagination sizes={[pagination.pageSize]} />
            </DataGrid>
        </div>
    </section>;
}
