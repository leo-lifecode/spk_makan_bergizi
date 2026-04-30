<?php
// ============================================================
//  config.php — Konfigurasi Database & Session
// ============================================================

define('DB_HOST', 'localhost');
define('DB_NAME', 'spk_makan_bergizi');
define('DB_USER', 'root');
define('DB_PASS', '');
define('APP_NAME', 'SPK Makan Bergizi');
define('BASE_URL', 'http://localhost/spk-makan-bergizi');

// ── Koneksi PDO
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',
                DB_USER, DB_PASS,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                 PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
            );
        } catch (PDOException $e) {
            die('<div style="font-family:sans-serif;padding:2rem;color:#c00">
                <strong>Koneksi database gagal.</strong><br>'.$e->getMessage().'
                <br><small>Pastikan MySQL berjalan dan config.php sudah disesuaikan.</small></div>');
        }
    }
    return $pdo;
}

// ── Session helper
function requireLogin(): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['user_id'])) {
        header('Location: '.BASE_URL.'/login.php');
        exit;
    }
}

function currentUser(): array {
    return $_SESSION['user'] ?? [];
}

// ── Flash message
function setFlash(string $type, string $msg): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $_SESSION['flash'] = compact('type', 'msg');
}
function getFlash(): ?array {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}
