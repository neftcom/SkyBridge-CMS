# Executable source file size policy

**Mandatory maximum: 30,000 bytes (30 KB, decimal) per executable source file.** Measure exact Git blob bytes, not character count, compressed size or line count.

Scope: executable PHP (including the existing PHP bootstrap/class DAT files), Python, JavaScript/TypeScript, shell scripts, SQL execution scripts and other executable sources listed by the size checker; tests and tools are included even when stored under docs or templates. Presentation templates (including PHP view templates), CSS, documentation, translations, JSON and other declarative data, images, archives and generated inventories are exempt. Standalone scripts embedded in a template package remain executable sources. This is not a limit on user uploads, database records, scenes, datasets or runtime exports. Do not disguise executable logic as a template, documentation or data to evade the rule.

## Decomposition

Split an oversized executable into independently named, cohesive responsibilities, with a small explicit owner entry point and the existing API. Keep functions, schemas, order, grants, dependencies and behavior unless the change is separately justified. For technical libraries declare all executable companions in the owner catalogue, validate paths, and include them in health, package membership and provenance. SQL scripts must preserve dependency order and transaction semantics. Do not satisfy the rule by removing formatting/comments, encoding source, arbitrary byte chunks of executable code, or copying definitions into multiple files. Templates and documentation need not be split to meet this size rule.

## Enforcement and migration

The complete executable debt ledger [source-size-debt.json](source-size-debt.json) is a temporary migration record, not a permission to retain large executable files. Every entry is mandatory work. The initial ledger is taken from the exact committed candidate. The authorized transition from 15,000 to 30,000 bytes removes entries at or below the new threshold; the previous ledger is read only for historical no-growth comparison. No new oversized files are admitted. The normal CI check rejects any oversized executable not in the ledger, any growth above its recorded ceiling, and stale ledger entries after a file is split or removed. Compare ledger with the preceding accepted revision to reject new debt keys and any increase of a ceiling. A smaller still-oversized file may reduce its ceiling; once at or below 30,000 bytes it must be removed from the ledger. Do not carry historical versions or parallel implementations.

Commands from the repository root:

```sh
python3 -B tests/source-file-size.py
python3 -B tests/source-file-size.py --strict
python3 -B tests/source-file-size.py --previous PREVIOUS_COMMIT
```

The first is the transitional no-regression gate; the second is final architectural qualification and fails until every executable source meets the limit. The third additionally checks that the debt ceiling did not increase. Final qualification is required before declaring the size migration completed. Do not label an intermediate source candidate a qualified release.

Priorities: common loaders, dispatchers and oversized executable sources; independent modules; executable tests, scripts and SQL. Keep the existing code working and validate each semantic split before replacing the next. The existing single requirement register owns this work.
