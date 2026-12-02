window.CreditjetBasket = (() => {
  const pending = "Преизчисляване…";
  const sending = "Изпращане на заявката. Моля, изчакайте…";
  const invalidTerm = "Изберете допустим срок за изплащане.";
  const missingOffer = "Няма актуална потвърдена оферта. Моля, преизчислете условията.";
  const interruptedSubmission = "Връзката прекъсна или получихме неочакван отговор. Заявката може да е приета. При повторно натискане на „Изпрати“ ще проверим същата заявка.";
  const eurOnly = "Финансирането е достъпно само в евро.";
  let activeDialog = null;

  const checkAddress = () => {
    const field = document.getElementById("jet_address");
    if (!field) return true;
    const value = field.value.trim();
    const valid = value && Array.from(value).length <= 128 && !/[!<>?=+@{}_$%\x00-\x1f\x7f]/u.test(value);
    document.getElementById("jet_address_error").textContent = !value || valid ? "" : field.dataset.invalidMessage;
    field.classList.toggle("error", !valid);
    field.setAttribute("aria-invalid", String(!valid));
    return !!valid;
  };

  const resetAddress = () => {
    const field = document.getElementById("jet_address");
    if (!field) return;
    field.value = "";
    field.classList.remove("error");
    field.removeAttribute("aria-invalid");
    document.getElementById("jet_address_error").textContent = "";
  };

  const bindDownPayment = ($, onEdit, calculate) => {
    let timer;
    let value;
    $(document).on("input change", "#jet_parva", function () {
      if (this.value === value) return;
      onEdit();
      timer = setTimeout(calculate, 250);
    });
    return () => {
      clearTimeout(timer);
      value = $("#jet_parva").val();
    };
  };

  const closeInformation = (restoreFocus = false) => {
    if (!activeDialog) return;
    const { dialog, focus } = activeDialog;
    activeDialog = null;
    dialog.close();
    dialog.remove();
    if (restoreFocus && focus?.isConnected) focus.focus();
  };

  const showInformation = (focus) => {
    closeInformation();
    const dialog = document.createElement("dialog");
    dialog.id = "jet_basket_scheme_dialog";
    dialog.setAttribute("role", "alertdialog");
    dialog.setAttribute("aria-labelledby", "jet_basket_scheme_title");
    dialog.setAttribute("aria-describedby", "jet_basket_scheme_text jet_basket_scheme_hint");
    const heading = document.createElement("h3");
    heading.id = "jet_basket_scheme_title";
    heading.textContent = "Информация";
    const text = document.createElement("p");
    text.id = "jet_basket_scheme_text";
    text.textContent = "За избраните условия продуктите в количката не могат да бъдат закупени заедно на изплащане. Моля, изберете друг срок или условия.";
    const hint = document.createElement("p");
    hint.id = "jet_basket_scheme_hint";
    hint.textContent = "Ако желаете, можете да закупите на изплащане всеки продукт поотделно.";
    const button = document.createElement("button");
    button.type = "button";
    button.textContent = "Добре";
    button.addEventListener("click", () => closeInformation(true));
    dialog.addEventListener("cancel", (event) => {
      event.preventDefault();
      closeInformation(true);
    });
    dialog.append(heading, text, hint, button);
    document.body.append(dialog);
    activeDialog = { dialog, focus };
    dialog.showModal();
    button.focus();
  };

  const setStatus = (id, message) => {
    const node = document.getElementById(id);
    if (!node) return;
    node.textContent = message;
    node.hidden = !message;
    node.toggleAttribute("data-jet-pending", message === pending || message === sending);
  };

  const showNotice = ($, message, close) => {
    const previousFocus = document.activeElement;
    const notice = $("<div></div>", {
      id: "jet_alert_box", role: "alertdialog", "aria-modal": "true", "aria-labelledby": "jet_alert_message",
    });
    const button = $("<button></button>", { type: "button", text: "Добре" });
    const dismiss = () => {
      notice.remove();
      $("#jet_alert_overlay").removeClass("show").text("");
      if (close) close();
      else if (previousFocus?.isConnected) previousFocus.focus();
    };
    notice.append($("<p></p>", { id: "jet_alert_message", text: message }), button);
    button.on("click", dismiss);
    notice.on("keydown", (event) => {
      if (event.key === "Escape" || event.key === "Tab") event.preventDefault();
      if (event.key === "Escape") dismiss();
    });
    $("#jet_alert_overlay").text("").addClass("show");
    $("body").append(notice);
    button[0]?.focus();
  };

  const bindCalculatorControls = ($, close, isSending) => {
    $(document).on("input", "#jet_address.error", checkAddress);
    $(document).on("input", "#jet_step_2 .jet_input_text_active.error:not(#jet_address)", function () {
      this.classList.remove("error");
    });
    $(document).on("keydown", "#jet-product-popup-container", function (event) {
      if (event.key === "Escape" && !isSending() && !document.getElementById("jet_alert_box")) {
        event.preventDefault();
        close();
      }
      if (event.key !== "Tab") return;
      const controls = [...this.querySelectorAll("button, input, select, a[href]")]
        .filter((node) => !node.disabled && node.getClientRects().length);
      const edge = event.shiftKey ? controls[0] : controls.at(-1);
      if (event.target !== edge) return;
      event.preventDefault();
      (event.shiftKey ? controls.at(-1) : controls[0]).focus();
    });
  };

  const watchRejectedVoucher = ($, onRejected) => {
    // Core handles invalid voucher responses inline without emitting updateCart.
    $(document).on("ajaxSuccess.creditjetBasket", (event, xhr, settings) => {
      if (xhr.responseJSON?.hasError && typeof settings.data === "string"
          && new URLSearchParams(settings.data).get("addDiscount") === "1") {
        onRejected();
      }
    });
  };

  return {
    pending,
    sending,
    invalidTerm,
    missingOffer,
    interruptedSubmission,
    eurOnly,
    checkAddress,
    resetAddress,
    bindDownPayment,
    setStatus,
    showNotice,
    bindCalculatorControls,
    hasOffer: (quote) => !!(quote?.jet_eligible && quote.jet_offer && quote.jet_submission_id && Number(quote.jet_expires) * 1000 > Date.now()),
    closeInformation,
    showInformation,
    watchRejectedVoucher,
    isBasketConflict: (code) => code === "different_rates" || code === "excluded",
    isHeldSubmission: (code) => ["processing", "uncertain", "partial"].includes(code),
    hasInformation: () => activeDialog !== null,
  };
})();
