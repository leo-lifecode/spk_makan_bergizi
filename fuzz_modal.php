<?php /* fuzz_modal.php — Modal HTML untuk chart fuzzifikasi & defuzzifikasi */ ?>
<style>
.fzm-backdrop{display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);backdrop-filter:blur(4px);z-index:9999;align-items:center;justify-content:center;padding:16px}
.fzm-backdrop.open{display:flex}
.fzm-box{background:#fff;border-radius:16px;width:100%;max-width:800px;max-height:90vh;overflow-y:auto;box-shadow:0 24px 64px rgba(0,0,0,.28);animation:fzmIn .22s cubic-bezier(.34,1.56,.64,1)}
.fzm-wide{max-width:1060px}
@keyframes fzmIn{from{opacity:0;transform:scale(.9) translateY(16px)}to{opacity:1;transform:none}}
.fzm-head{display:flex;justify-content:space-between;align-items:center;padding:16px 22px;border-bottom:1px solid #E5E7EB;position:sticky;top:0;background:#fff;z-index:1;border-radius:16px 16px 0 0}
.fzm-head h3{margin:0;font-size:15px;font-weight:700}
.fzm-close{background:none;border:none;font-size:20px;cursor:pointer;color:#9CA3AF;padding:2px 8px;border-radius:6px;line-height:1}
.fzm-close:hover{background:#F3F4F6;color:#374151}
.fzm-body{padding:20px}
.fzm-grid3{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:14px 0}
.fzm-grid2{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin:14px 0}
.fzm-fbox{background:#F8FAFC;border:1px solid #E2E8F0;border-radius:10px;padding:14px}
.fzm-fbox h4{margin:0 0 8px;font-size:12px;font-weight:700}
.fzm-ftxt{font-size:11.5px;font-family:monospace;line-height:1.9;color:#374151}
.fzm-fval{margin-top:10px;padding-top:8px;border-top:1px solid #E2E8F0;font-size:13px;font-weight:600}
.fzm-tbl{width:100%;border-collapse:collapse;font-size:12px;margin:10px 0}
.fzm-tbl th{background:#F3F4F6;padding:7px 10px;text-align:center;font-size:11px;color:#6B7280;font-weight:600;border-bottom:2px solid #E5E7EB}
.fzm-tbl td{padding:6px 10px;border-bottom:1px solid #F3F4F6;text-align:center}
.fzm-tbl tr:hover td{background:#FAFAFA}
.fzm-sec{font-size:12px;font-weight:700;color:#374151;margin:16px 0 8px;padding-left:10px;border-left:3px solid #6366F1}
.fzm-ctbox{background:linear-gradient(135deg,#1B6B3A,#2d9a55);color:#fff;border-radius:12px;padding:16px 20px;margin-top:14px}
.fzm-ctbox h4{margin:0 0 4px;font-size:13px;opacity:.85}
.fzm-ctbox .cv{font-size:30px;font-weight:700}
.fzm-ctbox .cf{font-size:12px;opacity:.8;margin-top:6px}
.fzm-chtitle{font-size:11px;font-weight:600;color:#6B7280;text-align:center;margin-bottom:6px}
.fzm-canwrap{border:1px solid #E5E7EB;border-radius:8px;padding:10px;background:#FAFAFA;position:relative}
</style>

<!-- Modal Fuzzifikasi Rasa -->
<div id="modal-fuzz-rasa" class="fzm-backdrop" onclick="closeFuzzModal('rasa')">
  <div class="fzm-box" onclick="event.stopPropagation()">
    <div class="fzm-head">
      <h3>📈 Step 2 — Fuzzifikasi Rasa (Skor Hedonik)</h3>
      <button class="fzm-close" onclick="closeFuzzModal('rasa')">✕</button>
    </div>
    <div class="fzm-body">
      <div class="fzm-canwrap" style="margin-bottom:16px;height:240px"><canvas id="chart-rasa-full"></canvas></div>
      <div class="fzm-sec">Rumus Fungsi Keanggotaan Rasa</div>
      <div class="fzm-grid3" id="formula-rasa"></div>
      <div class="fzm-sec">Hasil Perhitungan</div>
      <div id="result-rasa"></div>
    </div>
  </div>
</div>

<!-- Modal Fuzzifikasi Gizi -->
<div id="modal-fuzz-gizi" class="fzm-backdrop" onclick="closeFuzzModal('gizi')">
  <div class="fzm-box" onclick="event.stopPropagation()">
    <div class="fzm-head">
      <h3>📈 Step 2 — Fuzzifikasi Gizi (Skor Komposit)</h3>
      <button class="fzm-close" onclick="closeFuzzModal('gizi')">✕</button>
    </div>
    <div class="fzm-body">
      <div class="fzm-canwrap" style="margin-bottom:16px;height:240px"><canvas id="chart-gizi-full"></canvas></div>
      <div class="fzm-sec">Rumus Fungsi Keanggotaan Gizi</div>
      <div class="fzm-grid3" id="formula-gizi"></div>
      <div class="fzm-sec">Hasil Perhitungan</div>
      <div id="result-gizi"></div>
    </div>
  </div>
</div>

<!-- Modal Defuzzifikasi -->
<div id="modal-defuzz" class="fzm-backdrop" onclick="closeDefuzzModal()">
  <div class="fzm-box fzm-wide" onclick="event.stopPropagation()">
    <div class="fzm-head">
      <h3>📊 Step 4 — Defuzzifikasi Mamdani (Metode Centroid)</h3>
      <button class="fzm-close" onclick="closeDefuzzModal()">✕</button>
    </div>
    <div class="fzm-body">
      <div class="fzm-grid2">
        <div><div class="fzm-chtitle">Kurva Output Sebelum Dipotong</div>
          <div class="fzm-canwrap" style="height:200px"><canvas id="chart-defuzz-before"></canvas></div></div>
        <div><div class="fzm-chtitle">Kurva Output Sesudah Dipotong (Clipped)</div>
          <div class="fzm-canwrap" style="height:200px"><canvas id="chart-defuzz-after"></canvas></div></div>
      </div>
      <div class="fzm-sec">Rumus Himpunan Output</div>
      <div class="fzm-grid3" id="defuzz-formulas"></div>
      <div class="fzm-sec">Nilai Alpha (Batas Potongan) &amp; Luas Daerah (EA) &amp; Momen (EM)</div>
      <div id="defuzz-area-table"></div>
      <div class="fzm-sec">Nilai Momen di 5 Titik Sampel</div>
      <div id="defuzz-moment-table"></div>
      <div id="defuzz-centroid"></div>
    </div>
  </div>
</div>
