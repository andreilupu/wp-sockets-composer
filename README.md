# WP Sockets Core

A modern, React-powered framework for building WordPress Admin Pages. This library bridges the gap between PHP and React, allowing you to define admin interfaces declaratively while handling all the complexity of asset management, React mounting, and data persistence.

## Installation

```bash
composer require andreilupu/wp-sockets
```

## Examples

For complete working examples demonstrating both Composer and NPM integration methods, see the [wp-sockets-examples](https://github.com/andreilupu/wp-sockets-examples) repository.

## Usage

### 1. Initialize the Library

In your plugin's `init` hook (or `plugins_loaded`), initialize the library.

```php
use function WPSockets\Core\wp_sockets_init;

add_action( 'init', function() {
    // Basic initialization
    wp_sockets_init();
    
    // OR with custom assets URL (useful for symlinked local development)
    // wp_sockets_init( plugin_dir_url( __FILE__ ) . 'vendor/andreilupu/wp-sockets/assets' );
} );
```

### 2. Register an Admin Page

Use `wp_sockets_register_page` to define your admin page and its components ("sockets").

```php
use function WPSockets\Core\wp_sockets_register_page;

add_action( 'init', function() {
    wp_sockets_register_page( 'my-plugin-settings', [
        'page_title' => 'My Plugin Settings',
        'menu_title' => 'My Plugin',
        'capability' => 'manage_options',
        'mode'       => 'panel', // 'panel' or 'tabs'
        'sockets'    => [
            [
                'id'    => 'general_section',
                'type'  => 'group',
                'label' => 'General Settings',
                'children' => [
                    [
                        'id'    => 'api_key',
                        'type'  => 'text',
                        'label' => 'API Key',
                    ],
                    [
                        'id'    => 'enable_feature',
                        'type'  => 'checkbox', // Assuming checkbox type exists or will exist
                        'label' => 'Enable Feature',
                    ]
                ]
            ]
        ]
    ] );
} );
```

## Advanced Usage

### Custom Socket Types

You can register custom socket types using JavaScript hooks. See [EXTENSIBILITY.md](EXTENSIBILITY.md) for details.

### Data Helpers

By default, settings are saved to the WordPress Options API. You can override this to save to User Meta or custom tables.

## Abilities

A page can expose its settings as [WordPress Abilities](https://developer.wordpress.org/apis/abilities-api/), so that AI assistants, MCP servers and REST clients can read and change them. It is off unless the page asks for it.

```php
wp_sockets_register_page( 'my-plugin-settings', [
    'page_title'             => 'My Plugin',
    'menu_title'             => 'My Plugin',
    'abilities'              => [ 'namespace' => 'my-plugin' ], // or true
    'exclude_from_abilities' => [ 'license_key', 'danger_zone' ],
    'sockets'                => [ /* ... */ ],
] );
```

### Config keys

- `abilities`: `false` or absent registers nothing. `true` registers all five abilities with default names. An array takes:
  - `enabled`: a boolean, or a callable returning one. Default `true`.
  - `namespace`: the part before the slash. Default: the page's option id (`id`, else the slug), lowercased, with anything but `a-z0-9` turned into dashes.
  - `prefix`: put before each ability's name, for several pages in one namespace.
  - `only`: which to register, out of `describe`, `get`, `update`, `undo`, `reset`.
- `exclude_from_abilities`: ids of fields, including those nested in a group or dataform, and of groups and dataforms themselves (everything inside is excluded). A repeater's child cannot be excluded on its own: exclude the repeater, or mark the child `secret`.

Set `namespace` explicitly. Ability names are public once your plugin ships, and the default changes if the option id does.

If one of a page's names is already registered, none of that page's abilities are registered. Register pages on `init`: a page registered after abilities have initialised gets none. Both cases are reported with `_doing_it_wrong()`.

### The five abilities

| Name | Does |
|---|---|
| `{namespace}/describe-settings` | Lists the fields with their types, defaults and limits |
| `{namespace}/get-settings` | Returns current values, of all fields or of those named in `fields` |
| `{namespace}/update-settings` | Changes the fields given in `values`; all or nothing, and repeaters are replaced whole |
| `{namespace}/undo-settings-change` | Puts back the values from before the latest change |
| `{namespace}/reset-settings` | Returns fields to their defaults, all or those named in `fields` |

With a `prefix`, the names are `{namespace}/{prefix}-get-settings` and so on.

All five require the page's `capability` **and** `manage_options`, which the page's Save button needs too.

`update`, `undo` and `reset` are marked destructive, because they overwrite stored values. Some clients ask the user for approval before running them.

### Which fields abilities see

Only fields the package can give a type:

- Built in: `text`, `textarea`, `number`, `checkbox`, `select`, `repeater`.
- For fields of a `dataform`, direct or in a group inside it, also: `toggle`, `boolean`, `radio`, `toggleGroup`, `integer`, `email`, `url`, `password`, `color`, `date`, `datetime`. These are not built in for the children of a repeater, even one inside a `dataform`: a `toggle` or `email` child there needs a `schema`, or the repeater is left out.

Any other type needs a `schema`, or it is left out. A repeater with a child that has no type is left out as a whole.

### Socket keys

| Key | Use |
|---|---|
| `secret` | `true` makes the field write-only through abilities: they can change it, never read it. The settings REST endpoint (`/wp/v2/settings`) still returns the value to users with `manage_options`. A repeater with a secret child is write-only as a whole. A `password` field is **not** secret unless you mark it. |
| `schema` | JSON Schema of a custom type's value. See [EXTENSIBILITY.md](EXTENSIBILITY.md). |
| `sanitize_callback` | Replaces the built-in sanitizer. Receives the value in schema form and returns the form to store; return `null` or a `WP_Error` to reject it. A repeater's own callback must return rows that match its schema; another stored shape is possible for each child, or for a field that is not a repeater. |
| `prepare_callback` | Turns the stored value back into schema form, for a `sanitize_callback` that stores another shape. |

A string in a custom `schema` is not stripped of HTML unless the socket sets `sanitize_callback`.

A stored value that cannot be read back in schema form, because `prepare_callback` does not convert what `sanitize_callback` stored, reads as the field's default. For a field that is not secret, a change made through abilities from a value that reads as the default to such a value shows as "no change" and writes no history.

### Undo

- Undo covers changes made through abilities, per page. Saves from the settings screen are not recorded.
- It refuses, and changes nothing, if a value in the change has been altered since.
- The values of secrets are never recorded, so undo cannot bring a secret back. A full reset also returns secret fields to their defaults.
- The last 10 changes are kept per option id, so pages that share one share that limit (filter: `wp_sockets_history_limit`).

Two pages may share one option id: each page's abilities and undo history cover that page's fields only.

### Errors

Errors have stable codes: `wp_sockets_abilities_disabled`, `wp_sockets_field_excluded`, `wp_sockets_field_unknown`, `wp_sockets_invalid_value`, `wp_sockets_nothing_to_undo` and `wp_sockets_undo_conflict`. Core checks the input against the ability's schema first, so a wrong type or an out-of-range value can return `ability_invalid_input` instead.

`wp_sockets_abilities_disabled` is returned over REST. A PHP caller using `execute()` sees core's `ability_invalid_permissions`.

## Saving from the settings screen

Every page, with or without abilities, has its saves validated field by field. A field with an invalid value keeps its stored value and the save still succeeds. Values are sanitized: HTML is stripped from `text` and `textarea` fields, unless the socket has its own `sanitize_callback`. A field of a custom type without a `schema` is stored as received, and its `sanitize_callback` is not called (this does not apply to a repeater's children, whose callbacks do run). Unknown keys inside repeater rows are dropped. Keys that are not fields of the page are not added, and ones already stored are kept.

This applies only to saves through the settings REST endpoint (`/wp/v2/settings`). Your plugin's own `update_option()` calls are stored as given, except when made from a hook during such a save.

## Requirements

- PHP >= 7.4
- WordPress >= 6.0
- For [Abilities](#abilities): WordPress >= 6.9, tested on 7.0 to 7.2. On older versions the library works as usual and registers no abilities.
