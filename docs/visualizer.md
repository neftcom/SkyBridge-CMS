# Common visualizer

The visualizer is an always available core service, not an optional thematic block or application. See [architecture.md](architecture.md). Constructor owns data structure, selection and placement; editor owns authored content and templates; visualizer owns neutral graphical presentation. Technical blocks own mathematical/domain transformations, including map projections. No duplicate geometry, private store, SQL, external request or model connection is introduced here.

## Integration-first rendering strategy

The opening globe loads only the geographic preview and shared rendering dependencies, not the calculated workspace. The ellipsoid, observation geometry and camera are initialized before optional map imagery or city catalogue downloads. The independent map and city states settle from pending to ready or unavailable; pending layer choices survive the load, and base imagery is always inserted underneath relief. City visibility is recalculated only after a camera-position or rank change, or a visibility toggle. Verified Natural Earth image bytes are derived once per document; each new renderer owns its own imagery layer. Optional global relief is loaded after initial scene creation, never on the camera/observation startup path. The relief state is pending, overview, regional or unavailable; pending layer choices survive the load and a missing overview never invalidates the geometric scene. Repeated mounts reuse the verified grid and derived shaded texture, but not disposed widget resources. Independent renderer downloads are started concurrently. The exact build-admission, digest and source-identity checks are unchanged.

Server spatial composition submits ordered ENU/ECEF point batches of up to 512 to Position. Each batch reuses one geodetic origin and Geometry affine transform; the scalar coordinate operation remains compatible. The camera points share the same transform as the scene. Selection and timeline reuse the already verified panel identities. No new persistent cache, SQL schema or source-coordinate approximation is introduced. The nested physical calculation also shares the core block admission snapshot, avoiding repeated site-profile reads while sampling a terrain horizon or transforming celestial directions. This is not a cache of physical data or an authorization grant. Native-cell solar duration prepares the fixed cell observer origins once per calculation using the existing Position and Geometry batch APIs. Each epoch shares one equatorial solar vector while each available cell retains its own topocentric correction and surface gradient. Missing terrain never gains a fabricated direction or illumination result. Within one PHP request the verified Astronomy provider reuses exact UTC time scales, sidereal angle and individual geocentric body positions across overlapping Sun scans, observer tracks and native-cell analyses. The bounded 512-epoch FIFO contains no observer, terrain, account or access data. Body order and canonical output remain unchanged, and each local/topocentric calculation retains its own physical observer. No cross-request result cache or admission bypass is introduced.

Two-dimensional analytical planes normalize the admitted local scene once on first use and lazily retain immutable point projections and SVG trajectory strings. The three fixed planes and latest custom azimuth are cached only inside that observation workspace. Changing time, selection, aspects or layer visibility still reads the current state; changing the physical model creates a new workspace, and disposal releases its geometry cache. All projected coordinates use the same scalar projection kernel and precision as before. Analytical SVG and numerical table children are reconciled by stable object identity and exact presentation revisions. Unchanged grid, trajectory, observer, label and row nodes remain attached across time and selection updates. Only affected subtrees are replaced or removed, preserving source ordering, visibility, selection and keyboard focus without moving focus to a different object. The astronomical sample table retains rows by body and occurrence, updating the button's exact active sample identity and only changed text cells. Formatted values are held by weak sample keys within the current workspace and remain correct on repeated frame visits. The observer clock reuses one formatter for the exact current zone while resolving the active device zone as needed. ECharts skips identical ordered time-marker updates, independently of selection highlighting. None of these presentation caches changes UTC epochs, scene digests, access decisions or numerical samples. Zodiac and house rings retain their last successfully applied, exact validated basis and house data independently; changing only aspect visibility or repeating an identical frame no longer clears and rebuilds the rings. Rejected renderer updates invalidate their retained state and are retried normally. The two native 3D adapters apply timeline changes only to the symmetric difference of active sample IDs, including timed paths and labels. Initial paint, recovery, explicit layer and camera-mode changes retain full visibility refreshes. The shared label-placement kernel rejects candidate positions using the nonnegative displacement and accumulated overlap lower bounds, preserving the original summation order, strict ties, candidate order and visibility decision. It stops at a zero-cost candidate. The independent reference comparison runs 2,000 deterministic layouts in the ordinary test; use `node tests/veda-observer-location.mjs --benchmark-labels` for median before/after timings at different label counts and densities. Timings are local algorithm measurements, not end-to-end rendering guarantees. Aspect geometry is reused only for the same ordered links after revalidating their membership in the active frame. Cesium retains its existing aspect primitives when the number of segments is unchanged; Three.js updates its existing stroke buffers. Invalid or failed link requests do not create a valid cached result. The fallback SVG timeline also carries its current exact UTC timestamp, including the initial server-rendered frame. Astrology method forms use the displayed timeline rather than an inactive WebGL clock; the normal and injected-failure browser scenarios are isolated.

Retain the deterministic SVG/table fallback and one neutral rendering contract. The CMS uses its built-in rendering implementation. The shared spatial adapters use separately reviewed vendor assets; they do not change the core rendering contract. The core owns authorized scene bindings, identity, revisions, selection, time/view state, accessible rendering and export. Do not fetch unreviewed CDN code, transmit private datasets or install an unreviewed dependency.

### Shared view and selection context

Linked panes share authorized source revision, stable object identity, time cursor and applicable coordinate frame. A camera change never changes a source record. A spatial pane uses one rendering backend for projection and depth; independent panes can use different adapters. Generic operation must work without any optional block or module. A future geographic provider must supply its own authoritative frame and data; the renderer never substitutes a physical calculation.

The spatial renderers retain scene-owned solar line resources and update only their positions. The same direction may have a different exact epoch; the epoch is still updated without rebuilding unchanged geometry. Three.js screen-space strokes update their existing vertex buffers if the number of non-degenerate segments is unchanged, and release the old buffers on a topology change. Picking continues to use the original coordinates. These are rendering optimizations, not new physical approximations. The regional orthographic terrain plan builds its SVG polygons, contours and face selector only on first activation. Subsequent pan/zoom uses a single affine SVG transform, persistent axis nodes and independently projected observer symbol; selected and ordinary stroke widths retain their display scale. Visibility queries for native detail reuse the exact same viewport result until navigation changes it. Physical mesh, contour values, source receipts and server-side detail stride are unchanged. In the 3D renderers, native detail visibility retains the exact frustum result until camera or projection changes; static Three.js face bounds are constructed only on demand. The Cesium point-label layout reuses its last result only for the same 3D projection and CSS dimensions, invalidating when visible markers or timeline membership change. Returned face lists are independent copies. The regional detail and camera navigation controllers prepare native-lattice face bounds once for each admitted mesh. A single-face selection does not invalidate the last multi-face rectangle; unchanged ordered visibility lists reuse their exact conservative bounds. New meshes are validated independently, unknown or duplicate face IDs are rejected, and returned rectangles are independent copies. The stateless viewport transport keeps all existing stride and native-patch admission checks. No change to physical coordinates, server LOD policy or authorization. Regional footprint coverage sorts horizontal intervals once and counts their integer union across vertical slabs with unchanged membership, rather than sorting and rescanning each row. Overlapping edges, clipped footprints, empty windows, the physical node budget and source identities retain the exact previous counts; this is not a new interpolation or coverage estimate. Native regional mesh assembly uses the already validated per-window available-node count to omit redundant per-patch scans of completely known windows and to skip geometry for completely missing windows. Partially populated windows retain the exact fine-node no-data scan, including interior holes in coarse patches; seam checks, viewport accounting and physical samples are unchanged. The Position horizon and regional ray sampler prepare the fixed geodesic coefficients once per azimuth and compute the same canonical latitude/longitude at each distance without normalizing an unused arrival azimuth. Scalar geodesic operations retain the arrival azimuth and the original API contract. Sampling budgets, missing-data states and ellipsoidal geometry remain unchanged; no observer data are persisted. The fallback altitude SVG and the native chart are composed from one validated chart dataset and one scene identity; neither output exposes internal companion metadata. Inert HTML template text uses JSON tag and ampersand escaping rather than HTML-escaping every quotation mark. Canonical model bytes, JSON values, ACL decisions and digests are unchanged. The compact encoding is restricted to template text, never attribute or executable script contexts.

## Scene model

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

`visualizer.chart_scene` and its account variant take the same dataset, explicit axes, selected series and presentation options. Line, scatter and grouped categorical bar charts use display-only linear coordinates and the existing primitives/SVG renderer. Unknown points split line runs or leave missing marks; bars require a zero-inclusive scale. Out-of-range values are rejected instead of silently clipped. A preview accepts every eligible numeric dataset column except its X axis (up to 15 series in the 16-column dataset format). The existing tick, viewport, legend, point, object and byte budgets still apply; advanced label fitting and interaction remain open. No domain calculation is performed. `visualizer.table` and its account variant produce accessible HTML with escaped cell contents, explicit missing labels and optional row headings. Both formats return the same canonical dataset SHA-256; SVG and table bytes have separate receipts. The digest is not a permission or proof of authenticity.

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

## Optional provider requirements

The standalone edition includes common projected map, raster, surface, chart, table, time and linked-scene contracts; geographic or other subject-specific providers are not installed. Provider-backed operations must fail closed when unavailable. Qualify generic datasets, Geometry, saved scenes, revocation, navigation and browser interaction on the exact candidate. Interactive scene editing, external rendering adapters, native resource/load checks and full 3D remain open.


### Neutral CMS rendering scope

Use the shared built-in visualizer, authorized typed sources, Geometry and Position operations, neutral scene, SVG/table fallback and common linked selection and time state. Third-party astronomical ephemeris and external rendering library acquisition (CesiumJS, Three.js, ECharts) is outside the standalone CMS scope. Historical staging measurements are not the current deployment footprint. No new vendor capability, runtime download or arbitrary script serving is authorized. The common astronomical technical contracts remain available for neutral inputs; provider-dependent operations require a separately qualified provider in an appropriate distribution. Actual browser/tablet interaction, bounded regional data, performance and accessibility remain acceptance requirements.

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


## Spatial and time layer contributions

A consumer supplies admitted data to the existing spatial model builder. Its optional
last argument binds object membership to the physical model. In format 1,
`frame` must match the model frame, `source_sha256` identifies the authorized
source revision, and `groups` contains ordered records with a layer `id` and an
`objects` list of point, path or surface-face IDs. An object can belong to one
group. Ungrouped objects stay visible. The model digest covers this declaration,
including its source. Earth and local observer panels share observation and object
identities while retaining their own coordinate frames and model digests.
The common browser helper `visualizerSpatialLayerIndex` also accepts neutral,
non-astronomical layer names.

For an overlay varying with time, call `cms_visualizer_bind_frame_layer` with
the prepared timeline, target panel index, authorized source digest, layer and
a callable that enumerates referenced object IDs from a provider frame. The layer
supplies `format: 1`, `scene_sha256` (target panel), `track_sha256` (source),
`coordinate_frame`, and one ordered entry in `frames` per timeline epoch.
The provider owns the typed frame contents. Unknown versions, stale source or
panel digests, shifted or missing epochs, and references outside the target
panel at that epoch are rejected. Omit an unavailable optional layer. Source
digests identify revisions; the calling application authorizes access before
requesting or rendering data.

Veda requests `block.astronomy.celestial_observer_vectors` for the dated
reference rings and zodiac axes, and `block.astrology.scene_frame` and
`block.astrology.scene_houses` for classifications of supplied longitudes.
The common ECharts adapter is in
[visualizer-echarts.js](../templates/admin/assets/core/visualizer-echarts.js).
It receives a previously admitted vendor instance and prepared chart model.
The common [browser visualizer](../templates/admin/assets/core/visualizer.js)
exports the same selection and time controllers to other consumers.
### Browser runtimes and spatial cameras

After the server has admitted the installed browser set for the current build,
call `loadVisualizerRuntime('/vendor/spatial-renderers/assets/')` from
[visualizer-runtime.js](../templates/admin/assets/core/visualizer-runtime.js).
Reading `cesium`, `three` or `chart` loads that engine on demand. Consumers on
the same page share the pending load and the resolved instance. A failed
classic script load can be retried on the next access.

| Camera | Inputs and behavior |
| --- | --- |
| [CesiumJS](../templates/admin/assets/core/visualizer-cesium-camera.js) | `createEarthNavigation(C, widget, outerRadius, fraction)` fits the globe or supplied sphere. Set a latitude/longitude with `setObserver` before using the regional or local preset. `zoomValue` and `setZoom` use a logarithmic 0–1000 slider. With the native unbounded zoom setting the far slider endpoint is the fitted overview. |
| [Three.js](../templates/admin/assets/core/visualizer-three-camera.js) | `createThreeOrbitCamera(T, OrbitControls, canvas, modelCamera, scenePoints)` accepts numeric ENU position, target and up triples and an iterable of Three.js world points for clipping. It returns the perspective camera plus ENU pose, orbit snapshot/restore, reset, change and gesture subscriptions, and disposal. The consumer sizes the camera and renders its own scene. |

For a globe with custom wheel and two-finger zoom, call
`attachEarthOverviewZoom(C, scene, controller, enabled, true)` once per scene.
The last argument gives the adapter exclusive ownership of these two gestures.
Call the returned function on unmount to release the listeners and restore
native bindings. For Three.js, call the returned camera adapter's `dispose()`
when removing its canvas. Neither adapter requires the Veda module.

Module authors can import `visualizerCesium`, `visualizerThree` and `visualizerECharts`
from `templates/admin/assets/spatial/renderer-adapters.js`. Position supplies the offline
map, place catalogue, terrain plan, contours and sections. Geometry supplies the ENU
plane projections. Astronomy supplies solar display and dated directions. Astrology
supplies zodiac and house overlays. Include the display adapters when assembling a
spatial client; server calculations remain subject to block selection and permissions.

The guest observation field initially uses `block.astronomy.sky_overview` at the form's
UTC. Device or manually entered coordinates trigger the existing authorized observer
calculation. The client replaces the contents of the same stage, preserves the page
and mounts the returned model. A refused location request opens the coordinate form.
Veda owns this workflow, its controls, HUD and evidence. The independent camera and
scene fixture exercises the shared assets with Veda URLs unavailable.

## Shared spatial model and observation map

The neutral internal spatial model prepares bounded Earth-fixed and local ENU data and common source/time identities for linked presentations. Reference rings and physical longitude marks use the shared technical transformations. Terrain frame conversion preserves the same reviewed mesh, source digest and coverage; the sky model uses the shared timeline. The owner observation preview can display an authorized reviewed local map through the existing SVG panel with optional terrain surface data and the exact observer. Missing or unavailable reviewed map data is reported separately from the numerical observation. No new public endpoint, remote tile acquisition, external renderer, or thematic interpretation is included. The synthetic spatial test and native terrain/map cases qualify the server-side model; actual interactive 3D browser rendering and independent vendor review remain outstanding.

The shared astrology wheel in `system/core/visualizer/astrology-wheel.php` projects a calculated house frame, planet positions and aspect pairs into a scene. Method modules supply their own calculations. The renderer preserves the exact ticks and uses the same element colors and label spacing across chart profiles.

The shared division renderer in `system/core/visualizer/astrology-divisions.php` accepts the ascendant sign and numbered bodies grouped by sign. D1 and D9 use the same scene contract. The northern chart fixes the houses and the southern chart fixes the signs. The archive keeps its original template entry points.
