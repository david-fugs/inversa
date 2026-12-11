<?php
/**
 * FlightServicesController - Módulo principal de servicios de vuelo
 */

class FlightServicesController extends Controller {

    /** Roles cuya vista de servicios de vuelo queda restringida a su
     *  propia "Base Asociada" (Colaborador, Líder SVC). */
    private const ROLES_ESCOPADOS_A_BASE = ['Colaborador', 'Líder SVC'];

    /** Roles con permiso para subir/eliminar el PDF adjunto de un
     *  servicio de vuelo (además de ver, nunca editar/eliminar el
     *  registro): Administrador (acceso total) y Líder SVC. */
    private const ROLES_GESTIONAN_ARCHIVO = ['Administrador', 'Líder SVC'];

    private const ARCHIVO_MAX_BYTES = 2 * 1024 * 1024; // 2 MB
    // Firma: el lienzo del navegador genera siempre PNG de 600x200 (3:1);
    // en Excel se dibuja siempre a 120x40 px dentro de filas de 45 pt.
    private const FIRMA_PNG_W = 600;
    private const FIRMA_PNG_H = 200;
    private const FIRMA_EXCEL_W_PX = 120;
    private const FIRMA_EXCEL_H_PX = 40;
    private const FIRMA_ROW_HEIGHT_PT = 45;

    /** Determina si el usuario en sesión puede subir/eliminar el PDF
     *  adjunto: siempre Administrador y Líder SVC, y además cualquier
     *  Colaborador al que se le haya concedido el permiso individual
     *  "puede_subir_pdf" desde Gestión de Usuarios. */
    private function puedeGestionarArchivo(): bool {
        $rol = Session::get('user_rol');
        if (in_array($rol, self::ROLES_GESTIONAN_ARCHIVO, true)) {
            return true;
        }
        return $rol === 'Colaborador' && (bool)Session::get('user_puede_subir_pdf');
    }

    /** Ver la firma y subirla la primera vez: Administrador, Líder SVC y Colaborador. */
    private function puedeFirmar(): bool {
        return in_array(Session::get('user_rol'), ['Administrador', 'Líder SVC', 'Colaborador'], true);
    }

    /** Reemplazar o eliminar una firma ya subida: el Colaborador no puede. */
    private function puedeModificarFirma(): bool {
        return in_array(Session::get('user_rol'), ['Administrador', 'Líder SVC'], true);
    }

    private FlightService $model;
    private Airline       $airlineModel;
    private AircraftType  $aircraftModel;
    private Base          $baseModel;
    private BaseDestino   $baseDestinoModel;
    private CodigoDemora  $codigoDemoraModel;

    public function __construct() {
        parent::__construct();
        Session::requireAuth();
        $this->model         = new FlightService();
        $this->airlineModel  = new Airline();
        $this->aircraftModel = new AircraftType();
        $this->baseModel     = new Base();
        $this->baseDestinoModel = new BaseDestino();
        $this->codigoDemoraModel = new CodigoDemora();
        $this->refrescarPermisosEdicion();
    }

    /** Relee de la BD el permiso de edición del usuario en sesión, para que un
     *  cambio hecho desde /users aplique sin cerrar sesión. */
    private function refrescarPermisosEdicion(): void {
        $uid = Session::get('user_id');
        if (!$uid) return;
        $u = (new User())->findById((int)$uid);
        if (!$u) return;
        $ids = trim((string)($u['puede_editar_servicio_id'] ?? ''));
        Session::set('user_puede_editar', (int)($u['puede_editar'] ?? 0));
        Session::set('user_puede_editar_servicio_id', $ids !== '' ? array_map('intval', explode(',', $ids)) : null);
    }

    /** Listado principal. Los registros se cargan por AJAX (ver método
     *  data()) con paginación/orden/filtro resueltos en la base de datos;
     *  aquí solo se necesitan las bases y aerolíneas para los filtros. */
    public function index(): void {
        $rol  = Session::get('user_rol');
        $base = Session::get('user_base_asociada');
        $baseScope = (in_array($rol, self::ROLES_ESCOPADOS_A_BASE, true) && $base) ? $base : null;

        $opciones = $this->model->getDistinctBasesYAerolineas($baseScope);

        $this->view('flight_services/index', [
            'pageTitle'         => 'Servicios de Vuelo',
            'breadcrumbs'       => ['Servicios de Vuelo' => null],
            'basesUniques'      => $opciones['bases'],
            'aerolineasUniques' => $opciones['aerolineas'],
        ]);
    }

    /** Exportar listado a Excel, respetando los filtros de fecha y base */
    public function export(): void {
        $rol  = Session::get('user_rol');
        $base = Session::get('user_base_asociada');

        $services = (in_array($rol, self::ROLES_ESCOPADOS_A_BASE, true) && $base)
            ? $this->model->getAllWithJoinsByBase($base)
            : $this->model->getAllWithJoins();

        $filtroFecha     = trim($_GET['fecha'] ?? '');
        $filtroInicio    = trim($_GET['fecha_inicio'] ?? '');
        $filtroFin       = trim($_GET['fecha_fin'] ?? '');
        $filtroBase      = trim($_GET['base'] ?? '');
        $filtroAerolineas = $this->aerolineasFromRequest();
        $filtroAerolinea  = implode(', ', $filtroAerolineas);

        // Si se proporciona un rango de fechas (inicio/fin), usarlo. Si solo viene "fecha", mantener compatibilidad.
        if ($filtroInicio !== '' || $filtroFin !== '') {
            $startTs = $filtroInicio !== '' ? strtotime($filtroInicio) : null;
            $endTs = $filtroFin !== '' ? strtotime($filtroFin) : null;
            $services = array_values(array_filter($services, function ($s) use ($startTs, $endTs) {
                $rowDateStr = sprintf('%04d-%02d-%02d', (int)$s['anio'], (int)$s['mes'], (int)$s['dia']);
                $rowTs = strtotime($rowDateStr);
                if ($startTs !== null && $rowTs < $startTs) return false;
                if ($endTs !== null && $rowTs > $endTs) return false;
                return true;
            }));
        } elseif ($filtroFecha !== '' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $filtroFecha, $m)) {
            [$fAnio, $fMes, $fDia] = [(int)$m[1], (int)$m[2], (int)$m[3]];
            $services = array_values(array_filter($services, function ($s) use ($fAnio, $fMes, $fDia) {
                return (int)$s['anio'] === $fAnio && (int)$s['mes'] === $fMes && (int)$s['dia'] === $fDia;
            }));
        }

        if ($filtroBase !== '') {
            $services = array_values(array_filter($services, fn($s) => $s['base'] === $filtroBase));
        }

        if ($filtroAerolineas) {
            $services = array_values(array_filter($services, fn($s) => in_array($s['airline_nombre'], $filtroAerolineas, true)));
        }

        $adicionalesPorServicio = $this->model->getAdicionalesForIds(array_column($services, 'id'));
        $gpuFraccionesPorServicio = $this->model->getGpuFraccionesForIds(array_column($services, 'id'));

        $this->downloadExcel($services, $adicionalesPorServicio, $gpuFraccionesPorServicio, $filtroInicio, $filtroFin, $filtroBase, $filtroAerolinea);
    }

    /** Aerolíneas seleccionadas en el filtro (admite aerolinea[]=A&aerolinea[]=B o un valor simple). */
    private function aerolineasFromRequest(): array {
        $raw = $_GET['aerolinea'] ?? [];
        $raw = is_array($raw) ? $raw : [$raw];
        $out = [];
        foreach ($raw as $v) {
            $v = trim((string)$v);
            if ($v !== '') $out[] = $v;
        }
        return array_values(array_unique($out));
    }

    /** Fuente de datos server-side para el listado (DataTables): pagina,
     *  ordena y filtra en la base de datos en lugar de cargar todos los
     *  registros en el navegador (el listado completo podía llegar a ser
     *  muy lento con muchos registros). */
    public function data(): void {
        $rol  = Session::get('user_rol');
        $base = Session::get('user_base_asociada');
        $baseScope = (in_array($rol, self::ROLES_ESCOPADOS_A_BASE, true) && $base) ? $base : null;

        $draw   = (int)($_GET['draw'] ?? 1);
        $start  = max(0, (int)($_GET['start'] ?? 0));
        $length = (int)($_GET['length'] ?? 15);
        if ($length <= 0) $length = 15;
        $length = min($length, 100);

        $columnas = ['id', 'fecha', 'base', 'airline_nombre', 'vuelo_llegando', 'matricula', 'aircraft_tipo', 'tipo_atencion', 'tiempo_transito', 'cumple_tiempo', null, null];
        $orderCol = (int)($_GET['order'][0]['column'] ?? 1);
        $orderDir = strtolower((string)($_GET['order'][0]['dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $orderBy  = $columnas[$orderCol] ?? 'fecha';

        $filtros = [
            'fecha_inicio' => trim((string)($_GET['fecha_inicio'] ?? '')),
            'fecha_fin'    => trim((string)($_GET['fecha_fin'] ?? '')),
            'base'         => trim((string)($_GET['base'] ?? '')),
            'aerolinea'    => $this->aerolineasFromRequest(),
            'buscar'      => trim((string)($_GET['search']['value'] ?? '')),
        ];

        $resultado = $this->model->getPaginated($filtros, $orderBy, $orderDir, $start, $length, $baseScope);

        $this->json([
            'draw'            => $draw,
            'recordsTotal'    => $resultado['total'],
            'recordsFiltered' => $resultado['filtered'],
            'data'            => $resultado['rows'],
        ]);
    }

    /** Entrada del Panel Analítico: abre primero la pestaña de AVIANCA. */
    public function dashboard(): void {
        $this->redirect('flight-services/dashboard-aerolinea/avianca');
    }

    /** Panel general (tipo BI) con KPIs, gráficos y tabla dinámica, filtrable en el cliente */
    public function dashboardGeneral(): void {
        $rol  = Session::get('user_rol');
        $base = Session::get('user_base_asociada');

        $services = (in_array($rol, self::ROLES_ESCOPADOS_A_BASE, true) && $base)
            ? $this->model->getAllWithJoinsByBase($base)
            : $this->model->getAllWithJoins();

        $basesUniques      = [];
        $aerolineasUniques = [];
        $chartData         = [];

        foreach ($services as $s) {
            if (!in_array($s['base'], $basesUniques, true)) {
                $basesUniques[] = $s['base'];
            }
            if (!in_array($s['airline_nombre'], $aerolineasUniques, true)) {
                $aerolineasUniques[] = $s['airline_nombre'];
            }
            $cuentaVuelo = Facturacion::cuentaComoVuelo($s);
            $chartData[] = [
                'anio'            => (int)$s['anio'],
                'mes'             => (int)$s['mes'],
                'dia'             => (int)$s['dia'],
                'base'            => $s['base'],
                'aerolinea'       => $s['airline_nombre'],
                'aerolinea_otra'  => (string)$s['airline_id'] === 'otra',
                'tipo_atencion'   => $s['tipo_atencion'],
                'cumple_tiempo'   => $s['cumple_tiempo'] === null ? null : (bool)$s['cumple_tiempo'],
                'tiempo_transito' => $s['tiempo_transito'] !== null ? (int)$s['tiempo_transito'] : null,
                'pax_saliendo'    => $cuentaVuelo ? (int)$s['pax_saliendo'] : 0,
                'pax_cancelado'   => $cuentaVuelo ? (int)$s['pax_cancelado'] : 0,
                'demora_llegando' => $s['demora_llegando'] !== null ? (int)$s['demora_llegando'] : null,
                'codigo_demora'   => $s['codigo_demora'] ?: null,
                'id'              => (int)$s['id'],
                'vuelo'           => $s['codigo_demora'] ? (string)($s['vuelo_llegando'] ?? '') : '',
                'saliendo'        => $s['codigo_demora'] ? (string)($s['vuelo_saliendo'] ?? '') : '',
                'obs'             => $s['codigo_demora'] ? (string)($s['observacion_demora'] ?? '') : '',
                'cuenta_vuelo'    => $cuentaVuelo,
            ];
        }
        sort($basesUniques);
        sort($aerolineasUniques);

        // Códigos de demora: todo el catálogo más los que ya estén en los servicios.
        $codigosDemoraUniques = [];
        foreach ($this->codigoDemoraModel->getAll() as $cd) {
            $codigosDemoraUniques[strtoupper(trim($cd['codigo']))] = true;
        }
        foreach ($services as $s) {
            foreach (self::separarCodigosDemora((string)($s['codigo_demora'] ?? '')) as $cod) {
                $codigosDemoraUniques[$cod] = true;
            }
        }
        $codigosDemoraUniques = array_keys($codigosDemoraUniques);
        natcasesort($codigosDemoraUniques);
        $codigosDemoraUniques = array_values($codigosDemoraUniques);

        // Código => aerolíneas a las que pertenece (catálogo + servicios), para filtrar el select.
        $codigosPorAerolinea = [];
        foreach ($this->codigoDemoraModel->getAll() as $cd) {
            if (empty($cd['airline_nombre'])) continue;
            $codigosPorAerolinea[strtoupper(trim($cd['codigo']))][$cd['airline_nombre']] = true;
        }
        foreach ($services as $s) {
            foreach (self::separarCodigosDemora((string)($s['codigo_demora'] ?? '')) as $cod) {
                $codigosPorAerolinea[$cod][$s['airline_nombre']] = true;
            }
        }
        foreach ($codigosPorAerolinea as $cod => $aeros) {
            $codigosPorAerolinea[$cod] = array_keys($aeros);
        }

        $this->view('flight_services/dashboard', [
            'codigosDemoraPorAerolinea' => $codigosPorAerolinea,
            'pageTitle'         => 'Panel Analítico',
            'breadcrumbs'       => ['Servicios de Vuelo' => BASE_URL . '/flight-services', 'Panel Analítico' => null],
            'codigosDemoraDesc' => $this->descripcionesCodigosDemora(),
            'chartDataJson'     => json_encode($chartData, JSON_UNESCAPED_UNICODE),
            'basesUniques'      => $basesUniques,
            'aerolineasUniques' => $aerolineasUniques,
            'codigosDemoraUniques' => $codigosDemoraUniques,
        ]);
    }

    /** Separa un texto de códigos de demora guardado con cualquier formato
     *  ("A - B", "A,B y C", "A-B", "A/B"...) en códigos individuales en mayúsculas. */
    private static function separarCodigosDemora(string $raw): array {
        return Facturacion::separarCodigosDemora($raw);
    }

    /** Descripción de cada código de demora del catálogo (código => texto).
     *  Con $aerolinea solo los de esa aerolínea; si un código tiene varias
     *  descripciones (una por aerolínea) se unen con " / ". */
    private function descripcionesCodigosDemora(?string $aerolinea = null): array {
        $out = [];
        foreach ($this->codigoDemoraModel->getAll() as $cd) {
            if ($aerolinea !== null && strtoupper(trim((string)$cd['airline_nombre'])) !== strtoupper($aerolinea)) continue;
            $cod  = strtoupper(trim($cd['codigo']));
            $desc = trim((string)$cd['descripcion']);
            if ($desc === '') continue;
            if (!isset($out[$cod])) {
                $out[$cod] = $desc;
            } elseif (!in_array($desc, explode(' / ', $out[$cod]), true)) {
                $out[$cod] .= ' / ' . $desc;
            }
        }
        return $out;
    }

    /** Paneles por aerolínea (pestañas del Panel Analítico): qué se muestra en cada uno. */
    private const PANEL_AEROLINEAS = [
        'avianca' => [
            'nombre' => 'AVIANCA', 'logo' => 'logo_avianca.png', 'color' => '#E30613',
            // Avianca hace parte de Regional Express: el panel suma ambas aerolíneas.
            'incluye'   => ['AVIANCA', 'REGIONAL EXPRESS'],
            'tarjetas'  => ['vuelos', 'pax'],
            'combinada' => ['ventiladores', 'sillas', 'rampa', 'gpu', 'acu'],
            'combinada_titulo' => 'Servicios por mes',
        ],
        'clic' => [
            'nombre' => 'CLIC', 'logo' => 'logo_clic.png', 'color' => '#7F7F7F',
            'tarjetas'  => ['vuelos', 'pax'],
            'combinada' => [],
            'combinada_titulo' => '',
        ],
        'satena' => [
            'nombre' => 'SATENA', 'logo' => 'logo_satena.png', 'color' => '#2F5597',
            'tarjetas'  => ['vuelos', 'pax'],
            'combinada' => ['gpu', 'remolque', 'remolque_eq', 'drenaje', 'potable'],
            'combinada_titulo' => 'Servicios por mes',
        ],
    ];

    private function panelBaseScope(): ?string {
        $base = Session::get('user_base_asociada');
        return (in_array(Session::get('user_rol'), self::ROLES_ESCOPADOS_A_BASE, true) && $base) ? $base : null;
    }

    /** Vista del panel de una aerolínea (AVIANCA / CLIC / SATENA). */
    public function dashboardAerolinea(string $slug): void {
        $cfg = self::PANEL_AEROLINEAS[$slug] ?? null;
        if ($cfg === null) {
            $this->redirectWith('flight-services/dashboard', 'error', 'Panel no encontrado.');
            return;
        }
        $opciones = $this->model->getDistinctBasesYAerolineas($this->panelBaseScope());
        $facturacion = new Facturacion();
        $metricas = $facturacion->metricasPanel();
        $nombres = array_map('strtoupper', $cfg['incluye'] ?? [$cfg['nombre']]);
        $descripciones = [];
        foreach ($nombres as $n) {
            foreach ($this->descripcionesCodigosDemora($n) as $cod => $desc) {
                $descripciones[$cod] = isset($descripciones[$cod]) && $descripciones[$cod] !== $desc
                    ? $descripciones[$cod] . ' / ' . $desc : $desc;
            }
        }
        // Solo los códigos del catálogo de esta(s) aerolínea(s) (igual que /codigo-demoras).
        $codigos = [];
        foreach ($this->codigoDemoraModel->getAll() as $cd) {
            if (in_array(strtoupper(trim((string)$cd['airline_nombre'])), $nombres, true)) {
                $codigos[] = strtoupper(trim($cd['codigo']));
            }
        }
        $codigos = array_unique($codigos);
        natcasesort($codigos);
        $codigos = array_values($codigos);
        $etiquetas = [];
        foreach (array_merge($cfg['tarjetas'], $cfg['combinada']) as $k) {
            $etiquetas[$k] = $metricas[$k][0];
        }
        $this->view('flight_services/dashboard_aerolinea', [
            'pageTitle'    => 'Panel ' . $cfg['nombre'],
            'breadcrumbs'  => ['Servicios de Vuelo' => BASE_URL . '/flight-services', 'Panel Analítico' => BASE_URL . '/flight-services/dashboard', $cfg['nombre'] => null],
            'slug'         => $slug,
            'cfg'          => $cfg,
            'etiquetas'    => $etiquetas,
            'basesUniques' => $opciones['bases'],
            'aniosUniques' => $facturacion->getAnios($cfg['incluye'] ?? [$cfg['nombre']], $this->panelBaseScope()),
            'codigosDemoraUniques' => $codigos,
            'codigosDemoraDesc'    => $descripciones,
        ]);
    }

    /** JSON del panel: totales mensuales por año con filtros de fecha y bases (varias). */
    public function dashboardAerolineaData(string $slug): void {
        $cfg = self::PANEL_AEROLINEAS[$slug] ?? null;
        if ($cfg === null) {
            $this->json(['error' => 'Panel no encontrado'], 404);
            return;
        }
        $fecha = fn(string $k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $f = trim((string)($_GET[$k] ?? ''))) ? $f : '';
        $bases = $_GET['base'] ?? [];
        $bases = array_values(array_filter(array_map('trim', array_map('strval', is_array($bases) ? $bases : [$bases])), fn($v) => $v !== ''));

        $codigos = $_GET['codigo_demora'] ?? [];
        $codigos = array_values(array_filter(
            array_map(fn($v) => strtoupper(trim((string)$v)), is_array($codigos) ? $codigos : [$codigos]),
            fn($v) => $v !== ''
        ));

        $facturacion = new Facturacion();
        $servicios = $facturacion->getServicios([
            'aerolineas'   => $cfg['incluye'] ?? [$cfg['nombre']],
            'bases'        => $bases,
            'anio'         => (int)($_GET['anio'] ?? 0),
            'mes'          => (int)($_GET['mes'] ?? 0),
            'fecha_inicio' => $fecha('fecha_inicio'),
            'fecha_fin'    => $fecha('fecha_fin'),
        ], $this->panelBaseScope());

        if ($codigos) {
            $servicios = array_values(array_filter($servicios, fn($s) =>
                array_intersect(self::separarCodigosDemora((string)($s['codigo_demora'] ?? '')), $codigos) !== []));
        }

        $salida = $facturacion->seriesMensuales($servicios, array_merge($cfg['tarjetas'], $cfg['combinada']));
        $salida += $facturacion->resumenGeneral($servicios);
        $this->json($salida);
    }

    /** Formulario nuevo registro */
    public function createForm(): void {
        if (Session::get('user_rol') === 'Líder SVC') {
            $this->redirectWith('flight-services', 'error', 'No tiene permiso para crear registros.');
            return;
        }
        $this->view('flight_services/create', [
            'pageTitle'   => 'Nuevo Servicio de Vuelo',
            'breadcrumbs' => ['Servicios de Vuelo' => BASE_URL . '/flight-services', 'Nuevo' => null],
            'airlines'    => $this->airlineModel->getAll(),
            'bases'       => $this->baseModel->getAll(),
            'baseDestinos'=> $this->baseDestinoModel->getAll(),
            'codigoDemoras' => $this->codigoDemoraModel->getAll(),
            'errors'      => [],
            'old'         => [],
        ]);
    }

    /** Guardar nuevo registro */
    public function store(): void {
        if (Session::get('user_rol') === 'Líder SVC') {
            $this->redirectWith('flight-services', 'error', 'No tiene permiso para crear registros.');
            return;
        }
        // Log inicial para debugging
        error_log(date('Y-m-d H:i:s') . " | STORE START | POST recibido\n", 3, dirname(__DIR__) . '/../logs/flight_services.log');
        
        $data   = $this->collectFormData();
        error_log(date('Y-m-d H:i:s') . " | DATA COLLECTED | Airline ID: " . ($data['airline_id'] ?? 'NULL') . "\n", 3, dirname(__DIR__) . '/../logs/flight_services.log');
        
        $errors = $this->validateFormData($data);
        error_log(date('Y-m-d H:i:s') . " | VALIDATION RESULT | Errors count: " . count($errors) . "\n", 3, dirname(__DIR__) . '/../logs/flight_services.log');

        if (!empty($errors)) {
            $this->view('flight_services/create', [
                'pageTitle'   => 'Nuevo Servicio de Vuelo',
                'breadcrumbs' => ['Servicios de Vuelo' => BASE_URL . '/flight-services', 'Nuevo' => null],
                'airlines'    => $this->airlineModel->getAll(),
                'bases'       => $this->baseModel->getAll(),
                'baseDestinos'=> $this->baseDestinoModel->getAll(),
                'codigoDemoras' => $this->codigoDemoraModel->getAll(),
                'errors'      => $errors,
                'old'         => $data,
            ]);
            return;
        }

        $data['user_id'] = (int)Session::get('user_id');
        $data['quincena'] = FlightService::calcularQuincena((int)$data['dia']);
        $this->applyCodigoDemora($data);

        $gpuFracciones = $_POST['gpu_fracciones'] ?? [];
        $acuFracciones = $_POST['acu_fracciones'] ?? [];
        $ventiladoresFracciones = $_POST['ventiladores_fracciones'] ?? [];
        $adicionales   = $_POST['adicionales'] ?? [];

        try {
            error_log(date('Y-m-d H:i:s') . " | BEFORE INSERT | About to call model->create\n", 3, dirname(__DIR__) . '/../logs/flight_services.log');
            
            $id = $this->model->create($data, $gpuFracciones, $acuFracciones, $ventiladoresFracciones, $adicionales);
            
            error_log(date('Y-m-d H:i:s') . " | CREATE SUCCESS | ID: $id\n", 3, dirname(__DIR__) . '/../logs/flight_services.log');
            
            $this->redirectWith('flight-services/view/' . $id, 'success', 'Servicio de vuelo registrado correctamente.');
        } catch (\Exception $e) {
            // Registrar error en log
            $logMessage = date('Y-m-d H:i:s') . " | STORE ERROR | " . $e->getMessage() . " | File: " . $e->getFile() . " | Line: " . $e->getLine() . "\n";
            error_log($logMessage, 3, dirname(__DIR__) . '/../logs/flight_services.log');

            // Mostrar error detallado (cambiar a error más genérico en producción si es necesario)
            $errorMsg = 'Error al guardar el registro: ' . $e->getMessage();
            $this->redirectWith('flight-services/create', 'error', $errorMsg);
        }
    }

    /** Ver detalle */
    public function detail(string $id): void {
        $service = $this->model->findFullById((int)$id);
        if (!$service) {
            $this->redirectWith('flight-services', 'error', 'Servicio no encontrado.');
            return;
        }
        $this->view('flight_services/view', [
            'pageTitle'   => 'Detalle Servicio #' . $service['id'],
            'breadcrumbs' => ['Servicios de Vuelo' => BASE_URL . '/flight-services', 'Detalle' => null],
            'service'     => $service,
        ]);
    }

    /** Si el rol actual puede editar el servicio $id (un Colaborador puede tener el permiso limitado a un solo servicio). */
    private function puedeEditarServicio(int $id): bool {
        $rol = Session::get('user_rol');
        if ($rol === 'Visualizador' || $rol === 'Líder SVC') return false;
        if ($rol !== 'Colaborador') return true;
        if (!Session::get('user_puede_editar')) return false;
        $limite = Session::get('user_puede_editar_servicio_id');
        return $limite === null || in_array($id, array_map('intval', (array)$limite), true);
    }

    /** Formulario editar */
    public function editForm(string $id): void {
        if (!$this->puedeEditarServicio((int)$id)) {
            $this->redirectWith('flight-services', 'error', 'No tiene permiso para editar registros.');
            return;
        }
        $service = $this->model->findFullById((int)$id);
        if (!$service) {
            $this->redirectWith('flight-services', 'error', 'Servicio no encontrado.');
            return;
        }
        // Si airline_id es 'otra' (string), no cargar aircraftTypes; si no, cargar según aerolínea
        $aircraftTypes = ($service['airline_id'] === 'otra' || $service['airline_id'] == 'otra')
            ? []
            : $this->aircraftModel->getByAirline((int)$service['airline_id']);
        $this->view('flight_services/edit', [
            'pageTitle'    => 'Editar Servicio #' . $service['id'],
            'breadcrumbs'  => ['Servicios de Vuelo' => BASE_URL . '/flight-services', 'Editar' => null],
            'service'      => $service,
            'airlines'     => $this->airlineModel->getAll(),
            'aircraftTypes'=> $aircraftTypes,
            'bases'        => $this->baseModel->getAll(),
            'baseDestinos' => $this->baseDestinoModel->getAll(),
            'codigoDemoras' => $this->codigoDemoraModel->getAll(),
            'errors'       => [],
        ]);
    }

    /** Actualizar registro */
    public function update(string $id): void {
        if (!$this->puedeEditarServicio((int)$id)) {
            $this->redirectWith('flight-services', 'error', 'No tiene permiso para editar registros.');
            return;
        }
        $serviceId = (int)$id;
        $service   = $this->model->findById($serviceId);
        if (!$service) {
            $this->redirectWith('flight-services', 'error', 'Servicio no encontrado.');
            return;
        }

        $data   = $this->collectFormData();
        $errors = $this->validateFormData($data);

        if (!empty($errors)) {
            $service = $this->model->findFullById($serviceId);
            // Si airline_id es 'otra' (string), no cargar aircraftTypes; si no, cargar según aerolínea
            $aircraftTypes = ($data['airline_id'] === 'otra' || $data['airline_id'] == 'otra')
                ? []
                : $this->aircraftModel->getByAirline((int)$data['airline_id']);
            $this->view('flight_services/edit', [
                'pageTitle'    => 'Editar Servicio #' . $serviceId,
                'breadcrumbs'  => ['Servicios de Vuelo' => BASE_URL . '/flight-services', 'Editar' => null],
                'service'      => array_merge($service, $data),
                'airlines'     => $this->airlineModel->getAll(),
                'aircraftTypes'=> $aircraftTypes,
                'bases'        => $this->baseModel->getAll(),
                'baseDestinos' => $this->baseDestinoModel->getAll(),
                'codigoDemoras' => $this->codigoDemoraModel->getAll(),
                'errors'       => $errors,
            ]);
            return;
        }

        $data['quincena'] = FlightService::calcularQuincena((int)$data['dia']);
        $this->applyCodigoDemora($data);

        $gpuFracciones = $_POST['gpu_fracciones'] ?? [];
        $acuFracciones = $_POST['acu_fracciones'] ?? [];
        $ventiladoresFracciones = $_POST['ventiladores_fracciones'] ?? [];
        $adicionales   = $_POST['adicionales'] ?? [];

        try {
            $this->model->update($serviceId, $data, $gpuFracciones, $acuFracciones, $ventiladoresFracciones, $adicionales);
            $this->redirectWith('flight-services/view/' . $serviceId, 'success', 'Servicio actualizado correctamente.');
        } catch (\Exception $e) {
            // Registrar error en log
            $logMessage = date('Y-m-d H:i:s') . " | UPDATE ERROR | ID: $serviceId | " . $e->getMessage() . " | File: " . $e->getFile() . " | Line: " . $e->getLine() . "\n";
            error_log($logMessage, 3, dirname(__DIR__) . '/../logs/flight_services.log');

            // Mostrar error detallado
            $errorMsg = 'Error al actualizar: ' . $e->getMessage();
            $this->redirectWith('flight-services/edit/' . $serviceId, 'error', $errorMsg);
        }
    }

    /** Eliminar */
    public function delete(string $id): void {
        $rol = Session::get('user_rol');
        if ($rol === 'Colaborador' || $rol === 'Visualizador' || $rol === 'Líder SVC') {
            $this->redirectWith('flight-services', 'error', 'No tiene permiso para eliminar registros.');
            return;
        }
        if ($this->model->delete((int)$id)) {
            $this->redirectWith('flight-services', 'success', 'Servicio eliminado correctamente.');
        } else {
            $this->redirectWith('flight-services', 'error', 'No se pudo eliminar el servicio.');
        }
    }

    /** Subir (o reemplazar) el PDF adjunto de un servicio de vuelo.
     *  No requiere permiso de edición del registro: solo Administrador
     *  y Líder SVC pueden gestionar este archivo. */
    public function uploadFile(string $id): void {
        $serviceId = (int)$id;
        if (!$this->puedeGestionarArchivo()) {
            $this->redirectWith('flight-services', 'error', 'No tiene permiso para gestionar el archivo adjunto.');
            return;
        }
        $service = $this->model->findById($serviceId);
        if (!$service) {
            $this->redirectWith('flight-services', 'error', 'Servicio no encontrado.');
            return;
        }

        $file = $_FILES['archivo_pdf'] ?? null;
        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
            $this->redirectWith('flight-services/view/' . $serviceId, 'error', 'Seleccione un archivo PDF.');
            return;
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $this->redirectWith('flight-services/view/' . $serviceId, 'error', 'Error al subir el archivo.');
            return;
        }
        if ($file['size'] > self::ARCHIVO_MAX_BYTES) {
            $this->redirectWith('flight-services/view/' . $serviceId, 'error', 'El archivo supera el tamaño máximo permitido (2 MB).');
            return;
        }
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $mime      = @finfo_file(finfo_open(FILEINFO_MIME_TYPE), $file['tmp_name']);
        if ($extension !== 'pdf' || $mime !== 'application/pdf') {
            $this->redirectWith('flight-services/view/' . $serviceId, 'error', 'Solo se permiten archivos PDF.');
            return;
        }

        if (!is_dir(FLIGHT_SERVICES_UPLOADS_PATH)) {
            mkdir(FLIGHT_SERVICES_UPLOADS_PATH, 0755, true);
        }

        $storedName = $serviceId . '_' . bin2hex(random_bytes(8)) . '.pdf';
        $destino    = FLIGHT_SERVICES_UPLOADS_PATH . '/' . $storedName;

        if (!move_uploaded_file($file['tmp_name'], $destino)) {
            $this->redirectWith('flight-services/view/' . $serviceId, 'error', 'No se pudo guardar el archivo.');
            return;
        }

        // Si ya había un archivo adjunto, se reemplaza: borrar el físico anterior.
        if (!empty($service['archivo_pdf'])) {
            $anterior = FLIGHT_SERVICES_UPLOADS_PATH . '/' . $service['archivo_pdf'];
            if (is_file($anterior)) @unlink($anterior);
        }

        $nombreOriginal = trim(preg_replace('/[\r\n]+/', ' ', basename($file['name'])));
        $this->model->setArchivo($serviceId, $storedName, $nombreOriginal !== '' ? $nombreOriginal : 'archivo.pdf');

        $this->redirectWith('flight-services/view/' . $serviceId, 'success', 'Archivo PDF subido correctamente.');
    }

    /** Guardar si el vuelo tuvo anfitrión y, de ser así, su fecha/hora de
     *  inicio y fin (se calcula el total de minutos). Mismo permiso que el
     *  archivo adjunto. */
    public function saveAnfitrion(string $id): void {
        $serviceId = (int)$id;
        $volver    = 'flight-services/view/' . $serviceId;
        if (!$this->puedeGestionarArchivo()) {
            $this->redirectWith('flight-services', 'error', 'No tiene permiso para registrar el anfitrión.');
            return;
        }
        $srv = $this->model->findFullById($serviceId);
        if (!$srv) {
            $this->redirectWith('flight-services', 'error', 'Servicio no encontrado.');
            return;
        }
        if (strtoupper(trim((string)($srv['airline_nombre'] ?? ''))) !== 'AVIANCA') {
            $this->redirectWith($volver, 'error', 'El anfitrión solo aplica para AVIANCA.');
            return;
        }

        $anfitrion = (string)$this->input('anfitrion', 'No') === 'Si';
        $inicio = $fin = null;
        $minutos = null;
        if ($anfitrion) {
            $fmt = 'Y-m-d\TH:i';
            $ini = DateTime::createFromFormat($fmt, trim((string)$this->input('anfitrion_inicio', '')));
            $end = DateTime::createFromFormat($fmt, trim((string)$this->input('anfitrion_fin', '')));
            if (!$ini || !$end) {
                $this->redirectWith($volver, 'error', 'Indique la fecha y hora de inicio y de fin del anfitrión.');
                return;
            }
            if ($end <= $ini) {
                $this->redirectWith($volver, 'error', 'La fecha fin del anfitrión debe ser posterior a la de inicio.');
                return;
            }
            $inicio  = $ini->format('Y-m-d H:i:s');
            $fin     = $end->format('Y-m-d H:i:s');
            $minutos = (int)round(($end->getTimestamp() - $ini->getTimestamp()) / 60);
        }

        $this->model->setAnfitrion($serviceId, $anfitrion, $inicio, $fin, $minutos);
        $this->redirectWith($volver, 'success', 'Anfitrión guardado correctamente.');
    }

    /** Guardar la firma dibujada (PNG en data URL) de un servicio de vuelo. */
    public function saveFirma(string $id): void {
        $serviceId = (int)$id;
        if (!$this->puedeFirmar()) {
            $this->json(['ok' => false, 'error' => 'No tiene permiso para firmar.'], 403);
        }
        // findFullById incluye airline_nombre (findById no lo trae)
        $service = $this->model->findFullById($serviceId);
        if (!$service) {
            $this->json(['ok' => false, 'error' => 'Servicio no encontrado.'], 404);
        }

        if (strtoupper(trim((string)($service['airline_nombre'] ?? ''))) !== 'SATENA') {
            $this->json(['ok' => false, 'error' => 'La firma solo aplica para SATENA.'], 422);
        }
        if (!empty($service['firma_path']) && !$this->puedeModificarFirma()) {
            $this->json(['ok' => false, 'error' => 'La firma ya fue subida; solo un administrador puede modificarla.'], 403);
        }
        $nombre = trim((string)($_POST['firma_nombre'] ?? ''));
        $cedula = trim((string)($_POST['firma_cedula'] ?? ''));
        if ($nombre === '' || $cedula === '') {
            $this->json(['ok' => false, 'error' => 'Debe indicar el nombre y la cédula de quien firma.'], 422);
        }
        if (mb_strlen($nombre) > 150 || !preg_match('/^[0-9A-Za-z.\-]{3,30}$/', $cedula)) {
            $this->json(['ok' => false, 'error' => 'Nombre o cédula inválidos.'], 422);
        }

        $data = (string)($_POST['firma'] ?? '');
        if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $data, $m)) {
            $this->json(['ok' => false, 'error' => 'Firma inválida.'], 422);
        }
        $png  = base64_decode($m[1], true);
        $info = ($png !== false && strlen($png) <= self::ARCHIVO_MAX_BYTES) ? @getimagesizefromstring($png) : false;
        if (!$info || $info[2] !== IMAGETYPE_PNG || $info[0] !== self::FIRMA_PNG_W || $info[1] !== self::FIRMA_PNG_H) {
            $this->json(['ok' => false, 'error' => 'La imagen de la firma no es válida.'], 422);
        }

        if (!is_dir(FLIGHT_SERVICES_UPLOADS_PATH)) {
            mkdir(FLIGHT_SERVICES_UPLOADS_PATH, 0755, true);
        }
        $stored = 'firma_' . $serviceId . '_' . bin2hex(random_bytes(6)) . '.png';
        if (file_put_contents(FLIGHT_SERVICES_UPLOADS_PATH . '/' . $stored, $png) === false) {
            $this->json(['ok' => false, 'error' => 'No se pudo guardar la firma.'], 500);
        }
        if (!empty($service['firma_path'])) {
            $anterior = FLIGHT_SERVICES_UPLOADS_PATH . '/' . basename($service['firma_path']);
            if (is_file($anterior)) @unlink($anterior);
        }
        $this->model->setFirma($serviceId, $stored, $nombre, $cedula);
        $this->json(['ok' => true]);
    }

    /** Mostrar la imagen de la firma. */
    public function firma(string $id): void {
        if (!$this->puedeFirmar()) {
            http_response_code(403);
            exit;
        }
        $service = $this->model->findById((int)$id);
        $ruta = ($service && !empty($service['firma_path']))
            ? FLIGHT_SERVICES_UPLOADS_PATH . '/' . basename($service['firma_path']) : '';
        if ($ruta === '' || !is_file($ruta)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: image/png');
        header('Content-Length: ' . filesize($ruta));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        readfile($ruta);
        exit;
    }

    /** Eliminar la firma de un servicio de vuelo. */
    public function deleteFirma(string $id): void {
        $serviceId = (int)$id;
        $volver    = 'flight-services/view/' . $serviceId;
        if (!$this->puedeModificarFirma()) {
            $this->redirectWith($volver, 'error', 'No tiene permiso para eliminar la firma.');
            return;
        }
        $service = $this->model->findById($serviceId);
        if (!$service) {
            $this->redirectWith('flight-services', 'error', 'Servicio no encontrado.');
            return;
        }
        if (!empty($service['firma_path'])) {
            $f = FLIGHT_SERVICES_UPLOADS_PATH . '/' . basename($service['firma_path']);
            if (is_file($f)) @unlink($f);
        }
        $this->model->setFirma($serviceId, null);
        $this->redirectWith($volver, 'success', 'Firma eliminada.');
    }

    /** Eliminar el PDF adjunto de un servicio de vuelo */
    public function deleteFile(string $id): void {
        $serviceId = (int)$id;
        if (!$this->puedeGestionarArchivo()) {
            $this->redirectWith('flight-services', 'error', 'No tiene permiso para gestionar el archivo adjunto.');
            return;
        }
        $service = $this->model->findById($serviceId);
        if (!$service) {
            $this->redirectWith('flight-services', 'error', 'Servicio no encontrado.');
            return;
        }

        if (!empty($service['archivo_pdf'])) {
            $ruta = FLIGHT_SERVICES_UPLOADS_PATH . '/' . $service['archivo_pdf'];
            if (is_file($ruta)) @unlink($ruta);
            $this->model->clearArchivo($serviceId);
        }

        $this->redirectWith('flight-services/view/' . $serviceId, 'success', 'Archivo PDF eliminado correctamente.');
    }

    /** Descargar/ver el PDF adjunto de un servicio de vuelo (cualquier
     *  usuario autenticado que pueda ver el registro puede descargarlo;
     *  el registro en sí no tiene restricción de visualización). */
    public function downloadFile(string $id): void {
        $service = $this->model->findById((int)$id);
        if (!$service || empty($service['archivo_pdf'])) {
            $this->redirectWith('flight-services', 'error', 'El servicio no tiene un archivo adjunto.');
            return;
        }

        $ruta = FLIGHT_SERVICES_UPLOADS_PATH . '/' . $service['archivo_pdf'];
        if (!is_file($ruta)) {
            $this->redirectWith('flight-services/view/' . $service['id'], 'error', 'El archivo adjunto ya no está disponible.');
            return;
        }

        $nombreDescarga = $service['archivo_pdf_original'] ?: 'archivo.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . str_replace('"', '', $nombreDescarga) . '"');
        header('Content-Length: ' . filesize($ruta));
        header('X-Content-Type-Options: nosniff');
        readfile($ruta);
        exit;
    }

    /**
     * Resuelve los campos `codigo_demora` (texto) y `codigo_demora_id`
     * a partir de lo enviado en el formulario, que ahora permite elegir
     * varios códigos a la vez:
     *  - Los códigos del catálogo seleccionados (`codigo_demora_ids`) se
     *    resuelven a su texto (`codigo`) y se unen con " - ".
     *  - Los textos históricos previos (`codigo_demora_textos_legacy`,
     *    ver flight_services/edit.php: registros antiguos sin asociar al
     *    catálogo, mostrados como opciones ya seleccionadas del select)
     *    se conservan tal cual y se añaden a la misma combinación.
     *  - `codigo_demora_id` (columna FK simple) solo puede referenciar UN
     *    registro del catálogo, así que se guarda únicamente cuando la
     *    selección final es exactamente un código de catálogo sin texto
     *    histórico; en cualquier otro caso (nada, o varios códigos) queda
     *    en NULL y el detalle completo vive en el texto `codigo_demora`.
     */
    private function applyCodigoDemora(array &$data): void {
        $ids    = $data['codigo_demora_ids'] ?? [];
        $legacy = $data['codigo_demora_textos_legacy'] ?? [];

        $codigosCatalogo = [];
        foreach ($ids as $id) {
            $registro = $this->codigoDemoraModel->findById($id);
            if ($registro) {
                $codigosCatalogo[$id] = $registro['codigo'];
            }
        }

        $codigosTexto = array_merge(array_values($codigosCatalogo), $legacy);

        $data['codigo_demora_id'] = (count($ids) === 1 && empty($legacy) && !empty($codigosCatalogo))
            ? array_key_first($codigosCatalogo)
            : null;
        $data['codigo_demora'] = !empty($codigosTexto) ? implode(' - ', $codigosTexto) : null;

        unset($data['codigo_demora_ids'], $data['codigo_demora_textos_legacy']);
    }

    /** Leer un campo POST que puede venir como valor único o arreglo, devolviendo enteros positivos únicos */
    private function collectIntArray(string $key): array {
        $raw = $_POST[$key] ?? [];
        if (!is_array($raw)) $raw = [$raw];
        return array_values(array_unique(array_filter(array_map('intval', $raw))));
    }

    /** Leer un campo POST que puede venir como valor único o arreglo, devolviendo textos sanitizados no vacíos */
    private function collectStringArray(string $key): array {
        $raw = $_POST[$key] ?? [];
        if (!is_array($raw)) $raw = [$raw];
        $clean = array_map(fn($v) => trim(htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8')), $raw);
        return array_values(array_filter($clean, fn($v) => $v !== ''));
    }

    /** Recolectar y sanitizar datos del formulario */
    private function collectFormData(): array {
        $airlineInput = $this->input('airline_id');
        $airlineId = ($airlineInput === 'otra') ? 'otra' : (int)$airlineInput;

        return [
            'anio'                   => (int)$this->input('anio'),
            'mes'                    => (int)$this->input('mes'),
            'quincena'               => (int)$this->input('quincena', 1),
            'dia'                    => (int)$this->input('dia'),
            'base'                   => $this->input('base', ''),
            'despacho'               => (int)$this->input('despacho', 0),
            'airline_id'             => $airlineId,
            'tipo_atencion'          => $this->input('tipo_atencion', ''),
            'vuelo_llegando'         => $this->input('vuelo_llegando', ''),
            'base_destino'           => $this->input('base_destino', ''),
            'matricula'              => $this->input('matricula', ''),
            'aircraft_type_id'       => (int)$this->input('aircraft_type_id'),
            'pax_saliendo'           => (int)$this->input('pax_saliendo', 0),
            'pax_cancelado'          => (int)$this->input('pax_cancelado', 0),
            'ajes_transportados'     => (int)$this->input('ajes_transportados', 0),
            'vuelo_saliendo'         => $this->input('vuelo_saliendo', ''),
            'hora_itinerada_llegada' => $this->inputRaw('hora_itinerada_llegada', ''),
            'demora_llegando'        => (int)$this->input('demora_llegando', 0),
            'hora_itinerada_salida'  => $this->inputRaw('hora_itinerada_salida', ''),
            'satena_hora_cierre_modulo' => $this->inputRaw('satena_hora_cierre_modulo', ''),
            'hora_real_llegada'      => $this->inputRaw('hora_real_llegada', ''),
            'tiempo_cumplimiento_custom' => (int)$this->input('tiempo_cumplimiento_custom', 0) ?: null,
            'hora_real_salida'       => $this->inputRaw('hora_real_salida', ''),
            'tiempo_transito'        => $this->inputRaw('tiempo_transito', ''),
            'cumple_tiempo'          => $this->inputRaw('cumple_tiempo', ''),
            // Campos de demora cuando NO cumple tiempo (selección múltiple de códigos)
            'codigo_demora_ids'            => $this->collectIntArray('codigo_demora_id'),
            'codigo_demora_textos_legacy'  => $this->collectStringArray('codigo_demora_texto_original'),
            'observacion_demora'     => $this->input('observacion_demora', ''),
            // GPU
            'hora_conexion_gpu'          => $this->inputRaw('hora_conexion_gpu', ''),
            'hora_desconexion_gpu'       => $this->inputRaw('hora_desconexion_gpu', ''),
            'tiempo_gpu'                 => $this->inputRaw('tiempo_gpu', ''),
            'fracciones_adc_gpu'         => (float)$this->input('fracciones_adc_gpu', 0),
            'fracciones_adicionales_gpu' => (float)$this->input('fracciones_adicionales_gpu', 0),
            'gpu_mas_24h'                => (int)$this->input('gpu_mas_24h', 0),
            // ACU
            'acu'                    => (int)$this->input('acu', 0),
            'hora_conexion_acu'      => $this->inputRaw('hora_conexion_acu', ''),
            'hora_desconexion_acu'   => $this->inputRaw('hora_desconexion_acu', ''),
            'tiempo_acu'             => $this->inputRaw('tiempo_acu', ''),
            'fracciones_hora_acu'    => (float)$this->input('fracciones_hora_acu', 0),
            'fracciones_15min_acu'   => (float)$this->input('fracciones_15min_acu', 0),
            // Ventiladores
            'ventiladores_activo'             => (int)$this->input('ventiladores_activo', 0),
            'hora_conexion_ventiladores'      => $this->inputRaw('hora_conexion_ventiladores', ''),
            'hora_desconexion_ventiladores'   => $this->inputRaw('hora_desconexion_ventiladores', ''),
            'tiempo_ventiladores'             => $this->inputRaw('tiempo_ventiladores', ''),
            'fracciones_hora_ventiladores'    => (float)$this->input('fracciones_hora_ventiladores', 0),
            'fracciones_15min_ventiladores'   => (float)$this->input('fracciones_15min_ventiladores', 0),
            // Equipos
            'sillas_ruedas'          => (int)$this->input('sillas_ruedas', 0),
            'ventiladores'           => (int)$this->input('ventiladores', 0),
            'rampa_escalera'         => (int)$this->input('rampa_escalera', 0),
            'equipajes_transportados'=> (int)$this->input('equipajes_transportados', 0),
            'remolque_aeronave'      => (int)$this->input('remolque_aeronave', 0),
            'remolque_equipajes'     => (int)$this->input('remolque_equipajes', 0),
            'potable'                => (int)$this->input('potable', 0),
            'drenaje'                => (int)$this->input('drenaje', 0),
            'air_starter'            => (int)$this->input('air_starter', 0),
            'pay_mower'              => (int)$this->input('pay_mower', 0),
            'aseo_aeronaves'         => (int)$this->input('aseo_aeronaves', 0),
            'equipos_carga_descargue'=> (int)$this->input('equipos_carga_descargue', 0),
            'atencion_pasajeros'     => (int)$this->input('atencion_pasajeros', 0),
            // Observaciones
            'equipo_gse_inoperativo' => implode(',', array_intersect(
                array_map('trim', (array)($_POST['equipo_gse_inoperativo'] ?? [])),
                ['ACU', 'TRA', 'CON', 'PAY', 'ASU', 'SVPFREE', 'PEP','GPU']
            )),
            'afecto_operacion'       => (int)$this->input('afecto_operacion', 0),
            'rpn'                    => $this->input('rpn', ''),
            'observaciones'          => $this->input('observaciones', ''),
            // Aerolínea personalizada (cuando se selecciona "Otra")
            'airline_custom_nombre'  => $this->input('airline_custom_nombre', ''),
            'aircraft_type_custom'   => $this->input('aircraft_type_custom', ''),
        ];
    }

    /** Validar datos del formulario */
    private function validateFormData(array $data, bool $requireCodigoDemora = false): array {
        $errors = [];

        if ($data['anio'] < 2000 || $data['anio'] > 2100) {
            $errors['anio'] = 'Ingrese un año válido.';
        }
        if ($data['mes'] < 1 || $data['mes'] > 12) {
            $errors['mes'] = 'Seleccione un mes.';
        }
        if ($data['dia'] < 1 || $data['dia'] > 31) {
            $errors['dia'] = 'Ingrese un día válido (1-31).';
        }
        if (!$this->baseModel->valueExists($data['base'])) {
            $errors['base'] = 'Seleccione una base válida.';
        }
        // Validar aerolínea (puede ser un ID numérico o 'otra')
        if (empty($data['airline_id']) || ($data['airline_id'] != 'otra' && $data['airline_id'] < 1)) {
            $errors['airline_id'] = 'Seleccione una aerolínea válida.';
        }
        // Si es "otra", validar que se haya ingresado el nombre
        if ($data['airline_id'] === 'otra' || $data['airline_id'] == 'otra') {
            if (empty($data['airline_custom_nombre'])) {
                $errors['airline_custom_nombre'] = 'Ingrese el nombre de la aerolínea.';
            }
            if (empty($data['aircraft_type_custom'])) {
                $errors['aircraft_type_custom'] = 'Ingrese el tipo de avión.';
            }
            if (empty($data['tiempo_cumplimiento_custom'])) {
                $errors['tiempo_cumplimiento_custom'] = 'Ingrese el tiempo de cumplimiento (en minutos).';
            }
        }
        if (!in_array($data['tipo_atencion'], FlightService::$tiposAtencion, true)) {
            $errors['tipo_atencion'] = 'Seleccione un tipo de atención.';
        }
        if (empty($data['vuelo_llegando'])) {
            $errors['vuelo_llegando'] = 'El número de vuelo llegando es obligatorio.';
        }
        if (!$this->baseDestinoModel->valueExists($data['base_destino'])) {
            $errors['base_destino'] = 'Seleccione una base destino válida.';
        }
        if (empty($data['matricula'])) {
            $errors['matricula'] = 'La matrícula es obligatoria.';
        }
        // Solo requerir aircraft_type_id si no es "otra"
        if ($data['airline_id'] !== 'otra' && $data['airline_id'] != 'otra' && empty($data['aircraft_type_id'])) {
            $errors['aircraft_type_id'] = 'Seleccione el tipo de avión.';
        }
        if (empty($data['vuelo_saliendo'])) {
            $errors['vuelo_saliendo'] = 'El número de vuelo saliendo es obligatorio.';
        }
        // El bloque de demora solo se muestra cuando NO cumple tiempo
        if ($requireCodigoDemora && (string)$data['cumple_tiempo'] === '0'
            && empty($data['codigo_demora_ids']) && empty($data['codigo_demora_textos_legacy'])) {
            $errors['codigo_demora_id'] = 'Seleccione al menos un código de demora.';
        }

        return $errors;
    }

    /** Definición de columnas del reporte, agrupadas y con su color de encabezado */
    private function exportColumnGroups(): array {
        return [
            [
                'title' => null,
                'color' => '#1B4F8A',
                'columns' => [
                    'id'           => '#',
                    'anio'         => 'Año',
                    'mes'          => 'Mes',
                    'dia'          => 'Día',
                    'quincena'     => 'Quincena',
                    'base'         => 'Base',
                    'base_destino' => 'Base Destino',
                ],
            ],
            [
                'title' => 'VUELO Y AERONAVE',
                'color' => '#1B4F8A',
                'columns' => [
                    'airline_nombre' => 'Aerolínea',
                    'tipo_atencion'  => 'Tipo de Atención',
                    'vuelo_llegando' => 'No. Vuelo Llegando',
                    'vuelo_saliendo' => 'No. Vuelo Saliendo',
                    'matricula'      => 'Matrícula',
                    'aircraft_tipo'  => 'Tipo Avión',
                ],
            ],
            [
                'title' => 'PASAJEROS Y CARGA',
                'color' => '#E8651A',
                'columns' => [
                    'pax_saliendo'             => 'PAX Saliendo',
                    'pax_cancelado'            => 'PAX Cancelado',
                    'ajes_transportados'       => 'AJES Transportados',
                ],
            ],
            [
                'title' => 'HORARIOS',
                'color' => '#1B4F8A',
                'columns' => [
                    'hora_itinerada_llegada'    => 'Hora Itinerada Llegada',
                    'hora_real_llegada'         => 'Hora Real Llegada',
                    'demora_llegando'           => 'Demora Llegando (min)',
                    'hora_itinerada_salida'     => 'Hora Itinerada Salida',
                    'hora_real_salida'          => 'Hora Real Salida',
                    'satena_hora_cierre_modulo' => 'Hora Cierre Módulo',
                    'tiempo_transito'           => 'Tiempo Tránsito (min)',
                    'cumple_tiempo'             => 'Cumple Tiempo',
                    'codigo_demora'             => 'Código Demora',
                    'observacion_demora'        => 'Observación Demora',
                ],
            ],
            [
                'title' => 'PLANTA ELÉCTRICA GPU',
                'color' => '#E8651A',
                'columns' => [
                    'hora_conexion_gpu'          => 'Hora Conexión GPU',
                    'hora_desconexion_gpu'       => 'Hora Desconexión GPU',
                    'tiempo_gpu'                 => 'Tiempo GPU (min)',
                    'fracciones_adc_gpu'         => 'Fracciones ADC GPU',
                    'gpu_fracciones_resumen'     => 'GPU Adicionales',
                    'total_fracciones_gpu'       => 'Total Fracciones',
                ],
            ],
            [
                'title' => 'AIRE ACONDICIONADO ACU',
                'color' => '#1B4F8A',
                'columns' => [
                    'acu'                    => 'ACU',
                    'hora_conexion_acu'      => 'Hora Conexión ACU',
                    'hora_desconexion_acu'   => 'Hora Desconexión ACU',
                    'tiempo_acu'             => 'Tiempo ACU (min)',
                    'fracciones_hora_acu'    => 'Fracciones Hora ACU',
                    'fracciones_15min_acu'   => 'Fracciones Fracción ACU',
                ],
            ],
            [
                'title' => 'VENTILADORES',
                'color' => '#27AE60',
                'columns' => [
                    'ventiladores_activo'           => 'Ventiladores Activo',
                    'hora_conexion_ventiladores'    => 'Hora Conexión Vent.',
                    'hora_desconexion_ventiladores' => 'Hora Desconexión Vent.',
                    'tiempo_ventiladores'           => 'Tiempo Vent. (min)',
                ],
            ],
            [
                'title' => 'EQUIPOS Y SERVICIOS',
                'color' => '#8E44AD',
                'columns' => [
                    'sillas_ruedas'            => 'Sillas de Ruedas',
                    'rampa_escalera'           => 'Rampa Escalera',
                    'remolque_aeronave'        => 'Remolque Aeronave',
                    'remolque_equipajes'       => 'Remolque Equipajes',
                    'potable'                  => 'Potable',
                    'drenaje'                  => 'Drenaje',
                    'air_starter'              => 'Arranque de Motores "Air Starter"',
                    'pay_mower'                => 'Pay Mower',
                    'aseo_aeronaves'           => 'Aseo a las Aeronaves',
                    'equipos_carga_descargue'  => 'Equipos Carga y Descargue de Mercancías',
                    'atencion_pasajeros'       => 'Atención a Pasajeros',
                ],
            ],
            [
                'title' => 'OBSERVACIONES',
                'color' => '#7F8C8D',
                'columns' => [
                    'equipo_gse_inoperativo' => 'Equipo GSE Inoperativo',
                    'afecto_operacion'       => 'Afectó Operación',
                    'rpn'                    => 'RPM',
                    'adicionales_resumen'    => 'Servicios Adicionales',
                    'observaciones'          => 'Observaciones',
                    'registrado_por'         => 'Registrado por',
                ],
            ],
            [
                'title' => 'FIRMA',
                'color' => '#34495E',
                'columns' => [
                    'firma'        => 'Firma',
                    'firma_nombre' => 'Nombre firmante',
                    'firma_cedula' => 'Cédula firmante',
                ],
            ],
        ];
    }

    /** Formatear el valor de una celda según la columna */
    private function exportFormatCell(string $key, array $service): string {
        $boolFields         = ['rampa_escalera'];
        $boolNullableFields  = ['acu', 'ventiladores_activo', 'afecto_operacion'];
        $timeFields          = [
            'hora_itinerada_llegada', 'hora_real_llegada', 'hora_itinerada_salida', 'hora_real_salida',
            'satena_hora_cierre_modulo', 'hora_conexion_gpu', 'hora_desconexion_gpu',
            'hora_conexion_acu', 'hora_desconexion_acu', 'hora_conexion_ventiladores', 'hora_desconexion_ventiladores',
        ];

        switch ($key) {
            case 'firma':
                return ''; // la imagen se dibuja aparte (ver downloadExcel)
            case 'mes':
                return FlightService::$meses[(int)$service['mes']] ?? (string)$service['mes'];
            case 'quincena':
                return $service['quincena'] == 1 ? '1ª Quincena' : '2ª Quincena';
            case 'cumple_tiempo':
                if ($service['cumple_tiempo'] === null) return '—';
                return $service['cumple_tiempo'] ? 'SI' : 'NO';
            case 'adicionales_resumen':
                if (empty($service['adicionales'])) return '—';
                return implode(', ', array_map(
                    fn($a) => $a['servicio'] . ' x' . $a['cantidad'],
                    $service['adicionales']
                ));
            case 'gpu_fracciones_resumen':
                if (empty($service['gpu_fracciones'])) return '—';
                return implode('; ', array_map(function ($gf) {
                    $txt = substr((string)$gf['hora_conexion'], 0, 5) . '-' . substr((string)$gf['hora_desconexion'], 0, 5)
                        . ' (' . ($gf['tiempo'] ?? '—') . 'min, ADC:' . ($gf['fracciones_adc'] ?? 0) . ')';
                    if (!empty($gf['observacion'])) $txt .= ' [' . $gf['observacion'] . ']';
                    return $txt;
                }, $service['gpu_fracciones']));
            case 'total_fracciones_gpu':
                // Suma de "Fracciones ADC GPU" (GPU principal) más las
                // fracciones de cada fila de "GPU Adicionales" (puede no
                // haber ninguna).
                $total = (float)($service['fracciones_adc_gpu'] ?? 0);
                foreach ($service['gpu_fracciones'] as $gf) {
                    $total += (float)($gf['fracciones_adc'] ?? 0);
                }
                return number_format($total, 2);
            case 'equipo_gse_inoperativo':
                $gse = $service['equipo_gse_inoperativo'] ?? null;
                return ($gse === null || $gse === '') ? '—' : $gse;
            case 'codigo_demora':
                // Solo el código (sin la descripción del catálogo); si el
                // servicio no tiene código de demora asignado, se indica
                // explícitamente en vez de dejar la celda genérica "—".
                $codigo = $service['codigo_demora'] ?? null;
                return ($codigo === null || $codigo === '') ? 'Sin código' : (string)$codigo;
        }

        if (in_array($key, $boolFields, true)) {
            return $service[$key] ? 'SI' : 'NO';
        }
        if (in_array($key, $boolNullableFields, true)) {
            return $service[$key] === null ? '—' : ($service[$key] ? 'SI' : 'NO');
        }
        if (in_array($key, $timeFields, true)) {
            $val = $service[$key];
            return ($val === null || $val === '') ? '—' : substr($val, 0, 5);
        }

        $val = $service[$key] ?? null;
        return ($val === null || $val === '') ? '—' : (string)$val;
    }

    /** Convertir un índice de columna (1-based) a su letra de Excel (1=A, 27=AA, ...) */
    private function excelColLetter(int $n): string {
        $letter = '';
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letter = chr(65 + $rem) . $letter;
            $n = intdiv($n - 1, 26);
        }
        return $letter;
    }

    /** Escapar texto para contenido XML (XLSX) */
    private function xmlText(?string $text): string {
        return htmlspecialchars((string)$text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * Índices de estilo (cellXfs) definidos en el styles.xml generado por buildXlsxStylesXml().
     * Deben mantenerse sincronizados con el orden de <cellXfs> allí.
     */
    private const XLSX_STYLE_TITLE          = 1;
    private const XLSX_STYLE_SUBTITLE       = 2;
    private const XLSX_STYLE_GROUP_BLUE     = 3;
    private const XLSX_STYLE_GROUP_ORANGE   = 4;
    private const XLSX_STYLE_GROUP_GREEN    = 5;
    private const XLSX_STYLE_GROUP_PURPLE   = 6;
    private const XLSX_STYLE_GROUP_GRAY     = 7;
    private const XLSX_STYLE_GROUP_NEUTRAL  = 8;
    private const XLSX_STYLE_COL_HEADER     = 9;
    private const XLSX_STYLE_DATA_EVEN      = 10;
    private const XLSX_STYLE_DATA_ODD       = 11;
    private const XLSX_STYLE_DATA_HIGHLIGHT = 12;

    private function xlsxGroupStyle(string $color): int {
        return match ($color) {
            '#1B4F8A' => self::XLSX_STYLE_GROUP_BLUE,
            '#E8651A' => self::XLSX_STYLE_GROUP_ORANGE,
            '#27AE60' => self::XLSX_STYLE_GROUP_GREEN,
            '#8E44AD' => self::XLSX_STYLE_GROUP_PURPLE,
            '#7F8C8D' => self::XLSX_STYLE_GROUP_GRAY,
            default   => self::XLSX_STYLE_GROUP_NEUTRAL,
        };
    }

    /** styles.xml: fuentes, rellenos, bordes y los cellXfs referenciados arriba */
    private function buildXlsxStylesXml(): string {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<fonts count="6">
<font><sz val="11"/><color rgb="FF000000"/><name val="Calibri"/></font>
<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
<font><b/><sz val="21"/><color rgb="FF1B4F8A"/><name val="Calibri"/></font>
<font><b/><sz val="14"/><color rgb="FF555555"/><name val="Calibri"/></font>
<font><b/><sz val="11"/><color rgb="FF1B4F8A"/><name val="Calibri"/></font>
<font><b/><sz val="11"/><color rgb="FF000000"/><name val="Calibri"/></font>
</fonts>
<fills count="11">
<fill><patternFill patternType="none"/></fill>
<fill><patternFill patternType="gray125"/></fill>
<fill><patternFill patternType="solid"><fgColor rgb="FFFFFFFF"/><bgColor indexed="64"/></patternFill></fill>
<fill><patternFill patternType="solid"><fgColor rgb="FF1B4F8A"/><bgColor indexed="64"/></patternFill></fill>
<fill><patternFill patternType="solid"><fgColor rgb="FFE8651A"/><bgColor indexed="64"/></patternFill></fill>
<fill><patternFill patternType="solid"><fgColor rgb="FF27AE60"/><bgColor indexed="64"/></patternFill></fill>
<fill><patternFill patternType="solid"><fgColor rgb="FF8E44AD"/><bgColor indexed="64"/></patternFill></fill>
<fill><patternFill patternType="solid"><fgColor rgb="FF7F8C8D"/><bgColor indexed="64"/></patternFill></fill>
<fill><patternFill patternType="solid"><fgColor rgb="FFEAF1F8"/><bgColor indexed="64"/></patternFill></fill>
<fill><patternFill patternType="solid"><fgColor rgb="FFF4F8FC"/><bgColor indexed="64"/></patternFill></fill>
<fill><patternFill patternType="solid"><fgColor rgb="FFC8F0D8"/><bgColor indexed="64"/></patternFill></fill>
</fills>
<borders count="3">
<border><left/><right/><top/><bottom/><diagonal/></border>
<border><left style="thin"><color rgb="FFB9CBDF"/></left><right style="thin"><color rgb="FFB9CBDF"/></right><top style="thin"><color rgb="FFB9CBDF"/></top><bottom style="thin"><color rgb="FFB9CBDF"/></bottom></border>
<border><left style="thin"><color rgb="FFDCE4EC"/></left><right style="thin"><color rgb="FFDCE4EC"/></right><top style="thin"><color rgb="FFDCE4EC"/></top><bottom style="thin"><color rgb="FFDCE4EC"/></bottom></border>
</borders>
<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
<cellXfs count="13">
<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
<xf numFmtId="0" fontId="3" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
<xf numFmtId="0" fontId="1" fillId="3" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
<xf numFmtId="0" fontId="1" fillId="4" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
<xf numFmtId="0" fontId="1" fillId="5" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
<xf numFmtId="0" fontId="1" fillId="6" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
<xf numFmtId="0" fontId="1" fillId="7" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
<xf numFmtId="0" fontId="0" fillId="8" borderId="0" xfId="0" applyFill="1"/>
<xf numFmtId="0" fontId="4" fillId="8" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
<xf numFmtId="0" fontId="0" fillId="2" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>
<xf numFmtId="0" fontId="0" fillId="9" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>
<xf numFmtId="0" fontId="5" fillId="10" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>
</cellXfs>
<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
</styleSheet>
XML;
    }

    /** Niveles de agrupación de la hoja "Resumen", en orden (el más externo
     *  primero). Cada servicio termina agrupado por esta ruta completa:
     *  Base → Mes → Aerolínea → Quincena → Tipo Avión → Tipo de Atención. */
    private function resumenNivelesAgrupacion(): array {
        return [
            ['campo' => 'base', 'etiqueta' => 'Base'],
            ['campo' => 'mes', 'etiqueta' => 'Mes', 'orden' => 'numerico',
                'formato' => fn($v) => FlightService::$meses[(int)$v] ?? (string)$v],
            ['campo' => 'dia', 'etiqueta' => 'Día', 'orden' => 'numerico'],
            ['campo' => 'airline_nombre', 'etiqueta' => 'Aerolínea'],
            ['campo' => 'quincena', 'etiqueta' => 'Quincena', 'orden' => 'numerico',
                'formato' => fn($v) => (int)$v === 1 ? '1ª Quincena' : '2ª Quincena'],
            ['campo' => 'aircraft_tipo', 'etiqueta' => 'Tipo Avión'],
            ['campo' => 'tipo_atencion', 'etiqueta' => 'Tipo de Atención', 'orden' => 'tipo_atencion'],
        ];
    }

    /** Columnas numéricas (clave interna => encabezado) de la hoja "Resumen". */
    private function resumenColumnasMetricas(): array {
        return [
            'pax_transitos'           => 'PAX Tránsitos',
            'pax_cancelados'          => 'PAX Cancelados',
            'fracciones_gpu'          => 'Fracciones GPU',
            'despacho'                => 'Despacho',
            'acu'                     => 'ACU',
            'acu_hora'                => 'ACU Hora',
            'acu_15min'               => 'ACU 15 min',
            'ventilador'              => 'Ventilador',
            'sillas_ruedas'           => 'Sillas de Ruedas',
            'rampa_escalera'          => 'Rampa Escalera',
            'remolque_aeronave'       => 'Remolque Aeronave',
            'remolque_equipajes'      => 'Remolque Equipajes',
            'potable'                 => 'Potable',
            'drenaje'                 => 'Drenaje',
            'air_starter'             => 'Arranque de Motores "Air Starter"',
            'pay_mower'               => 'Pay Mower',
            'aseo_aeronaves'          => 'Aseo a las Aeronaves',
            'equipos_carga_descargue' => 'Equipos Carga y Descargue de Mercancías',
            'atencion_pasajeros'      => 'Atención a Pasajeros',
            'adic_traslado_carga'     => 'Traslado de carga',
            'adic_arrancador_asu'     => 'Arrancador ASU',
            'adic_hora_hombre'        => 'Hora hombre',
            'adic_pernocta'           => 'Pernocta',
            'adic_conveyor'           => 'Cinta transportadora / Conveyor',
            'adic_escalera'           => 'Escalera',
            'adic_drenado'            => 'Drenado',
            'adic_remolque'           => 'Remolque',
        ];
    }

    /** Mapa "nombre del servicio adicional" => clave interna de la columna
     *  del Resumen (ver resumenColumnasMetricas()). */
    private function resumenAdicionalKeyMap(): array {
        return [
            'Traslado de carga'                    => 'adic_traslado_carga',
            'Arrancador ASU'                        => 'adic_arrancador_asu',
            'Hora hombre'                            => 'adic_hora_hombre',
            'Pernocta'                                => 'adic_pernocta',
            'Cinta transportadora / Conveyor'        => 'adic_conveyor',
            'Escalera'                                => 'adic_escalera',
            'Drenado'                                 => 'adic_drenado',
            'Remolque'                                 => 'adic_remolque',
        ];
    }

    /** Suma las métricas de la hoja "Resumen" para un conjunto de servicios
     *  (una fila hoja, o los servicios detrás de una fila de subtotal).
     *  Incluye, con su valor tal cual (no solo si se usó o no), cada ítem
     *  de la sección "Equipos y Servicios" del formulario. */
    private function resumenAgregarMetricas(array $rows): array {
        $agg = array_fill_keys(array_keys($this->resumenColumnasMetricas()), 0);
        foreach ($rows as $s) {
            $agg['pax_transitos']           += (int)($s['pax_saliendo'] ?? 0);
            $agg['pax_cancelados']          += (int)($s['pax_cancelado'] ?? 0);
            // Igual que "Fracciones ADC GPU" en el detalle del servicio: la
            // fracción del GPU principal más la de cada fila de "GPU
            // Adicionales" (ver total_fracciones_gpu en exportFormatCell()).
            $fraccionesGpu = (float)($s['fracciones_adc_gpu'] ?? 0);
            foreach ((array)($s['gpu_fracciones'] ?? []) as $gf) {
                $fraccionesGpu += (float)($gf['fracciones_adc'] ?? 0);
            }
            $agg['fracciones_gpu']          += $fraccionesGpu;
            $agg['despacho']                += (int)($s['despacho'] ?? 0);
            $agg['acu']                     += (int)($s['acu'] ?? 0);
            $agg['acu_hora']                += (float)($s['fracciones_hora_acu'] ?? 0);
            $agg['acu_15min']               += (float)($s['fracciones_15min_acu'] ?? 0);
            $agg['ventilador']              += (int)($s['ventiladores_activo'] ?? 0);
            $agg['sillas_ruedas']           += (int)($s['sillas_ruedas'] ?? 0);
            $agg['rampa_escalera']          += (int)($s['rampa_escalera'] ?? 0) === 1 ? 1 : 0;
            $agg['remolque_aeronave']       += (int)($s['remolque_aeronave'] ?? 0);
            $agg['remolque_equipajes']      += (int)($s['remolque_equipajes'] ?? 0);
            $agg['potable']                 += (int)($s['potable'] ?? 0);
            $agg['drenaje']                 += (int)($s['drenaje'] ?? 0);
            $agg['air_starter']             += (int)($s['air_starter'] ?? 0);
            $agg['pay_mower']               += (int)($s['pay_mower'] ?? 0);
            $agg['aseo_aeronaves']          += (int)($s['aseo_aeronaves'] ?? 0);
            $agg['equipos_carga_descargue'] += (int)($s['equipos_carga_descargue'] ?? 0);
            $agg['atencion_pasajeros']      += (int)($s['atencion_pasajeros'] ?? 0);

            $adicionalKeyMap = $this->resumenAdicionalKeyMap();
            foreach ((array)($s['adicionales'] ?? []) as $adicional) {
                $key = $adicionalKeyMap[$adicional['servicio'] ?? ''] ?? null;
                if ($key !== null) {
                    $agg[$key] += (int)($adicional['cantidad'] ?? 0);
                }
            }
        }
        return $agg;
    }

    /** Construye la hoja "Resumen": tabla plana, un renglón por servicio
     *  (sin agrupar ni colapsar), ordenada por Base para que se lea de
     *  corrido. Tiene flecha de filtro en Base, Mes, Aerolínea, Quincena,
     *  Tipo Avión y Tipo de Atención (columnas A-F); las columnas de
     *  métricas no llevan filtro. Al terminar cada Base se agrega una fila
     *  "TOTAL <base>" visible (sin colapsar), y al final un TOTAL GENERAL
     *  fuera del rango de filtro. */
    private function buildResumenSheetXml(array $services, string $subtitulo): array {
        $mergeCells = [];
        $sheetXml   = '';
        $rowNum     = 1;
        $maxCol     = 1;

        $addRow = function (array $values, int $style, ?int $mergeSpan = null) use (&$rowNum, &$sheetXml, &$mergeCells, &$maxCol) {
            $sheetXml .= '<row r="' . $rowNum . '">';
            $col = 1;
            foreach ($values as $val) {
                $ref = $this->excelColLetter($col) . $rowNum;
                $sheetXml .= '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">' . $this->xmlText((string)$val) . '</t></is></c>';
                $col++;
            }
            $sheetXml .= '</row>';
            $maxCol = max($maxCol, $col - 1);
            if ($mergeSpan && $mergeSpan > 1) {
                $mergeCells[] = $this->excelColLetter(1) . $rowNum . ':' . $this->excelColLetter($mergeSpan) . $rowNum;
            }
            $rowNum++;
        };

        $niveles   = $this->resumenNivelesAgrupacion();
        $etiquetas = array_column($niveles, 'etiqueta');
        $metricas  = $this->resumenColumnasMetricas();
        $totalCols = count($niveles) + count($metricas);

        // ── Filas 1-2: título / subtítulo ──
        $addRow(array_merge(['RESUMEN DE SERVICIOS PRESTADOS'], array_fill(0, $totalCols - 1, '')), self::XLSX_STYLE_TITLE, $totalCols);
        $addRow(array_merge([$subtitulo], array_fill(0, $totalCols - 1, '')), self::XLSX_STYLE_SUBTITLE, $totalCols);
        $rowNum++; // fila en blanco

        // ── Encabezado ──
        $headerRow = $rowNum;
        $addRow(array_merge($etiquetas, array_values($metricas)), self::XLSX_STYLE_COL_HEADER);

        // Columna de cada métrica, para armar fórmulas SUBTOTAL sobre ella.
        $labelCols  = count($niveles);
        $metricCols = [];
        foreach (array_keys($metricas) as $j => $k) {
            $metricCols[$k] = $this->excelColLetter($labelCols + 1 + $j);
        }

        // Fila de datos: las columnas de etiqueta van como texto y las de
        // métricas como celdas numéricas reales (no texto), para que las
        // fórmulas SUBTOTAL() de las filas de total puedan sumarlas — un
        // SUBTOTAL/SUM ignora las celdas de texto.
        $addDataRow = function (array $labelValues, array $metricValues, int $style) use (&$rowNum, &$sheetXml, &$maxCol, $metricCols) {
            $sheetXml .= '<row r="' . $rowNum . '">';
            $col = 1;
            foreach ($labelValues as $val) {
                $ref = $this->excelColLetter($col) . $rowNum;
                $sheetXml .= '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">' . $this->xmlText((string)$val) . '</t></is></c>';
                $col++;
            }
            foreach ($metricCols as $key => $letter) {
                $ref = $this->excelColLetter($col) . $rowNum;
                $sheetXml .= '<c r="' . $ref . '" s="' . $style . '"><v>' . (float)($metricValues[$key] ?? 0) . '</v></c>';
                $col++;
            }
            $sheetXml .= '</row>';
            $maxCol = max($maxCol, $col - 1);
            $rowNum++;
        };

        // Fila de totales con fórmulas SUBTOTAL (código 109 = SUMA,
        // ignorando tanto las filas ocultas por el autofiltro como los
        // resultados de otros SUBTOTAL anidados dentro del rango). Así,
        // al filtrar en Excel por Base, Mes, Día, Aerolínea, Quincena,
        // Tipo Avión o Tipo de Atención, el total se recalcula solo con
        // lo que quede visible. Se guarda además el valor ya calculado
        // en PHP (sin filtros) como caché por si algún visor no recalcula
        // fórmulas al abrir el archivo.
        $addTotalRow = function (array $labelValues, int $startRow, int $endRow, array $cached, int $style) use (&$rowNum, &$sheetXml, &$maxCol, $metricCols) {
            $sheetXml .= '<row r="' . $rowNum . '">';
            $col = 1;
            foreach ($labelValues as $val) {
                $ref = $this->excelColLetter($col) . $rowNum;
                $sheetXml .= '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">' . $this->xmlText((string)$val) . '</t></is></c>';
                $col++;
            }
            foreach ($metricCols as $key => $letter) {
                $ref     = $this->excelColLetter($col) . $rowNum;
                $formula = 'SUBTOTAL(109,' . $letter . $startRow . ':' . $letter . $endRow . ')';
                $sheetXml .= '<c r="' . $ref . '" s="' . $style . '"><f>' . $this->xmlText($formula) . '</f><v>' . (float)($cached[$key] ?? 0) . '</v></c>';
                $col++;
            }
            $sheetXml .= '</row>';
            $maxCol = max($maxCol, $col - 1);
            $rowNum++;
        };

        // ── Datos: un renglón por servicio, ordenado por Base y fecha ──
        $ordenados = $services;
        usort($ordenados, function ($a, $b) {
            return [(string)($a['base'] ?? ''), (int)$a['anio'], (int)$a['mes'], (int)$a['dia']]
                <=> [(string)($b['base'] ?? ''), (int)$b['anio'], (int)$b['mes'], (int)$b['dia']];
        });

        $totalGeneral = array_fill_keys(array_keys($metricas), 0);
        $baseActual   = null;
        $baseStartRow = null;
        $totalBase    = array_fill_keys(array_keys($metricas), 0);

        $emitirTotalBase = function () use ($addTotalRow, &$baseActual, &$baseStartRow, &$rowNum, &$totalBase, $niveles) {
            if ($baseActual === null) return;
            $filaSub = array_fill(0, count($niveles), '');
            $filaSub[0] = $baseActual;
            $filaSub[1] = 'TOTAL ' . $baseActual;
            $addTotalRow($filaSub, $baseStartRow, $rowNum - 1, $totalBase, self::XLSX_STYLE_DATA_HIGHLIGHT);
        };

        foreach ($ordenados as $i => $s) {
            $baseServicio = $s['base'] ?: '(Sin especificar)';
            if ($baseActual !== null && $baseServicio !== $baseActual) {
                $emitirTotalBase();
                $totalBase = array_fill_keys(array_keys($metricas), 0);
            }
            if ($baseServicio !== $baseActual) {
                $baseStartRow = $rowNum;
            }
            $baseActual = $baseServicio;

            $fila = [];
            foreach ($niveles as $nivel) {
                $val = $s[$nivel['campo']] ?? null;
                $val = ($val === null || $val === '') ? '(Sin especificar)' : $val;
                $fila[] = isset($nivel['formato']) ? ($nivel['formato'])($val) : (string)$val;
            }
            $agg = $this->resumenAgregarMetricas([$s]);
            foreach ($agg as $k => $v) {
                $totalGeneral[$k] += $v;
                $totalBase[$k]    += $v;
            }
            $style = $i % 2 === 0 ? self::XLSX_STYLE_DATA_EVEN : self::XLSX_STYLE_DATA_ODD;
            $addDataRow($fila, $agg, $style);
        }
        $emitirTotalBase();
        $lastDataRow = $rowNum - 1;

        // ── Total general (fuera del rango de filtro, siempre visible) ──
        // El rango cubre desde la primera fila de datos hasta la última
        // (incluyendo las filas "TOTAL <base>"): SUBTOTAL ignora esas
        // filas anidadas automáticamente, así que no se duplica nada.
        $filaTotalGeneral = array_fill(0, count($niveles), '');
        $filaTotalGeneral[0] = 'TOTAL GENERAL';
        $addTotalRow($filaTotalGeneral, $headerRow + 1, $lastDataRow, $totalGeneral, self::XLSX_STYLE_DATA_HIGHLIGHT);

        return [
            'xml'         => $sheetXml,
            'maxCol'      => $maxCol,
            'lastRow'     => $rowNum - 1,
            'mergeCells'  => $mergeCells,
            'headerRow'   => $headerRow,
            'lastDataRow' => $lastDataRow,
            'labelCols'   => count($niveles),
        ];
    }

    /** Exportación de Facturación: hoja "Servicios de Vuelo" (igual a la de
     *  /flight-services/export) con los servicios ya filtrados, y hoja
     *  "Resumen" con los conceptos facturables ($resumen = salida de
     *  Facturacion::resumir). $filtros: fecha_inicio, fecha_fin, bases,
     *  aerolineas, tipos_avion. */
    public function downloadFacturacionExcel(array $services, array $filtros, array $resumen): void {
        $ids = array_column($services, 'id');
        $partes = [];
        if (!empty($filtros['bases']))       $partes[] = 'Base ' . implode(', ', $filtros['bases']);
        if (!empty($filtros['aerolineas']))  $partes[] = implode(', ', $filtros['aerolineas']);
        if (!empty($filtros['tipos_avion'])) $partes[] = 'Avión ' . implode(', ', $filtros['tipos_avion']);
        $this->downloadExcel(
            $services,
            $this->model->getAdicionalesForIds($ids),
            $this->model->getGpuFraccionesForIds($ids),
            (string)($filtros['fecha_inicio'] ?? ''),
            (string)($filtros['fecha_fin'] ?? ''),
            '',
            implode(' — ', $partes),
            $resumen,
            'facturacion_'
        );
    }

    /** Hoja "Resumen" de Facturación: Aerolínea, Sección, Concepto, Cantidad
     *  y Vuelos de la sección (cantidades como números reales). Misma forma
     *  que buildResumenSheetXml para que downloadExcel la use igual. */
    private function buildFacturacionResumenSheet(array $resumen, string $subtitulo): array {
        $headers    = ['Aerolínea', 'Sección', 'Concepto', 'Cantidad'];
        $totalCols  = count($headers);
        $mergeCells = ['A1:' . $this->excelColLetter($totalCols) . '1', 'A2:' . $this->excelColLetter($totalCols) . '2'];
        $text = fn(int $r, int $c, string $v, int $style) =>
            '<c r="' . $this->excelColLetter($c) . $r . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">' . $this->xmlText($v) . '</t></is></c>';

        $xml  = '<row r="1" ht="28" customHeight="1">' . $text(1, 1, 'RESUMEN DE FACTURACIÓN', self::XLSX_STYLE_TITLE) . '</row>';
        $xml .= '<row r="2" ht="22" customHeight="1">' . $text(2, 1, $subtitulo, self::XLSX_STYLE_SUBTITLE) . '</row>';

        $headerRow = 4;

        // Título a la derecha de la tabla (fuera de los encabezados): una línea
        // por aerolínea con su cantidad de vuelos, en las columnas G:J.
        $lateral = [];
        foreach ($resumen['airlines'] ?? [] as $k => $a) {
            $fila = $headerRow + $k;
            $lateral[$fila] = $text($fila, 7, 'Cantidad de vuelos de ' . $a['nombre'] . ': ' . (int)$a['vuelos'], self::XLSX_STYLE_DATA_HIGHLIGHT);
            $mergeCells[] = 'G' . $fila . ':J' . $fila;
        }

        $xml .= '<row r="' . $headerRow . '" ht="30" customHeight="1">';
        foreach ($headers as $i => $h) $xml .= $text($headerRow, $i + 1, $h, self::XLSX_STYLE_COL_HEADER);
        $xml .= ($lateral[$headerRow] ?? '') . '</row>';

        $rowNum = $headerRow + 1;
        $n = 0;
        foreach ($resumen['airlines'] ?? [] as $a) {
            foreach ($a['secciones'] as $sec) {
                foreach ($sec['conceptos'] as $ci => $c) {
                    $style = $n++ % 2 === 0 ? self::XLSX_STYLE_DATA_EVEN : self::XLSX_STYLE_DATA_ODD;
                    $xml .= '<row r="' . $rowNum . '">'
                        . $text($rowNum, 1, (string)$a['nombre'], $style)
                        . $text($rowNum, 2, (string)$sec['titulo'], $style)
                        . $text($rowNum, 3, (string)$c['concepto'], $style)
                        . '<c r="D' . $rowNum . '" s="' . $style . '"><v>' . (float)$c['cantidad'] . '</v></c>'
                        . ($lateral[$rowNum] ?? '')
                        . '</row>';
                    $rowNum++;
                }
            }
            // Anfitrión: total de vuelos y tiempo (horas y minutos) de la aerolínea.
            $minAnf = (int)($a['anfitrion_minutos'] ?? 0);
            foreach ([
                'Total vuelos con anfitrión'   => (int)($a['anfitrion_vuelos'] ?? 0),
                'Total horas anfitrión'        => intdiv($minAnf, 60),
                'Total minutos anfitrión'      => $minAnf % 60,
            ] as $concepto => $cantidad) {
                $style = $n++ % 2 === 0 ? self::XLSX_STYLE_DATA_EVEN : self::XLSX_STYLE_DATA_ODD;
                $xml .= '<row r="' . $rowNum . '">'
                    . $text($rowNum, 1, (string)$a['nombre'], $style)
                    . $text($rowNum, 2, 'Anfitrión', $style)
                    . $text($rowNum, 3, $concepto, $style)
                    . '<c r="D' . $rowNum . '" s="' . $style . '"><v>' . $cantidad . '</v></c>'
                    . ($lateral[$rowNum] ?? '')
                    . '</row>';
                $rowNum++;
            }
        }

        return [
            'xml'         => $xml,
            'maxCol'      => $totalCols,
            'lastRow'     => max($rowNum - 1, $headerRow),
            'mergeCells'  => $mergeCells,
            'headerRow'   => $headerRow,
            'lastDataRow' => max($rowNum - 1, $headerRow),
            'labelCols'   => 3,
        ];
    }

    /** Generar y enviar el reporte de servicios de vuelo como un archivo .xlsx real */
    private function downloadExcel(array $services, array $adicionalesPorServicio, array $gpuFraccionesPorServicio, string $filtroInicio = '', string $filtroFin = '', string $filtroBase = '', string $filtroAerolinea = '', ?array $resumenFacturacion = null, string $filenamePrefix = 'servicios_vuelo_'): void {
        foreach ($services as &$s) {
            $s['adicionales']     = $adicionalesPorServicio[$s['id']] ?? [];
            $s['gpu_fracciones']  = $gpuFraccionesPorServicio[$s['id']] ?? [];
        }
        unset($s);

        $columnGroups = $this->exportColumnGroups();
        $totalCols    = array_sum(array_map(fn($g) => count($g['columns']), $columnGroups));

        $subtitulo = 'Todas las bases';
        if ($filtroBase !== '') $subtitulo = 'Base ' . $filtroBase;
        if ($filtroAerolinea !== '') $subtitulo .= ' — ' . $filtroAerolinea;
        // Mostrar rango de fechas si fue provisto, si no mostrar la fecha única (compatibilidad)
        if ($filtroInicio !== '' || $filtroFin !== '') {
            $inicioText = $filtroInicio !== '' ? date('d/m/Y', strtotime($filtroInicio)) : '';
            $finText = $filtroFin !== '' ? date('d/m/Y', strtotime($filtroFin)) : '';
            if ($inicioText && $finText) $subtitulo .= ' — ' . $inicioText . ' a ' . $finText;
            elseif ($inicioText) $subtitulo .= ' — Desde ' . $inicioText;
            elseif ($finText) $subtitulo .= ' — Hasta ' . $finText;
        }

        // Desde Facturación la hoja "Resumen" es la de conceptos facturables
        // (la misma que se ve en pantalla) en vez del resumen operativo.
        $resumen = $resumenFacturacion !== null
            ? $this->buildFacturacionResumenSheet($resumenFacturacion, $subtitulo)
            : $this->buildResumenSheetXml($services, $subtitulo);

        $lastCol   = $this->excelColLetter($totalCols);
        $dataStart = 5; // fila donde inician los datos (tras logo/título/subtítulo/grupos/encabezados)

        // ── Columnas: anchos dinámicos según el largo de cada etiqueta ──
        $colsXml = '';
        $flatLabels = [];
        foreach ($columnGroups as $group) {
            foreach ($group['columns'] as $label) $flatLabels[] = $label;
        }
        foreach ($flatLabels as $i => $label) {
            $width = max(10, min(30, (int)round(mb_strlen($label) * 1.15) + 3));
            if ($label === 'Firma') $width = 22;
            if ($label === 'Nombre firmante') $width = 28;
            if ($label === 'Cédula firmante') $width = 18;
            $colsXml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $width . '" customWidth="1"/>';
        }

        // ── Filas 1-2: logo (celda combinada) + título/subtítulo ──
        $mergeCells = ['A1:C2', 'D1:' . $lastCol . '1', 'D2:' . $lastCol . '2'];
        $sheetXml  = '<row r="1" ht="40" customHeight="1">';
        $sheetXml .= '<c r="A1" s="0"/>';
        $sheetXml .= '<c r="D1" t="inlineStr" s="' . self::XLSX_STYLE_TITLE . '"><is><t xml:space="preserve">' . $this->xmlText('INFORME OPERACIONAL Y SERVICIOS PRESTADOS') . '</t></is></c>';
        $sheetXml .= '</row>';
        $sheetXml .= '<row r="2" ht="24" customHeight="1">';
        $sheetXml .= '<c r="D2" t="inlineStr" s="' . self::XLSX_STYLE_SUBTITLE . '"><is><t xml:space="preserve">' . $this->xmlText($subtitulo) . '</t></is></c>';
        $sheetXml .= '</row>';

        // ── Fila 3: encabezados de grupo ──
        $sheetXml .= '<row r="3" ht="20" customHeight="1">';
        $col = 1;
        foreach ($columnGroups as $group) {
            $span = count($group['columns']);
            $ref  = $this->excelColLetter($col) . '3';
            $style = $this->xlsxGroupStyle($group['color'] ?? '');
            if ($group['title'] !== null) {
                $sheetXml .= '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">' . $this->xmlText($group['title']) . '</t></is></c>';
            } else {
                $sheetXml .= '<c r="' . $ref . '" s="' . $style . '"/>';
            }
            if ($span > 1) {
                $mergeCells[] = $ref . ':' . $this->excelColLetter($col + $span - 1) . '3';
            }
            $col += $span;
        }
        $sheetXml .= '</row>';

        // ── Fila 4: encabezados de columna ──
        $sheetXml .= '<row r="4" ht="42" customHeight="1">';
        $col = 1;
        foreach ($flatLabels as $label) {
            $ref = $this->excelColLetter($col) . '4';
            $sheetXml .= '<c r="' . $ref . '" t="inlineStr" s="' . self::XLSX_STYLE_COL_HEADER . '"><is><t xml:space="preserve">' . $this->xmlText($label) . '</t></is></c>';
            $col++;
        }
        $sheetXml .= '</row>';

        // ── Filas de datos ──
        $firmaImages = []; // firmas a dibujar: ['col'=>0-based, 'row'=>0-based, 'file'=>ruta]
        foreach ($services as $i => $s) {
            $rowNum = $dataStart + $i;
            $baseStyle = $i % 2 === 0 ? self::XLSX_STYLE_DATA_EVEN : self::XLSX_STYLE_DATA_ODD;
            $sheetXml .= '<row r="' . $rowNum . '" ht="' . self::FIRMA_ROW_HEIGHT_PT . '" customHeight="1">';
            $col = 1;
            foreach ($columnGroups as $group) {
                foreach ($group['columns'] as $key => $label) {
                    if ($key === 'firma' && !empty($s['firma_path'])) {
                        $firmaFile = FLIGHT_SERVICES_UPLOADS_PATH . '/' . basename($s['firma_path']);
                        if (is_file($firmaFile)) {
                            $firmaImages[] = ['col' => $col - 1, 'row' => $rowNum - 1, 'file' => $firmaFile];
                        }
                    }
                    $isHighlight = $key === 'sillas_ruedas' && (int)($s['sillas_ruedas'] ?? 0) > 0;
                    $style = $isHighlight ? self::XLSX_STYLE_DATA_HIGHLIGHT : $baseStyle;
                    $value = $this->exportFormatCell($key, $s);
                    $ref   = $this->excelColLetter($col) . $rowNum;
                    $sheetXml .= '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">' . $this->xmlText($value) . '</t></is></c>';
                    $col++;
                }
            }
            $sheetXml .= '</row>';
        }

        $mergeCellsXml = '<mergeCells count="' . count($mergeCells) . '">';
        foreach ($mergeCells as $range) $mergeCellsXml .= '<mergeCell ref="' . $range . '"/>';
        $mergeCellsXml .= '</mergeCells>';

        $lastRow = $dataStart + count($services) - 1;
        if ($lastRow < 4) $lastRow = 4;

        $worksheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<dimension ref="A1:' . $lastCol . $lastRow . '"/>'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultColWidth="14" defaultRowHeight="15"/>'
            . '<cols>' . $colsXml . '</cols>'
            . '<sheetData>' . $sheetXml . '</sheetData>'
            . $mergeCellsXml
            . '<drawing r:id="rId1"/>'
            . '</worksheet>';

        // ── Logo embebido como dibujo flotante sobre A1:C2 ──
        $logoPath = ROOT_PATH . '/img/logo_completo.png';
        [$logoW, $logoH] = @getimagesize($logoPath) ?: [356, 116];
        $targetW = 190;
        $targetH = (int)round($logoH * ($targetW / $logoW));
        $emuW = $targetW * 9525;
        $emuH = $targetH * 9525;

        $drawingXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<xdr:oneCellAnchor>'
            . '<xdr:from><xdr:col>0</xdr:col><xdr:colOff>40000</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>30000</xdr:rowOff></xdr:from>'
            . '<xdr:ext cx="' . $emuW . '" cy="' . $emuH . '"/>'
            . '<xdr:pic>'
            . '<xdr:nvPicPr><xdr:cNvPr id="2" name="Logo"/><xdr:cNvPicPr/></xdr:nvPicPr>'
            . '<xdr:blipFill><a:blip r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
            . '<xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $emuW . '" cy="' . $emuH . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr>'
            . '</xdr:pic>'
            . '<xdr:clientData/>'
            . '</xdr:oneCellAnchor>';

        // Firmas: todas con el mismo tamaño fijo, centradas en su celda.
        $drawingRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/image1.png"/>';
        $sigW = self::FIRMA_EXCEL_W_PX * 9525;
        $sigH = self::FIRMA_EXCEL_H_PX * 9525;
        $sigColOff = 6 * 9525;
        $sigRowOff = (int)((self::FIRMA_ROW_HEIGHT_PT * 96 / 72 - self::FIRMA_EXCEL_H_PX) / 2 * 9525);
        foreach ($firmaImages as $n => $img) {
            $rid = 'rId' . ($n + 2);
            $drawingRels .= '<Relationship Id="' . $rid . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/firma' . ($n + 1) . '.png"/>';
            $drawingXml .= '<xdr:oneCellAnchor>'
                . '<xdr:from><xdr:col>' . $img['col'] . '</xdr:col><xdr:colOff>' . $sigColOff . '</xdr:colOff><xdr:row>' . $img['row'] . '</xdr:row><xdr:rowOff>' . $sigRowOff . '</xdr:rowOff></xdr:from>'
                . '<xdr:ext cx="' . $sigW . '" cy="' . $sigH . '"/>'
                . '<xdr:pic>'
                . '<xdr:nvPicPr><xdr:cNvPr id="' . ($n + 3) . '" name="Firma ' . ($n + 1) . '"/><xdr:cNvPicPr/></xdr:nvPicPr>'
                . '<xdr:blipFill><a:blip r:embed="' . $rid . '"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
                . '<xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $sigW . '" cy="' . $sigH . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr>'
                . '</xdr:pic>'
                . '<xdr:clientData/>'
                . '</xdr:oneCellAnchor>';
        }
        $drawingXml .= '</xdr:wsDr>';
        $drawingRels .= '</Relationships>';

        $sheetRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing1.xml"/>'
            . '</Relationships>';

        // ── Hoja 2: Resumen ──
        $resumenLastCol = $this->excelColLetter(max($resumen['maxCol'], 1));
        $resumenLastRow = max($resumen['lastRow'], 1);
        // El AutoFilter se limita a las columnas de etiqueta (Base, Mes,
        // Aerolínea, Quincena, Tipo Avión, Tipo de Atención): cada una
        // tiene su propia flecha, pero las columnas de métricas no.
        $resumenColLabelFin = $this->excelColLetter($resumen['labelCols']);
        $resumenAutoFilterRef = 'A' . $resumen['headerRow'] . ':' . $resumenColLabelFin . max($resumen['lastDataRow'], $resumen['headerRow']);
        $resumenWorksheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<dimension ref="A1:' . $resumenLastCol . $resumenLastRow . '"/>'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . $resumen['headerRow'] . '" topLeftCell="A' . ($resumen['headerRow'] + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultColWidth="16" defaultRowHeight="15"/>'
            . '<sheetData>' . $resumen['xml'] . '</sheetData>'
            . '<autoFilter ref="' . $resumenAutoFilterRef . '"/>'
            . (!empty($resumen['mergeCells'])
                ? '<mergeCells count="' . count($resumen['mergeCells']) . '">'
                    . implode('', array_map(fn($r) => '<mergeCell ref="' . $r . '"/>', $resumen['mergeCells']))
                    . '</mergeCells>'
                : '')
            . '</worksheet>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>'
            . '<sheet name="Servicios de Vuelo" sheetId="1" r:id="rId1"/>'
            . '<sheet name="Resumen" sheetId="2" r:id="rId3"/>'
            . '</sheets>'
            . '<calcPr calcId="0" fullCalcOnLoad="1"/>'
            . '</workbook>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            . '</Relationships>';

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Default Extension="png" ContentType="image/png"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>'
            . '</Types>';

        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_');
        $zip = new \ZipArchive();
        $zip->open($tmpFile, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRels);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/styles.xml', $this->buildXlsxStylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $worksheetXml);
        $zip->addFromString('xl/worksheets/_rels/sheet1.xml.rels', $sheetRels);
        $zip->addFromString('xl/worksheets/sheet2.xml', $resumenWorksheetXml);
        $zip->addFromString('xl/drawings/drawing1.xml', $drawingXml);
        $zip->addFromString('xl/drawings/_rels/drawing1.xml.rels', $drawingRels);
        $zip->addFromString('xl/media/image1.png', file_get_contents($logoPath));
        foreach ($firmaImages as $n => $img) {
            $zip->addFile($img['file'], 'xl/media/firma' . ($n + 1) . '.png');
        }
        $zip->close();

        $bytes = file_get_contents($tmpFile);
        unlink($tmpFile);

        $filename = $filenamePrefix . date('Ymd_His') . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($bytes));
        header('Cache-Control: max-age=0');

        echo $bytes;
        exit;
    }
}
