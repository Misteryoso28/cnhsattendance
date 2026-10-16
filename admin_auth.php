<?php
require_once __DIR__ . '/auth.php';
startStaffSession();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $authenticated = staffIsAuthenticated();
    echo json_encode([
        'authenticated' => $authenticated,
        'role' => $authenticated ? ($_SESSION['staff_role'] ?? '') : '',
        'csrf_token' => $authenticated ? ($_SESSION['staff_csrf_token'] ?? '') : ''
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    staffJsonResponse(405, ['error' => 'Method not allowed.']);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    staffJsonResponse(400, ['error' => 'Invalid request data.']);
}

if (($input['action'] ?? '') === 'logout') {
    require_once __DIR__ . '/auth.php';
    if (($_SESSION['staff_authenticated'] ?? false) === true) {
        $providedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $sessionToken = $_SESSION['staff_csrf_token'] ?? '';
        if ($sessionToken === '' || !hash_equals($sessionToken, $providedToken)) {
            staffJsonResponse(403, ['error' => 'The security token is invalid.']);
        }
    }
    $_SESSION = [];
    session_regenerate_id(true);
    staffJsonResponse(200, ['authenticated' => false]);
}

if (($input['action'] ?? '') !== 'login') {
    staffJsonResponse(400, ['error' => 'Unknown action.']);
}

$roles = [
    'admin' => ['label' => 'Administrator', 'hash_env' => 'CNHS_ADMIN_PASSWORD_HASH'],
    'principal' => ['label' => 'Principal', 'hash_env' => 'CNHS_PRINCIPAL_PASSWORD_HASH'],
    'staff' => ['label' => 'Authorized Staff', 'hash_env' => 'CNHS_STAFF_PASSWORD_HASH']
];
$role = $input['role'] ?? '';
if (!is_string($role) || !isset($roles[$role])) {
    staffJsonResponse(422, ['error' => 'Choose an authorized staff role.']);
}

$passwordHash = getenv($roles[$role]['hash_env']);
if (!$passwordHash) {
    staffJsonResponse(503, ['error' => 'This staff role is not configured in the PHP server environment.']);
}

$password = $input['password'] ?? '';
if (!is_string($password) || !password_verify($password, $passwordHash)) {
    staffJsonResponse(401, ['error' => 'The role or password is incorrect. Passwords are case-sensitive.']);
}

session_regenerate_id(true);
$_SESSION['staff_authenticated'] = true;
$_SESSION['staff_role'] = $roles[$role]['label'];
$_SESSION['staff_csrf_token'] = bin2hex(random_bytes(32));
staffJsonResponse(200, [
    'authenticated' => true,
    'role' => $_SESSION['staff_role'],
    'csrf_token' => $_SESSION['staff_csrf_token']
]);