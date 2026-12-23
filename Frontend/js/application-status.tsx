import { Check, ChevronDown } from "lucide-react";
import { useState, type FormEvent } from "react";
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from "@/components/ui/alert-dialog";
import { Button } from "@/components/ui/button";
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from "@/components/ui/dropdown-menu";
import { workspaceRequest } from "./activity-workspace-api";

type StatusOption = { value: string; label: string; action: string };

export type ApplicationStatus = {
    stage: string;
    label: string;
    url?: string;
    name?: string;
    options: StatusOption[];
    confirm?: boolean;
    warnings?: string[];
};

function StatusLabel({ stage, label }: { stage: string; label: string }) {
    return <span className="rlcp-status" data-stage={stage}><span className="rlcp-status-dot" aria-hidden="true" />{label}</span>;
}

/** The caseworker's choices save at once; the Director's decisions ask for confirmation first. */
export function ApplicationStatusMenu({ status, onChanged }: { status: ApplicationStatus; onChanged: () => void }) {
    const [pending, setPending] = useState<StatusOption>();
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState("");

    if (!status.options.length || !status.url) return <StatusLabel {...status} />;

    async function save(option: StatusOption, note = "") {
        setSaving(true);
        setError("");
        try {
            await workspaceRequest(status.url!, { method: "PATCH", body: JSON.stringify({ status: option.value, note: note || null }) });
            setPending(undefined);
            onChanged();
        } catch (failure) {
            setError(failure instanceof Error ? failure.message : "The status was not saved. Please try again.");
        } finally {
            setSaving(false);
        }
    }

    const approving = pending?.value === "approved";

    return <>
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button type="button" className="rlcp-status-trigger" disabled={saving} aria-label={"Status of " + (status.name || "this application") + ": " + status.label}>
                    <StatusLabel {...status} /><ChevronDown aria-hidden="true" />
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="rlcp-status-menu">
                {status.options.map(option => {
                    const current = option.value === status.stage;
                    return <DropdownMenuItem key={option.value} aria-current={current || undefined}
                        onSelect={() => { if (current) return; setError(""); if (status.confirm) setPending(option); else void save(option); }}>
                        <StatusLabel stage={option.value} label={status.confirm ? option.action : option.label} />
                        {current && <Check className="ml-auto" aria-hidden="true" />}
                    </DropdownMenuItem>;
                })}
            </DropdownMenuContent>
        </DropdownMenu>
        {error && !pending && <span className="rlcp-status-error" role="alert">{error}</span>}
        <AlertDialog open={!!pending} onOpenChange={open => { if (!open && !saving) setPending(undefined); }}>
            <AlertDialogContent className="rlcp-scheduling">
                {pending && <form className="grid gap-4" onSubmit={(event: FormEvent<HTMLFormElement>) => {
                    event.preventDefault();
                    void save(pending, String(new FormData(event.currentTarget).get("note") ?? "").trim());
                }}>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{pending.action}: {status.name || "this application"}</AlertDialogTitle>
                        <AlertDialogDescription>{approving
                            ? "The applicant becomes a beneficiary and stays with the assigned caseworker. The caseworker is notified and the family may receive an email."
                            : pending.value === "declined"
                                ? "The application is closed as declined and the assigned caseworker is notified."
                                : "The application goes back to the assigned caseworker, who is notified."}</AlertDialogDescription>
                    </AlertDialogHeader>
                    {approving && !!status.warnings?.length && <ul className="rlcp-status-warnings">
                        {status.warnings.map(warning => <li key={warning}>{warning}</li>)}
                    </ul>}
                    {!approving && <label className="grid gap-1.5 text-sm">
                        {pending.value === "declined" ? "Reason (optional)" : "What is needed (optional)"}
                        <textarea name="note" rows={3} maxLength={3000} className="rlcp-status-note" />
                    </label>}
                    {error && <p className="rlcp-status-error" role="alert">{error}</p>}
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button" disabled={saving}>Cancel</AlertDialogCancel>
                        <Button type="submit" disabled={saving}>{saving ? "Saving…" : pending.action}</Button>
                    </AlertDialogFooter>
                </form>}
            </AlertDialogContent>
        </AlertDialog>
    </>;
}

/** The same menu on the server-rendered details page. */
export function ApplicationStatusIsland({ node }: { node: HTMLElement }) {
    return <ApplicationStatusMenu status={JSON.parse(node.dataset.applicationStatus!)} onChanged={() => window.location.reload()} />;
}
