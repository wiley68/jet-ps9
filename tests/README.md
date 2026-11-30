# PS9-ALIGN-01F bank protocol regression

Run from the module root in WSL with PHP CLI 8.1+ and `proc_open` available.

```sh
php -n tests/bank-protocol.php
```

The runner compares the original subject and plain-text body byte for byte against `fixtures/ps9-bank-protocol-v2.0.2.json`. That file was captured from JET-PS9 2.0.2 at `c063ddee3aff9023a4e62d6b3cf52e8cfd585f70`. Keep the capture fixed when changing production code. JSON `\r\n` escapes decode to CRLF bytes. No line-ending or Unicode normalisation is applied.

Each test runs the working-tree `JetSend::initContent()`, `JetSendCart::initContent()` or Checkout `validation::postProcess()` in a fresh PHP process. The worker loads the real `Creditjet::sanitizeBankField()` and substitutes the actual `mails/bg/ordersend.txt` template at an in-memory `Mail::Send()` boundary. The worker requires the native PHP `mail()` function to be disabled, loads no PrestaShop bootstrap, and accepts only synthetic `.invalid` addresses. Database, configuration, order creation, redirect and cart deletion use local doubles.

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

Product and Cart use the guest branches. Their bank messages are assembled before the logged-in order branch. Checkout uses a mocked valid cart, customer and order result. Only the bank-bound message is compared. Merchant payloads, standalone order behavior, cart mutation, status, temporary settings and application validation are outside this regression. The English and HTML templates also contain only `{message}` at baseline. They were inspected as source; the executed cases use the Bulgarian plain-text template. The test does not run the PrestaShop mailer or verify MIME headers, SMTP effects, locale selection or bank ingestion.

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

The reference passes the subject and headers to separate recipient-specific `wp_mail()` calls. Each secondary attempt validates a single recipient address and has its own exception boundary. The bank list is validated before sending and deduplicated within the list. Cross-group address overlap is not checked by these helpers. The PS9 owner requirement still forbids routing an unmasked bank message to a merchant or customer notification address. The bank protocol remains the PS9 contract.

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

Promotion cases retain the legacy basket selector. Per-line basket eligibility is assigned to ALIGN-05. Complete submission reconciliation, verified offers, sequencing and recipient isolation are assigned to ALIGN-06.
