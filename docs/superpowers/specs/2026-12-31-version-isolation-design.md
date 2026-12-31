# Version isolation for the PHP package: design

Status: proposal, for Andrei's approval. Date: 2026-12-31.

## Intent

Two plugins on one site may ship different versions of this package. Today that silently mixes them: Composer loads `src/functions.php` from the first plugin it sees and stops there (it loads a `files` entry once per package name and path, site-wide), while classes come from whichever autoloader answers first. A site can run one version's functions on another version's classes.

The framework's third promise is that plugins do not break each other. Andrei's decision (2026-12-31): copies are **isolated**, not "newest copy wins". His reason: if the newest copy ever removed something an older plugin used, that plugin would break on a site its author never sees.

So every plugin runs on exactly the version it shipped.

## Decisions already made by Andrei

- Isolate; do not load the newest copy for everyone.
- The framework does the isolating. A plugin developer needs no build step and no scoping tool.

## Goals

1. Two plugins with different versions of the package both work on one site, each on its own version, in either load order.
2. Two plugins with the same version share one copy without errors.
3. A plugin developer's code contains no version string, so updating the package needs no code change.
4. The package works when a plugin loads it through Composer's autoloader, and when the folder is simply copied into the plugin (promise 2).
5. Nothing about the stored format changes. The storage standard already makes stored values readable by every version.

## Non-goals

- "Newest copy wins" loading.
- Support for scoping tools (Strauss, PHP-Scoper). They still work; nothing is added for them.
- Isolating two copies of the JavaScript on one admin screen. A settings screen belongs to one page, and only that page's copy loads its script there (see "What copies share").
- Detecting two plugins that register the same page slug or option id. That conflict exists today and is unchanged.
- Multisite-specific behaviour.

## Anti-goals

- A plugin breaking because another plugin updated.
- A global function or class name that two versions both define.
- A release that forgets to change its namespace and so collides with the previous one.

## Costs, accepted

- **Fixes do not spread.** A bug or security fix reaches a site only when each plugin updates its own copy.
- **The developer API changes shape** (below). Only alpha versions exist, so this is the time.
- Several versions may be loaded on one site. The package is seven small classes; not measured.

## Approaches

1. **A namespace per release, stamped by the framework (chosen).** Each release's classes live in a namespace derived from its version. Two versions never share a class name, so PHP itself keeps them apart. Costs: a stamping step at release, and no global functions.
2. **Each plugin scopes its copy with a tool.** Same isolation, but every plugin needs a build step. Rejected by Andrei: it breaks "drop-in".
3. **Newest copy wins.** No duplication and fixes spread, but a newer copy must run every older plugin forever. Rejected by Andrei.

## Design

### The namespace

`WPSockets\V<version>`, where `<version>` is the package version with every character that is not a letter or digit replaced by `_`.

| Version | Namespace |
|---|---|
| `0.2.0-alpha.1` | `WPSockets\V0_2_0_alpha_1` |
| `1.0.0` | `WPSockets\V1_0_0` |
| `1.4.2` | `WPSockets\V1_4_2` |

Every PHP file in `src/` declares it. `WPSockets\Core` is gone.

The version has one source of truth: the constant `Sockets::VERSION` (below). The namespace, the Composer autoload key and the entry file must agree with it; a test fails when they do not.

The first version that ships this is `0.2.0-alpha.1`.

### The entry file and the API object

A new file at the package root, `wp-sockets.php`. A plugin requires it and gets that copy's API back:

```php
$sockets = require __DIR__ . '/vendor/andreilupu/wp-sockets/wp-sockets.php';

$sockets->register_page( 'my-plugin', [
    'page_title' => 'My Plugin',
    'menu_title' => 'My Plugin',
    'sockets'    => [ /* ... */ ],
] );
```

`wp-sockets.php`:

- registers an autoloader for its own namespace that maps to its own `src/` folder, so the package works without Composer's autoloader;
- returns the single `Sockets` object of that version;
- is safe to require more than once and from more than one path. When a second plugin ships the same version, the second require finds the class already loaded and returns the same object. The first copy's files serve both, which is harmless because the code is identical.

The returned object is an instance of the new class `Sockets`:

| Method | Replaces |
|---|---|
| `register_page( string $slug, array $config )` | `wp_sockets_register_page()` |
| `get_settings( string $slug ): array` | `wp_sockets_get_settings()` |
| `get_setting( string $slug, string $field_id, $fallback = null )` | `wp_sockets_get_setting()` |
| `validate_settings( string $slug, array $incoming )` | `wp_sockets_validate_settings()` |
| `sanitize_settings( string $slug, array $incoming, array $stored = array() ): array` | `wp_sockets_sanitize_settings()` |
| `version(): string` | new |
| `script_handle(): string` | new; the handle of this copy's script, for a plugin that enqueues its own script after it |

Behaviour of the five existing operations is unchanged; only how they are reached changes.

### What is removed

- `src/functions.php` and its `files` entry in `composer.json`. All `wp_sockets_*()` functions go, with no alias: an alias would be a global name two versions both define.
- `wp_sockets_init()`. Registering a page already initialises the package. Its one extra, a custom assets URL, becomes a page config key (next).

### Assets URL

- New page config key `assets_url`: the URL of the package's `assets` folder, for a symlinked or unusual install. It replaces `wp_sockets_init( $url )`. It is per page, so two plugins on the same version cannot overwrite each other's setting.
- The filter `wp_sockets_assets_url_{option}` and the default detection stay as they are.

### Composer

- `autoload.psr-4` maps the version's namespace to `src/`. Two versions have different keys, so two plugins' Composer autoloaders never answer for each other's classes.
- `autoload.files` is removed.
- A plugin that uses Composer's autoloader still requires `wp-sockets.php` to get the API object.

### What copies share, and why it is safe

| Shared name | Why it is safe |
|---|---|
| Option names, the `{option}_wp_sockets_history` options | They belong to the plugin's page, not to a version. The storage standard fixes their format. |
| Settings group `wp_sockets` | A label on `register_setting()`; several copies using it do not interact. |
| Ability names and categories | Built from the page's own namespace and prefix. A category is registered only if it does not exist yet. |
| Filters `wp_sockets_assets_url_{option}`, `wp_sockets_history_limit` | Filter names, not definitions; a plugin filters its own page. |
| The two REST filters | Each copy hooks its own `Settings` class, which only acts on options that copy registered. |
| `window.WPSockets` in the browser | A settings screen is one page, and only the copy that registered that page enqueues a script there. |

Made per version:

- Script handle `wp-sockets-js-<version>` and style handle `wp-sockets-css-<version>` (`<version>` as in `Sockets::VERSION`), so a page can never be served another version's file through a shared handle.

### Stamping a release

A script, `scripts/set-version.php`, run as `composer set-version -- <version>`:

- rewrites the namespace declaration and every `use` of it in `src/`, `tests/` and `wp-sockets.php`;
- rewrites `Sockets::VERSION` and the `autoload.psr-4` key in `composer.json`;
- refuses a version that is not valid semver.

A release is: run it, commit, tag. The tagged commit is what Composer installs, so it carries the stamped namespace.

Between releases the branch keeps the namespace of the version it will become. Two plugins that both install `dev-main` at different commits are therefore not isolated from each other; isolation is promised for tagged releases, and the README says so.

### Tests

Run on the existing wp-env site, in the existing style.

- **Consistency:** every file in `src/` declares the namespace derived from `Sockets::VERSION`; `composer.json` and `wp-sockets.php` agree.
- **Two versions side by side:** the test makes a second copy of the package in a temporary folder, stamps it with another version using the same code `set-version` uses, and requires both entry files, in both orders. Each registers a page. Checked: the two API objects are different classes; each sees only its own page; both pages have their setting, their abilities and their own script handle; a value written through one copy is read correctly by the other copy's plugin through its own object when both declare the same field type (the stored format is shared); no notice or warning is logged.
- **Same version from two paths:** requiring a second copy with the same version returns the same object and declares nothing twice.
- **No Composer autoloader:** the package loads through `wp-sockets.php` alone.
- **`set-version`:** a round trip to another version and back leaves the tree unchanged; an invalid version is refused.
- The fixture loader requires `wp-sockets.php`. The nine existing test files reach the package through the API object and the stamped namespace; their checks are otherwise unchanged and all still pass.

### Documentation

- README: installation and usage rewritten around `require` and the returned object; "Upgrading" gains the list of removed functions and their replacements; a short section "Two plugins, two versions" with the costs above.
- `PHILOSOPHY.md`, promise 3: says how it is kept (a namespace per release) and that fixes do not spread.
- `EXTENSIBILITY.md`: examples updated.

## Left to the builder

- How `Sockets` is split from `Core` internally (a thin facade over the existing classes is enough).
- The exact text of notices and README sections.
- Whether the autoloader in `wp-sockets.php` is a closure or a small class, as long as nothing global is defined outside the version's namespace.

## Constraints this puts on later work

- **The package's own save route (item 4):** REST routes must be per page, so two copies never register the same route.
- **Build pipeline and CI (item 5):** CI runs the consistency test; the release checklist is `set-version`, commit, tag. The bundled script's file is per copy already.

## Calls made in this document, for Andrei to check

1. The namespace form `WPSockets\V0_2_0_alpha_1`, derived from the version.
2. The entry file is named `wp-sockets.php` and returns an object; the class is called `Sockets`.
3. Method names on that object: the old function names without the `wp_sockets_` prefix.
4. All global `wp_sockets_*()` functions are removed with no alias.
5. `wp_sockets_init( $assets_url )` is replaced by a page config key `assets_url`.
6. Script and style handles carry the version; `script_handle()` gives a plugin the name.
7. The release is stamped by a script and committed, so the namespace changes in every file at every release.
8. Isolation is promised for tagged releases only, not for `dev-main`.
9. The first version with this is `0.2.0-alpha.1`.
