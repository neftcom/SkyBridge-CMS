# SkyBridge CMS

The current independently developed project source is licensed under MIT; see [LICENSE-MIT.txt](LICENSE-MIT.txt).

The project originated from My Engine CMS and extensions of an earlier website. Imported versions and their original license terms remain in Git. The technical source-provenance and replacement audit is in [docs/license-audit.json](docs/license-audit.json). The earlier My Engine agreement is not the license of the current independent distribution. This does not relicense historical versions or third-party code and is not a legal determination of rights.

Optional third-party editors and other external packages retain their own licenses and notices. They are not bundled in the base distribution.

## Optional Veda composition

The independently authored Veda modules, traditional calculation library and theme are part of the MIT-licensed current project source. Optional visualization vendor packages are separately licensed: CesiumJS and Apache ECharts under Apache-2.0; three.js under MIT. Keep their original upstream license and notice files and dependency attributions; see [Veda integration](docs/veda-integration.md). Source publication is not runtime admission or a license grant for separate datasets, translations or imported works.

## Local geographic overview

The optional Veda globe includes a generalized land and graticule layer derived from public-domain Natural Earth 1:110m land v5.1.2. See [dataset provenance and reproduction](docs/veda/data/README.md). No Cesium ion service or imagery is used. The runtime keeps library and dataset credits in plain text outside the 3D canvas.

Global land elevation and cartographic shading are derived from the GEBCO Compilation Group (2025) GEBCO 2025 Grid, distributed by GMT at 10 arc-minute spacing. The distributed land-only grid is a modified product. GEBCO data are in the public domain and unsuitable for navigation. [Source and processing](docs/veda/data/README.md#global-land-relief).
