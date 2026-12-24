import { useEffect, useState } from "react";
import { Skeleton } from "@/components/ui/skeleton";

/** Placeholder rows for a monthly or application sheet. The turns and the shine are in staff-loading.css. */
export function SheetSkeletonRows({ columns, rows = 10 }: { columns: number; rows?: number }) {
    return <>
        {Array.from({ length: rows }, (_, row) => <tr key={"loading-" + row} aria-hidden="true">
            {Array.from({ length: columns }, (_, column) => <td className="h-[2.375rem]" key={column}>
                <Skeleton className={column === 2 ? "h-2.5 w-3/5" : "mx-auto h-2.5 w-1/2 max-w-16"} />
            </td>)}
        </tr>)}
        <tr className="wla-sheet-spacer" aria-hidden="true">{Array.from({ length: columns }, (_, column) => <td key={column} />)}</tr>
    </>;
}

/** Placeholder lines for a list, calendar or drawer. */
export function SkeletonLines({ label, rows = 3 }: { label?: string; rows?: number }) {
    return <div role={label ? "status" : undefined}>
        {label && <span className="sr-only">{label}</span>}
        <div aria-hidden="true">
            {Array.from({ length: rows }, (_, row) => <div className="rlc-skeleton-row" key={row}>
                <span className="rlc-skeleton-avatar" /><span className="rlc-skeleton-lines"><span /><span /></span>
            </div>)}
        </div>
    </div>;
}

/** Rows take turns only the first time data arrives, so searching and changing months stay instant. */
export function useFirstEntrance(ready: boolean) {
    const [entering, setEntering] = useState(true);
    useEffect(() => {
        if (!ready) return;
        const timer = window.setTimeout(() => setEntering(false), 1000);
        return () => window.clearTimeout(timer);
    }, [ready]);
    return entering ? "rlc-cascade" : undefined;
}
