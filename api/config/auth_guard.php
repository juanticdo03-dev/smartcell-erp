<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function requireAuth(): void
{
    if (empty($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode([
            'status' => 'error',
            'message' => 'Sesión no válida o expirada.'
        ]);
        exit;
    }
}

function currentUserIsAdmin(): bool
{
    return ($_SESSION['user_role'] ?? '') === 'admin';
}

function requireAdmin(): void
{
    requireAuth();

    if (!currentUserIsAdmin()) {
        http_response_code(403);
        echo json_encode([
            'status' => 'error',
            'message' => 'No tienes permisos de administrador.'
        ]);
        exit;
    }
}
function currentUserRole(): string
{
    $role = strtolower(trim((string)($_SESSION['user_role'] ?? '')));

    if (in_array($role, ['admin', 'administrador', '1'], true)) {
        return 'admin';
    }

    if (in_array($role, ['worker', 'user', 'usuario'], true)) {
        return 'worker';
    }

    if (in_array($role, ['tecnico_vendedor', 'tecnico-vendedor'], true)) {
        return 'tecnico_vendedor';
    }

    return '';
}

function currentUserIsWorker(): bool
{
    return currentUserRole() === 'worker';
}

function currentUserIsTechnicianSeller(): bool
{
    return currentUserRole() === 'tecnico_vendedor';
}
function requireAdminForMethods(array $methods): void
{
    requireAuth();

    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

    $restrictedMethods = array_map('strtoupper', $methods);

    if (in_array($method, $restrictedMethods, true)) {
        requireAdmin();
    }
}