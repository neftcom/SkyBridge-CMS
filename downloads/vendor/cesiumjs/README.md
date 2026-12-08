# CesiumJS 1.148.1 — offline source package

This is the original selected upstream CesiumJS distribution retained without
modification. The `parts/` transport files encode the original 305 members
in canonical Base64; the 6,109,197-byte browser bundle is split solely for
repository transport. See [LICENSE.md](LICENSE.md) for the original Apache
2.0 and third-party notices. Original file identities and acquisition
provenance are pinned in [vendor-git-lock.json](../../../docs/veda/vendor-git-lock.json).

From the CMS checkout:

```sh
python3 docs/tools/import-veda-vendors.py --check
python3 docs/tools/import-veda-vendors.py --output /path/to/verified-vendors
```

All original member bytes are restored in a separate directory, with original
licenses, package metadata and SHA-256 receipts. The transport is excluded
from the neutral installation package. No source download from another
repository or external service is needed. This is source preservation, not
automatic installation or runtime admission.
