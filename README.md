# local_metalinks

[![Moodle Plugin CI](https://github.com/SergioComeron/local_metalinks/actions/workflows/ci.yml/badge.svg)](https://github.com/SergioComeron/local_metalinks/actions/workflows/ci.yml)

Plugin local de Moodle que dibuja el mapa de matriculaciones por **metaenlace** (`enrol_meta`) entre cursos y señala los problemas típicos:

- ciclos (A→B y B→A, o bucles más largos)
- origen y destino de convocatorias distintas
- cadenas de tres o más cursos (A→B→C)
- instancias duplicadas, desactivadas o con el curso origen borrado
- origen todavía visible (el patrón habitual de aula de matrícula lo oculta)

Las flechas del grafo siguen el flujo de alumnos: **origen → destino**.

## Requisitos

- Moodle 4.5 o posterior
- PHP 8.1 o posterior

## Instalación

Repo standalone en `~/moodles/plugins/local_metalinks`, symlinkeado en la instalación:

```bash
ln -s ~/moodles/plugins/local_metalinks ~/moodles/stable_405/moodle/local/metalinks
```

Después, **Administración del sitio → Notificaciones** (o `php admin/cli/upgrade.php --non-interactive`).

## Uso

**Administración del sitio → Cursos → Metaenlaces**.

Filtros: categoría, búsqueda, tipo de incidencia, solo problemas. Clic en un curso del grafo para ver su vecindario. Desde la tabla se puede ir a los métodos de matriculación del destino y, con la capacidad `local/metalinks:manage`, activar o desactivar el método.

Al añadir o editar un metaenlace con ciclo, convocatoria cruzada, duplicado, cadena u origen inexistente:

- quien lo guarda ve un aviso en **Métodos de matriculación** (sin enlace al mapa, salvo que pueda verlo)
- quienes tienen `local/metalinks:view` reciben una notificación en la campana, con enlace al mapa
- desde el mapa, **Avisar al profesorado** envía un mensaje (correo) a los profesores con edición del origen y del destino; el enlace va a métodos de matriculación, no al mapa

Ajustes extra (regex de año, tope de nodos del grafo) en **Administración del sitio → Plugins → Plugins locales → Metaenlaces**.

## Datos de prueba

En `stable_405`:

```bash
cd ~/moodles/stable_405/moodle
php local/metalinks/cli/seed_demo.php
```

Crea la categoría `Metaenlaces (demo)` con un ejemplo de cada incidencia. `--reset` la borra y la vuelve a generar.

## Desarrollo

El trabajo diario va en **`dev`**. Cada push a **`main`** dispara CI y un GitHub Release (bump de versión + ZIP).

```bash
git checkout dev
composer install
bash scripts/install-hooks.sh
vendor/bin/phpcs --standard=phpcs.xml
cd ~/moodles/stable_405/moodle
vendor/bin/phpunit --testsuite local_metalinks_testsuite
```

Los módulos AMD se compilan desde la 4.5:

```bash
cd ~/moodles/stable_405/moodle
npx grunt amd --root=local/metalinks
```

## Licencia

GPL v3
