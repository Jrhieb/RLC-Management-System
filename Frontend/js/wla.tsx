import { CalendarCheck, CalendarDays, Check, Download, FileText, Inbox, LayoutGrid, ListFilter, LogOut, Nfc, Pencil, Printer, Search, Settings, X } from "lucide-react";
import { useCallback, useEffect, useRef, useState, type FormEvent, type ReactNode } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from "@/components/ui/dropdown-menu";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from "@/components/ui/dialog";
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from "@/components/ui/alert-dialog";
import { BeneficiaryDetails } from "./attendance-grid";
import { manilaDate, workspaceRequest } from "./activity-workspace-api";
import { WlaScanner, sessionUrl, type WlaSession } from "./wla-scanner";
import "../css/wla.css";

type WlaRow = {
    id: number;
    number: number;
    name: string;
    reference: string;
    group: string;
    caseworkerId: number | null;
    active: boolean;
    registeredOn: string | null;
    canUpdate: boolean;
    cells: Record<number, string>;
    marks: Record<number, string>;
    versions: Record<number, string | null>;
    present: number;
    absent: number;
};

type WlaData = {
    days: number[];
    rows: WlaRow[];
    sessions: WlaSession[];
    dailyPresent: Record<number, number>;
    dailyAbsent: Record<number, number>;
    caseworkers: { id: number; name: string }[];
};

type IdentityEdit = { row: WlaRow; field: "name" | "reference"; value: string };

function dayKey(month: string, day: number) {
    return month + "-" + String(day).padStart(2, "0");
}

function canMark(row: WlaRow, date: string, session?: WlaSession) {
    return session?.closed
        ? session.canCorrect && Boolean(row.marks[session.id])
        : (!session || session.canScan) && row.active && Boolean(row.registeredOn && row.registeredOn <= date);
}

const navigation = [[LayoutGrid, "Overview"], [Inbox, "Notifications"], [FileText, "Application"], [CalendarCheck, "Attendance"]] as const;

function useWorkspaceTemplate(id: string) {
    const mount = useRef<HTMLDivElement>(null);
    useEffect(() => {
        const container = mount.current;
        const template = document.getElementById(id);
        if (!container || !(template instanceof HTMLTemplateElement)) return;
        container.replaceChildren(template.content.cloneNode(true));
        return () => container.replaceChildren();
    }, [id]);
    return mount;
}

function WlaInbox() {
    const mount = useWorkspaceTemplate("wla-inbox-template");

    return <Tooltip>
        <TooltipTrigger asChild><div className="wla-inbox" ref={mount} /></TooltipTrigger>
        <TooltipContent>Notifications</TooltipContent>
    </Tooltip>;
}
const marks = { P: ["Present", Check], A: ["Absent", X] } as const;

function MarkIcon({ value }: { value: string }) {
    const mark = value === "P" || value === "A" ? marks[value] : undefined;
    if (!mark) return <span className="sr-only">Unmarked</span>;
    const [label, Icon] = mark;
    return <><Icon className="wla-mark-icon" strokeWidth={1.75} aria-hidden="true" /><span className="sr-only">{label}</span></>;
}

function WlaExport({ endpoint, month, data, activeCaseworker }: {
    endpoint: string; month: string; data?: WlaData; activeCaseworker?: number;
}) {
    const [open, setOpen] = useState(false);
    const [reportMonth, setReportMonth] = useState(month);
    const [worker, setWorker] = useState<number>();
    const [destination, setDestination] = useState<"print" | "pdf" | "csv">("print");
    const [preview, setPreview] = useState<{ url: string; html: string; count: number; pageCount: number }>();
    const [pages, setPages] = useState("");
    const [paper, setPaper] = useState("a4");
    const [perSheet, setPerSheet] = useState("1");
    const [margins, setMargins] = useState("default");
    const [color, setColor] = useState("color");
    const [scale, setScale] = useState("100");
    const [headers, setHeaders] = useState(false);
    const [backgrounds, setBackgrounds] = useState(true);
    const [csvHeaders, setCsvHeaders] = useState(true);
    const [error, setError] = useState("");
    const [downloadError, setDownloadError] = useState("");
    const [downloading, setDownloading] = useState(false);
    const [confirmBlank, setConfirmBlank] = useState(false);
    const downloadButton = useRef<HTMLButtonElement>(null);
    const downloadPending = useRef(false);
    const [retry, setRetry] = useState(0);
    const period = new Intl.DateTimeFormat("en-PH", { month: "long", year: "numeric", timeZone: "UTC" })
        .format(new Date(reportMonth + "-01T00:00:00Z"));
    const params = new URLSearchParams({ month: reportMonth });
    if (worker !== undefined) params.set("caseworker", String(worker));
    if (destination !== "csv") {
        if (pages) params.set("pages", pages);
        params.set("per_sheet", perSheet);
        params.set("margins", margins);
    }
    if (destination === "print") {
        params.set("paper", paper);
        params.set("color", color);
        params.set("scale", scale);
    }
    if (destination === "pdf") {
        params.set("headers", headers ? "1" : "0");
        params.set("backgrounds", backgrounds ? "1" : "0");
    }
    const previewUrl = endpoint + "?" + params + "&format=preview";
    const ready = preview?.url === previewUrl && !error;
    const reportUrl = endpoint + "?" + params + "&format=" + destination
        + (destination === "csv" ? "&csv_headers=" + (csvHeaders ? "1" : "0") : "");

    const openExport = useCallback(() => {
        setReportMonth(month);
        setWorker(activeCaseworker);
        setDestination("print");
        setPages("");
        setPreview(undefined);
        setError("");
        setDownloadError("");
        setOpen(true);
    }, [month, activeCaseworker]);

    useEffect(() => {
        function handlePrintShortcut(event: KeyboardEvent) {
            if (event.defaultPrevented || !(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey
                || event.key.toLowerCase() !== "p") return;
            event.preventDefault();
            if (!open && !event.repeat) openExport();
        }
        window.addEventListener("keydown", handlePrintShortcut);
        return () => window.removeEventListener("keydown", handlePrintShortcut);
    }, [open, openExport]);

    useEffect(() => {
        if (!open) return;
        const controller = new AbortController();
        setError("");
        fetch(previewUrl, { signal: controller.signal, headers: { Accept: "text/html" } })
            .then(async response => {
                if (!response.ok || response.redirected) throw new Error("Unable to load the report preview.");
                const count = response.headers.get("X-Beneficiary-Count");
                const pageCount = response.headers.get("X-Report-Page-Count");
                if (count === null || !/^\d+$/.test(count) || pageCount === null || !/^[1-9]\d*$/.test(pageCount)) {
                    throw new Error("Unable to load the report preview.");
                }
                return { url: previewUrl, html: await response.text(), count: Number(count), pageCount: Number(pageCount) };
            })
            .then(result => { if (!controller.signal.aborted) setPreview(result); })
            .catch(failure => { if (!controller.signal.aborted) setError(failure.message); });
        return () => controller.abort();
    }, [open, previewUrl, retry]);

    async function download() {
        if (!ready || destination === "print" || downloadPending.current) return;
        downloadPending.current = true;
        setDownloading(true);
        setDownloadError("");
        try {
            const response = await fetch(reportUrl);
            if (!response.ok || response.redirected) throw new Error("Unable to download the report. Please try again.");
            const blob = URL.createObjectURL(await response.blob());
            const link = document.createElement("a");
            link.href = blob;
            link.download = "wla-attendance-" + reportMonth + "." + destination;
            link.click();
            window.setTimeout(() => URL.revokeObjectURL(blob), 1000);
        } catch (failure) {
            setDownloadError((failure as Error).message);
        } finally {
            downloadPending.current = false;
            setDownloading(false);
        }
    }

    return <Dialog open={open} onOpenChange={value => {
        if (value) openExport();
        else {
            setConfirmBlank(false);
            setOpen(false);
        }
    }}>
        <Tooltip><TooltipTrigger asChild><DialogTrigger asChild>
            <Button className="wla-sheet-control" variant="outline" size="icon" type="button" aria-label="Print & export">
                <Download aria-hidden="true" strokeWidth={1.5} />
            </Button>
        </DialogTrigger></TooltipTrigger><TooltipContent>Print &amp; export</TooltipContent></Tooltip>
        <DialogContent className="wla-export-dialog" showCloseButton={false}>
            <DialogHeader><DialogTitle>Print &amp; export</DialogTitle><DialogDescription>Monthly attendance report · {period}</DialogDescription></DialogHeader>
            <div className="wla-export-layout">
                <div className="wla-export-preview">
                    {error ? <div className="grid justify-items-center gap-3">
                        <p role="alert">{error}</p><Button type="button" variant="outline" size="sm" onClick={() => setRetry(value => value + 1)}>Retry preview</Button>
                    </div> : ready ? <iframe title="Monthly attendance preview" srcDoc={preview.html} sandbox="" /> :
                        <div role="status" className="grid w-full gap-3 p-4"><span>Loading report preview…</span><Skeleton className="h-40 w-full" /></div>}
                </div>
                <div className="wla-export-options" role="region" aria-label="Report settings" tabIndex={0}>
                    <label>Report month
                        <Input type="month" value={reportMonth} disabled={downloading} onChange={event => {
                            const value = event.currentTarget.value;
                            if (!/^(?!0000)\d{4}-(0[1-9]|1[0-2])$/.test(value)) return;
                            setReportMonth(value);
                            setPages("");
                            setError(""); setDownloadError("");
                        }} />
                    </label>
                    <label>Caseworker
                        <select value={worker ?? ""} disabled={downloading} onChange={event => {
                            setWorker(event.target.value ? Number(event.target.value) : undefined);
                            setPages("");
                            setError(""); setDownloadError("");
                        }}>
                            <option value="">All caseworkers</option>
                            {data?.caseworkers?.map(item => <option value={item.id} key={item.id}>{item.name}</option>)}
                        </select>
                    </label>
                    {ready && <p role="status" className="text-sm text-muted-foreground">{preview.count} {preview.count === 1 ? "beneficiary" : "beneficiaries"}</p>}
                    <label>Destination
                        <select value={destination} disabled={downloading} onChange={event => {
                            const value = event.target.value;
                            setDestination(value === "csv" || value === "pdf" ? value : "print");
                            setDownloadError("");
                        }}>
                            <option value="print">Printer</option>
                            <option value="pdf">PDF file</option>
                            <option value="csv">CSV file</option>
                        </select>
                    </label>
                    {destination !== "csv" && <label>Pages
                        <select value={pages} disabled={downloading || !preview} onChange={event => setPages(event.target.value)}>
                            <option value="">All</option>
                            {Array.from({ length: preview?.pageCount ?? 0 }, (_, index) => (
                                <option key={index} value={index + 1}>Page {index + 1}</option>
                            ))}
                        </select>
                    </label>}
                    {destination === "print" && <label>Color
                        <select value={color} onChange={event => setColor(event.target.value)}>
                            <option value="color">Color</option><option value="grayscale">Black and white</option>
                        </select>
                    </label>}
                    {destination !== "csv" && <details key={destination} className="wla-export-settings">
                        <summary>More settings</summary>
                        <fieldset disabled={downloading}>
                            {destination === "print" && <label>Paper size
                                <select value={paper} onChange={event => setPaper(event.target.value)}>
                                    <option value="a4">A4</option><option value="letter">Letter</option><option value="legal">Legal</option>
                                </select>
                            </label>}
                            <label>Pages per sheet
                                <select value={perSheet} onChange={event => setPerSheet(event.target.value)}>
                                    <option value="1">1</option><option value="2">2</option>
                                </select>
                            </label>
                            <label>Margins
                                <select value={margins} onChange={event => setMargins(event.target.value)}>
                                    <option value="default">Default</option><option value="narrow">Narrow</option><option value="wide">Wide</option>
                                </select>
                            </label>
                            {destination === "print" ? <label>Scale
                                <select value={scale} onChange={event => setScale(event.target.value)}>
                                    <option value="100">Default (100%)</option><option value="90">90%</option><option value="75">75%</option>
                                </select>
                            </label> : <>
                                <label className="wla-export-check"><input type="checkbox" checked={headers} onChange={event => setHeaders(event.target.checked)} />Headers and footers</label>
                                <label className="wla-export-check"><input type="checkbox" checked={backgrounds} onChange={event => setBackgrounds(event.target.checked)} />Background graphics</label>
                            </>}
                        </fieldset>
                    </details>}
                    {destination === "csv" && <label className="wla-export-check">
                        <input type="checkbox" checked={csvHeaders} disabled={downloading} onChange={event => setCsvHeaders(event.target.checked)} />
                        Include column headers
                    </label>}
                    {downloadError && <p role="alert" className="text-sm text-destructive">{downloadError}</p>}
                </div>
            </div>
            <DialogFooter className="flex-row justify-end gap-2">
                {destination === "print" ? (ready
                    ? <Button asChild size="lg" className="min-w-24 rounded-full"><a href={reportUrl} target="_blank" rel="noopener noreferrer"><Printer aria-hidden="true" />Print</a></Button>
                    : <Button type="button" size="lg" className="min-w-24 rounded-full" disabled><Printer aria-hidden="true" />Print</Button>
                ) : <Button ref={downloadButton} type="button" size="lg" className="min-w-24 rounded-full" disabled={!ready} aria-disabled={downloading || undefined} onClick={() => {
                    if (downloading) return;
                    if (preview?.count === 0) setConfirmBlank(true);
                    else void download();
                }}><Download aria-hidden="true" />{downloading ? "Saving…" : "Save"}</Button>}
                <DialogClose asChild><Button type="button" variant="outline" size="lg" className="min-w-24 rounded-full">Cancel</Button></DialogClose>
            </DialogFooter>
            <AlertDialog open={confirmBlank} onOpenChange={setConfirmBlank}>
                <AlertDialogContent onCloseAutoFocus={event => {
                    event.preventDefault();
                    downloadButton.current?.focus();
                }}>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Download blank template?</AlertDialogTitle>
                        <AlertDialogDescription>
                            No beneficiary records for {data?.caseworkers?.find(item => item.id === worker)?.name ?? "All caseworkers"} in {period}. The {destination.toUpperCase()} template will have blank attendance rows.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction onClick={() => void download()}>Download template</AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </DialogContent>
    </Dialog>;
}

function WlaTopBar({ node, search, onSearch, application = false, searchSlot }: {
    node: HTMLElement; search?: string; onSearch?: (value: string) => void; application?: boolean; searchSlot?: ReactNode;
}) {
    const accountName = node.dataset.accountName?.trim() || "Account";
    const initials = accountName.split(/\s+/).slice(0, 2).map(word => [...word][0]).join("").toUpperCase();
    const overview = node.hasAttribute("data-reui-dashboard-navigation");
    const currentPage = overview ? "Overview" : application ? "Application" : "Attendance";
    const workspaceLinks: { label: string; url: string }[] = JSON.parse(node.dataset.workspaceLinks ?? "[]");
    const themeSwitch = useWorkspaceTemplate("wla-theme-switch-template");
    return (
    <div className="wla-topbar">
        <div className="wla-heading">
            <span className="wla-brand-mark" aria-hidden="true">
                <img src={node.dataset.logoUrl} alt="" width="40" height="40" />
                <img className="wla-brand-ring" src={node.dataset.logoUrl} alt="" width="40" height="40" />
            </span>
            <p className="wla-brand">RISEN LORD CHURCH</p>
        </div>
        <div className="wla-search">
            <Search className="wla-search-icon" aria-hidden="true" strokeWidth={1.75} />
            {overview ? searchSlot : <Input className="wla-search-control" type="search" aria-label="Find beneficiary" placeholder="Search by name or beneficiary ID"
                value={search} onChange={event => onSearch?.(event.target.value)} />}
        </div>
        <div className="wla-topbar-actions">
            <div className="wla-theme-control" ref={themeSwitch} />
            <nav className="wla-navigation" aria-label="Workspace navigation">
            <TooltipProvider>
                        {navigation.map(([Icon, label]) => {
                            if (label === "Notifications") return <WlaInbox key={label} />;
                            const current = label === currentPage;
                            const href = label === "Application" ? node.dataset.applicationUrl
                                : label === "Attendance" ? node.dataset.attendanceUrl : node.dataset.overviewUrl;
                            const icon = <Icon aria-hidden="true" strokeWidth={1.5} />;
                            return <Tooltip key={label}><TooltipTrigger asChild>
                                {href ? <Button asChild variant="ghost" size="icon">
                                    <a href={href} aria-label={label} aria-current={current ? "page" : undefined}>{icon}</a>
                                </Button> : <Button variant="ghost" size="icon" type="button" aria-label={label} aria-disabled="true">{icon}</Button>}
                            </TooltipTrigger><TooltipContent>{label}</TooltipContent></Tooltip>;
                        })}
            </TooltipProvider>
            <DropdownMenu>
                <DropdownMenuTrigger asChild><Button variant="ghost" size="icon" type="button" aria-label="Profile" title="Profile" className="rounded-full"><span className="wla-account-avatar" aria-hidden="true">{initials}</span></Button></DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="max-w-[calc(100vw-1.5rem)]">
                    <DropdownMenuLabel className="flex items-center gap-2">
                        <span className="wla-account-avatar" aria-hidden="true">{initials}</span>
                        <span className="min-w-0">
                            <span className="block break-words">{accountName}</span>
                            {node.dataset.accountEmail && <span className="block break-all text-xs font-normal text-muted-foreground">{node.dataset.accountEmail}</span>}
                        </span>
                    </DropdownMenuLabel>
                    <DropdownMenuSeparator />
                    {workspaceLinks.map(link => <DropdownMenuItem key={link.url} asChild><a href={link.url}>{link.label}</a></DropdownMenuItem>)}
                    {workspaceLinks.length > 0 && <DropdownMenuSeparator />}
                    <DropdownMenuItem asChild><a href={node.dataset.settingsUrl}><Settings aria-hidden="true" />Settings</a></DropdownMenuItem>
                    <DropdownMenuItem onSelect={() => {
                        const confirmation = document.querySelector<HTMLButtonElement>("[data-wla-confirm-logout]");
                        if (confirmation) confirmation.click();
                        else document.querySelector<HTMLFormElement>("[data-wla-logout]")?.requestSubmit();
                    }}><LogOut aria-hidden="true" />Log out</DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            </nav>
        </div>
    </div>
    );
}

export function WlaDashboardNavigation({ node }: { node: HTMLElement }) {
    const search = useWorkspaceTemplate("wla-dashboard-search-template");

    return <WlaTopBar node={node} searchSlot={<div ref={search} />} />;
}

export function Wla({ node }: { node: HTMLElement }) {
    return node.hasAttribute("data-application-sheet") ? <ApplicationSheet node={node} /> : <WlaAttendance node={node} />;
}

type ApplicationPage = {
    rows: { id: number; reference: string | null; name: string; sex: string; area: string | null;
        registeredOn: string | null; caseworker: string | null; status: string }[];
    page: number;
    pages: number;
    total: number;
};

const applicationColumns = ["No.", "Beneficiary ID", "Beneficiary name", "Sex", "Location", "Registered on", "Assigned caseworker", "Status", "Remarks"];

function ApplicationSheet({ node }: { node: HTMLElement }) {
    const [search, setSearch] = useState("");
    const [page, setPage] = useState(1);
    const [data, setData] = useState<ApplicationPage>();
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState("");
    const [retry, setRetry] = useState(0);
    const viewport = useRef<HTMLDivElement>(null);
    const query = search.trim();

    useEffect(() => {
        const request = new AbortController();
        setLoading(true);
        setError("");
        const timer = window.setTimeout(() => {
            const params = new URLSearchParams({ q: query, page: String(page) });
            workspaceRequest<ApplicationPage>(node.dataset.url + "?" + params, { signal: request.signal })
                .then(result => {
                    if (request.signal.aborted) return;
                    if (page > result.pages) {
                        setPage(result.pages);
                        return;
                    }
                    setData(result);
                    if (viewport.current) viewport.current.scrollTop = 0;
                })
                .catch(failure => { if (!request.signal.aborted) setError(failure.message); })
                .finally(() => { if (!request.signal.aborted) setLoading(false); });
        }, 200);
        return () => { window.clearTimeout(timer); request.abort(); };
    }, [node, query, page, retry]);

    const rows = data?.rows ?? [];
    const offset = ((data?.page ?? 1) - 1) * 20;

    return <div className="wla rlcp-scheduling">
        <header className="wla-toolbar">
            <WlaTopBar node={node} search={search} application onSearch={value => { setSearch(value); setPage(1); }} />
            <div className="wla-sheet-bar"><h1>APPLICATION</h1></div>
        </header>
        {error && <div className="wla-feedback" role="alert">
            {error} <Button variant="outline" size="sm" type="button" onClick={() => setRetry(value => value + 1)}>Retry</Button>
        </div>}
        <div className="wla-scroll" ref={viewport} tabIndex={0} role="region" aria-label="Application sheet" aria-busy={loading}>
            <table className="wla-sheet wla-application-sheet">
                <colgroup>{applicationColumns.map(label => <col key={label} />)}</colgroup>
                <thead>
                    <tr className="wla-sections"><th colSpan={5} scope="colgroup">Beneficiary Details</th><th colSpan={4} scope="colgroup">Registration &amp; Case Management</th></tr>
                    <tr>{applicationColumns.map(label => <th key={label} scope="col">{label}</th>)}</tr>
                </thead>
                <tbody>
                    {rows.map((row, index) => <tr key={row.id}>
                        <td>{offset + index + 1}</td><td>{row.reference}</td><td>{row.name}</td><td>{row.sex}</td>
                        <td>{row.area}</td><td>{row.registeredOn}</td><td>{row.caseworker}</td><td>{row.status}</td><td></td>
                    </tr>)}
                    {Array.from({ length: 20 - rows.length }, (_, index) => <tr key={"blank-" + index} aria-hidden="true">
                        <td>{offset + rows.length + index + 1}</td>{applicationColumns.slice(1).map(label => <td key={label}></td>)}
                    </tr>)}
                </tbody>
            </table>
        </div>
        <footer className="wla-application-footer">
            <p role="status">{loading ? "Loading applications…" : data ? "Total beneficiaries listed · " + data.total : ""}</p>
            {!!data && data.pages > 1 && <nav aria-label="Application pages" className="flex items-center gap-2">
                <Button type="button" variant="outline" size="sm" disabled={loading || page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
                <span>Page {data.page} of {data.pages}</span>
                <Button type="button" variant="outline" size="sm" disabled={loading || page >= data.pages} onClick={() => setPage(page + 1)}>Next</Button>
            </nav>}
        </footer>
    </div>;
}

function WlaAttendance({ node }: { node: HTMLElement }) {
    const [today, setToday] = useState(() => manilaDate(new Date()));
    const [date, setDate] = useState(() => {
        const requested = new URLSearchParams(window.location.search).get("month");
        return requested && /^\d{4}-(0[1-9]|1[0-2])$/.test(requested) ? requested + "-01" : today;
    });
    const month = date.slice(0, 7);
    const [data, setData] = useState<WlaData>();
    const [loading, setLoading] = useState(true);
    const [loadError, setLoadError] = useState("");
    const [revision, setRevision] = useState(0);
    const [person, setPerson] = useState<WlaRow>();
    const [scanner, setScanner] = useState(false);
    const [identity, setIdentity] = useState<IdentityEdit>();
    const [saving, setSaving] = useState(false);
    const [editError, setEditError] = useState("");
    const [search, setSearch] = useState(() => new URLSearchParams(window.location.search).get("search") ?? "");
    const [caseworker, setCaseworker] = useState<number>();
    const savePending = useRef(false);
    const scannerButton = useRef<HTMLButtonElement>(null);
    const profileButton = useRef<HTMLButtonElement>(null);
    const refresh = useCallback(() => setRevision(value => value + 1), []);
    const weekday = new Intl.DateTimeFormat("en-PH", { weekday: "short", timeZone: "UTC" });

    useEffect(() => {
        let timer: number;
        function updateToday() {
            window.clearTimeout(timer);
            const now = new Date();
            const date = manilaDate(now);
            setToday(date);
            const midnight = new Date(date + "T00:00:00+08:00").getTime();
            timer = window.setTimeout(updateToday, midnight + 86_400_000 - now.getTime());
        }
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
        const request = new AbortController();
        setLoading(true);
        setLoadError("");
        workspaceRequest<WlaData>(node.dataset.url + "?month=" + encodeURIComponent(month), { signal: request.signal })
            .then(result => { if (!request.signal.aborted) setData(result); })
            .catch(error => { if (!request.signal.aborted) setLoadError(error.message); })
            .finally(() => { if (!request.signal.aborted) setLoading(false); });
        return () => request.abort();
    }, [node, month, revision]);

    function changeDate(value: string) {
        if (!value || savePending.current) return;
        if (value.slice(0, 7) !== month) setData(undefined);
        setIdentity(undefined);
        setEditError("");
        setDate(value);
    }

    function cancelEdit() {
        if (savePending.current) return;
        setIdentity(undefined);
        setEditError("");
    }

    async function saveEdit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (savePending.current) return;
        savePending.current = true;
        setSaving(true);
        setEditError("");
        try {
            if (identity) {
                const { row, field, value } = identity;
                await workspaceRequest(sessionUrl(node.dataset.identityUrl!, row.id), {
                    method: "PATCH",
                    body: JSON.stringify({
                        full_name: field === "name" ? value.trim() : row.name,
                        beneficiary_id: field === "reference" ? value.trim() : row.reference,
                        expected_name: row.name,
                        expected_reference: row.reference,
                    }),
                });
                setIdentity(undefined);
            }
            refresh();
        } catch (error) {
            setEditError((error as Error).message);
        } finally {
            savePending.current = false;
            setSaving(false);
        }
    }

    function identityCell(row: WlaRow, field: IdentityEdit["field"]) {
        if (identity?.row.id === row.id && identity.field === field) {
            return <form className="wla-edit" onSubmit={saveEdit} onKeyDown={event => { if (event.key === "Escape") cancelEdit(); }}>
                <Input aria-label={field === "name" ? "Beneficiary name" : "Beneficiary ID"} autoFocus required
                    maxLength={field === "name" ? 255 : 50} disabled={saving} value={identity.value}
                    onChange={event => setIdentity({ ...identity, value: event.target.value })} />
                <Button className="wla-cancel-edit" size="icon-xs" variant="ghost" type="button" onClick={cancelEdit} disabled={saving} aria-label="Cancel edit"><X aria-hidden="true" /></Button>
            </form>;
        }
        return <div className="wla-identity">
            {field === "name" ? <button type="button" className="wla-name" onClick={event => { profileButton.current = event.currentTarget; setPerson(row); }}>{row.name}</button> : <span>{row.reference}</span>}
            {row.canUpdate && <Button className="wla-edit-trigger" size="icon-xs" variant="ghost" type="button" disabled={saving} aria-label={field === "name" ? "Edit name for " + row.name : "Edit ID for " + row.name}
                onClick={() => { cancelEdit(); setIdentity({ row, field, value: row[field] }); }}><Pencil aria-hidden="true" /></Button>}
        </div>;
    }

    const daySessions = new Map(data?.sessions.filter(session => session.wla).map(session => [session.date, session]));
    const query = search.trim().toLowerCase();
    const visibleRows = data?.rows.filter(row => (caseworker === undefined || row.caseworkerId === caseworker)
        && (!query || row.name.toLowerCase().includes(query) || row.reference.toLowerCase().includes(query))) ?? [];
    const filtered = Boolean(query) || caseworker !== undefined;

    async function cycleMark(row: WlaRow, date: string, value: string, session?: WlaSession) {
        if (savePending.current) return;
        savePending.current = true;
        setSaving(true);
        setEditError("");
        try {
            const activityId = session?.id ?? (await workspaceRequest<{ id: number }>(node.dataset.sessionUrl!, {
                method: "POST",
                body: JSON.stringify({ date }),
            })).id;
            await workspaceRequest(sessionUrl(sessionUrl(node.dataset.markUrl!, activityId), row.id), {
                method: "PATCH",
                body: JSON.stringify({
                    expected: row.marks[activityId] || "pending",
                    status: value === "P" ? "absent" : value === "A" ? "pending" : "present",
                    status_version: row.versions[activityId] ?? null,
                }),
            });
        } catch (error) {
            setEditError((error as Error).message);
        } finally {
            setLoading(true);
            refresh();
            setSaving(false);
            savePending.current = false;
        }
    }

    return <div className="wla rlcp-scheduling">
        <header className="wla-toolbar">
            <WlaTopBar node={node} search={search} onSearch={setSearch} />
            <div className="wla-sheet-bar">
                <h1>ATTENDANCE</h1>
            <nav aria-label="WLA date and attendance controls">
                <Tooltip><TooltipTrigger asChild><label>Sheet date<Input type="date" value={date} disabled={saving} onChange={event => changeDate(event.target.value)} /></label></TooltipTrigger><TooltipContent>Sheet date</TooltipContent></Tooltip>
                <Tooltip><TooltipTrigger asChild><Button ref={scannerButton} className="wla-sheet-control" variant="outline" size="icon" type="button" aria-label="Open NFC attendance scanner" onClick={() => {
                    changeDate(today);
                    setScanner(true);
                }}><Nfc aria-hidden="true" strokeWidth={1.5} /></Button></TooltipTrigger><TooltipContent>Scan attendance</TooltipContent></Tooltip>
                <DropdownMenu>
                    <Tooltip><TooltipTrigger asChild><DropdownMenuTrigger asChild><Button className="wla-sheet-control" data-filter-active={caseworker !== undefined} variant="outline" size="icon" type="button"
                        aria-label="Filter by caseworker"><ListFilter aria-hidden="true" strokeWidth={1.5} /></Button></DropdownMenuTrigger></TooltipTrigger><TooltipContent>Filter by caseworker</TooltipContent></Tooltip>
                    <DropdownMenuContent align="end">
                        <DropdownMenuLabel>Caseworker</DropdownMenuLabel>
                        <DropdownMenuItem onSelect={() => setCaseworker(undefined)}>All caseworkers {caseworker === undefined && <Check aria-hidden="true" />}</DropdownMenuItem>
                        {data?.caseworkers?.map(worker => <DropdownMenuItem key={worker.id} onSelect={() => setCaseworker(worker.id)}>
                            {worker.name} {caseworker === worker.id && <Check aria-hidden="true" />}
                        </DropdownMenuItem>)}
                    </DropdownMenuContent>
                </DropdownMenu>
                {node.dataset.exportUrl && <WlaExport endpoint={node.dataset.exportUrl} month={month} data={data} activeCaseworker={caseworker} />}

            </nav>
            </div>
        </header>
        {caseworker !== undefined && <p className="wla-feedback">Caseworker: {data?.caseworkers?.find(worker => worker.id === caseworker)?.name}</p>}
        {loadError && <div className="wla-feedback" role="alert">{loadError} <Button variant="outline" size="sm" onClick={refresh}>Retry</Button></div>}
        {editError && <div className="wla-feedback" role="alert">{editError} <Button variant="outline" size="sm" onClick={() => { cancelEdit(); refresh(); }}>Reload sheet</Button></div>}
        {loading && !data && <div role="status"><span className="sr-only">Loading attendance sheet</span><Skeleton className="h-36 w-full" /></div>}
        {data && <div className="wla-scroll" tabIndex={0} role="region" aria-label="Monthly attendance sheet" aria-busy={loading}>
            <table className="wla-sheet">
                <colgroup><col className="wla-number-column" /><col className="wla-id-column" /><col className="wla-name-column" />
                    {data.days.map(day => <col key={day} />)}<col className="wla-total-column" /><col className="wla-total-column" />
                </colgroup>
                <thead>
                    <tr className="wla-sections"><th colSpan={3}>Beneficiary Roster</th><th colSpan={data.days.length}>Daily Attendance</th><th colSpan={2}>Monthly Totals</th></tr>
                    <tr><th scope="col">No.</th><th scope="col">Beneficiary ID</th><th scope="col">Beneficiary Name</th>
                        {data.days.map(day => {
                            const key = dayKey(month, day);
                            return <th scope="col" key={day} className={today === key ? "wla-selected-day" : undefined}>
                                <button type="button" onClick={() => changeDate(key)} aria-pressed={date === key} aria-current={today === key ? "date" : undefined}>
                                    {day}<span>{weekday.format(new Date(key + "T00:00:00Z"))}</span>
                                </button>
                            </th>;
                        })}
                        <th scope="col"><MarkIcon value="P" /></th><th scope="col"><MarkIcon value="A" /></th>
                    </tr>
                </thead>
                <tbody>
                    {visibleRows.map(row => <tr key={row.id}>
                        <td>{row.number}</td><td>{identityCell(row, "reference")}</td><td>{identityCell(row, "name")}</td>
                        {data.days.map(day => {
                            const key = dayKey(month, day);
                            const session = daySessions.get(key);
                            const value = row.cells[day] || "";
                            const editable = key <= today && canMark(row, key, session);
                            const label = value === "P" ? "Present" : value === "A" ? "Absent" : "Unmarked";
                            return <td key={day} className={today === key ? "wla-selected-day" : undefined}>
                                {editable ? <button className="wla-cell-mark" type="button" aria-disabled={loading || saving}
                                    aria-label={row.name + ", " + key + ", " + label}
                                    onClick={() => { if (!loading && !saving) void cycleMark(row, key, value, session); }}><MarkIcon value={value} /></button> : <MarkIcon value={value} />}
                            </td>;
                        })}
                        <td>{row.present}</td><td>{row.absent}</td>
                    </tr>)}
                    {!visibleRows.length ? <tr className="wla-empty-row"><td colSpan={data.days.length + 5}>
                        <div className="wla-empty">
                            <div className="wla-empty-symbol"><CalendarDays size={28} strokeWidth={1.4} aria-hidden="true" /></div>
                            <h2>{filtered ? "No matching beneficiaries" : "No beneficiaries this month"}</h2>
                            <p>{filtered ? "Try a different name, ID, or caseworker." : "Choose another sheet date to view its roster."}</p>
                            {filtered && <Button size="sm" variant="outline" type="button" onClick={() => { setSearch(""); setCaseworker(undefined); }}>Clear filters</Button>}
                        </div>
                    </td></tr> : <tr className="wla-sheet-spacer" aria-hidden="true">
                        {Array.from({ length: data.days.length + 5 }, (_, column) => <td key={column} />)}
                    </tr>}
                </tbody>
                <tfoot>
                    <tr><th colSpan={3} scope="row">{filtered ? "Roster present total" : "Daily present total"}</th>{data.days.map(day => <td key={day}>{data.dailyPresent[day]}</td>)}<td>{data.rows.reduce((sum, row) => sum + row.present, 0)}</td><td></td></tr>
                    <tr><th colSpan={3} scope="row">{filtered ? "Roster absent total" : "Daily absent total"}</th>{data.days.map(day => <td key={day}>{data.dailyAbsent[day]}</td>)}<td></td><td>{data.rows.reduce((sum, row) => sum + row.absent, 0)}</td></tr>
                </tfoot>
            </table>
        </div>}
        <p className="wla-legend"><Check size={16} aria-hidden="true" /> Present <X size={16} aria-hidden="true" /> Absent <span>Blank = Unmarked or no session</span></p>
        {person && <BeneficiaryDetails key={person.id} person={person} node={node} showAssistanceLink={false} close={() => {
            setPerson(undefined);
            window.requestAnimationFrame(() => profileButton.current?.focus());
        }} />}
        <WlaScanner node={node} open={scanner} date={today} sessions={data?.sessions ?? []} rows={data?.rows ?? []} loading={loading} loadError={loadError} refresh={refresh} close={() => {
            setScanner(false);
            window.requestAnimationFrame(() => scannerButton.current?.focus());
        }} />
    </div>;
}
