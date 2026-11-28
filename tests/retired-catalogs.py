#!/usr/bin/env python3
"""The retired domain-specific presentations are not installable packages."""
from pathlib import Path
import json
import re
root = Path(__file__).resolve().parents[1]
retired = {"experts", "documents", "advantages", "gratitude", "snippets", "sps-expert", "newstape", "jobs", "scientific", "events", "publication"}
manifest = json.loads((root / "docs/release-manifest.json").read_text())
paths = {entry["path"] for entry in manifest["files"]}
for name in retired:
    assert not any(p.startswith((f"modules/{name}/", f"data/modules/{name}/")) for p in paths), name
    assert not (root / "modules" / name).exists() and not (root / "data/modules" / name).exists(), name
defaults = json.loads((root / "system/core/module-defaults.json").read_text())
assert not any(k.split("/")[0] in retired for k in defaults)
assert not retired.intersection(json.loads(defaults["@core/module-state.dat"]))
for path in ("data/config/bad_mail_domains.dat", "data/config/good_mail_domains.dat", "data/config/time_zones.dat",
             "data/config/emails.dat", "data/users/list.dat", "system/competencies.php",
             "system/admin-catalog.php", "system/admin-catalog-editor.php", "system/admin-catalog-records.php",
             "modules/sps-expert/section-seeds.php", "templates/admin/profiles.php", "templates/base-minimal/blocks/profiles.php"):
    assert path not in paths, path
registry = (root / "system/module-registry.php").read_text()
for name in retired:
    assert not re.search(r"(?m)^\s*'" + name + r"'\s*=>", registry), name
# Preset definitions survive, unlike physical modules and data records.
constructor = (root / "system/core/content-presets.php").read_text()
for key in ("profiles", "documents", "advantages", "reviews", "events", "projects", "scientific", "news"):
    assert "'" + key + "'=>" in constructor, key
# The removed fragment catalog must not reappear through a global or old source.
for path in sorted(paths):
    if path.startswith(("docs/", "tests/")) or Path(path).suffix not in (".php", ".dat", ".js", ".json"):
        continue
    body = (root / path).read_text(encoding="utf-8")
    assert not re.search(r"\$Snippet\b|sps_snippet_|sps_site_resource_link\b|modules/snippets/|snippets/snippets\.dat", body), path
assert "content-blocks" in registry and "'@content'" in (root / "system/core/blocks.php").read_text()
for path in ("modules/news-digest/source-catalog.php", "modules/news-digest/model.php",
             "modules/news-digest/actions.php", "modules/news-digest/search-policy.php"):
    body = (root / path).read_text(encoding="utf-8")
    assert not re.search(r"sps_digest_(?:upgrade_sources|added_sources)|source_catalog_revision|normative-engineering|геомехан\*", body), path
# Outbound services must not reopen the retired publication source or old receipt format.
for path in ("modules/telegram/client.php", "modules/telegram/admin.php", "modules/max/client.php"):
    body = (root / path).read_text(encoding="utf-8")
    assert not re.search(r"newstape/list\.dat|/publication/catalog\.php|/newstape/related\.php|sps_feed_section\('newstape'\)|sps_messenger_receipt_path|sps_max_news_send", body), path
assert "modules/news-digest/event-candidates.php" not in paths
for path in paths:
    if path.startswith("modules/news-digest/") and Path(path).suffix in (".php", ".js"):
        body=(root/path).read_text(encoding="utf-8")
        assert not re.search(r"newstape/list\.dat|/newstape/(?:related|storage)\.php|/events/record\.php|sps_digest_(?:published_news|news_rows|legacy_document_links|catalogs|catalog_html|event_candidate)",body),path
for path in sorted(paths):
    if path.startswith(("docs/", "tests/")) or Path(path).suffix not in (".php", ".dat", ".js", ".json", ".css"):
        continue
    body=(root/path).read_text(encoding="utf-8")
    assert not re.search(r"modules/sps-expert/|templates/sps-expert/|sps-expert\.contacts|sps_site_picks\b|sps_site_write_picks\b|sps_home_hero_|sps_theme_settings_",body),path
# Feed and showcase management are no longer independently installable.
assert not re.search(r"(?m)^\s*'publication'\s*=>",registry)
assert "modules/publication/module.json" not in paths
assert not any(p.startswith("data/modules/publication/") for p in paths)
for path in ("modules/publication/feeds.php", "modules/publication/serve.php",
             "modules/publication/output-settings.php", "modules/publication/output-admin.php"):
    assert path not in paths and not (root/path).exists(), path
for path in sorted(paths):
    if path.startswith(("docs/", "tests/")) or Path(path).suffix not in (".php", ".dat", ".js", ".json"):
        continue
    body=(root/path).read_text(encoding="utf-8")
    assert not re.search(r"sps_publication_(?:feed_(?:route|path|available|links|source|validate|pages|text|records)|footer_links|output|showcase|admin_feed)|sps_module_feed_config\b|modules/publication/serve\.php",body),path
assert "publication/serve" not in (root/".htaccess").read_text()

# No executable or asset references to a retired package or old editor services.
old = re.compile(r"modules/(?:newstape|jobs|scientific|events|publication)/|sps_(?:event_record_|event_history_|editor_publication_revision|admin_row_|admin_content_(?:read|write|actions)|article_save_row|history_publication_relinks|content_trash_|publication_relink_url)|(?:admin-content|admin-row-mutations|admin-module-settings|module-settings|content-visibility|content-trash)\.php")
for path in sorted(paths):
    if path.startswith(("docs/", "tests/")) or Path(path).suffix not in (".php", ".dat", ".js", ".json", ".css", ".html"):
        continue
    body = (root / path).read_text(encoding="utf-8")
    assert not old.search(body), (path, old.search(body).group(0) if old.search(body) else "")
assert "newstape/search" not in (root / ".htaccess").read_text()
assert "'event'" not in (root / "system/core/module-store.sql").read_text()

for path in sorted(paths):
    if path.startswith(("docs/", "tests/")) or Path(path).suffix not in (".php", ".dat", ".js", ".json"):
        continue
    body = (root / path).read_text(encoding="utf-8")
    assert not re.search(r"newstape/media-aliases|sps_media_alias_target|sps_news_upload_|news-names\.php|media-aliases\.php", body), path

print("PASS: physical legacy retirement and executable reference audit.")

# Contact is a constructor placement and a delivery service, not a theme.
for obsolete in ('modules/base-minimal.contacts', 'modules/contact-inbox/send.php', 'modules/contact-inbox/form.php', 'templates/base-minimal/contact.php', 'templates/base-minimal/form-result.php', 'system/contact.php'):
    assert not (root / obsolete).exists(), obsolete
