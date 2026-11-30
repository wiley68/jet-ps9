jQuery(document).ready(function ($) {
  const debounce = (func, delay) => {
    let timeoutId;
    return function (...args) {
      clearTimeout(timeoutId);
      timeoutId = setTimeout(() => {
        func.apply(this, args);
      }, delay);
    };
  };

  const jetHidePaymentOptions = () => {
    $('input[name="payment-option"][data-module-name="creditjet"], input[name="payment-option"][data-module-name="creditjetcard"]')
      .each(function () {
        $(this).prop("checked", false).prop("disabled", true);
        $(this).closest(".payment-option").hide();
      });
    $("#jet_btn_pay, #jet_card_btn_pay").prop("disabled", true).closest("form").hide();
    $("form#conditions-to-approve").show();
    $("div#payment-confirmation").addClass("js-payment-confirmation").show();
  };

  const quoteRevision = { jet_: 0, jet_card_: 0 };
  const quoteEligible = { jet_: false, jet_card_: false };

  const updatePayButton = (prefix) => {
    const canPay = quoteEligible[prefix] && $("#" + prefix + "uslovia").is(":checked")
      && $("#" + prefix + "uslovia1").is(":checked") && $("#" + prefix + "egn").val() !== "";
    $("#" + prefix + "btn_pay").prop("disabled", !canPay).css("opacity", canPay ? 1 : 0.5);
  };

  const invalidateQuote = (prefix) => {
    ++quoteRevision[prefix];
    quoteEligible[prefix] = false;
    updatePayButton(prefix);
  };

  const calculate = (prefix, card) => {
    const token = $(card ? "#jet_static_token_card" : "#jet_static_token").val();
    if (!token) {
      return;
    }
    invalidateQuote(prefix);
    const revision = quoteRevision[prefix];
    $.ajax({
      url:
        prestashop.urls.base_url +
        "index.php?fc=module&module=creditjet&controller=JetCalculate&jet_token=" +
        token,
      type: "POST",
      dataType: "json",
      data: {
        jet_context: "checkout",
        jet_card: card,
        jet_parva: $("#" + prefix + "parva").val() || "0",
        jet_vnoski: document.getElementById(prefix + "vnoski")?.value || "",
      },
      success: function (json) {
        if (revision !== quoteRevision[prefix]) {
          return;
        }
        if (Array.isArray(json.jet_allowed_terms)) {
          $("#" + prefix + "vnoski option").each(function () {
            this.disabled = !json.jet_allowed_terms.includes(Number(this.value));
          });
        }
        $("#" + prefix + "financial_message").text(json.message || "").prop("hidden", !json.message);
        if (json.success !== "success") {
          for (const field of ["vnoska", "priceall", "total_credit_price", "gpr", "glp", "obshto"]) {
            $("#" + prefix + field).text("");
          }
          $("#" + prefix + "vnoska_input, #" + prefix + "priceall_input").val("");
          if (json.code === "non_eur_currency") {
            jetHidePaymentOptions();
          }
          return;
        }
        for (const field of ["vnoska", "priceall", "total_credit_price", "gpr", "glp", "obshto"]) {
          $("#" + prefix + field).text(json["jet_" + field]);
        }
        $("#" + prefix + "vnoska_input").val(json.jet_vnoska);
        $("#" + prefix + "priceall_input").val(json.jet_priceall);
        $("#" + prefix + "vnoski").val(json.jet_vnoski);
        quoteEligible[prefix] = json.jet_eligible === true;
        updatePayButton(prefix);
      },
      error: function (error) {
        console.error("Error:", error);
      },
    });
  };

  const jetCalculate = () => calculate("jet_", 0);
  const jetCalculateCard = () => calculate("jet_card_", 1);

  function handleJetEgnChange(event) {
    if (event.target.id == "jet_egn") {
      const input = event.target.value;
      const regex = /^[0-9]{0,10}$/;
      if (!regex.test(input)) {
        event.target.value = input.slice(0, -1);
      }
      jetCalculate();
    }
    if (event.target.id == "jet_card_egn") {
      const input = event.target.value;
      const regex = /^[0-9]{0,10}$/;
      if (!regex.test(input)) {
        event.target.value = input.slice(0, -1);
      }
      jetCalculateCard();
    }
  }

  document.addEventListener("input", debounce(handleJetEgnChange, 1000));
  document.addEventListener("input", (event) => {
    if (event.target.id === "jet_parva") {
      invalidateQuote("jet_");
    }
    if (event.target.id === "jet_card_parva") {
      invalidateQuote("jet_card_");
    }
  });

  document.addEventListener("blur", (event) => {
    if (event.target.id == "jet_egn") {
      jetCalculate();
    }
    if (event.target.id == "jet_card_egn") {
      jetCalculateCard();
    }
  });

  document.addEventListener("click", (event) => {
    if (event.target.id == "btn_preizcisli") {
      jetCalculate();
    }
    if (event.target.id == "jet_card_btn_preizcisli") {
      jetCalculateCard();
    }
    if (event.target.id == "jet_uslovia" || event.target.id == "jet_uslovia1") {
      jetCalculate();
    }
    if (
      event.target.id == "jet_card_uslovia" ||
      event.target.id == "jet_card_uslovia1"
    ) {
      jetCalculateCard();
    }
  });

  document.addEventListener("change", (event) => {
    if (event.target.id === "jet_vnoski" || event.target.id === "jet_parva") {
      jetCalculate();
    }
    if (event.target.id === "jet_card_vnoski" || event.target.id === "jet_card_parva") {
      jetCalculateCard();
    }
  });

  $(document.body).on(
    "click",
    'input[type="radio"][name="payment-option"]',
    function () {
      if ($(this).attr("data-module-name") == "creditjet") {
        $("form#conditions-to-approve").hide();
        $("div#payment-confirmation").removeClass("js-payment-confirmation");
        $("div#payment-confirmation").hide();
        jetCalculate();
      } else {
        if ($(this).attr("data-module-name") == "creditjetcard") {
          $("form#conditions-to-approve").hide();
          $("div#payment-confirmation").removeClass("js-payment-confirmation");
          $("div#payment-confirmation").hide();
          jetCalculateCard();
        } else {
          console.log($(this).attr("data-module-name"));
          $("form#conditions-to-approve").show();
          $("div#payment-confirmation").addClass("js-payment-confirmation");
          $("div#payment-confirmation").show();
        }
      }
    }
  );
});
