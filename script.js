/* Bumala Miracle Centre: public site behaviour.
   Carousels load photos only as they come up, and the M-Pesa give flow lives here too. */
document.addEventListener("DOMContentLoaded", () => {
    const API = (window.BMC && window.BMC.api) || "api/";
    const prefersReducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    /* ---------- Mobile nav toggle ---------- */
    const navToggle = document.getElementById("navToggle");
    const navbar = document.getElementById("primaryNav");
    if (navToggle && navbar) {
        const setOpen = (open) => {
            navbar.classList.toggle("open", open);
            navToggle.setAttribute("aria-expanded", String(open));
            navToggle.setAttribute("aria-label", open ? "Close menu" : "Open menu");
        };
        navToggle.addEventListener("click", () => setOpen(!navbar.classList.contains("open")));
        navbar.querySelectorAll("a").forEach(link => link.addEventListener("click", () => setOpen(false)));
    }

    /* ---------- Sticky header shadow on scroll ---------- */
    const header = document.getElementById("site-header");
    if (header) {
        document.addEventListener("scroll", () => {
            header.style.boxShadow = window.scrollY > 8 ? "0 4px 20px rgba(0,0,0,0.25)" : "0 4px 20px rgba(0,0,0,0.15)";
        }, { passive: true });
    }

    /* ---------- Carousels ---------- */
    // Only the first photo of each carousel is in the page's initial download. The next one is
    // fetched when the carousel scrolls into view, and each later one just before it's shown.
    function hydrate(slide) {
        if (!slide) return;
        const img = slide.querySelector("img[data-src], img[data-srcset]");
        if (!img) return;
        if (img.dataset.srcset) img.srcset = img.dataset.srcset;
        if (img.dataset.src) img.src = img.dataset.src;
        img.removeAttribute("data-srcset");
        img.removeAttribute("data-src");
    }

    class Carousel {
        constructor(root) {
            this.root = root;
            this.index = 0;
            this.timer = null;
            this.visible = false;
            this.dotsWrap = root.querySelector("[data-dots]");
            this.prevBtn = root.querySelector("[data-prev]");
            this.nextBtn = root.querySelector("[data-next]");
            this.prevBtn && this.prevBtn.addEventListener("click", () => this.step(-1));
            this.nextBtn && this.nextBtn.addEventListener("click", () => this.step(1));
            root.addEventListener("mouseenter", () => this.stop());
            root.addEventListener("mouseleave", () => this.play());
            root.addEventListener("focusin", () => this.stop());
            root.addEventListener("focusout", () => this.play());

            let startX = null;
            root.addEventListener("touchstart", (e) => { startX = e.touches[0].clientX; }, { passive: true });
            root.addEventListener("touchend", (e) => {
                if (startX === null) return;
                const dx = e.changedTouches[0].clientX - startX;
                if (Math.abs(dx) > 45) this.step(dx < 0 ? 1 : -1);
                startX = null;
            });
            root._carousel = this;
            this.refresh(0);
        }

        /** Re-reads the slides (after an admin adds, removes or reorders photos). */
        refresh(goTo) {
            this.slides = Array.from(this.root.querySelectorAll(".carousel-slide"));
            this.buildDots();
            if (!this.slides.length) { this.stop(); return; }
            this.show(typeof goTo === "number" ? goTo : Math.min(this.index, this.slides.length - 1));
            this.play();
        }

        buildDots() {
            if (!this.dotsWrap) return;
            this.dotsWrap.innerHTML = "";
            const showControls = this.slides.length > 1;
            [this.prevBtn, this.nextBtn, this.dotsWrap].forEach(el => { if (el) el.hidden = !showControls; });
            if (!showControls) return;
            this.slides.forEach((_, i) => {
                const dot = document.createElement("button");
                dot.type = "button";
                dot.setAttribute("aria-label", `Show photo ${i + 1} of ${this.slides.length}`);
                dot.addEventListener("click", () => { this.show(i); this.resetTimer(); });
                this.dotsWrap.appendChild(dot);
            });
        }

        show(i) {
            const n = this.slides.length;
            if (!n) return;
            this.index = (i + n) % n;
            hydrate(this.slides[this.index]);
            if (this.visible) hydrate(this.slides[(this.index + 1) % n]);
            this.slides.forEach((slide, idx) => slide.classList.toggle("active", idx === this.index));
            if (this.dotsWrap) {
                Array.from(this.dotsWrap.children).forEach((dot, idx) => {
                    dot.classList.toggle("active", idx === this.index);
                    dot.setAttribute("aria-current", idx === this.index ? "true" : "false");
                });
            }
        }

        step(dir) { this.show(this.index + dir); this.resetTimer(); }

        setVisible(v) {
            this.visible = v;
            if (v) { hydrate(this.slides[(this.index + 1) % this.slides.length]); this.play(); }
            else this.stop();
        }

        play() {
            if (prefersReducedMotion || this.slides.length < 2 || !this.visible) return;
            this.stop();
            this.timer = setInterval(() => this.show(this.index + 1), 5000);
        }

        stop() { if (this.timer) clearInterval(this.timer); this.timer = null; }
        resetTimer() { this.stop(); this.play(); }
    }

    // Autoplay only while a carousel is on screen: saves data and battery on phones.
    const carouselObserver = "IntersectionObserver" in window
        ? new IntersectionObserver((entries) => {
            entries.forEach(entry => entry.target._carousel && entry.target._carousel.setVisible(entry.isIntersecting));
        }, { threshold: 0.25 })
        : null;

    function initCarousel(el) {
        if (el._carousel) return el._carousel;
        const c = new Carousel(el);
        if (carouselObserver) carouselObserver.observe(el); else c.setVisible(true);
        return c;
    }
    document.querySelectorAll("[data-carousel]").forEach(initCarousel);

    /* ---------- Ministries tabs ---------- */
    const tabButtons = Array.from(document.querySelectorAll(".tab[data-tab]"));
    const panels = Array.from(document.querySelectorAll(".tab-panel"));
    function activateTab(btn) {
        tabButtons.forEach(b => {
            const selected = b === btn;
            b.classList.toggle("active", selected);
            b.setAttribute("aria-selected", String(selected));
            b.tabIndex = selected ? 0 : -1;
        });
        panels.forEach(panel => {
            const on = panel.dataset.panel === btn.dataset.tab;
            panel.hidden = !on;
            panel.classList.toggle("active", on);
        });
    }
    tabButtons.forEach((btn, i) => {
        btn.addEventListener("click", () => activateTab(btn));
        btn.addEventListener("keydown", (e) => {
            if (e.key !== "ArrowRight" && e.key !== "ArrowLeft") return;
            e.preventDefault();
            const next = e.key === "ArrowRight"
                ? tabButtons[(i + 1) % tabButtons.length]
                : tabButtons[(i - 1 + tabButtons.length) % tabButtons.length];
            next.focus();
            activateTab(next);
        });
    });
    // Open a specific ministry from a link such as #ministry-youth
    const wanted = location.hash.match(/^#ministry-(.+)$/);
    if (wanted) {
        const btn = tabButtons.find(b => b.dataset.tab === wanted[1]);
        if (btn) activateTab(btn);
    }

    /* ---------- Dialog helpers ---------- */
    function openDialog(d) {
        if (typeof d.showModal === "function") d.showModal(); else d.setAttribute("open", "");
    }
    function closeDialog(d) {
        if (typeof d.close === "function") d.close(); else d.removeAttribute("open");
    }
    document.querySelectorAll("dialog").forEach(d => {
        d.addEventListener("click", (e) => {
            if (e.target.closest("[data-close]")) closeDialog(d);
            else if (e.target === d && !d.classList.contains("lightbox")) {
                // click on the backdrop
                const r = d.getBoundingClientRect();
                const inside = e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom;
                if (!inside) closeDialog(d);
            }
        });
    });
    window.BMCSite = { initCarousel, hydrate, openDialog, closeDialog };

    /* ---------- Give with M-Pesa ---------- */
    const giveDialog = document.getElementById("giveDialog");
    if (giveDialog) setupGive(giveDialog);

    function setupGive(dialog) {
        const form = dialog.querySelector("#giveForm");
        const amountInput = dialog.querySelector("#giveAmount");
        const phoneInput = dialog.querySelector("#givePhone");
        const purposeSelect = dialog.querySelector("#givePurpose");
        const chips = Array.from(dialog.querySelectorAll(".chip[data-amount]"));
        const errorBox = dialog.querySelector("[data-give-error]");
        const submitBtn = dialog.querySelector("[data-give-submit]");
        const statusText = dialog.querySelector("[data-give-status]");
        const waitBar = dialog.querySelector(".wait-bar span");
        let pollTimer = null, token = null, startedAt = 0, succeededProject = false;

        const steps = Array.from(dialog.querySelectorAll(".give-step"));
        const showStep = (name) => steps.forEach(s => { s.hidden = s.dataset.step !== name; });

        try { const saved = localStorage.getItem("bmc_give_phone"); if (saved) phoneInput.value = saved; } catch (e) { /* storage blocked */ }

        document.addEventListener("click", (e) => {
            const trigger = e.target.closest("[data-give]");
            if (!trigger) return;
            e.preventDefault();
            resetForm();
            const project = trigger.dataset.project;
            if (project && purposeSelect.querySelector(`option[value="project:${project}"]`)) {
                purposeSelect.value = `project:${project}`;
            }
            showStep("form");
            openDialog(dialog);
            setTimeout(() => (amountInput.value ? phoneInput : amountInput).focus(), 60);
        });

        chips.forEach(chip => chip.addEventListener("click", () => {
            amountInput.value = chip.dataset.amount;
            syncChips();
            amountInput.removeAttribute("aria-invalid");
        }));
        amountInput.addEventListener("input", () => {
            amountInput.value = amountInput.value.replace(/[^\d]/g, "");
            syncChips();
        });
        function syncChips() {
            chips.forEach(c => c.setAttribute("aria-pressed", String(c.dataset.amount === amountInput.value)));
        }

        function showError(msg, field) {
            errorBox.textContent = msg;
            errorBox.hidden = false;
            [amountInput, phoneInput].forEach(el => el.removeAttribute("aria-invalid"));
            if (field === "amount") { amountInput.setAttribute("aria-invalid", "true"); amountInput.focus(); }
            if (field === "phone") { phoneInput.setAttribute("aria-invalid", "true"); phoneInput.focus(); }
        }
        function resetForm() {
            errorBox.hidden = true;
            submitBtn.disabled = false;
            submitBtn.textContent = "Send payment request";
            stopPolling();
        }

        function normalizePhone(raw) {
            let d = raw.replace(/\D+/g, "");
            if (d.length === 10 && d[0] === "0") d = "254" + d.slice(1);
            else if (d.length === 9 && (d[0] === "7" || d[0] === "1")) d = "254" + d;
            return /^254(7|1)\d{8}$/.test(d) ? d : null;
        }

        form.addEventListener("submit", async (e) => {
            e.preventDefault();
            errorBox.hidden = true;
            const amount = parseInt(amountInput.value, 10);
            if (!amount || amount < 1) return showError("Choose or type an amount.", "amount");
            const phone = normalizePhone(phoneInput.value);
            if (!phone) return showError("Enter a Safaricom number like 0712 345 678.", "phone");

            const [purpose, projectId] = purposeSelect.value.split(":");
            submitBtn.disabled = true;
            submitBtn.textContent = "Sending…";
            try {
                const res = await fetch(API + "mpesa/stk.php", {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({ amount, phone, purpose, project_id: projectId || 0, website: form.website.value })
                });
                const data = await res.json().catch(() => ({ ok: false, error: "The server sent an unexpected reply. Please try again." }));
                if (!data.ok) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = "Send payment request";
                    return showError(data.error || "Something went wrong. Please try again.", data.field);
                }
                try { localStorage.setItem("bmc_give_phone", phoneInput.value.trim()); } catch (err) { /* ignore */ }
                token = data.token;
                succeededProject = purpose === "project";
                dialog.querySelector("[data-give-amount]").textContent = "KES " + Number(data.amount).toLocaleString("en-KE");
                statusText.textContent = data.mock ? "Test mode: confirming automatically in a few seconds…" : "Waiting for your confirmation…";
                showStep("wait");
                startPolling();
            } catch (err) {
                submitBtn.disabled = false;
                submitBtn.textContent = "Send payment request";
                showError("Couldn’t reach the church website. Check your internet connection and try again.");
            }
        });

        function startPolling() {
            stopPolling();
            startedAt = Date.now();
            if (waitBar) { waitBar.style.transition = "none"; waitBar.style.width = "0"; requestAnimationFrame(() => { waitBar.style.transition = "width 90s linear"; waitBar.style.width = "100%"; }); }
            pollTimer = setTimeout(poll, 3000);
        }
        function stopPolling() { if (pollTimer) clearTimeout(pollTimer); pollTimer = null; }

        async function poll() {
            try {
                const res = await fetch(API + "mpesa/status.php?t=" + encodeURIComponent(token), { cache: "no-store" });
                const data = await res.json();
                if (data.ok && data.status === "success") return finish(true, data);
                if (data.ok && data.status !== "pending") return finish(false, data);
                const waited = (Date.now() - startedAt) / 1000;
                if (waited > 30) statusText.textContent = "Still waiting… If no prompt appeared, check that your phone is on and try again.";
                if (waited > 160) return finish(false, { message: "We didn’t hear back from M-Pesa. If you entered your PIN, check your SMS before trying again." });
            } catch (err) { /* network blip: keep trying */ }
            pollTimer = setTimeout(poll, 3000);
        }

        function finish(ok, data) {
            stopPolling();
            if (ok) {
                dialog.querySelector("[data-give-done-msg]").textContent = data.message || "Your gift was received.";
                const receipt = dialog.querySelector("[data-give-receipt]");
                receipt.hidden = !data.receipt;
                receipt.textContent = data.receipt ? "M-Pesa receipt " + data.receipt : "";
                showStep("done");
            } else {
                dialog.querySelector("[data-give-fail-msg]").textContent = data.message || "The payment was not completed.";
                showStep("fail");
                succeededProject = false;
            }
        }

        dialog.querySelector("[data-give-retry]").addEventListener("click", () => { resetForm(); showStep("form"); });
        dialog.querySelector("[data-give-back]").addEventListener("click", () => { resetForm(); showStep("form"); });
        dialog.addEventListener("close", () => {
            stopPolling();
            // A project gift changes the totals: reload so the charts show it.
            if (succeededProject && !dialog.querySelector('[data-step="done"]').hidden) {
                succeededProject = false;
                location.hash = "projects";
                location.reload();
            }
        });
    }

    /* ---------- Project photo lightbox ---------- */
    const lightbox = document.getElementById("lightbox");
    if (lightbox) {
        const img = lightbox.querySelector("[data-lb-img]");
        const cap = lightbox.querySelector("[data-lb-cap]");
        const prevBtn = lightbox.querySelector("[data-lb-prev]");
        const nextBtn = lightbox.querySelector("[data-lb-next]");
        let photos = [], at = 0;
        const render = () => {
            const p = photos[at];
            img.removeAttribute("srcset");
            img.src = p.src;
            if (p.srcset) { img.srcset = p.srcset; img.sizes = "92vw"; }
            img.alt = p.alt || "";
            cap.textContent = photos.length > 1 ? `${p.alt || ""} · ${at + 1} of ${photos.length}` : (p.alt || "");
            prevBtn.hidden = nextBtn.hidden = photos.length < 2;
        };
        const go = (d) => { at = (at + d + photos.length) % photos.length; render(); };
        document.addEventListener("click", (e) => {
            const t = e.target.closest("[data-lightbox]");
            if (!t || document.body.classList.contains("admin-dragging")) return;
            try { photos = JSON.parse(t.dataset.lightbox); } catch (err) { photos = []; }
            if (!photos.length) return;
            at = 0; render(); openDialog(lightbox);
        });
        prevBtn.addEventListener("click", () => go(-1));
        nextBtn.addEventListener("click", () => go(1));
        lightbox.addEventListener("keydown", (e) => {
            if (e.key === "ArrowRight") go(1);
            if (e.key === "ArrowLeft") go(-1);
        });
        let sx = null;
        lightbox.addEventListener("touchstart", (e) => { sx = e.touches[0].clientX; }, { passive: true });
        lightbox.addEventListener("touchend", (e) => {
            if (sx === null) return;
            const dx = e.changedTouches[0].clientX - sx;
            if (Math.abs(dx) > 45) go(dx < 0 ? 1 : -1);
            sx = null;
        });
        lightbox.addEventListener("click", (e) => { if (e.target === lightbox) closeDialog(lightbox); });
    }
});
