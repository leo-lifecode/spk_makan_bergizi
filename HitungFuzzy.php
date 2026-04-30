<?php
/**
 * ============================================================
 *  HitungFuzzy.php  –  Controller / Endpoint Perhitungan
 *  Dipanggil via AJAX dari dashboard.
 *  Return: JSON
 * ============================================================
 */

declare(strict_types=1);
require_once __DIR__ . '/FuzzyMamdani.php';

// Koneksi DB (sesuaikan kredensial)
$pdo = new PDO(
    'mysql:host=localhost;dbname=spk_makan_bergizi;charset=utf8mb4',
    'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

header('Content-Type: application/json');

// ----------------------------------------------------------------
// Ambil & validasi input dari request
// ----------------------------------------------------------------
$menuId      = filter_input(INPUT_POST, 'menu_id',    FILTER_VALIDATE_INT);
$periode     = filter_input(INPUT_POST, 'periode',    FILTER_SANITIZE_SPECIAL_CHARS);
$hedonik     = filter_input(INPUT_POST, 'hedonik',    FILTER_VALIDATE_FLOAT);
$kalori      = filter_input(INPUT_POST, 'kalori',     FILTER_VALIDATE_FLOAT);
$protein     = filter_input(INPUT_POST, 'protein',    FILTER_VALIDATE_FLOAT);
$userId      = $_SESSION['user_id'] ?? null;

if (!$menuId || !$hedonik || !$kalori || !$protein) {
    http_response_code(422);
    echo json_encode(['error' => 'Parameter tidak lengkap atau tidak valid.']);
    exit;
}

// ----------------------------------------------------------------
// Jalankan Algoritma Fuzzy
// ----------------------------------------------------------------
try {
    $fuzzy  = new FuzzyMamdani();
    $hasil  = $fuzzy->hitung((float)$hedonik, (float)$kalori, (float)$protein);

    // ----------------------------------------------------------------
    // Simpan ke database
    // ----------------------------------------------------------------
    $muRasa = $hasil['fuzzifikasi']['rasa'];
    $muGizi = $hasil['fuzzifikasi']['gizi'];
    $alphaMax = $hasil['defuzzifikasi']['alpha_max'];

    $stmt = $pdo->prepare("
        INSERT INTO hasil_fuzzy
            (menu_id, periode, input_hedonik, input_gizi,
             mu_rasa_kurang, mu_rasa_sedang, mu_rasa_enak,
             mu_gizi_rendah, mu_gizi_sedang, mu_gizi_tinggi,
             rules_json, nilai_kelayakan, status_menu, dihitung_oleh)
        VALUES
            (:menu_id, :periode, :input_hedonik, :input_gizi,
             :mu_rasa_kurang, :mu_rasa_sedang, :mu_rasa_enak,
             :mu_gizi_rendah, :mu_gizi_sedang, :mu_gizi_tinggi,
             :rules_json, :nilai_kelayakan, :status_menu, :dihitung_oleh)
        ON DUPLICATE KEY UPDATE
            input_hedonik    = VALUES(input_hedonik),
            input_gizi       = VALUES(input_gizi),
            mu_rasa_kurang   = VALUES(mu_rasa_kurang),
            mu_rasa_sedang   = VALUES(mu_rasa_sedang),
            mu_rasa_enak     = VALUES(mu_rasa_enak),
            mu_gizi_rendah   = VALUES(mu_gizi_rendah),
            mu_gizi_sedang   = VALUES(mu_gizi_sedang),
            mu_gizi_tinggi   = VALUES(mu_gizi_tinggi),
            rules_json       = VALUES(rules_json),
            nilai_kelayakan  = VALUES(nilai_kelayakan),
            status_menu      = VALUES(status_menu),
            dihitung_oleh    = VALUES(dihitung_oleh),
            dihitung_pada    = CURRENT_TIMESTAMP
    ");

    $stmt->execute([
        ':menu_id'        => $menuId,
        ':periode'        => $periode,
        ':input_hedonik'  => $hasil['input']['skor_hedonik'],
        ':input_gizi'     => $hasil['gizi']['skor_komposit'],
        ':mu_rasa_kurang' => $muRasa['kurang'],
        ':mu_rasa_sedang' => $muRasa['sedang'],
        ':mu_rasa_enak'   => $muRasa['enak'],
        ':mu_gizi_rendah' => $muGizi['rendah'],
        ':mu_gizi_sedang' => $muGizi['sedang'],
        ':mu_gizi_tinggi' => $muGizi['tinggi'],
        ':rules_json'     => json_encode($hasil['inferensi']),
        ':nilai_kelayakan'=> $hasil['output']['nilai'],
        ':status_menu'    => $hasil['output']['status'],
        ':dihitung_oleh'  => $userId,
    ]);

    // Log
    $logStmt = $pdo->prepare("
        INSERT INTO log_aktivitas (user_id, aksi, keterangan, ip_address)
        VALUES (:uid, 'hitung_fuzzy', :ket, :ip)
    ");
    $logStmt->execute([
        ':uid' => $userId,
        ':ket' => "Menu ID {$menuId} periode {$periode} → {$hasil['output']['status']} ({$hasil['output']['persentase']})",
        ':ip'  => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
    ]);

    echo json_encode(['success' => true, 'data' => $hasil]);

} catch (\InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['error' => $e->getMessage()]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Terjadi kesalahan server: ' . $e->getMessage()]);
}
