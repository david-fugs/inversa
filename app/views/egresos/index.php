<?php
/** Listado de Egresos / Legalizaciones. Requiere: $documentos, $tipoFiltro, $sinLote, $pagina, $totalPaginas, $archivados, $soloLectura,
 *  $filtros, $lotes, $bancos, $pendientes, $legalizados. */
$tipos = EgresoDocumento::TIPOS;
$estadoFiltro = $filtros['estado'];
$estados = ['pendiente' => ['Pendiente', 'bg-warning text-dark'], 'legalizado' => ['Legalizado', 'bg-success'], 'anulado' => ['Anulado', 'bg-danger']];
// Búsqueda activa (se conserva al cambiar de pestaña o de página).
$busquedaParams = array_filter(['q' => $busqueda, 'desde' => $filtros['desde'], 'hasta' => $filtros['hasta'],
    'lote' => $filtros['lote'], 'banco' => $filtros['banco'], 'pago' => $filtros['pago']]);
$pestana = array_filter(['tab' => $archivados ? 'archivados' : '', 'tipo' => $tipoFiltro, 'estado' => $estadoFiltro]);
$url = fn(array $p) => BASE_URL . '/pagos/egresos' . ($p ? '?' . http_build_query($p) : '');
$idsCerrados = [];
?>
<style>
/* Columnas Lotes / Pagos: una línea por etiqueta, con "..." y el nombre completo al pasar el mouse. */
.cell-trunc { max-width: 190px; }
.file-name { display: inline-block; max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: bottom; }
.trunc-badge { display: block; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; text-align: left; margin-bottom: 2px; }
</style>
<?php if (!$soloLectura): ?>
<div class="page-actions">
    <a href="<?= BASE_URL ?>/pagos/egresos/nuevo" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Nuevo Documento
    </a>
</div>
<?php endif; ?>

<?php if ($sinLote > 0 && !$soloLectura): ?>
    <div class="alert alert-warning">
        <i class="bi bi-exclamation-triangle-fill"></i>
        Hay <strong><?= (int)$sinLote ?></strong> documento<?= $sinLote === 1 ? '' : 's' ?> sin lote asociado.
        Asócielos a un lote desde el botón de editar para que se incluyan en el PDF combinado.
    </div>
<?php endif; ?>

<ul class="nav nav-pills mb-3">
    <li class="nav-item"><a class="nav-link <?= $tipoFiltro === null && !$archivados && $estadoFiltro === '' ? 'active' : '' ?>" href="<?= htmlspecialchars($url($busquedaParams)) ?>">Todos</a></li>
    <li class="nav-item"><a class="nav-link <?= $estadoFiltro === 'pendiente' ? 'active' : '' ?>" href="<?= htmlspecialchars($url(['estado' => 'pendiente'] + $busquedaParams)) ?>">Egreso pendiente <span class="badge bg-warning text-dark"><?= (int)$pendientes ?></span></a></li>
    <li class="nav-item"><a class="nav-link <?= $estadoFiltro === 'legalizado' ? 'active' : '' ?>" href="<?= htmlspecialchars($url(['estado' => 'legalizado'] + $busquedaParams)) ?>">Comprobante legalizado <span class="badge bg-success"><?= (int)$legalizados ?></span></a></li>
    <?php foreach ($tipos as $k => $label): if ($k === 'comprobante_pago') continue; ?>
        <li class="nav-item"><a class="nav-link <?= $tipoFiltro === $k ? 'active' : '' ?>" href="<?= htmlspecialchars($url(['tipo' => $k] + $busquedaParams)) ?>"><?= $label ?></a></li>
    <?php endforeach; ?>
    <li class="nav-item"><a class="nav-link <?= $archivados ? 'active' : '' ?>" href="<?= htmlspecialchars($url(['tab' => 'archivados'] + $busquedaParams)) ?>"><i class="bi bi-archive-fill"></i> Archivados</a></li>
</ul>

<form method="GET" action="<?= BASE_URL ?>/pagos/egresos" class="row g-2 align-items-end mb-3">
    <?php foreach ($pestana as $k => $val): ?><input type="hidden" name="<?= $k ?>" value="<?= htmlspecialchars($val) ?>"><?php endforeach; ?>
    <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="fDesde">Desde</label>
        <input type="date" class="form-control" id="fDesde" name="desde" value="<?= htmlspecialchars($filtros['desde']) ?>">
    </div>
    <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="fHasta">Hasta</label>
        <input type="date" class="form-control" id="fHasta" name="hasta" value="<?= htmlspecialchars($filtros['hasta']) ?>">
    </div>
    <div class="col-md-2">
        <label class="form-label small mb-1" for="fLote">Lote</label>
        <select class="form-select select2" id="fLote" name="lote">
            <option value="">Todos</option>
            <?php foreach ($lotes as $l): ?>
                <option value="<?= (int)$l['id'] ?>" <?= $filtros['lote'] === (int)$l['id'] ? 'selected' : '' ?>><?= htmlspecialchars($l['consecutivo']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2">
        <label class="form-label small mb-1" for="fBanco">Banco del pago</label>
        <select class="form-select select2" id="fBanco" name="banco">
            <option value="">Todos</option>
            <?php foreach ($bancos as $b): ?>
                <option value="<?= (int)$b['id'] ?>" <?= $filtros['banco'] === (int)$b['id'] ? 'selected' : '' ?>><?= htmlspecialchars($b['nombre']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2">
        <label class="form-label small mb-1" for="fPago">Pago</label>
        <input type="search" class="form-control" id="fPago" name="pago" value="<?= htmlspecialchars($filtros['pago']) ?>" placeholder="Proveedor, NIT o producto">
    </div>
    <div class="col-md-2">
        <label class="form-label small mb-1" for="fArchivo">Archivo</label>
        <input type="search" class="form-control" id="fArchivo" name="q" value="<?= htmlspecialchars($busqueda) ?>" placeholder="Nombre de archivo">
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Buscar</button>
        <?php if ($busquedaParams): ?><a href="<?= htmlspecialchars($url($pestana)) ?>" class="btn btn-light">Limpiar</a><?php endif; ?>
    </div>
</form>

<div class="card">
    <div class="card-header">
        <h5><i class="bi bi-receipt-cutoff"></i> Egresos / Legalizaciones</h5>
        <span class="badge badge-primary"><?= (int)$total ?> registros · página <?= (int)$pagina ?> de <?= (int)$totalPaginas ?></span>
    </div>
    <div class="card-body p-0">
        <?php
        $paginaUrl = fn(int $n) => $url(['page' => $n] + $pestana + $busquedaParams);
        require APP_PATH . '/views/pagos/_paginacion.php';
        ?>
        <div class="table-wrapper">
            <table class="table" style="width:100%">
                <thead>
                    <tr>
                        <th>#</th><th>Tipo</th><th>Fecha</th><th>Lotes</th><th>Pagos</th><th>Archivos</th>
                        <th>Registrado por</th><th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($documentos)): ?>
                        <tr><td colspan="8" class="text-center text-muted"><?= $busquedaParams ? 'No hay documentos que coincidan con la búsqueda.' : ($archivados ? 'No hay documentos archivados.' : 'Aún no hay documentos registrados.') ?></td></tr>
                    <?php endif; ?>
                    <?php
                    // Cada egreso va seguido de sus legalizaciones (nivel 1).
                    $filas = [];
                    foreach ($documentos as $doc) {
                        $filas[] = [$doc, 0];
                        foreach ($doc['hijas'] ?? [] as $h) $filas[] = [$h, 1];
                    }
                    ?>
                    <?php foreach ($filas as [$d, $nivel]): ?>
                        <?php
                        $estadoDoc = $d['tipo'] === 'comprobante_egreso' ? $d['estado'] : null;
                        if (in_array($estadoDoc, ['legalizado', 'anulado'], true)) $idsCerrados[] = (int)$d['id'];
                        $cerrado = in_array($estadoDoc, ['legalizado', 'anulado'], true) || in_array((int)($d['egreso_id'] ?? 0), $idsCerrados, true);
                        // En las pestañas por tipo el egreso padre no está en la lista.
                        if (!$cerrado && !empty($d['egreso_id']) && !$nivel) $cerrado = (new EgresoDocumento())->estaCerrado((int)$d['id']);
                        ?>
                        <tr <?= $nivel ? 'style="background:#f4f8fd;"' : 'style="border-top:2px solid #cfd8e3;"' ?>>
                            <td <?= $nivel ? 'style="border-left:4px solid #0d6efd;"' : '' ?>><?= (int)$d['id'] ?></td>
                            <td <?= $nivel ? 'style="padding-left:28px;"' : '' ?>>
                                <?php if ($nivel): ?><i class="bi bi-arrow-return-right text-primary"></i><?php endif; ?>
                                <span class="badge <?= $d['tipo'] === 'comprobante_egreso' ? 'bg-primary' : ($d['tipo'] === 'comprobante_pago' ? 'bg-success' : 'bg-info text-dark') ?>">
                                    <?= htmlspecialchars($tipos[$d['tipo']] ?? $d['tipo']) ?>
                                </span>
                                <?php if ($estadoDoc): ?>
                                    <span class="badge <?= $estados[$estadoDoc][1] ?>"><?= $estados[$estadoDoc][0] ?></span>
                                    <?php if (!empty($d['observacion'])): ?>
                                        <small class="d-block text-muted">Observación: <?= htmlspecialchars($d['observacion']) ?></small>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if (EgresoDocumento::esHijo($d['tipo'])): ?>
                                    <?php if ($d['egreso_id']): ?>
                                        <?php if (!$nivel): ?><small class="d-block text-muted">Egreso #<?= (int)$d['egreso_id'] ?></small><?php endif; ?>
                                    <?php else: ?>
                                        <small class="d-block text-danger"><i class="bi bi-exclamation-triangle-fill"></i> Sin egreso asociado</small>
                                    <?php endif; ?>
                                <?php elseif (!empty($d['legalizaciones'])): ?>
                                    <small class="d-block text-muted"><?= count($d['legalizaciones']) ?> documento(s) asociado(s): #<?= implode(', #', $d['legalizaciones']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= date('d/m/Y', strtotime($d['fecha'])) ?></td>
                            <td class="cell-trunc">
                                <?php if (empty($d['lotes'])): ?>
                                    <span class="badge bg-danger" title="Este documento no se incluirá en ningún PDF combinado">
                                        <i class="bi bi-exclamation-triangle-fill"></i> Sin lote asociado
                                    </span>
                                <?php else: ?>
                                    <?php foreach ($d['lotes'] as $l): ?>
                                        <?php if (Session::get('user_rol') === 'Revisor Pagos'): // sin acceso a los lotes ?>
                                            <span class="badge bg-success trunc-badge" title="<?= htmlspecialchars($l['consecutivo']) ?>"><?= htmlspecialchars($l['consecutivo']) ?></span>
                                            <?php continue; ?>
                                        <?php endif; ?>
                                        <a href="<?= BASE_URL ?>/pagos/lotes/<?= (int)$l['id'] ?>" class="badge bg-success text-decoration-none trunc-badge" title="<?= htmlspecialchars($l['consecutivo']) ?>">
                                            <?= htmlspecialchars($l['consecutivo']) ?>
                                        </a>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </td>
                            <td class="cell-trunc">
                                <?php if (empty($d['pagos'])): ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                                <?php foreach ($d['pagos'] as $p): ?>
                                    <span class="badge bg-secondary trunc-badge" title="<?= htmlspecialchars($p['proveedor_nombre'] . ' · ' . $p['numero_producto'] . ' · Lote ' . (string)$p['lote_consecutivo'] . ' · $' . number_format((float)$p['valor'], 2)) ?>">
                                        <?= htmlspecialchars($p['proveedor_nombre'] . ' · ' . $p['numero_producto']) ?>
                                    </span>
                                <?php endforeach; ?>
                            </td>
                            <td>
                                <?php foreach ($d['archivos'] as $a): ?>
                                    <div>
                                        <a href="<?= BASE_URL ?>/pagos/egresos/archivos/<?= $a['id'] ?>/file" target="_blank" title="<?= htmlspecialchars($a['archivo_original']) ?>">
                                            <i class="bi bi-file-earmark-pdf-fill"></i> <span class="file-name"><?= htmlspecialchars($a['archivo_original']) ?></span>
                                        </a>
                                        <?php if ($soloLectura || $cerrado): ?>
                                            <a href="<?= BASE_URL ?>/pagos/egresos/archivos/<?= $a['id'] ?>/file" download="<?= htmlspecialchars($a['archivo_original']) ?>"
                                               class="ms-1" title="Descargar"><i class="bi bi-download"></i></a>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </td>
                            <td><?= htmlspecialchars($d['registrado_por']) ?></td>
                            <td class="text-center" style="white-space:nowrap;">
                                <?php if ($d['tipo'] === 'comprobante_egreso'): ?>
                                    <?php if (!$soloLectura && !$cerrado): ?>
                                    <button type="button" class="btn btn-icon btn-outline-secondary btn-sm" data-asociar-legalizaciones="<?= (int)$d['id'] ?>"
                                            title="Asociar legalizaciones de anticipo">
                                        <i class="bi bi-link-45deg"></i>
                                    </button>
                                    <?php endif; ?>
                                    <a href="#" data-combinar="<?= BASE_URL ?>/pagos/egresos/<?= $d['id'] ?>/comprobantes" class="btn btn-icon btn-outline-primary btn-sm"
                                       title="Descargar PDF combinado (egreso, legalizaciones y comprobantes de sus pagos)">
                                        <i class="bi bi-file-earmark-pdf-fill"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if (!$soloLectura && !$cerrado): ?>
                                <?php if ($estadoDoc === 'pendiente'): ?>
                                    <button type="button" class="btn btn-success btn-sm btn-estado" data-id="<?= (int)$d['id'] ?>" data-estado="legalizado">
                                        <i class="bi bi-check2-circle"></i> A legalizado
                                    </button>
                                <?php endif; ?>
                                <?php if ($estadoDoc): ?>
                                    <button type="button" class="btn btn-outline-danger btn-sm btn-estado" data-id="<?= (int)$d['id'] ?>" data-estado="anulado">
                                        <i class="bi bi-slash-circle"></i> Anular
                                    </button>
                                <?php endif; ?>
                                <a href="<?= BASE_URL ?>/pagos/egresos/<?= $d['id'] ?>/edit" class="btn btn-icon btn-outline-primary btn-sm" title="Editar">
                                    <i class="bi bi-pencil-fill"></i>
                                </a>
                                <a href="<?= BASE_URL ?>/pagos/egresos/<?= $d['id'] ?>/delete" class="btn btn-icon btn-danger btn-sm" title="Eliminar"
                                   data-confirm="¿Eliminar este documento y sus archivos? Esta acción no se puede deshacer.">
                                    <i class="bi bi-trash-fill"></i>
                                </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php require APP_PATH . '/views/pagos/_paginacion.php'; ?>
    </div>
</div>

<div class="modal fade" id="modalEstado" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content" id="formEstado">
            <input type="hidden" name="estado" id="estadoValor">
            <div class="modal-header">
                <h5 class="modal-title" id="estadoTitulo"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <label for="estadoObs" class="form-label">Observación</label>
                <textarea class="form-control" id="estadoObs" name="observacion" rows="3" maxlength="255"></textarea>
                <small class="text-muted" id="estadoAyuda"></small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Confirmar</button>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('click', function (e) {
    var btn = e.target.closest('.btn-estado');
    if (!btn) return;
    var anular = btn.dataset.estado === 'anulado';
    document.getElementById('formEstado').action = BASE_URL + '/pagos/egresos/' + btn.dataset.id + '/estado';
    document.getElementById('estadoValor').value = btn.dataset.estado;
    document.getElementById('estadoTitulo').textContent = (anular ? 'Anular' : 'Legalizar') + ' egreso #' + btn.dataset.id;
    document.getElementById('estadoObs').value = '';
    document.getElementById('estadoObs').required = anular;
    document.getElementById('estadoAyuda').textContent = anular
        ? 'Obligatoria. Un comprobante anulado no se puede editar ni recibir más documentos, y no se puede revertir.'
        : 'Opcional. Un comprobante legalizado queda solo para consulta y descarga, y no se puede revertir.';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEstado')).show();
});
</script>

<div class="modal fade" id="modalLegalizaciones" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-link-45deg"></i> Legalizaciones del egreso #<span id="legEgresoId"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted" style="font-size:13px;">
                    Marque las legalizaciones de anticipo y comprobantes que pertenecen a este comprobante de egreso. Solo aparecen las que aún no tienen egreso y las ya asociadas a este.
                    Las nuevas toman los lotes y pagos del egreso si no tienen propios.
                </p>
                <div id="legLista"><div class="text-center text-muted py-4">Cargando...</div></div>
                <small class="text-danger" id="legMsg"></small>

                <form id="legSubir" class="row g-2 align-items-end border-top pt-3 mt-3" novalidate>
                    <div class="col-12"><strong class="small">Subir una legalización o comprobante nuevo para este egreso</strong></div>
                    <div class="col-md-3">
                        <label class="form-label small" for="legTipo">Tipo</label>
                        <select class="form-select form-select-sm" id="legTipo" name="tipo">
                            <?php foreach (EgresoDocumento::TIPOS_HIJOS as $k): ?>
                                <option value="<?= $k ?>"><?= htmlspecialchars($tipos[$k]) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small" for="legFecha">Fecha</label>
                        <input type="date" class="form-control form-control-sm" id="legFecha" name="fecha" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="legArchivos">Archivos PDF</label>
                        <input type="file" class="form-control form-control-sm" id="legArchivos" name="archivos[]" accept="application/pdf,.pdf" multiple>
                    </div>
                    <div class="col-12 d-flex align-items-center gap-2">
                        <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-upload"></i> Subir</button>
                        <small class="text-danger" id="legSubirMsg"></small>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="legGuardar"><i class="bi bi-check-lg"></i> Guardar</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var modalEl = document.getElementById('modalLegalizaciones');
    var lista = document.getElementById('legLista');
    var msg = document.getElementById('legMsg');
    var guardar = document.getElementById('legGuardar');
    var egresoId = null, modal;
    var formSubir = document.getElementById('legSubir');
    var subirMsg = document.getElementById('legSubirMsg');
    var subido = false;

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-asociar-legalizaciones]');
        if (!btn) return;
        egresoId = btn.dataset.asociarLegalizaciones;
        document.getElementById('legEgresoId').textContent = egresoId;
        msg.textContent = '';
        subirMsg.textContent = '';
        formSubir.reset();
        subido = false;
        guardar.disabled = false;
        modal = modal || new bootstrap.Modal(modalEl);
        modal.show();
        cargar();
    });

    // Si se subió algo sin pulsar "Guardar", recarga al cerrar para reflejarlo en el listado.
    modalEl.addEventListener('hidden.bs.modal', function () { if (subido) location.reload(); });

    formSubir.addEventListener('submit', function (e) {
        e.preventDefault();
        subirMsg.textContent = '';
        var b = formSubir.querySelector('button[type=submit]');
        b.disabled = true;
        // Conserva las marcas actuales para no perderlas al refrescar la lista.
        var marcadas = Array.prototype.map.call(lista.querySelectorAll('input[type=checkbox]:checked'), function (c) { return c.value; });
        fetch(BASE_URL + '/pagos/egresos/' + egresoId + '/legalizaciones/subir', { method: 'POST', body: new FormData(formSubir) })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                b.disabled = false;
                if (!d.ok) { subirMsg.textContent = d.error || 'No se pudo subir la legalización.'; return; }
                subido = true;
                formSubir.reset();
                cargar(marcadas);
            })
            .catch(function () { b.disabled = false; subirMsg.textContent = 'Error de conexión.'; });
    });

    function cargar(marcadas) {
        lista.innerHTML = '<div class="text-center text-muted py-4">Cargando...</div>';
        fetch(BASE_URL + '/pagos/egresos/' + egresoId + '/legalizaciones')
            .then(function (r) { return r.json(); })
            .then(function (d) {
                lista.innerHTML = '';
                if (!d.ok) { lista.textContent = d.error || 'No se pudo cargar.'; return; }
                if (!d.items.length) {
                    var v = document.createElement('div');
                    v.className = 'alert alert-warning py-2';
                    v.textContent = 'No hay legalizaciones ni comprobantes disponibles. Suba uno con el formulario de abajo.';
                    lista.appendChild(v);
                    return;
                }
                d.items.forEach(function (it) {
                    var lbl = document.createElement('label');
                    lbl.className = 'd-block border rounded p-2 mb-2 small';
                    var chk = document.createElement('input');
                    chk.type = 'checkbox'; chk.className = 'form-check-input me-2';
                    chk.value = it.id; chk.checked = it.asociada || (marcadas || []).indexOf(String(it.id)) !== -1;
                    lbl.appendChild(chk);
                    var t = document.createElement('strong');
                    t.textContent = '#' + it.id + ' · ' + it.tipo + ' · ' + it.fecha;
                    lbl.appendChild(t);
                    var n = document.createElement('span');
                    n.className = 'text-muted ms-2';
                    n.textContent = it.archivos.join(', ');
                    lbl.appendChild(n);
                    lista.appendChild(lbl);
                });
            })
            .catch(function () { lista.textContent = 'Error de conexión.'; });
    }

    guardar.addEventListener('click', function () {
        var fd = new FormData();
        lista.querySelectorAll('input[type=checkbox]:checked').forEach(function (c) { fd.append('ids[]', c.value); });
        guardar.disabled = true;
        fetch(BASE_URL + '/pagos/egresos/' + egresoId + '/legalizaciones', { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) { msg.textContent = d.error || 'No se pudo guardar.'; guardar.disabled = false; return; }
                location.reload();
            })
            .catch(function () { msg.textContent = 'Error de conexión.'; guardar.disabled = false; });
    });
})();
</script>
