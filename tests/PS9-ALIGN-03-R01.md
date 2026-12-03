# PS9-ALIGN-03-R01-C · Accepted unified Back Office configuration save

## A. Baseline

| OFFICE WSL repository | Version | Verified starting HEAD |
| --- | --- | --- |
| JET-PS9 `main` | 2.0.2 | `8b6489bc7327b33bb61e506045e1e6b761f2f77a` |
| JET-WOO | 2.0.4 | `ff4783e9b68d35ef32f03be2673d7a900e946770` |
| UNI-PS9 | 2.0.5 | `3a5963075cd1711ed6604bc22a9390eaf26a20b7` |

All three worktrees and indexes started clean. The owner baseline was 164/164 practical scenarios. The accepted ALIGN-09-C ZIP was 554,420 bytes, 107 files, SHA-256 `e4a1868a5ab10328a104325f42abbc0b6addde8e850d9e594728311ed6b8018f`. The test platform was the extracted PrestaShop 9.2.1 release with Hummingbird 2.1.2 and `ps_onepagecheckout` 0.6.7. [ALIGN-03](PS9-ALIGN-03.md) · [ALIGN-07](PS9-ALIGN-07.md) · [ALIGN-08](PS9-ALIGN-08.md) · [ALIGN-09](PS9-ALIGN-09.md)

## B. Reference behavior

Pinned JET-WOO renders the settings in one page, shows one header save button and switches tabs in the DOM. It remembers the active tab in browser storage, substitutes defaults for missing settings, clamps visual inputs and calls `update_option()` for each setting. The owner approved the unified interaction for PS9 and superseded the independent settings-tab saves in ALIGN-03. PS9 implements it with its existing Symfony form, server validation and transaction. The save action carries the selected tab. UNI-PS9 provided the reference for clearing the native Configuration cache on rollback.

## C. Form and save

One `creditjet_settings` form owns the 20 configuration fields. The header button submits it from all four panels, including interest filters. The field keys, order, labels, help and four Management installation defaults remain as accepted. The counter is read-only and has no submitted name. The previously accepted per-tab POST payloads fail complete-form validation. [Controller](../src/Controller/CreditJetConfigurationController.php) · [Form](../src/Form/CreditJetConfigurationType.php) · [Template](../views/templates/admin/form.html.twig)

## D. Tabs and draft values

Tab navigation hides and reveals existing panels, keeps the fields in the current document and updates the form action. Arrow keys, Home and End move focus. Enter or Space opens the focused tab. Success redirects with status 303 to the submitted tab. A rejected request renders that tab with the submitted draft. Filter and reset navigation asks for confirmation if it would discard a draft. The draft stays in the page and browser storage is unused. Visual previews are initialized once and use the current draft. [Admin JavaScript](../views/js/creditjetForms.js)

## E. Validation

The global form validates every group, including an inactive group. It applies the established switch, recipient, merchant identifier, amount, term, rate, palette, label and size rules. An explicit empty bank list selects manual registration. Missing fields, extra inputs and forged counter fields fail validation. Changing to Standard preserves stored Custom settings. The form uses `novalidate` to let the server report errors in hidden panels, and valid zero values retain their established meaning. [Validation](../src/Form/CreditJetConfigurationDataConfiguration.php)

## F. Error presentation

The existing Back Office notification area shows field errors with the tab, exact Bulgarian label and message. Tabs containing errors display `Грешки`. Links open the relevant panel and focus the affected control. The controls retain error styling and accessible descriptions. Form, CSRF, persistence and filter errors share the upper area. Twig escapes submitted values and error text. [Template](../views/templates/admin/form.html.twig)

## G. Persistence and rollback

The native adapter writes the validated settings in one transaction under the existing configuration write lock. The success notice follows commit. A late write failure rolls back the earlier writes, resets the legacy Configuration cache and returns the draft with the existing error text. The regression verifies the write order, one commit on success, complete rollback, cache readback, `JET_COUNT` and the reservation floor. [Persistence](../src/Form/CreditJetConfigurationDataConfiguration.php)

## H. Filter and reset actions

Filter create, edit, update and delete use their existing routes, row bindings, permissions and CSRF scopes. The independent visual reset uses a POST route and reset-specific CSRF token. It applies the seven Custom defaults with the accepted feedback and the current draft mode. The buttons submit separate forms, so an incomplete filter has no effect on a configuration save. [Routes](../config/routes.yml) · [Filter template](../views/templates/admin/filters.html.twig)

## I. Administrative protections

The Symfony employee, legacy employee, shop, profile and native module permissions still gate access and writes. The single-shop policy applies to settings, filter mutations and reset. The OPC warning remains visible across the four tabs and is compatible with a successful save. The tests exercise permissions, invalid or missing CSRF, old partial POSTs, writable-field allowlists, escaping and scoped filter actions.

## J. Files

- Controller, form type, configuration data service and `config/routes.yml` implement the global save and separate reset.
- The four admin Twig templates, `views/js/creditjetForms.js` and `views/css/creditjetAdmin.css` implement the panels, summary, tab navigation and draft behavior.
- `tests/admin-alignment.php`, `tests/admin-platform-fixture.php`, `tests/visual-preview.js` and `tests/visual-browser-fixtures.sh` exercise the server and rendered interactions.
- `documents/USI.md`, `tests/README.md` and this report document the new workflow.

## K. Regression evidence

| Check | PHP 8.3.6 | PHP 8.4.28 |
| --- | --- | --- |
| Unified configuration, permissions, rollback and cache readback | PASS | PASS |
| Filter CRUD, seven palettes, visual reset and OPC restriction | PASS | PASS |
| EUR, financial rules, eligibility, Product and Cart, verified offers | PASS | PASS |
| Lifecycle, recovery, shipping, delivery and privacy | PASS | PASS |
| All 42 integrated financial mutations | PASS | PASS |
| Native standard Checkout submission with individual JavaScript and CCC | PASS | PASS |
| Native JS/CSS CCC and ALIGN-08 renderer checks | PASS | PASS |
| Frozen bank protocol and known Cart/Checkout composition | PASS | PASS |

Chrome passed the four rendered Back Office fixtures at the tested desktop and narrow viewport settings. The fixtures exercised tab switching, error navigation, draft retention, separate-action warnings, submission payload, palettes, previews and slider synchronization. Product Wide, Cart Wide and standard Checkout also passed in Chrome with individual assets and native CCC. PHP, JavaScript, shell, XML/XLIFF and Git diff checks passed. [Commands](README.md)

ALIGN-03-R01-C reran the focused Back Office checks, including centralized errors, atomic rollback, permissions, CSRF, filters, visual reset and the OPC warning. Standard Checkout with individual JavaScript and native CCC, native JS/CSS CCC generation, and all six frozen bank scenarios passed again on WSL PHP 8.3.6 and 8.4.28. Chrome passed all four Back Office fixtures rendered by each PHP version.

## L. Frozen bank protocol

All six Product, Cart and standard Checkout × Regular/Card bank messages matched their frozen subject and body bytes. The immutable fixture SHA-256 is `a096fecca2688265905657b54121254927c4d95cfeedbf8174e3f9fdba0401c3`. Cart and standard Checkout preserved **EUR 439.35** gross, **EUR 25.50** down and **EUR 413.85** financed principal. The Exo 2 and Roboto Condensed fonts and original license bytes match the checkpoint. [Fixture](fixtures/ps9-bank-protocol-v2.0.2.json)

## M. Merchant documentation

The merchant instructions describe the global save, upper error list, draft retention, and separate filter and reset actions. Historical reports retain the earlier decisions and acceptance evidence. [Merchant instructions](../documents/USI.md#сигурна-конфигурация)

## N. Owner-accepted development ZIP

| Property | Value |
| --- | --- |
| Archive | `dist/CC_PrestaShop_9_JET_v.2.0.2.zip` |
| Version | 2.0.2 |
| Size | 557,117 bytes |
| Files | 107 |
| SHA-256 | `1f6182369b9a87f05a9c0f12c8cf9e28d5517477f3ffcd597a3dd6a872e594a8` |

The approved builder produced this ZIP and checksum in ALIGN-03-R01. ALIGN-03-R01-C preserved both byte for byte. The checkpoint verified CRC, all 98 production file contents against the source tree, nine production Composer autoload files, both original fonts and licenses, and the exclusion of development and diagnostic artifacts. Clean-extraction Back Office class loading and unified forms passed on both WSL PHP versions. The archive and checksum remain in the ignored `dist/` directory.

## O. Owner runtime acceptance

| Scenario | Owner-confirmed result | Status |
| --- | --- | --- |
| US01 | One global save button | PASS |
| US02 | Unsaved values retained during tab navigation | PASS |
| US03 | Unified configuration persistence | PASS |
| US04 | Functional Settings validation from Management | PASS |
| US05 | Visual Settings validation from Management | PASS |
| US06 | Simultaneous cross-tab validation errors | PASS |
| US07 | Configuration preserved when validation fails | PASS |
| US08 | Successful correction and resubmission | PASS |
| US09 | Independent interest-filter administration | PASS |
| US10 | Independent scoped visual reset | PASS |
| US11 | Live previews and custom buttons | PASS |
| US12 | Administrative permissions and safeguards | PASS |
| US13 | Automatic and manual registration | PASS |
| US14 | Product control submission | PASS |
| US15 | Cart control submission | PASS |
| US16 | Standard Checkout control submission with CCC | PASS |

The owner accepted the unified configuration save, centralized validation and error navigation, independent filter CRUD, and scoped visual reset. The earlier independent settings-tab save decision is superseded. ALIGN-03-R01 runtime acceptance is **16/16 PASS**, bringing accumulated practical acceptance to **180/180 PASS**. This completes owner acceptance of the planned functional and visual development.

## P. Remaining verification

The automated server tests used synthetic data, and Chrome used offline Twig and Smarty fixtures. Section O records the owner-confirmed runtime results. Before the checkpoint commit, local and actual remote `main` matched the baseline in section A, with only the 17 authorized paths in the working tree and a clean index. The reference repositories remained clean at their pinned revisions.

- ALIGN-10 covers investigation of the previously observed intermittent `stale_offer` result, complete final PHP 8.4 regression verification, and review of remaining security findings and accepted residual risks.
- ALIGN-11 covers universal native CCC cache invalidation.
- OPC compatibility is deferred until a concrete merchant requirement exists. The accepted server-side restriction and Back Office warning remain in effect.
