# PS9-ALIGN-07 Visual Configuration

## A. Preflight

| Repository | Version | Verified main HEAD |
| --- | --- | --- |
| JET-PS9 | 2.0.2 | `f4c7d6b35081b725280ae86e60c0bad73fbb7a0b` |
| JET-WOO | 2.0.4 | `ff4783e9b68d35ef32f03be2673d7a900e946770` |
| UNI-PS9 | 2.0.5 | `3a5963075cd1711ed6604bc22a9390eaf26a20b7` |

All three trees and indexes were clean. All 17 accepted suites passed before changes on PHP 8.3.6 and 8.4.28 where applicable. Native Back Office and CCC checks used the public PrestaShop 9.2.1 release in a temporary directory. Both native order fixtures reproduced EUR 439.35 gross, EUR 25.50 down payment, and EUR 413.85 principal. The accepted 77 practical scenarios were the owner baseline. [ALIGN-03 inventory and regression baseline](PS9-ALIGN-03.md)

## B. Back Office corrections

- The merchant identifier label displays a red asterisk and exposes `aria-required` when the recipient list is populated. Clearing the list removes the indication immediately. The same server validation continues to accept a blank merchant identifier in manual mode and reject it for a valid bank recipient list. [Functional form](../views/templates/admin/form.html.twig)
- The filter row groups `Редактирай` and `Изтрий` in a vertical column with matching width and height and a 6 px gap. Delete uses the native danger style and the original row-bound POST, token and success confirmation. At the desktop viewport the fixture measured both actions at the same left edge and 40 px high. The original filter permission and CRUD tests passed. [Filter table](../views/templates/admin/filters.html.twig)

## C. Woo extraction and mapping

Woo uses `wide` for `Персонализиран дизайн`. All eight supplied defaults matched source. Woo's text controls provide no explicit character limit. Its preview falls back to the default copy for a blank draft, while its storefront renders a blank saved label literally. Woo clamps numeric values and replaces an invalid palette ID with zero. PS9 implements the requested authoritative rejection for invalid submitted values and supplies safe defaults on read for missing or invalid values. [Woo settings and live preview](/home/wiley/projects/jet-woo/includes/jet_import_admin.php) · [Woo Product and Cart rendering](/home/wiley/projects/jet-woo/includes/functions.php)

| Woo key | PS9 key | Default | Reference control |
| --- | --- | --- | --- |
| `jet_button_type` | `JET_BUTTON_TYPE` | `standard` | Вид на бутона · Стандартен бутон / Персонализиран дизайн |
| `jet_button_scheme` | `JET_BUTTON_SCHEME` | `0` | Цветова схема на бутона |
| `jet_btn_text` | `JET_BTN_TEXT` | Купи на изплащане с | Текст на основния бутон |
| `jet_btn_text_card` | `JET_BTN_TEXT_CARD` | На вноски с твоята кредитна карта | Текст на картовия бутон |
| `jet_btn_logo` | `JET_BTN_LOGO` | `1` | Покажи лого в бутона · Да / Не |
| `jet_btn_max_width` | `JET_BTN_MAX_WIDTH` | `570` | Максимална ширина на бутона |
| `jet_btn_round` | `JET_BTN_ROUND` | `16` | Радиус на закръгление |
| `jet_btn_font` | `JET_BTN_FONT` | `14` | Размер на шрифт в бутона |

## D. Visual Settings tab

`JET_GAP` and `JET_Z1` lead the Visual tab in their established order. The design selector groups the reset action, the reference help text, the current preview and, in Custom mode, the palette tiles and six controls below them. The native Symfony form test compared 18 rendered labels, choices, and help strings with the pinned Woo source. Standard uses `jet.png` with `Преглед на вид бутон`. Custom uses the pinned `jet_logo.png` with `ПБ Лични Финанси`. Both standard button images and the Exo 2 font already matched Woo byte for byte. The previous PS9 logo file had different bytes and was replaced with the pinned custom logo. [Native form](../src/Form/CreditJetConfigurationType.php) · [Visual layout](../views/templates/admin/visual.html.twig)

## E. Palettes

IDs, names, descriptions and values come from the pinned `Jet_Button_Schemes` class. Native Smarty verified every palette against that class on both storefront pages. Preview tiles and storefront styles read the same PS9 definitions.

| ID | Name | Description | Background | Hover | Border | Text | Secondary |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 0 | Класик | Класик — зелена рамка | #ffffff | #f0fdf4 | #166534 | #166534 | #000000 |
| 1 | Синьо | Синьо — като WooCommerce | #f6f7f7 | #e8f4fc | #2271b1 | #1d2327 | #50575e |
| 2 | Тъмно | Тъмна тема | #1e293b | #334155 | #475569 | #f8fafc | #94a3b8 |
| 3 | Топло | Топли акценти | #fff7ed | #ffedd5 | #ea580c | #9a3412 | #7c2d12 |
| 4 | Лилав | Лилав акцент | #faf5ff | #f3e8ff | #7c3aed | #5b21b6 | #6d28d9 |
| 5 | Роза | Розов акцент | #fff1f2 | #ffe4e6 | #e11d48 | #881337 | #9f1239 |
| 6 | Сиво | Минимално сиво | #ffffff | #f4f4f5 | #a1a1aa | #18181b | #71717a |

[Woo palette class](/home/wiley/projects/jet-woo/includes/class-jet-button-schemes.php) · [Shared PS9 model](../src/Model/JetButtonDesign.php)

## F. Live preview and sliders

The preview responds to palette, both independent labels, logo visibility, width, radius and font size without saving. The Card preview follows the saved Management Card switch, as in Woo. Both previews show the reference sample `12 x 97.33 евро`. The two modes switch visibility immediately while keeping the draft fields. Width is 30–1200 px, radius 0–25 px and font size 6–36 px, each in integer steps. Typing updates the paired slider and preview with the bounded value. Committing the field updates the number itself. A blank number returns to its reference default. The palette strip scrolls within its control on narrow screens. [Preview script](../views/js/creditjetForms.js) · [Browser assertions](visual-preview.js)

## G. Persistence and reset

Fresh install and reinstall set the eight design defaults and keep all four Management switches ON. The read fallback covers existing installs before any visual save. The Visual tab owns its save and redirect. Selecting Standard preserves the saved Custom values. Uninstall deletes all eight keys through the existing single-shop lifecycle.

`Върни стандартните настройки` follows the selected mode. A POST from Custom restores only its seven settings, including when Custom has been selected in the form before saving the mode. The action preserves the stored type, spacing, title and all other settings. The messages are:

- `Визуалните настройки на бутона са върнати по подразбиране.`
- `Връщането на визуалните настройки е достъпно само при тип „Персонализиран дизайн“.`

A failed write uses the established PS9 error `Настройките не бяха записани.` and rolls back the transaction. [Configuration writes](../src/Form/CreditJetConfigurationDataConfiguration.php) · [Module lifecycle](../creditjet.php)

## H. Validation and security

The server validates the two type values, exact palette IDs 0–6, exact logo values 0 and 1, and whole numbers in the three reference ranges. Both labels accept UTF-8 single-line plain text, including an empty value, within the module's existing 65,535-byte text ceiling. A forged value, markup, control character, unexpected field or missing required setting fails before persistence. Twig and Smarty escape labels and attributes, and the live preview uses DOM text assignment. Styling combines fixed palette values and validated numeric values. Employee update rights, module configure rights, shop scope and the Visual form CSRF token protect save and reset. The tests cover wrong-tab tokens, invalid reset tokens, GET, read-only employees, multishop, stored and reflected output, and a rollback during reset. [Controller](../src/Controller/CreditJetConfigurationController.php) · [Visual validation](../src/Model/JetButtonDesign.php)

## I. Product and Cart

Product and Cart select the saved design and preserve the Standard button images. Custom uses the reference two-row label, logo and installment layout with the existing PS9 button IDs and installment IDs. Cart keeps the channel, term and source metadata and independently hides an unavailable channel. Product continues to update the installment and availability through its existing quotation response. The existing title and Management installment switch apply to both modes. Product applies the existing spacing in both modes and Cart applies it to the new Custom block. Product and Cart use the same popup and signed offer paths in both modes. [Product](../views/templates/hook/creditjet.tpl) · [Cart](../views/templates/hook/shoppingbag.tpl) · [Custom markup](../views/templates/hook/wide-buttons.tpl)

## J. Native CCC

The test registered assets through the module hook and the real PrestaShop 9.2.1 asset managers. Basket JavaScript loaded before the Product, Cart or Checkout script. The product and cart reducers generated combined CSS and JavaScript. At the same CCC version the added stylesheet path generated a different CSS bundle from the previous paths. The combined Product and Cart JavaScript passed the existing handler suites. Offline Chrome rendered the actual Smarty button markup and exercised each click once with both individual and combined assets. The Checkout stale-bundle regression and F01–F03 submission checks passed. [Native CCC test](checkout-ccc.php)

## K. Reference evidence and adaptations

Chrome rendered the exact relevant Woo PHP button fragments with the pinned Woo styles in local fixtures and compared them with the Twig and Smarty output. The Regular and Card fixtures for Back Office, Product and Cart matched on label, height, maximum width, border width and color, background, radius, padding, label font size and weight, logo height and image width, and shadow at the Classic defaults. All seven palettes match by value, and image and font bytes were compared directly. This evidence covers computed properties and synthetic rendering. Section P records the separate owner runtime acceptance.

PS9 uses native Symfony widgets and permission checks, keyboard focus outlines, and ellipsis on a constrained button label. The Back Office preview and storefront share button styles. The Back Office uses Exo 2 and the storefront uses the theme's inherited font for Custom. The preview keeps Woo's blank-draft fallback and sample installment. The storefront keeps the saved blank label and uses an accessible fallback name for that button. Woo's hook selector remains outside PS9 scope. [Shared styles](../css/creditjet_wide_button.css) · [Storefront regression](visual-buttons.php)

## L. Modified and added files

- Module and forms · `creditjet.php`, `src/Controller/CreditJetConfigurationController.php`, `src/Form/CreditJetConfigurationDataConfiguration.php`, `src/Form/CreditJetConfigurationType.php`, `src/Model/JetButtonDesign.php`.
- Back Office · `views/css/creditjetAdmin.css`, `views/js/creditjetForms.js`, `views/templates/admin/filters.html.twig`, `views/templates/admin/form.html.twig`, `views/templates/admin/switch.html.twig`, `views/templates/admin/visual.html.twig`.
- Storefront and assets · `css/creditjet_wide_button.css`, `views/templates/hook/creditjet.tpl`, `views/templates/hook/shoppingbag.tpl`, `views/templates/hook/wide-buttons.tpl`, `views/templates/img/jet_logo.png`, `documents/JET-WOO-LICENSE.txt`.
- Regressions and report · `tests/admin-alignment.php`, `tests/cart-eligibility.cjs`, `tests/checkout-ccc.php`, `tests/eur-currency-case.php`, `tests/product-offers.cjs`, `tests/visual-buttons.php`, `tests/visual-preview.js`, `tests/visual-browser-fixtures.sh`, `tests/README.md`, `tests/PS9-ALIGN-07.md`.

## M. Regression results

| Accepted suite | Preflight | After changes |
| --- | --- | --- |
| Frozen protocol | Pass | Pass |
| EUR policy | Pass | Pass |
| Financial rules | Pass | Pass |
| Basket eligibility | Pass | Pass |
| Known composition | Pass | Pass |
| Verified offers | Pass | Pass |
| Submission lifecycle | Pass | Pass |
| Mail delivery and privacy | Pass | Pass |
| Integrated remediation, 42 financial mutations | Pass | Pass |
| Guest Cart recovery and shipping | Pass | Pass |
| Product diagnostics and rounding | Pass | Pass |
| Checkout financial browser logic | Pass | Pass |
| Cart and Checkout eligibility scripts | Pass | Pass |
| Product offers script | Pass | Pass |
| Native Checkout submission | Pass | Pass |
| Native CCC | Pass | Pass |
| Native Back Office | Pass | Pass |

PHP-dependent suites ran on PHP 8.3.6 and 8.4.28. The new native Smarty suite and expanded Back Office and CCC suites passed on both. Node-only checks used the same Node runtime for each matrix. PHP lint, JavaScript syntax, XML/XLIFF parsing, shell syntax and `git diff --check` passed. [Regression commands](README.md)

## N. Frozen bank protocol

All six Product, Cart and Checkout Regular/Card messages matched the frozen subjects and bodies byte for byte. The fixture retained SHA-256 `a096fecca2688265905657b54121254927c4d95cfeedbf8174e3f9fdba0401c3`. Both Cart and Checkout retained the exact EUR 439.35 native total, EUR 25.50 down payment and EUR 413.85 principal. Delivery effects in the regression suites used synthetic fixtures. [Frozen fixture](fixtures/ps9-bank-protocol-v2.0.2.json) · [Composition regression](known-cart-order-composition.php)

## O. Development ZIP

| Item | Verified value |
| --- | --- |
| Output | `/home/wiley/projects/jet-ps9/dist/CC_PrestaShop_9_JET_v.2.0.2.zip` |
| Size | 339,280 bytes |
| Files | 105 |
| SHA-256 | `d98e7cbd77390375a0051675bd44dcc3b2a9343c0f8b3a31e1ab8b01408e28e6` |

The existing builder replaced the version 2.0.2 archive. Archive integrity and checksum validation passed. The archive has one `creditjet/` root with the production Composer autoloader, shared stylesheet, templates, scripts, reference images, and the Exo 2 and Woo license texts. Tests, diagnostic fixtures, and development dependencies were excluded. The clean extraction passed native Back Office class loading and the visual Smarty and asset checks on both PHP versions. [ZIP](../dist/CC_PrestaShop_9_JET_v.2.0.2.zip) · [Checksum](../dist/CC_PrestaShop_9_JET_v.2.0.2.zip.sha256)

## P. Owner runtime and visual acceptance

The owner confirmed **29/29 PASS** for the version 2.0.2 development ZIP in section O. Back Office Corrections passed 4/4, Visual Configuration passed 15/15, and Front Office Integration passed 10/10.

| Group | Scenario | Owner result |
| --- | --- | --- |
| A · Back Office Corrections | VA01 | PASS |
| A · Back Office Corrections | VA02 | PASS |
| A · Back Office Corrections | VA03 | PASS |
| A · Back Office Corrections | VA04 | PASS |
| B · Visual Configuration | VB01 | PASS |
| B · Visual Configuration | VB02 | PASS |
| B · Visual Configuration | VB03 | PASS |
| B · Visual Configuration | VB04 | PASS |
| B · Visual Configuration | VB05 | PASS |
| B · Visual Configuration | VB06 | PASS |
| B · Visual Configuration | VB07 | PASS |
| B · Visual Configuration | VB08 | PASS |
| B · Visual Configuration | VB09 | PASS |
| B · Visual Configuration | VB10 | PASS |
| B · Visual Configuration | VB11 | PASS |
| B · Visual Configuration | VB12 | PASS |
| B · Visual Configuration | VB13 | PASS |
| B · Visual Configuration | VB14 | PASS |
| B · Visual Configuration | VB15 | PASS |
| C · Front Office Integration | VC01 | PASS |
| C · Front Office Integration | VC02 | PASS |
| C · Front Office Integration | VC03 | PASS |
| C · Front Office Integration | VC04 | PASS |
| C · Front Office Integration | VC05 | PASS |
| C · Front Office Integration | VC06 | PASS |
| C · Front Office Integration | VC07 | PASS |
| C · Front Office Integration | VC08 | PASS |
| C · Front Office Integration | VC09 | PASS |
| C · Front Office Integration | VC10 | PASS |

The owner accepted the Standard and Custom button designs, all seven palettes, live previews, configuration persistence, reset behavior, mobile rendering, and actual Product and Cart financing submissions. The owner also confirmed native Checkout submission with JavaScript CCC enabled.

The implementation handoff used the following acceptance checklist.

- Install the ZIP in the single-shop acceptance environment. On a fresh install verify all four Management switches ON, Standard selected, and the eight design defaults.
- In Functional Settings exercise automatic bank routing and manual registration. Check the merchant identifier's visible and accessible required state and that a blank identifier can be saved with a blank recipient list.
- Edit and delete a disposable interest filter. Check the vertical action pair, danger color, keyboard focus, row targeting and deletion confirmation.
- Compare Standard and Custom previews on desktop and a narrow screen. Try all seven palettes, both labels, logo ON/OFF and the minimum and maximum of each slider. Verify that radius zero renders square corners and that the number, slider and help retain their order.
- Save and reload, switch to Standard, save, then return to Custom. Verify the previously saved custom values. Reset in Custom and confirm the seven defaults and preservation of the saved mode, spacing, title and other tabs.
- Check actual Product and Cart buttons with both channels, the installment switch ON and OFF, and eligible and ineligible choices. In Product change combination and quantity. In Cart change quantity or voucher and confirm independent channel availability. Verify the popup opens once and follows the selected channel.
- Repeat the storefront smoke checks with native CCC enabled and disabled. Check native Checkout Regular and Card in the existing flow with synthetic acceptance data.
- In a disposable install verify that uninstall removes the new keys and reinstall restores the defaults.

## Q. Deferred scope and limitations

ALIGN-08 owns full calculator, popup, application form and Checkout visual parity. OPC belongs to ALIGN-09. Future changes that reuse the same asset paths and PrestaShop CCC version can still require native cache invalidation. The broader cache lifecycle belongs to ALIGN-11. Minor unrelated visual refinements are deferred until subsequent visual acceptance. The local browser evidence used real renderers and native compiled assets with synthetic data. [Offline browser assertions](visual-preview.js)

## R. Final Git status

At implementation handoff, `main` was at `f4c7d6b35081b725280ae86e60c0bad73fbb7a0b` with 17 modified files, 10 new files and a clean index. The development checkpoint starts from that baseline and records the owner's acceptance with the ALIGN-07 changes. The accepted ZIP and checksum remain in ignored `dist/`. The two reference trees and indexes are clean at their pinned commits.

**VISUAL CONFIGURATION COMPLETE — OWNER ACCEPTED 29/29**
