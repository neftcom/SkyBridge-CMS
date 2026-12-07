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

[Commands](commands.md) · [Modules](modules.md) · [Templates](templates.md) · [Architecture](../architecture.md) · [Development plan](../development-plan.md)

Connected applications: an ordinary account approves the code shown by its own native client, reviews requested read scopes and may revoke the grant. Use only the primary HTTPS site. See [mobile API](../mobile-api.md).
