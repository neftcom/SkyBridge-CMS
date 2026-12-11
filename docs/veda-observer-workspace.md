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

The observer form offers only reviewed display-enabled geographic sources.
The server uses the exact selected catalogue revision, verified staged map
bytes and the same observer coordinates. The separate SVG map retains
attribution, license, source digest and coverage. It is not a globe texture
or camera-driven imagery pyramid. Missing, stale, revoked or corrupt map
data does not disable independent sky calculations.

The workspace provides one Earth-fixed sky scene, the linked time cursor,
altitude chart and samples, reviewed terrain profiles, numerical ENU views,
selection and camera reset. Its shared ground-lattice navigator supports zoom, pan and reset.
Position selects a stride within a 1000-face display budget; all fine nodes
under a coarse patch must be available. The scene uses a fixed schematic
sky radius for the selected radial search interval. Navigation never
changes the physical horizon, daylight or section. The server regenerates
the regional specification and rejects invalid viewport indices; a changed
plan digest resets a stale viewport. No browser-supplied terrain or source
selector is accepted. The 3D-to-viewport button is available only with a reviewed surface and the ready unified renderer. The manual 3D-to-viewport command refines the currently rendered mesh; it does not submit without a visible face. Automatic 3D mode is enabled by default when a reviewed surface and the unified renderer are available. The owner can turn it off; the preference is carried independently of orbit validity in the next form response. It submits after the camera gesture has ended and motion settles, with a 12-second initial cooldown per response. It never submits changed calculation fields automatically, and stops on page hide or submission. The display-only ENU orbit is carried in the guarded POST and restored only for the same regional plan and resolved observer; invalid orbit bounds fall back to the default camera. No browser storage or new physical input is used. Automatic navigation pads the visible native rectangle, applies a 25% shrink threshold, expands the current rectangle on zoom-out, and can request the complete admitted lattice after losing the visible mesh during a significant pan or zoom-out. Adjacent cells and windows are selected by the existing Position operation; this is not external acquisition, asynchronous streaming or persistent caching. The manual ground navigator remains available. Cesium uses the pinned widget and local assets for the only spatial
field; ECharts uses a registered language object for analytical charts.
Three.js remains an isolated diagnostic comparison fixture and is not
loaded by the production observer. Native controls not used by the
adapter are not activated. The deterministic two-dimensional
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

### Persistent observation workspace

The location view is rendered before any ephemeris or terrain calculation. The compact parameter form and the result occupy separate parts of the same workspace. Device coordinates remain in the browser until a permitted calculation is submitted; the first valid geolocation result obtained with browser consent, or an explicit catalogue selection, submits the initial observation automatically. Denial leaves the manual location selector available. There is no experimental confirmation checkbox. The initial display projects the chosen coordinates onto the WGS84 ellipsoid through the existing admitted Cesium adapter; it does not invent an altitude, horizon, terrain or celestial object. If a browser renderer is not admitted for this exact build, the initial coordinate grid remains visible and identifies itself as a grid, not a terrain map.

A missing provider, invalid height, sample budget or other refused calculation leaves the bounded form values and geographic view in place, with a localized status. Only closed diagnostic codes are logged; observation coordinates and arbitrary exception text are not logged. Changes to physical inputs mark an existing result stale until recalculated. The existing calculated spatial model, synchronized timeline, terrain controls and accessible fallback occupy the same result area. Exact-build renderer admission and asset digest verification remain mandatory.

### Shared spatial presentation

The calculated site and administration workspace has one native Earth-fixed scene and one presentation state. The ENU frame is numerical analysis only. There is no separate local-sky mode, canvas, scene selector or second WebGL context. Earth, the celestial reference grid and the observer horizon/cardinal geometry are independent layers. The common UTC cursor remains above the scene. The native diagnostic comparison fixture retains its two-panel option outside the actual workspace. Physical bodies, their sampled tracks/history, geometric horizon/cardinal references, equator, ecliptic, and reviewed terrain/sections have independently switchable visibility. Disabling track history retains only the body markers of the selected UTC sample. The observer remains visible; calculated samples, identity digests, graph/table, and selection groups are unchanged. Hidden objects are not pickable in the native scene. The zodiac, houses and traditional aspect overlays retain their separate thematic controls and dated basis; a physical reference toggle does not disable a thematic calculation.

The shared state is restored after an accepted regional viewport refresh, together with the existing time cursor and stable selection. A hidden terrain layer or non-spatial analysis tab disables camera-driven terrain fit. Automatic camera-window submissions require a valid near-region ENU orbit derived from the unified camera; an explicitly requested ground navigator window remains available. No persistent user settings, network source, vendor admission, or numerical API is added. A real WebGL fixture and actual HTTPS test site must qualify the integrated display.

### Full-width calculated site field and global direction shells

The initial location picker and the diagnostic comparison use centred
square canvases. The calculated workspace uses the full available
rectangular field with exactly one native spatial canvas. The Cesium overview initially aims at the Earth centre, including
near the poles, and fits the outer schematic shell. Region and local
camera heights remain unchanged. Native rotation and zoom are not forced
back to the initial fit; the explicit reset restores the whole view.

The Earth view retains the actual WGS84 globe, observer, terrain and
section coordinates. It projects physical body directions onto a sphere
of 1.65 Earth equatorial radii. For geocentric samples the origin is the
Earth centre; for topocentric samples the positive ray from the actual
observer intersects that same concentric sphere. Horizon directions
likewise retain the observer origin. Dated equator and ecliptic use
geocentric axes. The thematic zodiac and house rings use their existing
dated angular basis on the separate outer display scale (2.35 Earth
radii before ring tessellation). The Earth view uses these display-only
coordinates for rendering and selection, without changing the model,
physical distances, UTC samples, native surface or selection receipts.
The numerical ENU frame remains observer-centred and unchanged. The
local horizon and directional geometry retain their original observer
origin; the same native renderer projects them into the common scene.
These radii are schematic, not distances to planets. Fixed-star positions and
constellation figures require a separately verified catalogue, not
fabricated points. Further geographic layers will use the shared
Position frame and reviewed source metadata.

### Local overview cities

The Veda Earth renderer displays the verified Natural Earth populated-place points from its owned static template data, independently of physical observation and astrological selections. The geographic WGS84/CRS84 position remains the source point. Labels are generalized by source scale rank and camera altitude; points behind the ellipsoid are hidden. The city checkbox changes only presentation. The same verified catalogue provides multilingual client-side search in the observer form, using source names and aliases. Choosing a city writes only the latitude and longitude fields, cancels an outstanding device-location callback, clears any previous height, and marks a calculated observation stale. It never submits a form or implies an elevation. The existing Position validation and reviewed terrain selection remain authoritative at calculation. No new DB schema, remote lookup or persistent location record is introduced. This is a world overview, not a detailed address gazetteer, regional terrain source or street map. Next geographic work should reuse the existing reviewed XYZ tile and DEM catalogue and its coverage/frame APIs, retaining independent source rights and actual measurement identity.

### Reference celestial sphere without terrain

The site defaults to the current UTC calendar day, using all supported solar-system bodies at 30-minute sample spacing. The timeline selects the nearest admitted frame to the current instant when it lies within that day. Calculation uses the live common feature policy and the existing CSRF/rate guards; a chosen date obtains a new server calculation. The initial height source is the mathematical WGS84 ellipsoid (h = 0 m by definition), not a claim about measured ground or device elevation. Visitors with the calculation permission and the owner can select this mode or a measured/manual absolute height. Only the owner can select the reviewed terrain height. The reference mode never reads the private DEM catalogue; the other modes retain native coverage checks. Terrain-height mode requires a reviewed model for the exact point and topocentric directions; a missing model is not silently replaced by zero. The server validates the same physical observation request and rejects any unexpected change of observer identity during terrain resolution.

The reference result starts with the full-width combined Earth and sky view and current sample markers rather than all historical tracks. Local ENU analytical planes and the timeline remain available, and changing layer visibility does not recalculate anything. A non-pickable schematic grid at the body shell radius makes the celestial sphere visible; its independent checkbox does not change the local horizon. The outer zodiac and house rings retain the previously defined display scales. Actual ephemerides still require the independently verified Astronomy PHP provider and the admitted exact-build browser assets; fixed stars and constellation figures are not fabricated. The no-DEM provider qualification constructs the real ten-body model and checks the dated reference and astrological layers.

### Readable overview and result tabs

The overview initially fits the complete outer display sphere, with a screen-space margin for labels. Native rotation, zoom-in and zoom-out remain available; the whole-sphere fit is restored only by the explicit overview/reset controls, not on camera updates. Region and near-observer camera presets retain their previous physical heights without disabling any sky, zodiac, house or aspect layers. Camera clipping and physical globe occlusion are distinct from layer visibility; the overview/reset changes only the camera. The actual calculated observer is projected to the geographic ellipsoid for its distinct high-contrast person marker without a text label. Its tangent-plane visibility is checked on camera updates, so the marker never falsely appears through the far side of the Earth. The site retains exact observer coordinates in the observation form, independently of city visibility. Browser resolution follows device pixel density with a 4096-pixel side, an eight-megapixel drawing-buffer budget and a maximum 3× density. Body, city and ring labels use dark text and readable contrast. Active body labels use a bounded, deterministic screen-space layout that minimizes overlaps; the observer is identified only by its silhouette. Current-epoch aspect lines are enabled by default and can be disabled independently; track history and illustrative solar rays are optional.

The spatial workspace and time controls stay visible. A compact horizontal tab row displays only one result panel: thematic method settings, positions, aspects, houses, altitude chart, numerical samples, optional terrain/sections and technical information. The tab controller preserves the same DOM, calculation model, selection and time frame, supports keyboard navigation, and resizes the chart when shown. The site terrain summary remains available if native rendering fails. The common alternative 2D fallback is hidden after successful native startup and restored automatically on failure. No dataset, height, position, ephemeris or DB semantics change.

### Shared upper layer strip and observer person icon

City, body, track, horizon, reference, terrain and astrology display controls share one native disclosure menu immediately above the spatial field; the geographic preview retains its city-only control. Result tabs contain the already calculated values and method selectors (not separate layer visibility controls). Disabling astrology hides its geometry without clearing computed positions, aspects or house assignments. The observer remains a separate, fixed-screen-size vector person symbol with its feet anchored to the geographic point, using a local Canvas texture in the globe; the initial SVG fallback uses the same silhouette. No emoji, remote image, font-dependent symbol, or physical position change. The marker is independent of every optional layer, with far-side ellipsoid occlusion on Earth and coordinates retained in the observation form.
### Analytical views and contextual result panels

One upper tab row selects the displayed scene: 3D sphere, horizontal EN plane, north/up meridian plane, east/up vertical plane, and the already reviewed terrain-section chart when available. The three orthographic views project the existing validated local ENU coordinates, normalized by the model's declared display radius about its exact observer point. They are direction projections, not physical cuts through celestial bodies, metric distances or new ephemerides. A plane table contains the two signed plotted unit-direction components and the signed perpendicular component for each sample of the active epoch, even when its marker is hidden. Selected markers and numerical rows reuse the common scene/object selection and time binding. Optional direction paths obey the existing physical layer mask. Sphere-only city, terrain and astrology controls are hidden for plane views without changing their values. The upper view never mutates the source, submits a form or reconstructs the native renderers.

The lower row uses the current upper context: sphere method settings and thematic results; plane components, physical samples and altitude history; actual terrain section results and provenance. The common information panel remains available. Each upper context remembers its selected lower panel, including across guarded regional viewport refreshes. The previously calculated terrain section figure is displayed in the main field while its measured rows, stale-time warning and recalculate control remain in the lower terrain result panel. In native fallback both terrain pieces remain accessible. The terrain chart's fixed section epoch and a changed timeline are explicitly distinguished. No DB schema or authorization change.

### Rotatable analytical plane and display overlays

The additional vertical direction plane rotates through the observer by a user-selected integer geodetic azimuth (0–359 degrees clockwise from north). Its first coordinate A lies along that azimuth, U is up, and the third coordinate R is the signed right-hand horizontal normal at azimuth +90 degrees. The opposite bearing and all component rows update without recalculation. The view and its azimuth persist across tab changes and the existing guarded viewport refresh. Existing cardinal planes retain their original ENU axes. Optional rays connect the observer's origin to currently visible projected directions; accepted aspect endpoint identities are read from the already synchronized local renderer, and their projected connecting lines obey the existing body/astrology/aspect controls. The aspects results tab is also available for these views. No new astrological angles are inferred from projected lines. These are schematic direction projections, not a measured terrain cut. The actual terrain section remains a separately sourced and dated numerical result. All new rendering and controls belong to Veda; no other module, calculation block or DB schema changes.

### Metric section with celestial direction overlay

For an already reviewed section, Veda displays the existing measured section points transformed by Position into the local ENU frame, with equal physical scales along the selected vertical plane's horizontal direction A and upward U. Only original contiguous section paths connect terrain samples; unavailable rows are not interpolated. The origin is the actual observation point. Celestial lines are orthographic projections of current unit directions clipped to the metric display rectangle, not the physical positions of bodies, visibility tests or ray/terrain intersections. The A/U/R component table retains the perpendicular direction component, so projected overlap cannot be mistaken for a physical obstruction. The original signed-distance/height section chart, measured solar coverage results and their fixed epoch remain available. The overlay's bearing and section digest are bound to the server's previously calculated section; an edited request field, missing receipt or changed section cannot silently substitute another profile. The overlay updates with the shared timeline without moving the observer or rerunning the terrain or astronomy algorithms. No other module or DB schema changes.

### Precise plane orientation

The rotatable plane accepts a slider, integer input and cardinal bearing presets. They use the same presentation state, display the opposite bearing, reject out-of-range values and preserve the selected angle across view changes. When an admitted terrain section exists, a separate preset uses its exact bearing after checking the matching section receipt. None of these controls modifies the observation input, recalculates an ephemeris or requests a new terrain section. The stored azimuth has a distinct DOM attribute from the range input, preventing an ambiguous control lookup.

### Contextual display controls and accessible selection

The shared upper layer strip is filtered by the active representation. Sphere mode exposes its available scene layers (cities are omitted in local-only sky mode); the four analytical projections expose direction, reference and aspect layers; an admitted metric terrain section exposes only the common body mask and its independent direction-ray toggle. Switching views does not reset those values. The measured terrain trace and numerical rows remain available when body markers or rays are hidden. If the section receipt is missing or does not match the model, the dynamic overlay is hidden, old numerical rows and SVG objects are cleared, and the unavailable direction-result tab is excluded from contextual navigation. The original measured profile and information remain accessible. Selecting an existing plotted object or numerical row by keyboard restores focus to that same object after a redraw, without forcing a scroll or focusing an object removed by a time or layer change. These controls affect presentation only.

### Metric terrain plan

The upper terrain-plan view uses the admitted local ENU surface and its exact matching source receipt in the rendered Earth-fixed surface. It fits the observer and original projected triangles to one horizontal metric scale. A colour band represents mean relative U of a triangle's vertices, not elevation above sea level, an interpolated height field or illumination. Only existing faces are drawn; degenerate horizontal projections are counted but not filled. The observer remains visible independently of the shared terrain layer. Picking a face or selecting it in the lower panel uses the existing shared scene selection; the lower table shows the three original relative ENU vertex coordinates. A missing or mismatched surface clears the plot and face selection UI. No external imagery, new DEM access, coordinate transform, DB schema or authorization change.

### Contours and metric plan navigation

The plan draws relative-U isolines at an automatically selected 1/2/5 × 10ⁿ metre interval. Each cut is a linear interpolation within one already admitted display triangle. Exact shared edges are deduplicated and connected paths join only by original vertex/edge identity; gaps and flat plateaus do not acquire invented lines. Every fifth contour level uses a heavier contrasting stroke. The independent contour checkbox remains subordinate to the shared terrain layer. The plan has bounded zoom, cardinal pan and reset controls, with a clipped drawing area, equal horizontal scales and constant screen-space line widths. Zoom and pan do not change samples, selection, receipt, observer or time. The 2D analytical and section figures use round joins/caps and non-scaling strokes; no geometric smoothing or new terrain calculation is implied. Three.js 3D strokes use the separate screen-space renderer described below.

### Numerical sample units

The sample table displays astronomical `distance_km` without metre conversion. Its distance heading distinguishes the topocentric observer origin from the geocentric Earth-centre origin. Local azimuth is measured clockwise from geodetic north; it is not the camera azimuth. Terrain profiles and ENU vertex tables retain metres. The heading selection uses the admitted observation mode, not the current camera or pending form fields.

### Spatial line quality

Veda uses a shared display width policy for native Cesium polylines and Three.js screen-space strokes: declared width with a 1.5 CSS-pixel minimum, an extra 1.5 pixels when selected, and 2.5 pixels for aspect links. Three.js expands the original straight segments in clip space with analytic round caps and antialiased edges; all six frustum planes are clipped before perspective division. Its projected picking uses the same clipping and screen-distance test and compares depth with existing point and terrain hits. The zodiac and house rings use the same stroke renderer but remain non-pickable. Camera motion, device pixel density and resize do not change the calculation model, path identity or time frame. The visual sky-shell wireframe remains a separate subdued reference. No new vendor dependency or calculation is introduced.

### Native terrain gradients and downhill aspect

The ground view has a contextual native-cell result tab for an owner-reviewed terrain observation. It uses Position's `terrain_region_surface_metrics` operation for the exact regional viewport and re-admits the current catalogue plan before the call. A change of source, viewport, native reference list or display-mesh digest cannot substitute another result. A viewport larger than 256 native cells requests further regional zoom rather than computing gradients on a coarser triangle mesh. Known cell centres retain their native latitude, longitude, ellipsoidal height, slope and downhill azimuth; flat cells have no aspect and missing cells remain unknown. The native-cell table is replaced together with the scene on accepted viewport refreshes. It is not a map of interpolated gradients or a solar visibility result.

### Planned: observer-fixed temporal presentation

This is a future mode, not a current runtime feature. In an Earth-fixed WGS84 frame the observer's geodetic point, terrain and geographic layers remain fixed; changing only the common time cursor must not rotate, relocate or reset the camera or Earth geometry. The Sun, Moon, planets, stars, constellation directions and the applicable astrological overlays move relative to this fixed reference. Astronomy supplies validated directions for the exact active epoch; Position supplies frame transforms. The globe's day/night terminator and daylight shading must use the same Sun direction and epoch, not the browser wall clock, a decorative independent light or a rigid rotation of the whole sky. Distinguish geometric day/night from atmospheric twilight and local DEM obstruction; no terrain shadow claim without the reviewed native solar result. Use one authoritative UTC time, optional local-time formatting with explicit zone, bounded forward/reverse playback and explicit date/step controls. Preserve selection, camera, observer, viewport and layers across time updates; distinguish sampled frames from any later qualified interpolation. Tests must cover day/night transitions, the date boundary, both hemispheres, the antimeridian, polar day/night, paused/scrubbed playback and synchronization with the 2D views. Retain the current timeline until this mode and its data sources are separately qualified.

### Native DEM gradient diagram

The owner terrain workspace offers a separate gradient view using exactly the admitted native-cell slope and downhill-aspect packet. The diagram is an index grid with north-up rows and east-right columns, not a metric or reprojected map. Six fixed slope bands (0°, >0–<5°, 5–<15°, 15–<30°, 30–<45°, 45–90°) preserve the numerical source; downhill arrows use the provided azimuth clockwise from geodetic north. Flat cells use a dot and missing cells a cross, never a fabricated direction or slope. A separate arrow visibility checkbox and cell selector support narrow screens and keyboard interaction; the selected cell is highlighted in the shared native result table. The internal scrolling viewport bounds long, narrow grids without widening the page. A changed receipt clears the old diagram and disables the controls; the existing 256-native-cell calculation budget remains unchanged. No source download, new numerical algorithm, coordinate engine, solar calculation or schema change.

### Compact Veda workspace

The Veda home has one prominent Astrology link to the authorized observer workspace. Legacy astronomy and visualizer query modes are compatibility aliases, not separate navigation items. The existing CMS chart placement at /astrology remains available independently; its link is shown only when the page is visible to the current account. The common feature policy is independent of the personal chart placement and interpretation grants; the owner/session checks remain in effect for administrative and private-source operations. The site menu and observation form use native disclosures. The observation form starts expanded before calculation and collapses sideways to a narrow left rail after a successful result; on narrower screens it opens as a left overlay. Opening it does not discard values. The upper view tabs remain available for the four direction projections even without DEM coverage. Metric terrain and native gradient views require their existing admitted data. The site and admin observation show the same combined Earth and sky scene with astronomical and astrological layers by default. There is no local-sky alternative or second native canvas in production. The Earth globe and celestial reference grid have separate checkboxes; city visibility follows actual availability and the globe mask, while the observer remains independent of city selection. All physical and thematic objects share the same native pixel resolution, multisampling, width policy and hue-matched text with local Roboto/Noto Sans/DejaVu Sans fallbacks and no downloaded fonts. WGS84 ECEF and ENU remain distinct numerical reference frames, not views. Diagnostic comparisons retain the independently staged Three.js adapter for regression testing. Build-qualified stylesheet and entrypoint URLs aid cache revalidation; deployment HTTP cache headers and a live browser check remain necessary.

### Observer picking and asset recovery

In the diagnostic Three.js comparison, the enlarged observer silhouette is a depth-free overlay. Picking follows its actual canvas texture alpha rather than the rectangular sprite bounds; transparent padding cannot intercept the visible edge of a trajectory. An opaque observer pixel takes precedence over an overlapping world object, matching the display order. Other objects retain their existing depth-aware selection. The city catalogue performs one bounded cache-reload attempt when an HTTP-success response fails byte-length or SHA-256 verification; refused HTTP requests are not retried in that load, concurrent loads share a promise, and a failed load is not memoized forever. This changes neither catalogue source nor trust checks. The owner entrypoint catches module-graph import failures and exposes a closed `data-renderer-error=asset-import` code while retaining the existing authorized numerical fallback. Build-qualified entrypoints and this recovery do not guarantee that all transitive module URLs or a browser's already-loaded module graph are fresh; live deployment and cache checks remain necessary.

The basemap now revalidates the same pinned local coastline resource and makes at most one cache-reload attempt after a successful HTTP response with invalid bytes. Both attempts share one eight-second fetch/verification deadline. HTTP refusal or network failure still yields the existing ellipsoid fallback without a retry or alternative source. A valid exact SHA-256, byte length and polygon contract are required before the canvas and Cesium imagery provider can be constructed. The failure stage remains available as a closed diagnostic code. This is separate from cache validation of the JavaScript module graph.

### Native solar analysis in the observer workspace

The optional owner-only solar analysis composes the existing Astronomy native-cell shadow and duration operations after rechecking the reviewed DEM plan, current permissions and expiry. A selected exact UTC frame shows the cell-centre incidence angle (display conversion of the returned cosine), unoccluded and sampled direct factors, solar altitude and azimuth, radial coverage and obstruction state. The duration map is a separate period summary of midpoint bins, not a series of exact cursor frames. Unknown/contact cells are distinct from known shadow; incomplete periods show unknown seconds and no whole-period fraction. The grid is a north-up native index diagram, not a continuous geographic map; no values are copied to decimated 3D triangles. Both products are explicit optional calculations with the regional window budget described below, retaining the numerical provider's per-operation limits. Zoom in, shorten the period or increase the time step if the selected combination exceeds the budget. The browser only changes presentation for returned epochs; it does not interpolate, request a new ephemeris, or compute terrain shadow. Full native and WebGL qualification remains required.

### Native solar colours on the linked terrain surface

A complete native mesh at stride one can receive a separate analytical palette. The Veda composition binds each known cell centre to exactly the two source triangles in the reviewed regional lattice. It checks the source digest, lattice dimensions and ordered vertex identities of both Earth-fixed and local ENU meshes. The browser independently refuses stale, incomplete, duplicate, coarse or mixed face bindings. The selected frame or period result uses the same palette as the native index map; the unified Cesium terrain uses an unlit per-instance palette while the analytical layer is enabled, and restores illustrative lighting and shadows when disabled. The metric ground plan replaces its height colours and height legend with the shared solar legend, retaining contours, zoom and linked face selection. The spatial scene retains its original physical positions and camera; ENU analysis keeps its exact source identities. Map/table cell selection selects an existing face; face selection highlights the corresponding cell. Missing data are not painted or assigned a fabricated face. On viewport refresh the current presentation preference is restored only if the new receipt has an eligible native binding. The display is a colour representation of samples, not a continuous terrain radiation calculation.

### Dynamic solar states along a vertical terrain section

Choosing terrain shadow frames, duration or a dynamic section from the reference ellipsoid selects the reviewed ground and the entered observer offset. A manually entered absolute observer altitude takes precedence. Selecting the reference ellipsoid again clears the terrain shadow options.

The owner may explicitly request exact-frame solar analysis of the already reviewed profile section, independently of native cell-centre analysis. Veda re-admits the same catalogue plan under the existing session and source expiry checks, compares the profile, section and observation digests, and reuses the existing fixed-time result at its exact epoch. The common section adapter supplies all other epochs with the same provider and ordered radial distances. The 2048 station–epoch and 65536 potential-ray-sample request limits count missing points as well as known points; oversized requests return a localized budget status without subsampling. The browser validates the ordered station identities against the projected section geometry, shows individual markers and only adjacent opposite known-state brackets, and updates the separate results table with exact UTC, altitude, azimuth, sampled horizon, clearance, peak distance, radial coverage and source receipt. The incoming arrow is a schematic projection of the observer direction, not a terrain intersection or a direction field at each point. No continuous shadow is inferred. The fixed-epoch profile remains available and stale-labelled when the cursor differs; its form anchor is not rewritten during dynamic playback, preserving guarded viewport identity. Edits to physical inputs invalidate the dynamic layer and clear its table until a newly authorized calculation. The numerical source and security boundaries are unchanged.

### Regional solar calculation windows (development package 2/5)

The native-cell solar request now composes up to 256 exact DEM cells through the existing typed Astronomy operations. A deterministic rectangular grid anchored at native lattice index zero is clipped to the selected half-open viewport. Frame windows contain no more than 16 cells; duration windows also respect the unchanged 256 cell-bin and 8192 potential-ray-sample limits of each numerical call. Their capacity is derived from the full time grid and ordered radial distances. Each call receives the complete admitted regional source and identical provider, so window boundaries cannot truncate a shadow ray. No coarser slope, interpolation or independent solver is introduced. Veda verifies each returned viewport, reference list, provider, epoch/period and cell identity against the Position result, reassembles values in exact global row-major order, rejects duplicate or missing windows, and binds child SHA-256 receipts and all assembled values into a distinct mosaic receipt. An invalid or expired operation aborts the entire optional result without affecting the other observer displays. A source NoData cell or missing native window remains unknown, not a failed operation. The browser independently checks the deterministic partition, total work, receipt counts and cell order; window outlines and a collapsible receipt list expose the decomposition without adding another set of toolbar controls. The synchronous aggregate budget is 256 cells, 2048 cell-time combinations, 65536 potential radial samples and 192 typed operation calls, with the original 96 duration-bin limit unchanged. These limits are calculation-resource bounds, not a geographic size limit; the reviewed regional viewport remains navigable. Section analysis also admits 2048 station-epoch combinations and 65536 radial samples via the existing per-epoch Position batching. Persistent, rights-bound result reuse and broader progressive detail are separate subsequent packages.

### Reusable reviewed solar result windows (development package 3/5)

Veda uses the existing CMS private data/cache area and storage functions. A disposable result policy uses 64 four-slot buckets (maximum 64 MiB, 256 KiB per record), atomic replacement with the common nonblocking lock and no persistent database records. A cache scope is created only inside the live reviewed source transaction after the current catalogue, plan, installed dataset bytes and provider have been admitted. Keys bind the complete regional spec and reference list, numerical operation version, UTC or full period, exact native window or section digest, radial distances, provider data identity, actual executable member hashes, build and runtime. They deliberately exclude display mesh identity, camera and timeline selection. An identical calculation window is therefore reusable after a viewport change; the current mosaic receipt is always recomposed against the new display identity. Different clipped window geometry is a different numerical request; no data are interpolated or copied to coarser cells. Non-anchor section frames store compact derived samples only and reconstruct the exact original ordered numerical result using the newly admitted section, requiring its original digest to match. The existing anchor still receives its normal live calculation. Retention expires after at most six hours and never after source expiry, with no sliding extension on reads. All hits pass identical typed/identity/coverage checks as fresh results. Damaged, busy, oversized or unavailable cache entries fall back to the original calculation; expired or revoked source admission refuses the result even with warm storage. No new public endpoint, permission, persistent user profile, or database schema is introduced. There is no background precomputation, no time interpolation and no extension of the existing numerical work budget in this increment.

### Shared terrain detail and presentation LOD (development package 4/5)

The owner receives a presentation-only `terrain_detail` envelope bound to the reviewed plan, dataset, mesh and observation receipts. It exposes the original lattice dimensions, current half-open rectangle, actual server-selected stride, represented and omitted cells, face count and exact numerical budget inputs. The browser independently checks this envelope against the native metric and solar packets, the admitted surfaces and viewport response. One collapsible detail panel moves the existing region navigator into the current visual workspace (sphere, ground, gradients and solar); on disposal it returns to its original form. The explicit refine action selects the visible plan/3D face bounds or a rectangle near the selected original face, reducing size against the existing exact-window budget. An inward camera gesture can refine an already smaller candidate; pan and zoom-out never force a fine rectangle. The server still chooses the mesh stride and validates every ordinary viewport POST, with source, permission, expiry and physical identity checks. Stale input prevents detail navigation until recalculation. Fit-map and readable-cell presentations preserve all admitted cells and hide only visual labels/arrows when too small. The solar map and result table update stable nodes on exact timeline changes, skip hidden panels until shown, and avoid reprocessing the constant period result. Cesium, Three and the metric plan compare complete validated palettes and repaint only changed faces while preserving selection; new geometry is painted afresh. Coarse triangles remain uncoloured by native analytical samples, and no new projection or data access grant is introduced. Matching calculation windows can use the existing private cache, but a different clipped rectangle is still a new numerical input.

### Explicit terrain evidence for the common AI gateway (development package 5/5)

The owner-only workspace offers a disclosure for selecting original native metric rows, one exact UTC native shadow frame, the separate midpoint-duration summary, or a dynamic section frame. Each source choice binds the current reviewed plan, dataset, observation and numerical result digest, plus the time and original row count. The browser sends only the selected source selector and one-based row numbers (up to 32, no ranges or duplicates), not calculated values. Click a map cell or section station and explicitly add it, or enter visible ordinals. The server regenerates choices from the newly admitted model and projects the exact requested rows, omitting raw observer and cell geographic coordinates, raw DEM, unselected neighbours and account metadata. The projection preserves sample states, native row/column or station identity, units, solar request, provider and source provenance; unknown is distinct from shadow, and duration remains a midpoint estimate, not continuous irradiance. The canonical preview must fit the shared 12000-byte text budget. A separate save confirmation binds its exact digest and independently authenticated private workspace destination; source, owner and public account are rechecked in the existing transaction. The common workspace writer and evidence.read broker produce a standard workspace.file_text receipt. The account user can paste it into private AI chat and explicitly allow the existing selected-evidence read. No external provider is called on preview/save, no new model grant or schema is introduced, and no raw data or hidden permission is inferred from a cache hit. The saved file is an explicitly selected historical snapshot: replacement or revoked file access invalidates its receipt; the original DEM is not reopened by the AI broker. A new observation or viewport requires a new selection preview.

### Site observation presentation — development increment 20261210007

The geographic overview, topocentric direction projection and independently selectable thematic overlays continue to share the exact admitted data and time cursor; the ENU numerical frame remains available for metric terrain work. The initial uncalculated location picker requires a valid observer; current normal-site behavior is to request browser permission and submit the permitted calculation on the first valid device or explicit catalogue location result. The combined scene is schematic, not a physical-distance Solar System. The new camera, left disclosure, single-field and drawing-buffer contracts require real WebGL and deployed tablet verification before candidate publication.

### Overview input and qualification correction — 20261210008

The overview camera now uses the actual radial distance above the WGS84 ellipsoid for wheel and two-finger pinch input rather than native scene-pick zoom, which can select schematic sky geometry. The overview keeps its orientation, physical model, active time and layer masks; the ellipsoid surface and existing maximum distance remain the only distance bounds. Regional camera modes retain their native geographic controls. Explicit reset restores the whole-sphere fit. Input handlers are removed with the renderer.

The managed browser-set fixture emits verified vendor staging progress to stderr while leaving its JSON receipt on stdout. The full acceptance gate now checks the exact pinned transcript and all 22 completed fixture checks; unexpected warnings, errors and nonzero exits still fail. The requested unsigned development candidate is gated on the real browser wheel/pinch/reset test and the full development gate. The signed release channel and schema 69 remain unchanged.

### Unified native observation — 20261210009

The normal site and administration paths construct one Cesium WebGL field.
The second panel and scene radio controls are absent from server markup,
and the Three.js adapter and runtime are not requested in this path.
Earth, sky grid, current body markers, optional track history, observer
horizon and cardinals, equator, ecliptic, terrain, zodiac, houses and
aspects remain separately selectable on the same UTC timeline. The
observer's actual topocentric rays are transformed into the fixed Earth
frame without calculating a second ephemeris. The Earth globe mask does
not turn off the sky. Solar display uses the exact admitted Sun sample
for global lighting/terminator and the local incoming ray; the same
terrain receives illustrative GPU lighting/shadows, with the native
analytical palette taking precedence. The underlying DEM source and
native shadow receipts are unchanged.

The ENU adapter holds the original logical scene digest, selection,
timeline and aspect links without drawing or allocating a canvas.
The original regional face IDs remain tied to the same mesh in both
coordinate frames. A local camera orbit is obtained by projecting the
unified Earth-fixed camera ray into the observer tangent frame; the
existing reviewed orbit bounds govern only automatic native-lattice
requests, not ordinary camera zoom. After a successful guarded viewport
refresh, restore the Earth-fixed pose, UTC sample, selected object and
visibility preferences. All coordinate transformations use the admitted
observer latitude/longitude and origins, including poles and antimeridian.
A real browser fixture exercises the actual unified markup, forbids a
Three.js network request, checks one canvas, independent Earth/grid/horizon
and body masks, near-observer camera, linked selection, analytical palette
and solar display, and switches analytical tabs without a new scene.

No new DB migration, thematic calculation, external map catalogue or
authorization grant. The existing pinned world overview coastline is
not a high-resolution regional basemap; geographic source detail and
live tablet rendering require separate verification.

### Public observation, calendar and camera controls — 20261210010 candidate

The public site uses the declared Veda permissions `view_3d`,
`calculate_sky` and `calculate_astrology`. In the core Access section,
Public feature access selects the functions available to every visitor.
The installer does not grant these permissions; the operator can select
all three to implement the desired open observation site. Existing
account roles and individual policies can also grant specific features.
Owner-only DEM review, evidence saving and administration are unchanged.
Non-owner calculations use anonymous pure-read API context, the common
public form CSRF cookie, same-origin checks, per-actor and aggregate
request limits; no public chart archive or interpretation rights follow.

The selected calendar date is UTC. The default day uses 49 admitted
sample frames (including the final bounded end sample) for ten bodies
within the existing 512-body-sample limit. Date navigation adjusts the
step to a supported value if necessary. The current instant selects the
nearest existing sample, never an interpolated ephemeris. Additional
settings offer UTC (Greenwich), device time, or a separately selected
observer IANA time zone. Clock formatting honors the date-specific
offset, including daylight saving time. The display setting does not
change UTC receipts, sample identities, terrain requests, camera,
section anchors or data. No coordinate-to-time-zone catalogue is
admitted yet; observer time zone is chosen explicitly. The technical
calculation inputs and evidence remain UTC.

The unified scene removes the global-sphere heading, top reset button
and second camera disclosure. Its bottom-right overlay has overview
and position-at-observer presets and a logarithmic zoom slider linked
to the existing camera. It neither creates a local-sky canvas nor
hides any layer. The initial fit uses the actual outer-ring display
radius and a slightly larger viewport fraction; a bounded 1.25x
preferred supersampling and denser schematic reference grid improve
initial detail without raising the existing drawing-buffer or native
sample budgets. The left disclosure wraps within its rail. Real
tablet visual acceptance and the new guest policy activation are still
required. Private DEM and interpretation services remain separate.

### Navigation icon controls — candidate 20261210014

The shared fixed outline icon catalogue supplies globe overview, observer
centering, zoom plus/minus, layer selection and timeline step/play/pause
controls. The compact camera overlay retains the exact logarithmic range;
step buttons move within the same bounded range and cannot alter the
observer or calculation. The overview and observer buttons are actions,
not an inaccurate selected-state indication. All icons have localized
accessible names and titles; detailed analysis tabs retain text labels.
The duplicate bottom-left information disclosure is removed. Technical
notes are in the existing result information tab, while real Cesium and
basemap attribution remains readable without opening another menu. No new
map library, geolocation request, permissions or numerical calculations.
Reference conventions: Google Maps JavaScript API controls and MapLibre
GL JS NavigationControl/GeolocateControl. Observer centering does not
request device location. A working north compass and fullscreen control
remain separate future navigation functions, not decorative controls.

### Local overview HUD — candidate 20261210015

The unified calculated scene presents a separate screen-space circular
navigation overlay on the local, downward-looking camera. It preserves
map gestures in the open centre and can be disabled in the existing
layer menu. Its inner band projects the admitted observer's WGS84 ENU
horizontal directions through the actual perspective camera at the
observer. Cardinal directions and exact body ticks therefore follow
camera rotation; the circle is a directional diagram, not a physical
radius. Near-edge-on, upward-looking, invalid or global camera states
do not display a misleading map-bound compass. The initial local HUD
supports the topocentric geometric observation mode only.

The exact active UTC frame supplies all altitude and azimuth values.
Below-geometric-horizon bodies have subdued dashed markers, not an
assertion about terrain visibility. A body with undefined azimuth is
listed separately without a fabricated direction. Crowded symbols are
spaced with leaders to their unchanged angular ticks. Selecting a
symbol uses the existing authorized object ID and linked selection.
The outer band is independently governed by the existing astrology and
zodiac controls and the validated thematic frame. Its scale is ecliptic
longitude, increasing counterclockwise, not map azimuth. When the
selected house system is available, ASC is anchored at the left;
otherwise the independent zero-longitude reference is at the left.
The selected tropical or Lahiri zodiac, house divisions and ASC/MC
come from the existing server data. No astrology grant, missing
payload or invalid thematic frame means no outer horoscope ring.

No new canvas, WebGL context, ephemeris, numerical service, external
request, database schema or authorization grant. Native SVG presentation
uses the same scene, time and object identities. The overlay lifecycle
is tied to the existing workspace abort signal. New checks cover camera
projection, label collisions, exact frames, separate longitude/house
scale, contextual controls and a real unified renderer browser fixture.
The new local UI requires browser and tablet acceptance; the previously
qualified 014 source and published 012 archive remain separate.

### Observer-centered ring placement — candidate 20261210016

The local HUD now centers both rings on the existing observer marker's
actual screen projection, not the center of the camera field. Its
schematic radius fits within the field and the unobstructed space around
the camera controls. Field or control resizing and camera movement
recompute placement. If the observer is off screen, occluded, the map
is hidden, or too little room remains for a useful diagram, the HUD
is hidden; recentering restores it. No change to observer coordinates,
camera navigation, source data or physical scene digests.

Sky symbols show signed geometric altitude directly when the display
scale permits readable labels. Compact views keep the body glyphs and
show the selected body's azimuth, altitude and, when authorized and
visible, zodiac longitude in a single contextual readout. Undefined
azimuths remain separate, outside the drawing area. House numbers and
ASC/MC labels occupy a dedicated outer band. Stale clicks on an object
from a previous time frame are refused. Browser coverage includes
projected center, camera rotation, panning, current-frame selection,
the separate horoscope grant and cleanup. The pure geometry is split
into a bounded presentation helper.
