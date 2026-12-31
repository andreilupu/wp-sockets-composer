# WP Sockets Abilities Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A page registered with `'abilities' => true` gets five generated WordPress Abilities (describe, get, update, undo, reset) for its settings, with exclusions, secrets and validated writes.

**Architecture:** A `Fields` class turns a page's `sockets` tree into flat field definitions. `Values` casts, sanitizes and validates one value against one definition. `Settings` uses both to sanitize normal saves; `Abilities` uses both, plus `History`, to register and run the abilities. `Core` only wires them to hooks.

**Tech Stack:** PHP 7.4+, WordPress Abilities API (6.9+), wp-env for tests, PHPCS with WPCS 3.

**Spec:** `docs/superpowers/specs/2026-12-28-abilities-design.md`. Read it before any task; this plan does not repeat its reasoning.

## Global Constraints

- PHP floor stays 7.4: no typed properties beyond 7.4, no `match`, no named arguments, no union types.
- All new classes live in namespace `WPSockets\Core`, one class per file in `src/`, loaded by the existing PSR-4 autoload. No new global functions or constants.
- Nothing registers when `function_exists( 'wp_register_ability' )` is false.
- Access control uses only `permission_callback` and `show_in_rest`. Never rely on `public` or `required_capabilities`.
- Never set `show_in_abilities` on the registered setting.
- No ability is annotated both `destructive` and `idempotent`.
- Ability names match `^[a-z0-9-]+/[a-z0-9-]+$`; category slugs match `^[a-z0-9]+(?:-[a-z0-9]+)*$`.
- Error codes are exactly: `wp_sockets_abilities_disabled`, `wp_sockets_field_excluded`, `wp_sockets_field_unknown`, `wp_sockets_invalid_value`, `wp_sockets_nothing_to_undo`, `wp_sockets_undo_conflict`.
- A page without `abilities` must behave as before, apart from the save sanitizer in Task 4.
- `composer lint` (PHPCS) must pass on `src/` at the end of every task.
- Work on branch `feature/abilities`. Each task ends with one commit.

## Review Focus

Inputs the spec does not name that are most likely to bite. Each has a test in the task shown.

1. **The stored option is not an array** (`false`, a string, corrupted data): treated as empty, no PHP warning. Tasks 4 and 5.
2. **A socket without an `id`, or two sockets with the same `id`:** the first is skipped, the duplicate is ignored after the first, each reported once with `_doing_it_wrong()`, no fatal. Task 2.
3. **The namespace is empty after cleaning** (an option id made only of symbols): the page's abilities are not registered and the reason is reported. Task 5.
4. **Malformed repeater rows** (a row that is not an object, a row with keys that are not children): rejected by abilities, dropped by a normal save. Tasks 3 and 4.
5. **The history option is corrupted** (not an array, or entries missing keys): treated as empty, undo answers `wp_sockets_nothing_to_undo`. Task 7.

## File Structure

| File | Responsibility |
|---|---|
| `src/Fields.php` (new) | Sockets tree to field definitions; exclusions; option name |
| `src/Values.php` (new) | Cast, sanitize, validate, prepare one value; defaults |
| `src/Settings.php` (new) | Sanitize callback for normal saves |
| `src/History.php` (new) | Per-page change history |
| `src/Abilities.php` (new) | Config normalising, names, registration, the five callbacks |
| `src/Core.php` (modify) | Register the sanitizer; hook `Abilities` |
| `.wp-env.json`, `tests/` (new) | Test site, fixture pages, test scripts |
| `README.md`, `EXTENSIBILITY.md` (modify) | Document the feature; fix the install command |

---

### Task 1: Test harness and fixture pages

**Files:**
- Create: `.wp-env.json`, `tests/fixture/loader.php`, `tests/fixture/pages.php`, `tests/lib.php`, `tests/baseline.php`
- Modify: `.gitignore`, `composer.json` (`scripts.test`)

**Interfaces:**
- Produces: `check( string $label, bool $ok ): void` and `finish(): void` in `tests/lib.php` (`finish` prints `RESULT: n/m` and exits 1 on any failure); `fx_reset(): void`, which deletes every fixture option and its history option and sets the current user to a fresh administrator; `fx_seed( string $option, $value ): void`, which stores a value exactly as given by removing the `sanitize_option_{$option}` filters around the write and restoring them after (from Task 4 on, a plain `update_option()` on a page's option runs the save sanitizer); `fx_user( string $role ): int`, which creates a user with that role and makes it current; the fixture pages below; the run command.

- [ ] **Step 1: Create `.wp-env.json`**

```json
{
	"core": "WordPress/WordPress#7.2",
	"phpVersion": "8.3",
	"mappings": {
		"wp-content/wp-sockets-pkg": ".",
		"wp-content/mu-plugins/wp-sockets-fixture.php": "./tests/fixture/loader.php"
	},
	"config": { "WP_DEBUG": true, "WP_DEBUG_LOG": true, "WP_DEBUG_DISPLAY": false }
}
```

- [ ] **Step 2: Write `tests/fixture/loader.php`** so it requires `WP_CONTENT_DIR . '/wp-sockets-pkg/vendor/autoload.php'` and `tests/fixture/pages.php` from the same mapped folder.

- [ ] **Step 3: Write `tests/fixture/pages.php`**, registering these pages on `init` with `wp_sockets_register_page()`:

| Slug | `id` | `abilities` | Sockets |
|---|---|---|---|
| `fx-basic` | `fx_basic_settings` | `true`; `exclude_from_abilities => array( 'license_key', 'danger_zone', 'no_such_field' )` | `text` `title` (default `Hello`, `maxLength` 20); `textarea` `notes`; `number` `count` (min 1, max 10, default 3); `checkbox` `enabled`; `select` `mode` (choices `'a'`, `'b'`, `array( 'value' => 'c', 'label' => 'C' )`, default `a`); `text` `license_key`; `text` `api_key` with `secret => true`; `group` `danger_zone` holding `checkbox` `wipe`; `repeater` `rows` with children `text` `name`, `number` `qty`; type `fx_custom` `blob` (no schema); type `fx_tags` `tags` with `schema => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) )` |
| `fx-off` | none | absent | `text` `plain` |
| `fx-multi-a` | `fx_multi_a` | `array( 'namespace' => 'fx-multi', 'prefix' => 'a' )` | `text` `one` |
| `fx-multi-b` | `fx_multi_b` | `array( 'namespace' => 'fx-multi', 'prefix' => 'b', 'only' => array( 'describe', 'get' ) )` | `text` `two` |
| `fx-clash` | `fx_clash` | `array( 'namespace' => 'fx-basic-settings' )` | `text` `x` |
| `fx-legacy` | `fx_legacy` | `array( 'enabled' => function () { return '1' === get_option( 'fx_legacy_enabled' ); } )`; `capability => 'edit_posts'` | `checkbox` `flag` with `sanitize_callback` returning `'1'` or `'0'` |
| `fx-symbols` | `___` | `true` | `text` `y` |
| `fx-broken` | `fx_broken` | `true` | a `text` socket with no `id`; two `text` sockets both with id `dup` |

- [ ] **Step 4: Write `tests/lib.php`** with `check`, `finish`, `fx_reset`, `fx_seed` and `fx_user` as described under Interfaces.

- [ ] **Step 5: Write `tests/baseline.php`**, pinning today's behaviour before anything changes:

```php
require __DIR__ . '/lib.php';
fx_reset();
$registered = get_registered_settings();
check( 'fx-off setting is registered under its slug', isset( $registered['fx-off'] ) );
check( 'fx-basic setting is registered under its id', isset( $registered['fx_basic_settings'] ) );
check( 'fx-basic setting is shown in REST', ! empty( $registered['fx_basic_settings']['show_in_rest'] ) );
check( 'setting is not exposed to core settings abilities', empty( $registered['fx_basic_settings']['show_in_abilities'] ) );
finish();
```

- [ ] **Step 6: Add the run command.** In `composer.json` set `scripts.test` to `phpcs` followed by one `npx wp-env run cli -- wp eval-file wp-content/wp-sockets-pkg/tests/<name>.php` per test file; add `/.wp-env/` style ignores as needed to `.gitignore`. A single file runs with:

```bash
npx wp-env start && npx wp-env run cli -- wp eval-file wp-content/wp-sockets-pkg/tests/baseline.php
```

Expected: `RESULT: 4/4`. Other WordPress versions run with `WP_ENV_CORE=WordPress/WordPress#7.0.9 npx wp-env start --update`.

- [ ] **Step 7: Commit** `test: add wp-env harness and fixture pages`.

---

### Task 2: Field definitions

**Files:**
- Create: `src/Fields.php`, `tests/fields.php`

**Interfaces:**
- Produces:
  - `Fields::option_name( string $slug, array $config ): string` (`$config['id']`, else `$slug`).
  - `Fields::from_page( array $config ): array`, a map of field id to definition, in config order.
  - `Fields::visible( array $config, array $fields ): array`, the definitions an ability may touch.
  - `Fields::unknown_exclusions( array $config ): array`, ids in `exclude_from_abilities` that match no field and no group.
  - A definition is an array with keys: `id`, `type`, `label`, `help`, `group` (label of the nearest group or dataform, else `''`), `ancestors` (ids of containing groups and dataforms), `default`, `secret` (bool), `known` (bool: built-in type, or custom type with a `schema`), `schema` (JSON Schema for the value), `rules` (`min`, `max`, `step`, `max_length`, `choices` as a list of values, where set), `children` (repeater only: map of child definitions), `sanitize_callback`, `prepare_callback` (callable or `null`).

- [ ] **Step 1: Write the failing test `tests/fields.php`**

```php
require __DIR__ . '/lib.php';
use WPSockets\Core\Core;
use WPSockets\Core\Fields;
$pages = Core::instance()->get_pages();
$basic = $pages['fx-basic'];
$f     = Fields::from_page( $basic );
check( 'option name uses id', 'fx_basic_settings' === Fields::option_name( 'fx-basic', $basic ) );
check( 'option name falls back to slug', 'fx-off' === Fields::option_name( 'fx-off', $pages['fx-off'] ) );
check( 'groups are not fields', ! isset( $f['danger_zone'] ) && isset( $f['wipe'] ) );
check( 'group child knows its ancestors', array( 'danger_zone' ) === $f['wipe']['ancestors'] );
check( 'text schema', array( 'type' => 'string', 'maxLength' => 20 ) === $f['title']['schema'] );
check( 'number schema', array( 'type' => 'number', 'minimum' => 1, 'maximum' => 10 ) === $f['count']['schema'] );
check( 'checkbox schema', array( 'type' => 'boolean' ) === $f['enabled']['schema'] );
check( 'select choices flattened', array( 'a', 'b', 'c' ) === $f['mode']['rules']['choices'] );
check( 'select schema is an enum', array( 'a', 'b', 'c' ) === $f['mode']['schema']['enum'] );
check( 'declared default', 'Hello' === $f['title']['default'] && 3 === $f['count']['default'] );
check( 'empty defaults', '' === $f['notes']['default'] && false === $f['enabled']['default'] && array() === $f['rows']['default'] );
check( 'repeater schema', 'array' === $f['rows']['schema']['type'] && 100 === $f['rows']['schema']['maxItems'] && false === $f['rows']['schema']['items']['additionalProperties'] );
check( 'repeater children', array( 'name', 'qty' ) === array_keys( $f['rows']['children'] ) );
check( 'secret flag', true === $f['api_key']['secret'] && false === $f['title']['secret'] );
check( 'custom type without schema is unknown', false === $f['blob']['known'] );
check( 'custom type with schema is known', true === $f['tags']['known'] && 'array' === $f['tags']['schema']['type'] );
$v = Fields::visible( $basic, $f );
check( 'excluded field hidden', ! isset( $v['license_key'] ) );
check( 'excluded group hides its children', ! isset( $v['wipe'] ) );
check( 'schema-less custom type hidden', ! isset( $v['blob'] ) );
check( 'secret stays visible', isset( $v['api_key'] ) );
check( 'typo in exclusions reported', array( 'no_such_field' ) === Fields::unknown_exclusions( $basic ) );
$b = Fields::from_page( $pages['fx-broken'] );
check( 'socket without id skipped, duplicate kept once', array( 'dup' ) === array_keys( $b ) );
finish();
```

- [ ] **Step 2: Run it.** Expected: fatal, class `WPSockets\Core\Fields` not found.

- [ ] **Step 3: Implement `Fields`.** Walk `sockets` recursively through `children`; `group` and `dataform` add to `ancestors` and are not fields; a `repeater` is a field whose `children` are built by the same walk. Help text is `description`, else `help`. The repeater row limit is `apply_filters( 'wp_sockets_repeater_max_rows', 100, $field_id )`. Missing and duplicate ids call `_doing_it_wrong( 'wp_sockets_register_page', … )` once each.

- [ ] **Step 4: Run it.** Expected: `RESULT: 22/22`, and `composer lint` clean.

- [ ] **Step 5: Commit** `feat: build field definitions from a page's sockets`.

---

### Task 3: Values

**Files:**
- Create: `src/Values.php`, `tests/values.php`

**Interfaces:**
- Consumes: definitions from `Fields::from_page()`.
- Produces:
  - `Values::cast( array $field, $value )`: best-effort conversion to the schema type, never fails.
  - `Values::validate( array $field, $value )`: `true`, or `WP_Error( 'wp_sockets_invalid_value', …, array( 'status' => 400, 'field' => $id, 'reason' => … ) )`. Expects an already cast value.
  - `Values::sanitize( array $field, $value )`: schema form to stored form; uses the field's `sanitize_callback` when set.
  - `Values::prepare( array $field, $stored )`: stored form to schema form; uses `prepare_callback` when set, else `cast`.
  - `Values::defaults( array $fields ): array`, id to default.

- [ ] **Step 1: Write the failing test `tests/values.php`**

```php
require __DIR__ . '/lib.php';
use WPSockets\Core\{Core, Fields, Values};
$pages = Core::instance()->get_pages();
$f     = Fields::from_page( $pages['fx-basic'] );
check( 'cast checkbox strings', true === Values::cast( $f['enabled'], '1' ) && true === Values::cast( $f['enabled'], 'on' ) && false === Values::cast( $f['enabled'], '0' ) && false === Values::cast( $f['enabled'], '' ) );
check( 'cast number string', 5 === Values::cast( $f['count'], '5' ) && 2.5 === Values::cast( $f['count'], '2.5' ) );
check( 'cast empty number to null', null === Values::cast( $f['count'], '' ) );
check( 'valid text', true === Values::validate( $f['title'], 'short' ) );
$e = Values::validate( $f['title'], str_repeat( 'x', 21 ) );
check( 'text too long', is_wp_error( $e ) && 'wp_sockets_invalid_value' === $e->get_error_code() && 'title' === $e->get_error_data()['field'] );
check( 'number out of range', is_wp_error( Values::validate( $f['count'], 11 ) ) && is_wp_error( Values::validate( $f['count'], 0 ) ) );
check( 'select not in choices', is_wp_error( Values::validate( $f['mode'], 'z' ) ) && true === Values::validate( $f['mode'], 'c' ) );
check( 'wrong type', is_wp_error( Values::validate( $f['enabled'], 'yes please' ) ) );
check( 'repeater row ok', true === Values::validate( $f['rows'], array( array( 'name' => 'n', 'qty' => 2 ) ) ) );
check( 'repeater row not an object', is_wp_error( Values::validate( $f['rows'], array( 'oops' ) ) ) );
check( 'repeater row with unknown key', is_wp_error( Values::validate( $f['rows'], array( array( 'name' => 'n', 'evil' => 1 ) ) ) ) );
check( 'repeater over limit', is_wp_error( Values::validate( $f['rows'], array_fill( 0, 101, array( 'name' => 'n' ) ) ) ) );
check( 'custom schema validated', true === Values::validate( $f['tags'], array( 'a' ) ) && is_wp_error( Values::validate( $f['tags'], 'a' ) ) );
check( 'text sanitized', 'hi' === Values::sanitize( $f['title'], ' <b>hi</b> ' ) );
check( 'textarea keeps newlines', "a\nb" === Values::sanitize( $f['notes'], "a\nb" ) );
$legacy = Fields::from_page( $pages['fx-legacy'] );
check( 'custom sanitizer shapes storage', '1' === Values::sanitize( $legacy['flag'], true ) );
check( 'stored legacy shape reads as boolean', true === Values::prepare( $legacy['flag'], '1' ) && false === Values::prepare( $legacy['flag'], '0' ) );
$d = Values::defaults( $f );
check( 'defaults', 'Hello' === $d['title'] && 3 === $d['count'] && false === $d['enabled'] && 'a' === $d['mode'] );
finish();
```

- [ ] **Step 2: Run it.** Expected: fatal, class `Values` not found.

- [ ] **Step 3: Implement `Values`.** Validation of `known` custom types and of repeater rows goes through `rest_validate_value_from_schema( $value, $field['schema'], $field['id'] )`; wrap its error in `wp_sockets_invalid_value` with the field id. Built-in sanitizers: `sanitize_text_field` for `text` and `select` strings, `sanitize_textarea_field` for `textarea`, numeric cast for `number`, boolean for `checkbox`, per-child recursion for `repeater`, `rest_sanitize_value_from_schema` for custom types with a schema. `step` is not enforced.

- [ ] **Step 4: Run it.** Expected: `RESULT: 18/18`, lint clean.

- [ ] **Step 5: Commit** `feat: cast, validate and sanitize values per field`.

---

### Task 4: Sanitizer for normal saves

**Files:**
- Create: `src/Settings.php`, `tests/settings.php`
- Modify: `src/Core.php` (`register_settings()`)

**Interfaces:**
- Consumes: `Fields::from_page()`, `Fields::option_name()`, `Values::cast()`, `Values::validate()`, `Values::sanitize()`.
- Produces: `Settings::sanitize_option( string $option_name, array $config, $incoming ): array`, registered as the setting's `sanitize_callback`. The REST schema stays `array( 'type' => 'object', 'additionalProperties' => true )`.

- [ ] **Step 1: Write the failing test `tests/settings.php`.** Saves go through the real endpoint so the whole path is exercised:

```php
require __DIR__ . '/lib.php';
fx_reset();
function fx_save( $option, $value ) {
	$r = new WP_REST_Request( 'POST', '/wp/v2/settings' );
	$r->set_body_params( array( $option => $value ) );
	return rest_do_request( $r );
}
fx_seed( 'fx_basic_settings', array( 'title' => 'Old', 'count' => 4, 'legacy_key' => 'keep me', 'mode' => 'b' ) );
$res = fx_save( 'fx_basic_settings', array( 'title' => ' <i>New</i> ', 'count' => '99', 'enabled' => '1', 'mode' => 'zzz', 'evil' => 'x', 'blob' => array( 'any' => 'thing' ), 'rows' => array( array( 'name' => 'n', 'qty' => '2', 'junk' => 1 ), 'not a row' ) ) );
$o   = get_option( 'fx_basic_settings' );
check( 'save succeeds', 200 === $res->get_status() );
check( 'text sanitized and stored', 'New' === $o['title'] );
check( 'invalid number keeps stored value', 4 === $o['count'] );
check( 'invalid select keeps stored value', 'b' === $o['mode'] );
check( 'string boolean cast', true === $o['enabled'] );
check( 'unknown incoming key dropped', ! isset( $o['evil'] ) );
check( 'legacy stored key kept', 'keep me' === $o['legacy_key'] );
check( 'schema-less custom type stored as received', array( 'any' => 'thing' ) === $o['blob'] );
check( 'bad repeater rows and keys dropped', array( array( 'name' => 'n', 'qty' => 2 ) ) === $o['rows'] );
fx_seed( 'fx_basic_settings', 'corrupted string' );
$res = fx_save( 'fx_basic_settings', array( 'title' => 'Fresh' ) );
check( 'non-array stored option treated as empty', 200 === $res->get_status() && array( 'title' => 'Fresh' ) === get_option( 'fx_basic_settings' ) );
fx_save( 'fx-off', array( 'plain' => 'works', 'stray' => 1 ) );
check( 'page without abilities is sanitized too', array( 'plain' => 'works' ) === get_option( 'fx-off' ) );
fx_save( 'fx_legacy', array( 'flag' => true ) );
check( 'custom sanitizer decides stored shape', array( 'flag' => '1' ) === get_option( 'fx_legacy' ) );
finish();
```

- [ ] **Step 2: Run it.** Expected: failures on every check after "save succeeds".

- [ ] **Step 3: Implement `Settings::sanitize_option()` and register it.** Start from the stored value (an array, else `array()`). For each incoming key that is a field: unknown-type fields are stored as received; others are cast, validated, and on success stored via `Values::sanitize()`, on failure left at the stored value. For a normal save only, a repeater is cleaned before validation: rows that are not arrays are dropped and keys that are not children are removed. In `Core::register_settings()` pass `'sanitize_callback'` as a closure binding the option name and page config.

- [ ] **Step 4: Run it and the earlier suites.** Expected: `RESULT: 12/12`; `baseline`, `fields`, `values` still pass; lint clean.

- [ ] **Step 5: Commit** `feat: validate normal saves against field definitions`.

---

### Task 5: Abilities config, registration, describe and get

**Files:**
- Create: `src/Abilities.php`, `tests/abilities-read.php`
- Modify: `src/Core.php` (`init()` calls `Abilities::init()` once)

**Interfaces:**
- Consumes: `Fields::*`, `Values::prepare()`, `Values::defaults()`.
- Produces:
  - `Abilities::init(): void`, hooking `register_categories` to `wp_abilities_api_categories_init` and `register` to `wp_abilities_api_init`, only when `wp_register_ability` exists.
  - `Abilities::options( string $slug, array $config ): array` with keys `enabled` (bool, after callable and the `wp_sockets_abilities_enabled` filter), `namespace`, `prefix`, `only` (list of keys).
  - `Abilities::names( string $slug, array $config ): array`, key to full name, limited by `only`. Keys and suffixes: `describe` → `describe-settings`, `get` → `get-settings`, `update` → `update-settings`, `undo` → `undo-settings-change`, `reset` → `reset-settings`.
  - `Abilities::can( string $slug )`, the shared `permission_callback` body. Returns `WP_Error( 'wp_sockets_abilities_disabled', …, array( 'status' => 403 ) )` when the page's abilities are not enabled at that moment, `false` when the user lacks the page's capability or `manage_options`, else `true`.
  - All five abilities are registered in this task, with their final names, schemas and annotations. The `update`, `undo` and `reset` callbacks are one-line stubs returning `WP_Error( 'wp_sockets_not_implemented' )` until Tasks 6 and 7 replace them.
  - `Abilities::read_values( string $slug ): array`, id to schema-form value for every visible, non-secret field, defaults filled in. Tasks 6 and 7 use it for return values and comparisons.
  - Callbacks `Abilities::describe( string $slug )` and `Abilities::get( string $slug, array $input )`.

- [ ] **Step 1: Write the failing test `tests/abilities-read.php`**

```php
require __DIR__ . '/lib.php';
use WPSockets\Core\{Abilities, Core};
fx_reset();
$pages = Core::instance()->get_pages();
fx_seed( 'fx_basic_settings', array( 'title' => 'T', 'enabled' => '1', 'license_key' => 'LK', 'api_key' => 'SECRET', 'wipe' => true ) );
$all = array_map( function ( $a ) { return $a->get_name(); }, array_values( wp_get_abilities() ) );
check( 'five abilities for fx-basic', 5 === count( preg_grep( '#^fx-basic-settings/#', $all ) ) );
check( 'none for a page without abilities', array() === preg_grep( '#^fx-off/#', $all ) );
check( 'prefix and only respected', in_array( 'fx-multi/a-update-settings', $all, true ) && in_array( 'fx-multi/b-get-settings', $all, true ) && ! in_array( 'fx-multi/b-update-settings', $all, true ) );
$get = wp_get_ability( 'fx-basic-settings/get-settings' );
check( 'clashing page did not take the name', 'fx-basic' === $get->get_meta_item( 'wp_sockets_page' ) );
check( 'empty namespace gives no names', array() === Abilities::names( 'fx-symbols', $pages['fx-symbols'] ) );
check( 'disabled by callable registers nothing', array() === preg_grep( '#^fx-legacy/#', $all ) );
check( 'default namespace comes from the option id', 'fx-basic-settings' === Abilities::options( 'fx-basic', $pages['fx-basic'] )['namespace'] );
$ann = $get->get_meta_item( 'annotations' );
check( 'get is readonly and in REST', true === $ann['readonly'] && true === $get->get_meta_item( 'show_in_rest' ) );
$v = $get->execute( array() )['values'];
check( 'stored value read', 'T' === $v['title'] );
check( 'string boolean read as boolean', true === $v['enabled'] );
check( 'defaults filled in', 3 === $v['count'] && 'a' === $v['mode'] );
check( 'excluded, secret and schema-less fields absent', ! isset( $v['license_key'] ) && ! isset( $v['wipe'] ) && ! array_key_exists( 'api_key', $v ) && ! isset( $v['blob'] ) );
check( 'get limited to requested fields', array( 'title' ) === array_keys( $get->execute( array( 'fields' => array( 'title' ) ) )['values'] ) );
$e = $get->execute( array( 'fields' => array( 'license_key' ) ) );
check( 'asking for an excluded field is refused', is_wp_error( $e ) && 'wp_sockets_field_excluded' === $e->get_error_code() );
$d   = wp_get_ability( 'fx-basic-settings/describe-settings' )->execute( array() );
$ids = wp_list_pluck( $d['fields'], 'id' );
$by  = array_column( $d['fields'], null, 'id' );
check( 'describe lists visible fields only', in_array( 'title', $ids, true ) && ! in_array( 'license_key', $ids, true ) && ! in_array( 'wipe', $ids, true ) );
check( 'describe gives limits and choices', 10 === $by['count']['max'] && array( 'a', 'b', 'c' ) === $by['mode']['choices'] );
check( 'describe marks the secret', false === $by['api_key']['readable'] && true === $by['api_key']['has_value'] && ! isset( $by['api_key']['default'] ) );
fx_seed( 'fx_basic_settings', 'corrupted' );
check( 'non-array option reads as defaults', 'Hello' === $get->execute( array() )['values']['title'] );
add_filter( 'wp_sockets_abilities_enabled', '__return_false' );
$off = Abilities::can( 'fx-basic' );
check( 'filter switches a page off', is_wp_error( $off ) && 'wp_sockets_abilities_disabled' === $off->get_error_code() );
remove_filter( 'wp_sockets_abilities_enabled', '__return_false' );
fx_user( 'editor' );
check( 'editor refused', false === Abilities::can( 'fx-basic' ) && is_wp_error( $get->execute( array() ) ) );
update_option( 'fx_legacy_enabled', '1' );
check( 'page capability alone is not enough', false === Abilities::can( 'fx-legacy' ) );
finish();
```

- [ ] **Step 2: Run it.** Expected: fatal, class `Abilities` not found.

- [ ] **Step 3: Implement the config and naming.** Namespace cleaning: lowercase, replace runs of characters outside `a-z0-9` with one dash, trim dashes. An empty namespace, or any name already registered, means the page registers nothing and is reported with `_doing_it_wrong( 'wp_sockets_register_page', … )` naming the page and the ability. `only` entries that are not one of the five keys are ignored and reported. Report `Fields::unknown_exclusions()` and schema-less custom types the same way, once per page. A page registered after `wp_abilities_api_init` has fired with abilities enabled is reported too, and is not exposed.

- [ ] **Step 4: Implement registration, `describe` and `get`.** Category slug is the namespace, label the page title, registered once per namespace. Every ability gets `'meta' => array( 'show_in_rest' => true, 'annotations' => …, 'wp_sockets_page' => $slug )`, `permission_callback` calling `Abilities::can()`, and schemas built from the visible definitions. Describe returns `array( 'page' => array( 'slug', 'title' ), 'fields' => list )`; each field has `id`, `type`, `label`, `help`, `group`, `readable`, plus `default` (non-secrets), `has_value` (secrets only), and `choices`, `min`, `max`, `step`, `max_length`, `schema` (custom types) where set.

- [ ] **Step 5: Run it and the earlier suites.** Expected: all checks pass, lint clean, `debug.log` holds only the expected `_doing_it_wrong` notices for `fx-clash`, `fx-symbols`, `fx-broken` and the `no_such_field` typo.

- [ ] **Step 6: Commit** `feat: register describe and get abilities per page`.

---

### Task 6: History and update

**Files:**
- Create: `src/History.php`, `tests/abilities-update.php`
- Modify: `src/Abilities.php`

**Interfaces:**
- Consumes: `Abilities::read_values()`, `Values::*`, `Fields::visible()`.
- Produces:
  - `History::push( string $option_name, array $entry ): void`, `History::latest( string $option_name ): ?array`, `History::pop( string $option_name ): void`. Stored in option `{$option_name}_wp_sockets_history`, autoload off, trimmed to `apply_filters( 'wp_sockets_history_limit', 10, $option_name )` entries.
  - An entry: `array( 'time' => int, 'user' => int, 'ability' => 'update'|'reset', 'changes' => array( id => array( 'before' => mixed, 'after' => mixed ) ), 'secrets' => list of ids )`, values in schema form.
  - `Abilities::apply( string $slug, array $new_values, string $ability )`: validates, writes, records history, and returns `array( 'values' => …, 'previous' => …, 'changed' => … )` or a `WP_Error`. `$new_values` is id to schema-form value. Task 7's reset uses it.
  - Callback `Abilities::update( string $slug, array $input )`.

- [ ] **Step 1: Write the failing test `tests/abilities-update.php`**

```php
require __DIR__ . '/lib.php';
fx_reset();
fx_seed( 'fx_basic_settings', array( 'title' => 'T', 'license_key' => 'LK', 'legacy_key' => 'keep', 'blob' => 'raw' ) );
$up  = wp_get_ability( 'fx-basic-settings/update-settings' );
$ann = $up->get_meta_item( 'annotations' );
check( 'update is destructive and not idempotent', true === $ann['destructive'] && false === $ann['idempotent'] && false === $ann['readonly'] );
$r = $up->execute( array( 'values' => array( 'title' => 'New', 'count' => 7 ) ) );
check( 'returns changed, previous and values', array( 'title', 'count' ) === $r['changed'] && array( 'title' => 'T', 'count' => 3 ) === $r['previous'] && 'New' === $r['values']['title'] );
$o = get_option( 'fx_basic_settings' );
check( 'partial change keeps everything else', 'New' === $o['title'] && 'LK' === $o['license_key'] && 'keep' === $o['legacy_key'] && 'raw' === $o['blob'] );
$e = $up->execute( array( 'values' => array( 'title' => 'Again', 'count' => 99 ) ) );
check( 'one invalid value saves nothing', is_wp_error( $e ) && 'New' === get_option( 'fx_basic_settings' )['title'] );
$e = $up->execute( array( 'values' => array( 'license_key' => 'x' ) ) );
check( 'excluded field refused, not ignored', is_wp_error( $e ) && 'LK' === get_option( 'fx_basic_settings' )['license_key'] );
check( 'unknown field refused', is_wp_error( $up->execute( array( 'values' => array( 'nope' => 1 ) ) ) ) );
check( 'empty values refused', is_wp_error( $up->execute( array( 'values' => array() ) ) ) );
$r = $up->execute( array( 'values' => array( 'api_key' => 'S3' ) ) );
check( 'secret written but never returned', 'S3' === get_option( 'fx_basic_settings' )['api_key'] && array( 'api_key' ) === $r['changed'] && ! array_key_exists( 'api_key', $r['values'] ) && ! array_key_exists( 'api_key', $r['previous'] ) );
$h = get_option( 'fx_basic_settings_wp_sockets_history' );
check( 'two entries, secret recorded by id only', 2 === count( $h ) && array( 'api_key' ) === end( $h )['secrets'] && false === strpos( wp_json_encode( $h ), 'S3' ) );
$before = count( $h );
$r      = $up->execute( array( 'values' => array( 'title' => 'New' ) ) );
check( 'no-op change records nothing', array() === $r['changed'] && $before === count( get_option( 'fx_basic_settings_wp_sockets_history' ) ) );
for ( $i = 0; $i < 12; $i++ ) { $up->execute( array( 'values' => array( 'notes' => "n$i" ) ) ); }
check( 'history capped at 10', 10 === count( get_option( 'fx_basic_settings_wp_sockets_history' ) ) );
$r = $up->execute( array( 'values' => array( 'rows' => array( array( 'name' => 'a', 'qty' => 1 ) ) ) ) );
check( 'repeater replaced whole', array( array( 'name' => 'a', 'qty' => 1 ) ) === $r['values']['rows'] );
check( 'malformed repeater row refused', is_wp_error( $up->execute( array( 'values' => array( 'rows' => array( 'x' ) ) ) ) ) );
finish();
```

- [ ] **Step 2: Run it.** Expected: the annotations check passes; every later check fails with the Task 5 stub error.

- [ ] **Step 3: Implement `History`.** A stored value that is not an array, and entries without a `changes` array, are treated as absent.

- [ ] **Step 4: Implement `Abilities::apply()` and `update`.** `changed` compares schema-form values before and after with `===` after casting. The write goes through `update_option()`, so the Task 4 sanitizer runs as well; values passed to it are already validated. Excluded ids give `wp_sockets_field_excluded` (status 403), ids that are not fields `wp_sockets_field_unknown` (400). The input schema lists every writable field under `values`, with `additionalProperties => false` and `minProperties => 1`; property descriptions come from label and help.

- [ ] **Step 5: Run it and the earlier suites.** Expected: all pass, lint clean.

- [ ] **Step 6: Commit** `feat: add update ability with change history`.

---

### Task 7: Undo and reset

**Files:**
- Modify: `src/Abilities.php`
- Create: `tests/abilities-undo-reset.php`

**Interfaces:**
- Consumes: `History::latest()`, `History::pop()`, `Abilities::apply()`, `Abilities::read_values()`, `Values::defaults()`.
- Produces: callbacks `Abilities::undo( string $slug )` and `Abilities::reset( string $slug, array $input )`.

- [ ] **Step 1: Write the failing test `tests/abilities-undo-reset.php`**

```php
require __DIR__ . '/lib.php';
fx_reset();
$ns    = 'fx-basic-settings/';
$up    = wp_get_ability( $ns . 'update-settings' );
$undo  = wp_get_ability( $ns . 'undo-settings-change' );
$reset = wp_get_ability( $ns . 'reset-settings' );
$e     = $undo->execute( array() );
check( 'nothing to undo', is_wp_error( $e ) && 'wp_sockets_nothing_to_undo' === $e->get_error_code() );
$up->execute( array( 'values' => array( 'title' => 'One' ) ) );
$up->execute( array( 'values' => array( 'title' => 'Two', 'count' => 5 ) ) );
$r = $undo->execute( array() );
check( 'undo restores the latest change', array( 'title', 'count' ) === $r['restored'] && 'One' === $r['values']['title'] && 3 === $r['values']['count'] );
check( 'undo removes its entry and adds none', 1 === count( get_option( 'fx_basic_settings_wp_sockets_history' ) ) );
$r = $undo->execute( array() );
check( 'second undo steps back again', 'Hello' === $r['values']['title'] );
$up->execute( array( 'values' => array( 'title' => 'Mine' ) ) );
$o          = get_option( 'fx_basic_settings' );
$o['title'] = 'Changed on screen';
fx_seed( 'fx_basic_settings', $o );
$e = $undo->execute( array() );
check( 'undo refuses after an outside change', is_wp_error( $e ) && 'wp_sockets_undo_conflict' === $e->get_error_code() && array( 'title' ) === $e->get_error_data()['fields'] );
check( 'refused undo keeps history and value', 1 === count( get_option( 'fx_basic_settings_wp_sockets_history' ) ) && 'Changed on screen' === get_option( 'fx_basic_settings' )['title'] );
fx_reset();
$up->execute( array( 'values' => array( 'title' => 'With key', 'api_key' => 'K2' ) ) );
$r = $undo->execute( array() );
check( 'secret reported as not restored', array( 'title' ) === $r['restored'] && array( 'api_key' ) === $r['not_restored'] && 'K2' === get_option( 'fx_basic_settings' )['api_key'] );
update_option( 'fx_basic_settings_wp_sockets_history', 'garbage' );
check( 'corrupted history means nothing to undo', is_wp_error( $undo->execute( array() ) ) );
fx_reset();
fx_seed( 'fx_basic_settings', array( 'title' => 'X', 'count' => 9, 'license_key' => 'LK', 'wipe' => true, 'legacy_key' => 'keep' ) );
$r = $reset->execute( array( 'fields' => array( 'title' ) ) );
check( 'reset of one field', 'Hello' === $r['values']['title'] && 9 === $r['values']['count'] && array( 'title' => 'X' ) === $r['previous'] );
$r = $reset->execute( array() );
$o = get_option( 'fx_basic_settings' );
check( 'full reset returns visible fields to defaults', 3 === $r['values']['count'] );
check( 'full reset leaves excluded and legacy data alone', 'LK' === $o['license_key'] && true === $o['wipe'] && 'keep' === $o['legacy_key'] );
check( 'reset of an excluded field refused', is_wp_error( $reset->execute( array( 'fields' => array( 'license_key' ) ) ) ) );
$r = $undo->execute( array() );
check( 'reset can be undone', 9 === $r['values']['count'] );
foreach ( array( $undo, $reset ) as $a ) {
	$ann = $a->get_meta_item( 'annotations' );
	check( $a->get_name() . ' is destructive, not idempotent', true === $ann['destructive'] && false === $ann['idempotent'] );
}
finish();
```

- [ ] **Step 2: Run it.** Expected: every undo and reset check fails with the Task 5 stub error `wp_sockets_not_implemented`.

- [ ] **Step 3: Implement `undo`.** Take `History::latest()`. Compare, in schema form, each non-secret field's current value with the entry's `after`; any difference returns `wp_sockets_undo_conflict` (status 409) with `array( 'fields' => ids )` and changes nothing. Otherwise write the `before` values directly (not through `apply()`, so no entry is recorded), `History::pop()`, and return `values`, `restored`, `not_restored` (the entry's `secrets`). An empty history returns `wp_sockets_nothing_to_undo` (409).

- [ ] **Step 4: Implement `reset`.** Build the target from `Values::defaults()` for the requested ids, or for all visible fields, and pass it to `Abilities::apply( $slug, $target, 'reset' )`. A secret is reset to its default but, as in update, never appears in `values` or `previous`.

- [ ] **Step 5: Run it and the earlier suites.** Expected: all pass, lint clean.

- [ ] **Step 6: Confirm no stub is left:** `grep -n "wp_sockets_not_implemented" src/` prints nothing.

- [ ] **Step 7: Commit** `feat: add undo and reset abilities`.

---

### Task 8: REST round trip, version matrix and documentation

**Files:**
- Create: `tests/abilities-rest.php`
- Modify: `README.md`, `EXTENSIBILITY.md`, `composer.json` (`scripts.test` lists every test file)

**Interfaces:**
- Consumes: everything above.

- [ ] **Step 1: Write `tests/abilities-rest.php`**, exercising the real routes with `rest_do_request()` as an administrator, a user with only `edit_posts`, and logged out:

```php
// As administrator:
check( 'listed over REST', /* GET /wp-abilities/v1/abilities contains fx-basic-settings/get-settings */ );
check( 'get runs over GET', 200 === /* GET …/fx-basic-settings/get-settings/run */ );
check( 'update runs over POST', 200 === /* POST …/update-settings/run with input.values.title */ );
check( 'update refuses GET and DELETE', 405 === /* GET */ && 405 === /* DELETE */ );
check( 'invalid value is a 400 naming the field', 400 === $status && 'count' === $body['data']['field'] );
// As edit_posts user, then logged out:
check( 'refused without manage_options', in_array( $status, array( 401, 403 ), true ) );
// fx-legacy, enabled then disabled mid-run by changing fx_legacy_enabled:
check( 'switched off mid-request refuses to run', is_wp_error( wp_get_ability( 'fx-legacy/get-settings' )->execute( array() ) ) );
```

Write each placeholder as a real request; on WordPress 7.0 the run input is passed as `input`, as on later versions.

- [ ] **Step 2: Run the whole suite on three versions.**

```bash
for v in 7.0.9 7.1.5 7.2; do WP_ENV_CORE=WordPress/WordPress#$v npx wp-env start --update && composer test; done
```

Expected: every file ends in a full `RESULT`, and `debug.log` holds only the expected `_doing_it_wrong` notices. Fix any version difference in `src/`, not by weakening a check.

- [ ] **Step 3: Update `README.md`.** Correct the install command to `composer require andreilupu/wp-sockets`. Add a section "Abilities" with: the two config keys; the array form of `abilities`; the five ability names; the recommendation to set `namespace` explicitly; the `secret`, `schema`, `sanitize_callback` and `prepare_callback` socket keys; the `manage_options` requirement; that the three writing abilities are marked destructive and some clients ask for approval. Raise the stated WordPress requirement for abilities to 6.9, tested on 7.0 to 7.2.

- [ ] **Step 4: Update `EXTENSIBILITY.md`** with the filters `wp_sockets_abilities_enabled`, `wp_sockets_history_limit`, `wp_sockets_repeater_max_rows`, and how a custom socket type declares a `schema`.

- [ ] **Step 5: Final check.** `composer lint` clean; `git status` shows no stray files; the fixture loader is not referenced from `src/`.

- [ ] **Step 6: Commit** `docs: document abilities; test: REST round trip`.
