# PS9-ALIGN-10-C — Final acceptance and security audit checkpoint

**PS9-ALIGN-10-C COMPLETE — FINAL AUDIT ACCEPTED — READY FOR RELEASE PREPARATION 2.0.4**

3 December 2026 · OFFICE WSL · Accepted development module 2.0.2

## Owner acceptance

The owner accepted the ALIGN-10-A read-only audit, ALIGN-10-B Single Shop enforcement, and ALIGN-10-B02 development dependency update. **SS01–SS06 passed 6/6**, bringing accumulated practical acceptance to **186/186**. The initial `bank_failed` result cleared after the owner corrected the test email recipient, with no module code change. The owner accepted the B02 replacement ZIP without repeating runtime acceptance because `creditjet/composer.lock` is the sole extracted difference and the other 106 files are byte-identical. [ALIGN-10-B and B02 report](PS9-ALIGN-10-B.md)

The frozen comparisons and intercepted delivery tests establish serialization and local delivery handling. Actual bank-bot acceptance remains outside this checkpoint.

## Repository and checkpoint scope

| Repository | Version | Preflight revision and status |
| --- | --- | --- |
| JET-PS9 | 2.0.2 | Local `main` and live `origin/main` matched at `842a3a43e53022827e9670477883ea659b0c3400`. The index was clean. |
| JET-WOO | 2.0.4 | `ff4783e9b68d35ef32f03be2673d7a900e946770`, clean index and worktree, read-only reference. |
| UNI-PS9 | 2.0.5 | `3a5963075cd1711ed6604bc22a9390eaf26a20b7`, clean index and worktree, read-only reference. |

The complete pre-existing worktree diff matched the authorized Single Shop source and regression diff, the verified B02 lock, and the ALIGN-10-B report. The checkpoint comprises **15 files**: seven Single Shop production files, five regression files, `composer.lock`, and the B and C reports. The commit message is `Complete PS9 final security remediation and acceptance`. The checkpoint adds this report and carries the accepted implementation into Git. The ZIP, checksum, local evidence and temporary diagnostics are ignored. The commit scope contains only the reviewed source, lock, synthetic regression coverage and audit documentation.

## Historical findings

ALIGN-10-A reconciled the 18 historical IDs using the owner-recovered severity mapping and subsequent remediation evidence. The standalone ALIGN-01S findings register was unavailable. The exact original F017 trigger and wording and the identity and affected range of historical F018 remain unverified. F017 below describes the verified accepted archive. [ALIGN-10-A historical reconciliation, local evidence](../tmp/align10-a-evidence/PS9-ALIGN-10-A-audit.md#b-historical-findings-reconciliation)

| ID | Original rating | Final disposition |
| --- | --- | --- |
| F001 | High | **Remediated.** Native prices, items, adjustments and persisted order totals are reconciled before bank dispatch. |
| F002 | High | **Remediated.** The EUR policy is enforced through calculation, submission and native orders. |
| F003 | High | **Remediated.** Shared product and basket eligibility binds the available terms and Regular/Card channel. |
| F004 | High | **Remediated.** Applicant identity, native address ownership and exact consent values are validated before persistent effects. |
| F005 | High | **Remediated.** State-changing Checkout requests require POST and an authorized, action-bound offer in the matching native context. |
| F006 | High | **Remediated with documented limitation.** Native order creation, unpaid state and reconciliation precede delivery. Unsupported split orders are rejected or held. |
| F007 | High | **Remediated with documented limitation.** Durable claims and locks suppress duplicate effects. Detached authenticated Cart/Checkout attempts retain conservative outcome handling. |
| F008 | Medium | **Remediated with documented limitation.** Signed offers are bounded and revalidated. Backward host-clock adjustment can cause a fail-closed rejection. |
| F009 | High | **Remediated.** Reference allocation uses a transactional counter and durable uniqueness. Mail transport uses per-message settings. |
| F010 | High | **Remediated with documented limitation.** The full explicit recipient list is validated and deduplicated. Uncertain delivery is held with no automatic resend. |
| F011 | High | **Owner-accepted residual risk.** Exceptional concurrent native writes or independent third-party hooks can carry existing customer-entered EGN into native records. |
| F012 | Medium | **Remediated.** Catalog normalization and applicant text validation preserve the frozen record boundaries. |
| F013 | High | **Remediated.** Back Office access and writes use native employee, module and shop permissions, POST routes and action-specific CSRF. |
| F014 | Medium | **Remediated.** Unified settings use typed validation, transactional save and rollback. Filters retain their independent validation and the counter is read-only. |
| F015 | Medium | **Remediated.** Back Office templates and script handling use escaped rendering and constrained style values. |
| F016 | Medium | **Remediated and accepted.** Single Shop now guards storefront controls, offer issuance, new submissions and state-changing recovery. Authenticated historical outcomes remain readable. |
| F017 | Medium | **Remediated for the accepted archive.** Package paths, source bytes and the production autoloader were verified. N04 and N05 cover distinct remaining release and builder observations. |
| F018 | Medium | **Unverified historical identity.** The original package, advisory and affected range remain unavailable. The confirmed current CVE is tracked under N03. |

## Findings raised during ALIGN-10-A

| ID | Audit rating | Final disposition |
| --- | --- | --- |
| N01 | High | **Remediated and accepted with F016.** ALIGN-10-A confirmed native configuration fallback and quote issuance in synthetic shop 2. Routed bank dispatch was inferred from source. ALIGN-10-B denies fresh financing when the topology is unsupported, including a disabled second shop and inconclusive scope lookups. Its regression verifies denial before persistence or delivery, and restoration when one non-deleted shop remains. |
| N02 | Low | **Owner-accepted fail-closed limitation.** A controlled backward clock adjustment reproduced a future-issued offer rejection with zero effects. The exact original ALIGN-09 `stale_offer` incident remains unverified. |
| N03 | Medium | **Remediated.** `symfony/filesystem` moved from v7.4.0 to v7.4.23, outside the range affected by CVE-2026-135803. The fresh Composer locked audit returned zero advisories. |
| N04 | Medium | **Pending ALIGN-11.** The accepted 2.0.2 guide still contains legacy installer and checksum instructions, and the inventory root metadata predates the final release. These remain release preparation items. |
| N05 | Low | **Open, optional builder hardening.** ALIGN-10-A recorded a top-level package-root symlink boundary. The accepted ZIP was verified against regular source files and contains no symlink entries. Builder implementation stays outside this checkpoint. |

The separately audited PrestaShop 9.2.1 host fixture had **25 advisory matches across 11 installed packages**, recorded as 5 High, 16 Medium and 4 Low. They remain a platform maintenance responsibility. This checkpoint performed no host remediation, and the JET audit only establishes the result for JET's locked package set. [Host advisory inventory](PS9-ALIGN-10-B.md#l-prestashop-platform-advisories) · [Symfony advisory](https://symfony.com/cve-2026-135803)

## Verification

- **Source and contents.** The authorized diff and `git diff --check` passed. The review found no credentials, real applicant records or temporary diagnostics in the commit scope or the accepted ZIP. The regression fixtures use synthetic applicants and intercepted delivery. The frozen fixtures, historical reports, financial rules and bank protocol were preserved.
- **Composer.** Composer 2.10.3 on PHP 8.4.28 validated `composer.json`. `composer audit --locked --format=json` exited 0 with zero advisories, abandoned packages and filtered entries at verification time. The 17 other development entries match the prior lock. The only other lock change is generated `plugin-api-version` metadata, from `2.6.0` to `2.9.0`. `packages` is empty, the manifest retains PHP `>=8.1` as its sole production requirement, and the accepted ZIP includes no installed development dependency. [Detailed lock comparison](PS9-ALIGN-10-B.md#k-development-dependency-advisory)
- **Retained regression evidence.** The B and B02 matrices show all 18 accepted suites, both native Checkout modes with individual assets and native CCC, and 42 integrated financial mutation scenarios per runtime on PHP 8.3.6 and 8.4.28. Both Node-only suites passed. Each checkpoint recorded 72 Chrome fixture passes, plus the two isolated MySQL 8.0.46 runs with six unique reservations and two duplicate rejections per runtime. All eight B02 clean-extraction checks passed. The complete B02 matrix was verified against the unchanged source and accepted package. [B02 verification summary](PS9-ALIGN-10-B.md#f-regression-verification) · [Local matrix](../tmp/align10-b02-evidence/verified-matrix.tsv)
- **Focused final runs.** PHP 8.3.6 and PHP 8.4.28 each passed all 89 Single Shop checks and all six Product, Cart and standard Checkout Regular/Card frozen subject and body comparisons. The frozen fixture SHA-256 is `a096fecca2688265905657b54121254927c4d95cfeedbf8174e3f9fdba0401c3`. The accepted ZIP's production autoloader also loaded the module class on both runtimes. [Focused suite](single-shop.php) · [Frozen fixture](fixtures/ps9-bank-protocol-v2.0.2.json)

## Accepted development ZIP

| Check | Verified result |
| --- | --- |
| Path | `dist/CC_PrestaShop_9_JET_v.2.0.2.zip` |
| Version | 2.0.2 |
| Size | 557,516 bytes |
| File count | 107 |
| SHA-256 | `96606e298abc8752d2c71e2ad75e366cb24e7c54593fcfac97541c08fc957c1d` |
| Previously accepted ALIGN-10-B SHA-256 | `9e69bbae8ed184a6232e7320017d049dcaa112cdceea15f6671fa17be743fe32` |

CRC, entry safety and the checksum sidecar passed. All 98 package source entries matched the workspace, and all nine generated Composer files matched the accepted extraction. The fonts and license bytes matched the original Git blobs, and the two font binaries also matched the pinned JET-WOO files. Comparing the complete entry set and bytes against the previous acceptance confirmed only the authorized development metadata in `creditjet/composer.lock` changed. The accepted archive and checksum were preserved in place outside Git. [B02 package comparison](PS9-ALIGN-10-B.md#m-replacement-development-zip)

## Accepted limitations

- **Storefront scope.** Multistore and OPC are unsupported. The accepted server-side OPC restriction hides both finance options, including payment refresh. Standard Checkout, Product and Cart remain supported within Single Shop. Native shop administration and an already executing application are not serialized, and subsequent requests recheck scope.
- **Lifecycle and privacy.** The F011 residual risk remains accepted. Under D13, split native orders are rejected or held without bank dispatch. Eligible guest Cart recovery can resume a reserved attempt. Authenticated Cart/Checkout after native detachment keeps conservative outcome handling. A currently valid same-session rendered form still depends on normal source and offer revalidation.
- **Mail and references.** Revised D09 preserves the explicit original bank copy and separate masked notification for overlapping configured recipients. Manual registration allocates no bank reference. Uncertain SMTP delivery can retain an unpaid order with no automatic resend. D10A preserves historical native orders and restarts the counter at 1 on a fresh install.
- **Host time and assets.** Backward clock adjustment can reject an offer safely. The exact ALIGN-09 incident is unverified. Native individual assets and CCC passed while universal invalidation remains pending.

## Pending ALIGN-11 release preparation

1. Implement reliable native CCC cache invalidation.
2. Set module version to 2.0.4 and synchronize applicable version and inventory metadata.
3. Complete the CHANGELOG from the actual changes since `v2.0.2`.
4. Correct outdated merchant installation and checksum instructions, and document supported platforms and accepted limitations. Review the intended platform patch baseline separately from the module audit.
5. Generate and verify the official 2.0.4 installer and obtain owner release-package acceptance.
6. Create and push the release commit, create annotated tag `v2.0.4`, and verify the tag on the remote.
