# SkyBridge CMS

An open, subject-neutral PHP platform with shared data, access, files, search,
constructor, editor, visualizer, calculations, scheduling, backup, diagnostics
and AI services. A site selects autonomous modules and presentation templates.
Veda is an optional thematic composition of the same CMS, not a fork.

- [Technical documentation](docs/README.md)
- [Unified API](docs/core-api-reference.md)
- [Modules and their APIs](docs/modules-reference.md)
- [Presentation blocks and template requirements](docs/presentation-reference.md)
- [Veda](docs/veda-integration.md)
- [Vendor localization](docs/vendor-localization.md)
- [Application identity](VERSION)

The neutral template requires no thematic modules, external renderer or AI
provider. PHP 8.4 and SQLite 3.54.1+ are the supported installation baseline.
The CLI can prepare and verify a fresh PostgreSQL 16+ schema. Full site setup
on PostgreSQL is still in development. [Database setup](docs/database-scaling.md#fresh-postgresql-schema)
Third-party integrations are optional and require explicit configuration,
reviewed packages and access grants.

Own independently developed source: [MIT](LICENSE-MIT.txt).
Preserve [third-party and provenance notices](NOTICE.md).
