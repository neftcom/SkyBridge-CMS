# Astro interpretation

Independent module, group ai, SQL storage schema 1, requires=[]. No direct access to other modules, astronomical calculation, library tables, provider credentials or public endpoint. Disabled by default. An owner can create, inspect, approve and withdraw immutable rule-set versions, evaluate manually supplied minimized facts, and optionally request an AI draft via the common AI gateway.

Rule sets have format=1, profile (jyotish-natal, prashna, western-horary), title, sources and rules. Each source: id, work, edition, locator, reference_url (empty or HTTPS), rights_basis, ai_allowed (boolean). Each rule: id, title, when, meaning (plain text), source_ids, polarity (support/counter/context). Conditions: all/any children, not child, asc_sign equals, position body/field/equals, aspect a/b/angle/max_orb_micros/phase. Position fields: sign, house, retrograde, nakshatra, pada, navamsa. Aspect angle 0/60/90/120/180 and phase any/exact/stationary/applying/separating; orb is integer millionths of a degree and cannot exceed the fact protocol's engineering orbs. Rule conditions can reference a rule within the same immutable version via {"op":"rule","id":"other-rule"}. Forward references are allowed; missing IDs and cycles (even in unused branches) are rejected. Evaluation uses dependency order once per rule but preserves editor output order. Matched derived rules include the transitive source-ID closure of all prerequisites, including false, unknown and short-circuited branches; AI rights are checked for every such source. Three-valued logic preserves unknown including under negation. A condition cannot run code, query data or call a model. Bounded size/depth/rule count apply per version; no cap on number of sets or versions. No seed of unverified classical rules. The owner must review actual edition, passage, correctness and rights before approval. Approval is human attestation, not automatic license verification. Corrections create a new draft using the latest version as CAS. Older approved versions remain available unless explicitly withdrawn. Withdrawal is terminal for that version.

The account catalog export module.astro-interpretation.catalog v1 lists only approved rule-set versions by profile (paged metadata; no source payload). The account read export module.astro-interpretation.evaluate v1 requires module.astro-interpretation.evaluate permission and an approved exact version; its facts field matches the minimized calculation export. A trusted core graph can bind the source facts to this operation in one snapshot with both permissions. Direct module-to-module invocation remains prohibited. Manually pasted input is not proof of chart provenance. The automatic browser workflow and registered-account interpretation UI are not yet wired; this initial admin tool allows explicit manual transfer of minimized facts only, never full charts.

AI: common task explain-reviewed, private-own, explicit owner grant, approved model/profile and per-request consent. No tool operations. Sends only matched reviewed rule titles, meanings, polarity and source IDs, not raw facts, chart digest, name, date, place, question or source URL. Source rights flags must all permit AI. Fixed system constraints, bounded input/output, exact matched rule IDs, verified source IDs attached server-side. The draft remains untrusted and requires review. No automatic publication or permanent result storage. Recheck grant and approved version before displaying. Actual provider integration requires configured credentials and separate live acceptance.

See docs/veda/interpretation-implementation.md for examples and acceptance. No claim of scientific predictive validity.

Current rule grammar also supports context (field/equals over validated profile, zodiac, ayanamsa, houses or nodes) and an explicit conflict (a/b rule IDs, root of a polarity=conflict rule). Both references must be distinct existing non-conflict rules; simultaneous true matches the conflict, unknown propagates. Source closure and grant checks remain conservative. AI draft now contains items and synthesis; the synthesis must reference all matched IDs exactly once and has server-attached source IDs. The structure is validated, not the semantic correctness of generated prose.

The current evaluate_context operation adds an explicit enumerated question focus to the same approved-version read path. No free-text question or raw chart is sent to AI; unknown focus remains unknown. The evaluation receipt includes question_topic, context_sha256 and explicit conflict edges. AI synthesis must name every active conflict ID as well as all matched IDs. Development source drafts in docs/veda/rule-drafts are not automatic seeds or approved corpus; AI flags remain false until human review.

The approved-version catalog supplies the canonical question_topics list. The Veda theme can explicitly choose a topic via the authorized read graph for its own exact chart revision; the topic remains separate from the chart. The existing private-page GET workflow may expose the category code in URL history and access logs, so users see that limitation before selecting a topic. It does not accept a personal question text. No automatic AI request.

### Independent profile and question grants

The account catalogue, evaluate and evaluate_context require the existing
`evaluate` grant plus the requested `profile_<id>` grant and a
`topic_<id>` grant. The seven topic identifiers and three profile
identifiers are the same closed catalogues used by the evaluator. A
missing explicit question topic requires `topic_general`; the original
null focus and result digest semantics are retained. The catalogue
returns only permitted topics for the requested profile, and returns
no versions when that profile has no permitted topic. Direct API and
composed read jobs use the same live account snapshot and cannot
bypass these grants. Existing accounts must be assigned the desired
additional rights by the core access administrator; no migration
silently grants them.

This increment governs the requested interpretation profile and focus,
not an independent classification of every rule or its meaning. Existing
reviewed rule sets still contain their own conditions and source metadata;
editorial review of cross-topic rule content remains necessary before a
commercial catalogue is enabled. Account AI interpretation, temporary
trials, payment reservations, subscriptions and settlement remain separate
planned stages. The owner-only reviewed AI tool is unchanged.
