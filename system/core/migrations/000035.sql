-- Visibility is a property of the common group tree, not a second catalog engine.
ALTER TABLE core_content_sets ADD COLUMN public INTEGER NOT NULL DEFAULT 1 CHECK(public IN (0,1));
ALTER TABLE core_content_types ADD COLUMN catalog_required INTEGER NOT NULL DEFAULT 0 CHECK(catalog_required IN (0,1));
