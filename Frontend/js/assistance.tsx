import { Check, Gift, GraduationCap, HeartPulse, ListFilter, Nfc, PackageOpen } from "lucide-react";
import { useCallback, useEffect, useRef, useState } from "react";
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from "@/components/ui/alert-dialog";
import { Button } from "@/components/ui/button";
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from "@/components/ui/dropdown-menu";
import { Input } from "@/components/ui/input";
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from "@/components/ui/sheet";
import { Skeleton } from "@/components/ui/skeleton";
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";
import { manilaDate, workspaceRequest } from "./activity-workspace-api";
import { useCardReader, usePhoneNfc } from "./nfc-card";
import { WlaExport, WlaTopBar } from "./wla";
import { ScanPortrait, sessionUrl, useBottomSheet } from "./wla-scanner";
import { WorkspaceTabs } from "./workspace-tabs";
import "../css/wla.css";

const categories = [
    { key: "gifts", label: "Gift", icon: Gift },
    { key: "education", label: "Education", icon: GraduationCap },
    { key: "healthcare", label: "Health", icon: HeartPulse },
    { key: "other", label: "Other particulars", icon: PackageOpen },
] as const;
type Category = typeof categories[number]["key"];

type Row = {
    id: number;
    number: number;
    name: string;
    reference: string;
    caseworkerId: number | null;
    canRelease: boolean;
    counts: Record<Category, number>;
    total: number;
};
type SheetData = { rows: Row[]; caseworkers: { id: number; name: string }[] };
type Person = { id: number; name: string; reference: string; photo: string | null };
type Release = { id: number; category: string; item: string; quantity: number; released: string; source: string | null; recorder: string | null };

export function AssistanceSheet({ node }: { node: HTMLElement }) {
    const query = new URLSearchParams(window.location.search);
    const [month, setMonth] = useState(() => {
        const requested = query.get("month");
        return requested && /^\d{4}-(0[1-9]|1[0-2])$/.test(requested) ? requested : manilaDate(new Date()).slice(0, 7);
    });
    const [data, setData] = useState<SheetData>();
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState("");
    const [revision, setRevision] = useState(0);
    const [search, setSearch] = useState(() => query.get("search") ?? "");
    const [caseworker, setCaseworker] = useState<number>();
    const [drawer, setDrawer] = useState<{ person?: Row }>();
    const opener = useRef<HTMLElement | null>(null);
    const refresh = useCallback(() => setRevision(value => value + 1), []);

    useEffect(() => {
        const request = new AbortController();
        setLoading(true);
        setError("");
        workspaceRequest<SheetData>(node.dataset.url + "?month=" + encodeURIComponent(month), { signal: request.signal })
            .then(result => { if (!request.signal.aborted) setData(result); })
            .catch(failure => { if (!request.signal.aborted) setError(failure.message); })
            .finally(() => { if (!request.signal.aborted) setLoading(false); });
        return () => request.abort();
    }, [node, month, revision]);

    function changeMonth(value: string) {
        if (value === month) return;
        setData(undefined);
        setMonth(value);
    }

    // New releases always belong to the current month, so show that month.
    const recorded = useCallback(() => {
        setMonth(manilaDate(new Date()).slice(0, 7));
        refresh();
    }, [refresh]);

    const term = search.trim().toLowerCase();
    const filtered = Boolean(term) || caseworker !== undefined;
    const rows = data?.rows.filter(row => (caseworker === undefined || row.caseworkerId === caseworker)
        && (!term || row.name.toLowerCase().includes(term) || row.reference.toLowerCase().includes(term))) ?? [];
    const sum = (count: (row: Row) => number) => rows.reduce((total, row) => total + count(row), 0);

    return <div className="wla rlcp-scheduling">
        <header className="wla-toolbar">
            <WlaTopBar node={node} search={search} onSearch={setSearch} />
        </header>
        <section className="rlc-panel wla-attendance-panel" aria-labelledby="wla-assistance-title">
        <header className="wla-toolbar wla-sheet-bar">
            <h1 id="wla-assistance-title">ASSISTANCE</h1>
            <nav aria-label="Assistance month and release controls">
                <Tooltip><TooltipTrigger asChild>
                    <Input className="w-auto max-w-full" type="month" aria-label="Assistance month and year" value={month} onChange={event => {
                        const value = event.currentTarget.value;
                        if (/^(?!0000)\d{4}-(0[1-9]|1[0-2])$/.test(value)) changeMonth(value);
                    }} />
                </TooltipTrigger><TooltipContent>Month and year</TooltipContent></Tooltip>
                <Tooltip><TooltipTrigger asChild>
                    <Button className="wla-sheet-control" variant="outline" size="icon" type="button" aria-label="Scan a card to release assistance" onClick={event => {
                        opener.current = event.currentTarget;
                        setDrawer({});
                    }}><Nfc aria-hidden="true" strokeWidth={1.5} /></Button>
                </TooltipTrigger><TooltipContent>Release assistance</TooltipContent></Tooltip>
                {!!data?.caseworkers.length && <DropdownMenu>
                    <Tooltip><TooltipTrigger asChild><DropdownMenuTrigger asChild>
                        <Button className="wla-sheet-control" data-filter-active={caseworker !== undefined} variant="outline" size="icon" type="button" aria-label="Filter by caseworker">
                            <ListFilter aria-hidden="true" strokeWidth={1.5} />
                        </Button>
                    </DropdownMenuTrigger></TooltipTrigger><TooltipContent>Filter by caseworker</TooltipContent></Tooltip>
                    <DropdownMenuContent align="end">
                        <DropdownMenuLabel>Caseworker</DropdownMenuLabel>
                        <DropdownMenuItem onSelect={() => setCaseworker(undefined)}>All caseworkers {caseworker === undefined && <Check aria-hidden="true" />}</DropdownMenuItem>
                        {data.caseworkers.map(worker => <DropdownMenuItem key={worker.id} onSelect={() => setCaseworker(worker.id)}>
                            {worker.name} {caseworker === worker.id && <Check aria-hidden="true" />}
                        </DropdownMenuItem>)}
                    </DropdownMenuContent>
                </DropdownMenu>}
                <WlaExport endpoint={node.dataset.exportUrl!} month={month} caseworkers={data?.caseworkers} activeCaseworker={caseworker} report="assistance" />
            </nav>
        </header>
        <WorkspaceTabs node={node} url={node.dataset.url} label="Activity views" />
        {caseworker !== undefined && <p className="wla-feedback">Caseworker: {data?.caseworkers.find(worker => worker.id === caseworker)?.name}</p>}
        {error && <div className="wla-feedback" role="alert">{error} <Button variant="outline" size="sm" onClick={refresh}>Retry</Button></div>}
        {loading && !data && <div role="status"><span className="sr-only">Loading assistance sheet</span><Skeleton className="h-36 w-full" /></div>}
        {data && <div className="wla-scroll" tabIndex={0} role="region" aria-label="Monthly assistance sheet" aria-busy={loading}>
            <table className="wla-sheet wla-assistance-sheet">
                <colgroup><col className="wla-number-column" /><col className="wla-id-column" /><col className="wla-name-column" />
                    {categories.map(({ key }) => <col key={key} />)}<col className="wla-assistance-total" />
                </colgroup>
                <thead>
                    <tr className="wla-sections"><th colSpan={3}>Beneficiary Roster</th><th colSpan={categories.length}>Assistance Released</th><th>Monthly Total</th></tr>
                    <tr><th scope="col">No.</th><th scope="col">Beneficiary ID</th><th scope="col">Beneficiary Name</th>
                        {categories.map(({ key, label, icon: Icon }) => <th scope="col" key={key}>
                            <span className="inline-flex items-center gap-1.5"><Icon size={16} strokeWidth={1.75} aria-hidden="true" />{label}</span>
                        </th>)}
                        <th scope="col">Total</th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map(row => <tr key={row.id}>
                        <td>{row.number}</td>
                        <td>{row.reference}</td>
                        <td><button type="button" className="wla-name" onClick={event => {
                            opener.current = event.currentTarget;
                            setDrawer({ person: row });
                        }}>{row.name}</button></td>
                        {categories.map(({ key, label }) => <td key={key}>
                            {row.counts[key] > 0 && <span className="wla-released" role="img" aria-label={`${label}: ${row.counts[key]} released`}>
                                <Check size={16} strokeWidth={2.25} aria-hidden="true" />{row.counts[key] > 1 && row.counts[key]}
                            </span>}
                        </td>)}
                        <td>{row.total || ""}</td>
                    </tr>)}
                    {!rows.length ? <tr className="wla-empty-row"><td colSpan={categories.length + 4}>
                        <div className="wla-empty">
                            <div className="wla-empty-symbol"><Gift size={28} strokeWidth={1.4} aria-hidden="true" /></div>
                            <h2>{filtered ? "No matching beneficiaries" : "No beneficiaries this month"}</h2>
                            <p>{filtered ? "Try a different name, ID, or caseworker." : "Choose another month to view its roster."}</p>
                            {filtered && <Button size="sm" variant="outline" type="button" onClick={() => { setSearch(""); setCaseworker(undefined); }}>Clear filters</Button>}
                        </div>
                    </td></tr> : <tr className="wla-sheet-spacer" aria-hidden="true">
                        {Array.from({ length: categories.length + 4 }, (_, column) => <td key={column} />)}
                    </tr>}
                </tbody>
                <tfoot><tr>
                    <th colSpan={3} scope="row">{filtered ? "Roster releases" : "Total releases"}</th>
                    {categories.map(({ key }) => <td key={key}>{sum(row => row.counts[key])}</td>)}
                    <td>{sum(row => row.total)}</td>
                </tr></tfoot>
            </table>
        </div>}
        <p className="wla-legend"><Check size={16} aria-hidden="true" /> Released <span>A number means more than one release this month</span></p>
        </section>
        {drawer && <ReleaseDrawer node={node} person={drawer.person} recorded={recorded} close={() => {
            setDrawer(undefined);
            window.requestAnimationFrame(() => opener.current?.focus());
        }} />}
    </div>;
}

/** With a person, only that person's card is accepted. Without one, any card is, and the choices stay for the next tap. */
function ReleaseDrawer({ node, person, recorded, close }: {
    node: HTMLElement; person?: Row; recorded: () => void; close: () => void;
}) {
    const bottomSheet = useBottomSheet();
    const title = useRef<HTMLHeadingElement>(null);
    const [category, setCategory] = useState<Category>();
    const [item, setItem] = useState("");
    const [quantity, setQuantity] = useState("1");
    const [saving, setSaving] = useState(0);
    const [feedback, setFeedback] = useState<Person & { text: string; created: boolean; key: number }>();
    const [message, setMessage] = useState("");
    const [history, setHistory] = useState<Release[]>();
    const [historyError, setHistoryError] = useState("");
    const [revision, setRevision] = useState(0);
    const tail = useRef<Promise<void>>(Promise.resolve());
    const form = useRef({ category, item, quantity });
    form.current = { category, item, quantity };
    const canRelease = person?.canRelease ?? true;
    const count = Number(quantity);
    const problem = !category ? "Choose the type of assistance first."
        : category === "other" && !item.trim() ? "Describe the assistance first."
        : !Number.isInteger(count) || count < 1 || count > 100_000 ? "Enter a quantity from 1 to 100,000." : "";
    const ready = canRelease && !problem;
    const subject = person?.id ?? feedback?.id;

    function release(uid?: string) {
        const { category: type, item: description, quantity: amount } = form.current;
        const label = categories.find(entry => entry.key === type)?.label;
        setMessage("");
        setSaving(value => value + 1);
        // Taps are saved one after another, each with the choices that were set when it was tapped.
        tail.current = tail.current.then(async () => {
            try {
                const result = await workspaceRequest<{ result: "created" | "duplicate"; beneficiary: Person }>(node.dataset.releaseUrl!, {
                    method: "POST",
                    body: JSON.stringify({ category: type, item_name: description.trim() || null, quantity: Number(amount), nfc_uid: uid, beneficiary_id: person?.id }),
                });
                const created = result.result === "created";
                setFeedback({ ...result.beneficiary, created, key: Date.now(), text: created ? `${label} recorded` : `${label}: Already recorded today` });
                setRevision(value => value + 1);
                if (created) recorded();
            } catch (failure) {
                const { status, message: reason } = failure as Error & { status?: number };
                setFeedback(undefined);
                setMessage(!status || status >= 500 || status === 429
                    ? "The release could not be confirmed. Try again; it will not be recorded twice today." : reason);
            } finally {
                setSaving(value => value - 1);
            }
        });
    }

    function scan(uid: string) {
        if (!canRelease) return;
        // A USB reader also types into the focused field, so take the card number back out of it.
        const clean = (value: string) => value.endsWith(uid) ? value.slice(0, -uid.length) : value;
        form.current = { ...form.current, item: clean(form.current.item), quantity: clean(form.current.quantity) || "1" };
        setItem(form.current.item);
        setQuantity(form.current.quantity);
        if (!form.current.category || (form.current.category === "other" && !form.current.item.trim())) {
            setFeedback(undefined);
            setMessage(form.current.category ? "Describe the assistance first. Nothing was recorded." : "Choose the type of assistance first. Nothing was recorded.");
            return;
        }
        release(uid);
    }

    useCardReader(canRelease, scan);
    const phone = usePhoneNfc(scan, setMessage);

    useEffect(() => {
        if (!subject) return;
        const request = new AbortController();
        setHistoryError("");
        workspaceRequest<Release[]>(sessionUrl(node.dataset.releaseHistoryUrl!, subject), { signal: request.signal })
            .then(result => { if (!request.signal.aborted) setHistory(result); })
            .catch(failure => { if (!request.signal.aborted) { setHistory(undefined); setHistoryError(failure.message); } });
        return () => request.abort();
    }, [node, subject, revision]);

    return <Sheet open onOpenChange={value => { if (!value) close(); }}>
        <SheetContent side={bottomSheet ? "bottom" : "right"} className={"rlcp-scheduling w-full overflow-y-auto " + (bottomSheet
            ? "max-h-[85dvh] overscroll-contain pb-[env(safe-area-inset-bottom)]"
            : "max-w-sm")} onOpenAutoFocus={event => {
            event.preventDefault();
            title.current?.focus({ preventScroll: true });
        }}>
            <SheetHeader>
                <SheetTitle ref={title} tabIndex={-1}>{person?.name ?? "Release assistance"}</SheetTitle>
                <SheetDescription>{person ? "Beneficiary ID " + person.reference : "Choose the assistance, then tap each beneficiary's card."}</SheetDescription>
            </SheetHeader>
            <div className="grid gap-6 px-4 pb-4">
                {!canRelease && <p className="bg-muted p-4 text-sm">This beneficiary is not active, so new assistance cannot be recorded.</p>}
                {canRelease && <>
                <fieldset className="grid gap-3">
                    <legend className="mb-2 text-sm font-medium">1. Type of assistance</legend>
                    <div className="grid grid-cols-2 gap-2">
                        {categories.map(({ key, label, icon: Icon }) => <label key={key} className="wla-assistance-choice">
                            <input type="radio" name="assistance-category" className="sr-only" value={key} checked={category === key} onChange={() => {
                                setCategory(key);
                                setMessage("");
                                setFeedback(undefined);
                            }} />
                            <Icon size={18} strokeWidth={1.75} aria-hidden="true" />{label}
                        </label>)}
                    </div>
                    <div className="grid grid-cols-[1fr_5.5rem] gap-2">
                        <label className="grid gap-1.5 text-sm">{category === "other" ? "Description" : "Item (optional)"}
                            <Input value={item} maxLength={255} autoComplete="off" required={category === "other"}
                                placeholder={category === "other" ? "What was given?" : "e.g. School supplies"} onChange={event => setItem(event.target.value)} />
                        </label>
                        <label className="grid gap-1.5 text-sm">Quantity
                            <Input type="number" inputMode="numeric" min={1} max={100000} step={1} value={quantity} onChange={event => setQuantity(event.target.value)} />
                        </label>
                    </div>
                </fieldset>
                <section aria-label="NFC release" className="grid gap-2">
                    <h3 className="text-sm font-medium">2. Tap the card</h3>
                    <div className="grid justify-items-center gap-3 bg-muted p-4 text-center" role="status">
                        {feedback && !saving ? <>
                            <ScanPortrait key={feedback.key} person={feedback} photo={feedback.photo} />
                            <div className="grid justify-items-center gap-1 text-sm">
                                <strong>{feedback.name}</strong>
                                <span className={"inline-flex items-center gap-1 " + (feedback.created ? "wla-release-done" : "")}>
                                    {feedback.created && <Check size={16} strokeWidth={2.25} aria-hidden="true" />}{feedback.text}
                                </span>
                            </div>
                        </> : <>
                            <Nfc aria-hidden="true" strokeWidth={1.15} className={"size-16 " + (ready ? "text-primary motion-safe:animate-pulse" : "text-muted-foreground")} />
                            <p className="text-sm font-medium">{saving ? "Recording…" : problem || "Waiting for card…"}</p>
                        </>}
                    </div>
                    {message && <p className="text-sm text-destructive" role="alert">{message}</p>}
                    {phone.supported && <Button variant="outline" type="button" disabled={!ready && !phone.active} onClick={() => { setMessage(""); if (phone.active) phone.stop(); else void phone.start(); }}>
                        {phone.active ? "Stop phone NFC" : "Start phone NFC"}
                    </Button>}
                    {person ? <AlertDialog>
                        <AlertDialogTrigger asChild><Button variant="outline" type="button" disabled={!ready || saving > 0}>Record without card</Button></AlertDialogTrigger>
                        <AlertDialogContent>
                            <AlertDialogHeader>
                                <AlertDialogTitle>Record without a card?</AlertDialogTitle>
                                <AlertDialogDescription>
                                    {categories.find(entry => entry.key === category)?.label} will be recorded for {person.name} and marked Manual.
                                </AlertDialogDescription>
                            </AlertDialogHeader>
                            <AlertDialogFooter><AlertDialogCancel>Cancel</AlertDialogCancel><AlertDialogAction onClick={() => release()}>Record release</AlertDialogAction></AlertDialogFooter>
                        </AlertDialogContent>
                    </AlertDialog> : <p className="text-sm text-muted-foreground">No card? Close this and choose the beneficiary's name in the sheet.</p>}
                </section>
                </>}
                {subject && <section className="grid gap-2" aria-label="Release history">
                    <h3 className="text-sm font-medium">{person ? "Release history" : `Release history of ${feedback?.name}`}</h3>
                    {historyError ? <p className="text-sm" role="alert">{historyError}</p>
                        : !history ? <Skeleton className="h-12 w-full" />
                        : !history.length ? <p className="text-sm text-muted-foreground">No assistance released yet.</p>
                        : <ul className="divide-y">{history.map(entry => <li key={entry.id} className="grid gap-0.5 py-2 text-sm">
                            <span className="flex justify-between gap-3"><strong className="font-medium">{entry.category}</strong>
                                <span className="text-muted-foreground">{entry.source === "nfc" ? "NFC" : entry.source === "manual" ? "Manual" : ""}</span></span>
                            <span>{entry.item === entry.category ? "Quantity " + entry.quantity : entry.item + " × " + entry.quantity}</span>
                            <span className="text-muted-foreground">
                                {new Intl.DateTimeFormat("en-PH", { dateStyle: "medium", timeStyle: "short", timeZone: "Asia/Manila" }).format(new Date(entry.released))}
                                {entry.recorder && " · " + entry.recorder}
                            </span>
                        </li>)}</ul>}
                </section>}
            </div>
        </SheetContent>
    </Sheet>;
}
