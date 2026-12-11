# Core — SkyBridge CMS

SkyBridge CMS is a subject-neutral platform. Veda is one possible thematic implementation; other sites and distributions select their own compatible technical blocks, modules, templates and settings.

The constructor defines data structures, relations, selections and placements; the editor authors templates and content; the visualizer is an independent core subsystem for authorized static/dynamic data from the database, core, technical blocks, modules and files. It can be invoked directly or embedded in a template or placement. Generic format support belongs to the core, not Library. The universal visualizer and additional format handlers are development and acceptance targets.

[Architecture](../architecture.md).

## Installation and administration

1. Check the [runtime requirements](../runtime-dependencies.md) and prepare a clean, separate site root with HTTPS and a trusted certificate. Serve the protected directories according to the supplied Apache rules; never expose `data/`, private records, code, tests or backups.
2. Use a reviewed installer ZIP and the `/install/` wizard or the local `init-site.php` command. The source candidate can be built as a development installation ZIP, not a signed release. Choose the site language, site name, owner and public origin; supply the password interactively or via stdin. The installer offers a theme-owned unified setup manifest or manual base-minimal setup with explicit component and structure selection. Initialize a new schema 69 database; do not overwrite or migrate incompatible development data. The selected theme's `template.json` setup section owns the configuration recipe. A clean installation creates only explicitly selected structures and components, without demonstration content.
3. Enter the owner administration (`/vid/` by default, or its configured login route); use a separate owner factor/session. Overview identifies version, build, schema, structures and maintenance. Settings cover title, branding, locale, homepage, origin/route policy, registration, password policy, file policy, modules, connections and backups. The owner may delegate only specific ordinary resource actions; a secret login URL does not replace authentication.


Network Connections (Settings → Services): create reusable outbound profiles and assign environment, direct, HTTP CONNECT, HTTPS CONNECT or SOCKS5 routes to Telegram, MAX and built-in AI providers. The token-free endpoint test does not verify webhook reception or authenticated API access. See the [mobile API and server calculations plan](../mobile-api.md).

## Structures and records

Create a news, forum, gallery or blog placement in the constructor. Select an existing material type/catalogue or create a new definition; the page UID and placement ID are independent of material identity. Each type owns common fields and permissions; each placement owns its selection, display, acceptance of submissions and local ACL. Reuse an existing record rather than copying its body. A new draft is not published until explicitly enabled. Use structure settings for route, language, layout, search/sitemap/feed modes; use the type editor for shared rules, local Access for that placement. The function matrix applies site policy, type rules and local modes in one context. `auto` inherits the site policy; local on/off is independent; global denial does not delete saved values. Disabling/deleting a placement does not delete its reusable type/catalogue or materials. Explicit deletion requires reviewing dependent content.

Fields include typed text, numbers, dates, choices, relations and files as defined by the common catalogue. Use stable keys and valid typed values. Public filters use active searchable public fields; private fields are not exposed. Order and pagination belong to the same selection; replies use the current authorized parent and visible ancestry. Pinned/neighbor links and translated fields follow live placement and origin. Multiple placements may show the same object. The current material/page document, translation and history have common physical stores; an authored edit checks expected revision, writes history/media/private receipt atomically and can restore as a new revision. Draft review does not publish. See the [database and ACL model](../architecture.md).

## Accounts, groups, files and services

Public accounts use one database and current session. Configure registration, email confirmation, reset and password change policies; delivery requires a real mail configuration. The profile includes name, surname, contact fields, date of birth, city, organization, website, bio, optional gender, language/timezone and own avatar. Only authorized personal data is visible. Personal blogs/galleries project the current author's materials through a live allowed placement. Site, project, chat and placement roles are separate. Use the Access tab to review groups, named roles, individual grants and inheritance; revoke access without deleting content. Groups can receive rights to files and projects; folders do not require a project. Copy creates a new logical file identity; versions may share immutable payloads but do not share permissions. Use file manager for folders, uploads, media picker, revisions, trash and recovery. Public file links are authorized against current references, not filenames or hashes. The account lifecycle retains archived resources and can be recovered with an explicit authorized operator action.

The shared scheduler persists work, lease/revision, cancellation, pause/resume and recurrence. External I/O is outside write transactions; a claimed attempt with unknown outcome needs explicit reconciliation, not automatic resend. Backups and DB checkpoints are separate from staging and applying an update. Verify archive scope, identities, foreign keys and restored bytes before a controlled switch. Core diagnostics records environment, source integrity, database and health; aggregate site reports are owned by the optional Site Diagnostics module. AI is optional and its task permissions never replace current resource ACL. See [AI API](../ai-core-api.md) and [protected updates](../update-agent.md).

## Editor and localization

Use the core editor for safe rich text, common forms, permitted file/record picker, preview and revision control. Optional local vendor adapters must preserve the same server validation. The owner can edit the theme's approved draft files and translate its dictionaries. Core, modules and theme use stable positional locale slots; user-defined titles, values and translations reside in the database. The six supported UI languages are ru, en, de, fr, it, be. For a selected structure use the effective locale, not a global alias that changes route identity.

Language negotiation excludes explicitly rejected languages: for `en-US,en;q=0,de;q=0.8`, an unavailable regional variant must not restore the excluded parent English; choose an allowed supported language according to the current policy.

## Default author input profiles

| Preset | Title | Summary | Body |
|---|---|---|---|
| `news` | Required | Required | Required |
| `forum` | Required | Hidden | Required |
| `gallery` | Required | Optional | Optional |
| `blog` | Required | Optional | Required |


## Current typed API catalogue

The following built-in operations are defined by `cms_core_builtin_api_definitions()` in `system/core/services.php` (including project/workspace definitions). The exact typed fields, required keys, result shapes and version come from this catalogue; never use this table to bypass the validator. Browser writes require the registered transport and current grants. Internal page-render projections are not generic browser or AI tools.

| Operation | Version | Access | Effect / transport | Required arguments | Application |
|---|---|---|---|---|---|
| `search.query` | 1 | `viewer` | `read` | `q` | Search visible materials using an anonymous or server-verified session context. |
| `search.evidence` | 1 | `public` | `read` | `question` | Find exclusively public source excerpts for a natural-language question. |
| `structures.catalog` | 1 | `account` | `read` | None | List structures and placement links authorized for the current account. |
| `content.management` | 1 | `account` | `read` | None | Read delegated settings and allowed type/placement targets; select at most one type or block. |
| `types.rules.write` | 1 | `account` | `write` / `browser_post` | `type_key`, `revision`, `rules` | Replace delegated material-type rules at the expected revision. |
| `public_addresses.page` | 1 | `public` | `read` | `number`, `size` | Read a page of publicly discoverable canonical addresses; independent of Sitemap. |
| `selection.query` | 1 | `viewer` | `read` | `config` | Read authorized materials and replies in a configured selection. |
| `placements.submission.write` | 1 | `account` | `write` / `browser_post` | `block_id`, `revision`, `accept_entries` | Change whether a delegated placement accepts submissions at the expected block revision. |
| `content.placements.catalog` | 1 | `account` | `read` | `number`, `size` | List accessible material placements on the current site origin; returns block IDs and revisions for material reads. |
| `content.placement.read` | 1 | `account` | `read` | `block_id`, `revision`, `number`, `size` | Read published visible materials in a live placement at its revision. Supply entry_id for detail and optionally entry_revision; no private fields, binary file paths, or drafts. |
| `content.placement.render` | 1 | `viewer` | `read` / `page_render` | `block_id`, `revision` | Internal browser projection of a live material placement, including form and editor state. |
| `evidence.read` | 1 | `account` | `read` | `operation`, `operation_version`, `input`, `result_sha256` | Core-mediated exact selected core or module projection; reviewed eligibility, live permission and digest. |
| `module.placement.render` | 1 | `viewer` | `read` / `page_render` | `block_id`, `revision` | Internal projection of a live placement by its own declared module provider. |
| `navigation.group.render` | 1 | `viewer` | `read` / `page_render` | `group` | Internal navigation projection for the current page and verified viewer. |
| `scheduler.enqueue` | 1 | `account` | `write` / `browser_post` | `operation`, `input`, `execute_at`, `request_key` | Schedule an authorized registered transactional operation with an idempotency key and UTC execution time. |
| `scheduler.list` | 1 | `account` | `read` | None | Read only the current account’s scheduled operation metadata. |
| `scheduler.metadata` | 1 | `account` | `read` | None | Read current account scheduled job metadata without inputs, results or credentials. |
| `scheduler.cancel` | 1 | `account` | `write` / `browser_post` | `job_id`, `revision` | Cancel an owned queued, paused or leased operation at its expected revision. |
| `scheduler.pause` | 1 | `account` | `write` / `browser_post` | `job_id`, `revision` | Pause an owned operation and invalidate any outstanding lease. |
| `scheduler.resume` | 1 | `account` | `write` / `browser_post` | `job_id`, `revision` | Resume an owned paused operation after renewed authorization. |
| `content.archive` | 1 | `account` | `write` / `background_db` | `type_key`, `entry_id`, `revision` | Archive a material at its expected revision under the current domain moderation grant. |
| `content.publish` | 1 | `account` | `write` / `background_db` | `type_key`, `entry_id`, `revision` | Publish a material at its expected revision and not-before date under current moderation rights. |
| `events.observe` | 1 | `account` | `write` / `background_db` | `kind` | Record the current public event generation without acknowledging a module subscription. |
| `calculation.catalog` | 1 | `account` | `read` | None | List selected registered pure calculation contracts. |
| `calculation.run` | 1 | `account` | `read` | `operation`, `operation_version`, `inputs` | Execute a bounded synchronous pure batch with provenance. |
| `calculation.status` | 1 | `account` | `read` | `operation`, `operation_version`, `job_id` | Read owned run status and progress. |
| `calculation.results` | 1 | `account` | `read` | `operation`, `operation_version`, `job_id`, `after`, `size` | Read owned committed result pages. |
| `calculation.evidence` | 1 | `account` | `read` | `operation`, `operation_version`, `job_id`, `revision`, `position`, `result_sha256` | Read a single explicitly selected completed result with its exact digest and calculation conventions; no original input. |
| `calculation.submit` | 1 | `account` | `write` / `browser_post` | `operation`, `operation_version`, `inputs`, `request_key`, `execute_at` | Schedule a durable pure batch. |
| `calculation.control` | 1 | `account` | `write` / `browser_post` | `operation`, `operation_version`, `job_id`, `revision`, `action` | Pause, resume, cancel or purge a terminal owned calculation through the scheduler. |
| `calculation.export` | 1 | `account` | `write` / `browser_post` | `operation`, `operation_version`, `job_id`, `revision`, `workspace_id`, `workspace_revision`, `name` | Export a completed owned calculation as a private JSONL file through the common workspace writer. |
| `project.groups.mine` | 1 | `account` | `read` | None | List current account memberships and invitations. |
| `project.group.admin` | 1 | `account` | `read` | `group_id` | Read an authorized group administration model. |
| `project.group.create` | 1 | `account` | `write` / `browser_post` | `title`, `visibility` | Create a project under an explicit site permission. |
| `project.group.metadata` | 1 | `account` | `write` / `browser_post` | `group_id`, `revision`, `title`, `visibility` | Update project metadata at its revision. |
| `project.role.save` | 1 | `account` | `write` / `browser_post` | `group_id`, `revision`, `role_id`, `title`, `permissions` | Create or update a locally scoped role. |
| `project.role.delete` | 1 | `account` | `write` / `browser_post` | `group_id`, `revision`, `role_id` | Delete a role within the current delegation ceiling. |
| `project.member.invite` | 1 | `account` | `write` / `browser_post` | `group_id`, `revision`, `account_id`, `roles` | Invite an account with locally scoped role assignments. |
| `project.member.reply` | 1 | `account` | `write` / `browser_post` | `group_id`, `revision`, `accept` | Accept or decline the current account invitation. |
| `project.member.roles` | 1 | `account` | `write` / `browser_post` | `group_id`, `revision`, `account_id`, `roles` | Replace local role assignments at the project revision. |
| `project.member.remove` | 1 | `account` | `write` / `browser_post` | `group_id`, `revision`, `account_id` | Remove an authorized member or leave a project. |
| `project.owner.offer` | 1 | `account` | `write` / `browser_post` | `group_id`, `revision`, `account_id` | Offer ownership to an active participant. |
| `project.owner.reply` | 1 | `account` | `write` / `browser_post` | `group_id`, `revision`, `accept` | Accept or decline an ownership offer. |
| `project.group.archive` | 1 | `account` | `write` / `browser_post` | `group_id`, `revision` | Archive a project without deleting data. |
| `project.group.restore` | 1 | `account` | `write` / `browser_post` | `group_id`, `revision` | Restore an archived project with its recorded owner. |
| `project.member.invite_login` | 1 | `account` | `write` / `browser_post` | `group_id`, `revision`, `login`, `roles` | Invite a verified account by exact login without a global directory. |
| `project.member.leave` | 1 | `account` | `write` / `browser_post` | `group_id`, `revision` | Leave the project as the current account. |
| `project.owner.cancel` | 1 | `account` | `write` / `browser_post` | `group_id`, `revision` | Cancel the current project ownership offer. |
| `project.group.detach` | 1 | `account` | `write` / `browser_post` | `group_id`, `revision` | Explicitly release ownership of an archived project. |
| `workspace.root` | 1 | `account` | `read` | `trash` | List one authorized root tree across all owners. |
| `workspace.children` | 1 | `viewer` | `read` | `workspace_id`, `parent_id`, `trash` | List authorized children or recoverable deleted nodes. |
| `workspace.node.read` | 1 | `viewer` | `read` | `workspace_id`, `node_id` | Read the current authorized file or folder metadata. |
| `workspace.file.text` | 1 | `viewer` | `read` | `workspace_id`, `node_id` | Read current UTF-8 source as data, never historical or executable HTML. |
| `workspace.policy.read` | 1 | `account` | `read` | `workspace_id`, `scope_id` | Read a first-level policy under its resource share permission. |
| `workspace.folder.create` | 1 | `account` | `write` / `browser_post` | `workspace_id`, `revision`, `parent_id`, `name` | Create a folder under the current resource policy. |
| `workspace.file.create_text` | 1 | `account` | `write` / `browser_post` | `workspace_id`, `revision`, `parent_id`, `name`, `text` | Create a private or explicitly shared UTF-8 file. |
| `workspace.file.save_text` | 1 | `account` | `write` / `browser_post` | `workspace_id`, `revision`, `node_id`, `node_revision`, `text` | Append a content version at the expected revisions. |
| `workspace.copy.destinations` | 1 | `account` | `read` | `workspace_id`, `node_id` | List authorized copy destinations across owner namespaces. |
| `workspace.node.copy` | 1 | `account` | `write` / `browser_post` | `workspace_id`, `revision`, `node_id`, `node_revision`, `destination_workspace_id`, `destination_revision`, `parent_id`, `name`, `confirm` | Copy the current live subtree to an authorized folder with independent identities and explicit audience confirmation. |
| `workspace.node.move` | 1 | `account` | `write` / `browser_post` | `workspace_id`, `revision`, `node_id`, `node_revision`, `parent_id`, `name`, `confirm` | Rename or move a node; changing inherited scope requires explicit confirmation. |
| `workspace.node.delete` | 1 | `account` | `write` / `browser_post` | `workspace_id`, `revision`, `node_id`, `node_revision` | Soft-delete a node and hide its descendants. |
| `workspace.node.restore` | 1 | `account` | `write` / `browser_post` | `workspace_id`, `revision`, `node_id`, `node_revision` | Restore a node without changing its identity or history. |
| `workspace.node.purge` | 1 | `account` | `write` / `browser_post` | `workspace_id`, `revision`, `node_id`, `node_revision`, `confirm` | Permanently remove a confirmed trash subtree and its versions as owner. |
| `workspace.policy.write` | 1 | `account` | `write` / `browser_post` | `workspace_id`, `revision`, `scope_id`, `public_mask`, `registered_mask`, `grants` | Replace first-level resource grants within the current delegation ceiling. |
| `workspace.destinations` | 1 | `account` | `read` | `workspace_id`, `node_id` | List current permitted move destinations. |
| `workspace.policy.audience` | 1 | `account` | `write` / `browser_post` | `workspace_id`, `revision`, `scope_id`, `public_mask`, `registered_mask` | Change default audiences without discarding explicit grants. |
| `workspace.policy.grant` | 1 | `account` | `write` / `browser_post` | `workspace_id`, `revision`, `scope_id`, `grant`, `remove` | Add, change or remove a scoped explicit grant. |
| `workspace.policy.grant_login` | 1 | `account` | `write` / `browser_post` | `workspace_id`, `revision`, `scope_id`, `login`, `mask` | Grant to a verified account by exact login. |
| `visualizer.validate` | 1 | `viewer` | `read` | `scene` | Normalize a neutral visual document. |
| `visualizer.line_scene` | 1 | `viewer` | `read` | `title`, `description`, `width`, `height`, `color`, `points` | Create a scene from ordered display points. |
| `visualizer.svg` | 1 | `viewer` | `read` | `scene` | Render safe SVG. |
| `visualizer.svg_private` | 1 | `account` | `read` | `scene` | Render an authorized account scene with the same renderer. |
| `visualizer.line_scene_private` | 1 | `account` | `read` | `title`, `description`, `width`, `height`, `color`, `points` | Create an authorized account scene. |
| `visualizer.project_rows` | 1 | `viewer` | `read` | `rows`, `columns` | Project selected record fields into neutral display data. |
| `visualizer.project_rows_private` | 1 | `account` | `read` | `rows`, `columns` | Project selected record fields into neutral display data. |
| `visualizer.select_data` | 1 | `viewer` | `read` | `dataset`, `dataset_sha256`, `columns`, `rows` | Select exact revision-bound cells, without source discovery. |
| `visualizer.select_data_private` | 1 | `account` | `read` | `dataset`, `dataset_sha256`, `columns`, `rows` | Select exact authorized private cells without lowering the graph access rank. |
| `visualizer.chart_scene` | 1 | `viewer` | `read` | `dataset`, `kind`, `x_column`, `series`, `width`, `height`, `title`, `description`, `axis_color`, `x_bounds`, `y_bounds`, `ticks` | Generate a bounded line, scatter or grouped bar chart scene. |
| `visualizer.chart_scene_private` | 1 | `account` | `read` | `dataset`, `kind`, `x_column`, `series`, `width`, `height`, `title`, `description`, `axis_color`, `x_bounds`, `y_bounds`, `ticks` | Generate a bounded line, scatter or grouped bar chart scene. |
| `visualizer.table` | 1 | `viewer` | `read` | `dataset`, `title`, `missing_label`, `row_header` | Render an accessible inert table. |
| `visualizer.table_private` | 1 | `account` | `read` | `dataset`, `title`, `missing_label`, `row_header` | Render an accessible inert table. |
| `visualizer.view_svg` | 1 | `viewer` | `read` | `scene`, `view` | Render selected layers and viewport of an already authorized scene. |
| `visualizer.view_svg_private` | 1 | `account` | `read` | `scene`, `view` | Render selected layers and viewport of an already authorized scene. Account-authorized read graph. |
| `visualizer.map_scene` | 1 | `viewer` | `read` | `title`, `description`, `width`, `height`, `projection`, `layers` | Create a scene from already projected geographic features and contours. |
| `visualizer.map_scene_private` | 1 | `account` | `read` | `title`, `description`, `width`, `height`, `projection`, `layers` | Create a scene from already projected geographic features and contours. Account-authorized read graph. |
| `visualizer.chart_link_scene` | 1 | `viewer` | `read` | `dataset`, `kind`, `x_column`, `series`, `width`, `height`, `title`, `description`, `axis_color`, `x_bounds`, `y_bounds`, `ticks` | Build a chart with row-to-object links. |
| `visualizer.chart_link_scene_private` | 1 | `account` | `read` | `dataset`, `kind`, `x_column`, `series`, `width`, `height`, `title`, `description`, `axis_color`, `x_bounds`, `y_bounds`, `ticks` | Build a chart with row-to-object links. Account-authorized read graph. |
| `visualizer.link_views` | 1 | `viewer` | `read` | `source_scene`, `target_scene`, `source_view`, `target_view`, `binding` | Synchronize selection using both authorized scene revisions. |
| `visualizer.link_views_private` | 1 | `account` | `read` | `source_scene`, `target_scene`, `source_view`, `target_view`, `binding` | Synchronize selection using both authorized scene revisions. Account-authorized read graph. |
| `visualizer.surface_scene` | 1 | `viewer` | `read` | `title`, `description`, `width`, `height`, `projection`, `mode`, `x_bounds`, `y_bounds`, `vertices`, `faces`, `bands`, `stroke` | Display a projected triangular surface with scalar bands and optional depth order. |
| `visualizer.surface_scene_private` | 1 | `account` | `read` | `title`, `description`, `width`, `height`, `projection`, `mode`, `x_bounds`, `y_bounds`, `vertices`, `faces`, `bands`, `stroke` | Display a projected triangular surface with scalar bands and optional depth order. Account-authorized read graph. |
| `visualizer.camera_surface_scene` | 1 | `viewer` | `read` | `title`, `description`, `width`, `height`, `projection`, `vertices`, `faces`, `bands`, `stroke`, `illumination` | Fit orthographic camera coordinates and apply source-calculated lighting. |
| `visualizer.camera_surface_scene_private` | 1 | `account` | `read` | `title`, `description`, `width`, `height`, `projection`, `vertices`, `faces`, `bands`, `stroke`, `illumination` | Fit orthographic camera coordinates and apply source-calculated lighting. Account-authorized read graph. |
| `block.geometry.normalize` | 1 | `public` | `read` | `degrees` | Normalize unsigned and signed angles. |
| `block.geometry.separation` | 1 | `public` | `read` | `longitude_a`, `latitude_a`, `longitude_b`, `latitude_b` | Compute angular separation in one frame. |
| `block.geometry.circle_points` | 1 | `public` | `read` | `angles`, `radius`, `center_x`, `center_y` | Project circle positions into screen coordinates. |
| `block.geometry.normalize_exact` | 1 | `public` | `read` | `degrees` | Internal finite binary64 normalization without decimal display rounding. |
| `block.geometry.circular_partition` | 1 | `public` | `read` | `starts`, `angles`, `minimum_width` | Validate ordered half-open sectors and classify a bounded list of angles. |
| `block.geometry.vector_metrics` | 1 | `public` | `read` | `a`, `b` | 2D/3D vector arithmetic, norms, dot/cross products, projection and angle. |
| `block.geometry.matrix_product` | 1 | `public` | `read` | `a`, `b` | Multiply row-major square matrices of dimension two or three. |
| `block.geometry.affine_transform` | 1 | `public` | `read` | `matrix`, `offset`, `points`, `mode` | Apply or invert a bounded affine transformation. |
| `block.geometry.spherical_to_cartesian` | 1 | `public` | `read` | `longitude`, `latitude`, `radius` | Convert abstract spherical coordinates to a Cartesian vector. |
| `block.geometry.cartesian_to_spherical` | 1 | `public` | `read` | `vector` | Return radius and defined spherical angles; null for undefined angles. |
| `block.geometry.line_line_2d` | 1 | `public` | `read` | `point_a`, `direction_a`, `point_b`, `direction_b` | Classify two infinite planar lines. |
| `block.geometry.line_plane` | 1 | `public` | `read` | `point`, `direction`, `plane_point`, `normal` | Classify an infinite line and plane. |
| `block.geometry.plane_plane` | 1 | `public` | `read` | `point_a`, `normal_a`, `point_b`, `normal_b` | Classify two planes and return a well-conditioned intersection line. |
| `block.geometry.line_sphere` | 1 | `public` | `read` | `point`, `direction`, `center`, `radius` | Classify a line and sphere, including two points, tangency and uncertain near-tangency. |
| `block.geometry.plane_sphere` | 1 | `public` | `read` | `plane_point`, `normal`, `center`, `radius` | Classify a plane and sphere, including a circle and tangency. |
| `block.geometry.polygon_topology` | 1 | `public` | `read` | `rings`, `points` | Validate a planar shell and holes and classify points. |
| `block.geometry.polygon_clip_slab` | 1 | `public` | `read` | `rings`, `min_x`, `max_x` | Clip a polygon with holes to a vertical slab, preserving disconnected components. |
| `block.geometry.spherical_polygon_topology` | 1 | `public` | `read` | `center`, `rings`, `points`, `boundary_degrees` | Validate a spherical polygon in a selected hemisphere and classify directions. |
| `block.geometry.line_ellipsoid` | 1 | `public` | `read` | `point`, `direction`, `semi_axes` | Intersect an infinite line with an origin-centred axis-aligned ellipsoid. |
| `block.geometry.sphere_tangent_cones` | 1 | `public` | `read` | `source_center`, `target_center`, `source_radius`, `occluder_radius`, `target_radius` | Common tangent cones of two finite spheres and forward target-sphere relation with explicit conditioning. |
| `block.geometry.sampled_extrema` | 1 | `public` | `read` | `values` | Classify interior sampled minima, maxima and equal-valued runs; no interpolation or endpoint claims. |
| `block.geometry.tangent_cone_contours` | 1 | `public` | `read` | `source_center`, `occluder_center`, `source_radius`, `occluder_radius`, `semi_axes`, `samples_per_cone` | Sample the first forward tangent-cone generator intersections with an axis-aligned ellipsoid; no polygon closure. |
| `block.geometry.tangent_cone_contours_refined` | 1 | `public` | `read` | `source_center`, `occluder_center`, `source_radius`, `occluder_radius`, `semi_axes`, `samples_per_cone`, `refinement_depth` | Refine observed cyclic generator state or branch transitions with bounded dyadic sampling. |
| `block.geometry.disc_overlap` | 1 | `public` | `read` | `radius_a`, `radius_b`, `center_distance` | Calculate planar lens area and both covered fractions; bounded numerical conditioning. |
| `block.geometry.mesh_camera` | 1 | `public` | `read` | `vertices`, `values`, `faces`, `azimuth_degrees`, `elevation_degrees`, `vertical_scale`, `light_direction`, `ambient` | Project an oriented Cartesian triangle mesh through an orthographic camera with explicit yaw/elevation, calculating directional face illumination on original geometry. |
| `block.geometry.polar_points` | 1 | `public` | `read` | `center_x`, `center_y`, `points` | Convert bounded angle/radius pairs into common display coordinates. |
| `block.position.instant` | 1 | `public` | `read` | `local_time`, `zone`, `offset`, `latitude`, `longitude` | Resolve an explicit civil instant and coordinates. |
| `block.position.coordinate` | 1 | `public` | `read` | `kind`, `value` | Validate one geographic coordinate. |
| `block.position.civil_day` | 1 | `public` | `read` | `date`, `zone` | Resolve the UTC interval of a civil date. |
| `block.position.utc` | 1 | `public` | `read` | `utc` | Validate a canonical UTC label and resolve epoch seconds. |
| `block.position.zone` | 1 | `public` | `read` | `zone` | Validate an IANA civil time zone. |
| `block.position.local` | 1 | `public` | `read` | `utc`, `zone` | Convert a canonical UTC label to local civil fields with historical offset seconds. |
| `block.position.coordinate_exact` | 1 | `public` | `read` | `kind`, `value`, `encoding` | Validate a terrestrial latitude or longitude with the existing decimal8 or lossless binary64 encoding; return exact decimal transport. |
| `block.position.ellipsoid` | 1 | `public` | `read` | `ellipsoid` | Return explicit terrestrial reference ellipsoid parameters; not a datum conversion. |
| `block.position.geodetic_to_ecef` | 1 | `public` | `read` | `ellipsoid`, `latitude`, `longitude`, `height_m` | Convert geodetic degrees and ellipsoidal height in metres to same-frame ECEF XYZ. |
| `block.position.ecef_to_geodetic` | 1 | `public` | `read` | `ellipsoid`, `vector_m` | Convert same-frame ECEF XYZ in metres to geodetic degrees and ellipsoidal height; polar longitude is undefined. |
| `block.position.ecef_to_geocentric` | 1 | `public` | `read` | `vector_m` | Convert ECEF XYZ to geocentric angles in degrees and radial distance in metres. |
| `block.position.geocentric_to_ecef` | 1 | `public` | `read` | `latitude`, `longitude`, `radius_m` | Convert geocentric degrees and radial distance in metres to same-frame ECEF XYZ. |
| `block.position.local_frame` | 1 | `public` | `read` | `ellipsoid`, `latitude_origin`, `longitude_origin`, `height_origin_m`, `direction`, `vector_m` | Transform a same-frame ECEF point and local east-north-up coordinates, in metres. |
| `block.position.local_frame_points` | 1 | `public` | `read` | `ellipsoid`, `latitude_origin`, `longitude_origin`, `height_origin_m`, `direction`, `points_m` | Transform up to 512 same-frame ECEF or local ENU points with one geographic origin, in metres, preserving order. |
| `block.position.geodesic_inverse` | 2 | `public` | `read` | `ellipsoid`, `latitude_a`, `longitude_a`, `latitude_b`, `longitude_b` | Solve shortest ellipsoidal distance and forward endpoint azimuths, with explicit ambiguity and bounded nonconvergence. |
| `block.position.geodesic_direct` | 1 | `public` | `read` | `ellipsoid`, `latitude`, `longitude`, `azimuth`, `distance_m` | Compute destination and forward arrival azimuth from geodetic degrees, azimuth and metres. |
| `block.position.project` | 2 | `public` | `read` | `crs`, `latitude`, `longitude` | Project WGS84 geographic degrees to Mercator, UTM or UPS named CRS in metres. |
| `block.position.unproject` | 2 | `public` | `read` | `crs`, `easting_m`, `northing_m` | Invert supported Mercator, UTM or UPS coordinates; longitude is null at the UPS pole. |
| `block.position.standard_grid` | 1 | `public` | `read` | `latitude`, `longitude` | Select the WGS84 UTM or UPS grid, including Norway and Svalbard exceptions. |
| `block.position.split_antimeridian` | 1 | `public` | `read` | `points` | Cut a sampled geographic polyline at the antimeridian with explicit seam-side vertices and linear interpolation. |
| `block.position.helmert` | 1 | `public` | `read` | `source_frame`, `target_frame`, `definition_id`, `direction`, `convention`, `coordinate_epoch`, `reference_epoch`, `parameters`, `rates`, `points_m` | Apply explicit epoch-adjusted small-angle Helmert parameters to bounded same-epoch ECEF points. |
| `block.position.propagate_ecef` | 1 | `public` | `read` | `frame`, `motion_id`, `epoch_from`, `epoch_to`, `points` | Propagate same-frame ECEF positions with supplied constant velocities and decimal-year epochs. |
| `block.position.geoid_heights` | 1 | `public` | `read` | `model_id`, `revision`, `horizontal_frame`, `vertical_datum`, `tide_system`, `direction`, `grid`, `points` | Sample explicit geoid tiles and optionally convert ellipsoidal and orthometric heights. |
| `block.position.geographic_bounds` | 1 | `public` | `read` | `points` | Find latitude extent and minimal circular longitude interval for sample points. |
| `block.position.split_geodesic_antimeridian` | 1 | `public` | `read` | `ellipsoid`, `points` | Cut unique shortest ellipsoid geodesic edges at the antimeridian by bounded numerical root solving. |
| `block.position.polygon_metrics` | 1 | `public` | `read` | `ellipsoid`, `rings` | Calculate ellipsoid geodesic ring perimeters and algebraic signed areas, without a polygon topology claim. |
| `block.position.reference_catalog` | 1 | `public` | `read` | — | Describe the finite reviewed terrestrial CRS, operation and external geoid metadata catalogue. |
| `block.position.registered_frame_transform` | 1 | `public` | `read` | `operation_id`, `source_crs`, `target_crs`, `coordinate_epoch`, `points_m` | Apply an explicit pinned EPSG frame transformation to bounded same-epoch ECEF coordinates. |
| `block.position.polygon_topology` | 1 | `public` | `read` | `rings`, `points` | Validate a regional geographic linear-edge polygon and classify points in its unwrapped longitude chart. |
| `block.position.split_polygon_antimeridian` | 1 | `public` | `read` | `rings` | Clip a regional geographic linear-edge polygon with holes into seam-separated polygon components. |
| `block.position.great_circle_polygon_topology` | 1 | `public` | `read` | `center`, `rings`, `points`, `boundary_degrees` | Validate geographic spherical polygons in a selected hemisphere, including pole and seam cases. |
| `block.position.geodesic_polygon_preview` | 1 | `public` | `read` | `ellipsoid`, `center`, `rings`, `points`, `boundary_degrees`, `max_segment_m` | Sample unique ellipsoid geodesic ring edges and classify their approximate spherical contour. |
| `block.position.local_vectors` | 1 | `public` | `read` | `latitude_origin`, `longitude_origin`, `direction`, `vectors` | Rotate free vectors between ECEF and local ENU using one geographic basis, without origin translation. |
| `block.position.time_scales` | 1 | `public` | `read` | `utc`, `nanoseconds`, `offsets` | Convert an ordinary post-1971 UTC label to split MJD UTC/TAI/TT/UT1 with supplied epoch-matched offsets. |
| `block.position.ellipsoid_line` | 1 | `public` | `read` | `ellipsoid`, `point_m`, `direction` | Intersect a terrestrial reference ellipsoid with an ECEF line; geodetic surface coordinates and signed distances in metres. |
| `block.position.tangent_cone_contours` | 1 | `public` | `read` | `ellipsoid`, `source_center_m`, `occluder_center_m`, `source_radius_m`, `occluder_radius_m`, `samples_per_cone` | Map sampled finite-sphere tangent cone intersections to terrestrial geodetic coordinates; preserve gaps and polar longitude. |
| `block.position.tangent_cone_contours_refined` | 1 | `public` | `read` | `ellipsoid`, `source_center_m`, `occluder_center_m`, `source_radius_m`, `occluder_radius_m`, `samples_per_cone`, `refinement_depth` | Refine sampled terrestrial cone boundaries and supply separate seam-split display polylines without inferring a region. |
| `block.position.terrain_heights` | 1 | `public` | `read` | `terrain`, `points` | Sample prepared WGS84 terrain point grids using the common geoid interpolation kernel; retain explicit vertical reference and no-data. |
| `block.position.terrain_horizon` | 1 | `public` | `read` | `terrain`, `observer`, `azimuths_degrees`, `distances_m` | Sample radial terrain elevation angles using a prepared WGS84 ellipsoidal height grid and shared geodesic/ECEF/ENU kernels; not a continuous horizon certificate. |
| `block.position.terrain_normalize` | 1 | `public` | `read` | `terrain`, `geoid`, `terrain_tide_system`, `geoid_source_sha256` | Normalize reviewed orthometric WGS84 terrain point samples with a matching geoid grid and explicit tide reference; retain missing nodes and provenance. |
| `block.position.terrain_mosaic` | 1 | `public` | `read` | `tiles`, `anchor_longitude`, `window` | Join aligned regional WGS84 ellipsoidal point grids, optionally in an explicit bounded nonpolar window; no resampling, null gaps retained, contradictory overlaps rejected. |
| `block.position.terrain_region_plan` | 1 | `public` | `read` | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `sources` | Plan bounded overlapping regional terrain windows on one aligned lattice using only source footprints; distinguish geometric footprint coverage from available elevation values. |
| `block.position.terrain_region_mesh` | 1 | `public` | `read` | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `origin`, `stride`, `face_limit` | Combine selected aligned regional DEM windows in one WGS84 ENU frame, validating shared nodes and using bounded conservative display detail without bridging missing fine nodes. |
| `block.position.terrain_section` | 1 | `public` | `read` | `terrain`, `start`, `end`, `segments` | Sample the prepared terrain along a unique shortest WGS84 geodesic between two endpoints, retaining distance, height reference and missing samples. |
| `block.position.terrain_mesh` | 1 | `public` | `read` | `terrain` | Return bounded geographic terrain vertices and consistently oriented triangular faces, excluding every cell with missing corner heights. |
| `block.position.terrain_route_section` | 1 | `public` | `read` | `terrain`, `waypoints`, `max_step_m` | Sample a piecewise shortest WGS84 geodesic route at a bounded maximum spacing, retaining waypoints, cumulative chainage, height reference and no-data. |
| `block.position.terrain_contours` | 1 | `public` | `read` | `terrain`, `levels_m` | Intersect the same regional sampled terrain mesh with explicit height levels; omit missing cells and report plateau faces. |
| `block.position.web_map_tiles` | 1 | `public` | `read` | `south`, `north`, `west`, `east`, `zoom` | Select a bounded XYZ Web Mercator tile window for an explicit WGS84 rectangle, including a longitude seam crossing. |
| `block.position.terrain_cross_sections` | 1 | `public` | `read` | `terrain`, `waypoints`, `station_step_m`, `half_width_m`, `samples_per_side` | Sample signed left/right terrain sections at regular chainage along a piecewise WGS84 geodesic route; use outgoing tangent at exact interior waypoints. |
| `block.position.terrain_local_mesh` | 1 | `public` | `read` | `terrain`, `origin` | Transform valid regional terrain faces to a caller-defined WGS84 east/north/up frame, compacting unused vertices without inventing missing heights. |
| `block.position.web_map_project_points` | 1 | `public` | `read` | `extent`, `tile_pixels`, `points` | Project geographic points into the same whole-tile XYZ window as web_map_tiles; preserve order and report points outside the visible window or projection domain. |
| `block.position.terrain_region_route_section` | 1 | `public` | `read` | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `waypoints`, `max_step_m` | Sample the piecewise WGS84 route on aligned regional terrain windows with exact seam checks, per-sample source window identities and gap-aware statistics. |
| `block.position.terrain_region_cross_sections` | 1 | `public` | `read` | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `waypoints`, `station_step_m`, `half_width_m`, `samples_per_side` | Sample perpendicular geodesic sections across aligned regional terrain windows with exact seam checks, per-sample source windows and gap-aware statistics. |
| `block.position.terrain_region_view_mesh` | 1 | `public` | `read` | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `origin`, `stride`, `face_limit`, `viewport` | Select globally aligned display detail within an explicit regional fine-cell viewport, under the same face budget and all-window seam checks; retain whole edge patches and distinguish viewport from regional coverage. |
| `block.position.terrain_local_points` | 1 | `public` | `read` | `origin`, `points` | Project bounded known ellipsoidal terrain samples into the same local ENU frame as terrain meshes, preserving input order and explicitly reporting points beyond the 500 km local range with an empty vector. |
| `block.position.terrain_region_surface_metrics` | 1 | `public` | `read` | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `viewport` | Compute native bilinear cell-centre height gradients, slope and downhill aspect using the WGS84 ellipsoidal local metric; preserve missing cells and exact regional source indices. |
| `block.position.terrain_region_horizon` | 1 | `public` | `read` | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `observer`, `azimuths_degrees`, `distances_m` | Sample WGS84 radial horizon across validated aligned regional windows; preserve exact source window indices, gaps and sampled angle comparisons. |
| `block.position.terrain_region_ray_checks` | 1 | `public` | `read` | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `queries`, `distances_m` | Compare a bounded batch of directional altitudes against sampled WGS84 regional rays; distinguish observed obstruction, sampled clearance, contact and unknown coverage. |
| `block.position.relief_overview` | 1 | `public` | `read` | — | Describe the local global land elevation grid for geographic display. |
| `block.astronomy.identity` | 1 | `public` | `read` | — | Read the verified candidate ephemeris identity. |
| `block.astronomy.ephemeris_sample` | 1 | `public` | `read` | `utc`, `latitude`, `longitude`, `ayanamsa`, `houses`, `nodes` | Raw tropical ephemeris and house geometry at a UTC instant. |
| `block.astronomy.angular_sample` | 1 | `public` | `read` | `utc`, `ayanamsa`, `bodies` | Raw tropical positions and ayanamsa delta for selected bodies. |
| `block.astronomy.solar_altitude` | 1 | `public` | `read` | `utc`, `latitude`, `longitude` | Geometric topocentric solar centre altitude at sea level. |
| `block.astronomy.solar_window` | 1 | `public` | `read` | `start_utc`, `end_utc`, `latitude`, `longitude`, `threshold_degrees` | Search sampled geometric solar altitude threshold crossings in a bounded UTC interval. |
| `block.astronomy.angular_window` | 1 | `public` | `read` | `start_utc`, `end_utc`, `step_seconds`, `ayanamsa`, `phase`, `bodies`, `reference_degrees`, `targets` | Search sampled crossings of a declared celestial longitude phase in a bounded UTC interval. |
| `block.astronomy.equatorial_sample` | 1 | `public` | `read` | `utc`, `bodies` | Pinned apparent geocentric equatorial positions and UT1-based Greenwich apparent sidereal time. |
| `block.astronomy.angular_loci` | 2 | `public` | `read` | `right_ascension_degrees`, `declination_degrees`, `distance_km`, `gast_degrees`, `mode`, `latitude_limit_degrees`, `samples_per_arc`, `max_arc_step_m` | Sample fixed-instant geographic horizon and meridian loci of an explicit apparent equatorial direction. |
| `block.astronomy.astrocartography` | 2 | `public` | `read` | `utc`, `bodies`, `mode`, `latitude_limit_degrees`, `samples_per_arc`, `max_arc_step_m` | Sample physical angular loci for selected pinned ephemeris bodies at a UTC instant. |
| `block.astronomy.local_directions` | 1 | `public` | `read` | `observer`, `mode`, `gast_degrees`, `directions` | Compute local geometric altitude, azimuth and ENU direction for explicit apparent equatorial directions. |
| `block.astronomy.observer_directions` | 1 | `public` | `read` | `utc`, `bodies`, `mode`, `observer` | Compute local sky directions from one pinned equatorial ephemeris sample and a WGS84 observer. |
| `block.astronomy.angular_intersections` | 1 | `public` | `read` | `gast_degrees`, `mode`, `latitude_limit_degrees`, `a`, `b` | Find discrete intersections of two selected physical angular constraints on the same geographic model. |
| `block.astronomy.body_line_intersections` | 1 | `public` | `read` | `utc`, `bodies`, `mode`, `latitude_limit_degrees`, `pairs` | Find bounded pairs of physical angular-line intersections using one pinned ephemeris sample. |
| `block.astronomy.angular_locus_distances` | 1 | `public` | `read` | `right_ascension_degrees`, `declination_degrees`, `distance_km`, `gast_degrees`, `mode`, `latitude_limit_degrees`, `samples_per_arc`, `observer`, `max_arc_step_m` | Estimate WGS84 distances to latitude-clipped angular loci from physical vertices and a bounded sampling gap. |
| `block.astronomy.earth_orientation` | 1 | `public` | `read` | `utc` | Report the pinned ephemeris time, sidereal, precession and nutation model at a UTC instant. |
| `block.astronomy.celestial_transform` | 1 | `public` | `read` | `source_frame`, `target_frame`, `utc`, `directions` | Rotate unit directions between explicit ICRS, Galactic, mean/true equatorial/ecliptic and Earth-rotating axes. |
| `block.astronomy.local_to_equatorial` | 1 | `public` | `read` | `observer`, `mode`, `gast_degrees`, `directions` | Invert local geometric altitude/azimuth and finite-distance parallax using the shared ENU basis. |
| `block.astronomy.visibility_sample` | 1 | `public` | `read` | `utc`, `bodies`, `mode`, `observer`, `minimum_altitude_degrees`, `maximum_solar_altitude_degrees`, `minimum_solar_separation_degrees` | Apply explicit altitude, twilight and solar-separation filters to one pinned body/observer sample. |
| `block.astronomy.visibility_window` | 1 | `public` | `read` | `start_utc`, `end_utc`, `step_seconds`, `bodies`, `mode`, `observer`, `minimum_altitude_degrees`, `maximum_solar_altitude_degrees`, `minimum_solar_separation_degrees` | Search bounded sampled changes of geometric visibility for multiple bodies at one observer. |
| `block.astronomy.body_pair_sample` | 1 | `public` | `read` | `utc`, `bodies`, `mode`, `observer`, `pairs` | Compute pinned apparent spherical disc geometry, angular separation and explicit pair conditions. |
| `block.astronomy.body_pair_window` | 1 | `public` | `read` | `start_utc`, `end_utc`, `step_seconds`, `bodies`, `mode`, `observer`, `pairs` | Search sampled angular proximity, disc-overlap or disc-containment intervals for selected body pairs. |
| `block.astronomy.solar_shadow_axis_sample` | 1 | `public` | `read` | `utc` | Instantaneous apparent Sun-Moon centre-line preview on WGS84; not eclipse circumstances. |
| `block.astronomy.lunar_shadow_sample` | 1 | `public` | `read` | `utc` | Sample instantaneous apparent spherical Earth shadow geometry at the Moon; preliminary model, not an eclipse prediction. |
| `block.astronomy.lunar_shadow_window` | 1 | `public` | `read` | `start_utc`, `end_utc`, `step_seconds` | Bounded sampled lunar shadow candidate contacts and reconstructed phase spans in the spherical Earth model. |
| `block.astronomy.body_pair_extrema` | 1 | `public` | `read` | `start_utc`, `end_utc`, `step_seconds`, `bodies`, `mode`, `observer`, `pairs` | Refine detected interior sampled minima of apparent angular separations or limb gaps; heuristic coverage, not a certified event search. |
| `block.astronomy.body_pair_contact_window` | 1 | `public` | `read` | `start_utc`, `end_utc`, `step_seconds`, `bodies`, `mode`, `observer`, `pairs` | Combine sampled apparent-disc minima and observed contact transitions, sharing the bounded physical sample cache across every requested pair. |
| `block.astronomy.solar_period` | 1 | `public` | `read` | `utc`, `latitude`, `longitude`, `threshold_degrees` | Find adjacent sampled solar threshold crossings bracketing an anchor UTC instant, with explicit ambiguity and missing-boundary states. |
| `block.astronomy.solar_shadow_contours` | 1 | `public` | `read` | `utc`, `samples_per_cone` | Preview common-epoch apparent solar shadow boundary samples on WGS84; not complete eclipse visibility regions. |
| `block.astronomy.solar_shadow_contours_refined` | 1 | `public` | `read` | `utc`, `samples_per_cone`, `refinement_depth` | Preview refined apparent solar shadow boundary samples and geographic display paths on WGS84. |
| `block.astronomy.solar_local_sample` | 1 | `public` | `read` | `utc`, `observer` | Sample topocentric spherical Sun-Moon disc relations and separate geometric horizon predicates at an observer. |
| `block.astronomy.solar_local_window` | 1 | `public` | `read` | `start_utc`, `end_utc`, `step_seconds`, `observer` | Find sampled candidate C1-C4 contacts and separate solar horizon/phase intervals with one shared physical cache. |
| `block.astronomy.solar_local_obscuration` | 1 | `public` | `read` | `utc`, `observer` | Local geometric solar disc sample with planar angular whole-disc obscuration and separate diameter measures. |
| `block.astronomy.terrain_visibility_sample` | 1 | `public` | `read` | `utc`, `bodies`, `mode`, `observer`, `minimum_altitude_degrees`, `maximum_solar_altitude_degrees`, `minimum_solar_separation_degrees`, `terrain`, `azimuths_degrees`, `distances_m`, `maximum_azimuth_gap_degrees` | Compare topocentric geometric directions with a Position-derived sampled terrain horizon for the same observer; no continuous visibility claim. |
| `block.astronomy.terrain_solar_window` | 1 | `public` | `read` | `start_utc`, `end_utc`, `step_seconds`, `observer`, `terrain`, `azimuths_degrees`, `distances_m`, `maximum_azimuth_gap_degrees` | Sample appearances and disappearances of the topocentric geometric solar centre against the Position terrain profile; preserve unknown samples and separate from conventional sunrise. |
| `block.astronomy.observer_track` | 1 | `public` | `read` | `start_utc`, `end_utc`, `step_seconds`, `bodies`, `mode`, `observer` | Sample ordered local observer directions for selected physical bodies over one bounded UTC interval with one prepared observer and one verified ephemeris. |
| `block.astronomy.terrain_region_visibility_sample` | 1 | `public` | `read` | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `utc`, `bodies`, `mode`, `observer`, `minimum_altitude_degrees`, `maximum_solar_altitude_degrees`, `minimum_solar_separation_degrees`, `azimuths_degrees`, `distances_m`, `maximum_azimuth_gap_degrees` | Compare geometric directions with a Position-derived regional sampled horizon for the same observer; preserve missing rays. |
| `block.astronomy.terrain_region_solar_window` | 1 | `public` | `read` | `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `start_utc`, `end_utc`, `step_seconds`, `observer`, `azimuths_degrees`, `distances_m`, `maximum_azimuth_gap_degrees` | Find sampled solar-centre appearances and disappearances using validated regional terrain; preserve unknown brackets. |
| `block.astronomy.terrain_region_solar_incidence` | 1 | `public` | `read` | `utc`, `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `viewport` | Compute topocentric solar-centre incidence on native WGS84 terrain cell slopes at one UTC epoch, without claiming terrain shadow or irradiance. |
| `block.astronomy.terrain_region_solar_shadows` | 1 | `public` | `read` | `utc`, `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `viewport`, `distances_m` | Sample solar-centre terrain shadow candidates at native WGS84 cell centres, preserving gap uncertainty and known obstruction; not a continuous shadow or irradiance model. |
| `block.astronomy.terrain_region_solar_duration` | 1 | `public` | `read` | `start_utc`, `end_utc`, `step_seconds`, `region`, `anchor_longitude`, `window_rows`, `window_columns`, `tiles`, `viewport`, `distances_m` | Estimate midpoint-bin direct solar illumination duration and temporal shadow states on native regional WGS84 cells. Unknown bins remain separate; not continuous exposure, physical bounds or irradiance. |
| `block.astronomy.celestial_observer_vectors` | 1 | `public` | `read` | `source_frame`, `utc`, `latitude`, `longitude`, `directions` | Project identified celestial directions at one UTC epoch into Earth-rotating and observer ENU unit vectors with the original transform receipt. |
| `block.astronomy.sky_overview` | 1 | `public` | `read` | `utc`, `bodies` | Return dated geocentric body directions in the Earth-rotating equatorial frame before an observer is known. |
| `block.astronomy.ecliptic_bases` | 1 | `public` | `read` | `utc`, `latitude`, `longitude`, `offset_degrees` | Project the reference and offset ecliptic axes into Earth-fixed and local ENU frames at one epoch. |
| `block.astrology.divisions` | 1 | `public` | `read` | — | List the candidate Parashari sign-map divisions. |
| `block.astrology.longitude_units` | 1 | `public` | `read` | `longitude` | Convert a canonical longitude to exact ten-decimal integer units. |
| `block.astrology.varga_sign` | 1 | `public` | `read` | `longitude`, `division` | Classify a canonical longitude by the selected Parashari sign map. |
| `block.astrology.varga_table` | 1 | `public` | `read` | `longitudes` | Classify multiple canonical longitudes in all supported Parashari divisions. |
| `block.astrology.vimshottari` | 1 | `public` | `read` | `birth_epoch`, `moon_longitude` | Calculate traditional Vimshottari periods from a canonical lunar longitude and birth epoch. |
| `block.astrology.yogini` | 1 | `public` | `read` | `birth_epoch`, `moon_longitude`, `moon_nakshatra` | Calculate traditional Yogini periods; withhold them when the snapshot nakshatra disagrees. |
| `block.astrology.classical_rules` | 1 | `public` | `read` | — | Return bounded classical sign rulership, distance, relation and dignity tables under the current sign-level convention. |
| `block.astrology.compound_relation` | 1 | `public` | `read` | `a`, `b`, `sign_a`, `sign_b` | Directional natural, temporary and combined five-class relation for distinct classical planets. |
| `block.astrology.varga_dignities` | 1 | `public` | `read` | `body`, `signs`, `natal` | Classify up to sixteen divisional signs for one classical planet using seven natal signs and the existing sign-only Moolatrikona convention. |
| `block.astrology.mutual_domicile` | 1 | `public` | `read` | `positions` | Find unique reciprocal classical sign rulership pairs in caller order, without interpretation. |
| `block.astrology.bala_position` | 1 | `public` | `read` | `body`, `longitude`, `ascendant`, `midheaven` | Classical Uchcha, directional Dig and fixed Naisargika Bala, exact decimal transport. |
| `block.astrology.bala_saptavarga` | 1 | `public` | `read` | `body`, `signs`, `natal` | Saptavargaja strength in the current seven-division D1 relationship convention. |
| `block.astrology.sphuta_drishti` | 1 | `public` | `read` | `body`, `difference` | Directional Raman-style candidate aspect grade in virupas. |
| `block.astrology.bala_nathonatha` | 1 | `public` | `read` | `body`, `jd_ut1`, `geographic_longitude` | Mean-solar Nathonatha component using UT1 and east-positive longitude. |
| `block.astrology.bala_paksha` | 1 | `public` | `read` | `body`, `phase`, `negative` | Paksha component under the existing explicit negative-body convention. |
| `block.astrology.cheshta_kendra` | 1 | `public` | `read` | `mean`, `true_longitude`, `sighrochcha` | Cheshta Kendra component from explicit mean, true and sighrochcha longitudes. |
| `block.astrology.bala_tribhaga` | 1 | `public` | `read` | `period`, `start_epoch`, `end_epoch`, `birth_epoch` | Candidate third-of-day/night strength from a supplied actual half-open solar interval in integer UTC seconds. |
| `block.astrology.shadbala_partial` | 1 | `public` | `read` | `ascendant`, `midheaven`, `jd_ut1`, `geographic_longitude`, `positions`, `rounded_boundary_disagreement` | Compute the existing partial seven-planet Shadbala from minimal validated sidereal natal facts, without claiming a complete total. |
| `block.astrology.ashtakavarga_raw` | 1 | `public` | `read` | `positions`, `asc_sign` | Compute the existing seven Bhinna, eight-contributor Prastara and raw Sarva Ashtakavarga tables from classical signs and ascendant. |
| `block.astrology.ashtakavarga_reduce_row` | 1 | `public` | `read` | `points`, `positions` | Apply the explicit worksheet Trikona, Ekadhipatya and Pinda convention to one supplied twelve-sign Bhinna row and seven classical positions. |
| `block.astrology.ashtakavarga_reductions` | 1 | `public` | `read` | `positions`, `asc_sign` | Compute separately reduced Bhinna rows and weighted Pindas for the existing raw Ashtakavarga convention, retaining each intermediate row. |
| `block.astrology.yoga_conditions` | 1 | `public` | `read` | `positions`, `asc_sign` | Evaluate the existing seventeen structural whole-sign yoga predicates for seven classical positions; not cancellation, interpretation or complete yoga qualification. |
| `block.astrology.graha_drishti` | 1 | `public` | `read` | `positions`, `asc_sign` | Compute thirteen directed whole-sign full aspect rows for the seven classical planets; no nodes, longitude-weighted grades or Western aspect orbs. |
| `block.astrology.ashtakuta` | 1 | `public` | `read` | `reference`, `other` | Compute both directions of the existing eight-factor candidate lunar compatibility method, withholding scores on a rounded boundary disagreement. |
| `block.astrology.longitude_aspect_pairs` | 1 | `public` | `read` | `profile`, `pairs` | Apply one reviewed longitude orb profile to up to one hundred pairs, returning matching input indices, exact legacy decimal results and relative-motion phase. |
| `block.astrology.bala_tribhaga_bracketed` | 1 | `public` | `read` | `period`, `start_bracket`, `end_bracket`, `birth_epoch` | Tribhaga strength from explicitly supplied solar boundary brackets; withhold scores for ambiguous membership or thirds. |
| `block.astrology.shadbala_solar` | 1 | `public` | `read` | `ascendant`, `midheaven`, `jd_ut1`, `geographic_longitude`, `positions`, `rounded_boundary_disagreement`, `birth_epoch`, `solar_intervals` | Extend the partial Shadbala with Tribhaga only for an unambiguous supplied bracketed solar interval; keep missing terms explicit. |
| `block.astrology.bala_ayana` | 1 | `public` | `read` | `body`, `tropical_longitude` | Classical BPHS 27.15-18 tropical khanda Ayana strength, not measured declination. |
| `block.astrology.bala_kala_lords` | 1 | `public` | `read` | `varsha`, `masa`, `dina`, `hora` | Assign BPHS 27.13 temporal weights to explicit lords; null means undetermined calendar evidence. |
| `block.astrology.shadbala_evidence` | 1 | `public` | `read` | `ascendant`, `midheaven`, `jd_ut1`, `geographic_longitude`, `positions`, `rounded_boundary_disagreement`, `birth_epoch`, `solar_intervals`, `tropical_positions`, `motion_positions`, `calendar_lords` | Extend the partial solar Shadbala with explicit tropical positions, motion inputs and calendar lords; no invented total or calendar selection. |
| `block.astrology.yoga_qualification` | 1 | `public` | `read` | `positions`, `asc_sign`, `jupiter_combust`, `jupiter_benefic_contact` | Candidate explicit Gajakesari qualifiers and one reported Kemadruma exception tradition; no prediction. |
| `block.astrology.bala_calendar` | 1 | `public` | `read` | `condensed_ahargana`, `sunrise_weekday`, `birth_epoch`, `sunrise_bracket`, `next_sunrise_bracket` | Raman condensed Ahargana and explicit bracketed sunrise day partition; no inferred epoch or civil clock. |
| `block.astrology.bala_yuddha` | 1 | `public` | `read` | `positions` | Raman candidate planetary war transfer with exact longitude threshold, traditional fixed diameters and explicit prewar strengths. |
| `block.astrology.shadbala_kala` | 1 | `public` | `read` | `ascendant`, `midheaven`, `jd_ut1`, `geographic_longitude`, `positions`, `rounded_boundary_disagreement`, `birth_epoch`, `solar_intervals`, `tropical_positions`, `motion_positions`, `calendar_lords` | Compute candidate Kala subtotal only with all nine terms available; reuse explicit evidence and Yuddha; no qualified Shadbala total. |
| `block.astrology.neecha_bhanga` | 1 | `public` | `read` | `positions`, `asc_sign` | Report source-specific Phaladipika 7.26 and 7.29 structural cancellation conditions for debilitated classical planets. |
| `block.astrology.scene_frame` | 1 | `public` | `read` | `epoch`, `ayanamsa`, `positions` | Attach tropical and Lahiri signs and directed input-order major aspect pairs to identified objects at a supplied epoch. |
| `block.astrology.scene_houses` | 1 | `public` | `read` | `epoch`, `system`, `ayanamsa`, `ascendant`, `midheaven`, `cusps`, `positions` | Classify identified objects in equal or whole-sign houses in both zodiacs from supplied equal-house cusps. |
| `block.astrology.house_frame` | 1 | `public` | `read` | `ascendant`, `midheaven`, `cusps` | Build four chart axes and twelve ordered house sectors with widths, midpoints and angular, succedent or cadent classes from supplied cusps. |
| `block.astrology.domicile_positions` | 1 | `public` | `read` | `longitudes` | Classify snapshot longitudes by zodiac sign and classical domicile ruler, preserving input order and repeated positions. |
| `block.astrology.aspect_directions` | 1 | `public` | `read` | `profile` | List the exact directed zodiac angles of an aspect profile, with a single target for conjunction and opposition. |
| `block.astrology.western_figure` | 1 | `public` | `read` | `ascendant`, `midheaven`, `cusps`, `positions` | Build a western wheel from supplied angles, cusps and planet samples, with house membership and major aspects. |
| `block.astrology.western_natal_indicators` | 1 | `public` | `read` | `ascendant`, `midheaven`, `positions` | Calculate natal element and modality counts, minor and axis aspects and complete aspect patterns from a tropical snapshot. |
| `block.astrology.panchang_indices` | 1 | `public` | `read` | `elongation`, `nakshatra`, `yoga` | Classify elongation, sidereal lunar longitude and the solar-lunar sum into four panchang indices. |
| `block.astrology.sidereal_figure` | 1 | `public` | `read` | `ascendant`, `midheaven`, `ayanamsa`, `positions` | Build whole-sign sidereal positions, sixteen divisional sign maps and four lunar indices from supplied tropical angles and ayanamsa. |
| `block.astrology.panchang_targets` | 1 | `public` | `read` | — | List the lunar phases, bodies and directed targets for panchang boundary scans. |
| `block.astrology.panchang_boundaries` | 1 | `public` | `read` | `elongation`, `nakshatra`, `yoga` | Classify sampled lunar crossings into chronological panchang boundaries. |
| `block.astrology.zodiac_sectors` | 1 | `public` | `read` | `longitude` | Classify a full-precision zodiac longitude into sign, lunar mansion, quarter and Navamsa. |
| `block.astrology.uniform_cusps` | 1 | `public` | `read` | `system`, `ascendant` | Construct the twelve equal or whole-sign house cusps from a zodiac ascendant. |
| `block.astrology.interpretation_guide` | 1 | `public` | `read` | `entry`, `locale` | Read one localized SkyBridge interpretation handbook entry with its stable identifier and edition. |

[Commands](commands.md) · [Modules](modules.md) · [Templates](templates.md) · [Architecture](../architecture.md) · [Development plan](../development-plan.md)

Connected applications: an ordinary account approves the code shown by its own native client, reviews requested read scopes and may revoke the grant. Use only the primary HTTPS site. See [mobile API](../mobile-api.md).
