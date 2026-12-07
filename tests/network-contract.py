#!/usr/bin/env python3
"""One PHP cURL executor; only reviewed adapters construct internal policies."""
import re
from pathlib import Path
root = Path(__file__).resolve().parents[1]
transport = 'system/network/transport.php'
adapters = {
    'system/ai/client.php', 'system/bot-network.php',
    'modules/sitemap/providers.php',
    'system/admin-release.php', 'system/core/diagnostics/advisories.php', 'system/core/diagnostics/http.php',
    'system/core/diagnostics/browser-worker.php', 'system/network/public-read.php',
}
found = set()
count = 0
paths = list(root.glob('*.php'))
for folder in ('system', 'modules', 'vid', 'templates', 'install'):
    paths.extend(p for p in (root / folder).rglob('*') if p.is_file() and p.suffix in ('.php', '.dat'))
for path in paths:
    rel = path.relative_to(root).as_posix()
    raw = path.read_text(encoding='utf-8')
    if re.search(r'\bcurl_(?:init|exec|setopt|setopt_array|multi_init|multi_exec)\s*\(', raw):
        assert rel == transport, ('Direct network transport', rel)
        count += len(re.findall(r'\bcurl_init\s*\(', raw))
    if re.search(r'\bcms_net_attempt\s*\(', raw) and rel != transport:
        assert rel in adapters, ('Unreviewed network adapter', rel)
        found.add(rel)
    assert not re.search(r'\b(?:cms_ai_public_addresses|sps_digest_public_ip)\s*\(', raw), rel
assert count == 1 and found == adapters, (count, found)
assert 'cms_net_public_read(' in (root / 'modules/news-digest/network-policy.php').read_text(encoding='utf-8')
print(f'PASS: {count} PHP cURL executor and {len(found)} reviewed adapters; no retired DNS implementations.')
