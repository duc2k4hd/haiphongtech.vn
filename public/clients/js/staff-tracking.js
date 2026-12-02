(() => {
    "use strict";

    const CFG = window.STConfig || null;
    if (!CFG) return;

    const STORAGE_USER_KEY = "st_user";
    const STORAGE_DEV_KEY = "st_device_id";
    const STORAGE_GEAR_DATE_KEY = "st_gear_unlocked_date";
    const STORAGE_INIT_REF_KEY = "st_initial_referrer";

    // Lưu initial_referrer của phiên tab (nếu vào từ Google Search)
    try {
        if (document.referrer && document.referrer.toLowerCase().includes("google.")) {
            sessionStorage.setItem(STORAGE_INIT_REF_KEY, document.referrer);
        }
    } catch (_) {}

    function getUser() {
        try {
            const raw = localStorage.getItem(STORAGE_USER_KEY) || sessionStorage.getItem(STORAGE_USER_KEY);
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            return parsed && parsed.emp_code && parsed.class_code ? parsed : null;
        } catch (_) {
            return null;
        }
    }

    function setUser(u) {
        try {
            const str = JSON.stringify(u);
            localStorage.setItem(STORAGE_USER_KEY, str);
            sessionStorage.setItem(STORAGE_USER_KEY, str);
        } catch (_) {}
    }

    function clearUserAndCaches() {
        try {
            localStorage.removeItem(STORAGE_USER_KEY);
            sessionStorage.removeItem(STORAGE_USER_KEY);
            localStorage.removeItem(STORAGE_GEAR_DATE_KEY);
            Object.keys(sessionStorage).forEach((k) => {
                if (k.startsWith("st_mission_v4_")) sessionStorage.removeItem(k);
            });
        } catch (_) {}
    }

    // FR-007: Device Fingerprint bền vững (hỗ trợ cả Desktop & Mobile)
    function getDeviceId() {
        try {
            const existing = localStorage.getItem(STORAGE_DEV_KEY);
            if (existing) return existing;
            const m = document.cookie.match(/(?:^|; )st_device_id=([^;]+)/);
            if (m && m[1]) {
                localStorage.setItem(STORAGE_DEV_KEY, decodeURIComponent(m[1]));
                return decodeURIComponent(m[1]);
            }
        } catch (_) {}

        let sig = [
            screen.width + "x" + screen.height,
            navigator.hardwareConcurrency || 0,
            navigator.deviceMemory || 0,
            Intl.DateTimeFormat().resolvedOptions().timeZone || "",
            navigator.language || "",
        ].join("|");

        try {
            const canvas = document.createElement("canvas");
            const ctx = canvas.getContext("2d");
            if (ctx) {
                ctx.textBaseline = "top";
                ctx.font = "14px Arial";
                ctx.fillText("HPT_FP", 2, 2);
                sig += "|" + canvas.toDataURL().slice(-32);
            }
        } catch (_) {}

        let hash = 0;
        for (let i = 0; i < sig.length; i++) {
            hash = ((hash << 5) - hash + sig.charCodeAt(i)) | 0;
        }
        const devId = "dev_" + Math.abs(hash).toString(36) + "_" + Math.random().toString(36).slice(2, 8);
        try {
            localStorage.setItem(STORAGE_DEV_KEY, devId);
            document.cookie = `${STORAGE_DEV_KEY}=${encodeURIComponent(devId)}; path=/; max-age=31536000; SameSite=Lax`;
        } catch (_) {}
        return devId;
    }

    let toastEl = null;
    let toastTimer = null;
    function showToast(text, durationSec) {
        if (!CFG.show_messages || !text) return;
        if (!toastEl) {
            toastEl = document.createElement("div");
            toastEl.className = "st_toast";
            document.body.appendChild(toastEl);
        }
        toastEl.textContent = text;
        toastEl.style.display = "block";
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => {
            if (toastEl) toastEl.style.display = "none";
        }, (durationSec || CFG.toast_duration || 5) * 1000);
    }

    function isGoogleReferrer() {
        const ref = (sessionStorage.getItem(STORAGE_INIT_REF_KEY) || document.referrer || "").toLowerCase();
        return ref.includes("google.");
    }

    // =========================================================================
    // TRACKING ENGINE (Chỉ chạy khi đã đăng nhập nhân sự - Khách vãng lai return ngay)
    // =========================================================================
    let trackingStarted = false;
    let dashboardModalOpen = false;

    async function checkMissionAndStart() {
        const user = getUser();
        if (!user || trackingStarted) return; // Guard khách vãng lai

        const pathKey = "st_mission_v4_" + CFG.assign_version + "_" + btoa(unescape(encodeURIComponent(location.pathname)));
        let mission = null;
        try {
            const cached = sessionStorage.getItem(pathKey);
            if (cached) mission = JSON.parse(cached);
        } catch (_) {}

        if (!mission) {
            try {
                const res = await fetch(`${CFG.api_base}/check-mission`, {
                    method: "POST",
                    headers: { "Content-Type": "application/json", "Accept": "application/json" },
                    body: JSON.stringify({
                        url: location.href,
                        emp_code: user.emp_code,
                        class_code: user.class_code,
                        team: user.team || "",
                        device_id: getDeviceId(),
                        referrer: document.referrer || "",
                        initial_referrer: sessionStorage.getItem(STORAGE_INIT_REF_KEY) || "",
                    }),
                });
                mission = await res.json();
                if (mission && mission.success) {
                    sessionStorage.setItem(pathKey, JSON.stringify(mission));
                }
            } catch (_) {
                showToast(CFG.messages.conn_failed);
                return;
            }
        }

        if (!mission || !mission.success) {
            const reasonMap = {
                already_done_today: CFG.messages.already_done,
                device_conflict_same_mission: CFG.messages.device_conflict,
                sunday_off: CFG.messages.sunday_off,
                holiday_off: CFG.messages.holiday_off,
                invalid_staff_credentials: CFG.messages.invalid_staff,
                specific_mismatch: CFG.messages.mismatch,
                general_mismatch: CFG.messages.mismatch,
                no_assignments: CFG.messages.no_assignments,
            };
            if (mission && mission.reason === "invalid_staff_credentials") {
                clearUserAndCaches();
            }
            if (mission && reasonMap[mission.reason]) {
                showToast(reasonMap[mission.reason]);
            }
            return;
        }

        if (!isGoogleReferrer()) {
            return;
        }

        trackingStarted = true;
        startTrackingLifecycle(user, mission.assignment_id, pathKey);
    }

    async function startTrackingLifecycle(user, assignmentId, pathKey) {
        let challengeToken = "";
        try {
            const cRes = await fetch(`${CFG.api_base}/challenge`);
            const cData = await cRes.json();
            challengeToken = cData.token || "";
        } catch (_) {}

        const sessionId = (crypto.randomUUID ? crypto.randomUUID() : ("sess_" + Date.now() + "_" + Math.random().toString(36).slice(2)));
        const events = [];
        const startedAt = Date.now();
        let activeSeconds = 0;
        let maxScroll = 0;
        let lastScrollTime = Date.now();
        let lastEventPush = 0;
        let sent = false;
        let confirmShown = false;
        let confirmBtn = null;

        function getOffset() {
            return Math.max(0, Math.floor((Date.now() - startedAt) / 1000));
        }

        function pushEvent(type, data) {
            if (events.length >= 150) return;
            events.push({ type, data: data || {}, offset: getOffset() });
        }

        function updateScrollDepth() {
            const docEl = document.documentElement;
            const totalH = Math.max(docEl.scrollHeight, document.body.scrollHeight) - window.innerHeight;
            const pct = totalH <= 0 ? 100 : Math.min(100, Math.round((window.scrollY / totalH) * 100));
            if (pct > maxScroll) {
                maxScroll = pct;
                lastScrollTime = Date.now();
                const now = Date.now();
                if (now - lastEventPush >= 150 || pct >= CFG.scroll_threshold) {
                    lastEventPush = now;
                    pushEvent("scroll", { depth: maxScroll });
                }
            }
        }

        let scrollDebounce = null;
        window.addEventListener("scroll", () => {
            clearTimeout(scrollDebounce);
            scrollDebounce = setTimeout(updateScrollDepth, 150);
        }, { passive: true });
        ["click", "copy", "paste"].forEach((evName) => {
            document.addEventListener(evName, () => pushEvent(evName, {}), { passive: true });
        });
        updateScrollDepth();

        function buildPayload() {
            return {
                session_id: sessionId,
                device_id: getDeviceId(),
                assignment_id: assignmentId,
                url: location.href,
                page_path: location.pathname,
                duration_seconds: activeSeconds,
                user_name: user.user_name || "",
                emp_code: user.emp_code,
                class_code: user.class_code,
                team: user.team || "",
                max_scroll: maxScroll,
                referrer: document.referrer || "",
                initial_referrer: sessionStorage.getItem(STORAGE_INIT_REF_KEY) || "",
                events,
                challenge: challengeToken,
                webdriver_flag: Boolean(navigator.webdriver),
            };
        }

        async function sendSession(useBeacon = false) {
            if (sent) return;
            sent = true;
            try { sessionStorage.removeItem(pathKey); } catch (_) {}

            const bodyStr = JSON.stringify(buildPayload());
            if (useBeacon && navigator.sendBeacon) {
                navigator.sendBeacon(`${CFG.api_base}/log`, new Blob([bodyStr], { type: "text/plain" }));
                return;
            }

            try {
                const res = await fetch(`${CFG.api_base}/log`, {
                    method: "POST",
                    headers: { "Content-Type": "application/json", "Accept": "application/json" },
                    body: bodyStr,
                });
                const data = await res.json();
                if (data && data.success) {
                    showToast(CFG.messages.success);
                    if (dashboardModalOpen) loadDashboardData();
                } else if (data && data.reason) {
                    const errMap = {
                        rate_limited: CFG.messages.rate_limited,
                        bot: CFG.messages.bot,
                        invalid_staff_credentials: CFG.messages.invalid_staff,
                        already_done_today: CFG.messages.already_done,
                        device_conflict_same_mission: CFG.messages.device_conflict,
                        sunday_off: CFG.messages.sunday_off,
                        holiday_off: CFG.messages.holiday_off,
                        missing_requirements: CFG.messages.missing_req,
                    };
                    if (data.reason === "invalid_staff_credentials") clearUserAndCaches();
                    showToast(errMap[data.reason] || CFG.messages.missing_req);
                }
            } catch (_) {
                showToast(CFG.messages.conn_failed);
            }
        }

        function showRandomConfirmButton() {
            if (confirmShown || sent) return;
            confirmShown = true;
            confirmBtn = document.createElement("button");
            confirmBtn.type = "button";
            confirmBtn.className = "st_confirm_btn_float";
            confirmBtn.textContent = CFG.messages.confirm_btn;
            const top = Math.max(80, Math.min(window.innerHeight - 120, Math.floor(Math.random() * (window.innerHeight - 200)) + 80));
            const left = Math.max(20, Math.min(window.innerWidth - 260, Math.floor(Math.random() * (window.innerWidth - 280)) + 20));
            confirmBtn.style.top = top + "px";
            confirmBtn.style.left = left + "px";
            confirmBtn.addEventListener("click", () => {
                confirmBtn.remove();
                sendSession(false);
            });
            document.body.appendChild(confirmBtn);
        }

        const ticker = setInterval(() => {
            if (sent) {
                clearInterval(ticker);
                return;
            }
            if (document.visibilityState !== "visible") return;

            const idleSec = (Date.now() - lastScrollTime) / 1000;
            if (CFG.scroll_idle_enabled && maxScroll < CFG.scroll_threshold && idleSec > CFG.scroll_idle_timeout) {
                showToast(CFG.messages.scroll_idle, 2);
                return;
            }

            activeSeconds++;
            if (activeSeconds % 10 === 0) pushEvent("heartbeat", { sec: activeSeconds });

            if (activeSeconds < CFG.onsite_threshold) {
                if (maxScroll >= CFG.scroll_threshold) {
                    const rem = CFG.onsite_threshold - activeSeconds;
                    showToast((CFG.messages.countdown || "").replace("{seconds}", rem), 2);
                } else {
                    showToast((CFG.messages.scroll_prompt || "").replace("{percent}", maxScroll).replace("{target}", CFG.scroll_threshold), 2);
                }
                return;
            }

            if (maxScroll < CFG.scroll_threshold) {
                showToast((CFG.messages.scroll_prompt || "").replace("{percent}", maxScroll).replace("{target}", CFG.scroll_threshold), 2);
                return;
            }

            clearInterval(ticker);
            if (CFG.require_confirm) {
                showRandomConfirmButton();
            } else {
                sendSession(false);
            }
        }, 1000);

        window.addEventListener("pagehide", () => {
            if (!sent && activeSeconds >= CFG.onsite_threshold && maxScroll >= CFG.scroll_threshold && !CFG.require_confirm) {
                sendSession(true);
            }
        });
    }

    // =========================================================================
    // UI POPUP (GEAR BUTTON + PASSWORD + LOGIN + DASHBOARD)
    // =========================================================================
    let modalBackdrop = null;
    let currentTab = "missions";
    let historyPage = 1;

    function ensureModalContainer() {
        if (modalBackdrop) return modalBackdrop;
        modalBackdrop = document.createElement("div");
        modalBackdrop.className = "st_modal_backdrop";
        modalBackdrop.innerHTML = `<div class="st_modal_box" role="dialog" aria-modal="true"><div class="st_modal_header"><h3 class="st_modal_title">Bảng điều khiển Nhân sự</h3><button type="button" class="st_modal_close" aria-label="Đóng">✕</button></div><div class="st_modal_body" id="stModalBody"></div></div>`;
        modalBackdrop.querySelector(".st_modal_close").addEventListener("click", closeModal);
        modalBackdrop.addEventListener("click", (e) => {
            if (e.target === modalBackdrop) closeModal();
        });
        document.body.appendChild(modalBackdrop);
        return modalBackdrop;
    }

    function closeModal() {
        dashboardModalOpen = false;
        if (modalBackdrop) modalBackdrop.classList.remove("is_open");
    }

    function openGearOrPopup() {
        const unlockedDate = localStorage.getItem(STORAGE_GEAR_DATE_KEY);
        if (unlockedDate !== CFG.today) {
            renderGearPasswordModal();
            return;
        }
        const user = getUser();
        if (!user) {
            renderLoginModal();
        } else {
            renderDashboardModal();
        }
    }

    function renderGearPasswordModal() {
        const wrap = ensureModalContainer();
        wrap.querySelector(".st_modal_box").classList.add("st_modal_sm");
        wrap.querySelector(".st_modal_title").textContent = "Xác thực bảo mật";
        const body = wrap.querySelector("#stModalBody");
        body.innerHTML = `
            <form id="stGearPwForm">
                <div class="st_form_group">
                    <label class="st_form_label">Nhập mật khẩu mở bảng điều khiển</label>
                    <input type="password" class="st_input" id="stGearPwInput" required placeholder="Nhập mật khẩu...">
                </div>
                <div id="stGearPwErr" style="color:#dc2626;font-size:12.5px;margin-bottom:8px;"></div>
                <button type="submit" class="st_btn st_btn_primary" style="width:100%;">Mở khóa</button>
            </form>
        `;
        wrap.classList.add("is_open");
        body.querySelector("#stGearPwForm").addEventListener("submit", async (e) => {
            e.preventDefault();
            const pw = body.querySelector("#stGearPwInput").value;
            const errEl = body.querySelector("#stGearPwErr");
            errEl.textContent = "";
            try {
                const res = await fetch(`${CFG.api_base}/verify-gear-password`, {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({ password: pw }),
                });
                const data = await res.json();
                if (data.success) {
                    localStorage.setItem(STORAGE_GEAR_DATE_KEY, CFG.today);
                    const user = getUser();
                    if (!user) renderLoginModal();
                    else renderDashboardModal();
                } else {
                    errEl.textContent = data.error || "Mật khẩu không đúng.";
                }
            } catch (_) {
                errEl.textContent = "Lỗi kết nối máy chủ.";
            }
        });
    }

    function renderLoginModal() {
        const wrap = ensureModalContainer();
        wrap.querySelector(".st_modal_box").classList.add("st_modal_sm");
        wrap.querySelector(".st_modal_title").textContent = "Đăng nhập Nhân sự";
        const body = wrap.querySelector("#stModalBody");
        body.innerHTML = `
            <form id="stLoginForm">
                <div class="st_form_group">
                    <label class="st_form_label">Mã nhân viên</label>
                    <input type="text" class="st_input" id="stEmpCodeInput" required placeholder="VD: NV001">
                </div>
                <div class="st_form_group">
                    <label class="st_form_label">Mã lớp / Nhóm</label>
                    <input type="text" class="st_input" id="stClassCodeInput" required placeholder="VD: LOP1">
                </div>
                <div id="stLoginErr" style="color:#dc2626;font-size:12.5px;margin-bottom:8px;"></div>
                <button type="submit" class="st_btn st_btn_primary" style="width:100%;">Xác nhận đăng nhập</button>
            </form>
        `;
        wrap.classList.add("is_open");
        body.querySelector("#stLoginForm").addEventListener("submit", async (e) => {
            e.preventDefault();
            const emp = body.querySelector("#stEmpCodeInput").value.trim();
            const cls = body.querySelector("#stClassCodeInput").value.trim();
            const errEl = body.querySelector("#stLoginErr");
            errEl.textContent = "";
            try {
                const res = await fetch(`${CFG.api_base}/verify-staff`, {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({ emp_code: emp, class_code: cls }),
                });
                const data = await res.json();
                if (data.success) {
                    setUser({
                        emp_code: data.emp_code,
                        class_code: data.class_code,
                        user_name: data.user_name,
                        team: data.team,
                    });
                    setTimeout(() => {
                        renderDashboardModal();
                        checkMissionAndStart();
                    }, 800);
                } else {
                    errEl.textContent = data.error || "Thông tin không chính xác.";
                }
            } catch (_) {
                errEl.textContent = "Lỗi kết nối máy chủ.";
            }
        });
    }

    function renderDashboardModal() {
        const user = getUser();
        if (!user) return renderLoginModal();

        dashboardModalOpen = true;
        const wrap = ensureModalContainer();
        wrap.querySelector(".st_modal_box").classList.remove("st_modal_sm");
        wrap.querySelector(".st_modal_title").textContent = `${user.user_name} (${user.emp_code} - ${user.team || user.class_code})`;
        const body = wrap.querySelector("#stModalBody");
        body.innerHTML = `
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
                <div class="st_tabs" style="margin:0;border:0;padding:0;">
                    <button type="button" class="st_tab_btn ${currentTab === "missions" ? "is_active" : ""}" data-st-tab="missions">Nhiệm vụ</button>
                    <button type="button" class="st_tab_btn ${currentTab === "money" ? "is_active" : ""}" data-st-tab="money">Tiền thưởng</button>
                    <button type="button" class="st_tab_btn ${currentTab === "history" ? "is_active" : ""}" data-st-tab="history">Lịch sử hôm nay</button>
                </div>
                <button type="button" class="st_btn st_btn_light" id="stLogoutBtn" style="font-size:12px;padding:6px 10px;">Đăng xuất</button>
            </div>
            <div id="stDashContent"><p style="color:#64748b;">Đang tải dữ liệu...</p></div>
        `;
        wrap.classList.add("is_open");

        body.querySelectorAll("[data-st-tab]").forEach((btn) => {
            btn.addEventListener("click", () => {
                currentTab = btn.dataset.stTab;
                renderDashboardModal();
            });
        });

        body.querySelector("#stLogoutBtn").addEventListener("click", () => {
            if (!confirm("Bạn có chắc muốn đăng xuất khỏi thiết bị này?")) return;
            clearUserAndCaches();
            renderLoginModal();
        });

        loadDashboardData();
    }

    async function loadDashboardData() {
        const user = getUser();
        const contentEl = document.getElementById("stDashContent");
        if (!user || !contentEl) return;

        if (currentTab === "history") {
            try {
                const res = await fetch(`${CFG.api_base}/member-history`, {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({ emp_code: user.emp_code, class_code: user.class_code, page: historyPage, per_page: 5 }),
                });
                const d = await res.json();
                if (!d.success) {
                    contentEl.innerHTML = `<p style="color:#dc2626;">${d.error || "Không tải được lịch sử."}</p>`;
                    return;
                }
                const rows = (d.logs || []).map((l) => `
                    <div class="st_link_row">
                        <span style="word-break:break-all;">${l.page_path}</span>
                        <span style="white-space:nowrap;color:#64748b;">${l.duration}s • ${l.max_scroll}% • ${l.time}</span>
                    </div>
                `).join("") || `<p style="color:#64748b;">Chưa có lượt hợp lệ nào trong hôm nay.</p>`;
                contentEl.innerHTML = `
                    <p style="font-size:12px;color:#64748b;margin-top:0;">Số liệu và lịch sử chỉ tính trong ngày hôm nay (${d.total_items || 0} lượt).</p>
                    ${rows}
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:10px;">
                        <button type="button" class="st_btn st_btn_light" id="stHistPrev" ${d.current_page <= 1 ? "disabled" : ""}>Trước</button>
                        <span style="font-size:12px;">Trang ${d.current_page} / ${d.total_pages}</span>
                        <button type="button" class="st_btn st_btn_light" id="stHistNext" ${d.current_page >= d.total_pages ? "disabled" : ""}>Sau</button>
                    </div>
                `;
                contentEl.querySelector("#stHistPrev")?.addEventListener("click", () => { historyPage--; loadDashboardData(); });
                contentEl.querySelector("#stHistNext")?.addEventListener("click", () => { historyPage++; loadDashboardData(); });
            } catch (_) {
                contentEl.innerHTML = `<p style="color:#dc2626;">Lỗi kết nối máy chủ.</p>`;
            }
            return;
        }

        try {
            const res = await fetch(`${CFG.api_base}/member-dashboard`, {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ emp_code: user.emp_code, class_code: user.class_code }),
            });
            const d = await res.json();
            if (!d.success) {
                contentEl.innerHTML = `<p style="color:#dc2626;">${d.error || "Không tải được dữ liệu."}</p>`;
                return;
            }

            if (currentTab === "money") {
                const bank = d.bank_account || {};
                const bankInfo = bank.account_number
                    ? `<div class="st_mission_card"><strong>Tài khoản nhận tiền:</strong> ${bank.bank_code} - ${bank.account_number} (${bank.account_name})</div>`
                    : `<div class="st_mission_card" style="border-color:#fca5a5;background:#fef2f2;color:#991b1b;">Chưa cập nhật số tài khoản ngân hàng. Vui lòng liên hệ Admin.</div>`;
                const ps = d.payout_summary || {};
                const fmt = (n) => Number(n || 0).toLocaleString("vi-VN") + "đ";
                const paidRows = (ps.paid_list || []).map((p) => `<div class="st_link_row"><span>${p.assignment_title} (${p.period_value})</span><strong>${fmt(p.paid_amount)} • ${p.paid_at}</strong></div>`).join("") || `<p style="color:#64748b;font-size:12.5px;">Chưa có đợt chuyển khoản nào.</p>`;
                const unpaidRows = (ps.unpaid_list || []).map((p) => `<div class="st_link_row"><span>${p.assignment_title} (${p.period_value})</span><strong>${fmt(p.pending_amount)}</strong></div>`).join("") || `<p style="color:#64748b;font-size:12.5px;">Không có tiền chờ thanh toán.</p>`;
                contentEl.innerHTML = `
                    ${bankInfo}
                    <div class="st_payout_cards">
                        <div class="st_payout_card"><div style="font-size:12px;color:#64748b;">Đã chuyển khoản</div><strong style="font-size:17px;color:#16a34a;">${fmt(ps.paid_total)}</strong></div>
                        <div class="st_payout_card"><div style="font-size:12px;color:#64748b;">Chờ thanh toán</div><strong style="font-size:17px;color:#1e73be;">${fmt(ps.unpaid_total)}</strong></div>
                    </div>
                    <h4 style="margin:8px 0 6px;font-size:13px;">Các đợt đã chuyển khoản</h4>${paidRows}
                    <h4 style="margin:12px 0 6px;font-size:13px;">Tiền chờ thanh toán</h4>${unpaidRows}
                `;
                return;
            }

            // Tab Nhiệm vụ
            const renderMission = (m, isDone) => {
                const pct = m.kpi_target > 0 ? Math.min(100, Math.round((m.achieved / m.kpi_target) * 100)) : 0;
                const linksHtml = isDone
                    ? `<div style="color:#16a34a;font-weight:600;font-size:12.5px;">✓ Đã hoàn thành chỉ tiêu hôm nay${m.today_is_manual ? " (Admin đã duyệt)" : ""}.</div>`
                    : (m.off_reason
                        ? `<div style="color:#d97706;font-size:12.5px;">Hôm nay tạm nghỉ (${m.off_reason}).</div>`
                        : (m.pending_links || []).map((lk) => `
                            <div class="st_link_row">
                                <a href="${lk.url}" target="_blank" style="color:#1e73be;text-decoration:none;word-break:break-word;">${lk.name}</a>
                                <button type="button" class="st_btn st_btn_light st_copy_kw" data-kw="${lk.keyword.replace(/"/g, "&quot;")}" style="padding:4px 8px;font-size:11.5px;white-space:nowrap;">Copy mã</button>
                            </div>
                        `).join("") || `<div style="color:#64748b;font-size:12.5px;">Chạy các sản phẩm theo cấu hình nhiệm vụ trên website.</div>`);

                return `
                    <div class="st_mission_card">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                            <strong>${m.title}</strong>
                            <span style="font-size:12px;color:#64748b;">Hôm nay: ${m.today_achieved}/${m.daily_limit}</span>
                        </div>
                        <div class="st_progress_bar"><div class="st_progress_fill" style="width:${pct}%"></div></div>
                        <div style="font-size:12px;color:#64748b;margin-bottom:8px;">Tổng kỳ (${m.start_date} → ${m.end_date}): ${m.achieved}/${m.kpi_target}</div>
                        ${linksHtml}
                    </div>
                `;
            };

            const activeHtml = (d.active_missions || []).map((m) => renderMission(m, false)).join("");
            const doneHtml = (d.completed_missions || []).map((m) => renderMission(m, true)).join("");
            const futureHtml = (d.future_missions || []).map((m) => `<div class="st_mission_card"><strong>${m.title}</strong><div style="font-size:12px;color:#64748b;">Sắp tới: ${m.start_date} → ${m.end_date}</div></div>`).join("");

            contentEl.innerHTML = `
                <p style="font-size:12px;color:#64748b;margin-top:0;">Số liệu và lịch sử chỉ tính trong ngày hôm nay.</p>
                ${activeHtml}${doneHtml}${futureHtml || ""}
                ${(!activeHtml && !doneHtml && !futureHtml) ? '<p style="color:#64748b;">Hiện chưa có nhiệm vụ nào được giao.</p>' : ""}
            `;

            contentEl.querySelectorAll(".st_copy_kw").forEach((btn) => {
                btn.addEventListener("click", () => {
                    const kw = btn.dataset.kw || "";
                    navigator.clipboard?.writeText(kw);
                    btn.textContent = "Đã copy ✓";
                    btn.closest(".st_link_row")?.classList.add("is_interacted");
                });
            });
        } catch (_) {
            contentEl.innerHTML = `<p style="color:#dc2626;">Lỗi kết nối máy chủ.</p>`;
        }
    }

    function initGearButton() {
        const btn = document.createElement("button");
        btn.type = "button";
        btn.className = "st_gear_btn";
        btn.setAttribute("aria-label", "Bảng điều khiển nhân sự");
        btn.innerHTML = `<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>`;
        btn.addEventListener("click", openGearOrPopup);
        document.body.appendChild(btn);
    }

    document.addEventListener("DOMContentLoaded", () => {
        initGearButton();
        checkMissionAndStart();
    });
})();
