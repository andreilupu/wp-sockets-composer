# Plugin Identity Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Two plugins that ship the same version of `andreilupu/wp-sockets` are kept apart by the same rules that already keep two versions apart.

**Architecture:** `wp-sockets.php` looks at which file required it, works out the plugin that file belongs to, and returns that plugin's own `Sockets` object, which holds its own `Core` (page registry). The refusal rules in `Core` ask "is this a setting or a screen that I did not add?"; with one `Core` per plugin, "I" becomes the plugin and no rule changes. `Abilities` stays static and is handed the `Core` it works on.

**Tech Stack:** PHP 7.4+, WordPress 6.9 to 7.2 in wp-env, PHPCS 3 with WPCS 3.

**Spec:** `docs/superpowers/specs/2027-01-01-plugin-identity-design.md`. Read it before any task; this plan does not repeat its reasoning.

## Global Constraints

- PHP floor 7.4: no `match`, named arguments, union types, constructor promotion, `readonly` or PHP 8 string functions such as `str_starts_with()`.
- One `Core` and one `Sockets` object per plugin, per version. No singleton of either: `Core::instance()` and `Sockets::instance()` go, and no public method of those two classes replaces them.
- The seven public methods of `Sockets` keep their signatures.
- The refusal rules in `Core` keep their logic. Only whose registry they look at changes. The rule for a page with a store of its own applies whichever plugin came first.
- Settings and abilities are registered in the order in which the plugins first called `register_page()`. A registry takes no part in either before that call.
- No new page config key, no call that states an identity, no owner in ability names, REST routes or stored data. The script handle stays per version.
- `Sockets::VERSION`, the namespace `WPSockets\V0_2_0_alpha_1_dev` and `scripts/` do not change. `composer check-version` keeps printing `OK: 0.2.0-alpha.1-dev`.
- `.wp-env.json` does not change, and no task needs a new mapping. The case "a real file in the site's plugins folder" is a file the test writes there and removes.
- Tests are plain PHP files using `check()` and `finish()` from `tests/lib.php`. `tests/` is not linted.
- `wp eval-file` runs a test file with `eval()`. A test that requires `wp-sockets.php` itself is therefore a caller that is not a file, and gets the object of the package folder, never the fixture's. The fixture's object is `$GLOBALS['fx_main']`.
- **Running a test file.** The shell is zsh and the working directory resets on every command. Use the global `wp-env`, never `npx wp-env`.

```bash
cd /Users/andreilupu/workspace/web/wp-sockets/wp-sockets-composer && export DOCKER_CONFIG=/private/tmp/claude-501/s/676296176595/scratchpad/dockercfg DOCKER_HOST=unix:///Users/andreilupu/.colima/default/docker.sock && wp-env run cli -- wp eval-file wp-content/wp-sockets-pkg/tests/<name>.php [args] 2>/dev/null | grep -E "FAIL|RESULT|Warning|Fatal|Parse"
```

  A passing file prints one `RESULT: n/n` line with equal numbers and no `FAIL`. Run `php tests/make-copies.php` (on the host) after every change to `src/` or `wp-sockets.php` and before `entry` or `versions`. After a PHP edit or after remaking the copies wait five seconds. No RESULT line: run it again; if there is still none, run it without the `grep`.
- **The regression run** is these nine files, whose counts never change: `baseline` 4, `fields` 108, `values` 74, `settings` 55, `standard` 37, `abilities-read` 59, `abilities-update` 57, `abilities-undo-reset` 62, `abilities-rest` 22 (478).
- Counts of the other files after each task:

| File | Before | Task 1 | Task 2 | Task 3 | Task 4 |
|---|---|---|---|---|---|
| `consistency` (two checks per file in `src/`) | 21 | 23 | 23 | 23 | 23 |
| `owner` (new) | | 15 | 15 | 15 | 15 |
| `entry` | 24 | 24 | 35 | 35 | 35 |
| `release` | 53 | 53 | 53 | 53 | 53 |
| `versions`, each run | 58 (4 runs) | 58 (4) | 58 (4) | 60 (12 runs) | 61 (12) |

- `vendor/bin/phpcs` prints nothing at the end of every task.
- Work on branch `feature/plugin-identity`. One local commit per task, ending with your own co-author line. Never push, tag, publish or switch branches.

## Rulings

Decisions made where the spec leaves a choice.

1. **`src/Plugins.php` holds both the owner rules and the map from owner to API object.** It is internal. `Sockets` gets a public constructor that takes a `Core`, because the class that makes the objects is another one; a plugin never calls it.
2. **`Abilities` gets the registry as first parameter** of every method that reads a page, and keeps the list of registries. `Core::init()`, which the first `register_page()` runs, adds to that list and to WordPress's hooks at the same moment, so the two orders cannot differ.
3. **Twelve calls to `Abilities::can()` and `Abilities::apply()` in the regression tests get that argument.** What they check does not change.
4. **Real paths of linked plugin folders are translated before the roots are looked at,** the longest first, as `plugin_basename()` does. A linked folder whose target is itself inside the plugins folder then keeps the name WordPress uses.
5. **A theme inside a folder of themes** (`themes/group/my-theme`, which WordPress supports) is its own owner, not `group`.
6. **An owner is always written with the root as WordPress names it,** also when the file matched the root's real path.
7. **The clash table is tested by running `tests/versions.php` against three rivals:** another version, the same version from the package's folder, the same version from its own folder. One set of rules, so one set of checks. Each rival is a fixture plugin with its own folder.
8. **The notice about a taken slug names the plugin too.** It already says "another plugin", but it is a notice for a page without a screen, and with one slug in two plugins it would otherwise not say whose page lost.

## Review Focus

Inputs the spec does not name that are most likely to bite. Each has a test in the task shown.

1. **`wp-sockets.php` opened directly in a browser,** where WordPress is not loaded: no output and no fatal error that shows a path. Task 2.
2. **A plugin that loads first but registers its page later:** it is the later one, for its settings and for its abilities. Task 2.
3. **Two plugins that lose the same slug and option to a third:** each gets its notice, though notices with one text are given once. Task 4.
4. **A folder whose name starts like a root** (`plugins-old` beside `plugins`): not inside the root. Task 1.
5. **A root given with a trailing slash, and a linked folder inside another linked folder:** the same owner as without the slash; the inner folder wins. Task 1.

## File Structure

| File | Responsibility |
|---|---|
| `src/Plugins.php` (new) | Which plugin a file belongs to; one API object per plugin. |
| `wp-sockets.php` | Autoloader; returns the object of the plugin that required it. |
| `src/Sockets.php` | The public methods, on the `Core` it was given. |
| `src/Core.php` | The pages and refusals of one plugin. |
| `src/Abilities.php` | Abilities of every registry of this version. |
| `tests/owner.php` (new) | The owner rules. |
| `tests/lib.php` | `fx_core()` and `fx_require_from()` beside the existing helpers. |
| `tests/fixture/{main,other,second,third}/plugin.php` (new) | One fixture plugin each: the `require` of the entry file, and its pages file. |
| `tests/fixture/loader.php` | Log, switches, and which fixture plugins load in which order. |

---

### Task 1: The owner of a file

**Files:**
- Create: `src/Plugins.php`, `tests/owner.php`
- Modify: `composer.json` (`scripts.test`)

**Interfaces:**
- Produces: `WPSockets\V0_2_0_alpha_1_dev\Plugins::owner_of( string $file, string $package, ?array $plugin_roots = null ): string`. `$file` is the calling file as PHP reports it, `$package` the folder of the package copy, `$plugin_roots` defaults to `array( WP_PLUGIN_DIR, WPMU_PLUGIN_DIR )` and exists because a test cannot change constants. Returns an absolute path with forward slashes and no trailing slash.

- [ ] **Step 1: Write the failing test** `tests/owner.php`

```php
<?php
/**
 * Which plugin a file belongs to.
 *
 * @package WPSockets
 */

use WPSockets\V0_2_0_alpha_1_dev\Plugins;

require __DIR__ . '/lib.php';

$tmp = realpath( sys_get_temp_dir() ) . '/fx-owner-' . uniqid();
// The owner of a file that exists for the call only. Folders are made, and removed.
$owner = function ( string $file, ...$roots ) use ( $tmp ) {
	$made = array();
	for ( $dir = dirname( $file ); ! is_dir( $dir ); $dir = dirname( $dir ) ) {
		$made[] = $dir;
	}
	if ( $made ) {
		mkdir( $made[0], 0777, true );
	}
	touch( $file );
	$owner = Plugins::owner_of( $file, '/package', ...$roots );
	unlink( $file );
	array_map( 'rmdir', $made );
	return $owner;
};
mkdir( $tmp );

foreach ( array( 'plugins' => WP_PLUGIN_DIR, 'must-use plugins' => WPMU_PLUGIN_DIR ) as $name => $root ) {
	check( "a file in a folder of the {$name} folder belongs to that folder", "$root/fx-own" === $owner( "$root/fx-own/fx-own.php" ) );
	check( "so does one in a subfolder of it ({$name})", "$root/fx-own" === $owner( "$root/fx-own/inc/deep/load.php" ) );
	check( "a file right in the {$name} folder is its own owner", "$root/fx-single.php" === $owner( "$root/fx-single.php" ) );
}

// Themes.
$themes = get_theme_root();
check( 'a theme and its child are two owners', "$themes/fx-parent" === $owner( "$themes/fx-parent/functions.php" ) && "$themes/fx-child" === $owner( "$themes/fx-child/inc/a.php" ) );
$saved_themes = $GLOBALS['wp_theme_directories'];
$GLOBALS['wp_theme_directories'] = array( $themes, $tmp . '/more' );
mkdir( $tmp . '/more/group/inner', 0777, true );
touch( $tmp . '/more/group/inner/style.css' );
check( 'a second theme root counts, and a theme inside a folder of themes is the owner', "$tmp/more/fx-t" === $owner( "$tmp/more/fx-t/inc/a.php" ) && "$tmp/more/group/inner" === $owner( "$tmp/more/group/inner/inc/a.php" ) );

// Anywhere else.
check( 'a file anywhere else belongs to its folder', "$tmp/site/inc" === $owner( "$tmp/site/inc/load.php" ) );
check( 'a folder whose name starts like a root is not in it', WP_PLUGIN_DIR . '-old/foo/inc' === $owner( WP_PLUGIN_DIR . '-old/foo/inc/a.php' ) );
check( 'no file, and code that is no file, belongs to the package folder', '/package' === Plugins::owner_of( '', '/package' ) && '/package' === Plugins::owner_of( __DIR__ . "/owner.php(4) : eval()'d code", '/package' ) && '/package' === Plugins::owner_of( $tmp . '/gone.php', '/package' ) );

// Links: PHP reports the real path of a file.
mkdir( $tmp . '/real/plugins', 0777, true );
symlink( $tmp . '/real', $tmp . '/site-now' );
check( 'a root that is a link matches by its real path, and the owner has the name WordPress uses', "$tmp/site-now/plugins/foo" === $owner( "$tmp/real/plugins/foo/inc/a.php", array( $tmp . '/site-now/plugins/' ) ) && "$tmp/site-now/plugins/foo" === $owner( "$tmp/site-now/plugins/foo/a.php", array( $tmp . '/site-now/plugins/' ) ) );
$GLOBALS['wp_theme_directories'] = array( $tmp . '/site-now/plugins' );
check( 'so does a theme root', "$tmp/site-now/plugins/foo" === $owner( "$tmp/real/plugins/foo/inc/a.php" ) );
$GLOBALS['wp_theme_directories'] = $saved_themes;

$saved = $GLOBALS['wp_plugin_paths'];
$GLOBALS['wp_plugin_paths'] = array( WP_PLUGIN_DIR . '/fx-outer' => $tmp . '/dev', WP_PLUGIN_DIR . '/fx-inner' => $tmp . '/dev/inner' );
check( 'a plugin folder that is a link WordPress knows is the owner', WP_PLUGIN_DIR . '/fx-outer' === $owner( "$tmp/dev/inc/a.php" ) && WP_PLUGIN_DIR . '/fx-inner' === $owner( "$tmp/dev/inner/inc/a.php" ) && "$tmp/dev-two" === $owner( "$tmp/dev-two/a.php" ) );
$GLOBALS['wp_plugin_paths'] = $saved;

unlink( $tmp . '/site-now' );
unlink( $tmp . '/more/group/inner/style.css' );
array_map( 'rmdir', array( "$tmp/real/plugins", "$tmp/real", "$tmp/more/group/inner", "$tmp/more/group", "$tmp/more", $tmp ) );
check( 'nothing is left behind', ! file_exists( $tmp ) && ! file_exists( WP_PLUGIN_DIR . '-old' ) );

finish();
```

- [ ] **Step 2: Run it to verify it fails**

Run `owner`. Expected: no RESULT line; without the `grep`, a fatal error that class `Plugins` is not found.

- [ ] **Step 3: Implement `Plugins::owner_of()` in `src/Plugins.php`**

The file has the unstamped `@package WPSockets` tag and the version's namespace. In this order:

1. `$file` is not a file (`is_file()`): return `$package` with `\` as `/`. This branch calls no WordPress function: the entry file can be opened without WordPress.
2. Normalise `$file` with `wp_normalize_path()`. If it is inside a real path of `$GLOBALS['wp_plugin_paths']` (named path => real path; may be unset), replace that part by the named path. Longest real path first.
3. For each plugin root: if the file is inside it, return the root and the first segment after it.
4. For each root in `$GLOBALS['wp_theme_directories']` (may be unset while must-use plugins load): the same, except that when `<root>/<first>/style.css` does not exist and `<root>/<first>/<second>/style.css` does, the owner is `<root>/<first>/<second>`.
5. Return `dirname()` of the normalised file.

"Inside" means the path starts with the root plus `/`, for the root as given and for its `realpath()`, both normalised and without a trailing slash. The returned root is always the one as given, normalised, without a trailing slash.

- [ ] **Step 4: Add the run to `composer.json`**

In `scripts.test`, after the `consistency.php` line: `"wp-env run cli -- wp eval-file wp-content/wp-sockets-pkg/tests/owner.php",`

- [ ] **Step 5: Run the tests**

Run `owner`: `RESULT: 15/15`. Run `consistency`: `RESULT: 23/23`. Run `release`: `RESULT: 53/53`. Run `vendor/bin/phpcs`: prints nothing. `git status --short` shows only the three files.

- [ ] **Step 6: Commit**

```bash
git add src/Plugins.php tests/owner.php composer.json
git commit -m "feat: work out which plugin a file belongs to"
```

---

### Task 2: One registry and one object per plugin

**Files:**
- Create: `tests/fixture/main/plugin.php`, `tests/fixture/other/plugin.php`
- Modify: `wp-sockets.php`, `src/Plugins.php`, `src/Sockets.php`, `src/Core.php`, `src/Abilities.php`, `tests/lib.php`, `tests/fixture/loader.php`, `tests/entry.php`, `tests/consistency.php`, `tests/release.php`, `tests/versions.php`, and the calls named in Step 2 in `tests/{fields,values,settings,standard,abilities-read,abilities-update}.php`

**Interfaces:**
- Consumes: `Plugins::owner_of( string $file, string $package, ?array $plugin_roots = null ): string` (Task 1).
- Produces:
  - `Plugins::api( string $file, string $package ): Sockets`, the same object for every file of one owner.
  - `Sockets::__construct( Core $core )`, kept in `private $core`.
  - `const Core::SCRIPT_HANDLE = 'wp-sockets-js-' . Sockets::VERSION`, which `Sockets::script_handle()` returns.
  - `Abilities::init( Core $core ): void`, and `Core $core` as the new first parameter of `can`, `read_values`, `describe`, `get`, `update`, `undo`, `reset`, `apply`, `write`, `register_page` and `definitions`.
  - In `tests/lib.php`: `fx_sockets()` returns `$GLOBALS['fx_main']`; `fx_core( ?object $api = null ): object`, the `Core` behind an API object of any version, by default the main fixture plugin's; `fx_require_from( string $file, string $entry ): object`, what `$entry` returns when `$file` requires it.
  - The fixture plugins `main` and `other`, each in its own folder.

- [ ] **Step 1: Write the test helpers**

In `tests/lib.php`, the body of `fx_sockets()` becomes `return $GLOBALS['fx_main'];`, and these follow it:

```php
/**
 * The page registry behind an API object.
 *
 * @param object|null $api API object of any version. Default: the main fixture plugin's.
 * @return object Its Core.
 */
function fx_core( ?object $api = null ): object {
	$api  = $api ?? fx_sockets();
	$core = new ReflectionProperty( $api, 'core' );
	if ( PHP_VERSION_ID < 80100 ) {
		$core->setAccessible( true );
	}
	return $core->getValue( $api );
}

/**
 * Require an entry file from a file of its own, which is written for the call and deleted after it.
 *
 * @param string $file  Absolute path of the calling file. Missing folders are made, and removed.
 * @param string $entry The entry file.
 * @return object What the entry file returned.
 */
function fx_require_from( string $file, string $entry ): object {
	$made = array();
	for ( $dir = dirname( $file ); ! is_dir( $dir ); $dir = dirname( $dir ) ) {
		$made[] = $dir;
	}
	if ( $made ) {
		mkdir( $made[0], 0777, true );
	}
	file_put_contents( $file, '<?php return require $entry;' );
	try {
		return require $file;
	} finally {
		unlink( $file );
		array_map( 'rmdir', $made );
	}
}
```

The content of the written file never varies, so a cached compilation cannot be a wrong one.

- [ ] **Step 2: Point the existing tests at the fixture's registry**

- In every file of `tests/`: `Core::instance()` becomes `fx_core()`. `tests/fields.php`, `values.php`, `settings.php` and `standard.php` lose the import of `Core`; `tests/abilities-read.php` imports `Abilities` only. `tests/lib.php` and `tests/entry.php` still use `Core::class` and keep theirs.
- In `tests/abilities-read.php` (three calls of `can`) and `tests/abilities-update.php` (nine of `apply`): `fx_core()` becomes the first argument.
- `tests/consistency.php`: `Sockets::instance()->version()` becomes `fx_sockets()->version()`.
- `tests/release.php`, the check "a grouped import is rewritten too": it reads `tests/lib.php` and looks for `'\\{Core, Sockets};'`, as `abilities-read.php` has no grouped import any more.
- `tests/versions.php`:
  - the closure `$core` becomes `$core  = 'fx_core';`
  - in the check "and no ability of it can run", the arguments of `can` become `$core( $lose ), 'fx-late'`;
  - the block "The same version from another folder" requires the copy as the main plugin would: `$same    = fx_require_from( __DIR__ . '/fixture/main/again.php', __DIR__ . '/.copies/same/wp-sockets.php' );` Its check stays.

- [ ] **Step 3: Write the failing tests** in `tests/entry.php`

The first check becomes the following, and in the Composer check `$api === ( require $root . '/wp-sockets.php' )` becomes `$here === ( require $entry )`:

```php
$entry = $root . '/wp-sockets.php';
$here  = require $entry;
check( 'the entry file returns an API object, the same one each time for one caller', $here instanceof Sockets && $here === ( require $entry ) && $api instanceof Sockets && $here !== $api );
```

The check "the API object has the seven methods of the design and no other" stays as it is: the eighth name was `instance` and is now `__construct`. Before `finish();`:

```php
// One object per plugin.
$second = $root . '/tests/.copies/same/wp-sockets.php';
$tmp    = sys_get_temp_dir() . '/fx-plugins-' . uniqid();
$from   = function ( string $plugin, string $entry ) use ( $tmp ) {
	return fx_require_from( $tmp . '/' . $plugin . '/load.php', $entry );
};
$a = $from( 'a', $entry );
$b = $from( 'b', $entry );
check( 'two plugins that share a package folder have an object each', $a instanceof Sockets && $b instanceof Sockets && $a !== $b && ! in_array( $api, array( $a, $b ), true ) );
$classes = get_declared_classes();
$loaders = count( spl_autoload_functions() );
check( 'one plugin has one object, from another of its files and from a second package folder too', $a === $from( 'a', $entry ) && $a === fx_require_from( $tmp . '/a/again.php', $entry ) && $a === $from( 'a', $second ) );
$c = $from( 'c', $second );
check( 'a plugin with a package folder of its own has its own object', $c instanceof Sockets && ! in_array( $c, array( $a, $b, $api ), true ) );
check( 'a second package folder declares nothing', get_declared_classes() === $classes && count( spl_autoload_functions() ) === $loaders );
$p = fx_require_from( WP_PLUGIN_DIR . '/fx-plugin/fx-plugin.php', $entry );
check( 'the files of one plugin folder share an object, and a plugin in one file has its own', $p === fx_require_from( WP_PLUGIN_DIR . '/fx-plugin/inc/deep/load.php', $second ) && $p !== fx_require_from( WP_PLUGIN_DIR . '/fx-single.php', $entry ) && ! file_exists( WP_PLUGIN_DIR . '/fx-plugin' ) );
exec( PHP_BINARY . ' -d display_errors=1 ' . escapeshellarg( $entry ) . ' 2>&1', $output, $code );
check( 'opened on its own, without WordPress, the entry file prints nothing', 0 === $code && array() === $output );

// Their pages are apart, also under one slug.
foreach ( array( 'a' => $a, 'b' => $b ) as $name => $object ) {
	$object->register_page( 'fx-apart', array( 'id' => 'fx_apart_' . $name, 'page_title' => $name, 'menu_title' => $name, 'sockets' => array( $text( $name ) ) ) );
}
check( 'two plugins can each have a page with one slug', array( 'a' => 'A' ) === $a->get_settings( 'fx-apart' ) && array( 'b' => 'B' ) === $b->get_settings( 'fx-apart' ) && array() === $c->get_settings( 'fx-apart' ) && ! isset( fx_core()->get_pages()['fx-apart'] ) );

// The order is that of the first pages, not that of the require.
$slow   = $from( 'slow', $entry );
$quick  = $from( 'quick', $entry );
$hooked = function ( $object ) {
	return has_action( 'init', array( fx_core( $object ), 'register_settings' ) ) || has_action( 'admin_menu', array( fx_core( $object ), 'register_admin_pages' ) );
};
check( 'an object without a page hooks nothing', ! $hooked( $slow ) && ! $hooked( $quick ) );
foreach ( array( 'quick' => $quick, 'slow' => $slow ) as $name => $object ) {
	$object->register_page( 'fx-' . $name, array( 'id' => 'fx_order', 'page_title' => $name, 'menu_title' => $name, 'abilities' => true, 'sockets' => array( $text( $name ) ) ) );
}
$slow->register_page( 'fx-slow-too', array( 'page_title' => 'x', 'menu_title' => 'x', 'sockets' => array() ) );
check( 'the plugin whose first page came first has the ability names', 'fx-quick' === wp_get_ability( 'fx-order/get-settings' )->get_meta()['wp_sockets_page'] );
foreach ( $GLOBALS['wp_filter']['init']->callbacks[100] as $hook ) {
	if ( is_array( $hook['function'] ) && in_array( $hook['function'][0], array( fx_core( $slow ), fx_core( $quick ) ), true ) ) {
		call_user_func( $hook['function'] );
	}
}
check( 'and the option', array( 'quick' => 'QUICK' ) === $quick->get_settings( 'fx-quick' ) && array() === $slow->get_settings( 'fx-slow' ) );
check( 'the plugin that lost both has one notice for each', 2 === count( preg_grep( '/"fx-slow"/', $GLOBALS['fx_log'] ) ) );
```

- [ ] **Step 4: Give each fixture plugin a folder**

`tests/fixture/main/plugin.php` sets `$GLOBALS['fx_main'] = require dirname( __DIR__, 3 ) . '/wp-sockets.php';` and then does `require_once dirname( __DIR__ ) . '/pages.php';`. `tests/fixture/other/plugin.php` does the same with `$GLOBALS['fx_other']`, `/tests/.copies/other/wp-sockets.php` and `/other-pages.php`, only if that entry file exists. In `tests/fixture/loader.php` the two closures of `$fx_load` go; the loop requires `WP_CONTENT_DIR . '/wp-sockets-pkg/tests/fixture/' . $fx_plugin . '/plugin.php'` for `main` and `other`, in the order `$GLOBALS['fx_other_first']` asks for.

The site mounts the loader as a single file, which can go stale when an editor replaces it. Check: `wp-env run cli -- grep -c fixture/ wp-content/mu-plugins/wp-sockets-fixture.php` prints a number above 0. If it prints 0, run `wp-env start` with the two exports.

- [ ] **Step 5: Run `entry` to verify it fails**

Expected: no RESULT line; without the `grep`, a fatal error that property `core` of `Sockets` does not exist.

- [ ] **Step 6: Implement**

- `wp-sockets.php` ends with the line below. Its docblock says that it returns the object of the plugin whose file requires it. PHPCS needs a `phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace` comment above it.

```php
return Plugins::api( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 1 )[0]['file'] ?? '', __DIR__ );
```

- `Plugins::api()` keeps a private static map from owner to object and makes a missing one with `new Sockets( new Core() )`.
- `Sockets`: no `$instance` and no `instance()`; `Core::instance()` becomes `$this->core`.
- `Core`: no `$instance` and no `instance()`; `init()` calls `Abilities::init( $this )`; the two `Sockets::instance()->script_handle()` become `self::SCRIPT_HANDLE`. Nothing hooks in a constructor.
- `Abilities::init()` adds the registry to a private static list, once however often it is called, keeping its first place, and then adds the two hooks as now. `register_categories()` and `register()` loop over that list and, inside, over `$core->get_pages()` as now. Every other `Core::instance()` becomes `$core`, and the closures in `register_page()` and `definitions()` bind `$core` beside `$slug`. `options()`, `names()` and `report_late()` do not change.

In `src/Core.php` the property docblocks say "this copy" and "another copy" where they now mean a plugin: write "this plugin" and "another plugin". The comment about the URL of "this copy's folder" stays.

- [ ] **Step 7: Run the tests**

```bash
php tests/make-copies.php
```

`entry`: `RESULT: 35/35`. `consistency` 23, `owner` 15, `release` 53. `versions` without an argument, with `other-first`, with `early-abilities` and with both: 58 each. The regression run: the nine counts. `vendor/bin/phpcs`: nothing. `grep -rnE "(Core|Sockets)::instance|function instance" src wp-sockets.php tests --include='*.php' --exclude-dir=.copies`: nothing.

- [ ] **Step 8: Commit**

```bash
git add wp-sockets.php src tests
git commit -m "feat: give each plugin its own pages and its own object"
```

---

### Task 3: Every clash between two plugins of one version

**Files:**
- Create: `tests/fixture/second/plugin.php`, `tests/fixture/third/plugin.php`
- Modify: `tests/fixture/loader.php`, `tests/fixture/other-pages.php`, `tests/versions.php`, `composer.json` (`scripts.test`), `README.md` ("Running the tests")

**Interfaces:**
- Consumes: `fx_core( ?object $api = null ): object`, `fx_require_from( string $file, string $entry ): object`, the fixture plugins `tests/fixture/{main,other}/plugin.php` (Task 2). `$GLOBALS['fx_main']`, `$GLOBALS['fx_other']`, `$GLOBALS['fx_other_first']`, `$GLOBALS['fx_log']`. In `tests/versions.php`: `$win` and `$lose` are the objects that came first and second, `$w` and `$l` are `'main'` or `'other'` for each.
- Produces: `$GLOBALS['fx_rival']`, one of `'other'`, `'second'`, `'third'`: the fixture plugin whose object is in `$GLOBALS['fx_other']`. The arguments `with-second` and `with-third`.

- [ ] **Step 1: Add the two rivals**

- `second/plugin.php` is `other/plugin.php` with the package's own entry file, `dirname( __DIR__, 3 ) . '/wp-sockets.php'`: two plugins that share one package folder. `third/plugin.php` is the same with `/tests/.copies/same/wp-sockets.php`: one version, a package folder each. Both fill `$GLOBALS['fx_other']` and load `other-pages.php`.
- `loader.php` sets `$GLOBALS['fx_rival']` to `second` for the argument `with-second`, to `third` for `with-third`, else to `other`, and loads `main` and that plugin. `other-first` loads the rival first, whichever it is. The header says so.

- [ ] **Step 2: Add a clash on ability names to the fixture**

In `other-pages.php`, `$claims` gets `array( 'other', 'fx-name-other', 'fx_name_other', 'fx-name' )` after the last `other` entry and `array( 'main', 'fx-name-main', 'fx_name_main', 'fx-name' )` after the last `main` one. A string in the fourth place is the abilities namespace: `array( 'namespace' => is_string( $abilities ) ? $abilities : $slug )`.

- [ ] **Step 3: Make the checks of `tests/versions.php` hold for any rival**

Only these lines change. Everything else runs unchanged against each rival, which is the point: the option, slug, own-store and late-page clashes, one save request for both, abilities and undo, and the page filter.

- After `$core`: `$rival = $GLOBALS['fx_rival'];`
- `$listing` gets `'Page "fx-name-' . $l . '" has no abilities: "fx-name/describe-settings" is already registered.',`
- The check on the two classes, and the one on the switch:

```php
check( 'other' === $rival ? 'the two API objects are different classes, each in the namespace of its version' : 'the two API objects are two objects of one class', 'other' !== $rival ? $main !== $other && get_class( $main ) === get_class( $other ) : '9.9.9-rc.1' === $other->version() && 'WPSockets\\' . 'V9_9_9_rc_1' === $ns( $other ) && $ns( $main ) !== $ns( $other ) && ! $other instanceof $main );
$order = array_keys( get_registered_settings() );
check( 'the switch says which plugin comes first, and settings are registered in that order', $first === ( array_search( 'fx_other', $order, true ) < array_search( 'fx_basic_settings', $order, true ) ) );
```

- After the check "each sees only its own page", a new one:

```php
$sent = array( 'title' => 'x' );
check( "and neither reads, checks or cleans the other's", 'fb' === $main->get_setting( 'fx-other', 'title', 'fb' ) && 'fb' === $other->get_setting( 'fx-basic', 'title', 'fb' ) && is_wp_error( $main->validate_settings( 'fx-other', $sent ) ) && is_wp_error( $other->validate_settings( 'fx-basic', $sent ) ) && array( 'k' => 1 ) === $main->sanitize_settings( 'fx-other', $sent, array( 'k' => 1 ) ) && array( 'k' => 1 ) === $other->sanitize_settings( 'fx-basic', $sent, array( 'k' => 1 ) ) );
```

- In `$enqueued`: `$handles = array_unique( array( $main->script_handle(), $other->script_handle() ) );`
- The checks on the handle and on the folder:

```php
check( 'each enqueues its script under the handle of its version', 'wp-sockets-js-' . $other->version() === $other->script_handle() && array( $main->script_handle() ) === $enqueued( $main, 'fx-basic' ) && array( $other->script_handle() ) === $enqueued( $other, 'fx-other' ) );
// One version runs from one folder: that of the plugin that came first.
$folder = 'other' === $rival ? 'tests/.copies/other/' : ( 'third' === $rival && $first ? 'tests/.copies/same/' : '' );
check( 'from the folder its code runs from', content_url( 'wp-sockets-pkg/' . $folder . 'assets/index.js' ) === wp_scripts()->registered[ $other->script_handle() ]->src );
```

- Before the block that checks that a copy never refuses its own pages (`$before = count( $GLOBALS['fx_log'] );`, the second one), a new one:

```php
check( 'ability names go to the plugin that came first, and the later page keeps its setting and its screen', 'fx-name-' . $w === wp_get_ability( 'fx-name/get-settings' )->get_meta()['wp_sockets_page'] && isset( $registered['fx_name_main'], $registered['fx_name_other'] ) && 1 === $menus[ 'fx-name-' . $l ] );
```

- The header says that the file runs twelve times: each rival in both orders, with and without `early-abilities`.

- [ ] **Step 4: Run all twelve**

Run `php tests/make-copies.php`, then `versions` with each of: no argument, `with-second`, `with-third`; each of them alone, with `other-first`, with `early-abilities`, and with `other-first early-abilities`. Expected: `RESULT: 60/60` twelve times. A failure with `with-second` or `with-third` only is a difference between "same version" and "another version": fix `src/`, not the check.

- [ ] **Step 5: Verify that the new runs can fail**

In `Plugins::api()`, replace the owner by the constant `'x'`, remake the copies, and run `versions with-second`. Expected: more than 20 `FAIL` lines. Undo the edit (`git diff src` prints nothing), remake the copies, and run it again: `RESULT: 60/60`.

- [ ] **Step 6: Add the runs to `composer.json` and describe them**

Eight more lines at the end of `scripts.test`, with the arguments in the order `with-second other-first early-abilities`. In the README's "Running the tests", the paragraph on `tests/versions.php` says: it is run twelve times, against another version, against the same version from the same folder (`with-second`) and from a folder of its own (`with-third`), each in both load orders (`other-first`) and with the abilities listed early (`early-abilities`).

- [ ] **Step 7: Run the rest**

The regression run: the nine counts. `entry` 35, `owner` 15, `consistency` 23, `release` 53. `vendor/bin/phpcs`: nothing.

- [ ] **Step 8: Commit**

```bash
git add tests composer.json README.md
git commit -m "test: run every clash between two plugins of one version"
```

---

### Task 4: Notices and documents

**Files:**
- Modify: `src/Core.php`, `src/Plugins.php`, `tests/versions.php`, `README.md`, `PHILOSOPHY.md`, `EXTENSIBILITY.md`

**Interfaces:**
- Consumes: `Plugins::api()` makes each object with `new Sockets( new Core() )` (Task 2); `fx_require_from( string $file, string $entry ): object` (Task 2); `$rival` in `tests/versions.php`, the folder name of the rival fixture plugin (Task 3).
- Produces: `Core::__construct( string $plugin )`, the plugin's name in notices: the last segment of the owner's path.

- [ ] **Step 1: Write the failing tests** in `tests/versions.php`

The three texts, in place of `$no_page`, `$no_screen` and, further down, `$twin`:

```php
$label     = function ( $api ) use ( $main, $rival ) {
	return $api === $main ? 'main' : $rival;
};
$no_page   = function ( $api, string $slug, string $option ) use ( $label ) {
	return 'Page "' . $slug . '" of "' . $label( $api ) . '" was refused: the option "' . $option . '" already belongs to a page of another plugin.';
};
$no_screen = function ( $api, string $slug, string $option ) use ( $label ) {
	return 'Page "' . $slug . '" of "' . $label( $api ) . '" has no screen: its option id "' . $option . '" already belongs to a page of another plugin, and the screen would save into it.';
};
$twin = 'Page "fx-twin" of "' . $label( $lose ) . '" has no settings screen: another plugin already has an admin page with this slug.';
```

Every call gets the object whose page it is as first argument: `$no_page` always `$lose`; `$no_screen` `$win` for the slug `'fx-store-' . $w`, `$api` inside the `foreach` over the two stores, else `$lose`. Before `$told = array(`, whose first entry becomes `$lost,`:

```php
// A notice is given once per text, and the text names the plugin.
$more = fx_require_from( sys_get_temp_dir() . '/fx-more/load.php', dirname( __DIR__ ) . '/wp-sockets.php' );
$lost = 'Page "fx-late" of "fx-more" was refused: the option "fx_claim" already belongs to a page of another plugin.';
check( 'a second plugin that loses the same page is told too', array( false, array( $lost ) ) === $late( $more, 'fx-late', 'fx_claim' ) );
```

- [ ] **Step 2: Run `versions` and `versions with-second` to verify they fail**

Expected: `FAIL` for the checks that compare whole notices and for "a second plugin that loses the same page is told too".

- [ ] **Step 3: Change the notices** in `src/Core.php`

`Core` gets the constructor above, and `Plugins::api()` passes `basename( $owner )`. The three texts, exactly:

- `Page "%1$s" of "%2$s" was refused: the option "%3$s" already belongs to a page of another plugin.`
- `Page "%1$s" of "%2$s" has no screen: its option id "%3$s" already belongs to a page of another plugin, and the screen would save into it.`
- `Page "%1$s" of "%2$s" has no settings screen: another plugin already has an admin page with this slug.`

`%2$s` is the plugin that lost the page or its screen. No other notice changes.

- [ ] **Step 4: Run the tests**

Remake the copies. The twelve runs of `versions`: `RESULT: 61/61` each.

- [ ] **Step 5: Update the README**

- **"Load the Library".** "Requiring the file more than once is safe" is true for the files of one plugin: each gets that plugin's object. Add that the `require` must be in a file of the plugin itself, as in the function shown, because the package knows whose pages they are by the file that holds the `require`. The paragraph on a site installed by Composer: all plugins there run one version, and each still has its own pages.
- **"Two plugins, two versions"** (keep the heading, other documents link to it). The sentence that two plugins on one version share one copy, and whose code runs, stays, with the addition that each still has its own object and its own pages. Everything from "Do not share a slug or an option id" to the sentence on starting slugs and option ids with the plugin's name is replaced by: a plugin's object reaches only that plugin's pages; what happens on a clash is the same whatever the versions; the table below; and the advice, which stays, to start slugs and option ids with the plugin's name and to extend another plugin's page through `wp_sockets_page_config_{slug}`.

| Clash | What happens |
|---|---|
| The same option | The later plugin's page is refused: no setting, no screen, no abilities that run. |
| The same slug, different options | The later plugin's page has no menu entry and no script. It keeps its setting and abilities. |
| An ability name that is taken | The later plugin's page has no abilities. |
| A page with a store of its own, whose option id is the other plugin's setting | That page has no screen, whichever plugin came first. |

  Each gives one notice, which names the page and, for the first, second and fourth, its plugin. "Later" is the order in which the plugins first called `register_page()`.
- **"When two copies claim the same option or slug"** becomes "When two plugins claim the same option or slug". Its text says "plugin" where it says "copy" and means whose page it is. What it says about calls, timing and late pages stays. Add that a page that loses its option and its ability names can get a notice for each.
- **The list of costs** gets the limits a developer can meet: several plugins that load the package through one shared file outside their own folders count as one plugin, and replace each other's pages; a linked plugin folder that WordPress does not know as a plugin counts as the folder of the file that holds the `require`, so keep that in one file.

- [ ] **Step 6: Update the other two documents**

- `PHILOSOPHY.md`, promise 3: "also in different versions" becomes "on the same or on different versions", and the promise is kept by a PHP namespace for every release and by separate pages for every plugin. The sentence on the price stays.
- `EXTENSIBILITY.md`, "Changing a page of another plugin": while a callback runs, the pages of the plugin whose page is being filtered are read without the filter; another plugin's pages, read through that plugin's object, are filtered. The last paragraph: if two plugins each have a page with the same slug, whatever their versions, the callback is applied to both.

- [ ] **Step 7: Check the documents**

```bash
grep -rniE "another version of WP Sockets|not supported|a page has no owner|two copies|when-two-copies" README.md PHILOSOPHY.md EXTENSIBILITY.md src
```

Expected: nothing.

- [ ] **Step 8: Run everything on WordPress 7.2**

```bash
vendor/bin/phpcs; php tests/make-copies.php; composer check-version
```

Expected: nothing; the two copies; `OK: 0.2.0-alpha.1-dev`. Then every test file: the regression run with its nine counts, `consistency` 23, `owner` 15, `entry` 35, `release` 53, and the twelve runs of `versions` with 61 each.

- [ ] **Step 9: Run everything on the three other WordPress versions**

For each of `6.9`, `7.0.9` and `7.1.5`: write `.wp-env.override.json` (git-ignored) with exactly `{ "core": "WordPress/WordPress#<version>" }`, restart the site with `wp-env start --update` and the two exports, and repeat the test files of Step 8 with the same counts. Then delete that file and run `wp-env start --update` once more, so the site is back on 7.2, and run `versions with-second`: 61.

- [ ] **Step 10: Commit**

`git status --short` lists the six files of this task and nothing else.

```bash
git add src tests README.md PHILOSOPHY.md EXTENSIBILITY.md
git commit -m "feat: name the plugin in notices, and describe two plugins on one version"
```
