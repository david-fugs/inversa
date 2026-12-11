<?php
/**
 * EgresosController - Egresos / Legalizaciones: comprobantes de egreso y
 * legalizaciones de anticipo (uno o varios PDF) asociados, de forma
 * opcional, a lotes de pago. Al unir el PDF de un lote, estos documentos
 * van primero (ver PagosController::comprobantesJson()).
 */

class EgresosController extends Controller {

    private const ARCHIVO_MAX_BYTES = 5 * 1024 * 1024; // 5 MB por archivo
    private const POR_PAGINA = 10;

    private EgresoDocumento $docModel;
    private LotePago $loteModel;

    public function __construct() {
        parent::__construct();
        Session::requireAuth();
        $this->docModel  = new EgresoDocumento();
        $this->loteModel = new LotePago();
    }

    private function esSoloLectura(): bool {
        return in_array(Session::get('user_rol'), ['Revisor Pagos', 'Consulta Pagos'], true);
    }

    /** Revisor Pagos y Consulta Pagos solo consultan: bloquea las acciones que crean o modifican documentos. */
    private function sinSoloLectura(bool $json = false): void {
        if (!$this->esSoloLectura()) return;
        if ($json) {
            $this->json(['ok' => false, 'error' => 'No tiene permiso para esta acción.'], 403);
        }
        $this->redirectWith('pagos/egresos', 'error', 'No tiene permiso para esta acción.');
        exit;
    }

    /** Un egreso legalizado o anulado (y lo que cuelga de él) no admite cambios. */
    private function sinCerrado(int $docId, bool $json = false): void {
        if (!$this->docModel->estaCerrado($docId)) return;
        $mensaje = 'Este comprobante de egreso está legalizado o anulado y no admite cambios.';
        if ($json) {
            $this->json(['ok' => false, 'error' => $mensaje], 422);
        }
        $this->redirectWith('pagos/egresos', 'error', $mensaje);
        exit;
    }

    /** Marca un comprobante de egreso como legalizado o anulado. */
    public function cambiarEstado(string $id): void {
        $this->sinSoloLectura();
        $this->sinCerrado((int)$id);
        $estado = (string)($_POST['estado'] ?? '');
        $observacion = mb_substr(trim((string)($_POST['observacion'] ?? '')), 0, 255);
        if (!in_array($estado, ['legalizado', 'anulado'], true) || !$this->docModel->esComprobanteEgreso((int)$id)) {
            $this->redirectWith('pagos/egresos', 'error', 'Acción no válida.');
            return;
        }
        if ($estado === 'anulado' && $observacion === '') {
            $this->redirectWith('pagos/egresos', 'error', 'Indique la observación de la anulación.');
            return;
        }
        $this->docModel->setEstado((int)$id, $estado, $observacion !== '' ? $observacion : null, (int)Session::get('user_id'));
        $this->redirectWith('pagos/egresos', 'success', $estado === 'anulado' ? 'Comprobante anulado.' : 'Comprobante legalizado.');
    }

    // ───────────────────────────── Listado ─────────────────────────────

    public function index(): void {
        $tipo = $_GET['tipo'] ?? '';
        $tipo = (isset(EgresoDocumento::TIPOS[$tipo]) && $tipo !== 'comprobante_pago') ? $tipo : null; // los comprobantes de pago no se listan
        $q    = trim((string)($_GET['q'] ?? ''));
        $archivados = ($_GET['tab'] ?? '') === 'archivados';
        if ($archivados) $tipo = null;

        $estado = $_GET['estado'] ?? '';
        $estado = !$archivados && in_array($estado, ['pendiente', 'legalizado'], true) ? $estado : '';
        if ($estado !== '') $tipo = null;
        $fecha = fn(string $k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET[$k] ?? '')) ? $_GET[$k] : '';
        $filtros = [
            'desde'  => $fecha('desde'),
            'hasta'  => $fecha('hasta'),
            'lote'   => (int)($_GET['lote'] ?? 0),
            'banco'  => (int)($_GET['banco'] ?? 0),
            'pago'   => trim((string)($_GET['pago'] ?? '')),
            'estado' => $estado,
        ];

        $total = $this->docModel->count($tipo, $q, $archivados, $filtros);
        [$pagina, $totalPaginas, $offset] = $this->paginar($total, self::POR_PAGINA);

        $this->view('egresos/index', [
            'pageTitle'    => 'Egresos / Legalizaciones',
            'breadcrumbs'  => ['Egresos / Legalizaciones' => null],
            'documentos'   => $this->docModel->paginate(self::POR_PAGINA, $offset, $tipo, $q, $archivados, $filtros),
            'filtros'      => $filtros,
            'lotes'        => $this->loteModel->getAll(),
            'bancos'       => (new Banco())->getAll(),
            'pendientes'   => $this->docModel->countEstado('pendiente'),
            'legalizados'  => $this->docModel->countEstado('legalizado'),
            'archivados'   => $archivados,
            'soloLectura'  => $this->esSoloLectura(),
            'busqueda'     => $q,
            'tipoFiltro'   => $tipo,
            'sinLote'      => $this->docModel->countSinLote(),
            'pagina'       => $pagina,
            'total'        => $total,
            'totalPaginas' => $totalPaginas,
        ], 'pagos');
    }

    // ───────────────────────────── Crear / editar ──────────────────────

    public function createForm(): void {
        $this->sinSoloLectura();
        $this->renderForm(null, [], ['tipo' => '', 'fecha' => date('Y-m-d'), 'lote_ids' => [], 'pago_ids' => [], 'egreso_id' => 0]);
    }

    public function store(): void {
        $this->sinSoloLectura();
        $data   = $this->datos();
        $errors = $this->validar($data);

        $archivos = $this->archivosSubidos('archivos');
        if (empty($archivos)) {
            $errors['archivos'] = 'Seleccione al menos un archivo PDF.';
        }
        $errors += $this->validarArchivos($archivos);

        if ($errors) {
            $this->renderForm(null, $errors, $data);
            return;
        }

        $docId = $this->docModel->create($data['tipo'], $data['fecha'], (int)Session::get('user_id'), $data['lote_ids'], $data['pago_ids'], $data['egreso_id'] ?: null);
        if (!$this->guardarArchivos($docId, $archivos)) {
            $this->redirectWith('pagos/egresos', 'error', 'El documento se creó pero algún archivo no se pudo guardar.');
            return;
        }
        $this->redirectWith('pagos/egresos', 'success', 'Documento registrado correctamente.');
    }

    public function editForm(string $id): void {
        $this->sinSoloLectura();
        $this->sinCerrado((int)$id);
        $doc = $this->docModel->findById((int)$id);
        if (!$doc) {
            $this->redirectWith('pagos/egresos', 'error', 'Documento no encontrado.');
            return;
        }
        $this->renderForm($doc, [], [
            'tipo'     => $doc['tipo'],
            'fecha'    => $doc['fecha'],
            'lote_ids' => array_column($doc['lotes'], 'id'),
            'pago_ids' => array_column($doc['pagos'], 'id'),
            'egreso_id' => (int)($doc['egreso_id'] ?? 0),
        ]);
    }

    public function update(string $id): void {
        $this->sinSoloLectura();
        $this->sinCerrado((int)$id);
        $doc = $this->docModel->findById((int)$id);
        if (!$doc) {
            $this->redirectWith('pagos/egresos', 'error', 'Documento no encontrado.');
            return;
        }
        $data   = $this->datos();
        $errors = $this->validar($data, (int)$doc['id']);

        $archivos = $this->archivosSubidos('archivos');
        $errors += $this->validarArchivos($archivos);

        if ($errors) {
            $this->renderForm($doc, $errors, $data);
            return;
        }

        $this->docModel->updateBasico($doc['id'], $data['tipo'], $data['fecha'], $data['lote_ids'], $data['pago_ids'], $data['egreso_id'] ?: null);
        if ($archivos && !$this->guardarArchivos((int)$doc['id'], $archivos)) {
            $this->redirectWith('pagos/egresos', 'error', 'Algún archivo no se pudo guardar.');
            return;
        }
        $this->redirectWith('pagos/egresos', 'success', 'Documento actualizado correctamente.');
    }

    public function delete(string $id): void {
        $this->sinSoloLectura();
        $this->sinCerrado((int)$id);
        $doc = $this->docModel->findById((int)$id);
        if (!$doc) {
            $this->redirectWith('pagos/egresos', 'error', 'Documento no encontrado.');
            return;
        }
        foreach ($doc['archivos'] as $a) {
            $ruta = EGRESOS_PATH . '/' . $a['archivo'];
            if (is_file($ruta)) @unlink($ruta);
        }
        $this->docModel->delete((int)$doc['id']);
        // ?lote=ID: se eliminó desde el detalle de un lote, volver allí.
        $loteVolver = (int)($_GET['lote'] ?? 0);
        $this->redirectWith($loteVolver > 0 ? 'pagos/lotes/' . $loteVolver : 'pagos/egresos', 'success', 'Documento eliminado correctamente.');
    }

    public function deleteArchivo(string $id): void {
        $this->sinSoloLectura();
        $archivo = $this->docModel->findArchivo((int)$id);
        if (!$archivo) {
            $this->redirectWith('pagos/egresos', 'error', 'El archivo no existe.');
            return;
        }
        $this->sinCerrado((int)$archivo['documento_id']);
        $ruta = EGRESOS_PATH . '/' . $archivo['archivo'];
        if (is_file($ruta)) @unlink($ruta);
        $this->docModel->deleteArchivo((int)$archivo['id']);
        $this->redirectWith('pagos/egresos/' . $archivo['documento_id'] . '/edit', 'success', 'Archivo eliminado.');
    }

    public function archivo(string $id): void {
        $archivo = $this->docModel->findArchivo((int)$id);
        $ruta = $archivo ? EGRESOS_PATH . '/' . $archivo['archivo'] : '';
        if (!$archivo || !is_file($ruta)) {
            $this->redirectWith('pagos/egresos', 'error', 'El archivo ya no está disponible.');
            return;
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . str_replace('"', '', $archivo['archivo_original'] ?: 'documento.pdf') . '"');
        header('Content-Length: ' . filesize($ruta));
        header('X-Content-Type-Options: nosniff');
        readfile($ruta);
        exit;
    }

    /** Guarda el orden de los archivos de egresos para el PDF combinado. */
    public function guardarOrdenArchivos(): void {
        $this->sinSoloLectura(true);
        $this->docModel->guardarOrdenArchivos((array)($_POST['ids'] ?? []));
        $this->json(['ok' => true]);
    }

    /** Legalizaciones asociables a un comprobante de egreso (libres o ya suyas). */
    public function legalizacionesEgreso(string $id): void {
        $this->sinSoloLectura(true);
        $this->sinCerrado((int)$id, true);
        if (!$this->docModel->esComprobanteEgreso((int)$id)) {
            $this->json(['ok' => false, 'error' => 'Comprobante de egreso no encontrado.'], 404);
        }
        $items = array_map(fn($d) => [
            'id'       => (int)$d['id'],
            'tipo'     => EgresoDocumento::TIPOS[$d['tipo']] ?? $d['tipo'],
            'fecha'    => date('d/m/Y', strtotime($d['fecha'])),
            'archivos' => array_column($d['archivos'], 'archivo_original'),
            'asociada' => (int)$d['egreso_id'] === (int)$id,
        ], $this->docModel->legalizacionesParaEgreso((int)$id));
        $this->json(['ok' => true, 'items' => $items]);
    }

    /** Sube una legalización de anticipo (uno o varios PDF) ya asociada a este comprobante de egreso. */
    public function subirLegalizacionEgreso(string $id): void {
        $this->sinSoloLectura(true);
        $this->sinCerrado((int)$id, true);
        if (!$this->docModel->esComprobanteEgreso((int)$id)) {
            $this->json(['ok' => false, 'error' => 'Comprobante de egreso no encontrado.'], 404);
        }
        $fecha = (string)($_POST['fecha'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $this->json(['ok' => false, 'error' => 'La fecha es obligatoria.'], 422);
        }
        $archivos = $this->archivosSubidos('archivos');
        if (empty($archivos)) {
            $this->json(['ok' => false, 'error' => 'Seleccione al menos un archivo PDF.'], 422);
        }
        $errores = $this->validarArchivos($archivos);
        if ($errores) {
            $this->json(['ok' => false, 'error' => reset($errores)], 422);
        }
        // Sin lotes ni pagos propios: hereda los del egreso.
        $tipo = (string)($_POST['tipo'] ?? 'legalizacion_anticipo');
        if (!EgresoDocumento::esHijo($tipo)) $tipo = 'legalizacion_anticipo';
        $docId = $this->docModel->create($tipo, $fecha, (int)Session::get('user_id'), [], [], (int)$id);
        if (!$this->guardarArchivos($docId, $archivos)) {
            $this->json(['ok' => false, 'error' => 'No se pudo guardar algún archivo.'], 500);
        }
        $this->json(['ok' => true]);
    }

    public function guardarLegalizacionesEgreso(string $id): void {
        $this->sinSoloLectura(true);
        $this->sinCerrado((int)$id, true);
        if (!$this->docModel->esComprobanteEgreso((int)$id)) {
            $this->json(['ok' => false, 'error' => 'Comprobante de egreso no encontrado.'], 404);
        }
        $this->docModel->setLegalizaciones((int)$id, (array)($_POST['ids'] ?? []));
        $this->json(['ok' => true]);
    }

    /** PDF combinado de un comprobante de egreso: su(s) archivo(s), sus legalizaciones y los comprobantes de sus pagos. */
    public function comprobantesEgreso(string $id): void {
        $doc = $this->docModel->findById((int)$id);
        if (!$doc || $doc['tipo'] !== 'comprobante_egreso') {
            $this->json(['ok' => false, 'error' => 'Comprobante de egreso no encontrado.'], 404);
        }
        $items = [];
        foreach ($this->docModel->getArchivosEgreso((int)$doc['id']) as $a) {
            $items[] = ['url' => BASE_URL . '/pagos/egresos/archivos/' . $a['id'] . '/file', 'nombre' => $a['archivo_original']];
        }
        $comprobanteModel = new PagoComprobante();
        foreach ($this->docModel->pagoIdsDeEgreso((int)$doc['id']) as $pagoId) {
            foreach ($comprobanteModel->getByPago($pagoId) as $c) {
                $items[] = ['url' => BASE_URL . '/pagos/comprobantes/' . $c['id'] . '/file', 'nombre' => $c['archivo_original']];
            }
        }
        $this->json(['ok' => true, 'archivo' => 'egreso_' . (int)$doc['id'] . '.pdf', 'comprobantes' => $items]);
    }

    // ───────────────── Documentos de un lote (modal del PDF combinado) ──────

    /** Documentos asociados a los lotes creados en /pagos/lotes/nuevo. */
    public function documentosNuevo(): void {
        $this->sinSoloLectura(true);
        $this->json($this->documentosJson($this->loteModel->getPorIds((array)Session::get('lotes_nuevo_ids', []))));
    }

    public function documentosLote(string $id): void {
        $this->sinSoloLectura(true);
        $lote = $this->loteModel->findById((int)$id);
        if (!$lote) {
            $this->json(['ok' => false, 'error' => 'Lote no encontrado.'], 404);
        }
        $this->json($this->documentosJson([$lote]));
    }

    /** Sube un documento (uno o varios PDF) asociado directamente a un lote. */
    public function subirALote(string $id): void {
        $this->sinSoloLectura(true);
        $lote = $this->loteModel->findById((int)$id);
        if (!$lote) {
            $this->json(['ok' => false, 'error' => 'Lote no encontrado.'], 404);
        }
        $tipo  = (string)($_POST['tipo'] ?? '');
        $fecha = (string)($_POST['fecha'] ?? '');
        if (!isset(EgresoDocumento::TIPOS[$tipo])) {
            $this->json(['ok' => false, 'error' => 'Seleccione el tipo de documento.'], 422);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $this->json(['ok' => false, 'error' => 'La fecha es obligatoria.'], 422);
        }
        // La legalización debe ir asociada a un comprobante de egreso de este lote.
        $egresoId = null;
        if (EgresoDocumento::esHijo($tipo)) {
            $egresoId = (int)($_POST['egreso_id'] ?? 0);
            $this->sinCerrado($egresoId, true);
            $delLote  = array_column(array_filter($this->docModel->getByLote((int)$lote['id']), fn($d) => $d['tipo'] === 'comprobante_egreso'), 'id');
            if (!in_array($egresoId, array_map('intval', $delLote), true)) {
                $this->json(['ok' => false, 'error' => 'Seleccione el comprobante de egreso al que pertenece la legalización.'], 422);
            }
        }
        $archivos = $this->archivosSubidos('archivos');
        if (empty($archivos)) {
            $this->json(['ok' => false, 'error' => 'Seleccione al menos un archivo PDF.'], 422);
        }
        $errores = $this->validarArchivos($archivos);
        if ($errores) {
            $this->json(['ok' => false, 'error' => reset($errores)], 422);
        }

        // Solo se aceptan pagos que pertenezcan a este lote.
        $pagosLote = array_map('intval', array_column((new Pago())->getByLote((int)$lote['id']), 'id'));
        $pagoIds   = array_values(array_intersect(array_map('intval', (array)($_POST['pagos'] ?? [])), $pagosLote));

        $docId = $this->docModel->create($tipo, $fecha, (int)Session::get('user_id'), [(int)$lote['id']], $pagoIds, $egresoId);
        if (!$this->guardarArchivos($docId, $archivos)) {
            $this->json(['ok' => false, 'error' => 'No se pudo guardar algún archivo.'], 500);
        }
        $this->json(['ok' => true]);
    }

    private function documentosJson(array $lotes): array {
        $salida = [];
        $pagoModel = new Pago();
        foreach ($lotes as $lote) {
            $docs = [];
            foreach ($this->docModel->getByLote((int)$lote['id']) as $d) {
                $docs[] = [
                    'id'         => (int)$d['id'],
                    'tipo'       => $d['tipo'],
                    'tipo_label' => EgresoDocumento::TIPOS[$d['tipo']] ?? $d['tipo'],
                    'egreso_id'  => $d['egreso_id'] !== null ? (int)$d['egreso_id'] : null,
                    'fecha'      => date('d/m/Y', strtotime($d['fecha'])),
                    'pagos'      => array_map('intval', array_column($d['pagos'], 'id')),
                    'archivos'   => array_map(fn($a) => [
                        'id'        => (int)$a['id'],
                        'orden_pdf' => (int)$a['orden_pdf'],
                        'nombre'    => $a['archivo_original'],
                        'url'       => BASE_URL . '/pagos/egresos/archivos/' . $a['id'] . '/file',
                    ], $d['archivos']),
                ];
            }
            $salida[] = [
                'id'          => (int)$lote['id'],
                'consecutivo' => $lote['consecutivo'],
                'documentos'  => $docs,
                'egresos'     => array_values(array_map(fn($d) => [
                    'id'    => (int)$d['id'],
                    'label' => '#' . $d['id'] . ' · ' . date('d/m/Y', strtotime($d['fecha'])) . ($d['archivos'] ? ' · ' . $d['archivos'][0]['archivo_original'] : ''),
                ], array_filter($this->docModel->getByLote((int)$lote['id']), fn($d) => $d['tipo'] === 'comprobante_egreso' && $d['estado'] === 'pendiente'))),
                'pagos'       => array_map(fn($p) => [
                    'id'    => (int)$p['id'],
                    'label' => $p['proveedor_nombre'] . ' · ' . $p['numero_producto'] . ' · $' . number_format((float)$p['valor'], 2),
                ], $pagoModel->getByLote((int)$lote['id'])),
            ];
        }
        return [
            'ok'    => true,
            'lotes' => $salida,
            'tipos' => EgresoDocumento::TIPOS,
        ];
    }

    // ───────────────────────────── Utilidades ──────────────────────────

    private function renderForm(?array $doc, array $errors, array $old): void {
        $this->view('egresos/form', [
            'pageTitle'   => $doc ? 'Editar Documento' : 'Nuevo Documento',
            'breadcrumbs' => ['Egresos / Legalizaciones' => BASE_URL . '/pagos/egresos', $doc ? 'Editar' : 'Nuevo' => null],
            'doc'         => $doc,
            'lotes'       => $this->loteModel->getAll(),
            'pagos'       => $this->docModel->pagosAsociables(),
            'egresos'     => $this->docModel->egresosDisponibles($doc ? (int)$doc['id'] : null),
            'errors'      => $errors,
            'old'         => $old,
        ], 'pagos');
    }

    private function datos(): array {
        $loteIds = $_POST['lotes'] ?? [];
        return [
            'tipo'     => (string)($_POST['tipo'] ?? ''),
            'fecha'    => (string)($_POST['fecha'] ?? ''),
            'lote_ids' => array_values(array_filter(array_map('intval', (array)$loteIds))),
            'pago_ids' => array_values(array_filter(array_map('intval', (array)($_POST['pagos'] ?? [])))),
            'egreso_id' => (int)($_POST['egreso_id'] ?? 0),
        ];
    }

    private function validar(array $data, ?int $selfId = null): array {
        $errors = [];
        if (EgresoDocumento::esHijo($data['tipo'] ?? '')
            && (!$data['egreso_id'] || $data['egreso_id'] === $selfId || !$this->docModel->esComprobanteEgreso($data['egreso_id']))) {
            $errors['egreso_id'] = 'Seleccione el comprobante de egreso al que pertenece la legalización.';
        }
        if (EgresoDocumento::esHijo($data['tipo'] ?? '') && $this->docModel->estaCerrado($data['egreso_id'])) {
            $errors['egreso_id'] = 'Ese comprobante de egreso está legalizado o anulado.';
        }
        if (!isset(EgresoDocumento::TIPOS[$data['tipo']])) {
            $errors['tipo'] = 'Seleccione el tipo de documento.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['fecha'])) {
            $errors['fecha'] = 'La fecha es obligatoria.';
        }
        return $errors;
    }

    /** Normaliza $_FILES[$campo] (name="campo[]") a una lista de archivos, sin los vacíos. */
    private function archivosSubidos(string $campo): array {
        $f = $_FILES[$campo] ?? null;
        if (!$f || !isset($f['name'])) return [];
        $out = [];
        foreach ((array)$f['name'] as $i => $name) {
            $error = $f['error'][$i] ?? UPLOAD_ERR_NO_FILE;
            if ($error === UPLOAD_ERR_NO_FILE || $name === '') continue;
            $out[] = [
                'name' => $name, 'tmp_name' => $f['tmp_name'][$i] ?? '',
                'error' => $error, 'size' => $f['size'][$i] ?? 0,
            ];
        }
        return $out;
    }

    private function validarArchivos(array $archivos): array {
        foreach ($archivos as $file) {
            if ($file['error'] !== UPLOAD_ERR_OK) {
                return ['archivos' => 'Error al subir el archivo "' . $file['name'] . '".'];
            }
            if ($file['size'] > self::ARCHIVO_MAX_BYTES) {
                return ['archivos' => 'El archivo "' . $file['name'] . '" supera el tamaño máximo permitido (5 MB).'];
            }
            $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $mime = @finfo_file(finfo_open(FILEINFO_MIME_TYPE), $file['tmp_name']);
            if ($ext !== 'pdf' || $mime !== 'application/pdf') {
                return ['archivos' => 'El archivo "' . $file['name'] . '" no es un PDF válido.'];
            }
        }
        return [];
    }

    /** Mueve los PDF a EGRESOS_PATH y los registra; false si alguno falla. */
    private function guardarArchivos(int $docId, array $archivos): bool {
        if (!is_dir(EGRESOS_PATH)) {
            mkdir(EGRESOS_PATH, 0755, true);
        }
        $orden = $this->docModel->siguienteOrdenArchivo($docId);
        $ok = true;
        foreach ($archivos as $file) {
            $stored = $docId . '_' . bin2hex(random_bytes(8)) . '.pdf';
            if (!move_uploaded_file($file['tmp_name'], EGRESOS_PATH . '/' . $stored)) {
                $ok = false;
                continue;
            }
            $original = trim(preg_replace('/[\r\n]+/', ' ', basename($file['name'])));
            $this->docModel->addArchivo($docId, $stored, $original !== '' ? $original : 'documento.pdf', $orden++);
        }
        return $ok;
    }
}
