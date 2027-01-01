# Extending WP Sockets JS

The WP Sockets JS library is designed to be highly extensible, allowing developers to add custom socket types, modify data handling, and filter the application behavior.

## 1. Custom Sockets

Sockets are the building blocks of your admin page. You can register custom socket types to handle specific data inputs or UI elements.

### Registration

Sockets are registered via WordPress filters. The filter hook is dynamic based on the App ID and the socket type.

**Filter Hook:** `{appId}Sockets.socketType{Type}`

- `{appId}`: The ID of your application (e.g., `my_plugin_settings`).
- `{Type}`: The type of the socket, capitalized (e.g., `ColorPicker`).

### Example: Registering a Color Picker Socket

```javascript
import { addFilter } from '@wordpress/hooks';
import { ColorPicker } from '@wordpress/components';

const RenderColorPicker = ( original, socket ) => {
    // 'socket' contains the configuration passed from PHP
    return (
        <div className="my-color-picker-socket">
            <label>{ socket.label }</label>
            <ColorPicker
                color={ socket.value }
                onChangeComplete={ ( color ) => {
                    // Handle change
                } }
            />
        </div>
    );
};

addFilter(
    'my_plugin_settingsSockets.socketTypeColorPicker',
    'my-plugin/register-color-picker',
    RenderColorPicker
);
```

In your PHP configuration:

```php
'sockets' => [
    [
        'id' => 'main_color',
        'type' => 'colorPicker', // Matches the filter name
        'label' => 'Main Color',
    ],
]
```

### Loading your script

Your script must load after the package's script. The package's script handle carries its version, so do not write the handle in your code: `script_handle()` returns it. Here `my_plugin_sockets()` returns the package's object, as shown in [Usage](README.md#usage).

```php
add_action( 'admin_enqueue_scripts', function ( $hook ) {
    // The package loads its script only on the screen of the page: 'toplevel_page_' and the slug.
    if ( 'toplevel_page_my-plugin-settings' !== $hook ) {
        return;
    }

    wp_enqueue_script(
        'my-plugin-sockets',
        plugins_url( 'build/sockets.js', __FILE__ ),
        [ my_plugin_sockets()->script_handle(), 'wp-hooks', 'wp-components' ],
        '1.0.0',
        true
    );
} );
```

### Loading your script on a page of another plugin

To add a socket type to a page of another plugin, you need a field of that type on the page (see [Changing a page of another plugin](#changing-a-page-of-another-plugin)) and a script that renders it. You cannot use `script_handle()` of your own copy of the package: the other plugin may run on another version, with another handle. There are two ways.

**Depend on `wp-hooks` only**, and call `addFilter()` directly when your script runs, not inside an event handler. The package builds the screen when the DOM is ready, so a normal script of the page has run by then, whether it comes before or after the package's. Do not load it with `async`.

```php
add_action( 'admin_enqueue_scripts', function ( $hook ) {
    if ( 'toplevel_page_their-plugin-settings' !== $hook ) {
        return;
    }

    wp_enqueue_script(
        'my-addon-sockets',
        plugins_url( 'build/sockets.js', __FILE__ ),
        [ 'wp-hooks', 'wp-components' ],
        '1.0.0',
        true
    );
} );
```

**Or ask that plugin for its object.** If it offers a function that returns the object of its copy, use that object's `script_handle()` as a dependency.

The `{appId}` in the filter's name is the option id of that page: its `id`, or its slug if it has none.

## 2. Data Helpers

Data Helpers manage how data is fetched and saved. By default, the library uses `useOptionDataHelper` which saves to the WordPress Options API. You can override this to save to User Meta, Custom Tables, or external APIs.

If you bring your own store, set the page's `store` in PHP to a name of your own, such as `'store' => 'my_table'`. The PHP package then registers no setting, sanitizer or abilities for the page. Your store may save in any form. To use the package's rules in it, see [Helpers for a store of your own](README.md#helpers-for-a-store-of-your-own).

### Overriding the Data Helper

**Filter Hook:** `sockets_data_helper_{appId}`

### Example: Using User Meta

```javascript
import { addFilter } from '@wordpress/hooks';
import { useUserDataHelper } from '@wp-sockets/js'; // Assuming export

const replaceWithUserDataHelper = ( defaultHelper ) => {
    // You can return a custom hook or use one of the built-in ones
    return useUserDataHelper(); 
};

addFilter(
    'sockets_data_helper_my_plugin_settings',
    'my-plugin/use-user-meta',
    replaceWithUserDataHelper
);
```

## 3. Customizing the App

### Modes

Currently, the library supports `panel` and `tabs` modes. Future versions will allow registering custom modes via filters.

### Hooks

The library exports several hooks that you can use in your custom components:

- `useSocketSetup( appId )`: Checks if the app is ready.
- `useOptionDataHelper( appId )`: Hook for Options API.
- `useUserDataHelper( appId )`: Hook for User Meta API.

## 4. Abilities (PHP)

See [Abilities](README.md#abilities) for how to switch them on.

### Declaring a `schema` for a custom socket type

The PHP library knows nothing about a custom type, so abilities leave the field out until its socket declares a `schema`: a JSON Schema fragment for the value, with a `type`, as understood by `rest_validate_value_from_schema()`.

```php
[
    'id'                => 'main_color',
    'type'              => 'colorPicker',
    'label'             => 'Main Color',
    'schema'            => [
        'type'    => 'string',
        'pattern' => '^#[0-9a-fA-F]{6}$',
    ],
    'default'           => '#000000',
    'sanitize_callback' => 'sanitize_hex_color',
]
```

A socket with a `schema` is a custom type whatever its `type` is called. So a plugin can use the name of a built-in type, such as `color`, for a field of its own.

With a `schema`, saves from the settings screen are validated against it too; without one, nothing is validated. `sanitize_callback` runs in both cases, and what it returns is stored; if it returns `null` or a `WP_Error`, the field keeps its stored value. Without a `sanitize_callback` the value is stored as received: strings are not stripped of HTML.

A socket of a custom type is one field, also when it has `children`. The package cannot know whether they are fields the type renders or the shape of the rows it stores, so it does not treat them as fields of the page:

- Abilities do not list, read or write them on their own. To expose fields, put them in a `group`, a `dataform` or a tab without a `type`.
- What they write on the settings screen is stored as received, without validation.
- They count for the custom field itself, which abilities read and replace whole. If any child, at any depth, is `secret`, the whole field is write-only; if one is named in `exclude_from_abilities`, the whole field is excluded, with a notice.

### Filters

Add these before abilities are first used, for example when your plugin loads. The exception is `wp_sockets_page_config_{slug}`: add it before `init` priority 100.

| Filter | Arguments | Default | Use |
|---|---|---|---|
| `wp_sockets_abilities_enabled` | `$enabled`, `$page_slug`, `$config` | The page's config | Switch a page's abilities off. It cannot switch them on for a page without `abilities`. |
| `wp_sockets_history_limit` | `$limit`, `$option_name`, `$page_slug` | `10` | Number of changes kept for undo, per page. `0` keeps none. |
| `wp_sockets_repeater_max_rows` | `$max`, `$field_id` | `100` | Most rows a repeater accepts. |
| `wp_sockets_page_config_{slug}` | `$config` | None | Change one page, for example add a field to it. `{slug}` is the page's slug. |

```php
add_filter( 'wp_sockets_abilities_enabled', function ( $enabled, $page_slug ) {
    return 'my-plugin-settings' === $page_slug ? false : $enabled;
}, 10, 2 );
```

Like the page config filter, `wp_sockets_abilities_enabled` is applied to the pages of every plugin that have that slug.

### Changing a page of another plugin

The filter `wp_sockets_page_config_{slug}` receives the config of one page and returns it. It works for any page, with or without abilities. This example adds a field to the page `my-plugin-settings`:

```php
add_filter( 'wp_sockets_page_config_my-plugin-settings', function ( $config ) {
    $config['sockets'][] = [
        'id'      => 'my_addon_note',
        'type'    => 'text',
        'label'   => 'Note',
        'default' => '',
    ];

    return $config;
} );
```

Add your callback before `init` priority 100, when the package registers the settings: otherwise your change comes too late for the rules that saves are checked with. The filter is applied every time the package reads its pages, so a callback runs several times in a request. It should only change the config it receives. A return that is not an array is ignored, and the page keeps its config.

A callback may read settings through the object of the plugin that has the page. While a callback runs, the pages of the plugin whose page is being filtered are read without this filter. So the callback sees that page, and that plugin's other pages, without the changes that callbacks make. A field that another callback adds, for example, is not there. The pages of any other plugin, read through that other plugin's object, are filtered.

A plugin's object reaches its own pages only. If your add-on adds a field to another plugin's page, your own object cannot read it: `get_setting()` returns the fallback. Read the field through the object of the plugin that has the page, or with `get_option()`, which returns what is stored, without defaults. Code run through `wp eval` or another `eval()` is a caller of its own, and its object has no pages but those that such code registers.

If two plugins each have a page with the same slug, whatever their versions, the callback is applied to both pages. See [Two plugins, two versions](README.md#two-plugins-two-versions).
