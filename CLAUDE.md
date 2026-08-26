# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with this repository.

## Contexto

Plugin local de Moodle (`local_metalinks`) para ver todas las relaciones de matriculación por metaenlace entre cursos, en grafo y en tabla, y detectar incidencias (ciclos, años cruzados, cadenas, duplicados, rotos, desactivados, origen visible).

- **Repo:** `/Users/sergiocomeron/moodles/plugins/local_metalinks`
- **Remoto:** `https://github.com/SergioComeron/local_metalinks` (`dev` para trabajo, `main` para release)
- **Symlink 4.5:** `/Users/sergiocomeron/moodles/stable_405/moodle/local/metalinks`
- **Página:** `/local/metalinks/index.php`
- **Capacidades:** `local/metalinks:view`, `local/metalinks:manage`

## Comandos útiles

### Instalación / actualización
```bash
php /Users/sergiocomeron/moodles/stable_405/moodle/admin/cli/upgrade.php --non-interactive
php /Users/sergiocomeron/moodles/stable_405/moodle/admin/cli/purge_caches.php
```

### Datos de demostración
```bash
php /Users/sergiocomeron/moodles/stable_405/moodle/local/metalinks/cli/seed_demo.php --reset
```

### Tests y estilo
```bash
cd /Users/sergiocomeron/moodles/plugins/local_metalinks
vendor/bin/phpcs --standard=phpcs.xml
cd /Users/sergiocomeron/moodles/stable_405/moodle
vendor/bin/phpunit --testsuite local_metalinks_testsuite
```

### AMD
Compilar desde Moodle 4.5 (el plugin está symlinkeado):
```bash
cd /Users/sergiocomeron/moodles/stable_405/moodle
npx grunt amd --root=local/metalinks
```

## Arquitectura

- `classes/analyser.php` — carga `{enrol}` `enrol='meta'`, extrae año académico y clasifica incidencias.
- `classes/observer.php` — aviso al crear/editar un metaenlace con problemas estructurales.
- `classes/academic_year.php` — parseo puro de año (categoría, shortname, fullname, idnumber, regex extra).
- `classes/page.php` — contexto Mustache.
- `amd/src/graph.js` — grafo SVG propio (layout por capas, pan/zoom). Sin vis-network.
- Dirección: `customint1` = origen (salen alumnos), `courseid` = destino (llegan alumnos).

`index.php` resuelve `config.php` con `dirname($_SERVER['SCRIPT_FILENAME'], 3)` por el symlink.
