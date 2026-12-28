# WP Sockets abilities: design

Date: 2026-12-28
Package: `andreilupu/wp-sockets` (this repository, PHP only)
Status: draft, waiting for approval

## Intent

A plugin developer who builds a settings page with WP Sockets should be able to switch on one option in the page config and get WordPress Abilities for that page, with no ability code in their plugin.

Through those abilities, an administrator using an AI assistant or any other Abilities API client (an MCP server, a REST client) can do what they can do on the page itself: see which settings exist, read them, change them, and step back from a change.

Why now: Custom Body Class 0.8.0 shipped hand-written abilities for a single field. Doing that per plugin does not scale, and the package already holds everything an ability needs: the option name, the capability, and the full field tree.

## Goals

1. One config key enables abilities for a page; a second key lists fields to keep out.
2. The abilities are generated from the page config. The developer writes no schemas for built-in field types.
3. Parity with the page: same option, same capability, same validation as the Save button.
4. Each page's abilities are separate and carry the plugin's own name, so two plugins that both bundle the package never share or overwrite each other's abilities.
5. Every write is validated against the field definitions before it is stored, and every write can be undone.

## Non-goals (for this version)

- Developer-declared actions ("clear cache", "test connection"), status fields, presets, setup progress.
- Redo, a browsable history, export and import, dry run, "find a setting" across pages.
- Any change to the JavaScript package, or updating the script bundled in `assets/`.
- Solving the case where two plugins bundle *different versions* of this package (see Constraints).
- A built-in MCP server. The package only registers abilities; clients are someone else's job.

## Anti-goals

These would make the feature a failure even if it works:

- An ability that can do more than the admin can do on the page.
- A secret (API key, token) reaching an AI client because the developer forgot to exclude it.
- Abilities appearing on a site without the developer having asked for them.
- A write to an excluded field being silently dropped, so the caller believes it worked.
- Existing pages breaking, or saving differently, after a package update when they did not enable abilities.

## Constraints

- **Abilities API availability.** The API exists from WordPress 6.9. The package must load and work unchanged on older WordPress; abilities simply are not registered there (`function_exists( 'wp_register_ability' )`).
- **Version differences.** The `public` meta argument is 7.1+, and `required_capabilities` is 7.2+. Access control must therefore rest on `permission_callback` and `show_in_rest`, which work on every version.
- **Ability names** must match `^[a-z0-9-]+/[a-z0-9-]+$`. Category slugs must match `^[a-z0-9]+(?:-[a-z0-9]+)*$`. Option ids with underscores have to be converted.
- **REST method trap.** WordPress runs an ability over `GET` when it is `readonly`, over `DELETE` when it is both `destructive` and `idempotent`, and over `POST` otherwise. No ability here may be annotated both destructive and idempotent.
- **Registration timing.** Abilities register on `wp_abilities_api_init` and categories on `wp_abilities_api_categories_init`. Both fire lazily, the first time something asks for abilities, and never on a normal page load. Pages are registered on `init`, which is earlier.
- **How values are stored.** A page is one option holding a flat object keyed by field id. A `group` or `dataform` is layout only and adds no nesting. A `repeater` stores an array of row objects keyed by its children's ids.
- **Two plugins, one class.** When two plugins bundle this package, PHP loads `WPSockets\Core\Core` once, from whichever loads first. Both plugins' pages register in that single instance and stay separate, which this design relies on. If the two copies are different versions, the second plugin silently runs the first one's code. That is true today and is out of scope here, but the new code must not make it worse: no global functions or constants that would fatally collide.
- **How the page saves today.** The bundled script saves through the core REST settings endpoint (`/wp/v2/settings`), sending the page's whole option object. That endpoint requires `manage_options` whatever the page's own `capability` is, validates the value against the setting's REST schema, then runs the setting's `sanitize_callback`.
- **Current minimums** stay as they are: PHP 7.4.

## Approaches

Three ways to expose a page's settings were considered.

| | A. Per-page abilities | B. One shared set | C. Lean on core |
|---|---|---|---|
| What is registered | Five abilities per enabled page, under the plugin's namespace | Five abilities in a shared `wp-sockets` namespace, taking a page name as input | The `show_in_abilities` flag on the setting, plus one write ability |
| What a client sees | The page's exact fields, types and allowed values in each schema | A generic `values` object; the client must ask for the field list first | Whatever `core/settings-get` returns |
| Trade-off | Needs a generator from field config to JSON Schema; many pages means many abilities | Least code, weakest schemas; all plugins share one namespace | Least capable: WordPress 7.2 only, read-only in core, no undo, no exclusions |

**Chosen: A, per-page abilities.** Andrei's requirement is that two plugins using the package have their settings controlled individually, and that a developer enables the feature in the page config. Precise per-page schemas also mean fewer wrong calls from an AI client. The generator A needs is the same code that closes the existing validation gap for normal saves (see Field definitions).

C is rejected for a second reason: setting `show_in_abilities` would expose the whole option through `core/settings-get`, bypassing the exclusion list and the secret handling below. **The package must not set `show_in_abilities`.**

## Design

### Page config

Decided by Andrei: `abilities` to enable, `exclude_from_abilities` as the one way to exclude fields.

```php
wp_sockets_register_page( 'my-plugin-settings', array(
	'page_title'             => 'My Plugin',
	'menu_title'             => 'My Plugin',
	'capability'             => 'manage_options',
	'abilities'              => true,
	'exclude_from_abilities' => array( 'license_key', 'danger_zone' ),
	'sockets'                => array( /* ... */ ),
) );
```

`abilities` accepts:

- `false` or absent (default): nothing is registered.
- `true`: all five abilities, with default names.
- An array, for control (my proposal, not yet discussed):
  - `enabled`: boolean or callable returning boolean. A callable lets a plugin tie the feature to its own setting, as Custom Body Class does with its admin toggle.
  - `namespace`: the part before the slash. Default: the page's option id.
  - `prefix`: put before each ability's name, for plugins with several pages.
  - `only`: a list limiting which abilities are registered, for example `array( 'describe', 'get' )` for read-only access.

A filter, `wp_sockets_abilities_enabled` (`$enabled`, `$page_slug`, `$config`), has the last word, so a site owner can switch a page's abilities off.

### Names and separation

- Ability name: `{namespace}/{prefix-}{ability}`.
- The default namespace is the option id (`$config['id']`, else the page slug), lowercased, with every character outside `a-z0-9` turned into a dash and repeated or edge dashes removed. The page in the example above, registered as `my-plugin-settings` with no `id`, gets `my-plugin-settings/get-settings`. An option id of `custom_body_class_settings` gives `custom-body-class-settings/get-settings`.
- A developer who wants the plugin's plain name sets it: `'abilities' => array( 'namespace' => 'my-plugin' )` gives `my-plugin/get-settings`, and adding `'prefix' => 'general'` gives `my-plugin/general-get-settings`. The README should recommend setting `namespace` explicitly, because ability names are public once a plugin ships.
- One ability category per namespace, slug equal to the namespace, label equal to the page title (the first page's title when several share a namespace).
- If a name is already registered, by another page or another plugin, the package does not register over it. It reports the clash with `_doing_it_wrong()` naming both the page and the ability, and the other four abilities of that page are not registered either, so a page is never half exposed.

### Field definitions (the foundation)

A new component turns a page's `sockets` tree into a flat list of field definitions. Everything else is built on it: ability schemas, the describe output, validation, and the REST schema for normal saves.

For each field: id, type, label, help text, containing group label, default, and type-specific rules.

**Where the config shape is defined.** The PHP package passes `sockets` to the script untouched, so the authority is the JavaScript package, `andreilupu/wp-sockets-js`: `src/components/sockets/*.js` for each type and `src/dataform/compile.js` for the `dataform` socket. The keys this design reads:

- `id` and `type` on every socket.
- `label`; and for help text both `help` and `description` (the socket types are inconsistent about which they read, so take `description` first, then `help`).
- `children`: the nested sockets of a `group`, `dataform` or `repeater`.
- `choices` on a `select`: a list of plain values, or of `{ value, label }` objects.
- `min`, `max`, `step` on a `number`.
- `control` on a `checkbox` (`toggle` changes only how it is drawn).

Built-in types today: `text`, `textarea`, `number`, `checkbox`, `select`, `repeater`, `group`, `dataform`. Anything else is a custom type.

| Socket type | Value type | Rules taken from config |
|---|---|---|
| `text`, `textarea` | string | optional `maxLength` |
| `number` | number | `min`, `max`, `step` |
| `checkbox` (also with `control => toggle`) | boolean | none |
| `select` | string or number | must be one of `choices` |
| `repeater` | array of objects | each row validated against the repeater's children; at most 100 rows, filterable |
| `group`, `dataform` | none | layout only; their children are fields |

Rules:

- **Defaults.** A field's default comes from a `default` key on the socket. Without one, the default is the type's empty value: `''`, `false`, `null` for a number, `array()`.
- **Sanitizing.** Each type has a built-in sanitizer. A socket may carry its own `sanitize_callback`, which replaces it. This is how a plugin keeps a legacy stored shape, such as Custom Body Class storing booleans as `"1"` and `"0"`.
- **Ability values use the schema type** regardless of how they are stored. Built-in types are cast on read: a checkbox stored as `"1"`, `"on"` or `1` is returned as `true`, a number stored as `"5"` as `5`.
- **Reading a custom stored shape.** A socket with its own `sanitize_callback` may store something a plain cast cannot turn back. Such a socket may also carry a `prepare_callback`, which receives the stored value and returns it in schema form. Without one, the plain cast is used. Every comparison the abilities make, including the undo conflict check, is done in schema form, after this step.
- **Custom socket types.** A type the package does not know has no rules. It becomes a field only if its socket declares a `schema` (a JSON Schema fragment) and, optionally, a `sanitize_callback`. Without a `schema` it is treated as excluded from abilities, and a notice is logged once when abilities register.
- **Secrets.** A socket with `'secret' => true` is write-only through abilities: it can be changed, never read. Describe reports only whether a value is set. (My proposal; the package has no password field type today, so a flag on `text` is the smallest way to express it.)

### Validation for normal saves

Today the option is registered with `additionalProperties => true` and no sanitizer, so the REST settings endpoint stores any key. This changes for every page, enabled or not, but in a way that can never stop an existing page from saving.

- **The REST schema stays permissive** (an object that allows additional properties). A strict schema would make core reject the whole request whenever the option holds a key or value it does not like, and the script always sends the whole option.
- **The work happens in the setting's `sanitize_callback`,** which the package now registers. It starts from the value currently stored and applies the incoming value field by field:
  - A known field is cast to its type (`"1"` to `true`, `"5"` to `5`), then sanitized. If the result breaks the field's rules (a select value not among `choices`, a number outside `min` and `max`, a repeater over its row limit), that one field keeps its stored value and the rest of the save goes through.
  - A field of an unknown custom type without a `schema` is stored as received, exactly as today.
  - An incoming key that is not a field of the page is dropped.
  - A key already stored that is not a field of the page (legacy data) is kept untouched. This is how Custom Body Class 0.8.0 behaves.
- **Stored data that already breaks the rules is left alone.** Nothing is rewritten on update of the package; a value is only checked when something tries to change it.

The abilities are stricter than this: they reject an invalid value with an error instead of keeping the old one (see below). Both paths use the same field definitions and the same sanitizers.

### Exclusions

`exclude_from_abilities` lists field ids. A group or dataform id excludes everything inside it.

- An excluded field is absent from describe and get, and from the update and reset schemas.
- An update or reset that names an excluded field fails with an error naming the field. It is never silently ignored.
- Undo and reset never touch an excluded field's stored value.
- An id in the list that matches no field or group is reported with `_doing_it_wrong()` when abilities register, so a typo cannot silently leave a field exposed.

### The five abilities

All take no page argument; the page is fixed by the ability's name. All are registered with `show_in_rest => true` and return a `WP_Error` on failure.

**Permission.** Every ability's `permission_callback` requires both the page's `capability` and `manage_options`. The second is there because the page's own Save button goes through the REST settings endpoint, which requires `manage_options`; without it, an ability on a page with a lower capability could write where the page cannot. If the package later gains its own save route for such pages, this rule follows it.

| Ability | Input | Returns | Annotations |
|---|---|---|---|
| `describe-settings` | none | Page title and, per visible field: id, type, label, help, group, default, allowed values or limits, whether it can be read, and for secrets whether a value is set | readonly, idempotent |
| `get-settings` | optional `fields` (list of ids) | `values`: current value of each readable field | readonly, idempotent |
| `update-settings` | `values`: object of field id to new value, at least one | `values` after the change, `previous` for the fields that changed, `changed` (list of ids) | destructive, not idempotent |
| `undo-settings-change` | none | `values` after the undo, `restored` (list of ids), `not_restored` (ids of secret fields it could not put back) | destructive, not idempotent |
| `reset-settings` | optional `fields` (list of ids); all visible fields when omitted | `values` after the reset, `previous` for the fields that changed | destructive, not idempotent |

Details:

- **Schemas are generated.** `update-settings` declares every writable field in `values` with its type and limits, and `additionalProperties => false`. Descriptions on each property come from the field's label and help text.
- **Update is a partial change.** Fields not named keep their values. It is all or nothing: if any value is invalid, nothing is saved, and the error names the field and the reason.
- **Repeaters are replaced whole.** There is no per-row editing; the caller sends the full list for that field.
- **Secrets** are accepted by update and reset, are never present in `values` or `previous`, and appear in `changed` by id only.
- **The three writing abilities are marked destructive and not idempotent.** They overwrite stored values, which is what the flag means. Marking them idempotent as well, although technically true, would make WordPress run them over `DELETE`. Known cost, seen with Custom Body Class: some clients ask the user to approve destructive abilities before running them.

### Undo and history

- Each successful `update-settings` or `reset-settings` call records one entry: time, user id, which ability, and for each changed field its value before and after, in schema form. A call that changes nothing records nothing. Undo itself never records an entry.
- Secret fields are recorded by id only, without values.
- Entries are kept in a separate option per page, named after the page's option with a suffix, not autoloaded, holding the 10 most recent (filterable).
- `undo-settings-change` takes the newest entry, puts back its "before" values, and removes the entry. Calling it again steps back one more, until the history is empty.
- **Secrets in an undone entry.** A secret's old value was never recorded, so it cannot be put back. Undo restores the other fields and returns the secret's id in a `not_restored` list, with a description saying that the field still holds its new value. Secrets are also left out of the conflict check.
- **Conflict check.** Undo only proceeds if every field in the entry still holds the entry's "after" value. If someone changed one of them since, on the settings screen or otherwise, undo refuses and names the fields that differ, and the history is left as it was. This is why saves from the settings screen do not need to be recorded.
- With no entry to undo, the ability returns an error saying so.

Redo is not in this version. The entry format keeps both "before" and "after" so it can be added without a migration.

### Registration flow

1. `wp_sockets_register_page()` stores the config as today.
2. On `wp_abilities_api_categories_init`, for each page whose abilities are enabled, register the category.
3. On `wp_abilities_api_init`, for each such page: build the field definitions, apply exclusions, check names, register the abilities.
4. "Enabled" is evaluated at that moment (config value, callable, then the filter), and again inside each `permission_callback`, so a page whose feature is switched off mid-request refuses to run.
5. A page registered after abilities have initialised is not exposed; this is reported with `_doing_it_wrong()`.

### Errors

Stable `WP_Error` codes, prefixed `wp_sockets_`: `abilities_disabled`, `field_excluded`, `field_unknown`, `invalid_value` (with the field id and reason in the error data), `nothing_to_undo`, `undo_conflict` (with the differing field ids).

## Calls I made that you did not decide

Please check these while reading:

1. `abilities` may be an array with `enabled`, `namespace`, `prefix` and `only`.
2. A site-owner filter can switch a page's abilities off; there is no built-in admin toggle. A plugin that wants one wires its own setting through `enabled`.
3. Secrets are expressed as `'secret' => true` on a socket and are write-only.
4. Validation of normal saves is tightened for every page, with unknown custom types passing through unchanged.
5. Undo records only changes made through abilities and refuses when values have changed since.
6. History keeps 10 entries per page.
7. A name clash means none of that page's abilities are registered.
8. The three writing abilities are marked destructive.
9. The default namespace is the option id; developers are told to set `namespace` explicitly.
10. Abilities require `manage_options` as well as the page's capability, matching what the Save button needs today.
11. A normal save never fails because of validation: an invalid value keeps that field's stored value, and stored data is never rewritten. Abilities reject instead.
12. A new optional `prepare_callback` on a socket turns a custom stored shape back into schema form.
13. Undoing a change that included a secret restores the rest and reports the secret as not restored.

## Left to the builder

- Class and file layout inside `src/`, and how `Core` is split up.
- The exact name of the history option suffix and of internal filters, beyond those named here.
- Wording of labels, descriptions and error messages. Descriptions should say plainly what a call changes, since AI clients read them.
- Test approach. The repository has only PHPCS today. Custom Body Class used WP-CLI scripts run on wp-env sites; PHPUnit is equally acceptable. Whatever is chosen must cover: WordPress 7.0, 7.1 and 7.2; a page with abilities off; exclusions including a group; a secret; a custom type with and without a schema; two pages in one namespace with prefixes; a name clash; undo conflict; and that a page without `abilities` behaves exactly as before apart from the tightened save validation.
- README and EXTENSIBILITY.md updates, including correcting the install command, which names a package that does not exist.
