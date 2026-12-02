jQuery(document).ready(function ($) {
  let card;
  card = 0;
  let jetBindingsInitialized = false;
  let jetProductPriceRefreshTimer = null;
  let jetProductPriceRefreshTimer2 = null;
  let jetProductPriceRefreshTimer3 = null;
  let jetRelinkQueued = false;
  let selectionUpdating = false;
  let refreshedSelection = null;
  const JET_BUTTON_SCOPE = ".creditjet-product-button-scope";
  const JET_POPUP_SCOPE = ".creditjet-product-popup-scope";
  const JET_POPUP_SELECTOR =
    "[id='jet-product-popup-container'], " + JET_POPUP_SCOPE;
  const productDetailsSelector = "#product-details[data-product], .js-product-details[data-product]";
  const JET_BUTTON_SELECTOR =
    "[id='jet-product-button-container'], " + JET_BUTTON_SCOPE;

  const jetKeepSingleContainer = (selector, preferInsideProductContainer) => {
    const $all = $(selector);
    if ($all.length === 0) {
      return null;
    }

    let $keep = $all.last();
    if (preferInsideProductContainer) {
      const $productHost = $(
        ".product-container, .js-product-container",
      ).first();
      if ($productHost.length) {
        const $inside = $all.filter(function () {
          return $.contains($productHost[0], this);
        });
        if ($inside.length) {
          $keep = $inside.last();
        }
      }
    }

    $all.not($keep).remove();
    return $keep;
  };

  const jetGetActivePopup = () => {
    const $popup = $(JET_POPUP_SELECTOR).last();
    return $popup.length ? $popup : $();
  };

  const jetShowActivePopup = (trigger) => {
    $(JET_POPUP_SELECTOR).hide();
    const $activePopup = jetGetActivePopup();
    if ($activePopup.length) {
      calculatorTrigger = trigger;
      $activePopup.show();
      document.getElementById("jet_parva").focus();
    }
  };

  const jetResetPopupSteps = () => {
    $("#jet_step_1").show();
    $("#jet_step_2").hide();
  };

  const jetRelinkProductDom = () => {
    const $popup = jetKeepSingleContainer(JET_POPUP_SELECTOR, true);
    if ($popup && $popup.length) {
      // Normalize in case old markup variant is missing scope class/id.
      $popup.addClass("creditjet-product-popup-scope");
      $popup.attr("id", "jet-product-popup-container");
      // Avoid self-triggered mutation loop: move only if parent is not body.
      if ($popup.parent().get(0) !== document.body) {
        $popup.prependTo("body");
      }
    }

    const $buttons = jetKeepSingleContainer(JET_BUTTON_SELECTOR, true);
    if ($buttons && $buttons.length) {
      $buttons.addClass("creditjet-product-button-scope");
      $buttons.attr("id", "jet-product-button-container");
      const overlays = [...document.querySelectorAll("#jet_alert_overlay")];
      const overlay = overlays.find((node) => node.parentNode === document.body) || overlays[0];
      for (const duplicate of overlays) if (duplicate !== overlay) duplicate.remove();
      if (overlay && overlay.parentNode !== document.body) document.body.prepend(overlay);
    }
  };

  const queueJetRelinkProductDom = () => {
    if (jetRelinkQueued) {
      return;
    }
    jetRelinkQueued = true;
    requestAnimationFrame(function () {
      jetRelinkQueued = false;
      jetRelinkProductDom();
    });
  };

  const scheduleJetProductRefresh = () => {
    invalidateQuote();
    if (jetProductPriceRefreshTimer !== null) {
      clearTimeout(jetProductPriceRefreshTimer);
    }
    jetProductPriceRefreshTimer = setTimeout(function () {
      jetProductPriceRefreshTimer = null;
      if (!document.getElementById("jet_product_id")) {
        return;
      }
      queueJetRelinkProductDom();
      jetCalculate();
    }, 120);
  };

  // Some themes update variant/price in multiple async passes.
  const scheduleJetProductRefreshBurst = () => {
    scheduleJetProductRefresh();

    if (jetProductPriceRefreshTimer2 !== null) {
      clearTimeout(jetProductPriceRefreshTimer2);
    }
    if (jetProductPriceRefreshTimer3 !== null) {
      clearTimeout(jetProductPriceRefreshTimer3);
    }

    jetProductPriceRefreshTimer2 = setTimeout(function () {
      jetProductPriceRefreshTimer2 = null;
      scheduleJetProductRefresh();
    }, 280);

    jetProductPriceRefreshTimer3 = setTimeout(function () {
      jetProductPriceRefreshTimer3 = null;
      scheduleJetProductRefresh();
    }, 550);
  };

  const jetLoad = () => {
    jetRelinkProductDom();
    if ($("#btn_jet").length) {
      if (!jetBindingsInitialized) {
        jetBindingsInitialized = true;

        $(document)
          .off("click", "#btn_jet")
          .on("click", "#btn_jet", (event) => {
            queueJetRelinkProductDom();
            card = 0;
            jetCalculate();
            jetResetPopupSteps();
            jetShowActivePopup(event.currentTarget);
          });

        $(document)
          .off("click", "#btn_jet_card")
          .on("click", "#btn_jet_card", (event) => {
            queueJetRelinkProductDom();
            card = 1;
            jetCalculate();
            jetResetPopupSteps();
            jetShowActivePopup(event.currentTarget);
          });

        $(document)
          .off("click", "#btn_preizcisli")
          .on("click", "#btn_preizcisli", (event) => {
            jetCalculate();
          });

        $(document)
          .off("change", "#jet_vnoski")
          .on("change", "#jet_vnoski", () => {
            jetCalculate();
          });

        $(document)
          .off("click", "#back_jetcredit")
          .on("click", "#back_jetcredit", (event) => {
            jetClose();
          });

        $(document)
          .off("click", "#close_jetcredit")
          .on("click", "#close_jetcredit", (event) => {
            jetClose();
          });

        $(document)
          .off("click", "#buy_jetcredit")
          .on("click", "#buy_jetcredit", (event) => {
            if (isQuoteCurrent()) {
              $("#jet_step_1").hide();
              $("#jet_step_2").show();
              document.getElementById("jet_name").focus();
            }
          });

        $(document)
          .off("click", "#buy_cart_jetcredit")
          .on("click", "#buy_cart_jetcredit", (event) => {
            const jet_buy_buttons_submit = $(
              'button[data-button-action="add-to-cart"]',
            );
            if (jet_buy_buttons_submit.length) {
              jet_buy_buttons_submit.eq(0).click();
            }
            jetClose();
          });

        $(document)
          .off("click", "#back2_jetcredit")
          .on("click", "#back2_jetcredit", (event) => {
            $("#jet_step_2").hide();
            $("#jet_step_1").show();
            document.getElementById("jet_parva").focus();
          });

        $(document)
          .off("input", "#jet_egn")
          .on("input", "#jet_egn", (event) => {
            const input = event.target.value;
            const regex = /^[0-9]{0,10}$/;
            if (!regex.test(input)) {
              event.target.value = input.slice(0, -1);
            }
          });

        $(document)
          .off("input", "#jet_phone")
          .on("input", "#jet_phone", (event) => {
            const input = event.target.value;
            const regex = /^[+0-9]+$/;
            if (!regex.test(input)) {
              event.target.value = input.slice(0, -1);
            }
          });

        $(document)
          .off("click", "#buy2_jetcredit")
          .on("click", "#buy2_jetcredit", (event) => {
            if (!isQuoteCurrent()) {
              invalidateQuote();
              jetShowCustomAlert(offerUi.missingOffer, false);
              return;
            }
            if (checkForm()) jetSend();
          });

        $(document)
          .off("click", "#uslovia")
          .on("click", "#uslovia", () => {
            changeBtnJetcredit();
            changeBtnJetcreditBuy();
          });

        $(document)
          .off("click", "#uslovia1")
          .on("click", "#uslovia1", () => {
            changeBtnJetcredit();
            changeBtnJetcreditBuy();
          });

        $(document)
          .off("click", "#uslovia2")
          .on("click", "#uslovia2", () => {
            changeBtnJetcreditBuy();
          });
      }

      jetResetPopupSteps();

      jetCalculate();
    }
  };

  let quoteRevision = 0;
  const offerUi = window.CreditjetBasket;
  let verifiedQuote = null;
  let submissionId = null;
  let sending = false;
  let calculatorTrigger = null;
  const currentSelection = () => [
    String($("#jet_product_id").val()), String(jetGetSelectedProductAttributeId()),
    String(productQuantity()), card,
  ].join(":");
  const downPayment = () => $("#jet_parva").val() || "0";
  const isQuoteCurrent = () => !selectionUpdating && offerUi.hasOffer(verifiedQuote)
    && verifiedQuote.selection === currentSelection() && verifiedQuote.downPayment === downPayment()
    && verifiedQuote.jet_vnoski === $("#jet_vnoski").val();

  const status = (message) => offerUi.setStatus("jet_financial_message", message);
  const invalidateQuote = () => {
    ++quoteRevision;
    cancelDownPayment();
    verifiedQuote = null;
    status("");
    changeBtnJetcredit();
    changeBtnJetcreditBuy();
  };

  const jetCalculate = () => {
    if (!$("#jet_static_token").length || selectionUpdating || sending) {
      return;
    }
    const combination = jetGetSelectedProductAttributeId();
    const quantity = productQuantity();
    invalidateQuote();
    if (combination === null) return;
    const revision = quoteRevision;
    const selection = currentSelection();
    const initial = downPayment();
    $("#jet_vnoska, #jet_vnoska_card").text("");
    status(offerUi.pending);
    $.ajax({
      url:
        prestashop.urls.base_url +
        "index.php?fc=module&module=creditjet&controller=JetCalculate",
      type: "POST",
      dataType: "json",
      data: {
        jet_context: "product",
        jet_token: $("#jet_static_token").val(),
        ...(submissionId ? { jet_submission_id: submissionId } : {}),
        jet_card: card,
        jet_parva: initial,
        jet_vnoski: $("#jet_vnoski").val() || "",
        jet_product_id: $("#jet_product_id").val(),
        jet_product_attribute_id: combination,
        jet_quantity: quantity,
      },
      success: function (json) {
        if (revision !== quoteRevision || selection !== currentSelection() || initial !== downPayment()) {
          return;
        }
        if (Array.isArray(json.jet_allowed_terms)) {
          $("#jet_vnoski option").each(function () {
            this.disabled = !json.jet_allowed_terms.includes(Number(this.value));
          });
        }
        status(json.message || "");
        if (json.success !== "success") {
          $("#jet_priceall, #jet_vnoska_popup, #jet_total_credit_price, #jet_gpr, #jet_glp, #jet_obshto").text("");
          if (json.code === "non_eur_currency") {
            $("#jet-product-button-container, #jet-product-popup-container").hide();
          } else if (json.code === "financing_unavailable" || json.code === "principal_below_minimum") {
            $("#jet-product-button-container").hide();
          }
          return;
        }

        verifiedQuote = offerUi.hasOffer(json) ? { ...json, selection, downPayment: initial } : null;
        if (verifiedQuote) submissionId = verifiedQuote.jet_submission_id;
        $("#jet-product-button-container").toggle(json.jet_show_button === true);
        $("#jet_vnoski").val(json.jet_vnoski);
        $("#jet_vnoska").text(json.jet_vnoska_regular ?? "");
        $("#jet_vnoska_card").text(json.jet_vnoska_card ?? "");
        $("#jet_vnoski_text, #jet_vnoski_text_card").text(json.jet_vnoski);
        $("#jet_priceall").text(json.jet_priceall);
        $("#jet_total_credit_price").text(json.jet_total_credit_price);
        $("#jet_vnoska_popup").text(json.jet_vnoska);
        $("#jet_gpr").text(json.jet_gpr);
        $("#jet_glp").text(json.jet_glp);
        $("#jet_obshto").text(json.jet_obshto);
        changeBtnJetcredit();
        changeBtnJetcreditBuy();
      },
      error: function () {
        if (revision === quoteRevision) status(offerUi.missingOffer);
      },
    });
  };

  const jetClose = () => {
    if (sending) return;
    submissionId = null;
    $("#jet_egn").val("");
    offerUi.resetAddress();
    invalidateQuote();
    jetGetActivePopup().hide();
    if (calculatorTrigger?.isConnected) calculatorTrigger.focus();
    calculatorTrigger = null;
    $("#jet_step_1").show();
    $("#jet_step_2").hide();
    $("#uslovia").prop("checked", false);
    $("#uslovia1").prop("checked", false);
    $("#uslovia2").prop("checked", false);

    const jet_parva = $("#jet_parva");
    if (parseFloat(jet_parva.val()) !== 0) {
      jet_parva.val(0);
      jetCalculate();
    }
    changeBtnJetcredit();
  };

  const changeBtnJetcredit = () => {
    const canContinue = isQuoteCurrent() && $("#uslovia").is(":checked") && $("#uslovia1").is(":checked");
    $("#buy_jetcredit").prop("disabled", !canContinue).css("opacity", canContinue ? 1 : 0.5);
  };

  const changeBtnJetcreditBuy = () => {
    const canSend = !sending && isQuoteCurrent() && ["#uslovia", "#uslovia1", "#uslovia2"].every((id) => $(id).is(":checked"));
    $("#buy2_jetcredit").prop("disabled", !canSend).css("opacity", canSend ? 1 : 0.5);
  };

  const jetShowCustomAlert = (message, exit) => offerUi.showNotice($, message, exit ? jetClose : null);

  const productForm = () => document.getElementById("add-to-cart-or-refresh");
  const productQuantity = () => productForm()?.querySelector('#quantity_wanted, input[name="qty"], input[name="quantity"]')?.value
    ?? $("#quantity_wanted").val() ?? 1;
  const readProductDetails = (details) => {
    try { return JSON.parse(details.dataset.product); } catch (error) { return null; }
  };
  const jetGetSelectedProductAttributeId = () => {
    const productId = Number($("#jet_product_id").val());
    const confirmed = refreshedSelection?.productId === productId ? refreshedSelection.combination : null;
    const selected = new Set();
    for (const details of document.querySelectorAll(productDetailsSelector)) {
      const state = readProductDetails(details);
      if (Number(state?.id_product ?? state?.id) === productId && /^[0-9]+$/.test(String(state.id_product_attribute))) {
        selected.add(Number(state.id_product_attribute));
      }
    }
    if (selected.size > 1) return null;
    if (selected.size === 1) {
      const combination = selected.values().next().value;
      return confirmed === null || combination === confirmed ? combination : null;
    }
    const form = productForm();
    const attribute = form?.elements.namedItem("id_product_attribute")?.value;
    if (Number(form?.elements.namedItem("id_product")?.value) === productId && /^[0-9]+$/.test(attribute)) {
      return confirmed === null || Number(attribute) === confirmed ? Number(attribute) : null;
    }
    return confirmed ?? 0;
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
    const valid = window.CreditjetBasket.checkAddress() && check;
    if (!valid) document.querySelector("#jet_step_2 input.error")?.focus();
    return valid;
  };

  const jetSend = () => {
    if (sending || !isQuoteCurrent() || !["#uslovia", "#uslovia1", "#uslovia2"].every((id) => $(id).is(":checked"))) return;
    const offer = verifiedQuote;
    sending = true;
    changeBtnJetcreditBuy();
    $("#jet_alert_overlay").text(offerUi.sending).addClass("show");
    const interrupted = () => {
      sending = false;
      changeBtnJetcreditBuy();
      jetShowCustomAlert(offerUi.interruptedSubmission, false);
    };
    const jet_quantity = productQuantity();
    const jetProductAttributeId = jetGetSelectedProductAttributeId();
    $.ajax({
      url:
        prestashop.urls.base_url +
        "index.php?fc=module&module=creditjet&controller=JetSend",
      type: "POST",
      dataType: "json",
      data: {
        jet_token: $("#jet_submit_token").val(),
        jet_priceall: offer.jet_priceall,
        jet_vnoski: offer.jet_vnoski,
        jet_vnoska: offer.jet_vnoska,
        jet_parva: offer.jet_parva,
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
        jet_product_id: $("#jet_product_id").val(),
        jet_quantity: jet_quantity,
        jet_product_attribute_id: jetProductAttributeId,
      },
      success: function (json) {
        if (!json || !["success", "unsuccess"].includes(json.success)) {
          interrupted();
          return;
        }
        sending = false;
        if (verifiedQuote === offer && !offerUi.isHeldSubmission(json.code)) invalidateQuote();
        changeBtnJetcreditBuy();
        if (json.success === "success") {
          jetShowCustomAlert(
            json.message || "Успешно изпратихте Вашата заявка за лизинг към ПБ Лични Финанси. Очаквайте контакт за потвърждаване на направената от Вас заявка.",
            true,
          );
        } else if (json.code === "non_eur_currency" || json.code === "non_eur_order_currency") {
          ++quoteRevision;
          $("#jet-product-button-container, #jet-product-popup-container").hide();
          jetShowCustomAlert("Финансирането е достъпно само в евро.", false);
        } else if (json.message) {
          jetShowCustomAlert(json.message, false);
        } else if (json.code === "stale_financial_values") {
          jetShowCustomAlert("Цената или избраните опции не могат да бъдат потвърдени. Преизчислете или се свържете с магазина.", false);
        } else {
          jetShowCustomAlert(
            "Не можете да изпратите Вашата заявка за лизинг към ПБ Лични Финанси. Моля опитайте по-късно.",
            false,
          );
        }
      },
      error: interrupted,
    });
  };

  const jetContainsDivWithClass = (nodeList, className) => {
    for (var i = 0; i < nodeList.length; i++) {
      var node = nodeList[i];
      if (node.tagName === "DIV" && node.classList.contains(className)) {
        return true;
      }
    }
    return false;
  };

  $(document).on(
    "change input",
    "#quantity_wanted, input[name='qty'], input[name=qty]",
    function () {
      scheduleJetProductRefresh();
    },
  );

  // Variation/combination changes for themes that do not always emit updatedProduct* reliably.
  $(document).on(
    "change",
    [
      "#group_1",
      "#group_2",
      "#group_3",
      "select[name^='group']",
      "input[type='radio'][name^='group']",
      ".input-color",
      ".js-product-variants select",
      ".js-product-variants input",
      "#product-variants select",
      "#product-variants input",
    ].join(", "),
    function () {
      scheduleJetProductRefreshBurst();
    },
  );

  // Click-based variant UIs (swatches/buttons) used by some themes.
  $(document).on(
    "click",
    [
      ".js-product-variants [data-product-attribute]",
      ".js-product-variants .input-color",
      "#product-variants [data-product-attribute]",
      "#product-variants .input-color",
      ".product-variants [data-product-attribute]",
      ".product-variants .input-color",
    ].join(", "),
    function () {
      scheduleJetProductRefreshBurst();
    },
  );

  if (
    typeof prestashop !== "undefined" &&
    typeof prestashop.on === "function"
  ) {
    prestashop.on("updateProduct", (payload) => {
      if (payload?.is_quick_view) return;
      selectionUpdating = true;
      if (payload?.eventType !== "updatedProductQuantity") refreshedSelection = null;
      invalidateQuote();
    });
    prestashop.on("updatedProduct", function (payload) {
      if (payload?.is_quick_view) return;
      if (typeof payload?.product_details === "string" && /^[0-9]+$/.test(String(payload.id_product_attribute))) {
        const fragment = document.createElement("template");
        fragment.innerHTML = payload.product_details;
        const details = fragment.content.querySelectorAll(productDetailsSelector);
        if (details.length === 1) {
          const state = readProductDetails(details[0]);
          const productId = Number(state?.id_product ?? state?.id);
          const combination = Number(payload.id_product_attribute);
          if (productId && productId !== Number($("#jet_product_id").val())) return;
          if (productId && (state.id_product_attribute == null || Number(state.id_product_attribute) === combination)) {
            refreshedSelection = { productId, combination };
          }
        }
      }
      selectionUpdating = false;
      scheduleJetProductRefreshBurst();
    });
    prestashop.on("updatedProductCombination", function () {
      selectionUpdating = false;
      scheduleJetProductRefreshBurst();
    });
  }

  // Some themes dispatch these as jQuery document events instead of prestashop.on callbacks.
  $(document).on("updatedProduct updatedProductCombination", function () {
    selectionUpdating = false;
    scheduleJetProductRefreshBurst();
  });

  const cancelDownPayment = offerUi.bindDownPayment($, () => {
    invalidateQuote();
    status(offerUi.pending);
  }, jetCalculate);
  offerUi.bindCalculatorControls($, jetClose, () => sending);
  jetLoad();
  window.addEventListener("pagehide", () => {
    $("#jet_egn").val("");
    invalidateQuote();
  });
  window.addEventListener("pageshow", ({ persisted }) => { if (persisted) scheduleJetProductRefresh(); });
  scheduleJetProductRefresh();
  setTimeout(function () {
    if (document.getElementById("jet_product_id")) {
      scheduleJetProductRefresh();
    }
  }, 350);
});
