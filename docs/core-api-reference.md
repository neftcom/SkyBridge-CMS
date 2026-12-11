# Unified core and thematic block API reference

Reference for the common SkyBridge CMS core and selected technical libraries. Source definitions and live availability checks remain authoritative. See [VERSION](../VERSION) for the application identity.

## API architecture

The CMS has one typed operation catalogue. The common core owns identities, authorization, schema/data storage, pages, files, search, localization, rendering, scheduling, backup/restore, networking and AI integration. Autonomous application modules and optional trusted thematic blocks extend that catalogue under declared names and operation versions. Not every core service has a separately registered operation; service availability is distinct from API exposure.

| Layer | Canonical declaration | Purpose |
|---|---|---|
| Common services | [services.php](../system/core/services.php), [service-catalog.php](../system/core/service-catalog.php) | Service names and built-in typed API; merge project, workspace, visualizer, calculations and block definitions. |
| Technical blocks | [service-blocks.json](../system/core/service-blocks.json), [service-block-api.php](../system/core/service-block-api.php) | `block.<id>.<operation>` names, exact operation schemas and declared dependencies; pure read operations. |
| Application modules | Reviewed `module.json` manifests, [module-api.php](../system/core/module-api.php) | `module.<id>.<operation>` declarations; own workflows and domain data. |
| Dispatch | [api.php](../system/core/api.php), [api-execution.php](../system/core/api-execution.php), [api-read-plan.php](../system/core/api-read-plan.php) | Type/version/caller/ACL validation, snapshots, read graph, batched reads and reviewed writes. |
| HTTP/mobile | [mobile-api-format.php](../system/core/mobile-api-format.php), [mobile-api.md](mobile-api.md) | Explicit, separately versioned HTTPS wire subset. |
| AI | [ai-core-api.md](ai-core-api.md) | Reviewed public/account evidence projections; no blanket right to call internal operations. |

A provider declaration contains a stable ID, service, integer operation version, effect, access class, description, required field names, typed input and result schemas. Read definitions may include batching/coalescing and graph composition; writes require the separately declared transport and trusted authorization. Types and nested/list shapes are defined by [api-types.php](../system/core/api-types.php) and the canonical declarations. Unknown keys, missing required keys, incompatible versions and invalid types fail validation. Numerical decimal strings must retain the documented units, precision and domain restrictions; they are not arbitrary JSON numbers.

`cms_core_api_definitions()` is the authoritative combined internal registry. `cms_core_api_catalog()` returns the descriptive catalogue without executable handler names, and includes block availability. The following internal PHP entry points are for trusted code, not remotely callable endpoints:

- `cms_core_api_call($operation, $input, $context, $version)` — scalar operation with exact version pin; read or explicitly authorized write.
- `cms_core_api_read_many($operation, $inputs, $context)` — batch of the same read operation.
- `cms_core_api_read_plan($groups, $context)` — grouped reads in a common execution plan, with result/error separation; dependent reads use the read-job graph.
- `CmsCoreApiContext` — trusted anonymous, session, native, page-render, owner or background context, selected by the server, not an actor supplied by a caller or model.

An internal `public` access class means an operation can execute without a user principal in the reviewed internal dispatcher. It does **not** make it a public HTTP route or an AI tool. `viewer` can use anonymous or server-verified session context; `account` needs current account authorization and the live domain ACL. Page-render contracts may contain browser-only state and are never general-purpose external read models. `browser_post` writes use trusted browser authorization and CSRF; `background_db` operations use the existing scheduler's authorization and transactional lifecycle. Native writes have their own explicit scoped adapter. No direct SQL, arbitrary code dispatch, credentials or undocumented access elevation.

## Common core services

The service registry includes database and module lifecycle; pages/navigation/hosts; users/access/security/locale; files and output formats; editor, constructor/site builder, typed pages, content/type/query/view/form/component services; visualizer and branding; discussions and scoped/paid access; network, messaging and delivery; AI, events, scheduler and calculations; backups, history and diagnostics. See [services.php](../system/core/services.php) for exact IDs and [architecture-core.md](architecture-core.md) for implementation boundaries. Optional technical service IDs are appended from the block registry; they never replace mandatory services.

## Registered common core operations (93)

The following list covers every common-core operation in the current expected registry, including internal page projections, but excludes module-owned operations. All are source declarations, not evidence that a target server or browser has passed qualification. Exact input/result schemas are in the linked source for each group. Transport `internal` means no special transport is declared on the internal operation; external access still requires its own approved adapter.

### Content, search, discovery, events and scheduler (23)

Schema source: [`system/core/service-catalog.php`](../system/core/service-catalog.php).

| Operation | Version | Effect / access | Declared transport | Description |
|---|---:|---|---|---|
| `search.query` | 1 | read / viewer | `internal` | Search visible materials using an anonymous or server-verified session context. |
| `search.evidence` | 1 | read / public | `internal` | Find exclusively public source excerpts for a natural-language question. |
| `structures.catalog` | 1 | read / account | `internal` | List structures and placement links authorized for the current account. |
| `content.management` | 1 | read / account | `internal` | Read delegated settings and allowed type/placement targets; select at most one type or block. |
| `types.rules.write` | 1 | write / account | `browser_post` | Replace delegated material-type rules at the expected revision. |
| `public_addresses.page` | 1 | read / public | `internal` | Read a page of publicly discoverable canonical addresses; independent of Sitemap. |
| `selection.query` | 1 | read / viewer | `internal` | Read authorized materials and replies in a configured selection. |
| `placements.submission.write` | 1 | write / account | `browser_post` | Change whether a delegated placement accepts submissions at the expected block revision. |
| `content.placements.catalog` | 1 | read / account | `internal` | List accessible material placements on the current site origin; returns block IDs and revisions for material reads. |
| `content.placement.read` | 1 | read / account | `internal` | Read published visible materials in a live placement at its revision. Supply entry_id for detail and optionally entry_revision; no private fields, binary file paths, or drafts. |
| `content.placement.render` | 1 | read / viewer | `page_render` | Internal browser projection of a live material placement, including form and editor state. |
| `evidence.read` | 1 | read / account | `internal` | Read one explicitly selected and reviewed core or module projection. No archive listing or writes. |
| `module.placement.render` | 1 | read / viewer | `page_render` | Internal projection of a live placement by its own declared module provider. |
| `navigation.group.render` | 1 | read / viewer | `page_render` | Internal navigation projection for the current page and verified viewer. |
| `scheduler.enqueue` | 1 | write / account | `browser_post` | Schedule an authorized registered transactional operation with an idempotency key and UTC execution time. |
| `scheduler.list` | 1 | read / account | `internal` | Read only the current account’s scheduled operation metadata. |
| `scheduler.metadata` | 1 | read / account | `internal` | Read current account scheduled job metadata without inputs, results or credentials. |
| `scheduler.cancel` | 1 | write / account | `browser_post` | Cancel an owned queued, paused or leased operation at its expected revision. |
| `scheduler.pause` | 1 | write / account | `browser_post` | Pause an owned operation and invalidate any outstanding lease. |
| `scheduler.resume` | 1 | write / account | `browser_post` | Resume an owned paused operation after renewed authorization. |
| `content.archive` | 1 | write / account | `background_db` | Archive a material at its expected revision under the current domain moderation grant. |
| `content.publish` | 1 | write / account | `background_db` | Publish a material at its expected revision and not-before date under current moderation rights. |
| `events.observe` | 1 | write / account | `background_db` | Record the current public event generation without acknowledging a module subscription. |

### Calculation execution (8)

Schema source: [`system/core/calculation-format.php`](../system/core/calculation-format.php).

| Operation | Version | Effect / access | Declared transport | Description |
|---|---:|---|---|---|
| `calculation.catalog` | 1 | read / account | `internal` | Available declared pure calculations. |
| `calculation.run` | 1 | read / account | `internal` | Execute a bounded batch of a registered pure operation. |
| `calculation.status` | 1 | read / account | `internal` | Read current owned calculation status and provenance. |
| `calculation.results` | 1 | read / account | `internal` | Read a bounded page of committed owned calculation results. |
| `calculation.evidence` | 1 | read / account | `internal` | Read one explicitly selected completed owned result at its exact revision, position and SHA-256. No input, archive listing or execution. |
| `calculation.submit` | 1 | write / account | `browser_post` | Submit a durable pure calculation batch to the shared scheduler. |
| `calculation.control` | 1 | write / account | `browser_post` | Pause, resume, cancel or purge a terminal owned calculation at its current revision. |
| `calculation.export` | 1 | write / account | `browser_post` | Export completed owned calculation results to a private workspace file. |

### Projects, roles and membership (18)

Schema source: [`system/core/project-api.php`](../system/core/project-api.php).

| Operation | Version | Effect / access | Declared transport | Description |
|---|---:|---|---|---|
| `project.groups.mine` | 1 | read / account | `internal` | List current account memberships and invitations. |
| `project.group.admin` | 1 | read / account | `internal` | Read an authorized group administration model. |
| `project.group.create` | 1 | write / account | `browser_post` | Create a project under an explicit site permission. |
| `project.group.metadata` | 1 | write / account | `browser_post` | Update project metadata at its revision. |
| `project.role.save` | 1 | write / account | `browser_post` | Create or update a locally scoped role. |
| `project.role.delete` | 1 | write / account | `browser_post` | Delete a role within the current delegation ceiling. |
| `project.member.invite` | 1 | write / account | `browser_post` | Invite an account with locally scoped role assignments. |
| `project.member.reply` | 1 | write / account | `browser_post` | Accept or decline the current account invitation. |
| `project.member.roles` | 1 | write / account | `browser_post` | Replace local role assignments at the project revision. |
| `project.member.remove` | 1 | write / account | `browser_post` | Remove an authorized member or leave a project. |
| `project.owner.offer` | 1 | write / account | `browser_post` | Offer ownership to an active participant. |
| `project.owner.reply` | 1 | write / account | `browser_post` | Accept or decline an ownership offer. |
| `project.group.archive` | 1 | write / account | `browser_post` | Archive a project without deleting data. |
| `project.group.restore` | 1 | write / account | `browser_post` | Restore an archived project with its recorded owner. |
| `project.member.invite_login` | 1 | write / account | `browser_post` | Invite a verified account by exact login without a global directory. |
| `project.member.leave` | 1 | write / account | `browser_post` | Leave the project as the current account. |
| `project.owner.cancel` | 1 | write / account | `browser_post` | Cancel the current project ownership offer. |
| `project.group.detach` | 1 | write / account | `browser_post` | Explicitly release ownership of an archived project. |

### Workspace files and resource permissions (19)

Schema source: [`system/core/workspace-api.php`](../system/core/workspace-api.php).

| Operation | Version | Effect / access | Declared transport | Description |
|---|---:|---|---|---|
| `workspace.root` | 1 | read / account | `internal` | List one authorized root tree across all owners. |
| `workspace.children` | 1 | read / viewer | `internal` | List authorized children or recoverable deleted nodes. |
| `workspace.node.read` | 1 | read / viewer | `internal` | Read the current authorized file or folder metadata. |
| `workspace.file.text` | 1 | read / viewer | `internal` | Read current UTF-8 source as data, never historical or executable HTML. |
| `workspace.policy.read` | 1 | read / account | `internal` | Read a first-level policy under its resource share permission. |
| `workspace.folder.create` | 1 | write / account | `browser_post` | Create a folder under the current resource policy. |
| `workspace.file.create_text` | 1 | write / account | `browser_post` | Create a private or explicitly shared UTF-8 file. |
| `workspace.file.save_text` | 1 | write / account | `browser_post` | Append a content version at the expected revisions. |
| `workspace.copy.destinations` | 1 | read / account | `internal` | List authorized copy destinations across owner namespaces. |
| `workspace.node.copy` | 1 | write / account | `browser_post` | Copy the current live subtree to an authorized folder with independent identities and explicit audience confirmation. |
| `workspace.node.move` | 1 | write / account | `browser_post` | Rename or move a node; changing inherited scope requires explicit confirmation. |
| `workspace.node.delete` | 1 | write / account | `browser_post` | Soft-delete a node and hide its descendants. |
| `workspace.node.restore` | 1 | write / account | `browser_post` | Restore a node without changing its identity or history. |
| `workspace.node.purge` | 1 | write / account | `browser_post` | Permanently remove a confirmed trash subtree and its versions as owner. |
| `workspace.policy.write` | 1 | write / account | `browser_post` | Replace first-level resource grants within the current delegation ceiling. |
| `workspace.destinations` | 1 | read / account | `internal` | List current permitted move destinations. |
| `workspace.policy.audience` | 1 | write / account | `browser_post` | Change default audiences without discarding explicit grants. |
| `workspace.policy.grant` | 1 | write / account | `browser_post` | Add, change or remove a scoped explicit grant. |
| `workspace.policy.grant_login` | 1 | write / account | `browser_post` | Grant to a verified account by exact login. |

### Common visualizer (25)

Schema source: [`system/core/visualizer/api.php`](../system/core/visualizer/api.php).

| Operation | Version | Effect / access | Declared transport | Description |
|---|---:|---|---|---|
| `visualizer.validate` | 1 | read / viewer | `internal` | Normalize a neutral visual document without querying a data source. |
| `visualizer.line_scene` | 1 | read / viewer | `internal` | Build a neutral scene from ordered display coordinates with explicit missing points. |
| `visualizer.svg` | 1 | read / viewer | `internal` | Render a validated neutral scene as inert SVG. |
| `visualizer.svg_private` | 1 | read / account | `internal` | Render a validated neutral scene as inert SVG. |
| `visualizer.line_scene_private` | 1 | read / account | `internal` | Build a private neutral scene in the authorized account read graph. |
| `visualizer.project_rows` | 1 | read / viewer | `internal` | Project authorized record rows into bounded neutral display data. |
| `visualizer.project_rows_private` | 1 | read / account | `internal` | Project authorized record rows into bounded neutral display data. |
| `visualizer.select_data` | 1 | read / viewer | `internal` | Select exact rows and columns of an already authorized revision-bound neutral dataset. |
| `visualizer.select_data_private` | 1 | read / account | `internal` | Select exact rows and columns of an already authorized revision-bound neutral dataset. |
| `visualizer.chart_scene` | 1 | read / viewer | `internal` | Build a bounded line, scatter or grouped bar scene from neutral display data. |
| `visualizer.chart_scene_private` | 1 | read / account | `internal` | Build a bounded line, scatter or grouped bar scene from neutral display data. |
| `visualizer.table` | 1 | read / viewer | `internal` | Render neutral display data as a safe accessible HTML table. |
| `visualizer.table_private` | 1 | read / account | `internal` | Render neutral display data as a safe accessible HTML table. |
| `visualizer.view_svg` | 1 | read / viewer | `internal` | Render a selected viewport and layers of an authorized neutral scene. |
| `visualizer.view_svg_private` | 1 | read / account | `internal` | Render a selected viewport and layers of an authorized neutral scene. |
| `visualizer.map_scene` | 1 | read / viewer | `internal` | Build a neutral scene from already projected geographic features and relief contours. |
| `visualizer.map_scene_private` | 1 | read / account | `internal` | Build a neutral scene from already projected geographic features and relief contours. |
| `visualizer.chart_link_scene` | 1 | read / viewer | `internal` | Build a chart with row-to-object links. |
| `visualizer.chart_link_scene_private` | 1 | read / account | `internal` | Build a chart with row-to-object links. |
| `visualizer.link_views` | 1 | read / viewer | `internal` | Synchronize a selection between two authorized revision-bound scenes. |
| `visualizer.link_views_private` | 1 | read / account | `internal` | Synchronize a selection between two authorized revision-bound scenes. |
| `visualizer.surface_scene` | 1 | read / viewer | `internal` | Display projected triangle surfaces with explicit scalar bands and optional depth order. |
| `visualizer.surface_scene_private` | 1 | read / account | `internal` | Display projected triangle surfaces with explicit scalar bands and optional depth order. |
| `visualizer.camera_surface_scene` | 1 | read / viewer | `internal` | Fit an orthographic mesh and apply source-calculated face lighting. |
| `visualizer.camera_surface_scene_private` | 1 | read / account | `internal` | Fit an orthographic mesh and apply source-calculated face lighting. |

## Implemented thematic block extensions (177 operations)

All four technical blocks are present in the standalone source catalogue, API generation 1, selected in the distribution descriptor; site selection, compatible dependency closure, code/data presence and runtime readiness are separate checks. Only the canonical registry and live state determine availability. Block providers return typed neutral data and receive no database handle, account identity or arbitrary I/O authority. The optional Astrology block follows the same service contract; it owns no account, chart archive, provider or theme.

| Block | Library version | API generation | Direct block dependencies | Registered operations |
|---|---|---:|---|---:|
| `geometry` | 0.1.13 | 1 | None | 26 |
| `position` | 0.1.32 | 1 | `geometry` | 59 |
| `astronomy` | 0.1.27 | 1 | `geometry`, `position` | 43 |
| `astrology` | 0.1.23 | 1 | `geometry`, `position` | 49 |

The operation name in each subsection is relative to the indicated prefix. Use the complete name when declaring/calling it. The exact nested input/result schema is in [service-blocks.json](../system/core/service-blocks.json); tables expose every operation, its exact version, required/optional top-level input names, result names and description. For semantics, numerical restrictions, model coverage and provenance, consult [core-service-blocks.md](core-service-blocks.md). The calculation marker indicates explicit opt-in to the common calculation facade, not automatic external exposure. A dash means no fields/opt-in.

### geometry — `block.geometry.*`

| Operation | Version | Required input | Optional input | Result fields | Calculation | Description |
|---|---:|---|---|---|---|---|
| `normalize` | 1 | `degrees` | — | `unsigned`, `signed` | Yes | Normalize an angle in degrees to the unsigned and signed circle conventions. |
| `separation` | 1 | `longitude_a`, `latitude_a`, `longitude_b`, `latitude_b` | — | `degrees` | Yes | Compute angular separation on a unit sphere, in degrees, in one coordinate frame. |
| `circle_points` | 1 | `angles`, `radius`, `center_x`, `center_y` | — | `points` | Yes | Project multiple circle positions into screen coordinates in a single read. |
| `normalize_exact` | 1 | `degrees` | — | `unsigned`, `signed` | — | Normalize finite binary64 angles without display rounding. |
| `circular_partition` | 1 | `starts`, `angles`, `minimum_width` | — | `widths`, `sectors` | — | Validate one ordered winding of half-open circular sectors and locate multiple angles, preserving caller order. |
| `vector_metrics` | 1 | `a`, `b` | — | `dimension`, `sum`, `difference`, `dot`, `cross`, `norm_a`, `norm_b`, `distance`, `unit_a`, `unit_b`, `projection_a_on_b`, `angle_degrees` | — | Compute two- or three-dimensional vector sums, differences, products, norms, distance, projection and angle. |
| `matrix_product` | 1 | `a`, `b` | — | `matrix` | — | Multiply two small square row-major matrices, using column-vector convention. |
| `affine_transform` | 1 | `matrix`, `offset`, `points`, `mode` | — | `points` | — | Apply or invert a two- or three-dimensional affine transform to a bounded list of points. |
| `spherical_to_cartesian` | 1 | `longitude`, `latitude`, `radius` | — | `vector` | — | Convert abstract spherical longitude, latitude and radius to a right-handed Cartesian vector. |
| `cartesian_to_spherical` | 1 | `vector` | — | `radius`, `longitude`, `latitude` | — | Convert a three-dimensional Cartesian vector to spherical radius and angles, withholding undefined angles. |
| `line_line_2d` | 1 | `point_a`, `direction_a`, `point_b`, `direction_b` | — | `state`, `point`, `distance_a`, `distance_b` | — | Classify intersection of two infinite two-dimensional lines and report signed distances along their unit directions. |
| `line_plane` | 1 | `point`, `direction`, `plane_point`, `normal` | — | `state`, `point`, `distance` | — | Classify intersection of an infinite three-dimensional line and plane, with signed distance along the unit line direction. |
| `plane_plane` | 1 | `point_a`, `normal_a`, `point_b`, `normal_b` | — | `state`, `point`, `direction` | — | Classify two infinite planes and return a point and unit direction for a well-conditioned intersection line. |
| `line_sphere` | 1 | `point`, `direction`, `center`, `radius` | — | `state`, `points`, `distances` | — | Classify an infinite line and abstract sphere, with ordered intersections and signed distances; withhold near-tangent solutions. |
| `plane_sphere` | 1 | `plane_point`, `normal`, `center`, `radius` | — | `state`, `center`, `normal`, `radius` | — | Classify an infinite plane and abstract sphere, returning a circle or tangent point when well-conditioned. |
| `polygon_topology` | 1 | `rings`, `points` | — | `orientations`, `classifications` | — | Validate bounded planar shell and holes and classify points with a scale-relative boundary band. |
| `polygon_clip_slab` | 1 | `rings`, `min_x`, `max_x` | — | `polygons` | — | Clip a bounded simple planar polygon with holes to a vertical slab, preserving disconnected components. |
| `spherical_polygon_topology` | 1 | `center`, `rings`, `points`, `boundary_degrees` | — | `orientations`, `classifications`, `boundary_distance_degrees` | — | Validate minor-great-circle polygons in a selected hemisphere and classify spherical vectors with boundary distances. |
| `line_ellipsoid` | 1 | `point`, `direction`, `semi_axes` | — | `state`, `points`, `distances` | — | Intersect an infinite line with an origin-centred axis-aligned abstract ellipsoid; signed distances and conditioning states. |
| `sphere_tangent_cones` | 1 | `source_center`, `target_center`, `source_radius`, `occluder_radius`, `target_radius` | — | `source_distance`, `axial_distance`, `radial_distance`, `inner_apex_distance`, `inner_half_angle_degrees`, `outer_half_angle_degrees`, `contact_band`, `domain`, `inner_region`, `inner_margin`, `outer_margin`, `inner_state`, `outer_state` | — | Common tangent cones of two finite spheres and forward target-sphere relation; explicit apex and contact conditioning. |
| `sampled_extrema` | 1 | `values` | — | `coverage`, `sample_count`, `extrema` | — | Classify interior minima and maxima of ordered finite samples, including equal-valued runs; no interpolation. |
| `tangent_cone_contours` | 1 | `source_center`, `occluder_center`, `source_radius`, `occluder_radius`, `semi_axes`, `samples_per_cone` | — | `coverage`, `samples_per_cone`, `axis`, `basis_u`, `basis_v`, `contours` | — | Sample forward finite-sphere tangent-cone generators against an axis-aligned ellipsoid; explicit missing rays and branches. |
| `tangent_cone_contours_refined` | 1 | `source_center`, `occluder_center`, `source_radius`, `occluder_radius`, `semi_axes`, `samples_per_cone`, `refinement_depth` | — | `coverage`, `samples_per_cone`, `axis`, `basis_u`, `basis_v`, `contours`, `refinement_depth`, `transition_step_degrees` | — | Refine observed state/branch changes between adjacent cyclic generator samples, with explicit angular brackets and bounded work. |
| `disc_overlap` | 1 | `radius_a`, `radius_b`, `center_distance` | — | `model`, `state`, `overlap_area`, `fraction_a`, `fraction_b` | — | Planar circle overlap area and covered fractions with stable segment calculation and bounded radius conditioning. |
| `mesh_camera` | 1 | `vertices`, `values`, `faces`, `azimuth_degrees`, `elevation_degrees`, `vertical_scale`, `light_direction`, `ambient` | — | `algorithm`, `vertices`, `faces`, `illumination`, `degenerate_faces` | — | Project an oriented Cartesian triangle mesh through an orthographic camera with explicit yaw/elevation, calculating directional face illumination on original geometry. |
| `polar_points` | 1 | `center_x`, `center_y`, `points` | — | `points` | — | Convert bounded angle/radius pairs into display coordinates using the common circle geometry convention. |

### position — `block.position.*`

| Operation | Version | Required input | Optional input | Result fields | Calculation | Description |
|---|---:|---|---|---|---|---|
| `instant` | 1 | `local_time`, `zone`, `offset`, `latitude`, `longitude` | — | `local_time`, `zone`, `offset`, `utc`, `latitude`, `longitude`, `tzdb`, `calendar` | — | Resolve an explicit civil instant and coordinates. |
| `coordinate` | 1 | `kind`, `value` | — | `value` | — | Validate one geographic coordinate. |
| `civil_day` | 1 | `date`, `zone` | — | `date`, `start_utc`, `end_utc`, `seconds`, `next_date` | — | Resolve the UTC interval of a civil date. |
| `utc` | 1 | `utc` | — | `timestamp` | — | Validate a canonical UTC label and resolve epoch seconds. |
| `zone` | 1 | `zone` | — | `zone` | — | Validate an IANA civil time zone. |
| `local` | 1 | `utc`, `zone` | — | `date`, `time`, `offset`, `offset_seconds`, `weekday` | — | Convert a canonical UTC label to local civil fields with historical offset seconds. |
| `coordinate_exact` | 1 | `kind`, `value`, `encoding` | — | `value` | — | Validate a terrestrial latitude or longitude with the existing decimal8 or lossless binary64 encoding; return exact decimal transport. |
| `ellipsoid` | 1 | `ellipsoid` | — | `semi_major_m`, `semi_minor_m`, `inverse_flattening`, `eccentricity_squared` | — | Return explicit terrestrial reference ellipsoid parameters; not a datum conversion. |
| `geodetic_to_ecef` | 1 | `ellipsoid`, `latitude`, `longitude`, `height_m` | — | `vector_m` | — | Convert geodetic degrees and ellipsoidal height in metres to same-frame ECEF XYZ. |
| `ecef_to_geodetic` | 1 | `ellipsoid`, `vector_m` | — | `latitude`, `longitude`, `height_m` | — | Convert same-frame ECEF XYZ in metres to geodetic degrees and ellipsoidal height; polar longitude is undefined. |
| `ecef_to_geocentric` | 1 | `vector_m` | — | `radius_m`, `latitude`, `longitude` | — | Convert ECEF XYZ to geocentric angles in degrees and radial distance in metres. |
| `geocentric_to_ecef` | 1 | `latitude`, `longitude`, `radius_m` | — | `vector_m` | — | Convert geocentric degrees and radial distance in metres to same-frame ECEF XYZ. |
| `local_frame` | 1 | `ellipsoid`, `latitude_origin`, `longitude_origin`, `height_origin_m`, `direction`, `vector_m` | — | `vector_m` | — | Transform a same-frame ECEF point and local east-north-up coordinates, in metres. |
| `local_frame_points` | 1 | `ellipsoid`, `latitude_origin`, `longitude_origin`, `height_origin_m`, `direction`, `points_m` | — | `points_m` | — | Transform up to 512 same-frame ECEF or local ENU points with one geographic origin, in metres, preserving order. |
| `geodesic_inverse` | 2 | `ellipsoid`, `latitude_a`, `longitude_a`, `latitude_b`, `longitude_b` | — | `state`, `distance_m`, `azimuth_a`, `azimuth_b`, `alternatives` | — | Solve shortest ellipsoidal distance and forward endpoint azimuths, with explicit ambiguity and bounded nonconvergence. |
| `geodesic_direct` | 1 | `ellipsoid`, `latitude`, `longitude`, `azimuth`, `distance_m` | — | `latitude`, `longitude`, `azimuth_b` | — | Compute destination and forward arrival azimuth from geodetic degrees, azimuth and metres. |
| `project` | 2 | `crs`, `latitude`, `longitude` | — | `easting_m`, `northing_m` | — | Project WGS84 geographic degrees to Mercator, UTM or UPS named CRS in metres. |
| `unproject` | 2 | `crs`, `easting_m`, `northing_m` | — | `latitude`, `longitude` | — | Invert supported Mercator, UTM or UPS coordinates; longitude is null at the UPS pole. |
| `standard_grid` | 1 | `latitude`, `longitude` | — | `crs`, `hemisphere`, `zone` | — | Select the WGS84 UTM or UPS grid, including Norway and Svalbard exceptions. |
| `split_antimeridian` | 1 | `points` | — | `parts` | — | Cut a sampled geographic polyline at the antimeridian with explicit seam-side vertices and linear interpolation. |
| `helmert` | 1 | `source_frame`, `target_frame`, `definition_id`, `direction`, `convention`, `coordinate_epoch`, `reference_epoch`, `parameters`, `rates`, `points_m` | — | `definition_id`, `source_frame`, `target_frame`, `coordinate_epoch`, `points_m` | — | Apply explicit epoch-adjusted small-angle Helmert parameters to bounded same-epoch ECEF points. |
| `propagate_ecef` | 1 | `frame`, `motion_id`, `epoch_from`, `epoch_to`, `points` | — | `frame`, `motion_id`, `epoch`, `points_m` | — | Propagate same-frame ECEF positions with supplied constant velocities and decimal-year epochs. |
| `geoid_heights` | 1 | `model_id`, `revision`, `horizontal_frame`, `vertical_datum`, `tide_system`, `direction`, `grid`, `points` | — | `model_id`, `revision`, `horizontal_frame`, `vertical_datum`, `tide_system`, `samples` | — | Sample explicit geoid tiles and optionally convert ellipsoidal and orthometric heights. |
| `geographic_bounds` | 1 | `points` | — | `south`, `north`, `longitude_state`, `west`, `east`, `span_degrees`, `crosses_antimeridian` | — | Find latitude extent and minimal circular longitude interval for sample points. |
| `split_geodesic_antimeridian` | 1 | `ellipsoid`, `points` | — | `parts` | — | Cut unique shortest ellipsoid geodesic edges at the antimeridian by bounded numerical root solving. |
| `polygon_metrics` | 1 | `ellipsoid`, `rings` | — | `rings`, `perimeter_m`, `signed_area_m2`, `area_m2` | — | Calculate ellipsoid geodesic ring perimeters and algebraic signed areas, without a polygon topology claim. |
| `reference_catalog` | 1 | — | — | `revision`, `crs`, `transforms`, `geoids` | — | Describe the finite reviewed terrestrial CRS, operation and external geoid metadata catalogue. |
| `registered_frame_transform` | 1 | `operation_id`, `source_crs`, `target_crs`, `coordinate_epoch`, `points_m` | — | `definition_id`, `source_frame`, `target_frame`, `coordinate_epoch`, `points_m` | — | Apply an explicit pinned EPSG frame transformation to bounded same-epoch ECEF coordinates. |
| `polygon_topology` | 1 | `rings`, `points` | — | `orientations`, `classifications` | — | Validate a regional geographic linear-edge polygon and classify points in its unwrapped longitude chart. |
| `split_polygon_antimeridian` | 1 | `rings` | — | `polygons` | — | Clip a regional geographic linear-edge polygon with holes into seam-separated polygon components. |
| `great_circle_polygon_topology` | 1 | `center`, `rings`, `points`, `boundary_degrees` | — | `orientations`, `classifications`, `boundary_distance_degrees` | — | Validate geographic spherical polygons in a selected hemisphere, including pole and seam cases. |
| `geodesic_polygon_preview` | 1 | `ellipsoid`, `center`, `rings`, `points`, `boundary_degrees`, `max_segment_m` | — | `orientations`, `classifications`, `boundary_distance_degrees`, `approximation`, `sampled_rings`, `sample_count`, `max_step_m` | — | Sample unique ellipsoid geodesic ring edges and classify their approximate spherical contour. |
| `local_vectors` | 1 | `latitude_origin`, `longitude_origin`, `direction`, `vectors` | — | `vectors` | — | Rotate free vectors between ECEF and local ENU using one geographic basis, without origin translation. |
| `time_scales` | 1 | `utc`, `nanoseconds`, `offsets` | — | `algorithm`, `offsets`, `utc`, `tai`, `tt`, `ut1`, `delta_t_nanoseconds` | — | Convert an ordinary post-1971 UTC label to split MJD UTC/TAI/TT/UT1 with supplied epoch-matched offsets. |
| `ellipsoid_line` | 1 | `ellipsoid`, `point_m`, `direction` | — | `ellipsoid`, `state`, `points` | — | Intersect a terrestrial reference ellipsoid with an ECEF line; geodetic surface coordinates and signed distances in metres. |
| `tangent_cone_contours` | 1 | `ellipsoid`, `source_center_m`, `occluder_center_m`, `source_radius_m`, `occluder_radius_m`, `samples_per_cone` | — | `ellipsoid`, `coverage`, `samples_per_cone`, `axis`, `basis_u`, `basis_v`, `contours` | — | Map sampled finite-sphere tangent cone intersections to terrestrial geodetic coordinates; preserve gaps and polar longitude. |
| `tangent_cone_contours_refined` | 1 | `ellipsoid`, `source_center_m`, `occluder_center_m`, `source_radius_m`, `occluder_radius_m`, `samples_per_cone`, `refinement_depth` | — | `ellipsoid`, `coverage`, `samples_per_cone`, `axis`, `basis_u`, `basis_v`, `contours`, `refinement_depth`, `transition_step_degrees`, `path_model` | — | Refine sampled terrestrial cone boundaries and supply separate seam-split display polylines without inferring a region. |
| `terrain_heights` | 1 | `terrain`, `points` | — | `algorithm`, `reference`, `samples` | — | Sample prepared WGS84 terrain point grids using the common geoid interpolation kernel; retain explicit vertical reference and no-data. |
| `terrain_horizon` | 1 | `terrain`, `observer`, `azimuths_degrees`, `distances_m` | — | `algorithm`, `coverage`, `azimuth_reference`, `reference`, `observer`, `observer_surface_state`, `observer_surface_height_m`, `observer_height_above_surface_m`, `maximum_distance_m`, `requested_samples`, `available_samples`, `state`, `rays` | — | Sample radial terrain elevation angles using a prepared WGS84 ellipsoidal height grid and shared geodesic/ECEF/ENU kernels; not a continuous horizon certificate. |
| `terrain_normalize` | 1 | `terrain`, `geoid`, `terrain_tide_system`, `geoid_source_sha256` | — | `algorithm`, `coverage`, `state`, `source_terrain`, `geoid_reference`, `geoid_source_sha256`, `input_sha256`, `normalized_tile_sha256`, `total_nodes`, `counts`, `terrain` | — | Normalize reviewed orthometric WGS84 terrain point samples with a matching geoid grid and explicit tide reference; retain missing nodes and provenance. |
| `terrain_mosaic` | 1 | `tiles`, `anchor_longitude` | `window` | `algorithm`, `state`, `input_sha256`, `source_tiles`, `total_nodes`, `available_nodes`, `terrain` | — | Join aligned regional WGS84 ellipsoidal point grids, optionally in an explicit bounded nonpolar window; no resampling, null gaps retained, contradictory overlaps rejected. |
| `terrain_region_plan` | 1 | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `sources` | — | `algorithm`, `state`, `total_nodes`, `footprint_nodes`, `windows`, `rejected` | — | Plan bounded overlapping regional terrain windows on one aligned lattice using only source footprints; distinguish geometric footprint coverage from available elevation values. |
| `terrain_region_mesh` | 1 | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `origin`, `stride` | `face_limit` | `algorithm`, `state`, `stride`, `total_windows`, `selected_windows`, `region_cells`, `selected_cells`, `represented_cells`, `omitted_cells`, `windows`, `geographic_vertices`, `origin`, `vertices`, `values`, `faces`, `node_indices`, `face_windows` | — | Combine selected aligned regional DEM windows in one WGS84 ENU frame, validating shared nodes and using bounded conservative display detail without bridging missing fine nodes. |
| `terrain_section` | 1 | `terrain`, `start`, `end`, `segments` | — | `algorithm`, `reference`, `state`, `length_m`, `step_m`, `samples` | — | Sample the prepared terrain along a unique shortest WGS84 geodesic between two endpoints, retaining distance, height reference and missing samples. |
| `terrain_mesh` | 1 | `terrain` | — | `algorithm`, `reference`, `state`, `vertices`, `faces`, `missing_cells`, `total_cells` | — | Return bounded geographic terrain vertices and consistently oriented triangular faces, excluding every cell with missing corner heights. |
| `terrain_route_section` | 1 | `terrain`, `waypoints`, `max_step_m` | — | `algorithm`, `reference`, `state`, `length_m`, `maximum_step_m`, `waypoint_indices`, `samples` | — | Sample a piecewise shortest WGS84 geodesic route at a bounded maximum spacing, retaining waypoints, cumulative chainage, height reference and no-data. |
| `terrain_contours` | 1 | `terrain`, `levels_m` | — | `algorithm`, `reference`, `state`, `missing_cells`, `levels` | — | Intersect the same regional sampled terrain mesh with explicit height levels; omit missing cells and report plateau faces. |
| `web_map_tiles` | 1 | `south`, `north`, `west`, `east`, `zoom` | — | `crs`, `scheme`, `zoom`, `crosses_antimeridian`, `tiles` | — | Select a bounded XYZ Web Mercator tile window for an explicit WGS84 rectangle, including a longitude seam crossing. |
| `terrain_cross_sections` | 1 | `terrain`, `waypoints`, `station_step_m`, `half_width_m`, `samples_per_side` | — | `algorithm`, `reference`, `state`, `length_m`, `tangent_policy`, `sections` | — | Sample signed left/right terrain sections at regular chainage along a piecewise WGS84 geodesic route; use outgoing tangent at exact interior waypoints. |
| `terrain_local_mesh` | 1 | `terrain`, `origin` | — | `algorithm`, `reference`, `state`, `origin`, `vertices`, `values`, `faces`, `source_indices`, `missing_cells` | — | Transform valid regional terrain faces to a caller-defined WGS84 east/north/up frame, compacting unused vertices without inventing missing heights. |
| `web_map_project_points` | 1 | `extent`, `tile_pixels`, `points` | — | `crs`, `frame_sha256`, `width`, `height`, `world_pixels`, `points` | — | Project geographic points into the same whole-tile XYZ window as web_map_tiles; preserve order and report points outside the visible window or projection domain. |
| `terrain_region_route_section` | 1 | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `waypoints`, `max_step_m` | — | `algorithm`, `state`, `length_m`, `maximum_step_m`, `waypoint_indices`, `samples`, `references`, `metrics` | — | Sample the piecewise WGS84 route on aligned regional terrain windows with exact seam checks, per-sample source window identities and gap-aware statistics. |
| `terrain_region_cross_sections` | 1 | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `waypoints`, `station_step_m`, `half_width_m`, `samples_per_side` | — | `algorithm`, `state`, `length_m`, `tangent_policy`, `sections`, `references` | — | Sample perpendicular geodesic sections across aligned regional terrain windows with exact seam checks, per-sample source windows and gap-aware statistics. |
| `terrain_region_view_mesh` | 1 | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `origin`, `stride`, `viewport` | `face_limit` | `algorithm`, `state`, `stride`, `total_windows`, `selected_windows`, `region_cells`, `selected_cells`, `represented_cells`, `omitted_cells`, `windows`, `geographic_vertices`, `origin`, `vertices`, `values`, `faces`, `node_indices`, `face_windows`, `viewport`, `visible_windows`, `viewport_cells`, `represented_viewport_cells`, `omitted_viewport_cells`, `viewport_state` | — | Select globally aligned display detail within an explicit regional fine-cell viewport, under the same face budget and all-window seam checks; retain whole edge patches and distinguish viewport from regional coverage. |
| `terrain_local_points` | 1 | `origin`, `points` | — | `origin`, `points` | — | Project bounded known ellipsoidal terrain samples into the same local ENU frame as terrain meshes, preserving input order and explicitly reporting points beyond the 500 km local range with an empty vector. |
| `terrain_region_surface_metrics` | 1 | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `viewport` | — | `algorithm`, `coverage`, `aspect_reference`, `viewport`, `references`, `total_cells`, `available_cells`, `flat_cells`, `state`, `minimum_slope_degrees`, `maximum_slope_degrees`, `cells` | — | Compute native bilinear cell-centre height gradients, slope and downhill aspect using the WGS84 ellipsoidal local metric; preserve missing cells and exact regional source indices. |
| `terrain_region_horizon` | 1 | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `observer`, `azimuths_degrees`, `distances_m` | — | `algorithm`, `coverage`, `azimuth_reference`, `observer`, `observer_surface_state`, `observer_surface_height_m`, `observer_height_above_surface_m`, `maximum_distance_m`, `requested_samples`, `available_samples`, `state`, `rays`, `references`, `observer_window_indices` | — | Sample WGS84 radial horizon across validated aligned regional windows; preserve exact source window indices, gaps and sampled angle comparisons. |
| `terrain_region_ray_checks` | 1 | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `queries`, `distances_m` | — | `algorithm`, `coverage`, `maximum_distance_m`, `requested_samples`, `references`, `queries` | — | Compare a bounded batch of directional altitudes against sampled WGS84 regional rays; distinguish observed obstruction, sampled clearance, contact and unknown coverage. |
| `relief_overview` | 1 | — | — | `format`, `id`, `columns`, `rows`, `bytes`, `sha256` | — | Describe the local global land elevation grid for geographic display. |

### astronomy — `block.astronomy.*`

| Operation | Version | Required input | Optional input | Result fields | Calculation | Description |
|---|---:|---|---|---|---|---|
| `identity` | 1 | — | — | `provider`, `version`, `commit`, `data_sha256`, `frame` | — | Read the verified candidate ephemeris identity. |
| `ephemeris_sample` | 1 | `utc`, `latitude`, `longitude`, `ayanamsa`, `houses`, `nodes` | — | `provider`, `version`, `commit`, `data_sha256`, `frame`, `jd_tt`, `jd_ut1`, `ayanamsa`, `ayanamsa_delta`, `ascendant`, `midheaven`, `cusps`, `positions` | — | Raw tropical ephemeris and house geometry at a UTC instant. |
| `angular_sample` | 1 | `utc`, `ayanamsa`, `bodies` | — | `ayanamsa`, `ayanamsa_delta`, `positions` | — | Raw tropical positions and ayanamsa delta for selected bodies. |
| `solar_altitude` | 1 | `utc`, `latitude`, `longitude` | — | `altitude` | — | Geometric topocentric solar centre altitude at sea level. |
| `solar_window` | 1 | `start_utc`, `end_utc`, `latitude`, `longitude`, `threshold_degrees` | — | `engine`, `algorithm`, `coverage`, `step_seconds`, `scan` | — | Search sampled geometric solar altitude threshold crossings in a bounded UTC interval. |
| `angular_window` | 1 | `start_utc`, `end_utc`, `step_seconds`, `ayanamsa`, `phase`, `bodies`, `reference_degrees`, `targets` | — | `engine`, `scan` | — | Search sampled crossings of a declared celestial longitude phase in a bounded UTC interval. |
| `equatorial_sample` | 1 | `utc`, `bodies` | — | `engine`, `equatorial_frame`, `utc`, `jd_tt`, `jd_ut1`, `gast_degrees`, `positions` | — | Pinned apparent geocentric equatorial positions and UT1-based Greenwich apparent sidereal time. |
| `angular_loci` | 2 | `right_ascension_degrees`, `declination_degrees`, `distance_km`, `gast_degrees`, `mode`, `latitude_limit_degrees`, `samples_per_arc` | `max_arc_step_m` | `algorithm`, `mode`, `coordinate_frame`, `latitude_limit_degrees`, `samples_per_arc`, `submeridian_longitude`, `seam_policy`, `lines`, `requested_max_arc_step_m` | — | Sample fixed-instant geographic horizon and meridian loci of an explicit apparent equatorial direction. |
| `astrocartography` | 2 | `utc`, `bodies`, `mode`, `latitude_limit_degrees`, `samples_per_arc` | `max_arc_step_m` | `engine`, `equatorial_frame`, `utc`, `jd_tt`, `jd_ut1`, `gast_degrees`, `positions`, `maps` | — | Sample physical angular loci for selected pinned ephemeris bodies at a UTC instant. |
| `local_directions` | 1 | `observer`, `mode`, `gast_degrees`, `directions` | — | `algorithm`, `coordinate_frame`, `mode`, `observer`, `directions` | — | Compute local geometric altitude, azimuth and ENU direction for explicit apparent equatorial directions. |
| `observer_directions` | 1 | `utc`, `bodies`, `mode`, `observer` | — | `engine`, `equatorial_frame`, `utc`, `jd_tt`, `jd_ut1`, `gast_degrees`, `positions`, `local` | — | Compute local sky directions from one pinned equatorial ephemeris sample and a WGS84 observer. |
| `angular_intersections` | 1 | `gast_degrees`, `mode`, `latitude_limit_degrees`, `a`, `b` | — | `algorithm`, `mode`, `state`, `points` | — | Find discrete intersections of two selected physical angular constraints on the same geographic model. |
| `body_line_intersections` | 1 | `utc`, `bodies`, `mode`, `latitude_limit_degrees`, `pairs` | — | `engine`, `equatorial_frame`, `utc`, `jd_tt`, `jd_ut1`, `gast_degrees`, `positions`, `algorithm`, `mode`, `intersections` | — | Find bounded pairs of physical angular-line intersections using one pinned ephemeris sample. |
| `angular_locus_distances` | 1 | `right_ascension_degrees`, `declination_degrees`, `distance_km`, `gast_degrees`, `mode`, `latitude_limit_degrees`, `samples_per_arc`, `observer` | `max_arc_step_m` | `algorithm`, `mode`, `observer`, `latitude_limit_degrees`, `distances` | — | Estimate WGS84 distances to latitude-clipped angular loci from physical vertices and a bounded sampling gap. |
| `earth_orientation` | 1 | `utc` | — | `engine`, `utc`, `time_model`, `time_coverage`, `observed_until_jd`, `jd_tt`, `jd_ut1`, `tai_minus_utc_seconds`, `ut1_minus_utc_seconds`, `delta_t_model_seconds`, `tt_minus_ut1_jd_seconds`, `gmst_degrees`, `gast_degrees`, `precession_model`, `general_precession_arcsec`, `nutation_model`, `nutation_longitude_arcsec`, `nutation_obliquity_arcsec`, `obliquity_model`, `mean_obliquity_j2000_degrees`, `mean_obliquity_degrees`, `true_obliquity_degrees`, `mean_ecliptic_j2000_to_date` | — | Report the pinned ephemeris time, sidereal, precession and nutation model at a UTC instant. |
| `celestial_transform` | 1 | `source_frame`, `target_frame`, `utc`, `directions` | — | `algorithm`, `source_frame`, `target_frame`, `utc`, `model`, `orientation`, `matrix`, `directions` | — | Rotate unit directions between explicit ICRS, Galactic, mean/true equatorial/ecliptic and Earth-rotating axes. |
| `local_to_equatorial` | 1 | `observer`, `mode`, `gast_degrees`, `directions` | — | `algorithm`, `equatorial_frame`, `mode`, `observer`, `directions` | — | Invert local geometric altitude/azimuth and finite-distance parallax using the shared ENU basis. |
| `visibility_sample` | 1 | `utc`, `bodies`, `mode`, `observer`, `minimum_altitude_degrees`, `maximum_solar_altitude_degrees`, `minimum_solar_separation_degrees` | — | `engine`, `utc`, `mode`, `observer`, `jd_tt`, `jd_ut1`, `gast_degrees`, `algorithm`, `solar_altitude_degrees`, `minimum_altitude_degrees`, `maximum_solar_altitude_degrees`, `minimum_solar_separation_degrees`, `directions` | — | Apply explicit altitude, twilight and solar-separation filters to one pinned body/observer sample. |
| `visibility_window` | 1 | `start_utc`, `end_utc`, `step_seconds`, `bodies`, `mode`, `observer`, `minimum_altitude_degrees`, `maximum_solar_altitude_degrees`, `minimum_solar_separation_degrees` | — | `engine`, `mode`, `observer`, `minimum_altitude_degrees`, `maximum_solar_altitude_degrees`, `minimum_solar_separation_degrees`, `scan` | — | Search bounded sampled changes of geometric visibility for multiple bodies at one observer. |
| `body_pair_sample` | 1 | `utc`, `bodies`, `mode`, `observer`, `pairs` | — | `engine`, `mode`, `observer`, `utc`, `jd_tt`, `jd_ut1`, `gast_degrees`, `algorithm`, `discs`, `pairs` | — | Compute pinned apparent spherical disc geometry, angular separation and explicit pair conditions. |
| `body_pair_window` | 1 | `start_utc`, `end_utc`, `step_seconds`, `bodies`, `mode`, `observer`, `pairs` | — | `engine`, `mode`, `observer`, `pairs`, `scan` | — | Search sampled angular proximity, disc-overlap or disc-containment intervals for selected body pairs. |
| `solar_shadow_axis_sample` | 1 | `utc` | — | `engine`, `utc`, `jd_tt`, `jd_ut1`, `gast_degrees`, `algorithm`, `coverage`, `sun_ecef_m`, `moon_ecef_m`, `direction`, `state`, `surface`, `entry` | — | Instantaneous apparent Sun-Moon centre-line preview on WGS84; not eclipse circumstances. |
| `lunar_shadow_sample` | 1 | `utc` | — | `engine`, `utc`, `jd_tt`, `jd_ut1`, `gast_degrees`, `algorithm`, `coverage`, `earth_model`, `earth_radius_m`, `sun_radius_m`, `moon_radius_m`, `state`, `cones` | — | Sample instantaneous apparent spherical Earth shadow geometry at the Moon; preliminary model, not an eclipse prediction. |
| `lunar_shadow_window` | 1 | `start_utc`, `end_utc`, `step_seconds` | — | `engine`, `model`, `coverage`, `earth_model`, `earth_radius_m`, `sun_radius_m`, `moon_radius_m`, `contact_policy`, `scan` | — | Bounded sampled lunar shadow candidate contacts and reconstructed phase spans in the spherical Earth model. |
| `body_pair_extrema` | 1 | `start_utc`, `end_utc`, `step_seconds`, `bodies`, `mode`, `observer`, `pairs` | — | `engine`, `mode`, `observer`, `pairs`, `scan` | — | Refine detected interior sampled minima of apparent angular separations or limb gaps; heuristic coverage, not a certified event search. |
| `body_pair_contact_window` | 1 | `start_utc`, `end_utc`, `step_seconds`, `bodies`, `mode`, `observer`, `pairs` | — | `engine`, `mode`, `observer`, `pairs`, `coverage`, `extrema`, `contacts`, `physical_evaluations`, `contact_passes` | — | Combine sampled apparent-disc minima and observed contact transitions, sharing the bounded physical sample cache across every requested pair. |
| `solar_period` | 1 | `utc`, `latitude`, `longitude`, `threshold_degrees` | — | `engine`, `latitude`, `longitude`, `algorithm`, `coverage`, `utc`, `start_utc`, `end_utc_exclusive`, `step_seconds`, `threshold_degrees`, `altitude_degrees`, `evaluations`, `state`, `intervals` | — | Find adjacent sampled solar threshold crossings bracketing an anchor UTC instant, with explicit ambiguity and missing-boundary states. |
| `solar_shadow_contours` | 1 | `utc`, `samples_per_cone` | — | `engine`, `utc`, `jd_tt`, `jd_ut1`, `gast_degrees`, `algorithm`, `coverage`, `sun_ecef_m`, `moon_ecef_m`, `sun_radius_m`, `moon_radius_m`, `surface` | — | Preview common-epoch apparent solar shadow boundary samples on WGS84; not complete eclipse visibility regions. |
| `solar_shadow_contours_refined` | 1 | `utc`, `samples_per_cone`, `refinement_depth` | — | `engine`, `utc`, `jd_tt`, `jd_ut1`, `gast_degrees`, `algorithm`, `coverage`, `sun_ecef_m`, `moon_ecef_m`, `sun_radius_m`, `moon_radius_m`, `surface` | — | Preview refined apparent solar shadow boundary samples and geographic display paths on WGS84. |
| `solar_local_sample` | 1 | `utc`, `observer` | — | `engine`, `observer`, `mode`, `algorithm`, `coverage`, `horizon_model`, `utc`, `jd_tt`, `jd_ut1`, `gast_degrees`, `discs`, `pair`, `phase`, `solar_horizon_state`, `solar_upper_limb_altitude_degrees`, `solar_lower_limb_altitude_degrees`, `predicates` | — | Sample topocentric spherical Sun-Moon disc relations and separate geometric horizon predicates at an observer. |
| `solar_local_window` | 1 | `start_utc`, `end_utc`, `step_seconds`, `observer` | — | `engine`, `observer`, `mode`, `algorithm`, `coverage`, `horizon_model`, `extrema`, `contacts`, `physical_evaluations`, `contact_passes` | — | Find sampled candidate C1-C4 contacts and separate solar horizon/phase intervals with one shared physical cache. |
| `solar_local_obscuration` | 1 | `utc`, `observer` | — | `engine`, `observer`, `mode`, `algorithm`, `coverage`, `horizon_model`, `utc`, `jd_tt`, `jd_ut1`, `gast_degrees`, `discs`, `pair`, `phase`, `solar_horizon_state`, `solar_upper_limb_altitude_degrees`, `solar_lower_limb_altitude_degrees`, `predicates`, `obscuration` | — | Local geometric solar disc sample with planar angular whole-disc obscuration and separate diameter measures. |
| `terrain_visibility_sample` | 1 | `utc`, `bodies`, `mode`, `observer`, `minimum_altitude_degrees`, `maximum_solar_altitude_degrees`, `minimum_solar_separation_degrees`, `terrain`, `azimuths_degrees`, `distances_m`, `maximum_azimuth_gap_degrees` | — | `algorithm`, `coverage`, `maximum_azimuth_gap_degrees`, `profile`, `sample` | — | Compare topocentric geometric directions with a Position-derived sampled terrain horizon for the same observer; no continuous visibility claim. |
| `terrain_solar_window` | 1 | `start_utc`, `end_utc`, `step_seconds`, `observer`, `terrain`, `azimuths_degrees`, `distances_m`, `maximum_azimuth_gap_degrees` | — | `engine`, `observer`, `convention`, `maximum_azimuth_gap_degrees`, `profile`, `scan` | — | Sample appearances and disappearances of the topocentric geometric solar centre against the Position terrain profile; preserve unknown samples and separate from conventional sunrise. |
| `observer_track` | 1 | `start_utc`, `end_utc`, `step_seconds`, `bodies`, `mode`, `observer` | — | `engine`, `algorithm`, `coverage`, `coordinate_frame`, `mode`, `observer`, `start_utc`, `end_utc_exclusive`, `step_seconds`, `epochs`, `tracks` | — | Sample ordered local observer directions for selected physical bodies over one bounded UTC interval with one prepared observer and one verified ephemeris. |
| `terrain_region_visibility_sample` | 1 | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `utc`, `bodies`, `mode`, `observer`, `minimum_altitude_degrees`, `maximum_solar_altitude_degrees`, `minimum_solar_separation_degrees`, `azimuths_degrees`, `distances_m`, `maximum_azimuth_gap_degrees` | — | `algorithm`, `coverage`, `maximum_azimuth_gap_degrees`, `profile`, `sample` | — | Compare geometric directions with a Position-derived regional sampled horizon for the same observer; preserve missing rays. |
| `terrain_region_solar_window` | 1 | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `start_utc`, `end_utc`, `step_seconds`, `observer`, `azimuths_degrees`, `distances_m`, `maximum_azimuth_gap_degrees` | — | `engine`, `observer`, `convention`, `maximum_azimuth_gap_degrees`, `profile`, `scan` | — | Find sampled solar-centre appearances and disappearances using validated regional terrain; preserve unknown brackets. |
| `terrain_region_solar_incidence` | 1 | `utc`, `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `viewport` | — | `algorithm`, `coverage`, `shadow_model`, `engine`, `utc`, `viewport`, `references`, `total_cells`, `available_cells`, `state`, `cells` | — | Compute topocentric solar-centre incidence on native WGS84 terrain cell slopes at one UTC epoch, without claiming terrain shadow or irradiance. |
| `terrain_region_solar_shadows` | 1 | `utc`, `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `viewport`, `distances_m` | — | `algorithm`, `coverage`, `shadow_model`, `engine`, `utc`, `viewport`, `references`, `total_cells`, `available_cells`, `state`, `cells`, `observer_offset_m`, `maximum_distance_m`, `requested_radial_samples`, `sampled_clear_cells`, `sampled_obstructed_cells`, `back_facing_cells`, `unknown_cells` | — | Sample solar-centre terrain shadow candidates at native WGS84 cell centres, preserving gap uncertainty and known obstruction; not a continuous shadow or irradiance model. |
| `terrain_region_solar_duration` | 1 | `start_utc`, `end_utc`, `step_seconds`, `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `viewport`, `distances_m` | — | `algorithm`, `coverage`, `shadow_model`, `engine`, `start_utc`, `end_utc_exclusive`, `step_seconds`, `duration_seconds`, `time_bins`, `viewport`, `references`, `total_cells`, `available_cells`, `total_cell_bins`, `known_cell_bins`, `state`, `observer_offset_m`, `maximum_distance_m`, `requested_radial_samples`, `cells` | — | Estimate midpoint-bin direct solar illumination duration and temporal shadow states on native regional WGS84 cells. Unknown bins remain separate; not continuous exposure, physical bounds or irradiance. |
| `celestial_observer_vectors` | 1 | `source_frame`, `utc`, `latitude`, `longitude`, `directions` | — | `utc`, `source_frame`, `transform_sha256`, `directions` | — | Project identified celestial directions at one UTC epoch into Earth-rotating and observer ENU unit vectors with the original transform receipt. |
| `sky_overview` | 1 | `utc`, `bodies` | — | `utc`, `frame`, `engine`, `directions` | — | Return dated geocentric body directions in the Earth-rotating equatorial frame before an observer is known. |
| `ecliptic_bases` | 1 | `utc`, `latitude`, `longitude`, `offset_degrees` | — | `utc`, `earth`, `local` | — | Project the reference and offset ecliptic axes into Earth-fixed and local ENU frames at one epoch. |

### astrology — `block.astrology.*`

| Operation | Version | Required input | Optional input | Result fields | Calculation | Description |
|---|---:|---|---|---|---|---|
| `divisions` | 1 | — | — | `divisions` | — | List the candidate Parashari sign-map divisions. |
| `longitude_units` | 1 | `longitude` | — | `units` | — | Convert a canonical longitude to exact ten-decimal integer units. |
| `varga_sign` | 1 | `longitude`, `division` | — | `sign` | — | Classify a canonical longitude by the selected Parashari sign map. |
| `varga_table` | 1 | `longitudes` | — | `divisions`, `rows` | — | Classify multiple canonical longitudes in all supported Parashari divisions. |
| `vimshottari` | 1 | `birth_epoch`, `moon_longitude` | — | `algorithm`, `year_seconds`, `moon_nakshatra`, `birth_balance_years`, `periods` | — | Calculate traditional Vimshottari periods from a canonical lunar longitude and birth epoch. |
| `yogini` | 1 | `birth_epoch`, `moon_longitude`, `moon_nakshatra` | — | `state`, `algorithm`, `year_seconds`, `cycle_years`, `display_cycles`, `moon_nakshatra`, `first`, `birth_balance_years`, `periods` | — | Calculate traditional Yogini periods; withhold them when the snapshot nakshatra disagrees. |
| `classical_rules` | 1 | — | — | `convention`, `signs`, `planets` | — | Return bounded classical sign rulership, distance, relation and dignity tables under the current sign-level convention. |
| `compound_relation` | 1 | `a`, `b`, `sign_a`, `sign_b` | — | `natural`, `temporary`, `combined`, `condition` | — | Directional natural, temporary and combined five-class relation for distinct classical planets. |
| `varga_dignities` | 1 | `body`, `signs`, `natal` | — | `rows` | — | Classify up to sixteen divisional signs for one classical planet using seven natal signs and the existing sign-only Moolatrikona convention. |
| `mutual_domicile` | 1 | `positions` | — | `pairs` | — | Find unique reciprocal classical sign rulership pairs in caller order, without interpretation. |
| `bala_position` | 1 | `body`, `longitude`, `ascendant`, `midheaven` | — | `uchcha`, `dig`, `naisargika` | — | Classical Uchcha, directional Dig and fixed Naisargika Bala, exact decimal transport. |
| `bala_saptavarga` | 1 | `body`, `signs`, `natal` | — | `virupas`, `divisions` | — | Saptavargaja strength in the current seven-division D1 relationship convention. |
| `sphuta_drishti` | 1 | `body`, `difference` | — | `virupas` | — | Directional Raman-style candidate aspect grade in virupas. |
| `bala_nathonatha` | 1 | `body`, `jd_ut1`, `geographic_longitude` | — | `virupas` | — | Mean-solar Nathonatha component using UT1 and east-positive longitude. |
| `bala_paksha` | 1 | `body`, `phase`, `negative` | — | `virupas` | — | Paksha component under the existing explicit negative-body convention. |
| `cheshta_kendra` | 1 | `mean`, `true_longitude`, `sighrochcha` | — | `virupas` | — | Cheshta Kendra component from explicit mean, true and sighrochcha longitudes. |
| `bala_tribhaga` | 1 | `period`, `start_epoch`, `end_epoch`, `birth_epoch` | — | `convention`, `period`, `third`, `ruler`, `rows` | — | Candidate third-of-day/night strength from a supplied actual half-open solar interval in integer UTC seconds. |
| `shadbala_partial` | 1 | `ascendant`, `midheaven`, `jd_ut1`, `geographic_longitude`, `positions`, `rounded_boundary_disagreement` | — | `version`, `convention`, `units`, `complete`, `missing`, `missing_kala`, `drig_convention`, `kala_convention`, `rounded_boundary_disagreement`, `rows` | — | Compute the existing partial seven-planet Shadbala from minimal validated sidereal natal facts, without claiming a complete total. |
| `ashtakavarga_raw` | 1 | `positions`, `asc_sign` | — | `version`, `convention`, `state`, `signs`, `rows`, `sarva`, `total`, `asc_sign`, `reduced` | — | Compute the existing seven Bhinna, eight-contributor Prastara and raw Sarva Ashtakavarga tables from classical signs and ascendant. |
| `ashtakavarga_reduce_row` | 1 | `points`, `positions` | — | `convention`, `row` | — | Apply the explicit worksheet Trikona, Ekadhipatya and Pinda convention to one supplied twelve-sign Bhinna row and seven classical positions. |
| `ashtakavarga_reductions` | 1 | `positions`, `asc_sign` | — | `version`, `convention`, `raw_convention`, `state`, `signs`, `asc_sign`, `occupied_signs`, `rows` | — | Compute separately reduced Bhinna rows and weighted Pindas for the existing raw Ashtakavarga convention, retaining each intermediate row. |
| `yoga_conditions` | 1 | `positions`, `asc_sign` | — | `version`, `convention`, `rows`, `exchange_pairs` | — | Evaluate the existing seventeen structural whole-sign yoga predicates for seven classical positions; not cancellation, interpretation or complete yoga qualification. |
| `graha_drishti` | 1 | `positions`, `asc_sign` | — | `version`, `convention`, `rows` | — | Compute thirteen directed whole-sign full aspect rows for the seven classical planets; no nodes, longitude-weighted grades or Western aspect orbs. |
| `ashtakuta` | 1 | `reference`, `other` | — | `state`, `convention`, `qualification`, `moons`, `directions` | — | Compute both directions of the existing eight-factor candidate lunar compatibility method, withholding scores on a rounded boundary disagreement. |
| `longitude_aspect_pairs` | 1 | `profile`, `pairs` | — | `rows` | — | Apply one reviewed longitude orb profile to up to one hundred pairs, returning matching input indices, exact legacy decimal results and relative-motion phase. |
| `bala_tribhaga_bracketed` | 1 | `period`, `start_bracket`, `end_bracket`, `birth_epoch` | — | `convention`, `boundary_policy`, `period`, `birth_epoch`, `start_bracket`, `end_bracket`, `state`, `possible_thirds`, `third`, `ruler`, `rows` | — | Tribhaga strength from explicitly supplied solar boundary brackets; withhold scores for ambiguous membership or thirds. |
| `shadbala_solar` | 1 | `ascendant`, `midheaven`, `jd_ut1`, `geographic_longitude`, `positions`, `rounded_boundary_disagreement`, `birth_epoch`, `solar_intervals` | — | `version`, `convention`, `units`, `complete`, `missing`, `missing_kala`, `drig_convention`, `kala_convention`, `rounded_boundary_disagreement`, `rows`, `tribhaga_state`, `tribhaga_evidence` | — | Extend the partial Shadbala with Tribhaga only for an unambiguous supplied bracketed solar interval; keep missing terms explicit. |
| `bala_ayana` | 1 | `body`, `tropical_longitude` | — | `virupas` | — | Classical BPHS 27.15-18 tropical khanda Ayana strength, not measured declination. |
| `bala_kala_lords` | 1 | `varsha`, `masa`, `dina`, `hora` | — | `convention`, `rows` | — | Assign BPHS 27.13 temporal weights to explicit lords; null means undetermined calendar evidence. |
| `shadbala_evidence` | 1 | `ascendant`, `midheaven`, `jd_ut1`, `geographic_longitude`, `positions`, `rounded_boundary_disagreement`, `birth_epoch`, `solar_intervals`, `tropical_positions`, `motion_positions`, `calendar_lords` | — | `version`, `convention`, `units`, `complete`, `missing`, `missing_kala`, `drig_convention`, `kala_convention`, `rounded_boundary_disagreement`, `rows`, `tribhaga_state`, `tribhaga_evidence`, `ayana_convention`, `calendar_convention`, `cheshta_convention` | — | Extend the partial solar Shadbala with explicit tropical positions, motion inputs and calendar lords; no invented total or calendar selection. |
| `yoga_qualification` | 1 | `positions`, `asc_sign`, `jupiter_combust`, `jupiter_benefic_contact` | — | `convention`, `gajakesari`, `kemadruma` | — | Candidate explicit Gajakesari qualifiers and one reported Kemadruma exception tradition; no prediction. |
| `bala_calendar` | 1 | `condensed_ahargana`, `sunrise_weekday`, `birth_epoch`, `sunrise_bracket`, `next_sunrise_bracket` | — | `convention`, `state`, `condensed_ahargana`, `sunrise_weekday`, `birth_epoch`, `sunrise_bracket`, `next_sunrise_bracket`, `possible_hours`, `lords`, `rows` | — | Raman condensed Ahargana and explicit bracketed sunrise day partition; no inferred epoch or civil clock. |
| `bala_yuddha` | 1 | `positions` | — | `convention`, `units`, `complete`, `pairs`, `rows` | — | Raman candidate planetary war transfer with exact longitude threshold, traditional fixed diameters and explicit prewar strengths. |
| `shadbala_kala` | 1 | `ascendant`, `midheaven`, `jd_ut1`, `geographic_longitude`, `positions`, `rounded_boundary_disagreement`, `birth_epoch`, `solar_intervals`, `tropical_positions`, `motion_positions`, `calendar_lords` | — | `version`, `convention`, `units`, `complete`, `missing`, `missing_kala`, `drig_convention`, `kala_convention`, `rounded_boundary_disagreement`, `rows`, `tribhaga_state`, `tribhaga_evidence`, `ayana_convention`, `calendar_convention`, `cheshta_convention`, `yuddha_evidence` | — | Compute candidate Kala subtotal only with all nine terms available; reuse explicit evidence and Yuddha; no qualified Shadbala total. |
| `neecha_bhanga` | 1 | `positions`, `asc_sign` | — | `convention`, `rows` | — | Report source-specific Phaladipika 7.26 and 7.29 structural cancellation conditions for debilitated classical planets. |
| `scene_frame` | 1 | `epoch`, `ayanamsa`, `positions` | — | `epoch`, `positions`, `aspects` | — | Attach tropical and Lahiri signs and directed input-order major aspect pairs to identified objects at a supplied epoch. |
| `scene_houses` | 1 | `epoch`, `system`, `ayanamsa`, `ascendant`, `midheaven`, `cusps`, `positions` | — | `format`, `epoch`, `system`, `modes` | — | Classify identified objects in equal or whole-sign houses in both zodiacs from supplied equal-house cusps. |
| `house_frame` | 1 | `ascendant`, `midheaven`, `cusps` | — | `axes`, `houses` | — | Build four chart axes and twelve ordered house sectors with widths, midpoints and angular, succedent or cadent classes from supplied cusps. |
| `domicile_positions` | 1 | `longitudes` | — | `rows` | — | Classify snapshot longitudes by zodiac sign and classical domicile ruler, preserving input order and repeated positions. |
| `aspect_directions` | 1 | `profile` | — | `targets` | — | List the exact directed zodiac angles of an aspect profile, with a single target for conjunction and opposition. |
| `western_figure` | 1 | `ascendant`, `midheaven`, `cusps`, `positions` | — | `chart`, `frame`, `aspects` | — | Build a western wheel from supplied angles, cusps and planet samples, with house membership and major aspects. |
| `western_natal_indicators` | 1 | `ascendant`, `midheaven`, `positions` | — | `version`, `convention`, `state`, `body_count`, `elements`, `modalities`, `rows`, `minor_aspects`, `angle_aspects`, `pattern_convention`, `patterns` | — | Calculate natal element and modality counts, minor and axis aspects and complete aspect patterns from a tropical snapshot. |
| `panchang_indices` | 1 | `elongation`, `nakshatra`, `yoga` | — | `tithi`, `karana_half`, `nakshatra`, `yoga` | — | Classify elongation, sidereal lunar longitude and the solar-lunar sum into four panchang indices. |
| `sidereal_figure` | 1 | `ascendant`, `midheaven`, `ayanamsa`, `positions` | — | `ascendant`, `midheaven`, `asc_ruler`, `positions`, `maps`, `initial`, `rounded_boundary_disagreement` | — | Build whole-sign sidereal positions, sixteen divisional sign maps and four lunar indices from supplied tropical angles and ayanamsa. |
| `panchang_targets` | 1 | — | — | `phases` | — | List the lunar phases, bodies and directed targets for panchang boundary scans. |
| `panchang_boundaries` | 1 | `elongation`, `nakshatra`, `yoga` | — | `events` | — | Classify sampled lunar crossings into chronological panchang boundaries. |
| `zodiac_sectors` | 1 | `longitude` | — | `sign`, `nakshatra`, `pada`, `navamsa` | — | Classify a full-precision zodiac longitude into sign, lunar mansion, quarter and Navamsa. |
| `uniform_cusps` | 1 | `system`, `ascendant` | — | `cusps` | — | Construct the twelve equal or whole-sign house cusps from a zodiac ascendant. |
| `interpretation_guide` | 1 | `entry`, `locale` | — | `edition`, `id`, `title`, `text` | — | Read one localized SkyBridge interpretation handbook entry with its stable identifier and edition. |

### Example: explicit contract and consumer declaration

Geometry's `block.geometry.normalize` operation v1 accepts a decimal string `degrees`; its result contains decimal strings `unsigned` and `signed`. A module must declare its direct service dependency, minimum library version and exact operation version. Fragment only:

```json
{
  "requires": [],
  "uses": ["geometry"],
  "core_blocks": {"geometry": {"api": 1, "min_version": "0.1.0"}},
  "api_operations": {"block.geometry.normalize": 1}
}
```

A trusted declared consumer may call the existing dispatcher with `cms_core_api_call('block.geometry.normalize', ['degrees'=>'-30'], $context, 1)`. The illustrative normalized angles are 330 and -30 degrees; rely on the returned decimal strings and the canonical precision contract, not hardcoded formatting.

Only operations with a `calculation` declaration may enter the common calculation execution facade. In this snapshot Geometry declares 3 such operations: `block.geometry.normalize`, `block.geometry.separation`, `block.geometry.circle_points`. Position, Astronomy and Astrology have no such declaration in this source catalogue. Scheduler/remote eligibility is subject to the reviewed execution, scope, resource and deployment policy. Availability and domain validity must be established separately from the presence of a declaration.

## Application-owned API extension boundary

Application-owned operations are listed in the [module reference](modules-reference.md), including exact access, required fields and owning manifests. `module.placement.render` is a core-owned internal projection, not a peer module grant. Applications cannot import or call other application modules directly. Traditional computations use the optional [Astrology block](#astrology--blockastrology) through the same typed API. The application adapter retains chart-specific validation and access policy.

## External and AI access

The native wire namespace is `/api/v1/` on the registered primary HTTPS origin. Current anonymous GET/HEAD routes: `capabilities`, `addresses`, `search`. Native public-client POST routes: `device`, `token`, `revoke`; bearer GET/HEAD routes: `session`, `structures`, `calculations`. Bearer POST routes: `calculate`, `runs`, `runstatus`, `runresults`, `runcontrol`. The latter six calculation routes are explicit facades to selected `calculation.*` operations, not a generic `block.*` endpoint. Follow the exact fields, scopes, methods, errors and consent requirements in [mobile-api.md](mobile-api.md) and its source declaration. No raw internal, module, owner, or arbitrary thematic dispatch is advertised.

The AI boundary is narrower than the internal API. The common current reviewed source projections are `search.evidence`, `public_addresses.page`, `structures.catalog`, `scheduler.metadata`, `calculation.evidence`, `evidence.read`, `content.placements.catalog`, and `content.placement.read`; exact eligibility and explicit selection apply. Module-specific evidence requires its own reviewed contract. A block calculation can be selected as verified evidence only through the authorized common receipt path; no block registration alone gives a model permission to invoke it, run a job, access private data or repair a database. See [ai-core-api.md](ai-core-api.md).

## Contract maintenance

Whenever a source service, module or block operation is changed, update its exact declaration, typed contract documentation and expected registry fixture together. Keep the descriptive reference synchronized with the authoritative declarations; verify equality of all operation IDs/versions, declared required and result fields, dependency closure and actual external/AI projections. Keep the documentation derived from actual declarations, not development history. Qualification must cover neutral zero-block installation, selected compatible subsets, missing/disabled providers, exact-version rejection, scalar/batch parity, ACL and cross-context binding, native transport, independent numerical references, signed update and restore. See [core-api-catalog.json](../tests/fixtures/core-api-catalog.json) and the existing API, mobile, block and native acceptance suites. 
