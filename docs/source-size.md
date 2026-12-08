# Executable source file size policy

**Mandatory maximum: 30,000 bytes (30 KB, decimal) per executable source file.** Measure exact Git blob bytes, not character count, compressed size or line count.

Scope: executable PHP (including the existing PHP bootstrap/class DAT files), Python, JavaScript/TypeScript, shell scripts, SQL execution scripts and other executable sources listed by the size checker; tests and tools are included even when stored under docs or templates. Presentation templates (including PHP view templates), CSS, documentation, translations, JSON and other declarative data, images, archives and generated inventories are exempt. Standalone scripts embedded in a template package remain executable sources. This is not a limit on user uploads, database records, scenes, datasets or runtime exports. Do not disguise executable logic as a template, documentation or data to evade the rule.

## Decomposition

Split an oversized executable into independently named, cohesive responsibilities, with a small explicit owner entry point and the existing API. Keep functions, schemas, order, grants, dependencies and behavior unless the change is separately justified. For technical libraries declare all executable companions in the owner catalogue, validate paths, and include them in health, package membership and provenance. SQL scripts must preserve dependency order and transaction semantics. Do not satisfy the rule by removing formatting/comments, encoding source, arbitrary byte chunks of executable code, or copying definitions into multiple files. Templates and documentation need not be split to meet this size rule.

## Enforcement

Measure each committed executable against the policy. Reject newly oversized files or growth of existing debt; split by responsibility without bypassing the size checker. [source-size-debt.json](source-size-debt.json) is machine-readable enforcement metadata. It is not a permanent allowance or a historical narrative. Use the existing source-size fixture.
