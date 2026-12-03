# PS9-ALIGN-11-A — Official release preparation v2.0.4

**JET-PS9 2.0.4 — FINAL OWNER ACCEPTANCE AND RELEASE AUTHORIZATION**

3 December 2026 · OFFICE WSL

## Baseline and release scope

| Check | Verified baseline |
| --- | --- |
| JET-PS9 | Local `main` and live remote `main` matched at `edfda24e15a350e73297e4e17d8448fa095b8b7f`, with a clean index and worktree. |
| Original v2.0.2 | Annotated tag `3e4573d124ce07bd484c4790edf4cdcc24f4ccc8` points to `c063ddee3aff9023a4e62d6b3cf52e8cfd585f70`. The local and live remote tag matched. |
| Target tag | `v2.0.4` was absent from the local tags and from live remote tag refs. |
| JET-WOO | 2.0.4 at `ff4783e9b68d35ef32f03be2673d7a900e946770`, clean read-only reference. |
| UNI-PS9 | 2.0.5 at `3a5963075cd1711ed6604bc22a9390eaf26a20b7`, clean read-only reference. |
| Accepted development ZIP | 2.0.2, 557,516 bytes, 107 entries, SHA-256 `96606e298abc8752d2c71e2ad75e366cb24e7c54593fcfac97541c08fc957c1d`. Verified checksum, CRC and the complete accepted extraction before building. |

ALIGN-10-C closed F016 and CVE-2026-135803 and recorded owner acceptance of **186/186** practical results, including **SS01–SS06 6/6**. The baseline banking, financial, Single Shop and delivery contracts still apply. Historical F018 identity remains unverified. [Accepted audit](PS9-ALIGN-10-C.md)

The owner passed **REL01–REL10, 10/10** on the 2.0.4 candidate with SHA-256 `833dedef806946f001245beab8a9b162a118940fb6d1467e7f8c54fd587d7bbc`. The owner requested F01 to correct the payment method names before publishing the release.

## ALIGN-11-C final acceptance

| Practical acceptance | Result |
| --- | --- |
| REL01–REL10 | **10/10 PASS** |
| RL01–RL04 | **4/4 PASS** |
| Accumulated practical acceptance | **200/200 PASS** |

The owner accepted the Bulgarian and English module metadata, native CCC invalidation, and the exact Bulgarian Regular and Card payment names in Checkout and in native orders originating from Product, Cart and Checkout. The owner accepted the final official ZIP recorded below and authorized the single `Release JET-PS9 v2.0.4` commit, the push to `origin/main` and the annotated `v2.0.4` tag. The authorized tag message is `JET-PS9 v2.0.4 - Official release`. This authorization covers Git refs and the locally retained installer.

Final preflight confirmed the 18 authorized release paths, a clean index, matching local and live remote `main` at `edfda24e15a350e73297e4e17d8448fa095b8b7f`, and no local or remote `v2.0.4` tag. Composer validated the accepted lock and the locked audit returned zero advisories, abandoned packages and filtered entries. The changelog, merchant guide and 2.0.4 metadata were reviewed against the accepted package. The release scope and package review found no credentials, real applicant records or temporary diagnostics.

ALIGN-11-C verified the existing ALIGN-11-A and F01 matrices and reran focused checks on PHP 8.3.6 and 8.4.28. Each runtime passed **eight Checkout label checks, 48 unpaid native order localization cases**, the native JS/CSS CCC invalidation and failed-write checks, bilingual metadata through XML regeneration and clean extraction, and production Composer autoload. All six frozen subject/body pairs matched again on both runtimes. The frozen fixture SHA-256 remains `a096fecca2688265905657b54121254927c4d95cfeedbf8174e3f9fdba0401c3`. The bank evidence covers synthetic serialization and intercepted delivery. [Final localization evidence](../tmp/align11-c-evidence/localization-php8.4.log) · [Final CCC evidence](../tmp/align11-c-evidence/ccc-php8.4.log) · [Final frozen comparisons](../tmp/align11-c-evidence/bank-php8.4.log)

## Native CCC cache invalidation

In the genuine PrestaShop 9.2.1 release, the JavaScript and stylesheet managers pass ordered file paths to `CccReducer`. The reducer uses a hash of the paths and the respective `PS_CCCJS_VERSION` or `PS_CCCCSS_VERSION` in each bundle filename. An existing file at that key is reused after source bytes change. Core's media-cache clearer deletes files for the active theme and increments those same keys. `Media::clearCache()` has no status result and discards individual configuration write results. The native module lifecycle leaves these keys alone. [Media API](https://github.com/PrestaShop/PrestaShop/blob/9.2.1/classes/Media.php#L282) · [CCC reducer](https://github.com/PrestaShop/PrestaShop/blob/9.2.1/classes/assets/CccReducer.php) · [Module manager](https://github.com/PrestaShop/PrestaShop/blob/9.2.1/src/Core/Module/ModuleManager.php#L74)

After the existing Single Shop and employee lifecycle guard, `Creditjet::install()` advances the two native versions in the target shop context. PrestaShop applies its native configuration scope and persists the writes. JET checks both return values. This takes place after the source files are on disk and before calling `parent::install()`, so a failed cache version write stops before the module is registered. A successful first write can safely remain advanced if the second write fails. A retry advances the versions again. The new bundle keys invalidate old origin URLs for subsequent renders without deleting files or changing asset registration, priorities, initialization, CCC settings or uninstall behavior. [JET implementation](../creditjet.php#L268) · [Native configuration API](https://github.com/PrestaShop/PrestaShop/blob/9.2.1/classes/Configuration.php#L419)

The focused regression uses the real module asset hook, PrestaShop 9.2.1 managers, minifiers and `CccReducer` with a disposable filesystem. Installation exercises the production lifecycle entry point with isolated platform storage and registration doubles. Both PHP versions generated earlier JS and CSS under the current paths, preserved the bundles, replaced the underlying files and reproduced reuse at the original versions. The extra probe used the actual earlier Checkout JS and CSS from `4a6349fc55bf0c03752010e73a0679a6fbe95d66` with trace markers confined to the fixture. The install then changed JS **113 → 114** and CSS **57 → 58**. Both fresh bundles used different URLs and contained the current assets. The old files retained their earlier bytes. Injecting either write failure returned a failed install with a cache error and zero parent registration calls. [Automated fixture](checkout-ccc.php) · [PHP 8.3 earlier assets](../tmp/align11-a-evidence/php8.3/earlier-assets-ccc.log) · [PHP 8.4 earlier assets](../tmp/align11-a-evidence/php8.4/earlier-assets-ccc.log)

Native invalidation affects freshly rendered pages. Previously open pages, cached HTML, browser caches, reverse proxies and CDNs follow their own cache policy. The merchant guide covers verification when those layers serve an earlier page.

## Version, inventory and documentation

| Artifact | Release preparation change |
| --- | --- |
| `creditjet.php` | Runtime version and file header now declare `2.0.4`. Added checked native CCC invalidation to fresh installation and synchronized the localized name, description and uninstall prompt. |
| `config.xml`, `config_bg.xml` | Both descriptors declare `2.0.4`. The Bulgarian descriptor carries the exact Bulgarian metadata. English metadata is preserved. |
| `translations/bg-BG/ModulesCreditjetCreditjet.bg-BG.xlf` | Bulgarian display name verified. Synchronized the description and uninstall prompt with the approved text. |
| `composer.json`, `composer.lock` | Manifest has no explicit root version. The approved builder supplies `2.0.4` when it generates the production autoloader. Manifest and lock are byte-identical to the accepted baseline. |
| `sbom.json` | Updated CycloneDX root version, package URL and graph reference to `2.0.4`. Removed the stale root source and distribution references. Synchronized the Filesystem record and graph with the accepted lock and marked the locked development entries excluded from the runtime inventory. |
| `CHANGELOG.md` | Added the 2.0.4 entry from the Git history after the original v2.0.2 tag, with added capabilities, behavior changes, security fixes and actual compatibility. Retained the original version history. |
| `documents/USI.md` | Updated the Bulgarian guide for the official ZIP and its external checksum, clean uninstall and installation, historical order preservation, counter restart and the four initial ON switches. Describes unified save, cross-tab validation, Standard and Custom button design, filters, automatic/manual registration, merchant identifier, recipient handling and the supported topology and Checkout scope. |
| `scripts/README.md` | Updated the builder's documented archive filename to 2.0.4. The builder is unchanged. |
| `tests/README.md`, `tests/capture-bank-mail.php`, `tests/checkout-ccc.php`, `tests/eur-currency-case.php` | Documented and exercised CCC installation, scope and failed writes with the existing isolated fixtures. Preserved results from the nested Product and Cart checks in redirected logs. |
| `tests/module-metadata.php` | Verifies the two language variants through the shipped XLIFF and XML, native XML regeneration and clean module installation with isolated storage. |
| `tests/PS9-ALIGN-11-A.md` | Added this release-candidate record. |

The root inventory revision was refreshed using the accepted lock. The 18 development component versions and references were checked against that lock. The original bank fixture names, historical reports, published tags, fonts and licenses were preserved. [Changelog](../CHANGELOG.md) · [Merchant guide](../documents/USI.md) · [Inventory](../sbom.json)

## Bulgarian and English module metadata

| Field | Bulgarian administration (`bg-BG`) | English administration (`en-US`) |
| --- | --- | --- |
| `displayName` | ПБ Лични Финанси | PB Personal Finance |
| `description` | Позволява на Вашите клиенти да закупуват стоки на изплащане чрез ПБ Лични Финанси | Allows your customers to purchase goods on installments with PB Personal Finance |
| `confirmUninstall` | Сигурни ли сте, че искате да деинсталирате този модул? | Are you sure you want to uninstall this module? |

The constructor translates these three fields through the existing `Modules.Creditjet.Creditjet` domain for the current locale. When the Bulgarian catalogue has not been loaded and the translator returns the English source, the constructor supplies the same Bulgarian values as the packaged XML and XLIFF. PrestaShop writes the instance properties when it regenerates `config_bg.xml`. The English descriptor is byte-identical to the previous candidate. [Constructor](../creditjet.php#L231) · [Bulgarian XML](../config_bg.xml) · [Bulgarian XLIFF](../translations/bg-BG/ModulesCreditjetCreditjet.bg-BG.xlf)

Both PHP runtimes passed with the native PrestaShop 9.2.1 XML reader, generator, translator and installation adapter. The test read the shipped descriptors, removed and regenerated each XML file without its module catalogue loaded, then checked the installed label, description and confirmation text after calling the production module's clean installation path with isolated storage. Regeneration after installation also passed. The English test had the Bulgarian catalogue available and still returned the English values. [Metadata regression](module-metadata.php) · [PHP 8.3 clean extraction](../tmp/align11-a-evidence/metadata/packaged-module-metadata-php8.3.log) · [PHP 8.4 clean extraction](../tmp/align11-a-evidence/metadata/packaged-module-metadata-php8.4.log)

## Complete regression matrix

| Accepted suite | PHP 8.3.6 | PHP 8.4.28 |
| --- | --- | --- |
| Frozen bank protocol | PASS 6/6 | PASS 6/6 |
| EUR policy | PASS | PASS |
| Financial rules | PASS | PASS |
| Basket eligibility | PASS | PASS |
| Known Cart and Checkout composition | PASS | PASS |
| Verified offers | PASS | PASS |
| Submission lifecycle and replay | PASS | PASS |
| Delivery and privacy | PASS | PASS |
| Integrated remediation | PASS 42/42 | PASS 42/42 |
| Guest Cart recovery and shipping | PASS | PASS |
| Product diagnostics and rounding | PASS | PASS |
| Checkout financial browser behavior | PASS | PASS |
| Back Office and unified save | PASS | PASS |
| Visual configuration | PASS | PASS |
| Front Office visual parity | PASS | PASS |
| Native JavaScript and CSS CCC, including fresh installation | PASS | PASS |
| OPC restriction | PASS | PASS |
| Native browser fixture generation | PASS | PASS |
| Single Shop additional coverage | PASS 89/89 | PASS 89/89 |
| Checkout submission, individual assets | PASS | PASS |
| Checkout submission, native CCC | PASS | PASS |

The native component fixtures used PrestaShop 9.2.1 Classic, Hummingbird 2.1.2 and OPC 0.6.7 where applicable. Both Node-only suites passed Product and Cart/Checkout behavior. Checkout produced exactly one authorized validation POST in both asset modes per runtime. The browser runs covered both channels, recalculation and submission overlays, focus transfer and return, responsive forms and visual configuration. All 72 Chrome fixture runs passed at measured 1280 and 390 CSS pixel widths. An additional 40 computed style checks at those widths passed for the first-installment input, including a 1 px dotted inner outline and stable border, radius, shadow and dimensions. [Matrix](../tmp/align11-a-evidence/verified-matrix.tsv) · [Chrome results](../tmp/align11-a-evidence/browser-results.log) · [Focus results](../tmp/align11-a-evidence/focus-results.log)

MySQL 8.0.46 ran with TCP disabled on a disposable Unix socket. Each PHP version ran eight workers, produced six unique reservations numbered 1–6, and rejected two duplicate attempts. The server shut down cleanly. The Node-to-PHP Checkout workers initially encountered a sandbox `EPERM` on both runtimes. The individual and CCC modes passed with approved local execution permissions. PHP, JavaScript, shell, JSON and all four XML/XLIFF syntax checks passed, as did `git diff --check`. [PHP 8.3 MySQL](../tmp/align11-a-evidence/mysql-php8.3.log) · [PHP 8.4 MySQL](../tmp/align11-a-evidence/mysql-php8.4.log)

The known native Cart and Checkout cases kept **EUR 439.35 total, EUR 25.50 down payment, and EUR 413.85 financed principal**. All six Product, Cart and standard Checkout Regular/Card subject and body pairs matched the frozen bytes on both runtimes. The frozen fixture SHA-256 is `a096fecca2688265905657b54121254927c4d95cfeedbf8174e3f9fdba0401c3`. The suite covers synthetic serialization and intercepted delivery. Actual bank-bot processing remains outside this checkpoint. [Frozen fixture](fixtures/ps9-bank-protocol-v2.0.2.json) · [Known composition](known-cart-order-composition.php)

The full matrix above preceded the metadata-only correction. The rebuilt candidate passed the focused bilingual regression and all eight clean-extraction compatibility checks across the two runtimes. All 89 Single Shop checks and all six frozen bank comparisons passed again per runtime. The frozen fixture and Composer lock hashes, module version and production assets were reverified. [Rebuilt candidate matrix](../tmp/align11-a-evidence/metadata/packaged-matrix.tsv)

## F01 payment method localization

Checkout previously read the module instance's display properties, and order creation passed those same properties to PrestaShop. The Card property used the legacy `l()` lookup, despite the Bulgarian translation being present in the `ModulesCreditjetCreditjet` XLIFF. Both properties were prepared for the module instance's request context. During validation PrestaShop switches its context to the order cart's associated language and persists the payment name supplied by the module verbatim. It does not translate that argument. [Native order creation](https://github.com/PrestaShop/PrestaShop/blob/9.2.1/classes/PaymentModule.php#L1197) · [Bulgarian XLIFF](../translations/bg-BG/ModulesCreditjetCreditjet.bg-BG.xlf)

One resolver in `Creditjet` now supplies the Checkout label and the name passed to the native order validator. Both call sites use the cart's associated language, which PrestaShop uses when validating the order. The isolated Product cart already inherits the storefront transaction language on creation. The technical module identifier stays `creditjet`. [Checkout and resolver](../creditjet.php#L740) · [Order creation](../src/Model/JetNativeOrder.php#L355)

| Channel | Bulgarian | English |
| --- | --- | --- |
| Regular | ПБ Лични Финанси | PB Personal Finance |
| Card | ПБ Лични Финанси - на вноски с кредитна карта | PB Personal Finance - in installments with a credit card |

On each of PHP 8.3.6 and 8.4.28, the focused suite passed eight Checkout label checks and 48 native order fixture cases covering Product, Cart and Checkout, Regular and Card, both languages, guest and authenticated customers, and automatic and manual registration. It checked the persisted `payment` and `id_lang` fields, successful order confirmation and the existing unpaid state with zero recorded payments. For Cart and Checkout the fixture deliberately set the request language and customer profile language to the opposite locale. The automatic cases also matched their frozen bank subjects and bodies. [Focused regression](payment-localization.php) · [PHP 8.3 evidence](../tmp/align11-f01-evidence/php8.3/payment-localization.log) · [PHP 8.4 evidence](../tmp/align11-f01-evidence/php8.4/payment-localization.log)

The F01 run passed all 18 accepted suites, 89 Single Shop checks, 42 financial mutations, both Checkout submission modes, both Node-only suites, all 72 Chrome fixtures and both isolated MySQL runs. Clean extraction passed the eight compatibility checks and both bilingual metadata runs. PHP, JavaScript, shell and XML/XLIFF syntax, Composer validation and `git diff --check` passed. All six frozen messages matched again on both runtimes. The fixture SHA-256 remains `a096fecca2688265905657b54121254927c4d95cfeedbf8174e3f9fdba0401c3`. [F01 matrix](../tmp/align11-f01-evidence/verified-matrix.tsv) · [F01 Chrome results](../tmp/align11-f01-evidence/browser-results.log) · [F01 clean-extraction matrix](../tmp/align11-f01-evidence/packaged-matrix.tsv)

The initial F01 integrated suite run exposed an exact-wording assertion for the bank-recipient policy that the ALIGN-11-A merchant guide rewrite no longer met. F01 restored the accepted wording in `documents/USI.md`. The integrated suite then passed on both runtimes with its original assertion and unchanged mail behavior. Native Checkout worker launches also encountered the sandbox restriction and passed under the approved local execution permissions. [Integrated rerun](../tmp/align11-f01-evidence/documentation-rerun.log)

F01 changed `creditjet.php`, `src/Model/JetNativeOrder.php`, `documents/USI.md`, `tests/capture-bank-mail.php`, `tests/eur-currency-case.php`, `tests/eur-currency.php`, `tests/submission-fixture.php`, `tests/module-metadata.php`, `tests/payment-localization.php` and this report. The Bulgarian XLIFF already supplied both exact payment names. Historical orders and dependencies were preserved.

## Composer and platform advisories

Composer 2.10.3 on PHP 8.4.28 passed validation and returned **exit 0 with zero advisories, abandoned packages and filtered entries** from `composer audit --locked --format=json`. The accepted lock SHA-256 is `ede226b375e022fac622c27464292fcb49545927767d7536ff000a5f21284515`. Filesystem remains at **v7.4.23**, outside the affected range of CVE-2026-135803. Production `packages` is empty. The manifest still declares PHP `>=8.1` and both supported regression runtimes passed Composer's production platform check. Host platform maintenance remains separate. The 25 previously recorded host advisory matches across 11 PrestaShop fixture packages remain in the ALIGN-10 record. [Symfony advisory](https://symfony.com/cve-2026-135803) · [Separate host audit](PS9-ALIGN-10-B.md#l-prestashop-platform-advisories)

## Official installation package

| Check | Verified result |
| --- | --- |
| Filename | `CC_PrestaShop_9_JET_v.2.0.4.zip` |
| Module version | 2.0.4 |
| Size and file count | **561,303 bytes, 107 files** |
| SHA-256 | `15a9e65eb6171ea0c7ccbe362aba0bc9a28386119f31601f50afa73858699cda` |
| Production contents | All 98 source files match the workspace. All nine generated Composer autoloader files match the accepted development archive. |

The unchanged approved builder ran on PHP 8.4.28 in an isolated staging copy of the exact production source. The final package passed CRC, safe entry path, checksum sidecar and production-content checks. The ZIP excludes tests, local evidence, diagnostics, credentials and installed development packages. Clean extraction passed the Back Office and production autoload, visual configuration, native storefront, native CCC and bilingual metadata checks on both PHP versions. ALIGN-11-C verified the owner-accepted ZIP byte-for-byte and retained it and its checksum sidecar in place outside Git. [Official ZIP](../dist/CC_PrestaShop_9_JET_v.2.0.4.zip) · [SHA-256 sidecar](../dist/CC_PrestaShop_9_JET_v.2.0.4.zip.sha256) · [Clean-extraction matrix](../tmp/align11-f01-evidence/packaged-matrix.tsv)

The earlier Bulgarian module metadata correction changed `creditjet/config_bg.xml`, `creditjet/creditjet.php` and `creditjet/translations/bg-BG/ModulesCreditjetCreditjet.bg-BG.xlf` relative to the original 2.0.4 candidate (SHA-256 `54fe71575883b05c8beb456637251feb8f54bcdd0da9e0407ad981da3312b60d`). The final F01 ZIP differs from the REL01–REL10 candidate in exactly three extracted entries. The entry list is identical, and the other 104 files are byte-identical.

| Extracted path | F01 difference from the accepted 2.0.4 candidate |
| --- | --- |
| `creditjet/creditjet.php` | Shared payment name resolver and Checkout option labels based on the transaction cart language. |
| `creditjet/src/Model/JetNativeOrder.php` | Passes the resolved payment name for the order cart language to `validateOrder()`. |
| `creditjet/documents/USI.md` | Restores the accepted bank-recipient and secondary notification wording required by the existing integrated regression. |

The same 107 extracted paths are present in the accepted 2.0.2 development ZIP. **99 files are byte-identical to 2.0.2.** Eight entries differ.

| Extracted path | Authorized difference |
| --- | --- |
| `creditjet/creditjet.php` | 2.0.4 header and runtime version, native CCC version writes in installation, localized module metadata and the transaction-language payment labels. |
| `creditjet/config.xml` | 2.0.4 XML version. |
| `creditjet/config_bg.xml` | 2.0.4 Bulgarian XML version, display name and description. The approved Bulgarian uninstall prompt is retained. |
| `creditjet/CHANGELOG.md` | 2.0.4 entry and dated historical 2.0.2 entry. |
| `creditjet/documents/USI.md` | Current installation, configuration, safeguards and checksum instructions. |
| `creditjet/sbom.json` | Current module inventory and synchronized development metadata. |
| `creditjet/src/Model/JetNativeOrder.php` | Payment method name resolved in the native transaction language. |
| `creditjet/translations/bg-BG/ModulesCreditjetCreditjet.bg-BG.xlf` | Approved Bulgarian description and uninstall prompt. |

All visual assets, fonts, licenses, bank protocol implementation files and Composer lock bytes match the accepted archive. [Full local content comparison](../tmp/align11-f01-evidence/package-comparison.log)

## Completed owner release-package checklist

1. Verify the SHA-256 sidecar and 2.0.4 shown in the module manager. Use an isolated Single Shop environment, clean uninstall and fresh installation. Confirm the Bulgarian and English metadata, historical order preservation, the counter at 1 and the four „Управление“ switches initially ON.
2. With native CCC enabled, open fresh Product, Cart and standard Checkout pages after installation. Check that recalculation, overlays, focus styling and exactly one authorized validation POST work. Confirm the same controls with individual assets.
3. Configure the bank recipient and merchant identifier through „Функционални настройки“. Verify cross-tab errors, the shared „Запиши промените“ action, button previews and interest-filter actions. Check both automatic and manual registration with intercepted mail in the isolated environment.
4. Confirm the supported Single Shop behavior, the OPC payment restriction and the documented split-order limitation. Review the published-facing guide, checksum instructions and compatibility statements before approving the candidate.

## Remaining limitations and Git status

The accepted F011 residual risk, fail-closed `stale_offer` behavior, Single Shop restriction, unsupported One Page Checkout and split native orders, and conservative recovery and uncertain-delivery handling remain in force. Clean reinstallation starts the reference counter at 1 and preserves historical native orders. The 25 PrestaShop host advisory matches remain a separate platform maintenance responsibility. External browser, reverse-proxy and CDN caches remain outside module control. The native fixture coverage is specific to the tested PrestaShop and PHP combinations. [Accepted limitations](PS9-ALIGN-10-C.md#accepted-limitations)

The release is scoped to the 15 modified and three new files from ALIGN-11-A and F01, including this final acceptance record. The two reference repositories remained read-only and clean at their pinned revisions. The release uses the verified `main` commit and annotated tag, with the installer and checksum retained locally.
