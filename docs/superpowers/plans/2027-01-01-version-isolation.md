# Version Isolation Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every plugin runs on exactly the version of `andreilupu/wp-sockets` it shipped: two versions on one site never share a class, a function or a script handle, and a plugin reaches the package through an object returned by an entry file.

**Architecture:** Every PHP file of a release declares a namespace derived from `Sockets::VERSION`, so PHP itself keeps versions apart. A new root file, `wp-sockets.php`, registers an autoloader for that namespace and returns the one `Sockets` object of that version, a thin facade over the existing classes; the namespaced `wp_sockets_*()` functions go. A release is stamped by `scripts/set-version.php`, and the same stamping code makes the second copy that the tests load beside the first.

**Tech Stack:** PHP 7.4+, Composer (PSR-4), WordPress 6.9 to 7.2 in wp-env, PHPCS 3 with WPCS 3.

**Spec:** `docs/superpowers/specs/2026-12-31-version-isolation-design.md`. Read it before any task; this plan does not repeat its reasoning.

## Global Constraints

- PHP floor stays 7.4: no `match`, no named arguments, no union types, no constructor promotion, no `readonly`.
- The namespace is `WPSockets\V<version>`, `<version>` being the package version with every character that is not a letter or digit replaced by `_`. On this branch the version is `0.2.0-alpha.1-dev` and the namespace `WPSockets\V0_2_0_alpha_1_dev` (Ruling 1). `WPSockets\Core` is gone.
- `Sockets::VERSION` is the one source of truth. The namespace, the `autoload.psr-4` key and `wp-sockets.php` agree with it; `tests/consistency.php` fails when they do not.
- The shipped files (`src/`, `wp-sockets.php`) define no function, class or constant outside the version's namespace. No `wp_sockets_*()` function, no alias.
- The `@package` tag of every PHP file is `WPSockets`.
- Accepted versions match `/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(-(alpha|beta|rc)\.(0|[1-9]\d*))?(-dev)?$/D`.
- Names that copies share do not change: option names, `{option}_wp_sockets_history`, the settings group `wp_sockets`, ability names and categories, the filters `wp_sockets_assets_url_{option}`, `wp_sockets_history_limit`, `wp_sockets_abilities_enabled`, `wp_sockets_repeater_max_rows`, the error codes, `window.WPSockets`. The stored format does not change.
- A plugin's code contains no version string and never names the versioned namespace. The documents show `require`, never `require_once`, for `wp-sockets.php`.
- Tests are plain PHP files using `check()` and `finish()` from `tests/lib.php`, run with `wp eval-file`. A new test file starts with a header docblock and `require __DIR__ . '/lib.php';` and ends with `finish();`; the code blocks in this plan leave those three out. `tests/` is not linted. `.wp-env.json` does not change in this plan.
- **Running a test file** (on this machine; wait 3 seconds after editing a PHP file; use the global `wp-env`, never `npx wp-env`):

```bash
export DOCKER_CONFIG=/private/tmp/claude-501/s/676296176595/scratchpad/dockercfg DOCKER_HOST=unix:///Users/andreilupu/.colima/default/docker.sock
cd /Users/andreilupu/workspace/web/wp-sockets/wp-sockets-composer
wp-env run cli -- wp eval-file wp-content/wp-sockets-pkg/tests/<name>.php 2>/dev/null | grep -E "FAIL|RESULT"
```

  A passing file prints one `RESULT: n/n` line with equal numbers and no `FAIL` line. No `RESULT` line means a fatal error: run again without the `grep`.
- **The regression run** is the nine existing files, and it must pass at the end of every task. Their checks change only where a task says so, and their counts never do: `baseline` 4, `fields` 108, `values` 74, `settings` 55, `standard` 37, `abilities-read` 59, `abilities-update` 57, `abilities-undo-reset` 62, `abilities-rest` 22 (478).

```bash
for t in baseline fields values settings standard abilities-read abilities-update abilities-undo-reset abilities-rest; do wp-env run cli -- wp eval-file wp-content/wp-sockets-pkg/tests/$t.php 2>/dev/null | grep -E "FAIL|RESULT"; done
```

- `vendor/bin/phpcs` reports no error at the end of every task.
- Work on branch `feature/version-isolation`. One commit per task. Never push, never switch branches.

## Rulings

Decisions this plan made where the spec leaves a choice, or contradicts itself or the code.

1. **The branch carries `0.2.0-alpha.1-dev`.** The spec says a branch never keeps a released namespace; stamping `0.2.0-alpha.1` and tagging it is the owner's release step, not a task.
2. **The functions to remove are namespaced, not global.** Today they are `WPSockets\Core\wp_sockets_*()`; the spec calls them global. They go all the same, with `Core::set_assets_url()`.
3. **`Sockets` is a final class with a static `instance()`; the five function bodies move into it unchanged.** `Core` keeps the pages and the hooks, and `Core::register_socket()` keeps its name. The autoloader is a static closure, registered only when that version's `Sockets` class is not loaded yet: the smallest thing that is safe from two paths.
4. **Notices name the method that was misused, with `__METHOD__`.** The function they named is gone, and the namespace in the name says which copy speaks.
5. **`wp_sockets_page_config_{slug}` is applied each time the pages are read, with one argument; a result that is not an array is ignored.** That is where `wp_sockets_pages` was applied, so a callback added late still counts.
6. **Two existing tests change beyond the removed functions.** `tests/settings.php` and `tests/standard.php` used `wp_sockets_pages` to narrow the pages, and `standard.php` names the handle `wp-sockets-js`; they use a test-only helper and `script_handle()` instead. Their checks are unchanged.
7. **Stamping replaces text and never re-encodes `composer.json`.** The code is in `scripts/lib.php`, namespace `WPSockets\Dev` (never shipped, never stamped). Version numbers have no leading zeros, so two spellings cannot give two namespaces for one release.
8. **"On a tag" means a tag points at `HEAD`** (`git tag --points-at HEAD`), so the check needs no CI variable.
9. **The second copy lives in `tests/.copies/`, made on the host by `php tests/make-copies.php`.** It is git-ignored and already inside the folder the site mounts under `wp-content`, so `.wp-env.json` stays as it is. The load-order switch is an extra argument to `wp eval-file`, which the fixture reads from `$_SERVER['argv']`. The copy is loaded in every test run, the regression run included.
10. **Another copy's setting is a registered setting in group `wp_sockets` that this copy did not register. "First" is the copy whose first `register_page()` came first,** because that call is what hooks a copy in.
11. **A slug refusal removes the screen only.** The admin menu exists only in admin requests and cannot say whose page it holds. So any earlier admin page with the slug refuses the later page's menu entry and script, while its setting and abilities, which collide with nothing, stay in every request. This narrows the spec's "a refused page gets no menu entry, no setting, no abilities and no script" for a page refused for its slug alone. A page refused for its option gets none of the four, in every request.
12. **The shared-format test registers its two pages after `init`.** The spec wants one option read by a page of each copy, which its own refusal rule forbids for registered settings; pages registered late are never settings, and reading needs none.
13. **Abilities listed before `init` priority 100 are not unregistered when their page is refused; they refuse to run.** The refusal is only known at priority 100.
14. **PHPCS checks PHP files only, and three sniffs are off for `scripts/`.** Otherwise `scripts/build.js` fails the run, and a command-line script cannot print, write a file or call git.
15. **`assets_url` counts only as a non-empty string;** anything else falls back to the detection.
16. **The final run covers WordPress 6.9, 7.0.9, 7.1.5 and 7.2 through `.wp-env.override.json`,** which is git-ignored, so `.wp-env.json` is untouched.

## Review Focus

Inputs the spec does not name that are most likely to bite. Each has a test in the task shown.

1. **Abilities listed before the refusal is known** (an MCP plugin reads them early on `init`): the abilities of a page refused afterwards answer with an error and read nothing. Task 6, the `early-abilities` run.
2. **A copy's hooks run twice** (`register_settings()` or `register_admin_pages()` called again): a copy never refuses its own page. Task 6.
3. **A `wp_sockets_page_config_{slug}` callback that returns nothing:** the page keeps its config. Task 3.
4. **A version whose namespace starts like the current one** (`0.2.0-alpha.1-dev` to `0.2.0-alpha.1`, `alpha.1` to `alpha.10`), or with a trailing newline, a capital or a leading zero: the round trip is exact, the bad ones are refused. Task 4.
5. **`assets_url` with a trailing slash, empty, or not a string:** no `//` in the script URL; the last two fall back to the detection. Task 2.

## File Structure

| File | Responsibility |
|---|---|
| `wp-sockets.php` (new) | Entry file: autoloader for this version, returns the `Sockets` object. |
| `src/Sockets.php` (new) | `VERSION`, and the seven public methods a plugin calls. |
| `src/Core.php` | Pages, hooks, assets; the per-page filter, the per-version handles, the refusals. |
| `src/functions.php` (deleted) | |
| `scripts/lib.php` (new) | Version format, namespace, stamping, copying, the release check. Dev only. |
| `scripts/set-version.php`, `scripts/check-version.php` (new) | The two commands. |
| `tests/consistency.php`, `tests/entry.php`, `tests/release.php`, `tests/versions.php` (new) | One file per concern. |
| `tests/make-copies.php`, `tests/fixture/other-pages.php` (new), `tests/fixture/loader.php` | The second copy and how it is loaded. |

## Not in this plan

- The documents of the JavaScript package (another repository) that mention the PHP names, and the `wp-sockets-examples` repository.
- The package's own save route. Constraint from the spec: REST routes are per page, so two copies never register the same route.
- The build pipeline and CI. CI will run `tests/consistency.php` and `composer check-version`, which needs the tags fetched.
- Bundling the new JavaScript build: `assets/` stays as it is.
- Tagging `v0.2.0-alpha.1`.

---

### Task 1: A namespace per release

**Files:**
- Create: `src/Sockets.php`, `tests/consistency.php`
- Modify: every PHP file in `src/`, `tests/` and `tests/fixture/` (namespace, imports, `@package`), `composer.json`

**Interfaces:**
- Consumes: nothing.
- Produces: namespace `WPSockets\V0_2_0_alpha_1_dev`; `final class Sockets` with `const VERSION = '0.2.0-alpha.1-dev'`, `public static function instance(): self`, `public function version(): string`, and a private constructor. The `wp_sockets_*()` functions still exist, in the new namespace, until Task 2.

- [ ] **Step 1: Write the failing test** `tests/consistency.php`

```php
use WPSockets\V0_2_0_alpha_1_dev\Sockets;

$root    = dirname( __DIR__ );
$version = Sockets::VERSION;
$ns      = 'WPSockets\\V' . preg_replace( '/[^A-Za-z0-9]/', '_', $version );
$named   = '/^namespace ' . preg_quote( $ns, '/' ) . ';$/m';

check( 'the version has the accepted form', 1 === preg_match( '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(-(alpha|beta|rc)\.(0|[1-9]\d*))?(-dev)?$/D', $version ) );
check( 'the API class is in the namespace of its version', $ns . '\\Sockets' === Sockets::class && $version === Sockets::instance()->version() );
foreach ( glob( $root . '/src/*.php' ) as $file ) {
	$code = file_get_contents( $file );
	check( basename( $file ) . ' declares that namespace', 1 === preg_match( $named, $code ) );
	check( basename( $file ) . ' has the unstamped @package tag', 1 === preg_match( '/^ \* @package WPSockets$/m', $code ) );
}
$composer = json_decode( file_get_contents( $root . '/composer.json' ), true );
check( 'composer.json maps that namespace, and no other, to src/', array( $ns . '\\' => 'src/' ) === $composer['autoload']['psr-4'] );
$map = require $root . '/vendor/composer/autoload_psr4.php';
check( "Composer's generated map agrees (else run composer dump-autoload)", isset( $map[ $ns . '\\' ] ) && 1 === count( preg_grep( '/^WPSockets\\\\/', array_keys( $map ) ) ) );
$stale = array();
foreach ( array_merge( glob( $root . '/src/*.php' ), glob( $root . '/tests/*.php' ), glob( $root . '/tests/fixture/*.php' ) ) as $file ) {
	if ( false !== strpos( file_get_contents( $file ), 'WPSockets\\Core' ) ) {
		$stale[] = basename( $file );
	}
}
check( 'no file names the old namespace', array() === $stale );
```

- [ ] **Step 2: Run it to verify it fails**

Run `consistency`. Expected: no `RESULT` line (`Class "WPSockets\V0_2_0_alpha_1_dev\Sockets" not found`).

- [ ] **Step 3: Create `src/Sockets.php`** with the class in Produces.

- [ ] **Step 4: Rename the namespace**

```bash
grep -rl 'WPSockets\\Core' src tests | xargs sed -i '' -e 's/@package WPSockets\\Core/@package WPSockets/' -e 's/WPSockets\\Core/WPSockets\\V0_2_0_alpha_1_dev/g'
```

In `composer.json` change the `autoload.psr-4` key `"WPSockets\\Core\\"` to `"WPSockets\\V0_2_0_alpha_1_dev\\"`, and add `"wp-env run cli -- wp eval-file wp-content/wp-sockets-pkg/tests/consistency.php"` at the end of `scripts.test`. Then run `composer dump-autoload`.

- [ ] **Step 5: Run the tests**

Run `consistency`: passes. Run the regression run: the nine counts. Run `vendor/bin/phpcs`: clean.

- [ ] **Step 6: Commit**

```bash
git add src tests composer.json
git commit -m "refactor: give the package a namespace derived from its version"
```

---

### Task 2: The entry file and the API object

**Files:**
- Create: `wp-sockets.php`, `tests/entry.php`
- Modify: `src/Sockets.php`, `src/Core.php` (`$assets_url`, `set_assets_url()`, `enqueue_scripts()`), `src/Fields.php` (`notice()`), `src/Settings.php` (class comment names `functions.php`), `composer.json`, `phpcs.xml.dist`, `tests/lib.php`, `tests/fixture/loader.php`, `tests/fixture/pages.php`, `tests/consistency.php`, `tests/standard.php`, `tests/abilities-read.php`, `tests/abilities-rest.php`, `tests/abilities-update.php`, `tests/abilities-undo-reset.php`
- Delete: `src/functions.php`

**Interfaces:**
- Consumes: the namespace, `Sockets::VERSION`, `Sockets::instance()`, `Sockets::version()` (Task 1).
- Produces:
  - `wp-sockets.php`, which returns `Sockets::instance()`.
  - On `Sockets`: `register_page( string $slug, array $config ): void`, `get_settings( string $slug ): array`, `get_setting( string $slug, string $field_id, $fallback = null )`, `validate_settings( string $slug, array $incoming )` (`true` or `\WP_Error`), `sanitize_settings( string $slug, array $incoming, array $stored = array() ): array`.
  - Page config key `assets_url` (string).
  - In `tests/lib.php`: `fx_sockets()`, the API object of the copy under test. The fixture keeps the same object in `$GLOBALS['fx_main']`.

- [ ] **Step 1: Write the failing test** `tests/entry.php`

```php
use WPSockets\V0_2_0_alpha_1_dev\{Core, Sockets};

$root   = dirname( __DIR__ );
$api    = fx_sockets();
$ns     = ( new ReflectionClass( $api ) )->getNamespaceName();
$handle = 'wp-sockets-js';
fx_reset();

// The entry file.
check( 'the entry file returns the API object, the same one each time', $api instanceof Sockets && $api === ( require $root . '/wp-sockets.php' ) && $api === $GLOBALS['fx_main'] );
$composer = false;
foreach ( spl_autoload_functions() as $loader ) {
	$composer = $composer || ( is_array( $loader ) && $loader[0] instanceof \Composer\Autoload\ClassLoader && isset( $loader[0]->getPrefixesPsr4()[ $ns . '\\' ] ) );
}
check( "the package loaded without Composer's autoloader", ! $composer && class_exists( $ns . '\\History' ) );
$loader = require $root . '/vendor/autoload.php';
check( "Composer's autoloader finds the same files, and the object is still the same", realpath( $loader->findFile( $ns . '\\Values' ) ) === realpath( $root . '/src/Values.php' ) && $api === ( require $root . '/wp-sockets.php' ) );

// Nothing outside the namespace.
check( 'no wp_sockets_ function is defined', array() === preg_grep( '/wp_sockets_/', get_defined_functions()['user'] ) );
check( 'functions.php and the init call are gone', ! is_file( $root . '/src/functions.php' ) && ! method_exists( Core::class, 'set_assets_url' ) );

// The API object.
check( 'it has the five operations and its version', array() === array_diff( array( 'register_page', 'get_settings', 'get_setting', 'validate_settings', 'sanitize_settings', 'version' ), get_class_methods( $api ) ) );
$callers = array();
$listen  = function ( $caller ) use ( &$callers ) {
	$callers[] = $caller;
};
add_action( 'doing_it_wrong_run', $listen );
$api->get_settings( 'fx-own' );
remove_action( 'doing_it_wrong_run', $listen );
check( 'a notice names the method that was misused', array( Sockets::class . '::get_settings' ) === $callers );

// The assets_url page setting.
$src = function ( string $slug, array $extra = array() ) use ( $api, $handle ) {
	$api->register_page( $slug, $extra + array( 'page_title' => $slug, 'menu_title' => $slug, 'sockets' => array() ) );
	wp_dequeue_script( $handle );
	wp_deregister_script( $handle );
	Core::instance()->enqueue_scripts( 'toplevel_page_' . $slug );
	return wp_scripts()->registered[ $handle ]->src ?? null;
};
$found = content_url( 'wp-sockets-pkg/assets/index.js' );
check( 'assets_url says where the script comes from, per page', 'https://a.example.test/assets/index.js' === $src( 'fx-assets-a', array( 'assets_url' => 'https://a.example.test/assets/' ) ) && 'https://b.example.test/x/index.js' === $src( 'fx-assets-b', array( 'assets_url' => 'https://b.example.test/x' ) ) );
check( 'without it, or with an empty or non-string one, the folder is detected as before', $found === $src( 'fx-assets-c' ) && $found === $src( 'fx-assets-d', array( 'assets_url' => '' ) ) && $found === $src( 'fx-assets-e', array( 'assets_url' => array( 'x' ) ) ) );
$given = null;
$swap  = function ( $url ) use ( &$given ) {
	$given = $url;
	return 'https://f.example.test';
};
add_filter( 'wp_sockets_assets_url_fx-assets-a', $swap );
check( 'the filter has the last word, and is given the page setting', 'https://f.example.test/index.js' === $src( 'fx-assets-a', array( 'assets_url' => 'https://a.example.test/assets/' ) ) && 'https://a.example.test/assets' === $given );
remove_filter( 'wp_sockets_assets_url_fx-assets-a', $swap );
```

Append to `tests/consistency.php`, before `finish();`:

```php
check( 'wp-sockets.php declares that namespace', 1 === preg_match( $named, file_get_contents( $root . '/wp-sockets.php' ) ) );
check( 'composer.json loads no file at boot', ! isset( $composer['autoload']['files'] ) );
```

- [ ] **Step 2: Run it to verify it fails**

Run `entry`. Expected: no `RESULT` line (`Call to undefined function fx_sockets()`).

- [ ] **Step 3: Create `wp-sockets.php`**

It declares the version's namespace and defines no function, class or constant. If `class_exists( Sockets::class, false )` is false, it registers with `spl_autoload_register()` a static closure that answers only for names starting with `__NAMESPACE__ . '\\'` and requires `__DIR__ . '/src/'` plus the rest of the name, `\` as `/`, plus `.php`, when that file exists. It ends with `return Sockets::instance();`.

- [ ] **Step 4: Move the five functions into `Sockets`, then delete `src/functions.php`**

The signatures are in Produces; the bodies are those of `wp_sockets_register_page()`, `wp_sockets_get_settings()`, `wp_sockets_get_setting()`, `wp_sockets_validate_settings()` and `wp_sockets_sanitize_settings()`, unchanged. `wp_sockets_readable_page()` becomes `private function readable_page( string $slug, string $caller ): ?array`, and its callers pass `__METHOD__` where they passed `__FUNCTION__`. `wp_sockets_init()` has no successor. In `Fields::notice()` the default of `$caller` becomes `Sockets::class . '::register_page'`.

- [ ] **Step 5: Replace the custom assets URL in `Core`**

Remove the property `$assets_url` and `set_assets_url()`. In `enqueue_scripts()` the URL before the filter is the page's `assets_url` without a trailing slash when that key is a non-empty string, otherwise what the detection gives today. The filter `wp_sockets_assets_url_{option}` is applied as before.

- [ ] **Step 6: Point Composer, the lint and the tests at the entry file**

- `composer.json`: remove `autoload.files`; add the `entry.php` command at the end of `scripts.test`. Run `composer dump-autoload`.
- `phpcs.xml.dist`: add `<file>./wp-sockets.php</file>` after `<file>./src</file>`.
- `tests/fixture/loader.php` requires no autoloader: `$GLOBALS['fx_main'] = require WP_CONTENT_DIR . '/wp-sockets-pkg/wp-sockets.php';`, then the `require_once` of `pages.php`. `pages.php` calls `$GLOBALS['fx_main']->register_page()` and has no `use function` line.
- `tests/lib.php` gains `fx_sockets()`: a `static` variable filled once with `require dirname( __DIR__ ) . '/wp-sockets.php'`.
- The five test files that called the functions:

```bash
sed -i '' -E -e '/^use function WPSockets/d' -e 's/wp_sockets_(register_page|get_settings|get_setting|validate_settings|sanitize_settings)\(/fx_sockets()->\1(/g' tests/standard.php tests/abilities-read.php tests/abilities-rest.php tests/abilities-update.php tests/abilities-undo-reset.php
```

- [ ] **Step 7: Run the tests**

Run `entry` and `consistency`: pass. Run the regression run: the nine counts. Run `vendor/bin/phpcs`: clean.

- [ ] **Step 8: Commit**

```bash
git add -A wp-sockets.php src tests composer.json phpcs.xml.dist
git commit -m "feat: reach the package through wp-sockets.php and the object it returns"
```

---

### Task 3: Handles per version, and a filter per page

**Files:**
- Modify: `src/Sockets.php`, `src/Core.php` (`get_pages()`, `enqueue_scripts()`), `tests/lib.php`, `tests/entry.php`, `tests/settings.php` (the `wp_sockets_pages` lines near 319), `tests/standard.php` (the `$init` and `$register` closures)

**Interfaces:**
- Consumes: `Sockets::VERSION`, `fx_sockets()`, `tests/entry.php` and its `$api`, `$handle` and `$src` (Task 2).
- Produces:
  - `Sockets::script_handle(): string`, which is `'wp-sockets-js-' . Sockets::VERSION`. The style handle is `'wp-sockets-css-' . Sockets::VERSION`.
  - Filter `wp_sockets_page_config_{slug}`, one argument, the page's config; applied by `Core::get_pages()`. The filter `wp_sockets_pages` is no longer applied.
  - In `tests/lib.php`: `fx_only_pages( array $slugs, callable $callback ): void`, which runs the callback while the copy under test knows only those pages.

- [ ] **Step 1: Write the failing tests**

In `tests/entry.php` set `$handle = $api->script_handle();` and append, before `finish();`:

```php
// Handles are per version.
wp_dequeue_script( $handle );
wp_deregister_script( $handle );
Core::instance()->enqueue_scripts( 'toplevel_page_fx-basic' );
check( 'the script and style handles carry the version', 'wp-sockets-js-' . Sockets::VERSION === $handle && wp_script_is( $handle ) && wp_style_is( 'wp-sockets-css-' . Sockets::VERSION ) );
check( 'the unversioned handles are not used', ! wp_script_is( 'wp-sockets-js', 'registered' ) && ! wp_style_is( 'wp-sockets-css', 'registered' ) );
check( 'the start-up script is on that handle and still calls window.WPSockets', false !== strpos( implode( '', (array) wp_scripts()->get_data( $handle, 'after' ) ), 'window.WPSockets.createSocketsWpRoot( "fx_basic_settings"' ) );

// One page's config can be filtered; the list of pages cannot.
$text = function ( $id ) {
	return array( 'id' => $id, 'type' => 'text', 'default' => strtoupper( $id ) );
};
$api->register_page( 'fx-filtered', array( 'page_title' => 'F', 'menu_title' => 'F', 'sockets' => array( $text( 'a' ) ) ) );
$given = array();
$add   = function ( ...$args ) use ( &$given, $text ) {
	$given                 = $args;
	$args[0]['sockets'][] = $text( 'b' );
	return $args[0];
};
add_filter( 'wp_sockets_page_config_fx-filtered', $add, 10, 5 );
check( 'wp_sockets_page_config_{slug} can add a field', array( 'a' => 'A', 'b' => 'B' ) === $api->get_settings( 'fx-filtered' ) && true === $api->validate_settings( 'fx-filtered', array( 'b' => 'x' ) ) );
check( 'it is given the config and nothing else', 1 === count( $given ) && 'F' === $given[0]['page_title'] );
remove_filter( 'wp_sockets_page_config_fx-filtered', $add, 10 );
add_filter( 'wp_sockets_page_config_fx-filtered', '__return_null' );
check( 'a callback that returns no array changes nothing', array( 'a' => 'A' ) === $api->get_settings( 'fx-filtered' ) );
remove_filter( 'wp_sockets_page_config_fx-filtered', '__return_null' );
add_filter( 'wp_sockets_pages', '__return_empty_array' );
check( 'wp_sockets_pages is no longer applied', isset( Core::instance()->get_pages()['fx-basic'] ) );
remove_filter( 'wp_sockets_pages', '__return_empty_array' );
check( 'the API object has the seven methods of the design and no other', array() === array_diff( array( 'register_page', 'get_settings', 'get_setting', 'validate_settings', 'sanitize_settings', 'version', 'script_handle' ), get_class_methods( $api ) ) && 8 === count( get_class_methods( $api ) ) );
```

In `tests/standard.php` the `$init` closure uses `fx_sockets()->script_handle()` for its two `'wp-sockets-js'`, and the body of `$register` becomes one call: `fx_only_pages( $slugs, ... )` around the two `Core::instance()->register_settings()` calls. In `tests/settings.php` the lines from `$only = function` to `remove_filter( 'wp_sockets_pages', $only );` become `delete_option( 'fx_shared' );` and `fx_only_pages( array_keys( $share ), ... )` around the one `register_settings()` call.

- [ ] **Step 2: Run them to verify they fail**

Run `entry`. Expected: no `RESULT` line (`Call to undefined method ...::script_handle()`).

- [ ] **Step 3: Add `fx_only_pages()` to `tests/lib.php`**

With a `ReflectionProperty` on `Core::class`, `pages`: keep the current value, set the pages whose slug is in `$slugs`, run the callback, and put the value back in a `finally`. Call `setAccessible( true )` only when `PHP_VERSION_ID < 80100`.

- [ ] **Step 4: Implement `Sockets::script_handle()` and use the handles in `Core::enqueue_scripts()`**

The two `'wp-sockets-js'` in `src/Core.php` become `Sockets::instance()->script_handle()`; `'wp-sockets-css'` becomes `'wp-sockets-css-' . Sockets::VERSION`.

- [ ] **Step 5: Replace the filter in `Core::get_pages()`**

Each page's config goes through `apply_filters( "wp_sockets_page_config_{$slug}", $config )`; a result that is not an array leaves the config as it was. `wp_sockets_pages` is not applied.

- [ ] **Step 6: Run the tests**

Run `entry` and `consistency`: pass. Run the regression run: the nine counts. Run `vendor/bin/phpcs`: clean.

- [ ] **Step 7: Commit**

```bash
git add src tests
git commit -m "feat: version the script handles and filter pages one by one"
```

---

### Task 4: Stamping a release, and checking it

**Files:**
- Create: `scripts/lib.php`, `scripts/set-version.php`, `scripts/check-version.php`, `tests/release.php`
- Modify: `composer.json`, `phpcs.xml.dist`

**Interfaces:**
- Consumes: `Sockets::VERSION` as the line `const VERSION = '<version>';` in `src/Sockets.php` (Task 1); `wp-sockets.php` (Task 2).
- Produces, in `scripts/lib.php`, namespace `WPSockets\Dev`:
  - `is_version( string $version ): bool`, the pattern in Global Constraints.
  - `namespace_of( string $version ): string`, for example `WPSockets\V1_4_2`.
  - `read_version( string $root ): string`, from `src/Sockets.php` under `$root`; `\RuntimeException` when it has none.
  - `stamp( string $root, string $version ): array`, the relative paths it rewrote, sorted; `\InvalidArgumentException` for a version that is not accepted, before anything is read.
  - `copy_package( string $from, string $to, array $parts ): void`, which copies the files and folders named in `$parts` and leaves out any folder named `.copies`.
  - `release_problem( string $version, array $tags_at_head, array $tags ): string`, empty when there is none.
  - Commands `composer set-version -- <version>` and `composer check-version`.

- [ ] **Step 1: Write the failing test** `tests/release.php`

An expected namespace is written in two parts, `'WPSockets\\' . 'V…'`, here and in every test: stamping rewrites `tests/`, and must never rewrite an expected value.

Three helpers the test defines itself, once `$tmp` is set: `$hashes()` gives relative path to `md5_file()` for every file under `$tmp`, sorted by path; `$names( $version )` gives the paths under `$tmp` whose text names that version's namespace followed by no letter, digit or `_`, a doubled backslash read as one, as `composer.json` writes it; `$run( $argument )` runs `$tmp/scripts/set-version.php` with `PHP_BINARY` and that argument and gives `array( <exit code>, <output> )`. The test deletes `$tmp` at its end.

```php
require dirname( __DIR__ ) . '/scripts/lib.php';

use WPSockets\V0_2_0_alpha_1_dev\Sockets;
use function WPSockets\Dev\{copy_package, is_version, namespace_of, read_version, release_problem, stamp};

// The accepted format and the namespace.
check( 'the namespaces of the design', 'WPSockets\\' . 'V0_2_0_alpha_1' === namespace_of( '0.2.0-alpha.1' ) && 'WPSockets\\' . 'V1_0_0' === namespace_of( '1.0.0' ) && 'WPSockets\\' . 'V1_4_2' === namespace_of( '1.4.2' ) );
foreach ( array( '1.0.0', '0.2.0-alpha.1', '1.2.3-beta.10', '1.2.3-rc.2', '0.2.0-alpha.2-dev', '1.0.0-dev' ) as $v ) {
	check( $v . ' is accepted', is_version( $v ) );
}
foreach ( array( '', '1.0', 'v1.0.0', '1.0.0-RC.1', '1.0.0-alpha', '1.0.0-alpha.1.2', '1.0.0+build', '1.0.0-dev.1', '1.0.0-dev-alpha.1', '01.0.0', "1.0.0\n", ' 1.0.0' ) as $v ) {
	check( wp_json_encode( $v ) . ' is refused', ! is_version( $v ) );
}

// Stamping, in a copy of the tree.
$tmp = sys_get_temp_dir() . '/fx-stamp-' . uniqid();
copy_package( dirname( __DIR__ ), $tmp, array( 'src', 'tests', 'scripts', 'wp-sockets.php', 'composer.json' ) );
$before = $hashes();
$here   = read_version( $tmp );
$there  = '-dev' === substr( $here, -4 ) ? substr( $here, 0, -4 ) : $here . '-dev';
check( 'the version is read from the tree, and no copy of a copy is made', Sockets::VERSION === $here && array() === preg_grep( '/\.copies/', array_keys( $before ) ) );
$changed = stamp( $tmp, $there );
check( 'stamping rewrites src/, tests/, the entry file and composer.json', array() === array_diff( array( 'composer.json', 'src/Core.php', 'src/Sockets.php', 'tests/abilities-read.php', 'tests/lib.php', 'wp-sockets.php' ), $changed ) && array() === preg_grep( '/^scripts\//', $changed ) );
check( 'to the new version, everywhere', $there === read_version( $tmp ) && array() === $names( $here ) && count( $names( $there ) ) === count( $changed ) );
check( 'a grouped import is rewritten too', false !== strpos( file_get_contents( $tmp . '/tests/abilities-read.php' ), 'use ' . namespace_of( $there ) . '\\{Abilities, Core};' ) );
check( 'composer.json still maps one namespace', array( namespace_of( $there ) . '\\' => 'src/' ) === json_decode( file_get_contents( $tmp . '/composer.json' ), true )['autoload']['psr-4'] );
stamp( $tmp, $here );
check( 'a round trip leaves the tree unchanged', $before === $hashes() );
foreach ( array( '1.0.0-alpha.1', '1.0.0-alpha.10', '1.0.0-alpha.1', $here ) as $v ) {
	stamp( $tmp, $v );
}
check( 'so does one through a version that starts like the next', $before === $hashes() );
check( 'stamping the current version rewrites nothing', array() === stamp( $tmp, $here ) );
$refused = false;
try {
	stamp( $tmp, '1.0' );
} catch ( InvalidArgumentException $e ) {
	$refused = true;
}
check( 'an unaccepted version is refused and nothing is written', $refused && $before === $hashes() );

// The command.
$done = $run( '2.0.0-rc.1' );
check( 'the command stamps its own tree and reminds about the autoloader', 0 === $done[0] && '2.0.0-rc.1' === read_version( $tmp ) && false !== strpos( $done[1], 'composer dump-autoload' ) );
check( 'it refuses an unaccepted or missing version with exit code 1', 1 === $run( '2.0' )[0] && 1 === $run( '' )[0] && '2.0.0-rc.1' === read_version( $tmp ) );

// The release check.
check( 'on a tag, the tag is v + the version', '' === release_problem( '1.0.0', array( 'v1.0.0' ), array( 'v0.9.0', 'v1.0.0' ) ) && '' !== release_problem( '1.0.0-dev', array( 'v1.0.0' ), array( 'v1.0.0' ) ) && '' !== release_problem( '1.0.0', array( '1.0.0' ), array( '1.0.0' ) ) );
check( 'on a branch, the version is no tag', '' === release_problem( '1.0.1-dev', array(), array( 'v1.0.0' ) ) && '' !== release_problem( '1.0.0', array(), array( 'v0.9.0', 'v1.0.0' ) ) );
check( 'the problem names the tag', false !== strpos( release_problem( '1.0.0', array(), array( 'v1.0.0' ) ), 'v1.0.0' ) );
```

- [ ] **Step 2: Run it to verify it fails**

Run `release`. Expected: no `RESULT` line (`scripts/lib.php`: failed to open stream).

- [ ] **Step 3: Write `scripts/lib.php`** with the six functions in Produces

`stamp()` works on the text of every `*.php` file under `src/` and `tests/` (any depth, never in a folder named `.copies`), of `wp-sockets.php` and of `composer.json`:

```php
$old  = substr( namespace_of( read_version( $root ) ), strlen( 'WPSockets\\' ) ); // V0_2_0_alpha_1_dev.
$new  = substr( namespace_of( $version ), strlen( 'WPSockets\\' ) );
$text = preg_replace( '/(WPSockets\\\\{1,2})' . preg_quote( $old, '/' ) . '(?![A-Za-z0-9_])/', '${1}' . $new, $text );
```

In `src/Sockets.php` it also replaces `const VERSION = '<old version>';`. It writes only the files whose text changed. `release_problem()`: with tags at `HEAD`, the problem is that `'v' . $version` is not one of them; with none, that `'v' . $version` is in `$tags`.

- [ ] **Step 4: Write the two commands**

- `scripts/set-version.php`: requires `lib.php`, stamps `dirname( __DIR__ )` with `$argv[1]`, prints one rewritten path per line, then `Version is now <version>. Run: composer dump-autoload`. For a refused or missing version it prints the exception's message to `STDERR` and exits with 1. That message is `"<given>" is not an accepted version. Use MAJOR.MINOR.PATCH, optionally followed by -alpha.N, -beta.N or -rc.N, optionally followed by -dev.`
- `scripts/check-version.php`: reads the tags with `git -C <root> tag --points-at HEAD` and `git -C <root> tag --list`, calls `release_problem()`, prints `OK: <version>` and exits with 0, or prints the problem to `STDERR` and exits with 1. If git fails: `Could not read the git tags.`, exit 1.
- `composer.json`: `"set-version": "@php scripts/set-version.php"` and `"check-version": "@php scripts/check-version.php"` in `scripts`; the `release.php` command at the end of `scripts.test`.

- [ ] **Step 5: Widen the lint** in `phpcs.xml.dist`

After the two `<file>` lines add `<file>./scripts</file>` and `<arg name="extensions" value="php"/>`. After the `WordPress.PHP.DevelopmentFunctions` rule add:

```xml
	<!-- Command-line scripts print to the terminal, write files and call git. -->
	<rule ref="WordPress.WP.AlternativeFunctions">
		<exclude-pattern>*/scripts/*</exclude-pattern>
	</rule>
	<rule ref="WordPress.Security.EscapeOutput">
		<exclude-pattern>*/scripts/*</exclude-pattern>
	</rule>
	<rule ref="WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec">
		<exclude-pattern>*/scripts/*</exclude-pattern>
	</rule>
```

- [ ] **Step 6: Run the tests**

Run `release` and `consistency`: pass. Run the regression run: the nine counts. Run `vendor/bin/phpcs`: clean. Run `composer check-version`: prints `OK: 0.2.0-alpha.1-dev`. Run `composer set-version -- 0.2.0-alpha.1-dev`: prints no path, only `Version is now 0.2.0-alpha.1-dev. Run: composer dump-autoload`.

- [ ] **Step 7: Commit**

```bash
git add scripts tests/release.php composer.json phpcs.xml.dist
git commit -m "feat: stamp a version into the tree and check a release was stamped"
```

---

### Task 5: Two versions side by side

**Files:**
- Create: `tests/make-copies.php`, `tests/fixture/other-pages.php`, `tests/versions.php`
- Modify: `tests/fixture/loader.php`, `.gitignore`, `composer.json`

**Interfaces:**
- Consumes: `copy_package()` and `stamp()` from `scripts/lib.php`, namespace `WPSockets\Dev` (Task 4); `fx_sockets()` and `$GLOBALS['fx_main']` (Task 2); `script_handle()` (Task 3); `Core::instance()` with `get_pages()` and `enqueue_scripts( string $hook )`.
- Produces:
  - `tests/.copies/other/`, the package stamped `9.9.9-rc.1`, and `tests/.copies/same/`, the package as it is. Each holds `src/`, `assets/`, `wp-sockets.php` and `composer.json`.
  - From the fixture: `$GLOBALS['fx_other']` (the other copy's API object, or `null` when the copy is missing), `$GLOBALS['fx_other_first']` (bool), `$GLOBALS['fx_log']` (strings since boot: each `_doing_it_wrong()` message as plain text, each other PHP error as `PHP: <message>`).
  - The other copy's page `fx-other`, option `fx_other`, abilities on.
  - Runs `versions` and `versions other-first`.

- [ ] **Step 1: Write the failing test** `tests/versions.php`

```php
$main  = fx_sockets();
$other = $GLOBALS['fx_other'] ?? null;
if ( ! is_object( $other ) ) {
	check( 'the second copy is there (run `php tests/make-copies.php`)', false );
	finish();
}
$boot  = $GLOBALS['fx_log'];
$first = $GLOBALS['fx_other_first'];
$ns    = function ( $api ) {
	return ( new ReflectionClass( $api ) )->getNamespaceName();
};
$core  = function ( $api ) use ( $ns ) {
	return call_user_func( array( $ns( $api ) . '\\Core', 'instance' ) );
};
fx_reset();
delete_option( 'fx_other' );

check( 'nothing was logged while the two copies loaded', array() === $boot );
check( 'the two API objects are different classes, each in the namespace of its version', '9.9.9-rc.1' === $other->version() && 'WPSockets\\' . 'V9_9_9_rc_1' === $ns( $other ) && $ns( $main ) !== $ns( $other ) && ! $other instanceof $main );
$declared = get_declared_classes();
check( 'the switch says which copy loads first', $first === ( array_search( get_class( $other ), $declared, true ) < array_search( get_class( $main ), $declared, true ) ) );

// Each copy has its own pages.
check( 'each sees only its own page', array( 'title' => 'Other' ) === $other->get_settings( 'fx-other' ) && array() === $main->get_settings( 'fx-other' ) && array() === $other->get_settings( 'fx-basic' ) && isset( $core( $other )->get_pages()['fx-other'] ) && ! isset( $core( $main )->get_pages()['fx-other'] ) );
$registered = get_registered_settings();
check( 'both pages have their setting', isset( $registered['fx_basic_settings'], $registered['fx_other'] ) );
check( 'and their abilities', wp_has_ability( 'fx-basic-settings/get-settings' ) && wp_has_ability( 'fx-other/get-settings' ) && array( 'title' => 'Other' ) === wp_get_ability( 'fx-other/get-settings' )->execute( array() )['values'] );

// Each copy serves its own script.
$enqueued = function ( $api, string $slug ) use ( $core, $main, $other ) {
	$handles = array( $main->script_handle(), $other->script_handle() );
	array_map( 'wp_dequeue_script', $handles );
	array_map( 'wp_deregister_script', $handles );
	$core( $api )->enqueue_scripts( 'toplevel_page_' . $slug );
	return array_values( array_filter( $handles, 'wp_script_is' ) );
};
check( 'each copy enqueues its script under its own handle', 'wp-sockets-js-9.9.9-rc.1' === $other->script_handle() && array( $main->script_handle() ) === $enqueued( $main, 'fx-basic' ) && array( $other->script_handle() ) === $enqueued( $other, 'fx-other' ) );
check( 'from its own folder', content_url( 'wp-sockets-pkg/tests/.copies/other/assets/index.js' ) === wp_scripts()->registered[ $other->script_handle() ]->src );
check( "and nothing on the other copy's screen", array() === $enqueued( $main, 'fx-other' ) && array() === $enqueued( $other, 'fx-basic' ) );

// The stored format is shared. The pages are registered late, so neither is a registered setting.
$fields = array( array( 'id' => 'count', 'type' => 'number' ), array( 'id' => 'on', 'type' => 'checkbox' ), array( 'id' => 'rows', 'type' => 'repeater', 'children' => array( array( 'id' => 'name', 'type' => 'text' ) ) ) );
foreach ( array( 'fx-fmt-main' => $main, 'fx-fmt-other' => $other ) as $slug => $api ) {
	$api->register_page( $slug, array( 'id' => 'fx_fmt', 'page_title' => $slug, 'menu_title' => $slug, 'sockets' => $fields ) );
}
$stored = array( 'count' => 7, 'on' => true, 'rows' => array( array( 'name' => 'n' ) ) );
update_option( 'fx_fmt', $stored );
check( 'one stored value is read the same by a page of each copy', $stored === $main->get_settings( 'fx-fmt-main' ) && $stored === $other->get_settings( 'fx-fmt-other' ) );
update_option( 'fx_fmt', $main->sanitize_settings( 'fx-fmt-main', array( 'count' => '8', 'on' => '1', 'rows' => array( array( 'name' => 'm' ) ) ) ) );
check( 'and what one copy cleans, the other reads', array( 'count' => 8, 'on' => true, 'rows' => array( array( 'name' => 'm' ) ) ) === $other->get_settings( 'fx-fmt-other' ) );
delete_option( 'fx_fmt' );

// The same version from another folder.
$classes = get_declared_classes();
$loaders = count( spl_autoload_functions() );
$same    = require __DIR__ . '/.copies/same/wp-sockets.php';
check( 'the same version from another folder gives the same object and declares nothing', $same === $main && get_declared_classes() === $classes && count( spl_autoload_functions() ) === $loaders );

check( 'no warning was logged, and no notice about the second copy', array() === preg_grep( '/^PHP: |fx-other|fx_other|fx-fmt|fx_fmt/', $GLOBALS['fx_log'] ) );
```

- [ ] **Step 2: Run it to verify it fails**

Run `versions`. Expected: `FAIL the second copy is there (run `php tests/make-copies.php`)` and `RESULT: 0/1`.

- [ ] **Step 3: Write `tests/make-copies.php`**, run on the host

It requires `scripts/lib.php`, deletes `tests/.copies/`, calls `copy_package( <root>, <tests/.copies/name>, array( 'src', 'assets', 'wp-sockets.php', 'composer.json' ) )` for `other` and for `same`, stamps `other` with `9.9.9-rc.1`, and prints each folder with its version. Add `tests/.copies/` to `.gitignore`.

Run: `php tests/make-copies.php`. Expected: two lines, `tests/.copies/other 9.9.9-rc.1` and `tests/.copies/same 0.2.0-alpha.1-dev`.

- [ ] **Step 4: Rewrite `tests/fixture/loader.php` and write `tests/fixture/other-pages.php`**

The loader, in this order:

- sets `$GLOBALS['fx_log']` to an empty array; hooks `doing_it_wrong_run` to add `html_entity_decode( wp_strip_all_tags( $message ), ENT_QUOTES )`; installs with `set_error_handler()` a handler that adds `'PHP: ' . $message` for every error that `error_reporting()` includes, except `E_USER_NOTICE`, and returns `false`;
- sets `$GLOBALS['fx_other_first']` to whether `other-first` is in `$_SERVER['argv']` (which a web request does not have), and `$GLOBALS['fx_other']` to `null`;
- loads the two copies, the other one first if the switch says so. Main: `$GLOBALS['fx_main'] = require` the package's `wp-sockets.php`, then `pages.php`. Other, only if `tests/.copies/other/wp-sockets.php` is a file: `$GLOBALS['fx_other'] = require` it, then `other-pages.php`.

`other-pages.php` registers on `init`, through `$GLOBALS['fx_other']`: `fx-other`, with `'id' => 'fx_other'`, `'page_title' => 'Other'`, `'menu_title' => 'Other'`, `'abilities' => true` and one socket, `array( 'id' => 'title', 'type' => 'text', 'label' => 'Title', 'default' => 'Other' )`.

The site needs no restart: the files are inside the folder it already mounts.

- [ ] **Step 5: Add the runs to `composer.json`**

In `scripts.test`: `"@php tests/make-copies.php"` straight after `"phpcs"`; at the end the `versions.php` command, and the same command followed by ` other-first`.

- [ ] **Step 6: Run the tests**

Run `versions`, then `versions.php other-first` (the argument follows the file name in the command): both pass. Run `entry`, `consistency`, `release`: pass. Run the regression run: the nine counts, now with the second copy loaded. Run `vendor/bin/phpcs`: clean.

- [ ] **Step 7: Commit**

```bash
git add tests .gitignore composer.json
git commit -m "test: load a second version of the package beside the first"
```

---

### Task 6: The same slug or option in two copies

**Files:**
- Modify: `src/Core.php` (`get_pages()`, `register_settings()`, `register_admin_pages()`, `enqueue_scripts()`), `tests/fixture/loader.php`, `tests/fixture/other-pages.php`, `tests/versions.php`, `composer.json`

**Interfaces:**
- Consumes: the fixture's `$GLOBALS['fx_main']`, `$GLOBALS['fx_other']`, `$GLOBALS['fx_other_first']`, `$GLOBALS['fx_log']`, the command `php tests/make-copies.php` that remakes the second copy from `src/` (Task 5), and in `tests/versions.php` the variables `$main`, `$other`, `$first`, `$boot`, `$core`, `$registered`, `$enqueued` (Task 5); `Fields::notice( string $message, string $caller = Sockets::class . '::register_page' )`, which reports a message once per request.
- Produces:
  - A page refused for its option is no page of its copy: `Core::get_pages()` leaves it out.
  - A page refused for its slug has no menu entry and no script.
  - `$GLOBALS['fx_early']` (bool) and the run `versions early-abilities`.

- [ ] **Step 1: Write the failing tests**

In `tests/fixture/loader.php`: `$GLOBALS['fx_early']` is whether `early-abilities` is in `$_SERVER['argv']`; when it is, `add_action( 'init', 'wp_get_abilities', 50, 0 )`. The `0` matters: `do_action( 'init' )` passes `''`, and `wp_get_abilities()` takes an array since WordPress 7.1, so without it the site dies with a `TypeError`.

In `tests/fixture/other-pages.php`, in the same `init` callback after `fx-other`, four pages in this order, so that the copy loaded first is also the first to hook in. Each has its slug as both titles and one socket, `array( 'id' => 'a', 'type' => 'text', 'default' => <default> )`:

| Through | Slug | `id` | `abilities` | Default of `a` |
|---|---|---|---|---|
| `$GLOBALS['fx_other']` | `fx-claim-other` | `fx_claim` | `array( 'namespace' => 'fx-claim-other' )` | `'other'` |
| `$GLOBALS['fx_other']` | `fx-twin` | `fx_twin_other` | none | `'other'` |
| `$GLOBALS['fx_main']` | `fx-claim-main` | `fx_claim` | `array( 'namespace' => 'fx-claim-main' )` | `'main'` |
| `$GLOBALS['fx_main']` | `fx-twin` | `fx_twin_main` | none | `'main'` |

In `tests/versions.php`, replace the check `nothing was logged while the two copies loaded` with the first two checks below, put the rest before the last check, and shorten that last check to `check( 'no warning was logged', array() === preg_grep( '/^PHP: /', $GLOBALS['fx_log'] ) );`.

```php
// The same option in both copies: the first copy wins.
$early = $GLOBALS['fx_early'];
$win   = $first ? $other : $main;
$lose  = $first ? $main : $other;
$w     = $win === $main ? 'main' : 'other';
$l     = $lose === $main ? 'main' : 'other';
$mine  = array_values( preg_grep( '/^PHP: |fx-other|fx-claim|fx_claim|fx-twin/', $boot ) );
check( 'at boot the later copy refused its page with one notice, naming the page and the option', 1 === count( $mine ) && false !== strpos( $mine[0], '"fx-claim-' . $l . '"' ) && false !== strpos( $mine[0], '"fx_claim"' ) );
check( 'and nothing else was logged', $early || 1 === count( $boot ) );
```

```php
delete_option( 'fx_claim' );
check( 'the refused page is no page of its copy', array() === $lose->get_settings( 'fx-claim-' . $l ) && is_wp_error( $lose->validate_settings( 'fx-claim-' . $l, array() ) ) && ! isset( $core( $lose )->get_pages()[ 'fx-claim-' . $l ] ) );
check( 'the first copy keeps its page, and the setting has one sanitizer', array( 'a' => $w ) === $win->get_settings( 'fx-claim-' . $w ) && isset( $registered['fx_claim'] ) && 1 === count( $GLOBALS['wp_filter']['sanitize_option_fx_claim']->callbacks[10] ) );
check( 'the refused page has no abilities, or none that run if they were listed before it was refused', $early ? is_wp_error( wp_get_ability( 'fx-claim-' . $l . '/get-settings' )->execute( array() ) ) : ! wp_has_ability( 'fx-claim-' . $l . '/get-settings' ) );
check( 'the first copy has them', array( 'a' => $w ) === wp_get_ability( 'fx-claim-' . $w . '/get-settings' )->execute( array() )['values'] );

// The same slug in both copies. The menu is built in boot order, as WordPress would.
$before = count( $GLOBALS['fx_log'] );
$core( $win )->register_admin_pages();
$core( $lose )->register_admin_pages();
$said  = array_slice( $GLOBALS['fx_log'], $before );
$menus = array_count_values( array_column( $GLOBALS['menu'], 2 ) );
check( 'a slug that is an admin page already is refused with one notice naming it', 1 === count( $said ) && false !== strpos( $said[0], '"fx-twin"' ) && 1 === $menus['fx-twin'] );
check( 'a page refused for its option has no menu entry either', ! isset( $menus[ 'fx-claim-' . $l ] ) && 1 === $menus[ 'fx-claim-' . $w ] );
check( 'only the first copy serves that screen', array( $win->script_handle() ) === $enqueued( $win, 'fx-twin' ) && array() === $enqueued( $lose, 'fx-twin' ) && array() === $enqueued( $lose, 'fx-claim-' . $l ) );
check( 'a page refused for its slug alone keeps its setting', isset( $registered['fx_twin_main'], $registered['fx_twin_other'] ) );
$core( $win )->register_admin_pages();
$core( $win )->register_settings();
$core( $lose )->register_admin_pages();
check( 'a copy never refuses its own pages when its hooks run again', $before + 1 === count( $GLOBALS['fx_log'] ) && array( $win->script_handle() ) === $enqueued( $win, 'fx-twin' ) && isset( $core( $win )->get_pages()[ 'fx-claim-' . $w ] ) );
```

- [ ] **Step 2: Run them to verify they fail**

Run `versions`. Expected: `FAIL at boot the later copy refused its page with one notice, naming the page and the option`, with further `FAIL` lines.

- [ ] **Step 3: Refuse an option that another copy registered**, in `Core::register_settings()`

`Core` remembers the options it registered and the slugs it refused. Before `register_setting()` for an option: if this copy did not register it and `get_registered_settings()` has it with `'group' => 'wp_sockets'`, every page of this copy that stores in it is refused, with one `Fields::notice()` each: `Page "%1$s" was refused: the option "%2$s" already belongs to a page of another version of WP Sockets.` `get_pages()` leaves refused pages out, so they get no setting, no abilities, no menu entry and no script, and the `Sockets` methods treat them as unknown.

- [ ] **Step 4: Refuse a slug that is an admin page already**, in `Core::register_admin_pages()`

`Core` remembers the slugs it added a menu page for and the slugs without a screen. For a page whose slug is a key of `$GLOBALS['admin_page_hooks']` and that this copy did not add: no `add_menu_page()`, and one notice, `Page "%s" has no settings screen: another plugin already has an admin page with this slug.` `enqueue_scripts()` ignores a page without a screen. Its setting and abilities stay (Ruling 11).

- [ ] **Step 5: Add the run to `composer.json`**

At the end of `scripts.test`: the `versions.php` command followed by ` early-abilities`.

- [ ] **Step 6: Run the tests**

Run `php tests/make-copies.php` first, and again after every change in `src/`: the other copy in `tests/.copies/` is a snapshot of `src/`, and with a stale one `versions` fails while `versions.php other-first` passes. Then run `versions`, `versions.php other-first` and `versions.php early-abilities`: all pass. Run `entry`, `consistency`, `release`: pass. Run the regression run: the nine counts. Run `vendor/bin/phpcs`: clean.

- [ ] **Step 7: Commit**

```bash
git add src/Core.php tests composer.json
git commit -m "feat: refuse a page whose option or slug another copy already has"
```

---

### Task 7: Documentation, and the final run

**Files:**
- Modify: `README.md`, `PHILOSOPHY.md`, `EXTENSIBILITY.md`

**Interfaces:**
- Consumes: everything above. The facts to document:
  - Entry file `wp-sockets.php`; `require`, never `require_once`, because `require_once` returns `true` the second time.
  - Methods of the returned object: `register_page( $slug, $config )`, `get_settings( $slug )`, `get_setting( $slug, $field_id, $fallback = null )`, `validate_settings( $slug, $incoming )`, `sanitize_settings( $slug, $incoming, $stored = [] )`, `version()`, `script_handle()`.
  - Page config key `assets_url`; filter `wp_sockets_page_config_{slug}` (one argument, the config).
  - Handles `wp-sockets-js-<version>` and `wp-sockets-css-<version>`.
  - Commands `composer set-version -- <version>`, `composer check-version`, `php tests/make-copies.php`.
- Produces: nothing for later tasks.

- [ ] **Step 1: Rewrite the README around the object**

- **Installation:** Composer, or copy the folder into the plugin. Either way the plugin requires `wp-sockets.php`, also when it uses Composer's autoloader.
- **Usage:** step 1 is the `require` and the returned object, with the rule and the small function that keeps the object, as in the spec:

```php
function my_plugin_sockets() {
    static $sockets;
    return $sockets ??= require __DIR__ . '/vendor/andreilupu/wp-sockets/wp-sockets.php';
}
```

  Step 2 registers a page with `$sockets->register_page()`. No `wp_sockets_init()`; `assets_url` is described with the page's other keys.
- **Every other example and sentence** that names a `wp_sockets_*()` function (Abilities, Stored format, The `store` setting, Reading settings, Helpers for a store of your own) uses the method instead, with no `use function` line.
- **New section "Two plugins, two versions":** each plugin runs the version it shipped; two plugins on the same version share one copy. The costs: a fix reaches a site only when each plugin updates its copy; several versions may be loaded. Isolation holds for tagged releases, not for two installs of `dev-main`. The refusal rule: the copy that registered a page first wins; a later copy's page with the same option is refused whole, one with only the same slug loses its screen, and each gets one notice. A plugin that enqueues its own script after the package's uses `$sockets->script_handle()`.
- **New section "Upgrading to 0.2.0-alpha.1"**, above "Upgrading existing pages":

| Before | Now |
|---|---|
| `wp_sockets_register_page()`, `wp_sockets_get_settings()`, `wp_sockets_get_setting()`, `wp_sockets_validate_settings()`, `wp_sockets_sanitize_settings()` | The method of the same name without `wp_sockets_`, on the object `wp-sockets.php` returns |
| `wp_sockets_init()` | Nothing: registering a page is enough |
| `wp_sockets_init( $assets_url )` | The page config key `assets_url` |
| The namespace `WPSockets\Core` | Gone; a plugin names no namespace of the package |
| Script handle `wp-sockets-js`, style handle `wp-sockets-css` | `wp-sockets-js-<version>`, `wp-sockets-css-<version>`; ask `script_handle()` |
| Filter `wp_sockets_pages` | Filter `wp_sockets_page_config_{slug}`, for one page |

- **"Running the tests":** `composer test` first makes two copies of the package in `tests/.copies/`; to run one file by hand, run `php tests/make-copies.php` first.
- **New section "Releasing":** the two commits of the spec (`composer set-version -- <version>`, commit, tag `v<version>`; then `composer set-version -- <next>-dev`, commit), `composer dump-autoload` after each, and `composer check-version`.

- [ ] **Step 2: Update the other two documents**

- `PHILOSOPHY.md`, promise 3: it is kept by giving every release its own PHP namespace, so each plugin runs the version it shipped; the price is that a fix does not spread to other plugins' copies.
- `EXTENSIBILITY.md`: add `wp_sockets_page_config_{slug}` (argument `$config`, no default, use: change one page, for example add a field) to the filters table, with an example that adds a socket; say that a plugin's own script depends on `$sockets->script_handle()`.

- [ ] **Step 3: Check the documents**

```bash
grep -nE "wp_sockets_(init|register_page|get_settings|get_setting|validate_settings|sanitize_settings)\(|WPSockets.(Core|V[0-9])|use function|wp_sockets_pages|require_once" README.md EXTENSIBILITY.md PHILOSOPHY.md
```

Expected: hits only in the README's "Upgrading to 0.2.0-alpha.1" table and in the sentence about `require_once`.

- [ ] **Step 4: Run everything on WordPress 7.2**

```bash
composer lint && php tests/make-copies.php && composer check-version
```

Then the regression run (the nine counts), then `consistency`, `entry`, `release`, `versions`, `versions.php other-first` and `versions.php early-abilities`: each prints one `RESULT: n/n` line and no `FAIL`.

- [ ] **Step 5: Run everything on the three other WordPress versions**

For each of `6.9`, `7.0.9` and `7.1.5`: write `.wp-env.override.json` with exactly `{ "core": "WordPress/WordPress#<version>" }`, restart the site with `wp-env start --update`, and repeat the test runs of Step 4 with the same expected output. Afterwards delete `.wp-env.override.json` and run `wp-env start --update` once more, so the site is back on 7.2. `git status --short` lists the three documents and nothing else.

- [ ] **Step 6: Commit**

```bash
git add README.md PHILOSOPHY.md EXTENSIBILITY.md
git commit -m "docs: describe the entry file, the upgrade and two plugins with two versions"
```
