# Published SkyBridge CMS packages

The authoritative published core offer is [channel.json](channel.json), its Ed25519 signature and the matching [SHA256SUMS](SHA256SUMS). The currently published package is [SkyBridge-CMS-0.1b.24-dev.2026120310-folder.zip](SkyBridge-CMS-0.1b.24-dev.2026120310-folder.zip). This package is independent of the development source version and schema described in [docs](../docs/README.md). Do not apply a different development generation over an existing incompatible database. Follow the [protected update contract](../docs/update-agent.md) and [version policy](../docs/versioning.md).

## Independent packages

`vendor/` in the repository root stores the original unpacked vendor libraries. `downloads/vendor/` contains only installation ZIPs and their catalogue; it is not a library source directory.

`modules/manifest.json` and `vendor/manifest.json` are separate format 1 catalogues (`kind` and `packages`). Each entry declares `id`, `title`, `description`, `purpose`, `version`, `core_api`, `file`, `bytes`, `sha256` and, for vendor packages, `upstream_version` and `license`. Archive names are `<id>-<version>.zip`; the vendor archive includes the original library and its adapter. Publish only verified actual archives and licenses. Catalogue metadata is discovery, not installation authorization; retain independent digest pins and review. Publishing a module or vendor package does not modify the signed core channel.

## Development candidate

[Build 20261210006](SkyBridge-CMS-0.2a.3-dev.20261210006-folder.zip), [SHA-256](SkyBridge-CMS-20261210006-folder.sha256) and [candidate.json](candidate.json) are a qualified, unsigned folder-update candidate for schema 69, built from exact source commit 74146b2519994ff4e37a7a5adb9e704c7fbf9db2. Only the current intermediate archive and the historical signed 0.1 release are retained in this directory. The older intermediate archives and offers remain accessible at their immutable [Git history snapshot](https://github.com/neftcom/SkyBridge-CMS/tree/831526e57d0a10e3aa4b4b0d094e4e6ef90f9d44/downloads); the [candidate history](../docs/candidate-history.md) records exact rollback pins. Reproduction of the current archive uses its qualified source commit, not a reconstruction from the current downloads directory. The signed channel is unchanged. Independent operator approval, exact baseline checks and restaging browser assets are required; this is not an authorized automatic update.

## Central update catalogue

The administration update centre also reads `blocks/manifest.json` and `templates/manifest.json`. These catalogues start empty until independently reviewed packages exist. Discovery metadata never grants installation authority. See [the update centre contract](../docs/admin-updates.md).

## Typed signed offers

After qualification, an authorized publisher can prepare individually signed `release.<build>.json` offers for the existing ZIP format, then prepare and sign `catalog.json` and `catalog.json.sig` in this same directory. The enrolled updater chooses the maximum compatible signed build rather than guessing package names. See [the protected update contract](../docs/update-agent.md#signed-downloads-catalog). The current historical signed channel is unchanged; unsigned development candidates are not entered into the signed catalog.
