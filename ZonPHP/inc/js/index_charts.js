function docReady(fn) {
    if (document.readyState === "complete" || document.readyState === "interactive") {
        setTimeout(fn, 1);
    } else {
        document.addEventListener("DOMContentLoaded", fn);
    }
}

function isSafeHttpUrl(url) {
    if (typeof url !== "string") {
        return false;
    }
    const trimmed = url.trim();
    return /^https?:\/\/[^\s<>"'`]+$/i.test(trimmed);
}

/**
 * Safely render simple config text that may include <br> tags or http(s) <a> links
 * without ever using innerHTML.
 */
function appendSafeFormattedText(parent, rawText) {
    if (rawText == null) {
        return;
    }
    const str = String(rawText);
    const tokenRegex = /<br\s*\/?>|<a\s+[^>]*href\s*=\s*(?:"(https?:\/\/[^"]+)"|'(https?:\/\/[^']+)')[^>]*>([\s\S]*?)<\/a>/gi;
    let lastIndex = 0;
    let match;

    while ((match = tokenRegex.exec(str)) !== null) {
        if (match.index > lastIndex) {
            parent.appendChild(document.createTextNode(str.slice(lastIndex, match.index)));
        }
        if (match[0].toLowerCase().startsWith("<br")) {
            parent.appendChild(document.createElement("br"));
        } else {
            const href = match[1] || match[2] || "";
            const label = match[3] || href;
            if (isSafeHttpUrl(href)) {
                const a = document.createElement("a");
                a.href = href;
                a.target = "_blank";
                a.rel = "noopener noreferrer";
                a.textContent = label;
                parent.appendChild(a);
            } else {
                parent.appendChild(document.createTextNode(label));
            }
        }
        lastIndex = tokenRegex.lastIndex;
    }

    if (lastIndex < str.length) {
        parent.appendChild(document.createTextNode(str.slice(lastIndex)));
    }
}

function showModalImage(myid) {
    const img = document.getElementById(myid);
    const modalImg = document.getElementById("modal-image");
    const captionText = document.getElementById("caption");
    const modal = document.getElementById("myModal");
    if (!img || !modalImg || !captionText || !modal) {
        return;
    }

    modal.style.display = "block";
    modalImg.src = img.src;
    modalImg.alt = img.alt || "";
    captionText.textContent = img.alt || "";

    const closeModal = function () {
        modal.style.display = "none";
        document.removeEventListener("keydown", onKeyDown);
    };
    const onKeyDown = function (e) {
        if (e.key === "Escape") {
            closeModal();
        }
    };
    modal.onclick = closeModal;
    document.addEventListener("keydown", onKeyDown);
}

function load_charts() {
    const gridEl = document.querySelector(".grid");
    if (!gridEl) {
        return;
    }

    const headerclass = "jqx-window-header jqx-window-header-index-zonphp jqx-widget-header jqx-widget-header-zonphp jqx-disableselect jqx-disableselect-zonphp";

    function createCard(options) {
        const item = document.createElement("div");
        item.className = "item";
        item.setAttribute("data-id", options.id);

        const card = document.createElement("div");
        card.className = "item-content card";
        if (theme && theme["color_chartbackground"]) {
            card.style.backgroundColor = theme["color_chartbackground"];
        }

        const header = document.createElement("div");
        header.id = options.headerId || ("chart_header_" + options.id);
        header.className = headerclass;
        header.textContent = options.title || "";

        if (options.href) {
            const headerLink = document.createElement("a");
            headerLink.className = "card-header-link";
            headerLink.href = options.href;
            headerLink.appendChild(header);
            card.appendChild(headerLink);
        } else {
            card.appendChild(header);
        }

        const body = document.createElement("div");
        body.id = options.id;
        body.className = options.bodyClass || "card-body-wrap";
        card.appendChild(body);

        item.appendChild(card);
        gridEl.appendChild(item);

        return body;
    }

    function loadChartCard(options) {
        const body = createCard({
            id: options.id,
            headerId: options.headerId,
            title: options.title,
            href: options.href,
            bodyClass: "card-body-wrap"
        });

        $.ajax({
            url: options.url,
            type: "post",
            data: {"action": "indexpage"},
            cache: false,
            success: function (chartHtml) {
                $(body).append(chartHtml);
            }
        });
    }

    function addDay() {
        loadChartCard({
            id: "id_Day",
            headerId: "chart_header_day",
            title: daytext + " - " + chartdatestring,
            href: "./pages/day.php",
            url: "charts/day_chart.php"
        });
    }

    function addMonth() {
        loadChartCard({
            id: "id_Month",
            headerId: "chart_header_month",
            title: txt["chart_month_view"] + " - " + chartmonthstring + " " + chartyearstring,
            href: "./pages/month.php",
            url: "charts/month_chart.php"
        });
    }

    function addYear() {
        loadChartCard({
            id: "id_Year",
            headerId: "chart_header_year",
            title: txt["chart_year_view"] + " - " + chartyearstring,
            href: "./pages/year.php",
            url: "charts/year_chart.php"
        });
    }

    function addAllYears() {
        loadChartCard({
            id: "id_AllYears",
            headerId: "chart_header_allYears",
            title: txt["chart_years_view"],
            href: "./pages/years.php",
            url: "charts/years_chart.php"
        });
    }

    function addCumulative() {
        loadChartCard({
            id: "id_Cumulative",
            headerId: "chart_header_cumulative",
            title: txt["chart_years_cumulative_view"],
            href: "./pages/years_cumulative.php",
            url: "charts/years_cumulative_chart.php"
        });
    }

    function addLastYears() {
        loadChartCard({
            id: "id_LastYears",
            headerId: "chart_header_lastYears",
            title: txt["chart_months_view"],
            href: "./pages/months.php",
            url: "charts/months_chart.php"
        });
    }

    function addBest() {
        loadChartCard({
            id: "id_Best",
            headerId: "chart_header_best",
            title: txt["ranking"],
            href: "./pages/ranking.php",
            url: "charts/ranking_chart.php"
        });
    }

    function appendLabeledLine(container, label, value) {
        const line = document.createElement("div");
        line.className = "card-info-line";
        line.textContent = label + " : " + (value != null ? value : "");
        container.appendChild(line);
    }

    function addFarm() {
        const body = createCard({
            id: "id_farm",
            headerId: "chart_header_farm",
            title: txt["card_farm_information"],
            bodyClass: "card-body-wrap card-info-body"
        });

        const container = document.createElement("div");
        container.className = "chart-container";

        const heading = document.createElement("h1");
        heading.textContent = farm["name"] || "";
        container.appendChild(heading);

        appendLabeledLine(container, txt["website"], farm["website"]);
        appendLabeledLine(container, txt["location"], farm["location"]);
        appendLabeledLine(container, txt["startdate"], farm["installationDate"]);
        appendLabeledLine(container, txt["capacity"], farm["totalCapacity"]);
        appendLabeledLine(container, txt["importer"], farm["importer"]);

        const farmPlants = farm["plants"] || {};
        const plantKeys = Object.keys(farmPlants);
        if (plantKeys.length > 0) {
            container.appendChild(document.createElement("hr"));
            plantKeys.forEach(function (key, idx) {
                appendLabeledLine(container, txt["plant"], key);
                appendLabeledLine(container, txt["startdate"], farmPlants[key]["installationDate"]);
                appendLabeledLine(container, txt["capacity"], farmPlants[key]["capacity"]);
                if (idx < plantKeys.length - 1) {
                    container.appendChild(document.createElement("hr"));
                }
            });
        }

        body.appendChild(container);
    }

    function addPlants() {
        const farmPlants = farm["plants"] || {};
        for (const key in farmPlants) {
            if (!Object.prototype.hasOwnProperty.call(farmPlants, key)) {
                continue;
            }
            const body = createCard({
                id: "id_plant_" + key,
                headerId: "chart_header_plant_" + key,
                title: txt["plant"] + " - " + key,
                bodyClass: "card-body-wrap card-info-body"
            });

            const container = document.createElement("div");
            container.className = "chart-container";
            appendSafeFormattedText(container, farmPlants[key]["description"] || "");
            body.appendChild(container);
        }
    }

    function addImages() {
        for (const key in images) {
            if (!Object.prototype.hasOwnProperty.call(images, key)) {
                continue;
            }
            const imgCfg = images[key];
            const rawUri = String(imgCfg["uri"] || "").trim();
            let uri = "";
            if (isSafeHttpUrl(rawUri)) {
                uri = rawUri;
            } else if (rawUri && !rawUri.includes("..") && !rawUri.includes(":")) {
                uri = "./images/" + rawUri.replace(/^\/+/, "");
            }

            const imgId = "id_image_" + key;
            const body = createCard({
                id: "chart_" + imgId,
                headerId: "chart_header_" + imgId,
                title: imgCfg["title"] || "",
                bodyClass: "card-body-wrap card-info-body card-image-body"
            });

            const container = document.createElement("div");
            container.className = "chart-container card-image-container";

            if (imgCfg["description"]) {
                const desc = document.createElement("p");
                desc.className = "card-image-desc";
                appendSafeFormattedText(desc, imgCfg["description"]);
                container.appendChild(desc);
            }

            const imgWrap = document.createElement("div");
            imgWrap.className = "card-image-wrap";

            const allowedScales = ["ratio", "full", "stretch", "none"];
            const scaleMode = allowedScales.includes(imgCfg["scale"]) ? imgCfg["scale"] : "ratio";

            const imgEl = document.createElement("img");
            imgEl.className = "index-image scale-" + scaleMode;
            imgEl.id = imgId;
            imgEl.src = uri;
            imgEl.alt = imgCfg["title"] || "";

            const rawLink = String(imgCfg["link"] || "").trim();
            if (isSafeHttpUrl(rawLink)) {
                const linkEl = document.createElement("a");
                linkEl.className = "card-image-link";
                linkEl.href = rawLink;
                if (imgCfg["newtab"]) {
                    linkEl.target = "_blank";
                    linkEl.rel = "noopener noreferrer";
                }
                linkEl.appendChild(imgEl);
                imgWrap.appendChild(linkEl);
            } else {
                imgEl.addEventListener("click", function () {
                    showModalImage(imgId);
                });
                imgWrap.appendChild(imgEl);
            }

            container.appendChild(imgWrap);
            body.appendChild(container);
        }
    }

    function loadCard(name) {
        switch (String(name || "").toUpperCase()) {
            case "DAY":
                addDay();
                break;
            case "MONTH":
                addMonth();
                break;
            case "YEAR":
                addYear();
                break;
            case "ALLYEARS":
                addAllYears();
                break;
            case "CUMULATIVE":
                addCumulative();
                break;
            case "YEARPERMONTH":
                addLastYears();
                break;
            case "FARM":
                addFarm();
                break;
            case "PLANTS":
                addPlants();
                break;
            case "IMAGES":
                addImages();
                break;
            case "TOP":
                addBest();
                break;
            default:
                break;
        }
    }

    cardlayout.forEach(loadCard);
}
