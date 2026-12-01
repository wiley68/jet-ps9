jQuery(document).ready(function ($) {
  const ui = window.CreditjetBasket;
  const channelNames = ["jet", "jet_card"];
  const buttonSuffix = ["", "_card"];
  const popupSelector = "#jet-product-popup-container";
  const containerSelector = "#jet-product-button-container";
  const values = {
    priceall: "jet_priceall", total_credit_price: "jet_total_credit_price",
    vnoska: "jet_vnoska_popup", gpr: "jet_gpr", glp: "jet_glp", obshto: "jet_obshto",
  };

  let preview = null;
  let quote = null;
  let card = 0;
  let cartRevision = 0;
  let quoteRevision = 0;
  let cartPending = false;
  let sending = false;
  let lastConflict = null;
  let popup = null;
  let downTimer = null;
  let submissionId = null;

  const container = () => document.querySelector(containerSelector);
  const popupOpen = () => popup?.isConnected && $(popup).is(":visible");
  const status = (message) => $("#jet_financial_message").text(message).prop("hidden", !message);
  const updateActions = () => {
    const current = ui.hasOffer(quote) && !cartPending && !sending && !ui.hasInformation();
    const canContinue = current && $("#uslovia").is(":checked") && $("#uslovia1").is(":checked");
    const canSend = canContinue && $("#uslovia2").is(":checked");
    $("#buy_jetcredit").prop("disabled", !canContinue).css("opacity", canContinue ? 1 : 0.5);
    $("#buy2_jetcredit").prop("disabled", !canSend).css("opacity", canSend ? 1 : 0.5);
  };
  const invalidateQuote = () => {
    ++quoteRevision;
    clearTimeout(downTimer);
    quote = null;
    ui.closeInformation();
    for (const id of Object.values(values)) $("#" + id).text("");
    status("");
    updateActions();
  };
  const updateTerms = (terms) => {
    const selected = $("#jet_vnoski").val();
    $("#jet_vnoski option").each(function () {
      this.disabled = !terms.includes(Number(this.value)) && this.value !== selected;
    });
  };
  const updatePreviews = (data) => {
    preview = data;
    const terms = channelNames.map((name, index) => {
      const calculation = data?.jet_schemes[name]?.calculation;
      const suffix = buttonSuffix[index];
      const available = !!calculation;
      $(container()).find('[data-jet-cart-channel="' + name + '"]').prop("hidden", !available).toggle(available);
      $("#jet_vnoski_text" + suffix).text(calculation?.jet_vnoski ?? "");
      $("#jet_vnoska" + suffix).text(calculation?.jet_vnoska ?? "");
      return available;
    });
    $(container()).prop("hidden", !terms.some(Boolean)).toggle(terms.some(Boolean));
  };
  const request = (controller, data, success, error) => {
    const token = $(controller === "JetCalculate" ? "#jet_static_token" : "#jet_submit_token").val();
    if (!token) return;
    $.ajax({
      url: prestashop.urls.base_url + "index.php?fc=module&module=creditjet&controller=" + controller,
      type: "POST",
      dataType: "json",
      data: { jet_token: token, ...data },
      success,
      error,
    });
  };

  const showConflict = (key) => {
    if (key !== lastConflict) {
      lastConflict = key;
      ui.showInformation(document.getElementById("jet_vnoski"));
    }
  };

  const calculate = () => {
    invalidateQuote();
    if (cartPending || !preview || !popupOpen() || sending) return;
    const term = $("#jet_vnoski").val();
    if (!term) {
      status(ui.invalidTerm);
      return;
    }
    const selectedPopup = popup;
    const rendered = container();
    const revision = quoteRevision;
    const source = preview.jet_source;
    const initial = $("#jet_parva").val() || "0";
    const key = JSON.stringify([source, card, term, initial]);
    const current = () => revision === quoteRevision && rendered === container() && selectedPopup === popup && popup.isConnected;
    status(ui.pending);
    request("JetCalculate", {
      jet_context: "cart", jet_card: card, jet_vnoski: term,
      jet_parva: initial, jet_expected_source: source,
      ...(submissionId ? { jet_submission_id: submissionId } : {}),
    }, (json) => {
      if (!current()) return;
      if (Array.isArray(json.jet_allowed_terms)) updateTerms(json.jet_allowed_terms);
      status(json.message || "");
      if (json.success !== "success") {
        if (json.code === "stale_cart_source") {
          refreshCart();
        } else if (json.code === "non_eur_currency") {
          updatePreviews(null);
          closePopup();
        } else if (ui.isBasketConflict(json.code)) {
          showConflict(key);
        }
        return;
      }
      for (const [field, id] of Object.entries(values)) $("#" + id).text(json["jet_" + field]);
      if (ui.hasOffer(json)) {
        quote = { ...json, downPayment: initial };
        submissionId = json.jet_submission_id;
      }
      lastConflict = null;
      updateActions();
    }, () => {
      if (current()) status(ui.missingOffer);
    });
  };

  const adoptPopup = () => {
    const popups = [...document.querySelectorAll(popupSelector)];
    const incoming = popups.find((node) => node !== popup);
    const keep = popupOpen() ? popup : incoming || popup;
    for (const node of popups) {
      if (node !== keep) node.remove();
    }
    popup = keep;
    if (popup?.parentNode !== document.body && popup) document.body.prepend(popup);
    const overlays = [...document.querySelectorAll("#jet_alert_overlay")];
    const overlay = overlays.find((node) => node.parentNode === document.body) || overlays[0];
    for (const node of overlays) {
      if (node !== overlay) node.remove();
    }
    if (overlay?.parentNode !== document.body && overlay) document.body.prepend(overlay);
  };

  const beginCartUpdate = () => {
    ++cartRevision;
    cartPending = true;
    updatePreviews(null);
    invalidateQuote();
    if (popupOpen()) {
      $("#jet_step_1").show();
      $("#jet_step_2").hide();
      status(ui.pending);
    }
  };
  const refreshCart = () => {
    beginCartUpdate();
    adoptPopup();
    const rendered = container();
    const revision = cartRevision;
    if (!rendered) {
      closePopup();
      return;
    }
    const current = () => revision === cartRevision && rendered === container();
    request("JetCalculate", { jet_context: "cart", jet_basket_discovery: "1" }, (json) => {
      if (!current()) return;
      cartPending = false;
      if (json.success !== "success") {
        if (json.code === "non_eur_currency" || json.code === "invalid_financial_source") closePopup();
        else status(json.message || "");
        return;
      }
      updatePreviews(json);
      if (popupOpen()) calculate();
    }, () => {
      if (current() && popupOpen()) status(ui.missingOffer);
    });
  };
  const openPopup = (selectedCard) => {
    const scheme = preview?.jet_schemes[channelNames[selectedCard]]?.calculation;
    if (cartPending || sending || !scheme) return;
    card = selectedCard;
    lastConflict = null;
    $("#jet_vnoski").val(String(scheme.jet_vnoski));
    $("#jet_parva").val("0");
    $("#jet_step_1").show();
    $("#jet_step_2").hide();
    $(popup).show();
    calculate();
  };
  const closePopup = () => {
    submissionId = null;
    $("#jet_egn, #jet_address").val("");
    $("#jet_address_error").text("");
    invalidateQuote();
    $(popup).hide();
    $("#uslovia, #uslovia1, #uslovia2").prop("checked", false);
  };

  const jetShowCustomAlert = (message, exit) => {
    const jetAlertBox = $("<div></div>", {
      id: "jet_alert_box",
      css: {
        position: "fixed",
        top: "50%",
        left: "50%",
        transform: "translate(-50%, -50%)",
        backgroundColor: "#fff",
        padding: "20px",
        borderRadius: "5px",
        boxShadow: "0 0 10px rgba(0, 0, 0, 0.1)",
        zIndex: "5000001",
        width: "300px",
        textAlign: "center",
      },
    });
    const jetMessageText = $("<p></p>", {
      text: message,
      css: {
        fontFamily: '"Roboto Condensed", sans-serif',
        color: "#14532d",
      },
    });
    jetAlertBox.append(jetMessageText);
    const jetCloseButton = $("<button></button>", {
      text: "Добре",
      css: {
        fontFamily: '"Roboto Condensed", sans-serif',
        fontWeight: "500",
        marginTop: "20px",
        padding: "10px 20px",
        border: "none",
        backgroundColor: "#166534",
        color: "#fff",
        borderRadius: "3px",
        cursor: "pointer",
      },
    });
    jetCloseButton.on("click", function () {
      jetAlertBox.remove();
      if (exit) {
        window.location.href = window.location.origin;
      }
      $("#jet_alert_overlay").removeClass("show");
    });
    jetAlertBox.append(jetCloseButton);
    $("body").append(jetAlertBox);
  };

  const send = () => {
    if (sending) return;
    if (!ui.hasOffer(quote) || quote.jet_vnoski !== $("#jet_vnoski").val()
      || quote.downPayment !== ($("#jet_parva").val() || "0")) {
      invalidateQuote();
      status(ui.missingOffer);
      return;
    }
    if (!["#uslovia", "#uslovia1", "#uslovia2"].every((id) => $(id).is(":checked")) || !checkForm()) return;
    const offer = quote;
    sending = true;
    updateActions();
    status(ui.sending);
    $("#jet_alert_overlay").addClass("show");
    const interrupted = () => {
      sending = false;
      updateActions();
      status("");
      jetShowCustomAlert(ui.interruptedSubmission, false);
    };
    request("JetSendCart", {
      jet_priceall: offer.jet_priceall,
      jet_vnoski: offer.jet_vnoski,
      jet_vnoska: offer.jet_vnoska,
      jet_parva: offer.jet_parva,
      jet_source: offer.jet_source,
      jet_offer: offer.jet_offer,
      jet_submission_id: offer.jet_submission_id,
      jet_uslovia: Number($("#uslovia").is(":checked")),
      jet_uslovia1: Number($("#uslovia1").is(":checked")),
      jet_uslovia2: Number($("#uslovia2").is(":checked")),
      jet_address: $("#jet_address").val() || "",
      jet_name: $("#jet_name").val(),
      jet_lastname: $("#jet_lastname").val(),
      jet_egn: $("#jet_egn").val(),
      jet_email: $("#jet_email").val(),
      jet_phone: $("#jet_phone").val(),
      jet_lname: $("#jet_lname").val(),
      jet_card: card,
    }, (json) => {
      if (!json || !["success", "unsuccess"].includes(json.success)) {
        interrupted();
        return;
      }
      sending = false;
      if (quote === offer && !ui.isHeldSubmission(json.code)) invalidateQuote();
      updateActions();
      status("");
      if (json.success === "success") {
        jetShowCustomAlert(json.message || "Успешно изпратихте Вашата заявка за лизинг към ПБ Лични Финанси. Очаквайте контакт за потвърждаване на направената от Вас заявка.", true);
      } else if (ui.isBasketConflict(json.code)) {
        $("#jet_alert_overlay").removeClass("show");
        lastConflict = null;
        refreshCart();
      } else {
        const failed = "Не можете да изпратите Вашата заявка за лизинг към ПБ Лични Финанси. Моля опитайте по-късно.";
        const currencyChanged = json.code === "non_eur_currency" || json.code === "non_eur_order_currency";
        if (currencyChanged) {
          updatePreviews(null);
          closePopup();
        }
        jetShowCustomAlert(json.message || (currencyChanged ? ui.eurOnly : failed), false);
        if (json.code === "stale_financial_values") refreshCart();
      }
    }, interrupted);
  };

  const checkForm = () => {
    let check = true;
    const jet_name = document.getElementById("jet_name").value.trim();
    if (jet_name === "") {
      document.getElementById("jet_name").classList.add("error");
      check = false;
    }
    const jet_lastname = document.getElementById("jet_lastname").value.trim();
    if (jet_lastname === "") {
      document.getElementById("jet_lastname").classList.add("error");
      check = false;
    }
    const egnRe = /^[0-9]{10}$/;
    const jet_egn = document.getElementById("jet_egn").value;
    if (jet_egn === "" || !egnRe.test(jet_egn)) {
      document.getElementById("jet_egn").classList.add("error");
      check = false;
    }
    const phoneRe = /^[+0-9]+$/;
    const jet_phone = document.getElementById("jet_phone").value.trim();
    if (jet_phone === "" || jet_phone.length < 10 || !phoneRe.test(jet_phone)) {
      document.getElementById("jet_phone").classList.add("error");
      check = false;
    }
    const re =
      /^[a-zA-Z0-9.!#$%&'*+/=?^_'{|}~-]+@[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(?:\.[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)*$/;
    const jet_email = document
      .getElementById("jet_email")
      .value.trim()
      .toLowerCase();
    const position = jet_email.indexOf("@") + 1;
    const ostatak = jet_email.substr(position);
    if (
      jet_email === "" ||
      !re.test(jet_email) ||
      ostatak.indexOf(".") === -1
    ) {
      document.getElementById("jet_email").classList.add("error");
      check = false;
    }
    return window.CreditjetBasket.checkAddress() && check;
  };

  adoptPopup();
  const rendered = container();
  if (rendered && rendered.dataset.jetSource) {
    const schemes = {};
    for (const name of channelNames) {
      const term = rendered.querySelector('[data-jet-cart-channel="' + name + '"]')?.dataset.jetTerm;
      if (term) schemes[name] = { calculation: { jet_vnoski: term } };
    }
    preview = { jet_source: rendered.dataset.jetSource, jet_schemes: schemes };
  }

  $(document).on("click", "#btn_jet, #btn_jet_card", function () {
    openPopup(this.id === "btn_jet_card" ? 1 : 0);
  });
  $(document).on("click", "#back_jetcredit, #close_jetcredit", closePopup);
  $(document).on("click", "#buy_jetcredit", () => {
    if ($("#buy_jetcredit").prop("disabled")) return;
    $("#jet_step_1").hide();
    $("#jet_step_2").show();
  });
  $(document).on("click", "#back2_jetcredit", () => {
    $("#jet_step_2").hide();
    $("#jet_step_1").show();
  });
  $(document).on("click", "#buy2_jetcredit", () => {
    if (!$("#buy2_jetcredit").prop("disabled")) send();
  });
  $(document).on("click", ".jet_input_text_active.error", function () { $(this).removeClass("error"); });
  $(document).on("input", "#jet_egn, #jet_phone", function () {
    const allowed = this.id === "jet_egn" ? /[^0-9]/g : /[^+0-9]/g;
    this.value = this.value.replace(allowed, "");
    if (this.id === "jet_egn") this.value = this.value.slice(0, 10);
  });
  $(document).on("change", "#uslovia, #uslovia1, #uslovia2", updateActions);
  $(document).on("click", "#btn_preizcisli", calculate);
  $(document).on("change", "#jet_vnoski, #jet_parva", calculate);
  $(document).on("input", "#jet_parva", () => {
    invalidateQuote();
    status(ui.pending);
    downTimer = setTimeout(calculate, 250);
  });

  if (typeof prestashop.on === "function") {
    prestashop.on("updateCart", beginCartUpdate);
    prestashop.on("updatedCart", refreshCart);
    prestashop.on("updatedDeliveryForm", refreshCart);
    prestashop.on("handleError", ({ eventType, resp } = {}) => {
      if (cartPending && resp?.statusText !== "abort"
          && ["updateCart", "updateProductInCart", "updateProductQuantityInCart", "addProductToCart"].includes(eventType)) {
        refreshCart();
      }
    });
  }
  $(document).on("click", ".remove-from-cart, [data-link-action='delete-from-cart'], .js-increment-button, .js-decrement-button, .js-increase-product-quantity, .js-decrease-product-quantity", beginCartUpdate);
  const quantitySelector = ".js-cart-line-product-quantity";
  $(document).on("input", quantitySelector, beginCartUpdate);
  document.addEventListener("focusout", ({ target }) => {
    if (cartPending && target.matches?.(quantitySelector)
        && (!/^\d+$/.test(target.value) || target.value === target.getAttribute("value"))) {
      refreshCart();
    }
  }, true);
  $(document).on("submit", ".cart-voucher form, .promo-code form", beginCartUpdate);
  $(document).on("click", '[data-link-action="remove-voucher"]', beginCartUpdate);
  ui.watchRejectedVoucher($, () => { if (cartPending) refreshCart(); });
  window.addEventListener("pagehide", () => {
    $("#jet_egn").val("");
    beginCartUpdate();
  });
  window.addEventListener("pageshow", ({ persisted }) => { if (persisted) refreshCart(); });
});
