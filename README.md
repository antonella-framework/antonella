# Antonella Console

**Artisan-style CLI for [Antonella Framework for WordPress](https://github.com/cehojac/antonella-framework-for-wp) plugins.**

[![Latest Version](https://img.shields.io/packagist/v/antonella-framework/antonella.svg)](https://packagist.org/packages/antonella-framework/antonella)
[![Total Downloads](https://img.shields.io/packagist/dt/antonella-framework/antonella.svg)](https://packagist.org/packages/antonella-framework/antonella)
[![License](https://img.shields.io/packagist/l/antonella-framework/antonella.svg)](https://packagist.org/packages/antonella-framework/antonella)
[![PHP Version](https://img.shields.io/packagist/php-v/antonella-framework/antonella.svg)](https://packagist.org/packages/antonella-framework/antonella)

Antonella Console is a **development-only** toolkit (`require-dev`) that scaffolds,
audits and packages WordPress plugins built on the Antonella Framework. It replaces
the monolithic `antonella` file shipped with framework v1 — the console is now a
Symfony Console application installed via Composer and auto-discovered per project.

> **Compatibility:** v2 of this console is designed for projects generated from
> `antonella-framework-for-wp` **2.x** (modular `config/` directory, PSR-4 `src/`).
> On v1 projects only a subset of commands will work as expected.

## Requirements

- PHP **>= 8.2**
- Composer
- An Antonella plugin project (see [antonella-framework-for-wp](https://github.com/cehojac/antonella-framework-for-wp))

## Installation

The console ships as a dev dependency of the framework template — it is installed
automatically by:

```bash
composer create-project cehojac/antonella-framework-for-wp my-plugin
```

To add it to an existing project:

```bash
composer require --dev antonella-framework/antonella
```

## Usage

```bash
php vendor/bin/antonella list      # all commands
php vendor/bin/antonella <cmd>     # run a command
composer antonella <cmd>           # via the composer script shortcut
```

The project template also ships an `antonella` launcher in the project root, so
`php antonella <cmd>` keeps working and transparently delegates to the vendor binary.

Your plugin can ship **its own commands**: any `Symfony\Component\Console\Command\Command`
subclass inside `src/Commands/` of the project is auto-discovered and listed alongside
the built-in ones. Extra directories can be registered via
`extra.antonella.command-dirs` in the project's `composer.json`.

## Commands

### Generators

| Command | Description |
|---------|-------------|
| `make:controller <Name>` | Controller class in `src/Controllers/` |
| `make:cpt <Name>` | Custom Post Type + config entry |
| `make:service <Name>` | Service class in `src/Services/` |
| `make:model <Name>` | Model class (`--table`, `--eloquent`) |
| `make:shortcode <Name>` | Shortcode + config entry |
| `make:helper <name>` | Helper function file in `src/Helpers/` |
| `make:widget <Name>` | Widget class + config entry |
| `make:block <ns/name>` | Gutenberg block via `block.json` (`--dynamic`, `--legacy`, `--enque`) |
| `make:test <Name>` | PHPUnit test in `tests/` |
| `make:command <Name>` | Custom console command in `src/Commands/` |

### Registering artifacts in config (`-e` / `--enque`)

Generators create the artifact file; registration in `config/*.php` is opt-in via `-e`
(except `make:cpt`, `make:taxonomy` and `make:option`, which register by default).
Re-running a generator with `-e` when the file already exists skips generation and
performs only the registration — that is the intended way to register artifacts
created earlier.

Generated artifact files (controllers, widgets, …) carry the
`defined('ABSPATH') or exit;` direct-access guard. The console **never includes or
autoloads them** — method existence is checked with static token parsing — so the
guard cannot kill CLI commands, and artifacts stay compliant with the WordPress.org
plugin checker.

### Config

| Command | Description |
|---------|-------------|
| `add:action <data>` | Register a hook (`tag:Controller@method:priority:num_args`, `--enque`) |
| `add:filter <data>` | Register a filter (same syntax, `--enque`) |
| `config:list` | Dump the merged plugin config (`--type=` to filter) |

With `--enque`, the hook/block entry is written into the matching `config/*.php`
file using a token-aware PHP editor — it never mangles your arrays.

### Build & quality

| Command | Description |
|---------|-------------|
| `build` | Production zip: `.antonellaignore` filtering, isolated `--no-dev` install, orphan-code analysis (`--strict`, `--audit`, `--plugin-check`, `--no-zip`) |
| `doctor` | Offline static audit: ABSPATH guards, `Security` API usage, `$wpdb->prepare`, OOP encapsulation, orphan dev-deps (`--plugin-check`, `--strict`, `--slug`) |
| `test` | Run the project's PHPUnit suite |
| `stub:publish` | Copy editable stubs into `stubs/` |
| `ignore:init` | Create a default `.antonellaignore` |

`build` produces a distributable zip with a `<plugin-slug>/` root folder, so
WordPress installs it into `wp-content/plugins/<slug>/` (no random directory names).

### Project

| Command | Description |
|---------|-------------|
| `namespace <NS>` | Rename the plugin namespace across `src/`, `config/`, `tests/` and the main file (token-safe rewrite) |

`namespace` also writes a unique `config.autoloader-suffix` (derived from the namespace) into `composer.json`. This is required for **multi-plugin coexistence**: Composer derives the autoloader class name from the package otherwise, so two Antonella plugins on the same WordPress site would declare the same `ComposerAutoloaderInit…` class and fatal. Always set the namespace before building.
| `setname <name>` | Set the plugin display name |
| `serve` | Start the Docker dev server (`docker-compose up --build`) |
| `refresh` | Reinstall composer deps and rebuild autoload |
| `add <module>` | Install optional modules (`blade`, `dd`, `model`) |
| `remove <module>` | Remove optional modules |
| `batch` | Run a batch file of antonella commands |

### v1 aliases

Old muscle memory keeps working — v1 command names resolve to their v2 counterparts:

| v1 | v2 |
|----|----|
| `make` | `make:controller` |
| `helper` | `make:helper` |
| `widget` | `make:widget` |
| `cpt` | `make:cpt` |
| `block` / `react` | `make:block` |
| `makeup` | `build` |
| `updateproject` | `refresh` |
| `audit` | `doctor` |

## `.antonellaignore`

`.gitignore`-style file controlling what `build` excludes from the production zip
(`tests/`, `node_modules/`, dev tools, `.env`, …). Generate a sensible default with
`php vendor/bin/antonella ignore:init`.

## Development

```bash
composer install
composer test        # phpunit (44 tests / 127 assertions)
```

## License

MIT — © [Carlos Herrera](https://github.com/cehojac) and contributors.
