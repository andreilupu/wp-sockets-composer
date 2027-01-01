# Plugin identity: keeping two plugins on the same version apart

Status: draft for approval
Date: 2027-01-01
Builds on: `2026-12-31-version-isolation-design.md` (pull request 3)

## Intent

Promise 3 of the framework says that several plugins using it, on the same or on different
versions, do not break each other. Version isolation keeps that promise between two
**versions**: each release has its own namespace, and a later copy that claims an option or a
slug that is taken is refused with a notice.

It does not keep it between two plugins that ship the **same** version. They share one copy,
and inside that copy a page has no owner:

- The later `register_page()` of a slug silently replaces the earlier plugin's page.
- Two plugins that name the same option id are treated as one plugin sharing an option between
  two of its pages, which is an allowed pattern, so neither is told.
- `get_settings()` of one plugin reads the other plugin's page.

The README currently says this is unsupported. A site owner cannot know which plugins happen to
ship the same version, so "unsupported" is not good enough for a community framework.

This change gives every plugin its own identity inside a copy, so that what happens between two
plugins no longer depends on which versions they ship.

## Goals

1. Two plugins on the same version get the same treatment as two plugins on different
   versions: the first to claim an option or a slug keeps it, the later page is refused or loses
   its screen, and a notice says so. The one case where the first can lose something is the
   one that exists between versions today: see "Own store" in the table below.
2. Nothing for the plugin developer to do. No new config key, no new call.
3. A plugin's API object reaches its own pages only, whatever other plugins ship.
4. Every page has a known owner, which the package's own save route (work item 4) builds on.
5. The existing behaviour of a single plugin does not change. The 478 regression checks pass
   with unchanged counts. Test helpers that reach the fixture's object change, the checks do not.

## Non-goals

- A security boundary. All PHP on a site is trusted alike. The identity prevents accidents; a
  plugin that wants to pose as another can.
- Naming the *other* plugin in a notice. A copy cannot know who registered a setting in another
  version without a convention every future version must keep. Notices name the refused page
  and its own plugin.
- An explicit way for a plugin to state its identity. It can be added later without breaking
  anything.
- Putting the owner into ability names, REST routes or the stored format.

## Anti-goals

- A plugin that worked alone behaves differently once a second plugin on the same version is
  activated, other than what the table below lists, each with a notice.
- Behaviour that differs between "the other plugin is on my version" and "the other plugin is on
  another version". One set of rules.
- A second, parallel set of refusal rules for the same-version case.

## Constraints

- PHP 7.4, WordPress 7.0 and later, no new dependency.
- The branch is unreleased (`0.2.0-alpha.1-dev`); nothing public depends on the parts that
  change.
- The public methods of the API object keep their signatures.
- What two versions do to each other (pull request 3) stays as it is.

## Approaches

**A. One page registry per plugin (chosen).** The entry file looks at which file required it
and hands back an API object for that plugin. Each plugin's object has its own registry and its
own refusal state. The rules between two copies already work by asking WordPress "is this
option a `wp_sockets` setting that I did not register?" and "is this slug an admin page that I
did not add?". With a registry per plugin, "I" becomes the plugin, and the same rules apply
between two plugins of one version without a new rule.
Trade-off: the classes that today reach the one registry through a singleton (`Sockets`,
`Abilities`) have to be handed the right registry. That is most of the work.

**B. One shared registry, each page tagged with its owner.** Smaller change to `Core`, but it
needs new rules for the same-version case beside the cross-version ones, and the two sets drift:
today a later page with a taken slug keeps its setting and abilities across versions, while a
shared registry keyed by slug can only hold one page per slug. That is the anti-goal above.

**C. The plugin names itself** (`'owner' => __FILE__` in the page config, or a call). Robust
against every loading setup, but a developer who forgets it gets today's silent replacement,
which is the case this change exists for. Kept as a possible later addition to A.

Where the identity comes from, within A:

- *The file that required the entry file* (chosen). PHP tells the entry file which file holds the
  `require`. Checked with plain PHP: it is that file at top level, inside a function and in a
  subfolder; it is the real path for a symlinked folder; for eval'd code it is not a file.
- *The package copy's own folder.* Needs no look at the caller, but two plugins that share one
  copy (a site that installs plugins with Composer into one `vendor/`) would be one plugin
  again.

## Design

### Who is the plugin

The entry file `wp-sockets.php` reads the file that required it and returns the API object for
that file's owner. The owner is, in this order:

1. Inside the plugins folder or the must-use plugins folder: the first path segment there. That
   is the plugin's folder, or the file itself for a single-file plugin.
2. Inside a registered theme root: the theme's folder. A child theme and its parent are two
   owners.
3. Anywhere else: the folder of the calling file.
4. When the caller is not a real file (eval'd code, or no caller), or WordPress is not loaded: the
   folder of the package copy.

For rules 1 and 2 the calling file is matched against each root as WordPress names it and as
its real path, and against the real paths WordPress registered for symlinked plugin folders. PHP
reports the calling file by its real path, so a root that is a symlink would otherwise never
match.

The owner is identified by that absolute, normalised path. Its last segment is the label used in
notices.

Two files of one plugin folder are one owner. Requiring the entry file again from the same
plugin returns the same object, from whichever folder that version's package was loaded.

### What each plugin gets

- `Sockets` is one object per owner, per version. It no longer has a single instance.
- `Core` is one registry per owner: the pages, the refused pages, the options it registered, the
  screens it built, the pages without a screen, and the guard against a page filter reading the
  pages again. Each registry hooks `admin_menu`, `admin_enqueue_scripts`, `init` and `wp_loaded`
  for itself.
- `Abilities` stays static, and works on the registry of the page it is asked about. It
  registers categories and abilities for every registry of its version, in the order in which
  the plugins first registered a page. Settings are registered in that same order, so one plugin
  cannot win the ability names while the other wins the option.
- `Settings`, `History`, `Fields` and `Values` are keyed by option or take their input as
  arguments. They do not change, apart from what they are handed.
- The script handle stays per version. Two plugins on one version use the same script file.

### What happens between two plugins

The same as between two versions today, because the checks are the same code:

| Clash | What happens |
|---|---|
| Same option, `option` store | The later plugin's page is refused whole: no setting, no screen, no abilities that run. One notice. |
| Same slug, different options | The later plugin's page has no menu entry and no script. It keeps its setting and abilities. One notice. |
| Ability name already registered | The later plugin's page has no abilities. One notice. |
| Own store, option id is the other plugin's setting | The page with the store of its own has no screen, **whichever plugin came first**: the bundled script would save into the other plugin's option. One notice. |
| Registered late onto a taken option | Refused at registration. Registering again with a free option makes it a page again. |

"Later" is the order in which the plugins first registered a page. That is the order WordPress
loads them when both register on the same hook and priority.

The option check runs when settings are registered, when a page is registered after that, and once
more for every page with the `option` store on `wp_loaded`, when every plugin has registered its
settings. A page registered on `init` at priority 100 can come before another plugin's settings in
that same priority. If its option turns out to be one of them, it is refused on `wp_loaded`, with the
same notice. A page with a store of its own is checked again when the menu is built.

Two things follow from using the same code, and stay:

- With the same option and abilities listed before settings are registered, the later page gets
  two notices when its ability names are taken too (they default to the option name): one for
  the abilities, one for the refusal.
- The "Own store" row is the one case where a plugin that came first loses something when a
  second plugin is activated. It loses a screen that would have written into that plugin's
  option.

A plugin's object does not see the other plugin's pages: `get_settings()` returns an empty
array, `get_setting()` the fallback, `validate_settings()` the unknown-page error and
`sanitize_settings()` what was stored.

Inside a page filter callback, the pages of that plugin are read unfiltered, as now. Another
plugin's pages, read through that plugin's object, are filtered.

### Notices

The notices for a refused page and for a page without a screen say "another plugin" where they
say "another version of WP Sockets" today, since the other side can now be either. They name
the page and the label of the plugin that lost it.

### Documents

- README, "Two plugins, two versions": the paragraph that calls a shared slug or option id
  unsupported is replaced by the table above, which now holds whatever the versions. The note
  that two plugins on one version run the code of whichever loads first stays.
- README, loading: the `require` must be in a file of the plugin itself. The loader function the
  README shows already is.
- PHILOSOPHY, promise 3: kept by a namespace per release *and* a page registry per plugin.
- EXTENSIBILITY: the sentence on the page config filter and shared slugs is brought in line.

## Known limits

- Plugins that load the package through one shared file outside their own folders (one
  must-use loader that requires it for several plugins) are one owner and replace each other's
  pages as today. The explicit identity of approach C would solve it.
- A symlinked plugin folder that WordPress has not registered falls to rule 3, and so do a
  symlinked theme folder and a plugin outside the plugins, must-use and theme folders: files in
  different subfolders are then different owners. Keep the `require` in one file.
- WordPress registers no real path for a symlinked single-file plugin. Two of them whose real
  files sit in one folder are one owner.
- Two plugins that both register a page after settings were registered, on the same option, are
  both accepted without a notice: neither has a setting for the check to see, on `wp_loaded`
  either. Two versions do the same.
- Two plugins on one version whose folders have the same name (for example one in the plugins folder
  and one in the must-use folder) have the same label in notices, so an identical loss is reported
  once.
- A plugin whose first page is registered inside `wp_abilities_api_categories_init` or
  `wp_abilities_api_init` may get no abilities, and the message may be WordPress's "category is not
  registered" instead of the package's notice. Register pages on `init` or earlier.
- The twelve clash runs use plugins identified by rule 3: the fixture folders are outside the plugins
  folder. Rule 1 is covered by the owner test and by one entry-file check with real files in the
  plugins folder.
- Two plugins that raise the same notice text from `Fields` or `Abilities` (the same slug with
  the same mistake) get one notice, because notices are de-duplicated per version by their
  text.
- All limits of version isolation stay: tagged releases only, and the code of the copy that
  loads first.

## Testing

On top of the existing suites, which must pass with unchanged counts where behaviour did not
change:

1. The owner of a calling file: plugin folder, file in a subfolder of it, single-file plugin,
   must-use file, must-use folder, theme, child theme, a path outside all of them, eval'd code.
   One case with a real file inside the site's plugins folder, loaded through the entry file.
2. The same plugin requiring the entry file twice gets one object, also from a second package
   folder of the same version.
3. Two plugins that share one package folder get two objects with separate pages.
4. Two plugins with a package folder each, on the same version, get two objects with separate
   pages.
5. Every clash in the table above, between two plugins of one version, in both load orders, and
   with abilities listed early. The checks that `tests/versions.php` makes between versions are
   the model.
6. Neither plugin's object reads, validates or cleans the other's page.
7. One settings request that saves an option of each of two same-version plugins cleans each
   by its own page's fields.
8. A page filter of one plugin that reads its own pages does not recurse, and reads another
   plugin's pages filtered.
9. Existing checks and helpers that change, with the counts kept where the behaviour is the
   same:
   - "The same version from another folder gives the same object" becomes checks 2 and 4.
   - Helpers and checks that require the entry file again from `tests/` and expect the fixture's
     object (`fx_sockets()` in `tests/lib.php`, `tests/entry.php`) take the object from the
     fixture: the tests are another caller than the fixture's loader.
   - The check on the public methods of `Sockets` and the check that calls `Sockets::instance()`
     follow the new shape.

The test fixture needs more than one calling folder. Today one must-use loader requires every
copy; each fixture plugin gets a folder and a file of its own that does the `require`.

Final run on WordPress 6.9, 7.0.9, 7.1.5 and 7.2.

## Left to the builder

- Names of the internal methods and of the class or function that works out the owner.
- How `Abilities` is handed the registry (a parameter, or a lookup by owner).
- How tests reach a plugin's registry.
- The exact wording of the notices, within "Notices" above.
- How the fixture plugins are laid out and mounted in the test site.
