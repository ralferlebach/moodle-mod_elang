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
 * Spanish strings for mod_elang.
 *
 * Not shipped: .gitattributes keeps every language pack except English out of
 * the release archive. This file exists to be uploaded to AMOS, where the
 * translator community owns it from then on.
 *
 * This is the base Spanish pack. es_mx inherits from it and carries only the
 * strings that genuinely differ, so anything not overridden there comes from
 * here — which is why this file uses peninsular conventions (fichero, vídeo
 * with the accent, introducir) and leaves the Mexican variants to es_mx.
 *
 * Terminology follows the existing AMOS translation of mod_elang 1.3.5 where it
 * exists: huecos for gaps, subtítulos, ejercicio. The string ids themselves are
 * new — 2.0 rebuilt the interface — so nothing could be carried over
 * automatically.
 *
 * Strings not yet translated fall back to English, which is Moodle's normal
 * behaviour and makes a partial pack usable rather than broken.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowedlanguages'] = 'Idiomas de contenido permitidos';
$string['allowedlanguages_desc'] = 'Los idiomas de contenido que se ofrecen al crear o editar un dictado en vídeo. No seleccione ninguno para ofrecer la lista completa. Una actividad conserva el idioma almacenado aunque después lo quite de aquí.';
$string['allowtranscriptdownload'] = 'Descarga de la transcripción por los estudiantes';
$string['allowtranscriptdownload_help'] = 'Cuando está activado, los estudiantes pueden descargar la hoja de trabajo de la transcripción, con cada hueco oculto, como PDF, Word, OpenDocument o texto.

Está desactivado por omisión. Los profesores pueden descargar la transcripción siempre, sea cual sea este ajuste.';
$string['allowtranscriptdownload_label'] = 'Los estudiantes pueden descargar la hoja de trabajo';
$string['attemptlimit'] = 'Intentos permitidos';
$string['attemptlimit_help'] = 'Cuántos intentos puede comenzar cada estudiante. Cuenta cada intento comenzado, también uno abandonado. La calificación es el mejor intento finalizado.

Ilimitado es adecuado para practicar. En una actividad calificada, limite los intentos y considere liberar la solución solo después del último.';
$string['attemptlimit_unlimited'] = 'Ilimitados';
$string['cli_decommission_aborted'] = 'Cancelado, no se registró nada.';
$string['cli_decommission_blocked'] = 'La eliminación de los datos heredados de la versión 1 está bloqueada:';
$string['cli_decommission_checkonly'] = 'Solo comprobación, no se registró nada.';
$string['cli_decommission_confirm'] = '¿Aprobar la eliminación? La próxima actualización de este plugin eliminará entonces los datos heredados de la versión 1 de forma irreversible. Escriba "yes" para continuar:';
$string['cli_decommission_help'] = 'Eliminar los datos heredados de la versión 1 de mod_elang.

Este script solo registra la decisión. Las tablas elang_cues, elang_users,
elang_help, elang_check y la columna elang.options las elimina la próxima
actualización de este plugin, y solo si entonces nada lo bloquea.

Options:
  --check    Mostrar qué queda y qué bloquea la eliminación; no registrar nada.
  --approve  Registrar la aprobación si nada lo bloquea.
  --yes      No preguntar (con --approve).
  --revoke   Retirar una aprobación registrada.
  -h, --help Esta ayuda.';
$string['cli_decommission_left'] = 'Estructuras heredadas de la versión 1 en este sitio: {$a}';
$string['cli_decommission_noadmin'] = 'No se encontró ninguna cuenta de administrador del sitio. La aprobación se registra a nombre de una, así que no se registró nada.';
$string['cli_decommission_noapproval'] = 'No había ninguna aprobación registrada.';
$string['cli_decommission_orphans'] = 'Filas heredadas de actividades que ya no existen (se eliminan con sus tablas): {$a}';
$string['cli_migrate_aborted'] = 'Cancelado, no se puso nada en cola.';
$string['cli_migrate_badblocksize'] = '--blocksize debe ser un número entero positivo.';
$string['cli_migrate_confirm'] = 'Esto pone en cola una tarea en segundo plano que escribe datos nuevos de la versión 2 para las actividades de la lista anterior (actividades por ejecución de la tarea: {$a}). Las tablas de la versión 1 y elang.options quedan intactas. Escriba "yes" para continuar:';
$string['cli_migrate_dryrun'] = 'Solo simulación, no se escribió nada. Vuelva a ejecutarlo con --execute para migrar.';
$string['cli_migrate_entry'] = 'Actividad {$a->id} «{$a->name}»: segmentos: {$a->cues}, huecos: {$a->gaps}, estudiantes: {$a->learners}, algoritmo de evaluación: {$a->algorithm}';
$string['cli_migrate_help'] = 'Migrar las actividades de la versión 1 de mod_elang a la versión 2.

Options:
  --dry-run        Mostrar lo que se migraría; no escribir nada.
  --execute        Poner en cola la tarea de migración en segundo plano.
  --blocksize=<n>  Actividades por ejecución de la tarea (predeterminado: {$a}; solo con --execute).
  --yes            No pedir confirmación (solo con --execute).
  -h, --help       Esta ayuda.

Se requiere exactamente una de las opciones --dry-run o --execute.';
$string['cli_migrate_pending'] = 'Actividades de la versión 1 pendientes de migrar: {$a}';
$string['cli_migrate_queued'] = 'La tarea de migración se ha puesto en cola. Se ejecuta en la siguiente pasada del cron (php admin/cli/cron.php) o de inmediato mediante: php admin/cli/adhoc_task.php --execute';
$string['completiondetail_completionfinishattempt'] = 'Finalizar un intento';
$string['completionfinishattempt'] = 'El estudiante debe finalizar un intento';
$string['cuepausemode'] = 'Pausa en los límites de los subtítulos';
$string['cuepausemode_auto'] = 'Automático';
$string['cuepausemode_help'] = 'Si el medio se detiene al final de un subtítulo.

* Automático — la reproducción continúa y solo se detiene al final de un subtítulo mientras se está trabajando en él, es decir, tras pulsar en él o en uno de sus huecos, o al situar en uno de ellos el foco del teclado.
* Detenerse en cada subtítulo sin responder — la reproducción se detiene al final de cada subtítulo que aún tenga un hueco vacío y espera a que se reanude.
* No detenerse nunca — la reproducción continúa hasta el final del medio.

Ninguna de las dos primeras se detiene en un subtítulo cuyos huecos estén todos rellenos: eso es trabajo terminado, y detenerse ahí pediría una pulsación de tecla sin efecto. Esto significa también que un segundo recorrido por un ejercicio solo se detiene donde todavía falta algo.';
$string['cuepausemode_nostop'] = 'No detenerse nunca';
$string['cuepausemode_stop'] = 'Detenerse en cada subtítulo sin responder';
$string['decommission_blocker_pending'] = 'Actividades de la versión 1 aún sin migrar: {$a->count} (identificadores: {$a->examples})';
$string['decommission_blocker_queued'] = 'Hay una tarea de migración de la versión 1 en cola o en ejecución.';
$string['decommission_blocker_stalesignoff'] = 'Actividades aprobadas cuya fuente de la versión 1 o versión migrada cambió después de la aprobación: {$a->count} (identificadores: {$a->examples})';
$string['decommission_blocker_unapproved'] = 'Actividades migradas aún sin aprobar: {$a->count} (identificadores: {$a->examples})';
$string['decommission_blocker_unclassified'] = 'Actividades con filas antiguas de la versión 1 pero sin origen registrado: {$a->count} (identificadores: {$a->examples})';
$string['decommission_blocker_unreviewedsignoff'] = 'Actividades aprobadas sin un resumen de revisión guardado (la aprobación nunca se contrastó con una revisión): {$a->count} (identificadores: {$a->examples})';
$string['editor_addcue'] = 'Añadir segmento';
$string['editor_addgap'] = 'Crear hueco a partir de la selección';
$string['editor_addhint'] = 'Añadir pista';
$string['editor_addvariant'] = 'Añadir variante';
$string['editor_advanced'] = 'Ajustes avanzados';
$string['editor_algoexact'] = 'Coincidencia exacta';
$string['editor_algorithm'] = 'Comparación';
$string['editor_algowordrecognized'] = 'Aceptar respuestas próximas';
$string['editor_answers'] = 'Variantes aceptadas';
$string['editor_autosaved'] = 'Todos los cambios se han guardado.';
$string['editor_autosaveerror'] = 'No se pudo guardar automáticamente — use Guardar para reintentarlo.';
$string['editor_captureend'] = 'Fijar el final desde la reproducción';
$string['editor_capturestart'] = 'Fijar el inicio desde la reproducción';
$string['editor_createdraft'] = 'Crear un borrador nuevo';
$string['editor_cueactions'] = 'Acciones del segmento';
$string['editor_cuecount'] = 'Segmentos: {$a}';
$string['editor_cuenotsaved'] = 'Sin guardar';
$string['editor_currentmedia'] = 'Medio actual:';
$string['editor_deletecue'] = 'Eliminar segmento';
$string['editor_deletegap'] = 'Eliminar hueco';
$string['editor_emptytranscript'] = '(aún no hay texto)';
$string['editor_endtime'] = 'Fin';
$string['editor_formatsubrip'] = 'SubRip (.srt)';
$string['editor_formatwebvtt'] = 'WebVTT (.vtt)';
$string['editor_gapcount'] = 'Huecos: {$a}';
$string['editor_gaphasalternatives'] = 'tiene variantes aceptadas';
$string['editor_gaphashints'] = 'tiene pistas';
$string['editor_gapmode_exact'] = 'coincidencia exacta';
$string['editor_gapmode_wordrecognized'] = 'se aceptan respuestas próximas';
$string['editor_gaprange'] = 'Posición del hueco (caracteres)';
$string['editor_gaprangevalue'] = 'Posición del hueco (caracteres): {$a->start}–{$a->end}';
$string['editor_gapunplaceable_outofrange'] = 'Este hueco está fuera del texto y no se puede mostrar en su lugar.';
$string['editor_gapunplaceable_overlap'] = 'Este hueco se solapa con otro y no se puede mostrar en su lugar.';
$string['editor_gotomedia'] = 'Ir a Medios';
$string['editor_heading'] = 'Editor de contenido del ejercicio';
$string['editor_hints'] = 'Pistas';
$string['editor_hinttext'] = 'Texto de la pista';
$string['editor_hinttype'] = 'Tipo';
$string['editor_hinttype_firstletter'] = 'Primera letra';
$string['editor_hinttype_partial'] = 'Parcial';
$string['editor_hinttype_solution'] = 'Solución';
$string['editor_hinttype_text'] = 'Texto libre';
$string['editor_hinttype_translation'] = 'Traducción';
$string['editor_hinttype_wordlength'] = 'Longitud de la palabra';
$string['editor_import'] = 'Importar subtítulos';
$string['editor_importappend'] = 'Añadir a los segmentos existentes';
$string['editor_importapply'] = 'Importar';
$string['editor_importcancel'] = 'Cancelar';
$string['editor_importcheck'] = 'Comprobar el contenido';
$string['editor_importchecking'] = 'Comprobando…';
$string['editor_importcuecount'] = 'Segmentos encontrados';
$string['editor_importduration'] = 'Duración';
$string['editor_importedcues'] = 'Segmentos importados: {$a}';
$string['editor_importfilehint'] = 'Elija un fichero WebVTT (.vtt) o SubRip (.srt) con subtítulos.';
$string['editor_importformat'] = 'Formato';
$string['editor_importfromfile'] = 'Subir fichero';
$string['editor_importfromtext'] = 'Pegar texto';
$string['editor_importgapcount'] = 'Huecos encontrados';
$string['editor_importhint'] = 'Pegue contenido WebVTT o SubRip y luego impórtelo como segmentos.';
$string['editor_importparseerror'] = 'Este contenido no se ha podido leer como WebVTT ni SubRip.';
$string['editor_importpastedtext'] = 'Texto pegado';
$string['editor_importreaderror'] = 'No se ha podido leer el fichero.';
$string['editor_importready'] = 'Listo para importar';
$string['editor_importreplace'] = 'Sustituir todos los segmentos';
$string['editor_importreplacedcues'] = 'Segmentos sustituidos; importados de nuevo: {$a}';
$string['editor_importsource'] = 'Origen';
$string['editor_importsummary'] = 'Lo que se ha encontrado';
$string['editor_importtoolarge'] = 'Este fichero ocupa {$a->size}; la importación admite como máximo {$a->max}.';
$string['editor_importwrongtype'] = 'Elija un fichero de subtítulos ({$a}).';
$string['editor_insertafter'] = 'Insertar segmento después';
$string['editor_insertbefore'] = 'Insertar segmento antes';
$string['editor_invalidtime'] = 'Introduzca un tiempo con el formato mm:ss.SSS, por ejemplo 01:05.400.';
$string['editor_linkurl'] = 'Enlace de referencia';
$string['editor_linkurl_help'] = 'Se muestra junto al hueco como lugar donde consultar la palabra. Déjelo vacío para no ofrecer ninguno.';
$string['editor_loaderror'] = 'No se ha podido cargar el editor. Vuelva a cargar la página.';
$string['editor_loaderrorreason'] = 'No se ha podido cargar el editor: {$a}';
$string['editor_loading'] = 'Cargando el editor…';
$string['editor_maxlength'] = 'Longitud máxima';
$string['editor_maxlength_help'] = 'Limita cuánto puede escribir un estudiante. 0 significa sin límite.';
$string['editor_media'] = 'Medios';
$string['editor_mediafile'] = 'Fichero subido';
$string['editor_mediakind'] = 'Tipo de medio';
$string['editor_medianone'] = 'Ninguno';
$string['editor_mediaprovider'] = 'Proveedor';
$string['editor_mediaproviderref'] = 'Referencia del proveedor';
$string['editor_mediaproviderrefhint'] = 'Identificador o enlace del vídeo en cualquier forma habitual (p. ej. youtu.be/…).';
$string['editor_mediasaved'] = 'Medio guardado.';
$string['editor_mediaurl'] = 'Dirección directa';
$string['editor_nocues'] = 'Aún no hay segmentos. Añada uno o importe subtítulos.';
$string['editor_nocueselected'] = 'Seleccione un segmento de la lista para editarlo.';
$string['editor_nocuesmatch'] = 'Ningún segmento coincide con esta búsqueda.';
$string['editor_nodraftnotice'] = 'No hay ningún borrador que editar. Un borrador nuevo empieza como copia de la versión publicada; el alumnado sigue viendo la versión publicada hasta que se publique el borrador.';
$string['editor_nogaps'] = 'Sin huecos';
$string['editor_nomedia'] = 'ninguno';
$string['editor_nomedianotice'] = 'Añada primero el fichero de vídeo o audio en la pestaña Medios. Los subtítulos se sincronizan con el medio, así que el editor lo necesita antes de que pueda trabajar con segmentos y huecos.';
$string['editor_novideotrack'] = 'Este navegador no puede descodificar la pista de vídeo de este medio (solo suena el audio); los estudiantes verían una imagen en negro. Vuelva a codificar el fichero como H.264/MP4 (por ejemplo con ffmpeg o HandBrake) y súbalo de nuevo.';
$string['editor_onboardinggaps'] = 'Seleccione una palabra en un segmento y márquela como hueco.';
$string['editor_onboardingimport'] = 'Importe subtítulos WebVTT/SubRip, o añada segmentos a mano.';
$string['editor_onboardingintro'] = 'Cree un ejercicio en tres pasos:';
$string['editor_onboardingmedia'] = 'Elija un medio (subida, dirección o proveedor).';
$string['editor_onboardingtitle'] = 'Comience su ejercicio';
$string['editor_onlywarnings'] = 'Solo los segmentos con avisos';
$string['editor_parsegaps'] = 'Reconocer las marcas de hueco: [palabra] crea un hueco con pistas permitidas, {palabra} uno sin ellas.';
$string['editor_penalty'] = 'Penalización';
$string['editor_poster'] = 'Imagen de portada';
$string['editor_preview'] = 'Vista previa del estudiante';
$string['editor_problem_afterduration'] = 'El final es posterior al final del medio.';
$string['editor_problem_endbeforestart'] = 'El final está en la misma posición que el inicio o antes.';
$string['editor_problem_negativestart'] = 'El inicio es anterior al comienzo de la grabación.';
$string['editor_publish'] = 'Publicar';
$string['editor_publishblocked'] = 'Algunos subtítulos aún no se pueden guardar. Corríjalos antes de publicar.';
$string['editor_published'] = 'Versión publicada.';
$string['editor_removehint'] = 'Quitar la pista';
$string['editor_removevariant'] = 'Quitar';
$string['editor_repaircue'] = 'Corregir el final';
$string['editor_ruleapplied'] = 'Se han creado %count% huecos a partir de la regla.';
$string['editor_ruleapply'] = 'Aplicar %count% huecos';
$string['editor_ruleerror'] = 'No se han podido generar los huecos.';
$string['editor_ruleeverynth'] = 'Cada n palabras';
$string['editor_rulefound'] = 'La regla ha encontrado %count% huecos.';
$string['editor_rulegenerate'] = 'Generar huecos';
$string['editor_ruleinterval'] = 'Intervalo (n)';
$string['editor_ruletype'] = 'Regla de huecos';
$string['editor_rulewordlist'] = 'Palabras que ocultar';
$string['editor_rulewords'] = 'Lista de palabras';
$string['editor_save'] = 'Guardar el borrador';
$string['editor_saved'] = 'Borrador guardado.';
$string['editor_savedwithproblems'] = 'Se guardó lo que se pudo guardar; algunos subtítulos necesitan atención.';
$string['editor_saveerror'] = 'No se ha podido guardar el borrador.';
$string['editor_savemedia'] = 'Guardar el medio';
$string['editor_saving'] = 'Guardando…';
$string['editor_searchcues'] = 'Buscar segmentos';
$string['editor_selecttext'] = 'Seleccione primero la palabra que se ocultará en la transcripción.';
$string['editor_sizebytes'] = '{$a} B';
$string['editor_sizekb'] = '{$a} KB';
$string['editor_sizemb'] = '{$a} MB';
$string['editor_solution'] = 'Solución';
$string['editor_starttime'] = 'Inicio';
$string['editor_timerange'] = '{$a->start} – {$a->end}';
$string['editor_transcript'] = 'Transcripción';
$string['editor_unsaved'] = 'Cambios sin guardar';
$string['editor_uploadmedia'] = 'Subir ficheros de medios';
$string['editor_variantisregex'] = 'Tratar {$a} como una expresión regular';
$string['editor_variantmatching'] = 'Cómo se comparan las variantes aceptadas';
$string['editor_warnemptysolution'] = 'Un hueco sin solución';
$string['editor_warnnotranscript'] = 'Sin texto';
$string['editor_warntiming'] = 'El final no es posterior al inicio';
$string['editor_waveform'] = 'Forma de onda del audio';
$string['elang:addinstance'] = 'Añadir un nuevo dictado en vídeo';
$string['elang:attempt'] = 'Realizar un dictado en vídeo';
$string['elang:deleteattempts'] = 'Eliminar los intentos de los estudiantes';
$string['elang:exportreports'] = 'Exportar informes con datos personales';
$string['elang:exportsolution'] = 'Exportar la transcripción completa con las soluciones';
$string['elang:exporttranscript'] = 'Exportar la hoja de trabajo como documento';
$string['elang:manage'] = 'Crear y editar el contenido de los ejercicios';
$string['elang:useregex'] = 'Usar expresiones regulares en las respuestas aceptadas';
$string['elang:view'] = 'Ver un dictado en vídeo';
$string['elang:viewreports'] = 'Ver los informes de los estudiantes';
$string['error_attemptlimitreached'] = 'Ha agotado todos los intentos permitidos en esta actividad (máximo: {$a}).';
$string['error_attemptnotinprogress'] = 'Este intento ya no está en curso.';
$string['error_contentlimit'] = 'El contenido supera un límite ({$a->what}: como máximo {$a->limit}).';
$string['error_couldnotobtainlock'] = 'No se ha podido obtener un bloqueo para esta operación. Inténtelo de nuevo.';
$string['error_draftchanged'] = 'El borrador que mostraba esta página se ha publicado, descartado o sustituido mientras tanto. No se ha guardado nada; la página muestra ahora el estado actual.';
$string['error_draftrevisionmismatch'] = 'Este borrador ha cambiado desde que lo cargó. Vuelva a cargarlo e inténtelo de nuevo.';
$string['error_duplicatecuekey'] = 'Dos segmentos comparten la clave «{$a}»; cada segmento necesita una clave única.';
$string['error_duplicategapkey'] = 'Dos huecos del mismo segmento comparten la clave «{$a}»; cada hueco necesita una clave única.';
$string['error_duplicatehintlevel'] = 'Un hueco tiene dos pistas en el nivel {$a}; cada nivel debe ser único.';
$string['error_foreigndraftarea'] = 'El área de subida no le pertenece. Vuelva a subir el archivo.';
$string['error_gapnotinattemptversion'] = 'Este hueco no pertenece a la versión del ejercicio de este intento.';
$string['error_importnocues'] = 'No se ha podido leer ningún subtítulo de este contenido. Un fichero WebVTT o SubRip tiene una línea de tiempo como 00:00:01.000 --> 00:00:04.000 encima de cada subtítulo.';
$string['error_importnotutf8'] = 'Este fichero no es UTF-8 válido. Probablemente se guardó con una codificación antigua — ábralo en un editor de texto y vuelva a guardarlo como UTF-8.';
$string['error_importtoolarge'] = 'Este fichero ocupa {$a->size}; la importación admite como máximo {$a->max}. Un fichero de subtítulos de la grabación de una clase es mucho menor, así que es poco probable que lo sea.';
$string['error_importtoomanycues'] = 'Subtítulos en este fichero: {$a->count}; la importación admite como máximo {$a->max}.';
$string['error_invalidattemptlimit'] = 'Elija uno de los números de intentos ofrecidos.';
$string['error_invalidcuepausemode'] = 'Elija una de las opciones ofrecidas para la pausa en los límites de los subtítulos.';
$string['error_invalidcuetime'] = 'Los tiempos de los segmentos deben ser milisegundos enteros entre 0 y 24 horas.';
$string['error_invalidgradingalgorithm'] = 'El algoritmo de evaluación «{$a}» no es ni exact ni wordrecognized.';
$string['error_invalidhintlevel'] = 'Los niveles de pista deben ser números enteros de 1 a {$a}.';
$string['error_invalidhinttype'] = 'El tipo de pista «{$a}» no es uno de los tipos permitidos.';
$string['error_invalidisregex'] = 'El marcador de expresión regular de una variante debe ser 0 o 1.';
$string['error_invalidlinkurl'] = 'El enlace de un hueco debe ser una dirección completa que empiece por http:// o https://.';
$string['error_invalidmaxlength'] = 'La longitud máxima de respuesta de un hueco, en caracteres, debe estar entre 0 y {$a}.';
$string['error_invalidmediaduration'] = 'La duración del medio debe estar entre 0 y 86400 segundos.';
$string['error_invalidmediafile'] = 'El archivo subido no es un archivo de audio o vídeo que esta actividad pueda reproducir.';
$string['error_invalidmediakind'] = 'El tipo de medio elegido no es file, url ni provider.';
$string['error_invalidmediamime'] = 'El tipo de medio debe ser un tipo de audio o vídeo, como video/mp4.';
$string['error_invalidpenalty'] = 'La penalización de una pista debe estar entre 0 y 1.';
$string['error_invalidposterfile'] = 'El póster debe ser una imagen JPEG, PNG, GIF o WebP.';
$string['error_invalidproviderref'] = '«{$a}» no es un identificador o enlace de vídeo reconocido para este proveedor.';
$string['error_invalidregexpattern'] = '«{$a}» no es una expresión regular válida.';
$string['error_invalidsolutionavailability'] = 'Elija una de las opciones ofrecidas para cuándo pueden ver los estudiantes la transcripción con las soluciones.';
$string['error_invalidsolutionrelease'] = 'Elija una de las opciones de liberación ofrecidas.';
$string['error_invalidsourceurl'] = 'Introduzca una dirección completa que empiece por http:// o https://, o un enlace de YouTube o Vimeo.';
$string['error_invalidsubtitleposition'] = 'Elija una de las opciones ofrecidas para dónde se muestran los subtítulos.';
$string['error_invalidtext'] = 'El contenido incluye una clave vacía o un texto que no es UTF-8 válido.';
$string['error_invalidv1cuejson'] = 'No se ha podido analizar este segmento de la versión 1.';
$string['error_mediacombination'] = 'El medio guardado mezcla ajustes de distintos tipos de medio.';
$string['error_mediafiletoolarge'] = 'El archivo supera el tamaño permitido de {$a}.';
$string['error_mediaformstale'] = 'El medio no se ha guardado: el borrador se ha modificado en otro lugar (otra pestaña, el editor o una publicación) desde que se cargó esta página. La página muestra ahora el estado actual; revíselo y vuelva a guardar.';
$string['error_negativegapoffset'] = 'La posición y la longitud de un hueco no pueden ser negativas.';
$string['error_noaccesstoattempt'] = 'No tiene acceso a este intento.';
$string['error_nomorehints'] = 'No hay más pistas disponibles para este hueco.';
$string['error_nopublishedversion'] = 'Este ejercicio todavía no tiene contenido publicado.';
$string['error_postrequired'] = 'Esta acción solo se puede realizar con su botón en la página.';
$string['error_regextoocostly'] = 'Comprobar la expresión regular \'{$a}\' podría tardar demasiado. Simplifíquela, por ejemplo evitando repeticiones anidadas como (a+)+.';
$string['error_responsetoolong'] = 'Su respuesta es demasiado larga. Número máximo de caracteres para este hueco: {$a}.';
$string['error_solutionnotavailable'] = 'La transcripción con las soluciones no está disponible para usted en esta actividad.';
$string['error_solutionreleasenolimit'] = 'La solución solo puede esperar al último intento si el número de intentos está limitado.';
$string['error_staleattemptstate'] = 'Su vista de este intento no está actualizada. Vuelva a cargar el estado actual e inténtelo de nuevo.';
$string['error_toomanymediafiles'] = 'Una versión solo puede contener un archivo multimedia y una imagen de póster.';
$string['error_transcriptnotavailable'] = 'No hay ninguna transcripción disponible para descargar en esta actividad.';
$string['error_unknowngaprule'] = 'Tipo de regla de huecos desconocido «{$a}».';
$string['error_unknownmediaprovider'] = '«{$a}» no es uno de los proveedores de medios admitidos.';
$string['error_v1alreadyapproved'] = 'La migración de la actividad {$a} ya está aprobada.';
$string['error_v1decommissionblocked'] = 'La eliminación de los datos heredados de la versión 1 está bloqueada: {$a}';
$string['error_v1digestencoding'] = 'Los datos de la versión 1 en {$a} no se pueden resumir de forma canónica (por ejemplo, por un UTF-8 no válido). Nada que dependa de ellos se puede verificar, aprobar ni eliminar hasta que se corrijan los datos.';
$string['error_v1findingsnotaccepted'] = 'La verificación encontró diferencias ({$a}). Apruebe solo después de aceptarlas explícitamente como excepción.';
$string['error_v1lifecyclebusy'] = 'Ahora mismo se está ejecutando otro paso de la migración de la versión 1. Vuelva a intentarlo en un momento.';
$string['error_v1nolegacydata'] = 'En este sitio ya no quedan datos heredados de la versión 1.';
$string['error_v1notmigrated'] = 'La actividad {$a} no es una actividad migrada de la versión 1.';
$string['error_v1removalinprogress'] = 'La eliminación de los datos antiguos de la versión 1 ha comenzado y no ha terminado. Las aprobaciones, retiradas, migraciones y verificaciones solo volverán a ser posibles cuando una actualización haya completado la eliminación.';
$string['error_v1removalinterrupted_busy'] = 'mod_elang: la eliminación de los datos antiguos de la versión 1 ha comenzado pero no puede continuar: se está ejecutando otro paso de la migración de la versión 1. La versión del complemento no cambia; vuelva a ejecutar la actualización.';
$string['error_v1removalinterrupted_stale'] = 'mod_elang: la eliminación de los datos antiguos de la versión 1 ha comenzado pero se detuvo antes de su siguiente paso, porque algo difiere de la aprobación: {$a}. No se eliminó nada más y la versión del complemento no cambia. Restaure el estado aprobado (o la copia de seguridad de la base de datos) y vuelva a ejecutar la actualización.';
$string['error_v1removalstarted'] = 'La eliminación de los datos antiguos de la versión 1 ha comenzado; no se puede poner en cola ninguna otra migración.';
$string['error_v1stalereview'] = 'La migración de la actividad {$a} ha cambiado desde que se verificó, o nunca se verificó. Verifíquela de nuevo y revise el nuevo resultado antes de aprobarla.';
$string['error_versionnotadraft'] = 'Solo se puede editar una versión que sea borrador.';
$string['error_versionnotfound'] = 'Esa versión del ejercicio ya no existe.';
$string['error_versionnotpublishable'] = 'Esta versión no se puede publicar: {$a}';
$string['event_v1decommissionapproved'] = 'Eliminación de los datos heredados de la versión 1 aprobada';
$string['event_v1migrationapproved'] = 'Migración de la versión 1 aprobada';
$string['export_audienceafterlastattempt'] = 'Los estudiantes pueden descargarlo una vez agotados todos sus intentos';
$string['export_audienceaftersubmission'] = 'Los estudiantes pueden descargarlo una vez finalizado un intento de la versión actual';
$string['export_audiencealways'] = 'Los estudiantes pueden descargarlo en cualquier momento';
$string['export_audiencestaff'] = 'Solo personal docente con permiso — no se ofrece a los estudiantes';
$string['export_docx'] = 'Descargar como Word (DOCX)';
$string['export_downloadpdf'] = 'Descargar el PDF';
$string['export_heading'] = 'Exportar la transcripción';
$string['export_intro'] = 'Descargue la transcripción de este ejercicio en varios formatos.';
$string['export_moreformats'] = 'Más formatos';
$string['export_nocontent'] = 'Todavía no hay ninguna transcripción publicada que exportar.';
$string['export_odt'] = 'Descargar como OpenDocument (ODT)';
$string['export_solution'] = 'Transcripción con soluciones';
$string['export_solutionhint'] = 'El texto completo con la solución de cada hueco visible.';
$string['export_text'] = 'Descargar como texto';
$string['export_versionnote'] = 'Las exportaciones se basan en la versión actualmente publicada de este ejercicio.';
$string['export_worksheet'] = 'Hoja de trabajo (huecos ocultos)';
$string['export_worksheethint'] = 'El texto con cada hueco oculto. Listo para repartir como material del estudiante.';
$string['filearea_media'] = 'Medios';
$string['filearea_poster'] = 'Imagen de portada';
$string['gradingheading'] = 'Evaluación de las respuestas';
$string['gradingriskwarning'] = 'Si los estudiantes pueden obtener la solución mientras aún les quedan intentos, pueden mejorar su calificación con la solución a mano, porque la calificación es el mejor intento finalizado. En una actividad calificada, limite los intentos y libere la solución solo después del último intento permitido; para practicar, esto es intencionado.';
$string['import_badtiming'] = 'No se ha podido leer la línea de tiempo: {$a}';
$string['import_emptytranscript'] = 'Se ha omitido un segmento sin texto.';
$string['import_warnlinetoolong'] = 'Se ha omitido el bloque {$a->block}: una de sus líneas es más larga de lo que puede ser una línea de subtítulo (número máximo de caracteres: {$a->max}).';
$string['jarothreshold'] = 'Umbral de similitud';
$string['jarothreshold_help'] = 'Para los huecos configurados como «Aceptar respuestas próximas», este es el parecido de Jaro mínimo entre la respuesta esperada y la escrita. El valor 1 exige una coincidencia exacta tras la normalización propia del idioma; los valores menores aceptan grafías cada vez más distintas.';
$string['jarothresholdrange'] = 'El umbral debe estar entre 0 y 1.';
$string['language'] = 'Idioma del contenido';
$string['language_help'] = 'Elija el idioma del contenido del ejercicio. Determina cómo se comparan las respuestas, incluidas las mayúsculas y la transliteración. Elija «Genérico (sin especificar)» si no debe aplicarse ningún tratamiento propio de un idioma. Las nuevas versiones de contenido parten de este ajuste.';
$string['language_none'] = 'Genérico (sin especificar)';
$string['limitname_answers'] = 'respuestas aceptadas por hueco';
$string['limitname_characters'] = 'caracteres';
$string['limitname_contentchars'] = 'caracteres de texto en toda la versión';
$string['limitname_cues'] = 'subtítulos';
$string['limitname_gaps'] = 'huecos';
$string['limitname_gapspercue'] = 'huecos por subtítulo';
$string['limitname_hints'] = 'pistas por hueco';
$string['limitname_regexanswers'] = 'respuestas con expresión regular en toda la versión';
$string['limitname_totalanswers'] = 'respuestas aceptadas en toda la versión';
$string['limitname_totalhints'] = 'pistas en toda la versión';
$string['media_cuenote'] = 'Los subtítulos y huecos existentes se conservan al cambiar de medio. Sus tiempos no se ajustan, así que revíselos después en el editor.';
$string['media_current'] = 'Medio actual';
$string['media_heading'] = 'Medios';
$string['media_intro'] = 'Elija el vídeo o audio en el que se basa este ejercicio. Los subtítulos se sincronizan con él, así que esto va primero.';
$string['media_none'] = 'Todavía no se ha definido ningún medio para este ejercicio.';
$string['media_othersource'] = 'Otro origen';
$string['media_providerhint'] = 'Proveedores reconocidos: {$a}. Cualquier otra dirección se usa como dirección de medio directa.';
$string['media_sourceurl'] = 'Dirección del origen';
$string['media_sourceurl_help'] = 'Pegue la dirección de un vídeo en lugar de subir un fichero — un enlace de YouTube o Vimeo, o la dirección directa de un fichero de medio.

Una dirección introducida aquí sustituye al fichero subido. Déjela vacía para usar la subida de arriba.

Un vídeo de proveedor se reproduce en el marco del propio proveedor, que no informa de su tiempo de reproducción. Un ejercicio así muestra siempre los subtítulos debajo del medio y nunca se detiene en los límites de los subtítulos.

**Adónde van los datos.** Un marco de YouTube o Vimeo conecta el navegador de cada estudiante con esa empresa, que recibe entonces su dirección IP y los datos de su dispositivo. Por omisión, el ejercicio pregunta antes de hacerlo. Si su institución dispone de su propio servidor de medios — Opencast, Panopto, Kaltura o similar — pegue en su lugar la dirección directa del fichero desde allí: se trata como una dirección de medio normal, conserva la posición de los subtítulos y el ajuste de pausa que haya elegido, y no interviene ningún tercero.';
$string['migratev1_acceptfindings'] = 'He revisado las diferencias ({$a}) y las acepto como excepción.';
$string['migratev1_activityheading'] = 'Actividad {$a}';
$string['migratev1_activitylabel'] = '{$a->name} (id {$a->id})';
$string['migratev1_approvalheading'] = 'Migradas, pendientes de revisión';
$string['migratev1_approvebutton'] = 'Aprobar esta migración';
$string['migratev1_approved'] = 'El dictado en vídeo {$a} se ha marcado como aprobado.';
$string['migratev1_colactivity'] = 'Actividad';
$string['migratev1_colalgorithm'] = 'Algoritmo de evaluación';
$string['migratev1_colcues'] = 'Segmentos';
$string['migratev1_colgaps'] = 'Huecos';
$string['migratev1_colissues'] = 'Incidencias';
$string['migratev1_collearners'] = 'Estudiantes';
$string['migratev1_confirmdecommission'] = '¿Aprobar la eliminación de las tablas heredadas de la versión 1 y de elang.options? La próxima actualización de este plugin las eliminará de forma irreversible; hasta entonces la aprobación se puede retirar. Filas heredadas de actividades que ya no existen, eliminadas con sus tablas: {$a}.';
$string['migratev1_confirmmigrate'] = 'Esto pondrá en cola una tarea en segundo plano que escribirá los datos de la versión 2 para cada actividad de la lista anterior. Las tablas de la versión 1 y elang.options quedan intactas. ¿Continuar?';
$string['migratev1_decommissionapproved'] = 'Se ha aprobado la eliminación de los datos heredados de la versión 1. La llevará a cabo la próxima actualización de este plugin.';
$string['migratev1_decommissionblocked'] = 'La eliminación de los datos heredados de la versión 1 sigue bloqueada; vea la lista siguiente.';
$string['migratev1_decommissionblockedintro'] = 'La eliminación de los datos heredados de la versión 1 está bloqueada hasta que:';
$string['migratev1_decommissionbutton'] = 'Aprobar la eliminación de los datos heredados de la versión 1';
$string['migratev1_decommissioned'] = 'Los datos heredados de la versión 1 se eliminaron el {$a}.';
$string['migratev1_decommissionheading'] = 'Eliminar los datos heredados de la versión 1';
$string['migratev1_decommissionintent'] = 'Una actualización se detuvo al eliminar {$a}. Vuelva a ejecutar la actualización: completará este paso si no ha cambiado nada más y, de lo contrario, se detendrá sin eliminar nada.';
$string['migratev1_decommissionprogress'] = 'Ya eliminado por una actualización interrumpida: {$a}. Vuelva a ejecutar la actualización para terminar.';
$string['migratev1_decommissionready'] = 'Todas las actividades de la versión 1 se han migrado y aprobado. Puede aprobar la eliminación de las tablas heredadas de la versión 1 y de elang.options; la próxima actualización de este plugin la llevará a cabo de forma irreversible.';
$string['migratev1_decommissionrevokebutton'] = 'Retirar la aprobación';
$string['migratev1_decommissionrevoked'] = 'Se ha retirado la aprobación para eliminar los datos heredados de la versión 1.';
$string['migratev1_decommissionscheduled'] = 'Eliminación aprobada el {$a}. La llevará a cabo la próxima actualización de este plugin.';
$string['migratev1_decommissionstale'] = 'Eliminación aprobada el {$a}, pero el conjunto de actividades de la versión 1 ha cambiado desde entonces. La aprobación no se llevará a cabo; retírela y apruebe de nuevo.';
$string['migratev1_heading'] = 'Migrar las actividades de la versión 1';
$string['migratev1_invalidlink'] = 'id del segmento {$a->cueid}, hueco {$a->position}: {$a->url}';
$string['migratev1_legacyleft'] = 'Estructuras heredadas de la versión 1 en este sitio: {$a}';
$string['migratev1_migratebutton'] = 'Migrar estas actividades';
$string['migratev1_noissues'] = 'Ninguna';
$string['migratev1_nonepending'] = 'No hay actividades de la versión 1 pendientes de migrar.';
$string['migratev1_nonependingapproval'] = 'No hay actividades migradas pendientes de revisión.';
$string['migratev1_notablespresent'] = 'No se han encontrado tablas heredadas de la versión 1 en este sitio. No hay nada que migrar.';
$string['migratev1_notverified'] = 'Aún no verificada.';
$string['migratev1_orphanedcue'] = 'id_user={$a->userid} id_cue={$a->cueid} (ningún segmento migrado coincidente)';
$string['migratev1_orphanedgap'] = 'id_user={$a->userid} id_cue={$a->cueid} position={$a->position} (ningún hueco migrado coincidente)';
$string['migratev1_parseerror'] = 'id del segmento {$a->cueid} (número {$a->number}): {$a->message}';
$string['migratev1_parseerrorcount'] = 'Segmentos que no se han podido analizar: {$a}';
$string['migratev1_pendingheading'] = 'Todavía sin migrar';
$string['migratev1_queued'] = 'La tarea de migración se ha puesto en cola. Se ejecutará en la siguiente pasada del cron, o de inmediato mediante admin/cli/adhoc_task.php --execute.';
$string['migratev1_reviewstale'] = 'La migración ha cambiado desde su última verificación. Verifíquela de nuevo antes de aprobarla.';
$string['migratev1_verified'] = 'La migración de la actividad {$a} se ha verificado. Revise el resultado a continuación.';
$string['migratev1_verifiedclean'] = 'Verificado: los datos migrados coinciden con el origen de la versión 1 sin discrepancias.';
$string['migratev1_verifieddiscrepancies'] = 'La verificación ha encontrado discrepancias respecto al origen de la versión 1: {$a}';
$string['migratev1_verifybutton'] = 'Verificar';
$string['migratev1_verifyfailed'] = 'No se ha podido verificar esta actividad: {$a}';
$string['modulename'] = 'Dictado en vídeo';
$string['modulename_help'] = 'La actividad de dictado en vídeo permite a los estudiantes rellenar huecos en subtítulos sincronizados mientras ven o escuchan un vídeo.

Los profesores importan un fichero de subtítulos WebVTT o SubRip, marcan palabras o expresiones como huecos y configuran con qué rigor se comparan las respuestas. Los estudiantes recorren la transcripción segmento a segmento, piden pistas penalizadas y reciben una respuesta inmediata.';
$string['modulenameplural'] = 'Dictados en vídeo';
$string['nav_exportshort'] = 'Exportar';
$string['nav_media'] = 'Medios';
$string['nav_reports'] = 'Intentos';
$string['nav_subtitles'] = 'Subtítulos y huecos';
$string['noinstances'] = 'No hay dictados en vídeo en este curso.';
$string['overview_attempts'] = 'Intentos';
$string['playbackheading'] = 'Reproducción y subtítulos';
$string['playbackoverlayhint'] = 'Un subtítulo sobre la imagen muestra solo el que se está reproduciendo, por lo que la reproducción siempre se detiene al final de un subtítulo que aún tiene huecos por rellenar. Aquí no hay nada que elegir.';
$string['playbackproviderhint'] = 'Un vídeo de YouTube o Vimeo lo reproduce el proveedor en su propio marco, que no informa de su tiempo de reproducción. Un ejercicio así muestra siempre los subtítulos debajo del medio y nunca se detiene en los límites de los subtítulos, sea cual sea la opción elegida arriba. Los ficheros subidos y las direcciones de medio directas respetan ambos ajustes.';
$string['player_check'] = 'Comprobar la respuesta';
$string['player_consentaccept'] = 'Cargar el vídeo desde {$a}';
$string['player_consentdetail'] = 'Reproducirlo conecta su navegador con {$a}. {$a} recibe su dirección IP e información sobre su dispositivo, y puede leer las cookies que ya haya establecido. No se envía nada hasta que usted decida cargar el vídeo.';
$string['player_consentheading'] = 'Este vídeo lo proporciona {$a}';
$string['player_exitfullscreen'] = 'Salir de la pantalla completa';
$string['player_finish'] = 'Finalizar el intento';
$string['player_finished'] = 'Intento finalizado. Puntuación: %score%%';
$string['player_finishincomplete'] = 'Huecos todavía vacíos: {$a}. ¿Finalizar el intento de todos modos?';
$string['player_fullscreen'] = 'Pantalla completa';
$string['player_gaplabel'] = 'Hueco %gap%';
$string['player_gaplink'] = 'Abrir el enlace';
$string['player_gaplinkfor'] = 'Abrir el enlace: {$a}';
$string['player_hint'] = 'Mostrar una pista';
$string['player_loaderror'] = 'No se ha podido cargar el ejercicio. Vuelva a cargar la página.';
$string['player_loading'] = 'Cargando el ejercicio…';
$string['player_nocontent'] = 'Todavía no se ha publicado ningún contenido de ejercicio. Vuelva más tarde.';
$string['player_novideotrack'] = 'Su navegador no puede mostrar la pista de vídeo de este medio; el audio se reproducirá igualmente. Informe a su profesor.';
$string['player_outdatedattempt'] = 'Este ejercicio se ha actualizado desde que inició este intento. Está continuando con el contenido anterior; finalice este intento para trabajar la próxima vez con el ejercicio actualizado.';
$string['player_progress'] = 'Huecos respondidos: {$a->done} de {$a->total}';
$string['player_ready'] = 'Ejercicio listo.';
$string['player_scorelabel'] = 'Puntuación: %score%%';
$string['player_stateaccepted'] = 'Aceptada';
$string['player_statecorrect'] = 'Correcta';
$string['player_statehinted'] = 'Pista utilizada';
$string['player_statehintedwith'] = 'Pista utilizada: {$a}';
$string['player_stateincorrect'] = 'Incorrecta';
$string['player_submitfailed'] = 'No se ha podido guardar su respuesta. Inténtelo de nuevo.';
$string['player_transcriptheading'] = 'Transcripción';
$string['pluginadministration'] = 'Administración del dictado en vídeo';
$string['pluginname'] = 'Dictado en vídeo';
$string['privacy_metadata_elang'] = 'Para cada actividad, el registro de quién aprobó la migración unidireccional de su contenido de la 1.x.';
$string['privacy_metadata_elang_attempt'] = 'Para cada intento de un ejercicio, la actividad almacena quién lo hizo, cuándo, hasta dónde llegó y cómo se puntuó.';
$string['privacy_metadata_elang_attempt_answeredgaps'] = 'Cuántos huecos ha respondido el estudiante en este intento.';
$string['privacy_metadata_elang_attempt_attemptnumber'] = 'El número de orden de este intento para el usuario y la actividad.';
$string['privacy_metadata_elang_attempt_correctgaps'] = 'Cuántos huecos se aceptaron como correctos en este intento.';
$string['privacy_metadata_elang_attempt_exactgaps'] = 'Cuántos huecos se respondieron con una coincidencia exacta de caracteres en este intento.';
$string['privacy_metadata_elang_attempt_hintedgaps'] = 'Para cuántos huecos pidió el estudiante una pista en este intento.';
$string['privacy_metadata_elang_attempt_score'] = 'La puntuación obtenida en este intento.';
$string['privacy_metadata_elang_attempt_state'] = 'Si el intento está en curso, finalizado o abandonado.';
$string['privacy_metadata_elang_attempt_timefinish'] = 'El momento en que se finalizó el intento.';
$string['privacy_metadata_elang_attempt_timemodified'] = 'El momento de la última actualización del intento.';
$string['privacy_metadata_elang_attempt_timestart'] = 'El momento en que se inició el intento.';
$string['privacy_metadata_elang_attempt_totalgaps'] = 'El número total de huecos de la versión del ejercicio de este intento.';
$string['privacy_metadata_elang_attempt_userid'] = 'El identificador del usuario que realizó el intento.';
$string['privacy_metadata_elang_attempt_versionid'] = 'La versión del ejercicio sobre la que se realizó este intento.';
$string['privacy_metadata_elang_check'] = 'En un sitio actualizado desde la versión 1, las respuestas que comprobó la versión 1, hasta que se eliminen los datos antiguos. Se guardaron sin el identificador del estudiante y no se pueden atribuir a una persona.';
$string['privacy_metadata_elang_check_user'] = 'El texto que escribió un estudiante.';
$string['privacy_metadata_elang_migrationapproveduserid'] = 'El usuario que aprobó la migración de esta actividad desde mod_elang 1.x. Se almacena para que la aprobación siga siendo auditable.';
$string['privacy_metadata_elang_response'] = 'Para cada hueco que un estudiante responde dentro de un intento, la actividad almacena el texto de la respuesta y cómo se evaluó.';
$string['privacy_metadata_elang_response_accepted'] = 'Si la respuesta se aceptó como correcta para este hueco.';
$string['privacy_metadata_elang_response_hintlevel'] = 'El nivel de pista más alto revelado al estudiante para este hueco.';
$string['privacy_metadata_elang_response_responsetext'] = 'El texto que escribió el estudiante para este hueco.';
$string['privacy_metadata_elang_response_resultstate'] = 'La clasificación que dio el evaluador a esta respuesta (exacta, palabra reconocida, incorrecta o vacía).';
$string['privacy_metadata_elang_response_score'] = 'Los puntos que aportó esta respuesta, tras aplicar cualquier penalización por pista.';
$string['privacy_metadata_elang_response_timecreated'] = 'El momento en que se envió esta respuesta por primera vez.';
$string['privacy_metadata_elang_response_timemodified'] = 'El momento de la última actualización de esta respuesta.';
$string['privacy_metadata_elang_response_tries'] = 'Cuántas veces envió el estudiante una respuesta para este hueco.';
$string['privacy_metadata_elang_users'] = 'En un sitio actualizado desde la versión 1, el último progreso de cada estudiante en la versión 1, conservado hasta que se eliminen los datos antiguos tras la migración.';
$string['privacy_metadata_elang_users_id_user'] = 'El estudiante.';
$string['privacy_metadata_elang_users_json'] = 'Lo que el estudiante escribió por última vez en los huecos de un segmento y si usó la ayuda.';
$string['privacy_metadata_elang_version'] = 'Para cada versión de contenido, la actividad almacena qué usuario la modificó por última vez.';
$string['privacy_metadata_elang_version_usermodified'] = 'El usuario que modificó por última vez esta versión de contenido. Se almacena para poder auditar quién editó el contenido del ejercicio.';
$string['privacy_metadata_v1decommissionapproval'] = 'La aprobación para todo el sitio de eliminar los datos de la versión 1, conservada hasta que se haya ejecutado la eliminación.';
$string['privacy_metadata_v1decommissionapproval_value'] = 'El administrador que aprobó la eliminación, y cuándo.';
$string['privacy_provider_externallink'] = 'Cuando un ejercicio se basa en un vídeo de YouTube o Vimeo, abrirlo conecta el navegador del estudiante con ese proveedor. El plugin no envía nada por sí mismo, pero la conexión la provoca la actividad. Que ocurra o no depende del ajuste del sitio sobre el consentimiento al proveedor y de que el estudiante lo acepte.';
$string['privacy_provider_ipaddress'] = 'La dirección IP desde la que se conecta el navegador del estudiante.';
$string['privacy_provider_useragent'] = 'Los datos de navegador y dispositivo que envía el navegador.';
$string['provider_vimeo'] = 'Vimeo';
$string['provider_youtube'] = 'YouTube';
$string['providerconsent'] = 'Preguntar antes de incrustar YouTube o Vimeo';
$string['providerconsent_desc'] = 'Los ejercicios basados en un vídeo de YouTube o Vimeo muestran un aviso en lugar del vídeo y solo lo incrustan tras la aceptación del estudiante. Sin esto, el proveedor recibe la dirección IP y los datos del navegador del estudiante en cuanto se abre la página — antes de que nadie pulse reproducir. Desactívelo solo si su institución obtiene este consentimiento por otra vía.';
$string['report_actions'] = 'Acciones';
$string['report_answered'] = 'Respondidos';
$string['report_attemptnumber'] = 'Intento';
$string['report_back'] = 'Volver a todos los intentos';
$string['report_correct'] = 'Correctos';
$string['report_countpercent'] = '{$a->count} ({$a->percent} %)';
$string['report_delete'] = 'Eliminar';
$string['report_deleteconfirm'] = '¿Eliminar definitivamente este intento y todas sus respuestas? No se puede deshacer.';
$string['report_deleted'] = 'El intento se ha eliminado.';
$string['report_exact'] = 'Exactos';
$string['report_export'] = 'Exportar';
$string['report_filterany'] = 'Todos';
$string['report_filterapply'] = 'Aplicar los filtros';
$string['report_filterattempt'] = 'Número de intento';
$string['report_filterfrom'] = 'Iniciado desde';
$string['report_filterrangeerror'] = 'El final del intervalo es anterior a su inicio.';
$string['report_filterreset'] = 'Borrar los filtros';
$string['report_filterstate'] = 'Estado';
$string['report_filterto'] = 'Iniciado hasta';
$string['report_filteruser'] = 'Persona';
$string['report_finished'] = 'Finalizados';
$string['report_fraction'] = '{$a->part} / {$a->total}';
$string['report_heading'] = 'Intentos';
$string['report_hinted'] = 'Con pista';
$string['report_hints'] = 'Nivel de pista';
$string['report_kpianswered'] = 'Respondidos';
$string['report_kpiattempts'] = 'Intentos mostrados';
$string['report_kpiaverage'] = 'Puntuación media (finalizados)';
$string['report_kpicorrect'] = 'Aceptados';
$string['report_kpiexact'] = 'Exactamente correctos';
$string['report_kpifinished'] = 'Finalizados';
$string['report_kpihinted'] = 'Usaron una pista';
$string['report_kpihintedgaps'] = 'Necesitaron una pista';
$string['report_noattempts'] = 'Todavía no hay intentos.';
$string['report_nogaps'] = 'La versión sobre la que se hizo este intento no tiene huecos.';
$string['report_nomatchingattempts'] = 'Ningún intento coincide con estos filtros.';
$string['report_noresponse'] = 'Sin responder';
$string['report_noscope'] = 'No es miembro de ningún grupo cuyos intentos pueda ver en esta actividad, por lo que no se muestra ningún intento.';
$string['report_response'] = 'Respuesta';
$string['report_result_empty'] = 'Vacía';
$string['report_result_exact'] = 'Exacta';
$string['report_result_incorrect'] = 'Incorrecta';
$string['report_result_wordrecognized'] = 'Reconocida';
$string['report_score'] = 'Puntuación';
$string['report_solution'] = 'Solución';
$string['report_started'] = 'Iniciado';
$string['report_state'] = 'Estado';
$string['report_state_abandoned'] = 'Abandonado';
$string['report_state_finished'] = 'Finalizado';
$string['report_state_inprogress'] = 'En curso';
$string['report_tries'] = 'Intentos';
$string['report_user'] = 'Persona';
$string['report_view'] = 'Ver';
$string['reports'] = 'Informes';
$string['resetattempts'] = 'Eliminar todos los intentos y respuestas de los estudiantes';
$string['restore_learnerdataskipped'] = 'Registros del alumnado no restaurados: {$a->count}. {$a->reason}';
$string['restore_reason_content'] = 'El contenido incumple las reglas de contenido (límites, tiempos, posiciones, penalizaciones o expresiones regulares).';
$string['restore_reason_duplicatekey'] = 'El contenido contiene una clave de segmento, una clave de hueco o un nivel de pista duplicados.';
$string['restore_reason_extradraft'] = 'Una actividad solo puede tener un borrador.';
$string['restore_reason_foreigngap'] = 'El hueco respondido no pertenece a la versión del intento.';
$string['restore_reason_inconsistentattempt'] = 'Los contadores del intento no coinciden con su versión.';
$string['restore_reason_media'] = 'El medio no cumple las reglas de medios.';
$string['restore_reason_notpublishable'] = 'La versión está marcada como publicada, pero no se puede publicar.';
$string['restore_reason_regex'] = 'El contenido usa respuestas con expresiones regulares, que usted no tiene permiso para usar en esta actividad.';
$string['restore_reason_structure'] = 'Los datos están mal formados.';
$string['restore_reason_unmappeduser'] = 'La persona que aprende no está incluida en la restauración.';
$string['restore_reason_unmappedversion'] = 'La versión del ejercicio del intento no se ha restaurado.';
$string['restore_scalemissing'] = 'La escala usada para calificar «{$a}» no está incluida en la copia de seguridad. La actividad se ha restaurado sin calificación; elija un tipo de calificación en su configuración.';
$string['restore_unpublished'] = 'La actividad «{$a}» se ha restaurado sin versión publicada. El alumnado la verá en cuanto se publique una versión.';
$string['restore_versionrejected'] = 'La versión {$a->version} no se ha restaurado. {$a->reason}';
$string['solutionavailability'] = 'Transcripción con soluciones para los estudiantes';
$string['solutionavailability_aftersubmission'] = 'Tras finalizar el intento';
$string['solutionavailability_always'] = 'En cualquier momento';
$string['solutionavailability_help'] = 'Cuándo pueden los estudiantes descargar la transcripción completa con la solución de cada hueco visible.

* Nunca — solo los profesores pueden descargarla.
* Tras finalizar el intento — un estudiante puede descargarla una vez que haya finalizado un intento de la versión actual del ejercicio; véase también «Liberar la solución tras».
* En cualquier momento — un estudiante puede descargarla incluso antes de responder.

Los profesores pueden descargarla siempre, sea cual sea este ajuste.';
$string['solutionavailability_never'] = 'Nunca';
$string['solutionrelease'] = 'Liberar la solución tras';
$string['solutionrelease_final'] = 'El último intento permitido';
$string['solutionrelease_finished'] = 'Cualquier intento finalizado';
$string['solutionrelease_help'] = 'Se aplica cuando los estudiantes pueden obtener la transcripción completa después de su intento.

* Cualquier intento finalizado — en cuanto un estudiante finaliza un intento de la versión actual. Adecuado para practicar: leer la solución y volver a intentarlo es intencionado.
* El último intento permitido — solo cuando un estudiante ha agotado todos los intentos permitidos y no tiene ninguno en curso, de modo que no puede seguir otro. Adecuado para calificar; requiere un número limitado de intentos.

Un intento de una versión anterior del ejercicio nunca libera la solución de una más reciente.';
$string['subplugintype_elangscript'] = 'Gestor de escritura';
$string['subplugintype_elangscript_plural'] = 'Gestores de escritura';
$string['subtitleposition'] = 'Visualización de los subtítulos';
$string['subtitleposition_below'] = 'Debajo del medio';
$string['subtitleposition_help'] = 'Dónde se muestran los subtítulos interactivos.

* Debajo del medio — toda la transcripción queda bajo el medio, en su propia zona de desplazamiento, siguiendo la reproducción.
* Sobre el medio, abajo o arriba — solo se dibuja sobre el medio el subtítulo que se está reproduciendo.

Un medio solo de audio no tiene imagen sobre la que dibujar, así que siempre usa la visualización debajo del medio. El ajuste en sí se conserva y vuelve a aplicarse en cuanto la actividad use un vídeo.';
$string['subtitleposition_overlaybottom'] = 'Sobre el medio — abajo';
$string['subtitleposition_overlaytop'] = 'Sobre el medio — arriba';
$string['task_migratev1_block'] = 'Migrando actividades de la versión 1: en esta ejecución {$a->block}, pendientes en total {$a->pending}.';
$string['task_migratev1_blockdone'] = 'Bloque completado: correctas: {$a->succeeded}, fallidas: {$a->failed}.';
$string['task_migratev1_failed'] = 'elang {$a->id}: FALLÓ — {$a->message}';
$string['task_migratev1_migrated'] = 'elang {$a->id}: migrada (segmentos: {$a->cues}, huecos: {$a->gaps}, intentos: {$a->attempts}, respuestas: {$a->responses}, archivos multimedia: {$a->media}, archivos de imagen de portada: {$a->posters}, errores de análisis: {$a->parseerrors}, enlaces no válidos: {$a->invalidlinks}, respuestas huérfanas: {$a->orphaned})';
$string['task_migratev1_requeued'] = 'Quedan más actividades pendientes; se ha puesto en cola otro bloque.';
$string['task_migratev1activities'] = 'Migrar las actividades de la versión 1';
$string['transcriptheading'] = 'Transcripción para los estudiantes';
$string['upgrade_v1approvaladopted'] = 'mod_elang: la eliminación en curso de los datos antiguos de la versión 1 ahora también vincula las versiones migradas.';
$string['upgrade_v1notremoved_blocked'] = 'mod_elang: la eliminación aprobada de los datos antiguos de la versión 1 no se llevó a cabo: algo la bloquea. Consulte la página de migración de la versión 1.';
$string['upgrade_v1notremoved_busy'] = 'mod_elang: la eliminación aprobada de los datos antiguos de la versión 1 no se llevó a cabo: se estaba ejecutando otro paso de la migración de la versión 1. La llevará a cabo la próxima actualización.';
$string['upgrade_v1notremoved_stale'] = 'mod_elang: la eliminación aprobada de los datos antiguos de la versión 1 no se llevó a cabo: cambiado desde la aprobación: {$a}. Retire la aprobación y vuelva a aprobar tras una revisión.';
$string['upgrade_v1removed'] = 'mod_elang: datos antiguos de la versión 1 eliminados ({$a}).';
$string['upgrade_v1signoffsreview'] = 'mod_elang: las aprobaciones de migraciones de la versión 1 sin resumen de revisión necesitan una nueva revisión: {$a->count} (identificadores: {$a->ids})';
$string['validate_cueafterend'] = '{$a->where}: termina en {$a->endtime} ms, después del medio ({$a->duration} ms). La reproducción nunca puede llegar hasta ahí.';
$string['validate_cueendbeforestart'] = '{$a}: el final no es posterior al inicio.';
$string['validate_cuewhere'] = 'Segmento {$a->sortorder} ({$a->cuekey})';
$string['validate_emptysolution'] = 'La solución de {$a} está vacía.';
$string['validate_hintlevels'] = 'Los niveles de pista de {$a} no forman una secuencia continua que empiece en 1.';
$string['validate_negativetime'] = '{$a}: el tiempo de inicio es anterior al comienzo de la grabación.';
$string['validate_nocues'] = 'La versión no tiene segmentos.';
$string['validate_nogaps'] = 'La versión no tiene huecos que responder.';
$string['validate_nonpositivelength'] = 'La longitud en caracteres de {$a} debe ser positiva.';
$string['validate_rangeoutside'] = 'El intervalo de caracteres de {$a} queda fuera de su transcripción.';
$string['validate_rangeoverlap'] = 'El intervalo de caracteres de {$a} se solapa con otro hueco.';
$string['validate_unknownalgorithm'] = 'El algoritmo de evaluación «{$a->algorithm}» de {$a->where} no se reconoce.';
$string['validate_where'] = 'el hueco {$a->gapkey} del segmento {$a->cuekey}';
$string['verify_algorithmmismatch'] = 'Hueco {$a->gapkey}: el algoritmo de evaluación es «{$a->actual}», se esperaba «{$a->expected}».';
$string['verify_attemptcount'] = 'El número de intentos migrados es {$a->actual}, se esperaban {$a->expected} estudiantes distintos de la 1.x.';
$string['verify_jarothreshold'] = 'El umbral de comparación de respuestas es {$a->actual}, se esperaba {$a->expected}.';
$string['verify_missingattempt'] = 'Usuario {$a}: se esperaba un intento migrado, no se ha encontrado ninguno.';
$string['verify_missingcue'] = 'Segmento {$a}: falta el segmento migrado.';
$string['verify_missinggap'] = 'Hueco {$a}: falta el hueco migrado.';
$string['verify_missinghint'] = 'Hueco {$a}: la versión 1 permitía ayuda aquí, pero no se ha migrado ninguna pista.';
$string['verify_nosource'] = 'Las filas de origen de la versión 1 de esta actividad ya no existen, así que no se pudo comparar nada.';
$string['verify_orphancue'] = 'Segmento {$a}: no se ha encontrado ningún segmento correspondiente de la versión 1.';
$string['verify_orphangap'] = 'Hueco {$a}: no se ha encontrado ningún hueco correspondiente de la versión 1.';
$string['verify_rangemismatch'] = 'Hueco {$a}: el intervalo de caracteres no coincide con el origen de la versión 1.';
$string['verify_responsecount'] = 'Usuario {$a->userid}: el número de respuestas migradas es {$a->actual}, se esperaba {$a->expected}.';
$string['verify_solutionmismatch'] = 'Hueco {$a->gapkey}: la solución es «{$a->actual}», se esperaba «{$a->expected}».';
$string['verify_transcriptmismatch'] = 'Segmento {$a}: la transcripción no coincide con el origen de la versión 1.';
$string['verify_unexpectedhint'] = 'Hueco {$a}: la versión 1 no permitía ayuda aquí, pero se ha migrado una pista.';
