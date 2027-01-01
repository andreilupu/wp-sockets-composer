# Project Philosophy

WP Sockets is a library designed to modernize WordPress Admin Page development by bridging the gap between PHP's robustness and React's interactivity.

## Core Principles

### 1. React-First, WordPress-Native
We believe admin pages should feel modern and responsive. WP Sockets uses standard WordPress packages (`@wordpress/components`, `@wordpress/element`, `@wordpress/data`) to ensure the UI feels native to the block editor ecosystem while providing a superior developer experience compared to traditional PHP-generated HTML.

### 2. Declarative Configuration
Developers should define *what* they want, not *how* to build it. Admin pages are defined via simple PHP arrays or filters. The library handles the complexity of menu registration, asset enqueueing, and React mounting.

### 3. The "Socket" Concept
A "Socket" is a pluggable unit of functionality—a field, a setting, or a UI component. Sockets are designed to be:
- **Composable**: Combine simple sockets to build complex interfaces.
- **Extensible**: Developers can register custom socket types.
- **Isolated**: Each socket manages its own state and logic, minimizing side effects.

### 4. Data Abstraction
The UI layer is decoupled from data persistence. Through "Data Helpers," the library supports various storage backends (Options API, User Meta, Custom Tables, REST API) without changing the component implementation. This allows the same UI to be reused in different contexts (e.g., global settings vs. user profile settings).

### 5. Conflict Resilience
In the WordPress ecosystem, plugins often conflict. WP Sockets is architected to:
- **Isolate Dependencies**: Uses a build process that prevents React version conflicts.
- **Scope Styles**: CSS is namespaced to avoid bleeding into other admin areas.
- **Handle Multi-Tenancy**: Multiple plugins can use the library simultaneously without stepping on each other's toes.

## What the framework promises

These five hold for every part of WP Sockets. A change that breaks one of them is a bug in the design.

### 1. The JavaScript package stands alone
A developer who wants only the screen, and codes their own way of storing values, installs `wp-sockets-js` and uses it. The stores it ships are examples; a plugin can define its own.

### 2. The Composer package is drop-in
A developer who does not want to deal with saving drops the package into their plugin, writes a config, and uses it as it is. Saving, validation and the stored format are the package's job, and they follow one written standard (see "Stored format" in the README).

### 3. Plugins do not break each other
Several plugins can use the framework at once, on the same or on different versions, without one changing how another behaves.

This is kept by a PHP namespace for every release, so each plugin runs on the version it shipped, and by separate pages for every plugin, so no plugin replaces or reads the pages of another. The price is that a fix does not spread: it reaches a site only when each plugin updates its own copy. See "Two plugins, two versions" in the README.

### 4. Use what WordPress already has
DataViews and DataForms are part of the core vision. Wherever WordPress or its ecosystem already offers a tool (components, data stores, REST schemas, sanitizers, the Settings and Abilities APIs), the framework uses it instead of building its own.

### 5. The screen and AI clients are equals
A person on the settings screen and an AI client working through abilities (MCP) are two equal ways to control the same settings: the same fields, the same rules, the same permissions. A change to the framework must not break the abilities, and a new field type is added only when both sides can handle it.

The exceptions are deliberate and listed here so they stay few:

- A developer turns abilities on per page, and can leave fields out.
- A secret can be written by an AI client but never read back.
- A field of a custom type is visible to AI clients only once it declares a `schema`.
- A page with its own store has no abilities from the package.
- Both sides check the same rules, but answer differently for now: an ability refuses the whole call and says why, while the settings screen keeps the old value of a refused field. The screen will report refusals once the package has its own save route.

## Architecture

- **`wp-sockets-js`**: The React core, providing the component library and runtime.
- **`wp-sockets-composer`**: The PHP bridge, handling WordPress integration, autoloading, and asset management.
- **`wp-sockets-test-plugin`**: A reference implementation and testing ground.

## Vision
To become the standard "framework" for building complex, app-like WordPress admin interfaces with minimal boilerplate.
