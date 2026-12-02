const assert = require("node:assert/strict");
const { readFileSync } = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const nodes = new Map(), native = new Map(), jqueryEvents = new Map(), delegated = [], pending = [], dialogs = [], alerts = [];
function node(id = "") {
  return {
    id, value: "", innerText: "", children: [], dataset: {}, style: {}, isConnected: true, visible: true,
    querySelector(selector) { return nodes.get(selector); },
    addEventListener() {}, setAttribute() {}, removeAttribute() {}, toggleAttribute() {}, focus() {}, close() {},
    append(...children) { this.children.push(...children); },
    prepend(child) { child.parentNode = this; this.children.unshift(child); },
    showModal() { dialogs.push(this); },
    remove() { dialogs.splice(dialogs.indexOf(this), 1); this.isConnected = false; },
    classList: { add() {}, remove() {}, toggle() {} },
  };
}

function get(id) {
  if (!nodes.has(id)) nodes.set(id, node(id.replace(/^#/, "")));
  return nodes.get(id);
}

const document = {
  body: node(), createElement: node,
  addEventListener() {},
  querySelector: get,
  querySelectorAll: (selector) => [get(selector)],
  getElementById: (id) => get("#" + id),
};
const root = get("#jet-product-button-container");
root.dataset.jetSource = "original-cart";
const regular = get('[data-jet-cart-channel="jet"]');
const card = get('[data-jet-cart-channel="jet_card"]');
regular.visible = false;
card.dataset.jetTerm = "6";
get("#jet_static_token").value = "fixture";
get("#jet_submit_token").value = "fixture-submit";
get("#jet-product-popup-container").visible = false;
for (const [field, value] of Object.entries({
  jet_name: "Примерно", jet_lastname: "Лице", jet_egn: "0001010003",
  jet_phone: "0000000000", jet_email: "applicant@example.invalid", jet_address: "ул. Примерна 1",
})) get("#" + field).value = value;
for (const id of ["#uslovia", "#uslovia1", "#uslovia2"]) get(id).checked = true;
const terms = get("#jet_vnoski option");
terms.options = ["3", "6", "12", "36"].map((value) => ({ value }));

function $(arg, options) {
  if (arg === document) {
    return {
      ready: (callback) => callback($),
      on(event, selector, handler) {
        if (typeof selector === "function") jqueryEvents.set(event, selector);
        else delegated.push({ event, selector, handler });
      },
    };
  }
  const elements = typeof arg === "string" ? arg.split(", ").map(get) : arg ? [arg] : [];
  if (arg === "<p></p>") alerts.push(options.text);
  const first = elements[0];
  const selection = {
    val(value) {
      if (value === undefined) return first?.value;
      elements.forEach((element) => { element.value = value; });
      return selection;
    },
    text(value) {
      if (value === undefined) return first?.innerText;
      elements.forEach((element) => { element.innerText = value; });
      return selection;
    },
    prop(name, value) {
      if (value === undefined) return first?.[name];
      elements.forEach((element) => { element[name] = value; });
      return selection;
    },
    is(selector) { return !!first?.[selector === ":checked" ? "checked" : "visible"]; },
    find: $,
    css() { return selection; },
    toggle(visible) { elements.forEach((element) => { element.visible = visible; }); return selection; },
    show() { return selection.toggle(true); },
    hide() { return selection.toggle(false); },
    each(callback) { (first?.options || []).forEach((option) => callback.call(option)); return selection; },
    addClass() { return selection; }, removeClass() { return selection; },
    append() { return selection; }, on() { return selection; },
  };
  return selection;
}
$.ajax = (request) => pending.push(request);

function fire(event, selector) {
  for (const binding of delegated) {
    if (binding.event === event && binding.selector.split(", ").includes(selector)) {
      binding.handler.call(get(selector), { target: get(selector) });
    }
  }
}

function discovery(source, regularTerm, cardTerm) {
  const scheme = (term) => ({ valid: !!term, calculation: term ? { jet_vnoski: term, jet_vnoska: "24.40" } : null });
  return { success: "success", jet_source: source, jet_schemes: { jet: scheme(regularTerm), jet_card: scheme(cardTerm) } };
}
function quote(source, term) {
  return {
    success: "success", jet_eligible: true, jet_source: source, jet_vnoski: term, jet_allowed_terms: [3, 6, 12, 36],
    jet_offer: "fixture-offer", jet_submission_id: "fixture-attempt", jet_expires: Math.floor(Date.now() / 1000) + 1800,
    jet_parva: "0.00", jet_vnoska: "24.40", jet_priceall: "144.00", jet_total_credit_price: "144.00",
    jet_gpr: "12.00", jet_glp: "12.00", jet_obshto: "146.40",
  };
}

const context = vm.createContext({
  jQuery: $, document, window: { addEventListener() {} },
  setTimeout, clearTimeout, URLSearchParams,
  prestashop: { urls: { base_url: "https://example.invalid/" }, on: (name, handler) => native.set(name, handler) },
});
const sources = process.argv[2] ? [process.argv[2]] :
  ["creditjet_front.js", "creditjet_cart.js"].map((file) => path.join(__dirname, "..", "js", file));
for (const source of sources) {
  vm.runInContext(readFileSync(source, "utf8"), context);
}

fire("click", "#btn_jet");
assert.equal(pending.length, 0, "Ineligible Regular button must not open");
fire("click", "#btn_jet_card");
const cardQuote = pending.shift();
assert.equal(cardQuote.data.jet_card, 1);
assert.equal(cardQuote.data.jet_vnoski, "6");
assert.equal(get("#buy_jetcredit").disabled, true);
cardQuote.success(quote("original-cart", "6"));
assert.equal(get("#buy_jetcredit").disabled, false);
assert.equal(get("#buy2_jetcredit").disabled, false);

fire("click", "#buy2_jetcredit");
const submitted = pending.shift();
assert.equal(get("#buy2_jetcredit").disabled, true);
submitted.success(null);
assert.equal(alerts.at(-1), "Връзката прекъсна или получихме неочакван отговор. Заявката може да е приета. При повторно натискане на „Изпрати“ ще проверим същата заявка.");
assert.equal(get("#buy2_jetcredit").disabled, false);
fire("click", "#buy2_jetcredit");
const replay = pending.shift();
assert.deepEqual(replay.data, submitted.data, "An interrupted response must keep the original Cart attempt.");
replay.success({ success: "unsuccess", code: "uncertain", message: "Подадена заявка за проверка." });
assert.equal(get("#buy2_jetcredit").disabled, false);

fire("submit", ".cart-voucher form");
assert.equal(get("#buy2_jetcredit").disabled, true);
jqueryEvents.get("ajaxSuccess.creditjetBasket")({}, { responseJSON: { hasError: true } }, { data: "ajax=1&addDiscount=1" });
pending.shift().success(discovery("original-cart", null, "6"));
pending.shift().success(quote("original-cart", "6"));
assert.equal(get("#buy2_jetcredit").disabled, false, "Rejected voucher must not stall Cart eligibility");

get("#jet_vnoski").value = "36";
fire("change", "#jet_vnoski");
const oldQuote = pending.shift();
native.get("updateCart")();
assert.equal(get("#buy2_jetcredit").disabled, true);
assert.equal(card.visible, false);
native.get("updatedCart")();
const oldDiscovery = pending.shift();
native.get("updatedDeliveryForm")();
const newDiscovery = pending.shift();
oldQuote.success(quote("original-cart", "36"));
assert.equal(get("#buy_jetcredit").disabled, true);
newDiscovery.success(discovery("revised-cart", "3", "12"));
oldDiscovery.success(discovery("original-cart", null, "6"));
assert.equal(card.visible, true);
assert.equal(regular.visible, true);
const newQuote = pending.shift();
assert.equal(newQuote.data.jet_vnoski, "36");
assert.equal(newQuote.data.jet_expected_source, "revised-cart");
newQuote.success({ success: "unsuccess", code: "excluded", jet_allowed_terms: [3, 6, 12] });
assert.equal(get("#jet_vnoski").value, "36");
assert.equal(terms.options.find(({ value }) => value === "36").disabled, false);
assert.equal(get("#buy2_jetcredit").disabled, true);
assert.equal(dialogs.length, 1);
assert.deepEqual(dialogs[0].children.map(({ textContent }) => textContent), [
  "Информация",
  "За избраните условия продуктите в количката не могат да бъдат закупени заедно на изплащане. Моля, изберете друг срок или условия.",
  "Ако желаете, можете да закупите на изплащане всеки продукт поотделно.",
  "Добре",
]);
assert.equal(get("#jet_financial_message").textContent, "");

get("#jet_vnoski").value = "3";
fire("change", "#jet_vnoski");
const beforeCurrency = pending.shift();
assert.equal(get("#jet_financial_message").textContent, "Преизчисляване…");
native.get("updateCart")();
native.get("updatedCart")();
pending.shift().success({ success: "unsuccess", code: "non_eur_currency" });
beforeCurrency.success(quote("revised-cart", "3"));
assert.equal(root.visible, false);
assert.equal(get("#jet-product-popup-container").visible, false);
assert.equal(get("#buy_jetcredit").disabled, true);
assert.equal(get("#buy2_jetcredit").disabled, true);
assert.equal(dialogs.length, 0);
console.log("PASS Cart independent previews, explicit terms, conflict dialog, native updates, currency and response ordering.");
