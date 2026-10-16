<?php
function startStaffSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    session_name('CNHS_STAFF');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Strict',
        'path' => '/'
    ]);
    session_start();
}

function staffIsAuthenticated(): bool
{
    startStaffSession();
    return ($_SESSION['staff_authenticated'] ?? false) === true;
}

function staffJsonResponse(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload);
    exit;
}

function requireStaffApi(): void
{
    if (!staffIsAuthenticated()) {
        staffJsonResponse(401, ['error' => 'Staff sign-in required.']);
    }

    if (in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        $providedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $sessionToken = $_SESSION['staff_csrf_token'] ?? '';
        if ($sessionToken === '' || !hash_equals($sessionToken, $providedToken)) {
            staffJsonResponse(403, ['error' => 'The security token is invalid. Reload the staff page and try again.']);
        }
    }
}