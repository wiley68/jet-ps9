jQuery(document).ready(function ($) {
  let card;
  card = 0;
  let jetBindingsInitialized = false;
  let jetProductPriceRefreshTimer = null;
  let jetProductPriceRefreshTimer2 = null;
  let jetProductPriceRefreshTimer3 = null;
  let jetRelinkQueued = false;
  const JET_BUTTON_SCOPE = ".creditjet-product-button-scope";
  const JET_POPUP_SCOPE = ".creditjet-product-popup-scope";
  const JET_POPUP_SELECTOR =
    "[id='jet-product-popup-container'], " + JET_POPUP_SCOPE;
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

  const jetShowActivePopup = () => {
    $(JET_POPUP_SELECTOR).hide();
    const $activePopup = jetGetActivePopup();
    if ($activePopup.length) {
      $activePopup.show();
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
    console.log("jetLoad");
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
            jetShowActivePopup();
          });

        $(document)
          .off("click", "#btn_jet_card")
          .on("click", "#btn_jet_card", (event) => {
            queueJetRelinkProductDom();
            card = 1;
            jetCalculate();
            jetResetPopupSteps();
            jetShowActivePopup();
          });

        $(document)
          .off("click", "#btn_preizcisli")
          .on("click", "#btn_preizcisli", (event) => {
            jetCalculate();
          });

        $(document)
          .off("change", "#jet_vnoski, #jet_parva")
          .on("change", "#jet_vnoski, #jet_parva", () => {
            jetCalculate();
          });

        $(document)
          .off("input", "#jet_parva")
          .on("input", "#jet_parva", invalidateQuote);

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
            if (quoteEligible) {
              $("#jet_step_1").hide("slow");
              $("#jet_step_2").show("slow");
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
            $("#jet_step_2").hide("slow");
            $("#jet_step_1").show("slow");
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
            if (quoteEligible && checkForm()) {
              jetSend();
            }
          });

        $(document)
          .off("click", ".jet_input_text_active")
          .on("click", ".jet_input_text_active", (event) => {
            if (event.target.classList.contains("error")) {
              event.target.classList.remove("error");
            }
          });

        $(document)
          .off("click", "#uslovia")
          .on("click", "#uslovia", () => {
            changeBtnJetcredit();
          });

        $(document)
          .off("click", "#uslovia1")
          .on("click", "#uslovia1", () => {
            changeBtnJetcredit();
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
  let quoteEligible = false;

  const invalidateQuote = () => {
    ++quoteRevision;
    quoteEligible = false;
    changeBtnJetcredit();
    changeBtnJetcreditBuy();
  };

  const jetCalculate = () => {
    if (!$("#jet_static_token").length) {
      return;
    }
    const quantity = $("#quantity_wanted").val() ?? 1;
    invalidateQuote();
    const revision = quoteRevision;
    $.ajax({
      url:
        prestashop.urls.base_url +
        "index.php?fc=module&module=creditjet&controller=JetCalculate&jet_token=" +
        $("#jet_static_token").val(),
      type: "POST",
      dataType: "json",
      data: {
        jet_context: "product",
        jet_card: card,
        jet_parva: $("#jet_parva").val() || "0",
        jet_vnoski: $("#jet_vnoski").val() || "",
        jet_product_id: $("#jet_product_id").val(),
        jet_product_attribute_id: jetGetSelectedProductAttributeId(),
        jet_quantity: quantity,
      },
      success: function (json) {
        if (revision !== quoteRevision) {
          return;
        }
        if (Array.isArray(json.jet_allowed_terms)) {
          $("#jet_vnoski option").each(function () {
            this.disabled = !json.jet_allowed_terms.includes(Number(this.value));
          });
        }
        $("#jet_financial_message").text(json.message || "").prop("hidden", !json.message);
        if (json.success !== "success") {
          $("#jet_priceall, #jet_vnoska_popup, #jet_total_credit_price, #jet_gpr, #jet_glp, #jet_obshto").text("");
          if (json.code === "non_eur_currency") {
            $("#jet-product-button-container, #jet-product-popup-container").hide();
          } else if (json.code === "financing_unavailable" || json.code === "principal_below_minimum") {
            $("#jet-product-button-container").hide();
          }
          return;
        }

        quoteEligible = json.jet_eligible === true;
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
      error: function (error) {
        console.error("Error:", error);
      },
    });
  };

  const jetClose = () => {
    jetGetActivePopup().hide();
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
    const canContinue = quoteEligible && $("#uslovia").is(":checked") && $("#uslovia1").is(":checked");
    $("#buy_jetcredit").prop("disabled", !canContinue).css("opacity", canContinue ? 1 : 0.5);
  };

  const changeBtnJetcreditBuy = () => {
    const canSend = quoteEligible && $("#uslovia2").is(":checked");
    $("#buy2_jetcredit").prop("disabled", !canSend).css("opacity", canSend ? 1 : 0.5);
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
        jetClose();
      }
      $("#jet_alert_overlay").removeClass("show");
    });
    jetAlertBox.append(jetCloseButton);
    $("body").append(jetAlertBox);
  };

  const jetGetSelectedProductAttributeId = () => {
    const input = document.querySelector(
      "#add-to-cart-or-refresh input[name='id_product_attribute'], input[name='id_product_attribute']",
    );
    if (input) {
      const fromInput = parseInt(String(input.value), 10);
      if (!Number.isNaN(fromInput)) {
        return fromInput;
      }
    }

    const details = document.querySelector(
      "#product-details[data-product], .js-product-details[data-product]",
    );
    if (details && details.dataset && details.dataset.product) {
      try {
        const data = JSON.parse(details.dataset.product);
        if (
          data &&
          Object.prototype.hasOwnProperty.call(data, "id_product_attribute")
        ) {
          const fromJson = parseInt(String(data.id_product_attribute), 10);
          if (!Number.isNaN(fromJson)) {
            return fromJson;
          }
        }
      } catch (e) {
        // ignore malformed JSON and fall back to 0
      }
    }

    return 0;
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
    const egnRe =
      /^[0-9]{2}((0[1-9]|1[0-2])|(4[1-9]|5[0-2]))(0[0-9]|1[0-9]|2[0-9]|3[0-1])[0-9]{4}$/;
    const jet_egn = document.getElementById("jet_egn").value.trim();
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
    return check;
  };

  const jetSend = () => {
    $("#jet_alert_overlay").addClass("show");
    let jet_quantity = 1;
    if ($("#quantity_wanted").length > 0) {
      jet_quantity = parseFloat($("#quantity_wanted").val());
    }
    const jetProductAttributeId = jetGetSelectedProductAttributeId();
    $.ajax({
      url:
        prestashop.urls.base_url +
        "index.php?fc=module&module=creditjet&controller=JetSend&jet_token=" +
        $("#jet_static_token").val(),
      type: "POST",
      dataType: "json",
      data: {
        jet_priceall: $("#jet_priceall").text(),
        jet_vnoski: $("#jet_vnoski").val(),
        jet_vnoska: $("#jet_vnoska_popup").text(),
        jet_parva: $("#jet_parva").val(),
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
        if (json.success === "success") {
          jetShowCustomAlert(
            "Успешно изпратихте Вашата заявка за лизинг към ПБ Лични Финанси. Очаквайте контакт за потвърждаване на направената от Вас заявка.",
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
      error: function (error) {
        console.error("Error:", error);
      },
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
    prestashop.on("updatedProduct", function () {
      scheduleJetProductRefreshBurst();
    });
    prestashop.on("updatedProductCombination", function () {
      scheduleJetProductRefreshBurst();
    });
  }

  // Some themes dispatch these as jQuery document events instead of prestashop.on callbacks.
  $(document).on("updatedProduct updatedProductCombination", function () {
    scheduleJetProductRefreshBurst();
  });

  jetLoad();
  scheduleJetProductRefresh();
  setTimeout(function () {
    if (document.getElementById("jet_product_id")) {
      scheduleJetProductRefresh();
    }
  }, 350);
});
