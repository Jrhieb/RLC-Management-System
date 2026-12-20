export function initializeBannerSearch(root, items, onSelect) {
    const trigger = root.querySelector(".photo-banner button");
    const dialog = root.querySelector(".banner-search");
    if (!dialog?.showModal) return;
    const input = dialog.querySelector("input");
    const status = dialog.querySelector("[role=status]");
    const list = dialog.querySelector(".search-matches");

    function search() {
        const terms = input.value.trim().toLowerCase().split(/\s+/);
        const matches = items.filter(item => {
            const text = [item.title, item.category, item.summary].join(" ").toLowerCase();
            return terms.every(term => text.includes(term));
        });
        status.textContent = matches.length
            ? matches.length + (matches.length === 1 ? " result" : " results")
            : "No results found. Try another keyword.";
        list.replaceChildren(...matches.map(item => {
            const result = document.createElement("button");
            result.type = "button";
            if (item.image) {
                const poster = new Image();
                poster.alt = "";
                poster.loading = "lazy";
                poster.src = item.image;
                result.append(poster);
            }
            result.append(item.title);
            result.onclick = () => onSelect(matches, item, result);
            return result;
        }));
        list.scrollTop = 0;
    }

    trigger.hidden = false;
    trigger.onclick = () => {
        input.value = "";
        search();
        dialog.showModal();
    };
    input.oninput = search;
    input.onkeydown = event => {
        if (event.key !== "Enter" || event.isComposing) return;
        event.preventDefault();
        list.firstElementChild?.click();
    };
}
