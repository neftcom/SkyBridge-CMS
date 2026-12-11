#!/usr/bin/env python3
"""The retired domain-specific presentations are not installable packages."""
from pathlib import Path
import json
import re
import subprocess
root = Path(__file__).resolve().parents[1]
retired = {"experts", "documents", "advantages", "gratitude", "snippets", "newstape", "jobs", "scientific", "events", "publication"}
manifest = json.loads((root / "docs/release-manifest.json").read_text())
paths = {entry["path"] for entry in manifest["files"]}
# This gate checks the clean distribution, not independently installed extensions.
shipped_modules = {"ai-chat", "avatars", "contact-inbox", "feeds", "max", "sitemap", "news-digest", "site-diagnostics", "telegram", "payments", "text-library", "astro-calculations", "astro-calendar", "astro-horary", "astro-interpretation", "astro-jyotish", "astro-natal", "astro-prashna", "veda"}
shipped_theme_roots = {"admin", "base-minimal", "veda"}
assert {p.name for p in (root / "modules").iterdir() if p.is_dir()} == shipped_modules
assert {p.name for p in (root / "data/modules").iterdir() if p.is_dir()} <= shipped_modules
assert {p.name for p in (root / "templates").iterdir() if p.is_dir()} == shipped_theme_roots
published_modules = {p.split("/")[1] for p in paths if p.startswith("modules/") and p.count("/") >= 2}
assert not published_modules.intersection(retired)
assert {p.split("/")[2] for p in paths if p.startswith("data/modules/") and p.count("/") >= 3} <= published_modules
assert {p.split("/")[1] for p in paths if p.startswith("templates/") and p.count("/") >= 2} == shipped_theme_roots
for name in retired:
    assert not any(p.startswith((f"modules/{name}/", f"data/modules/{name}/")) for p in paths), name
    assert not (root / "modules" / name).exists() and not (root / "data/modules" / name).exists(), name
defaults = json.loads((root / "system/core/module-defaults.json").read_text())
assert not any(k.split("/")[0] in retired for k in defaults)
assert not retired.intersection(json.loads(defaults["@core/module-state.dat"]))
assert {k.split("/")[0] for k in defaults} <= shipped_modules | {"@core"}
assert set(json.loads(defaults["@core/module-state.dat"])) <= shipped_modules
for path in ("data/config/bad_mail_domains.dat", "data/config/good_mail_domains.dat", "data/config/time_zones.dat",
             "data/config/emails.dat", "data/users/list.dat", "system/competencies.php",
             "system/admin-catalog.php", "system/admin-catalog-editor.php", "system/admin-catalog-records.php",
             "templates/admin/profiles.php", "templates/base-minimal/blocks/profiles.php"):
    assert path not in paths, path
# The release manifest is the last published inventory; scan the current
# source tree separately, including new files and excluding deleted packages.
paths = {p.relative_to(root).as_posix() for p in root.iterdir() if p.is_file()}
for area in ('system', 'modules', 'templates', 'vid', 'install', 'data', 'vendor'):
    paths.update(p.relative_to(root).as_posix() for p in (root / area).rglob('*') if p.is_file())
def php_tokens(source):
    script = '$out=[];foreach(token_get_all(stream_get_contents(STDIN),TOKEN_PARSE) as $t){if(is_array($t)){if(in_array($t[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT,T_OPEN_TAG],true))continue;$out[]=$t[1];}else $out[]=$t;}echo json_encode($out,JSON_THROW_ON_ERROR);'
    return json.loads(subprocess.check_output(['php','-r',script],input=source.encode('utf-8')))

def occurrences(tokens, needle):
    return sum(tokens[i:i+len(needle)]==needle for i in range(len(tokens)-len(needle)+1))

registry = (root / "system/module-registry.php").read_text()
registry_tokens=php_tokens(registry)
for name in retired:
    assert not occurrences(registry_tokens,["'"+name+"'",'=>']), name
# Four installation directions; custom types remain available through the
# generic constructor. Do not revive retired subject-specific presets.
catalog = json.loads((root / "system/core/presentation-functions.json").read_text())
assert {key:[spec["view"],spec["author_profile"]] for key,spec in catalog["presets"].items()} == {"news": ["feed",26], "forum": ["forum",20], "gallery": ["gallery",14], "blog": ["blog",23]}
assert len(catalog["presets"]) == 4
assert all(spec["view"] in catalog["collections"] and 0 <= spec["author_profile"] <= 26 for spec in catalog["presets"].values())
assert "module_views" not in catalog
# The declaration has exactly one runtime owner, rather than a second PHP list.
declaration="<?php function cms_content_presets(): array {return array_map(static fn($spec)=>$spec['view'],cms_presentation_catalog()['presets']);}"
owner = "system/core/presentation-module-functions.php"
assert occurrences(php_tokens((root / owner).read_text()),php_tokens(declaration))==1
assert occurrences(php_tokens((root / "system/core/presentation-functions.php").read_text()),
                   php_tokens("<?php require_once __DIR__.'/presentation-module-functions.php';"))==1
# Check the declaration's uniqueness across deployment-owned PHP, not just
# the former owner and one consumer; the split must not permit parallel lists.
owners = []
for path in sorted(paths):
    if not path.startswith(("system/", "modules/", "templates/", "vid/")) or Path(path).suffix not in (".php", ".dat"):
        continue
    body = (root / path).read_text(encoding="utf-8")
    if re.search(r"\bfunction\s+cms_content_presets\s*\(", body, re.I):
        tokens = [token.lower() for token in php_tokens(body)]
        owners.extend([path]*occurrences(tokens, ['function','cms_content_presets','(']))
assert owners == [owner], owners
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
for path in ("system/messaging/telegram.php", "system/messaging/max.php", "system/messaging/publication.php", "system/messaging/admin-publication.php", "modules/telegram/admin.php", "modules/max/admin.php"):
    body = (root / path).read_text(encoding="utf-8")
    assert not re.search(r"newstape/list\.dat|/publication/catalog\.php|/newstape/related\.php|sps_feed_section\('newstape'\)|sps_messenger_receipt_path|sps_max_news_send", body), path
assert "modules/news-digest/event-candidates.php" not in paths
assert "modules/telegram/client.php" not in paths and "modules/max/client.php" not in paths
for path in ("modules/max/admin.php", "modules/contact-inbox/delivery.php", "modules/contact-inbox/queue.php", "modules/news-digest/bot-connection.php", "system/core/delivery-scheduler.php", "system/core/branding.php"):
    body=(root/path).read_text(encoding="utf-8")
    assert not re.search(r"(?:modules/)?(?:telegram|max)/client\.php|modules/telegram/admin\.php|sps_tg_(?:settings|publish|auto_next|configure|resolve)\b|sps_max_content_send\b",body),path
for path in paths:
    if path.startswith("modules/news-digest/") and Path(path).suffix in (".php", ".js"):
        body=(root/path).read_text(encoding="utf-8")
        assert not re.search(r"newstape/list\.dat|/newstape/(?:related|storage)\.php|/events/record\.php|sps_digest_(?:published_news|news_rows|legacy_document_links|catalogs|catalog_html|event_candidate)",body),path
for path in sorted(paths):
    if path.startswith(("docs/", "tests/")) or Path(path).suffix not in (".php", ".dat", ".js", ".json", ".css"):
        continue
    body=(root/path).read_text(encoding="utf-8")
    assert not re.search(r"sps_site_picks\b|sps_site_write_picks\b|sps_home_hero_|sps_theme_settings_",body),path
    for area, name in re.findall(r"\b(modules|templates)/([A-Za-z0-9][A-Za-z0-9._-]*)/", body):
        assert name in (shipped_modules if area == "modules" else shipped_theme_roots), (path, area, name)
# The digest owns feed policy; the shared reader and transport own HTTPS.
# Preserve the original user-agent and verify the complete delegation chain
# after the source split, rather than expecting obsolete local cURL code.
feed_reader = (root / "modules/news-digest/feeds.php").read_text(encoding="utf-8")
feed_policy = (root / "modules/news-digest/network-policy.php").read_text(encoding="utf-8")
public_reader = (root / "system/network/public-read.php").read_text(encoding="utf-8")
transport = (root / "system/network/transport.php").read_text(encoding="utf-8")
assert occurrences(php_tokens(feed_reader),
                   php_tokens("<?php require_once __DIR__.'/network-policy.php';")) == 1
assert occurrences(php_tokens(feed_reader),
                   php_tokens("<?php return sps_digest_network_fetch($url,$manual,$resolve??static fn($host)=>gethostbynamel($host) ?: [],null,null,$budgetMs);")) == 1
assert occurrences(php_tokens(feed_policy),
                   php_tokens("<?php require_once dirname(__DIR__,2).'/system/network/transport.php';")) == 1
assert occurrences(php_tokens(feed_policy),
                   php_tokens("<?php return cms_net_public_read($url,$authorize,$budgetMs,2097152,'SkyBridge CMS feed reader','IPv4',$resolve,$attempt,$clock);")) == 1
assert occurrences(php_tokens(transport),
                   php_tokens("<?php require_once __DIR__.'/public-read.php';")) == 1
assert "cms_net_attempt(" in public_reader and "'agent'=>$agent" in public_reader
assert "'trust'=>'public-dns'" in public_reader and "curl_exec(" not in public_reader
assert "CURLOPT_USERAGENT" in transport and "curl_exec(" in transport
# Other digest sources may call the shared public reader but cannot bypass
# it with a low-level HTTP executor. The global network contract checks the
# unique cURL executor and the full set of reviewed transport adapters.
for path in sorted(paths):
    if path.startswith("modules/news-digest/") and Path(path).suffix == ".php":
        raw = (root / path).read_text(encoding="utf-8")
        assert not re.search(r"\b(?:cms_net_attempt|curl_(?:init|exec|setopt|setopt_array|multi_init|multi_exec))\s*\(", raw), path
# Feed and showcase management are no longer independently installable.
assert not occurrences(registry_tokens,["'publication'",'=>'])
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
for obsolete in ('modules/base-minimal', 'modules/base-minimal.contacts', 'modules/contact-inbox/send.php', 'modules/contact-inbox/form.php', 'templates/base-minimal/contact.php', 'templates/base-minimal/form-result.php', 'system/contact.php', 'templates/admin/components/contact-inbox-settings.php'):
    assert not (root / obsolete).exists(), obsolete

# No parallel material storage or module-local classification implementation.
for path in (
    'system/core/catalog-admin.php','system/core/catalog-metadata.php','system/core/catalogs.php',
    'system/core/material-browse.php','system/core/catalog-store.sql','system/core/catalog-metadata.sql',
    'templates/admin/catalog-classification.php','templates/admin/catalog-metadata.php','templates/admin/catalogs.php',
    'templates/admin/components/catalog-membership.php','templates/admin/components/material-definition-labels.php'):
    assert path not in paths and not (root/path).exists(), path
for path in sorted(paths):
    if path.startswith(('docs/','tests/')) or Path(path).suffix not in ('.php','.dat','.sql','.json'):
        continue
    body=(root/path).read_text(encoding='utf-8')
    assert not re.search(r'\bcms_(?:catalog_|meta_)|catalog-store\.sql|catalog-metadata\.sql|core_material_category_links\b|core_catalog_members\b',body),path
print('PASS: no parallel catalog engine or retired material API in deployment.')
