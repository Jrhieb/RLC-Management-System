import { DrawerGrip, useBottomSheet } from "@/components/bottom-drawer";
import { Check, Nfc } from "lucide-react";
import { useEffect, useRef, useState, type ReactNode } from "react";
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from "@/components/ui/alert-dialog";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from "@/components/ui/sheet";
import { AttendanceScanQueue } from "./attendance-workspace.js";
import { workspaceRequest } from "./activity-workspace-api";
import { closeToast, showToast } from "./toasts";
import { isCardNumber, useCardReader, usePhoneNfc } from "./nfc-card";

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

type PersonSummary = Pick<RosterEntry, "id" | "name" | "reference">;
type PresentEntry = PersonSummary & { time: string; source: string };
type CheckIn = {
    result: "created" | "duplicate";
    beneficiary: { id: number; full_name: string; beneficiary_id: string };
    photo_url: string | null;
    checked_in_at_iso: string;
    source: string;
};

/** The person a card belongs to. The next tap replaces it; otherwise the drawer waits for a card again after four seconds. */
export type Tapped = { key: number; id: number; name: string; reference: string; photo: string | null; again: boolean; text: ReactNode };

export function useTapped() {
    const [tapped, setTapped] = useState<Tapped>();
    useEffect(() => {
        if (!tapped) return;
        const timer = window.setTimeout(() => setTapped(undefined), 4000);
        return () => window.clearTimeout(timer);
    }, [tapped]);
    return [tapped, setTapped] as const;
}

export function TapArea({ tapped, ready, waiting }: { tapped?: Tapped; ready: boolean; waiting: ReactNode }) {
    return <div className="wla-tap">
        {tapped ? <div key={tapped.key} className="wla-tapped">
            <ScanPortrait person={tapped} photo={tapped.photo} />
            <strong>{tapped.name}</strong>
            <span className="text-xs text-muted-foreground">Beneficiary ID {tapped.reference}</span>
            <span className="wla-tap-result" data-again={tapped.again || undefined}>
                {!tapped.again && <Check aria-hidden="true" />}<span>{tapped.text}</span>
            </span>
            <span className="wla-tap-time" aria-hidden="true" />
        </div> : <>
            <Nfc aria-hidden="true" strokeWidth={1.15} className={"size-16 " + (ready ? "text-primary motion-safe:animate-pulse" : "text-muted-foreground")} />
            <p className="text-sm font-medium">{waiting}</p>
        </>}
    </div>;
}

function checkedIn(result: CheckIn): Tapped {
    const again = result.result === "duplicate";
    return {
        key: Date.now(), id: result.beneficiary.id, name: result.beneficiary.full_name, reference: result.beneficiary.beneficiary_id, photo: result.photo_url, again,
        text: again ? <>Already present · <CheckInTime value={result.checked_in_at_iso} /></>
            : <>Present · {sourceLabel(result.source)} · <CheckInTime value={result.checked_in_at_iso} /></>,
    };
}

function sayCheckedIn(result: CheckIn) {
    const name = result.beneficiary.full_name;
    closeToast("check-in");
    showToast(result.result === "duplicate"
        ? { tone: "info", title: name + " is already present", text: "No second check-in was added." }
        : { tone: "good", title: name + " is present", text: "Checked in " + manilaTime.format(new Date(result.checked_in_at_iso)) });
}

/** Today's check-in for one person: only that person's card counts, and staff can record it without the card. */
export function PersonCheckIn({ node, person, date, session, ready, present, onSaved }: {
    node: HTMLElement; person: PersonSummary; date: string; session?: WlaSession; ready: boolean; present: boolean; onSaved: () => void;
}) {
    const [tapped, setTapped] = useTapped();
    const [message, setMessage] = useState("");
    const [saving, setSaving] = useState(false);
    const pending = useRef(false);

    async function checkIn(uid?: string, method = "reader") {
        if (!ready || pending.current) return;
        pending.current = true;
        setSaving(true);
        setMessage("");
        try {
            if (uid) {
                const { person: owner } = await workspaceRequest<{ person: PersonSummary | null }>(node.dataset.cardLookupUrl!, { method: "POST", body: JSON.stringify({ uid }) });
                if (owner?.id !== person.id) throw new Error(owner ? "This card belongs to another beneficiary. Nothing was recorded." : "No beneficiary found for that card.");
            }
            const id = session?.id ?? (await workspaceRequest<{ id: number }>(node.dataset.sessionUrl!, { method: "POST", body: JSON.stringify({ date }) })).id;
            const result = await workspaceRequest<CheckIn>(sessionUrl(uid ? node.dataset.scanUrl! : node.dataset.checkInUrl!, id), {
                method: "POST", body: JSON.stringify(uid ? { nfc_uid: uid, scan_method: method } : { beneficiary_id: person.reference }),
            });
            setTapped(checkedIn(result));
            sayCheckedIn(result);
            onSaved();
        } catch (failure) {
            setTapped(undefined);
            showToast({ id: "check-in", tone: "bad", title: (failure as Error).message, text: uid ? undefined : "Nothing was recorded." });
        } finally {
            pending.current = false;
            setSaving(false);
        }
    }

    useCardReader(ready, uid => void checkIn(uid));
    const phone = usePhoneNfc(uid => void checkIn(uid, "phone"), setMessage);

    return <section aria-label="Check in today" className="grid gap-2">
        <TapArea tapped={tapped} ready={ready} waiting={saving ? "Recording…" : ready ? "Waiting for card…" : session?.closed ? "Attendance is finalized." : "Check-in is unavailable for this beneficiary today."} />
        {message && <p className="text-sm text-destructive" role="alert">{message}</p>}
        {ready && <>
            {phone.supported && <Button variant="outline" type="button" onClick={() => { setMessage(""); if (phone.active) phone.stop(); else void phone.start(); }}>
                {phone.active ? "Stop phone NFC" : "Start phone NFC"}
            </Button>}
            <AlertDialog>
                <AlertDialogTrigger asChild><Button variant="outline" type="button" disabled={saving || present}>{present ? "Already present today" : "Record without card"}</Button></AlertDialogTrigger>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Record without a card?</AlertDialogTitle>
                        <AlertDialogDescription>{person.name} will be marked present today and labelled Manual.</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter><AlertDialogCancel>Cancel</AlertDialogCancel><AlertDialogAction onClick={() => void checkIn()}>Mark present</AlertDialogAction></AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>}
    </section>;
}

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
    const bottomSheet = useBottomSheet();
    const drawerTitle = useRef<HTMLHeadingElement>(null);

    const [query, setQuery] = useState("");
    const [cardMatch, setCardMatch] = useState<PersonSummary>();
    const [lookupError, setLookupError] = useState("");
    const [lookingUp, setLookingUp] = useState(false);
    const [selected, setSelected] = useState<PersonSummary>();
    const [feedback, setFeedback] = useTapped();
    const [entries, setEntries] = useState<PresentEntry[]>();
    const [listError, setListError] = useState("");
    const [revision, setRevision] = useState(0);
    const [message, setMessage] = useState("");
    const [formError, setFormError] = useState("");
    const [saving, setSaving] = useState(false);
    const [queueState, setQueueState] = useState({ count: 0, paused: false });
    const input = useRef<HTMLInputElement>(null);
    const readerKeys = useRef<{ count: number; last: number; entered?: boolean }>({ count: 0, last: 0 });
    const lookup = useRef<AbortController | null>(null);
    const currentDate = useRef(date);
    currentDate.current = date;
    const finalizing = useRef(false);
    const { supported: phoneSupported, active: phoneActive, start: startPhone, stop: stopPhone } = usePhoneNfc(
        value => queueScan(value, "phone"), setMessage);
    const session = sessions.find(item => item.wla && item.date === date);
    const ready = !session || session.canScan;
    // The search field reads its own taps; this catches a card tapped while the focus is anywhere else in the drawer.
    useCardReader(open && ready, uid => { if (document.activeElement !== input.current) queueScan(uid, "reader"); });
    const search = query.trim().toLowerCase();
    const matches = search ? rows.filter(row =>
        row.active && row.registeredOn && row.registeredOn <= date &&
        (row.name.toLowerCase().includes(search) || row.reference.toLowerCase().includes(search))
    ).slice(0, 8) : [];
    const results = cardMatch ? [cardMatch, ...matches.filter(row => row.id !== cardMatch.id)] : matches;
    const scanQueue = useRef<AttendanceScanQueue | null>(null);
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
            setEntries(previous => [entry, ...(previous ?? []).filter(row => row.id !== entry.id)]
                .sort((a, b) => b.time.localeCompare(a.time) || b.id - a.id));
            // A tapped card shows its own profile for a moment; a name from the list keeps the overview below.
            if (manual) setSelected(entry);
            else {
                setSelected(undefined);
                setFeedback(checkedIn(result));
            }
            setRevision(value => value + 1);
            sayCheckedIn(result);
            refresh();
        } catch (error) {
            const failure = error as Error & { status?: number };
            if (!failure.status || failure.status >= 500 || failure.status === 429) {
                showToast({ id: "check-in", tone: "bad", title: "Check-in not saved", text: "The connection was lost.", action: { label: "Try again", run: () => scanQueue.current?.resume() } });
                return { retry: true };
            }
            showToast({ id: "check-in", tone: "bad", title: failure.message, text: job.method === "manual" ? undefined : "You can also find the beneficiary by name." });
        }
    }, (current: AttendanceScanQueue) => setQueueState({ count: current.items.length, paused: current.paused })));
    scanQueue.current = queue;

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
        stopPhone();
        setEntries(undefined);
        setFeedback(undefined);
        setSelected(undefined);
        lookup.current?.abort();
        setCardMatch(undefined);
        setLookingUp(false);
        setLookupError("");
        setQuery("");
    }, [date, stopPhone]);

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
        if (!isCardNumber(search)) {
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
            close();
            // Wait for the drawer to start closing, or the message would close with it.
            window.setTimeout(() => showToast({ tone: "good", title: "Attendance finalized." }), 50);
        } catch (error) {
            setFormError((error as Error).message);
        } finally {
            finalizing.current = false;
            setSaving(false);
        }
    }

    const selectedCheckIn = entries?.find(row => row.id === selected?.id);
    return <Sheet open={open} onOpenChange={value => { if (!value) dismiss(); }}>
        <SheetContent side={bottomSheet ? "bottom" : "right"} className={"rlcp-scheduling w-full overflow-y-auto " + (bottomSheet ? "rlc-drawer" : "max-w-sm")} onOpenAutoFocus={event => {
            if (bottomSheet && drawerTitle.current) {
                event.preventDefault();
                drawerTitle.current.focus({ preventScroll: true });
            } else if (input.current && !input.current.disabled) {
                event.preventDefault();
                input.current.focus();
            }
        }}>
            <DrawerGrip enabled={bottomSheet} onClose={dismiss}><SheetHeader>
                <SheetTitle ref={drawerTitle} tabIndex={-1}>Scan attendance</SheetTitle>
                <SheetDescription>
                    {new Intl.DateTimeFormat("en-PH", { dateStyle: "long", timeZone: "UTC" }).format(new Date(date))}
                </SheetDescription>
            </SheetHeader></DrawerGrip>
            <div className="grid gap-6 px-4 pb-4">
                <section aria-label="NFC check-in" className="grid gap-2">
                    <TapArea tapped={ready ? feedback : undefined} ready={ready}
                        waiting={ready ? "Waiting for card…" : session?.closed ? "Attendance is finalized." : "Scanning is unavailable for today."} />
                    {phoneSupported && ready && <Button variant="outline" size="sm" type="button" disabled={saving} onClick={phoneActive ? stopPhone : () => { setMessage(""); void startPhone(); }}>
                        {phoneActive ? "Stop phone NFC" : "Start phone NFC"}
                    </Button>}
                </section>
                <section className="grid gap-3" aria-label="Find beneficiary">
                    <form className="grid gap-2" onSubmit={event => {
                        event.preventDefault();
                        const burst = readerKeys.current;
                        readerKeys.current = { count: 0, last: 0 };
                        const isCard = isCardNumber(query);
                        if (ready && isCard && burst.entered && burst.count === query.length) {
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
                                    const burst = readerKeys.current;
                                    if (event.key === "Enter") {
                                        // Timed at the key itself: on a slow computer the submit can arrive much later.
                                        readerKeys.current = { ...burst, entered: event.timeStamp - burst.last <= 80 };
                                        return;
                                    }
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

const manilaTime = new Intl.DateTimeFormat("en-PH", { timeZone: "Asia/Manila", timeStyle: "short" });

function CheckInTime({ value }: { value: string }) {
    return <time dateTime={value}>{manilaTime.format(new Date(value))}</time>;
}

export function ScanPortrait({ person, photo }: { person: PersonSummary; photo: string | null }) {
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
