# WP Sockets Core

A modern, React-powered framework for building WordPress Admin Pages. This library bridges the gap between PHP and React, allowing you to define admin interfaces declaratively while handling all the complexity of asset management, React mounting, and data persistence.

## Installation

With Composer:

```bash
composer require andreilupu/wp-sockets:^0.2@alpha
```

The `@alpha` flag is needed while the package has only alpha releases.

Or copy the package's folder into your plugin. It needs no build step and no Composer.

Either way, your plugin loads the package by requiring its file `wp-sockets.php`. This is also needed when your plugin uses Composer's autoloader.

## Examples

For complete working examples demonstrating both Composer and NPM integration methods, see the [wp-sockets-examples](https://github.com/andreilupu/wp-sockets-examples) repository. Its PHP examples still show the functions from before 0.2.0-alpha.1 and will follow: until then, load and call the package as described here.

## Usage

### 1. Load the Library

The file `wp-sockets.php` returns an object, and everything you do with the package goes through that object. Keep it in a small function of your own, so that every file of your plugin can reach it:

```php
function my_plugin_sockets() {
    static $sockets;
    if ( null === $sockets ) {
        $file = __DIR__ . '/vendor/andreilupu/wp-sockets/wp-sockets.php';
        if ( ! is_file( $file ) && class_exists( '\Composer\InstalledVersions' ) ) {
            $file = \Composer\InstalledVersions::getInstallPath( 'andreilupu/wp-sockets' ) . '/wp-sockets.php';
        }
        $sockets = require $file;
    }
    return $sockets;
}
```

Change the first path if you copied the folder somewhere else.

The second path is only for a site whose plugins are themselves installed by Composer. There the package sits in the site's `vendor` folder, not in your plugin's. Composer installs one version for the whole site, so every plugin on that site runs that one version, and the [isolation between versions](#two-plugins-two-versions) does not apply. Each plugin still has its own pages.

Use `require`, never `require_once`. PHP's `require_once` returns the object only the first time the file is loaded, and `true` after that. Another file of your plugin may have loaded it before. Requiring the file more than once is safe: every file of your plugin gets the same object, the one of your plugin. The exception is a plugin or theme that WordPress does not find in its own folders, such as a linked theme: [see below](#two-plugins-two-versions).

The `require` must be in a file of the plugin itself, as in the function above. The package knows whose pages they are by the file that holds the `require`. Code that is not in a file, such as code run by `wp eval` or another `eval()`, is a caller of its own: its object does not have your plugin's pages.

In the examples below, `$sockets` is this object.

### 2. Register an Admin Page

Call `register_page()` on the `init` hook to define your admin page and its components ("sockets"). There is nothing else to start: registering a page is enough.

```php
add_action( 'init', function() {
    $sockets = my_plugin_sockets();

    $sockets->register_page( 'my-plugin-settings', [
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
                        'type'  => 'checkbox',
                        'label' => 'Enable Feature',
                    ]
                ]
            ]
        ]
    ] );
} );
```

The first argument is the page's slug, a string. The second is the page's config. It must be an array: anything else is a `TypeError`.

The main keys of the config:

| Key | Use |
|---|---|
| `page_title`, `menu_title` | Required. Without them the page is not registered, and a line is written to the PHP error log. |
| `capability` | The capability a user needs to open the page. Default `manage_options`. |
| `mode` | `panel` or `tabs`. Default `panel`. |
| `id` | The name of the option the values are stored in. Default: the slug. |
| `sockets` | The page's fields and the containers they sit in. |
| `store` | Where the values are kept. Default `option`. See [The `store` setting](#the-store-setting). |
| `assets_url` | The URL of the package's `assets` folder. The package finds this URL by itself. Set the key only if it finds the wrong one, for example when the package is symlinked during development. An empty value, or one that is not a string, is ignored. |
| `abilities`, `exclude_from_abilities` | See [Abilities](#abilities). |

For example, `assets_url` for a package installed by Composer:

```php
'assets_url' => plugin_dir_url( __FILE__ ) . 'vendor/andreilupu/wp-sockets/assets',
```

## Advanced Usage

### Custom Socket Types

You can register custom socket types using JavaScript hooks. See [EXTENSIBILITY.md](EXTENSIBILITY.md) for details.

### Data Helpers

By default, settings are saved to the WordPress Options API. To save to User Meta or custom tables instead, set the page's [`store`](#the-store-setting) and bring your own store: see [EXTENSIBILITY.md](EXTENSIBILITY.md#2-data-helpers).

## Abilities

A page can expose its settings as [WordPress Abilities](https://developer.wordpress.org/apis/abilities-api/), so that AI assistants, MCP servers and REST clients can read and change them. It is off unless the page asks for it.

```php
$sockets->register_page( 'my-plugin-settings', [
    'page_title'             => 'My Plugin',
    'menu_title'             => 'My Plugin',
    'abilities'              => [ 'namespace' => 'my-plugin' ], // or true
    'exclude_from_abilities' => [ 'license_key', 'danger_zone' ],
    'sockets'                => [ /* ... */ ],
] );
```

### Config keys

- `abilities`: `false`, an empty array or absent registers nothing. `true` registers all five abilities with default names. A non-empty array switches them on too, and takes:
  - `enabled`: a boolean, or a callable returning one. Default `true`. For a callable, pass a closure. A string that names a function is called as well, so never pass a stored value here: cast it to a boolean first.
  - `namespace`: the part before the slash. Default: the page's option id (`id`, else the slug), lowercased, with anything but `a-z0-9` turned into dashes.
  - `prefix`: put before each ability's name, for several pages in one namespace.
  - `only`: which to register, out of `describe`, `get`, `update`, `undo`, `reset`.
  - `public`: `false` registers them without the `public` flag, which tells clients such as MCP servers that an ability is meant for them (WordPress 7.1 and later; 7.0 ignores it). Default `true`. It is a hint, not access control, and the abilities stay available over REST.
- `exclude_from_abilities`: ids of fields, including those nested in a group, dataform or tab, and of these containers themselves (everything inside is excluded). A child of a repeater or of a custom type cannot be excluded on its own: naming one excludes the whole field it belongs to, and any page field with the same id. Ids are compared as strings, so `123` and `'123'` are the same.

Set `namespace` explicitly. Ability names are public once your plugin ships, and the default changes if the option id does.

If one of a page's names is already registered, none of that page's abilities are registered. Register pages on `init`: a page registered after abilities have initialised gets none. Both cases are reported with `_doing_it_wrong()`, as are entries of `exclude_from_abilities` that name nothing, and fields excluded because a child was named.

### The five abilities

| Name | Does |
|---|---|
| `{namespace}/describe-settings` | Lists the fields with their types, defaults and limits |
| `{namespace}/get-settings` | Returns current values, of all fields or of those named in `fields` |
| `{namespace}/update-settings` | Changes the fields given in `values`; all or nothing, and repeaters are replaced whole |
| `{namespace}/undo-settings-change` | Puts back the values from before the latest change |
| `{namespace}/reset-settings` | Returns fields to their defaults: those named in `fields`, or all that are not secret |

With a `prefix`, the names are `{namespace}/{prefix}-get-settings` and so on.

All five require the page's `capability` **and** `manage_options`, which the page's Save button needs too.

`update`, `undo` and `reset` are marked destructive, because they overwrite stored values. Some clients ask the user for approval before running them.

### Which fields abilities see

Only fields the package can give a type:

- Built in, wherever the field sits on the page, also in a repeater: `text`, `textarea`, `number`, `integer`, `checkbox`, `toggle`, `boolean`, `select`, `radio`, `toggleGroup`, `email`, `url`, `password`, `color`, `date`, `datetime`, `repeater`.
- Custom types that declare a `schema`. A field with its own `schema` is always a custom type, whatever its `type` is called: this is how you use one of the names above for a field of your own.

A field of any other type without a `schema` is left out. A repeater with a child of such a type is left out as a whole.

The fields inside a `group`, a `dataform` or a tab without a `type` are seen like any others. The `children` of a custom type are not exposed on their own: see [EXTENSIBILITY.md](EXTENSIBILITY.md).

A `number` or `integer` can always be set to `null`, and a `select` or `radio` to `''`, whatever the default: that is how a field is cleared.

### Socket keys

| Key | Use |
|---|---|
| `secret` | `true` makes the field write-only through abilities: they can change it, never read it. The settings REST endpoint (`/wp/v2/settings`) still returns the value to users with `manage_options`. A repeater or custom type with a secret child is write-only as a whole. On a container it applies to every field inside that does not set its own. A `password` field is secret by default, also with a `schema` of its own: set `false` to make it readable. |
| `schema` | JSON Schema of a custom type's value. It makes the field a custom type, whatever its `type` is called; an empty one counts as absent. `choices`, `min`, `max`, `maxLength` and `step` are then ignored when a value is checked, which is reported with `_doing_it_wrong()`. See [EXTENSIBILITY.md](EXTENSIBILITY.md). |
| `sanitize_callback` | Replaces the built-in sanitizer, on ability writes and settings-screen saves. Receives the value in schema form and returns the form to store; return `null` or a `WP_Error` to reject it. A repeater's own callback must return rows that match its schema; another stored shape is possible for each child, or for a field that is not a repeater. A repeater's own callback handles the whole value: its children's callbacks are then not called. A callback that cannot be called is ignored and reported with `_doing_it_wrong()`; so is a `prepare_callback`. |
| `prepare_callback` | Turns the stored value back into schema form, for a `sanitize_callback` that stores another shape. |

Text is stored as it was typed: escape it on output, or set a `sanitize_callback` such as `'sanitize_text_field'`. See [Text is stored as typed](#text-is-stored-as-typed).

A stored value that cannot be read back in schema form, because `prepare_callback` does not convert what `sanitize_callback` stored, reads as the field's default. For a field that is not secret, a change made through abilities from a value that reads as the default to such a value shows as "no change" and writes no history.

### Undo

- Undo covers changes made through abilities, per page. Saves from the settings screen are not recorded.
- It refuses, and changes nothing, if a value in the change has been altered since. If the old values could not be written, it returns an error and keeps the change, so it can be tried again.
- Undo writes the old value back the way any write is stored, so a `sanitize_callback` runs on it again. The exception is a value that was stored in another form than abilities read it in: an older spelling such as `"1"` for `true`, a shape that a `prepare_callback` converts, or repeater rows with keys that no child declares. Undo puts such a value back exactly as it was stored, without checking or sanitizing it again.
- The values of secrets are never recorded, so undo cannot bring a secret back. A reset therefore leaves secrets alone unless `fields` names them.
- A reset skips fields that already read as their default: it neither rewrites their stored value nor adds defaults for fields never saved.
- The last 10 changes of each page are kept, also when pages share an option id (filter: `wp_sockets_history_limit`).

Two pages of one plugin may share one option id: each page's abilities and undo history cover that page's fields only.

### Security

**Who can call them.** A caller needs the page's `capability` and `manage_options`, the same as saving the settings screen. Abilities act as the signed-in user, over REST with an application password or a cookie and nonce.

**What an AI client can do.** With `abilities` on, an AI client connected as an administrator can change every field you did not exclude. Text the client reads on the way, such as a page, a comment or an email, can try to steer it. So decide per field:

- Exclude fields where a wrong value does damage outside your plugin: values printed as HTML, CSS or JavaScript, URLs used for redirects or remote requests, email recipients, roles and capabilities, payment and licence data.
- Mark credentials `secret`. Only a `password` field is secret by default; an API key in a `text` field is returned by `get-settings` unless you mark it.
- Consider leaving abilities off until the site owner switches them on: give `enabled` a closure that reads a setting of your own.
- `only` can limit a page to `describe` and `get`.

**What every signed-in user can see.** WordPress lists registered abilities, with their input and output schemas, to any user who can `read`, a subscriber included. For your pages that shows field ids, labels, help text, limits and the values of `choices`. It never shows stored values, and never the default of a secret field: a `default` keyword anywhere in a secret custom type's `schema` is left out too, also from what `describe-settings` returns. Everything else in a `schema` you write is listed as written. Do not build `choices`, labels or a `schema` from private data.

**What `secret` covers.** It keeps a value out of ability results, errors and the undo history, and a write to a secret is always reported as a change, whatever was stored. It does not hide the value from the settings screen or from `/wp/v2/settings`, which return the whole option to users with `manage_options`. On pages that share an option id, mark the field on every page that declares it.

**What the undo history holds.** The values before and after each change, for up to 10 changes per page, in an option that is not autoloaded and that no ability or REST route returns. Where a value was stored in another form than abilities read it in, the stored form is kept too: repeater rows with keys that abilities never return, or the full value behind a `prepare_callback` that masks it. Mark a field `secret` to keep its values out. Entries recorded before a field became `secret` stay until newer changes push them out.

**Stored text.** Text is stored as typed, so a user without `unfiltered_html`, such as a site administrator on multisite, can store markup. Escape on output, or set a `sanitize_callback`.

### Errors

Errors have stable codes: `wp_sockets_abilities_disabled`, `wp_sockets_field_excluded`, `wp_sockets_field_unknown`, `wp_sockets_invalid_value`, `wp_sockets_nothing_to_undo`, `wp_sockets_undo_conflict` and `wp_sockets_undo_failed`. Core checks the input against the ability's schema first, so a wrong type or an out-of-range value can return `ability_invalid_input` instead.

`wp_sockets_abilities_disabled` is returned over REST. A PHP caller using `execute()` sees core's `ability_invalid_permissions`.

## Saving from the settings screen

Every page, with or without abilities, has its saves validated field by field. A field with an invalid value keeps its stored value and the save still succeeds. Values are cast to the field's type, and text is stored as typed: see [Stored format](#stored-format). A socket's `sanitize_callback` runs, and a value it rejects also keeps the stored one. The callbacks of a repeater's children run too, unless the repeater has its own `sanitize_callback`, which then handles the whole value.

A field of a custom type without a `schema` is not validated: it is stored as received, or as its `sanitize_callback` returns it. A key that no socket declares is stored as received, and stored keys that were not sent are kept. The same goes for a key in a repeater row that no child declares; what is not a row is dropped. Abilities do not return such row keys and refuse to write them. A write of the rows a repeater already stores, such as sending back what was read, leaves them as they are. Any other write to the repeater replaces its rows whole and so removes such keys. It is reported as a change, also when the rows read the same as before, and undoing it puts the keys back, unless the repeater is secret: a secret's old value is never recorded. A repeater with a `sanitize_callback` or `prepare_callback` of its own is stored on every write. Every other value is written when it is sent, also when it reads the same as before.

This applies to pages that use the `option` store, and only to saves through the settings REST endpoint (`/wp/v2/settings`). Your plugin's own `update_option()` calls are stored as given, except when made from a hook during such a save.

Options are registered in a settings group of their own, `wp_sockets`.

## Stored format

A page's values are stored as one flat array, keyed by field id. Groups, tabs and `dataform` containers store nothing themselves. Each field has a fixed form, with or without `abilities`:

| Field type | Stored as | Cleared | Cleaning on save |
|---|---|---|---|
| `text` | string | `""` | as typed, no cleaning |
| `textarea` | string | `""` | as typed, no cleaning |
| `number` | int, or float if it has a fraction | `null` | numeric, within `min` and `max` |
| `integer` | int | `null` | a whole number, within `min` and `max` |
| `checkbox`, `toggle`, `boolean` | `true` or `false` | `false` | none needed |
| `select`, `radio`, `toggleGroup` | the matching choice, with its type | `""` | one of `choices` |
| `email`, `url` | string | `""` | `sanitize_email()`, `esc_url_raw()` |
| `color`, `date`, `datetime` | string | `""` | `sanitize_text_field()` |
| `password` | string | `""` | as typed, no cleaning |
| `repeater` | list of rows, each keyed by child id | `[]` | each child by its own rule, at most 100 rows |
| custom type | whatever its `schema` allows | by schema | its `schema`, else stored as received |

These types are built in wherever the field sits: at the top level, in a group, a tab or a `dataform`, and in a repeater. A field with its own `schema` is a custom type, whatever its `type` is called.

- A field's own `sanitize_callback` replaces the built-in cleaning, and decides the stored form.
- An invalid value from the settings screen is not stored: the field keeps its stored value and the rest is saved. A repeater counts as one field: one invalid child value keeps all its stored rows. Abilities refuse the whole call.
- Keys already stored that no field declares are kept.
- A key that is sent but that no field declares is stored as received by the settings screen, refused by abilities and dropped by `sanitize_settings()`.
- An update of the package alone never rewrites stored data. A value is cleaned when something writes it.

### Where it applies

- **The `option` store**, which is the default: always, for saves from the settings screen and for abilities. Your own `update_option()` calls are not checked.
- **A store of your own**: not at all. Save what you like. If you want the same rules, use the [helpers](#helpers-for-a-store-of-your-own); nothing calls them for you.

### Text is stored as typed

Nothing is stripped from `text`, `textarea` or `password` values, or from strings in a custom `schema`: they may hold HTML, CSS, code or keys. Escape them on output, for example with `esc_html()`. A field that wants cleaning sets a `sanitize_callback`:

```php
[
    'id'                => 'company_name',
    'type'              => 'text',
    'label'             => 'Company name',
    'sanitize_callback' => 'sanitize_text_field',
]
```

### The `store` setting

A page's `store` says where its values are kept. The default, `'option'`, is the only store the PHP package has. Any other value means that you bring your own:

```php
$sockets->register_page( 'my-plugin-settings', [
    'page_title' => 'My Plugin',
    'menu_title' => 'My Plugin',
    'store'      => 'my_table',
    'sockets'    => [ /* ... */ ],
] );
```

For such a page the package registers no setting, no sanitizer and no abilities. Setting `abilities` on it is reported with `_doing_it_wrong()`. The value is passed to the script as `store`. The script bundled with this version does not use it yet: it saves through `/wp/v2/settings` whatever the `store`, and the page's option is not registered there, unless another page shares it. So the screen of such a page cannot save until its script comes with your own store.

Do not share an option id between pages with different stores. If another page of your plugin with the same id uses the `option` store, the option is registered for that page. The fields of the page with its own store can then be written through `/wp/v2/settings` too, unchecked, as keys that no field declares. This is reported with `_doing_it_wrong()`.

### Reading settings

`$sockets->get_settings( $slug )` returns every field of a page in the form above, with defaults applied. Secrets are included, so do not print the result. Stored keys that no field declares are left out.

```php
$settings = $sockets->get_settings( 'my-plugin-settings' );
if ( $settings['enable_feature'] ) { /* ... */ }
```

`$sockets->get_setting( $slug, $field_id, $fallback = null )` returns one field. The fallback is for a page or field that does not exist; a field that was never saved gives its default.

```php
$api_key = $sockets->get_setting( 'my-plugin-settings', 'api_key', '' );
```

Both take the page's slug, not its option id, and work once the page is registered. A stored value that cannot be read in the field's form gives the default; if your `sanitize_callback` stores another shape, add a `prepare_callback`. They return what a field's `prepare_callback` returns, so one that masks a secret masks it here too: read the stored value with `get_option()` then. For a page with a store of its own they report a notice and return an empty array and the fallback.

### Helpers for a store of your own

Both work for any registered page, whatever its `store`, and save nothing. They do not check permissions: do that in your route.

`$sockets->validate_settings( $slug, $incoming )` is strict, like abilities. It returns `true`, or a `WP_Error` whose data has `fields`, the id of each refused field with the reason. A key that no field declares is refused too. A `sanitize_callback` runs during the check, because it may refuse the value.

```php
$valid = $sockets->validate_settings( 'my-plugin-settings', (array) $request->get_json_params() );
if ( is_wp_error( $valid ) ) {
    return $valid; // $valid->get_error_data()['fields'] is [ 'count' => 'count must be ...' ]
}
```

`$sockets->sanitize_settings( $slug, $incoming, $stored = [] )` is lenient, like the settings screen. It returns `$stored` with the valid fields of `$incoming` cleaned and put over it. An invalid field keeps its value from `$stored`, and keys that no field declares are dropped, in repeater rows too.

```php
$values = $sockets->sanitize_settings( 'my-plugin-settings', (array) $request->get_json_params(), my_table_read() );
my_table_write( $values );
```

## Two plugins, two versions

Several plugins on one site can use this package, and each may ship a different version of it. Every plugin runs on exactly the version it shipped. An update of one plugin does not change which version another one runs on. This works because each release has a PHP namespace of its own, and its script and style handles carry the version. Your code does not name that namespace, so updating the package does not mean editing your code for it.

This holds from 0.2.0-alpha.1 on. Releases before it are not isolated from each other.

Two plugins that ship the same version share one copy. Its code comes from the plugin that loads first. If the other plugin uses Composer's autoloader, classes loaded later can come from that plugin's folder instead: for a tagged release this is the same code. Each plugin still has its own object and its own pages.

A plugin's object reaches only that plugin's pages. For a page of another plugin, `get_settings()` returns an empty array and `validate_settings()` an error, as for a page that does not exist. So an add-on cannot read the page of the plugin it extends through its own object: use the object of that plugin, or `get_option()`.

What happens when two plugins claim the same thing does not depend on their versions:

| Clash | What happens |
|---|---|
| The same option | The later plugin's page is refused: no setting, no screen, no abilities that run. |
| The same slug, different options | The later plugin's page has no menu entry and no script. It keeps its setting and abilities. |
| An ability name that is taken | The later plugin's page has no abilities. |
| A page with a store of its own, whose option id is the other plugin's setting | That page has no screen, whichever plugin came first. |

Each gives one notice, which names the page and, for the first, second and fourth, its plugin. "Later" is the order in which the plugins first called `register_page()`. The details are [below](#when-two-plugins-claim-the-same-option-or-slug).

To avoid a clash, start your slugs and option ids with the name of your plugin. A plugin that extends another plugin's page uses the filter [`wp_sockets_page_config_{slug}`](EXTENSIBILITY.md#changing-a-page-of-another-plugin), and registers no page of its own on that slug or option.

Isolation has costs:

- A fix does not spread. It reaches a site only when each plugin updates its own copy of the package, security fixes included.
- Several versions of the package may be loaded in one request.
- It holds for tagged releases only. Two plugins that install `dev-main` at different commits may carry the same version, and then both run on the code of whichever loads first.
- Several plugins that load the package through one shared file outside their own folders count as one plugin, and replace each other's pages. Put the `require` in a file of each plugin.
- A plugin or theme that WordPress does not find in its plugins, must-use plugins or theme folders is known by the folder of the file that holds the `require`. This applies to a linked plugin folder that WordPress does not know as a plugin, to a linked theme folder, and to a plugin that lives outside those folders. Files in different subfolders would then be different plugins, so keep the `require` in one file. Single-file plugins side by side in one such folder count as one plugin.
- Two plugins on one version whose folders have the same name, for example one in the plugins folder and one in the must-use plugins folder, have the same name in notices. If both lose the same page for the same reason, it is reported once.
- Two plugins that both register a page too late to get a setting, on one option that is nobody's setting, are both accepted without a notice. Neither has a setting for the other to be checked against, on `wp_loaded` either. Both pages then use that one option. See [below](#when-two-plugins-claim-the-same-option-or-slug) for when a page is late.

### When two plugins claim the same option or slug

One plugin does not know the fields of another, so two plugins cannot share an option or a screen. The first one keeps it. That is normally the plugin that registered a page first. The page that loses something is reported with `_doing_it_wrong()`, which shows when `WP_DEBUG` is on. The same message is reported once per request. A page that loses both its option and its ability names can get a notice for each.

**The same option.** The plugin that registered the option as a setting first keeps it. Every page of a later plugin that stores in that option is refused whole. It has no screen, no setting and no ability that can run. An ability that was already listed when the page was refused stays listed, but returns an error. There is one notice per page, which names the page, its plugin and the option.

**A page with a [store of its own](#the-store-setting) whose option id is a setting of another plugin.** It has no screen: no menu entry and no script. The bundled script saves under the option id whatever the `store`, so the screen would save into the other plugin's option. There is one notice, which names the page, its plugin and the option. This applies whichever plugin came first. The page is not refused: it stays a page, and `validate_settings()` and `sanitize_settings()` keep working. Give it an option id of its own.

Settings are registered on `init`, at priority 100, so register your pages before that. A page registered later is checked when `register_page()` runs. Every page that stores in an option is checked once more on `wp_loaded`, when all plugins have registered their settings: a page registered on `init` at priority 100 can come before the settings of another plugin, and is then refused on `wp_loaded`. After that it is decided: if a [`wp_sockets_page_config_{slug}`](EXTENSIBILITY.md#changing-a-page-of-another-plugin) filter added afterwards moves its `id` onto another plugin's option, it is not checked again. Registering the same slug again with an option that is free makes it a page again.

A page registered this late gets no setting of its own. Unless its option is already registered by the same plugin, its screen cannot save. A page registered after the admin menu was built, on `admin_menu` at priority 10, has no screen at all: no menu entry and no script.

Do not register your first page while WordPress initialises abilities, inside `wp_abilities_api_categories_init` or `wp_abilities_api_init`. Your plugin may then get no abilities, and the message may be WordPress's own, that the ability category is not registered, instead of the package's notice. Register pages on `init` or earlier.

For a page refused because of its option, the plugin's own code sees this:

| Call | Before the settings are registered | After the page is refused |
|---|---|---|
| `get_settings()` | The page's fields, with the values stored in the shared option | An empty array |
| `get_setting()` | The field's value from the shared option | The fallback you pass, not the field's default |
| `validate_settings()` | Checks as usual | A `WP_Error` |
| `sanitize_settings()` | Cleans as usual | `$stored` unchanged; `$incoming` is dropped |

**The same slug, with a different option.** The later plugin's page loses only its screen: it gets no menu entry and no script. Its setting and its abilities keep working. There is one notice, in admin requests, which names the page and its plugin. The same happens if any other plugin already has a top-level admin page with that slug.

Two plugins that each have a page with the same slug also share the filter name `wp_sockets_page_config_{slug}`. A callback on it is applied to the pages of both.

### Loading your own script after the package's

The script handle carries the version, so do not write it in your code. `$sockets->script_handle()` returns it: see [EXTENSIBILITY.md](EXTENSIBILITY.md#loading-your-script). `$sockets->version()` returns the version itself.

## Upgrading to 0.2.0-alpha.1

The package's functions are gone. You now reach it through the object that `wp-sockets.php` returns: see [Usage](#usage).

| Before | Now |
|---|---|
| `wp_sockets_register_page()`, `wp_sockets_get_settings()`, `wp_sockets_get_setting()`, `wp_sockets_validate_settings()`, `wp_sockets_sanitize_settings()` | The method of the same name without `wp_sockets_`, on the object `wp-sockets.php` returns |
| `wp_sockets_init()` | Nothing: registering a page is enough |
| `wp_sockets_init( $assets_url )` | The page config key `assets_url` |
| The namespace `WPSockets\Core` | Gone; a plugin names no namespace of the package |
| Script handle `wp-sockets-js`, style handle `wp-sockets-css` | `wp-sockets-js-<version>`, `wp-sockets-css-<version>`; ask `script_handle()` for the script's |
| Filter `wp_sockets_pages` | Filter `wp_sockets_page_config_{slug}`, for one page |

The methods take the same arguments as the functions did. `register_page()` is stricter: a config that is not an array is now a `TypeError`. Stored values do not change.

## Upgrading existing pages

Earlier versions stored what the settings screen sent, unchecked. These changes apply to every page, also without `abilities`:

- **Stored types change on the next save from the screen.** A `number` stored as `"7"` becomes `7`, a cleared one `null`; a `checkbox` stored as `"1"` becomes `true`; a `select` value takes the type of the choice it matches, so `"2"` becomes `2` if the choice is an integer. Check strict comparisons such as `'1' === $options['enabled']` in your code, or keep the old form with a `sanitize_callback`.
- **Invalid values are no longer stored.** The field keeps its stored value.
- **Text is still stored as typed**, HTML and code included.
- **The other field types are checked too, anywhere on a page.** `toggle`, `boolean`, `integer`, `radio`, `toggleGroup`, `email`, `url`, `password`, `color`, `date` and `datetime` follow the [Stored format](#stored-format). If your plugin has a custom type with one of these names, give its sockets a `schema` to keep it custom.
- **A field of a built-in type that also declares a `schema` is now a custom field.** Only the schema is checked. Its `choices`, `min`, `max` and `maxLength` and its children's callbacks no longer apply, and `describe-settings` no longer lists them. Remove the `schema`, or put the limits into it.
- **One invalid value in a repeater keeps the whole repeater.** If one child value breaks its field's rules, a save from the settings screen keeps the stored rows: none of the new rows are saved, and no error is shown. This now also applies to children of the types `toggle`, `boolean`, `radio`, `toggleGroup`, `integer`, `email`, `url`, `password`, `color`, `date` and `datetime`. Correct old rows that hold such a value first.
- **Abilities reach more fields**, on a page that has them on. Fields of those eleven types outside a `dataform`, and repeaters that contain them, used to be left out unless they had a `schema`. AI clients can now read and write them, so review `exclude_from_abilities`. A `password` is write-only everywhere, and a repeater or custom field that contains one is write-only as a whole, unless the `password` sets `'secret' => false`.
- **Some values are cleaned.** `email` and `url` values go through `sanitize_email()` and `esc_url_raw()`; `color`, `date` and `datetime` through `sanitize_text_field()`.
- **Keys that no socket declares are still kept**, in repeater rows too.
- **The settings group is `wp_sockets`, no longer `general`.** Saving Settings > General used to empty the options of WP Sockets pages. If your code passes the group to `settings_fields()` or `unregister_setting()`, change it.

## Running the tests

`composer lint` checks the code style. `composer test` runs that and the tests, in a WordPress site started with [wp-env](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/). `wp-env` must be installed globally, and it needs Docker:

```bash
npm install -g @wordpress/env
composer install
wp-env start
composer test
```

Some tests load a second version of the package beside the first. `composer test` makes the copies for that in `tests/.copies/`, which git ignores. To run one file by hand, make them first:

```bash
php tests/make-copies.php
wp-env run cli -- wp eval-file wp-content/wp-sockets-pkg/tests/fields.php
```

The copies do not follow your changes. After a change to the package, run `php tests/make-copies.php` again, or the tests use the old code for the second version.

`tests/versions.php` puts two plugins side by side and is run twelve times: against another version, against the same version from the same folder (`with-second`) and against the same version from a folder of its own (`with-third`), each in both load orders (`other-first` loads the rival plugin first) and each with and without the abilities listed before the settings are registered (`early-abilities`).

`tests/order.php` puts three plugins on two versions side by side, and needs the argument `with-trio`. It is run twice, with and without `early-abilities`.

`tests/window.php` registers the first page of one plugin just before another plugin registers its settings, and needs the argument `with-late`. It is run once.

The WordPress version is `core` in `.wp-env.json`; run `wp-env start --update` after changing it.

## Releasing

The version is written in several places: the constant `Sockets::VERSION`, the namespace in `wp-sockets.php` and in the PHP files of `src/` and `tests/`, and `composer.json`. `composer set-version` changes them all. It accepts a version such as `1.2.3`, optionally followed by `-alpha.N`, `-beta.N` or `-rc.N`, optionally followed by `-dev`. It also works on a copy of the package without `tests/`. If the files do not all carry the same namespace, it writes nothing, lists the files that differ from `src/Sockets.php` and exits with an error. If a run stops partway, run the same command again to finish it.

A release is two commits. This example releases `0.2.0-alpha.1`.

1. Set the version, commit, and tag the commit with `v` and the version:

   ```bash
   composer set-version -- 0.2.0-alpha.1
   composer dump-autoload
   composer test
   git commit -am "Release 0.2.0-alpha.1"
   git tag v0.2.0-alpha.1
   composer check-version
   ```

2. Straight after, set the next version with `-dev`, and commit. Otherwise an install of `dev-main` would carry the namespace of the release:

   ```bash
   composer set-version -- 0.2.0-alpha.2-dev
   composer dump-autoload
   git commit -am "Start 0.2.0-alpha.2"
   composer check-version
   ```

`composer dump-autoload` is needed each time because Composer's generated files still name the old namespace.

`composer check-version` checks that the steps were followed. On a tagged commit, the tag must be `v` and the version. On any other commit, the version must not be tagged yet. On every commit, it also fails if a PHP file of `src/`, `wp-sockets.php` or `composer.json` does not carry the namespace of `Sockets::VERSION`, for example after the constant was edited by hand. It lists those files; `composer set-version` with that version corrects them. It reads the tags of the repository it runs in. In a checkout without tags, such as a shallow clone, it reports OK even for a version that is already tagged, so fetch the tags first.

## Requirements

- PHP >= 7.4
- WordPress >= 6.0
- For [Abilities](#abilities): WordPress >= 6.9, tested on 7.0 to 7.2. On older versions the library works as usual and registers no abilities.
