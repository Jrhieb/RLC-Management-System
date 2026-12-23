/** The view switcher for pages that share one section. Same markup as the workspace-tabs Blade component. */
export function WorkspaceTabs({ node, url, label }: { node: HTMLElement; url?: string; label: string }) {
    const tabs = JSON.parse(node.dataset.workspaceTabs ?? "[]") as { label: string; url: string }[];
    return <nav className="rlcp-workspace-tabs shrink-0" aria-label={label}>
        {tabs.map(tab => <a key={tab.url} href={tab.url} {...{ "wire:navigate.hover": "" }} aria-current={tab.url === url ? "page" : undefined}>{tab.label}</a>)}
    </nav>;
}
