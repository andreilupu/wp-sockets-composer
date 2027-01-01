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
