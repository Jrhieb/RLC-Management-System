import { Nfc } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from "@/components/ui/sheet";
import { AttendanceScanQueue } from "./attendance-workspace.js";
import { workspaceRequest } from "./activity-workspace-api";

export type WlaSession = {
    id: number;
    title: string;
    date: string;
    closed: boolean;
    canScan: boolean;
    canFinalize: boolean;
    canCorrect: boolean;
    wla: boolean;
};

type RosterEntry = {
    id: number;
    name: string;
    reference: string;
    group: string;
    active: boolean;
    registeredOn: string | null;
    marks: Record<number, string>;
};

type NfcReader = EventTarget & { scan(options: { signal: AbortSignal }): Promise<void> };
type PersonSummary = Pick<RosterEntry, "id" | "name" | "reference">;
type PresentEntry = PersonSummary & { time: string; source: string };
type CheckIn = {
    result: "created" | "duplicate";
    beneficiary: { id: number; full_name: string; beneficiary_id: string };
    photo_url: string | null;
    checked_in_at_iso: string;
    source: string;
};
type ScanFeedback = PresentEntry & { photo: string | null };

export const sessionUrl = (template: string, session: number) => template.replace(/\/0(?=\/|$)/, "/" + session);

export function WlaScanner({ node, open, close, date, sessions, rows, loading, loadError, refresh }: {
    node: HTMLElement;
    open: boolean;
    close: () => void;
    date: string;
    sessions: WlaSession[];
    rows: RosterEntry[];
    loading: boolean;
    loadError: string;
    refresh: () => void;
}) {
    const [bottomSheet, setBottomSheet] = useState(() => window.matchMedia("(max-width: 639px)").matches);
    const drawerTitle = useRef<HTMLHeadingElement>(null);
    useEffect(() => {
        const viewport = window.matchMedia("(max-width: 639px)");
        const update = () => setBottomSheet(viewport.matches);
        viewport.addEventListener("change", update);
        update();
        return () => viewport.removeEventListener("change", update);
    }, []);

    const [query, setQuery] = useState("");
    const [cardMatch, setCardMatch] = useState<PersonSummary>();
    const [lookupError, setLookupError] = useState("");
    const [lookingUp, setLookingUp] = useState(false);
    const [selected, setSelected] = useState<PersonSummary>();
    const [feedback, setFeedback] = useState<ScanFeedback>();
    const [entries, setEntries] = useState<PresentEntry[]>();
    const [listError, setListError] = useState("");
    const [revision, setRevision] = useState(0);
    const [message, setMessage] = useState("");
    const [formError, setFormError] = useState("");
    const [saving, setSaving] = useState(false);
    const [phoneActive, setPhoneActive] = useState(false);
    const [queueState, setQueueState] = useState({ count: 0, paused: false });
    const input = useRef<HTMLInputElement>(null);
    const readerKeys = useRef({ count: 0, last: 0 });
    const phone = useRef<AbortController | null>(null);
    const lookup = useRef<AbortController | null>(null);
    const currentDate = useRef(date);
    currentDate.current = date;
    const finalizing = useRef(false);
    const Reader = (window as Window & { NDEFReader?: new () => NfcReader }).NDEFReader;
    const session = sessions.find(item => item.wla && item.date === date);
    const ready = !session || session.canScan;
    const search = query.trim().toLowerCase();
    const matches = search ? rows.filter(row =>
        row.active && row.registeredOn && row.registeredOn <= date &&
        (row.name.toLowerCase().includes(search) || row.reference.toLowerCase().includes(search))
    ).slice(0, 8) : [];
    const results = cardMatch ? [cardMatch, ...matches.filter(row => row.id !== cardMatch.id)] : matches;
    const [queue] = useState(() => new AttendanceScanQueue(async (job: { date: string; value: string; method: "manual" | "phone" | "reader" }) => {
        try {
            const { id } = await workspaceRequest<{ id: number }>(node.dataset.sessionUrl!, {
                method: "POST",
                body: JSON.stringify({ date: job.date }),
            });
            const manual = job.method === "manual";
            const result = await workspaceRequest<CheckIn>(sessionUrl(manual ? node.dataset.checkInUrl! : node.dataset.scanUrl!, id), {
                method: "POST",
                body: JSON.stringify(manual ? { beneficiary_id: job.value } : { nfc_uid: job.value, scan_method: job.method }),
            });
            if (job.date !== currentDate.current) return;
            const entry = {
                id: result.beneficiary.id,
                name: result.beneficiary.full_name,
                reference: result.beneficiary.beneficiary_id,
                time: result.checked_in_at_iso,
                source: result.source,
            };
            setSelected(entry);
            setEntries(previous => [entry, ...(previous ?? []).filter(row => row.id !== entry.id)]
                .sort((a, b) => b.time.localeCompare(a.time) || b.id - a.id));
            if (!manual && result.result === "created") setFeedback({ ...entry, photo: result.photo_url });
            setRevision(value => value + 1);
            setMessage(result.beneficiary.full_name + (result.result === "duplicate" ? " is already marked present." : " marked present."));
            refresh();
        } catch (error) {
            const failure = error as Error & { status?: number };
            if (!failure.status || failure.status >= 500 || failure.status === 429) {
                setMessage("Check-in could not be confirmed. Retry the queued check-in.");
                return { retry: true };
            }
            setMessage(failure.message);
        }
    }, (current: AttendanceScanQueue) => setQueueState({ count: current.items.length, paused: current.paused })));

    useEffect(() => () => phone.current?.abort(), []);
    useEffect(() => {
        if (!feedback) return;
        const timer = window.setTimeout(() => setFeedback(undefined), 2000);
        return () => window.clearTimeout(timer);
    }, [feedback]);

    useEffect(() => {
        if (!open) return;
        const request = new AbortController();
        let pending = false;
        async function load() {
            if (pending) return;
            pending = true;
            try {
                const result = await workspaceRequest<PresentEntry[]>(node.dataset.checkInsUrl!, { signal: request.signal });
                if (!request.signal.aborted) {
                    setEntries(result);
                    setListError("");
                }
            } catch (error) {
                if (!request.signal.aborted) setListError((error as Error).message);
            } finally {
                pending = false;
            }
        }
        void load();
        const timer = window.setInterval(load, 10_000);
        return () => {
            request.abort();
            window.clearInterval(timer);
        };
    }, [node, open, date, revision]);

    useEffect(() => {
        phone.current?.abort();
        phone.current = null;
        setPhoneActive(false);
        setEntries(undefined);
        setFeedback(undefined);
        setSelected(undefined);
        lookup.current?.abort();
        setCardMatch(undefined);
        setLookingUp(false);
        setLookupError("");
        setQuery("");
    }, [date]);

    function stopPhone() {
        phone.current?.abort();
        phone.current = null;
        setPhoneActive(false);
    }

    function dismiss() {
        if (finalizing.current) return;
        stopPhone();
        changeQuery("");
        setFeedback(undefined);
        setSelected(undefined);
        close();
    }

    function queueScan(value: string, method: "manual" | "phone" | "reader") {
        const code = value.trim();
        if (!ready || !code || finalizing.current) return;
        queue.enqueue({ date, value: code, method });
    }

    function changeQuery(value: string) {
        lookup.current?.abort();
        setLookingUp(false);
        setLookupError("");
        setCardMatch(undefined);
        setQuery(value);
    }

    async function submitSearch() {
        if (!search) return;
        const normalized = search.replace(/[ :\-]/g, "");
        if (!/^(?:[0-9]{10}|[a-f0-9]{8}(?:[a-f0-9]{6}|[a-f0-9]{12})?)$/.test(normalized)) {
            if (matches.length === 1) setSelected(matches[0]);
            return;
        }
        lookup.current?.abort();
        const request = new AbortController();
        lookup.current = request;
        setLookupError("");
        setLookingUp(true);
        try {
            const { person: result } = await workspaceRequest<{ person: PersonSummary | null }>(node.dataset.cardLookupUrl!, {
                method: "POST", body: JSON.stringify({ uid: query.trim() }), signal: request.signal,
            });
            if (request.signal.aborted) return;
            setCardMatch(result ?? undefined);
            if (result) setSelected(result);
            else if (matches.length === 1) setSelected(matches[0]);
            else if (!matches.length) setLookupError("No beneficiary found for that card.");
        } catch (error) {
            if (!request.signal.aborted) setLookupError((error as Error).message);
        } finally {
            if (!request.signal.aborted) setLookingUp(false);
        }
    }

    async function startPhone() {
        if (!Reader || !ready || phone.current) return;
        const request = new AbortController();
        phone.current = request;
        setPhoneActive(true);
        setMessage("");
        try {
            const reader = new Reader();
            reader.addEventListener("reading", event => {
                if (!request.signal.aborted) queueScan((event as Event & { serialNumber: string }).serialNumber, "phone");
            });
            reader.addEventListener("readingerror", () => setMessage("Could not read the card. Hold it near the phone and try again."));
            await reader.scan({ signal: request.signal });
        } catch {
            if (!request.signal.aborted) {
                stopPhone();
                setMessage("Phone NFC could not start. Try again or use a reader.");
            }
        }
    }

    async function finalize() {
        if (!session?.canFinalize || finalizing.current) return;
        finalizing.current = true;
        stopPhone();
        setSaving(true);
        setFormError("");
        try {
            await queue.waitForIdle();
            if (queue.items.length) {
                setFormError("Retry the queued check-in before closing attendance.");
                return;
            }
            await workspaceRequest(sessionUrl(node.dataset.finalizeUrl!, session.id), { method: "POST" });
            refresh();
            setMessage("Attendance finalized.");
            close();
        } catch (error) {
            setFormError((error as Error).message);
        } finally {
            finalizing.current = false;
            setSaving(false);
        }
    }

    const selectedCheckIn = entries?.find(row => row.id === selected?.id);
    return <Sheet open={open} onOpenChange={value => { if (!value) dismiss(); }}>
        <SheetContent side={bottomSheet ? "bottom" : "right"} className={"rlcp-scheduling w-full overflow-y-auto " + (bottomSheet
            ? "max-h-[85dvh] overscroll-contain pb-[env(safe-area-inset-bottom)]"
            : "max-w-sm")} onOpenAutoFocus={event => {
            if (bottomSheet && drawerTitle.current) {
                event.preventDefault();
                drawerTitle.current.focus({ preventScroll: true });
            } else if (input.current && !input.current.disabled) {
                event.preventDefault();
                input.current.focus();
            }
        }}>
            <SheetHeader>
                <SheetTitle ref={drawerTitle} tabIndex={-1}>Scan attendance</SheetTitle>
                <SheetDescription>
                    {new Intl.DateTimeFormat("en-PH", { dateStyle: "long", timeZone: "UTC" }).format(new Date(date))}
                </SheetDescription>
            </SheetHeader>
            <div className="grid gap-6 px-4 pb-4">
                <section aria-label="NFC check-in" className="grid justify-items-center gap-3 bg-muted p-4 text-center">
                    {ready && feedback ? <>
                        <ScanPortrait key={feedback.id} person={feedback} photo={feedback.photo} />
                        <div className="grid gap-1 text-sm">
                            <strong>{feedback.name}</strong>
                            <span>Present · <CheckInTime value={feedback.time} /></span>
                        </div>
                    </> : <>
                        <Nfc aria-hidden="true" strokeWidth={1.15} className={"size-16 text-primary " + (ready ? "motion-safe:animate-pulse" : "")} />
                        <p className="text-sm font-medium">{ready ? "Waiting for card…" : session?.closed ? "Attendance is finalized." : "Scanning is unavailable for today."}</p>
                    </>}
                    {Reader && ready && <Button variant="outline" size="sm" type="button" disabled={saving} onClick={phoneActive ? stopPhone : startPhone}>
                        {phoneActive ? "Stop phone NFC" : "Start phone NFC"}
                    </Button>}
                </section>
                <section className="grid gap-3" aria-label="Find beneficiary">
                    <form className="grid gap-2" onSubmit={event => {
                        event.preventDefault();
                        const burst = readerKeys.current;
                        readerKeys.current = { count: 0, last: 0 };
                        const isCard = /^(?:[0-9]{10}|[a-f0-9]{8}(?:[a-f0-9]{6}|[a-f0-9]{12})?)$/i.test(query.trim().replace(/[ :\-]/g, ""));
                        if (ready && isCard && burst.count === query.length && event.timeStamp - burst.last <= 80) {
                            queueScan(query, "reader");
                            changeQuery("");
                        } else {
                            void submitSearch();
                        }
                    }}>
                        <label className="grid gap-2 text-sm">Find beneficiary
                            <Input ref={input} type="search" value={query} autoComplete="off" maxLength={255}
                                disabled={saving}
                                placeholder="Search by name, beneficiary ID, or card UID"
                                onPaste={() => { readerKeys.current = { count: 0, last: 0 }; }}
                                onKeyDown={event => {
                                    if (event.key === "Enter") return;
                                    const burst = readerKeys.current;
                                    if (event.key.length !== 1 || event.ctrlKey || event.metaKey || event.altKey) {
                                        if (event.key !== "Shift") readerKeys.current = { count: 0, last: 0 };
                                        return;
                                    }
                                    readerKeys.current = {
                                        count: event.timeStamp - burst.last <= 45 ? burst.count + 1 : 1,
                                        last: event.timeStamp,
                                    };
                                }}
                                onChange={event => changeQuery(event.target.value)} />
                        </label>
                    </form>
                    {lookupError && <p className="text-sm" role="alert">{lookupError}</p>}
                    {loadError && <div className="grid gap-2">
                        <p className="text-sm" role="alert">{loadError}</p>
                        <Button size="sm" variant="outline" type="button" onClick={refresh}>Retry roster</Button>
                    </div>}
                    {search && (lookingUp || (loading && !rows.length)) && <div role="status" aria-label="Loading beneficiaries"><Skeleton className="h-9 w-full" /></div>}
                    {search && !lookingUp && !(loading && !rows.length) && <>
                        {!results.length && !lookupError && !loadError && <p className="text-sm text-muted-foreground">No name or ID matches. Press Search for an exact card UID.</p>}
                        {!!results.length && <ul className="divide-y">
                            {results.map(row => {
                                const present = entries?.some(entry => entry.id === row.id)
                                    || (session && rows.find(person => person.id === row.id)?.marks[session.id] === "present");
                                return <li key={row.id} className="flex items-center justify-between gap-2 py-2">
                                    <button type="button" className="min-w-0 break-words text-left text-sm hover:underline" onClick={() => setSelected(row)}>
                                        {row.name}<span className="block text-xs text-muted-foreground">{row.reference}</span>
                                    </button>
                                    <Button size="sm" type="button" variant={present ? "outline" : "default"} aria-label={present ? row.name + " already present" : "Mark " + row.name + " present"}
                                        disabled={present || !ready || saving || queueState.count > 0} onClick={() => queueScan(row.reference, "manual")}>Present</Button>
                                </li>;
                            })}
                        </ul>}
                    </>}
                </section>
                {queueState.count > 0 && <p className="text-sm" role="status">{queueState.count} check-in(s) queued</p>}
                {queueState.paused && <Button size="sm" type="button" variant="outline" onClick={() => queue.resume()}>Retry queued check-in</Button>}
                {message && <p className="text-sm" role="status">{message}</p>}
                {selected && <ScannerProfile key={selected.id} person={selected} group={rows.find(row => row.id === selected.id)?.group}
                    checkIn={selectedCheckIn} node={node} revision={revision} />}
                <section className="grid gap-3" aria-label="Present today">
                    <h3 className="text-sm font-semibold">Present today{entries ? " (" + entries.length + ")" : ""}</h3>
                    {listError && <div className="grid gap-2">
                        <p className="text-sm" role="alert">{listError}</p>
                        <Button size="sm" variant="outline" type="button" onClick={() => setRevision(value => value + 1)}>Retry list</Button>
                    </div>}
                    {!entries && !listError && <div role="status" aria-label="Loading check-ins"><Skeleton className="h-9 w-full" /></div>}
                    {entries?.length === 0 && !listError && <p className="text-sm text-muted-foreground">No check-ins yet.</p>}
                    {!!entries?.length && <ul className="divide-y">
                        {entries.map(row => <li key={row.id}>
                            <button type="button" className="flex w-full flex-wrap items-center justify-between gap-2 py-2 text-left hover:underline" onClick={() => setSelected(row)}>
                                <span className="min-w-0 break-words text-sm">{row.name}<span className="block text-xs text-muted-foreground">{row.reference}</span></span>
                                <span className="text-xs text-muted-foreground">{sourceLabel(row.source)} · <CheckInTime value={row.time} /></span>
                            </button>
                        </li>)}
                    </ul>}
                </section>
                {formError && <p role="alert" className="text-sm text-destructive">{formError}</p>}
                {session?.canFinalize && <Button size="sm" type="button" onClick={finalize} disabled={saving || queueState.paused}>Close and mark absences</Button>}
            </div>
        </SheetContent>
    </Sheet>;
}

function sourceLabel(source: string) {
    return source === "manual" ? "Manual" : "NFC";
}

const manilaTime = new Intl.DateTimeFormat("en-PH", { timeZone: "Asia/Manila", timeStyle: "medium" });

function CheckInTime({ value }: { value: string }) {
    return <time dateTime={value}>{manilaTime.format(new Date(value))}</time>;
}

function ScanPortrait({ person, photo }: { person: PersonSummary; photo: string | null }) {
    return <div className="relative grid size-16 place-items-center overflow-hidden rounded-full bg-background text-xl font-semibold text-primary">
        <span aria-hidden="true">{person.name.trim().split(/\s+/).slice(0, 2).map(word => word[0]?.toUpperCase()).join("")}</span>
        {photo && <img src={photo} alt="" className="absolute inset-0 size-full object-cover" onError={event => { event.currentTarget.hidden = true; }} />}
    </div>;
}

type ProfileHistory = {
    profile: { status: string; photoUrl: string | null; caseworker: string | null };
    checkIns: { id: number; activity: string; date: string; time: string; source: string }[];
    statuses: { id: number; title: string; activity_date: string; status: string }[];
};

function ScannerProfile({ person, group, checkIn, node, revision }: {
    person: PersonSummary; group?: string; checkIn?: PresentEntry; node: HTMLElement; revision: number;
}) {
    const [history, setHistory] = useState<ProfileHistory>();
    const [error, setError] = useState("");
    const [retry, setRetry] = useState(0);
    useEffect(() => {
        const request = new AbortController();
        setError("");
        workspaceRequest<ProfileHistory>(sessionUrl(node.dataset.historyUrl!, person.id), { signal: request.signal })
            .then(result => { if (!request.signal.aborted) setHistory(result); })
            .catch(failure => { if (!request.signal.aborted) setError(failure.message); });
        return () => request.abort();
    }, [node, person.id, revision, retry]);

    return <section className="grid gap-3 border-t pt-4" aria-label="Beneficiary overview">
        <div className="flex items-center gap-3">
            <ScanPortrait person={person} photo={history?.profile.photoUrl ?? null} />
            <div className="min-w-0 text-sm">
                <h3 className="break-words font-semibold">{person.name}</h3>
                <p className="text-muted-foreground">{[person.reference, group, history?.profile.status].filter(Boolean).join(" · ")}</p>
                {history?.profile.caseworker && <p className="text-xs text-muted-foreground">{history.profile.caseworker}</p>}
            </div>
        </div>
        {checkIn && <p className="text-sm"><strong>Present</strong> · {sourceLabel(checkIn.source)} · <CheckInTime value={checkIn.time} /></p>}
        {error ? <div className="grid gap-2">
            <p className="text-sm" role="alert">{error}</p>
            <Button size="sm" variant="outline" type="button" onClick={() => setRetry(value => value + 1)}>Retry history</Button>
        </div> : !history ? <div role="status" aria-label="Loading attendance history"><Skeleton className="h-9 w-full" /></div> : <details>
            <summary className="cursor-pointer text-sm font-medium">Attendance history</summary>
            {!history.checkIns.length && !history.statuses.length ? <p className="py-2 text-sm text-muted-foreground">No attendance history.</p> : <ul className="divide-y">
                {history.checkIns.map(row => <li key={"check-in-" + row.id} className="py-2 text-sm">
                    {row.activity}<span className="block text-xs text-muted-foreground">{row.date} · {sourceLabel(row.source)} · <CheckInTime value={row.time} /></span>
                </li>)}
                {history.statuses.map(row => <li key={"status-" + row.id} className="py-2 text-sm">
                    {row.title}<span className="block text-xs text-muted-foreground">{row.activity_date} · <span className="capitalize">{row.status}</span></span>
                </li>)}
            </ul>}
        </details>}
    </section>;
}
