# Archived development candidates

Only the signed historical 0.1 package and the current intermediate 0.2 candidate are retained as installation archives in `downloads/`. Older unsigned development candidates are retained in immutable Git history, not advertised as current updates. This is not a trusted signed update channel.

The exact [pre-cleanup publication snapshot](https://github.com/neftcom/SkyBridge-CMS/tree/831526e57d0a10e3aa4b4b0d094e4e6ef90f9d44/downloads) retains all the following bytes. For a reviewed local rollback or baseline, fetch the exact archived file and verify its SHA-256; still require the installed VERSION and code inventory to match. Do not select an arbitrary older build based on the filename.

| Build | Archived folder | Bytes | SHA-256 |
|---|---|---:|---|
| 20261209005 | [ZIP](https://github.com/neftcom/SkyBridge-CMS/blob/831526e57d0a10e3aa4b4b0d094e4e6ef90f9d44/downloads/SkyBridge-CMS-0.2a.3-dev.20261209005-folder.zip) | 2771046 | `575a3a945335d9882ef124264a9be689d713e6eaf6be24a4aab551c00563e224` |
| 20261209019 | [ZIP](https://github.com/neftcom/SkyBridge-CMS/blob/831526e57d0a10e3aa4b4b0d094e4e6ef90f9d44/downloads/SkyBridge-CMS-0.2a.3-dev.20261209019-folder.zip) | 2867848 | `5fcd8cf8a7e6840d664e9dd810fd2ed56aa5e884844095d73ed66c3289c9de39` |
| 20261209043 | [ZIP](https://github.com/neftcom/SkyBridge-CMS/blob/831526e57d0a10e3aa4b4b0d094e4e6ef90f9d44/downloads/SkyBridge-CMS-0.2a.3-dev.20261209043-folder.zip) | 2983782 | `7d8a03134d832e703c9ce5620c4fd6b72b4d498229e652b89f463b850d3e4beb` |

The [qualified source of build 20261210006](https://github.com/neftcom/SkyBridge-CMS/tree/74146b2519994ff4e37a7a5adb9e704c7fbf9db2) retains the exact 20261209043 offer used by the reproducible folder builder. A clean checkout of that source can rebuild the archive without restoring any obsolete archive to the current branch. Existing host-side backups and locally prepared exact baseline folders are unaffected by repository cleanup.
