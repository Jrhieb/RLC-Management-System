export async function workspaceRequest<T>(url: string, options: RequestInit = {}): Promise<T> {
    const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content
        || document.querySelector<HTMLElement>("[data-reui-calendar]")?.dataset.csrf;
    const headers = new Headers(options.headers);
    headers.set("Accept", "application/json");
    if (options.body) {
        headers.set("Content-Type", "application/json");
        if (csrf) headers.set("X-CSRF-TOKEN", csrf);
    }
    const response = await fetch(url, { ...options, headers, credentials: "same-origin" });
    if (!response.ok) {
        const body = await response.json().catch(() => ({}));
        throw Object.assign(new Error(body.message || "The request failed. Please try again."), { status: response.status });
    }
    return response.json();
}

export function manilaDate(date: Date) {
    return new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Manila", year: "numeric", month: "2-digit", day: "2-digit" }).format(date);
}

export function manilaTime(date: Date) {
    return new Intl.DateTimeFormat("en-GB", { timeZone: "Asia/Manila", hour: "2-digit", minute: "2-digit", hourCycle: "h23" }).format(date);
}
