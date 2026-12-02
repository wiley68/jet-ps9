# PS9-ALIGN-03 Back Office alignment

## A. Baseline and preflight

| Repository | Version | Verified commit |
| --- | --- | --- |
| JET-PS9 `main` | 2.0.2 | `4a6349fc55bf0c03752010e73a0679a6fbe95d66` |
| JET-WOO | 2.0.4 | `ff4783e9b68d35ef32f03be2673d7a900e946770` |
| UNI-PS9 | 2.0.5 | `3a5963075cd1711ed6604bc22a9390eaf26a20b7` |

All three trees and indexes were clean. All 16 suites passed on PHP 8.3 and 8.4 before implementation, including six byte comparisons against the frozen bank fixture and the EUR 439.35 native Cart and Checkout totals, EUR 25.50 down payment, and EUR 413.85 principal. Node required permission to start its PHP workers outside the sandbox. The native CCC suite used the contents of the public PrestaShop 9.2.1 Classic archive in `/tmp`. [PrestaShop 9.2.1 release](https://build.prestashop-project.org/news/2026/prestashop-9-2-1-security-release/)

## B and C. Pinned Woo inventory and PS9 field mapping before implementation

The Woo settings page is `ПБ Лични Финанси - Настройки на модула`, with menu entry `ПБ Лични Финанси настойки`. It requires `manage_options` and uses `ПБ Лични Финанси - кредитен калкулатор` above the four tabs, beside `Запиши промените`. The tablist label is `Навигация в настройките`. The Woo entry also defines `Нямате достатъчно права за достъп до тази страница.` and `Файлът jet_import_admin.php не беше намерен!`. Settings POST uses `jet_hidden=Y` and the `jetcredit_settings_save` nonce. Woo saves all posted settings except `jet_count`, substitutes Woo defaults for missing inputs and prints `Настройките са записани успешно.`. The active tab survives a save through browser storage and can be selected by a URL fragment. PS9 previously displayed one settings card and two filter cards, with a bottom `Запиши` and a redirect after successful settings save. [Woo entry](/home/wiley/projects/jet-woo/includes/admin.php:2) · [Woo settings and save](/home/wiley/projects/jet-woo/includes/jet_import_admin.php:5) · [Woo tab restoration](/home/wiley/projects/jet-woo/includes/jet_import_admin.php:937)

### 1. Управление

| Woo field and exact label | Exact help | Woo input and default | PS9 baseline mapping |
| --- | --- | --- | --- |
| `jet_status_in` · Включи модула | Показвай бутоните за закупуване на кредит през ПБ Лични Финанси | Switch 1/0, Включен/Изключен, 1 | `JET_STATUS_IN`, existing switch, unset is off |
| `jet_cart_show` · Покажи бутоните в количката | Показвай бутоните за закупуване на кредит през ПБ Лични Финанси в количката | Switch 1/0, Да/Не, 1 | `JET_CART_SHOW`, existing switch, unset is off |
| `jet_card_in` · Използвайте метод на плащане чрез кредитна карта | Предоставя се възможност за закупуване на кредит през ПБ Лични Финанси със заявката за лизинг направена по метода с кредитна карта | Switch 1/0, Да/Не, 1 | `JET_CARD_IN`, existing switch, unset is off |
| `jet_vnoska` · Покажи вноска | Дали да се показва текст, в дясно от бутона указващ месечната вноска за избрания период на лизинг? | Switch 1/0, Да/Не, 1 | `JET_VNOSKA`, existing switch, unset is off |

[Woo management controls](/home/wiley/projects/jet-woo/includes/jet_import_admin.php:149)

### 2. Функционални настройки

| Woo field and exact label | Exact help | Woo input and default | PS9 baseline mapping |
| --- | --- | --- | --- |
| `jet_email` · Избери email за изпращане | Получатели на банковите заявления. Използвайте "pf-online.shop@postbank.bg" за изпращане на заявките към ПБ Лични Финанси. Въведете валидни адреси, разделени със запетая. При празен списък заявката се регистрира в магазина за ръчна обработка, без изпращане до банката. При невалиден адрес заявката не се приема. Няма автоматичен резервен получател. | Text, `pf-online.shop@postbank.bg` | `JET_EMAIL`, existing text and same initial recipient, preserve revised D09 |
| `jet_id` · Избери идентификатор на магазина за изпращане | Избери идентификатор на магзина, който да се изпраща към Банката заедно със заявката за лизинг. По този идентификатор Банката ще разпознава Вашите заявки | Text, empty | `JET_ID`, existing text, unset at install |
| `jet_vnoski_default` · Избор на брой вноски по-подразбиране | Избор на брой вноски по-подразбиране в продуктовата страница | Select, 12. Options in order 3, 6, 9, 10, 12, 15, 18, 24, 30, 36, each followed by ` месеца` | `JET_VNOSKI_DEFAULT`, existing select and options, relocate before Regular rate |
| `jet_purcent` · Избор на процент лихва | Избор на процент лихва | Select, 1.40. Options in order 0.00, 0.80, 0.99, 1.00, 1.10, 1.20, 1.40, each followed by `% за целия период` | `JET_PURCENT`, same values and default, baseline labels end with `%` |
| `jet_purcent_card` · Процент за лихва чрез кредитна карта | Избор на таблица за процент за лихва за заявката за лизинг направена по метода с кредитна карта | Select, 1.00. Options in order 0.00, 0.80, 0.90, 0.99, 1.00, 1.10, 1.20, 1.40, each followed by `% за целия период` | `JET_PURCENT_CARD`, same values and default, baseline labels end with `%` |
| `jet_count` · № Поръчка | Номер на текущата поръчка за лизинг | Read-only text, empty option default, skipped by ordinary save | `JET_COUNT`, next reference, starts at 1 on fresh installation under D10A. Baseline field disabled, data provider nevertheless wrote the displayed value |
| `jet_minprice` · Минимална сума | Минимално възможната сума на стоките за закупуване на кредит през ПБ Лични Финанси | Text, EUR 75 | `JET_MINPRICE`, existing number, EUR 75 effective minimum principal |

[Woo functional settings](/home/wiley/projects/jet-woo/includes/jet_import_admin.php:226)

### 3. Визуални настройки

| Woo field and exact label | Exact help | Woo input and default | PS9 baseline mapping |
| --- | --- | --- | --- |
| `jet_hook` · Място на бутона | Място за показване на бутона на ПБ Лични Финанси в продуктовата страница (hook) | Select, `woocommerce_after_add_to_cart_button` | Woo product hooks. PS9 uses native module hooks |
| `jet_gap` · Празно място над бутона | Празно място над бутона в px. Използва се за подредба на бутоните, когато са повече от един | Text, 0 | Existing working `JET_GAP`, place in visual tab |
| `jet_button_type` · Вид на бутона | От тук можете да си изберете вида на бутоните които ще се показват в продуктовата и в страницата количка. | Select, `standard` Стандартен бутон, `wide` Персонализиран дизайн. Default `standard` | ALIGN-07 |
| `jet_button_scheme` · Цветова схема на бутона | Избрана визуална схема: | Seven palette radios, default 0 | ALIGN-07 |
| `jet_btn_text` · Текст на основния бутон | Текстът в първия ред на персонализирания бутон. | Text, Купи на изплащане с | ALIGN-07 |
| `jet_btn_text_card` · Текст на картовия бутон | Текстът в първия ред на бутона за кредитна карта. | Text, На вноски с твоята кредитна карта | ALIGN-07 |
| `jet_btn_logo` · Покажи лого в бутона | Определя дали да се показва логото на ПБ Лични Финанси в персонализирания бутон. | Switch, Да/Не, 1 | ALIGN-07 |
| `jet_btn_max_width` · Максимална ширина на бутона | Ширина в px. Може да зададете стойност ръчно или с плъзгача (30–1200). | Number and range, 30–1200, 570 | ALIGN-07 |
| `jet_btn_round` · Радиус на закръгление | Радиус в px. 0 означава бутони без закръгление. | Number and range, 0–25, 16 | ALIGN-07 |
| `jet_btn_font` · Размер на шрифт в бутона | Размер в px за текстовете в персонализирания бутон (6–36). | Number and range, 6–36, 14 | ALIGN-07 |
| PS9-only `JET_Z1` | Удебелен текст над бутона. Ако се остави празно, текстът няма да се показва. | Existing PS9 editable text, Заглавие на блока | Keep the working title immediately after spacing |

Woo hook options in order:

| Woo hook | Exact label |
| --- | --- |
| `woocommerce_after_add_to_cart_button` | Под бутона Купи |
| `woocommerce_before_single_product` | В началото |
| `woocommerce_before_single_product_summary` | Преди информацията за продукта |
| `woocommerce_single_product_summary` | До информацията за продукта |
| `woocommerce_before_add_to_cart_button` | Над бутона Купи |
| `woocommerce_before_add_to_cart_form` | Над бутона Купи |
| `woocommerce_after_single_product_summary` | Над формата за купуване на продукта |
| `woocommerce_after_add_to_cart_form` | Под формата за купуване на продукта |
| `woocommerce_product_meta_start` | Над допълнителната информация |
| `woocommerce_product_meta_end` | Под допълнителната информация |
| `woocommerce_share` | До споделената информация |
| `woocommerce_after_single_product` | В края |

The palette group label is `Визуална схема на персонализирания бутон`. Its seven choices in order are `Класик` / `Класик — зелена рамка`, `Синьо` / `Синьо — като WooCommerce`, `Тъмно` / `Тъмна тема`, `Топло` / `Топли акценти`, `Лилав` / `Лилав акцент`, `Роза` / `Розов акцент`, `Сиво` / `Минимално сиво`. Standard preview uses `images/jet.png` with alt `Преглед на вид бутон`. Custom Regular and Card previews use `images/jet_logo.png` with alt `ПБ Лични Финанси`. `Върни стандартните настройки` applies only to custom design and restores the seven custom options while preserving the other settings. Its two outcomes read `Визуалните настройки на бутона са върнати по подразбиране.` and `Връщането на визуалните настройки е достъпно само при тип „Персонализиран дизайн“.`. [Woo visual controls and previews](/home/wiley/projects/jet-woo/includes/jet_import_admin.php:348) · [Exact palette colors](/home/wiley/projects/jet-woo/includes/class-jet-button-schemes.php:19)

### 4. Форма за въвеждане на лихвени филтри

| Woo field and exact label | Woo input and default | PS9 baseline mapping |
| --- | --- | --- |
| `jet_product_id` · Продуктов ID номер. Идентификатора на даден продукт в системата на WooCommerce. Id #. Филтъра действа за всички продукти ако използвате глобалния символ *: | Text, empty | Same DB column and wildcard. Adapt the platform name to PrestaShop and verify native product/shop association |
| `jet_product_percent` · Избери процент оскъпяване. Избирате процента оскъпяване който да действа за филтъра. Ако изберете "Не показвай бутона", бутона няма да се показва в продуктовата страница.: | Select beginning with `-1.00` Не показвай бутона, followed by the Regular rate options, default `0.00` | Same column, exclusion, values and initial selection |
| `jet_product_meseci` · За кои месечни вноски действа филтъра. За разделител между цифрите за месеци се използва подчертаващо тире.: | Text, empty | Same underscore-delimited terms |
| `jet_product_price` · Цена на продукта над която да се задейства този филтър. Ако оставите 0 филтъра ще действа за всяка цена.: | Number, 0 | Same column and numeric widget, baseline help referred to leaving it empty |
| `jet_product_start` · Начало за действие на филтъра. Датата от която започва да действа този филтър.: | Date, empty | Same native input, PS9 stores a DATE |
| `jet_product_end` · Край за действие на филтъра. Датата на която приклчва действието на филтъра.: | Date, empty | Same native input, PS9 stores a DATE |

`Добави филтъра` posts the six values with a `jet_nonce` scoped token. Woo checks for an existing target before inserting. The `Съществуващи филтри` panel columns are `Продуктов ID номер`, `Процент оскъпяване`, `Месечни вноски`, `Цена на продуктa`, `Начало`, `Край` and actions. Negative one displays as `Не показвай бутона`. The `Изтрий` action has a trash icon and `Изтрий филтъра.` tooltip. Woo deletes by target and reloads after success. PHP or JS messages include `Нямате права за тази операция.`, `Вече имате такъв филтър`, `Имате непопълнени данни!`, `Успешно записахте филтъра.` and `Успешно изтрихте филтъра.`. The Woo duplicate response lacks the success flag expected by its JavaScript. Woo and PS9 have product and wildcard targets, inclusive dates and product-before-wildcard then lowest-ID selection. Woo stores DATETIME and PS9 uses DATE. Both share the promotion value across eligible Regular and Card. The PS9 baseline has no category target or association in the schema or evaluator. Neither reference provides row editing. PS9 row editing is an explicit task requirement and can operate on the existing record ID without changing the engine. [Woo filter form and table](/home/wiley/projects/jet-woo/includes/jet_import_admin.php:600) · [Woo POST handlers](/home/wiley/projects/jet-woo/includes/functions.php:1375) · [Woo JS](/home/wiley/projects/jet-woo/js/jet_admin.js:1) · [PS9 table](/home/wiley/projects/jet-ps9/sql/install.sql:1)

Woo styles use a sticky grey header, compact wrapped tab buttons with blue active state, bordered white panels, labels at left with controls and help at right, blue/grey 48 × 26 switches, a six-column filter form and grey table cells. The stylesheet imports the local Exo 2 variable font. Woo uses native WordPress button classes and a Font Awesome trash class. PS9 used native card, switch and button skins, an inline delete handler and jQuery AJAX notices. [Woo admin styles](/home/wiley/projects/jet-woo/css/jet_admin.css:1) · [Woo font definitions](/home/wiley/projects/jet-woo/css/jetcredit_admin_fonts.css:1) · [Woo admin switch](/home/wiley/projects/jet-woo/includes/class-jet-admin-toggle.php:18)

## D. UNI-PS9 technical comparison

The pinned UNI configuration uses the native AdminModules configure entry and `getContent()`. Its container auto-registers namespaced services. The configure implementation uses a PHP request reader, repository and Smarty template, with POST save/refresh controls and native employee/token checks for the journal action. It renders in the same request and uses native `Configuration` reads/writes. The pinned checkout contains no module Symfony admin routes, Symfony admin form types, data provider, form handler, Twig admin configure page or four-tab JS. JET-PS9 already has its own native Symfony route, form factory and configuration adapter and can keep that entry. Shared JET filters require an installation-level scope check beyond reading the current shop context. [UNI module entry](/home/wiley/projects/uni-ps9/unipayment.php:123) · [UNI employee and token check](/home/wiley/projects/uni-ps9/unipayment.php:439) · [UNI services](/home/wiley/projects/uni-ps9/config/services.yml:1) · [UNI template](/home/wiley/projects/uni-ps9/views/templates/admin/configuration.tpl:1)

## E. Back Office tabs

The configure route opens Управление by default. Each of the four tabs has a native, directly addressable route state. The settings tabs have the pinned field order, switches and top-right save button. The filter tab has a six-field entry panel and a separate list. Each successful POST redirects with status 303 to the submitted tab and uses the Back Office flash notice. Invalid form responses retain the selected tab and submitted values with field or form errors. [Page controller](/home/wiley/projects/jet-ps9/src/Controller/CreditJetConfigurationController.php) · [Settings template](/home/wiley/projects/jet-ps9/views/templates/admin/form.html.twig) · [Filter template](/home/wiley/projects/jet-ps9/views/templates/admin/filters.html.twig)

## F. Configuration persistence

Three Symfony forms use the existing `JET_*` keys and the native configuration adapter. Their write sets are limited to the active tab. The data service validates the full submission before writing, serializes administrative configuration saves and rolls back a failed write on the native DB connection. The explicit empty recipient list saves as an empty string. Missing recipient form data cannot enter that mode. The shared validator applies the delivery rules for valid bank recipients, with case-insensitive deduplication at delivery, preserving merchant and customer overlap and the pinned warning. The settings form does not dispatch mail. [Configuration form](/home/wiley/projects/jet-ps9/src/Form/CreditJetConfigurationType.php) · [Configuration persistence](/home/wiley/projects/jet-ps9/src/Form/CreditJetConfigurationDataConfiguration.php) · [Shared recipient validation](/home/wiley/projects/jet-ps9/src/Model/JetDeliveryBoundary.php:40)

№ Поръчка displays the next reference using the configured value and the current merchant's reservation floor. Its read-only element has no submitted name. A forged field fails validation, and no settings save writes `JET_COUNT` or either reservation table. Allocation remains in the existing submission transaction. [Counter view](/home/wiley/projects/jet-ps9/views/templates/admin/form.html.twig) · [Allocator](/home/wiley/projects/jet-ps9/src/Model/JetSubmissionStore.php:78)

## G. Interest-filter administration

The listing uses ascending record IDs and preserves the six original values. Add honors one filter per new target. Edit retains the record ID and lets an employee correct its target, rates, terms, amount and dates. Delete removes exactly the selected row. A serialized duplicate check protects concurrent creates or target changes. Native product existence and shop association are verified for new or edited product targets. The existing table and eligibility engine continue to govern product-before-wildcard and lowest-ID precedence, inclusive dates and amount conditions, and Regular and Card eligibility. Zero and `-1.00` retain their existing meanings. [Administration model](/home/wiley/projects/jet-ps9/src/Model/JetAdminFilters.php) · [Financing evaluator](/home/wiley/projects/jet-ps9/src/Model/JetCreditModel.php)

## H. F013 employee authorization and CSRF

Every configure and filter route checks the authenticated Symfony employee, corresponding legacy employee and native shop access. The existing `AdminCreditJetConfiguration` controller supplies the PrestaShop read, create, update and delete permissions. The module's native view permission also applies to reading. Mutations additionally require the module's configure permission. Each settings tab and filter action has its own form CSRF scope. Update and delete tokens are bound to the row ID. Create, update and delete use POST routes, and edit GET only loads the form. The former AJAX handlers have been removed. The native Back Office route token can operate alongside the form token. [Routes](/home/wiley/projects/jet-ps9/config/routes.yml) · [Authorization and form handling](/home/wiley/projects/jet-ps9/src/Controller/CreditJetConfigurationController.php)

## I. F014 authoritative validation

The server checks exact switch values and pinned Regular/Card rate choices, supported default terms and a cent-precision minimum of at least EUR 75. It checks bank recipient syntax and a valid one-line merchant identifier when sending to the bank. Visual settings validate integer spacing and plain title text. Filter fields validate product target or wildcard, pinned rate or exclusion, valid underscore-delimited terms, cent-precision nonnegative amount and real dates in order. Missing and malformed values, extra settings fields and counter overrides are rejected before writes. [Settings validation](/home/wiley/projects/jet-ps9/src/Form/CreditJetConfigurationDataConfiguration.php) · [Filter validation](/home/wiley/projects/jet-ps9/src/Model/JetAdminFilters.php)

## J. F015 safe rendering

The module uses escaped Twig text, form widgets and quoted attributes for configuration and filter values. Server-rendered action URLs use route generation and numeric row IDs. The external JavaScript uses `textContent`, attributes and class state for switches, with no executable interpolation or AJAX response rendering. Feedback consists of fixed strings and native form errors. Stored and reflected strings containing markup, quotes and ampersands were checked in the actual Twig output. [Templates](/home/wiley/projects/jet-ps9/views/templates/admin/form.html.twig) · [Admin JavaScript](/home/wiley/projects/jet-ps9/views/js/creditjetForms.js) · [Rendering regression](/home/wiley/projects/jet-ps9/tests/admin-alignment.php)

## K. F016 shop scope and uninstall

PrestaShop `Configuration` uses contextual shop/group/global fallback. The filter table has no shop column. The atomic floor and uniqueness key use a hash of the merchant ID, while submission records retain their native shop ID. This combination makes multi-shop administration and destructive lifecycle actions unsafe with the existing schema. Configure, filter operations, install and uninstall therefore require the sole non-deleted shop in the installation. Disabled shops count toward the restriction, and the check queries the installation directly because native `Shop::getShops()` can filter the list to the current employee's shops. Install and uninstall use PrestaShop's module permissions and stop before module DDL or configuration writes if the scope is unsupported.

Single-shop uninstall still removes only the existing JET tables and keys. Historical orders and order-state references are retained. The next fresh installation starts the counter at 1 per D10A. The accepted lifecycle suite checks retained history, no reused number after lowering the config mirror within an installation, and reset on reinstall. The new suite adds a two-shop lifecycle rejection case. [Single-shop check](/home/wiley/projects/jet-ps9/src/Model/JetAdminShopScope.php) · [Module lifecycle](/home/wiley/projects/jet-ps9/creditjet.php) · [Installation tables](/home/wiley/projects/jet-ps9/sql/install.sql) · [Uninstall tables](/home/wiley/projects/jet-ps9/sql/uninstall.sql)

## L. Strict Reference Parity evidence and deviations

- The four tab labels and their order, headings, applicable labels and help, rate and term option text, switch states, filter columns and main action texts come from the pinned Woo sources in B and C. The grey header and panels, active blue tab, switch dimensions, form grouping and boxed table values follow the reference CSS. The Exo 2 font is byte-identical to Woo. The package includes its license. [Exo 2 license source](https://github.com/google/fonts/blob/main/ofl/exo2/OFL.txt)
- The native Back Office uses URL tab state and click or keyboard navigation. Standard POST/redirect and session notices replace Woo's AJAX alert/reload, and separate forms preserve settings outside the active tab. The trash icon comes from Back Office Material Icons.
- The owner-approved F01 correction writes 1 for all four Management switches on fresh installation, matching Woo 2.0.4. The existing read behavior for missing settings and explicit OFF values still applies. The PS9 EUR and minimum principal policies, bank-counter semantics and delivery policy take precedence where the reference differs.
- PS9 retains the working spacing and block title, and names PrestaShop in the product-ID label. Woo storefront hooks have no applicable configuration field. UI row editing and row-ID deletion meet the requested CRUD scope while retaining existing record precedence. The supported targets remain a product ID or `*`.

## M. Modified and added files

| Area | Files |
| --- | --- |
| Routes and security | `config/routes.yml`, `config/services.yml`, `src/Controller/CreditJetConfigurationController.php`, `src/Model/JetAdminShopScope.php` |
| Forms and storage | `src/Form/CreditJetConfigurationType.php`, `src/Form/CreditJetConfigurationDataConfiguration.php`, new `src/Form/CreditJetFilterType.php`, `src/Model/JetAdminFilters.php`, `src/Model/JetAdminWriteLock.php` |
| Lifecycle and shared validation | `creditjet.php` adds the scope check, and `src/Model/JetDeliveryBoundary.php` exposes its existing bank recipient validator |
| Templates and assets | `views/templates/admin/form.html.twig`, `views/templates/admin/filters.html.twig`, `views/js/creditjetForms.js`, `views/css/creditjetAdmin.css`, `views/fonts/exo-2/Exo2-Variable.ttf` and `views/fonts/exo-2/OFL.txt` |
| Retired code | `src/Controller/CreateSchemaController.php`, `src/Controller/DeleteSchemaController.php`, `src/Form/CreditJetConfigurationFormDataProvider.php` |
| Tests and report | New `tests/admin-alignment.php`, `tests/admin-platform-fixture.php` and `tests/PS9-ALIGN-03.md`. The existing worker fixtures `tests/capture-bank-mail.php`, `tests/eur-currency-case.php` and `tests/submission-probe.php` supply the scope checks. `tests/README.md` records the test command. |

## N. Regression results

The following suite matrix passed before and after the implementation on PHP 8.3.6 and PHP 8.4.28. JavaScript-only suites used the same Node runtime for each matrix. Checkout submission used each PHP runtime via `JET_TEST_PHP`.

| Suite | Command or runner |
| --- | --- |
| Frozen protocol | `php -n tests/bank-protocol.php` |
| EUR policy | `php -n tests/eur-currency.php` |
| Financial rules | `php -n tests/financial-rules.php` |
| Basket eligibility | `php -n tests/basket-eligibility.php` |
| Known composition | `php -n tests/known-cart-order-composition.php` |
| Verified offers | `php -n tests/verified-offers.php` |
| Submission lifecycle | `php -n tests/submission-lifecycle.php` |
| Mail delivery and privacy | `php -n tests/mail-delivery.php` |
| Integrated remediation | `php -n tests/integrated-remediation.php` |
| Guest Cart recovery and shipping | `php -n tests/submission-recovery-shipping.php` |
| Product diagnostics and rounding | `php -n tests/product-submission-diagnostics.php` |
| Checkout financial browser logic | Pipe `php -n tests/financial-rules.php --checkout-json` into `node tests/checkout-financial.cjs` with pipefail |
| Cart and Checkout eligibility scripts | `node tests/cart-eligibility.cjs` |
| Product offers script | `node tests/product-offers.cjs` |
| Native Checkout submission | `node tests/checkout-submission.cjs` |
| Native CCC | `php tests/checkout-ccc.php <extracted PrestaShop 9.2.1 release>` |

Integrated remediation runs 42 financial mutations across Cart Regular and Checkout Card, three execution points and seven changed fields. Product rounding, active-cart isolation, Cart composition, recovery, single-order and shipping reconciliation, Checkout submission and CCC, revised D09, EGN masking, atomic reservations, native confirmation suppression and permanent diagnostic logging also passed. [Integrated cases](/home/wiley/projects/jet-ps9/tests/integrated-remediation.php:27) · [Regression commands](/home/wiley/projects/jet-ps9/tests/README.md)

The optional MySQL regression passed on both PHP versions. Each run used eight concurrent workers, reserving six unique references and rejecting two duplicate attempts in a fresh instance with networking disabled.

The new Back Office suite passed on both PHP versions. It uses Symfony's real dependency injection, routing, request handling, forms, session CSRF and Twig rendering, the native PrestaShop form theme, configuration adapter and PageVoter, and isolated shop, access and DB fixtures. It covers the four tabs, active state, settings and filter persistence, rollback, rights, CSRF, XSS-safe output, multistore and class loading. PHP lint on both versions, Node syntax checks, four XML/XLIFF parses and `git diff --check` passed. [Administrative regression](/home/wiley/projects/jet-ps9/tests/admin-alignment.php)

## O. Frozen bank protocol

All six Product, Cart and Checkout Regular/Card cases matched the pinned subject and body bytes on both runtimes. The frozen fixture SHA-256 remained `a096fecca2688265905657b54121254927c4d95cfeedbf8174e3f9fdba0401c3`. Both known native orders preserved EUR 439.35 gross, EUR 25.50 down payment and EUR 413.85 principal. [Fixture](/home/wiley/projects/jet-ps9/tests/fixtures/ps9-bank-protocol-v2.0.2.json) · [Composition regression](/home/wiley/projects/jet-ps9/tests/known-cart-order-composition.php)

## P. Development ZIP

The approved builder replaced the 2.0.2 ZIP for F01 and regenerated production Composer autoload files. The archive has 99 files and is 322,067 bytes. The SHA-256 is `9a08142576c43f41280b017f7b9f7af6bbca57ebaa7a2e34587f0d3c0e0cab64`. Archive integrity passed and `creditjet.php` was the only file whose contents changed from the owner-tested ZIP. A clean extraction passed the Back Office suite on both PHP versions using the packaged production autoloader. [Development ZIP](/home/wiley/projects/jet-ps9/dist/CC_PrestaShop_9_JET_v.2.0.2.zip) · [SHA-256 file](/home/wiley/projects/jet-ps9/dist/CC_PrestaShop_9_JET_v.2.0.2.zip.sha256)

## Q. Owner runtime acceptance

| Runtime check | Owner result |
| --- | --- |
| ALIGN-03 Back Office functional scenarios BO01–BO18 | 18/18 PASS |
| ALIGN-03-F01 installation defaults | 4/4 PASS. All four Management switches displayed ON after fresh installation. |
| Control financing submission | PASS after refreshing the page |

The owner attributed the temporary HTTP 403 to an expired Cloudflare session in the test environment. The control submission succeeded after refresh.

### Acceptance checklist

1. Confirm the ZIP checksum and do the approved clean uninstall and fresh installation of 2.0.2 in the single-shop acceptance store. Verify existing orders and historical state labels.
2. Open Configure as an administrator. Verify the four tabs, Bulgarian copy, order, spacing, page layout, active states and button placement. Save each settings tab independently and reopen it to check the saved values.
3. Check rejected values and a blank bank list in Back Office with synthetic data. Confirm the warning and that the next reference is displayed read-only. Verify that changing one tab does not change settings in the others.
4. Create, edit, list and delete synthetic product and wildcard filters. Verify duplicate feedback, zero interest, exclusion selection and date validation.
5. Exercise the native profile rights with a read-only employee and with separate Create, Edit and Delete grants. Confirm only permitted actions succeed. Confirm a missing form token prevents a write.
6. Verify a fresh install displays next reference 1. Complete runtime acceptance in the existing test store under the established email and banking acceptance boundaries.

## R. ALIGN-07 and runtime limitations

Administrative visual refinements remain deferred to ALIGN-07, along with the standard/custom design selector, seven color palettes, both custom labels, logo visibility, width, radius, font size, paired sliders and inputs, live Regular/Card previews and reset-to-default behavior, plus the associated storefront configuration and rendering. ALIGN-03 exposes only the two working PS9 visual settings. The Woo-specific hook selector remains outside PS9. The pinned engines support product and wildcard filters. Administration and lifecycle are restricted to single-shop installations.

## S. PS9-ALIGN-03-C development checkpoint

The checkpoint started with local and remote `main` at `4a6349fc55bf0c03752010e73a0679a6fbe95d66`. The diff and untracked files covered ALIGN-03 and F01. Version 2.0.2 and the ignored ZIP and checksum in section P were verified. The staged whitespace check prompted removal of one trailing space from the source font license. The accepted ZIP retains the original license formatting. The focused Back Office and installation defaults tests and all six frozen bank comparisons passed again on PHP 8.3.6 and 8.4.28. JET-WOO and UNI-PS9 were clean at their pinned commits.

## PS9-ALIGN-03-F01 Management installation defaults

`Creditjet::install()` now explicitly persists `JET_CART_SHOW`, `JET_CARD_IN`, `JET_VNOSKA` and `JET_STATUS_IN` as 1, with module activation written after the other defaults. The Management form reads the persisted values. The existing uninstall removes the keys, and a fresh installation restores the ON values. [Installation](/home/wiley/projects/jet-ps9/creditjet.php:266)

The F01 files are `creditjet.php`, `tests/eur-currency-case.php`, `tests/admin-alignment.php` and this report. The installation fixture captures the actual persisted values on fresh install and reinstall. The Back Office suite renders those values and verifies explicit OFF saves, preservation across other tab saves, and the existing behavior for tested missing and invalid settings. [Installation fixture](/home/wiley/projects/jet-ps9/tests/eur-currency-case.php) · [Back Office suite](/home/wiley/projects/jet-ps9/tests/admin-alignment.php)

All 17 accepted suites passed on PHP 8.3.6 and 8.4.28 where applicable. All six frozen messages matched byte-for-byte, the fixture retained SHA-256 `a096fecca2688265905657b54121254927c4d95cfeedbf8174e3f9fdba0401c3`, and `git diff --check` passed. Section Q records the owner's runtime results for the replacement archive.
