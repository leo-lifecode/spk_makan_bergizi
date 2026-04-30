<?php
/**
 * ============================================================
 *  FuzzyMamdani.php
 *  SPK Penentuan Menu Favorit – Program Makan Bergizi
 *  Algoritma: Fuzzy Mamdani + Defuzzifikasi Centroid
 * ============================================================
 *
 *  INPUT 1 : Skor Hedonik Rasa  (skala 1–9, SNI 01-2346-2006)
 *  INPUT 2 : Skor Gizi Komposit (0–100, % AKG makan siang)
 *  OUTPUT  : Nilai Kelayakan    (0–100)
 *
 *  Himpunan Linguistik:
 *  ┌─────────────────────────────────────────────────────────┐
 *  │ Rasa  : Kurang | Sedang | Enak                         │
 *  │ Gizi  : Rendah | Sedang | Tinggi                       │
 *  │ Output: Ditolak | Dipertimbangkan | Direkomendasikan   │
 *  └─────────────────────────────────────────────────────────┘
 * ============================================================
 */

declare(strict_types=1);

class FuzzyMamdani
{
    // ----------------------------------------------------------
    //  FUNGSI KEANGGOTAAN – Trapesium & Segitiga
    // ----------------------------------------------------------

    /**
     * Fungsi Keanggotaan Trapesium (Naik Kiri / Bahu Kiri)
     *  ___
     * /   |
     *     a   b
     */
    private function trapesiumKiri(float $x, float $a, float $b): float
    {
        if ($x <= $a) return 1.0;
        if ($x >= $b) return 0.0;
        return ($b - $x) / ($b - $a);
    }

    /**
     * Fungsi Keanggotaan Trapesium (Naik Kanan / Bahu Kanan)
     *      ___
     *     /
     * a   b
     */
    private function trapesiumKanan(float $x, float $a, float $b): float
    {
        if ($x <= $a) return 0.0;
        if ($x >= $b) return 1.0;
        return ($x - $a) / ($b - $a);
    }

    /**
     * Fungsi Keanggotaan Segitiga
     *    /\
     *   /  \
     *  a  b  c
     */
    private function segitiga(float $x, float $a, float $b, float $c): float
    {
        if ($x <= $a || $x >= $c) return 0.0;
        if ($x == $b) return 1.0;
        if ($x < $b) return ($x - $a) / ($b - $a);
        return ($c - $x) / ($c - $b);
    }

    // ----------------------------------------------------------
    //  STEP 1: FUZZIFIKASI INPUT
    // ----------------------------------------------------------

    /**
     * Fuzzifikasi Rasa (Skor Hedonik 1–9)
     *
     *  Kurang : trapesiumKiri, bahu di [1] – turun ke [4]
     *  Sedang : segitiga      [2] – [5] – [8]
     *  Enak   : trapesiumKanan, naik di [6] – plateau [9]
     *
     *   1.0 ┤▓▓▓▓\       /▓▓▓
     *       │     \  /\  /
     *   0.0 ┤......\/..\/......
     *       1  2  3  4  5  6  7  8  9
     */
    public function fuzzifikasiRasa(float $hedonik): array
    {
        return [
            'kurang' => $this->trapesiumKiri($hedonik, 2.5, 5.0),
            'sedang' => $this->segitiga($hedonik, 2.0, 5.0, 8.0),
            'enak'   => $this->trapesiumKanan($hedonik, 5.0, 7.5),
        ];
    }

    /**
     * Fuzzifikasi Gizi (Skor Komposit 0–100)
     *
     *  Rendah : trapesiumKiri, turun [30]–[50]
     *  Sedang : segitiga       [30]–[55]–[80]
     *  Tinggi : trapesiumKanan, naik [60]–[80]
     *
     *   1.0 ┤▓▓▓▓\    /▓▓▓
     *       │     \  /
     *   0.0 ┤......\/..........
     *       0  20  40  60  80  100
     */
    public function fuzzifikasiGizi(float $skorGizi): array
    {
        return [
            'rendah' => $this->trapesiumKiri($skorGizi, 30.0, 55.0),
            'sedang' => $this->segitiga($skorGizi, 30.0, 55.0, 80.0),
            'tinggi' => $this->trapesiumKanan($skorGizi, 60.0, 80.0),
        ];
    }

    // ----------------------------------------------------------
    //  STEP 2: INFERENSI (9 Aturan IF-THEN)
    // ----------------------------------------------------------

    /**
     * Tabel Aturan Fuzzy (Mamdani – MIN untuk AND)
     *
     *         │ Gizi Rendah │ Gizi Sedang │ Gizi Tinggi
     *  ───────┼─────────────┼─────────────┼─────────────
     *  Kurang │  Ditolak    │  Ditolak    │ Dipertimb.
     *  Sedang │  Ditolak    │ Dipertimb.  │ Dipertimb.
     *  Enak   │ Dipertimb.  │ Direkomen.  │ Direkomen.
     */
    public function inferensi(array $muRasa, array $muGizi): array
    {
        $rules = [];

        // --- DITOLAK ---
        $rules[] = [
            'label'  => 'R1: Rasa Kurang AND Gizi Rendah → Ditolak',
            'output' => 'ditolak',
            'alpha'  => min($muRasa['kurang'], $muGizi['rendah']),
        ];
        $rules[] = [
            'label'  => 'R2: Rasa Kurang AND Gizi Sedang → Ditolak',
            'output' => 'ditolak',
            'alpha'  => min($muRasa['kurang'], $muGizi['sedang']),
        ];
        $rules[] = [
            'label'  => 'R3: Rasa Sedang AND Gizi Rendah → Ditolak',
            'output' => 'ditolak',
            'alpha'  => min($muRasa['sedang'], $muGizi['rendah']),
        ];

        // --- DIPERTIMBANGKAN ---
        $rules[] = [
            'label'  => 'R4: Rasa Kurang AND Gizi Tinggi → Dipertimbangkan',
            'output' => 'dipertimbangkan',
            'alpha'  => min($muRasa['kurang'], $muGizi['tinggi']),
        ];
        $rules[] = [
            'label'  => 'R5: Rasa Sedang AND Gizi Sedang → Dipertimbangkan',
            'output' => 'dipertimbangkan',
            'alpha'  => min($muRasa['sedang'], $muGizi['sedang']),
        ];
        $rules[] = [
            'label'  => 'R6: Rasa Sedang AND Gizi Tinggi → Dipertimbangkan',
            'output' => 'dipertimbangkan',
            'alpha'  => min($muRasa['sedang'], $muGizi['tinggi']),
        ];
        $rules[] = [
            'label'  => 'R7: Rasa Enak AND Gizi Rendah → Dipertimbangkan',
            'output' => 'dipertimbangkan',
            'alpha'  => min($muRasa['enak'], $muGizi['rendah']),
        ];

        // --- DIREKOMENDASIKAN ---
        $rules[] = [
            'label'  => 'R8: Rasa Enak AND Gizi Sedang → Direkomendasikan',
            'output' => 'direkomendasikan',
            'alpha'  => min($muRasa['enak'], $muGizi['sedang']),
        ];
        $rules[] = [
            'label'  => 'R9: Rasa Enak AND Gizi Tinggi → Direkomendasikan',
            'output' => 'direkomendasikan',
            'alpha'  => min($muRasa['enak'], $muGizi['tinggi']),
        ];

        return $rules;
    }

    // ----------------------------------------------------------
    //  STEP 3: DEFUZZIFIKASI – Metode Centroid (CoA)
    // ----------------------------------------------------------

    /**
     * Fungsi keanggotaan OUTPUT (untuk membangun daerah komposit)
     *
     *  Ditolak         : trapesiumKiri  [0]–[35]
     *  Dipertimbangkan : segitiga       [25]–[50]–[75]
     *  Direkomendasikan: trapesiumKanan [60]–[80]
     */
    private function outputDitolak(float $z): float
    {
        return $this->trapesiumKiri($z, 0.0, 35.0);
    }

    private function outputDipertimbangkan(float $z): float
    {
        return $this->segitiga($z, 25.0, 50.0, 75.0);
    }

    private function outputDirekomendasikan(float $z): float
    {
        return $this->trapesiumKanan($z, 60.0, 80.0);
    }

    /**
     * Defuzzifikasi Centroid
     *
     * z* = Σ(z · μ_implication(z)) / Σ(μ_implication(z))
     *
     * Implication: potong (clip) fungsi output pada alpha (MIN)
     * Agregasi   : MAX dari semua aturan dengan output sama
     * Langkah    : numerik dengan step kecil (0.1) pada [0, 100]
     */
    public function defuzzifikasi(array $rules): array
    {
        // Agregasi: ambil alpha MAX per kelompok output
        $alphaMax = [
            'ditolak'         => 0.0,
            'dipertimbangkan' => 0.0,
            'direkomendasikan'=> 0.0,
        ];
        foreach ($rules as $rule) {
            $alphaMax[$rule['output']] = max($alphaMax[$rule['output']], $rule['alpha']);
        }

        // Integrasi numerik (step = 0.1 → 1001 titik di [0,100])
        $step       = 0.1;
        $pembilang  = 0.0;   // Σ z·μ(z)
        $penyebut   = 0.0;   // Σ μ(z)

        for ($z = 0.0; $z <= 100.0; $z += $step) {
            // Potong masing-masing fungsi keanggotaan output pada alpha-nya (CLIP)
            $muD  = min($alphaMax['ditolak'],          $this->outputDitolak($z));
            $muP  = min($alphaMax['dipertimbangkan'],  $this->outputDipertimbangkan($z));
            $muR  = min($alphaMax['direkomendasikan'], $this->outputDirekomendasikan($z));

            // Agregasi MAX
            $muAgg = max($muD, $muP, $muR);

            $pembilang += $z * $muAgg;
            $penyebut  += $muAgg;
        }

        $nilaiKelayakan = ($penyebut > 0) ? round($pembilang / $penyebut, 4) : 0.0;

        return [
            'nilai_kelayakan' => $nilaiKelayakan,
            'alpha_max'       => $alphaMax,
        ];
    }

    // ----------------------------------------------------------
    //  STEP 4: KEPUTUSAN AKHIR
    // ----------------------------------------------------------

    /**
     * Pemetaan Nilai Kelayakan → Status
     *
     *  ≥ 60   → Direkomendasikan  (hijau)
     *  40–59  → Dipertimbangkan   (kuning)
     *  < 40   → Ditolak           (merah)
     */
    public function tentukanStatus(float $nilaiKelayakan): string
    {
        if ($nilaiKelayakan >= 60.0) return 'Direkomendasikan';
        if ($nilaiKelayakan >= 40.0) return 'Dipertimbangkan';
        return 'Ditolak';
    }

    // ----------------------------------------------------------
    //  FUNGSI UTAMA: Hitung Kelayakan Menu (one-call API)
    // ----------------------------------------------------------

    /**
     * Hitung kelayakan satu menu.
     *
     * @param float $skorHedonik  Rata-rata skor hedonik (1–9)
     * @param float $kaloriKkal   Kalori per porsi (kkal)
     * @param float $proteinGram  Protein per porsi (gram)
     * @return array  Hasil lengkap beserta detail tiap langkah
     */
    public function hitung(
        float $skorHedonik,
        float $kaloriKkal,
        float $proteinGram
    ): array {
        // --- Validasi input ---
        if ($skorHedonik < 1 || $skorHedonik > 9) {
            throw new \InvalidArgumentException("Skor hedonik harus antara 1–9.");
        }
        if ($kaloriKkal < 0 || $proteinGram < 0) {
            throw new \InvalidArgumentException("Nilai gizi tidak boleh negatif.");
        }

        // --- Hitung skor gizi komposit (0–100) ---
        // AKG makan siang: Kalori 600 kkal, Protein 16 gram (anak 7–12 thn)
        $persenKalori  = min(($kaloriKkal / 600) * 100, 100);
        $persenProtein = min(($proteinGram / 16) * 100,  100);
        $skorGizi      = ($persenKalori + $persenProtein) / 2;

        // --- Step 1: Fuzzifikasi ---
        $muRasa = $this->fuzzifikasiRasa($skorHedonik);
        $muGizi = $this->fuzzifikasiGizi($skorGizi);

        // --- Step 2: Inferensi ---
        $rules = $this->inferensi($muRasa, $muGizi);

        // --- Step 3: Defuzzifikasi ---
        $defuzz = $this->defuzzifikasi($rules);

        // --- Step 4: Keputusan ---
        $status = $this->tentukanStatus($defuzz['nilai_kelayakan']);

        return [
            // Input
            'input' => [
                'skor_hedonik'  => $skorHedonik,
                'kalori_kkal'   => $kaloriKkal,
                'protein_gram'  => $proteinGram,
            ],
            // Skor gizi
            'gizi' => [
                'persen_kalori'  => round($persenKalori, 2),
                'persen_protein' => round($persenProtein, 2),
                'skor_komposit'  => round($skorGizi, 4),
            ],
            // Fuzzifikasi
            'fuzzifikasi' => [
                'rasa' => array_map(fn($v) => round($v, 5), $muRasa),
                'gizi' => array_map(fn($v) => round($v, 5), $muGizi),
            ],
            // Inferensi
            'inferensi' => $rules,
            // Defuzzifikasi
            'defuzzifikasi' => [
                'alpha_max'       => $defuzz['alpha_max'],
                'nilai_kelayakan' => $defuzz['nilai_kelayakan'],
            ],
            // Output
            'output' => [
                'nilai'      => $defuzz['nilai_kelayakan'],
                'persentase' => round($defuzz['nilai_kelayakan'], 1) . '%',
                'status'     => $status,
            ],
        ];
    }
}
