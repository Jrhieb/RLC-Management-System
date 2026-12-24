import { Fragment, useEffect, useRef, useState, type PointerEvent, type ReactElement, type ReactNode } from "react";
import { Check } from "lucide-react";
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, SheetTrigger } from "@/components/ui/sheet";
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from "@/components/ui/dropdown-menu";
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";

/** Drawers open from the bottom on phones and from the right on wider screens. */
export function useBottomSheet() {
    const [bottomSheet, setBottomSheet] = useState(() => window.matchMedia("(max-width: 639px)").matches);
    useEffect(() => {
        const viewport = window.matchMedia("(max-width: 639px)");
        const update = () => setBottomSheet(viewport.matches);
        viewport.addEventListener("change", update);
        update();
        return () => viewport.removeEventListener("change", update);
    }, []);
    return bottomSheet;
}

/** The top edge of a phone drawer: drag it down to close. The close button and Escape do the same. */
export function DrawerGrip({ enabled, onClose, children }: { enabled: boolean; onClose: () => void; children: ReactNode }) {
    const drag = useRef<{ y: number; at: number } | null>(null);
    if (!enabled) return <>{children}</>;

    const drawer = (event: PointerEvent<HTMLElement>) => event.currentTarget.closest<HTMLElement>('[data-slot="sheet-content"]');
    const release = (event: PointerEvent<HTMLElement>) => {
        const started = drag.current;
        const node = drawer(event);
        drag.current = null;
        if (!started || !node) return;
        const distance = event.clientY - started.y;
        const flick = distance > 30 && distance / Math.max(event.timeStamp - started.at, 1) > .6;
        if (event.type === "pointerup" && (distance > 110 || flick)) return onClose();
        node.style.transition = "";
        node.style.transform = "";
    };

    return <div className="rlc-drawer-grip" onPointerDown={event => {
        if (event.button || (event.target as HTMLElement).closest("button, a, input")) return;
        event.currentTarget.setPointerCapture(event.pointerId);
        drag.current = { y: event.clientY, at: event.timeStamp };
    }} onPointerMove={event => {
        const node = drawer(event);
        if (!drag.current || !node) return;
        node.style.transition = "none";
        node.style.transform = `translateY(${Math.max(0, event.clientY - drag.current.y)}px)`;
    }} onPointerUp={release} onPointerCancel={release}>{children}</div>;
}

export type MenuEntry = {
    key: string;
    label: ReactNode;
    icon?: ReactNode;
    href?: string;
    current?: boolean;
    destructive?: boolean;
    separated?: boolean;
    /** Names the group that starts at this entry. */
    heading?: string;
    onSelect?: () => void;
};

/** One list of actions: a dropdown on wide screens, a bottom drawer on phones. */
export function ActionMenu({ title, description, heading, tooltip, trigger, entries, align = "end", className = "max-w-[calc(100vw-1.5rem)]", open, onOpenChange }: {
    title: string; description?: string; heading?: ReactNode; tooltip?: string; trigger: ReactElement; entries: MenuEntry[];
    align?: "start" | "end"; className?: string; open?: boolean; onOpenChange?: (open: boolean) => void;
}) {
    const phone = useBottomSheet();
    const [shown, setShown] = useState(false);
    const visible = open ?? shown;
    const change = (value: boolean) => { setShown(value); onOpenChange?.(value); };

    if (phone) return <Sheet open={visible} onOpenChange={change}>
        <SheetTrigger asChild>{trigger}</SheetTrigger>
        <SheetContent side="bottom" className="rlc-drawer rlcp-scheduling gap-0">
            <DrawerGrip enabled onClose={() => change(false)}>
                <SheetHeader>
                    <SheetTitle className="break-words pr-10">{title}</SheetTitle>
                    <SheetDescription className={description ? "break-all" : "sr-only"}>{description ?? "Choose an option."}</SheetDescription>
                </SheetHeader>
            </DrawerGrip>
            <div className="rlc-drawer-list">
                {entries.map(entry => {
                    const content = <>{entry.icon}<span className="min-w-0 flex-1">{entry.label}</span>{entry.current && !entry.href && <Check aria-hidden="true" />}</>;
                    return <Fragment key={entry.key}>
                        {entry.separated && <hr />}
                        {entry.heading && <p className="rlc-menu-heading">{entry.heading}</p>}
                        {entry.href
                            ? <a href={entry.href} aria-current={entry.current ? "page" : undefined}>{content}</a>
                            : <button type="button" aria-current={entry.current || undefined} data-destructive={entry.destructive || undefined} onClick={() => {
                                change(false);
                                entry.onSelect?.();
                            }}>{content}</button>}
                    </Fragment>;
                })}
            </div>
        </SheetContent>
    </Sheet>;

    const opener = <DropdownMenuTrigger asChild>{trigger}</DropdownMenuTrigger>;
    return <DropdownMenu open={visible} onOpenChange={change}>
        {tooltip ? <Tooltip><TooltipTrigger asChild>{opener}</TooltipTrigger><TooltipContent>{tooltip}</TooltipContent></Tooltip> : opener}
        <DropdownMenuContent align={align} className={className}>
            {heading !== undefined ? heading : <DropdownMenuLabel>{title}</DropdownMenuLabel>}
            {entries.map(entry => <Fragment key={entry.key}>
                {entry.separated && <DropdownMenuSeparator />}
                {entry.heading && <DropdownMenuLabel className="rlc-menu-heading">{entry.heading}</DropdownMenuLabel>}
                {entry.href
                    ? <DropdownMenuItem asChild><a href={entry.href} aria-current={entry.current ? "page" : undefined}
                        className="aria-[current=page]:bg-accent aria-[current=page]:text-accent-foreground">{entry.icon}{entry.label}</a></DropdownMenuItem>
                    : <DropdownMenuItem aria-current={entry.current || undefined} className={entry.destructive ? "text-destructive" : undefined} onSelect={() => entry.onSelect?.()}>
                        {entry.icon}{entry.label}{entry.current && <Check aria-hidden="true" />}
                    </DropdownMenuItem>}
            </Fragment>)}
        </DropdownMenuContent>
    </DropdownMenu>;
}
