const assert = require("node:assert/strict");
const { readFileSync } = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const moduleRoot = path.join(__dirname, "..");
const responses = JSON.parse(readFileSync(0, "utf8"));
const controls = new Map();
const listeners = new Map();
const requests = [];
const control = (id) => {
  if (!controls.has(id)) {
    controls.set(id, {});
  }
  return controls.get(id);
};
const document = {
  body: {},
  addEventListener(event, listener) {
    if (!listeners.has(event)) {
      listeners.set(event, []);
    }
    listeners.get(event).push(listener);
  },
  getElementById: control,
};

function $(selector) {
  if (selector === document) {
    return { ready: (callback) => callback($) };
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
      nodes.forEach((node) => { node[name] = value; });
      return selection;
    },
    each(callback) { (nodes[0].options || []).forEach((option) => callback.call(option)); },
    css() { return selection; },
  };
  return selection;
}
$.ajax = (request) => requests.push(request);

function event(type, id) {
  for (const listener of listeners.get(type)) {
    listener({ target: { id } });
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
  const quote = responses[channel];
  request.success(quote);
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

vm.runInNewContext(readFileSync(path.join(moduleRoot, "js/creditjet_checkout.js"), "utf8"), {
  jQuery: $, document, prestashop: { urls: { base_url: "https://example.invalid/" } }, console, setTimeout, clearTimeout,
});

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
