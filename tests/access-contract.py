#!/usr/bin/env python3
"""The trusted module contract exposes permission checks, not role management."""
import hashlib
import json
import re
from pathlib import Path
root = Path(__file__).resolve().parents[1]
fields = {"account_tab", "id", "api", "version", "schema_version", "schema_base", "schema_steps", "schema_equivalent", "database_candidates", "storage", "requires", "permissions", "public_permissions",
          "title", "description", "group", "purpose", "function_actions", "function_settings", "setup_localized_fields", "settings", "admin", "block", "views", "writes", "uses", "core_blocks", "capabilities", "api_operations", "data_requests", "event_subscriptions", "provides_operations", "public_routes", "package_files", "feed_formats", "template_files", "delivery_provider", "profile_sections", "ui_surfaces", "intake_provider", "diagnostic_exports", "admin_download"}
protected = re.compile(r"\b(?:core_user_sessions|core_native_(?:device_requests|grants|refresh_spent)|cms_native_(?:device_[a-z_]+|grant_lookup|account_grants|account_revoke_inside|refresh_inside|revoke_token_inside)|cms_session_revoke|core_account_challenges|cms_account_challenge_(?:issue_inside|lookup_inside|revoke_inside|expire_inside|deliver|active|binding|bound)|core_account_individual(?:_permissions|_scopes)?|core_roles|core_named_roles|core_named_role_permissions|core_named_role_assignments|cms_access_named_relation_delta_inside|core_groups|core_group_records|core_group_memberships|cms_group_record_[a-z_]+|cms_site_membership_delta_inside|cms_project_member_(?:revision|inviter_revoke)_inside|core_role_permissions|core_group_roles|core_account_roles|core_account_groups|core_site_owner|core_content_(?:access|roles|role_templates|account_roles|group_roles)|core_placement_(?:access|roles|account_roles|group_roles)|core_site_instances|core_scheduled_operations|core_calculation_items|cms_compute_(?:client_config|receiver_config|environment|client_snapshot|receive|send|http_serve)|cms_calculation_(?:execution_scope|budget_\w+|payload_\w+|purged|run_claim|submit_inside|export_inside|authorize_run|status|results|run|catalogue)|cms_scheduler_snapshot_calculations_inside|cms_scheduler_reserve_inside|core_operation_events|cms_scheduler_run_claim|cms_core_event_append|cms_site_section_register_instance_inside|cms_site_builder_add_instance_inside|cms_content_access_admin_save|cms_access_editor_write_inside|cms_access_relation_(?:replace_inside|replace_many_inside|delta|map|values|spec|definition|keys)|core_workspace_grants|cms_access_workspace_(?:grants_replace_inside|account_revoke_inside|grant_row)|cms_workspace_policy_store_inside|cms_access_roles_with_permissions|cms_access_project_role_impact|cms_file_record_[a-z_]+|cms_workspace_copy_inside|cms_access_(?:group_catalog|role_catalog|project_role_catalog|project_grant_map|principal_labels?|principal_match_sql|memberships_sql)|core_project_(?:groups|members|roles|member_roles|role_permissions|permissions|grant_candidates|owner_offers)|CmsMembershipStore\s*::\s*coreProject|cms_content_manage_action_inside|cms_content_manage_type_rules_inside|cms_content_manage_placement_inside|cms_access_(?:assign|delete|role_save|group_save|public_features_save|individual_admin|individual_mode_inside)|cms_owner_create_inside)\b", re.I)
for path in (root / "modules").rglob("*"):
    if not path.is_file():
        continue
    if path.name == "module.json":
        manifest = json.loads(path.read_text(encoding="utf-8"))
        bindings = manifest.get("function_actions", {})
        slots = manifest.get("capabilities", {}).get("presentation", {}).get("functions")
        if slots is None:
            catalog = json.loads((root / "system/core/presentation-functions.json").read_text())
            slots = catalog["module_blocks"].get(manifest["id"], [None, None, {}])[2]
        assert isinstance(bindings, dict) and all(re.fullmatch(r"[a-z][a-z0-9_-]*", act) and slot in slots
                                                  for act, slot in bindings.items()), path
        if "function_settings" in manifest:
            settings = manifest["function_settings"]
            assert isinstance(settings, dict) and settings and all(
                re.fullmatch(r"[a-z][a-z0-9_]*", field) and field not in {"title", "display_variant", "pagination_variant"}
                and isinstance(required, list) and required and all(isinstance(slot, str) and slot in slots for slot in required)
                and len(set(required)) == len(required) for field, required in settings.items()), path
        # Localized setup metadata is not an access grant. Mirror the
        # reviewed manifest constraints, not a blanket field exemption.
        if "setup_localized_fields" in manifest:
            localized = manifest["setup_localized_fields"]
            assert manifest.get("block") is True and isinstance(localized, dict) and localized, path
            assert all(re.fullmatch(r"[a-z][a-z0-9_]*", key) and key in manifest.get("function_settings", {})
                       and kind in ("text", "keyed_labels") for key, kind in localized.items()), path
        # A reviewed physical schema candidate is metadata, not a grant or an
        # installation permit. Mirror the core's strict PostgreSQL contract.
        if "database_candidates" in manifest:
            candidates = manifest["database_candidates"]
            assert manifest.get("storage") == "sql" and isinstance(candidates, dict) and set(candidates) == {"postgresql"}, path
            pg = candidates["postgresql"]
            assert isinstance(pg, dict) and set(pg) == {"schema_version", "logical_git_blob_sha1", "tables"}, path
            assert type(pg["schema_version"]) is int and pg["schema_version"] == manifest["schema_version"], path
            assert isinstance(pg["logical_git_blob_sha1"], str) and re.fullmatch(r"[a-f0-9]{40}", pg["logical_git_blob_sha1"]), path
            assert "schema-postgresql.sql" in manifest.get("package_files", []) and (path.parent / "schema-postgresql.sql").is_file(), path
            prefix = "mod_" + manifest["id"].replace(".", "_").replace("-", "_") + "__"
            tables = pg["tables"]
            assert isinstance(tables, list) and tables and all(
                isinstance(name, str) and len(prefix) < len(name) <= 63
                and re.fullmatch(r"[a-z][a-z0-9_]*", name) and name.startswith(prefix)
                for name in tables), path
            assert len(set(tables)) == len(tables), path
            logical = path.parent / ("schema.sql" if manifest.get("schema_base", 1) == manifest["schema_version"] else "schema-current.sql")
            raw = logical.read_bytes()
            assert pg["logical_git_blob_sha1"] == hashlib.sha1(f"blob {len(raw)}\0".encode()+raw).hexdigest(), path
            physical = (path.parent / "schema-postgresql.sql").read_text(encoding="utf-8")
            assert sorted(re.findall(r"^CREATE TABLE ([a-z][a-z0-9_]*)\s*\(", physical, re.M)) == sorted(tables), path
        public = manifest.get("public_permissions", [])
        assert isinstance(public, list) and len(public) == len(set(public)) and set(public) <= set(manifest.get("permissions", [])), path
        assert set(manifest) <= fields, f"Unauthorized manifest fields: {path}"
        # The current module contract includes the consolidated schema base and
        # exact historical receipt hashes. These are not authorization grants.
        if "schema_base" in manifest:
            assert type(manifest["schema_base"]) is int and 1 <= manifest["schema_base"] <= manifest["schema_version"], path
        if "schema_equivalent" in manifest:
            assert isinstance(manifest["schema_equivalent"], list) and all(isinstance(v, str) and re.fullmatch(r"[a-f0-9]{64}", v) for v in manifest["schema_equivalent"]), path
        assert re.fullmatch(r"(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)(?:-[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?", manifest["version"]), f"Invalid package version: {path}"
        assert manifest.get("storage") != "core" and manifest["id"] not in {"file_manager", "site-editor", "content-blocks", "diagnostics"}, f"Unauthorized core storage: {path}"
        assert set(manifest.get("capabilities", {})) <= {"search", "public_addresses", "media", "backup", "ai", "presentation"}, f"Unauthorized capability: {path}"
    elif path.suffix in {".php", ".dat", ".sql"}:
        raw = path.read_text(encoding="utf-8")
        # Sole first-party typed FK, approved by the module migration plan.
        # Do not exempt any other reference to the shared ACL tables.
        if path.relative_to(root).as_posix() in ('modules/ai-chat/schema.sql','modules/ai-chat/schema-postgresql.sql'):
            fk = 'REFERENCES core_group_records(chat_group_id,chat_private) ON DELETE CASCADE'
            assert raw.count(fk) == 1
            raw = raw.replace(fk, 'REFERENCES approved_chat_scope', 1)
        match = protected.search(raw)
        assert match is None, f"Module crosses core access boundary: {path}: {match.group(0) if match else ''}"
print("PASS: module access contract source audit.")
