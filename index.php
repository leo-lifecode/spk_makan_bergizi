<?php
// ============================================================
//  index.php — Entry Point Utama
//  Redirect otomatis berdasarkan status login
// ============================================================
session_start();

if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php');
} else {
    header('Location: login.php');
}
exit;
