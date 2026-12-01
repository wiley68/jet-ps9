jQuery(document).ready(function ($) {
  const ui = window.CreditjetBasket;
  const channels = [
    { prefix: "jet_", card: 0, name: "creditjet", token: "jet_static_token" },
    { prefix: "jet_card_", card: 1, name: "creditjetcard", token: "jet_static_token_card" },
  ];
  const fields = ["vnoska", "priceall", "total_credit_price", "gpr", "glp", "obshto"];
  const choiceKey = "creditjet-checkout-choices";
  let cartRevision = 0;
  let cartPending = false;
  let cartSource = null;
  channels.forEach((channel) => { channel.revision = 0; });

  const control = (channel, field) => $("#" + channel.prefix + field);
  const radio = (channel) => document.querySelector('input[name="payment-option"][data-module-name="' + channel.name + '"]');
  const checkoutCart = () => document.querySelector("form[data-jet-checkout][data-jet-cart]")?.dataset.jetCart;
  const selected = () => channels.find((channel) => radio(channel)?.checked);
  const token = (channel) => $("#" + channel.token).val();
  const nativeConditions = () => Array.from(document.getElementById("conditions-to-approve")
    ?.querySelectorAll('input[type="checkbox"][name^="conditions_to_approve["]') || []);
  const hasCurrentOffer = (channel) => ui.hasOffer(channel.offer)
    && channel.offer.jet_vnoski === control(channel, "vnoski").val()
    && channel.initial === (control(channel, "parva").val() || "0");
  const status = (channel, message) => control(channel, "financial_message").text(message).prop("hidden", !message);
  const updatePayButton = (channel) => {
    const canPay = hasCurrentOffer(channel) && !cartPending && !ui.hasInformation()
      && control(channel, "uslovia").is(":checked") && control(channel, "uslovia1").is(":checked")
      && nativeConditions().every((field) => field.checked)
      && /^[0-9]{10}$/.test(control(channel, "egn").val() || "");
    control(channel, "btn_pay").prop("disabled", !canPay);
  };

  const invalidateQuote = (channel) => {
    ++channel.revision;
    clearTimeout(channel.downTimer);
    channel.offer = null;
    for (const field of fields) control(channel, field).text("");
    for (const field of [...fields.map((field) => field + "_input"), "source", "offer", "submission_id"]) control(channel, field).val("");
    status(channel, "");
    updatePayButton(channel);
  };
  const request = (csrfToken, data, success, error) => {
    $.ajax({
      url: prestashop.urls.base_url + "index.php?fc=module&module=creditjet&controller=JetCalculate",
      type: "POST",
      dataType: "json",
      data: { jet_context: "checkout", jet_token: csrfToken, ...data },
      success,
      error,
    });
  };

  const showNativeConfirmation = (show) => {
    $("div#payment-confirmation").toggle(show);
    $("div#payment-confirmation").toggleClass("js-payment-confirmation", show);
  };
  const setAvailable = (channel, available) => {
    const input = radio(channel);
    if (!input) return;
    if (!available && input.checked) {
      input.checked = false;
      showNativeConfirmation(true);
    }
    input.disabled = !available;
    const container = document.getElementById(input.id + "-container");
    if (container) container.hidden = !available;
    // The theme controls which available option's form is open.
    const information = document.getElementById(input.id + "-additional-information");
    if (information) information.hidden = !available;
  };

  const updateTerms = (channel, terms) => {
    const chosen = channel.term;
    control(channel, "vnoski option").each(function () {
      this.disabled = !terms.includes(Number(this.value)) && this.value !== chosen;
    });
  };

  const calculate = (channel) => {
    ui.closeInformation();
    invalidateQuote(channel);
    const csrfToken = token(channel);
    if (cartPending || !csrfToken) return;
    const select = document.getElementById(channel.prefix + "vnoski");
    const term = select?.value || "";
    if (!term) {
      status(channel, ui.invalidTerm);
      return;
    }
    const initial = control(channel, "parva").val() || "0";
    channel.term = term;
    channel.initial = initial;
    const revision = channel.revision;
    const current = () => revision === channel.revision && select === document.getElementById(channel.prefix + "vnoski");
    status(channel, ui.pending);
    request(csrfToken, {
      jet_card: channel.card, jet_parva: initial, jet_vnoski: term,
      ...(cartSource ? { jet_expected_source: cartSource } : {}),
      ...(channel.submissionId ? { jet_submission_id: channel.submissionId } : {}),
    }, (json) => {
      if (!current()) return;
      if (Array.isArray(json.jet_allowed_terms)) updateTerms(channel, json.jet_allowed_terms);
      status(channel, json.message || "");
      if (json.success !== "success") {
        if (json.code === "non_eur_currency") {
          beginCartUpdate();
          channels.forEach((item) => setAvailable(item, false));
        } else if (json.code === "stale_cart_source") {
          refresh();
        } else if (ui.isBasketConflict(json.code) && selected() === channel) {
          const key = JSON.stringify([json.jet_source, channel.card, term, initial]);
          if (channel.lastConflict !== key) {
            channel.lastConflict = key;
            ui.showInformation(select);
          }
        }
        return;
      }
      for (const field of fields) {
        control(channel, field).text(json["jet_" + field]);
        control(channel, field + "_input").val(json["jet_" + field]);
      }
      control(channel, "source").val(json.jet_source);
      control(channel, "vnoski").val(json.jet_vnoski);
      channel.lastConflict = null;
      if (ui.hasOffer(json)) {
        channel.offer = json;
        channel.submissionId = json.jet_submission_id;
        control(channel, "offer").val(json.jet_offer);
        control(channel, "submission_id").val(json.jet_submission_id);
      }
      updatePayButton(channel);
    }, () => {
      if (current()) status(channel, ui.missingOffer);
    });
  };

  const beginCartUpdate = () => {
    ++cartRevision;
    cartPending = true;
    cartSource = null;
    ui.closeInformation();
    channels.forEach(invalidateQuote);
    const channel = selected();
    if (channel) status(channel, ui.pending);
  };

  const rememberNativeReload = () => {
    const cart = checkoutCart();
    if (!cart || !document.querySelector(".js-cart-payment-step-refresh")) return;
    const choices = channels.map(({ term, initial }) => ({ term, initial }));
    try {
      window.sessionStorage.setItem(choiceKey, JSON.stringify({ cart, choices }));
    } catch {
      // The next native render remains usable when browser storage is unavailable.
    }
  };
  const restoreNativeReload = () => {
    try {
      const saved = JSON.parse(window.sessionStorage.getItem(choiceKey));
      window.sessionStorage.removeItem(choiceKey);
      if (!saved || saved.cart !== checkoutCart() || !Array.isArray(saved.choices)) return;
      channels.forEach((channel, index) => {
        const choice = saved.choices[index];
        if (!choice || !token(channel) || !/^\d+$/.test(choice.term) || typeof choice.initial !== "string") return;
        channel.term = choice.term;
        channel.initial = choice.initial;
        control(channel, "vnoski").val(channel.term);
        control(channel, "parva").val(channel.initial);
      });
    } catch {
      // The current native payment options already include their initial terms.
    }
  };

  const refresh = () => {
    beginCartUpdate();
    const csrfToken = channels.map(token).find(Boolean);
    if (!csrfToken) return;
    const revision = cartRevision;
    request(csrfToken, { jet_basket_discovery: "1" }, (json) => {
      if (revision !== cartRevision) return;
      cartPending = false;
      if (json.success !== "success") {
        channels.forEach((channel) => setAvailable(channel, false));
        return;
      }
      cartSource = json.jet_source;
      channels.forEach((channel) => {
        const scheme = json.jet_schemes[channel.prefix.slice(0, -1)];
        setAvailable(channel, !!scheme?.valid);
        if (!scheme?.valid || !token(channel)) return;
        const term = channel.term || String(scheme.calculation.jet_vnoski);
        control(channel, "vnoski").val(term);
        if (channel.initial !== undefined) control(channel, "parva").val(channel.initial);
        updateTerms(channel, json.jet_allowed_terms);
      });
      const channel = selected();
      if (channel) calculate(channel);
    }, () => {
      if (revision !== cartRevision) return;
      const channel = selected();
      if (channel) status(channel, ui.missingOffer);
    });
  };

  document.addEventListener("input", (event) => {
    for (const channel of channels) {
      const prefix = channel.prefix;
      if (event.target.id === prefix + "parva") {
        channel.initial = event.target.value;
        ui.closeInformation();
        invalidateQuote(channel);
        status(channel, ui.pending);
        channel.downTimer = setTimeout(() => calculate(channel), 250);
      } else if (event.target.id === prefix + "egn") {
        event.target.value = event.target.value.replace(/[^0-9]/g, "").slice(0, 10);
        updatePayButton(channel);
      }
    }
  });

  document.addEventListener("click", (event) => {
    for (const channel of channels) {
      const prefix = channel.prefix;
      if (event.target.id === (channel.card ? prefix + "btn_preizcisli" : "btn_preizcisli")) {
        calculate(channel);
      } else if (event.target.id === prefix + "uslovia" || event.target.id === prefix + "uslovia1") {
        updatePayButton(channel);
      }
    }
  });

  document.addEventListener("change", (event) => {
    for (const channel of channels) {
      const prefix = channel.prefix;
      if (event.target.id === prefix + "vnoski") {
        channel.term = control(channel, "vnoski").val();
        calculate(channel);
      } else if (event.target.id === prefix + "parva") {
        channel.initial = control(channel, "parva").val();
        calculate(channel);
      }
    }
    if (event.target.matches?.('input[name^="delivery_option"]')) beginCartUpdate();
  });

  $(document.body).on("change", 'input[type="radio"][name="payment-option"]', () => {
    ui.closeInformation();
    channels.forEach(invalidateQuote);
    const channel = selected();
    showNativeConfirmation(!channel);
    if (channel) calculate(channel);
  });

  document.addEventListener("submit", (event) => {
    const channel = channels.find((item) => item.prefix === event.target.dataset?.jetCheckout);
    if (channel) {
      updatePayButton(channel);
      if (selected() !== channel || control(channel, "btn_pay").prop("disabled")) {
        event.preventDefault();
        if (!hasCurrentOffer(channel)) status(channel, ui.missingOffer);
      }
    }
    if (event.target.matches?.('form[data-link-action="add-voucher"]')) beginCartUpdate();
  }, true);
  document.addEventListener("formdata", (event) => {
    if (!event.target.dataset?.jetCheckout) return;
    for (const field of nativeConditions()) {
      if (field.checked) event.formData.set(field.name, field.value);
    }
  }, true);
  $(document).on("change", '#conditions-to-approve input[type="checkbox"]', () => channels.forEach(updatePayButton));
  document.addEventListener("click", (event) => {
    if (event.target.closest?.('[data-link-action="remove-voucher"]')) beginCartUpdate();
  }, true);
  ui.watchRejectedVoucher($, () => { if (cartPending) refresh(); });

  if (typeof prestashop.on === "function") {
    for (const name of ["editAddress", "editDelivery"]) prestashop.on(name, beginCartUpdate);
    prestashop.on("updateCart", () => {
      rememberNativeReload();
      beginCartUpdate();
    });
    for (const name of ["updatedCart", "changedCheckoutStep"]) prestashop.on(name, refresh);
    prestashop.on("updatedDeliveryForm", () => {
      rememberNativeReload();
      refresh();
    });
    prestashop.on("handleError", ({ eventType, resp } = {}) => {
      if (cartPending && resp?.statusText !== "abort" && ["updateCart", "updateDeliveryOptions"].includes(eventType)) {
        refresh();
      }
    });
  }
  window.addEventListener("pagehide", () => {
    channels.forEach((channel) => control(channel, "egn").val(""));
    beginCartUpdate();
  });
  window.addEventListener("pageshow", ({ persisted }) => { if (persisted) refresh(); });
  restoreNativeReload();
  const channel = selected();
  if (channel) {
    showNativeConfirmation(false);
    calculate(channel);
  }
});
