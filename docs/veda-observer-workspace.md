# Veda observation workspace

The Veda observation workspace opens on the public-facing site route, not
the administration controller. The common feature policy separately
authorizes the 3D view, astronomical calculations and astrological
calculation layers for guests and eligible accounts. The owner may
additionally use the approved geographical catalogue and private DEM
preview; public feature grants do not inherit that authority. HTTPS, CSRF,
module activation and compatible technical services remain required.
The device location is requested through the browser permission API and
never inferred from IP. No observation is stored by preview.

## Spatial and temporal model

The single native 3D scene uses WGS84 ECEF coordinates. The numerical
ENU frame describes the same observation point, UTC interval, stable
object identities and physical samples for local analysis; it has no
separate production renderer or sky view. A reviewed installed horizon dataset
may also provide a bounded regional DEM mesh, with a 1000-face limit and
explicit coverage, stride, face count and data digest. Missing cells are not
fabricated. A rejected surface does not invalidate independent horizon data.
The display mesh is a bounded server-selected viewport with automatic native stride selection. Ground-lattice zoom and pan gestures submit the next authorized view. The explicit 3D-to-viewport command derives a conservative native lattice rectangle from rendered faces whose bounding spheres intersect the unified camera frustum. It submits one guarded request for native detail, not a new physical calculation input.
For the site owner, catalogue selection checks display permission, expiry,
the reviewed terrain-height dataset, and actual height samples at the
centre and all requested radial stations. The selected source maximizes
complete angular rays, then measured sample count, then finer nominal
angular grid spacing, with catalogue ID as the deterministic final tie.
Spacing is not a claim about vertical accuracy. If the best centre source is incomplete, compatible neighbouring reviewed DEMs can be assembled on its native lattice through the existing Position footprint planner and mosaic operations. The aligned windows are accepted only if the measured radial coverage improves. The adapter does not mix different models, vertical datums or off-lattice resolutions. Conflicting shared nodes reject the join; missing samples remain unknown. The regional attempt is bounded to 16 windows, 131072 selected nodes and 8 MiB of unique reviewed source envelopes. A single-source fallback remains when the regional attempt is unavailable or cannot improve coverage. It requires a reviewed
ellipsoidal WGS84 DTM, and can resolve observer height from the surface
plus an explicit above-ground offset. The coverage plan lists missing
WGS84 stations and reasons and binds the catalogue and selected source
identity by digest. It does not publish raw terrain or request external
data. The same read-only plan is available to the operator via
`geodata-catalog.php plan-observer OBSERVER_JSON`. The same selected source or assembled region supplies
the terrain horizon, the surface and a sampled solar-centre transition
scan. The common API preserves the exact full-resolution horizon and
section even when the display viewport changes. The region receipt binds
the catalogue, contributing source digests and each native mosaic window. Daylight duration is an estimate over the selected UTC interval;
unknown intervals are not counted as darkness. The vertical section
through the observer uses two opposing sampled radial profiles and the
same WGS84 frame; missing rows split its 3D path. The current solar
direction also drives display-only mesh lighting and shadows in the same Cesium scene. These shadows
are a rendering approximation, not the native cell-level scientific
shadow computation or a certified continuous shadow boundary.

The common Astronomy and Position services generate the equator and
ecliptic of date and twelve tropical longitude boundaries at the initial
UTC epoch. These reference objects retain their reference time during
playback. They do not assert sidereal ayanamsha, house cusps or aspect chords.
Reference and surface selection is linked between the visible scene and
numerical frames without inventing a chart sample or an AI grant.

## Display and interaction

The site opens the sky at `/?veda_tool=astrology`. Positioning and manual entry use the same workspace. In the Veda template the default public feature grants cover `view_3d`, `calculate_sky` and `calculate_astrology`. The owner manages grants through CMS access settings. See [component and placement permissions](veda-integration.md#output-blocks).

| Control | Effect |
|---|---|
| Layers and Astrology menus, upper left | Toggle the Earth, grid, bodies, or available thematic overlays. Open an enabled method with the observation context. |
| View selectors, left | Switch between the sphere, analytical planes and available terrain views. Each view has its own result tabs below the field. |
| Settings, upper right | Set observation inputs and time display. Calculations and sample identities use UTC. Local labels use the selected observer time zone or the device time zone. |
| Position and scale, bottom | Centre on the observer or adjust the current view. The camera height affects framing. The physical observer height is a calculation input. |

The default spatial view uses one Earth-fixed Cesium canvas. Linked charts use ECharts. Three.js is available for the isolated comparison fixture. If WebGL or the approved assets are unavailable, a two-dimensional view remains available. The [overview coastline](veda/data/README.md) provides geographic context at world scale. A separately reviewed map retains its own attribution and coverage.

The local orientation rings follow the observer marker. Their inner band uses the camera projection of local cardinal directions and the current astronomical sample. The thematic band uses the selected zodiac when authorized and available. Hiding a layer or changing zoom updates its presentation. Changing place, physical height or calculation time can require a new observation.

## Terrain views and camera movement

The ground plan, vertical section, gradients and solar frames share a reviewed native terrain lattice. A display mesh can use a coarser stride within the face budget. Numerical profiles, gradients and shadows use the admitted source nodes. A missing elevation or solar sample leaves a gap.

A pan, zoom or settled camera gesture can request detail from the admitted local surface. The server checks authorization, source revision, plan and observation identity. A successful response restores the camera pose, active UTC sample and valid selection. A stale response is discarded. External DEM acquisition requires a separate operator review. See [terrain selection, preparation and sections](veda/terrain.md).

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

## Numerical solar layer along a selected section

The site observer reuses the already computed opposing terrain rays for
its cross-section stations. At a selected UTC track epoch it obtains one
pinned physical equatorial Sun sample, transforms it through the typed
Astronomy local-direction operation for every available station 0.01 m
above the measured surface, and calls the existing Position regional
ray-check operation in bounded batches. The same catalogue revision and
terrain reference apply to the surface, horizon and numerical layer.
The layer stores no private observer records. Missing measurements,
undefined azimuths and incomplete rays remain unknown unless the native
ray result establishes a sampled obstruction.

The height chart overlays the exact sampled states; the table exposes
altitude, obstacle elevation, clearance, peak distance and the result
SHA-256. Only adjacent, opposite known states bracket a possible
light/shadow transition. These are not continuous shadow contours or
irradiance, slope-incidence or atmospheric corrections. The WebGL shadow
still represents a visual mesh approximation. The time cursor selects
an exact input for the next numerical calculation and identifies stale
results; it does not interpolate, silently relabel or automatically
submit an old section at a different epoch. The owner explicitly
requests the next server calculation through the existing guarded form.


## Reviewed DEM acquisition and offline preparation

The shared read-only observer coverage plan can be routed against an
operator-reviewed local inventory of exact GeoTIFF source files and their
declared bounded preparation footprints. The acquisition plan retains the
installed catalogue revision, reviewed descriptor digest and missing
station assignment; a footprint is not measured coverage. Selection is
bounded to eight windows and 64 MiB of unique files. The explicit plan
confirmation is rechecked before fetching, with expiry and catalogue
guards around network reads. Downloads use the existing public HTTPS
transport and private immutable file publication. They contain no
user-location API request. Already verified bytes are rechecked and
reused; corrupt files are not silently replaced.

Offline raster preparation calls the existing Position importer with
explicit horizontal CRS, registration and vertical datum information.
It validates the actual prepared footprint against the review and retains
NoData. GDAL/rasterio and PROJ are operator tools, not CMS runtime
dependencies. Orthometric DEMs require a matching reviewed geoid and
typed Position vertical normalization before becoming ellipsoidal
dataset candidates. Preparation receipts do not install data or grant
display rights; installation uses the existing dataset and catalogue
commands, with independently reviewed source rights. No automatically
downloaded or unreviewed DEM becomes a trusted installed source.

### Asynchronous camera viewport

The owner site posts viewport requests to the same primary workspace route with a dedicated request header. The template runs the existing POST/CSRF, rate, actor and catalogue admission before emitting bounded JSON; it refuses a changed plan or physical observation digest. The browser never parses HTML or executes response code, checks both surface receipts, and discards stale responses when the form or camera changes. It replaces the one spatial renderer and linked analysis/chart state together (new scene/group/timeline identities), preserving the Earth-fixed camera pose and valid ENU orbit; physical section, solar results and the deterministic fallback remain unchanged. The ordinary form is retained for explicit calculation changes and non-JavaScript navigation. No new public endpoint or grant is registered. Browser and site qualification are required before release.

### Shared prepared-window cache and linked viewport selection

The regional observer uses the existing private sixteen-slot prepared mosaic cache (32 MiB maximum payload). The current catalogue, display permission, source expiry and exact installed bytes are checked before any cached window is eligible. Cache keys bind the catalogue, ordered source digests, native window, anchor, current build and numerical provider versions. Cache hits do not change the region receipt or physical calculations. Missing, invalid, busy or unavailable cache entries fall back to the native operation; no observer track or section is cached. Ground-navigator drag and wheel requests use the same guarded JSON viewport transport when the current model is eligible; otherwise the ordinary form remains available. On a committed response the ground navigator, rendered surface and numerical ENU frame use the same admitted rectangle and source receipt. The previous time cursor and stable linked selection are restored; a terrain face is retained only when its exact native triangle still exists, otherwise selection clears. The numerical section remains a separate physical calculation. Rendering is still a full renderer-set refresh inside the existing page, not progressive GPU mesh morphing. No external DEM acquisition or new public source grant is enabled.

## Analytical views and numerical evidence

A rotated plane links the selected body or axis to the same observation sample. A metric section links terrain elevation and solar direction at the selected UTC. The ground plan provides contours and access to native-cell elevation, slope and downhill aspect. A change to display scale does not change the underlying lattice.

Native solar frames and duration summaries are separate results. Regional requests split native cells into bounded windows while retaining the full terrain region for each ray test. A rendered shadow is an illustration. A numerical visibility result identifies the cell, time, source and calculation used. Cached results must pass the same source, permission and input checks as a fresh evaluation.

An owner can explicitly select native metric rows, a shadow frame, a duration summary or a section frame as calculation evidence. The common AI gateway checks the selected evidence and current permissions. Viewing a chart does not submit its contents to a provider. For the method pages, see [chart interpretation and data sent to AI](veda/interpretation-implementation.md).
