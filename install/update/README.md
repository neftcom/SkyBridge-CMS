# Temporary database update inventory

Core scripts: `core/000041.sql` and later. Module scripts: `modules/<id>/<version>.sql`, e.g. `modules/ai-chat/000004.sql`. No historical SQL below the installation baselines. `manifest.json` contains SHA-256 for each SQL member. Core `system/core/schema-contract.json` and module `module.json` retain the reviewed forward receipt digests independently of this directory. The folder package carries these files only in its temporary archive. The agent extracts them into the private staging tree and removes them after acceptance. No executable PHP belongs here.

Source path: `install/update/`. The package writer maps the reviewed members to the existing signed `update/` payload namespace; it is extracted privately by the released updater and is never permanent web-root code.
