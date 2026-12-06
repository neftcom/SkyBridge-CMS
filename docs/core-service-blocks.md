# Optional core service blocks — development contract v2

A core service block is a trusted, optional technical library in the CMS distribution. It is not a page block, application module, vendor package, new CMS engine or a browser plugin. The existing core service registry remains the only service namespace. An application declares the service ID in its existing manifest `uses`; `requires=[]` still prohibits peer dependencies.

The deployed registry `system/core/service-blocks.json` contains known service contracts (format 2, ID, API and version, typed `operations`, explicit `dependencies`, plus the deployment-owned `selected` list). The executable code lives at the fixed path `system/core/service-blocks/<id>/service.php`. The loader accepts only registered IDs, requires a canonical readable file, and loads it on first use; no dynamic path, uploads, AI-selected PHP or remote downloads. A known contract may be absent from a thematic distribution or installed but not selected. Both unavailable and disabled blocks fail closed; unrelated CMS functionality does not load them. The existing module health file projection includes required block entries. This is not a sandbox or a signature verifier: code is trusted only as part of the existing verified CMS distribution.

First block: geometry 0.1.0 — angles, signed angles, circle projection and unit-sphere separation. No ephemeris, calendar, astrology, account, DB or presentation rule. Consumers use the declared angle and projection functions without duplicating numerical formulas.

The open CMS edition is a composition of the full common engine, not a feature-reduced core. Keep approved open technical blocks such as geometry, even when their first consumer is thematic. Exclude only specifically reviewed closed components and their private content; verify dependency closure. A physical zero-block installation is an independence test, not the intended open CMS inventory.

## Next stages (not implemented)

- `position`: coordinates, civil time, time zones, UTC/UT1/TT and location data contracts; geocoding is a separately authorized provider.
- `astronomy`: a common ephemeris interface, qualified provider and data pins, frames, stars/planets, observer geometry, horizon and event search. Third-party binaries/data follow the existing vendor and license rules.
- `maps`: geographic projections, vector layer geometry, antimeridian and polar handling; datasets and map licensing outside code.
- `visualization`: reusable declarative chart, timeline and SVG primitives, accessible legends and export; no domain decisions.

A site theme profile should select compatible core service blocks, application modules, settings and a template. Selection is a deployment operation: validate known IDs, versions, module service requirements and the whole candidate before atomic switch using the existing release/update machinery. A profile change must preserve private records, access grants, history and disabled-module data. No arbitrary code through settings, duplicate plugin installer, silent deletion or global activation by default. Disallow removal with active consumers or explicitly disable dependent functions as part of the reviewed transition. Separate installation/availability/activation, diagnostics and recovery remain future work; no hot-swap or admin UI is claimed by this first implementation. New thematic modules are created only with working functions, not empty manifests. Shared technical blocks can be transferred upstream independently; excluded specialized components and private content stay outside the open distribution.

## Composition and selection — second development stage

The catalogue now separates known, installed and selected technical blocks. `cms_core_service_block_state` reports ready, disabled, missing, invalid or dependency_unavailable; code presence is separately available. Existing module runtime gates (individual/batch), activation and diagnostics evaluate declared `uses` against this state. Unknown services are still rejected by the ordinary manifest validator. A disabled library is not loaded, including when its bytes are present.

The setup section of each registered theme's `template.json` is the canonical composition recipe: exact service API/version pins, required module versions, activation flags and initial settings/placements. It is not a second installer, a site identity or a module state registry. `php system/cli/composition-profile.php list` and `review base-minimal` / `review PROFILE` inspect the source candidate. `review PROFILE --installed` additionally reads existing requested module state; active/unknown consumers block removing required blocks. A plan returns the candidate catalogue, not a live write. The ordinary signed release/update workflow must apply the verified composition while the site is offline; no web/AI code selection or automatic module disabling. Existing installed data and the current site selection are unchanged. Full offline apply/rollback, profile-aware packaging, admin UI, explicit state management and release qualification are still open. Source candidates do not prove availability of runtime provider data, public activation, licensing or actual theme rendering.



## Thematic blocks extend the core API — development decision

Three layers: universal CMS core; optional thematic service blocks; autonomous application modules. Profiles select the composition and theme, not a fourth runtime. Blocks register typed versioned operations as `block.<id>.<operation>` in the existing core API catalogue. The core dispatcher executes scalar, batch and read graph calls, rejects disabled/absent providers, and validates arguments/results. A consumer module must declare both its block in `uses` and its operation/version in `api_operations`; cross-module calls remain forbidden. `api.php` is a fixed, deployment-owned adapter returning exactly the declared closures, not a path or callable supplied by a request. First implemented operations: `block.geometry.normalize`, `.separation`, `.circle_points`. Initially only pure read operations with no database, network, actor, AI or browser authorization grant are supported. Existing low-level numerical functions are retained as an in-process technical interface until their consumers can be moved to suitable batch operations; no duplicate formula. Block-to-block dependencies are explicitly declared, versioned and cycle-checked through core; see the dependency contract below. Access-scoped/write block operations require a separate reviewed core contract. Position and astronomy extraction, signed profile-aware installation and admin UI remain open.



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
