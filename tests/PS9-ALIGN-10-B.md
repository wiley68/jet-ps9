# PS9-ALIGN-10-B — Single Shop enforcement and findings disposition

## A. Baseline

| Repository | Version | Pinned and verified commit |
| --- | --- | --- |
| JET-PS9 `main` and actual `origin/main` | 2.0.2 | `842a3a43e53022827e9670477883ea659b0c3400` |
| JET-WOO | 2.0.4 | `ff4783e9b68d35ef32f03be2673d7a900e946770` |
| UNI-PS9 | 2.0.5 | `3a5963075cd1711ed6604bc22a9390eaf26a20b7` |

All three indexes and worktrees were clean at preflight. The accepted ZIP before replacement contained 107 files and measured 557,117 bytes. Its verified SHA-256 was `1f6182369b9a87f05a9c0f12c8cf9e28d5517477f3ffcd597a3dd6a872e594a8`. The two references were read-only throughout.

The original ALIGN-10-B scope covered the Single Shop correction. The ALIGN-10-A audit showed that adding a second shop blocked Back Office and lifecycle operations while allowing fresh offers in the storefront. An associated second shop could inherit the existing bank-recipient list and merchant identity through native configuration fallback and share the merchant counter. The audit established the fallback and offer issuance using local fixtures. It traced potential cross-shop delivery in source. No such order or email was created. [Original audit evidence](../tmp/align10-a-evidence/PS9-ALIGN-10-A-audit.md)

## B. Correction and source

The existing shop-scope class checks the uncached result of the same installation-level SQL query. Exactly one non-deleted shop must exist, and its ID must match the native request context. A disabled shop counts until deleted. A failed or inconclusive lookup denies financing. Back Office, install and uninstall still use this same rule. [Shared rule](../src/Model/JetAdminShopScope.php)

| Files | Behavior |
| --- | --- |
| [creditjet.php](../creditjet.php) | Covers Product and Cart financing controls and both native Checkout payment options. The existing active OPC and refresh restriction still applies. |
| [JetCalculate.php](../controllers/front/JetCalculate.php) | Checks scope before pricing or issuing signed offers, including direct requests and basket discovery. |
| [JetSend.php](../controllers/front/JetSend.php), [JetSendCart.php](../controllers/front/JetSendCart.php), [validation.php](../controllers/front/validation.php) | Check scope before processing a new Product, Cart or native Checkout application, including an already rendered form carrying a valid offer. |
| [JetSubmissionLifecycle.php](../src/Model/JetSubmissionLifecycle.php) | Rechecks scope inside the existing attempt lock before claiming or preparing an order. An authenticated existing outcome can be read in an unsupported scope. Recovery that would write state or dispatch mail pauses until Single Shop returns. |
| [Focused regression](single-shop.php), [capture worker](capture-bank-mail.php), [case setup](eur-currency-case.php), [lifecycle probes](submission-probe.php), [verified-offer case](verified-offers.php) | Exercise the shared rule through production hooks and controllers. The existing cross-shop signature test now models shop 2 as the sole non-deleted shop, so it still isolates signature/context binding. |

Historical native order and mail hooks retain their former behavior. Unrelated native payment modules are outside the financing guards.

## C–E. Front Office enforcement, side effects and restoration

The focused suite passed **89 checks per PHP runtime**. It covers Product, Cart and standard native Checkout in both Regular and Card modes. It checks both shops after adding a second shop, a disabled second shop, an empty result, and lookup failure by exception or a false result. The Checkout fixtures load the real native checkout process and OPC refresh controller. The storefront hides controls and issues no tokens for unsupported scope. Its controllers reject direct quote and submission requests, including previously signed forms, using the existing safe JSON or Checkout redirect.

For blocked operations, the fixture verifies zero cart creation or mutation, customer/address creation, native orders, durable claims, configuration writes, reference allocations and bank or secondary mail effects. For existing applications, it compares the configuration, interest filters, counter, reservation, order and native state records and mail effects before and after the rejection. A completed outcome remains available to the matching signed session without additional delivery. A reserved guest Cart application resumes using its original order and reference when the second shop is marked deleted. A previously signed fresh request on each of the six paths can proceed again after Single Shop returns if it still meets the regular offer and eligibility checks. The module was never reinstalled during these transitions. [Focused checks](single-shop.php) · [State snapshots](submission-probe.php)

The source and synthetic tests establish that inherited bank settings cannot authorize a new application in an unsupported topology. Real order, receipt and bank effects are intercepted in these fixtures. No second shop was created on the acceptance store.

## F. Regression verification

B02 reran all 18 accepted suites, the focused Single Shop coverage, and the two native Checkout submission modes after the lock update. Both OFFICE WSL runtimes passed every case in the matrix.

| Accepted suite | PHP 8.3.6 | PHP 8.4.28 |
| --- | --- | --- |
| Frozen bank protocol | PASS 6/6 | PASS 6/6 |
| EUR policy | PASS | PASS |
| Financial rules | PASS | PASS |
| Basket eligibility | PASS | PASS |
| Known cart and order composition | PASS | PASS |
| Verified offers | PASS | PASS |
| Submission lifecycle | PASS | PASS |
| Mail delivery and privacy | PASS | PASS |
| Integrated remediation | PASS 42/42 financial mutations | PASS 42/42 financial mutations |
| Guest Cart recovery and shipping | PASS | PASS |
| Product diagnostics and rounding | PASS | PASS |
| Checkout financial browser behavior | PASS | PASS |
| Back Office and unified save | PASS | PASS |
| Visual configuration | PASS | PASS |
| Front Office visual parity | PASS | PASS |
| Native JavaScript and CSS CCC | PASS | PASS |
| One Page Checkout restriction | PASS | PASS |
| Native browser fixture generation | PASS | PASS |
| New Single Shop suite | PASS 89 checks | PASS 89 checks |
| Native Checkout submission with individual scripts | PASS | PASS |
| Native Checkout submission with native CCC | PASS | PASS |

Both Node-only suites passed for Cart/Checkout eligibility and Product offers. Native component tests and Chrome fixtures used a fresh offline extraction of PrestaShop 9.2.1 Classic with Hummingbird 2.1.2 and OPC 0.6.7. Chrome passed all 72 fixture runs on measured 1280 and 390 CSS pixel viewports with fixtures from both runtimes. Syntax checks passed for 81 PHP files on each runtime and for the JavaScript, shell and four XML/XLIFF files. `git diff --check` passed. The sandbox blocked Node from launching the native Checkout workers. Those two suite modes passed on both runtimes under the approved local execution permissions. [Commands](README.md) · [B02 matrix](../tmp/align10-b02-evidence/verified-matrix.tsv) · [Chrome results](../tmp/align10-b02-evidence/browser-results.log)

Run the focused suite with `php tests/single-shop.php /path/to/extracted/prestashop-9.2.1`.

The integrated remediation suite passed all 42 financial mutations on each runtime. It exercises two order flows, three execution points, and seven changed fields. [Mutation loop](integrated-remediation.php#L27)

## G. Isolated MySQL concurrency

B02 reran the established MySQL **8.0.46** regression through a disposable Unix socket with TCP networking disabled. Each PHP version ran eight workers, produced six unique reservations numbered 1–6 and rejected two duplicate requests. The server shut down cleanly. [MySQL settings](../tmp/align10-b02-evidence/mysql-platform.log) · [PHP 8.3 result](../tmp/align10-b02-evidence/mysql-php8.3.log) · [PHP 8.4 result](../tmp/align10-b02-evidence/mysql-php8.4.log)

## H. Frozen protocol and known composition

All six Product, Cart and standard Checkout subject/body pairs matched frozen bytes on PHP 8.3.6 and PHP 8.4.28 after the B02 lock update. The fixture SHA-256 remains `a096fecca2688265905657b54121254927c4d95cfeedbf8174e3f9fdba0401c3`. Both runtimes preserved **EUR 439.35 total, EUR 25.50 down, and EUR 413.85 principal** in the known Cart and Checkout composition regression. [Frozen fixture](fixtures/ps9-bank-protocol-v2.0.2.json) · [Known composition](known-cart-order-composition.php) · [PHP 8.3 byte comparisons](../tmp/align10-b02-evidence/php8.3/bank-protocol.log) · [PHP 8.4 byte comparisons](../tmp/align10-b02-evidence/php8.4/bank-protocol.log)

## I. F016 disposition

**REMEDIATED and owner accepted for the approved Single Shop boundary.** The original severity was **MEDIUM** from the owner-recovered historical mapping. ALIGN-10-A separately rated the potential cross-shop routing as High based on its impact and deployment prerequisites. The original standalone register was unavailable for direct inspection. The Back Office and installation restrictions now have matching storefront and submission enforcement. Approved multistore, split-order and OPC limitations still apply.

## J. Accepted `stale_offer` limitation

The owner accepted the safe rejection that can occur when the host clock moves backward. The exact original ALIGN-09 failure remains unverified. The controlled ALIGN-10-A probe demonstrated that a quote appears future-issued after a backward adjustment. The existing lifetime, signature checks and fail-closed behavior are preserved. Both complete verification sequences passed. Reopen this item if new evidence identifies a material production defect. [ALIGN-10-A timing evidence](../tmp/align10-a-evidence/stale-offer.tsv)

## K. Development dependency advisory

On 3 December 2026 in OFFICE WSL, Composer 2.10.3 ran `composer update symfony/filesystem:7.4.23 --dry-run --no-interaction --no-plugins --no-scripts`. With PHP 8.3.6, resolution stopped because the existing `symfony/string` v8.0.1 lock requires PHP 8.4 or newer. With PHP 8.4.28, the resolver succeeded with **zero lock additions, one update, and zero removals**. The sole update was `symfony/filesystem` **v7.4.0 → v7.4.23**. Composer also displayed the 18 simulated development installs from an empty `vendor/` and skipped its automatic audit because no packages were installed. Platform requirements and security advisory enforcement were active.

The initial B02 run stopped at the packaged lock because the builder includes `composer.lock`. The owner approved the proposed lock difference and replacement archive. Composer 2.10.3 on PHP 8.4.28 then ran `composer update symfony/filesystem:7.4.23 --no-install --no-interaction --no-plugins --no-scripts`. The actual resolution matched the dry-run with **zero additions, one update, and zero removals**. The update generated the following exact lock differences. The other 17 development entries retained identical metadata and versions. No development packages were installed. [ZIP builder](../scripts/build-zip.php#L80) · [Package metadata](https://packagist.org/packages/symfony/filesystem#v7.4.23)

| Field | Previously accepted lock | Resolved lock |
| --- | --- | --- |
| `version` | `v7.4.0` | `v7.4.23` |
| `source.reference` and `dist.reference` | `d551b38811096d0be9c4691d406991b47c0c630a` | `53d609da66578dad5a39fe290e8f924ec8f05e93` |
| `dist.url` | GitHub zipball URL ending in `d551b38811096d0be9c4691d406991b47c0c630a` | Same URL ending in `53d609da66578dad5a39fe290e8f924ec8f05e93` |
| `support.source` | Symfony Filesystem tree `v7.4.0` | Symfony Filesystem tree `v7.4.23` |
| `time` | `2025-11-27T13:27:24+00:00` | `2026-11-04T08:27:22+00:00` |
| Top-level `plugin-api-version` | `2.6.0` | `2.9.0` |

Before the update, `composer audit --locked --format=json` returned exit 1 with one advisory, CVE-2026-135803 (PKSA-455j-x2ky-s2n8, GHSA-6prc-h956-hxjq), and zero abandoned or filtered entries. Packagist returned no severity value. The CVE record carries **Critical 9.1** CVSS 3.1 from CISA-ADP. The affected Symfony 7.x range ends before **v7.4.23**. The previous match came from the transitive `prestashop/php-dev-tools` development dependency. [Symfony advisory and fixed range](https://symfony.com/cve-2026-135803) · [CVE record](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/135xxx/CVE-2026-135803.json)

After the update, `composer validate` passed and `composer audit --locked --format=json` returned **exit 0 with zero advisories, zero abandoned packages and zero filtered entries**. CVE-2026-135803 no longer applies to the locked development package. `composer audit --locked --no-dev` returned exit 1 with `No installed packages found` for the empty production package set. `composer show --locked --no-dev --format=json` confirmed the empty set, and `composer check-platform-reqs --lock --no-dev` passed on both runtimes. The manifest still declares PHP `>=8.1` as its sole production requirement. The PHP 8.4 requirement for dependency resolution comes from the existing development lock. [Manifest](../composer.json) · [Updated lock](../composer.lock)

**Historical F018 remains unverified.** The historical finding was rated **MEDIUM**, and its original package, advisory and affected range remain unidentified. The separately confirmed CVE-2026-135803 development advisory is **remediated** by the verified v7.4.23 lock.

## L. PrestaShop platform advisories

The extracted PrestaShop 9.2.1 fixture had **25 advisory matches across 11 installed packages**, with **5 High, 16 Medium and 4 Low** base severities from the CVE records (CVSS 4.0). The package-version matches apply to the host. No affected dependency is shipped by JET, and no vulnerable behavior was confirmed through a reviewed JET flow. Deploy a compatible vendor-patched platform or supported patch set and check the actual deployed feature prerequisites before production sign-off. The chart below gives the minimum fixes on the installed branches and the relevant platform review for each package. [ALIGN-10-A version ranges and installed package evidence](../tmp/align10-a-evidence/dependency-advisories.md)

| Platform package and version | Advisory and severity | First fixed | JET usage, reachable prerequisite and platform action |
| --- | --- | --- | --- |
| `symfony/doctrine-bridge` v6.4.49 | [CVE-2026-133759](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133759.json) Medium 6.3 | 6.4.51 | The host uses remember-me. Wiring to the affected Doctrine token provider was not established. Patch the host and verify provider configuration. |
| `symfony/expression-language` v6.4.48 | [CVE-2026-133760](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133760.json) High 8.7 | 6.4.51 | No JET evaluation of untrusted expressions was found. Patch the host and review its expression entry points. |
| `symfony/framework-bundle` v6.4.49 | [CVE-2026-133745](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133745.json) Medium 5.3 | 6.4.51 | Shared Back Office framework. JET redirects through fixed native routes. Patch the host and validate redirect handling. |
| `symfony/http-client` v6.4.50 | [CVE-2026-133757](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133757.json) High 8.2<br>[CVE-2026-133758](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133758.json) Medium 6.3<br>[CVE-2026-134792](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/134xxx/CVE-2026-134792.json) High 8.3 | 6.4.51 | JET SMTP is outside this HTTP client. Patch the host and review worker proxy handling and any use of decorated HTTP clients. |
| `symfony/http-kernel` v6.4.50 | [CVE-2026-133743](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133743.json) High 7.0 | 6.4.51 | Shared Back Office kernel. No JET Twig inline-fragment call was found. Patch the host and review trusted proxies and fragment rendering. |
| `symfony/routing` v6.4.50 | [CVE-2026-133746](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133746.json) Medium 5.3<br>[CVE-2026-133754](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133754.json) Medium 5.3 | 6.4.51 | JET generates fixed native routes and numeric filter IDs. No JET-controlled host placeholder was found. Patch native URL generation. |
| `symfony/security-core` v6.4.50 | [CVE-2026-133753](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133753.json) Medium 5.3 | 6.4.51 | JET uses native permission decisions. The unanimous rule prerequisite was not found in the extracted Back Office configuration. Patch employee authorization dependencies. |
| `symfony/security-http` v6.4.50 | [CVE-2026-134790](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/134xxx/CVE-2026-134790.json) Medium 5.3 | 6.4.51 | Host owns employee login redirects. JET consumes the resulting session. Patch the host and review login targets and cookie domain. |
| `symfony/serializer` v6.4.50 | [CVE-2026-133761](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133761.json) High 8.7<br>[CVE-2026-133752](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133752.json) Medium 6.3 | 6.4.51 | No JET use of the affected CSV/discriminator APIs was found. Patch the host and review exposure in imports or host APIs. |
| `symfony/ux-icons` v2.36.1 | [CVE-2026-133779](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133779.json) Medium 5.3<br>[CVE-2026-133775](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133775.json) Medium 5.3<br>[CVE-2026-133777](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133777.json) Medium 5.3<br>[CVE-2026-133776](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133776.json) Medium 5.3 | 2.36.3 | Host UI dependency. JET does not fetch or accept SVG inputs for these views. Patch the host and review any untrusted SVG sources. |
| `twig/twig` v3.27.1 | [CVE-2026-133764](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133764.json) Low 2.3<br>[CVE-2026-133770](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133770.json) Low 2.1<br>[CVE-2026-133763](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133763.json) Medium 5.3<br>[CVE-2026-133768](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133768.json) Medium 5.3<br>[CVE-2026-133765](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133765.json) Medium 5.3<br>[CVE-2026-133767](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133767.json) Medium 5.3<br>[CVE-2026-133771](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133771.json) Low 2.3<br>[CVE-2026-133772](https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2026/133xxx/CVE-2026-133772.json) Low 2.3 | 3.31.0 for 133771/133772, 3.31.1 for the other six | JET renders module-authored Twig templates. No sandboxed user templates or affected macro alias pattern were found. Patch Twig and validate Back Office rendering. |

The 25 host matches above come from the separate ALIGN-10-A audit of the extracted fixture. The B02 audit in section K covers the JET lock. The production platform advisory decision remains pending. B02 made no host changes. [Saved host audit](../tmp/align10-a-evidence/composer-host.json) · [Symfony 6.4.51](https://symfony.com/blog/symfony-6-4-51-released) · [Symfony UX 2.36.3](https://symfony.com/blog/symfony-ux-3-8-1-and-2-36-3-released) · [Twig 3.31.1](https://symfony.com/blog/twig-3-31-1-released)

## M. Replacement development ZIP

| Check | Previously accepted ALIGN-10-B ZIP | B02 replacement ZIP |
| --- | --- | --- |
| Module version | 2.0.2 | 2.0.2 |
| Size | 557,509 bytes | 557,516 bytes |
| Files | 107 | 107 |
| SHA-256 | `9e69bbae8ed184a6232e7320017d049dcaa112cdceea15f6671fa17be743fe32` | `96606e298abc8752d2c71e2ad75e366cb24e7c54593fcfac97541c08fc957c1d` |

B02 verified the previous ZIP against its existing clean extraction before building with the approved script and PHP 8.4.28. The entry list matched exactly and **106 extracted files were byte-identical**, including all functional source, visual assets, fonts, licenses and nine generated production autoloader files. The only modified entry was `creditjet/composer.lock`, whose SHA-256 changed from `dfed5d1fadec63374ba7f8690ec29427ef6c61a8e731274724e34165c477117f` to `ede226b375e022fac622c27464292fcb49545927767d7536ff000a5f21284515`. Section K lists every changed field. There were zero added or removed entries and zero installed development packages in the ZIP. [Extracted comparison](../tmp/align10-b02-evidence/package-comparison.log)

The replacement passed CRC and checksum verification. The clean extraction passed Back Office production autoload, visual configuration, native storefront rendering and native CCC on both PHP versions. The replacement and its checksum are the only files in `dist/`. [Replacement ZIP](../dist/CC_PrestaShop_9_JET_v.2.0.2.zip) · [SHA-256 sidecar](../dist/CC_PrestaShop_9_JET_v.2.0.2.zip.sha256) · [Clean-extraction matrix](../tmp/align10-b02-evidence/packaged-matrix.tsv)

## N. Focused owner acceptance

The owner confirmed **SS01–SS06, 6/6 PASS**, bringing accumulated practical acceptance to **186/186 PASS**. An initial `bank_failed` result was caused by an incorrectly configured test email recipient. All six scenarios passed after the recipient was corrected, with no module code changes.

The owner acceptance checklist covered these paths and conditions.

- Install the ZIP in an isolated single-shop acceptance environment. Verify Regular and Card on Product, Cart and standard native Checkout.
- In an isolated store, add a second shop and verify financing disappears in both shops. Keep it non-deleted but disabled and confirm the same behavior. Submit an old rendered form and confirm no new native order, reservation, counter update or mail. Use synthetic data with intercepted delivery.
- Return the isolated installation to one non-deleted shop. Verify Product, Cart and standard Checkout recover without a reinstall and confirm configuration, visual settings, filters, counters and historical orders are retained.
- Confirm the Back Office warning still appears with OPC active and neither JET option appears in its payment refresh. Confirm standard native Checkout is restored when OPC is disabled.

## O. Remaining boundaries and Git

The topology check does not serialize native shop administration with an already executing application. An application already processing after its final scope check can finish as before. Subsequent requests recheck the current topology. No cross-shop migration, merge, or additional locking was introduced.

The B02 replacement ZIP is ready for final owner acceptance. The production platform advisory decision remains pending. ALIGN-11 retains merchant documentation modernization, universal CCC invalidation, and final release metadata for version **2.0.4** and annotated tag **`v2.0.4`**. The unsupported OPC and split-order boundaries, F011 limited owner acceptance, and the original bank and lifecycle decisions remain in force.

Target `main` and its `origin/main` tracking ref are at `842a3a43e53022827e9670477883ea659b0c3400`. The index is clean. Git shows the 13 authorized ALIGN-10-B paths and the additional modified `composer.lock`. The B02 edits were `composer.lock`, this report, the ignored development ZIP and its ignored checksum sidecar. Module version **2.0.2** and the accepted Single Shop implementation are preserved. No commit, push, tag or acceptance-store request occurred. Work stopped at B02.

**DEVELOPMENT DEPENDENCY REMEDIATION COMPLETE — READY FOR FINAL ACCEPTANCE**
