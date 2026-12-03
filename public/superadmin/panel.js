(function () {
    var root = document.querySelector("[data-poll]");
    var menu = document.querySelector("[data-nav-open]");
    var sidebar = document.getElementById("sa-sidebar");
    var backdrop = document.querySelector("[data-nav-close]");

    function setNav(open) {
        if (!sidebar || !menu || !backdrop) return;
        sidebar.classList.toggle("is-open", open);
        backdrop.hidden = !open;
        menu.setAttribute("aria-expanded", open ? "true" : "false");
    }

    if (menu) {
        menu.addEventListener("click", function () {
            setNav(!sidebar.classList.contains("is-open"));
        });
        backdrop.addEventListener("click", function () { setNav(false); });
    }

    document.querySelectorAll("[data-tab]").forEach(function (button) {
        button.addEventListener("click", function () {
            var name = button.getAttribute("data-tab");
            document.querySelectorAll("[data-tab]").forEach(function (item) {
                item.classList.toggle("is-active", item === button);
            });
            document.querySelectorAll("[data-panel]").forEach(function (panel) {
                panel.hidden = panel.getAttribute("data-panel") !== name;
            });
        });
    });

    document.querySelectorAll("[data-copy]").forEach(function (button) {
        button.addEventListener("click", function () {
            var node = document.querySelector(button.getAttribute("data-copy"));
            if (!node || !navigator.clipboard) return;
            navigator.clipboard.writeText(node.textContent.trim()).then(function () {
                button.textContent = "Copied";
            });
        });
    });

    function escapeHtml(value) {
        return String(value == null ? "" : value).replace(/[&<>"']/g, function (ch) {
            return ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[ch];
        });
    }

    function drawChart(points) {
        var host = document.querySelector("[data-chart]");
        if (!host || !points || !points.length) return;
        var width = 640;
        var height = 200;
        var pad = 28;
        var max = 1;
        points.forEach(function (point) { max = Math.max(max, Number(point.value) || 0); });
        var step = (width - pad * 2) / Math.max(points.length - 1, 1);
        var coords = points.map(function (point, index) {
            var x = pad + index * step;
            var y = height - pad - ((Number(point.value) || 0) / max) * (height - pad * 2);
            return [x, y];
        });
        var line = coords.map(function (pair) { return pair.join(","); }).join(" ");
        var area = pad + "," + (height - pad) + " " + line + " " + coords[coords.length - 1][0] + "," + (height - pad);
        var labels = points.map(function (point, index) {
            return '<text x="' + coords[index][0] + '" y="' + (height - 6) + '" text-anchor="middle">' + escapeHtml(point.label) + "</text>";
        }).join("");
        host.innerHTML = '<svg viewBox="0 0 ' + width + " " + height + '" role="img" aria-label="Turnover"><polygon points="' + area + '" fill="rgba(59,130,246,.28)"></polygon><polyline points="' + line + '" fill="none" stroke="#2563eb" stroke-width="3"></polyline>' + labels + "</svg>";
    }

    var chartHost = document.querySelector("[data-chart]");
    if (chartHost) {
        try { drawChart(JSON.parse(chartHost.getAttribute("data-chart") || "[]")); } catch (error) {}
    }

    function paint(data) {
        if (!data || data.error) return;
        if (data.balance_usd) {
            document.querySelectorAll('[data-field="balance_usd"]').forEach(function (node) {
                node.textContent = "~ " + data.balance_usd + " USD";
            });
        }
        var header = document.querySelector('[data-field="header_balance"]');
        if (header && (data.balance_usd || data.total_usd)) {
            header.textContent = Number(data.balance_usd || data.total_usd).toFixed(2);
        }
        var payouts = document.querySelector('[data-field="payout_count"]');
        if (payouts && data.payout_count !== undefined) payouts.textContent = String(data.payout_count);
        var turnover = document.querySelector('[data-field="turnover_usd"]');
        if (turnover && data.turnover_usd) turnover.textContent = data.turnover_usd + " USD";
        if (data.chart) drawChart(data.chart);
        if (data.payment_status) {
            var topup = document.querySelector('[data-field="topup_status"]');
            if (topup) topup.textContent = data.payment_status;
        }
        var recent = document.querySelector("[data-recent]");
        if (recent && data.recent) {
            recent.innerHTML = data.recent.map(function (row) {
                return "<tr><td>" + escapeHtml(row.payment_id) + "</td><td>" + escapeHtml(row.order_id) + "</td><td>" + escapeHtml(row.price_amount) + " " + escapeHtml(row.price_currency) + '</td><td><span class="sa-status sa-status-' + escapeHtml(row.payment_status) + '">' + escapeHtml(row.payment_status) + "</span></td><td>" + escapeHtml(row.created_at) + "</td></tr>";
            }).join("") || '<tr><td colspan="5">No payments in this range.</td></tr>';
        }
        var body = document.querySelector("[data-payment-rows]");
        if (body && data.rows) {
            body.innerHTML = data.rows.map(function (row) {
                var sent = row.actually_paid !== "0" ? row.actually_paid : row.pay_amount;
                return '<tr data-open-payment="' + escapeHtml(row.payment_id) + '" tabindex="0"><td>' + escapeHtml(row.payment_id) + "</td><td>" + escapeHtml(row.order_id) + "</td><td>" + escapeHtml(row.price_amount) + " " + escapeHtml(row.price_currency) + "</td><td><div>" + escapeHtml(sent) + " " + escapeHtml(row.pay_currency) + '</div><div class="sa-muted">' + escapeHtml(row.outcome_amount) + " " + escapeHtml(row.outcome_currency) + '</div></td><td><span class="sa-status sa-status-' + escapeHtml(row.payment_status) + '">' + escapeHtml(row.payment_status) + "</span></td><td><div>" + escapeHtml(row.created_at) + '</div><div class="sa-muted">' + escapeHtml(row.updated_at) + "</div></td></tr>";
            }).join("") || '<tr><td colspan="6">No payments in this range.</td></tr>';
            bindPayments();
        }
    }

    function allowed(url) {
        try {
            var parsed = new URL(url, window.location.origin);
            return parsed.origin === window.location.origin
                && parsed.pathname.indexOf("/account.nowpayments.io/") === 0;
        } catch (error) {
            return false;
        }
    }

    function pollUrl() {
        if (!root) return null;
        var path = root.getAttribute("data-poll");
        if (!allowed(path)) return null;
        var url = new URL(path, window.location.origin);
        var range = root.getAttribute("data-range");
        var query = root.getAttribute("data-query");
        var status = root.getAttribute("data-status");
        var page = root.getAttribute("data-page");
        if (range) url.searchParams.set("range", range);
        if (query) url.searchParams.set("q", query);
        if (status) url.searchParams.set("status", status);
        if (page) url.searchParams.set("page", page);
        return url.pathname + url.search;
    }

    function poll(url) {
        if (!allowed(url)) return Promise.resolve();
        return fetch(url, { headers: { Accept: "application/json" }, credentials: "same-origin" })
            .then(function (response) { return response.ok ? response.json() : null; })
            .then(function (data) { if (data) paint(data); });
    }

    var timer = null;
    function arm() {
        if (!root) return;
        if (timer) clearInterval(timer);
        timer = setInterval(function () {
            if (!document.hidden) poll(pollUrl());
        }, 20000);
    }
    document.addEventListener("visibilitychange", function () {
        if (!document.hidden) poll(pollUrl());
    });
    var refresh = document.querySelector("[data-refresh]");
    if (refresh) refresh.addEventListener("click", function () { poll(pollUrl()); });
    arm();

    var dialog = document.getElementById("payment-dialog");
    var detailTimer = null;
    function bindPayments() {
        document.querySelectorAll("[data-open-payment]").forEach(function (row) {
            if (row.getAttribute("data-bound") === "1") return;
            row.setAttribute("data-bound", "1");
            var open = function () { showPayment(row.getAttribute("data-open-payment")); };
            row.addEventListener("click", open);
            row.addEventListener("keydown", function (event) {
                if (event.key === "Enter") open();
            });
        });
    }
    function showPayment(id) {
        if (!dialog || !/^[0-9]+$/.test(id || "")) return;
        var url = "/account.nowpayments.io/payments/" + id + ".json";
        var fill = function (data) {
            var fields = ["payment_id", "invoice_id", "order_id", "order_description", "payment_status", "pay_address", "payin_extra_id", "price_amount", "price_currency", "pay_amount", "pay_currency", "actually_paid", "outcome_amount", "outcome_currency", "payin_hash", "payout_hash", "created_at", "updated_at"];
            document.getElementById("payment-detail").innerHTML = fields.map(function (key) {
                return "<dt>" + key.replace(/_/g, " ") + "</dt><dd>" + escapeHtml(data[key]) + "</dd>";
            }).join("");
            return data;
        };
        fetch(url, { headers: { Accept: "application/json" }, credentials: "same-origin" })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                fill(data);
                dialog.showModal();
                if (detailTimer) clearInterval(detailTimer);
                if (!data.terminal) {
                    detailTimer = setInterval(function () {
                        if (document.hidden || !dialog.open) return;
                        fetch(url, { headers: { Accept: "application/json" }, credentials: "same-origin" })
                            .then(function (response) { return response.json(); })
                            .then(function (next) {
                                fill(next);
                                if (next.terminal && detailTimer) clearInterval(detailTimer);
                            });
                    }, 20000);
                }
            });
    }
    bindPayments();

    var topup = document.querySelector("[data-topup-status]");
    if (topup) {
        var topupId = topup.getAttribute("data-topup-status");
        setInterval(function () {
            if (!document.hidden && /^[0-9]+$/.test(topupId || "")) {
                poll("/account.nowpayments.io/custody/topups/" + topupId + ".json");
            }
        }, 20000);
    }

    var withdraw = document.querySelector('[data-panel="withdraw"]');
    if (withdraw) {
        var quote = withdraw.querySelector("[data-quote]");
        var preview = function () {
            var amount = withdraw.querySelector('[name="amount"]').value;
            var currency = withdraw.querySelector('[name="currency"]').value;
            var token = document.querySelector('meta[name="csrf-token"]');
            if (!amount || !currency || !token) return;
            var body = new FormData();
            body.set("amount", amount);
            body.set("currency", currency);
            fetch("/account.nowpayments.io/custody/withdraw/preview", {
                method: "POST",
                headers: { Accept: "application/json", "X-CSRF-TOKEN": token.content },
                body: body,
                credentials: "same-origin"
            }).then(function (response) { return response.ok ? response.json() : null; })
                .then(function (data) {
                    if (!data || !quote) return;
                    quote.textContent = "Available " + data.available + " " + data.currency + ". Network fee " + data.fee + ". Minimum " + data.minimum + ".";
                });
        };
        withdraw.querySelector('[name="amount"]').addEventListener("change", preview);
        withdraw.querySelector('[name="currency"]').addEventListener("change", preview);
    }
})();
