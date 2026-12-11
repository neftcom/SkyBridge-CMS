# SkyBridge CMS

An open, subject-neutral PHP platform with shared data, access, files, search,
constructor, editor, visualizer, calculations, scheduling, backup, diagnostics
and AI services. A site selects autonomous modules and presentation templates.
Veda is an optional thematic composition of the same CMS, not a fork.

- [Technical documentation](docs/README.md) · [Руководства на русском](docs/ru/README.md)
- [Unified API](docs/core-api-reference.md)
- [Modules and their APIs](docs/modules-reference.md)
- [Presentation blocks and template requirements](docs/presentation-reference.md)
- [Veda, astrology and the observer workspace](docs/veda/README.md)
- [Vendor localization](docs/vendor-localization.md)
- [Application identity](VERSION)

The neutral template requires no thematic modules, external renderer or AI
provider. PHP 8.4 and SQLite 3.54.1+ are the supported installation baseline.
The CLI and HTTPS installer can initialize a reviewed, empty PostgreSQL 16+ database
with schema 70, the website owner, settings, pages and navigation. An initialized site can serve public and owner
requests through the restricted PostgreSQL login configured on its web worker. [Database setup](docs/database-scaling.md#fresh-postgresql-schema)
Third-party integrations are optional and require explicit configuration,
reviewed packages and access grants.

Own independently developed source: [MIT](LICENSE-MIT.txt).
Preserve [third-party and provenance notices](NOTICE.md).
