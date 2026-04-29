<?php
// ============================================================
//  AAMS — Shared Helpers
//  File: includes/helpers.php
// ============================================================

require_once __DIR__ . '/../config/db.php';

// ── CORS: allow localhost origin with credentials ─────────────
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = ['http://localhost', 'http://127.0.0.1',
            'http://localhost:80', 'http://127.0.0.1:80'];

// Allow any localhost port
if (preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#', $origin)) {
    header("Access-Control-Allow-Origin: $origin");
} else {
    header('Access-Control-Allow-Origin: http://localhost');
}

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Max-Age: 86400');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// ── Start session before any output ──────────────────────────
function startSess(): void {
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.cookie_samesite', 'Lax');
        session_set_cookie_params([
            'lifetime' => 7200,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}
startSess(); // Always start session on every request

// ── Send JSON response and stop execution ────────────────────
function respond(bool $ok, string $msg, array $data = [], int $code = 200): void {
    http_response_code($code);
    echo json_encode([
        'success' => $ok,
        'message' => $msg,
        'data'    => $data,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── Parse JSON body from request ─────────────────────────────
function body(): array {
    $raw = file_get_contents('php://input');
    if (!$raw) return [];
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

// ── Require logged-in session ────────────────────────────────
function requireAuth(): array {
    if (empty($_SESSION['uid'])) {
        respond(false, 'Not logged in. Please sign in.', [], 401);
    }
    return $_SESSION['user'];
}

// ── Require specific role(s) ─────────────────────────────────
function requireRole(string ...$roles): array {
    $u = requireAuth();
    if (!in_array($u['role_name'], $roles, true)) {
        respond(false, 'Access denied. Your role cannot perform this action.', [], 403);
    }
    return $u;
}

// ── Write audit log (silent fail) ────────────────────────────
function audit(int $uid, string $action, string $table = '', int $tid = 0, string $desc = ''): void {
    try {
        getDB()->prepare(
            'INSERT INTO audit_log (user_id,action,target_table,target_id,description,ip_address)
             VALUES (?,?,?,?,?,?)'
        )->execute([
            $uid ?: null,
            $action,
            $table ?: null,
            $tid   ?: null,
            $desc,
            $_SERVER['REMOTE_ADDR'] ?? '',
        ]);
    } catch (Throwable $e) {
        // Silent — never break the main request over logging
    }
}

// ── Sanitise string input ─────────────────────────────────────
function clean(string $v): string {
    return htmlspecialchars(trim($v), ENT_QUOTES, 'UTF-8');
}
