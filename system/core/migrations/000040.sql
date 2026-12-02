-- SQL-OPT-08: restore the narrow index for module-only placement scans.
-- Keep published migration 39 byte-for-byte; deployed receipts bind its SHA-256.
CREATE INDEX core_page_blocks_module ON core_page_blocks(module_id);
