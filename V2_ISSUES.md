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
| #1 | Arquitectura Console v2 (Symfony 7, prompts, tests) | 🟡 En progreso | — |
| #2 | Comandos de usuario (`make:command` + auto-discovery) | ⬜ Pendiente | Depende de la base de #1 (Application + discovery) |
| #3 | Build `.antonellaignore` + `--no-dev` + código huérfano | ⬜ Pendiente | Depende de `bin/antonella` + Application de #1 |
| #4 | Generadores v2 + AST en `config/*.php` + `config:list` | ⬜ Pendiente | Requiere `nikic/php-parser` (añadido en #1) |
| #5 | `doctor`/`audit` híbrido (estático + Plugin Check Docker) | ⬜ Pendiente | Independiente; consume docker-compose del plugin |

Leyenda: ⬜ pendiente · 🟡 en progreso/parcial · ✅ completado y verificado

---

## Issue #1: `[RFC / Roadmap] Arquitectura Antonella Console v2.0 — Consola desacoplada en require-dev y suite de tests`

- **Estado:** 🟡 En progreso.
- **Checklist:**
  - [ ] Actualizar baseline CLI a PHP `>= 8.2` y `symfony/console: ^7.0`
  - [ ] Integrar `laravel/prompts` y `nunomaduro/termwind` para UX interactiva en desarrollo
  - [ ] Implementar auto-discovery real de comandos propios del usuario (`src/Commands/` del proyecto cliente)
  - [ ] Mantener el comportamiento actual de `serve` y `docker` sin separarlos en `docker:up`/`docker:down`
  - [ ] Incluir `phpunit/phpunit` (`^10.5 || ^11.0`) en `require-dev`, con `phpunit.xml.dist`, carpeta `tests/` y ejecución mediante `php vendor/bin/antonella test`
  - [ ] Mantener tabla de aliases retrocompatibles v1 (`make`, `helper`, `widget`, `cpt`, `block`, `react`, `add`, `remove`, `makeup`, `namespace`, `updateproject`, `add:action`, `add:filter`, `test`)

## Issue #2: `feat(console): Sistema extensible de comandos de usuario (make:command + Auto-Discovery)`

- **Estado:** ⬜ Pendiente.
- **Justificación:** `MakeCommand` heredado apunta a `dev/Commands` (ruta v1); el auto-discovery de #1 es prerequisito para que los comandos del usuario se carguen sin registro manual.
- **Criterios de aceptación:**
  - [ ] Generación de clase de comando desde stub limpio en `src/Commands/`
  - [ ] Escaneo configurable de directorios de comandos del proyecto cliente (`src/Commands/`)
  - [ ] Invocación directa vía `vendor/bin/antonella` / `composer antonella` (sin comando `install:launcher`)
  - [ ] Aislamiento total respecto al runtime de producción de WordPress

## Issue #3: `feat(build): Soporte .antonellaignore, build aislado (--no-dev), detección de código huérfano y compatibilidad de módulos`

- **Estado:** ⬜ Pendiente.
- **Justificación:** necesita el launcher/Application de #1 como base; el análisis estático usa `nikic/php-parser` (dependencia añadida en #1).
- **Criterios de aceptación:**
  - [ ] Parser compatible con `.gitignore` (`*`, `**`, `!`, `#`, carpetas) + comando `ignore:init`
  - [ ] Build aislado en directorio temporal con copia filtrada por `.antonellaignore` + `composer install --no-dev -o`
  - [ ] Análisis estático pre-empaquetado para detectar código huérfano de consola/dev en `src/` y `config/` con flag `--strict`
  - [ ] Refactorizar comando `namespace` con AST/tokens PHP (no `str_replace` global sobre `CH`)
  - [ ] Build Vite condicional (solo si existe `package.json`)
  - [ ] Alinear dependencias opcionales (`add blade` / `add model`) o documentar incompatibilidad
  - [ ] Garantía de que ni `antonella-framework/antonella` ni `src/Commands/` ni `tests/` ni `require-dev` entren en el `.zip` final

## Issue #4: `feat(scaffolding): Generadores v2, edición AST sobre config/*.php, config:list, stubs publicables y estrategia de Modelos`

- **Estado:** ⬜ Pendiente.
- **Justificación:** la edición AST requiere `nikic/php-parser` (de #1); los stubs desacoplados sustituyen las plantillas hardcodeadas actuales.
- **Criterios de aceptación:**
  - [ ] Stubs desacoplados en archivos `.stub` y comando `stub:publish`
  - [ ] Inyección de código segura sobre `config/*.php` (y soporte `Config.php` legacy) mediante AST (`nikic/php-parser`)
  - [ ] Comando `config:list` (con filtro `--type=`) para inspeccionar acciones, filtros, rutas REST, shortcodes, CPTs, taxonomías, menús y bloques
  - [ ] `make:model` genera modelo `$wpdb` ligero por defecto (0 deps); modo `--eloquent` pregunta interactivamente si instalar el módulo ORM
  - [ ] `make:block` unificado con `block.json` + `render_callback` (estático/dinámico)

## Issue #5: `feat(audit): Comando doctor / audit híbrido (Estático OOP/Seguridad + WP-CLI Plugin Check en Docker)`

- **Estado:** ⬜ Pendiente.
- **Justificación:** independiente del resto; aprovecha `plugin-check` preinstalado en el docker-compose del plugin.
- **Criterios de aceptación:**
  - [ ] Modo estático offline: `ABSPATH`, nonces/capabilities/sanitización, `$wpdb->prepare()`, encapsulación OOP, dependencias dev huérfanas
  - [ ] Modo WP-CLI Plugin Check: `docker compose exec -T wpcli wp plugin check <slug> --format=json`, parseo JSON y salida con `termwind`
  - [ ] Flag `--audit` en `build` para auditar antes de empaquetar
