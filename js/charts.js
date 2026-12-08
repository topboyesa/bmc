/* Bumala Miracle Centre: project charts.
   Hand-written SVG, about 6 KB compressed, instead of a charting library (Chart.js alone is ~70 KB).
   The donut, progress bars and table are drawn by the server; this file adds hover details
   and draws the giving-over-time chart at the screen's own width. */
(function () {
    "use strict";
    const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    const SVGNS = "http://www.w3.org/2000/svg";
    const TOTAL_COLOR = "#1c2c45"; // "all projects" running total: the site's ink, not a project colour
    const SURFACE = "#fffdf8";
    const MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];

    const fmtFull = (n) => "KES " + Math.round(n).toLocaleString("en-KE");
    function compact(n) {
        const a = Math.abs(n);
        const trim = (s) => s.replace(/\.0+$/, "").replace(/(\.\d*[1-9])0+$/, "$1");
        if (a >= 1e6) return trim((n / 1e6).toFixed(a >= 1e7 ? 1 : 2)) + "M";
        if (a >= 999950) return "1M";
        if (a >= 1e4) return trim((n / 1e3).toFixed(1)) + "K";
        return Math.round(n).toLocaleString("en-KE");
    }
    function niceTicks(max, count) {
        if (!(max > 0)) return [0, 1000, 2000, 3000];
        const raw = max / count;
        const pow = Math.pow(10, Math.floor(Math.log10(raw)));
        const step = [1, 2, 2.5, 5, 10].map(s => s * pow).find(s => s >= raw);
        const top = Math.ceil(max / step) * step;
        const ticks = [];
        for (let v = 0; v <= top + step / 1000; v += step) ticks.push(Math.round(v));
        return ticks;
    }
    function el(name, attrs, parent) {
        const node = document.createElementNS(SVGNS, name);
        for (const k in attrs) node.setAttribute(k, attrs[k]);
        if (parent) parent.appendChild(node);
        return node;
    }
    function monthLabel(ym, withYear) {
        const [y, m] = ym.split("-").map(Number);
        return MONTHS[m - 1] + (withYear ? " ’" + String(y).slice(2) : "");
    }
    function monthLong(ym) {
        const [y, m] = ym.split("-").map(Number);
        return new Date(y, m - 1, 1).toLocaleDateString("en-KE", { month: "long", year: "numeric" });
    }

    /* ---------- Shared tooltip ---------- */
    function makeTip(host) {
        const tip = document.createElement("div");
        tip.className = "chart-tip";
        tip.setAttribute("aria-hidden", "true");
        host.appendChild(tip);
        return {
            node: tip,
            show(x, y, build) {
                tip.textContent = "";
                build(tip);
                tip.classList.add("show");
                const hostW = host.clientWidth;
                const w = tip.offsetWidth, h = tip.offsetHeight;
                let left = x + 14;
                if (left + w > hostW - 4) left = Math.max(4, x - w - 14);
                tip.style.left = left + "px";
                tip.style.top = Math.max(0, y - h / 2) + "px";
            },
            hide() { tip.classList.remove("show"); }
        };
    }
    function tipHead(tip, text) {
        const d = document.createElement("div"); d.className = "tip-head"; d.textContent = text; tip.appendChild(d);
    }
    function tipRow(tip, color, value, name) {
        const row = document.createElement("div"); row.className = "tip-row";
        const key = document.createElement("span"); key.className = "tip-key"; key.style.background = color;
        const v = document.createElement("span"); v.className = "tip-val"; v.textContent = value;
        const n = document.createElement("span"); n.className = "tip-name"; n.textContent = name;
        row.append(key, v, n); tip.appendChild(row);
    }
    function tipTotal(tip, label, value) {
        const d = document.createElement("div"); d.className = "tip-total";
        const a = document.createElement("span"); a.textContent = label;
        const b = document.createElement("span"); b.textContent = value;
        d.append(a, b); tip.appendChild(d);
    }

    /* ---------- Donut: hover and keyboard details ---------- */
    function setupDonut() {
        const svg = document.querySelector(".donut-svg");
        if (!svg) return;
        const wrap = svg.closest(".donut-layout"); // wide enough for the tooltip
        const legendItems = Array.from(document.querySelectorAll(".donut-legend li"));
        const slices = Array.from(svg.querySelectorAll(".donut-slice"));
        const tip = makeTip(wrap);
        const activate = (slice, evt) => {
            const i = slices.indexOf(slice);
            svg.classList.add("has-focus");
            slices.forEach(s => s.classList.toggle("is-active", s === slice));
            legendItems.forEach((li, idx) => li.classList.toggle("is-active", idx === i));
            const r = wrap.getBoundingClientRect();
            let x, y;
            if (evt && evt.clientX) { x = evt.clientX - r.left; y = evt.clientY - r.top; }
            else { const b = slice.getBoundingClientRect(); x = b.left - r.left + b.width / 2; y = b.top - r.top + b.height / 2; }
            tip.show(x, y, (t) => { tipHead(t, slice.dataset.label); tipRow(t, slice.getAttribute("fill") || slice.getAttribute("stroke"), slice.dataset.value, slice.dataset.share); });
        };
        const clear = () => { svg.classList.remove("has-focus"); slices.forEach(s => s.classList.remove("is-active")); legendItems.forEach(li => li.classList.remove("is-active")); tip.hide(); };
        slices.forEach(s => {
            s.addEventListener("pointermove", (e) => activate(s, e));
            s.addEventListener("focus", () => activate(s));
            s.addEventListener("pointerleave", clear);
            s.addEventListener("blur", clear);
            const title = s.querySelector("title"); // the custom tooltip replaces the browser's own
            if (title) { s.setAttribute("aria-label", title.textContent); title.remove(); }
        });
        legendItems.forEach((li, i) => {
            if (!slices[i]) return;
            li.addEventListener("pointerenter", () => activate(slices[i]));
            li.addEventListener("pointerleave", clear);
        });
    }

    /* ---------- Progress bars grow in once, when first seen ---------- */
    function setupMeters() {
        if (reduceMotion || !("IntersectionObserver" in window)) return;
        const groups = document.querySelectorAll(".viz-progress, .project-progress");
        const io = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) { entry.target.classList.add("in-view"); io.unobserve(entry.target); }
            });
        }, { threshold: 0.3 });
        groups.forEach(g => {
            const r = g.getBoundingClientRect();
            if (r.top < window.innerHeight && r.bottom > 0) return; // already on screen: no animation
            g.classList.add("js-anim");
            io.observe(g);
        });
    }

    /* ---------- Giving over time ---------- */
    function setupTimeChart() {
        const dataEl = document.getElementById("projectsData");
        const host = document.querySelector("[data-time-chart]");
        if (!dataEl || !host) return;
        let data;
        try { data = JSON.parse(dataEl.textContent); } catch (e) { return; }
        const card = host.closest(".viz-card");
        const legend = card.querySelector("[data-time-legend]");
        const sub = card.querySelector("[data-time-sub]");
        const buttons = Array.from(card.querySelectorAll("[data-view]"));
        const n = data.months.length;
        const totals = data.months.map((_, i) => data.series.reduce((s, ser) => s + (ser.values[i] || 0), 0));
        let run = data.before || 0;
        const running = totals.map(v => (run += v));
        let view = "monthly";
        let animateNext = !reduceMotion;
        let active = n - 1;
        const tip = makeTip(host);
        host.tabIndex = 0;

        // Legend: one entry per project (monthly view only)
        function buildLegend() {
            legend.textContent = "";
            const withData = data.series.filter(s => s.values.some(v => v > 0));
            legend.hidden = view !== "monthly" || withData.length < 2;
            withData.forEach(s => {
                const li = document.createElement("li");
                const key = document.createElement("span"); key.className = "key"; key.style.background = s.color;
                const name = document.createElement("span"); name.textContent = s.name;
                li.append(key, name); legend.appendChild(li);
            });
        }

        let geom = null;
        function render() {
            const W = Math.max(280, host.clientWidth);
            const H = W < 520 ? 240 : 280;
            const m = { top: 22, right: view === "total" ? 58 : 10, bottom: 30, left: 48 };
            const iw = W - m.left - m.right, ih = H - m.top - m.bottom;
            const values = view === "monthly" ? totals : running;
            const ticks = niceTicks(Math.max.apply(null, values), H < 260 ? 3 : 4);
            const yMax = ticks[ticks.length - 1] || 1;
            const compactAxis = yMax >= 10000;
            const band = iw / n;
            const x = (i) => m.left + band * i + band / 2;
            const y = (v) => m.top + ih - (v / yMax) * ih;
            geom = { m, iw, ih, band, x, y, H, W };

            const svg = el("svg", { viewBox: `0 0 ${W} ${H}`, width: W, height: H, "aria-hidden": "true" });
            ticks.forEach((t, i) => {
                el("line", { x1: m.left, x2: W - m.right, y1: y(t), y2: y(t), class: i === 0 ? "base-line" : "grid-line" }, svg);
                const label = el("text", { x: m.left - 8, y: y(t) + 4, "text-anchor": "end", class: "tick" }, svg);
                label.textContent = compactAxis ? compact(t) : t.toLocaleString("en-KE");
            });
            const every = Math.max(1, Math.ceil(n / Math.floor(iw / 46)));
            data.months.forEach((ym, i) => {
                if ((n - 1 - i) % every !== 0) return; // always label the latest month
                const t = el("text", { x: x(i), y: H - 8, "text-anchor": "middle", class: "tick" }, svg);
                t.textContent = monthLabel(ym, i === 0 || ym.endsWith("-01") || (i - every < 0));
            });

            const hover = el("rect", { class: "col-hover", x: 0, y: m.top, width: band, height: ih, opacity: 0 }, svg);
            const cross = el("line", { class: "crosshair", x1: 0, x2: 0, y1: m.top, y2: m.top + ih, opacity: 0 }, svg);
            geom.hover = hover; geom.cross = cross;

            if (view === "monthly") drawColumns(svg, values, yMax);
            else drawRunning(svg);

            const hit = el("rect", { class: "hit", x: m.left, y: m.top, width: iw, height: ih }, svg);
            hit.addEventListener("pointermove", (e) => {
                const r = svg.getBoundingClientRect();
                const px = (e.clientX - r.left) * (W / r.width);
                active = Math.max(0, Math.min(n - 1, Math.floor((px - m.left) / band)));
                showActive();
            });
            hit.addEventListener("pointerleave", hideActive);

            host.querySelectorAll("svg").forEach(s => s.remove());
            host.insertBefore(svg, tip.node);
            animateNext = false;
        }

        function drawColumns(svg, values, yMax) {
            const { band, x, y, m, ih } = geom;
            const barW = Math.max(6, Math.min(24, band * 0.6));
            const maxIdx = values.indexOf(Math.max.apply(null, values));
            data.months.forEach((ym, i) => {
                const g = el("g", { class: "col" }, svg);
                if (animateNext) {
                    g.style.transformBox = "fill-box";
                    g.style.transformOrigin = "50% 100%";
                    g.animate([{ transform: "scaleY(0)" }, { transform: "scaleY(1)" }], { duration: 650, delay: 40 * i, easing: "cubic-bezier(.2,.7,.2,1)", fill: "backwards" });
                }
                let base = 0;
                const segs = data.series.filter(s => (s.values[i] || 0) > 0);
                segs.forEach((s, k) => {
                    const v = s.values[i];
                    const yTop = y(base + v);
                    const yBottom = y(base) - (k > 0 ? 2 : 0); // 2px surface gap between stacked segments
                    base += v;
                    const h = yBottom - yTop;
                    if (h < 1) return; // too small to see; still in the tooltip and the table
                    const left = x(i) - barW / 2;
                    if (k === segs.length - 1) {
                        const r = Math.min(4, h, barW / 2); // rounded top, square at the baseline
                        el("path", { fill: s.color, d: `M${left},${yBottom} V${yTop + r} Q${left},${yTop} ${left + r},${yTop} H${left + barW - r} Q${left + barW},${yTop} ${left + barW},${yTop + r} V${yBottom} Z` }, g);
                    } else {
                        el("rect", { fill: s.color, x: left, y: yTop, width: barW, height: h }, g);
                    }
                });
                if (i === maxIdx && values[i] > 0) {
                    const lbl = el("text", { x: x(i), y: y(values[i]) - 7, "text-anchor": "middle", class: "end-label" }, svg);
                    lbl.textContent = compact(values[i]);
                }
            });
        }

        function drawRunning(svg) {
            const { x, y, m, ih } = geom;
            const pts = running.map((v, i) => [x(i), y(v)]);
            const line = pts.map((p, i) => (i ? "L" : "M") + p[0].toFixed(1) + "," + p[1].toFixed(1)).join(" ");
            const area = line + ` L${pts[pts.length - 1][0].toFixed(1)},${m.top + ih} L${pts[0][0].toFixed(1)},${m.top + ih} Z`;
            el("path", { d: area, fill: TOTAL_COLOR, "fill-opacity": 0.1 }, svg);
            const path = el("path", { d: line, fill: "none", stroke: TOTAL_COLOR, "stroke-width": 2, "stroke-linejoin": "round", "stroke-linecap": "round" }, svg);
            if (animateNext && path.getTotalLength) {
                const len = path.getTotalLength();
                path.style.strokeDasharray = len;
                path.animate([{ strokeDashoffset: len }, { strokeDashoffset: 0 }], { duration: 900, easing: "cubic-bezier(.2,.7,.2,1)" });
            }
            const last = pts[pts.length - 1];
            el("circle", { cx: last[0], cy: last[1], r: 4.5, fill: TOTAL_COLOR, stroke: SURFACE, "stroke-width": 2 }, svg);
            const lbl = el("text", { x: last[0] + 9, y: last[1] + 4, class: "end-label" }, svg);
            lbl.textContent = compact(running[running.length - 1]);
            geom.dot = el("circle", { r: 4.5, fill: TOTAL_COLOR, stroke: SURFACE, "stroke-width": 2, opacity: 0 }, svg);
        }

        function showActive() {
            const { x, y, band, hover, cross, m } = geom;
            const i = active, ym = data.months[i];
            const svg = host.querySelector("svg");
            const scale = svg.getBoundingClientRect().width / geom.W;
            if (view === "monthly") {
                hover.setAttribute("x", x(i) - band / 2);
                hover.setAttribute("opacity", 1);
                tip.show(x(i) * scale, (m.top + geom.ih / 2) * scale, (t) => {
                    tipHead(t, monthLong(ym));
                    const rows = data.series.filter(s => (s.values[i] || 0) > 0);
                    if (!rows.length) tipRow(t, "#cfc5b2", "KES 0", "No project giving recorded");
                    rows.slice().reverse().forEach(s => tipRow(t, s.color, fmtFull(s.values[i]), s.name));
                    if (rows.length > 1) tipTotal(t, "Total", fmtFull(totals[i]));
                });
            } else {
                cross.setAttribute("x1", x(i)); cross.setAttribute("x2", x(i)); cross.setAttribute("opacity", 1);
                if (geom.dot) { geom.dot.setAttribute("cx", x(i)); geom.dot.setAttribute("cy", y(running[i])); geom.dot.setAttribute("opacity", 1); }
                tip.show(x(i) * scale, y(running[i]) * scale, (t) => {
                    tipHead(t, "By the end of " + monthLong(ym));
                    tipRow(t, TOTAL_COLOR, fmtFull(running[i]), "raised in total");
                    tipTotal(t, "Given that month", fmtFull(totals[i]));
                });
            }
        }
        function hideActive() {
            if (!geom) return;
            geom.hover.setAttribute("opacity", 0);
            geom.cross.setAttribute("opacity", 0);
            if (geom.dot) geom.dot.setAttribute("opacity", 0);
            tip.hide();
        }

        host.addEventListener("focus", () => { active = n - 1; showActive(); });
        host.addEventListener("blur", hideActive);
        host.addEventListener("keydown", (e) => {
            if (e.key !== "ArrowLeft" && e.key !== "ArrowRight") return;
            e.preventDefault();
            active = Math.max(0, Math.min(n - 1, active + (e.key === "ArrowRight" ? 1 : -1)));
            showActive();
        });

        buttons.forEach(b => b.addEventListener("click", () => {
            if (b.dataset.view === view) return;
            view = b.dataset.view;
            buttons.forEach(x => x.setAttribute("aria-pressed", String(x === b)));
            sub.textContent = view === "monthly"
                ? "Given each month to all projects, last 12 months"
                : "Running total raised for all projects";
            host.setAttribute("aria-label", view === "monthly"
                ? "Project giving per month for the last 12 months. The same figures are in the table below."
                : "Running total raised for all projects over the last 12 months. The same figures are in the table below.");
            hideActive();
            animateNext = !reduceMotion;
            buildLegend();
            render();
        }));

        buildLegend();
        // Draw when the chart first comes near the screen, then follow the card's width.
        const start = () => {
            render();
            if ("ResizeObserver" in window) {
                let lastW = host.clientWidth, t = null;
                new ResizeObserver(() => {
                    if (Math.abs(host.clientWidth - lastW) < 2) return;
                    lastW = host.clientWidth;
                    clearTimeout(t);
                    t = setTimeout(() => { hideActive(); render(); }, 120);
                }).observe(host);
            }
        };
        if ("IntersectionObserver" in window) {
            const io = new IntersectionObserver((entries) => {
                if (entries.some(en => en.isIntersecting)) { io.disconnect(); start(); }
            }, { rootMargin: "120px" });
            io.observe(host);
        } else {
            start();
        }
    }

    function init() { setupDonut(); setupMeters(); setupTimeChart(); }
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init); else init();
})();
