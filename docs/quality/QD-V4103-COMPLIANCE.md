# QD-V4103-COMPLIANCE: kariricode/nosql

**Status: INCOMPLETE — 6.0.2 candidate, not admitted or published.** Review
date: 2026-12-28. Measured predecessor
`aa5f67ba7d9a1ca48a49a0b0bd64d973967f1d72` (tree
`cd766d448a8f656459babc2d52f5dd972c377d41`, archive SHA-256
`73a75c2b1b832883bd2a822938836d5389d98c7d1153efb961366ba6164370ae`).
[PR #13](https://github.com/KaririCode-PHP/nosql/pull/13),
[exact hosted CI 52111009990](https://github.com/KaririCode-PHP/nosql/actions/runs/52111009990).
The combined documentation successor needs its own hosted checks and
exact-revision security decision.

**Standards:** current normative Specification 4.10.3; package declaration
4.8.1, ARFA 1.3 level 1, ASVS 5.0 level 2. The predecessor CI verified
the signed admitted DevKit 1.14.0 PHAR SHA-256
`02abb14ae870e1a0c11c337f031057e48ac8541bba5bc97f5600d2f0f260e86b`,
with the first-party cognitive rule of Specification 4.10.1 (E-099).
No new maturity claim, score or waiver is made.

## Measured predecessor gates (§29.1)

| Check | Command | Budget | Exact predecessor result |
|---|---|---|---|
| Style | `composer cs-check` | No fixes | PASS |
| Static analysis | `composer phpstan` | Level max, zero errors | PASS |
| Type analysis | `composer psalm` | Level 1, zero errors | PASS |
| Complexity | `composer complexity` | §13, E-099 | 766 methods, zero breaches, PASS |
| Algorithmic audit | `kcode perf:audit` | No unaccepted findings | 116 files, zero findings, PASS |
| Instruction counts | `composer perf-cachegrind` | Unchanged signed reference, 1% lane tolerance | NOT_RUN on this revision in hosted CI; historical reference below |
| Tests and conformance | `kcode test` | All suites pass | PHP 8.4.29: 990 tests, 15,002 assertions; PHP 8.5.14 lowest: 990 tests, 14,990 assertions, PASS |
| Coverage | `kcode test --coverage`, Xdebug branch report | §19.5 | Pending exact independent line and branch report; mutation coverage is not a substitute |
| Mutation | `composer mutation` | MSI and covered MSI ≥ 80% | 2,838 generated; 2,827 direct kills; 5 escapes; 3 errors, 1 syntax error, 1 timeout, 1 required more time than configured. MSI 99.82% reported, mutation code coverage 100%, PASS |
| Specification | `kcode spec:check` | Zero failures/incomplete | 7 pass, 1 version warning, PASS |
| Documentation | `kcode docs:examples:run` | Examples actually execute when runnable | 17 illustrative, zero executable in predecessor; documentation successor adds executable controls |
| Ordinary security | `composer security` | Zero advisory/secret findings | Both locked dependency audits and secret scan PASS |
| G6 | `kcode security:scan` | Complete approved provider evidence on exact revision | Pending independent exact-revision receipt |
| SBOM | `composer sbom` | CycloneDX, no unresolved requirements | 118 components; 224 dependency edges, zero unresolved requirements. [Hosted artifact 17977316386](https://github.com/KaririCode-PHP/nosql/actions/runs/52111009990/artifacts/17977316386), ZIP digest SHA-256 `a7b9fd92d974236a31cba3736ead9655ebfcb73c3fb69278a69bb9b0ae1e7342` |

The three hosted jobs completed successfully. The predecessor tests used
genuine MongoDB 9.0.9, Elasticsearch 9.6.0 and OpenSearch 3.10.1 per CI,
not in-memory transport substitutes. PHP 8.5's lowest declared dependency
lane resolved the patched Predis 3.8.2, with MongoDB library 2.5.0,
Contract 2.14.1, Exception 2.1.4 and Service Client 5.0.0.

## Documentation successor controls

The documentation-only successor was verified locally on PHP 8.4.29 with
admitted DevKit 1.14.2 (PHAR SHA-256
`e327eee05cedd853e5a043468ea4ba194b322067cb03e8df3648e28e92eba637`) and
`composer install --no-dev` from the unchanged lock. `docs:verify`,
`docs:lint`, `docs:references` and `docs:examples:run` passed: 26 examples,
9 executed successfully and 17 illustrative. The example run does not
exercise external service connections or replace hosted integration CI.
Runtime PHP tokens are unchanged from the measured predecessor.

## Dependency remediation

The locked development dependency `predis/predis` moved from 3.8.1 to 3.8.2
for GHSA-wq5p-q267-q2qv and GHSA-694h-p8j6-pw4j. Both Composer audits
on the exact predecessor are clean; the runtime manifest and all other
locked package records are unchanged. Use patched, supported versions
in consumers too. Runtime lock SHA-256
`d54150f6c00c6bf9f444f814eaf08ab36dbb7ca0051093d7daba5302510eb3c5`;
toolchain lock SHA-256
`f7745a628f4ecd9cfe657805e48ca1a1aba21df67b9e12383229b831e694cbfb`.
Neither ordinary audits nor historical security reports substitute for G6.

## Performance reference

The committed `tools/quality/devkit-instructions.json` references PHP 8.4.28.
The request-path lanes count client behaviour using recorded in-memory
replies, not external service latency, per ADR-023.

| Lane | Historical baseline instructions |
|---|---:|
| nosql-keyvalue/opcache | 9,890,418 |
| nosql-keyvalue/jit | 7,521,130 |
| nosql-search/opcache | 66,173,706 |
| nosql-search/jit | 58,047,529 |

The baseline, workload and tolerance are unchanged; these figures are
historical, not new measurements. Repeat the formal gate with the matching
PHP release and Valgrind before admission.

## Review disposition (§29.3)

- G1: predecessor hosted gates green; coverage and exact formal lane
  require separate evidence.
- G2: all source type docblocks contain C2–C5 labels; the 105 public
  API types historically used short-form sketches. The successor adds
  runnable onboarding and examples for core public value types. Service
  examples are still marked illustrative; uncovered C4 and member-level
  content review remains open.
- G3: no newly changed runtime statement in this patch; independent
  review remains open for the release.
- G4: ARFA and ASVS levels declared.
- G5: existing conformance suite passed; independent complete
  antipattern disposition remains open.
- G6: pending fresh exact approved scan; no waiver.

The five escaped mutants and six non-direct-kill outcomes remain distinct
from direct kills; previous equivalent-mutant dispositions in
[QD-V480](QD-V480-COMPLIANCE.md) are historical and not a new classification.
A signed tag and release remain pending the applicable evidence.
