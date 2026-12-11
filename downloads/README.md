# SkyBridge CMS downloads

This directory contains the release and component catalogues. The public verification keys remain available for release verification. See the [package history](../docs/candidate-history.md) and [test-site instructions](../docs/veda/test-installation.md).

## Independent packages

`vendor/` in the repository root stores the original unpacked vendor libraries. `downloads/vendor/` contains only installation ZIPs and their catalogue; it is not a library source directory.

`modules/manifest.json` and `vendor/manifest.json` are separate format 1 catalogues (`kind` and `packages`). Each entry declares `id`, `title`, `description`, `purpose`, `version`, `core_api`, `file`, `bytes`, `sha256` and, for vendor packages, `upstream_version` and `license`. Archive names are `<id>-<version>.zip`; the vendor archive includes the original library and its adapter. Publish only verified actual archives and licenses. Catalogue metadata is discovery, not installation authorization; retain independent digest pins and review. Publishing a module or vendor package does not modify the signed core channel.

## Development candidate

No core installation or update archive is currently published here.

## Central update catalogue

The administration update centre also reads `blocks/manifest.json` and `templates/manifest.json`. These catalogues start empty until independently reviewed packages exist. Discovery metadata never grants installation authority. See [the update centre contract](../docs/admin-updates.md).

## Typed signed offers

After qualification, an authorized publisher can prepare individually signed `release.<build>.json` offers for the existing ZIP format, then prepare and sign `catalog.json` and `catalog.json.sig` in this same directory. The enrolled updater chooses the maximum compatible signed build rather than guessing package names. See [the protected update contract](../docs/update-agent.md#signed-downloads-catalog).
