<?php require_once 'views/layout/head.php'; ?>
<?php $ehCssVer = @filemtime(__DIR__ . '/../../assets/css/editor_horas.css') ?: '1'; ?>
<link rel="stylesheet" href="assets/css/editor_horas.css?v=<?= $ehCssVer ?>">

<div class="eh-container" id="editorHorasApp" data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

    <!-- Cabecera del módulo -->
    <div class="eh-header">
        <div class="eh-header-title">
            <div class="eh-header-icon">
                <i class='bx bx-edit-alt'></i>
            </div>
            <div>
                <h1>Editor de horas</h1>
                <p>Detección, regularización y auditoría controlada de marcaciones de asistencia con sincronización automática.</p>
            </div>
        </div>
        <div style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
            <button type="button" class="btn btn-light" id="ehBtnRefrescar" title="Actualizar resultados">
                <i class='bx bx-refresh'></i> Actualizar
            </button>
        </div>
    </div>

    <?php if (empty($esquema['listo'])): ?>
    <div class="eh-migration-alert">
        <i class='bx bx-error-circle'></i>
        <div>
            <strong>Migración SQL pendiente de ejecución:</strong>
            Para guardar regularizaciones y registrar el historial de auditoría, ejecute manualmente el script
            <code>security/sql/004_editor_horas.sql</code> en la base de datos.
            <?php if (!empty($esquema['columnas_faltantes'])): ?>
                <div style="margin-top:0.25rem; font-size:0.78rem;">
                    Columnas faltantes en <code>asistencias</code>: <?= htmlspecialchars(implode(', ', $esquema['columnas_faltantes']), ENT_QUOTES, 'UTF-8') ?>.
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Tres pestañas principales -->
    <div class="eh-tabs" role="tablist">
        <button type="button" class="eh-tab-btn active" data-tab="pendientes" role="tab" aria-selected="true">
            <i class='bx bx-error'></i>
            <span>Marcaciones pendientes</span>
            <span class="eh-tab-count" id="ehTabBadgePendientes">0</span>
        </button>
        <button type="button" class="eh-tab-btn" data-tab="todas" role="tab" aria-selected="false">
            <i class='bx bx-list-ul'></i>
            <span>Todas las marcaciones</span>
        </button>
        <button type="button" class="eh-tab-btn" data-tab="historial" role="tab" aria-selected="false">
            <i class='bx bx-history'></i>
            <span>Historial de modificaciones</span>
        </button>
    </div>

    <!-- Indicadores de resumen (visibles en Pestañas 1 y 2; funcionan como filtros rápidos) -->
    <div class="eh-kpi-grid" id="ehKpiGrid">
        <button type="button" class="eh-kpi-card" data-kpi-filter="incidencias">
            <div class="eh-kpi-top">
                <span class="eh-kpi-label">Incidencias pendientes</span>
                <span class="eh-kpi-icon primary"><i class='bx bx-bell'></i></span>
            </div>
            <div class="eh-kpi-value" id="kpiTotalIncidencias">0</div>
        </button>
        <button type="button" class="eh-kpi-card" data-kpi-filter="sin_entrada">
            <div class="eh-kpi-top">
                <span class="eh-kpi-label">Turnos sin entrada</span>
                <span class="eh-kpi-icon warning"><i class='bx bx-log-in-circle'></i></span>
            </div>
            <div class="eh-kpi-value" id="kpiSinEntrada">0</div>
        </button>
        <button type="button" class="eh-kpi-card" data-kpi-filter="sin_salida">
            <div class="eh-kpi-top">
                <span class="eh-kpi-label">Turnos sin salida</span>
                <span class="eh-kpi-icon warning"><i class='bx bx-log-out-circle'></i></span>
            </div>
            <div class="eh-kpi-value" id="kpiSinSalida">0</div>
        </button>
        <button type="button" class="eh-kpi-card" data-kpi-filter="sin_marcaciones">
            <div class="eh-kpi-top">
                <span class="eh-kpi-label">Sin marcaciones</span>
                <span class="eh-kpi-icon danger"><i class='bx bx-calendar-x'></i></span>
            </div>
            <div class="eh-kpi-value" id="kpiSinMarcaciones">0</div>
        </button>
        <button type="button" class="eh-kpi-card" data-kpi-filter="anomala">
            <div class="eh-kpi-top">
                <span class="eh-kpi-label">Marcaciones anómalas</span>
                <span class="eh-kpi-icon danger"><i class='bx bx-shield-x'></i></span>
            </div>
            <div class="eh-kpi-value" id="kpiAnomalas">0</div>
        </button>
        <button type="button" class="eh-kpi-card" data-kpi-filter="regularizado">
            <div class="eh-kpi-top">
                <span class="eh-kpi-label">Turnos regularizados</span>
                <span class="eh-kpi-icon success"><i class='bx bx-check-shield'></i></span>
            </div>
            <div class="eh-kpi-value" id="kpiRegularizados">0</div>
        </button>
    </div>

    <!-- Filtros para Pestañas 1 y 2 -->
    <div class="eh-filters-card" id="ehFiltersBandeja">
        <div class="eh-filters-grid">
            <div class="eh-field">
                <label for="ehBusqueda">Buscar</label>
                <input type="text" id="ehBusqueda" placeholder="Nombre, apellido o código...">
            </div>
            <div class="eh-field">
                <label for="ehTrabajador">Trabajador</label>
                <select id="ehTrabajador">
                    <option value="">Todos los trabajadores (Activos)</option>
                    <?php
                    $trActivos = array_filter($trabajadores, static function ($x) { return strcasecmp((string)($x['estado'] ?? ''), 'Activo') === 0; });
                    $trInactivos = array_filter($trabajadores, static function ($x) { return strcasecmp((string)($x['estado'] ?? ''), 'Activo') !== 0; });
                    ?>
                    <?php if (!empty($trActivos)): ?>
                    <optgroup label="Activos">
                        <?php foreach ($trActivos as $t): ?>
                            <option value="<?= (int)$t['id_trabajador'] ?>">
                                <?= htmlspecialchars(($t['codigo_trabajador'] ?: 'S/C') . ' — ' . $t['apellidos'] . ', ' . $t['nombres'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php endif; ?>
                    <?php if (!empty($trInactivos)): ?>
                    <optgroup label="Inactivos / Reserva (solo búsqueda)">
                        <?php foreach ($trInactivos as $t): ?>
                            <option value="<?= (int)$t['id_trabajador'] ?>">
                                <?= htmlspecialchars(($t['codigo_trabajador'] ?: 'S/C') . ' — ' . $t['apellidos'] . ', ' . $t['nombres'] . ' (' . ($t['estado'] ?: 'Inactivo') . ')', ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php endif; ?>
                </select>
            </div>
            <div class="eh-field">
                <label for="ehAgencia">Agencia</label>
                <select id="ehAgencia">
                    <option value="">Todas las agencias</option>
                    <?php foreach ($agencias as $ag): ?>
                        <option value="<?= (int)$ag['id_agencia'] ?>"><?= htmlspecialchars($ag['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="eh-field">
                <label for="ehTipoTrab">Tipo</label>
                <select id="ehTipoTrab">
                    <option value="">Todos</option>
                    <option value="Colaborador">Colaborador</option>
                    <option value="Practicante">Practicante</option>
                </select>
            </div>
            <div class="eh-field">
                <label for="ehModoFecha">Filtro de fecha</label>
                <select id="ehModoFecha">
                    <option value="rango">Rango de fechas</option>
                    <option value="especifica">Fecha específica</option>
                    <option value="mes">Mes y año</option>
                </select>
            </div>
            <div class="eh-field eh-fecha-rango">
                <label for="ehFechaInicio">Desde</label>
                <input type="date" id="ehFechaInicio" value="<?= htmlspecialchars($fechaInicioDefault, ENT_QUOTES, 'UTF-8') ?>" max="<?= date('Y-m-d') ?>">
            </div>
            <div class="eh-field eh-fecha-rango">
                <label for="ehFechaFin">Hasta</label>
                <input type="date" id="ehFechaFin" value="<?= htmlspecialchars($fechaFinDefault, ENT_QUOTES, 'UTF-8') ?>" max="<?= date('Y-m-d') ?>">
            </div>
            <div class="eh-field eh-fecha-especifica" style="display:none;">
                <label for="ehFechaEspecifica">Fecha</label>
                <input type="date" id="ehFechaEspecifica" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>">
            </div>
            <div class="eh-field eh-fecha-mes" style="display:none;">
                <label for="ehMes">Mes</label>
                <select id="ehMes">
                    <?php
                    $mesesNombres = [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'];
                    $mesActual = (int)date('n');
                    foreach ($mesesNombres as $num => $nom): ?>
                        <option value="<?= $num ?>" <?= $num === $mesActual ? 'selected' : '' ?>><?= $nom ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="eh-field eh-fecha-mes" style="display:none;">
                <label for="ehAnio">Año</label>
                <select id="ehAnio">
                    <?php $anioActual = (int)date('Y'); for ($y = $anioActual; $y >= $anioActual - 3; $y--): ?>
                        <option value="<?= $y ?>"><?= $y ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="eh-field">
                <label for="ehTurno">Turno</label>
                <select id="ehTurno">
                    <option value="">Todos</option>
                    <option value="manana">Mañana</option>
                    <option value="tarde">Tarde</option>
                    <option value="libre">Turno libre</option>
                </select>
            </div>
            <div class="eh-field">
                <label for="ehEstadoMarcacion">Estado marcación</label>
                <select id="ehEstadoMarcacion">
                    <option value="">Todos</option>
                    <option value="sin_entrada">Sin entrada</option>
                    <option value="sin_salida">Sin salida / Cierre auto</option>
                    <option value="cierre_automatico">Solo cierre automático (23:59)</option>
                    <option value="sin_marcaciones">Sin marcaciones</option>
                    <option value="anomala">Anómalas (Duplicada/Solapada)</option>
                    <option value="regularizado">Regularizados</option>
                    <option value="completo">Completos</option>
                    <option value="en_curso">En curso</option>
                </select>
            </div>
            <div class="eh-field">
                <label for="ehEstadoPeriodo">Estado periodo</label>
                <select id="ehEstadoPeriodo">
                    <option value="">Todos</option>
                    <option value="abierto">Abierto (editable)</option>
                    <option value="bloqueado">Bloqueado (cerrado/pagado)</option>
                    <option value="rhe_presentado">RHE presentado</option>
                </select>
            </div>
        </div>
        <div class="eh-filter-actions">
            <button type="button" class="btn btn-light" id="ehBtnLimpiarFiltros">
                <i class='bx bx-eraser'></i> Limpiar filtros
            </button>
            <button type="button" class="btn btn-primary" id="ehBtnAplicarFiltros">
                <i class='bx bx-search'></i> Consultar
            </button>
        </div>
    </div>

    <!-- Filtros para Pestaña 3 (Historial) -->
    <div class="eh-filters-card" id="ehFiltersHistorial" style="display:none;">
        <div class="eh-filters-grid">
            <div class="eh-field">
                <label for="ehHistBusqueda">Buscar</label>
                <input type="text" id="ehHistBusqueda" placeholder="Trabajador, código o motivo...">
            </div>
            <div class="eh-field">
                <label for="ehHistTrabajador">Trabajador</label>
                <select id="ehHistTrabajador">
                    <option value="">Todos</option>
                    <?php foreach ($trabajadores as $t): ?>
                        <option value="<?= (int)$t['id_trabajador'] ?>">
                            <?= htmlspecialchars(($t['codigo_trabajador'] ?: 'S/C') . ' — ' . $t['apellidos'] . ', ' . $t['nombres'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="eh-field">
                <label for="ehHistAgencia">Agencia</label>
                <select id="ehHistAgencia">
                    <option value="">Todas</option>
                    <?php foreach ($agencias as $ag): ?>
                        <option value="<?= (int)$ag['id_agencia'] ?>"><?= htmlspecialchars($ag['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="eh-field">
                <label for="ehHistUsuario">Usuario responsable</label>
                <select id="ehHistUsuario">
                    <option value="">Todos</option>
                    <?php foreach ($usuariosEditores as $ue): ?>
                        <option value="<?= (int)$ue['id_usuario'] ?>"><?= htmlspecialchars($ue['username'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="eh-field">
                <label for="ehHistTipoOp">Tipo de operación</label>
                <select id="ehHistTipoOp">
                    <option value="">Todas</option>
                    <option value="CREAR_MANUAL">Creación manual</option>
                    <option value="EDITAR_HORAS">Edición de horas</option>
                    <option value="REGULARIZAR_ENTRADA">Regularizar entrada</option>
                    <option value="REGULARIZAR_SALIDA">Regularizar salida</option>
                    <option value="REGULARIZAR_CIERRE_AUTO">Regularizar cierre auto</option>
                    <option value="REVERTIR">Reversión</option>
                </select>
            </div>
            <div class="eh-field">
                <label for="ehHistDesde">Fecha asistencia desde</label>
                <input type="date" id="ehHistDesde">
            </div>
            <div class="eh-field">
                <label for="ehHistHasta">Fecha asistencia hasta</label>
                <input type="date" id="ehHistHasta">
            </div>
        </div>
        <div class="eh-filter-actions">
            <button type="button" class="btn btn-light" id="ehBtnLimpiarHist">
                <i class='bx bx-eraser'></i> Limpiar
            </button>
            <button type="button" class="btn btn-primary" id="ehBtnBuscarHist">
                <i class='bx bx-search'></i> Filtrar historial
            </button>
        </div>
    </div>

    <!-- Tabla de Bandeja (Pestañas 1 y 2) -->
    <div class="eh-table-card" id="ehPanelBandeja">
        <div class="eh-table-toolbar">
            <div class="eh-table-meta" id="ehBandejaMeta">Cargando registros...</div>
            <div style="font-size:0.78rem; color:var(--text-muted);">
                <i class='bx bx-info-circle'></i> Una falta detectada no implica necesariamente olvido; verifique antes de regularizar.
            </div>
        </div>
        <div class="eh-table-wrap">
            <table class="eh-table">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Trabajador</th>
                        <th>Agencia</th>
                        <th>Tipo</th>
                        <th>Fecha</th>
                        <th>Turno</th>
                        <th>Ent. Prog.</th>
                        <th>Sal. Prog.</th>
                        <th>Ent. Reg.</th>
                        <th>Sal. Reg.</th>
                        <th>Estado marcación</th>
                        <th>Estado periodo</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody id="ehBandejaBody">
                    <tr><td colspan="13" class="eh-empty">Cargando...</td></tr>
                </tbody>
            </table>
        </div>
        <div class="eh-pagination" id="ehBandejaPagination"></div>
    </div>

    <!-- Tabla de Historial (Pestaña 3) -->
    <div class="eh-table-card" id="ehPanelHistorial" style="display:none;">
        <div class="eh-table-toolbar">
            <div class="eh-table-meta" id="ehHistMeta">Cargando historial...</div>
            <div style="font-size:0.78rem; color:var(--text-muted);">
                <i class='bx bx-lock-alt'></i> Registro permanente de auditoría (append-only).
            </div>
        </div>
        <div class="eh-table-wrap">
            <table class="eh-table">
                <thead>
                    <tr>
                        <th>Fecha cambio</th>
                        <th>Trabajador</th>
                        <th>Fecha asis.</th>
                        <th>Turno</th>
                        <th>Operación</th>
                        <th>Valores anteriores</th>
                        <th>Valores nuevos</th>
                        <th>Motivo</th>
                        <th>Responsable</th>
                        <th>Evidencia</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody id="ehHistBody">
                    <tr><td colspan="11" class="eh-empty">Cargando...</td></tr>
                </tbody>
            </table>
        </div>
        <div class="eh-pagination" id="ehHistPagination"></div>
    </div>
</div>

<!-- MODAL 1: Edición y Regularización -->
<div class="eh-modal-overlay" id="ehModalEditar" aria-hidden="true">
    <div class="eh-modal">
        <div class="eh-modal-header">
            <h3><i class='bx bx-edit-alt'></i> <span id="ehModalTitulo">Editar / Regularizar horas</span></h3>
            <button type="button" class="eh-modal-close" data-close-modal="ehModalEditar">&times;</button>
        </div>
        <form id="ehFormEditar" enctype="multipart/form-data" novalidate>
            <input type="hidden" name="csrf_token" id="ehFormCsrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_trabajador" id="ehFormIdTrabajador">
            <input type="hidden" name="id_asistencia" id="ehFormIdAsistencia">
            <input type="hidden" name="fecha" id="ehFormFecha">
            <input type="hidden" name="turno" id="ehFormTurno">
            <input type="hidden" name="token_concurrencia" id="ehFormTokenConcurrencia">

            <div class="eh-modal-body">
                <!-- Banner del trabajador -->
                <div class="eh-worker-banner" id="ehModalWorkerBanner"></div>

                <!-- Horario histórico vs Marcaciones actuales -->
                <div class="eh-info-grid-2">
                    <div class="eh-subcard">
                        <h4><i class='bx bx-calendar-check'></i> Horario histórico programado</h4>
                        <div id="ehModalHorarioInfo"></div>
                    </div>
                    <div class="eh-subcard">
                        <h4><i class='bx bx-time'></i> Marcaciones actuales</h4>
                        <div id="ehModalActualInfo"></div>
                    </div>
                </div>

                <!-- Alertas contextuales del día (feriado/permiso/justificación/recuperación) -->
                <div id="ehModalContextoAlertas"></div>

                <!-- Nuevas marcaciones (nunca autocompletadas con el horario programado) -->
                <div class="eh-subcard">
                    <h4><i class='bx bx-slider-alt'></i> Nuevas marcaciones reales</h4>
                    <p style="font-size:0.78rem; color:var(--text-muted); margin:0 0 0.7rem;">
                        Ingrese o confirme expresamente las horas reales. Los campos que deje vacíos conservarán su valor actual si existe.
                    </p>
                    <div class="eh-info-grid-2">
                        <div class="eh-field">
                            <label for="ehInputEntrada">Nueva hora de entrada</label>
                            <input type="time" name="hora_entrada" id="ehInputEntrada">
                        </div>
                        <div class="eh-field">
                            <label for="ehInputSalida">Nueva hora de salida</label>
                            <input type="time" name="hora_salida" id="ehInputSalida">
                        </div>
                    </div>
                </div>

                <!-- Motivo, observaciones y evidencia -->
                <div class="eh-info-grid-2">
                    <div class="eh-field">
                        <label for="ehSelectMotivo">Motivo obligatorio *</label>
                        <select name="motivo" id="ehSelectMotivo">
                            <option value="">Seleccione un motivo...</option>
                            <?php foreach ($motivosSugeridos as $m): ?>
                                <option value="<?= htmlspecialchars($m, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($m, ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="eh-field">
                        <label for="ehInputEvidencia">Evidencia adjunta (opcional: PDF, JPG, PNG, DOC)</label>
                        <label class="eh-file-drop" for="ehInputEvidencia" id="ehFileDropZone">
                            <input type="file" name="evidencia" id="ehInputEvidencia" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
                            <span class="eh-file-btn"><i class='bx bx-upload'></i> Subir archivo</span>
                            <span class="eh-file-name" id="ehFileNameText">Ningún archivo seleccionado</span>
                            <button type="button" class="eh-file-clear" id="ehBtnClearFile" title="Quitar archivo">&times;</button>
                        </label>
                    </div>
                </div>

                <div class="eh-field" id="ehWrapMotivoOtros" style="display:none;">
                    <label for="ehInputMotivoOtros">Especifique el motivo (Otros) *</label>
                    <input type="text" name="motivo_otros" id="ehInputMotivoOtros" placeholder="Describa con precisión el motivo de la regularización...">
                </div>

                <div class="eh-field">
                    <label for="ehInputObservaciones">Observaciones adicionales</label>
                    <textarea name="observaciones" id="ehInputObservaciones" rows="2" placeholder="Detalles verificados con el trabajador o supervisor..."></textarea>
                </div>

                <!-- Caja de previsualización Antes vs Después -->
                <div id="ehPreviewContainer" style="display:none;"></div>

                <!-- Mensajes de error/éxito dentro del modal -->
                <div id="ehModalFeedback" style="display:none;"></div>
            </div>

            <div class="eh-modal-footer">
                <button type="button" class="btn btn-light" data-close-modal="ehModalEditar">Cancelar</button>
                <button type="button" class="btn btn-light" id="ehBtnPrevisualizar" style="border-color:var(--primary); color:var(--primary);">
                    <i class='bx bx-show'></i> Previsualizar impacto
                </button>
                <button type="submit" class="btn btn-primary" id="ehBtnGuardar" disabled title="Primero presione 'Previsualizar impacto'">
                    <i class='bx bx-check-circle'></i> Confirmar y guardar
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 2: Detalle de Historial -->
<div class="eh-modal-overlay" id="ehModalHistorialDetalle" aria-hidden="true">
    <div class="eh-modal">
        <div class="eh-modal-header">
            <h3><i class='bx bx-file-find'></i> Detalle de modificación</h3>
            <button type="button" class="eh-modal-close" data-close-modal="ehModalHistorialDetalle">&times;</button>
        </div>
        <div class="eh-modal-body" id="ehHistDetalleBody"></div>
        <div class="eh-modal-footer" id="ehHistDetalleFooter">
            <button type="button" class="btn btn-light" data-close-modal="ehModalHistorialDetalle">Cerrar</button>
        </div>
    </div>
</div>

<!-- MODAL 3: Confirmación de Reversión -->
<div class="eh-modal-overlay" id="ehModalRevertir" aria-hidden="true">
    <div class="eh-modal eh-modal-sm">
        <div class="eh-modal-header">
            <h3><i class='bx bx-undo'></i> Revertir modificación</h3>
            <button type="button" class="eh-modal-close" data-close-modal="ehModalRevertir">&times;</button>
        </div>
        <form id="ehFormRevertir">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_edicion" id="ehRevIdEdicion">
            <div class="eh-modal-body">
                <p style="font-size:0.86rem; margin:0; color:var(--text-body);">
                    Se restaurarán los valores anteriores de la marcación y se recalcularán automáticamente las tardanzas, horas extras y recuperaciones. El evento original permanecerá intacto en el historial.
                </p>
                <div class="eh-field">
                    <label for="ehRevMotivo">Motivo de la reversión *</label>
                    <textarea name="motivo_reversion" id="ehRevMotivo" rows="3" required placeholder="Explique por qué se revierte esta regularización..."></textarea>
                </div>
                <div id="ehRevFeedback" style="display:none;"></div>
            </div>
            <div class="eh-modal-footer">
                <button type="button" class="btn btn-light" data-close-modal="ehModalRevertir">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="ehBtnConfirmarRevertir" style="background:var(--danger) !important;">
                    <i class='bx bx-undo'></i> Confirmar reversión
                </button>
            </div>
        </form>
    </div>
</div>

<?php $ehJsVer = @filemtime(__DIR__ . '/../../assets/js/editor_horas.js') ?: '1'; ?>
<script src="assets/js/editor_horas.js?v=<?= $ehJsVer ?>"></script>

<?php require_once 'views/layout/footer.php'; ?>
