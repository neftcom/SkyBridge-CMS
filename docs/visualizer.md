# Common visualizer

The visualizer is an always available core service, not an optional thematic block or application. See [architecture.md](architecture.md). Constructor owns data structure, selection and placement; editor owns authored content and templates; visualizer owns neutral graphical presentation. Technical blocks own mathematical/domain transformations, including map projections. No duplicate geometry, private store, SQL, external request or model connection is introduced here.

## Integration-first rendering strategy

Retain the deterministic SVG/table fallback. Evaluate maintained graphics libraries behind reviewed adapters, for example Three.js (MIT), Apache ECharts and CesiumJS (Apache-2.0) after independent geographic provider and renderer review. No external renderer is included or qualified. The core owns authorized scene bindings, identity, revisions, selection, time/view state, accessible rendering and export. Adapters own display-only layout, camera, clipping and picking. Do not fetch unreviewed CDN code, transmit private datasets or install an unreviewed dependency. Require exact version, hashes, SBOM, notices, resource budgets and rollback.

### Shared view and selection context

Linked panes share authorized source revision, stable object identity, time cursor and applicable coordinate frame. A camera change never changes a source record. A spatial pane uses one rendering backend for projection and depth; independent panes can use different adapters. Generic operation must work without any optional block or module. A future geographic provider must supply its own authoritative frame and data; the renderer never substitutes a physical calculation.

## Implemented foundation

- Format 1 neutral scene: title and description, width/height, ordered layers with stable IDs and visibility, ordered objects with stable IDs. Coordinates are bounded decimal strings in an already projected display coordinate system.
- Primitives: line, rectangle, circle, polyline, polygon and text. Styles: explicit hex colors or none, stroke width and opacity; text font size and anchor. No raw SVG/HTML/CSS, arbitrary URLs, scripts, executable callbacks or remote fonts. The bounded raster primitive accepts only canonical verified binary image data.
- One deterministic SVG renderer with XML escaping, accessibility title/description, layer visibility and SHA-256 receipts for canonical scene and rendered bytes. It neither writes files nor changes source records.
- Generic line-scene adapter consumes ordered display coordinates and splits at null values; no domain interpolation.
- Internal typed core operations: visualizer.validate, visualizer.line_scene, visualizer.svg (viewer); visualizer.line_scene_private and visualizer.svg_private (account). Both ranks use the same validated scene and renderer. The existing core read graph rejects incompatible types, unauthorized source access and lower-rank bindings. No new native, AI or generic HTTP grants.
- Bounded per-call resource use: 64 layers, 1024 objects, 16384 polyline/polygon vertices, 8192px viewport dimensions, 1 MiB canonical scene, 2 MiB SVG, 16 inputs and 4 MiB result budget per batch. These are execution budgets, not the source-file size policy.

## Composition

Static caller-owned values can be supplied directly. A registered core read job can bind an authorized typed result to a visualizer operation, with access ranks preserved. The scene itself contains only inert data, never an operation name, SQL, URL, credentials or actor ID. A scene returned from a private read is private; its digest is not a permission or proof of authenticity.

Current scope includes authorized dynamic read plans, generic chart/table/map and orthographic surface previews, linked selections, saved view state, timelines and selected-data evidence. Remaining work: reviewed persistent source descriptors and general bindings, live authorization on refresh/export, shared history/file integration, advanced layout and graph diagrams, depth-tested interactive 3D and PNG/PDF export through the existing format service. Migrate remaining rendering paths only after equivalent behavior and acceptance. No duplicate renderer in templates. Qualify standalone use with no optional blocks/modules, native/browser rendering and ACL revocation.

Test: `php tests/core-visualizer.php`.

## Neutral datasets and display adapters

The read graph may pass authorized record lists through `visualizer.project_rows` (viewer) or `visualizer.project_rows_private` (account). The built-in record_rows argument accepts only a bounded list of named records and permits a typed list-of-records or existing generic array result to bind to this specific checked type. All original access ranks, page-render exclusions, result-field and same-job checks remain unchanged. No general structured-to-array coercion. Projection maps explicit top-level field names to ordered columns (text, number, boolean), preserves null, refuses missing fields and discards unselected fields. Dataset format 1 is independently validated, bounded to 16 columns, 2048 rows, 16384 cells and 1 MiB. Decimal strings are preserved for table/receipt; numeric values are finite and bounded. No source SQL, URL, nested expression, credential, independent store or automatic source grant.

`visualizer.chart_scene` and its account variant take the same dataset, explicit axes, selected series and presentation options. Line, scatter and grouped categorical bar charts use display-only linear coordinates and the existing primitives/SVG renderer. Unknown points split line runs or leave missing marks; bars require a zero-inclusive scale. Out-of-range values are rejected instead of silently clipped. A preview has bounded series, tick and viewport limits, fixed margins and legend; advanced label fitting and interaction remain open. No domain calculation is performed. `visualizer.table` and its account variant produce accessible HTML with escaped cell contents, explicit missing labels and optional row headings. Both formats return the same canonical dataset SHA-256; SVG and table bytes have separate receipts. The digest is not a permission or proof of authenticity.

Tests: `php tests/core-visualizer.php` includes the neutral data, display, gap, injection and permission-rank fixtures. Real site integration and owner-specific/persistent refresh/export workflow remain open.

## Shared live plans, view state and projected maps

`cms_visualizer_read_plan` compiles a format-1 trusted core/application configuration into the existing typed read job: versioned source operation, literal inputs, selected result field, optional record projection, chart/table/map settings, viewer/account rank, and optional viewport settings. The caller executes the resulting job through the normal dispatcher with its own context. Refresh repeats compilation and the authorized read; the plan is not a grant. For a sampled Position terrain section, project its distance_m and height_m fields to the existing line chart; missing heights split runs. No new profile renderer. No arbitrary SQL, URL, callbacks, principal or page-render binding. Persistent configuration, owner editing and browser refresh remain open.

`visualizer.view_svg` and its account variant take the same scene plus canonical display viewport (decimal x/y/width/height), explicitly visible layer IDs and one optional selected object ID tied to the exact scene digest. Validate the viewport within the original scene and the selection against visible objects; stale selection after a dynamic refresh is refused. Layer order follows the scene. The existing SVG renderer sets viewBox and marks the selected object with an inert data attribute. The original scene hash, canonical view hash and rendered-byte hash are separate. Visibility is presentation, not authorization: only supply an already authorized scene. The browser component below implements bounded focus/pan/zoom and selection over authorized layers; authenticated runtime acceptance remains open.

`visualizer.map_scene` and its account variant adapt already projected markers, seam-split paths, labels and simple areas to the same neutral scene with base/relief/overlay/markers layer roles and an explicit source projection identifier. Relief may be rendered as source-supplied contour paths or bands. This is neither a raster/DEM importer nor a reprojection, tile, polygon-hole or 3D terrain engine. Use Position and Geometry for coordinates and topology; the display adapter does not invent them. Test via the common visualizer regression entrypoint, separately from optional Position surface tests. Native/browser integration and provider qualification remain open.


## Reviewed raster tile preview

The shared neutral scene and SVG renderer accept raster objects with explicit display extent, SHA-256, canonical base64 and a fixed PNG/JPEG/WebP MIME. A common byte-header validator is used by geographic acquisition and the visualizer. The renderer constructs only a fixed image data URI; no remote URL, file path, raw SVG or script. Limit: 256 KiB raw per embedded image, 900000 encoded bytes across a scene and existing scene/output budgets, maximum 1024 px source edge. Header validation is not full image decoding, static/animated qualification or a browser/CSP guarantee. The map adapter uses the same primitive. An offline tile preview reads and verifies the reviewed private staged bytes, renders whole XYZ placements (not cropped), and includes attribution in visible footer and description. No second map renderer or public file URL. Large interactive raster windows, normal shared-media registration, browser/CSP acceptance and access-controlled delivery remain open.

## Linked views and projected surfaces

`visualizer.chart_link_scene` and its account variant reuse the existing chart layout and add selectable marks for every available line sample (scatter and bar reuse their existing marks). Return row ordinal, series column, object ID, dataset digest and scene digest; no invented marks for null data. Dynamic plan kind chart-linked uses the same read executor. `visualizer.link_views` and its account variant validate both scenes and view states, exact source and target scene digests and an explicit bounded one-to-one link set of inert keys. A selected source object maps to a visible target object; clear the target for an unbound or hidden object without revealing layers. Refresh invalidates old links. The caller establishes semantic correspondence and current ACL; a digest or row ordinal is not authorization. Tests cover map/chart selection and the live Position route to a linked chart. The common browser component below implements local bidirectional synchronization; general source configuration and authenticated runtime acceptance remain open.

`visualizer.surface_scene` and its account variant display already projected triangle vertices and face indices in the common SVG scene. Explicit scalar bands colour faces by mean vertex value (not exact filled contour polygons). Skip missing or zero projected area faces and reject duplicate/invalid faces, missing band coverage and out-of-bounds vertices. In planar mode depth is null; in depth-preview mode the source supplies camera depth for deterministic far-to-near painter ordering. This is a bounded projected surface preview, not a 3D camera, z-buffer, terrain interpolation or accurate visibility solution. Position/Geometry own the source projection and calculations. The separate camera and reviewed map composition described below extend this low-level adapter. Full depth-tested 3D, accurate clipping, physical shading and native/browser qualification remain open.

## Orthographic camera and lit terrain

The neutral `visualizer.camera_surface_scene` operation (and account rank variant) accepts already projected Cartesian vertices, faces, scalar bands and source-calculated per-face illumination. The common surface adapter fits a single isotropic scale with margin, uses existing SVG polygons/depth order, multiplies display RGB channels by the supplied factor 0–1, and skips faces with an unknown normal. Empty meshes remain empty. No calculation of normals, geographic coordinates, sun position or terrain in the renderer. The existing typed read graph can bind Position terrain_local_mesh → Geometry mesh_camera → visualizer.camera_surface_scene → visualizer.svg. Camera yaw/elevation and display-only vertical exaggeration are explicit Geometry inputs; rotation does not alter source lighting or terrain heights. This is a bounded orthographic painter preview (no z-buffer or cast shadows), not interactive WebGL. Common visualizer works without optional blocks using supplied projected data. Tests cover isotropic scaling, missing normals, invalid factors, and the complete typed route from a synthetic terrain mesh to SVG. Owner camera controls and linked regional previews are implemented; continuous interactive camera refresh, exact depth visibility, large streaming surfaces and real DEM acceptance remain open.

## Common browser component

The common browser model takes an explicitly authorized subset of scene layers and strips omitted layers before rendering; allowed initially hidden layers are emitted with display=none only in the interactive serialization. Static SVG keeps its original omission contract. The administration component supplies zoom, bounded pan, reset, layer visibility and object selection (pointer or selector), keyboard arrows/plus/minus/Home, and a revision-bound presentation event. No network, storage, calculation or ACL in JavaScript. General public integration, broader persistence beyond the saved-view contract below and DOM/CSP qualification remain open. Source model and JavaScript viewport tests are included.

The owner-only view `core.php?view=visualizer` belongs to the existing display workspace, not the constructor or editor. Synthetic chart, map-layer and linked chart/map previews are available without optional blocks; a synthetic spatial camera preview is available with Geometry and uses the existing typed graph. Camera angles are submitted by a read-only preview form; explicit protected POST saves or clears single-view presentation state through the existing record service. All controls use the six core locale catalogs. Tests exercise the actual common preview builder and navigation ownership; full authenticated browser/DOM/CSP acceptance remains open.

## Saved presentation state

The common core uses the existing logical record store (config/visualizer.json, core_records), versioned format 1, up to 32 named slots. Only scene SHA-256, canonical viewport, authorized visible layer IDs and optional revision-bound selection are saved. No source inputs, scene bytes, arbitrary record addresses, credentials or grants are stored. Trusted server callers supply the current authorized scene; the shared writer reservation and existing record revision provide compare-and-set. A changed scene restores defaults rather than applying stale selection; an invalid submitted view is rejected. The owner-only visualizer preview supports explicit save and clear through the normal protected administration POST and backup lock, with no client-side durable storage. This first UI stores site-owner demo presentation preferences, not per-account or arbitrary source configurations. No schema change for SQLite/PostgreSQL. Tests exercise actual core record writes, stale CAS, scene change, browser restoration and decimal transport.


## Linked browser panels

The common linked-panel model filters both authorized scenes before validating their exact SHA-256 binding and object IDs. A reusable browser component synchronizes the existing selection event in both directions. Unknown/unbound selections clear the other view, stale scene digests are ignored, hidden target objects are not revealed, and a linked change does not emit a reciprocal event. No extra renderer, request transport or authorization is implemented in JavaScript. The synthetic map/chart pair is available to the administration adapter without optional blocks. The localized owner preview exposes the linked pair without write controls; linked-pair persistence, real geographic data integration and full browser acceptance remain open. The terrain-map CLI output uses the same scene/binding contract; the reviewed terrain fixture exercises the exact generic linked-browser model on its map and profile. Deployment browser integration of real geographic sources remains open.

## Revision-bound temporal views

A generic timeline model binds ordered explicit UTC seconds to existing object IDs in one to four authorized browser scenes, with exact scene digests, at most 512 epochs and 4096 bindings. Every bound object has one epoch. Empty frames remain empty. A shared browser time cursor highlights the exact sample in each pane, does not alter visibility or authorization, and can move to the epoch selected through the ordinary object selection event. No browser ephemeris, interpolation, timer polling or separate renderer. The sky timeline composes the existing sky scene and an altitude-versus-elapsed-seconds chart from the same ordered observer track, retaining exact UTC, engine identity and optional terrain profile. Below-window sky points remain available in the altitude chart. Both are linked by the common selection model; different time grids are refused. The owner browser preview below uses this same timeline; authenticated actual-provider UI qualification remains open.


## Exact data selection for downstream analysis

`visualizer.select_data` and `visualizer.select_data_private` use the existing neutral dataset format. The caller supplies the SHA-256 of the canonical source, a nonempty ordered list of unique column IDs, and a strictly increasing list of zero-based source row indices. Missing values and exact decimal strings are preserved. Omitted rows, columns and labels are not included. The selected dataset has its own digest; the source digest and selected row identities remain available to the trusted caller. The selection result is bounded to 16384 serialized dataset bytes; oversize or stale data is refused, not silently truncated. The account variant retains the private read-graph rank. These operations are pure selection, not data-source discovery, a network call or a direct AI grant.

An application can register an explicitly reviewed account-owned module projection, re-read its live source and share a bounded selected dataset through the common `evidence.read` broker. The exact projection receipt and source selectors remain on the server in the AI dialogue, and independent user consent and module rights are required. The table renderer can preview the same canonical dataset before consent. The AI receives selected data and its declared conventions rather than SVG pixels, unrestricted source arguments or hidden rows. A result may still contain personal or confidential data. Map/mesh scene selections need their own reviewed domain projections; screen coordinates alone are not physical data. No direct rendering or editing authority for AI is introduced.

### Browser preview of a saved Geometry result

The private chat uses the existing neutral table renderer for a bounded,
numbered preview of completed owned circle-point results. The row number
is a display-only column; evidence contains only original X/Y data and
the original zero-based source positions. Optional selection of visible
rows is validated against the exact saved calculation revision and
preview digest in a read snapshot before the selected-evidence broker is
called. Unshown rows are not implicitly attached. The same source can be
extended by reviewed projections in future reviewed geometry/provider work;
neither screen-space selection nor an arbitrary browser dataset grants
access to physical coordinates.

## Optional provider boundary and remaining acceptance

The standalone edition includes common projected map, raster, surface, chart, table, time and linked-scene contracts; geographic or other subject-specific providers are not installed. Provider-backed operations must fail closed when unavailable. Qualify generic datasets, Geometry, saved scenes, revocation, navigation and browser interaction on the exact candidate. Interactive scene editing, external rendering adapters, native resource/load checks and full 3D remain open.


### Vendor acquisition and implementation gates

The exact development selection is defined in
[visualizer-vendors.json](tools/visualizer-vendors.json). The preparation
tool verifies npm registry SHA-512 integrity, the pinned acquisition archive SHA-256 and exact name/version/license,
rejects unsafe archive entries, and records the archive SHA-256 and
every selected member's SHA-256. It copies into a fresh private directory
outside the source checkout, under vendor/cesiumjs/library,
vendor/threejs/library and vendor/echarts/library. No npm installation,
build hooks, code execution, source maps, examples or complete upstream
source archives enter the result. For Cesium retain the required
Workers, ThirdParty, Assets and Widgets closure, omitting bundled
NaturalEarthII imagery; provide separately reviewed local geographic
data or an ellipsoid-only mode. Retain the original attribution and
license documents and metadata. Three retains the module/core pair
and OrbitControls; ECharts retains one browser bundle and licenses.
This is a minimal initial capability closure to qualify in the browser,
not a claim that every optional library asset is indispensable.

Run offline fixture tests first, then explicit acquisition in a
nonprivileged development checkout:

```sh
python3 -B tests/visualizer-vendor-stage.py
python3 -B docs/tools/prepare-visualizer-vendors.py --acquire --output /private/new-visualizer-review
```

For offline staging pass --input DIRECTORY instead, with exact npm
tarballs and corresponding name-version.json registry metadata.
GitHub Actions runs the same preparation and stores a private review
artifact. No runtime network access is added. Registry SRI checks
transfer integrity, not independent upstream signature verification.
A successful first acquisition produced 16,027,963 bytes of selected library and license files; this measured reference excludes provenance metadata, new adapters and separately sourced data. Repeated acquisition requires the same archive SHA-256 pins, not just the same npm version. Receipts mark STAGED_NOT_QUALIFIED, require a completed bundled dependency
SBOM/license review, exact artifact digest approval, browser tests and
an explicit third-party source-size/packaging decision. Do not extract
unapproved large executable files into the tracked application or serve
them through a widened vendor web-server rule. Existing vendor ZIP
format lacks visualization capabilities; extend that common reviewed
contract before producing installable packages.

Implement in this order; acceptance gates remain independent:

1. Acquire exact minimal review packages; verify license and bundled
   dependency inventory, artifact bytes, offline resource closure and
   the measured footprint. Keep datasets separate.
2. Extend the shared vendor capability and lifecycle contracts for
   spatial, local 3D and analytical adapters; add checked local asset
   delivery and CSP/worker/MIME policy with no arbitrary URLs or scripts.
   Test disable/revoke, tampering, absence, update/rollback and fallback.
3. Define a versioned neutral observation/render input and common
   browser controller using existing typed API, revisions and access.
   Test UTC, WGS84/ECEF/ENU, exact source identities, event feedback,
   cancellation and stale responses independently of vendors.
4. Qualify Cesium first in a local no-network viewer: disable ion
   default imagery, terrain, geocoder and remote services; use approved
   geometry for observer and axes, then physical sky directions, horizon
   and reviewed local terrain. Do not calculate authoritative ephemerides
   in rendering code. Measure depth, picking, clipping, GPU and memory.
5. Link existing astrological wheel/table and an ECharts profile or
   timeline using source IDs, time and the exact observation. Qualify
   separately the Three.js camera/orientation adapter and only load it
   for a separate spatial view. Do not overlay two independent canvases.
6. Connect reviewed regional DEM and imagery through the common source
   pipeline, then constellations/catalogues if rights and accuracy permit.
   Implement responsive tile/scene LOD, local caching and measured
   concurrency. No global dataset preload.
7. Test actual Android tablet touch and WebGL limits, all six locales,
   keyboard and accessible SVG/table fallback, permissions, history,
   exports, selected AI evidence, cancellation, update and restoration.
   Preserve the closed Alpha 1 gates; application method development
   continues in parallel without depending on a completed 3D renderer.


### One observation context and combined spatial output

One canonical observation revision anchors all linked views: location/event
identity, WGS84 latitude/longitude, coordinate source/accuracy, ellipsoidal
observer height or explicit unknown, original vertical datum/conversion
provenance, separate terrain height and height above surface, UTC instant
and precision, display time zone, physical frame/epoch, provider/model
versions, optional terrain/catalogue revisions, authorized calculation
snapshots. The user's device location is an explicit consented input with
manual and map alternatives; it never replaces a historical or saved event
without an explicit change. Changing camera/style/zoom does not mutate
the observation. Persist private data only through authorized core storage.

One spatial pane has one backend responsible for projection, depth and
picking. Do not superimpose independent Cesium and Three.js GPU canvases
with unrelated cameras/depth buffers. Feed approved neutral geometry to
the selected combined backend. Use Three.js for separate full-space or
local 3D views when advantageous; use ECharts and SVG for linked analysis.
Switch between globe, local observer, sky, space and split views.
A shared controller synchronizes observation revision, UTC/time cursor,
stable source object IDs, visible layers and mapped camera target where
meaningful. Distinguish camera from observation position; prevent event
feedback loops and stale asynchronous updates. Comparisons retain each
event's own context. Streaming and export use existing rights and
bounded requests; selected AI evidence comes from exact authorized data,
never a screenshot or arbitrary vendor callback.

First end-to-end milestone: one reviewed location and instant, real
reviewed terrain, observer marker, ENU axes, geometric/sampled horizons,
Sun/Moon/planet directions and equator/ecliptic in a single depth-tested
pane; existing chart/table and one linked altitude/aspect timeline.
Change time and location, select a body, verify all views use the
same source revision; exercise missing data, cancellation, revocation,
six locales, touch/keyboard, fallback, orientation, occlusion,
near/far clipping, resource use and browser compatibility.


### Preliminary deployment footprint

Planning estimate only, not measured integrated artifacts: CesiumJS
browser runtime and necessary assets 12–16 MB; Three.js and selected
extensions 1–3 MB; ECharts 1–2 MB; integration reserve 1–3 MB. Total
additional runtime files approximately 15–24 MB (decimal units).
Build 20261207143's tracked manifest contains 15.2 MB overall, including
tests, documentation and archived downloads; excluding those groups and
CI configuration leaves roughly 8 MB of potentially deployable source.
A provisional combined application footprint is 23–32 MB before other
vendor dependencies, PHP/database runtime, datasets, user records and
backups. Measure exact pinned deployment bundles and compressed transfer
on the target device before acceptance. DEM, imagery, catalogues and
ephemerides have separate licensed manifests and configurable cache
budgets; use bounded regional streaming, on-demand loading and explicit
offline selections rather than installing world-wide datasets by default.


## Reviewed terrain-map composition

The operator CLI `php system/cli/geodata-tiles.php terrain-preview REVIEW_JSON PRIVATE_DIRECTORY REQUEST_JSON SHA256` composes staged raster tiles, sampled height-band triangles, contour segments, a sampled piecewise geodesic route and its linked elevation chart through the same neutral SVG visualizer. The request is a private regular JSON file verified against an independently supplied SHA-256 (up to 2 MiB). Fields: terrain (existing prepared grid), waypoints, max_step_m, levels_m, bands [{upper,color}], surface_opacity (0–1 decimal string), profile_title, distance_label, height_label and profile_y_bounds {min,max}. Output JSON includes both canonical scenes and SVG receipts, reviewed tile/frame/terrain provenance, a revision-bound chart-to-map object link set and explicit coverage counts. Position owns the shared XYZ window and geographic projection; the existing surface and chart adapters own colours and display coordinates. In this whole-tile preview, out-of-window or seam-discontinuous edges/faces are omitted with counts, not falsely joined or precisely clipped. Missing elevations never create triangles or chart points; available geographic route markers remain visible. Explicit preview budgets and private operator-only use apply. This is not a public provider connection, large interactive map, full clipping/continuous terrain accuracy or persisted user configuration. Source tests use a synthetic seam-crossing tile and terrain fixture.


## Local celestial sky and terrain horizon

The optional sky composition adapter consumes typed Astronomy observer_track and Position terrain_horizon outputs, not raw ephemeris or terrain recomputation. Geometry's common polar operation projects zenith distance linearly into a bounded azimuthal-equidistant view, north up/east right; explicit minimum altitude (-60 to 0 degrees), labelled cardinal directions, ideal-horizon/altitude rings, sampled body trajectories and selectable time/body sample marks. Undefined azimuth at zenith is centred; below-window samples are omitted and break paths. The optional terrain profile must belong to the same exact observer and topocentric mode; incomplete radial samples and angular gaps above the explicit threshold are not bridged. Preserve engine/terrain receipts and link metadata. The shared neutral scene/SVG renderer remains independent of optional blocks; this is a sampled geometric view, not atmospheric visibility, continuous trajectories or 3D celestial simulation. Synthetic and exact-provider tests use the same adapter. Authenticated browser integration of real data remains open.


## Physical angular loci on reviewed maps

The optional astrocartography adapter consumes Astronomy astrocartography v2 output with analytic seam parts; use only supplied exact/coincident parts, never reconstruct an indeterminate line from raw vertices. The same Position XYZ frame and geographic path-run splitter serve terrain routes and angular loci. Explicit body/kind styles produce independent overlay layers for rise, set, upper and lower meridian loci, with source states, omitted segment counts, review and ephemeris identity. Bounded whole-tile preview omits out-of-window or discontinuous edges (including a seam endpoint on a different displayed branch); exact clipping and a continuous full-world line guarantee remain open. No implied astrological interpretation, extra projection engine, network request or provider selection in the renderer. The operator CLI `system/cli/astro-visualization.php sky REQUEST_JSON SHA256` reads a protected independently hashed JSON request (track, terrain_horizon or null, options), computes the typed observer track and optional same-observer horizon, then emits common scene/SVG and evidence. `cartography REVIEW_JSON SHA256 PRIVATE_DIRECTORY REQUEST_JSON SHA256` reads independently reviewed private tile collection and request (sample, styles), calculates physical loci, and renders previously staged raster bytes. Both are CLI-only, no public or AI grants, no browser configuration writes. Synthetic raster integration and verified-provider layer fixtures are included.


### Owner preview of installed terrain sections and local metric surfaces

The optional Position owner preview is enabled only with the deployed
Position block and its existing dependencies. Under the normal HTTPS,
owner-session and CSRF gate, a POST selects a reviewed installed
operation-specific DEM envelope by its SHA-256. Longitudinal profiles
use terrain_route_section; transverse profiles use terrain_cross_sections
and an explicit station number. The shared dataset and chart renderers
preserve exact sample coordinates, signed offsets, height datum, missing
values and the selected station. If no heights are available, the exact
sample table remains visible without a fabricated graph. Local 3D terrain
uses terrain_local_mesh, Geometry mesh_camera and the common orthographic
surface renderer. Rotation and vertical exaggeration affect only the
display, not the physical result or the original illumination. Fixed
metre elevation bands and missing-cell counts are retained. The source
envelope and physical result digests identify the preview; no raw grid
upload, network request, user storage, public or model grant is introduced.
The regional and raster-linked modes below extend this preview with multi-window meshes, linked sections and explicitly authorized selected terrain evidence; larger streaming meshes and actual browser/AI acceptance remain open.


### Linked site terrain map and section

The owner terrain preview can select a current reviewed XYZ source from
the existing private geographic catalogue for either a longitudinal or
transverse section. The operator first stages its full reviewed extent
with `php system/cli/geodata-catalog.php stage-site-map EXTENT_JSON SOURCE`.
The command uses the existing acquisition guard and immutable tile
cache under `data/private/geodata-tiles`. There is no browser download,
provider URL, arbitrary file path, new database table or external AI
grant. Each preview validates the current catalogue digest, source
display permission, expiry and tile bytes. The browser receives only
the checked raster scene and mandatory attribution.

The chart and geographic markers are derived from the same existing
sampled result. The generic linked-view contract binds exact scene
digests and source row identities; missing height values have no chart
link, and samples outside the selected frame are omitted with counts.
Optional DEM elevation bands and explicit ascending contour levels use
the same reviewed terrain, Position's typed calculations and the shared
map/surface adapters. They are separate visibility layers. A fully
unavailable height profile retains the geographic map but no fabricated
chart. The regional mode below links the surface with the same map/profile. Source policy,
cache verification, seam handling and existing visualization budgets
remain fail-closed. Actual regional coverage, browser interaction and
performance on production-size DEMs require qualification.


### Regional multi-window terrain and linked map

The owner-only regional terrain mode (`demo=terrain-region`) accepts
the exact four lattice fields of a regional plan as a small JSON object
(`region`, `anchor_longitude`, `window_rows`, `window_columns`), and
up to sixteen installed `block.position.terrain_heights` window envelopes,
one `zero-based-index:sha256` per line. Prepare those windows through
the reviewed regional preparation and explicitly install the approved
envelopes first; no grid values, source URLs or file paths are accepted
from the browser. The preview uses a protected owner POST, does not
persist data, and shares the existing surface and linked view components.
Position produces a single physical ENU mesh and canonical geographic
vertices; Geometry supplies the common orthographic camera. The selected
stride (or automatic finest stride within the scene budget) preserves
measured corner heights and checks all fine nodes for missing data.
The optional current reviewed XYZ map uses the same face set and
cached verified tile bytes. Its base scene reserves object/byte capacity
before mesh creation; existing final scene budgets are also enforced.
Corresponding visible camera/map triangles use exact original face
ordinals, even after projected faces outside the map or degenerate
faces are omitted. No model grant or new store. Multi-window sections and settled ground viewport updates are implemented below; authenticated browser qualification and continuous camera-driven LOD remain open.


### Regional ground navigation and profiles

The owner regional preview now accepts a bounded fine-cell viewport.
The ground-lattice navigation buttons submit the existing CSRF-protected
preview form; zoom and pan select automatic stride and recompute the
mesh using Position's viewport operation. Up moves toward increasing
latitude, and reset returns to the whole region. These controls are
separate from the existing SVG magnification and orthographic azimuth/
elevation settings. They do not attempt an inverse oblique camera
projection. The optional route or transverse section uses the same
installed regional window envelopes loaded in the same DB snapshot.
It reuses the ordinary profile request validation, profile chart and
exact sample table, and shows gap-aware sampled height statistics.
Changing the display viewport never changes the physical profile result.
The common browser selection group binds the camera, optional reviewed
map and profile chart to exact source sample ordinals and scene digests.
Known samples are projected by Position into the same ENU frame as the
mesh, then by the existing Geometry camera. The markers use the mesh's
display bounds without refitting it. They are display overlays, not a
depth-tested visibility claim. The map uses the same profile positions;
unavailable heights remain grey map markers with no invented camera or
chart value. Face links remain valid between the surface and map. Hidden,
unbound or stale selection never introduces a new object or grants data
access. Dynamic camera-to-ground inverse mapping remains separate work.

The owner may explicitly preview selected regional profile samples as a
small text snapshot. The group cursor fills the sample number; multiple
exact sample numbers may also be entered. The owner HTTPS/CSRF gate
re-evaluates the preview from installed datasets and checks its profile
identity, including section index and dataset receipts. The snapshot
contains up to 32 chosen samples, sampled metrics of the whole profile,
reference/units and source digests, never full DEM values or storage
paths. The site owner is excluded from public account authorization.
Saving requires an independently authenticated, eligible public account
in the same browser and a second explicit submit bound to the exact
preview digest and displayed destination; a changed account or preview
is rejected. The ordinary workspace writer enforces quota and a private
default policy, and the existing `workspace.file_text` receipt binds
the immutable version. Without that account, the owner can copy the
reviewed snapshot for manual import in a separate account. Private AI
chat still requires explicit consent from that public account. The
snapshot is a saved version, not a live recalculation promise; edits or
deletion invalidate the original receipt. No model is called from the
visualizer. Rights to share the data must be checked by the owner.
Direct selected-face/area analysis, real provider acceptance and
continuous camera LOD remain outstanding.

Regional profile summaries and the existing selected-profile evidence
packet now carry maximum sampled uphill/downhill grade and signed
steepest slope with the exact adjacent sample indices. The interface
labels indices from one; the calculation result and evidence retain
zero-based source ordinals. Display detail does not change grade.
Native slope/aspect maps are described below; continuous visibility remains a separate task.

The optional regional slope and downhill-aspect maps use Position's
native cell-centre analytical results, never a camera mesh derivative.
The owner selects the analysis and zooms the ground viewport to at
most 256 native cells. The neutral polygon scene can use the existing
reviewed raster frame without another acquisition; otherwise a
north-up lattice-index map is shown explicitly as nonmetric. If the
raster scene lacks capacity, the same result is shown in that lattice
view. Cells with missing heights are grey; flat centre gradients have
no aspect. Fixed slope/angle color classes and a complete exact-value
table describe the selected viewport. The table retains cells omitted
from the map, and changing slope/aspect display or camera stride
cannot change the calculation digest. No claim about unsampled
extrema, continuous slope or visibility is made.

The same selected-data preview/save and private workspace evidence
broker also accepts explicit native-cell selections. Map polygons
fill the table ordinal; several cells can be selected by their
one-based row numbers. The server binds the immutable analysis
digest and installed source receipts independently of palette,
recomputes the selected source rows, retains corners/heights,
gradient, slope and downhill aspect, and includes only the selected
cells plus bounded viewport summaries and provenance. Missing
values remain null. Profile and native-cell selectors may coexist;
only the explicitly submitted kind is exported. The same 32-row
ceiling and private-text byte limit, separate authenticated public
account, second exact-packet confirmation and AI consent apply.
No whole DEM is transferred, and the snapshot is not a continuous
surface, visibility or geodetic accuracy certificate.


### Regional observer and solar analysis

The current regional analysis uses the same native Position cell results
and verified Astronomy provider for sampled horizon/visibility, solar
incidence, sampled shadows and midpoint-bin estimates of direct-light
duration. The common raster/lattice view, exact-value tables and temporal
slider preserve the same result digest. Incidence is a projected factor,
not irradiance; sampled-clear or lit bins do not certify continuous
visibility. Unknown cells/bins remain unknown. The selected-cell evidence
broker retains exact operation, UTC/period, sampling, provider, source
receipts and chosen rows; temporal evidence uses lossless ordered-field
rows inside the unchanged 12000-byte text budget. No model call is made
from the visualizer. See [core-service-blocks.md](core-service-blocks.md)
for exact numerical bounds and semantics.


## Target spatial visualization and interaction

The visual references supplied by the site owner on 2026-12-08 define
three complementary presentation modes. They are illustrative acceptance
references, not source datasets, a prescribed visual style, evidence of
accuracy or a claim that the current SVG camera preview is full 3D.

- **Interactive terrestrial relief:** display a genuinely spatial numerical
  elevation surface, not a flat map or a prerendered image. Support
  orthographic and perspective views, orbit/tilt/pan/zoom/reset, configurable
  vertical exaggeration (explicitly labelled, never applied to calculations),
  metric axes/grid and height scale, independently switchable height,
  slope/aspect, calculated scalar, contour, imagery/topographic, point,
  line, area and profile overlays. Use a legend identifying quantity,
  units, range and missing values; retain exact source and sample identity.
  Map imagery is separate from DEM heights and must share the correct
  geographic registration and attribution. Camera changes drive bounded
  regional LOD and streaming; gaps are not filled with invented terrain.
  Depth-tested rendering and selection must be qualified; existing painter
  order and display markers do not constitute an occlusion result.
- **Observer-centred celestial sphere:** draw a rotatable spatial sphere,
  local geometric horizon and separately sampled terrain horizon, cardinal
  directions, zenith/nadir, celestial poles and axis, local meridian,
  celestial equator, ecliptic, physical body directions and, where supplied
  by the applicable astrological method, ASC/DSC/MC/IC. Label the reference
  frame and epoch. Vary observer location, altitude and UTC time through
  the existing authorized typed read service; all dependent layers update
  from the same observation identity. Physical visibility uses the
  separately declared horizon/refraction convention; terrain obstruction
  must not redefine conventional astrological angles. Undefined or
  unavailable values remain explicitly unavailable.
- **Earth and celestial reference-frame view:** display Earth orientation,
  celestial equator, ecliptic, equinox and solstice directions and
  reviewed positions of the Sun, Moon and other bodies. Physical
  constellations, tropical/sidereal zodiac sectors and nakshatras are
  separately selectable layers with declared boundary, epoch and method
  conventions; do not identify one with another. A schematic distance or
  body-size mode is explicitly labelled as not to scale. A metric
  view requires a consistent coordinate frame and units.

Acceptance requires actual browser interaction and independent spatial
reference fixtures: consistent axes and camera projection, correct
map-to-mesh alignment, missing and multi-window terrain, stable
selection across LOD/camera changes, matching profile values, canonical
observer-frame and horizon checks, UTC changes and separately identified
astrological layers, locale/legend/keyboard and tablet interaction,
resource measurements and private evidence limits. All executable source
files retain the 15000-byte ceiling. These targets remain open until
their implementation and exact-source/native/browser qualification.
