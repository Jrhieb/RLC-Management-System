import { useCallback, useEffect, useRef, useState } from "react";

type NfcReader = EventTarget & { scan(options: { signal: AbortSignal }): Promise<void> };

/** True for a card UID: 10 digits from a USB reader, or 4, 7 or 10 hex bytes. */
export function isCardNumber(value: string) {
    return /^(?:[0-9]{10}|[a-f0-9]{8}(?:[a-f0-9]{6}|[a-f0-9]{12})?)$/i.test(value.trim().replace(/[ :\-]/g, ""));
}

/** Reads cards with the phone's own NFC. Stops by itself when the component goes away. */
export function usePhoneNfc(onCard: (uid: string) => void, onMessage: (message: string) => void) {
    const Reader = (window as Window & { NDEFReader?: new () => NfcReader }).NDEFReader;
    const [active, setActive] = useState(false);
    const request = useRef<AbortController | null>(null);
    const callbacks = useRef({ onCard, onMessage });
    callbacks.current = { onCard, onMessage };

    const stop = useCallback(() => {
        request.current?.abort();
        request.current = null;
        setActive(false);
    }, []);
    useEffect(() => () => request.current?.abort(), []);

    async function start() {
        if (!Reader || request.current) return;
        const current = new AbortController();
        request.current = current;
        setActive(true);
        try {
            const reader = new Reader();
            reader.addEventListener("reading", event => {
                if (!current.signal.aborted) callbacks.current.onCard((event as Event & { serialNumber: string }).serialNumber);
            });
            reader.addEventListener("readingerror", () => callbacks.current.onMessage("Could not read the card. Hold it near the phone and try again."));
            await reader.scan({ signal: current.signal });
        } catch {
            if (!current.signal.aborted) {
                stop();
                callbacks.current.onMessage("Phone NFC could not start. Try again or use a reader.");
            }
        }
    }

    return { supported: Boolean(Reader), active, start, stop };
}

/**
 * Catches a USB reader wherever the focus is. A reader types the whole UID in a burst and ends with Enter;
 * a person cannot type that fast, so normal typing is left alone.
 */
export function useCardReader(enabled: boolean, onCard: (uid: string) => void) {
    const callback = useRef(onCard);
    callback.current = onCard;

    useEffect(() => {
        if (!enabled) return;
        let typed = "";
        let last = 0;
        function read(event: KeyboardEvent) {
            if (event.key === "Shift") return;
            if (event.key === "Enter") {
                const uid = event.timeStamp - last <= 80 && isCardNumber(typed) ? typed : "";
                typed = "";
                if (!uid) return;
                event.preventDefault();
                event.stopPropagation();
                callback.current(uid);
                return;
            }
            if (event.key.length !== 1 || event.ctrlKey || event.metaKey || event.altKey) {
                typed = "";
                return;
            }
            typed = event.timeStamp - last <= 45 ? typed + event.key : event.key;
            last = event.timeStamp;
        }
        window.addEventListener("keydown", read, true);
        return () => window.removeEventListener("keydown", read, true);
    }, [enabled]);
}
