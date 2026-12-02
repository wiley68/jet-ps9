const assert = require("node:assert/strict");
const { readFileSync } = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const controls = new Map();
const handlers = new Map();
const events = new Map();
const requests = [];
const alerts = [];
const control = (id) => {
  if (!controls.has(id)) controls.set(id, {
    value: "", dataset: {}, focus() {}, toggleAttribute() {}, setAttribute() {},
    classList: { add() {}, toggle() {} },
  });
  return controls.get(id);
};
for (const [id, value] of Object.entries({
  jet_product_id: "201", quantity_wanted: "2", jet_vnoski: "12", jet_parva: "0",
  jet_static_token: "calculate-token", jet_submit_token: "submit-token",
  jet_name: "Примерно", jet_lastname: "Лице", jet_egn: "0000000000",
  jet_phone: "0000000000", jet_email: "applicant@example.invalid", jet_address: "ул. Примерна 1",
})) control(id).value = value;
for (const id of ["uslovia", "uslovia1", "uslovia2"]) control(id).checked = true;

const details = (id, combination) => ({ dataset: { product: JSON.stringify({ id_product: id, id_product_attribute: combination }) } });
let nativeDetails = [details(202, 999), details(201, 701)];
const document = {
  getElementById(id) { return id === "add-to-cart-or-refresh" ? null : control(id); },
  querySelectorAll: () => nativeDetails,
  createElement: () => ({ content: { querySelectorAll: () => [details(201, 702)] } }),
};
function $(selector, options) {
  if (selector === document) {
    return {
      ready: (callback) => callback($),
      on(event, target, callback) { handlers.set(event + target, callback); return this; },
      off() { return this; },
    };
  }
  const field = typeof selector === "string" && selector.startsWith("#") ? control(selector.slice(1)) : null;
  if (selector === "<p></p>") alerts.push(options.text);
  return {
    length: field ? 1 : 0,
    val(value) { if (value === undefined) return field?.value; field.value = value; return this; },
    text(value) { if (field) field.text = value; return this; },
    prop(key, value) { if (field) field[key] = value; return this; },
    is: () => field?.checked === true,
    css() { return this; }, last() { return this; }, each() { return this; },
    toggle() { return this; }, show() { return this; }, hide() { return this; }, addClass() { return this; },
    append() { return this; }, on() { return this; },
  };
}
$.ajax = (request) => requests.push(request);
const context = vm.createContext({
  document, jQuery: $, console: { log() {} }, window: { addEventListener() {} },
  prestashop: { urls: { base_url: "https://fixture.invalid/" }, on: (event, listener) => events.set(event, listener) },
  setTimeout() {}, clearTimeout() {}, requestAnimationFrame: (callback) => callback(),
});
const sources = process.argv[2] ? [process.argv[2]] :
  ["creditjet_front.js", "creditjet_product.js"].map((file) => path.join(__dirname, "..", "js", file));
for (const source of sources) {
  vm.runInContext(readFileSync(source, "utf8"), context);
}
const click = (id) => handlers.get("click#" + id)({});
const quote = (offer) => ({
  success: "success", jet_eligible: true, jet_expires: Math.floor(Date.now() / 1000) + 1800,
  jet_offer: offer, jet_submission_id: "fixture-attempt", jet_vnoski: "12", jet_parva: "0.00",
  jet_vnoska: "32.45", jet_priceall: "358.90",
});

const initialQuote = requests.shift();
click("btn_jet");
const regular = requests.shift();
assert.equal(regular.data.jet_token, "calculate-token");
assert.equal(new URL(regular.url).searchParams.has("jet_token"), false);
assert.equal(regular.data.jet_product_attribute_id, 701);
click("btn_jet_card");
const card = requests.shift();
initialQuote.success(quote("superseded-initial"));
regular.success(quote("superseded-regular"));
assert.equal(control("buy2_jetcredit").disabled, true);
card.success(quote("current-card"));
assert.equal(control("buy2_jetcredit").disabled, false);

events.get("updateProduct")({});
assert.equal(control("buy2_jetcredit").disabled, true);
click("btn_preizcisli");
assert.equal(requests.length, 0);
events.get("updatedProduct")({ id_product_attribute: 702, product_details: "fixture" });
click("btn_preizcisli");
assert.equal(requests.length, 0, "Wait for refreshed product details to agree with the native event");
nativeDetails = [details(201, 702), details(202, 999)];
click("btn_preizcisli");
assert.equal(requests[0].data.jet_product_attribute_id, 702);
const olderQuantity = requests.shift();
control("quantity_wanted").value = "3";
olderQuantity.success(quote("superseded-quantity"));
assert.equal(control("buy2_jetcredit").disabled, true);

click("btn_preizcisli");
requests.shift().success(quote("current-combination-and-quantity"));
click("buy2_jetcredit");
const submitted = requests.shift();
assert.equal(submitted.data.jet_offer, "current-combination-and-quantity");
assert.equal(submitted.data.jet_product_attribute_id, 702);
assert.equal(submitted.data.jet_quantity, "3");
assert.equal(submitted.data.jet_card, 1);
assert.equal(submitted.data.jet_egn, "0000000000");
assert.equal(submitted.data.jet_address, "ул. Примерна 1");
assert.equal(submitted.data.jet_uslovia2, 1);
assert.equal(submitted.data.jet_token, "submit-token");
assert.equal(new URL(submitted.url).searchParams.has("jet_token"), false);
submitted.error();
assert.equal(alerts.at(-1), "Връзката прекъсна или получихме неочакван отговор. Заявката може да е приета. При повторно натискане на „Изпрати“ ще проверим същата заявка.");
assert.equal(control("buy2_jetcredit").disabled, false);
click("buy2_jetcredit");
const replay = requests.shift();
assert.deepEqual(replay.data, submitted.data, "An interrupted response must keep the original Product attempt.");
replay.success({ success: "success" });
assert.equal(control("buy2_jetcredit").disabled, true);
console.log("PASS Product combination and quantity refresh, channel isolation, and verified form submission.");
