# Storage standard: design

Date: 2026-12-31. Status: standard agreed with Andrei; this document records it and the calls made while writing it down.

## Intent

WP Sockets is meant to become a trusted framework for admin options, proposed to the WordPress community, with full extensibility: a plugin developer can create their own store, fields or sections. Before anyone else builds on it, the way the built-in stores save settings is fixed once, so that it does not have to change again.

## Principles (Andrei, 2026-12-31)

These hold for the whole framework and go into `PHILOSOPHY.md`:

1. **The JavaScript package stands alone.** A developer who wants only the screen, and codes their own way of storing values, installs `wp-sockets-js` and uses it. This is possible and documented.
2. **The Composer package is drop-in.** A developer who does not want to deal with saving drops the package into their plugin, writes a config, and uses it as it is.
3. **Plugins do not break each other.** Several plugins using the framework, or different versions of it, work side by side.
4. **Use what WordPress already has.** DataViews and DataForms are part of the core vision. Wherever WordPress or its ecosystem already offers a tool, the framework uses it instead of building its own.

## Goals

- One written standard for what a built-in store holds: the stored type, the cleared value and the cleaning of every built-in field type.
- The standard is enforced on every page that uses a built-in store, with or without abilities.
- A developer reads settings back in that form, with defaults applied, through one function.
- A custom store can use the same rules if it wants to, through public functions.

## Non-goals

- Enforcing anything on a custom store. It saves however its author likes.
- Making the user meta store work on the PHP side. Same rules, later pull request.
- Any change to the JavaScript package: the custom store filter, the message for a refused value, the bundled script.
- The package's own REST route, version-safe loading, the build pipeline. They are separate pieces of work (see Roadmap).

## Anti-goals

- A stored format that depends on whether `abilities` is on.
- A custom store being forced through the package's validation.
- Stored data being rewritten by a package update alone. A value is only cleaned when something writes it.

## The standard

A built-in store holds one flat object per page, keyed by field id. Groups, tabs and `dataform` containers store nothing themselves.

| Field type | Stored as | Cleared | Cleaning on save |
|---|---|---|---|
| `text` | string | `""` | `sanitize_text_field()` (new) |
| `textarea` | string | `""` | `sanitize_textarea_field()` (new) |
| `number` | int, or float if it has a fraction | `null` | numeric, within `min` and `max` |
| `integer` | int | `null` | a whole number |
| `checkbox`, `toggle`, `boolean` | `true` or `false` | `false` | none needed |
| `select`, `radio`, `toggleGroup` | the matching choice, with its type | `""` | one of `choices` |
| `email`, `url` | string | `""` | `sanitize_email()`, `esc_url_raw()` |
| `color`, `date`, `datetime` | string | `""` | `sanitize_text_field()` |
| `password` | string, as typed | `""` | none: cleaning would change it |
| `repeater` | list of rows, each keyed by child id | `[]` | each child by its own rule, at most 100 rows |
| custom type | whatever its `schema` allows | by schema | its `schema`, else stored as received |

Rules around it:

- A field's own `sanitize_callback` replaces the built-in cleaning. This is how a developer keeps HTML, CSS or code, for example with `wp_kses_post`.
- An invalid value from the settings screen is not stored: that field keeps its stored value and the rest of the save goes through. Abilities reject the whole call.
- Unknown incoming keys are dropped. Keys already stored that no field declares are kept.

Everything in the table except the two rows marked new is what `main` does after the abilities merge.

## Approaches

1. **Write the standard down and tighten the code in place (chosen).** The field definitions and sanitizers from the abilities work already implement nearly all of it. The change is the text cleaning, a `store` page setting, public read and helper functions, the written contract and tests that pin it.
2. **Make the standard opt-in per page.** Rejected by Andrei's goal: the format must not depend on a switch, because a developer who flips it later changes stored types on live sites.
3. **A PHP store interface that every store, custom ones included, must implement.** Rejected by Andrei: the standard is for built-in stores, and custom stores must stay free ("I don't want to get over people's creativity").

## Decisions

### Text cleaning

- `text` goes through `sanitize_text_field()`, `textarea` through `sanitize_textarea_field()`, in every place the built-in sanitizer of a field runs today: saves from the settings screen, ability writes, undo, reset. The same for `text` and `textarea` children of a repeater.
- Not touched: `select`, `radio`, `toggleGroup` (the value must match a choice), `password`, custom types, strings inside a custom `schema`, and any field with its own `sanitize_callback`.
- An ability write whose text is changed by cleaning is stored cleaned and reported as stored, the way a field's own `sanitize_callback` already works. It is not rejected.
- These WordPress functions do more than strip tags: a lone `<` is stored as `&lt;`, and percent-encoded octets such as `%20` are removed. That is accepted (principle 4: use WordPress's own tools), and the README says so next to the way out, `sanitize_callback`.
- On the settings screen the script sends the whole option, so the first save after the update cleans every `text` and `textarea` field of the page, touched or not. The README's upgrade notes say so.

### The `store` page setting

- A page config may carry `'store'`. Default: `'option'`, the only store the PHP package implements today.
- Any other value means the developer brings their own store, and the package steps aside for that page: it registers no setting and no sanitizer, and no abilities. If `abilities` is set on such a page, a notice is logged once (`_doing_it_wrong`) and none are registered.
- The value is passed to the script in the init config as `store`, for the JavaScript package to use later.

### Reading settings

Two functions, next to `wp_sockets_register_page()` in `src/functions.php`:

- `wp_sockets_get_settings( string $slug ): array` returns every field of the page in schema form: typed as in the table, defaults applied, secrets included (this is the plugin's own code). Undeclared stored keys are not returned.
- `wp_sockets_get_setting( string $slug, string $field_id, $fallback = null )` returns one field, or `$fallback` if the page or the field does not exist.
- For a page whose `store` is not `option` the package cannot read anything: a notice is logged and the functions return `array()` and `$fallback`.

### Helpers for a custom store

Named after the two callbacks WordPress's REST API uses, so they can be dropped into a custom route:

- `wp_sockets_validate_settings( string $slug, array $incoming )` returns `true`, or a `WP_Error` (`wp_sockets_invalid_value`) whose data names each refused field and the reason. Strict, like abilities.
- `wp_sockets_sanitize_settings( string $slug, array $incoming, array $stored = array() ): array` returns what a save from the settings screen would store: valid fields cleaned, an invalid field keeps its value from `$stored`, unknown keys dropped.
- Both work for any registered page, whatever its `store`. Nothing calls them unless the developer does.

## Left to the builder

- Where the read and helper functions live internally, as long as the four public functions have the signatures above.
- How the tests are split across files. They follow the existing wp-env scripts in `tests/`.

## Open, to be decided by Andrei

- Whether the extra types (`toggle`, `boolean`, `integer`, `email`, `url`, `password`, `color`, `date`, `datetime`, `radio`, `toggleGroup`) are built in anywhere on a page, or only inside a `dataform` as on `main`. Until decided, the scoping on `main` stays.

## Roadmap after this pull request

Agreed order; each is its own piece of work with its own design:

2. JavaScript extension registry: fields, stores, sections; the custom store filter; documentation for using the JavaScript package alone (principle 1).
3. Newest-version-wins loading of the PHP package (principle 3).
4. The package's own save route: page capability, per-field errors, options out of the site settings response (principle 2).
5. Build pipeline and CI: the bundled script built from the published npm version, tests run on every push.
