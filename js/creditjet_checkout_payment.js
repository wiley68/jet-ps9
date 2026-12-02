jQuery(document).ready(function ($) {
  const ui = window.CreditjetBasket;
  const channels = [
    { prefix: "jet_", card: 0, name: "creditjet", token: "jet_static_token" },
    { prefix: "jet_card_", card: 1, name: "creditjetcard", token: "jet_static_token_card" },
  ];
  const fields = ["vnoska", "priceall", "total_credit_price", "gpr", "glp", "obshto"];
  const confirmedFields = [...fields, "vnoski", "parva", "rate", "source", "submission_id"];
  const choiceKey = "creditjet-checkout-choices";
  let cartRevision = 0;
  let cartPending = false;
  let cartSource = null;
  let confirmation = null;
  channels.forEach((channel) => { channel.revision = 0; });

  const control = (channel, field) => $("#" + channel.prefix + field);
  const radio = (channel) => document.querySelector('input[name="payment-option"][data-module-name="' + channel.name + '"]');
  const paymentForm = (channel) => document.getElementById("pay-with-" + radio(channel)?.id + "-form")
    ?.querySelector('form[data-jet-checkout="' + channel.prefix + '"]');
  const confirmationButton = () => document.querySelector("#payment-confirmation button");
  const checkoutCart = () => document.querySelector("form[data-jet-checkout][data-jet-cart]")?.dataset.jetCart;
  const selected = () => channels.find((channel) => radio(channel)?.checked);
  const token = (channel) => $("#" + channel.token).val();
  const nativeConditions = () => Array.from(document.getElementById("conditions-to-approve")
    ?.querySelectorAll('input[type="checkbox"][name^="conditions_to_approve["]') || []);
  const hasCurrentOffer = (channel) => ui.hasOffer(channel.offer)
    && channel.offer.jet_vnoski === control(channel, "vnoski").val()
    && channel.initial === (control(channel, "parva").val() || "0");
  const status = (channel, message) => {
    const loading = message === ui.pending || message === ui.sending;
    ui.setStatus(channel.prefix + "financial_message", loading ? "" : message);
    ui.setStatus(channel.prefix + "loader_message", loading && selected() === channel ? message : "");
  };
  const canConfirm = (channel, form, allowPending = false) => form && form === paymentForm(channel)
    && selected() === channel && (!cartPending || allowPending) && !ui.hasInformation()
    && nativeConditions().every((field) => field.checked);
  const matchesConfirmation = (attempt, form, allowPending = false) => {
    const { channel, conditions } = attempt;
    return !attempt.cancelled && attempt.form === form && attempt.revision === channel.revision
      && canConfirm(channel, form, allowPending)
      && attempt.term === control(channel, "vnoski").val()
      && attempt.initial === (control(channel, "parva").val() || "0")
      && nativeConditions().length === conditions.length
      && nativeConditions().every((field, index) => field === conditions[index]);
  };
  const clearSubmissionStatus = (attempt) => {
    clearTimeout(attempt.processingTimer);
    if (confirmation !== attempt) return;
    const id = attempt.channel.prefix + "loader_message";
    if (document.getElementById(id)?.textContent === ui.sending) ui.setStatus(id, "");
  };
  const releaseConfirmation = () => {
    if (!confirmation) return;
    if (confirmation.submitted) clearSubmissionStatus(confirmation);
    confirmation = null;
    const button = confirmationButton();
    if (button) button.classList.toggle("disabled", button.disabled);
  };
  const cancelConfirmation = () => {
    if (!confirmation || confirmation.submitted) return;
    // Keep ownership until Core's outstanding synthetic submit has been intercepted.
    if (confirmation.orderable) releaseConfirmation();
    else confirmation.cancelled = true;
  };

  const invalidateQuote = (channel) => {
    ++channel.revision;
    clearTimeout(channel.downTimer);
    channel.offer = null;
    for (const field of fields) control(channel, field).text("");
    for (const field of [...fields.map((field) => field + "_input"), "source", "offer", "submission_id"]) control(channel, field).val("");
    status(channel, "");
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

  const setAvailable = (channel, available) => {
    const input = radio(channel);
    if (!input) return;
    input.disabled = !available;
    const container = document.getElementById(input.id + "-container");
    if (container) container.hidden = !available;
    if (!available && input.checked) {
      input.checked = false;
      $(input).trigger("change");
    }
  };

  const updateTerms = (channel, terms) => {
    const chosen = channel.term;
    control(channel, "vnoski option").each(function () {
      this.disabled = !terms.includes(Number(this.value)) && this.value !== chosen;
    });
  };

  const calculate = (channel, complete) => {
    const source = cartSource || (complete && channel.offer?.jet_source);
    ui.closeInformation();
    invalidateQuote(channel);
    const csrfToken = token(channel);
    if (cartPending || !csrfToken) return complete?.();
    const select = document.getElementById(channel.prefix + "vnoski");
    const term = select?.value || "";
    if (!term) {
      status(channel, ui.invalidTerm);
      return complete?.();
    }
    const initial = control(channel, "parva").val() || "0";
    channel.term = term;
    channel.initial = initial;
    const revision = channel.revision;
    const current = () => revision === channel.revision && select === document.getElementById(channel.prefix + "vnoski");
    status(channel, ui.pending);
    request(csrfToken, {
      jet_card: channel.card, jet_parva: initial, jet_vnoski: term,
      ...(source ? { jet_expected_source: source } : {}),
      ...(channel.submissionId ? { jet_submission_id: channel.submissionId } : {}),
    }, (json) => {
      if (!current()) return complete?.();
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
        return complete?.();
      }
      if (json.jet_vnoski !== term) {
        status(channel, ui.missingOffer);
        return complete?.();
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
      complete?.(channel.offer);
    }, () => {
      if (current()) status(channel, ui.missingOffer);
      complete?.();
    });
  };

  const continueConfirmation = (attempt) => {
    if (!attempt.orderable || !attempt.offer) return;
    const { channel, form } = attempt;
    if (matchesConfirmation(attempt, form) && channel.offer === attempt.offer && hasCurrentOffer(channel)) {
      attempt.ready = true;
      try {
        // Core already marked its synthetic submit as handled.
        $(form).removeData("disabled");
        form.requestSubmit();
      } finally {
        attempt.ready = false;
        if (!attempt.submitted) releaseConfirmation();
      }
    } else {
      releaseConfirmation();
    }
  };
  const calculateForConfirmation = (attempt) => {
    const { channel, quote } = attempt;
    attempt.refreshing = true;
    calculate(channel, (offer) => {
      if (confirmation !== attempt) return;
      if (!offer || !matchesConfirmation(attempt, attempt.form)
          || (quote && !confirmedFields.every((field) => offer["jet_" + field] === quote["jet_" + field]))) {
        cancelConfirmation();
        return;
      }
      attempt.offer = offer;
      continueConfirmation(attempt);
    });
    attempt.revision = channel.revision;
  };

  const beginCartUpdate = (routineAttempt = null) => {
    if (confirmation !== routineAttempt) cancelConfirmation();
    ++cartRevision;
    cartPending = true;
    cartSource = null;
    ui.closeInformation();
    channels.forEach(invalidateQuote);
    if (routineAttempt) {
      routineAttempt.refreshing = true;
      routineAttempt.revision = routineAttempt.channel.revision;
    }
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

  const refresh = (routineAttempt = null) => {
    beginCartUpdate(routineAttempt);
    const csrfToken = channels.map(token).find(Boolean);
    if (!csrfToken) {
      if (routineAttempt) cancelConfirmation();
      return;
    }
    const revision = cartRevision;
    request(csrfToken, { jet_basket_discovery: "1" }, (json) => {
      if (revision !== cartRevision) return;
      cartPending = false;
      if (json.success !== "success") {
        if (confirmation === routineAttempt) cancelConfirmation();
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
      if (routineAttempt && confirmation === routineAttempt) {
        if (cartSource === routineAttempt.quote.jet_source && matchesConfirmation(routineAttempt, routineAttempt.form)) {
          calculateForConfirmation(routineAttempt);
          return;
        }
        cancelConfirmation();
      }
      if (channel) calculate(channel);
    }, () => {
      if (revision !== cartRevision) return;
      if (confirmation === routineAttempt) cancelConfirmation();
      const channel = selected();
      if (channel) status(channel, ui.missingOffer);
    });
  };

  document.addEventListener("input", (event) => {
    for (const channel of channels) {
      const prefix = channel.prefix;
      if (event.target.id === prefix + "parva") {
        if (confirmation?.channel === channel) cancelConfirmation();
        channel.initial = event.target.value;
        ui.closeInformation();
        invalidateQuote(channel);
        status(channel, ui.pending);
        channel.downTimer = setTimeout(() => calculate(channel), 250);
      } else if (event.target.id === prefix + "egn") {
        if (confirmation?.channel === channel) cancelConfirmation();
        event.target.value = event.target.value.replace(/[^0-9]/g, "").slice(0, 10);
      }
    }
  });

  document.addEventListener("click", (event) => {
    for (const channel of channels) {
      const prefix = channel.prefix;
      if (event.target.id === (channel.card ? prefix + "btn_preizcisli" : "btn_preizcisli")) {
        calculate(channel);
      }
    }
  });

  document.addEventListener("change", (event) => {
    if (event.target.closest?.("#conditions-to-approve")) cancelConfirmation();
    for (const channel of channels) {
      const prefix = channel.prefix;
      if (confirmation?.channel === channel && ["vnoski", "parva", "uslovia", "uslovia1"].some((field) =>
        event.target.id === prefix + field)) cancelConfirmation();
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
    cancelConfirmation();
    ui.closeInformation();
    channels.forEach(invalidateQuote);
    const channel = selected();
    if (channel) calculate(channel);
  });

  document.addEventListener("click", (event) => {
    const channel = selected();
    if (!channel || !event.target.closest?.("#payment-confirmation button")) return;
    const form = paymentForm(channel);
    if (confirmation || !canConfirm(channel, form) || !form.reportValidity()) {
      event.preventDefault();
      event.stopImmediatePropagation();
      return;
    }
    $(form).removeData("disabled");
    confirmation = {
      form, channel, click: event, revision: channel.revision, conditions: nativeConditions(),
      term: control(channel, "vnoski").val(), initial: control(channel, "parva").val() || "0",
      quote: hasCurrentOffer(channel) ? channel.offer : null,
    };
  }, true);

  // Core checks cart orderability before issuing a synthetic jQuery submit.
  $(document).on("submit", "form[data-jet-checkout]", function (event) {
    const form = this;
    const channel = channels.find((item) => item.prefix === form.dataset.jetCheckout);
    const attempt = confirmation;
    if (event.originalEvent && attempt?.ready
        && matchesConfirmation(attempt, form) && hasCurrentOffer(channel)) return;

    const blocked = event.isDefaultPrevented();
    event.preventDefault();
    if (event.originalEvent) {
      if (!blocked && !attempt && canConfirm(channel, form)) confirmationButton()?.click();
      return;
    }
    if (!attempt || attempt.orderable) return;
    if (blocked || !matchesConfirmation(attempt, form, attempt.refreshing) || !form.reportValidity()) {
      releaseConfirmation();
      return;
    }
    attempt.orderable = true;
    if (attempt.refreshing) continueConfirmation(attempt);
    else calculateForConfirmation(attempt);
  });
  $(document).on("ajaxError.creditjetCheckout", (_, xhr, settings) => {
    if (confirmation && !confirmation.orderable && typeof settings.data === "string"
        && new URLSearchParams(settings.data).get("action") === "checkCartStillOrderable") {
      releaseConfirmation();
    }
  });
  document.addEventListener("submit", (event) => {
    if (event.target.matches?.('form[data-link-action="add-voucher"]')) beginCartUpdate();
  }, true);
  document.addEventListener("formdata", (event) => {
    if (!event.target.dataset?.jetCheckout) return;
    for (const field of nativeConditions()) {
      if (field.checked) event.formData.set(field.name, field.value);
    }
    if (confirmation?.ready && !confirmation.submitted && confirmation.form === event.target) {
      const attempt = confirmation;
      attempt.submitted = true;
      status(attempt.channel, ui.sending);
      // A native POST can finish without navigating or notifying this page.
      attempt.processingTimer = setTimeout(() => clearSubmissionStatus(attempt), 30000);
    }
  }, true);
  window.navigation?.addEventListener("navigate", ({ formData, signal }) => {
    const attempt = confirmation;
    if (attempt?.submitted && formData?.get(attempt.channel.prefix + "submission_id") === attempt.offer.jet_submission_id) {
      signal.addEventListener("abort", () => clearSubmissionStatus(attempt), { once: true });
    }
  });
  document.addEventListener("click", (event) => {
    if (event.target.closest?.('[data-link-action="remove-voucher"]')) beginCartUpdate();
  }, true);
  ui.watchRejectedVoucher($, () => { if (cartPending) refresh(); });

  if (typeof prestashop.on === "function") {
    prestashop.on("orderConfirmationErrors", () => {
      if (confirmation && !confirmation.orderable) releaseConfirmation();
    });
    for (const name of ["editAddress", "editDelivery"]) prestashop.on(name, () => beginCartUpdate());
    prestashop.on("updateCart", () => {
      rememberNativeReload();
      beginCartUpdate();
    });
    prestashop.on("updatedCart", () => refresh());
    prestashop.on("changedCheckoutStep", ({ event } = {}) => {
      const attempt = confirmation;
      // The payment step receives the same click before Core starts its orderability check.
      const routine = attempt?.quote && event?.originalEvent === attempt.click && matchesConfirmation(attempt, attempt.form);
      refresh(routine ? attempt : null);
    });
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
    releaseConfirmation();
    channels.forEach((channel) => control(channel, "egn").val(""));
    beginCartUpdate();
    channels.forEach((channel) => status(channel, ""));
  });
  window.addEventListener("pageshow", ({ persisted }) => { if (persisted) refresh(); });
  restoreNativeReload();
  const channel = selected();
  if (channel) calculate(channel);
});
