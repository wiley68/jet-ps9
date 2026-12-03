# PS9-ALIGN-01F bank protocol regression

Run from the module root in WSL with PHP CLI 8.1+ and `proc_open` available.

```sh
php -n tests/bank-protocol.php
```

The runner compares the original subject and plain-text body byte for byte against `fixtures/ps9-bank-protocol-v2.0.2.json`. That file was captured from JET-PS9 2.0.2 at `c063ddee3aff9023a4e62d6b3cf52e8cfd585f70`. Keep the capture fixed when changing production code. JSON `\r\n` escapes decode to CRLF bytes. No line-ending or Unicode normalisation is applied.

Each test runs the working-tree `JetSend::initContent()`, `JetSendCart::initContent()` or Checkout `validation::postProcess()` in a fresh PHP process. The real controllers authorize and claim the attempt and reconcile the native order doubles before calling the mocked delivery boundary. The mock renders the actual `mails/bg/ordersend.txt` template in memory. The worker requires PHP `mail()` to be disabled and loads no storefront bootstrap. All records and addresses are synthetic.

This command prints one synthetic capture without writing a fixture.

```sh
php -n -d disable_functions=mail tests/capture-bank-mail.php checkout-card
```

## Fixture inputs and coverage

The six original captures used EUR display mode 3. The test now supplies a native EUR context. Both use a fixed merchant reference of `PS9-FIXTURE`, application number `42`, a €25.50 down payment and 12 months. Product contains two units at €179.45 with a two-attribute combination. Cart and Checkout add a different product at €90.45 with no combination. The catalog names, identity, phone, EGN and addresses are synthetic. Installments match the existing formula at 1.40% regular and 1.00% Card.

| Scenario | Price | Principal | Monthly installment | Item rows |
|---|---:|---:|---:|---|
| Product regular | 358.90 | 333.40 | 32.45 | One product |
| Product Card | 358.90 | 333.40 | 31.12 | One product plus the zero-value Card item |
| Cart regular | 449.35 | 423.85 | 41.25 | Two products |
| Cart Card | 449.35 | 423.85 | 39.56 | Two products plus the zero-value Card item |
| Checkout regular | 449.35 | 423.85 | 41.25 | Two products |
| Checkout Card | 449.35 | 423.85 | 39.56 | Two products plus the zero-value Card item |

The frozen subject is `PS9-FIXTURE, онлайн заявка по поръчка - 42`. The body covers the UTF-8 headings and fields, unmasked synthetic EGN, leading zeroes, item and Card blocks, exact spacing, delimiters, blank lines, and final `;\r\n`. There is no date field in these messages. Product and Cart interpolate the incoming installment text. Checkout formats it to two decimals. The fixture supplies canonical two-decimal inputs for all six cases. Cart and Checkout produce identical bytes for the equivalent inputs above, and each still runs through its own controller.

Product and Cart exercise mocked guest customer, address, and native order creation. Checkout uses mocked native customer and cart data. Every scenario checks that order creation preceded delivery and that the native JET confirmation was suppressed. The bytes compared are the bank-bound subject and Bulgarian plain-text body. MIME headers, SMTP behavior, locale selection, bank ingestion and secondary notification content require separate acceptance.

## Pinned JET-WOO notification expectations

The pinned reference is `/home/wiley/projects/jet-woo` at version 2.0.4, commit `ff4783e9b68d35ef32f03be2673d7a900e946770`. These expectations come from source and test inspection. This suite exercises the original PS9 bank contract only.

In `includes/jet-submission-mail.php:116`, `jet_submission_admin_body()` splits the bank body on `\r\n` with a limit of eight parts and requires exactly eight parts. It requires the exact heading `Данни за потребителя:`, an empty separator at index 6, and the following five ordered prefixes. Each row must end in a semicolon and contain no embedded CR or LF.

```text
Собствено име:
Фамилия:
ЕГН:
Телефон за връзка:
Имейл адрес:
```

Each prefix includes one space immediately after the colon. Only the EGN row is replaced, with `ЕГН: **********;`. The helper rejoins the parts with `\r\n`, retaining all other bytes. On malformed structure it returns an empty string, and the notification sender skips the send. It does not mask instances of the same value elsewhere in the body.

### Automatic customer introduction

> Вашата заявка за кредитно финансиране чрез ПБ Лични Финанси беше подадена успешно за обработка.

Source `includes/jet-submission-mail.php:167`.

### Manual registration introduction

> Вашата заявка е регистрирана в магазина за ръчна обработка. Не е изпратена до банката и не означава одобрение на кредит.

Source `includes/jet-submission-mail.php:93`.

| Reference recipient and mode | Exact composition |
|---|---|
| Merchant, automatic | Masked body |
| Merchant, manual | Manual introduction + `\r\n\r\n` + masked body |
| Customer, automatic | Automatic introduction + `\r\n` + masked body |
| Customer, manual | Manual introduction + `\r\n` + masked body |

The reference passes the subject and headers to separate recipient-specific `wp_mail()` calls. Each secondary attempt validates a single recipient address and has its own exception boundary. The bank list is validated before sending and deduplicated within the list. Under revised D09, PS9 sends the frozen bank message to every validated bank address. A merchant or customer address on that list also remains eligible for its separate masked notification.

### Reference regressions

- `tests/email-routing.php:95` verifies independent calls, byte-identical bank output, exact masking, customer introduction, and the same headers on secondary messages. The later cases verify malformed payload handling and isolate secondary failures.
- `tests/checkout-email-routing.php:81` verifies the same structure for Checkout, including replay protection.
- `tests/optional-recipient.php:52` verifies independent masked merchant/customer notifications and the manual registration outcome.

The Woo `readme.txt:38` description of five masked fields and a customer confirmation without the application template differs from the pinned source and tests. The source expectations above are the reference for subsequent notification work.

## PS9-ALIGN-02 currency regression

```sh
php -n tests/eur-currency.php
php -n tests/bank-protocol.php
```

The currency matrix exercises the real module hooks and all four front controllers with offline PrestaShop doubles. EUR is permitted for shops based in EUR, BGN, USD or GBP. A Cart or Checkout request also requires a matching EUR cart. Product uses the native price in the effective context, including when the unrelated cart is absent or uses another currency.

The tests cover a currency switch after calculation, invented request prices, EUR cart and order inputs, and denial before mail, configuration writes or cart/order mutation. The mock catalog and cart prices are synthetic. Browser and native shop integration require separate acceptance.

## PS9-ALIGN-04 financial regression

```sh
php -n tests/financial-rules.php
set -o pipefail
php -n tests/financial-rules.php --checkout-json | node tests/checkout-financial.cjs
php -n tests/eur-currency.php
php -n tests/bank-protocol.php
sha256sum tests/fixtures/ps9-bank-protocol-v2.0.2.json
```

The financial test loads the pure rules and RATE implementation from the clean sibling `jet-woo` checkout at `ff4783e9b68d35ef32f03be2673d7a900e946770`. It compares raw calculation results and rejection reasons across all ten terms, the €75 and configured principal limits, the €125 initial-term threshold, the €201/€301 term thresholds, the formatted €10 installment limit, and zero-interest calculations.

The controller cases use native-pricing doubles for Product, Cart and Checkout. They exercise isolated fresh-install defaults, both channels with distinct rates, individual-product promotions and exclusions with a fixed synthetic database date, and validation errors before recorded side effects. A rejected subminimum installment remains an informational preview in Product. Cart and Checkout reject the quote. The test also checks that Product submission rejects that preview.

The Checkout JavaScript test uses those controller responses with a minimal DOM and jQuery double. It covers distinct Card installment, annual interest and APR values, cent-precision input, available term options and ignored outdated calculation responses. It does not boot a PrestaShop storefront.

The promotion cases in this suite exercise Product. The ALIGN-05 suite below exercises the shared per-line basket selector.

## PS9-ALIGN-05 Cart and Checkout eligibility

```sh
php -n tests/basket-eligibility.php
node tests/cart-eligibility.cjs
set -o pipefail
php -n tests/financial-rules.php --checkout-json | node tests/checkout-financial.cjs
```

The PHP test calls the Cart and Checkout controllers and hooks through native cart doubles. It compares exact-term and discovery outcomes with the pinned JET-WOO evaluator. The browser scripts run with offline DOM and request doubles. Checkout uses the native payment step to render the list of payment methods. Native cart, delivery and step events invalidate existing calculator forms. The term and down payment carry across a native payment-step reload for the same cart. Run native PrestaShop and browser acceptance during the designated Front Office stages.

The basket source retains the native tax-inclusive total, its tax-exclusive counterpart, native product lines and quantities, carrier selection, cart-rule IDs, and native totals for discounts, shipping and wrapping. The browser returns a source fingerprint for freshness checks. Submission always reads the live cart and reevaluates the submitted channel and term. Verified offers, durable submission claims, replay protection, atomic counters and delivery integrity belong to ALIGN-06. Native One Page Checkout integration and acceptance belong to ALIGN-09.

### Release-blocking ALIGN-06 dependency

```sh
php -n tests/known-cart-order-composition.php
```

Before ALIGN-06C this reproduction exited with status 1 because standalone Cart created a €449.35 order from a cart worth €439.35. It now checks that both standalone Cart and standard Checkout preserve the €439.35 persisted gross and the €413.85 bank principal after a €25.50 down payment.

## PS9-ALIGN-06B verified offers and request integrity

```sh
php -n tests/verified-offers.php
node tests/product-offers.cjs
```

The offline controller doubles obtain signed offers from the production calculator and use those offers for submission. They cover both channels in Product, Cart and standard Checkout, 30-minute expiry, action and session isolation, stale native prices and adjustments, identity and consents, and standalone Address validation. Rejection assertions cover the bank counter, notifications, customer and address creation, native cart effects, orders and database writes. The frozen bank comparison uses the same production verification path.

## PS9-ALIGN-06C submission and order lifecycle

```sh
php -n tests/submission-lifecycle.php
php -n tests/known-cart-order-composition.php
php -n tests/bank-protocol.php
```

The lifecycle cases use native customer, cart, order, hook and cookie doubles. They exercise owner and address handling, durable holds for unexpected split orders, virtual and mixed carts, pre-delivery reconciliation, durable replay, recovery from injected failures, manual registration, and install/uninstall behavior. The mail isolation test runs an unrelated confirmation in a separate PHP process while the JET operation is active.

The optional `tests/submission-counter-sql.php` takes the Unix socket of a new, empty, network-disabled MySQL instance under `/tmp/jet06c-sql.*` and creates a synthetic schema there. It runs eight independent PHP workers against the actual installation SQL and production claim and reservation queries. The test substitutes only the PrestaShop database facade and configuration. Store runtime and SMTP are outside its scope.

## PS9-ALIGN-06D email delivery and privacy

```sh
php -n tests/mail-delivery.php
php -n tests/bank-protocol.php
php -n tests/submission-lifecycle.php
php -n tests/known-cart-order-composition.php
node tests/cart-eligibility.cjs
node tests/product-offers.cjs
```

The six flows use the production serializer, routing policy and submission state machine with intercepted PrestaShop and bundled Symfony effects. Tests capture synthetic MIME and envelopes, compare the decoded subject and body with the frozen fixture, and compare the notification bodies with the pinned Woo helper. SMTP settings and TLS command sequencing are exercised with doubles. Native Symfony serialization and shop MTA behavior require runtime acceptance.

JET sends individually addressed plain-text UTF-8 messages using the shop's configured PrestaShop sendmail or SMTP transport. The module uses an explicit envelope and base64 transfer encoding to preserve decoded CRLF through sendmail. It uses the configured shop sender address, the Woo merchant identifier as the display name, and the shop's configured DKIM signing when available. The module's messages bypass the native template and email-log pipeline. Local transport acceptance means that the configured next hop accepted the message.

Bank deduplication compares both parts of each validated ASCII address case-insensitively. The first validated spelling is used in the envelope. A bank address shared with a merchant or customer receives the original bank message and remains eligible for the separate masked notice. Bank list validation covers every entry before delivery.

Only the EGN row is masked. If the full identifier still appears in the masked content or in an applicable addressing field or subject, the module withholds the notice. Submission records hold keyed proofs, state codes and counts. A process interrupted after recording the primary outcome can resume permitted cleanup from the same authorized token. Secondary notices whose outcomes could not be recorded remain unconfirmed and are never resent on replay. The development installation SQL includes the mail-result column used by this stage.

## PS9-ALIGN-06E-A-R1 integrated remediation

```sh
php -n tests/integrated-remediation.php
```

The suite changes synthetic cart data at three points between offer verification and persisted-order reconciliation. It also checks native cart isolation, non-throwing cookie failures, Product purchasability, selected Checkout contacts, durable manual receipts, SMTP failures before and after DATA, copied free text, shipment exclusions, and recipient configuration. The separate legacy catalog fixture covers the original removal of semicolons without changing the frozen bank fixture.

A successful native cookie write confirms that the server emitted the change. Browser persistence is verified on a subsequent request. Native hooks or concurrent writers can still change cart text after the last pre-order read. The post-order read detects changes to that cart text before delivery and retains created records for review.

## PS9-ALIGN-06E-A-R5 guest Cart recovery and single-order shipping

```sh
php -n tests/submission-recovery-shipping.php
```

The suite retries a synthetic guest Cart application after counter allocation fails, including through the Cart controller after the shopper's active cart has changed. It verifies the original authorization and body, preserved native records and reservation, and read-only completed replay. It checks paid and free physical shipping, virtual-only orders and mixed or multi-product baskets that produce a single native order.

PrestaShop's package count is used to reject predictable splits. The submission is held if more than one native order already exists, including during recovery. The carrier rows and order headers in the coordinated split regression still agree and preserve the original combined totals. The regression verifies that this split cannot reach the counter or delivery.

## PS9-ALIGN-06E-B05-F01 native Checkout submission

```sh
node tests/checkout-submission.cjs
```

Set `JET_TEST_PHP` to select a different PHP CLI. The test runs the production Checkout scripts with the PrestaShop 9.2.1 event sequence and the module's actual form templates and payment registration. It sends the serialized form body to the real validation controller in the isolated PHP fixture for guest and authenticated Regular and Card. All orders and mail effects use test doubles.

The F02 regression emits `changedCheckoutStep` from the confirming click before Core starts checking cart orderability. It exercises cart discovery and the signed quote arriving before or after Core's synthetic submit. Continuation requires a single POST for the confirmed source and terms. A changed cart source requires another click, and changes to terms, consent, payment channel or form block the previous confirmation.

The F03 cache regression uses the real module asset hook and PrestaShop's native JavaScript manager and CCC reducer. It leaves a legacy bundle in a temporary directory, keeps the CCC version fixed and verifies that the current registration selects a new bundle containing F02 continuation. Pass a directory extracted from the PrestaShop 9.2.1 release ZIP. The test only reads the release files and writes a temporary fixture.

```sh
php tests/checkout-ccc.php /path/to/extracted/prestashop-9.2.1
```

## PS9-ALIGN-03 Back Office tabs and security

Use the public PrestaShop 9.2.1 release extracted into a temporary directory. The test loads the bundled Symfony and Twig dependencies and uses synthetic shop, catalog, configuration and employee fixtures.

```sh
php tests/admin-alignment.php /path/to/extracted/prestashop-9.2.1
php tests/admin-alignment.php /path/to/extracted/prestashop-9.2.1 /path/to/extracted/creditjet
```

The optional second path runs the Back Office tests from a clean module extraction and loads the package's production Composer autoloader. Run `php -n tests/product-submission-diagnostics.php` for the Product rounding and diagnostic coverage. See [the ALIGN-03 report](PS9-ALIGN-03.md) for the pinned reference mapping and owner acceptance checks.

## PS9-ALIGN-07 Visual Configuration

```sh
php tests/admin-alignment.php /path/to/extracted/prestashop-9.2.1
php tests/visual-buttons.php /path/to/extracted/prestashop-9.2.1
php tests/checkout-ccc.php /path/to/extracted/prestashop-9.2.1
```

The suites check the actual Twig and Smarty output, exact palettes and asset bytes from the pinned reference, defaults and uninstall, permissions and CSRF, save and reset scope, visual validation, Product and Cart markup, and core CCC bundles. The Smarty and Back Office commands accept an extracted `creditjet` directory as an optional second path.

Generate offline Chrome fixtures from the native renderers with the command below. Set `JET_TEST_PHP` to select a CLI. Open `visual.html` at desktop and narrow widths, plus `functional.html`, `filters.html` and the four Product and Cart `-individual.html` and `-ccc.html` pages. Each page sets `data-jet-browser-result="pass"` on the body after the browser tests complete. A failed page has a `data-jet-browser-error` attribute. The storefront browser fixtures intercept AJAX requests locally.

```sh
browser_fixture_dir=$(mktemp -d)
bash tests/visual-browser-fixtures.sh /path/to/extracted/prestashop-9.2.1 "$browser_fixture_dir"
```

[ALIGN-07 implementation and verification report](PS9-ALIGN-07.md)

## PS9-ALIGN-08 Front Office visual parity

Run from the module root with the approved PrestaShop 9.2.1 release extracted locally and the pinned sibling JET-WOO repository present.

```sh
php tests/front-office-visual.php /path/to/extracted/prestashop-9.2.1
browser_fixture_dir=$(mktemp -d)
bash tests/visual-browser-fixtures.sh /path/to/extracted/prestashop-9.2.1 "$browser_fixture_dir"
node tests/checkout-submission.cjs "$browser_fixture_dir/checkout-ccc.js"
```

The Smarty regression compares exact labels and consent text with the pinned Woo PHP renderers, including the native Checkout forms, guest Address and the bundled Roboto Condensed asset. It also checks authoritative quotes with equivalent prices, terms and down payments. The browser fixtures use synthetic data and intercept Front Office AJAX.

Open the `*-front-individual.html`, `*-front-ccc.html` and `woo-*-front.html` files at 1280, 768 and 390 CSS pixels. Each sets `data-jet-front-result` and records measurements in `data-jet-measurements`. Use `?view=buttons`, `?view=calculator&channel=card` or `?view=application&channel=regular` to capture a visible state.

[ALIGN-08 implementation and verification report](PS9-ALIGN-08.md)

### ALIGN-08-F01 Front Office refinements

The same browser fixtures exercise automatic and manual Product/Cart down-payment refresh, stale responses, required Address, and active Checkout loaders in Regular and Card. The Checkout fixture blocks form network requests and records the browser's native form data. The separate `checkout-submission.cjs` regression passes the single authorized POST to the offline validation controller and checks cleanup after abort or completion without navigation.

Run `checkout-ccc.php` with the extracted module directory as the second argument to verify packaged JS and CSS. The native reducer generates older bundles at the same asset paths. The test replaces the source bytes, confirms the old bundles are still selected, and exercises the module installation and its checked writes to both native CCC versions. The next reduction selects the new bundles. A failed write to either version is checked before module registration. Use a clean installation when accepting the ZIP.

## PS9-ALIGN-09-F01 One Page Checkout restriction

Use the extracted PrestaShop 9.2.1 release that includes `ps_onepagecheckout` 0.6.7.

```sh
php tests/opc-restriction.php /path/to/extracted/prestashop-9.2.1
php tests/admin-alignment.php /path/to/extracted/prestashop-9.2.1
```

The storefront fixture exercises JET's payment hook against the native checkout process resolver, process classes and OPC payment-list controller with synthetic shop data. The Back Office fixture uses OPC's availability method and checks the warning on every tab, including after a settings save. See the [ALIGN-09 acceptance report](PS9-ALIGN-09.md) for the scope of the restriction and the owner runtime checklist.

## PS9-ALIGN-03-R01 Unified Back Office configuration save

```sh
php tests/admin-alignment.php /path/to/extracted/prestashop-9.2.1
php tests/admin-alignment.php /path/to/extracted/prestashop-9.2.1 /path/to/extracted/creditjet
browser_fixture_dir=$(mktemp -d)
bash tests/visual-browser-fixtures.sh /path/to/extracted/prestashop-9.2.1 "$browser_fixture_dir"
```

The Back Office suite posts the complete Symfony form from each of the four tabs. It checks cross-tab errors, persistence and cache readback after an injected late write failure, a single successful transaction, legacy partial-post rejection, and the separate filter and reset actions.

In Chrome, open `functional.html`, `visual.html`, `filters.html` and `configuration-errors.html`. The fixtures exercise the production tab and preview handlers, inspect the browser form data, and intercept navigation. Successful pages set `data-jet-browser-result="pass"`. See the [R01 report](PS9-ALIGN-03-R01.md) for the accepted behavior this change supersedes and the scope of runtime verification.
