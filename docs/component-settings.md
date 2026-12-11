# Versioned component settings — theme setup format 2

The single `templates/<theme>/template.json` setup recipe owns the desired composition and selected settings. Format 2 adds `component_settings`; use an empty object when no global settings are prescribed. Only format 2 is accepted. Settings use the existing database table or migration (then schema 61; current core schema 69).

Example of real declared settings (fragment, not a complete installation recipe):

```json
{
  "component_settings": {
    "core:language": {"version": 1, "values": {"digest": "en"}},
    "module:news-digest": {"version": 1, "values": {"sort_order": "newest"}},
    "module:avatars": {"version": 1, "values": {"mode": "neutral"}}
  }
}
```

The module must also be selected and explicitly activated in the recipe. A technical block may declare `settings` in its existing catalogue descriptor, and a module may declare `settings` in module.json. Both declarations have a positive integer version and a field map: boolean, bounded integer, or enumerated non-secret value, with typed defaults. Only declared fields at the exact contract version may be set; unselected components, unknown fields, wrong types, arbitrary paths or handlers are refused. No credential, URL, grant, source list, data import or executable code is accepted by the generic mechanism. Review deployment-owned declarations and adapter code; this is not a sandbox.

Core settings use the existing core writer (currently digest language, without resetting the default site language). Module settings use the fixed owned settings.php adapter containing read/write closures; the existing module store, domain validation, transactions and revision identities remain authoritative. News Digest exposes sort_order through its existing queue writer, without rewriting candidates. Avatars exposes the existing mode (neutral, gender, decade, generation, zodiac or planet) through one transactional revision-checked writer shared with owner administration. A recipe can select only an activated module's declared non-secret mode; it cannot prescribe artwork, profile attributes, or executable paths. No default theme activates Avatars or changes its mode implicitly. A block's declared values are stored once in a core logical record config/block-settings.json and read in the existing API snapshot. The pure block adapter receives values as its second argument; nested dependencies inherit the same snapshot. No new production setting is invented for geometry.

Composition and installation preflight validate declarations and fixed adapter files without executing module providers. Initial installation applies settings after component activation and schema preparation. Reapplication uses the existing owner HTTPS/CSRF/checkpoint transaction: each field is a selectable action, the plan binds reviewed values, provider digest and record revisions, dependencies are enforced, values are rechecked under the writer lock, and omitted fields remain unchanged. The ordinary language writer uses the same transaction-safe storage boundary. The fixed authenticated recipe POST owns the schema, exclusive content-backup and module-state locks in that order. It must not inherit the ordinary shared backup barrier. A competing operation returns a localized HTTP 409 conflict without a checkpoint or mutation; review/retry remains explicit. The native recipe test holds each lock independently (including both shared and exclusive backup barriers) and verifies an unchanged plan and successful retry. Stored active block settings are checked on update, and incompatibility is refused before mutation. Disabled/absent blocks retain their records. Native recovery, live browser and complete target-runtime installation remain open.

Fixtures exercise real production DDL, core language and News Digest writers, independently selectable fields, incompatible input, stale and ABA revisions, atomic rollback, no queue/data changes and nested pure block settings in disposable providers. See tests/component-settings.php and tests/core-block-dependencies.py. The main themes intentionally have empty component_settings until an actual owner-approved global preference is selected. Adding other supported settings is part of each component's development, not an unrestricted configuration import.



A setup recipe may include an initial `public_features` list. Each permission must belong to
an activated module and appear in that module's `public_permissions` declaration. The fresh
installer stores the choices once using the same public role that the access administration
screen edits. Later requests and theme changes preserve the administrator's decisions. A manual
installation starts with an empty list unless its setup choice explicitly supplies one.
