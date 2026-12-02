/* Offline fixtures. JET-PS9 runs its registered scripts with intercepted AJAX. */
(() => {
    const { page, mode, reference, quotes } = window.jetFrontFixture;
    const params = new URLSearchParams(location.search);
    const view = params.get("view") || "verify";
    const channel = params.get("channel") === "card" ? "card" : "regular";
    const requests = [];
    const orderability = [];
    const byId = (id) => document.getElementById(id);
    const delay = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
    const visible = (element) => !!element?.getClientRects().length;
    const assert = (condition, message) => { if (!condition) throw new Error(message); };
    const dimensions = (element) => {
        const { width, height, x, y } = element.getBoundingClientRect();
        const { fontSize, fontFamily, color, backgroundColor, borderTopColor, borderRadius, borderTopWidth } = getComputedStyle(element);
        return Object.fromEntries(Object.entries({ width, height, x, y, fontSize, fontFamily, color, backgroundColor, borderTopColor,
            borderRadius, borderTopWidth }).map(([key, value]) => [key, typeof value === "number" ? Math.round(value * 10) / 10 : value]));
    };
    const fields = ["priceall", "total_credit_price", "vnoska", "gpr", "glp", "obshto"];
    const popup = () => byId("jet-product-popup-container");
    const trigger = (kind) => byId(kind === "card" ? "btn_jet_card" : "btn_jet");
    const prefix = (kind) => page === "checkout" && kind === "card" ? "jet_card_" : "jet_";
    const field = (kind, name) => byId(prefix(kind) + (page !== "checkout" && name === "vnoska" ? "vnoska_popup" : name));
    const show = (element, value) => { element.style.display = value ? "block" : "none"; };
    const checkbox = (id) => { if (!byId(id).checked) byId(id).click(); };
    const setVisibility = () => {
        document.querySelectorAll('input[name="payment-option"]').forEach((input) => {
            byId("pay-with-" + input.id + "-form").hidden = !input.checked;
        });
    };
    const take = (controller) => {
        const index = requests.findIndex((request) => request.url.endsWith("=" + controller));
        assert(index >= 0, "Missing " + controller + " request");
        return requests.splice(index, 1)[0];
    };
    const respond = (kind, down, req = take("JetCalculate")) => {
        assert(Number(req.data.jet_card) === Number(kind === "card") && Number(req.data.jet_parva) === Number(down),
            "Wrong financing channel or first installment");
        const quote = { ...quotes[kind][down], jet_expires: Date.now() / 1000 + 300 };
        req.success(quote);
        if (quote.success === "success") {
            fields.forEach((name) => {
                assert(field(kind, name).textContent === quote["jet_" + name], "Incorrect authoritative " + name);
            });
        }
    };

    if (!reference) {
        const events = new Map();
        window.prestashop = { urls: { base_url: "https://fixture.invalid/" }, on: (name, callback) => events.set(name, callback) };
        jQuery.ajax = (request) => requests.push(request);
        if (page === "checkout") {
            document.addEventListener("change", setVisibility);
            jQuery(document.body).on("click", "#payment-confirmation button", () => {
                const radio = document.querySelector('input[name="payment-option"]:checked');
                const form = byId("pay-with-" + radio.id + "-form").querySelector("form");
                orderability.push((allowed) => {
                    if (allowed) jQuery(form).trigger("submit");
                    else events.get("orderConfirmationErrors")();
                });
            });
        }
    }

    const record = (kind) => {
        const control = field(kind, "parva");
        const form = page === "checkout"
            ? control.closest(".jet_panel") : popup().querySelector(".modalpayment-content_jet");
        assert(visible(form) && visible(control), "Financing panel is hidden");
        assert(form.scrollWidth <= form.clientWidth + 1, "Financing panel overflows");
        assert(document.documentElement.scrollWidth <= document.documentElement.clientWidth, "Page overflows");
        assert(getComputedStyle(control).fontFamily.includes("Roboto Condensed"), "Financing font differs");
        if (!reference && page !== "checkout") {
            const close = byId("back_jetcredit");
            close.scrollIntoView({ block: "end" });
            const { top, bottom } = close.getBoundingClientRect();
            assert(top >= 0 && bottom <= innerHeight, "Calculator close control is unreachable");
            popup().scrollTop = 0;
        }
        if (page !== "checkout" && innerWidth <= 767) {
            assert(Math.abs(control.getBoundingClientRect().width - (form.clientWidth - 24)) < 1,
                "Mobile calculator controls do not fill the reference row");
        }
        const button = form.querySelector(".jet_button_preizcisli");
        const label = control.closest(".jet_row").querySelector(".jet_column_left");
        return {
            viewport: innerWidth, panel: dimensions(form), input: dimensions(control), label: dimensions(label),
            apply: dimensions(button), firstRow: getComputedStyle(control.closest(".jet_row")).flexDirection,
            financed: field(kind, "total_credit_price").textContent, installment: field(kind, "vnoska").textContent,
        };
    };
    const open = (kind, down) => {
        const quote = quotes[kind][down];
        if (reference) {
            if (page === "checkout") {
                document.querySelectorAll("[data-reference-channel]").forEach((node) => {
                    node.hidden = node.dataset.referenceChannel !== (kind === "card" ? "jet_card" : "jet");
                });
            } else {
                show(popup(), true);
                show(byId("jet_step_1"), true);
                show(byId("jet_step_2"), false);
            }
            field(kind, "parva").value = down;
            fields.forEach((name) => { field(kind, name).textContent = quote["jet_" + name]; });
            return;
        }

        requests.length = 0;
        if (page === "checkout") {
            const radio = byId(kind === "card" ? "payment-option-2" : "payment-option-1");
            field(kind, "parva").value = "0";
            radio.click();
            respond(kind, "0");
        } else {
            byId("jet_parva").value = "0";
            trigger(kind).click();
            assert(visible(popup()) && document.activeElement === byId("jet_parva"), "Calculator and focus must open together");
            assert(visible(popup().querySelector(".jet_offer_loader")), "Calculator recalculation indicator");
            respond(kind, "0");
            assert(!visible(popup().querySelector(".jet_offer_loader")), "Recalculation indicator did not clear");
        }
        if (down !== "0") {
            field(kind, "parva").value = down;
            const button = page === "checkout"
                ? byId(kind === "card" ? "jet_card_btn_preizcisli" : "btn_preizcisli") : byId("btn_preizcisli");
            button.click();
            const message = page === "checkout" ? "loader_message" : "financial_message";
            assert(byId(prefix(kind) + message).textContent === "Преизчисляване…", "Pending Bulgarian copy");
            respond(kind, down);
        }
    };
    const application = () => {
        if (reference) {
            show(byId("jet_step_1"), false);
            show(byId("jet_step_2"), true);
        } else {
            checkbox("uslovia");
            checkbox("uslovia1");
            byId("buy_jetcredit").click();
            assert(document.activeElement === byId("jet_name"), "Application focus did not move to first field");
        }
        assert(visible(byId("jet_name")), "Application form is hidden");
        return dimensions(byId("jet_name"));
    };

    const recalculate = (kind) => byId(page === "checkout" && kind === "card" ? "jet_card_btn_preizcisli" : "btn_preizcisli").click();
    const edit = (control, value, event = "input") => {
        control.value = value;
        control.dispatchEvent(new Event(event, { bubbles: true }));
    };

    const verifyDownPayment = async (kind) => {
        const input = field(kind, "parva");
        const proceed = byId("buy_jetcredit");
        const submit = byId("buy2_jetcredit");
        checkbox("uslovia");
        checkbox("uslovia1");
        assert(!proceed.disabled, "Zero down payment must have a verified offer");
        recalculate(kind);
        const stale = take("JetCalculate");
        edit(input, "25.50");
        stale.success(quotes[kind]["0"]);
        assert(proceed.disabled && submit.disabled && requests.length === 0, "Previous offer survived input or input did not debounce");
        await delay(275);
        respond(kind, "25.50");
        assert(!proceed.disabled, "Automatic quote did not authorize continuation");
        edit(input, "25.50", "change");
        await delay(275);
        assert(requests.length === 0, "Committing an already calculated edit issued a duplicate request");

        edit(input, "-1");
        edit(input, "-1", "change");
        recalculate(kind);
        respond(kind, "-1");
        assert(proceed.disabled && submit.disabled, "Invalid down payment authorized a submission");
        await delay(275);
        assert(requests.length === 0, "The manual button did not consume the scheduled calculation");

        edit(input, "0", "change");
        await delay(275);
        respond(kind, "0");
        assert(!proceed.disabled, "Change alone did not restore an offer for zero down payment");
        edit(input, "25.50");
        edit(input, "25.50", "change");
        await delay(275);
        respond(kind, "25.50");
        assert(requests.length === 0 && !proceed.disabled, "Input followed by change must request exactly one verified offer");
    };

    const verifyAddress = () => {
        const address = byId("jet_address");
        const message = byId("jet_address_error");
        const inputs = [...byId("jet_step_2").querySelectorAll('input[type="text"]')];
        const style = (input) => {
            const css = getComputedStyle(input);
            return ["height", "padding", "font", "border", "borderRadius", "boxSizing"].map((key) => css[key]).join("|");
        };
        const measured = dimensions(address);
        assert(inputs.every((input) => dimensions(input).height === measured.height && style(input) === style(address)),
            "Address dimensions or field styling differ");
        inputs.forEach((input) => edit(input, ""));
        checkbox("uslovia2");
        byId("buy2_jetcredit").click();
        assert(document.activeElement === byId("jet_name"), "Focus must go to the first invalid field");
        assert(address.matches(".error[aria-invalid=true]:required") && message.textContent === "" && !visible(message)
            && getComputedStyle(address).borderTopColor === getComputedStyle(byId("jet_name")).borderTopColor
            && dimensions(address).height === measured.height, "Empty Address must show the standard invalid border without a layout change or message");
        for (const [name, value] of Object.entries({
            name: "Примерно", lastname: "Лице", egn: "0001010003",
            phone: "0000000000", email: "fixture@example.invalid",
        })) {
            byId("jet_" + name).click();
            edit(byId("jet_" + name), value);
        }
        byId("buy2_jetcredit").click();
        assert(document.activeElement === address && requests.length === 0, "Missing Address must receive focus and block submission");
        edit(address, "<невалиден>");
        assert(address.matches(".error[aria-invalid=true]") && visible(message), "Malformed Address feedback was lost");
        edit(address, "ул. Примерна 1");
        assert(address.matches("[aria-invalid=false]:not(.error)") && !visible(message) && style(address) === style(inputs[0]),
            "Editing a valid Address did not restore the common presentation");
        return measured;
    };

    const verifyCheckoutOverlays = (kind) => {
        const panel = field(kind, "parva").closest(".jet_panel");
        const form = panel.closest("form");
        const message = byId(prefix(kind) + "loader_message");
        const error = byId(prefix(kind) + "financial_message");
        const other = byId(prefix(kind === "card" ? "regular" : "card") + "loader_message");
        const geometry = () => [panel, ...panel.querySelectorAll(".jet_row, input, select, button")]
            .map((node) => JSON.stringify(node.getBoundingClientRect())).join();
        const baseline = geometry();
        const verify = (copy) => {
            const rect = panel.getBoundingClientRect();
            const overlay = message.getBoundingClientRect();
            const css = getComputedStyle(message);
            const centered = Math.abs(rect.x + rect.width / 2 - overlay.x - overlay.width / 2) < 1
                && Math.abs(rect.y + rect.height / 2 - overlay.y - overlay.height / 2) < 1;
            assert(visible(message) && message.textContent === copy && message.getAttribute("role") === "status",
                "Active Checkout status copy or announcement is missing");
            assert(centered && message.offsetParent === panel && css.position === "absolute" && css.pointerEvents === "none"
                && css.alignItems === "center" && css.justifyContent === "center" && css.flexDirection === "column"
                && getComputedStyle(message, "::before").width === "48px", "Checkout loader is not centered inside the financing panel");
            assert(geometry() === baseline && document.querySelectorAll("[data-jet-pending]").length === 1 && other.hidden,
                "Loader changed the layout, overlapped another loader or affected the inactive option");
            return dimensions(message);
        };
        recalculate(kind);
        const recalculation = verify("Преизчисляване…");
        take("JetCalculate").error();
        assert(message.hidden && !message.hasAttribute("data-jet-pending") && visible(error),
            "Calculation error must clear the loader and remain visible");
        recalculate(kind);
        respond(kind, "25.50");
        assert(message.hidden && geometry() === baseline, "Successful recalculation did not restore the original layout");

        edit(field(kind, "egn"), "0001010003");
        checkbox(prefix(kind) + "uslovia");
        checkbox(prefix(kind) + "uslovia1");
        const confirm = byId("payment-confirmation").querySelector("button");
        const posts = [];
        form.addEventListener("formdata", ({ formData }) => posts.push(formData));
        confirm.click();
        orderability.shift()(false);
        assert(message.hidden && !posts.length && !requests.length, "Orderability rejection left the loader or authorized a POST");
        confirm.click();
        orderability.shift()(true);
        verify("Преизчисляване…");
        respond(kind, "25.50");
        const submission = verify("Изпращане на заявката. Моля, изчакайте…");
        confirm.click();
        assert(posts.length === 1 && !orderability.length && !requests.length
            && posts[0].get(prefix(kind) + "offer") === quotes[kind]["25.50"].jet_offer,
            "Native continuation must serialize the verified offer exactly once");
        window.dispatchEvent(new PageTransitionEvent("pagehide"));
        assert(message.hidden && geometry() === baseline && !document.querySelector("[data-jet-pending]"),
            "Checkout loader did not clear on pagehide");

        byId("payment-option-3").click();
        assert(visible(byId("pay-with-payment-option-3-form")) && !document.querySelector("[data-jet-pending]"),
            "An unrelated payment option was affected by a JET loader");
        window.dispatchEvent(new PageTransitionEvent("pageshow", { persisted: true }));
        const quote = quotes[kind]["25.50"];
        take("JetCalculate").success({
            success: "success", jet_source: quote.jet_source, jet_allowed_terms: quote.jet_allowed_terms,
            jet_schemes: Object.fromEntries(["regular", "card"].map((item) => [
                prefix(item).slice(0, -1), { valid: true, calculation: quotes[item]["25.50"] },
            ])),
        });
        return { recalculation, submission };
    };
    const preview = () => {
        if (page === "checkout") return null;
        if (reference || page === "product") {
            if (!reference) {
                open("regular", "0");
                byId("back_jetcredit").click();
            }
            for (const [kind, suffix] of [["regular", ""], ["card", "_card"]]) {
                const amount = byId("jet_vnoska" + suffix);
                if (reference) {
                    byId("jet_vnoski_text" + suffix).textContent = "12";
                    amount.textContent = quotes[kind]["0"].jet_vnoska;
                    const row = amount.closest(".jet_button_installment");
                    if (row) row.style.display = "";
                }
            }
        }
        const measurements = {};
        for (const kind of ["regular", "card"]) {
            const button = trigger(kind);
            const suffix = kind === "card" ? "_card" : "";
            const amount = byId("jet_vnoska" + suffix);
            const installment = amount.closest("p, .jet_wide_button_text");
            const logo = mode === "wide" ? button.querySelector("img") : button.querySelector("img") || button;
            assert(visible(button) && visible(installment) && logo.naturalWidth > 0, "Missing Standard/Custom channel, logo or installment");
            assert(installment.textContent.trim().includes("12 x ") && installment.textContent.trim().endsWith(" евро"), "Installment format");
            measurements[kind] = { logo: dimensions(logo), installment: dimensions(installment), trigger: dimensions(button) };
        }
        assert(measurements.card.trigger.y > measurements.regular.trigger.y, "Channels must be stacked");
        return measurements;
    };

    const verifyBasketConflict = (kind) => {
        const calculate = byId("btn_preizcisli");
        calculate.click();
        take("JetCalculate").success({ success: "unsuccess", code: "different_rates", jet_source: quotes[kind]["25.50"].jet_source });
        const dialog = byId("jet_basket_scheme_dialog");
        assert(dialog?.open && dialog.clientWidth <= Math.min(420, innerWidth - 32), "Responsive basket-conflict dialog");
        assert(dialog.querySelector("h3").textContent === "Информация"
            && byId("jet_basket_scheme_text").textContent === "За избраните условия продуктите в количката не могат да бъдат закупени заедно на изплащане. Моля, изберете друг срок или условия."
            && byId("jet_basket_scheme_hint").textContent === "Ако желаете, можете да закупите на изплащане всеки продукт поотделно.",
        "Exact basket-conflict notice");
        const close = dialog.querySelector("button");
        assert(close.textContent === "Добре" && getComputedStyle(close).backgroundColor === "rgb(22, 101, 52)",
            "Basket-conflict close control");
        close.click();
        assert(document.activeElement === field(kind, "vnoski"), "Basket-conflict focus return");
        calculate.click();
        respond(kind, "25.50");
    };

    const verifySubmission = () => {
        const submit = byId("buy2_jetcredit");
        const controller = page === "product" ? "JetSend" : "JetSendCart";
        submit.click();
        const overlay = byId("jet_alert_overlay");
        assert(visible(overlay) && overlay.textContent === "Изпращане на заявката. Моля, изчакайте…" && submit.disabled,
            "Processing overlay and duplicate submission guard");
        const posted = take(controller);
        assert(posted.data.jet_offer === quotes.card["25.50"].jet_offer && requests.length === 0,
            "Submission must use the recalculated signed offer once");
        posted.error();
        const notice = byId("jet_alert_box");
        assert(visible(notice) && notice.textContent.includes("При повторно натискане на „Изпрати“ ще проверим същата заявка."),
            "PS9 uncertain-submission notice");
        notice.querySelector("button").click();
        submit.click();
        const response = "Успешно изпратихте Вашата заявка за лизинг към ПБ Лични Финанси. Очаквайте контакт за потвърждаване на направената от Вас заявка.";
        take(controller).success({ success: "success", message: response });
        assert(byId("jet_alert_message").textContent === response && visible(byId("jet_alert_box")), "Success notice");
    };

    const run = async () => {
        try {
            await document.fonts.load('500 16px "Roboto Condensed"');
            if (!reference && view === "verify" && page === "product") await delay(500);
            const result = {};
            if (view === "buttons" || view === "verify") result.buttons = preview();
            if (view !== "buttons") {
                for (const kind of view === "verify" ? ["regular", "card"] : [channel]) {
                    const automatic = !reference && view === "verify" && page !== "checkout";
                    open(kind, automatic ? "0" : "25.50");
                    if (automatic) await verifyDownPayment(kind);
                    result[kind] = record(kind);
                    if (!reference && view === "verify" && kind === "regular" && page !== "product") verifyBasketConflict(kind);
                    if (!reference && view === "verify" && page === "checkout") result[kind].loaders = verifyCheckoutOverlays(kind);
                    if (page !== "checkout" && (view === "application" || view === "verify")) {
                        result[kind].application = application();
                        if (!reference && view === "verify") {
                            result[kind].address = verifyAddress();
                            if (kind === "card") verifySubmission();
                            else {
                                byId("close_jetcredit").click();
                                assert(!visible(popup()) && document.activeElement === trigger(kind), "Cancel and focus return");
                            }
                        }
                    }
                }
            }
            assert([...document.fonts].some((font) => font.family === "Roboto Condensed" && font.status === "loaded"), "Local font was not loaded");
            document.body.dataset.jetMeasurements = JSON.stringify(result);
            document.body.dataset.jetFrontResult = "pass";
        } catch (error) {
            document.body.dataset.jetFrontResult = "fail";
            document.body.dataset.jetFrontError = error.stack || error.message;
        }
    };
    window.addEventListener("load", () => jQuery(() => setTimeout(run, 0)), { once: true });
})();
