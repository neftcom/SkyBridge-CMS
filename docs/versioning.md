# Version and build policy

## Independent identifiers in one file

The root `VERSION` file is the only installed release identity. It has exactly two lines (no labels): line 1 is the engine version and line 2 is the UTC build number. PHP loads both through `system/core/release-identity.php` during request bootstrap; Python tools use the common release identity parser in `system/cli/update-agent-contract.py`. Missing or malformed identity is rejected; current package checks also reject the retired split file. The retired split layout is read only when identifying a previous Git snapshot or independently verified published archive, not as a current runtime fallback.

- `VERSION`, line 1, identifies a coherent functional/architectural version of the core. `0.2a.3-dev` is a development version, with phase `a` (alpha), `b` (beta), or no phase for the stable line; the final numeric component increases for a completed substantial functional increment. Major/minor/phase changes are deliberate compatibility or maturity decisions, not a side effect of testing.
- `VERSION`, line 2, identifies the finished runtime package: `YYYYMMDDNNN`, actual UTC calendar date and daily sequence 001–999 for new packages. Two-digit sequences are read for already assigned historical/published packages only. Compare the parsed calendar day and sequence, never the raw integers across widths. The sequence must not roll into a future date. It increases strictly for each completed package changing installed code, UI, behavior or performance, including bundled modules. Allocate another number if multiple packages complete on the same UTC date; do not reuse a number or move backward. Intermediate commits need not get separate builds.
- `module.json` has its own module `version` and `schema_version`/`schema_base`. An independent module-only release need not change the core version or published channel; if its code is bundled into a new core package the core build increases. A module version increases for a new independently delivered code revision. During development, update the version in every changed application or core module manifest when completing a functional work package, and synchronize its entry in all six localized module catalogues in the same change. Do not increment unrelated modules or schema versions, and do not claim a published release before qualification.
- Template package versions are independent semantic versions declared in `template.json`. Increment the affected template package when its distributed files or setup contract change; an older unversioned manifest remains readable without inventing a version. The selected theme and the installed template version are distinct.
- Schema versions change only for actual schema changes, not PHP, UI or SQL query optimizations. Core and module schemas are independent. Development installs use current full DDL; do not add migration code for cancelled development formats.
- Full Git SHA and manifest identify exact source bytes. The exact test receipt also records build and SHA-256 of logs/report; a release archive has its own SHA-256 and signed metadata. These identifiers are not interchangeable.

## When to change identifiers

| Change | Core version | Core build |
|---|---|---|
| Documentation only, tests only, or development-only tools | Keep | Keep |
| Completed runtime fix, optimization, UI or bundled package change | Keep unless substantial functional milestone | Increase |
| Completed substantial function/architecture milestone | Increase | Increase |
| Repeat tests of identical source | Keep | Keep |
| Publish the same qualified candidate without changing runtime | Keep | Keep |

Compare the completed candidate against the preceding completed build, not a manifest-only commit. Test and documentation changes still create a different SHA; do not carry a previous SHA's acceptance receipt forward. If a candidate must change to complete acceptance, regenerate its manifest and rerun required qualification. Never publish different runtime bytes under an already published version/build pair.

## Enforcement

`python3 -B docs/tools/check-source-version.py --previous PREVIOUS_BUILD_SHA --current CANDIDATE_SHA` checks the same installation membership as the package verifier, validates version order, build calendar/sequence and whether runtime bytes changed. It ignores build/version metadata when detecting runtime differences and rejects metadata-only increments. Use the preceding valid completed source package as baseline; changing only docs or tests does not change installed files. `python3 -B docs/tools/allocate-build.py --previous PREVIOUS_BUILD_SHA` prints the next UTC build; an exhausted day or future-dated baseline is rejected. The checker verifies the date of the commit assigning `VERSION`, so a later manifest refresh does not change the build. A correction of unreleased development numbering must identify the last valid ancestor and account for consumed slots. Signed published offers, archives and their identifiers remain immutable. A protected-agent update to the extended format must be qualified with the old release boundary before publishing the first extended release.

`docs/tools/check-main-release.py` verifies a new publication against the published channel: version cannot regress; build must increase; same version with a new build is allowed. It verifies the current metadata, actual ZIP, digests and required independent signatures. The channel describes the current release, not a history file. Keep published channel/archive/signatures immutable until a new qualified publication. The stable update protocol recognizes alpha and beta version identifiers; it must not treat a version label as permission to migrate an incompatible DB.
