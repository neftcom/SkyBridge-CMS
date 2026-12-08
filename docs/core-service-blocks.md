# Optional core service blocks — development contract v2

A core service block is a trusted, optional technical library in the CMS distribution. It is not a page block, application module, vendor package, new CMS engine or a browser plugin. The existing core service registry remains the only service namespace. An application declares the service ID in its existing manifest `uses`; `requires=[]` still prohibits peer dependencies.

The deployed registry `system/core/service-blocks.json` contains known service contracts (format 2, ID, API and version, typed `operations`, explicit `dependencies`, plus the deployment-owned `selected` list). The executable entry lives at `system/core/service-blocks/<id>/service.php`; optional `sources` lists companion PHP basenames in the same directory. The core verifies every declared member before loading the entry and its companions in declared order. No peer include or independent code discovery. The loader accepts only registered IDs, requires a canonical readable file, and loads it on first use; no dynamic path, uploads, AI-selected PHP or remote downloads. A known contract may be absent from a thematic distribution or installed but not selected. Both unavailable and disabled blocks fail closed; unrelated CMS functionality does not load them. The existing module health file projection includes required block entries. This is not a sandbox or a signature verifier: code is trusted only as part of the existing verified CMS distribution.

Geometry provides domain-neutral mathematical tools. Consumers use its declared operations without duplicating numerical formulas. The current block catalogue defines compatible versions and operation contracts; it can be extended for other domains under the same rules.

The open CMS edition is a composition of the full common engine, not a feature-reduced core. Keep approved open technical blocks such as geometry, even when their first consumer is thematic. Exclude only specifically reviewed closed components and their private content; verify dependency closure. A physical zero-block installation is an independence test, not the intended open CMS inventory.

## Release ownership, localization and consumer boundary

A core release defines the compatible set of known technical blocks and their API contracts in the single deployment-owned catalogue. The set may change between core releases. A verified distribution provides the selected compatible subset, and a site may select only an allowed, dependency-closed subset of that distribution. Compatibility is determined by the declared block and operation API versions, not by a shared product name or an arbitrary downloaded package. Changes to the supported set or its contracts are coordinated with the core release and reviewed using the existing release/update machinery. A block is a library of reusable tools: formulas, numerical methods, geometry, data transformations, visualization algorithms and other pure technical operations. It is not an application, a page template or an independent administrative subsystem.

A block must not know, enumerate, register or depend on consumer modules. The dependency is from a module to the core service contract: the module declares its direct requirements in its manifest and the core validates presence, selection, compatible API/version and operation versions before installation, update and activation. Direct dependencies on other technical blocks remain explicit and validated by the core. Any reverse view of consumers is derived by the core from module manifests only when needed for diagnostics and safe composition changes; no reverse links or module-specific logic are stored in a block.

Technical blocks have no own localization dictionaries or language selection. Their operations return language-neutral identifiers, typed numbers/values, structured geometry or visualization primitives, and stable error codes; changing the site language cannot change a calculation. The core owns the localized administrative names, descriptions, operation/parameter labels and diagnostic messages for the supported block catalogue, using the existing core localization mechanism. Application modules own the localization of their application-specific terminology, result explanations and workflow messages; templates own presentation. A reusable visualization may return neutral labels/identifiers or take explicitly supplied display labels, without looking up a locale or embedding a language catalogue. Technical metadata and stable IDs are not translations.

The intended administrative surface belongs to the core: a read-only inventory of known/installed/selected blocks, versions, operations, required technical dependencies and compatibility/availability checks, with settings only where already declared. It may show consumer requirements derived from module manifests, but it does not create dependencies or duplicate the existing setup, composition, configuration and update mechanisms. The existing core services page now projects the read-only inventory and six-locale catalogue labels in source. It derives requirements from module manifests and does not change deployment/site selection. Browser and target-runtime acceptance remain open. Do not add localization directories to blocks or a separate block package manager.


## Technical block roadmap and implementation scope

This standalone distribution contains Geometry 0.1.13, Position 0.1.30 and Astronomy 0.1.25 (API 1), as declared in the [authoritative service catalogue](../system/core/service-blocks.json). Position owns geographic reference systems, geodesy, civil time, projections, maps and terrain. Astronomy owns physical celestial and observer computations. Both use the declared Geometry/Position dependencies. The common visualizer renders authorized data. No thematic application or rules are bundled; no provider data is admitted by this source transfer.

### Prospective thematic service catalogue and ownership

The mandatory CMS foundation must remain subject-neutral and operable with zero optional blocks. Extend the existing typed internal API with independently selectable reusable technical services, not with a separate application platform. The following roadmap is architectural direction, not a declaration of installed providers or a commitment to implement every candidate. Only the deployed service catalogue is authoritative for runtime availability.

| Candidate service ID | Responsibility | Roadmap status |
|---|---|---|
| `geometry` | Domain-neutral vectors, matrices, geometric and spatial topology, intersections, projections in abstract coordinate space. | Existing; qualify |
| `position` | Terrestrial coordinates, geodesy, civil time/time scales, geographic projections, maps, elevation, terrain and observer location. | Existing; qualify |
| `astronomy` | Physical celestial coordinates, ephemerides, motion, visibility, observer transformations and celestial events. | Existing; qualify |
| `numerics` | General interpolation, integration, numerical equation solving, optimization, convergence and error estimation. | First expansion; review overlap |
| `statistics` | Probability, descriptive/inferential statistics, correlation, regression, uncertainty and reproducible analysis. | First expansion |
| `graphs` | Abstract graph relations, connectivity, paths, networks and dependency analysis. | First expansion |
| `time-series` | Ordered observations, resampling, trends, seasonality and time-series models. | First expansion; review overlap |
| `signals` | Signal filtering, transforms, spectra and sampling methods. | Subsequent candidate |
| `physics` | Physical quantities, mechanics, optics, electrical and thermal models. | Subsequent candidate |
| `chemistry` | Chemical compositions, reaction and substance balances. | Subsequent candidate |
| `geology` | Geological structures, stratigraphy, borehole and subsurface models, geological sections. | Subsequent candidate |
| `engineering` | Reusable engineering calculations, loads, strength and hydraulics. | Subsequent candidate |
| `energy` | Energy balances, conversion and efficiency. | Subsequent candidate |
| `economics` | Economic models, indicators and scenario calculations. | Subsequent candidate |
| `finance` | Cash-flow models, discounting and reusable financial mathematics. | Subsequent candidate |
| `logistics` | Allocation, scheduling and route optimization models. | Subsequent candidate |
| `linguistics` | Linguistic analysis, morphology and text alignment. | Subsequent candidate |
| `knowledge` | Formal logic, ontology relations and inference algorithms. | Subsequent candidate |

Do not register speculative IDs in the runtime catalogue, ship empty providers, or imply these domains are implemented. The candidate names are planning identifiers only; validate final IDs against the current registry and manifest grammar before implementation (in particular the proposed time-series name). Before selecting a new block, establish concrete reusable operations and consumers, audit overlap with existing core and block operations, define its direct dependency DAG and compare reviewed existing libraries against an in-house implementation. An existing operation has one authoritative implementation: extract shared formulas only when justified by reuse; preserve or deliberately version the consuming contracts. In particular, audit Numerics against Geometry and Statistics, Time Series against Statistics and Signals, and domain routing against Graphs/Position before allocating operations. Do not duplicate geographic or terrain math in Geology, celestial math in application-specific interpretation, optimization kernels in Logistics, or the scheduler in any block.

Common storage, data selection, ACL, accounts, files, search, format services, constructor, editor, visualizer, localization, network access, AI, events, backup/restore and execution scheduling remain core responsibilities. Application modules own domain workflows, persisted domain records, application-specific terminology and interpretation. For example, a geology application combines Geometry, Position, Statistics and Geology to calculate a cross-section; the shared visualizer displays it. An astrology application may consume physical Astronomy results but owns its distinct traditional interpretations; no astrology package is admitted into the open CMS by this plan.

Every admitted block must have a reviewed identity/API/version, a declared typed operation catalogue (including exact operation versions, required fields and results), units, precision, validity domain and error semantics, direct dependencies and pinned provider/data provenance where applicable, resource limits, reference vectors and regression tests. Document the execution modes actually supported (scalar/batch, synchronous/scheduled/remote through the common calculation service only when explicitly declared), localization through the core and the independently approved AI/external access projection. Absence of such approval means internal use only. No raw database, arbitrary network, provider secrets, peer module access or automatic code acquisition. Use the existing verified deployment, composition, calculation and vendor-review infrastructure. Each new executable source file follows the current size policy.

See [Unified API reference](core-api-reference.md) for the actual core and implemented block operations, schema sources and transport boundaries; synchronize the reference whenever an operation or contract changes.

## Common visualization editor — core ownership

The general visualizer is an independent functional subsystem of the common core, available even when no optional technical blocks or applications are installed. It consumes authorized static or dynamic datasets: database projections, core and application data, technical calculation results, or file-derived data. It owns visual scenes, visual bindings, general primitives, labels, layers, charts, diagrams, tables, timelines, map presentation, 2D/3D views, interaction, rendering and export integration. It does not define the database structure or selection policy (constructor), author site templates (editor), or perform domain calculations (technical blocks). It may be invoked directly, embedded in a template, or composed with a constructor placement via the same core data contract. Use shared access, revision, file, format, localization and event services. See [architecture.md](architecture.md). The foundation is implemented in the common core; see [visualizer.md](visualizer.md). Advanced views and integration remain open.

A technical block supplies neutral numerical data or geometry, e.g. vector coordinates, intersections or projected points. Applications select domain operations and prepare authorized data through the core. Templates supply styles. No independent renderer, generic format engine, peer-module dependency, or localization inside the technical blocks.

A site theme profile selects compatible core service blocks, autonomous application modules, settings and a template. Validate known IDs, versions, dependencies and the whole candidate before atomic switch using the existing release/update machinery. A profile change preserves private records, access, histories and explicitly retained settings.

## Composition and selection

The catalogue now separates known, installed and selected technical blocks. `cms_core_service_block_state` reports ready, disabled, missing, invalid or dependency_unavailable; code presence is separately available. Existing module runtime gates (individual/batch), activation and diagnostics evaluate declared `uses` against this state. Unknown services are still rejected by the ordinary manifest validator. A disabled library is not loaded, including when its bytes are present.

The setup section of each registered theme's `template.json` is the canonical composition recipe: exact service API/version pins, required module versions, activation flags and initial settings/placements. It is not a second installer, a site identity or a module state registry. `php system/cli/composition-profile.php list` and `review base-minimal` / `review PROFILE` inspect the source candidate. `review PROFILE --installed` additionally reads existing requested module state; active/unknown consumers block removing required blocks. A plan returns the candidate catalogue, not a live write. The ordinary signed release/update workflow must apply the verified composition while the site is offline; no web/AI code selection or automatic module disabling. Existing installed data and the current site selection are unchanged. Full offline apply/rollback, profile-aware packaging, admin UI, explicit state management and release qualification are still open. Source candidates do not prove availability of runtime provider data, public activation, licensing or actual theme rendering.



## Thematic blocks extend the core API

Three layers: universal CMS core; optional thematic service blocks; autonomous application modules. Profiles select the composition and theme, not a fourth runtime. Blocks register typed versioned operations as `block.<id>.<operation>` in the existing core API catalogue. The core dispatcher executes scalar, batch and read graph calls, rejects disabled/absent providers, and validates arguments/results. A consumer module must declare both its block in `uses` and its operation/version in `api_operations`; cross-module calls remain forbidden. `api.php` is a fixed, deployment-owned adapter returning exactly the declared closures, not a path or callable supplied by a request. First implemented operations: `block.geometry.normalize`, `.separation`, `.circle_points`. Initially only pure read operations with no database, network, actor, AI or browser authorization grant are supported. Existing low-level numerical functions are retained as an in-process technical interface until their consumers can be moved to suitable batch operations; no duplicate formula. Block-to-block dependencies are explicitly declared, versioned and cycle-checked through core; see the dependency contract below. Access-scoped/write block operations require a separate reviewed core contract. Additional provider integration, signed profile-aware installation and admin UI remain open.



## Installation and update requirement contract

Each module that lists an optional thematic service in its existing `uses` must declare exactly one matching `core_blocks` entry, e.g.:

```json
{
  "requires": [],
  "uses": ["geometry"],
  "core_blocks": {"geometry": {"api": 1, "min_version": "0.1.0"}},
  "api_operations": {"block.geometry.normalize": 1}
}
```

The example is a fragment, not a full manifest. No peer-module dependencies. API generation must match exactly; the installed semantic version may be at or above the declared minimum with that API. Each declared operation version must match exactly. A missing, disabled, invalid, old or API-incompatible block stops the installation. Do not execute provider code or fetch missing blocks automatically. Catalogue and release inventory remain deployment-owned.

The same gate validates module ZIP review (read-only), locked stage and schema preparation, fresh site setup, runtime activation and the full distribution's database update plan. A distribution candidate must have all included or carried-over module manifests valid and all their declared requirements satisfied, even for inactive modules: this conservative install/update policy avoids silently deploying unusable packages. A neutral site may leave deployed optional modules inactive and select no technical blocks; the full distribution must still provide compatible code for bundled modules. Do not delete retained data to resolve a conflict. The update plan includes deterministic block contract/file digests and consumer requirements, binding the existing plan ID to them. Folder updates stage the actual post-update code and templates, including retained extensions, before the existing database plan. Server agent and code-only update already use this candidate database plan. No new updater or installer. A consumer declaring geometry API 1 must pin a compatible minimum release and the exact operation versions.

Fresh/upgrade module archives must not use this metadata to write into the core. Installation of new blocks as part of a separately verified composition, a full release build, and browser/server-agent end-to-end acceptance remain open. No automatic migration of development-era declarations. The current source and candidate release inventories are not a signed deployment.





## Unified template-owned setup and site selection

A theme's single `template.json` now combines its presentation contract and `setup` declaration (core API, exact block pins, module API/min_version/activate, localization, sections and module placement parameters). There is no separate composition JSON or generated edition-specific settings copy. Initial setup chooses a theme or manual base-minimal and prepares schemas/activates explicitly selected components before applying placements through the existing writer. The distribution `selected` list remains the verified code availability ceiling; the site stores a subset in the logical `site-profile.json` record and optional module activation in `module-state.dat`. Full update planning validates the candidate distribution and live site selection; schema maintenance may migrate disabled modules using verified distribution code without activating them. Ordinary theme changes do not reapply the recipe. The explicit revision-bound additive reconfiguration plan applies selected validated changes, preserving data, grants and secrets. Physical package acquisition/removal, general per-component settings contracts and native browser/rollback qualification remain open.


## Versioned technical block dependencies

The current catalogue format is 2. Every block has a `dependencies` map (empty for an independent block); format 1 is no longer accepted in development. A dependency names a registered technical block, exact API generation, minimum semantic version and exact versions of the operations it may invoke. Example fragment for a hypothetical consumer (not an installed position or astronomy implementation):

```json
{
  "dependencies": {
    "geometry": {
      "api": 1,
      "min_version": "0.1.0",
      "operations": {"normalize": 1}
    }
  }
}
```

Dependency operation names are local to the target block; the existing API uses `block.geometry.normalize`. No dependency on an application module, arbitrary PHP path or transport is accepted. Unknown blocks, missing declarations, self-dependencies, cycles, incompatible minimum releases/API and unknown or mismatched operation versions are rejected as catalogue errors before provider execution. Code availability and activation are evaluated separately for the complete dependency closure. An unavailable or disabled prerequisite blocks its consumers transitively and retains the underlying diagnostic reason. Unrelated services do not load optional code.

The complete dependency closure must be explicitly present in deployment and site selections; a theme pins every selected block at its exact version. Review reports missing dependencies rather than silently activating them. The canonical order is dependency-first and deterministic; diamond dependencies are evaluated once in the graph traversal. Module health includes transitive code members; distribution preflight binds contracts and file bytes, installation and live-site preflight reject incompatible selections, and the existing manifest reconfiguration plan expresses required actions and applies them in dependency order. A module only declares its directly used services and operations, not redundant transitive dependencies.

Inside a trusted block, scalar, batch and read graph API calls may invoke only declared direct dependency operations at the pinned version; transitive readiness does not grant a direct call. Calls to unrelated operations, module operations, owner/account/browser-write APIs and direct provider dispatch or peer loading are refused at the reviewed API entrypoints. The source gate checks declared executable members and direct peer functions/includes and representative forbidden core calls. These are architecture guards for trusted deployed PHP, not a sandbox or proof against arbitrary malicious code. No new production thematic block is introduced; geometry retains its existing public internal read operations and in-process numerical interface for the current application consumer. Access-scoped/write block operations, non-pure dependencies and physical package lifecycle remain separate development packages. Typed configuration is described in the current component settings contract.



## Typed configuration

Optional block `settings` declares a version and non-secret scalar fields. Values are applied by the common component settings writer and passed into each pure provider as a second argument, with the same core read snapshot inherited by nested dependencies. No actor, database handle or write grant is supplied. The current geometry block remains unchanged and has no invented settings. See [component settings](component-settings.md). The target update preflight validates stored settings for selected blocks; a missing or incompatible settings contract is rejected without deleting retained configuration.

## Registration for common calculation execution

A pure block operation may opt in using a `calculation` declaration (format 1, data_revision, units, precision, step_items). The core registers it in the existing API; it is not a new block or a second formula provider. A module consuming the execution service declares `calculations` and the facade operation/version as well as the actual technical operation and block pins. The direct dependency boundary is preserved. Geometry's three operations are registered without changing their numerical formulas. The shared core can run with an empty technical block catalogue. See [calculations](calculations.md).

A pure calculation may declare typed continuation state and an exact max_steps budget; step_items is 1, the checkpoint is injected by core and the typed done/checkpoint/value result is committed through the existing scheduler. Continuing operations are scheduled-only; a user cannot supply internal checkpoint state. The same operation may run on an explicitly selected trusted remote executor when deployment permits it. The block has no network credential, scheduler or file access; completed result exports use the common private file service. See [calculations](calculations.md).


## Deployment-owned data assets

An optional block descriptor may declare `assets` as a nonempty unique list of local JSON basenames (lowercase letters, digits, underscore and hyphen; no paths, executable files or traversal). The existing fixed-path file projection checks these files alongside `service.php` and `api.php`: missing, symlinked or unreadable assets prevent readiness and activation, appear in module health and are bound by the distribution preflight digests. The block owns the data schema and validation; assets cannot add executable handlers, select arbitrary code or grant external API access. A reviewed local vendor candidate may be loaded by its trusted adapter only after verification of the full pinned inventory; no arbitrary peer include or runtime package download. The catalogue itself never loads provider code. No new installer.

## Lossless numerical dependency transport

Geometry 0.1.1 adds internal operation `normalize_exact` v1. A finite binary64 angle is transported as a validated decimal string (including scientific notation); outputs use 17 significant digits so that conversion back to binary64 reproduces the existing in-process geometry results. Overflow, nonzero underflow to zero, malformed strings and non-string values are rejected. This is floating-point transport parity, not a guarantee of mathematical exactness. In particular, the pre-existing unsigned floating-point kernel may return 360 for a negative tiny angle rounded at the circle boundary. The exact unsigned operation preserves that behavior; the signed operation first reduces modulo 360 and preserves canonical small signed values without adding 180. The existing display `normalize` operation still rounds and maps the rounded boundary to zero. The three existing scheduled calculation contracts are unchanged; `normalize_exact` has no calculation registration and no automatic HTTP or AI exposure. A technical consumer declares its operation dependency in the existing block manifest and invokes it only through the guarded core dispatcher. Cache lifetime belongs to a single bounded request, not the site or user session. Measure native database and dispatcher overhead before replacing a qualified fast in-process numerical path.

## Geometry — general spatial tools

Geometry has no technical-block dependency and owns no geographic, celestial-frame, astrological or rendering policy. Its internal typed read operations are registered in the existing catalogue (API 1). The open edition retains this block. No new calculation scheduling, HTTP, Android or AI grant is implied by a typed internal API declaration.

- `circular_partition`: caller-ordered sector starts and test angles in degrees, within [0,360] (360 is a boundary alias retained for floating-point parity). Two to 128 sectors, up to 4096 angles. Positive widths, caller's nonnegative minimum width, one positive winding with 1e-7 degree sum tolerance, inclusive start/exclusive end and one-based result indices. Empty angle list validates only. The block owns the sector arithmetic; the application owns the number of sectors, chosen convention and minimum width.
- `vector_metrics`: equal dimensions 2 or 3, addition/subtraction, dot, cross (3D result, planar cross is its z component), Euclidean norms and distance, unit vectors, projection of a on b, unsigned angle in degrees. A zero vector has no unit direction or angle; undefined direction/projection is an empty vector and undefined angle is null.
- `matrix_product`, `affine_transform`: 2x2/3x3 row-major matrices, column-vector convention. Forward y=Mx+t, inverse x=M^-1(y-t); up to 4096 points. Forward singular matrices are allowed for projection. Inverse uses scaled partial pivoting and rejects normalized pivots <= 1e-12 or infinity-norm condition estimate > 1e12; no general-purpose symbolic algebra or guarantee of inverse accuracy near those limits.
- `spherical_to_cartesian`, `cartesian_to_spherical`: right-handed abstract spherical coordinates, longitude measured from +x toward +y in degrees, latitude from the equatorial plane, nonnegative radius, polar longitude undefined and both angles undefined at the origin. No datum, Earth radius, time, celestial frame conversion or cartographic projection.
- `line_line_2d`, `line_plane`, `plane_plane`, `line_sphere`, `plane_sphere`: infinite lines, planes and positive-radius abstract spheres, common caller coordinate units. Normalize nonzero directions/normals; signed line parameters are distances along unit directions. Exact computed degeneracies return explicit state (parallel/coincident/contained/tangent); nonzero normalized determinant or cross norm <= 1e-12 returns near-parallel. Radial difference within 1e-12 times the larger radius/distance returns near-tangent unless computed values are equal. Indeterminate states withhold coordinates; indistinguishable roots return indeterminate-resolution. Plane/plane returns one point and unit direction, plane/sphere returns the circle center, normal and radius. These are binary64 candidate kernels, not exact predicates, robust arbitrary-precision topology, bounded ray/segment clipping or mesh Boolean operations.

Spatial decimal inputs accept finite binary64 values transported as decimal strings; nonzero component magnitudes are bounded to [1e-100,1e12]. Derived finite outputs may fall outside this input envelope. Coordinates, matrices and radii share the caller's units; do not infer a unit or coordinate reference system. No claim of mathematical exactness, especially for large offsets, cancellation, tiny intersections or ill-conditioned data. Existing normalize_exact continues to accept its full finite binary64 domain. New operations deliberately reject wrong dimensions, invalid values and unbounded input lists; no silent normalization of a bad partition or guessed direction.


Qualification uses numerical round trips, vector/matrix examples, intersections, invalid/degenerate inputs and application snapshot regressions. Independent accuracy, conditioning, native resource and target-browser/load acceptance remain required.


### Current Geometry operation inventory

| Operation | Contract version |
|---|---|
| `normalize` | 1 |
| `separation` | 1 |
| `circle_points` | 1 |
| `normalize_exact` | 1 |
| `circular_partition` | 1 |
| `vector_metrics` | 1 |
| `matrix_product` | 1 |
| `affine_transform` | 1 |
| `spherical_to_cartesian` | 1 |
| `cartesian_to_spherical` | 1 |
| `line_line_2d` | 1 |
| `line_plane` | 1 |
| `plane_plane` | 1 |
| `line_sphere` | 1 |
| `plane_sphere` | 1 |
| `polygon_topology` | 1 |
| `polygon_clip_slab` | 1 |
| `spherical_polygon_topology` | 1 |
| `line_ellipsoid` | 1 |
| `sphere_tangent_cones` | 1 |
| `sampled_extrema` | 1 |
| `tangent_cone_contours` | 1 |
| `tangent_cone_contours_refined` | 1 |
| `disc_overlap` | 1 |
| `mesh_camera` | 1 |
| `polar_points` | 1 |

## Core-managed immutable block datasets

An operation may declare dataset_fields in its deployment-owned typed contract: a nonempty proper subset of the required inputs with no automatic scheduling or external API grant. Geometry affine_transform v1 binds matrix and offset. The providers receive the same existing typed values, never PDO, paths, files, dataset credentials or arbitrary runtime code. The declaration is validated with the operation catalogue. No changes to the earlier numerical contracts or storage schema.

The shared core adapter system/core/block-datasets.php accepts a version-1 JSON envelope of at most 2 MiB:
- format (integer 1), operation (exact block operation ID), version (current operation version);
- provenance (source label and independently reviewed original source sha256; labels are not fetched);
- data (exactly the declared bound fields);
- probe (remaining typed operation inputs, for a semantic validation call).

The operator supplies the independently reviewed SHA-256 of the entire envelope. Review checks bytes, size, structure, exact operation version and field types without provider execution. Installation checks selection/availability, executes the typed probe in the existing dispatcher, and stores the original immutable bytes transactionally in the existing private logical record store (service-data/<block>/<envelope-sha256>.json). Identical installation is idempotent; a conflicting or corrupted record is refused. Inspect/run verify the exact bytes and current contract on every load. Run uses the same typed operation and snapshot, rejecting a caller attempting to replace any bound field. A disabled or missing block cannot execute; the data is retained. The metadata and probe validate identity and operation acceptance, not independent source authenticity, geodetic accuracy or licensing. No new SQL schema, physical data directory, parallel dataset engine, HTTP, AI, Android or module-private grant.

Owner-operated shell CLI (initialized site required except review):
- php system/cli/block-dataset.php review FILE SHA256
- php system/cli/block-dataset.php install FILE SHA256
- php system/cli/block-dataset.php inspect OPERATION SHA256
- php system/cli/block-dataset.php run OPERATION SHA256 INPUT_JSON



The common dataset lifecycle uses the existing private logical record store and backup mechanism. Qualification remains open for external datasets and optional providers.


## Position — terrestrial geodesy

Position exposes typed internal read operations through API 1 and declares its direct Geometry dependencies in the current catalogue. Only the core dispatcher mediates dependencies; no peer includes, foreign PHP calls, new database, UI, network or automatic external grant.

- ellipsoid: WGS84 (EPSG ellipsoid 7030, a=6378137 m, 1/f=298.257223563) and GRS80 (EPSG ellipsoid 7019, a=6378137 m, 1/f=298.257222101). A model alone does not establish a datum, epoch or frame realization. The operations use the explicitly selected ellipsoid and same Earth-fixed frame throughout; no conversion between WGS84, ITRF, PZ-90, ETRS89 or other datums is implied. WGS84 geographic 3D/ECEF correspond to EPSG:4979/4978 when the caller uses that frame; named latitude/longitude fields remove axis-order ambiguity.
- geodetic_to_ecef / ecef_to_geodetic: right-handed ECEF XYZ in metres, x at Greenwich/equator, y at 90E/equator, z toward north. Degrees and ellipsoidal (not orthometric) height in metres; height range [-10000,100000000], bounded XYZ components <=2e8 m, binary64 decimal transport. Inverse rejects the center and deep-interior/unsupported heights, returns null longitude on the polar axis, never invents longitude. Geocentric angles and radial distance use the abstract spherical geometry operations (ecef_to_geocentric / geocentric_to_ecef); origin angles undefined.
- local_frame: same-frame ECEF <-> local east/north/ellipsoidal up (ENU), metres; explicit origin latitude/longitude/height, longitude fixes polar orientation. The affine matrix application/inversion is delegated to geometry. This is not a celestial horizon/refraction calculation.
- geodesic_inverse v2 / geodesic_direct v1: bounded ellipsoid-series calculations; forward azimuths clockwise from geodetic north (including arrival, not reverse bearing). See the current antipodal and ambiguity handling below. No spherical substitute for a failed ellipsoidal solve.
- project / unproject: EPSG:3857 spherical pseudo-Mercator with square tile bounds (latitude ±85.0511287798066 degrees), and EPSG:3395 ellipsoidal World Mercator within published area of use 80S–84N. WGS84 longitude/latitude only, output easting/northing metres. Reject out-of-domain coordinates; do not silently clamp poles. Longitude inputs [-180,180], canonical result [-180,180), +180 maps to -180; no wrap of arbitrary invalid input. Geographic seam splitting is described below. Neither Mercator is a polar projection or geodesic distance metric.

References: Vincenty, T. (1975), Direct and inverse solutions of geodesics on the ellipsoid with application of nested equations, Survey Review 23(176), 88–93; EPSG:3395 https://epsg.io/3395 and EPSG:3857 https://epsg.io/3857. Numerical fixtures, inverse/forward round trips, seam/pole guards, dependency and existing astronomy regressions require candidate qualification. Independent accuracy and conditioning checks, wider CRS coverage and verified official geoid assets remain open; the following subsections define the current inverse, grid, frame and vertical contracts. No maps block.


## Position — inverse geodesy and standard grids

The inverse geodesic operation v2: its distance is returned for exact antipodes and symmetric near-antipodal points. The existing ellipsoid series is reused. For near-antimeridian endpoints, bracket the residual using the complementary auxiliary longitude; for exactly opposite latitudes solve the bounded Clairaut constant when the auxiliary arc equals pi. At a pole use the meridian distance and azimuth convention relative to the supplied meridian. Unique solutions return state ok and one forward azimuth pair; ambiguous/antipodal cases return distance and two alternatives where finite, no guessed primary pair; opposite poles have infinitely many solutions and an empty alternatives list. Within a narrow numerical band around the symmetric branch threshold, state indeterminate_azimuth returns distance without a bearing. Coincident and unresolved cases remain explicit. This is a bounded Vincenty-series candidate, not an exact arbitrary-precision geodesic or a proof for all binary64 inputs. Retain independent GeographicLib comparisons and validate error near the branch cutoff; direct operation remains v1.

Project/unproject v2 additionally accept all WGS84 UTM EPSG:32601–32660/32701–32760 and UPS EPSG:5041/5042 (named easting/northing, metres). UTM uses the fourth-order Krueger n-series, central scale 0.9996, false easting 500000 m, south false northing 10000000 m; geographic bounds 0–84N and 80S–0, nominal zone ±3 degrees, with the Norway and Svalbard grid exceptions. Explicit adjacent boundary points are accepted. Standard_grid v1 selects UTM zone including those exceptions, UPS outside UTM limits, with +180 canonicalized to -180 (zone 1). UPS uses EPSG Polar Stereographic variant A, 0.994 scale and 2000000 m false easting/northing; accepted geographic domain 60–90 degrees in the corresponding hemisphere. Inverse longitude at the UPS pole is null. Mercator behavior is retained; one isometric latitude kernel is reused. No generic projection/provider library is introduced.

Split_antimeridian v1 accepts 2–2048 WGS84 geographic polyline vertices (named longitude/latitude degrees), removes adjacent duplicates, and cuts the shortest longitude interpolation of each sampled segment at ±180 degrees. Opposite seam labels are distinct output endpoints; no false connection across the map. A 180-degree ambiguous longitude edge or an exact pole is rejected. This is a geographic-coordinate linear interpolation, not a physical geodesic intersection, and does not claim general polygon clipping or topology. No maps block or rendering code.

Independent numerical references: GeographicLib 2.1 inverse geodesic and pyproj 3.7.2/PROJ WGS84 UTM/UPS transforms, named east/north axes; Karney, Transverse Mercator with an accuracy of a few nanometers (2011), DOI 10.1007/s00190-011-0445-3 (fourth-order series used here within the restricted grid domain); EPSG 5041/5042. Candidate fixtures require native qualification and retain the prior geodetic/Mercator regressions. Wider verified reference/datum coverage, official geoid resources, global/polar geodesic topology and further conditioning remain open. No automatic external calculation, Android, AI or public authorization.


## Position — frame epochs, vertical models and geodesic boundaries

The direct geodesic numerical kernel is reused by seam and area calculations; sampled and geodesic line cutting share seam classification and output assembly.

- helmert v1: explicit source/target frame and parameter definition identifier; EPSG small-angle position-vector and coordinate-frame conventions (1033/1032, time-dependent 1053/1056). Translation metres, rotations arcseconds, scale ppm, respective rates per decimal year; parameter reference epoch and coordinate epoch in [1600,2400], difference <=200 years. Evaluate the seven parameters at coordinate epoch; no assumed frame realization, official transformation lookup, deformation model or validity inference. Bounded translations <=100 km, rotations <=60 arcsec, scale <=10000 ppm, and the same effective bounds after applying rates; small-angle approximation, not the full rotation-matrix method. One matrix/offset for up to 512 ECEF points; inversion of the actual affine matrix via Geometry, not sign-negating parameters as an approximate inverse. Return the declared input/output frame IDs and epoch. Caller must verify parameter accuracy, area/time of use and provenance. 
- propagate_ecef v1: explicit frame and motion identifier, source/destination epoch and supplied XYZ velocities in metres per year (each component <=1000). Bounded constant-velocity propagation via the existing Geometry affine batch. This is separate from changing frames at the same coordinate epoch; no guessed plate velocities or time-system conversion.
- geoid_heights v1: explicit model ID, revision, horizontal frame, vertical datum and tide system (tide_free, zero_tide, mean_tide); caller provides a bounded regular tile of undulation metres (2–256 nodes per dimension, <=16384 nodes, nullable no-data, |N|<=1000 m). Rows south to north, columns eastward from west; steps at least 1e-9 degrees to avoid unrepresentable spacing and division overflow. A periodic grid covers 360 degrees with no duplicate seam column; a regional tile may cross the seam but cannot cover a full revolution. Exact poles have one physical value. Bilinear grid interpolation of valid contributing nodes, no extrapolation, no silently substituted zero. Up to 512 samples; explicit outside/nodata state. Sample-only mode or h=H+N / H=h-N with supplied height. The caller must provide coordinates/height in the stated reference frame and compatible tide system. Model identifiers are not proof of authenticity. No EGM96/EGM2008 or national geoid dataset is bundled or implied; no quasigeoid/normal height or tide conversion is claimed.
- geographic_bounds v1: latitude extrema of supplied sample points (<=2048), minimal circular longitude interval from largest excluded gap; canonical seam-side labels, explicit crossing flag. Tied gaps return ambiguous and no chosen bounds; longitude is undefined if all samples are exact poles. Not an extrema search on curved edges.
- split_geodesic_antimeridian v1: up to 256 points with unique shortest ellipsoidal edges; exact pole vertices and 180-degree ambiguous longitude edges refused. Reuse inverse and direct series and bracket the longitude seam root rather than linearly interpolate. Numerical root residual bounded, unresolved or ambiguous edges fail explicitly. Output is the same list of seam-separated geographic polylines as sampled split; no polygon clipping.
- polygon_metrics v1: up to eight rings and 256 total vertices (128 per ring, optional repeated closing vertex). Unique shortest geodesic edges, no exact pole vertex or exactly opposite longitude edge; coincident and unresolved edges refused. Ellipsoid surface integral along direct geodesics with bounded adaptive quadrature and polar-winding correction, perimeter from inverse geodesic distances. Each signed area uses the representative (-A/2,A/2] and CCW positive; holes require caller's opposite winding. Output area_m2 is absolute algebraic sum, not a validated filled/union area. Self-intersections may cancel; no topology, shell/hole containment, clipping or general robust-predicate claim. Conditioning or exhausted integration budget fails closed. Numerical series and quadrature approximations require independent reference/conditioning qualification; no arbitrary-precision area claim.

Independent fixture sources: PROJ 9.5.1 / pyproj 3.7.2 Helmert pipeline, GeographicLib 2.1 polygon and unrolled longitude references; EPSG 1033, 1032, 1053 and 1056; NOAA NGS ellipsoidal/orthometric height relation. No externally licensed code or grid dataset imported. Full reviewed reference dataset catalogue and model byte provenance/loading, global/polar geodesic topology, further conditioning and large-scale acceptance remain open. The generic visualizer and all authorization belong to the common core.


## Shared polygon topology and named geographic references

Geometry provides two generic internal planar operations. polygon_topology accepts a bounded polygon (first ring is shell, others holes; optional repeated closing point; up to 16 rings and 256 total vertices) and up to 512 query points. Returns original ring orientations and inside/outside/boundary classifications, validates short edges, self-intersections, backtracking, hole containment and overlap. Hole orientation is not a validity precondition. Predicates use a coordinate-relative binary64 distance band, not exact topology; near-degenerate geometry can be refused, and boundary means within the documented band. polygon_clip_slab normalizes shell/hole winding, clips directed edges to min_x/max_x, connects cut chains on the slab edges and reconstructs separate components with associated holes. It verifies the output topology; tangent-only intersections have no area, while ambiguous branch nodes, touching components or near-degenerate remnants fail explicitly. Outputs open rings, CCW shell/CW holes. No geographic assumptions, geodesic or rendering policy.

Position provides a finite reference_catalog with explicit named axes: WGS84 ensemble geographic 2D/3D/ECEF, ITRF2014 and ITRF2020 geographic 3D/ECEF, existing Mercator/UTM/UPS projection IDs; no identity assumption between WGS84 ensemble and precise frame realizations. registered_frame_transform applies pinned EPSG:9991 (revision 2022-06-21, reference epoch 2015) to EPSG:7789 ↔ EPSG:9988 ECEF, using the existing Helmert kernel and declared source/target pair. Parameters in metres and ppm are converted from the published mm and ppb; authority accuracy is metadata, not a guarantee of observations/epoch/deformation accuracy. No generic EPSG registry, WGS84-to-ITRF identity assumption, arbitrary frame chaining or replacement by later ITRF updates. Sources: https://epsg.io/9991, https://epsg.io/7789, https://epsg.io/7912, https://epsg.io/9988, https://epsg.io/9989.

Geoid metadata identifies EGM96 (EPSG:5773, 15-minute) and EGM2008 (EPSG:3855, 2.5-minute) NGA-derived PROJ-data grids (public-domain according to upstream README; https://cdn.proj.org/ and https://github.com/OSGeo/PROJ-data/blob/master/us_nga/us_nga_README.txt). Both explicitly external-unbundled. Existing geoid_heights remains the single interpolation kernel; no fabricated official data, runtime download or automatic vertical datum transformation.

Position polygon_topology and split_polygon_antimeridian delegate topology and slab clipping to Geometry >=0.1.3 via the two exact operation pins. Position owns the longitude chart: sequential unwrapping with shortest longitude changes, hole alignment with the shell, chart span strictly below 180 degrees, no pole vertex or global winding. Points are aligned to the same chart. Seam clipping preserves opposite ±180 labels, holes and disconnected pieces. Straight longitude/latitude edges only; not geodesic polygon topology or a spherical union/intersection solver. Global and polar topology or numerically ambiguous cases remain explicit limitations. Existing polygon_metrics still calculates ellipsoidal geodesic ring metrics; its different edge interpretation is intentional and must not be mixed with the linear chart topology without a reviewed approximation. No maps block, parallel renderer, new external grant or scheduling path.

### Offline NGA geoid data preparation

Use the development tool `docs/tools/prepare-position-geoid.py` with optional Python rasterio/NumPy/GDAL, and an independently reviewed local file and SHA-256. It reads the current Position catalogue through the existing CLI PHP API, validates the expected WGS84 global point-grid layout, checks optional duplicate seam columns, extracts a bounded south-to-north tile across the longitude seam, validates the selected polar row, preserves no-data, and emits a source-byte digest and tile payload digest. It does not install a runtime provider, select an unverified dataset, grant a network permission, or calculate heights in parallel with Position. The operator must independently verify model provenance, tide-free convention and the expected digest; the tool checks bytes against that digest rather than treating a filename as proof.

Example (indices are zero-based, south row counted from -90, west column from the raster's first node):

```sh
python3 -B docs/tools/prepare-position-geoid.py --model EGM96 \
  --file /trusted/grids/us_nga_egm96_15.tif --sha256 REVIEWED_SHA256 \
  --south-row 360 --west-column 1439 --rows 3 --columns 3
```

Pass the output input object with direction and points to geoid_heights v1 using the existing authorized typed API. The receipt is external preparation evidence, not proof of authenticity of a subsequent caller-supplied payload. An explicitly reviewed tile can also be installed using the common dataset contract below; automatic dataset discovery, global indexing and tile selection remain open.

Qualify actual upstream geoid assets and the local preparation tool against reviewed source bytes and independent interpolation fixtures. No runtime network or automatic data installation.


## Spherical polygon and ellipsoid contour contracts

Geometry spherical_polygon_topology v1 is domain-neutral: a center vector selects an open hemisphere, each ring is an ordered list of nonzero 3D direction vectors, and points are query directions. Unit normalization and a right-handed gnomonic chart map minor great-circle arcs to straight planar edges. All vertices must have dot(center, vertex) >=0.001 after normalization; zero-length/near-antipodal arcs, degenerate or self-intersecting rings, and invalid or touching holes are refused. Reuse the same planar topology validator; no independent polygon engine. At most 16 rings, 256 total vertices (optional closing duplicate), 512 query directions. Return orientations, inside/outside/boundary and nearest minor-arc boundary distance in degrees. The caller specifies a boundary band between 0 and 1 degree; a 1e-10 degree floor and the existing planar conditioning band still apply. The selected hemisphere fixes the interior and excludes the complement; no automatic choice of a hemisphere or claim of robust exact predicates.

Position great_circle_polygon_topology v1 maps named geographic latitude/longitude coordinates to unit-sphere directions through one Geometry batch, and delegates to that operation. Longitudes at pole vertices are canonicalized because they do not distinguish physical directions. Supports polar caps, seam-crossing polygons and holes even if a single longitude chart is unsuitable. The edges are spherical great-circle arcs, NOT ellipsoid geodesics.

Position geodesic_polygon_preview v1 samples the existing unique shortest ellipsoid geodesics with an explicitly requested maximum segment length (100–500000 metres). Reject ambiguous edges, exhausted 256-vertex budget or unsupported chart. Delegate the sampled directions to the spherical topology operation. Return sampled geographic rings, sample count, actual maximum step, boundary distances, orientations and classifications; boundary is reported as uncertain and the entire result is labeled sampled-ellipsoid-geodesic-v1. The angular distances/classifications apply to the sampled great-circle approximation, not the exact ellipsoid boundary; step length is not a certified geometric error bound. This is a preview and useful bounded data for the future visualizer. Ellipsoidal area/perimeter use the existing independent polygon_metrics contract, not the preview polygon. Full multi-hemisphere topology, exact ellipsoidal membership/intersections, rigorous error envelopes and global seam/polar clipping remain open.


## Astronomy 0.1.6 — physical astrocartographic loci and observer directions

Current internal typed operations: equatorial_sample v1, angular_loci and astrocartography v2, local_directions, observer_directions, angular_intersections, body_line_intersections and angular_locus_distances v1. The pinned ephemeris supplies apparent geocentric right ascension/declination of the true equator of date, distances in kilometres and GAST from its existing UT1 conversion; the result retains the engine identity and explicitly names its equatorial frame. No zodiac/ayanamsa or house-system choice changes physical directions. The synthetic angular_loci operation consumes explicit angles and distance without an ephemeris provider. The full operation takes Unix UTC seconds and an ordered unique list of up to ten supported physical bodies. Both map operations take mode (geocentric or topocentric-geometric), a geodetic latitude band limit [1,89.999] degrees and samples_per_arc [12,180] (intervals; one more vertex). An optional max_arc_step_m [1,20000000] selects the number of intervals within that budget; the maximum conservative surface path step is reported per line with fixed, target-met or budget-limited status.

For the geocentric convention, solve zero altitude of the apparent geocentric direction against local geodetic normals. The topocentric-geometric convention solves zero centre altitude for the finite-distance body at zero ellipsoidal height on WGS84. In a meridian-aligned frame, surface position r=diag(a,a,b)q, |q|=1; tangent visibility is (s-r) dot n=0. With p=(cos(dec),0,(a/b)sin(dec)), this is p dot q=a/D, where D is geocentric distance in metres. Obtain the section from Geometry plane_sphere, transform sampled arcs using Geometry affine_transform, and recover named geographic coordinates through Position ECEF operations. WGS84 dimensions come only from Position. The geocentric variant uses a normal-direction sphere and zero plane level. Shared mathematical and geographic operations are pinned through core. No duplicate ellipsoid, geographic seam solver, time model or renderer.

The four loci are rise/set (negative/positive hour angle, east/west horizon of the frozen celestial direction), and upper/lower meridian (geocentric H=0/pi, not necessarily visible or temporal extrema of moving bodies). The sampled physical vertices are separate from parts intended for rendering. The exact geometric horizon plane intersects the antimeridian plane through Geometry's existing plane_plane and line_sphere operations. Select the negative-x roots, correct branch and latitude band, order by the original curve parameter, and pass their canonical seam labels to Position's single polyline splitter. Do not retain a newly interpolated seam vertex as a physical root; unresolved conditioning or split mismatch is explicit, with no misleading render parts. Analytic arc clipping precedes sampling; poles have undefined longitude, and the explicit latitude band bounds all curves. Axial celestial directions return indeterminate-axis instead of arbitrary meridians. Near-degenerate sections and band contacts are explicit; no invented fallback. No refraction, terrain, semidiameter, atmospheric horizon, observer elevation, polar motion or diurnal aberration model added. UT1 accuracy is that of the pinned candidate; real Earth orientation and independent ephemeris accuracy qualification remain open. Astrological line selection, interpretations, map styling and account/UI/HTTP access are not granted here. These are geometric astronomical loci, not evidence that astrological claims predict human outcomes.

Tests: independent scalar horizon equation for synthetic directions/latitudes, both parallax modes, axis and invalid input, seam and clipping; canonical pinned-provider direct equatorial/altitude/azimuth/meridian comparisons at fixed instants. Provider parity is not independent ephemeris precision certification. Remaining: certified map-projection interpolation error, extreme conditioning and independent ephemeris/Earth-orientation reference qualification, and reviewed application scenario/visualizer integration.

### Local spatial directions, physical crossings and distance estimates

Position local_vectors v1 rotates 1–512 free vectors between ECEF and local ENU, using the same basis as local_frame. The vector operation has zero offset: never translate a direction as if it were a position. The local meridian fixes orientation even at a pole. Geometry applies the existing affine matrix, no new independent rotation engine.

Astronomy local_directions v1 accepts explicit apparent equatorial directions with unique identifiers, RA and declination in degrees, optional geocentric distance in km, GAST in degrees, mode and observer (geodetic latitude/longitude and ellipsoidal height in metres). Position validates the observer and supplies one WGS84 ECEF origin. Geometry constructs Earth-fixed unit directions, subtracts the observer divided by each finite geocentric distance in topocentric mode, rotates through Position local_vectors, normalizes and resolves the local spherical angles. The result gives geometric altitude, clockwise azimuth from north, normalized ENU direction and available distance in km. Zenith and nadir have null azimuth; absent finite distance is not invented. Topocentric targets must lie beyond the observer's geocentric radius. No atmospheric refraction, terrain, semidiameter, diurnal aberration or physical horizon depression. Observer_directions v1 supplies the same calculation using one pinned apparent equatorial sample for the requested bodies.

Angular_intersections v1 accepts two explicit directions and selected rise, set, upper_meridian or lower_meridian constraints on the same geographic model and GAST. Reuse the horizon/meridian plane definitions from angular_loci. Geometry plane_plane followed by line_sphere yields discrete normalized-sphere points; apply both branch predicates and the latitude band before Position geographic conversion. A coincident constraint is not proof of overlapping selected branches. Parallel/disjoint, tangent, near-degenerate and indeterminate results are distinguished; no crossing of rendered segments is substituted. Body_line_intersections v1 uses one pinned ephemeris sample and at most 64 distinct requested body/line pairs. Neither operation interprets the astrological significance of a crossing.

Adaptive interval allocation is bounded by the chosen sample budget. For the normalized-sphere small-circle radius r and parameter interval delta_t, surface path length is bounded by R*r*delta_t. R is the WGS84 semi-major axis for an affine-mapped ellipsoid, and a^2/b for the inverse normal map in geocentric mode. Meridian paths use the WGS84 maximum principal radius a^2/b. The bound is a surface sampling-step estimate, not the certified screen/chord error of every map projection. One may inspect max_arc_step_bound_m and sampling_state. No historic alternative v1 line implementation is retained in this development format.

Angular_locus_distances v1 evaluates the minimum WGS84 inverse geodesic distance from the given observer's surface point to the sampled physical vertices of each latitude-clipped locus. The nearest vertex is an empty or one-element list. The minimum vertex distance is an upper estimate of distance to the underlying arc; half of the reported surface step bounds the sampling gap via the triangle inequality, and max(0, upper-gap) is the corresponding lower estimate. These estimates are subject to numerical inverse geodesy and physical-model accuracy; they are not exact nearest points or guarantees about observational error. If any needed inverse distance is unresolved, return an explicit indeterminate-geodesic state instead of ignoring it. No alternate distance engine, external exposure, user data storage or map renderer.

Tests cover exact seam residuals, requested sampling steps and exhausted budgets, selected-branch plane intersections, coincident and polar exclusions, local ENU/cardinal and vertical cases, finite-distance lunar parallax, distance estimates, Position vector round trips and direct pinned ephemeris horizon parity. Independent astronomical accuracy and broader geodetic precision remain explicit qualification work.


## Position 0.1.9 — explicit astronomical time scales

The internal time_scales v1 operation accepts an ordinary UTC Unix second in 1972–2400 inclusive, a nanosecond within the second, and explicit epoch-matched offsets (TAI minus UTC in integer seconds, UT1 minus UTC in integer nanoseconds). The supplied offset record also identifies its source and revision; its epoch and fractional second must match the request exactly. Source labels and revisions are validated identifiers, not automatic certification of the source. Bounds are absolute TAI-UTC <=1000 s, absolute UT1-UTC <=10 s; no extrapolation, interpolation or independent leap-second table.

The result gives UTC, TAI, TT and UT1 as integer MJD day and nanoseconds within the nominal 86400-second day. TT = TAI + 32.184 s and Delta T = TT - UT1. Integer arithmetic and day carry avoid loss of small differences in a large binary64 Julian date. The resolution is one nanosecond, not a claim of time-measurement accuracy. The Unix input does not represent the inserted civil label 23:59:60, and pre-1972 UTC is outside this contract. The conversion does not predict future leap seconds or Earth orientation; the caller must supply valid offsets. TDB, TCB, TCG, leap-aware UTC labels and the acquisition/qualification of IERS EOP data remain open. Reference: IERS, time argument for Earth orientation products (https://www.iers.org/iers/en/service/faqs/time/whatithetimeargumentforusingiersproducts-157).


## Astronomy 0.1.7 — orientation, coordinate axes and local sky

Earth_orientation v1 reports the exact pinned provider identity and its existing time model, JD TT and UT1, table TAI-UTC offset (nullable), modeled UT1-UTC (nullable), model Delta T, TT-UT1 as represented by the two Julian dates, GMST and GAST. The coverage field distinguishes historical UT1-like civil labels, the provider's pinned observed era, and forecast/extrapolation. A modeled future offset is not an authoritative new leap-second announcement; no live IERS service is used. It also exposes provider precession (ELP/Chapront), mean obliquity (Laskar), nutation (the provider's IAU 2000B series), true obliquity and the mean J2000-ecliptic-to-date precession matrix. It uses the same physical time path as equatorial_sample, not a second Delta T or nutation series. The reported IAU 2000B designation concerns the provider's nutation series, not certification of the complete frame transform against IAU 2006/2000A.

Celestial_transform v1 rotates unit directions with explicit source and target axes: icrs, galactic, mean-equatorial-j2000, mean-ecliptic-j2000, mean-ecliptic-of-date, mean-equatorial-of-date, true-ecliptic-of-date, true-equatorial-of-date, earth-rotating-equatorial. Longitudes/RA use degrees in [0,360), latitude/declination in [-90,90]. At an axis, longitude is undefined (null); a null longitude input is accepted only at or within the documented 1e-10-degree polar band and canonicalized to the pole. Return the transformed vector, angles, exact frame IDs, rotation matrix and, for provider-dependent frames, one orientation receipt. Up to 512 unique direction IDs. Fixed ICRS, Galactic and mean-equatorial-J2000 transforms do not need an installed ephemeris or date. Ecliptic and date frames use the pinned provider's orientation and an explicit UTC epoch.

The fixed ICRS-to-Galactic matrix follows Hipparcos/Gaia DR3 equation 4.62 (https://gea.esac.esa.int/archive/documentation/GDR3/Data_processing/chap_cu3ast/sec_cu3ast_intro/ssec_cu3ast_intro_tansforms.html). The IAU 2000 frame bias is the fixed GCRS-axis to mean-J2000 rotation, verified against ERFA eraBp00 reference values; ICRS/GCRS are used here for common axis orientation, not as identical spatial origins or coordinate-time systems. The provider's existing Precession::toDate and Time models supply date-dependent rotations; the common Geometry matrix and spherical/vector operations perform their composition and application. The Earth-rotating equatorial axes use GAST; they are not a complete ITRF transform with polar motion and celestial pole corrections. This is a rotation of axes for a direction at one epoch, not an apparent-to-astrometric observation reduction, light-time, proper-motion, parallax, aberration, relativistic reference-origin or velocity transformation. No accuracy beyond the underlying models is asserted.

Local_to_equatorial v1 is the inverse of local_directions for geometric altitude and azimuth (clockwise from north). It uses the same Position ENU basis and one shared observer/parallax helper. In the topocentric mode the input distance is the observer-to-body range in km; adding the geocentric observer vector recovers the geocentric direction and distance. Missing finite range in this mode is refused. At zenith/nadir the azimuth may be null; at a celestial axis the resulting RA is null. A direction at such a pole can be sent to a forward operation with an arbitrary conventional RA of zero. Atmospheric refraction is not inverted. The existing observer_directions and prior ephemeris contracts retain their operation versions.

Visibility_sample v1 evaluates one pinned frozen sky sample for the requested bodies plus the Sun, reusing observer_directions and the Geometry angle between local unit vectors. Caller supplies a minimum geometric altitude, maximum solar altitude and minimum solar angular separation. Return the actual local directions/ranges, solar altitude/separation and independent flags, including passes_geometry_filter. This is a geometric filter at one time, not a guarantee of naked-eye or telescope visibility; no atmospheric extinction, sky brightness, terrain, instrument, photometry, apparent disc or exposure model. No prediction of astrological outcomes or new external grants.

Tests: independent ERFA Galactic and frame-bias fixtures, integer midnight carry and explicit offset refusals, local horizontal/equatorial round trips, direct pinned-provider time/orientation/precession comparisons, nine-axis round trips, local solar separation and visibility filters. Independent absolute time, orientation and ephemeris accuracy across the supported era and broader celestial state transforms remain open.


## Astronomy 0.1.8 — sampled physical events and apparent discs

Visibility_window v1 uses the same geometric altitude, solar altitude and angular separation filter as visibility_sample. It accepts a bounded half-open window [start_utc,end_utc), sample step and the existing observer/body/filter inputs. Reuse the validated fixed observer origin, one verified provider per call and one physical equatorial/local sample per evaluated time. The Sun is included once even when it is also a requested target. Output provides per-body initial and final states, discovered transitions, reconstructed active intervals, clipping flags, actual sample counts and coverage. The former scalar and the new window operation use the same physical filter implementation.

Body_pair_sample v1 returns the apparent spherical disc geometry of a selected set of bodies at a UTC instant using the existing local direction operation. For each requested body report range, the physical radius from the pinned provider's Body::radiusKm, semidiameter from its Horizon::semidiameter, and geometric altitude. For each ordered pair with a unique ID report angular separation via Geometry, signed external limb gap (separation minus both semidiameters), signed internal gap (separation minus absolute semidiameter difference), overlap predicate and numerical relation. A numerical contact band of 1e-8 degree distinguishes near-external-contact, near-internal-contact and near-coincident cases from disjoint, contained and partial-overlap. This band is not an observational uncertainty estimate; overlap is the unrounded signed external-gap predicate. Foreground body is reported only when radial intervals range +/- physical radius do not overlap; otherwise it is null. At most ten distinct bodies, at least two for pairs, and up to sixteen requested pairs. A pair references two different listed bodies and chooses disc-overlap or disc-containment (null maximum_separation_degrees), or angular-separation (inclusive threshold 0..180 degrees). Disc-containment uses the unrounded signed internal gap <= 0, not the contact classification band. A containment interval alone does not establish a total or annular eclipse. Body_pair_window v1 searches changes of these same predicates and returns normalized pair definitions and sampled-state records.

The apparent discs assume the provider's spherical radius convention; they do not model real silhouettes, rings, illuminated portions, refraction, terrain, Earth shadow, relativistic corrections beyond the existing apparent-position model, visibility of limbs, or eclipse/occultation circumstances. Angular disc overlap and radial order are geometric candidates, not a certification of an observed eclipse, occultation or transit. No duplicate ephemeris, physical radius table, azimuth calculation, event scheduler or observer model is introduced.

All new windows use one shared sampled boolean-transition kernel. UTC input is an ordinary integer-second label in the existing ephemeris era; end is exclusive and the final coarse sample is end-1. Maximum window 31 days, step 1..21600 seconds, at most 512 coarse times, and at most 2048 unique physical evaluations including refinement for all targets combined. For a window of at most 512 seconds, step 1 samples every ordinary integer-second label; subsecond events and physical-model errors remain outside this guarantee. Invalid bounds or exhausted budgets fail explicitly. A shared cache means each requested instant is physically evaluated at most once in the call. For adjacent samples with opposite states, the existing solar crossing refinement is shared to find a one-second bracket [from_utc,to_utc]. An enter transition's to_utc is the reconstructed start of an active interval; a leave transition's to_utc is its reconstructed exclusive end. Interval boundary brackets are empty at the clipped search boundaries. Initial_active and final_active are the actual endpoint sample states. Each interval is a reconstruction from observed state changes, not a continuous proof of the predicate. Coverage is sampled-crossings-only: same-side touches and multiple/short transitions between coarse samples can be missed; a one-second bracket is not one-second physical-model accuracy. No continuous guarantee or claim of event absence follows from an empty result.

Synthetic fixtures verify shared evaluation counts, exact integer boundaries, multiple targets, clipped intervals, a missed hidden short event, budget/shape refusals and apparent disc relations. Canonical provider fixtures verify a solar crossing against the prior solar operation, actual apparent ranges, semidiameters and separations against the pinned provider, and actual pair-window transition endpoint states. Existing exact API versions, dependency declarations and private exposure rules are preserved. Remaining: independently qualified event accuracy, adaptive continuous contact detection, full eclipse/shadow and occultation physics, observed Earth orientation and application scenario/visualizer integration.

### Coordinated numerical development


## Geometry 0.1.5 / Position 0.1.10 / Astronomy 0.1.9 — terrestrial shadow-axis foundation

Geometry line_ellipsoid v1 maps an origin-centred axis-aligned ellipsoid onto the existing unit-sphere solver and restores signed distances along the original unit direction. Semiaxes are bounded (minimum 1e-6, existing component maximum 1e12, ratio <=1e6); scaled origin norm <=1e5. Near-tangent and ill-conditioned results are withheld. The conditioning band and residual are numerical checks, not certified error bounds. Position ellipsoid_line v1 provides WGS84/GRS80 ECEF intersections using existing inverse geodesy and withholds surface results with height residual above 1 mm. Polar longitude remains null. Infinite-line results are ordered by signed distance, not ray membership.

Astronomy solar_shadow_axis_sample v1 uses one pinned apparent equatorial Sun/Moon sample, rotates directions by GAST through existing Geometry spherical conversion, forms the Moon-away-from-Sun direction through vector_metrics, and invokes Position ellipsoid_line. Returns first nonnegative intersection if any; distinguishes an intersection behind the Moon, a miss and an indeterminate result. Model is axis-preview-only, not a light-time-corrected shadow cone. An axis miss does not exclude a partial eclipse. The separate sampled cone/contact operations below extend this axis preview; continuous shadow boundaries, independent accuracy and high-precision Earth orientation remain open. No external grants. Synthetic and pinned-provider fixtures are added; full qualification is separate.


## Geometry 0.1.6 / Astronomy 0.1.10 — finite-sphere lunar shadow preview

Geometry sphere_tangent_cones v1 uses common Cartesian units with the origin at the smaller occluding sphere. For source radius Rs > Ro > 0 and centre separation L > Rs + Ro, the inner/outer tangent half-angle sines are (Rs-Ro)/L and (Rs+Ro)/L. Project a target centre onto the away-from-source axis at axial distance x and radial distance rho. The outer signed normal margin is Ro + x sin(beta) - rho cos(beta); the inner margin is abs(Ro - x sin(alpha)) - rho cos(alpha). A target sphere wholly in the forward domain is contained, partially intersecting, disjoint or near-contact according to these margins and its own radius. The inner region is umbra before the apex and antumbra after it; apex-spanning spheres are explicitly not classified. Reject degenerate source geometry; no backward-cone inference. The returned contact band is numerical, not a certified physical tolerance.

Astronomy lunar_shadow_sample v1 uses one pinned apparent Sun/Moon sample and the existing Earth-fixed direction conversion. Earth is explicitly a sphere with the WGS84 semi-major radius obtained from Position, and the Sun/Moon radii use the pinned provider. Classifications are total-umbral-candidate, partial-umbral-candidate, penumbral-candidate, none-in-model, indeterminate or outside-model-domain. No atmospheric enlargement, terrain, true ellipsoidal lunar shadow, retarded-light geometry, observed Earth orientation or independent eclipse qualification. This operation is internal; no public/AI grant. Synthetic and pinned-provider fixtures verify the model, not actual observed eclipse times. The cone solver is available to later solar shadow and contact searches without a second formula.


## Astronomy 0.1.11 — sampled lunar phase contacts

lunar_shadow_window v1 uses the existing bounded sampled state-window scanner with three nested predicates (penumbral overlap, umbral overlap, total umbra). For the restricted spherical shadow model it tests the unrounded transported signed outer margin >= -lunar radius, inner margin >= -lunar radius, and inner margin >= lunar radius. A numerical near-contact label does not replace the margin. A sample outside the forward domain is inactive for these model predicates; overlapping apex-spanning or antumbral geometry is rejected rather than guessed. The result labels observed enter/leave brackets as candidate P1/P4, U1/U4, U2/U3 and reports reconstructed half-open interval span in seconds, including clipping. Each instant evaluates all three predicates from one ephemeris sample; the provider, physical radii and Earth parameters are reused in one window. One-second brackets and sampled spans are not independently validated physical event timing, and missing events are not evidence of physical absence. No continuous guarantee, actual Earth shadow atmosphere correction, or public/AI grant. Synthetic and pinned-provider fixtures check bracket membership, shared samples and a short event with a dense scan.


## Geometry 0.1.7 / Astronomy 0.1.12 — sampled extrema and local refinement

Geometry sampled_extrema v1 takes 1–512 ordered finite binary64 decimal samples. It classifies only interior strict minima/maxima and equal-valued runs with strictly higher/lower neighbors; returns zero-based bracket and run indices and the sampled value. Endpoints, monotone sequences and constant sequences do not establish an interior extremum. No interpolation or smoothness assumption. Astronomy body_pair_extrema v1 reuses the bounded pair request and one apparent-disc sample for every target at an epoch. Depending on the pair condition, it minimizes angular separation, signed external limb gap or signed internal limb gap. The angular threshold remains part of the normalized pair definition but does not change the objective. Initial interior minima are detected by the Geometry operation. Local refinement retains the known best sample and bisects both adjacent intervals, calling the same numerical operation on the new grid; it stops at neighboring integer-second samples, an observed equal-valued run, or multiple sampled minima. The multiple-minimum result retains the ambiguous bracket and the lowest sampled valley (first in time on ties). All reported best values are actual samples; plateau endpoints describe sampled equality, not a proof of a continuous flat interval. Limits remain 512 coarse epochs, 2048 shared physical evaluations and 16 targets. Failure on budget exhaustion or conditioning is explicit. The coverage is detected-interior-minima-only: hidden narrow valleys, missed extrema and additional crossings remain possible, even after refinement. This method supplies candidate epochs for targeted contact searches; it does not change the existing sampled boolean windows or establish certified physical event timing. No additional public/AI grants. Synthetic and pinned-provider fixtures check shared samples, short-gap refinement, plateaus, multiple minima and result parity.


## Astronomy 0.1.13 — combined sampled minima and contacts

body_pair_contact_window v1 accepts the existing pair-window inputs and returns the refined sampled extrema and reconstructed contact intervals together, using the existing numerical and boolean kernels. The physical sampler returns the actual pair metrics and active predicates in one evaluation; a bounded shared cache covers both stages, at most 2048 unique epochs. The coarse time-grid helper is common to both scanners. All epochs evaluated by extrema refinement become additional internal seeds for contact search. If contact refinement evaluates new epochs, repeat reconstruction on the union of known samples (at most 16 passes, explicit error on exhaustion); the final pass introduces no new epochs. This retains observed cross-target changes without double evaluation of ephemerides. The returned coarse sample count always describes the original grid, extrema.evaluations describes the first stage, and contacts.evaluations equals physical_evaluations at completion. Existing scalar, standalone extrema and boolean APIs retain their contracts. Coverage is adaptive-sampled-contacts-only, not completeness or a continuous proof: undetected minima, same-side touches and subsecond events can still be missed. No claim of eclipse, occultation, or observing accuracy from disc overlap alone. No external/AI grant. Synthetic regressions exercise both a short event recovered by a minimum and another target recovered through shared refinement samples; the pinned-provider regression checks exact endpoint membership.


## Geometry 0.1.8 / Position 0.1.11 / Astronomy 0.1.15 — sampled tangent-cone contours

Geometry tangent_cone_contours v1 accepts finite-sphere source/occluder centre vectors relative to the centre of an axis-aligned target ellipsoid, their radii in a common unit, three positive semiaxes, and 12–180 equally spaced generator azimuths. Source and occluder obey the existing tangent-cone domain restrictions. Both margin and contour operations share the same tangent half-angle computation. The reference circle at the occluder's central plane has radius Ro/cos(angle); the generator direction is the sum of the forward-axis component cos(angle) and radial component sin(angle), negative for the contracting inner cone. A deterministic orthogonal basis fixes the sampling convention. Reuse line_ellipsoid for each generator; retain only the first nonnegative intersection from an exterior origin and only in the forward domain beyond the occluding sphere. An inner hit is classified before or after its apex, with numerically ambiguous apex hits withheld. Missing, behind, near-tangent, non-exterior and other indeterminate rays remain explicit rows with no point. The result is a discrete boundary sample, not a polygon or a certificate of a continuous intersection curve.

Position tangent_cone_contours v1 supplies WGS84/GRS80 axes and maps the points to geodetic coordinates using the existing shared inverse surface check (1 mm height residual). Polar longitude is nullable. No automatic interpolation over absent rays, antimeridian crossing or branch change, no closed-area claim. Astronomy solar_shadow_contours v1 uses one pinned common-epoch apparent Sun/Moon sample and its physical spherical radii. It supplies Earth-fixed centres to Position and exposes the sampled outer (penumbra) and inner pre/post-apex (umbra/antumbra) branches on WGS84. It labels the result boundary-preview-only. Actual global visibility needs horizon closure, continuous tangency refinement, polar and antimeridian topology, light-time, physical model and independent observed-reference qualification; a missing sampled ray is not evidence that an eclipse is absent. No new map renderer or public/AI grant. Synthetic tests check the independent analytic cone and ellipsoid equations, branches, gaps and geodetic round trips; the pinned-provider test compares sample identity and surface consistency.


## Geometry 0.1.9 / Position 0.1.12 / Astronomy 0.1.16 — observed transition refinement and display paths

The new tangent_cone_contours_refined v1 operations add refinement_depth (1–6) to the existing fixed-grid inputs. Geometry retains every original ray and reuses the same physical generator evaluator. Cyclic integer dyadic ticks avoid duplicate 0/360 evaluations. Adjacent sampled state or branch changes are bisected until the angular bracket is at most 360/(samples_per_cone × 2^refinement_depth) degrees; uniform observed endpoint states are not subdivided. Each cone has an explicit 1024-evaluation ceiling and fails with a budget error rather than silently truncating. The returned transition brackets identify the endpoint states and branches (including the wrap interval ending at 360); they do not prove a continuous tangency root, completeness, or a spatial accuracy bound. The coarse contract and its output shape remain unchanged.

Position preserves the physical ray results separately and adds paths with path_model sampled-linear-lonlat-preview. A polyline run can join adjacent sampled hits only on the same branch with defined nonpolar longitude and without a 180-degree ambiguous longitude edge. It breaks at unavailable rays, branch changes, poles and ambiguous edges. A fully connected cyclic sample may include the closing display segment, but never claims a filled visibility region. Use the existing linear antimeridian splitter; interpolated seam vertices belong to display paths only, not the physical ray inventory. Geometry transition brackets describe the underlying Cartesian classifications before the independent geodetic residual check. Astronomy solar_shadow_contours_refined v1 passes the same pinned apparent finite-sphere model to Position and exposes the refined boundary preview. No new public grants, map renderer, continuous root certification, horizon closure, or independent physical validation. Synthetic tests cover coarse parity, partial cone transitions, uniform samples, cartographic seams, gaps and branches. The pinned-provider regression checks the refined and original model samples agree at the same epoch.


## Astronomy 0.1.17 — local solar eclipse circumstances

solar_local_sample v1 fixes the Sun/Moon pair to the existing topocentric-geometric apparent-disc sampler at a validated WGS84 observer (latitude, longitude, ellipsoidal height). It checks that the Moon is the foreground body and reports the existing disc geometry, phase candidate, and independent solar upper/lower limb geometric altitudes. No new ephemeris, radius model, angular solver or geodesy. External overlap uses the raw external gap; total and annular membership use the existing internal gap only with the appropriate strict radius ordering. Equal-radius coincidence is not assigned either central phase. Near-contact labels are engineering diagnostics, separate from raw membership. The observer tangent-plane horizon uses centre altitude plus/minus the solar semidiameter, without dip, refraction, terrain or luminous-limb modelling. Seven predicates cover external, total, annular, solar upper limb above or at that plane and the three corresponding conjunctions. The conjunctions are NOT proof that the occulted part is visible.

solar_local_window v1 uses the existing combined extrema/contact scanner and one 2048-epoch physical budget for all seven predicates; contact pass limits and half-open UTC coverage are unchanged. Physical disc enter/leave transitions carry candidate C1/C4 or C2/C3 labels according to the specific phase target; horizon and conjunction transitions carry null labels. Sampled spans and clipped boundaries are explicit. Margin minima and one-second brackets do not certify event timing or continuous detection; no new public/AI grant. Synthetic regressions distinguish external, total, annular, equal-radius, boundary and horizon cases and check combined phase intervals. Pinned-provider fixtures compare endpoint membership at a local eclipse test epoch. This is a geometric preview, not a complete observational eclipse calculation. The separate planar overlap operation supplies a geometric area candidate; horizon clipping of the occulted portion, physical light-time, atmospheric/terrain effects, full geographic region closure and independent accuracy qualification remain open.


## Geometry 0.1.10 / Astronomy 0.1.18 — planar disc overlap

Geometry disc_overlap v1 accepts two positive radii and a nonnegative centre distance in common planar units. It normalizes by the larger radius, restricts the radius ratio to at least 1e-6 and classifies disjoint, external-tangent, contained, internal-tangent, coincident and partial-overlap cases. A factored triangle area supplies the half chord; atan2 segment angles and a small-angle series avoid large sector subtraction for thin lenses. Return area in the square of the supplied unit and separate bounded fractions of discs A and B. These are binary64 numerical results with explicit conditioning rejection, not certified exact arithmetic. Astronomy solar_local_obscuration v1 composes the existing topocentric solar sample with this single Geometry operation using angular semidiameters and centre separation. The model is a planar angular approximation to whole-disc obscuration, not an exact spherical solid-angle integral. Return the solar obscured area fraction, the solar diameter fraction covered along the centres' line (limited by containment), and the Moon/Sun diameter ratio separately. Do not equate any of these with photometric brightness loss or promise standard eclipse magnitude under all conventions. Horizon clipping remains not-computed. Existing local sample and contact window contracts are unchanged. Synthetic tests cover analytic lenses, tangencies, containment, scale, symmetry and near-contact slivers; pinned-provider fixtures check original sample parity. No new public grants.


## Terrain datasets, observer altitude and terrain-aware horizon — development target

Keep basemap imagery, place search, device position, and numerical elevation datasets distinct. A device position carries WGS84 latitude/longitude, optional altitude, declared height reference, optional horizontal and vertical accuracy, source and acquisition time; coordinates or altitude missing from the source remain unknown. The W3C Geolocation altitude and Android Location.getAltitude are ellipsoidal, not mean-sea-level heights; Android API 34 adds optional MSL height and AltitudeConverter. Sources: https://www.w3.org/TR/geolocation/ and https://developer.android.com/reference/android/location/Location and https://developer.android.com/reference/android/location/altitude/ . Do not infer the elevation of the observer from the elevation of the terrain, or use a current device location in place of a historical event location. Preserve measured observer height separately from bare-earth DTM, surface DSM and user-provided height above ground. Mark estimates and datum/uncertainty explicitly; use the existing Position geoid_heights conversion h=H+N only with a compatible verified vertical datum, tide/reference convention and geoid revision.

Core data services will provide reviewed terrain-provider adapters, acquisition outside the pure blocks, an allowlisted network route, local file/dataset cache, bounded regional tile selection, verification and immutable revision/digest, attribution and licence constraints. Candidate sources: Copernicus DEM GLO-30 public where available and GLO-90 as lower-resolution alternative, plus licensed regional high-resolution DTM/DSM. The Copernicus collection is a surface model rather than a guarantee of bare-earth elevation; source resolution, coverage and access rules differ by endpoint. Verify the actual dataset and permitted caching, reuse and display before installation, and retain source attribution. Official source and access notes: https://dataspace.copernicus.eu/explore-data/data-collections/copernicus-contributing-missions/collections-description/COP-DEM and https://documentation.dataspace.copernicus.eu/APIs/SentinelHub/Data/DEM.html . The chosen provider is configuration, not a hardcoded external dependency. Do not transmit personal observer identifiers, birth dates or questions to elevation services. Prefer locally reviewed tiles and request the minimal region only when authorized. Never replace unavailable cells or unsupported vertical transformations with zero. No live DEM provider or DEM inventory is claimed at this stage.

Use the existing shared file and immutable operation-dataset contract, not a separate terrain storage or maps block. Extend the reviewed numerical grid interpolation contract without copying the geoid interpolation kernel: explicitly distinguish grid registration (point/area), CRS, axis order, height units, vertical reference, datum, grid resolution, no-data, water policy, uncertainty, source date/revision and source-byte digest. A conversion receipt identifies original and normalized tile versions. Block input contains bounded typed numerical tiles/samples, not arbitrary URLs, paths, credentials, raster parser code or network capabilities. Core-owned import/adapters may decode approved formats such as GeoTIFF/COG, normalize a bounded regional window, and bind verified data to typed Position calls. Quantify cache budgets, tile seam handling, polar coverage, heterogeneous resolution, stale data and missing cells; do not silently blend different revisions or resolutions.

Position owns numerical terrain elevation sampling, observer height normalization, Earth curvature through existing ECEF/ENU transformations, and the sampled horizon profile by azimuth. Geometry supplies the shared intersections, vector math and numerical methods. A horizon calculation must record search distance, azimuth/radial sampling, actual coverage, profile reference, model uncertainties, unavailable directions and dataset digest(s); resolution/range limits are not proof of no farther obstruction. Distinguish terrain-only, surface-obstacle and ideal ellipsoid horizon modes. A geographic polar origin needs an explicit azimuth convention. Do not assume buildings, vegetation, indoor obstacles or current weather are represented by a terrain tile. For a position above the ground, use the actual observer elevation; report inconsistent height evidence rather than moving the observer silently.

Astronomy consumes typed horizon profiles from Position (through declared core operations) for visibility, sunrise/sunset and local eclipse calculations. Terrain visibility and a selected traditional solar-event convention are separate from physical topocentric ephemerides. Do not rewrite an existing chart or silently change its sunrise definition when terrain data become available. Explicitly distinguish geometric occlusion, atmospheric refraction/dip model, partly visible discs, and unavailable/uncertain horizon directions; independent validation is required before claiming observational precision. Cache the static horizon for a verified observer/model/revision across a time window instead of reacquiring elevation at each ephemeris sample. The general visualizer displays terrain/horizon profiles and preview geometry, with no second numerical engine in templates or JavaScript. First acceptance targets: flat and sloped surfaces, ridge obstruction, observer above ground, reference conversion, curvature at distance, seam/pole/nodata, actual reviewed regional tiles, accuracy comparison and no external network access within pure blocks. Prepared terrain, reviewed operator acquisition and sampled terrain-aware observation are implemented in source; automatic wider-area acquisition, continuous physical visibility and independent regional acceptance remain open.


## Position 0.1.13 — prepared terrain grids and sampled horizon

Position now has one regular geographic point-grid validator and bilinear interpolation kernel shared by the existing geoid_heights and the new terrain_heights/terrain_horizon v1 operations. Terrain data are prepared numerical WGS84 point samples, DTM or DSM, with model/revision, original source SHA-256, explicitly declared ellipsoidal or orthometric vertical reference/datum, optional vertical accuracy in metres and the same bounded grid shape and no-data/longitude/polar rules. The original source digest is metadata, not proof of authenticity of a caller-supplied grid; core dataset receipts bind the prepared operation data. Terrain sample height bounds are ±12000 m, with ellipsoidal values below -10000 m rejected in accordance with the existing position height domain. Orthometric terrain sampling returns the original height/datum unchanged. No silent geoid correction or area-cell/CRS interpretation; normalization and compatible vertical conversion remain preparation steps.

terrain_horizon accepts only a prepared WGS84 ellipsoidal terrain tile, a separate geodetic observer with explicit ellipsoidal height, strictly ordered clockwise azimuths (0 inclusive, 360 exclusive), and strictly increasing radial geodesic distances 1–500000 m. Limits are 180 azimuths, 512 distances and 2048 total samples per call. The same geodesic direct, geodetic ECEF and local ENU kernels compute surface directions; shared Geometry Cartesian-to-spherical results provide elevation and actual bearing. Direction samples retain coordinates, radial distance, height and no-data/conditioning status. The per-ray maximum and peak index are observed sample extrema, not a continuous horizon certificate. Missing directions remain missing; partial coverage is explicit. An observer below the sampled surface is flagged and no horizon is produced. Exact polar observer azimuth conventions remain open. No far-field guarantee, between-sample ridge bound, terrain refraction, building completeness or historical terrain guarantee. Both operations accept core-managed immutable datasets via dataset_fields terrain; no new public calculation grant. Synthetic regressions cover shared interpolation, original datum preservation, Earth curvature, ridge obstruction, observer altitude, no-data and antimeridian. Offline DEM preparation, reviewed operator acquisition, vertical normalization, aligned regional windows and Astronomy consumption are described below. Real-source accuracy and independent horizon qualification remain open.


## Position 0.1.14 — explicit terrain vertical normalization

The new terrain_normalize v1 operation accepts an orthometric WGS84 prepared point tile, a reviewed geoid tile in WGS84 geographic coordinates, the explicitly declared terrain tide convention, and the declared geoid source SHA-256. Vertical datum and tide convention must match exactly; no hidden reference, datum or tide transform is performed. The geoid preparation and regular-grid bilinear kernel are shared with geoid_heights and terrain_heights. For each valid source node compute ellipsoidal height h=H+N in metres. Missing terrain, no-data or out-of-coverage geoid, and out-of-domain normalized heights are separate counted states and produce null, not zero. The result is a ready typed ellipsoidal terrain tile for terrain_horizon, with original terrain source identity, a derived normalization revision, both source references and digests, node counts, and a normalized-tile digest. No transformed vertical accuracy is invented when a geoid uncertainty model is absent. Declared source-byte digests are not evidence of actual file authenticity. Normalization is an internal preparation operation over two explicit inputs; it is not itself a single installed-dataset query. Review and bind the complete source inputs and normalization receipt, then install the normalized output through the existing terrain_heights or terrain_horizon dataset envelope. This avoids independently replacing a source digest in an installed query. Use a matching reviewed EGM96/EGM2008 or other documented compatible geoid, not a guessed datum. Synthetic tests check source/reference rejection, interpolated heights, missing cells, bounds, and a horizon computed from the normalized tile. Reviewed offline raster preparation, source catalogue selection and sampled terrain-aware astronomy are implemented in the later contracts below. General automatic acquisition and independent physical accuracy remain open. No external API grant.

### Regional terrain mosaic and sampled terrain filter

`block.position.terrain_mosaic` v1 accepts tiles (1–16 with the same model_id/source_kind, already normalized to the WGS84 ellipsoid, nonperiodic, with matching spacing and phase) and anchor_longitude for regional unwrapping. It returns a terrain of the existing type, source references, the digest of ordered inputs and coverage state. The existing grid is limited to 256 × 256 and 16384 nodes, with a width below 180°. Gaps remain null; conflicting shared nodes are rejected. The derived object's source_sha256 identifies the composite input, not an original GeoTIFF; retain the source_tiles receipt with the result.

`block.astronomy.terrain_visibility_sample` v1 is topocentric-geometric, accepting visibility_sample fields plus terrain, azimuths_degrees, distances_m and maximum_azimuth_gap_degrees (0–10). Position computes the horizon for the same observer. Adjacent fully covered rays permit linear interpolation across the circular seam; incomplete coverage or absent azimuth produces null. The result retains the geometric filter and a separate nullable terrain filter; the twilight threshold remains geometric. A positive sample does not establish continuous visibility and does not model refraction, small-scale obstacles or uncovered terrain. Independent regional qualification remains open.

### Offline GeoTIFF preparation

`docs/tools/prepare-position-terrain.py` (optional rasterio/GDAL/NumPy, not CMS runtime dependencies) reads a bounded window of a local GeoTIFF with verified SHA-256, EPSG:4326 CRS, north-up orientation and explicit source Point/Area registration. It produces the current Position terrain and a separate receipt, with metre heights adjusted by scale/offset, NoData as null, original cell centres without resampling, and south-to-north rows. Vertical datum and tide system are explicit. Orthometric heights require normalization using the existing operation before mosaicking or horizon analysis. Synthetic check: `python3 tests/position-terrain-import.py`.

### Solar transitions above sampled terrain and tile installation

`block.astronomy.terrain_solar_window` v1 examines windows up to 48 hours with a 60–900 second step, at most 512 coarse samples and a total budget of 2048 evaluations. Position computes the profile once for the same observer; the geometric topocentric solar centre must be strictly above the interpolated profile. Detected appearance/disappearance transitions have one-second brackets. Unknown coarse samples or refinement gaps are recorded in gaps; do not infer a transition across them. These are not standard sunrise/sunset, upper-limb visibility, refraction, continuous-visibility proofs or traditional Kala Bala boundaries. Installed terrain is available through the existing dataset catalogue, not automatic HTTP/model resolution.

Offline GeoTIFF preparation: `--dataset-output` with required `--source-label` and `--dataset-operation terrain_heights|terrain_horizon` creates the existing bounded format-1 envelope with SHA-256. The latter requires ellipsoidal heights and an available nonpolar node. Creation never overwrites an existing file; installation uses only the existing operator CLI `system/cli/block-dataset.php` with a separately verified digest. Reviewed operator HTTPS acquisition and selected projected CRS preparation are described below; arbitrary CRS support and regional qualification remain open.

### Projected DEM preparation

The offline tool accepts an explicit WGS84 target point-grid (`--target-grid SOUTH WEST DY DX --rows N --columns N`) from a verified WGS84 UTM GeoTIFF (EPSG:32601–32660/32701–32760). The initial target rectangle is restricted to the nominal zone and hemisphere. GDAL/PROJ transforms nodes to the source projection; bilinear weighting uses existing nodes with positive weights only, with missing or out-of-coverage supports producing null. The vertical datum is unchanged; do not assign original accuracy to the derived grid. The source raster window is additionally limited to 4194304 cells. This is separate explicit preparation, not implicit reprojection inside Position. Other CRSs and independent regional reference checks remain open.

Each technical service uses explicitly registered same-owner executable companions under the 30,000-byte policy. The common file projection binds companion bytes to health, installation, update and calculation provenance. The manifest is a reviewed deployment descriptor, not a request path or runtime code upload.

### Position 0.1.16 — regional relief surface and cross-section

`block.position.terrain_section` v1 samples the existing prepared terrain along a unique shortest WGS84 geodesic from start to end (up to 500 km, 1–511 segments). The same inverse/direct geodesic and grid interpolation kernels are reused. Output includes ordered distances, coordinates, nullable heights, coverage and original height reference. The mesh operation uses up to 4096 nodes from a nonperiodic, nonpolar regional window less than 180 degrees wide, emits unwrapped longitude, sampled height and two consistently oriented triangles per complete cell. Missing corners omit the whole cell; no zero substitution or hidden smoothing. The mesh is a sampled preview, not a continuous accuracy guarantee. Project and clip through Position before display. Both operations are private technical contracts (no new HTTP, native, AI or calculation grants); the section accepts a reviewed installed terrain input. Synthetic checks are included; exact revision and regional accuracy acceptance remain open.

### Reviewed geographic source acquisition

The common core operator CLI `php system/cli/geodata-fetch.php REVIEW_JSON PRIVATE_DIRECTORY` downloads one reviewed public HTTPS source (PNG/JPEG/WebP basemap raster or GeoTIFF terrain). Format 1 review fields are format, kind (map-png, map-jpeg, map-webp, terrain-geotiff), url, bytes, sha256, source, license, attribution. Supply independent exact length and SHA-256, not a digest invented from the download. The directory must exist with private permissions; the file uses its SHA-256 and approved suffix, immutable shared file publication, and a receipt printed to stdout. No overwrite, no query credentials, no unreviewed redirects, no public API or automatic installation. The existing public DNS-pinned HTTPS service performs the bounded read (16 MiB per artifact, 30 s). Header checks do not certify raster content or georeferencing. Feed verified terrain GeoTIFF to the existing offline preparation and dataset installation; reviewed XYZ tile acquisition and catalogue policy are defined below. General provider credentials/routes, automatic area selection, shared-media registration and large streaming/COG acquisition remain open.

### Position 0.1.17 — route profiles, contours and XYZ coverage

`terrain_route_section` v1 uses the same geodesic leg and terrain sample kernels as the two-point section. A route has 2–32 explicit WGS84 waypoints, unique shortest legs, 500 km total chainage, 1 m minimum requested maximum spacing and at most 512 total samples. Every waypoint is emitted once with its index; intermediate heights and coverage remain explicit. Transverse lines can use two explicit endpoints; automatic perpendicular cross-section generation remains open. `terrain_contours` v1 intersects the existing regional triangle mesh at 1–32 ordered height levels. Output uses the same unwrapped geographic chart and original vertical datum. Lower-side boundary convention, shared-edge deduplication and explicit plateau counts; no missing-cell bridging, smoothing, line stitching or certified terrain approximation. `web_map_tiles` v1 selects up to 64 XYZ placements at zoom 0–22 from an explicit WGS84 rectangle within Web Mercator latitude coverage, including antimeridian crossings. North/west inclusive, south/east exclusive for tile enumeration; repeated coarse tiles may occupy separate columns across a seam. No provider, network or file access inside Position. All three are private technical operations; the two terrain operations accept reviewed installed data. Synthetic test: `php tests/position-terrain-route.php`. Independent regional and exact-build acceptance remain required.

### Reviewed XYZ collection acquisition

`php system/cli/geodata-tiles.php plan|stage|preview REVIEW_JSON PRIVATE_DIRECTORY` uses Position's tile coverage and existing public DNS-pinned bounded HTTPS/file services. Reviewed format 1 fields: provider, revision, license, attribution, url_template (one each of {z}, {x}, {y}, a fixed public host, no query), kind, tile_pixels (256 or 512), extent (south/north/west/east/zoom), and unique tiles [{x,y,bytes,sha256}]. Exact review must cover all selected physical tiles; repeated seam placements reuse bytes. Each tile has an independently supplied size/digest, up to 1 MiB, total 32 MiB. Preflight rejects incomplete/extra/duplicate tiles and corrupt existing files; each immutable file is independently published only after dimensions/hash review. Resume reuses verified bytes; an interrupted batch has no complete receipt. No automatic provider scraping, secrets, implicit license grant, redirect or network access inside blocks. The preview emits common SVG to stdout and has a smaller inline budget. The reviewed private geographic catalogue and cache/expiry policy are defined below; actual provider deployment, streaming and normal shared-media registration remain open.

### Position 0.1.18 and Geometry 0.1.11 — transverse sections and spatial terrain

The shared route leg inventory and terrain sampler now support `terrain_cross_sections` v1: station zero, regular spacing and final endpoint, at most 32 sections/2048 samples, left negative/right positive perpendicular WGS84 geodesics, half width 1–50000 m and 1–128 samples per side. At an exactly represented interior waypoint use the outgoing leg; no averaged corner tangent. Keep original terrain height reference and no-data. The local mesh operation `terrain_local_mesh` transforms existing complete faces through WGS84 geodetic/ECEF/ENU and shared Geometry batch operations; an explicit nonpolar origin and ellipsoidal input are required. Compact referenced vertices, retain source indices, original height values, and missing cell count; 1024 faces, each vertex within 500 km of the local origin. No fictitious zero height. Geometry `mesh_camera` v1 is domain-neutral: orthographic right-handed camera azimuth from +x toward +y, elevation 0–90 degrees, display-only vertical scaling, depth farther positive, oriented face normals, explicit light vector toward source and ambient fraction. Compute directional diffuse illumination on the original Cartesian geometry, not vertically exaggerated vertices; report degenerate faces as null. No cast shadows, physical solar model, perspective or hidden-surface algorithm. The common visualizer may bind these typed outputs without another mathematical implementation. Synthetic test: `php tests/position-terrain-spatial.php`. Regional/native/browser and exact-build acceptance remain open.

### Position 0.1.19 — shared XYZ display frame

`web_map_project_points` v1 shares the existing whole-tile window calculation with `web_map_tiles`. It accepts a typed geographic extent, 256/512-pixel tile scale and up to 4096 points, including unwrapped regional mesh longitudes. It emits ordered nullable pixel positions, whole-tile width/height, world pixel width and frame digest. The longitude branch nearest the requested extent centre is used; ties choose the lower x. Padding of the selected whole tiles is part of the window. Out-of-window and outside-Web-Mercator latitude points are explicit states, not fabricated coordinates. Consumers must split/clip paths at the projection seam rather than connect opposite sides. No network, raster decoding or new map engine.

### Reviewed geographic source catalogue

The operator-only catalogue is stored as one private logical record in the existing CMS store (private/geodata/catalog.json); no second database, external provider credential or geographic byte store. Format 1 sources list (max 32): common id, kind, valid_until (exclusive Unix seconds), allow_display. XYZ entries add allow_download, cache_bytes and the existing exact reviewed tile collection; terrain-heights entries add an already installed block.position.terrain_heights dataset SHA-256, license and attribution. Import requires independent catalogue SHA-256 and expected current SHA-256 (empty bytes for absence), and verifies installed terrain references/provenance before transactional replacement. Reviewed tile cache byte budget counts unique digests; no silent cache eviction or licence inference. `system/cli/geodata-catalog.php review FILE SHA256 | install FILE SHA256 CURRENT_SHA256 | inspect | plan-map EXTENT_JSON [SOURCE] | plan-terrain POINTS_JSON [SOURCE] | stage-map EXTENT_JSON SOURCE PRIVATE_DIRECTORY`. Map planning uses exact reviewed tile coverage at the requested zoom; stage uses the existing bounded immutable acquisition outside the DB transaction, checks active Position, the reviewed catalogue digest and expiry at each request boundary, and refuses publication of newly returned bytes after a changed or expired review. Already staged bytes are not automatically deleted, and an in-flight network read cannot be recalled. Terrain planning uses the existing operation-bound dataset and point sampling; explicit source_kind, vertical_reference, vertical_datum, points. Return complete candidates and separately incomplete candidates; do not silently substitute DTM/DSM, datum, expiry or missing heights. Point coverage is not area certification. This is a finite reviewed catalogue, not a connection to a live provider, an automatic global download, or proof of licensing; cache retention/eviction and real provider qualification remain open.

### Geometry 0.1.12 and Astronomy 0.1.21 — polar geometry and observer tracks

`block.geometry.polar_points` v1 accepts up to 4096 angle/radius pairs and explicit display centre, with the existing circle convention (0 right, 90 up, y downward). Geometry owns the trigonometry; the operation needs no ephemeris or display engine. `block.astronomy.observer_track` v1 samples the existing observer direction operation using one prepared WGS84 observer and one verified ephemeris instance. Explicit UTC half-open interval, maximum seven days, existing coarse sampling limits and at most 512 body-direction samples in total. The first epoch and last represented second (end-1) are included; order, geometric mode, ENU coordinates, undefined vertical azimuth and ephemeris identity are retained. No continuous visibility or trajectory interpolation claim. Test `php tests/astro-observer-track.php`, provider parity exercised only with the verified candidate installed.

#### Prepared terrain envelopes for additional Position operations

The offline tool `docs/tools/prepare-position-terrain.py` accepts
`--dataset-operation terrain_section|terrain_route_section|terrain_cross_sections|terrain_local_mesh|terrain_contours`
with `--dataset-probe PROBE_JSON` (maximum 16384 bytes), in addition to
the existing heights/horizon variants. The exact probe keys must match
the selected operation's unbound fields; the terrain field cannot be
supplied or overridden in the probe. For a route use
`{"waypoints":[{"latitude":"0","longitude":"0"},{"latitude":"0","longitude":"0.01"}],"max_step_m":"100"}`
with coordinates appropriate to the reviewed local raster. For a cross
section use waypoints, station_step_m, half_width_m and samples_per_side;
for a mesh use origin (latitude, longitude, height_m). Straight sections
use start, end and segments, contours use levels_m. The local ENU mesh
and horizon require ellipsoidal heights. The existing installer verifies
the digest, operation version, types and semantic probe; the offline
envelope is not an accuracy or coverage certificate. The small
position_terrain_envelope.py helper owns envelope formatting and shares
numeric text formatting with the converter. No separate dataset store.

#### Staged maps in the owner terrain preview

After installing the reviewed geographic catalogue, use
`php system/cli/geodata-catalog.php stage-site-map EXTENT_JSON SOURCE`
with the source's full reviewed extent. The fixed site cache is private
and uses the existing acquisition, checksum, tile dimension and
publication mechanisms. The owner browser adapter revalidates the
current catalogue digest, display permission, source expiry and
immutable bytes; no URL or path is accepted from a browser. The same
Position result feeds the profile chart and geographic station markers.
Optional terrain mesh and contour layers use the same installed DEM
and common visualizer. The bounded whole-tile preview is not a
continuous coverage certificate or an unrestricted map provider.

### Position 0.1.20 — explicit regional mosaic windows

The existing `block.position.terrain_mosaic` v1 accepts an optional
`window` with decimal-string `latitude_south`, `longitude_west`,
`latitude_step`, `longitude_step`, and integer `rows`, `columns`.
The original whole-mosaic form and exact input digest are retained.
The explicit window is nonpolar and spans less than 180 degrees in
longitude. Its lattice must align with each intersecting source;
step consistency and both endpoint offsets are checked. Window
mode accepts at most 32 source tiles and 131072 total source nodes,
while output remains bounded to 256 rows/columns and 16384 nodes.
Only intersecting nodes are copied, including single-edge overlaps.
A missing node may be supplied by an identical-position valid
measurement; conflicting valid overlaps are refused, not averaged.
The output remains the same reviewed terrain contract, with unknown
vertical accuracy and an exact derived input digest including the
window. No continuous coverage or resampling guarantee is introduced.

To prepare a candidate from installed reviewed terrain sources, use
`php system/cli/geodata-catalog.php prepare-region REQUEST_JSON PRIVATE_OUTPUT_JSON`.
The request contains the current `catalogue_sha256`, explicit unique
`sources` catalogue IDs, `anchor_longitude`, the window described
above, an approved Position `operation` name without the block prefix
(e.g. `terrain_heights` or `terrain_route_section`), and its explicit
typed `probe` object. The source-byte budget is 8 MiB per window.
The operator receives original installed digests, source attribution
and expiry, coverage counts, derived envelope SHA-256 and the digest
of its executed probe. Retain the receipt with the protected candidate
file; review the right to derive/use the regional data and then use the
existing block-dataset installer. Preparation does not install a
dataset, grant rights, download anything or create a second store.
For large regions choose intersecting source sets and independent
windows; automatic regional discovery and coordinated multi-window
surface rendering require further qualification.

### Position 0.1.21 — aligned regional footprint planning

The typed `block.position.terrain_region_plan` v1 accepts a `region`
using the same six lattice fields as a mosaic window, an
`anchor_longitude`, integer `window_rows` and `window_columns`,
and up to 32 source records (`id`, `window` footprint,
`periodic_longitude`). The region is nonpolar, spans less than 180
degrees in longitude, has at most 1024 rows or columns and 262144
unique nodes. At most 64 windows share the existing per-window budget
(256 rows/columns, 16384 nodes). Adjacent windows share one node row
or column. Source alignment uses the same relative lattice/offset
kernel as terrain_mosaic. The plan reports exact region/window
`footprint_nodes` using the union of closed source rectangles,
source IDs, full source node counts and per-window budget status.
Periodic, unsupported, misaligned and outside sources are identified.
No DEM values are interpolated or even read by this footprint operation.
`complete-footprint` means geometric coverage only, not actual height
availability or a continuous terrain certificate.

Use `php system/cli/geodata-catalog.php plan-region REQUEST_JSON`
with `catalogue_sha256`, explicit `model_id`, `source_kind` (dtm/dsm),
`anchor_longitude`, `region`, `window_rows`, and `window_columns`.
The operator adapter sequentially verifies installed catalogue source
envelopes, selects WGS84 ellipsoidal sources matching the model/kind,
reports excluded/expired/revoked/duplicate sources and preserves
licence, attribution and original digests. It returns a canonical
`plan_sha256`, per-window source-byte budgets, and preparable flags.
To prepare a selected window, use
`php system/cli/geodata-catalog.php prepare-planned-window REQUEST_JSON PRIVATE_OUTPUT_JSON`
with `plan_request` (the original planning request), `plan_sha256`,
zero-based `window_index`, explicit approved `operation` name and
its typed `probe`. The current plan must match; existing regional
preparation then verifies all selected datasets, actual overlap
values, source/byte budgets, source expiry and the consumer probe.
The result is an ordinary immutable, not-yet-installed dataset
candidate, with separate measured-node and geometric coverage counts.
No new cache, model grant, automatic download or installation.

### Position 0.1.22 — coherent regional display mesh

`block.position.terrain_region_mesh` v1 accepts the regional lattice
(`region`, `anchor_longitude`, `window_rows`, `window_columns`), selected
`tiles` of `{index, terrain}` (indices of the ordinary region plan),
an explicit WGS84 ellipsoidal `origin` and integer `stride` (0 for auto,
or 1, 2, 4, 8, 16, 32, 64, 128, 256). Optional `face_limit` reserves
renderer capacity, between 2 and 1024. The operation validates at most
16 distinct selected windows and 131072 source nodes (including shared
window boundaries). Windows must match the exact regional subdivisions,
model, DTM/DSM kind and vertical reference. Every shared boundary node
must agree, including nulls and nodes not retained at the chosen detail.
Original node coordinates and heights are used; a coarse patch is
omitted if any underlying fine node is missing. Adjacent windows share
the same edge subdivisions, so no T junction is introduced. One compact
geographic vertex list and one metric ENU vertex list use the same node
indices; the face-window array identifies originating windows. The
result records source-cell counts, represented/omitted cells and per-
window coverage; complete means all source cells represented at the
chosen detail, not a continuous error certificate. The common ENU
projector is also used by the single-window mesh. Its existing 500 km
local range and the common 1024-face renderer budget still apply.

### Position 0.1.23 — aligned regional longitudinal and transverse profiles

The common regional preparation boundary now validates every supplied
window, model and shared edge once, for both mesh and profile calculations.
The new typed read operations `block.position.terrain_region_route_section`
and `block.position.terrain_region_cross_sections` v1 take the same
regional lattice and selected indexed tiles as the regional mesh (no
origin or display stride), plus the existing route or cross-section
parameters. The common WGS84 geodesic station kernels preserve waypoint
indices, chainage and outgoing tangent policy. Original fine grid samples
are used, with the shared bilinear interpolation kernel; display LOD is
not an input to the calculation. Antimeridian indexing uses one canonical
lattice. Each sample records sorted covering window indices; outside,
unavailable-window and nodata are distinct. At shared boundaries all
heights including nulls must agree, even outside the requested profile.
The profile metrics report available sample counts, extrema and adjacent
sample distance/ascent/descent without joining gaps. These are sampled
statistics, not a proof of continuous coverage, exact continuous extrema
or an uncertainty estimate. The full window provenance is retained.
The current limit remains 16 selected windows and 131072 source nodes.
No new direct AI grant or public dataset loader is introduced. The common visualizer implements regional profile rendering, three-way linkage, settled viewport LOD and reviewed selected-sample evidence; real DEM/browser qualification and continuous camera-driven streaming remain open.

### Position 0.1.24 — bounded viewport mesh detail

`block.position.terrain_region_view_mesh` v1 extends the regional mesh
request with a half-open fine-cell lattice rectangle (`column_start`,
`column_end`, `row_start`, `row_end`). An auto stride selects the finest
common power-of-two detail under the face budget for patches intersecting
that viewport, retaining whole aligned patches, including edge patches.
Pan and zoom requests can therefore exclude offscreen patches and use
higher detail in a smaller region without T junctions. All supplied
windows and fine seam nodes are still validated before display. The
result distinguishes whole represented region cells from the intersection
with the requested viewport, including unavailable windows and no-data.
Original coordinates, ENU frame and physical profile samples do not
depend on display detail. The current operation receives a geographic
lattice viewport, not camera pixels: inverse camera/viewport mapping,
continuous camera-driven refresh, coordinated cancellation/cache policy and real-time interaction qualification remain open; the owner navigator supports gesture-settled protected POST updates.

### Position 0.1.25 — local metric profile points

`block.position.terrain_local_points` v1 accepts up to 512 known WGS84
ellipsoidal terrain coordinates and an explicit local origin. It uses
the existing batched WGS84 ECEF/ENU mesh projection, preserves order,
and reports `outside-range` with an empty typed vector for samples beyond 500 km.
No height estimation, display scaling, or camera calculation is performed
by this operation. Geometry owns camera projection; the visualizer uses
the same physical profile samples for map, chart and camera markers.

### Position 0.1.26 — bounded regional sample routing and profile grade

Prepared regional windows retain the common subdivision layout. Each
sample addresses at most four candidate windows by its canonical
fine-grid coordinate instead of scanning all selected windows. Shared
edges and corners still report every covering installed window in
row-major order, including at the antimeridian and partial outer
windows. Existing full seam validation is unchanged.

Regional route and cross-section metrics include maximum uphill and
downhill grade magnitudes in percent, the signed steepest sampled
slope angle in degrees, and the zero-based indices of its adjacent
sample pair. Grade uses height difference divided by positive
geodesic chainage or signed-offset difference, with no display
exaggeration. Missing samples break the sequence; without any
available adjacent pair the grade, angle and indices are null.
These metrics describe sampled intervals only, not a continuous
slope bound, surface aspect or a terrain visibility certificate.

### Position 0.1.27 — native regional cell slope and aspect

`block.position.terrain_region_surface_metrics` v1 accepts the same
validated regional lattice and windows, plus a half-open fine-cell
viewport (at most 256 cells). The unique owning window is addressed
by the integer cell indices. Every result retains row, column,
window index, geographic centre, ordered SW/SE/NE/NW corners and
their original ellipsoidal heights. Four known corner nodes are
required. The bilinear height differential at the centre uses WGS84
prime-vertical and meridional radii on the reference ellipsoid to
express east/north gradients in metres per metre. Slope is the angle
above horizontal; aspect is the downhill bearing clockwise from
geodetic north (null for zero centre gradient). Missing windows and
no-data corners are distinct, and unknown gradients stay null.
The per-row horizontal metric is reused for every cell in that row.
These are native cell-centre estimates, not continuous slope bounds,
slope at a raised observer, orthometric terrain derivatives, or
an accuracy certificate. Neither mesh stride nor camera orientation
is an input to this operation.

### Position 0.1.28 and Astronomy 0.1.22 — sampled regional horizon and solar incidence

The same radial geodesic/ECEF/ENU horizon kernel now consumes a single
prepared tile or an aligned regional sample provider. The regional operation
`block.position.terrain_region_horizon` v1 validates the complete selected
window set and shared seams once, retains all referenced source windows and
per-sample ownership, and distinguishes missing windows, no-data and outside
coverage. Ordered per-ray elevation comparisons identify sampled angular
obstruction or uncertain clearance; they are not a continuous ray trace or
visibility guarantee. The previous single-tile operation retains its schema.
The regional limits are those of the existing preparation and horizon
contracts (16 selected windows, 131072 source nodes, 2048 radial samples).

`block.astronomy.terrain_region_visibility_sample` and
`block.astronomy.terrain_region_solar_window` use the same validated observer
and sampled horizon through the declared Position dependency. No client
profile, silent geometric fallback or crossing across an unknown bracket
is accepted. `block.astronomy.terrain_region_solar_incidence` evaluates up to
64 native cell centres at one UTC instant, reusing one solar ephemeris sample,
computing a separate topocentric ENU direction at each centre and the upward
normal from the Position gradient. It returns a signed incidence cosine and
the clipped unoccluded projected factor, not irradiance, daylight duration,
cast-shadow clearance or a continuous regional solar map. No new public
calculation grant or unreviewed dataset admission.

Synthetic contract fixtures cover antimeridian traversal, source order,
single-grid angle agreement, gaps, observer below the surface, inconsistent
seams, a sampled ridge and analytical slope incidence. The common prepared-window cache and native-cell/provider integration are implemented below. Exact native/browser qualification, continuous camera-driven LOD and real DEM trials remain open.

### Position 0.1.29 / Astronomy 0.1.23 — sampled regional shadows

`block.position.terrain_region_ray_checks` prepares one aligned validated
regional window set, then evaluates up to 32 directions, up to 128 distances
per direction, at most 2048 radial samples in total. The same Position
geodesic / ECEF / ENU horizon kernel is used for each direction, independently
of display LOD. Known sampled obstruction remains known even if a more
distant window is missing; a gap cannot certify clearance. Near equality
within 1e-8 degrees is a sampled contact, not a clear ray. Peak distance and
window ownership accompany the result. A single exact prepared window set
can be reused inside the same PHP request; the pure block has no IO or
cross-request persistent cache.

`block.astronomy.terrain_region_solar_shadows` composes the existing native
cell-centre incidence calculation with the declared Position ray-check
dependency (up to 16 cells at one UTC instant, 128 radial distances, 2048
samples). The observer is explicitly 0.01 m above the native centre height
to avoid numerical contact at the surface. The projected factor is zero for
a back-facing slope or known sampled obstruction, unchanged for sampled
clearance, and null for unknown coverage/contact. A direction with no defined
azimuth remains unknown unless back-facing. The result is a bounded sampled
candidate, not a continuous terrain intersection, irradiance, atmospheric
model, daylight duration or proof that no intermediate/far terrain occludes
the Sun. No new public calculation grant. Existing immutable datasets,
permissions and source preparation remain unchanged.

### Reviewed regional preparation cache and gesture viewport

The operator-only regional preparation adapter now retains prepared window
mosaics in the site's protected derived cache, never as installed datasets.
The cache key binds the catalogue revision, ordered independently verified
dataset digests, exact window and anchor, current application build,
Position and Geometry releases and PHP runtime. The adapter checks live
catalogue state, source permissions/expiry and installed bytes on every
request, including cache hits. Operation-specific envelope and semantic
probe are reconstructed and verified on every request; a cache hit is not
a license, authorization, source authenticity proof or installation.
Sixteen replaceable slots of at most 2 MiB bound retained cache data to
32 MiB. Private paths, typed results, integrity checks, shared storage lock
and atomic replacement are used; a missing, corrupt, colliding or busy
cache is a normal computation fallback. Cache contents are disposable
local derivatives, not a backup or independently reviewed evidence.

The existing regional viewport now has a north-up lattice navigator,
with drag and pointer-wheel zoom preview in the browser. At the end of
the gesture one existing owner/CSRF-protected POST submits the integer
cell viewport and requests automatic stride selection. The server
continues to validate the fine lattice, selected windows, seams and
face/object limits. No oblique screen-to-geography inversion or new
coordinate interpolation is introduced; all actual terrain computations
remain independent of display detail. This is gesture-settled adaptation,
not continuous streaming of newly calculated 3D meshes.

New regression cases cover persistent cold/warm equality, fresh semantic
probes on cache hits, corruption fallback, lock contention, source expiry,
catalogue replacement and integer viewport transformations. Native
qualification, real DEM trials, continuous camera-driven mesh refresh,
larger-region continuous solar analysis and end-to-end live AI use remain open; sampled shadow/duration maps and selected-cell evidence are defined below.

### Native regional solar maps and explicit evidence

The owner-only regional terrain visualizer now offers solar incidence and
sampled shadow analysis alongside slope and aspect. It uses the existing
Astronomy operations and verified native Position cell geometry, not a
second lighting solver or a resampled display mesh. The request explicitly
identifies a UTC instant and, for shadow analysis, strictly increasing radial
distances. The viewport limits are 64 native cells for incidence and 16 for
shadows. Missing provider data never becomes a geometric substitute.
The original typed Astronomy result and its digest remain unchanged by
projection. Native cell corners are joined for the reviewed raster-map
overlay only after exact cell and source identity checks; the existing
north-up lattice presentation remains the fallback.

The incidence legend represents a dimensionless projected factor, without
occlusion or atmosphere. The sampled shadow legend distinguishes known
sampled obstruction, sampled-clear directions, back-facing slopes,
contact and unknown coverage. Contact/unknown cells have no direct-light
factor; no colour certifies continuous or far-field visibility. All new
controls, explanations and legend labels are localized in the six supported
languages.

Selected solar cells use the existing private workspace evidence broker.
The packet binds the exact operation, UTC, sampling request, ephemeris
identity, native result digest and installed window receipts. Only selected
rows are exported. Review, independently authenticated private destination
and separate explicit save remain required; no automatic AI disclosure.
The cache hit/bypass flag is now opt-in diagnostics outside the immutable
preparation receipt, so cold and warm canonical preparation remain identical.

Independent fixtures cover input rejection, distinct zero/unknown colours
and exact native-cell joins. The canonical pinned-provider test checks a
synthetic equatorial native terrain map in daylight and at night and the
selected solar evidence identity. Full native CI, actual reviewed DEM trials,
continuous camera-driven mesh refresh and larger-region solar analysis remain qualification/development work; the duration estimate is defined below.

### Astronomy 0.1.24 — estimated regional direct-light duration

The new internal `block.astronomy.terrain_region_solar_duration` v1
operation partitions a half-open UTC period of at most 24 hours into
midpoint time bins (60–3600 s nominal step, at most 96 bins). The last
shorter bin has its own exact weight. Native Position cell gradients and
the verified Astronomy provider are prepared once; each epoch reuses
the existing solar incidence and regional ray-check kernels. The same
instant calculation remains the reference for each temporal sample.

The operation admits at most 16 cells, 256 cell-bin pairs and 8192
potential radial samples. It returns the midpoint epoch and exact bin
endpoints, per-cell shadow states and projected factors, sampled lit and
unlit bin seconds, unknown-bin seconds, and a known-bin weighted
projected factor in seconds. These are quadrature estimates, not
certified continuous exposure, physical lower/upper bounds, irradiance
or energy. Unknown bins are not treated as darkness; a whole-period
lit fraction is withheld if any bin is unknown. Short events and
obstacles between samples or outside the region may be missed.

The regional visualizer renders a native-cell duration map, a table of
estimated seconds and a slider for per-bin solar states. Time navigation
only changes the presentation of a single immutable result; it never
changes the summary map, source identities or evidence digest. The
private selected-cell packet includes the exact period, bin schedule,
radial request, provider and source receipts, and selected cell time
series; the existing byte budget and separate account consent apply.
Six-language UI, provider-free bin partition checks, provider-backed
flat-terrain day/night and missing-coverage fixtures, and exact
instant/temporal parity checks are included.

Native qualification, real DEM trials, streaming camera LOD and more efficient large-region solar analysis remain open.

### Temporal evidence size and lossless series rows

The selected solar-duration evidence packet uses ordered-field-rows-v1:
time_bin_fields and sample_fields declare the exact ordered columns
once. Each time bin and each selected cell's sample is a positional
row of values. This is a lossless representation of the same typed
result, preserving nulls, numbers, strings and peak-window indices.
The result identity and the common 12000-byte selected-evidence budget
are unchanged. Oversized selections are still refused; no truncation
or implicit disclosure. Provider-backed regression checks decode the
rows and compare canonical digests with the exact source result.


### Astronomy 0.1.25 — batch local direction normalization

Forward and inverse observer transformations batch non-axial angle normalization through the existing declared Geometry `normalize_exact` v1 dependency. Preserve exact decimal input/output and direction order; axial/vertical null values remain null. No new operation, coordinate convention, provider data or external authorization. The current numerical and exact-source runtime acceptance gates still apply.


### Geometry 0.1.13 — reuse of vector and mesh norms

The existing vector-metrics and orthographic mesh-camera implementations reuse already computed norms and vector differences. The same sequential hypot kernel, division, cross products, precision transport, zero-vector semantics, face degeneracy threshold and illumination model remain authoritative. No new operation or API version. The norm reuse helper is internal, not a new caller-supplied norm contract.

### Position 0.1.30 — repeated sampled radial evidence

The existing terrain_region_ray_checks v1 operation shares a compact validated horizon summary for exactly matching observer/azimuth inputs within one invocation. Region, tiles and radial distance sequence are fixed by that invocation. Query IDs and comparison altitudes remain separate, in original order. Preserve logical requested-sample budgets, below-surface/missing-window and sampled-clearance semantics and exact peak provenance. Do not retain a cross-call terrain or authorization cache. Repeated and distinct-ray results are checked against individual calls; no continuous line-of-sight claim or external API grant is added.
