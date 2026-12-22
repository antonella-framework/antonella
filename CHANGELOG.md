# Changelog — Antonella Console

Todos los cambios relevantes de la consola. Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.0.0/).

## [Unreleased] — rama `feature/make-taxonomy-option`

### Añadido
- Generadores `make:taxonomy` y `make:option` con registro automático en `config/`.
- Comando `update:runtime` para sincronizar el runtime del framework en proyectos existentes.
- Gate de seguridad en `build`: aborta si hay archivos PHP ejecutables sin el guard `defined('ABSPATH') or exit;` (reparación interactiva o `doctor --fix`).
- `namespace` escribe ahora `config.autoloader-suffix` en `composer.json`, derivado del namespace del plugin — requisito para que varios plugins Antonella coexistan en el mismo WordPress.
- Detección precisa del guard: se exige el constructo `defined('ABSPATH')` real (antes un simple uso de la constante en un `require` contaba como protegido — falso negativo).
- Exención de archivos inertes en la auditoría: los archivos sin tag `<?php` (templates Blade) no pueden ejecutar nada y no requieren guard.

### Corregido
- **Resolución de rutas vía `vendor/bin/antonella`**: el proxy de Composer expone el autoloader con `..` en la ruta y rompía el cálculo del directorio de proyecto — todos los generadores fallaban. Normalizado con `realpath()`.
- **Muerte silenciosa al reflexionar sobre artefactos**: `make:shortcode`, `add:action` y `add:filter` usaban `method_exists()`, cuyo autoload incluía el controller con guard ABSPATH y terminaba el proceso de consola en silencio. Sustituido por `methodExistsInArtifact()`, parseo estático con el tokenizer — la consola nunca ejecuta código de usuario.
- **Registro de artefactos existentes con `-e`**: `make:widget` abortaba si el archivo ya existía, incluso cuando solo se quería registrar. Ahora omite la generación con aviso y completa el registro.
- Falso positivo con `index.blade.php` en el gate de build.
- Verificación end-to-end en Docker + WordPress real: dos plugins coexistiendo, CPTs, taxonomías, shortcodes renderizando contenido real, widgets registrados, desinstalación con retención de datos y `debug.log` a cero errores.
