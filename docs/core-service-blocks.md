# Optional core service blocks

The common CMS catalogue contains four selectable technical libraries. The core owns registration, dependency validation, site selection, versioned dispatch, rights and data admission. A technical block is not a user-facing module and owns no account, business records, network connection or UI. A theme selects existing compatible blocks through setup. A module declares its direct requirements in `uses`, `core_blocks` and `api_operations`. Every technical block follows the same registration, dependency and selection contract. Adding a block changes the deployment declaration and the block's own files, not the executable core.

Each installed block owns its contract in its package manifest. The core retains the [bundled baseline](../system/core/service-blocks.json). The [unified API reference](core-api-reference.md) indexes the installed operations, inputs and results.

## Catalogue and ownership

| Block | API | Version | Purpose |
|---|---:|---|---|
| Geometry | 1 | 0.1.13 | Pure spatial and numerical primitives: vectors, matrices, affine transforms, angles, intersections, topology, mesh camera and disc overlap. |
| Position | 1 | 0.1.32 | Civil time, geographic coordinates, ellipsoid and reference frames, geodesics, projections, prepared maps, regional terrain, profiles, horizon and ray checks. |
| Astronomy | 1 | 0.1.27 | Physical celestial coordinates, observer tracks, celestial events, angular loci, visibility, sampled solar/lunar shadows and terrain illumination. |
| Astrology | 1 | 0.1.23 | Pure traditional astrological classifications, periods, relationships, dignity, strength, Ashtakavarga, yoga conditions and aspects; not physical ephemeris or predictions. |

The libraries accept typed values and return typed data, not HTML. Geometry is independent; Position uses Geometry; Astronomy and Astrology each use Geometry and Position. Astrology consumes explicit astronomical values supplied by the caller; it does not depend on the Astronomy provider. The neutral theme can operate without any of them.

## Composition and selection

Deployment selection and site selection must both admit the requested block and its transitive dependencies. The release manifest specifies trusted physical members. Missing code, unavailable data, incompatible API, disabled selection or an undeclared dependency fails closed. Versions use three numeric components; exact operation versions are independent of library versions. The module manifest declares minimum library versions; a theme setup declares exact library versions. All dependency calls go through the core dispatcher, without peer module access.

### Installing an independently shipped block

Place the signed package under `system/core/service-blocks/<id>/`. The package owns this directory. Its `block.json` supplies the contract and lists every additional source and asset. For example, a block that offers one operation ships these three members.

| Member | Contents |
| --- | --- |
| `block.json` | Identity, release, operation schema and dependencies |
| `service.php` | Block implementation |
| `api.php` | Handler map indexed by operation name |

```json
{
  "format": 1,
  "id": "sample-block",
  "api": 1,
  "version": "1.0.0",
  "dependencies": {},
  "operations": {
    "value": {
      "version": 1, "description": "Return a sample value.",
      "fields": {}, "required": [], "result": {"value": "integer"}
    }
  }
}
```

A module lists `sample-block` in `uses`, pins its API and minimum release in `core_blocks`, and declares `block.sample-block.value` in `api_operations`. The site administrator or template selects the block and its dependencies before activating the module. Discovery preserves the site's existing selection.

The distribution catalogue supplies baseline contracts for bundled blocks, including compact distributions where their code is absent. A packaged release can also update a bundled block. At the baseline version its contract must match exactly. A higher release supplies its own contract and retains the deployment selection of the bundled block. Independent installation and update leave the catalogue untouched. The signed reviewer checks the package identity, version, member inventory, dependency closure and operation schemas.

## Typed operations and dependencies

Use `cms_core_api_call('block.<id>.<operation>', $input, $context, $version)` or the supported typed batch/graph APIs. No generic HTTP, AI, scheduler or account access follows from registration. Only explicitly marked calculation operations are eligible for the common calculation service. Decimal strings preserve precision, units and conventions. A root pure block dispatch and its nested dependency reads share one transaction-local admission memo: the site selection is read once and the validated dependency readiness is reused only for that dispatch. The memo is discarded on exit, including errors; separate dispatches and direct installation/health checks re-read current state. Operation pins, input/result validation, and actor boundaries are unchanged. Unsupported or uncertain evidence must not be presented as a verified result.

### geometry

Direct dependencies: none.

| Operation | Version | Description |
|---|---:|---|
| `normalize` | 1 | Normalize an angle in degrees to the unsigned and signed circle conventions. |
| `separation` | 1 | Compute angular separation on a unit sphere, in degrees, in one coordinate frame. |
| `circle_points` | 1 | Project multiple circle positions into screen coordinates in a single read. |
| `normalize_exact` | 1 | Normalize finite binary64 angles without display rounding. |
| `circular_partition` | 1 | Validate one ordered winding of half-open circular sectors and locate multiple angles, preserving caller order. |
| `vector_metrics` | 1 | Compute two- or three-dimensional vector sums, differences, products, norms, distance, projection and angle. |
| `matrix_product` | 1 | Multiply two small square row-major matrices, using column-vector convention. |
| `affine_transform` | 1 | Apply or invert a two- or three-dimensional affine transform to a bounded list of points. |
| `spherical_to_cartesian` | 1 | Convert abstract spherical longitude, latitude and radius to a right-handed Cartesian vector. |
| `cartesian_to_spherical` | 1 | Convert a three-dimensional Cartesian vector to spherical radius and angles, withholding undefined angles. |
| `line_line_2d` | 1 | Classify intersection of two infinite two-dimensional lines and report signed distances along their unit directions. |
| `line_plane` | 1 | Classify intersection of an infinite three-dimensional line and plane, with signed distance along the unit line direction. |
| `plane_plane` | 1 | Classify two infinite planes and return a point and unit direction for a well-conditioned intersection line. |
| `line_sphere` | 1 | Classify an infinite line and abstract sphere, with ordered intersections and signed distances; withhold near-tangent solutions. |
| `plane_sphere` | 1 | Classify an infinite plane and abstract sphere, returning a circle or tangent point when well-conditioned. |
| `polygon_topology` | 1 | Validate bounded planar shell and holes and classify points with a scale-relative boundary band. |
| `polygon_clip_slab` | 1 | Clip a bounded simple planar polygon with holes to a vertical slab, preserving disconnected components. |
| `spherical_polygon_topology` | 1 | Validate minor-great-circle polygons in a selected hemisphere and classify spherical vectors with boundary distances. |
| `line_ellipsoid` | 1 | Intersect an infinite line with an origin-centred axis-aligned abstract ellipsoid; signed distances and conditioning states. |
| `sphere_tangent_cones` | 1 | Common tangent cones of two finite spheres and forward target-sphere relation; explicit apex and contact conditioning. |
| `sampled_extrema` | 1 | Classify interior minima and maxima of ordered finite samples, including equal-valued runs; no interpolation. |
| `tangent_cone_contours` | 1 | Sample forward finite-sphere tangent-cone generators against an axis-aligned ellipsoid; explicit missing rays and branches. |
| `tangent_cone_contours_refined` | 1 | Refine observed state/branch changes between adjacent cyclic generator samples, with explicit angular brackets and bounded work. |
| `disc_overlap` | 1 | Planar circle overlap area and covered fractions with stable segment calculation and bounded radius conditioning. |
| `mesh_camera` | 1 | Project an oriented Cartesian triangle mesh through an orthographic camera with explicit yaw/elevation, calculating directional face illumination on original geometry. |
| `polar_points` | 1 | Convert bounded angle/radius pairs into display coordinates using the common circle geometry convention. |
### position

Direct dependencies: `geometry` API 1, minimum 0.1.9; `normalize_exact` v1, `spherical_to_cartesian` v1, `cartesian_to_spherical` v1, `affine_transform` v1, `polygon_topology` v1, `polygon_clip_slab` v1, `spherical_polygon_topology` v1, `line_ellipsoid` v1, `tangent_cone_contours` v1, `tangent_cone_contours_refined` v1.

| Operation | Version | Description |
|---|---:|---|
| `instant` | 1 | Resolve an explicit civil instant and coordinates. |
| `coordinate` | 1 | Validate one geographic coordinate. |
| `civil_day` | 1 | Resolve the UTC interval of a civil date. |
| `utc` | 1 | Validate a canonical UTC label and resolve epoch seconds. |
| `zone` | 1 | Validate an IANA civil time zone. |
| `local` | 1 | Convert a canonical UTC label to local civil fields with historical offset seconds. |
| `coordinate_exact` | 1 | Validate a terrestrial latitude or longitude with the existing decimal8 or lossless binary64 encoding; return exact decimal transport. |
| `ellipsoid` | 1 | Return explicit terrestrial reference ellipsoid parameters; not a datum conversion. |
| `geodetic_to_ecef` | 1 | Convert geodetic degrees and ellipsoidal height in metres to same-frame ECEF XYZ. |
| `ecef_to_geodetic` | 1 | Convert same-frame ECEF XYZ in metres to geodetic degrees and ellipsoidal height; polar longitude is undefined. |
| `ecef_to_geocentric` | 1 | Convert ECEF XYZ to geocentric angles in degrees and radial distance in metres. |
| `geocentric_to_ecef` | 1 | Convert geocentric degrees and radial distance in metres to same-frame ECEF XYZ. |
| `local_frame` | 1 | Transform a same-frame ECEF point and local east-north-up coordinates, in metres. |
| `local_frame_points` | 1 | Transform up to 512 same-frame ECEF or local ENU points with one geographic origin, in metres, preserving order. |
| `geodesic_inverse` | 2 | Solve shortest ellipsoidal distance and forward endpoint azimuths, with explicit ambiguity and bounded nonconvergence. |
| `geodesic_direct` | 1 | Compute destination and forward arrival azimuth from geodetic degrees, azimuth and metres. |
| `project` | 2 | Project WGS84 geographic degrees to Mercator, UTM or UPS named CRS in metres. |
| `unproject` | 2 | Invert supported Mercator, UTM or UPS coordinates; longitude is null at the UPS pole. |
| `standard_grid` | 1 | Select the WGS84 UTM or UPS grid, including Norway and Svalbard exceptions. |
| `split_antimeridian` | 1 | Cut a sampled geographic polyline at the antimeridian with explicit seam-side vertices and linear interpolation. |
| `helmert` | 1 | Apply explicit epoch-adjusted small-angle Helmert parameters to bounded same-epoch ECEF points. |
| `propagate_ecef` | 1 | Propagate same-frame ECEF positions with supplied constant velocities and decimal-year epochs. |
| `geoid_heights` | 1 | Sample explicit geoid tiles and optionally convert ellipsoidal and orthometric heights. |
| `geographic_bounds` | 1 | Find latitude extent and minimal circular longitude interval for sample points. |
| `split_geodesic_antimeridian` | 1 | Cut unique shortest ellipsoid geodesic edges at the antimeridian by bounded numerical root solving. |
| `polygon_metrics` | 1 | Calculate ellipsoid geodesic ring perimeters and algebraic signed areas, without a polygon topology claim. |
| `reference_catalog` | 1 | Describe the finite reviewed terrestrial CRS, operation and external geoid metadata catalogue. |
| `registered_frame_transform` | 1 | Apply an explicit pinned EPSG frame transformation to bounded same-epoch ECEF coordinates. |
| `polygon_topology` | 1 | Validate a regional geographic linear-edge polygon and classify points in its unwrapped longitude chart. |
| `split_polygon_antimeridian` | 1 | Clip a regional geographic linear-edge polygon with holes into seam-separated polygon components. |
| `great_circle_polygon_topology` | 1 | Validate geographic spherical polygons in a selected hemisphere, including pole and seam cases. |
| `geodesic_polygon_preview` | 1 | Sample unique ellipsoid geodesic ring edges and classify their approximate spherical contour. |
| `local_vectors` | 1 | Rotate free vectors between ECEF and local ENU using one geographic basis, without origin translation. |
| `time_scales` | 1 | Convert an ordinary post-1971 UTC label to split MJD UTC/TAI/TT/UT1 with supplied epoch-matched offsets. |
| `ellipsoid_line` | 1 | Intersect a terrestrial reference ellipsoid with an ECEF line; geodetic surface coordinates and signed distances in metres. |
| `tangent_cone_contours` | 1 | Map sampled finite-sphere tangent cone intersections to terrestrial geodetic coordinates; preserve gaps and polar longitude. |
| `tangent_cone_contours_refined` | 1 | Refine sampled terrestrial cone boundaries and supply separate seam-split display polylines without inferring a region. |
| `terrain_heights` | 1 | Sample prepared WGS84 terrain point grids using the common geoid interpolation kernel; retain explicit vertical reference and no-data. |
| `terrain_horizon` | 1 | Sample radial terrain elevation angles using a prepared WGS84 ellipsoidal height grid and shared geodesic/ECEF/ENU kernels; not a continuous horizon certificate. |
| `terrain_normalize` | 1 | Normalize reviewed orthometric WGS84 terrain point samples with a matching geoid grid and explicit tide reference; retain missing nodes and provenance. |
| `terrain_mosaic` | 1 | Join aligned regional WGS84 ellipsoidal point grids, optionally in an explicit bounded nonpolar window; no resampling, null gaps retained, contradictory overlaps rejected. |
| `terrain_region_plan` | 1 | Plan bounded overlapping regional terrain windows on one aligned lattice using only source footprints; distinguish geometric footprint coverage from available elevation values. |
| `terrain_region_mesh` | 1 | Combine selected aligned regional DEM windows in one WGS84 ENU frame, validating shared nodes and using bounded conservative display detail without bridging missing fine nodes. |
| `terrain_section` | 1 | Sample the prepared terrain along a unique shortest WGS84 geodesic between two endpoints, retaining distance, height reference and missing samples. |
| `terrain_mesh` | 1 | Return bounded geographic terrain vertices and consistently oriented triangular faces, excluding every cell with missing corner heights. |
| `terrain_route_section` | 1 | Sample a piecewise shortest WGS84 geodesic route at a bounded maximum spacing, retaining waypoints, cumulative chainage, height reference and no-data. |
| `terrain_contours` | 1 | Intersect the same regional sampled terrain mesh with explicit height levels; omit missing cells and report plateau faces. |
| `web_map_tiles` | 1 | Select a bounded XYZ Web Mercator tile window for an explicit WGS84 rectangle, including a longitude seam crossing. |
| `terrain_cross_sections` | 1 | Sample signed left/right terrain sections at regular chainage along a piecewise WGS84 geodesic route; use outgoing tangent at exact interior waypoints. |
| `terrain_local_mesh` | 1 | Transform valid regional terrain faces to a caller-defined WGS84 east/north/up frame, compacting unused vertices without inventing missing heights. |
| `web_map_project_points` | 1 | Project geographic points into the same whole-tile XYZ window as web_map_tiles; preserve order and report points outside the visible window or projection domain. |
| `terrain_region_route_section` | 1 | Sample the piecewise WGS84 route on aligned regional terrain windows with exact seam checks, per-sample source window identities and gap-aware statistics. |
| `terrain_region_cross_sections` | 1 | Sample perpendicular geodesic sections across aligned regional terrain windows with exact seam checks, per-sample source windows and gap-aware statistics. |
| `terrain_region_view_mesh` | 1 | Select globally aligned display detail within an explicit regional fine-cell viewport, under the same face budget and all-window seam checks; retain whole edge patches and distinguish viewport from regional coverage. |
| `terrain_local_points` | 1 | Project bounded known ellipsoidal terrain samples into the same local ENU frame as terrain meshes, preserving input order and explicitly reporting points beyond the 500 km local range with an empty vector. |
| `terrain_region_surface_metrics` | 1 | Compute native bilinear cell-centre height gradients, slope and downhill aspect using the WGS84 ellipsoidal local metric; preserve missing cells and exact regional source indices. |
| `terrain_region_horizon` | 1 | Sample WGS84 radial horizon across validated aligned regional windows; preserve exact source window indices, gaps and sampled angle comparisons. |
| `terrain_region_ray_checks` | 1 | Compare a bounded batch of directional altitudes against sampled WGS84 regional rays; distinguish observed obstruction, sampled clearance, contact and unknown coverage. |
| `relief_overview` | 1 | Describe the local global land elevation grid for geographic display. |
### astronomy

Direct dependencies: `geometry` API 1, minimum 0.1.10; `normalize_exact` v1, `plane_sphere` v1, `affine_transform` v1, `spherical_to_cartesian` v1, `cartesian_to_spherical` v1, `vector_metrics` v1, `plane_plane` v1, `line_sphere` v1, `matrix_product` v1, `sphere_tangent_cones` v1, `sampled_extrema` v1, `disc_overlap` v1; `position` API 1, minimum 0.1.29; `coordinate_exact` v1, `ellipsoid` v1, `geodetic_to_ecef` v1, `ecef_to_geodetic` v1, `ecef_to_geocentric` v1, `split_antimeridian` v1, `local_vectors` v1, `geodesic_inverse` v2, `ellipsoid_line` v1, `tangent_cone_contours` v1, `tangent_cone_contours_refined` v1, `terrain_horizon` v1, `terrain_region_horizon` v1, `terrain_region_surface_metrics` v1, `terrain_region_ray_checks` v1.

| Operation | Version | Description |
|---|---:|---|
| `identity` | 1 | Read the verified candidate ephemeris identity. |
| `ephemeris_sample` | 1 | Raw tropical ephemeris and house geometry at a UTC instant. |
| `angular_sample` | 1 | Raw tropical positions and ayanamsa delta for selected bodies. |
| `solar_altitude` | 1 | Geometric topocentric solar centre altitude at sea level. |
| `solar_window` | 1 | Search sampled geometric solar altitude threshold crossings in a bounded UTC interval. |
| `angular_window` | 1 | Search sampled crossings of a declared celestial longitude phase in a bounded UTC interval. |
| `equatorial_sample` | 1 | Pinned apparent geocentric equatorial positions and UT1-based Greenwich apparent sidereal time. |
| `angular_loci` | 2 | Sample fixed-instant geographic horizon and meridian loci of an explicit apparent equatorial direction. |
| `astrocartography` | 2 | Sample physical angular loci for selected pinned ephemeris bodies at a UTC instant. |
| `local_directions` | 1 | Compute local geometric altitude, azimuth and ENU direction for explicit apparent equatorial directions. |
| `observer_directions` | 1 | Compute local sky directions from one pinned equatorial ephemeris sample and a WGS84 observer. |
| `angular_intersections` | 1 | Find discrete intersections of two selected physical angular constraints on the same geographic model. |
| `body_line_intersections` | 1 | Find bounded pairs of physical angular-line intersections using one pinned ephemeris sample. |
| `angular_locus_distances` | 1 | Estimate WGS84 distances to latitude-clipped angular loci from physical vertices and a bounded sampling gap. |
| `earth_orientation` | 1 | Report the pinned ephemeris time, sidereal, precession and nutation model at a UTC instant. |
| `celestial_transform` | 1 | Rotate unit directions between explicit ICRS, Galactic, mean/true equatorial/ecliptic and Earth-rotating axes. |
| `local_to_equatorial` | 1 | Invert local geometric altitude/azimuth and finite-distance parallax using the shared ENU basis. |
| `visibility_sample` | 1 | Apply explicit altitude, twilight and solar-separation filters to one pinned body/observer sample. |
| `visibility_window` | 1 | Search bounded sampled changes of geometric visibility for multiple bodies at one observer. |
| `body_pair_sample` | 1 | Compute pinned apparent spherical disc geometry, angular separation and explicit pair conditions. |
| `body_pair_window` | 1 | Search sampled angular proximity, disc-overlap or disc-containment intervals for selected body pairs. |
| `solar_shadow_axis_sample` | 1 | Instantaneous apparent Sun-Moon centre-line preview on WGS84; not eclipse circumstances. |
| `lunar_shadow_sample` | 1 | Sample instantaneous apparent spherical Earth shadow geometry at the Moon; preliminary model, not an eclipse prediction. |
| `lunar_shadow_window` | 1 | Bounded sampled lunar shadow candidate contacts and reconstructed phase spans in the spherical Earth model. |
| `body_pair_extrema` | 1 | Refine detected interior sampled minima of apparent angular separations or limb gaps; heuristic coverage, not a certified event search. |
| `body_pair_contact_window` | 1 | Combine sampled apparent-disc minima and observed contact transitions, sharing the bounded physical sample cache across every requested pair. |
| `solar_period` | 1 | Find adjacent sampled solar threshold crossings bracketing an anchor UTC instant, with explicit ambiguity and missing-boundary states. |
| `solar_shadow_contours` | 1 | Preview common-epoch apparent solar shadow boundary samples on WGS84; not complete eclipse visibility regions. |
| `solar_shadow_contours_refined` | 1 | Preview refined apparent solar shadow boundary samples and geographic display paths on WGS84. |
| `solar_local_sample` | 1 | Sample topocentric spherical Sun-Moon disc relations and separate geometric horizon predicates at an observer. |
| `solar_local_window` | 1 | Find sampled candidate C1-C4 contacts and separate solar horizon/phase intervals with one shared physical cache. |
| `solar_local_obscuration` | 1 | Local geometric solar disc sample with planar angular whole-disc obscuration and separate diameter measures. |
| `terrain_visibility_sample` | 1 | Compare topocentric geometric directions with a Position-derived sampled terrain horizon for the same observer; no continuous visibility claim. |
| `terrain_solar_window` | 1 | Sample appearances and disappearances of the topocentric geometric solar centre against the Position terrain profile; preserve unknown samples and separate from conventional sunrise. |
| `observer_track` | 1 | Sample ordered local observer directions for selected physical bodies over one bounded UTC interval with one prepared observer and one verified ephemeris. |
| `terrain_region_visibility_sample` | 1 | Compare geometric directions with a Position-derived regional sampled horizon for the same observer; preserve missing rays. |
| `terrain_region_solar_window` | 1 | Find sampled solar-centre appearances and disappearances using validated regional terrain; preserve unknown brackets. |
| `terrain_region_solar_incidence` | 1 | Compute topocentric solar-centre incidence on native WGS84 terrain cell slopes at one UTC epoch, without claiming terrain shadow or irradiance. |
| `terrain_region_solar_shadows` | 1 | Sample solar-centre terrain shadow candidates at native WGS84 cell centres, preserving gap uncertainty and known obstruction; not a continuous shadow or irradiance model. |
| `terrain_region_solar_duration` | 1 | Estimate midpoint-bin direct solar illumination duration and temporal shadow states on native regional WGS84 cells. Unknown bins remain separate; not continuous exposure, physical bounds or irradiance. |
| `celestial_observer_vectors` | 1 | Project identified celestial directions at one UTC epoch into Earth-rotating and observer ENU unit vectors with the original transform receipt. |
| `sky_overview` | 1 | Return dated geocentric body directions in the Earth-rotating equatorial frame before an observer is known. |
| `ecliptic_bases` | 1 | Project the reference and offset ecliptic axes into Earth-fixed and local ENU frames at one epoch. |

### astrology

Direct dependencies: Geometry `normalize_exact` v1 and `circular_partition` v1, and Position `coordinate_exact` v1.
These are bounded traditional methods on supplied values; the shared dispatcher validates types, versions and dependency availability. The block owns the fixed Kuta data asset, not chart archives or account access.

| Operation | Version | Description |
|---|---:|---|
| `divisions` | 1 | List the candidate Parashari sign-map divisions. |
| `longitude_units` | 1 | Convert a canonical longitude to exact ten-decimal integer units. |
| `varga_sign` | 1 | Classify a canonical longitude by the selected Parashari sign map. |
| `varga_table` | 1 | Classify multiple canonical longitudes in all supported Parashari divisions. |
| `vimshottari` | 1 | Calculate traditional Vimshottari periods from a canonical lunar longitude and birth epoch. |
| `yogini` | 1 | Calculate traditional Yogini periods; withhold them when the snapshot nakshatra disagrees. |
| `classical_rules` | 1 | Return bounded classical sign rulership, distance, relation and dignity tables under the current sign-level convention. |
| `compound_relation` | 1 | Directional natural, temporary and combined five-class relation for distinct classical planets. |
| `varga_dignities` | 1 | Classify up to sixteen divisional signs for one classical planet using seven natal signs and the existing sign-only Moolatrikona convention. |
| `mutual_domicile` | 1 | Find unique reciprocal classical sign rulership pairs in caller order, without interpretation. |
| `bala_position` | 1 | Classical Uchcha, directional Dig and fixed Naisargika Bala, exact decimal transport. |
| `bala_saptavarga` | 1 | Saptavargaja strength in the current seven-division D1 relationship convention. |
| `sphuta_drishti` | 1 | Directional Raman-style candidate aspect grade in virupas. |
| `bala_nathonatha` | 1 | Mean-solar Nathonatha component using UT1 and east-positive longitude. |
| `bala_paksha` | 1 | Paksha component under the existing explicit negative-body convention. |
| `cheshta_kendra` | 1 | Cheshta Kendra component from explicit mean, true and sighrochcha longitudes. |
| `bala_tribhaga` | 1 | Candidate third-of-day/night strength from a supplied actual half-open solar interval in integer UTC seconds. |
| `shadbala_partial` | 1 | Compute the existing partial seven-planet Shadbala from minimal validated sidereal natal facts, without claiming a complete total. |
| `ashtakavarga_raw` | 1 | Compute the existing seven Bhinna, eight-contributor Prastara and raw Sarva Ashtakavarga tables from classical signs and ascendant. |
| `ashtakavarga_reduce_row` | 1 | Apply the explicit worksheet Trikona, Ekadhipatya and Pinda convention to one supplied twelve-sign Bhinna row and seven classical positions. |
| `ashtakavarga_reductions` | 1 | Compute separately reduced Bhinna rows and weighted Pindas for the existing raw Ashtakavarga convention, retaining each intermediate row. |
| `yoga_conditions` | 1 | Evaluate the existing seventeen structural whole-sign yoga predicates for seven classical positions; not cancellation, interpretation or complete yoga qualification. |
| `graha_drishti` | 1 | Compute thirteen directed whole-sign full aspect rows for the seven classical planets; no nodes, longitude-weighted grades or Western aspect orbs. |
| `ashtakuta` | 1 | Compute both directions of the existing eight-factor candidate lunar compatibility method, withholding scores on a rounded boundary disagreement. |
| `longitude_aspect_pairs` | 1 | Apply one reviewed longitude orb profile to up to one hundred pairs, returning matching input indices, exact legacy decimal results and relative-motion phase. |
| `bala_tribhaga_bracketed` | 1 | Tribhaga strength from explicitly supplied solar boundary brackets; withhold scores for ambiguous membership or thirds. |
| `shadbala_solar` | 1 | Extend the partial Shadbala with Tribhaga only for an unambiguous supplied bracketed solar interval; keep missing terms explicit. |
| `bala_ayana` | 1 | Classical BPHS 27.15-18 tropical khanda Ayana strength, not measured declination. |
| `bala_kala_lords` | 1 | Assign BPHS 27.13 temporal weights to explicit lords; null means undetermined calendar evidence. |
| `shadbala_evidence` | 1 | Extend the partial solar Shadbala with explicit tropical positions, motion inputs and calendar lords; no invented total or calendar selection. |
| `yoga_qualification` | 1 | Candidate explicit Gajakesari qualifiers and one reported Kemadruma exception tradition; no prediction. |
| `bala_calendar` | 1 | Raman condensed Ahargana and explicit bracketed sunrise day partition; no inferred epoch or civil clock. |
| `bala_yuddha` | 1 | Raman candidate planetary war transfer with exact longitude threshold, traditional fixed diameters and explicit prewar strengths. |
| `shadbala_kala` | 1 | Compute candidate Kala subtotal only with all nine terms available; reuse explicit evidence and Yuddha; no qualified Shadbala total. |
| `neecha_bhanga` | 1 | Report source-specific Phaladipika 7.26 and 7.29 structural cancellation conditions for debilitated classical planets. |
| `scene_frame` | 1 | Attach tropical and Lahiri signs and directed input-order major aspect pairs to identified objects at a supplied epoch. |
| `scene_houses` | 1 | Classify identified objects in equal or whole-sign houses in both zodiacs from supplied equal-house cusps. |
| `house_frame` | 1 | Build four chart axes and twelve ordered house sectors with widths, midpoints and angular, succedent or cadent classes from supplied cusps. |
| `domicile_positions` | 1 | Classify snapshot longitudes by zodiac sign and classical domicile ruler, preserving input order and repeated positions. |
| `aspect_directions` | 1 | List the exact directed zodiac angles of an aspect profile, with a single target for conjunction and opposition. |
| `western_figure` | 1 | Build a western wheel from supplied angles, cusps and planet samples, with house membership and major aspects. |
| `western_natal_indicators` | 1 | Calculate natal element and modality counts, minor and axis aspects and complete aspect patterns from a tropical snapshot. |
| `panchang_indices` | 1 | Classify elongation, sidereal lunar longitude and the solar-lunar sum into four panchang indices. |
| `panchang_targets` | 1 | List the lunar phases, bodies and directed targets for panchang boundary scans. |
| `panchang_boundaries` | 1 | Classify sampled lunar crossings into chronological panchang boundaries. |
| `zodiac_sectors` | 1 | Classify a full-precision zodiac longitude into sign, lunar mansion, quarter and Navamsa. |
| `uniform_cusps` | 1 | Construct the twelve equal or whole-sign house cusps from a zodiac ascendant. |
| `interpretation_guide` | 1 | Read one localized SkyBridge interpretation handbook entry with its stable identifier and edition. |
| `sidereal_figure` | 1 | Build whole-sign sidereal positions, sixteen divisional sign maps and four lunar indices from supplied tropical angles and ayanamsa. |

## Deployment-owned data assets

Astronomy ephemeris data, terrain grids, map tiles and geoid inputs are separately reviewed and versioned. The source catalogue and provider pins are not the data themselves. Validate hashes, reference frame, units, coverage and permitted use. Unknown terrain cells, unreviewed sources and absent providers remain explicitly unavailable. No default external source, data upload or implicit credential grant.

## Shared thematic service contract and ownership

Reuse existing blocks for common calculations. A new technical block declares its
API, version, pure operations, exact dependency pins, source files and fixed data
assets in its own package manifest. The deployment declares which blocks are present;
the site selects compatible blocks through the existing composition mechanism.
No block is mandatory for the neutral core. A block never depends on a particular
application module or theme. Application-specific workflows, personal records,
access policy and presentation remain in autonomous modules and templates.
Extend the common mechanism only through general contracts applicable to all
blocks, not special-case branches for one subject. See [Veda](veda-integration.md)
for one composition.
