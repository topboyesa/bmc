/* Bumala Miracle Centre: admin tools.
   Loaded only for signed-in admins (visitors never download this file). */
(function () {
    "use strict";
    const CFG = window.BMC_ADMIN || {};
    const API = CFG.api || "api/";
    const PERMS = CFG.perms || [];
    const can = (p) => PERMS.indexOf(p) !== -1;
    const MAX_MB = CFG.maxUploadMb || 10;
    const SITE = window.BMCSite || {};

    /* =====================================================================
       Small helpers
       ===================================================================== */
    function h(tag, attrs, ...kids) {
        const node = document.createElement(tag);
        if (attrs) {
            for (const k in attrs) {
                const v = attrs[k];
                if (v === null || v === undefined || v === false) continue;
                if (k === "class") node.className = v;
                else if (k === "text") node.textContent = v;
                else if (k === "html") node.innerHTML = v; // only ever used with our own static markup
                else if (k.startsWith("on") && typeof v === "function") node.addEventListener(k.slice(2), v);
                else if (v === true) node.setAttribute(k, "");
                else node.setAttribute(k, v);
            }
        }
        kids.flat().forEach(kid => {
            if (kid === null || kid === undefined || kid === false) return;
            node.appendChild(typeof kid === "string" ? document.createTextNode(kid) : kid);
        });
        return node;
    }
    const ICONS = {
        close: '<path d="M6 6l12 12M18 6L6 18"/>',
        plus: '<path d="M12 5v14M5 12h14"/>',
        trash: '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
        up: '<path d="M6 15l6-6 6 6"/>',
        down: '<path d="M6 9l6 6 6-6"/>',
        grip: '<circle cx="9" cy="6" r="1.2"/><circle cx="15" cy="6" r="1.2"/><circle cx="9" cy="12" r="1.2"/><circle cx="15" cy="12" r="1.2"/><circle cx="9" cy="18" r="1.2"/><circle cx="15" cy="18" r="1.2"/>',
        upload: '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>',
        check: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        copy: '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/>'
    };
    function icon(name, cls) {
        const span = document.createElement("span");
        span.innerHTML = '<svg class="' + (cls || "icon") + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONS[name] || "") + "</svg>";
        return span.firstChild;
    }
    const kes = (n) => "KES " + Math.round(Number(n) || 0).toLocaleString("en-KE");
    const today = () => {
        const d = new Date();
        return d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
    };

    /* ---------- API ---------- */
    class ApiError extends Error {}
    function api(path, opts) {
        opts = opts || {};
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            xhr.open(opts.method || (opts.body ? "POST" : "GET"), API + path);
            xhr.setRequestHeader("X-CSRF-Token", CFG.csrf || "");
            xhr.setRequestHeader("Accept", "application/json");
            let body = opts.body || null;
            if (body && !(body instanceof FormData)) {
                xhr.setRequestHeader("Content-Type", "application/json");
                body = JSON.stringify(body);
            }
            if (opts.onProgress && xhr.upload) {
                xhr.upload.addEventListener("progress", (e) => { if (e.lengthComputable) opts.onProgress(e.loaded / e.total); });
            }
            xhr.onload = () => {
                let data = null;
                try { data = JSON.parse(xhr.responseText); } catch (e) { /* not JSON */ }
                if (xhr.status === 401) {
                    location.href = (CFG.api || "api/").replace(/api\/$/, "") + "admin/login.php?expired=1&next=" + encodeURIComponent(location.pathname + location.hash);
                    return reject(new ApiError("Your session has ended."));
                }
                if (data && data.ok) return resolve(data);
                if (xhr.status === 413) return reject(new ApiError("That photo is bigger than the server allows."));
                reject(new ApiError((data && data.error) || "The server had a problem (" + xhr.status + "). Please try again."));
            };
            xhr.onerror = () => reject(new ApiError("Couldn’t reach the server. Check the internet connection and try again."));
            xhr.send(body);
        });
    }

    /* ---------- Toasts (and messages that survive a reload) ---------- */
    let toastWrap = null;
    function toast(message, kind) {
        if (!toastWrap) {
            toastWrap = h("div", { class: "toast-wrap", role: "status", "aria-live": "polite" });
            document.body.appendChild(toastWrap);
        }
        const t = h("div", { class: "toast" + (kind ? " toast-" + kind : "") }, kind === "error" ? null : icon("check"), h("span", { text: message }));
        toastWrap.appendChild(t);
        setTimeout(() => t.classList.add("out"), kind === "error" ? 6500 : 3800);
        setTimeout(() => t.remove(), kind === "error" ? 7000 : 4300);
    }
    function flash(message) { try { sessionStorage.setItem("bmc_flash", message); } catch (e) { /* ignore */ } }
    function reloadTo(hash, message) {
        if (message) flash(message);
        if (hash) {
            const url = location.pathname + location.search.replace(/([?&])signed_in=1&?/, "$1").replace(/[?&]$/, "") + "#" + hash;
            history.replaceState(null, "", url);
        }
        location.reload();
    }
    try {
        const pending = sessionStorage.getItem("bmc_flash");
        if (pending) { sessionStorage.removeItem("bmc_flash"); setTimeout(() => toast(pending), 300); }
    } catch (e) { /* ignore */ }

    /* ---------- Dialogs ---------- */
    function modal(opts) {
        const dialog = h("dialog", { class: "admin-dialog" + (opts.size ? " admin-dialog-" + opts.size : ""), "aria-labelledby": "adTitle" });
        const closeBtn = h("button", { type: "button", class: "ad-close", "aria-label": "Close" }, icon("close"));
        const head = h("header", { class: "ad-head" }, h("div", null, h("h2", { id: "adTitle", text: opts.title }), opts.subtitle ? h("p", { text: opts.subtitle }) : null), opts.headExtra || null, closeBtn);
        const body = h("div", { class: "ad-body" });
        const errorBox = h("p", { class: "ad-error", role: "alert", hidden: true });
        const foot = h("footer", { class: "ad-foot" });
        const form = h("form", { class: "ad-form", novalidate: true }, head, body, errorBox, foot);
        dialog.appendChild(form);
        document.body.appendChild(dialog);
        if (opts.body) body.appendChild(opts.body);
        const ctl = {
            dialog, body, foot, form,
            error(msg) { errorBox.textContent = msg; errorBox.hidden = !msg; if (msg) errorBox.scrollIntoView({ block: "nearest" }); },
            close() { if (dialog.open) dialog.close(); },
            busy(btn, on, label) {
                if (!btn) return;
                if (on) { btn.dataset.label = btn.textContent; btn.disabled = true; btn.textContent = label || "Saving…"; }
                else { btn.disabled = false; if (btn.dataset.label) btn.textContent = btn.dataset.label; }
            }
        };
        (opts.actions || []).forEach(a => {
            const b = h("button", { type: a.submit ? "submit" : "button", class: a.class || "btn-ghost" }, a.icon ? icon(a.icon) : null, a.label);
            if (a.onClick) b.addEventListener("click", () => a.onClick(ctl, b));
            if (a.left) b.classList.add("ad-left");
            foot.appendChild(b);
            if (a.submit) ctl.submitBtn = b;
        });
        form.addEventListener("submit", (e) => {
            e.preventDefault();
            if (opts.onSubmit) opts.onSubmit(ctl, ctl.submitBtn);
        });
        closeBtn.addEventListener("click", () => ctl.close());
        dialog.addEventListener("click", (e) => {
            if (e.target !== dialog) return;
            const r = form.getBoundingClientRect();
            if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) ctl.close();
        });
        dialog.addEventListener("close", () => { if (opts.onClose) opts.onClose(ctl); dialog.remove(); });
        dialog.showModal();
        const first = body.querySelector("input:not([type=hidden]):not([type=file]), textarea, select");
        if (first && !opts.noAutofocus) setTimeout(() => first.focus(), 50);
        return ctl;
    }

    function confirmBox(message, opts) {
        opts = opts || {};
        return new Promise(resolve => {
            let answered = false;
            const m = modal({
                title: opts.title || "Are you sure?",
                size: "sm",
                body: h("p", { class: "ad-confirm-text", text: message }),
                noAutofocus: true,
                actions: [
                    { label: "Cancel", class: "btn-ghost", onClick: (a) => a.close() },
                    { label: opts.confirmLabel || "Yes, continue", class: opts.danger ? "btn-danger" : "btn-ink", submit: true }
                ],
                onSubmit: (a) => { answered = true; a.close(); resolve(true); },
                onClose: () => { if (!answered) resolve(false); }
            });
            setTimeout(() => m.submitBtn && m.submitBtn.focus(), 60);
        });
    }

    function field(label, input, hint) {
        return h("label", { class: "ad-field" }, h("span", { class: "ad-label", text: label }), input, hint ? h("small", { text: hint }) : null);
    }
    function formValues(form) {
        const out = {};
        new FormData(form).forEach((v, k) => { if (typeof v === "string") out[k] = v; });
        return out;
    }

    /* =====================================================================
       Photos: shrink in the browser, then upload
       ===================================================================== */
    // A 4-8 MB phone photo becomes roughly 300-600 KB before it leaves the phone,
    // which makes uploading on mobile data much faster. The server makes the final sizes.
    async function shrinkImage(file) {
        const MAX_SIDE = 2000;
        if (!window.createImageBitmap || !/^image\//.test(file.type)) return file;
        try {
            const bmp = await createImageBitmap(file, { imageOrientation: "from-image" });
            const scale = Math.min(1, MAX_SIDE / Math.max(bmp.width, bmp.height));
            if (scale === 1 && file.size < 1.5 * 1024 * 1024 && /jpe?g|webp/.test(file.type)) { bmp.close && bmp.close(); return file; }
            const w = Math.round(bmp.width * scale), hgt = Math.round(bmp.height * scale);
            const canvas = document.createElement("canvas");
            canvas.width = w; canvas.height = hgt;
            const ctx = canvas.getContext("2d");
            const keepPng = file.type === "image/png" && file.size < 3 * 1024 * 1024; // posters and graphics
            if (!keepPng) { ctx.fillStyle = "#ffffff"; ctx.fillRect(0, 0, w, hgt); }
            ctx.drawImage(bmp, 0, 0, w, hgt);
            bmp.close && bmp.close();
            const type = keepPng ? "image/png" : "image/jpeg";
            const blob = await new Promise(res => canvas.toBlob(res, type, 0.86));
            if (!blob) return file;
            const name = file.name.replace(/\.[^.]+$/, "") + (keepPng ? ".png" : ".jpg");
            return new File([blob], name, { type });
        } catch (e) {
            return file; // e.g. a format the browser can't open; the server will check it
        }
    }

    function galleryFromEl(el) {
        return {
            id: parseInt(el.dataset.galleryId, 10),
            title: el.dataset.galleryTitle || "this area",
            kind: el.dataset.galleryKind || "gallery"
        };
    }

    /** Finds the carousel showing a gallery (hero, gatherings, ministries). */
    function carouselFor(galleryId) {
        return document.querySelector('[data-carousel][data-gallery="' + galleryId + '"]');
    }

    function uploadDialog(gallery, initialFiles) {
        const single = gallery.kind === "poster";
        const items = [];
        const input = h("input", { type: "file", accept: "image/jpeg,image/png,image/webp,image/*", multiple: !single, class: "sr-only", id: "adFile" });
        const tiles = h("div", { class: "up-tiles" });
        const drop = h("label", { class: "up-drop", for: "adFile" },
            icon("upload", "icon icon-lg"),
            h("strong", { text: single ? "Choose the new poster" : "Drag photos here, or choose from your device" }),
            h("span", { text: "JPG, PNG or WebP. Large phone photos are shrunk before uploading." }),
            input);
        const body = h("div", { class: "up-body" }, drop, tiles);
        let uploading = false, added = 0, failed = 0;

        const m = modal({
            title: single ? "Replace the M-Pesa poster" : "Add photos to " + gallery.title,
            subtitle: gallery.kind === "hero" ? "Banner photos sit behind the welcome text, darkened, so faces stay readable." : null,
            size: "md",
            body,
            noAutofocus: true,
            actions: [
                { label: "Cancel", class: "btn-ghost", onClick: (a) => { if (!uploading) a.close(); } },
                { label: "Upload", class: "btn-gold", submit: true }
            ],
            onSubmit: start,
            onClose: () => {
                items.forEach(it => URL.revokeObjectURL(it.preview));
                if (added) afterUpload();
            }
        });
        updateButton();

        function addFiles(list) {
            const files = Array.from(list).filter(f => /^image\//.test(f.type) || /\.(jpe?g|png|webp|heic)$/i.test(f.name));
            if (!files.length) { m.error("Those files aren’t photos. Choose JPG, PNG or WebP images."); return; }
            m.error("");
            if (single) { items.splice(0).forEach(it => it.tile.remove()); files.length = 1; }
            files.forEach(file => {
                const it = { file, preview: URL.createObjectURL(file), state: "ready" };
                const alt = h("input", { type: "text", maxlength: "255", placeholder: "Describe the photo (optional)", "aria-label": "Description for " + file.name });
                const bar = h("span", { class: "up-bar" }, h("span"));
                const status = h("span", { class: "up-status" });
                const remove = h("button", { type: "button", class: "up-remove", "aria-label": "Remove " + file.name }, icon("close"));
                it.tile = h("div", { class: "up-tile" }, h("div", { class: "up-thumb" }, h("img", { src: it.preview, alt: "" }), bar, status), alt, remove);
                it.alt = alt; it.bar = bar.firstChild; it.status = status;
                remove.addEventListener("click", () => {
                    if (uploading) return;
                    URL.revokeObjectURL(it.preview);
                    items.splice(items.indexOf(it), 1);
                    it.tile.remove();
                    updateButton();
                });
                items.push(it);
                tiles.appendChild(it.tile);
            });
            updateButton();
        }
        function updateButton() {
            const ready = items.filter(i => i.state === "ready").length;
            if (!m.submitBtn) return;
            m.submitBtn.disabled = ready === 0 || uploading;
            m.submitBtn.textContent = ready ? (single ? "Upload poster" : "Upload " + ready + (ready === 1 ? " photo" : " photos")) : "Upload";
            drop.classList.toggle("compact", items.length > 0);
        }
        input.addEventListener("change", () => { addFiles(input.files); input.value = ""; });
        ["dragenter", "dragover"].forEach(ev => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.add("over"); }));
        ["dragleave", "drop"].forEach(ev => drop.addEventListener(ev, () => drop.classList.remove("over")));
        drop.addEventListener("drop", (e) => { e.preventDefault(); if (e.dataTransfer && e.dataTransfer.files.length) addFiles(e.dataTransfer.files); });
        if (initialFiles && initialFiles.length) addFiles(initialFiles);

        async function uploadOne(it) {
            it.state = "busy";
            it.tile.classList.add("busy");
            it.status.textContent = "Preparing…";
            const file = await shrinkImage(it.file);
            if (file.size > MAX_MB * 1024 * 1024) throw new ApiError("Over " + MAX_MB + " MB even after shrinking.");
            const fd = new FormData();
            fd.append("gallery_id", String(gallery.id));
            fd.append("alt", it.alt.value.trim());
            fd.append("photo", file, file.name);
            it.status.textContent = "Uploading…";
            const res = await api("images.php?action=upload", { body: fd, onProgress: (p) => { it.bar.style.width = Math.round(p * 100) + "%"; } });
            it.state = "done";
            it.tile.classList.remove("busy");
            it.tile.classList.add("done");
            it.status.textContent = "Added";
            it.result = res.image;
            insertPhoto(gallery, res.image);
            added++;
        }

        async function start(a) {
            const queue = items.filter(i => i.state === "ready" || i.state === "error");
            if (!queue.length) return;
            uploading = true;
            m.error("");
            updateButton();
            let next = 0;
            const worker = async () => {
                while (next < queue.length) {
                    const it = queue[next++];
                    try { await uploadOne(it); }
                    catch (err) {
                        it.state = "error"; failed++;
                        it.tile.classList.remove("busy"); it.tile.classList.add("error");
                        it.status.textContent = err.message || "Failed";
                    }
                }
            };
            await Promise.all([worker(), worker()]); // two at a time
            await keepSelectionOrder(queue);
            uploading = false;
            const errors = items.filter(i => i.state === "error").length;
            if (errors) {
                m.error(errors + (errors === 1 ? " photo" : " photos") + " didn’t upload. Fix or remove them and press Upload again.");
                items.filter(i => i.state === "error").forEach(i => { i.state = "ready"; });
                updateButton();
            } else {
                a.close();
            }
        }

        // Two uploads run side by side, so they can finish out of order. Put them back in the
        // order they were chosen, after the photos that were already there.
        async function keepSelectionOrder(queue) {
            const done = queue.filter(i => i.state === "done" && i.result);
            if (done.length < 2 || single) return;
            const root = carouselFor(gallery.id);
            const newIds = done.map(i => i.result.id);
            let existing = [];
            if (root) existing = Array.from(root.querySelectorAll(".carousel-slide")).map(s => parseInt(s.dataset.imageId, 10)).filter(id => newIds.indexOf(id) === -1);
            else {
                try { existing = (await api("images.php?action=list&gallery_id=" + gallery.id)).images.map(x => x.id).filter(id => newIds.indexOf(id) === -1); } catch (e) { return; }
            }
            const ids = existing.concat(newIds);
            try {
                await api("images.php?action=reorder", { body: { gallery_id: gallery.id, ids } });
                if (root) {
                    const track = root.querySelector(".carousel-track");
                    ids.forEach(id => { const s = track.querySelector('.carousel-slide[data-image-id="' + id + '"]'); if (s) track.appendChild(s); });
                    if (root._carousel) root._carousel.refresh(existing.length);
                }
            } catch (e) { /* order is cosmetic; ignore */ }
        }

        function afterUpload() {
            const word = added === 1 ? "1 photo" : added + " photos";
            if (gallery.kind === "project" || gallery.kind === "poster" || !carouselFor(gallery.id)) {
                reloadTo(gallery.kind === "project" ? "projects" : (gallery.kind === "poster" ? "giving" : null),
                    gallery.kind === "poster" ? "Poster replaced." : word + " added to " + gallery.title + ".");
                return;
            }
            toast(word + " added to " + gallery.title + ".");
        }
        return m;
    }

    /** Puts a freshly uploaded photo into its carousel without reloading the page. */
    function insertPhoto(gallery, image) {
        const root = carouselFor(gallery.id);
        if (!root || !image.slide) return;
        const track = root.querySelector(".carousel-track");
        const tmp = document.createElement("div");
        tmp.innerHTML = image.slide;
        const slide = tmp.firstElementChild;
        track.appendChild(slide);
        if (SITE.hydrate) SITE.hydrate(slide);
        const count = track.querySelectorAll(".carousel-slide").length;
        if (root._carousel) root._carousel.refresh(count - 1);
        const manageBtn = root.parentElement.querySelector('.photo-tools[data-gallery-id="' + gallery.id + '"] [data-action="manage"]')
            || document.querySelector('.photo-tools[data-gallery-id="' + gallery.id + '"] [data-action="manage"]');
        if (manageBtn) manageBtn.hidden = false;
    }

    /* =====================================================================
       Manage photos: describe, reorder, delete
       ===================================================================== */
    async function manageDialog(gallery) {
        const list = h("ol", { class: "mg-list" });
        const empty = h("p", { class: "mg-empty", text: "No photos left here.", hidden: true });
        const body = h("div", null, h("p", { class: "mg-hint", text: "Drag to change the order (or use the arrows). The first photo shows first. Descriptions help blind visitors and Google." }), list, empty);
        let changed = false, deleted = false, orderTimer = null;
        const m = modal({
            title: gallery.title + " photos",
            size: "drawer",
            body,
            noAutofocus: true,
            headExtra: h("button", { type: "button", class: "btn-gold btn-sm", onclick: () => { m.close(); uploadDialog(gallery); } }, icon("plus"), "Add"),
            actions: [{ label: "Done", class: "btn-ink", onClick: (a) => a.close() }],
            onClose: () => {
                if (gallery.kind === "project" && (changed || deleted)) reloadTo("projects", "Photos updated.");
                else if (deleted && !carouselFor(gallery.id)) reloadTo(null, "Photos updated.");
            }
        });
        list.appendChild(h("li", { class: "mg-loading", text: "Loading photos…" }));
        let images = [];
        try {
            const res = await api("images.php?action=list&gallery_id=" + gallery.id);
            images = res.images;
        } catch (err) {
            list.textContent = "";
            m.error(err.message);
            return;
        }
        list.textContent = "";
        images.forEach(img => list.appendChild(row(img)));
        refreshEmpty();

        function row(img) {
            const alt = h("input", { type: "text", value: img.alt, maxlength: "255", placeholder: "Describe this photo", "aria-label": "Description" });
            const saved = h("span", { class: "mg-saved", text: "Saved", hidden: true });
            alt.addEventListener("change", async () => {
                try {
                    await api("images.php?action=update", { body: { id: img.id, alt: alt.value.trim() } });
                    saved.hidden = false; setTimeout(() => { saved.hidden = true; }, 1500);
                    const slideImg = document.querySelector('.carousel-slide[data-image-id="' + img.id + '"] img');
                    if (slideImg && slideImg.getAttribute("alt") !== "" ) slideImg.alt = alt.value.trim();
                    changed = true;
                } catch (err) { toast(err.message, "error"); }
            });
            const up = h("button", { type: "button", class: "mg-icon", "aria-label": "Move up" }, icon("up"));
            const down = h("button", { type: "button", class: "mg-icon", "aria-label": "Move down" }, icon("down"));
            const del = h("button", { type: "button", class: "mg-icon danger", "aria-label": "Delete photo" }, icon("trash"));
            const li = h("li", { class: "mg-row", draggable: "true", "data-id": img.id },
                h("span", { class: "mg-grip", "aria-hidden": "true" }, icon("grip")),
                h("img", { src: img.thumb, alt: "", class: "mg-thumb", loading: "lazy", style: "background:" + img.color }),
                h("div", { class: "mg-meta" }, alt, saved),
                h("div", { class: "mg-actions" }, up, down, del));
            up.addEventListener("click", () => { if (li.previousElementSibling) { list.insertBefore(li, li.previousElementSibling); queueOrder(); up.focus(); } });
            down.addEventListener("click", () => { if (li.nextElementSibling) { list.insertBefore(li.nextElementSibling, li); queueOrder(); down.focus(); } });
            del.addEventListener("click", async () => {
                const ok = await confirmBox(gallery.kind === "poster" ? "Remove the poster from the website?" : "Delete this photo from " + gallery.title + "? This can’t be undone.", { danger: true, confirmLabel: "Delete photo", title: "Delete photo?" });
                if (!ok) return;
                try {
                    await api("images.php?action=delete", { body: { id: img.id } });
                    li.remove();
                    const slide = document.querySelector('.carousel-slide[data-image-id="' + img.id + '"]');
                    if (slide) {
                        const root = slide.closest("[data-carousel]");
                        slide.remove();
                        if (root && root._carousel) root._carousel.refresh();
                    }
                    deleted = true;
                    refreshEmpty();
                    toast("Photo deleted.");
                } catch (err) { toast(err.message, "error"); }
            });
            // Drag to reorder
            li.addEventListener("dragstart", (e) => { li.classList.add("dragging"); e.dataTransfer.effectAllowed = "move"; e.dataTransfer.setData("text/plain", String(img.id)); });
            li.addEventListener("dragend", () => { li.classList.remove("dragging"); queueOrder(); });
            return li;
        }
        list.addEventListener("dragover", (e) => {
            const dragging = list.querySelector(".dragging");
            if (!dragging) return;
            e.preventDefault();
            const after = Array.from(list.querySelectorAll(".mg-row:not(.dragging)")).find(r => {
                const b = r.getBoundingClientRect();
                return e.clientY < b.top + b.height / 2;
            });
            if (after) list.insertBefore(dragging, after); else list.appendChild(dragging);
        });

        function refreshEmpty() {
            const n = list.querySelectorAll(".mg-row").length;
            empty.hidden = n > 0;
            const manageBtn = document.querySelector('.photo-tools[data-gallery-id="' + gallery.id + '"] [data-action="manage"]');
            if (manageBtn) manageBtn.hidden = n === 0;
        }
        function queueOrder() {
            clearTimeout(orderTimer);
            orderTimer = setTimeout(saveOrder, 400);
        }
        async function saveOrder() {
            const ids = Array.from(list.querySelectorAll(".mg-row")).map(r => parseInt(r.dataset.id, 10));
            try {
                await api("images.php?action=reorder", { body: { gallery_id: gallery.id, ids } });
                changed = true;
                // Mirror the new order in the carousel on the page.
                const root = carouselFor(gallery.id);
                if (root) {
                    const track = root.querySelector(".carousel-track");
                    ids.forEach(id => { const s = track.querySelector('.carousel-slide[data-image-id="' + id + '"]'); if (s) track.appendChild(s); });
                    if (root._carousel) root._carousel.refresh(0);
                }
            } catch (err) { toast(err.message, "error"); }
        }
    }

    /* =====================================================================
       Drag photos straight onto a slideshow
       ===================================================================== */
    function setupDropTargets() {
        if (!can("media") && !can("projects")) return;
        let dragDepth = 0;
        const targets = () => Array.from(document.querySelectorAll(".photo-tools[data-gallery-id]"))
            .filter(t => !document.body.classList.contains("admin-preview"))
            .map(t => ({ tools: t, area: t.closest("[data-carousel], .carousel, .mpesa-poster-wrap, .project-media, .hero") }))
            .filter(t => t.area);
        const hasFiles = (e) => e.dataTransfer && Array.from(e.dataTransfer.types || []).indexOf("Files") !== -1;
        document.addEventListener("dragenter", (e) => {
            if (!hasFiles(e) || document.querySelector("dialog[open]")) return;
            dragDepth++;
            document.body.classList.add("admin-dragging");
            targets().forEach(t => {
                if (t.area.querySelector(":scope > .drop-overlay")) return;
                const g = galleryFromEl(t.tools);
                const ov = h("div", { class: "drop-overlay" }, icon("upload", "icon icon-lg"), h("span", { text: "Drop to add to " + g.title }));
                ov.addEventListener("dragover", (ev) => { ev.preventDefault(); ov.classList.add("over"); });
                ov.addEventListener("dragleave", () => ov.classList.remove("over"));
                ov.addEventListener("drop", (ev) => {
                    ev.preventDefault();
                    clearDrop();
                    uploadDialog(g, ev.dataTransfer.files);
                });
                t.area.appendChild(ov);
            });
        });
        document.addEventListener("dragleave", (e) => { if (!hasFiles(e)) return; dragDepth = Math.max(0, dragDepth - 1); if (!dragDepth) clearDrop(); });
        document.addEventListener("dragover", (e) => { if (hasFiles(e)) e.preventDefault(); });
        document.addEventListener("drop", (e) => { if (hasFiles(e)) { e.preventDefault(); clearDrop(); } });
        function clearDrop() {
            dragDepth = 0;
            document.body.classList.remove("admin-dragging");
            document.querySelectorAll(".drop-overlay").forEach(o => o.remove());
        }
    }

    /* =====================================================================
       Ministries
       ===================================================================== */
    function ministryDialog(existing) {
        const title = h("input", { name: "title", maxlength: "60", required: true, value: existing ? existing.title : "", placeholder: "e.g. Youth, Ushers, Intercessors" });
        const blurb = h("textarea", { name: "blurb", maxlength: "400", rows: "3", placeholder: "One or two sentences about what this group does and when it meets." });
        blurb.value = existing ? existing.blurb : "";
        const body = h("div", { class: "ad-fields" },
            field("Name (shown on the tab)", title),
            field("Description", blurb, existing ? null : "You can add photos as soon as the ministry is saved."));
        const actions = [];
        if (existing && can("users")) {
            actions.push({ label: "Delete ministry", class: "btn-danger-ghost", left: true, onClick: async (a) => {
                const ok = await confirmBox("Delete “" + existing.title + "” and all of its photos? This can’t be undone.", { danger: true, confirmLabel: "Delete ministry", title: "Delete ministry?" });
                if (!ok) return;
                try { await api("galleries.php?action=delete", { body: { id: existing.id } }); a.close(); reloadTo("ministries", "Ministry deleted."); }
                catch (err) { a.error(err.message); }
            } });
        }
        if (existing) {
            actions.push({ label: "← Move tab", class: "btn-ghost btn-sm", left: true, onClick: (a) => move(a, "left") });
            actions.push({ label: "Move tab →", class: "btn-ghost btn-sm", left: true, onClick: (a) => move(a, "right") });
        }
        actions.push({ label: "Cancel", class: "btn-ghost", onClick: (a) => a.close() });
        actions.push({ label: existing ? "Save changes" : "Add ministry", class: "btn-gold", submit: true });

        async function move(a, dir) {
            try { await api("galleries.php?action=move", { body: { id: existing.id, dir } }); a.close(); reloadTo("ministry-" + existing.slug, "Tab moved."); }
            catch (err) { a.error(err.message); }
        }

        modal({
            title: existing ? "Edit ministry" : "Add a ministry",
            size: "md",
            body,
            actions,
            onSubmit: async (a, btn) => {
                const v = formValues(a.form);
                if (!v.title.trim()) { a.error("Give the ministry a name."); return; }
                a.busy(btn, true);
                try {
                    if (existing) {
                        await api("galleries.php?action=update", { body: { id: existing.id, title: v.title, blurb: v.blurb } });
                        a.close();
                        reloadTo("ministry-" + existing.slug, "Ministry saved.");
                    } else {
                        const res = await api("galleries.php?action=create", { body: { title: v.title, blurb: v.blurb } });
                        a.close();
                        reloadTo("ministry-" + res.slug, "Ministry added. Now add some photos.");
                    }
                } catch (err) { a.busy(btn, false); a.error(err.message); }
            }
        });
    }

    /* =====================================================================
       Projects
       ===================================================================== */
    function projectDialog(existing) {
        const p = existing || { title: "", summary: "", goal: "", status: "ongoing", start_date: today(), target_date: "" };
        const statuses = CFG.statuses || { ongoing: "Ongoing", planned: "Planned", completed: "Completed", hidden: "Hidden" };
        const status = h("select", { name: "status" }, Object.keys(statuses).map(k => h("option", { value: k, selected: p.status === k, text: statuses[k] })));
        const fields = [
            field("Project name", h("input", { name: "title", maxlength: "150", required: true, value: p.title, placeholder: "e.g. Sanctuary roof replacement" })),
            field("What is it for?", (() => { const t = h("textarea", { name: "summary", rows: "3", maxlength: "1200", placeholder: "A sentence or two members will understand: what will be built or bought, and why." }); t.value = p.summary || ""; return t; })()),
            h("div", { class: "ad-row" },
                field("Goal (KES)", h("input", { name: "goal", inputmode: "numeric", required: true, value: p.goal ? Math.round(p.goal) : "", placeholder: "1,500,000" })),
                field("Status", status, "Hidden projects stay in the records but don’t show on the site.")),
            h("div", { class: "ad-row" },
                field("Started", h("input", { type: "date", name: "start_date", value: p.start_date || "" })),
                field("Target date (optional)", h("input", { type: "date", name: "target_date", value: p.target_date || "" })))
        ];
        if (!existing && can("finance")) {
            fields.push(field("Already raised before today (optional)", h("input", { name: "raised_so_far", inputmode: "numeric", placeholder: "0" }), "Money collected before the project went on the website. Recorded as one entry on the start date."));
        }
        let photoInput = null;
        if (!existing) {
            photoInput = h("input", { type: "file", name: "photos", accept: "image/*", multiple: true });
            fields.push(field("Photos (optional)", photoInput, "The first photo becomes the cover. You can add more later."));
        }
        modal({
            title: existing ? "Edit project" : "Add a project",
            size: "md",
            body: h("div", { class: "ad-fields" }, fields),
            actions: [
                { label: "Cancel", class: "btn-ghost", onClick: (a) => a.close() },
                { label: existing ? "Save changes" : "Add project", class: "btn-gold", submit: true }
            ],
            onSubmit: async (a, btn) => {
                const v = formValues(a.form);
                delete v.photos;
                if (!v.title.trim()) return a.error("Give the project a name.");
                if (!(parseFloat(String(v.goal).replace(/[^\d.]/g, "")) > 0)) return a.error("Enter the amount the project needs, in shillings.");
                a.busy(btn, true);
                try {
                    if (existing) {
                        v.id = existing.id;
                        await api("projects.php?action=update", { body: v });
                        a.close();
                        reloadTo("projects", "Project saved.");
                        return;
                    }
                    const res = await api("projects.php?action=create", { body: v });
                    const files = photoInput && photoInput.files ? Array.from(photoInput.files) : [];
                    for (let i = 0; i < files.length; i++) {
                        btn.textContent = "Uploading photo " + (i + 1) + " of " + files.length + "…";
                        const file = await shrinkImage(files[i]);
                        const fd = new FormData();
                        fd.append("gallery_id", String(res.gallery_id));
                        fd.append("alt", v.title);
                        fd.append("photo", file, file.name);
                        try { await api("images.php?action=upload", { body: fd }); } catch (err) { toast(files[i].name + ": " + err.message, "error"); }
                    }
                    a.close();
                    reloadTo("projects", "Project added.");
                } catch (err) { a.busy(btn, false); a.error(err.message); }
            }
        });
    }

    async function deleteProject(id, title) {
        const ok = await confirmBox("Delete “" + title + "”, its photos and all giving recorded against it? This can’t be undone. To keep the records, edit the project and set it to Completed or Hidden instead.", { danger: true, confirmLabel: "Delete project", title: "Delete project?" });
        if (!ok) return;
        try { await api("projects.php?action=delete", { body: { id } }); reloadTo("projects", "Project deleted."); }
        catch (err) { toast(err.message, "error"); }
    }

    const SOURCES = { cash: "Cash", bank: "Bank deposit", mpesa: "M-Pesa (paid outside the website)", other: "Other" };
    const SOURCE_LABELS = Object.assign({}, SOURCES, { mpesa: "M-Pesa", opening: "Before going online" });
    function givingDialog(projectId, projectTitle, entriesOnly) {
        const list = h("div", { class: "entries" }, h("p", { class: "mg-loading", text: "Loading entries…" }));
        const fields = h("div", { class: "ad-fields" },
            h("div", { class: "ad-row" },
                field("Amount (KES)", h("input", { name: "amount", inputmode: "numeric", required: true, placeholder: "5,000" })),
                field("Date received", h("input", { type: "date", name: "received_on", value: today(), max: today() }))),
            field("How it came in", h("select", { name: "source" }, Object.keys(SOURCES).map(k => h("option", { value: k, text: SOURCES[k] })))),
            field("Note (optional)", h("input", { name: "note", maxlength: "255", placeholder: "e.g. Harambee on 3 May, envelope collection" })));
        const body = h("div", null, entriesOnly ? null : fields, h("h3", { class: "entries-title", text: "Recent entries" }), list);
        let changed = false;
        const m = modal({
            title: entriesOnly ? "Giving to " + projectTitle : "Record giving",
            subtitle: entriesOnly ? null : projectTitle + ". M-Pesa gifts made on the website are added automatically.",
            size: "md",
            body,
            actions: entriesOnly
                ? [{ label: "Done", class: "btn-ink", onClick: (a) => a.close() }]
                : [{ label: "Cancel", class: "btn-ghost", onClick: (a) => a.close() }, { label: "Save entry", class: "btn-gold", submit: true }],
            onSubmit: async (a, btn) => {
                const v = formValues(a.form);
                v.project_id = projectId;
                if (!(parseFloat(String(v.amount).replace(/[^\d.]/g, "")) > 0)) return a.error("Enter the amount received, in shillings.");
                a.busy(btn, true);
                try {
                    await api("projects.php?action=contribution_add", { body: v });
                    a.close();
                    reloadTo(CFG.page === "site" ? "projects" : "ledger", kes(String(v.amount).replace(/[^\d.]/g, "")) + " recorded for " + projectTitle + ".");
                } catch (err) { a.busy(btn, false); a.error(err.message); }
            },
            onClose: () => { if (changed) reloadTo(CFG.page === "site" ? "projects" : "ledger", "Entries updated."); }
        });
        api("projects.php?action=contributions&project_id=" + projectId).then(res => {
            list.textContent = "";
            if (!res.rows.length) { list.appendChild(h("p", { class: "mg-empty", text: "Nothing recorded yet." })); return; }
            const table = h("table", { class: "entries-table" },
                h("thead", null, h("tr", null, h("th", { text: "Date" }), h("th", { text: "Source" }), h("th", { class: "num", text: "Amount" }), h("th", null, h("span", { class: "sr-only", text: "Actions" })))),
                h("tbody", null, res.rows.map(r => {
                    const del = h("button", { type: "button", class: "mg-icon danger", "aria-label": "Delete entry of " + r.amount_label }, icon("trash"));
                    const tr = h("tr", null,
                        h("td", null, r.date_label, r.note ? h("small", { text: r.note }) : null),
                        h("td", { text: SOURCE_LABELS[r.source] || r.source }),
                        h("td", { class: "num", text: r.amount_label }),
                        h("td", null, del));
                    del.addEventListener("click", async () => {
                        const ok = await confirmBox("Delete the entry of " + r.amount_label + " from " + r.date_label + "? The project total will go down.", { danger: true, confirmLabel: "Delete entry", title: "Delete entry?" });
                        if (!ok) return;
                        try { await api("projects.php?action=contribution_delete", { body: { id: r.id } }); tr.remove(); changed = true; toast("Entry deleted."); }
                        catch (err) { toast(err.message, "error"); }
                    });
                    return tr;
                })));
            list.appendChild(h("p", { class: "entries-total" }, "Total recorded: ", h("b", { text: kes(res.total) })));
            list.appendChild(table);
        }).catch(err => { list.textContent = ""; m.error(err.message); });
    }

    /* =====================================================================
       The public site in admin mode
       ===================================================================== */
    function setupSite() {
        // Preview as visitor: hides every edit control.
        const previewBtn = document.querySelector("[data-admin-preview]");
        const setPreview = (on) => {
            document.body.classList.toggle("admin-preview", on);
            if (previewBtn) {
                previewBtn.setAttribute("aria-pressed", String(on));
                previewBtn.querySelector("span").textContent = on ? "Show edit buttons" : "Preview as visitor";
            }
            try { localStorage.setItem("bmc_preview", on ? "1" : "0"); } catch (e) { /* ignore */ }
        };
        try { if (localStorage.getItem("bmc_preview") === "1") setPreview(true); } catch (e) { /* ignore */ }
        if (previewBtn) previewBtn.addEventListener("click", () => setPreview(!document.body.classList.contains("admin-preview")));

        if (/[?&]signed_in=1/.test(location.search)) {
            toast("Signed in. Edit buttons now show on the website.");
            history.replaceState(null, "", location.pathname + location.search.replace(/([?&])signed_in=1&?/, "$1").replace(/[?&]$/, "") + location.hash);
        }
        if (CFG.mustChangePassword) {
            setTimeout(() => toast("Set your own password in the dashboard before making changes.", "error"), 600);
        }

        document.addEventListener("click", (e) => {
            const tool = e.target.closest("[data-action]");
            if (tool) {
                const holder = tool.closest("[data-gallery-id]") || tool;
                if (tool.dataset.action === "upload") { e.preventDefault(); uploadDialog(galleryFromEl(holder)); return; }
                if (tool.dataset.action === "manage") { e.preventDefault(); manageDialog(galleryFromEl(holder)); return; }
            }
            const a = e.target.closest("[data-admin]");
            if (!a) return;
            e.preventDefault();
            switch (a.dataset.admin) {
                case "add-ministry": ministryDialog(null); break;
                case "edit-ministry": ministryDialog({ id: parseInt(a.dataset.id, 10), title: a.dataset.title, blurb: a.dataset.blurb, slug: (a.closest("[data-panel]") || {}).dataset ? a.closest("[data-panel]").dataset.panel : "" }); break;
                case "add-project": projectDialog(null); break;
                case "edit-project": projectDialog(JSON.parse(a.dataset.project)); break;
                case "delete-project": deleteProject(parseInt(a.dataset.projectId, 10), a.dataset.projectTitle); break;
                case "record-giving": givingDialog(parseInt(a.dataset.projectId, 10), a.dataset.projectTitle, false); break;
            }
        });
        setupDropTargets();
    }

    /* =====================================================================
       Dashboard
       ===================================================================== */
    function setupDashboard() {
        document.querySelectorAll("form[data-api-form]").forEach(form => {
            form.addEventListener("submit", async (e) => {
                e.preventDefault();
                const btn = form.querySelector("[type=submit]");
                const label = btn.textContent;
                btn.disabled = true; btn.textContent = "Saving…";
                try {
                    await api(form.dataset.apiForm, { body: formValues(form) });
                    if (form.dataset.reload) { reloadTo((form.closest("section") || {}).id, form.dataset.success); return; }
                    toast(form.dataset.success || "Saved.");
                    form.reset();
                } catch (err) { toast(err.message, "error"); }
                btn.disabled = false; btn.textContent = label;
            });
        });

        document.addEventListener("click", async (e) => {
            const b = e.target.closest("[data-dash-action]");
            if (!b || b.tagName === "SELECT") return;
            const act = b.dataset.dashAction;
            if (act === "remove-samples") {
                const ok = await confirmBox("Remove the sample projects and their made-up giving entries from the website?", { confirmLabel: "Remove samples", title: "Remove sample projects?" });
                if (!ok) return;
                try { const r = await api("projects.php?action=remove_samples", { body: {} }); reloadTo("overview", r.removed + " sample projects removed."); }
                catch (err) { toast(err.message, "error"); }
            }
            if (act === "clear-tests") {
                const ok = await confirmBox("Delete all mock and sandbox payments, and the project gifts they added? Real (production) payments are not touched.", { danger: true, confirmLabel: "Clear test payments", title: "Clear test payments?" });
                if (!ok) return;
                try { const r = await api("projects.php?action=clear_test_payments", { body: {} }); reloadTo("giving", r.removed + " test payments cleared."); }
                catch (err) { toast(err.message, "error"); }
            }
            if (act === "record") givingDialog(parseInt(b.dataset.projectId, 10), b.dataset.projectTitle, false);
            if (act === "entries") givingDialog(parseInt(b.dataset.projectId, 10), b.dataset.projectTitle, true);
            if (act === "add-admin") addAdminDialog();
            if (act === "toggle-admin") {
                const on = b.dataset.active === "1";
                const ok = await confirmBox(on ? "Switch this account off? They won’t be able to sign in until it’s switched back on. Their past changes stay in the activity log." : "Switch this account back on?", { confirmLabel: on ? "Switch off" : "Switch on", title: on ? "Switch off account?" : "Switch on account?" });
                if (!ok) return;
                try { await api("admins.php?action=update", { body: { id: b.dataset.adminId, role: b.dataset.role, is_active: on ? 0 : 1 } }); reloadTo("team", on ? "Account switched off." : "Account switched on."); }
                catch (err) { toast(err.message, "error"); }
            }
            if (act === "reset-admin") {
                const ok = await confirmBox("Make a new temporary password for " + b.dataset.name + "? Their current password will stop working.", { confirmLabel: "Reset password", title: "Reset password?" });
                if (!ok) return;
                try { const r = await api("admins.php?action=reset_password", { body: { id: b.dataset.adminId } }); showTempPassword(r); }
                catch (err) { toast(err.message, "error"); }
            }
            if (act === "delete-admin") {
                const ok = await confirmBox("Remove " + b.dataset.name + "’s account completely? To keep their name on past activity, switch the account off instead.", { danger: true, confirmLabel: "Remove account", title: "Remove admin?" });
                if (!ok) return;
                try { await api("admins.php?action=delete", { body: { id: b.dataset.adminId } }); reloadTo("team", "Account removed."); }
                catch (err) { toast(err.message, "error"); }
            }
        });

        document.querySelectorAll('select[data-dash-action="role"]').forEach(sel => {
            const original = sel.value;
            sel.addEventListener("change", async () => {
                try {
                    await api("admins.php?action=update", { body: { id: sel.dataset.adminId, role: sel.value, is_active: sel.dataset.active } });
                    toast("Role changed to " + sel.options[sel.selectedIndex].text + ".");
                } catch (err) { sel.value = original; toast(err.message, "error"); }
            });
        });
    }

    function addAdminDialog() {
        const roles = CFG.roles || {};
        const hints = CFG.roleHints || {};
        const roleBox = h("div", { class: "role-options" }, Object.keys(roles).filter(k => k !== "super").concat(["super"]).map((k, i) =>
            h("label", { class: "role-option" },
                h("input", { type: "radio", name: "role", value: k, checked: i === 0 }),
                h("span", null, h("b", { text: roles[k] }), h("small", { text: hints[k] || "" })))));
        modal({
            title: "Add an admin",
            subtitle: "They get a temporary password to change at first sign-in.",
            size: "md",
            body: h("div", { class: "ad-fields" },
                field("Name", h("input", { name: "name", maxlength: "100", required: true, placeholder: "e.g. Deacon Mary Atieno" })),
                field("Email (used to sign in)", h("input", { name: "email", type: "email", maxlength: "190", required: true })),
                h("fieldset", { class: "ad-fieldset" }, h("legend", { class: "ad-label", text: "What can they do?" }), roleBox)),
            actions: [{ label: "Cancel", class: "btn-ghost", onClick: (a) => a.close() }, { label: "Create account", class: "btn-gold", submit: true }],
            onSubmit: async (a, btn) => {
                a.busy(btn, true, "Creating…");
                try { const r = await api("admins.php?action=create", { body: formValues(a.form) }); a.close(); showTempPassword(r, true); }
                catch (err) { a.busy(btn, false); a.error(err.message); }
            }
        });
    }

    function showTempPassword(r, isNew) {
        const code = h("code", { class: "temp-pass", text: r.temp_password });
        const copy = h("button", { type: "button", class: "btn-ghost btn-sm" }, icon("copy"), "Copy");
        copy.addEventListener("click", () => {
            const done = () => { copy.lastChild.textContent = "Copied"; };
            if (navigator.clipboard) navigator.clipboard.writeText(r.temp_password).then(done, () => {});
        });
        modal({
            title: isNew ? "Account created" : "New temporary password",
            size: "sm",
            body: h("div", null,
                h("p", null, "Give ", h("b", { text: r.name }), " these sign-in details in person or by private message:"),
                h("dl", { class: "temp-details" }, h("dt", { text: "Email" }), h("dd", { text: r.email }), h("dt", { text: "Temporary password" }), h("dd", null, code, copy)),
                h("p", { class: "muted", text: "It won’t be shown again. They’ll be asked to choose their own password when they first sign in." })),
            actions: [{ label: "Done", class: "btn-ink", onClick: (a) => a.close() }],
            noAutofocus: true,
            onClose: () => reloadTo("team", null)
        });
    }

    function init() {
        if (CFG.page === "dashboard") setupDashboard(); else setupSite();
    }
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init); else init();
})();
