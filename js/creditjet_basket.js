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
    document.getElementById("jet_address_error").textContent = valid ? ""
      : field.dataset[value ? "invalidMessage" : "requiredMessage"];
    field.classList.toggle("error", !valid);
    return !!valid;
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
    Object.assign(dialog.style, {
      width: "420px", maxWidth: "calc(100vw - 32px)", padding: "20px",
      border: "0", borderRadius: "5px", textAlign: "center",
      color: "#14532d", fontFamily: '"Roboto Condensed", sans-serif',
    });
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
    button.className = "btn btn-primary";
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
    hasOffer: (quote) => !!(quote?.jet_eligible && quote.jet_offer && quote.jet_submission_id && Number(quote.jet_expires) * 1000 > Date.now()),
    closeInformation,
    showInformation,
    watchRejectedVoucher,
    isBasketConflict: (code) => code === "different_rates" || code === "excluded",
    isHeldSubmission: (code) => ["processing", "uncertain", "partial"].includes(code),
    hasInformation: () => activeDialog !== null,
  };
})();
