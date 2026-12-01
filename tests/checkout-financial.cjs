const assert = require("node:assert/strict");
const { readFileSync } = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const moduleRoot = path.join(__dirname, "..");
const responses = JSON.parse(readFileSync(0, "utf8"));
const controls = new Map();
const listeners = new Map();
const nativeEvents = new Map();
const radios = new Map();
const nativeMarkup = new Map();
const storage = new Map();
const requests = [];
const dialogs = [];
const nativeConditions = [];
const control = (id) => {
  if (!controls.has(id)) {
    controls.set(id, {});
  }
  return controls.get(id);
};
const document = {
  body: { append: (dialog) => dialogs.push(dialog) },
  addEventListener(event, listener) {
    if (!listeners.has(event)) {
      listeners.set(event, []);
    }
    listeners.get(event).push(listener);
  },
  getElementById: (id) => id === "conditions-to-approve" ? { querySelectorAll: () => nativeConditions } : control(id),
  querySelector(selector) {
    return radios.get(selector.match(/data-module-name="([^"]+)"/)?.[1]) || nativeMarkup.get(selector) || null;
  },
  createElement() {
    return {
      style: {}, isConnected: true, addEventListener() {}, setAttribute() {},
      append(...children) { this.children = children; }, close() {}, focus() {},
      remove() { dialogs.splice(dialogs.indexOf(this), 1); },
      showModal() { this.modal = true; },
    };
  },
};

function $(selector) {
  if (selector === document) {
    return { ready: (callback) => callback($), on() {} };
  }
  if (selector === document.body) {
    return { on() {} };
  }
  const nodes = selector.split(", ").map((id) => control(id.slice(1)));
  const selection = {
    val(value) {
      if (value === undefined) {
        return nodes[0].value;
      }
      nodes.forEach((node) => { node.value = value; });
      return selection;
    },
    is() { return nodes[0].checked === true; },
    text(value) {
      nodes.forEach((node) => { node.text = value; });
      return selection;
    },
    prop(name, value) {
      if (value === undefined) return nodes[0][name];
      nodes.forEach((node) => { node[name] = value; });
      return selection;
    },
    each(callback) { (nodes[0].options || []).forEach((option) => callback.call(option)); },
    css() { return selection; },
    toggle() { return selection; },
    toggleClass() { return selection; },
  };
  return selection;
}
$.ajax = (request) => requests.push(request);

function event(type, id) {
  for (const listener of listeners.get(type)) {
    listener({ target: { ...control(id), id } });
  }
}

function displayQuote(prefix, card) {
  const channel = card ? "card" : "regular";
  control(card ? "jet_static_token_card" : "jet_static_token").value = "fixture";
  control(prefix + "parva").value = "25.50";
  control(prefix + "vnoski").value = "12";
  control(prefix + "vnoski option").options = [{ value: "12" }, { value: "36" }];
  control(prefix + "uslovia").checked = true;
  control(prefix + "uslovia1").checked = true;
  control(prefix + "egn").value = "0001010003";

  event("change", prefix + "vnoski");
  const request = requests.shift();
  assert.equal(request.data.jet_context, "checkout");
  assert.equal(request.data.jet_card, card);
  assert.equal(request.data.jet_parva, "25.50");
  assert.equal(request.data.jet_token, "fixture");
  assert.equal(new URL(request.url).searchParams.has("jet_token"), false);
  const quote = responses[channel];
  request.success(quote);
  assert.equal(control(prefix + "offer").value, quote.jet_offer);
  assert.equal(control(prefix + "submission_id").value, quote.jet_submission_id);
  for (const field of ["vnoska", "gpr", "glp", "obshto"]) {
    assert.equal(control(prefix + field).text, quote["jet_" + field]);
  }
  assert.equal(control(prefix + "vnoska_input").value, quote.jet_vnoska);
  assert.equal(control(prefix + "btn_pay").disabled, false);

  const template = readFileSync(path.join(moduleRoot, "views/templates/hook/jet_checkout" + (card ? "_card" : "") + ".tpl"), "utf8");
  assert.match(template, new RegExp('step="0\\.01" id="' + prefix + 'parva"'));
  for (const field of ["gpr", "glp"]) {
    assert.ok(template.includes('id="' + prefix + field + '"'));
  }
}

const context = vm.createContext({
  jQuery: $, document, window: {
    addEventListener() {},
    sessionStorage: {
      getItem: (key) => storage.get(key) ?? null,
      setItem: (key, value) => storage.set(key, value),
      removeItem: (key) => storage.delete(key),
    },
  },
  prestashop: { urls: { base_url: "https://example.invalid/" }, on: (name, handler) => nativeEvents.set(name, handler) },
  console, setTimeout, clearTimeout, URLSearchParams,
});
const runScript = (file) => vm.runInContext(readFileSync(path.join(moduleRoot, "js", file), "utf8"), context);
runScript("creditjet_basket.js");
runScript("creditjet_checkout.js");

displayQuote("jet_", 0);
displayQuote("jet_card_", 1);
assert.notEqual(control("jet_glp").text, control("jet_card_glp").text);
assert.notEqual(control("jet_gpr").text, control("jet_card_gpr").text);

event("change", "jet_card_vnoski");
const previous = requests.shift();
event("input", "jet_card_parva");
assert.equal(control("jet_card_btn_pay").disabled, true);
event("change", "jet_card_parva");
requests.shift().success(responses.belowFloor);
previous.success(responses.card);
assert.equal(control("jet_card_btn_pay").disabled, true);
assert.equal(control("jet_card_gpr").text, "");
assert.equal(control("jet_card_financial_message").text, "Минималната месечна вноска е 10.00 евро.");
assert.equal(control("jet_card_vnoski option").options[1].disabled, true);
assert.equal(control("jet_btn_pay").disabled, false);
console.log("PASS Checkout Regular and Card figures, cent inputs, term options and rejected/stale responses.");

radios.set("creditjet", { id: "payment-option-1", checked: true });
radios.set("creditjetcard", { id: "payment-option-2", checked: false });
control("jet_vnoski").value = "36";
event("change", "jet_vnoski");
const beforeChange = requests.shift();
assert.equal(beforeChange.data.jet_vnoski, "36");
nativeEvents.get("updateCart")();
assert.equal(control("jet_btn_pay").disabled, true);
assert.equal(control("jet_card_btn_pay").disabled, true);
assert.equal(control("jet_source").value, "");
nativeEvents.get("updatedCart")();
const superseded = requests.shift();
nativeEvents.get("updatedDeliveryForm")();
const current = requests.shift();
beforeChange.success(responses.regular);
superseded.success({ success: "unsuccess", code: "non_eur_currency" });
assert.equal(radios.get("creditjet").checked, true);
assert.equal(control("jet_btn_pay").disabled, true);
assert.equal(current.data.jet_basket_discovery, "1");
current.success({
  success: "success",
  jet_source: "current-cart",
  jet_allowed_terms: [3, 6, 9, 10, 12],
  jet_schemes: {
    jet: { valid: true, calculation: { jet_vnoski: "3" } },
    jet_card: { valid: false },
  },
});
const exact = requests.shift();
assert.equal(exact.data.jet_vnoski, "36", "Discovery must not replace the explicit term");
assert.equal(exact.data.jet_expected_source, "current-cart");
assert.equal(radios.get("creditjetcard").disabled, true);
exact.success({
  success: "unsuccess", code: "invalid_financing_term", jet_allowed_terms: [3, 6, 9, 10, 12],
  message: "Изберете допустим срок за изплащане.",
});
assert.equal(control("jet_vnoski").value, "36");
assert.equal(control("jet_btn_pay").disabled, true);
assert.equal(control("jet_financial_message").text, "Изберете допустим срок за изплащане.");

control("jet_vnoski").value = "3";
event("change", "jet_vnoski");
requests.shift().success({ success: "unsuccess", code: "different_rates", jet_source: "current-cart" });
assert.equal(dialogs.length, 1);
assert.equal(dialogs[0].children[0].textContent, "Информация");
assert.equal(dialogs[0].modal, true);
assert.equal(control("jet_btn_pay").disabled, true);
event("change", "jet_vnoski");
requests.shift().success({ ...responses.regular, jet_vnoski: "3", jet_source: "current-cart" });
assert.equal(dialogs.length, 0);
assert.equal(control("jet_source").value, "current-cart");
assert.equal(control("jet_btn_pay").disabled, false);
const shopCondition = { name: "conditions_to_approve[terms-and-conditions]", value: "1", checked: false };
nativeConditions.push(shopCondition);
const form = { dataset: { jetCheckout: "jet_" } };
let prevented = false;
for (const listener of listeners.get("submit")) listener({ target: form, preventDefault() { prevented = true; } });
assert.equal(prevented, true, "Native required conditions must block submission");
shopCondition.checked = true;
prevented = false;
for (const listener of listeners.get("submit")) listener({ target: form, preventDefault() { prevented = true; } });
assert.equal(prevented, false);
const submitted = new Map();
for (const listener of listeners.get("formdata")) listener({ target: form, formData: submitted });
assert.equal(submitted.get(shopCondition.name), "1");
nativeConditions.length = 0;
console.log("PASS Checkout native updates, independent availability, exact-term errors and stale responses.");

nativeMarkup.set(".js-cart-payment-step-refresh", {});
nativeMarkup.set("form[data-jet-checkout][data-jet-cart]", { dataset: { jetCart: "81" } });
control("jet_vnoski").value = "36";
event("change", "jet_vnoski");
nativeEvents.get("updateCart")();
const saved = JSON.parse(storage.get("creditjet-checkout-choices"));
assert.deepEqual(saved.choices[0], { term: "36", initial: "25.50" });
assert.equal(saved.cart, "81");

// Simulate core rerendering Checkout after a successful voucher change.
control("jet_vnoski").value = "3";
control("jet_parva").value = "0.00";
requests.length = 0;
runScript("creditjet_checkout.js");
assert.equal(storage.has("creditjet-checkout-choices"), false);
assert.equal(requests[0].data.jet_vnoski, "36");
assert.equal(requests[0].data.jet_parva, "25.50");
assert.equal(control("jet_btn_pay").disabled, true);
console.log("PASS Checkout retains the exact term across the native payment-step reload.");
