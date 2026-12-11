<?php
$rolActual             = Session::get('user_rol');
$esColaborador         = $rolActual === 'Colaborador';
$esVisualizador        = $rolActual === 'Visualizador';
$esSupervisorRampa     = $rolActual === 'Líder SVC';
$puedeEditar           = (bool)Session::get('user_puede_editar');
$puedeGestionarArchivo = in_array($rolActual, ['Administrador', 'Líder SVC'], true)
    || ($esColaborador && (bool)Session::get('user_puede_subir_pdf'));
?>
<div class="page-actions">
    <a href="<?= BASE_URL ?>/flight-services" class="btn btn-light">
        <i class="bi bi-arrow-left"></i> Volver al listado
    </a>
    <?php if (!$esVisualizador && !$esSupervisorRampa && (!$esColaborador || ($puedeEditar && (Session::get('user_puede_editar_servicio_id') === null || in_array((int)$service['id'], array_map('intval', (array)Session::get('user_puede_editar_servicio_id')), true))))): ?>
    <a href="<?= BASE_URL ?>/flight-services/edit/<?= $service['id'] ?>" class="btn btn-outline-secondary">
        <i class="bi bi-pencil-fill"></i> Editar
    </a>
    <?php endif; ?>
    <?php if (!$esVisualizador && !$esColaborador && !$esSupervisorRampa): ?>
    <a href="<?= BASE_URL ?>/flight-services/delete/<?= $service['id'] ?>"
       class="btn btn-danger"
       data-confirm="¿Está seguro de eliminar el servicio #<?= $service['id'] ?>?">
        <i class="bi bi-trash-fill"></i> Eliminar
    </a>
    <?php endif; ?>
</div>

<!-- Encabezado -->
<div class="card mb-3" style="border-left:4px solid var(--color-secondary);">
    <div class="card-body py-3">
        <div class="row align-items-center">
            <div class="col-auto">
                <div style="width:56px;height:56px;background:linear-gradient(135deg,var(--color-primary),var(--color-secondary));border-radius:14px;display:flex;align-items:center;justify-content:center;">
                    <i class="bi bi-airplane-fill" style="color:white;font-size:28px;"></i>
                </div>
            </div>
            <div class="col">
                <h4 class="mb-1">Servicio de Vuelo #<?= $service['id'] ?></h4>
                <div class="d-flex gap-2 flex-wrap">
                    <span class="badge badge-primary"><?= htmlspecialchars($service['base']) ?></span>
                    <span class="badge badge-secondary"><?= htmlspecialchars($service['airline_nombre']) ?></span>
                    <span class="badge badge-info"><?= htmlspecialchars($service['tipo_atencion']) ?></span>
                    <?php if ($service['cumple_tiempo'] !== null): ?>
                        <?php if ($service['cumple_tiempo']): ?>
                            <span class="cumple-si"><i class="bi bi-check-circle-fill"></i> CUMPLE TIEMPO TRANSITO</span>
                        <?php else: ?>
                            <span class="cumple-no"><i class="bi bi-x-circle-fill"></i> NO CUMPLE TIEMPO TRANSITO</span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-auto text-end">
                <p class="mb-0" style="font-size:13px;color:var(--text-secondary);">
                    <?= sprintf('%02d/%s/%s — %s Quincena',
                        $service['dia'],
                        FlightService::$meses[$service['mes']] ?? $service['mes'],
                        $service['anio'],
                        $service['quincena'] == 1 ? '1ª' : '2ª') ?>
                </p>
                <small style="color:var(--text-muted);">Registrado por: <?= htmlspecialchars($service['registrado_por']) ?></small>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">

<!-- Información del vuelo -->
<div class="col-md-6">
    <div class="card h-100">
        <div class="card-header"><h5><i class="bi bi-airplane"></i> Información del Vuelo</h5></div>
        <div class="card-body">
            <table class="table table-sm" style="font-size:14px;">
                <tr><td class="text-muted" style="width:50%">Vuelo Llegando</td><td><strong><?= htmlspecialchars($service['vuelo_llegando']) ?></strong></td></tr>
                <tr><td class="text-muted">Vuelo Saliendo</td><td><strong><?= htmlspecialchars($service['vuelo_saliendo']) ?></strong></td></tr>
                <tr><td class="text-muted">Base Destino</td><td><span class="badge badge-primary"><?= htmlspecialchars($service['base_destino']) ?></span></td></tr>
                <tr><td class="text-muted">Matrícula</td><td><code><?= htmlspecialchars($service['matricula']) ?></code></td></tr>
                <tr><td class="text-muted">Tipo de Avión</td><td><?= htmlspecialchars($service['aircraft_tipo']) ?></td></tr>
                <tr><td class="text-muted">Pax Saliendo</td><td><?= $service['pax_saliendo'] ?></td></tr>
                <tr><td class="text-muted">Pax Cancelado</td><td><?= $service['pax_cancelado'] ?></td></tr>
                <tr><td class="text-muted">AJES Transportados</td><td><?= $service['ajes_transportados'] ?></td></tr>
            </table>
        </div>
    </div>
</div>

<!-- Horarios -->
<div class="col-md-6">
    <div class="card h-100">
        <div class="card-header"><h5><i class="bi bi-clock-fill"></i> Horarios</h5></div>
        <div class="card-body">
            <table class="table table-sm" style="font-size:14px;">
                <tr><td class="text-muted" style="width:55%">Hora Itinerada Llegada</td><td><span class="time-display"><?= $service['hora_itinerada_llegada'] ?? '—' ?></span></td></tr>
                <tr><td class="text-muted">Demora Llegando</td><td><?= $service['demora_llegando'] ?> min</td></tr>
                <tr><td class="text-muted">Hora Itinerada Salida</td><td><span class="time-display"><?= $service['hora_itinerada_salida'] ?? '—' ?></span></td></tr>
                <tr><td class="text-muted">Hora Real Llegada</td><td><span class="time-display"><?= $service['hora_real_llegada'] ?? '—' ?></span></td></tr>
                <tr><td class="text-muted">Hora Real Salida</td><td><span class="time-display"><?= $service['hora_real_salida'] ?? '—' ?></span></td></tr>
                <tr><td class="text-muted">Tiempo de Tránsito</td><td>
                    <?php if ($service['tiempo_transito'] !== null): ?>
                        <strong class="time-display"><?= $service['tiempo_transito'] ?> min</strong>
                        <small class="text-muted">(objetivo: <?= $service['tiempo_cumplimiento'] ?> min)</small>
                    <?php else: ?>—<?php endif; ?>
                </td></tr>
                <tr><td class="text-muted">Cumple Tiempo</td><td>
                    <?php if ($service['cumple_tiempo'] === null): ?>—
                    <?php elseif ($service['cumple_tiempo']): ?>
                        <span class="indicator-si"><i class="bi bi-check-circle-fill"></i> Sí</span>
                        <?php if (!empty($service['hora_real_llegada']) && !empty($service['hora_itinerada_llegada']) && $service['hora_real_llegada'] < $service['hora_itinerada_llegada']): ?>
                            <br><small class="text-muted">Cumple porque llegó antes</small>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="indicator-no"><i class="bi bi-x-circle-fill"></i> No</span>
                    <?php endif; ?>
                </td></tr>
                <?php if (!$service['cumple_tiempo'] && !empty($service['codigo_demora'])): ?>
                <tr><td colspan="2"><hr class="my-2"></td></tr>
                <tr><td class="text-muted"><strong>Código Demora</strong></td><td><code><?= htmlspecialchars($service['codigo_demora']) ?></code></td></tr>
                <tr><td class="text-muted"><strong>Observación Demora</strong></td><td><?= htmlspecialchars($service['observacion_demora'] ?? '') ?></td></tr>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<!-- GPU -->
<div class="col-md-6">
    <div class="card h-100">
        <div class="card-header"><h5><i class="bi bi-lightning-charge-fill"></i> GPU</h5></div>
        <div class="card-body">
            <table class="table table-sm" style="font-size:14px;">
                <tr><td class="text-muted" style="width:55%">Hora Conexión</td><td><?= $service['hora_conexion_gpu'] ?? '—' ?></td></tr>
                <tr><td class="text-muted">Hora Desconexión</td><td><?= $service['hora_desconexion_gpu'] ?? '—' ?></td></tr>
                <tr><td class="text-muted">Tiempo GPU</td><td><?= $service['tiempo_gpu'] !== null ? $service['tiempo_gpu'] . ' min' : '—' ?><?= !empty($service['gpu_mas_24h']) ? ' <span class="badge badge-info">+24h</span>' : '' ?></td></tr>
                <tr><td class="text-muted">Fracciones ADC</td><td><?= $service['fracciones_adc_gpu'] ?? 0 ?></td></tr>
            </table>
            <?php if (!empty($service['gpu_fracciones'])): ?>
                <p class="mt-2 mb-1" style="font-size:12px;font-weight:700;color:var(--text-secondary);text-transform:uppercase;">Fracciones adicionales</p>
                <?php foreach ($service['gpu_fracciones'] as $gf): ?>
                    <div style="background:var(--bg-body);border-radius:6px;padding:8px 12px;margin-bottom:6px;font-size:13px;">
                        <?= $gf['hora_conexion'] ?> → <?= $gf['hora_desconexion'] ?>
                        <span class="ms-2 badge badge-info"><?= $gf['tiempo'] ?> min</span>
                        <?php if (!empty($gf['mas_24h'])): ?><span class="ms-1 badge badge-info">+24h</span><?php endif; ?>
                        <span class="ms-1 text-muted">ADC: <?= $gf['fracciones_adc'] ?></span>
                        <?php if (!empty($gf['observacion'])): ?>
                            <div class="text-muted mt-1"><?= htmlspecialchars($gf['observacion']) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ACU -->
<div class="col-md-6">
    <div class="card h-100">
        <div class="card-header"><h5><i class="bi bi-wind"></i> ACU</h5></div>
        <div class="card-body">
            <table class="table table-sm" style="font-size:14px;">
                <tr><td class="text-muted" style="width:55%">ACU</td><td><?= $service['acu'] ? '<span class="indicator-si"><i class="bi bi-check-circle-fill"></i> Sí</span>' : '<span class="indicator-no"><i class="bi bi-x-circle-fill"></i> No</span>' ?></td></tr>
                <tr><td class="text-muted">Hora Conexión</td><td><?= $service['hora_conexion_acu'] ?? '—' ?></td></tr>
                <tr><td class="text-muted">Hora Desconexión</td><td><?= $service['hora_desconexion_acu'] ?? '—' ?></td></tr>
                <tr><td class="text-muted">Tiempo ACU</td><td><?= $service['tiempo_acu'] !== null ? $service['tiempo_acu'] . ' min' : '—' ?></td></tr>
                <tr><td class="text-muted">Fracciones Hora</td><td><?= $service['fracciones_hora_acu'] ?? 0 ?></td></tr>
                <tr><td class="text-muted">Fracciones Fracción</td><td><?= $service['fracciones_15min_acu'] ?? 0 ?></td></tr>
            </table>
        </div>
    </div>
</div>

<!-- Ventiladores -->
<div class="col-md-6">
    <div class="card h-100">
        <div class="card-header"><h5><i class="bi bi-fan"></i> Ventiladores</h5></div>
        <div class="card-body">
            <table class="table table-sm" style="font-size:14px;">
                <tr><td class="text-muted" style="width:55%">Ventiladores</td><td><?= $service['ventiladores_activo'] ? '<span class="indicator-si"><i class="bi bi-check-circle-fill"></i> Sí</span>' : '<span class="indicator-no"><i class="bi bi-x-circle-fill"></i> No</span>' ?></td></tr>
                <tr><td class="text-muted">Hora Conexión</td><td><?= $service['hora_conexion_ventiladores'] ?? '—' ?></td></tr>
                <tr><td class="text-muted">Hora Desconexión</td><td><?= $service['hora_desconexion_ventiladores'] ?? '—' ?></td></tr>
                <tr><td class="text-muted">Tiempo Ventiladores</td><td><?= $service['tiempo_ventiladores'] !== null ? $service['tiempo_ventiladores'] . ' min' : '—' ?></td></tr>
                <tr><td class="text-muted">Fracciones Hora</td><td><?= $service['fracciones_hora_ventiladores'] ?? 0 ?></td></tr>
                <tr><td class="text-muted">Fracciones 15 min</td><td><?= $service['fracciones_15min_ventiladores'] ?? 0 ?></td></tr>
            </table>
        </div>
    </div>
</div>
<div class="col-md-6">
    <div class="card">
        <div class="card-header"><h5><i class="bi bi-tools"></i> Equipos y Servicios</h5></div>
        <div class="card-body">
            <div class="row g-2">
                <?php
                $equipos = [
                    'sillas_ruedas' => 'Sillas de Ruedas',
                    'remolque_aeronave' => 'Remolque Aeronave',
                    'remolque_equipajes' => 'Remolque Equipajes',
                    'potable' => 'Potable',
                    'drenaje' => 'Drenaje',
                    'air_starter' => 'Arranque de Motores "Air Starter"',
                    'pay_mower' => 'Pay Mower',
                    'aseo_aeronaves' => 'Aseo a las Aeronaves',
                    'equipos_carga_descargue' => 'Equipos Carga y Descargue de Mercancías',
                    'atencion_pasajeros' => 'Atención a Pasajeros',
                ];
                foreach ($equipos as $key => $label):
                ?>
                <div class="col-6">
                    <div style="background:var(--bg-body);border-radius:8px;padding:10px 12px;">
                        <small class="text-muted d-block" style="font-size:11px;"><?= $label ?></small>
                        <strong><?= $service[$key] ?></strong>
                    </div>
                </div>
                <?php endforeach; ?>
                <div class="col-6">
                    <div style="background:var(--bg-body);border-radius:8px;padding:10px 12px;">
                        <small class="text-muted d-block" style="font-size:11px;">Rampa Escalera</small>
                        <?= $service['rampa_escalera']
                            ? '<span class="indicator-si"><i class="bi bi-check-circle-fill"></i> Sí</span>'
                            : '<span class="indicator-no"><i class="bi bi-x-circle-fill"></i> No</span>' ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Adicionales -->
<?php if (!empty($service['adicionales'])): ?>
<div class="col-md-6">
    <div class="card">
        <div class="card-header"><h5><i class="bi bi-plus-square-fill"></i> Servicios Adicionales</h5></div>
        <div class="card-body">
            <table class="table table-sm" style="font-size:14px;">
                <thead><tr><th>Servicio</th><th>Cantidad</th></tr></thead>
                <tbody>
                    <?php foreach ($service['adicionales'] as $ad): ?>
                    <tr>
                        <td><?= htmlspecialchars($ad['servicio']) ?></td>
                        <td><strong><?= $ad['cantidad'] ?></strong></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Archivo Adjunto (PDF) -->
<div class="col-md-6">
    <div class="card h-100">
        <div class="card-header"><h5><i class="bi bi-file-earmark-pdf-fill"></i> Archivo Adjunto</h5></div>
        <div class="card-body">
            <?php if (!empty($service['archivo_pdf'])): ?>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <a href="<?= BASE_URL ?>/flight-services/file/<?= $service['id'] ?>" target="_blank"
                       class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-file-earmark-pdf-fill"></i>
                        <?= htmlspecialchars($service['archivo_pdf_original'] ?: 'Ver archivo PDF') ?>
                    </a>
                    <?php if ($puedeGestionarArchivo): ?>
                    <a href="<?= BASE_URL ?>/flight-services/delete-file/<?= $service['id'] ?>"
                       class="btn btn-icon btn-danger btn-sm" title="Eliminar archivo"
                       data-confirm="¿Está seguro de eliminar el archivo PDF adjunto?">
                        <i class="bi bi-trash-fill"></i>
                    </a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <p class="text-muted mb-<?= $puedeGestionarArchivo ? '3' : '0' ?>">Sin archivo adjunto.</p>
            <?php endif; ?>

            <?php if ($puedeGestionarArchivo): ?>
            <form method="POST" action="<?= BASE_URL ?>/flight-services/upload-file/<?= $service['id'] ?>"
                  enctype="multipart/form-data" class="<?= empty($service['archivo_pdf']) ? '' : 'mt-3' ?>">
                <label class="form-label" style="font-size:13px;">
                    <?= empty($service['archivo_pdf']) ? 'Subir archivo PDF' : 'Reemplazar archivo PDF' ?>
                </label>
                <div class="d-flex gap-2 flex-wrap align-items-start">
                    <input type="file" name="archivo_pdf" accept="application/pdf" required class="form-control" style="max-width:320px;">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-upload"></i> Subir
                    </button>
                </div>
                <small class="text-muted d-block mt-1">Solo PDF, máximo 2 MB.</small>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Anfitrión (mismo permiso que el Archivo Adjunto) -->
<?php
    $aerolineaUp = strtoupper(trim((string)($service['airline_nombre'] ?? '')));
    $esAvianca   = ($aerolineaUp === 'AVIANCA');
    $esSatena    = ($aerolineaUp === 'SATENA');
?>
<?php if ($puedeGestionarArchivo && $esAvianca):
    $anfSi = !empty($service['anfitrion']);
    $anfIni = !empty($service['anfitrion_inicio']) ? date('Y-m-d\TH:i', strtotime($service['anfitrion_inicio'])) : '';
    $anfFin = !empty($service['anfitrion_fin'])    ? date('Y-m-d\TH:i', strtotime($service['anfitrion_fin']))    : '';
    $anfMin = (int)($service['anfitrion_minutos'] ?? 0);
?>
<div class="col-md-6">
    <div class="card h-100">
        <div class="card-header"><h5><i class="bi bi-person-badge-fill"></i> Anfitrión</h5></div>
        <div class="card-body">
            <form method="POST" action="<?= BASE_URL ?>/flight-services/anfitrion/<?= $service['id'] ?>">
                <div class="mb-2">
                    <label class="form-label" for="anfitrion_sel" style="font-size:13px;">¿Tuvo anfitrión?</label>
                    <select name="anfitrion" id="anfitrion_sel" class="form-select" style="max-width:160px;">
                        <option value="No" <?= $anfSi ? '' : 'selected' ?>>No</option>
                        <option value="Si" <?= $anfSi ? 'selected' : '' ?>>Sí</option>
                    </select>
                </div>
                <div id="anfitrion_fechas" <?= $anfSi ? '' : 'hidden' ?>>
                    <div class="row g-2">
                        <div class="col-sm-6">
                            <label class="form-label" for="anfitrion_inicio" style="font-size:13px;">Fecha inicio</label>
                            <input type="datetime-local" name="anfitrion_inicio" id="anfitrion_inicio" class="form-control" value="<?= $anfIni ?>">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="anfitrion_fin" style="font-size:13px;">Fecha fin</label>
                            <input type="datetime-local" name="anfitrion_fin" id="anfitrion_fin" class="form-control" value="<?= $anfFin ?>">
                        </div>
                    </div>
                    <p class="mt-2 mb-0" style="font-size:13px;">
                        Total tiempo:
                        <strong id="anfitrion_total"><?= $anfSi && $anfMin > 0 ? intdiv($anfMin, 60) . ' h ' . ($anfMin % 60) . ' min' : '—' ?></strong>
                    </p>
                </div>
                <button type="submit" class="btn btn-primary btn-sm mt-3"><i class="bi bi-save"></i> Guardar</button>
            </form>
        </div>
    </div>
</div>
<script>
(function () {
    const sel = document.getElementById('anfitrion_sel'),
          box = document.getElementById('anfitrion_fechas'),
          ini = document.getElementById('anfitrion_inicio'),
          fin = document.getElementById('anfitrion_fin'),
          tot = document.getElementById('anfitrion_total');
    function actualizar() {
        const si = sel.value === 'Si';
        box.hidden = !si;
        ini.required = fin.required = si;
        const m = (new Date(fin.value) - new Date(ini.value)) / 60000;
        tot.textContent = (ini.value && fin.value && m > 0)
            ? Math.floor(m / 60) + ' h ' + Math.round(m % 60) + ' min' : '—';
    }
    [sel, ini, fin].forEach(e => e.addEventListener('input', actualizar));
    actualizar();
})();
</script>
<?php endif; ?>

<!-- Firma (mouse o dedo en celular) -->
<?php
    $puedeFirmar = in_array($rolActual, ['Administrador', 'Líder SVC', 'Colaborador'], true);
    $tieneFirma  = !empty($service['firma_path']);
    // Una vez subida, el Colaborador no puede volver a firmar ni eliminar.
    $puedeModificarFirma = !$esColaborador;
?>
<?php if ($puedeFirmar && $esSatena): ?>
<div class="col-md-6">
    <div class="card h-100">
        <div class="card-header"><h5><i class="bi bi-pen-fill"></i> Firma</h5></div>
        <div class="card-body">
            <?php if ($tieneFirma): ?>
            <div id="firma_actual">
                <p class="mb-2" style="font-size:13px;">
                    <strong>Nombre:</strong> <?= htmlspecialchars($service['firma_nombre'] ?? '') ?><br>
                    <strong>Cédula:</strong> <?= htmlspecialchars($service['firma_cedula'] ?? '') ?>
                </p>
                <img src="<?= BASE_URL ?>/flight-services/firma/<?= (int)$service['id'] ?>?v=<?= md5($service['firma_path']) ?>"
                     alt="Firma" style="width:100%;max-width:360px;aspect-ratio:3/1;object-fit:contain;border:1px solid #ccc;border-radius:6px;background:#fff;">
            </div>
            <?php endif; ?>
            <?php if ($puedeFirmar && (!$tieneFirma || $puedeModificarFirma)): ?>
            <div id="firma_editor" <?= $tieneFirma ? 'hidden' : '' ?>>
                <div class="row g-2 mb-2" style="max-width:480px;">
                    <div class="col-sm-7">
                        <label class="form-label" for="firma_nombre" style="font-size:13px;">Nombre *</label>
                        <input type="text" id="firma_nombre" class="form-control" maxlength="150" required
                               value="<?= htmlspecialchars($service['firma_nombre'] ?? '') ?>">
                    </div>
                    <div class="col-sm-5">
                        <label class="form-label" for="firma_cedula" style="font-size:13px;">Cédula *</label>
                        <input type="text" id="firma_cedula" class="form-control" maxlength="30" required
                               value="<?= htmlspecialchars($service['firma_cedula'] ?? '') ?>">
                    </div>
                </div>
                <p class="mb-2" style="font-size:13px;">Firme dentro del recuadro con el mouse o con el dedo.</p>
                <canvas id="firma_canvas" width="600" height="200"
                        style="width:100%;max-width:480px;aspect-ratio:3/1;border:2px dashed #888;border-radius:6px;background:#fff;touch-action:none;cursor:crosshair;display:block;"></canvas>
                <div class="d-flex gap-2 mt-2 flex-wrap">
                    <button type="button" id="firma_limpiar" class="btn btn-outline-secondary flex-fill flex-sm-grow-0"><i class="bi bi-eraser"></i> Limpiar</button>
                    <button type="button" id="firma_guardar" class="btn btn-primary flex-fill flex-sm-grow-0"><i class="bi bi-save"></i> Guardar firma</button>
                    <?php if ($tieneFirma): ?>
                    <button type="button" id="firma_cancelar" class="btn btn-link">Cancelar</button>
                    <?php endif; ?>
                </div>
                <div id="firma_msg" class="mt-2" style="font-size:13px;"></div>
            </div>
            <?php if ($tieneFirma && $puedeModificarFirma): ?>
            <div class="mt-2 d-flex gap-2" id="firma_acciones">
                <button type="button" id="firma_cambiar" class="btn btn-outline-primary btn-sm"><i class="bi bi-pencil"></i> Volver a firmar</button>
                <a href="<?= BASE_URL ?>/flight-services/firma-delete/<?= (int)$service['id'] ?>" class="btn btn-outline-danger btn-sm"
                   onclick="return confirm('¿Eliminar la firma?');"><i class="bi bi-trash"></i> Eliminar</a>
            </div>
            <?php endif; ?>
            <?php elseif (!$tieneFirma): ?>
            <p class="text-muted mb-0">Sin firma.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<script>
(function () {
    const cv = document.getElementById('firma_canvas');
    if (!cv) return;
    const ctx = cv.getContext('2d');
    const msg = document.getElementById('firma_msg');
    let dibujando = false, hayTrazo = false, last = null;

    function limpiar() {
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, cv.width, cv.height);
        ctx.strokeStyle = '#111';
        ctx.lineWidth = 4;
        ctx.lineCap = ctx.lineJoin = 'round';
        hayTrazo = false;
        if (msg) msg.textContent = '';
    }
    function pos(e) {
        const r = cv.getBoundingClientRect();
        return { x: (e.clientX - r.left) * cv.width / r.width, y: (e.clientY - r.top) * cv.height / r.height };
    }
    cv.addEventListener('pointerdown', function (e) {
        e.preventDefault();
        cv.setPointerCapture(e.pointerId);
        dibujando = true; last = pos(e);
        ctx.beginPath(); ctx.arc(last.x, last.y, 2, 0, Math.PI * 2); ctx.fillStyle = '#111'; ctx.fill();
        hayTrazo = true;
    });
    cv.addEventListener('pointermove', function (e) {
        if (!dibujando) return;
        e.preventDefault();
        const p = pos(e);
        ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
        last = p;
    });
    ['pointerup', 'pointercancel'].forEach(function (ev) {
        cv.addEventListener(ev, function () { dibujando = false; });
    });

    document.getElementById('firma_limpiar').addEventListener('click', limpiar);
    const cambiar = document.getElementById('firma_cambiar'), cancelar = document.getElementById('firma_cancelar');
    const editor = document.getElementById('firma_editor');
    if (cambiar) cambiar.addEventListener('click', function () {
        editor.hidden = false; document.getElementById('firma_acciones').hidden = true;
        document.getElementById('firma_actual').hidden = true; limpiar();
    });
    if (cancelar) cancelar.addEventListener('click', function () {
        editor.hidden = true; document.getElementById('firma_acciones').hidden = false;
        document.getElementById('firma_actual').hidden = false;
    });

    document.getElementById('firma_guardar').addEventListener('click', function () {
        if (!hayTrazo) { msg.textContent = 'Dibuje la firma antes de guardar.'; msg.style.color = '#c0392b'; return; }
        const nom = document.getElementById('firma_nombre').value.trim(),
              ced = document.getElementById('firma_cedula').value.trim();
        if (!nom || !ced) { msg.textContent = 'El nombre y la cédula son obligatorios.'; msg.style.color = '#c0392b'; return; }
        const btn = this; btn.disabled = true;
        const fd = new FormData();
        fd.append('firma_nombre', nom);
        fd.append('firma_cedula', ced);
        fd.append('firma', cv.toDataURL('image/png'));
        fetch('<?= BASE_URL ?>/flight-services/firma/<?= (int)$service['id'] ?>', { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.ok) { location.reload(); return; }
                msg.textContent = d.error || 'No se pudo guardar la firma.'; msg.style.color = '#c0392b'; btn.disabled = false;
            })
            .catch(function () { msg.textContent = 'Error de conexión.'; msg.style.color = '#c0392b'; btn.disabled = false; });
    });
    limpiar();
})();
</script>
<?php endif; ?>

<!-- Observaciones -->
<?php if (!empty($service['equipo_gse_inoperativo']) || !empty($service['observaciones'])): ?>
<div class="col-12">
    <div class="card">
        <div class="card-header"><h5><i class="bi bi-chat-text-fill"></i> Observaciones Operativas</h5></div>
        <div class="card-body">
            <?php if (!empty($service['equipo_gse_inoperativo'])): ?>
            <p class="mb-2"><strong>Equipo GSE Inoperativo:</strong>
                <?php foreach (explode(',', $service['equipo_gse_inoperativo']) as $item): ?>
                    <span class="badge badge-info ms-1"><?= htmlspecialchars(trim($item)) ?></span>
                <?php endforeach; ?>
            </p>
            <p class="mb-0"><strong>¿Afectó la operación?</strong>
                <?= $service['afecto_operacion']
                    ? '<span class="indicator-si ms-2"><i class="bi bi-check-circle-fill"></i> Sí</span>'
                    : '<span class="indicator-no ms-2"><i class="bi bi-x-circle-fill"></i> No</span>' ?>
            </p>
            <?php if ($service['afecto_operacion'] && !empty($service['rpn'])): ?>
            <p class="mb-0 mt-2"><strong>RPN:</strong> <code><?= htmlspecialchars($service['rpn']) ?></code></p>
            <?php endif; ?>
            <?php endif; ?>
            <?php if (!empty($service['observaciones'])): ?>
            <p class="mb-0 mt-2"><strong>Observaciones Generales:</strong></p>
            <p class="mb-0" style="white-space:pre-wrap;"><?= htmlspecialchars($service['observaciones']) ?></p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

</div>
