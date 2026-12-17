document.addEventListener("DOMContentLoaded", () => {
    if (window.lucide) {
        lucide.createIcons();
    }

    const sidebarToggle = document.getElementById("sidebarToggle");
    const sidebarClose = document.getElementById("sidebarMobileClose");
    const sidebarBackdrop = document.getElementById("sidebarBackdrop");
    const mobileSidebar = () => window.matchMedia("(max-width: 1024px)").matches;
    const closeSidebar = () => document.body.classList.remove("sidebar-open");

    sidebarToggle?.addEventListener("click", () => {
        if (mobileSidebar()) {
            document.body.classList.toggle("sidebar-open");
        } else {
            document.body.classList.toggle("sidebar-collapsed");
        }
    });
    sidebarClose?.addEventListener("click", closeSidebar);
    sidebarBackdrop?.addEventListener("click", closeSidebar);
    document.querySelectorAll(".sidebar .menu-item").forEach((item) => {
        item.addEventListener("click", () => {
            if (mobileSidebar()) closeSidebar();
        });
    });
    window.addEventListener("resize", () => {
        if (!mobileSidebar()) closeSidebar();
    });
    const sidebarScroller = document.querySelector('.sidebar-menu');
    const sidebarScrollKey = 'udyam.admin.sidebar.scroll';
    if (sidebarScroller) {
        const savedScroll = Number(sessionStorage.getItem(sidebarScrollKey) || 0);
        if (savedScroll) sidebarScroller.scrollTop = savedScroll;
        sidebarScroller.addEventListener('scroll', () => sessionStorage.setItem(sidebarScrollKey, String(sidebarScroller.scrollTop)), {passive: true});
        document.querySelectorAll('.sidebar a.menu-item,.sidebar-submenu a').forEach((item) => item.addEventListener('click', () => sessionStorage.setItem(sidebarScrollKey, String(sidebarScroller.scrollTop))));
    }
    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape") closeSidebar();
    });

    initialiseCreateMenu();
    initialiseGlobalSearch();
    initialiseAdminNotifications();
    initialiseHrClockAndModals();
    initialiseHrInactivityAndAutoPunchOut();

    if (typeof Chart !== "undefined" && document.querySelector(".advanced-dashboard")) {
        const script = document.createElement("script");
        script.src = window.udyamAdminAssets?.dashboard || "/assets/admin/js/dashboard.js";
        document.body.appendChild(script);
    }
});

function initialiseCreateMenu() {
    const wrapper = document.querySelector(".create-menu");
    const trigger = wrapper?.querySelector(".create-menu-trigger");
    const panel = wrapper?.querySelector(".create-menu-panel");
    if (!wrapper || !trigger || !panel) return;

    const setOpen = (open) => {
        panel.hidden = !open;
        trigger.setAttribute("aria-expanded", String(open));
        wrapper.classList.toggle("is-open", open);
    };

    trigger.addEventListener("click", (event) => {
        event.stopPropagation();
        setOpen(panel.hidden);
    });
    document.addEventListener("click", (event) => {
        if (!wrapper.contains(event.target)) setOpen(false);
    });
    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape") setOpen(false);
    });
}

function udyamChimeSoundEnabled() {
    try { return localStorage.getItem('udyam.admin.chime') !== 'off'; } catch (_) { return true; }
}

function playUdyamNotificationChime(force = false) {
    if (!force && !udyamChimeSoundEnabled()) return;
    try {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) return;
        const ctx = window.__udyamAudioCtx || (window.__udyamAudioCtx = new AudioCtx());
        if (ctx.state === 'suspended') {
            ctx.resume().catch(() => {});
        }
        const now = ctx.currentTime;
        const notes = [880, 1174.66, 1567.98];
        notes.forEach((freq, idx) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(freq, now + idx * 0.085);
            gain.gain.setValueAtTime(0.0001, now + idx * 0.085);
            gain.gain.exponentialRampToValueAtTime(0.11, now + idx * 0.085 + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + idx * 0.085 + 0.34);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(now + idx * 0.085);
            osc.stop(now + idx * 0.085 + 0.36);
        });
    } catch (_) {}
}

function showUdyamToast(item, onOpen) {
    const stack = document.getElementById('udyamToastStack');
    if (!stack) return;
    const toast = document.createElement('div');
    toast.className = 'udyam-toast';
    const title = String(item.title || 'New Notification');
    const message = String(item.message || '');
    const actionUrl = String(item.action_url || '');
    const esc = (v) => String(v).replace(/[&<>"]/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
    toast.innerHTML = `
        <div class="udyam-toast-icon"><i data-lucide="bell-ring"></i></div>
        <div class="udyam-toast-body">
            <strong>${esc(title)}</strong>
            <p>${esc(message)}</p>
            <div class="udyam-toast-actions">
                ${actionUrl ? `<a href="${esc(actionUrl)}" class="udyam-toast-link">Open now →</a>` : ''}
                <button type="button" class="udyam-toast-close">Dismiss</button>
            </div>
        </div>
    `;
    toast.querySelector('.udyam-toast-close')?.addEventListener('click', () => toast.remove());
    toast.querySelector('.udyam-toast-link')?.addEventListener('click', () => { if (onOpen) onOpen(); });
    stack.append(toast);
    if (window.lucide) lucide.createIcons({nodes: [toast]});
    setTimeout(() => toast.classList.add('is-visible'), 20);
    setTimeout(() => {
        toast.classList.remove('is-visible');
        setTimeout(() => toast.remove(), 260);
    }, 8500);
}

function initialiseAdminNotifications() {
    const wrapper = document.querySelector('.admin-notification-menu');
    const trigger = wrapper?.querySelector('.notification-button');
    const panel = wrapper?.querySelector('.admin-notification-dropdown');
    const list = wrapper?.querySelector('.admin-notification-list');
    const count = wrapper?.querySelector('.notification-count');
    if (!wrapper || !trigger || !panel || !list) return;

    // Unlock Web Audio on first user interaction for reliable chime playback
    const unlockAudio = () => {
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (AudioCtx) {
                const ctx = window.__udyamAudioCtx || (window.__udyamAudioCtx = new AudioCtx());
                if (ctx.state === 'suspended') ctx.resume().catch(() => {});
            }
        } catch (_) {}
        window.removeEventListener('pointerdown', unlockAudio);
        window.removeEventListener('keydown', unlockAudio);
    };
    window.addEventListener('pointerdown', unlockAudio, {passive: true});
    window.addEventListener('keydown', unlockAudio, {passive: true});

    document.querySelectorAll('[data-test-chime]').forEach((btn) => {
        btn.addEventListener('click', () => {
            playUdyamNotificationChime(true);
            showUdyamToast({
                title: 'Notification Chime Active',
                message: 'New assignments, mentions and role alerts will chime here in real time.',
                action_url: '',
            });
        });
    });

    const syncSoundLabel = () => {
        const on = udyamChimeSoundEnabled();
        document.querySelectorAll('[data-chime-label]').forEach((el) => { el.textContent = on ? 'Sound: On' : 'Sound: Muted'; });
        document.querySelectorAll('[data-toggle-chime]').forEach((el) => el.setAttribute('aria-pressed', String(on)));
    };
    syncSoundLabel();
    document.querySelectorAll('[data-toggle-chime]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const next = !udyamChimeSoundEnabled();
            try { localStorage.setItem('udyam.admin.chime', next ? 'on' : 'off'); } catch (_) {}
            syncSoundLabel();
            if (next) playUdyamNotificationChime(true);
        });
    });

    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const seenStorageKey = 'udyam.admin.notif.lastId';
    let lastKnownId = Number(sessionStorage.getItem(seenStorageKey) || 0);
    let initializedFeed = false;

    const request = async (url) => fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}}).then((response) => response.ok ? response.json() : Promise.reject());
    const setCount = (value) => {
        const amount = Number(value || 0);
        if (count) {
            count.hidden = amount < 1;
            count.textContent = Math.min(99, amount);
        }
        trigger.classList.toggle('has-notifications', amount > 0);
        trigger.setAttribute('aria-label', `${amount} unread notifications`);
    };
    const escape = (value) => String(value || '').replace(/[&<>"]/g, (character) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[character]));
    const timeAgo = (value) => {
        const seconds = Math.max(0, Math.floor((Date.now() - new Date(String(value).replace(' ', 'T')).getTime()) / 1000));
        if (seconds < 60) return 'Just now'; if (seconds < 3600) return `${Math.floor(seconds / 60)} min ago`;
        if (seconds < 86400) return `${Math.floor(seconds / 3600)} hr ago`; if (seconds < 172800) return 'Yesterday';
        return `${Math.floor(seconds / 86400)} days ago`;
    };
    const render = (items) => {
        if (!items.length) { list.innerHTML = '<div class="admin-notification-empty">You are all caught up.</div>'; return; }
        list.innerHTML = items.map((item) => `<a class="admin-notification-item ${item.read_at ? '' : 'unread'}" href="${escape(item.action_url || '/admin/notification-center')}" data-notification-id="${Number(item.id)}"><span><i data-lucide="bell-ring"></i></span><div><strong>${escape(item.title)}</strong><small>${escape(item.message)}</small><em>${timeAgo(item.created_at)}</em></div></a>`).join('');
        if (window.lucide) lucide.createIcons({nodes: [list]});
    };
    const readUrl = (id) => (wrapper.dataset.notificationReadUrl || '').replace('__id__', id);
    const post = async (url) => fetch(url, {method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded','X-Requested-With':'XMLHttpRequest'}, body: `_token=${encodeURIComponent(token)}`}).then((response) => response.ok ? response.json() : Promise.reject());

    const load = async (announceFresh = true) => {
        try {
            const baseUrl = wrapper.dataset.notificationUrl;
            const sep = baseUrl.includes('?') ? '&' : '?';
            const url = lastKnownId > 0 ? `${baseUrl}${sep}since_id=${lastKnownId}` : baseUrl;
            const payload = await request(url);
            setCount(payload.count);
            render(payload.notifications || []);

            const fresh = Array.isArray(payload.fresh) ? payload.fresh : [];
            if (announceFresh && initializedFeed && fresh.length > 0) {
                playUdyamNotificationChime(false);
                fresh.forEach((f) => {
                    showUdyamToast(f, () => {
                        post(readUrl(f.id)).catch(() => {});
                    });
                });
            }
            if (Number(payload.latest_id || 0) > lastKnownId) {
                lastKnownId = Number(payload.latest_id);
                sessionStorage.setItem(seenStorageKey, String(lastKnownId));
            }
            initializedFeed = true;
        } catch (_) {}
    };

    trigger.addEventListener('click', async (event) => { event.stopPropagation(); panel.hidden = !panel.hidden; trigger.setAttribute('aria-expanded', String(!panel.hidden)); if (!panel.hidden) await load(false); });
    list.addEventListener('click', (event) => { const item = event.target.closest('[data-notification-id]'); if (!item) return; post(readUrl(item.dataset.notificationId)).then((payload) => setCount(payload.count)).catch(() => {}); });
    wrapper.querySelector('[data-admin-notification-read-all]')?.addEventListener('click', () => post(wrapper.dataset.notificationReadAllUrl).then((payload) => { setCount(payload.count); load(false); }).catch(() => {}));
    const notificationCenter = document.querySelector('[data-notification-center]');
    document.querySelectorAll('[data-notification-read-all]').forEach((button) => button.addEventListener('click', () => post(notificationCenter?.dataset.readAllUrl || wrapper.dataset.notificationReadAllUrl).then(() => window.location.reload()).catch(() => {})));
    document.querySelectorAll('[data-notification-mark-read]').forEach((button) => button.addEventListener('click', () => { const row = button.closest('[data-notification-id]'); if (!row) return; post(readUrl(row.dataset.notificationId)).then((payload) => { row.classList.remove('unread'); button.remove(); setCount(payload.count); }).catch(() => {}); }));
    document.querySelectorAll('[data-notification-delete]').forEach((button) => button.addEventListener('click', () => { const row = button.closest('[data-notification-id]'); if (!row) return; post(readUrl(row.dataset.notificationId).replace('/read', '/delete')).then((payload) => { row.remove(); if (payload && typeof payload.count !== 'undefined') setCount(payload.count); }).catch(() => {}); }));
    document.addEventListener('click', (event) => { if (!wrapper.contains(event.target)) { panel.hidden = true; trigger.setAttribute('aria-expanded', 'false'); } });

    load(false);
    setInterval(() => load(true), 8000);
}

function initialiseGlobalSearch() {
    const wrapper = document.querySelector(".global-search");
    const input = wrapper?.querySelector("#adminGlobalSearch");
    const results = wrapper?.querySelector(".global-search-results");
    if (!wrapper || !input || !results) return;

    const endpoint = wrapper.dataset.searchUrl;
    let timer;
    let controller;
    let activeIndex = -1;

    const close = () => {
        results.hidden = true;
        input.setAttribute("aria-expanded", "false");
        activeIndex = -1;
    };

    const open = () => {
        results.hidden = false;
        input.setAttribute("aria-expanded", "true");
    };

    const setMessage = (icon, title, description) => {
        results.replaceChildren();
        const empty = document.createElement("div");
        empty.className = "search-state";
        const iconNode = document.createElement("i");
        iconNode.setAttribute("data-lucide", icon);
        const copy = document.createElement("span");
        const strong = document.createElement("strong");
        strong.textContent = title;
        const small = document.createElement("small");
        small.textContent = description;
        copy.append(strong, small);
        empty.append(iconNode, copy);
        results.append(empty);
        open();
        lucide.createIcons({ nodes: [results] });
    };

    const render = (items, query) => {
        results.replaceChildren();
        if (!items.length) {
            setMessage("search-x", "No matching records", `Try another phrase for “${query}”.`);
            return;
        }

        const groups = new Map();
        items.forEach((item) => {
            if (!groups.has(item.group)) groups.set(item.group, []);
            groups.get(item.group).push(item);
        });

        groups.forEach((groupItems, groupName) => {
            const section = document.createElement("section");
            const heading = document.createElement("div");
            heading.className = "search-result-heading";
            heading.textContent = groupName;
            section.append(heading);

            groupItems.forEach((item) => {
                const link = document.createElement("a");
                link.href = item.url;
                link.setAttribute("role", "option");
                link.className = "search-result-item";

                const iconWrap = document.createElement("span");
                iconWrap.className = "search-result-icon";
                const icon = document.createElement("i");
                icon.setAttribute("data-lucide", item.icon || "search");
                iconWrap.append(icon);

                const copy = document.createElement("span");
                const title = document.createElement("strong");
                title.textContent = item.title;
                const meta = document.createElement("small");
                meta.textContent = `${item.type} · ${item.meta}`;
                copy.append(title, meta);

                const arrow = document.createElement("i");
                arrow.setAttribute("data-lucide", "arrow-up-right");
                arrow.className = "search-result-arrow";
                link.append(iconWrap, copy, arrow);
                section.append(link);
            });
            results.append(section);
        });
        open();
        lucide.createIcons({ nodes: [results] });
    };

    const runSearch = async () => {
        const query = input.value.trim();
        if (query.length < 2) {
            query.length === 1
                ? setMessage("command", "Keep typing", "Enter at least two characters to search the CMS.")
                : close();
            return;
        }

        controller?.abort();
        controller = new AbortController();
        setMessage("loader-circle", "Searching Udyam CMS", "Looking across customers, billing and website content…");

        try {
            const response = await fetch(`${endpoint}?q=${encodeURIComponent(query)}`, {
                headers: { "X-Requested-With": "XMLHttpRequest" },
                signal: controller.signal
            });
            if (!response.ok) throw new Error("Search failed");
            const payload = await response.json();
            render(Array.isArray(payload.results) ? payload.results : [], query);
        } catch (error) {
            if (error.name !== "AbortError") {
                setMessage("wifi-off", "Search is unavailable", "Please try again in a moment.");
            }
        }
    };

    input.addEventListener("input", () => {
        clearTimeout(timer);
        timer = setTimeout(runSearch, 220);
    });
    input.addEventListener("focus", () => {
        if (input.value.trim().length >= 2 && results.children.length) open();
    });
    input.addEventListener("keydown", (event) => {
        const links = [...results.querySelectorAll(".search-result-item")];
        if (event.key === "ArrowDown" || event.key === "ArrowUp") {
            event.preventDefault();
            if (!links.length) return;
            activeIndex = event.key === "ArrowDown"
                ? (activeIndex + 1) % links.length
                : (activeIndex - 1 + links.length) % links.length;
            links.forEach((link, index) => link.classList.toggle("is-active", index === activeIndex));
            links[activeIndex].scrollIntoView({ block: "nearest" });
        } else if (event.key === "Enter" && activeIndex >= 0 && links[activeIndex]) {
            window.location.href = links[activeIndex].href;
        } else if (event.key === "Escape") {
            close();
            input.blur();
        }
    });
    document.addEventListener("click", (event) => {
        if (!wrapper.contains(event.target)) close();
    });
    document.addEventListener("keydown", (event) => {
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === "k") {
            event.preventDefault();
            input.focus();
            input.select();
        }
    });
}

function initialiseHrClockAndModals() {
    const clocks = [...document.querySelectorAll("[data-hr-live-clock]")];
    if (clocks.length) {
        const startedAt = Date.now();
        const pad = (n) => String(n).padStart(2, "0");
        const renderClocks = () => {
            const delta = Math.max(0, Math.floor((Date.now() - startedAt) / 1000));
            clocks.forEach((node) => {
                const base = Number(node.getAttribute("data-base-seconds") || 0);
                const total = base + delta;
                const h = Math.floor(total / 3600);
                const m = Math.floor((total % 3600) / 60);
                const s = total % 60;
                node.textContent = `${pad(h)}:${pad(m)}:${pad(s)}`;
            });
        };
        renderClocks();
        window.setInterval(renderClocks, 1000);
    }

    const modal = document.getElementById("hrPunchOutModal");
    if (modal) {
        const setOpen = (open) => {
            modal.hidden = !open;
            if (open) {
                modal.querySelector("textarea")?.focus();
            }
        };
        document.querySelectorAll("[data-hr-punchout-open]").forEach((btn) => {
            btn.addEventListener("click", () => setOpen(true));
        });
        modal.querySelectorAll("[data-hr-punchout-close]").forEach((btn) => {
            btn.addEventListener("click", () => setOpen(false));
        });
        modal.addEventListener("click", (event) => {
            if (event.target === modal) setOpen(false);
        });
        document.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && !modal.hidden) setOpen(false);
        });
    }
}

function initialiseHrInactivityAndAutoPunchOut() {
    const policy = window.udyamHrPolicy;
    if (!policy || !policy.isStaffTracked || !policy.isOnline) return;

    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const postPolicy = (url) => fetch(url, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
        body: `_token=${encodeURIComponent(token)}`
    }).then((res) => res.ok ? res.json() : Promise.reject());

    let lastActivityAt = Date.now();
    let lastHeartbeatSentAt = Date.now();
    let lockedOut = false;

    const idleSeconds = Math.max(10, Number(policy.idleTimeoutSeconds || 600));
    const idleMs = idleSeconds * 1000;
    const serverOffsetMs = Number(policy.serverNowMs || Date.now()) - Date.now();
    const heartbeatIntervalMs = idleSeconds <= 60 ? 5000 : 20000;

    const markActivity = () => {
        if (lockedOut) return;
        const now = Date.now();
        lastActivityAt = now;
        if (now - lastHeartbeatSentAt >= heartbeatIntervalMs) {
            lastHeartbeatSentAt = now;
            postPolicy(policy.heartbeatUrl).catch(() => {});
        }
    };

    ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart', 'click', 'focus'].forEach((evt) => {
        window.addEventListener(evt, markActivity, {passive: true});
    });
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') markActivity();
    });

    const triggerOfflineLock = async (url, redirectUrl) => {
        if (lockedOut) return;
        lockedOut = true;
        try { await postPolicy(url); } catch (_) {}
        window.location.href = redirectUrl || window.location.href;
    };

    window.setInterval(() => {
        if (lockedOut) return;
        const now = Date.now();

        if (policy.autoPunchOutEnabled && policy.autoPunchOutAtMs) {
            const estServerNow = now + serverOffsetMs;
            if (estServerNow >= Number(policy.autoPunchOutAtMs)) {
                triggerOfflineLock(policy.syncPolicyUrl, policy.myAttendanceUrl);
                return;
            }
        }

        if (policy.idleEnabled && (now - lastActivityAt) >= idleMs) {
            triggerOfflineLock(policy.idleOfflineUrl, window.location.href);
        }
    }, 1000);
}
