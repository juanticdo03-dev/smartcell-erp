<?php
// helpers/security.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Valida que el usuario tenga una sesión activa.
 */
function checkAuth(): void {
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => 'Sesión no válida o expirada.']);
        exit;
    }
}

/**
 * Valida si el usuario tiene uno de los roles permitidos.
 * Ejemplo de roles: 'admin', 'tecnico', 'vendedor'
 */
function checkRole(array $allowedRoles): void {
    checkAuth();
    
    $userRole = $_SESSION['user_role'] ?? '';
    if (!in_array($userRole, $allowedRoles, true)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'No tienes permisos para realizar esta acción.']);
        exit;
    }
}

/**
 * Genera un token Anti-CSRF para la sesión actual.
 */
function generateCSRFToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Valida el token Anti-CSRF recibido en la petición POST/PUT/DELETE.
 */
function validateCSRFToken(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (empty($token)) {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        foreach ($headers as $k => $v) {
            if (strcasecmp($k, 'X-CSRF-Token') === 0 || strcasecmp($k, 'X-CSRF-TOKEN') === 0) {
                $token = $v;
                break;
            }
        }
    }
    if (empty($token) && !empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'];
    }

    if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Token de seguridad inválido (CSRF mismatch).'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}