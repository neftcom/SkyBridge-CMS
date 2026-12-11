# Veda: thematic site composition

Veda is a selectable open CMS composition. It uses the common core, four independently selectable technical blocks (Geometry, Position, Astronomy and Astrology), the observer, four independent astrology methods, supporting applications and the Veda theme. Astrology owns reusable traditional computational methods; it does not depend on Veda or any application module. Each application has its own manifest, settings, locales and authorized surfaces. The core remains subject-neutral.

## Module and theme requirements

| Component | Role |
|---|---|
| [veda](../modules/veda/module.json) | Public observation workspace, renderer adapters, synchronized selection and time. Reviewed terrain preview requires the owner. No separate storage or numerical engine. |
| [astro-calculations](../modules/astro-calculations/module.json) | Chart calculations, private saved charts, typed interpretation facts and comparison. |
| [astro-calendar](../modules/astro-calendar/module.json) | Local civil-time rendering of typed lunar boundaries, Panchang and lunar months. |
| [astro-interpretation](../modules/astro-interpretation/module.json) | Versioned traditional rules, explicit approval, evaluation and authorized AI explanation. |
| [astro-horary](../modules/astro-horary/module.json) | Western horary wheel, topic permissions, significators and their aspects. |
| [astro-natal](../modules/astro-natal/module.json) | Western natal wheel, aspect patterns and private chart comparisons. |
| [astro-prashna](../modules/astro-prashna/module.json) | Prashna D1 and D9 charts and lunar calendar boundaries for the question. |
| [astro-jyotish](../modules/astro-jyotish/module.json) | Natal divisional charts, periods, planetary strength and Ashtakavarga. |
| [veda theme](../templates/veda/template.json) | Localized appearance and reviewed setup, including Library and Astrology placements. |

The module manager installs and enables the components through normal CMS contracts. The theme setup requires Geometry 0.1.13, Position 0.1.32, Astronomy 0.1.27 and Astrology 0.1.23, API 1. Its module list is:

| Module | Minimum version | Recipe activation |
|---|---|---|
| `text-library` | 0.1.0-dev.16 | yes |
| `astro-calculations` | 0.1.0-dev.49 | yes |
| `astro-calendar` | 0.1.0-dev.6 | yes |
| `astro-prashna` | 0.1.0-dev.6 | yes |
| `astro-jyotish` | 0.1.0-dev.6 | yes |
| `astro-natal` | 0.1.0-dev.10 | yes |
| `astro-horary` | 0.1.0-dev.12 | yes |
| `astro-interpretation` | 0.1.0-dev.10 | yes |
| `sitemap` | 0.2.0-dev.11 | yes |
| `feeds` | 0.2.0-dev.6 | yes |
| `news-digest` | 0.1.0-dev.9 | yes |
| `contact-inbox` | 0.1.0-dev.7 | yes |
| `telegram` | 0.2.0-dev.5 | yes |
| `max` | 0.2.0-dev.3 | yes |
| `veda` | 0.1.0-dev.52 | yes |

A neutral installation needs none of the Veda modules. The theme is selected explicitly. The recipe declares the six public-facing placements listed below. The private archive placement defaults to `candidate_mode: off`. Calculation grants are separate from module activation. No personal site records or provider credentials are included in the recipe.

## Output blocks

| Surface | Output | Data and access |
|---|---|---|
| Main astrology observer workspace (`/?veda_tool=astrology`; legacy `visualizer` and `astronomy` aliases) | Shared observer form with automatic device geolocation over HTTPS, manual fallback, UTC interval and physical sky. No redirect to administration. | A fresh Veda setup grants guests `module.veda.view_3d`, `module.veda.calculate_sky` and `module.veda.calculate_astrology`. Administrators can change these grants. The sky opens before geolocation resolves and supports a manual observer position. |
| Observer workspace | Earth-fixed globe, local sky, reference equator/ecliptic/longitude, time cursor and linked selection. | Shared `block.astronomy.observer_track` v1; optional verified renderer assets. |
| Timeline | Altitude chart and body/altitude/azimuth/distance table; 2D fallback. | Same observer track, no renderer-side recalculation. |
| Terrain preview | Automatic selection of a reviewed ellipsoidal DTM and, when actual coverage improves, compatible neighbouring aligned windows; height offset, radial section and display shadows. | Owner HTTPS preview only; exact approved sources, catalogue and coverage/region receipt. Missing WGS84 stations are retained for operator planning, never fabricated. |
| Ground viewport | Pan, zoom and reset the native terrain lattice with automatic bounded display stride. | Same full physical region and observer; current-plan binding, existing Position viewport mesh and shared navigation controls. Camera movement can request another viewport of an admitted local source. |
| DEM acquisition and preparation | Route missing stations to reviewed GeoTIFF windows; stage exact source bytes, prepare bounded point grids and normalize orthometric heights. | Operator CLI, explicit review and plan digests, shared transport and storage; optional offline GDAL/rasterio/PROJ. Position owns numerical normalization; no automatic installation or display grant. |
| Daylight | Sampled solar-centre appearances/disappearances and estimated direct visibility duration over the selected UTC interval. | Existing Astronomy single or regional terrain solar window; unknown gaps make duration undetermined. Mesh shading is illustrative, not a continuous shadow-boundary certificate. |
| Solar section | Height profile with colored solar visibility samples, obstacle angle, angular clearance, obstruction distance and adjacent transition brackets at an explicitly selected UTC frame. | One `block.astronomy.equatorial_sample` v1, batched `block.astronomy.local_directions` v1 and `block.position.terrain_region_ray_checks` v1 over the same reviewed tile or assembled region; no second numerical kernel. Owner preview, no stored observer data. |
| `/horary` | Western horary chart and topic selection. | Public chart grant. Topic permissions and local/AI interpretation rights are independent. |
| `/natal` | Western natal wheel, aspect matrix and configurations. | Public chart grant. Saved data, history and comparison belong to the account. |
| `/prashna` | D1 and D9 charts for the moment of the question. | Public chart grant. Local interpretation and AI have separate permissions. |
| `/jyotish` | Natal divisional charts, planetary strength and period diagrams. | Public chart grant. The account tab provides private data, history and analysis. |
| `/astrology` | Existing saved-chart workspace, linked from the astrology observer page when authorized; chart visualization, pagination and comparison. | Account permission `interact`; calculation requires separate `candidate_calculate`. |
| Administration → Astro calendar | Lunar boundary, Panchang and month rendering. | Typed astronomical window supplied to owner operations; no repeated ephemeris. |
| Administration → Astro interpretation | Rule set administration and evaluation. | Approved versioned rules, exact source evidence and separate `evaluate` account permission. |
| `/library` | Works, editions and reading/research surfaces. | Standard text-library module and shared rights. |

The common visualizer owns neutral models. The module's browser adapters render those models; they do not grant rights, perform external requests with personal data or own a second storage subsystem. The physical astronomy output and traditional astrological interpretation remain distinct.

## Typed Astrology library API

Source of truth: the [Astrology package manifest](../system/core/service-blocks/astrology/block.json), version 0.1.23, API 1. All 49 operations are registered through the same shared typed dispatcher: `cms_core_api_call('block.astrology.'.$operation, $input, $context, $version)`. The calculation module declares the block and its consumed operation versions. The block pins Geometry and Position for exact normalization and geographic transport, and uses the existing dependency checks. No generic HTTP, native, calculation-scheduler or AI execution grant is implied. Personal chart access remains in the application.

| Operation | Version | Required fields | Result fields | Description |
|---|---:|---|---|---|
| `divisions` | 1 | — | `divisions` | List the candidate Parashari sign-map divisions. |
| `longitude_units` | 1 | `longitude` | `units` | Convert a canonical longitude to exact ten-decimal integer units. |
| `varga_sign` | 1 | `longitude`, `division` | `sign` | Classify a canonical longitude by the selected Parashari sign map. |
| `varga_table` | 1 | `longitudes` | `divisions`, `rows` | Classify multiple canonical longitudes in all supported Parashari divisions. |
| `vimshottari` | 1 | `birth_epoch`, `moon_longitude` | `algorithm`, `year_seconds`, `moon_nakshatra`, `birth_balance_years`, `periods` | Calculate traditional Vimshottari periods from a canonical lunar longitude and birth epoch. |
| `yogini` | 1 | `birth_epoch`, `moon_longitude`, `moon_nakshatra` | `state`, `algorithm`, `year_seconds`, `cycle_years`, `display_cycles`, `moon_nakshatra`, `first`, `birth_balance_years`, `periods` | Calculate traditional Yogini periods; withhold them when the snapshot nakshatra disagrees. |
| `classical_rules` | 1 | — | `convention`, `signs`, `planets` | Return bounded classical sign rulership, distance, relation and dignity tables under the current sign-level convention. |
| `compound_relation` | 1 | `a`, `b`, `sign_a`, `sign_b` | `natural`, `temporary`, `combined`, `condition` | Directional natural, temporary and combined five-class relation for distinct classical planets. |
| `varga_dignities` | 1 | `body`, `signs`, `natal` | `rows` | Classify up to sixteen divisional signs for one classical planet using seven natal signs and the existing sign-only Moolatrikona convention. |
| `mutual_domicile` | 1 | `positions` | `pairs` | Find unique reciprocal classical sign rulership pairs in caller order, without interpretation. |
| `bala_position` | 1 | `body`, `longitude`, `ascendant`, `midheaven` | `uchcha`, `dig`, `naisargika` | Classical Uchcha, directional Dig and fixed Naisargika Bala, exact decimal transport. |
| `bala_saptavarga` | 1 | `body`, `signs`, `natal` | `virupas`, `divisions` | Saptavargaja strength in the current seven-division D1 relationship convention. |
| `sphuta_drishti` | 1 | `body`, `difference` | `virupas` | Directional Raman-style candidate aspect grade in virupas. |
| `bala_nathonatha` | 1 | `body`, `jd_ut1`, `geographic_longitude` | `virupas` | Mean-solar Nathonatha component using UT1 and east-positive longitude. |
| `bala_paksha` | 1 | `body`, `phase`, `negative` | `virupas` | Paksha component under the existing explicit negative-body convention. |
| `cheshta_kendra` | 1 | `mean`, `true_longitude`, `sighrochcha` | `virupas` | Cheshta Kendra component from explicit mean, true and sighrochcha longitudes. |
| `bala_tribhaga` | 1 | `period`, `start_epoch`, `end_epoch`, `birth_epoch` | `convention`, `period`, `third`, `ruler`, `rows` | Candidate third-of-day/night strength from a supplied actual half-open solar interval in integer UTC seconds. |
| `shadbala_partial` | 1 | `ascendant`, `midheaven`, `jd_ut1`, `geographic_longitude`, `positions`, `rounded_boundary_disagreement` | `version`, `convention`, `units`, `complete`, `missing`, `missing_kala`, `drig_convention`, `kala_convention`, `rounded_boundary_disagreement`, `rows` | Compute the existing partial seven-planet Shadbala from minimal validated sidereal natal facts, without claiming a complete total. |
| `ashtakavarga_raw` | 1 | `positions`, `asc_sign` | `version`, `convention`, `state`, `signs`, `rows`, `sarva`, `total`, `asc_sign`, `reduced` | Compute the existing seven Bhinna, eight-contributor Prastara and raw Sarva Ashtakavarga tables from classical signs and ascendant. |
| `ashtakavarga_reduce_row` | 1 | `points`, `positions` | `convention`, `row` | Apply the explicit worksheet Trikona, Ekadhipatya and Pinda convention to one supplied twelve-sign Bhinna row and seven classical positions. |
| `ashtakavarga_reductions` | 1 | `positions`, `asc_sign` | `version`, `convention`, `raw_convention`, `state`, `signs`, `asc_sign`, `occupied_signs`, `rows` | Compute separately reduced Bhinna rows and weighted Pindas for the existing raw Ashtakavarga convention, retaining each intermediate row. |
| `yoga_conditions` | 1 | `positions`, `asc_sign` | `version`, `convention`, `rows`, `exchange_pairs` | Evaluate the existing seventeen structural whole-sign yoga predicates for seven classical positions; not cancellation, interpretation or complete yoga qualification. |
| `graha_drishti` | 1 | `positions`, `asc_sign` | `version`, `convention`, `rows` | Compute thirteen directed whole-sign full aspect rows for the seven classical planets; no nodes, longitude-weighted grades or Western aspect orbs. |
| `ashtakuta` | 1 | `reference`, `other` | `state`, `convention`, `qualification`, `moons`, `directions` | Compute both directions of the existing eight-factor candidate lunar compatibility method, withholding scores on a rounded boundary disagreement. |
| `longitude_aspect_pairs` | 1 | `profile`, `pairs` | `rows` | Apply one reviewed longitude orb profile to up to one hundred pairs, returning matching input indices, exact legacy decimal results and relative-motion phase. |
| `bala_tribhaga_bracketed` | 1 | `period`, `start_bracket`, `end_bracket`, `birth_epoch` | `convention`, `boundary_policy`, `period`, `birth_epoch`, `start_bracket`, `end_bracket`, `state`, `possible_thirds`, `third`, `ruler`, `rows` | Tribhaga strength from explicitly supplied solar boundary brackets; withhold scores for ambiguous membership or thirds. |
| `shadbala_solar` | 1 | `ascendant`, `midheaven`, `jd_ut1`, `geographic_longitude`, `positions`, `rounded_boundary_disagreement`, `birth_epoch`, `solar_intervals` | `version`, `convention`, `units`, `complete`, `missing`, `missing_kala`, `drig_convention`, `kala_convention`, `rounded_boundary_disagreement`, `rows`, `tribhaga_state`, `tribhaga_evidence` | Extend the partial Shadbala with Tribhaga only for an unambiguous supplied bracketed solar interval; keep missing terms explicit. |
| `bala_ayana` | 1 | `body`, `tropical_longitude` | `virupas` | Classical BPHS 27.15-18 tropical khanda Ayana strength, not measured declination. |
| `bala_kala_lords` | 1 | `varsha`, `masa`, `dina`, `hora` | `convention`, `rows` | Assign BPHS 27.13 temporal weights to explicit lords; null means undetermined calendar evidence. |
| `shadbala_evidence` | 1 | `ascendant`, `midheaven`, `jd_ut1`, `geographic_longitude`, `positions`, `rounded_boundary_disagreement`, `birth_epoch`, `solar_intervals`, `tropical_positions`, `motion_positions`, `calendar_lords` | `version`, `convention`, `units`, `complete`, `missing`, `missing_kala`, `drig_convention`, `kala_convention`, `rounded_boundary_disagreement`, `rows`, `tribhaga_state`, `tribhaga_evidence`, `ayana_convention`, `calendar_convention`, `cheshta_convention` | Extend the partial solar Shadbala with explicit tropical positions, motion inputs and calendar lords; no invented total or calendar selection. |
| `yoga_qualification` | 1 | `positions`, `asc_sign`, `jupiter_combust`, `jupiter_benefic_contact` | `convention`, `gajakesari`, `kemadruma` | Candidate explicit Gajakesari qualifiers and one reported Kemadruma exception tradition; no prediction. |
| `bala_calendar` | 1 | `condensed_ahargana`, `sunrise_weekday`, `birth_epoch`, `sunrise_bracket`, `next_sunrise_bracket` | `convention`, `state`, `condensed_ahargana`, `sunrise_weekday`, `birth_epoch`, `sunrise_bracket`, `next_sunrise_bracket`, `possible_hours`, `lords`, `rows` | Raman condensed Ahargana and explicit bracketed sunrise day partition; no inferred epoch or civil clock. |
| `bala_yuddha` | 1 | `positions` | `convention`, `units`, `complete`, `pairs`, `rows` | Raman candidate planetary war transfer with exact longitude threshold, traditional fixed diameters and explicit prewar strengths. |
| `shadbala_kala` | 1 | `ascendant`, `midheaven`, `jd_ut1`, `geographic_longitude`, `positions`, `rounded_boundary_disagreement`, `birth_epoch`, `solar_intervals`, `tropical_positions`, `motion_positions`, `calendar_lords` | `version`, `convention`, `units`, `complete`, `missing`, `missing_kala`, `drig_convention`, `kala_convention`, `rounded_boundary_disagreement`, `rows`, `tribhaga_state`, `tribhaga_evidence`, `ayana_convention`, `calendar_convention`, `cheshta_convention`, `yuddha_evidence` | Compute candidate Kala subtotal only with all nine terms available; reuse explicit evidence and Yuddha; no qualified Shadbala total. |
| `neecha_bhanga` | 1 | `positions`, `asc_sign` | `convention`, `rows` | Report source-specific Phaladipika 7.26 and 7.29 structural cancellation conditions for debilitated classical planets. |
| `scene_frame` | 1 | `epoch`, `ayanamsa`, `positions` | `epoch`, `positions`, `aspects` | Attach tropical and Lahiri signs and directed input-order major aspect pairs to identified objects at a supplied epoch. |
| `scene_houses` | 1 | `epoch`, `system`, `ayanamsa`, `ascendant`, `midheaven`, `cusps`, `positions` | `format`, `epoch`, `system`, `modes` | Classify identified objects in equal or whole-sign houses in both zodiacs from supplied equal-house cusps. |
| `house_frame` | 1 | `ascendant`, `midheaven`, `cusps` | `axes`, `houses` | Build four chart axes and twelve ordered house sectors with widths, midpoints and angular, succedent or cadent classes from supplied cusps. |
| `domicile_positions` | 1 | `longitudes` | `rows` | Classify snapshot longitudes by zodiac sign and classical domicile ruler, preserving input order and repeated positions. |
| `aspect_directions` | 1 | `profile` | `targets` | List the exact directed zodiac angles of an aspect profile, with a single target for conjunction and opposition. |
| `western_figure` | 1 | `ascendant`, `midheaven`, `cusps`, `positions` | `chart`, `frame`, `aspects` | Build a western wheel from supplied angles, cusps and planet samples, with house membership and major aspects. |
| `western_natal_indicators` | 1 | `ascendant`, `midheaven`, `positions` | `version`, `convention`, `state`, `body_count`, `elements`, `modalities`, `rows`, `minor_aspects`, `angle_aspects`, `pattern_convention`, `patterns` | Calculate natal element and modality counts, minor and axis aspects and complete aspect patterns from a tropical snapshot. |
| `panchang_indices` | 1 | `elongation`, `nakshatra`, `yoga` | `tithi`, `karana_half`, `nakshatra`, `yoga` | Classify elongation, sidereal lunar longitude and the solar-lunar sum into four panchang indices. |
| `panchang_targets` | 1 | — | `phases` | List the lunar phases, bodies and directed targets for panchang boundary scans. |
| `panchang_boundaries` | 1 | `elongation`, `nakshatra`, `yoga` | `events` | Classify sampled lunar crossings into chronological panchang boundaries. |
| `zodiac_sectors` | 1 | `longitude` | `sign`, `nakshatra`, `pada`, `navamsa` | Classify a full-precision zodiac longitude into sign, lunar mansion, quarter and Navamsa. |
| `uniform_cusps` | 1 | `system`, `ascendant` | `cusps` | Construct the twelve equal or whole-sign house cusps from a zodiac ascendant. |
| `interpretation_guide` | 1 | `entry`, `locale` | `edition`, `id`, `title`, `text` | Read one localized SkyBridge interpretation handbook entry with its stable identifier and edition. |
| `sidereal_figure` | 1 | `ascendant`, `midheaven`, `ayanamsa`, `positions` | `ascendant`, `midheaven`, `asc_ruler`, `positions`, `maps`, `initial`, `rounded_boundary_disagreement` | Build whole-sign sidereal positions, sixteen divisional sign maps and four lunar indices from supplied tropical angles and ayanamsa. |

See [module reference](modules-reference.md) for all externally declared module operations and permissions. The classical methods are traditional conventions, not scientifically established predictions.

## Renderer and data requirements

| Optional dependency | Function | License |
|---|---|---|
| CesiumJS 1.148.1 | Earth globe and geographic overlays | Apache-2.0 |
| Three.js 0.187.0 | Isolated renderer comparison fixture | MIT |
| Apache ECharts 6.1.0 | Charts | Apache-2.0 |

The module expects reviewed receipt-pinned vendor packages under `vendor/` and a deployment-generated browser subset under `vendor/spatial-renderers/assets/`. The asset receipt binds exact members and the current build. Explicit `CMS_VISUALIZER_CANDIDATE` admission and integrity validation are required. All three pinned original renderer packages are stored directly under `vendor/<id>/`. Verify the original bytes and optionally copy the verified trees into a separate directory using the CMS offline tool before staging browser assets. No old Veda repository or network access is required. See [setup](veda/setup.md) and [vendor localization](vendor-localization.md). The deterministic fallback does not require them. Ephemerides, map/terrain datasets and separate rights to content must be independently supplied and reviewed. Preserve vendor license/NOTICE files, modification notices and provenance in all distributed copies. No vendor receives an automatic execution grant.

Own independently authored source retains the project [MIT license](../LICENSE-MIT.txt). Third-party software, data and texts retain their own terms.
