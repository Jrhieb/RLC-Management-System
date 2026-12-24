// Sa phone, ang mga server-rendered na dialog at filter ay bottom drawer na naisasara rin sa paghila pababa.
const phone = window.matchMedia("(max-width: 639px)");
let drag;

document.addEventListener("pointerdown", event => {
    const drawer = event.target.closest?.("[data-phone-drawer]");
    if (!drawer || !phone.matches || event.button || event.target.closest("button, a, input, select, textarea, label")) return;
    // Only the top edge drags, so the content below still scrolls.
    if (event.clientY - drawer.getBoundingClientRect().top > 72 || drawer.scrollTop > 0) return;
    drag = { drawer, y: event.clientY, id: event.pointerId };
    drawer.setPointerCapture(event.pointerId);
});
document.addEventListener("pointermove", event => {
    if (drag?.id !== event.pointerId) return;
    drag.drawer.style.transform = `translateY(${Math.max(0, event.clientY - drag.y)}px)`;
});
for (const type of ["pointerup", "pointercancel"]) document.addEventListener(type, event => {
    if (drag?.id !== event.pointerId) return;
    const { drawer, y } = drag;
    drag = undefined;
    drawer.style.transform = "";
    // The dialog's own cancel rule still applies, for example while it is saving.
    if (type === "pointerup" && event.clientY - y > 110) {
        if (drawer.matches("dialog")) {
            if (drawer.dispatchEvent(new Event("cancel", { cancelable: true }))) drawer.close();
        } else drawer.closest("details")?.querySelector("summary").click();
    }
});
