<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Spanish language strings for local_metalinks.
 *
 * @package   local_metalinks
 * @copyright 2026, Sergio Comerón <info@sergiocomeron.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['actiondisable'] = 'Desactivar';
$string['actionenable'] = 'Activar';
$string['actionenrol'] = 'Métodos de matriculación';
$string['actionnotify'] = 'Avisar al profesorado';
$string['colactions'] = 'Acciones';
$string['coldest'] = 'Destino';
$string['colissues'] = 'Incidencias';
$string['colsource'] = 'Origen';
$string['colstatus'] = 'Estado';
$string['colyear'] = 'Año';
$string['confirmdisable'] = '¿Desactivar este metaenlace? Los alumnos dejarán de sincronizarse desde el curso origen.';
$string['confirmenable'] = '¿Activar este metaenlace? Los alumnos del curso origen se sincronizarán en el destino.';
$string['confirmnotify'] = '¿Enviar un mensaje (correo) a los profesores con permiso de edición de los cursos de este metaenlace?';
$string['createwarning'] = 'Este metaenlace tiene problemas: {$a}.';
$string['createwarningmap'] = '<a href="{$a}">Revisarlo en el mapa</a>.';
$string['disabledok'] = 'Metaenlace desactivado.';
$string['enabledok'] = 'Metaenlace activado.';
$string['filterapply'] = 'Aplicar';
$string['filtercategory'] = 'Categoría';
$string['filtercategory_all'] = 'Todas las categorías';
$string['filtercourse'] = 'Id de curso';
$string['filterheading'] = 'Filtros';
$string['filterissuetype'] = 'Tipo de incidencia';
$string['filterissuetype_all'] = 'Todos los tipos';
$string['filterproblems'] = 'Solo problemas';
$string['filterreset'] = 'Restablecer';
$string['filtersearch'] = 'Buscar';
$string['filtersearch_placeholder'] = 'Nombre, nombre corto o año';
$string['graphempty'] = 'No hay metaenlaces que coincidan con los filtros.';
$string['graphfocus'] = 'Ver vecindario';
$string['graphheading'] = 'Relaciones';
$string['graphhelp'] = 'Las flechas muestran el flujo de matrículas: origen → destino. Arrastra para mover, rueda para zoom.';
$string['graphselected'] = 'Curso seleccionado';
$string['graphtruncated'] = 'El grafo muestra los {$a->shown} cursos de más prioridad de un total de {$a->total} (límite {$a->limit}). Ajusta los filtros para ver el resto.';
$string['issue_broken'] = 'Roto';
$string['issue_broken_help'] = 'El curso origen ya no existe.';
$string['issue_crossyear'] = 'Otro año';
$string['issue_crossyear_help'] = 'Origen y destino pertenecen a convocatorias distintas.';
$string['issue_cycle'] = 'Ciclo';
$string['issue_cycle_help'] = 'Origen y destino se alimentan mutuamente (A→B y B→A, o un bucle más largo).';
$string['issue_disabled'] = 'Desactivado';
$string['issue_disabled_help'] = 'El método de matriculación meta está desactivado.';
$string['issue_duplicate'] = 'Duplicado';
$string['issue_duplicate_help'] = 'Hay más de un método meta para el mismo par origen → destino.';
$string['issue_longchain'] = 'Cadena';
$string['issue_longchain_help'] = 'Las matrículas saltan por tres o más cursos (A→B→C).';
$string['issue_sourcevisible'] = 'Origen visible';
$string['issue_sourcevisible_help'] = 'El curso origen sigue visible. En el patrón habitual de aulas el origen se oculta.';
$string['kpi_courses'] = 'Cursos';
$string['kpi_crossyear'] = 'Otro año';
$string['kpi_cycles'] = 'Ciclos';
$string['kpi_links'] = 'Metaenlaces';
$string['kpi_longchain'] = 'Cadenas';
$string['kpi_problems'] = 'Con incidencias';
$string['legend_dest'] = 'Destino (llegan alumnos)';
$string['legend_hidden'] = 'Curso oculto';
$string['legend_ok'] = 'Sin incidencia';
$string['legend_source'] = 'Origen (salen alumnos)';
$string['legendheading'] = 'Leyenda';
$string['messageprovider:metalink_warning'] = 'Metaenlaces problemáticos';
$string['messageprovider:teacher_warning'] = 'Avisos de metaenlace para el profesorado';
$string['metalinks:manage'] = 'Activar o desactivar metaenlaces desde el mapa';
$string['metalinks:view'] = 'Ver el mapa de metaenlaces';
$string['missingcourse'] = 'Curso inexistente #{$a}';
$string['nometalinks'] = 'No hay metaenlaces en este sitio.';
$string['notificationfull'] = '{$a->user} ha guardado un metaenlace de {$a->source} a {$a->dest} con estas incidencias: {$a->issues}.';
$string['notificationsmall'] = '{$a->source} → {$a->dest}: {$a->issues}';
$string['notificationsubject'] = 'Metaenlace problemático en {$a->dest}';
$string['notifynone'] = 'No se ha encontrado profesorado a quien avisar.';
$string['notifyok'] = 'Mensaje enviado a {$a} profesor(es).';
$string['opendashboard'] = 'Abrir mapa';
$string['pageheading'] = 'Mapa de metaenlaces';
$string['pluginname'] = 'Metaenlaces';
$string['pluginname_desc'] = 'Mapa e inspección de las matriculaciones por metaenlace entre cursos.';
$string['privacy:metadata'] = 'El plugin de metaenlaces no almacena datos personales. Las notificaciones las guarda el sistema de mensajería de Moodle.';
$string['setting_maxgraphnodes'] = 'Máximo de cursos en el grafo';
$string['setting_maxgraphnodes_help'] = 'Si habría que dibujar más cursos, el grafo prioriza los que tienen incidencias; la tabla sigue listando todos los filtrados.';
$string['setting_yearregex'] = 'Expresión regular extra para el año';
$string['setting_yearregex_help'] = 'Regex opcional con un grupo de captura, usada cuando no coinciden los patrones integrados. Se aplica a la ruta de categoría, nombre corto, idnumber y nombre completo.';
$string['settingslink'] = 'Abrir el mapa de metaenlaces';
$string['statusdisabled'] = 'Desactivado';
$string['statusenabled'] = 'Activo';
$string['tableheading'] = 'Instancias de metaenlace';
$string['teacherfull'] = 'El metaenlace de {$a->source} a {$a->dest} tiene estas incidencias: {$a->issues}. Revisa los métodos de matriculación del curso destino. Este aviso lo ha enviado {$a->from}.';
$string['teachersmall'] = '{$a->source} → {$a->dest}: {$a->issues}';
$string['teachersubject'] = 'Revisa el metaenlace hacia {$a->dest}';
$string['yearunknown'] = '—';
