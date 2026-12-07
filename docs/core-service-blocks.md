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

This standalone distribution contains Geometry 0.1.12 (API 1) only, as declared in the [authoritative service catalogue](../system/core/service-blocks.json). Other subject-specific libraries may be supplied by separately reviewed compatible distributions; they are not installed or required here. Geometry owns abstract mathematical operations, while the core owns the authorized visualizer. Geographic reference-system semantics and other domain computations require their own optional contracts.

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
