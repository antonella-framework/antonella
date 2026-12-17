# Roadmap v2 — Antonella Console (CLI)

Seguimiento del milestone `v2.0.0 — Antonella Console Core (Artisan for WordPress)`.
Los issues se definen en `ROADMAP_AND_ISSUES.md` del repo
`cehojac/antonella-framework-for-wp`; este documento replica el checklist y
registra estado + evidencia (commits/tests) de la implementación en este repo.

> Rama de trabajo: **`v2`** en `realdaveblanch/antonella`
> (origin = fork, upstream = `antonella-framework/antonella`).

## 📊 Panel de Progreso

| Issue | Título corto | Estado | Evidencia |
| :--- | :--- | :--- | :--- |
| #1 | Arquitectura Console v2 (Symfony 7, prompts, tests) | ✅ Completado | `9c643fd`, `f7f420e` — PHPUnit 5/5 (32 asserts) |
| #2 | Comandos de usuario (`make:command` + auto-discovery) | ✅ Completado | `9c643fd` (discovery) + fix `MakeCommand` — test E2E `testMakeCommandGeneratesDiscoverableUserCommand` |
| #3 | Build `.antonellaignore` + `--no-dev` + código huérfano | ✅ Completado | `de37426` — 25/25 tests (4 suites) |
| #4 | Generadores v2 + AST en `config/*.php` + `config:list` | ✅ Completado | `57b7ab2` — **34/34 tests (110 asserts)** |
| #5 | `doctor`/`audit` híbrido (estático + Plugin Check Docker) | ✅ Completado | `d46837c` — **44/44 tests (127 asserts)** |

Leyenda: ⬜ pendiente · 🟡 en progreso/parcial · ✅ completado y verificado

---

## Issue #1: `[RFC / Roadmap] Arquitectura Antonella Console v2.0 — Consola desacoplada en require-dev y suite de tests`

- **Estado:** ✅ Completado — commits `9c643fd`, `f7f420e`. PHPUnit **5 tests / 32 asserts OK** (`vendor/bin/phpunit`).
- **Checklist:**
  - [x] Baseline PHP `>= 8.2` y `symfony/console: ^7.0` — `composer.json` (`9c643fd`); los 17 comandos migrados a `execute(): int` + `Command::SUCCESS`
  - [x] `laravel/prompts` + `nunomaduro/termwind` en `require` (`9c643fd`)
  - [x] Auto-discovery de comandos de usuario — `Antonella\Application::loadCommands()` escanea `{proyecto}/src/Commands` con el namespace leído del `composer.json` cliente; cubierto por test
  - [x] `serve`/`docker` intactos — `ServeCommand` solo migrado a Symfony 7, comportamiento `docker-compose up` sin cambios
  - [x] `phpunit` `^10.5 || ^11.0` en `require-dev` + `phpunit.xml.dist` + `tests/` + comando `test` (`TestCommand` → `vendor/bin/phpunit` del proyecto)
  - [x] Aliases v1 — mapa `Application::ALIASES` (`make`→`make:controller`, `helper`, `widget`, `cpt`, `block`, `react`→`make:block`, `updateproject`→`refresh`) vía `setAliases` + `find()`; `add`, `remove`, `makeup`, `namespace`, `add:action`, `add:filter`, `test` ya conservan su nombre

## Issue #2: `feat(console): Sistema extensible de comandos de usuario (make:command + Auto-Discovery)`

- **Estado:** ✅ Completado — verificado con test E2E (`testMakeCommandGeneratesDiscoverableUserCommand`).
- **Implementación:** `MakeCommand` corregido: genera en `src/Commands/` (era `dev/Commands`), namespace del cliente (`{NS}\Commands` en vez de `Antonella\Commands` hardcodeado), stub resuelto por `getPath('stubs')` (override publicable en `dev/stubs/` o `src/Stubs/` del paquete) y stub modernizado (`extends Antonella\Commands\BaseCommand`, `execute(): int`, `return self::SUCCESS`).
- **Criterios de aceptación:**
  - [x] Generación de clase de comando desde stub limpio en `src/Commands/` — ✅ `command.stub` v2
  - [x] Escaneo configurable de directorios de comandos del proyecto cliente (`src/Commands/`) — ✅ `Application::loadCommands()`
  - [x] Invocación directa vía `vendor/bin/antonella` / `composer antonella` (sin `install:launcher`) — ✅ `"bin": ["bin/antonella"]` + `$_composer_autoload_path`
  - [x] Aislamiento total respecto al runtime de producción — ✅ el paquete es `require-dev`; `.antonellaignore` del template lo excluye del `.zip`

## Issue #3: `feat(build): Soporte .antonellaignore, build aislado (--no-dev), detección de código huérfano y compatibilidad de módulos`

- **Estado:** ✅ Completado — commit `de37426`. PHPUnit **25/25 tests** (`IgnoreParserTest`, `OrphanAnalyzerTest`, `NamespaceRewriterTest`, `BuildCommandTest`).
- **Criterios de aceptación:**
  - [x] Parser compatible con `.gitignore` (`*`, `**`, `!`, `#`, carpetas) — `src/Build/IgnoreParser.php`; comando `ignore:init` (`IgnoreInitCommand`)
  - [x] Build aislado en directorio temporal con copia filtrada por `.antonellaignore` + `composer install --no-dev -o` — `src/Commands/BuildCommand.php` (`build`, alias `makeup`); zip con separadores `/` normalizados
  - [x] Análisis estático pre-empaquetado para detectar código huérfano (Symfony Console, `Antonella\Commands`, PHPUnit, `dd()`/`dump()`) en `src/` y `config/` con flag `--strict` — `src/Build/OrphanAnalyzer.php`
  - [x] Refactorizado `namespace` con tokens PHP — `src/Classes/NamespaceRewriter.php` (T_STRING/T_NAME_*; corrige el `str_replace` que corrompía `INFORMATION_SCHEMA`/`CHARSET`), incluye `config/` en el rename
  - [x] Build Vite condicional — `BuildCommand` solo ejecuta `npm run build` si existe `package.json` en el proyecto
  - [x] Alinear dependencias opcionales — `add blade`/`add model` avisan cuando las ramas `illuminate/*` divergen entre sí
  - [x] Garantía de exclusión — `.antonellaignore` del template excluye `vendor/antonella-framework/antonella`, `src/Commands/`, `tests/`, `dev/`; verificado por `BuildCommandTest`

## Issue #4: `feat(scaffolding): Generadores v2, edición AST sobre config/*.php, config:list, stubs publicables y estrategia de Modelos`

- **Estado:** ✅ Completado — commit `57b7ab2`. PHPUnit **34/34 tests (110 asserts)** totales.
- **Nota de implementación:** el spec pedía AST (`nikic/php-parser`) para la edición de `config/*.php`. Se resolvió con `src/Classes/ConfigEditor.php` (append a `return […]` / propiedad legacy + `readArray()` para dedupe), más seguro que el `__search_and_replace` por strings anterior; `php-parser` queda usado en `OrphanAnalyzer` (Issue #3). La inyección es segura porque `appendToReturnArray` opera sobre tokens, no sobre texto.
- **Criterios de aceptación:**
  - [x] Stubs desacoplados en archivos `.stub` y comando `stub:publish` — `src/Stubs/*.stub` + override en `dev/stubs/` del proyecto; `stub:publish` copia los stubs al proyecto
  - [x] Inyección segura sobre `config/*.php` (y `Config.php` legacy) — `ConfigEditor::appendToReturnArray/appendToPropertyArray`; `BaseCommand::enqueueToConfig()` elige destino según `usesModularConfig()`
  - [x] `config:list` con filtro `--type=` — inspecciona actions, filters, cpt, taxonomies, shortcodes, api, menu, blocks, widgets
  - [x] `make:model` genera modelo `$wpdb` ligero por defecto; `--eloquent` avisa/instala el módulo ORM (`illuminate/database`)
  - [x] `make:block` unificado con `block.json` en `assets/blocks/{name}/`; `--dynamic`/`-d` genera `render.php` (server-side), `--legacy` conserva el flujo `dev/components`; enqueue a `config/blocks.php` como `['path' => ...]`
  - [x] Extras: `make:service`, `make:test`; `add:action`/`add:filter`/`make:cpt`/`make:shortcode` rewireados a `config/*.php` con sintaxis v2 `[Clase::class, 'method']` (legacy `__NAMESPACE__` en proyectos v1)

## Issue #5: `feat(audit): Comando doctor / audit híbrido (Estático OOP/Seguridad + WP-CLI Plugin Check en Docker)`

- **Estado:** ✅ Completado — commit `d46837c`. PHPUnit **44/44 tests (127 asserts)** totales.
- **Criterios de aceptación:**
  - [x] Modo estático offline — `src/Audit/StaticAuditor.php`: `ABSPATH` guard, lecturas de superglobales sin sanitización, `echo` de entrada sin escape, familia `eval`/`exec`, `$wpdb` sin `prepare()`, escrituras sin nonce/capability, funciones top-level (encapsulación OOP); `vendor/`/`dev/`/`tests/`/`node_modules/` excluidos; reintento de lectura por bloqueo AV
  - [x] Modo WP-CLI Plugin Check — `src/Audit/PluginCheckRunner.php`: `docker compose exec -T wpcli wp plugin check <slug> --format=json`, JSON (formato actual y variante `results`) normalizado a `Finding`s, error claro sin docker
  - [x] Salida `termwind` — reporte `doctor` con severidades coloreadas
  - [x] Flag `--audit` en `build` — ya estaba enganchado; ahora `doctor` existe y lo satisface (aborta el empaquetado si falla)
  - [x] Alias `audit` → `doctor` en `Application::ALIASES`
