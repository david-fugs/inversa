<?php
/**
 * Clase Controller base
 * Todos los controladores extienden esta clase
 */

abstract class Controller {
    protected Database $db;

    /** Rutas (GET) que puede abrir el rol "Consulta Pagos"; todo lo demás queda bloqueado. */
    private const RUTAS_CONSULTA = [
        '/', '/auth/login', '/auth/logout', '/pagos', '/pagos/login', '/pagos/logout', '/proveedores',
        '/pagos/revision', '/pagos/lotes/\d+(/(combinado|exportar|comprobantes|modal))?',
        '/pagos/comprobantes/\d+/file', '/pagos/pagos/\d+/comprobantes',
        '/pagos/egresos', '/pagos/egresos/\d+/comprobantes', '/pagos/egresos/archivos/\d+/file',
    ];

    public function __construct() {
        $this->db = Database::getInstance();
        $this->restringirConsulta();
    }

    private function restringirConsulta(): void {
        if (Session::get('user_rol') !== 'Consulta Pagos') return;
        $ruta = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        if (BASE_URL !== '' && str_starts_with($ruta, BASE_URL)) $ruta = substr($ruta, strlen(BASE_URL));
        $ruta = '/' . trim($ruta, '/');
        $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $esLogin = $ruta === '/auth/login' || $ruta === '/pagos/login';
        if (($metodo === 'GET' || $esLogin) && preg_match('#^(' . implode('|', self::RUTAS_CONSULTA) . ')$#', $ruta)) return;
        if ($metodo !== 'GET') {
            $this->json(['ok' => false, 'error' => 'Su usuario es solo de consulta.'], 403);
        }
        $this->redirectWith('pagos', 'error', 'Su usuario es solo de consulta.');
    }

    /**
     * Renderizar una vista dentro del layout principal
     */
    protected function view(string $viewPath, array $data = [], string $layout = 'main'): void {
        // Extraer variables para la vista
        extract($data);

        // Capturar el contenido de la vista
        ob_start();
        $viewFile = APP_PATH . '/views/' . $viewPath . '.php';
        if (!file_exists($viewFile)) {
            die('Vista no encontrada: ' . htmlspecialchars($viewFile));
        }
        require $viewFile;
        $content = ob_get_clean();

        // Cargar el layout
        $layoutFile = APP_PATH . '/views/layouts/' . $layout . '.php';
        if (!file_exists($layoutFile)) {
            die('Layout no encontrado: ' . htmlspecialchars($layoutFile));
        }
        require $layoutFile;
    }

    /**
     * Redirigir a una URL
     */
    protected function redirect(string $path): void {
        header('Location: ' . BASE_URL . '/' . ltrim($path, '/'));
        exit;
    }

    /**
     * Redirigir con mensaje flash
     */
    protected function redirectWith(string $path, string $flashType, string $message): void {
        Session::setFlash($flashType, $message);
        $this->redirect($path);
    }

    /**
     * Calcula la paginación a partir de ?page=N: [página actual, total de páginas, offset].
     */
    protected function paginar(int $total, int $porPagina = 15): array {
        $totalPaginas = max(1, (int)ceil($total / $porPagina));
        $pagina = min(max(1, (int)($_GET['page'] ?? 1)), $totalPaginas);
        return [$pagina, $totalPaginas, ($pagina - 1) * $porPagina];
    }

    /**
     * Responder JSON (para peticiones AJAX)
     */
    protected function json(array $data, int $statusCode = 200): void {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }

    /**
     * Verificar CSRF en peticiones POST
     */
    protected function verifyCsrf(): void {
        $token = $_POST['csrf_token'] ?? '';
        if (!Session::verifyCsrfToken($token)) {
            Session::setFlash('error', 'Token de seguridad inválido. Por favor intente de nuevo.');
            header('Location: ' . $_SERVER['HTTP_REFERER'] ?? BASE_URL);
            exit;
        }
    }

    /**
     * Obtener datos POST sanitizados
     */
    protected function input(string $key, mixed $default = null): mixed {
        if (!isset($_POST[$key])) return $default;
        $value = $_POST[$key];
        if (is_string($value)) {
            return trim(htmlspecialchars($value, ENT_QUOTES, 'UTF-8'));
        }
        return $value;
    }

    /**
     * Obtener datos POST sin escapar (para contraseñas, etc.)
     */
    protected function inputRaw(string $key, mixed $default = null): mixed {
        return isset($_POST[$key]) ? trim($_POST[$key]) : $default;
    }

    /**
     * Verificar método HTTP
     */
    protected function isPost(): bool {
        return $_SERVER['REQUEST_METHOD'] === 'POST';
    }
}
