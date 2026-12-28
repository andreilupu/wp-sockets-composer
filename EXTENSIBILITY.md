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

## 2. Data Helpers

Data Helpers manage how data is fetched and saved. By default, the library uses `useOptionDataHelper` which saves to the WordPress Options API. You can override this to save to User Meta, Custom Tables, or external APIs.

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

With a `schema`, saves from the settings screen are validated against it too; without one, nothing is validated. `sanitize_callback` runs in both cases, and what it returns is stored; if it returns `null` or a `WP_Error`, the field keeps its stored value. Without a `sanitize_callback` the value is stored as received, and strings are not stripped of HTML.

A custom type that renders `children` needs nothing for them: they are validated, and seen by abilities, as fields of their own types. If it stores a value under its own id too, that value needs a `schema` like any other. In a repeater, such a type without a `schema` still leaves the whole repeater out of abilities.

### Filters

Add these before abilities are first used, for example when your plugin loads.

| Filter | Arguments | Default | Use |
|---|---|---|---|
| `wp_sockets_abilities_enabled` | `$enabled`, `$page_slug`, `$config` | The page's config | Switch a page's abilities off. It cannot switch them on for a page without `abilities`. |
| `wp_sockets_history_limit` | `$limit`, `$option_name`, `$page_slug` | `10` | Number of changes kept for undo, per page. `0` keeps none. |
| `wp_sockets_repeater_max_rows` | `$max`, `$field_id` | `100` | Most rows a repeater accepts. |

```php
add_filter( 'wp_sockets_abilities_enabled', function ( $enabled, $page_slug ) {
    return 'my-plugin-settings' === $page_slug ? false : $enabled;
}, 10, 2 );
```
