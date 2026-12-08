# Veda observation workspace

The Veda observation workspace opens on the public-facing site route, not
the administration controller. The owner or explicitly authorized account
uses the shared typed observer track, geometry and renderer. The owner
may additionally use the approved geographical catalogue and private DEM
preview; ordinary accounts do not inherit that grant. HTTPS, CSRF,
module activation and compatible technical services remain required.
The device location is requested through the browser permission API and
never inferred from IP. No observation is stored by preview.

## Spatial and temporal model

The Earth pane uses WGS84 ECEF coordinates and the local pane uses ENU
coordinates. Both use the same observation point, UTC interval, stable
object identities and physical samples. A reviewed installed horizon dataset
may also provide a bounded regional DEM mesh, with a 1000-face limit and
explicit coverage, stride, face count and data digest. Missing cells are not
fabricated. A rejected surface does not invalidate independent horizon data.
The mesh is a bounded server-selected window, not a camera-driven LOD system.
For the site owner, catalogue selection checks display permission, expiry,
the reviewed terrain-height dataset, and coverage at the observer. It
requires an ellipsoidal WGS84 DTM, and can resolve observer height from the
surface plus an explicit above-ground offset. The same source supplies
the terrain horizon, the surface and a sampled solar-centre transition
scan. Daylight duration is an estimate over the selected UTC interval;
unknown intervals are not counted as darkness. The vertical section
through the observer uses two opposing sampled radial profiles and the
same WGS84 frame; missing rows split its 3D path. The current solar
direction also drives display-only Three.js mesh shadows. These shadows
are a rendering approximation, not the native cell-level scientific
shadow computation or a certified continuous shadow boundary.

The common Astronomy and Position services generate the equator and
ecliptic of date and twelve tropical longitude boundaries at the initial
UTC epoch. These reference objects retain their reference time during
playback. They do not assert sidereal ayanamsha, house cusps or aspect chords.
Reference and surface selection is linked between spatial panes without
inventing a chart sample or an AI grant.

## Display and interaction

The observer form offers only reviewed display-enabled geographic sources.
The server uses the exact selected catalogue revision, verified staged map
bytes and the same observer coordinates. The separate SVG map retains
attribution, license, source digest and coverage. It is not a globe texture
or camera-driven imagery pyramid. Missing, stale, revoked or corrupt map
data does not disable independent sky calculations.

The workspace provides the linked time cursor, local and Earth-fixed views,
altitude chart and samples, reviewed terrain profiles, selection and camera
reset. Cesium uses the pinned widget and local assets, Three.js uses its
local scene, ECharts uses a registered language object. Native controls
not used by the adapter are not activated. The deterministic two-dimensional
fallback remains available when renderer admission fails.

## Vendor and language requirements

Keep original vendor packages immutable, retain their licenses and exact
digests, and use documented public APIs and isolated adapters. The
deterministic Cesium CSP derivative is tied to exact upstream bytes;
version-dependent camera behavior requires a regression test. The browser
asset staging tool verifies source receipts before staging and publishes
its completed asset directory atomically. No CDN, unrestricted upload,
or automatic execution of downloaded packages.

CMS labels and native library language resources remain separate.
See [Veda integration](veda-integration.md), [vendor localization](vendor-localization.md),
[setup](veda/setup.md) and [common visualizer](visualizer.md).
