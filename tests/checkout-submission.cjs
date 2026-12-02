const assert = require("node:assert/strict");
const { execFileSync } = require("node:child_process");
const { readFileSync } = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const root = path.join(__dirname, "..");
const scriptPaths = process.argv[2] ? [process.argv[2]]
  : ["creditjet_front.js", "creditjet_checkout_payment.js"].map((name) => path.join(root, "js", name));
const scripts = scriptPaths.map((file) => new vm.Script(readFileSync(file, "utf8"), { filename: file }));
const termsName = "conditions_to_approve[terms-and-conditions]";
const route = "https://shop.example.invalid/validation";
const data = (source, name) => source.match(new RegExp('(?:^|\\s)' + name + '="([^"]*)"'))?.[1];

function controller(mode, channel, operation, input = {}) {
  const result = execFileSync(process.env.JET_TEST_PHP || "php", [
    "-n", "-d", "disable_functions=mail,fsockopen,pfsockopen,stream_socket_client,socket_create",
    "tests/capture-bank-mail.php", "checkout-" + channel, "--currency-test", JSON.stringify({
      operation, default: "EUR", effective: "EUR", cart: "EUR", checkoutForms: true,
      session: (mode === "guest" ? "a" : "b").repeat(64),
      nativeCustomer: { is_guest: mode === "guest" ? 1 : 0 },
      nativeConditions: { "terms-and-conditions": "Fixture shop terms" },
      financial: { nativeAmount: 439.35, totals: { 2: [10, 10] }, settings: { JET_CARD_IN: 1 } },
      ...input,
    }),
  ], { cwd: root, encoding: "utf8" });
  return JSON.parse(result);
}

function fixture(mode = "guest", channel = "regular", nativeStepClick = false) {
  const { options, variables } = controller(mode, channel, "render").rendered;
  assert.equal(options.length, 2);
  const controls = new Map(), wrappers = new Map(), radios = new Map();
  const listeners = new Map(), delegated = new Map(), native = new Map();
  const windowListeners = new Map(), navigation = new EventTarget();
  const requests = [], orderability = [], posts = [];
  let processingTimeout = null;
  const condition = { name: termsName, value: "1", checked: true };
  const prefix = channel === "card" ? "jet_card_" : "jet_";
  const button = {
    classList: { toggle() {}, add() {} },
    closest: (selector) => selector === "#payment-confirmation button" ? button : null,
    click() {
      const click = dispatch("click", this);
      if (click.stopped) return;
      // The current step receives the click before Core's delegated body handler.
      if (nativeStepClick) native.get("changedCheckoutStep")({ event: { originalEvent: click } });
      const option = [...radios.values()].find((item) => item.checked);
      if (!option || !condition.checked) return;
      // PrestaShop 9.2.1 remembers the option ID across checkCartStillOrderable.
      orderability.push(async (allowed = true) => {
        await Promise.resolve();
        if (allowed) submit(wrappers.get("pay-with-" + option.id + "-form").form);
        else if (allowed === false) native.get("orderConfirmationErrors")();
        else delegated.get("ajaxError.creditjetCheckout")(null, null, { data: "ajax=1&action=checkCartStillOrderable" });
      });
    },
  };
  const document = {
    body: {},
    addEventListener(type, handler) {
      if (!listeners.has(type)) listeners.set(type, []);
      listeners.get(type).push(handler);
    },
    getElementById(id) {
      if (id === "conditions-to-approve") return { querySelectorAll: () => [condition] };
      return controls.get(id) || wrappers.get(id);
    },
    querySelector(selector) {
      if (selector === "#payment-confirmation button") return button;
      return radios.get(selector.match(/data-module-name="([^"]+)"/)?.[1]);
    },
  };

  function dispatch(type, target, originalEvent = null, formData = null) {
    const event = {
      target, formData, originalEvent, prevented: false, stopped: false,
      preventDefault() { this.prevented = true; },
      stopImmediatePropagation() { this.stopped = true; },
      isDefaultPrevented() { return this.prevented; },
    };
    for (const listener of listeners.get(type) || []) {
      listener(event);
      if (event.stopped) break;
    }
    return event;
  }

  function submit(form, originalEvent = null) {
    const event = dispatch("submit", form, originalEvent);
    // Both jQuery's synthetic submit and a browser submit reach Core's form handler.
    if (form.handled) event.preventDefault();
    form.handled = true;
    if (form.dataset.jetCheckout) delegated.get("submit")?.call(form, event);
    if (event.prevented) return;
    const formData = new URLSearchParams(form.fields
      .filter((field) => field.name && (field.type !== "checkbox" || field.checked))
      .map((field) => [field.name, field.value]));
    dispatch("formdata", form, null, formData);
    posts.push({ action: form.action, method: form.method, body: formData });
  }

  function mount(option, radio) {
    const markup = readFileSync(path.join(root, option.form.replace("module:creditjet/", "")), "utf8")
      .replace(/\{\$(\w+)[^}]*\}/g, (_, key) => variables[key] ?? "")
      .replace("{ldelim}", "{").replace("{rdelim}", "}");
    const formTag = markup.match(/<form\b[^>]*>/)[0];
    const form = {
      dataset: { jetCheckout: data(formTag, "data-jet-checkout") },
      action: data(formTag, "action"), method: data(formTag, "method"),
      fields: [...markup.matchAll(/<input\b[^>]*>/g)].map(([tag]) => ({
        id: data(tag, "id"), name: data(tag, "name"), type: data(tag, "type"),
        value: data(tag, "value") || "", required: /\srequired\b/.test(tag),
        pattern: data(tag, "pattern"),
      })),
      reportValidity() {
        return this.fields.every((field) => (!field.required || (field.type === "checkbox" ? field.checked : field.value))
          && (!field.pattern || new RegExp("^" + field.pattern + "$").test(field.value)));
      },
      requestSubmit() { if (this.reportValidity()) submit(this, {}); },
    };
    assert.equal(form.action, option.action);
    assert.equal(form.action, route);
    assert.equal(form.method, "post");
    const key = form.dataset.jetCheckout;
    form.fields.push({ id: key + "vnoski", name: key + "vnoski_input", value: String(option.term) });
    for (const field of form.fields) if (field.id) controls.set(field.id, field);
    controls.set(key + "loader_message", { hidden: true, toggleAttribute(_, pending) { this.pending = pending; } });
    controls.get(key + "parva").value = "25.50";
    controls.get(key + "egn").value = "0001010003";
    controls.get(key + "uslovia").checked = controls.get(key + "uslovia1").checked = true;
    wrappers.set("pay-with-" + radio.id + "-form", {
      form, querySelector: (selector) => selector === 'form[data-jet-checkout="' + key + '"]' ? form : null,
    });
    return form;
  }

  for (const [index, option] of options.entries()) {
    const radio = { id: "payment-option-" + (index + 1), checked: option.moduleName === (channel === "card" ? "creditjetcard" : "creditjet") };
    radios.set(option.moduleName, radio);
    mount(option, radio);
  }
  function $(selector) {
    if (selector === document) return { ready: (callback) => callback($), on: (type, ...args) => delegated.set(type, args.at(-1)) };
    if (selector === document.body) return { on: (type, _, handler) => delegated.set(type, handler) };
    if (typeof selector === "object") return { removeData() { selector.handled = false; }, trigger() { delegated.get("change")(); } };
    const field = controls.get(selector.slice(1)) || {};
    return {
      val(value) { if (value === undefined) return field.value; field.value = value; },
      text(value) { field.textContent = value; return this; },
      prop(name, value) { field[name] = value; },
      each() {},
    };
  }
  $.ajax = (request) => requests.push(request);
  const sandbox = vm.createContext({
    jQuery: $, document, window: { navigation, addEventListener: (type, handler) => windowListeners.set(type, handler) },
    URLSearchParams,
    setTimeout(callback, delay) {
      if (delay === 30000) {
        processingTimeout = callback;
        return "processing";
      }
      return setTimeout(callback, delay);
    },
    clearTimeout(id) {
      if (id === "processing") processingTimeout = null;
      else clearTimeout(id);
    },
    prestashop: { urls: { base_url: "https://shop.example.invalid/" }, on: (event, handler) => native.set(event, handler) },
  });
  for (const script of scripts) script.runInContext(sandbox);
  const selectedRadio = [...radios.values()].find((radio) => radio.checked);
  const selectedOption = options.find((option) => radios.get(option.moduleName) === selectedRadio);
  function respond(request, input = {}) {
    assert.equal(request.type, "POST");
    assert.equal(new URL(request.url).searchParams.get("controller"), "JetCalculate");
    const result = controller(mode, channel, "checkout-browser-quote", { post: request.data, ...input }).rendered;
    request.success(result);
    return result;
  }
  const preview = respond(requests.shift(), { quoteTime: Math.floor(Date.now() / 1000) - 5 });
  assert.ok(preview.jet_eligible, "Fixture has an eligible signed quote");
  return {
    condition, controls, prefix, button, orderability, requests, posts, respond, preview, selectedRadio, radios,
    form: () => wrappers.get("pay-with-" + selectedRadio.id + "-form").form,
    replaceForm: () => mount(selectedOption, selectedRadio),
    native, dispatch, selectPayment: () => delegated.get("change")(),
    navigation, pagehide: () => windowListeners.get("pagehide")(),
    expireProcessing: () => processingTimeout(),
  };
}

async function begin(f) {
  f.button.click();
  assert.equal(f.orderability.length, 1);
  await f.orderability.shift()();
  assert.equal(f.requests.length, 1, "Native confirmation must start exactly one offer refresh");
  assert.equal(f.posts.length, 0, "No POST before the signed offer refresh");
  return f.requests.shift();
}

function clickWithDiscovery(f) {
  f.button.click();
  assert.equal(f.orderability.length, 1);
  assert.equal(f.requests.length, 1);
  const discovery = f.requests.shift();
  assert.equal(discovery.data.jet_basket_discovery, "1");
  return discovery;
}

function assertAuthorized(f, mode, channel, quote) {
  assert.equal(f.posts.length, 1, "Exactly one authorized POST after asynchronous refresh");
  const { action, method, body } = f.posts[0];
  assert.equal(action, route);
  assert.equal(method, "post");
  assert.equal(body.get("jet_card"), channel === "card" ? "1" : "0");
  assert.ok(body.get(f.prefix + "offer") === quote.jet_offer);
  assert.ok(body.get(f.prefix + "submission_id") === quote.jet_submission_id);
  assert.ok(body.get(f.prefix + "source") === quote.jet_source);
  assert.equal(body.get(termsName), "1");
  const result = controller(mode, channel, "checkout-browser-post", { body: body.toString() });
  assert.deepEqual(result.errors, []);
  assert.equal(result.orders.length, 1);
  assert.equal(result.orders[0][2], 439.35);
  assert.equal(quote.jet_total_credit_price, "413.85");
  assert.equal(result.bank.length, 1);
  assert.deepEqual(result.nativeMail, [["order_conf", false]]);
}

function assertProcessing(f, active) {
  const status = f.controls.get(f.prefix + "loader_message");
  assert.equal(status.hidden, !active);
  assert.equal(status.pending, active);
  assert.equal(status.textContent, active ? "Изпращане на заявката. Моля, изчакайте…" : "");
}

(async () => {
  for (const channel of ["regular", "card"]) {
    const aborted = fixture("guest", channel);
    const refreshed = aborted.respond(await begin(aborted));
    assertAuthorized(aborted, "guest", channel, refreshed);
    assertProcessing(aborted, true);
    const abort = new AbortController();
    aborted.navigation.dispatchEvent(Object.assign(new Event("navigate"), {
      formData: aborted.posts[0].body, signal: abort.signal,
    }));
    abort.abort();
    assertProcessing(aborted, false);
    aborted.button.click();
    assert.equal(aborted.orderability.length, 0, "An aborted navigation cannot authorize a duplicate POST");

    const noNavigation = fixture("guest", channel);
    noNavigation.respond(await begin(noNavigation));
    assertProcessing(noNavigation, true);
    noNavigation.expireProcessing();
    assertProcessing(noNavigation, false);
    noNavigation.button.click();
    assert.equal(noNavigation.orderability.length, 0, "The visual fallback cannot authorize a duplicate POST");
    noNavigation.pagehide();
    assertProcessing(noNavigation, false);
    assert.equal(noNavigation.posts.length, 1);
  }
  console.log("PASS Regular and Card processing status, native navigation abort and bounded non-navigation cleanup with the one-POST guard.");

  const routine = fixture("guest", "regular", true);
  routine.respond(clickWithDiscovery(routine));
  assert.equal(routine.requests.length, 1, "Discovery starts the preview while native orderability is pending");
  const pendingPreview = routine.requests.shift();
  assert.equal(pendingPreview.data.jet_expected_source, routine.preview.jet_source);
  await routine.orderability.shift()();
  assert.equal(routine.posts.length, 0, "Core submit must wait for the pending preview");
  assert.equal(routine.requests.length, 0, "Core submit must not start a parallel calculation");
  routine.button.click();
  const fresh = routine.respond(pendingPreview);
  assert.ok(fresh.jet_offer !== routine.preview.jet_offer && fresh.jet_submission_id === routine.preview.jet_submission_id);
  assertAuthorized(routine, "guest", "regular", fresh);
  routine.button.click();
  assert.equal(routine.requests.length, 0);
  assert.equal(routine.orderability.length, 0);
  assert.equal(routine.posts.length, 1);
  console.log("PASS confirmation click, native step refresh, pending preview, Core submit and one authorized validation POST.");

  for (const stage of ["before-discovery", "after-preview"]) {
    const f = fixture("authenticated", "card", true);
    const discovery = clickWithDiscovery(f);
    if (stage === "before-discovery") {
      await f.orderability.shift()();
      assert.equal(f.posts.length, 0);
    }
    f.respond(discovery);
    const quote = f.respond(f.requests.shift());
    if (stage === "after-preview") {
      assert.equal(f.posts.length, 0);
      await f.orderability.shift()();
    }
    assertAuthorized(f, "authenticated", "card", quote);
    assert.equal(f.requests.length, 0);
  }

  const changedSource = fixture("guest", "regular", true);
  const newCart = { financial: { nativeAmount: 450, settings: { JET_CARD_IN: 1 } } };
  const discovered = changedSource.respond(clickWithDiscovery(changedSource), newCart);
  assert.notEqual(discovered.jet_source, changedSource.preview.jet_source);
  await changedSource.orderability.shift()();
  const newer = changedSource.respond(changedSource.requests.shift(), newCart);
  assert.ok(newer.jet_eligible);
  assert.equal(changedSource.posts.length, 0, "A new cart source cannot inherit the prior confirmation");
  changedSource.respond(clickWithDiscovery(changedSource), newCart);
  await changedSource.orderability.shift()();
  changedSource.respond(changedSource.requests.shift(), newCart);
  assert.equal(changedSource.posts.length, 1, "The changed source can be submitted after another confirmation");

  for (const edit of ["consent", "form", "channel", "term", "rate", "separate-step"]) {
    const f = fixture("guest", "regular", true);
    f.respond(clickWithDiscovery(f));
    const pending = f.requests.shift();
    await f.orderability.shift()();
    switch (edit) {
      case "consent":
        f.condition.checked = false;
        break;
      case "form":
        f.replaceForm();
        break;
      case "channel":
        f.selectedRadio.checked = false;
        f.radios.get("creditjetcard").checked = true;
        f.selectPayment();
        break;
      case "term":
        f.controls.get("jet_vnoski").value = "18";
        f.dispatch("change", { id: "jet_vnoski" });
        break;
      case "separate-step":
        f.native.get("changedCheckoutStep")({ event: { originalEvent: {} } });
        break;
    }
    const input = edit === "rate" ? {
      financial: { nativeAmount: 439.35, totals: { 2: [10, 10] }, settings: { JET_CARD_IN: 1, JET_PURCENT: 2 } },
    } : {};
    const fresh = f.respond(pending, input);
    if (edit === "rate") {
      assert.equal(fresh.jet_source, f.preview.jet_source);
      assert.notEqual(fresh.jet_rate, f.preview.jet_rate);
    }
    assert.equal(f.posts.length, 0, edit + " cannot inherit the prior confirmation");
  }
  console.log("PASS both async completion orders and fresh consent, form, channel, terms and source checks.");

  for (const mode of ["guest", "authenticated"]) {
    for (const channel of ["regular", "card"]) {
      const f = fixture(mode, channel);
      f.button.click();
      f.button.click();
      assert.equal(f.orderability.length, 1);
      await f.orderability.shift()();
      assert.equal(f.posts.length, 0);
      assert.equal(f.requests.length, 1, "Native confirmation must start exactly one offer refresh");
      const refresh = f.requests.shift();
      assert.ok(refresh.data.jet_submission_id === f.preview.jet_submission_id);
      assert.equal(refresh.data.jet_expected_source, f.preview.jet_source);
      f.button.click();
      const quote = f.respond(refresh);
      f.button.click();
      assert.equal(f.orderability.length, 0);
      assert.equal(f.requests.length, 0);
      assertAuthorized(f, mode, channel, quote);
      const { body } = f.posts[0];
      assert.ok(quote.jet_offer !== f.preview.jet_offer);
      assert.ok(body.has("jet_token") && body.get("jet_token") !== refresh.data.jet_token);
      console.log("PASS " + mode + " " + channel + ": native click, signed refresh, one POST accepted by validation.");
    }
  }

  const required = fixture();
  required.condition.checked = false;
  required.button.click();
  required.condition.checked = true;
  required.controls.get("jet_uslovia1").checked = false;
  required.button.click();
  required.controls.get("jet_uslovia1").checked = true;
  required.controls.get("jet_egn").value = "123";
  required.button.click();
  assert.equal(required.orderability.length, 0);
  required.controls.get("jet_egn").value = "0001010003";
  const consentRefresh = await begin(required);
  required.condition.checked = false;
  required.respond(consentRefresh);
  assert.equal(required.posts.length, 0);

  const failed = fixture();
  failed.button.click();
  await failed.orderability.shift()(false);
  assert.equal(failed.requests.length, 0);
  failed.button.click();
  await failed.orderability.shift()(null);
  assert.equal(failed.requests.length, 0);
  (await begin(failed)).error();
  (await begin(failed)).success({ success: "unsuccess", code: "invalid_financing_term" });
  assert.equal(failed.posts.length, 0);

  const stale = fixture();
  const staleRequest = await begin(stale);
  const staleResponse = stale.respond(staleRequest, { financial: { nativeAmount: 450 } });
  assert.equal(staleResponse.code, "stale_cart_source");
  assert.equal(stale.posts.length, 0);
  assert.equal(stale.requests.shift().data.jet_basket_discovery, "1");

  const superseded = fixture();
  const old = await begin(superseded);
  superseded.dispatch("change", { id: "jet_vnoski" });
  superseded.respond(superseded.requests.shift());
  superseded.respond(old);
  assert.equal(superseded.posts.length, 0);

  const switched = fixture();
  const previous = await begin(switched);
  switched.selectedRadio.checked = false;
  switched.radios.get("creditjetcard").checked = true;
  switched.selectPayment();
  switched.respond(previous);
  assert.equal(switched.posts.length, 0);

  const replaced = fixture();
  const detached = await begin(replaced);
  replaced.replaceForm();
  replaced.native.get("updatedDeliveryForm")();
  replaced.respond(detached);
  assert.equal(replaced.posts.length, 0);
  replaced.respond(replaced.requests.shift());
  replaced.respond(replaced.requests.shift());
  replaced.respond(await begin(replaced));
  assert.equal(replaced.posts.length, 1, "A new native confirmation uses the replacement form");

  const remounted = fixture();
  remounted.button.click();
  remounted.replaceForm();
  await remounted.orderability.shift()();
  assert.equal(remounted.requests.length, 0);
  assert.equal(remounted.posts.length, 0, "Core's late synthetic submit must not target a replacement form");

  const keyboard = fixture();
  keyboard.form().requestSubmit();
  assert.equal(keyboard.posts.length, 0);
  await keyboard.orderability.shift()();
  keyboard.respond(keyboard.requests.shift());
  assert.equal(keyboard.posts.length, 1, "Implicit submit also goes through native orderability and a fresh offer");
  console.log("PASS native and financing consent, failure, stale source, superseded offer, channel change and form replacement.");
})().catch((error) => { console.error(error.stack); process.exitCode = 1; });
