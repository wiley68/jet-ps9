jQuery(document).ready(function ($) {
  let card;
  card = 0;
  let jetCartRefreshObserver = null;
  let jetCartRefreshTimer = null;
  let jetObservedCartRoot = null;
  let jetCartRecalcBusy = false;
  let jetCartNetworkHooksReady = false;

  /* function */
  const jetLoad = () => {
    if ($("#btn_jet").length !== 0) {
      $("#jet_step_1").css("display", "block");
      $("#jet_step_2").css("display", "none");

      $("#btn_jet").on("click", function (event) {
        card = 0;
        jetCalculate();
        $("#jet-product-popup-container").css("display", "block");
      });

      if ($("#btn_jet_card").length !== 0) {
        $("#btn_jet_card").on("click", function (event) {
          card = 1;
          jetCalculate();
          $("#jet-product-popup-container").css("display", "block");
        });
      }

      $("#back_jetcredit").on("click", function (event) {
        jetClose();
      });

      $("#close_jetcredit").on("click", function (event) {
        jetClose();
      });

      $("#buy_jetcredit").on("click", function (event) {
        if (quoteEligible) {
          $("#jet_step_1").css("display", "none");
          $("#jet_step_2").css("display", "block");
        }
      });

      $("#back2_jetcredit").on("click", function (event) {
        $("#jet_step_2").css("display", "none");
        $("#jet_step_1").css("display", "block");
      });

      $("#jet_egn").on("input", function (event) {
        const input = $(this).val();
        const regex = /^[0-9]{0,10}$/;
        if (!regex.test(input)) {
          $(this).val(input.slice(0, -1));
        }
      });

      $("#jet_phone").on("input", function (event) {
        const input = $(this).val();
        const regex = /^[+0-9]+$/;
        if (!regex.test(input)) {
          $(this).val(input.slice(0, -1));
        }
      });

      $("#buy2_jetcredit").on("click", function (event) {
        if (quoteEligible && checkForm()) {
          jetSend();
        }
      });

      $(".jet_input_text_active").on("click", function (event) {
        if ($(this).hasClass("error")) {
          $(this).removeClass("error");
        }
      });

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
        jet_context: "cart",
        jet_card: card,
        jet_parva: $("#jet_parva").val() || "0",
        jet_vnoski: $("#jet_vnoski").val() || "",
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
    $("#jet-product-popup-container").css("display", "none");
    $("#jet_step_1").css("display", "block");
    $("#jet_step_2").css("display", "none");
    $("#uslovia").prop("checked", false);
    $("#uslovia1").prop("checked", false);
    $("#uslovia2").prop("checked", false);
    const $jet_parva = $("#jet_parva");
    if (parseFloat($("#jet_parva").val()) !== 0) {
      $("#jet_parva").val(0);
      jetCalculate();
    }
    changeBtnJetcredit();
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

  const jetSend = () => {
    $("#jet_alert_overlay").addClass("show");
    $.ajax({
      url:
        prestashop.urls.base_url +
        "index.php?fc=module&module=creditjet&controller=JetSendCart&jet_token=" +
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

  const changeBtnJetcredit = () => {
    const canContinue = quoteEligible && $("#uslovia").is(":checked") && $("#uslovia1").is(":checked");
    $("#buy_jetcredit").prop("disabled", !canContinue).css("opacity", canContinue ? 1 : 0.5);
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

  const jetDebounce = (func, delay) => {
    let inDebounce;
    return function () {
      const context = this;
      const args = arguments;
      clearTimeout(inDebounce);
      inDebounce = setTimeout(() => func.apply(context, args), delay);
    };
  };

  const jetRelinkCartPopup = () => {
    const $all = $("#jet-product-popup-container");
    if ($all.length === 0) {
      return;
    }
    const $host = $(".cart-grid, #wrapper, #content-wrapper, body").first();
    let $keep = $all.last();
    if ($host.length) {
      const $inside = $all.filter(function () {
        return $.contains($host[0], this);
      });
      if ($inside.length) {
        $keep = $inside.last();
      }
    }
    $all.not($keep).remove();
    $keep.prependTo("body");
  };

  const jetScheduleCartRecalculation = () => {
    if (jetCartRecalcBusy) {
      return;
    }
    if (jetCartRefreshTimer !== null) {
      clearTimeout(jetCartRefreshTimer);
    }
    jetCartRefreshTimer = setTimeout(function () {
      jetCartRefreshTimer = null;
      jetCartRecalcBusy = true;
      jetSetupAjaxCartObserver();
      jetRelinkCartPopup();
      jetCalculate();
      setTimeout(function () {
        jetCartRecalcBusy = false;
      }, 250);
    }, 120);
  };

  const jetScheduleCartRecalculationBurst = () => {
    jetScheduleCartRecalculation();
    setTimeout(jetScheduleCartRecalculation, 300);
    setTimeout(jetScheduleCartRecalculation, 700);
  };

  const jetSetupAjaxCartObserver = () => {
    if (typeof MutationObserver === "undefined") {
      return;
    }
    const cartRoot = document.querySelector(".cart-overview.js-cart, .js-cart");
    if (!cartRoot) {
      return;
    }
    if (jetCartRefreshObserver !== null && jetObservedCartRoot === cartRoot) {
      return;
    }
    if (jetCartRefreshObserver !== null) {
      jetCartRefreshObserver.disconnect();
    }
    jetCartRefreshObserver = new MutationObserver(function (mutations) {
      for (let i = 0; i < mutations.length; i += 1) {
        const mutation = mutations[i];
        if (
          mutation.type === "childList" &&
          (mutation.addedNodes.length > 0 || mutation.removedNodes.length > 0)
        ) {
          jetScheduleCartRecalculation();
          return;
        }
        if (
          mutation.type === "characterData" ||
          mutation.type === "attributes"
        ) {
          jetScheduleCartRecalculation();
          return;
        }
      }
    });
    jetObservedCartRoot = cartRoot;
    jetCartRefreshObserver.observe(cartRoot, {
      childList: true,
      subtree: true,
      characterData: true,
      attributes: true,
      attributeFilter: ["value", "data-refresh-url"],
    });
  };

  const jetIsCartAjaxUrl = (url) => {
    if (typeof url !== "string" || url === "") {
      return false;
    }
    return (
      url.indexOf("action=refresh") !== -1 ||
      url.indexOf("update=1") !== -1 ||
      url.indexOf("delete=1") !== -1
    );
  };

  const jetSetupCartNetworkHooks = () => {
    if (jetCartNetworkHooksReady) {
      return;
    }
    jetCartNetworkHooksReady = true;

    if (typeof window.fetch === "function") {
      const originalFetch = window.fetch;
      window.fetch = function (input, init) {
        let reqUrl = "";
        if (typeof input === "string") {
          reqUrl = input;
        } else if (input && typeof input.url === "string") {
          reqUrl = input.url;
        }
        return originalFetch.call(this, input, init).then(function (resp) {
          if (jetIsCartAjaxUrl(reqUrl)) {
            jetScheduleCartRecalculationBurst();
          }
          return resp;
        });
      };
    }

    if (
      typeof window.XMLHttpRequest === "function" &&
      window.XMLHttpRequest.prototype
    ) {
      const xhrProto = window.XMLHttpRequest.prototype;
      const originalOpen = xhrProto.open;
      const originalSend = xhrProto.send;
      xhrProto.open = function (method, url) {
        this.__jetCartUrl = typeof url === "string" ? url : "";
        return originalOpen.apply(this, arguments);
      };
      xhrProto.send = function () {
        if (
          this.__jetCartHooked !== true &&
          jetIsCartAjaxUrl(this.__jetCartUrl || "")
        ) {
          this.__jetCartHooked = true;
          this.addEventListener("loadend", function () {
            jetScheduleCartRecalculationBurst();
          });
        }
        return originalSend.apply(this, arguments);
      };
    }
  };

  const changeBtnJetcreditBuy = () => {
    const canSend = quoteEligible && $("#uslovia2").is(":checked");
    $("#buy2_jetcredit").prop("disabled", !canSend).css("opacity", canSend ? 1 : 0.5);
  };

  /* body */
  document.addEventListener("click", (event) => {
    if (event.target.id == "uslovia" || event.target.id == "uslovia1") {
      changeBtnJetcredit();
    }
    if (event.target.id == "uslovia2") {
      changeBtnJetcreditBuy();
    }
    if (event.target.id == "btn_preizcisli") {
      jetCalculate();
    }
  });

  document.addEventListener("input", (event) => {
    if (event.target.id === "jet_parva") {
      invalidateQuote();
    }
  });

  document.addEventListener("change", (event) => {
    if (event.target.id === "jet_vnoski" || event.target.id === "jet_parva") {
      jetCalculate();
    }
  });

  $("#jet-product-popup-container").prependTo("body");
  jetRelinkCartPopup();
  jetSetupAjaxCartObserver();
  jetSetupCartNetworkHooks();
  if (
    typeof window.prestashop !== "undefined" &&
    typeof window.prestashop.on === "function"
  ) {
    window.prestashop.on("updatedCart", function () {
      jetScheduleCartRecalculation();
    });
    window.prestashop.on("updateCart", function () {
      jetScheduleCartRecalculationBurst();
    });
  }
  $(document).on(
    "click",
    ".remove-from-cart, .js-remove-from-cart, [data-link-action='delete-from-cart']",
    function () {
      jetScheduleCartRecalculationBurst();
    },
  );
  $(document).on(
    "click",
    ".js-increment-button, .js-decrement-button",
    function () {
      jetScheduleCartRecalculationBurst();
    },
  );
  $(document).on("change input", ".js-cart-line-product-quantity", function () {
    jetScheduleCartRecalculationBurst();
  });

  jetLoad();
  jetScheduleCartRecalculation();
});
