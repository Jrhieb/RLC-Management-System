import { createRoot, type Root } from "react-dom/client";
import { TooltipProvider } from "@/components/ui/tooltip";

const roots = new Map<HTMLElement, Root>();

function mountWorkspaces() {
    for (const [node, root] of roots) {
        if (!node.isConnected) {
            root.unmount();
            roots.delete(node);
        }
    }

    document.querySelectorAll<HTMLElement>("[data-application-status], [data-reui-attendance], [data-reui-attendance-records], [data-reui-calendar], [data-reui-wla], [data-reui-dashboard-navigation]").forEach(async node => {
        if (roots.has(node)) return;
        try {
            const screen = node.hasAttribute("data-application-status")
                ? (await import("./application-status")).ApplicationStatusIsland
                : node.hasAttribute("data-reui-dashboard-navigation")
                ? (await import("./wla")).WlaDashboardNavigation
                : node.hasAttribute("data-assistance-sheet")
                ? (await import("./assistance")).AssistanceSheet
                : node.hasAttribute("data-reui-wla")
                ? (await import("./wla")).Wla
                : node.hasAttribute("data-reui-attendance-records")
                ? (await import("./attendance-records")).AttendanceRecords
                : node.hasAttribute("data-reui-attendance")
                ? (await import("./attendance-grid")).AttendanceGrid
                : (await import("./activity-calendar")).ActivityCalendar;
            if (!node.isConnected || roots.has(node)) return;
            const root = createRoot(node);
            roots.set(node, root);
            const Screen = screen;
            root.render(<TooltipProvider><Screen node={node} /></TooltipProvider>);
            node.parentElement?.classList.add("rlcp-workspace-enhanced");
        } catch {
            node.setAttribute("role", "status");
            node.textContent = "The updated workspace could not load. The standard controls are available below.";
        }
    });
}

document.addEventListener("livewire:navigated", mountWorkspaces);
if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", mountWorkspaces, { once: true });
} else {
    mountWorkspaces();
}
