document.addEventListener("DOMContentLoaded", function () {
    const wrapper = document.querySelector(".global-search");
    const input = document.getElementById("crmGlobalSearch");
    const results = document.getElementById("crmGlobalSearchResults");

    if (!wrapper || !input || !results) {
        return;
    }

    let searchTimer;
    let activeRequest;

    function showMessage(message) {
        results.replaceChildren();
        const status = document.createElement("div");
        status.className = "global-search-message";
        status.textContent = message;
        results.appendChild(status);
        results.hidden = false;
        input.setAttribute("aria-expanded", "true");
    }

    function renderResults(groups) {
        results.replaceChildren();

        const matchingGroups = (groups || []).filter(function (group) {
            return Array.isArray(group.items) && group.items.length > 0;
        });

        if (!matchingGroups.length) {
            showMessage("No results found.");
            return;
        }

        matchingGroups.forEach(function (group) {
            const heading = document.createElement("div");
            heading.className = "global-search-group";
            heading.textContent = group.label;
            results.appendChild(heading);

            group.items.forEach(function (item) {
                const link = document.createElement("a");
                link.className = "global-search-result";
                link.href = item.url;
                link.setAttribute("role", "option");

                const title = document.createElement("strong");
                title.textContent = item.title;
                link.appendChild(title);

                if (item.subtitle) {
                    const subtitle = document.createElement("span");
                    subtitle.textContent = item.subtitle;
                    link.appendChild(subtitle);
                }

                results.appendChild(link);
            });
        });

        results.hidden = false;
        input.setAttribute("aria-expanded", "true");
    }

    input.addEventListener("input", function () {
        const query = input.value.trim();
        window.clearTimeout(searchTimer);

        if (activeRequest) {
            activeRequest.abort();
            activeRequest = null;
        }

        if (query.length < 2) {
            results.hidden = true;
            input.setAttribute("aria-expanded", "false");
            results.replaceChildren();
            return;
        }

        showMessage("Searching...");
        searchTimer = window.setTimeout(function () {
            const controller = new AbortController();
            activeRequest = controller;

            fetch(wrapper.dataset.searchUrl + "?query=" + encodeURIComponent(query), {
                headers: { "Accept": "application/json" },
                signal: controller.signal
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error("Search request failed.");
                    }
                    return response.json();
                })
                .then(function (payload) {
                    if (payload.success !== true) {
                        throw new Error(payload.message || "Search request failed.");
                    }
                    renderResults(payload.data.results);
                })
                .catch(function (error) {
                    if (error.name !== "AbortError") {
                        showMessage("Search is unavailable. Please try again.");
                    }
                });
        }, 250);
    });

    document.addEventListener("click", function (event) {
        if (!wrapper.contains(event.target)) {
            results.hidden = true;
            input.setAttribute("aria-expanded", "false");
        }
    });

    input.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            results.hidden = true;
            input.setAttribute("aria-expanded", "false");
        }
    });
});
