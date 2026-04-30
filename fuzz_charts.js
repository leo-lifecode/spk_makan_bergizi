// fuzz_charts.js — Fixed: linear x-axis + correct fill

const fz = {
  trapKiri:  (x,a,b) => x<=a ? 1 : x>=b ? 0 : (b-x)/(b-a),
  trapKanan: (x,a,b) => x<=a ? 0 : x>=b ? 1 : (x-a)/(b-a),
  segitiga:  (x,a,b,c) => (x<=a||x>=c) ? 0 : x<b ? (x-a)/(b-a) : (c-x)/(c-b),
  kurang:  x => fz.trapKiri(x, 2.5, 5.0),
  sedangR: x => fz.segitiga(x, 2.0, 5.0, 8.0),
  enak:    x => fz.trapKanan(x, 5.0, 7.5),
  rendah:  x => fz.trapKiri(x, 30, 55),
  sedangG: x => fz.segitiga(x, 30, 55, 80),
  tinggi:  x => fz.trapKanan(x, 60, 80),
  outD:    x => fz.trapKiri(x, 0, 35),
  outP:    x => fz.segitiga(x, 25, 50, 75),
  outR:    x => fz.trapKanan(x, 60, 80),
};

const _ch = {};
function dch(id){ if(_ch[id]){ _ch[id].destroy(); delete _ch[id]; } }

// range helper
function range(s,e,step){ const a=[]; for(let x=s;x<=e+1e-9;x+=step) a.push(+x.toFixed(4)); return a; }

// {x,y} pairs for linear scale
function xy(fn, xa){ return xa.map(x=>({x, y:+fn(x).toFixed(5)})); }

// Vertical line plugin (works with linear scale)
Chart.register({
  id:'vl',
  afterDraw(c){
    const o=c.options.plugins.vl; if(!o||o.x==null) return;
    const {ctx,chartArea:{top,bottom},scales:{x}}=c;
    const px=x.getPixelForValue(o.x);
    if(!px||isNaN(px)) return;
    ctx.save();
    ctx.strokeStyle=o.color||'#6366F1'; ctx.lineWidth=o.lw||2;
    ctx.setLineDash([5,4]);
    ctx.beginPath(); ctx.moveTo(px,top); ctx.lineTo(px,bottom); ctx.stroke();
    ctx.setLineDash([]);
    ctx.font='10px sans-serif'; ctx.fillStyle=o.color||'#6366F1';
    ctx.fillText('x='+o.x.toFixed(2), px+4, top+14);
    ctx.restore();
  }
});

// Base chart options — LINEAR x-axis
function baseOpts(vlX, xlabel){
  return {
    responsive:true, maintainAspectRatio:false,
    plugins:{
      legend:{display:true, position:'top', labels:{boxWidth:12,font:{size:11}}},
      vl:{x:vlX, color:'rgba(99,102,241,.9)', lw:2}
    },
    scales:{
      x:{type:'linear', title:{display:true,text:xlabel,font:{size:10}}, ticks:{font:{size:9},maxTicksLimit:14}},
      y:{min:0, max:1.05, title:{display:true,text:'μ(x)',font:{size:10}}, ticks:{font:{size:9}}}
    },
    elements:{point:{radius:0}, line:{borderWidth:2,tension:0}}
  };
}

// ── Mini Charts ───────────────────────────────────────────────────
function drawMiniRasa(){
  const xa=range(1,10,0.25); dch('mini-rasa');
  const el=document.getElementById('mini-rasa'); if(!el) return;
  const opts=baseOpts(FZ_DATA.hedonik,'Skor Hedonik');
  opts.plugins.legend={display:false};
  _ch['mini-rasa']=new Chart(el,{type:'line', data:{datasets:[
    {label:'Kurang',data:xy(fz.kurang,xa), borderColor:'#DC2626',fill:false},
    {label:'Sedang',data:xy(fz.sedangR,xa),borderColor:'#D97706',fill:false},
    {label:'Enak',  data:xy(fz.enak,xa),  borderColor:'#1B6B3A',fill:false},
  ]}, options:opts});
}

function drawMiniGizi(){
  const xa=range(0,100,1); dch('mini-gizi');
  const el=document.getElementById('mini-gizi'); if(!el) return;
  const opts=baseOpts(FZ_DATA.gizi,'Skor Gizi');
  opts.plugins.legend={display:false};
  _ch['mini-gizi']=new Chart(el,{type:'line', data:{datasets:[
    {label:'Rendah',data:xy(fz.rendah,xa), borderColor:'#DC2626',fill:false},
    {label:'Sedang',data:xy(fz.sedangG,xa),borderColor:'#D97706',fill:false},
    {label:'Tinggi',data:xy(fz.tinggi,xa), borderColor:'#1B6B3A',fill:false},
  ]}, options:opts});
}

function drawMiniDefuzz(){
  const xa=range(0,100,0.5); const a=FZ_DATA.alpha;
  dch('mini-defuzz');
  const el=document.getElementById('mini-defuzz'); if(!el) return;
  const aggXY=xa.map(x=>({x, y:+Math.max(
    Math.min(a.ditolak,fz.outD(x)),
    Math.min(a.dipertimbangkan,fz.outP(x)),
    Math.min(a.direkomendasikan,fz.outR(x))
  ).toFixed(5)}));
  const opts=baseOpts(FZ_DATA.centroid,'Nilai Kelayakan (x)');
  opts.plugins.legend={display:false};
  _ch['mini-defuzz']=new Chart(el,{type:'line', data:{datasets:[
    {label:'Agregasi',data:aggXY,borderColor:'#6366F1',backgroundColor:'rgba(99,102,241,.15)',fill:'origin'},
  ]}, options:opts});
}

window.addEventListener('DOMContentLoaded',()=>{
  if(typeof FZ_DATA!=='undefined'){ drawMiniRasa(); drawMiniGizi(); drawMiniDefuzz(); }
});

// ── Fuzz Modals ───────────────────────────────────────────────────
function openFuzzModal(type){
  document.getElementById('modal-fuzz-'+type).classList.add('open');
  document.body.style.overflow='hidden';
  setTimeout(()=>{ type==='rasa'?renderRasaModal():renderGiziModal(); },80);
}
function closeFuzzModal(type){
  document.getElementById('modal-fuzz-'+type).classList.remove('open');
  document.body.style.overflow='';
}

function renderRasaModal(){
  const xa=range(1,10,0.1); dch('chart-rasa-full');
  const opts=baseOpts(FZ_DATA.hedonik,'Skor Hedonik Rasa (1 – 10)');
  _ch['chart-rasa-full']=new Chart(document.getElementById('chart-rasa-full'),{
    type:'line', data:{datasets:[
      {label:'Kurang',data:xy(fz.kurang,xa), borderColor:'#DC2626',backgroundColor:'rgba(220,38,38,.1)', fill:'origin'},
      {label:'Sedang',data:xy(fz.sedangR,xa),borderColor:'#D97706',backgroundColor:'rgba(217,119,6,.1)', fill:'origin'},
      {label:'Enak',  data:xy(fz.enak,xa),  borderColor:'#1B6B3A',backgroundColor:'rgba(27,107,58,.1)',fill:'origin'},
    ]}, options:opts
  });
  const h=FZ_DATA.hedonik, mu=FZ_DATA.muRasa;
  document.getElementById('formula-rasa').innerHTML=`
    <div class="fzm-fbox"><h4 style="color:#DC2626">🔴 Kurang — Trapesium Kiri<br><small>Titik: 2.5 – 5.0</small></h4>
      <div class="fzm-ftxt">μ<sub>Kurang</sub>(x) =<br>
        &nbsp; 1 &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;; x ≤ 2.5<br>
        &nbsp; (5.0−x)/2.5 ; 2.5 &lt; x &lt; 5.0<br>
        &nbsp; 0 &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;; x ≥ 5.0</div>
      <div class="fzm-fval" style="color:#DC2626">x=${h} → <b>μ = ${mu.kurang}</b></div></div>
    <div class="fzm-fbox"><h4 style="color:#D97706">🟠 Sedang — Segitiga<br><small>Titik: 2.0 – 5.0 – 8.0</small></h4>
      <div class="fzm-ftxt">μ<sub>Sedang</sub>(x) =<br>
        &nbsp; 0 &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;; x≤2.0 atau x≥8.0<br>
        &nbsp; (x−2.0)/3.0 ; 2.0 &lt; x &lt; 5.0<br>
        &nbsp; (8.0−x)/3.0 ; 5.0 &lt; x &lt; 8.0</div>
      <div class="fzm-fval" style="color:#D97706">x=${h} → <b>μ = ${mu.sedang}</b></div></div>
    <div class="fzm-fbox"><h4 style="color:#1B6B3A">🟢 Enak — Trapesium Kanan<br><small>Titik: 5.0 – 7.5</small></h4>
      <div class="fzm-ftxt">μ<sub>Enak</sub>(x) =<br>
        &nbsp; 0 &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;; x ≤ 5.0<br>
        &nbsp; (x−5.0)/2.5 ; 5.0 &lt; x &lt; 7.5<br>
        &nbsp; 1 &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;; x ≥ 7.5</div>
      <div class="fzm-fval" style="color:#1B6B3A">x=${h} → <b>μ = ${mu.enak}</b></div></div>`;
  document.getElementById('result-rasa').innerHTML=`
    <table class="fzm-tbl">
      <tr><th>Himpunan</th><th>Fungsi</th><th>Parameter</th><th>x Input</th><th>μ(x)</th></tr>
      <tr><td>Kurang</td><td>Trapesium Kiri</td><td>a=2.5, b=5.0</td><td>${h}</td><td style="font-weight:700;color:#DC2626">${mu.kurang}</td></tr>
      <tr><td>Sedang</td><td>Segitiga</td><td>a=2.0, b=5.0, c=8.0</td><td>${h}</td><td style="font-weight:700;color:#D97706">${mu.sedang}</td></tr>
      <tr><td>Enak</td><td>Trapesium Kanan</td><td>a=5.0, b=7.5</td><td>${h}</td><td style="font-weight:700;color:#1B6B3A">${mu.enak}</td></tr>
    </table>`;
}

function renderGiziModal(){
  const xa=range(0,100,1); dch('chart-gizi-full');
  const opts=baseOpts(FZ_DATA.gizi,'Skor Gizi Komposit (0 – 100)');
  _ch['chart-gizi-full']=new Chart(document.getElementById('chart-gizi-full'),{
    type:'line', data:{datasets:[
      {label:'Rendah',data:xy(fz.rendah,xa), borderColor:'#DC2626',backgroundColor:'rgba(220,38,38,.1)', fill:'origin'},
      {label:'Sedang',data:xy(fz.sedangG,xa),borderColor:'#D97706',backgroundColor:'rgba(217,119,6,.1)', fill:'origin'},
      {label:'Tinggi',data:xy(fz.tinggi,xa), borderColor:'#1B6B3A',backgroundColor:'rgba(27,107,58,.1)',fill:'origin'},
    ]}, options:opts
  });
  const g=FZ_DATA.gizi, mu=FZ_DATA.muGizi;
  document.getElementById('formula-gizi').innerHTML=`
    <div class="fzm-fbox"><h4 style="color:#DC2626">🔴 Rendah — Trapesium Kiri<br><small>Titik: 30 – 55</small></h4>
      <div class="fzm-ftxt">μ<sub>Rendah</sub>(x) =<br>
        &nbsp; 1 &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;; x ≤ 30<br>
        &nbsp; (55−x)/25 ; 30 &lt; x &lt; 55<br>
        &nbsp; 0 &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;; x ≥ 55</div>
      <div class="fzm-fval" style="color:#DC2626">x=${g.toFixed(3)} → <b>μ = ${mu.rendah}</b></div></div>
    <div class="fzm-fbox"><h4 style="color:#D97706">🟠 Sedang — Segitiga<br><small>Titik: 30 – 55 – 80</small></h4>
      <div class="fzm-ftxt">μ<sub>Sedang</sub>(x) =<br>
        &nbsp; 0 &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;; x≤30 atau x≥80<br>
        &nbsp; (x−30)/25 ; 30 &lt; x &lt; 55<br>
        &nbsp; (80−x)/25 ; 55 &lt; x &lt; 80</div>
      <div class="fzm-fval" style="color:#D97706">x=${g.toFixed(3)} → <b>μ = ${mu.sedang}</b></div></div>
    <div class="fzm-fbox"><h4 style="color:#1B6B3A">🟢 Tinggi — Trapesium Kanan<br><small>Titik: 60 – 80</small></h4>
      <div class="fzm-ftxt">μ<sub>Tinggi</sub>(x) =<br>
        &nbsp; 0 &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;; x ≤ 60<br>
        &nbsp; (x−60)/20 ; 60 &lt; x &lt; 80<br>
        &nbsp; 1 &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;; x ≥ 80</div>
      <div class="fzm-fval" style="color:#1B6B3A">x=${g.toFixed(3)} → <b>μ = ${mu.tinggi}</b></div></div>`;
  document.getElementById('result-gizi').innerHTML=`
    <table class="fzm-tbl">
      <tr><th>Himpunan</th><th>Fungsi</th><th>Parameter</th><th>x Input</th><th>μ(x)</th></tr>
      <tr><td>Rendah</td><td>Trapesium Kiri</td><td>a=30, b=55</td><td>${g.toFixed(3)}</td><td style="font-weight:700;color:#DC2626">${mu.rendah}</td></tr>
      <tr><td>Sedang</td><td>Segitiga</td><td>a=30, b=55, c=80</td><td>${g.toFixed(3)}</td><td style="font-weight:700;color:#D97706">${mu.sedang}</td></tr>
      <tr><td>Tinggi</td><td>Trapesium Kanan</td><td>a=60, b=80</td><td>${g.toFixed(3)}</td><td style="font-weight:700;color:#1B6B3A">${mu.tinggi}</td></tr>
    </table>`;
}

// ── Defuzz Modal ──────────────────────────────────────────────────
function openDefuzzModal(){
  document.getElementById('modal-defuzz').classList.add('open');
  document.body.style.overflow='hidden';
  setTimeout(renderDefuzzModal,80);
}
function closeDefuzzModal(){
  document.getElementById('modal-defuzz').classList.remove('open');
  document.body.style.overflow='';
}

function renderDefuzzModal(){
  const xa=range(0,100,0.5);
  const a=FZ_DATA.alpha, ct=FZ_DATA.centroid;
  const step=0.5;

  // Raw curves (before clipping)
  const befD=xa.map(x=>({x,y:+fz.outD(x).toFixed(5)}));
  const befP=xa.map(x=>({x,y:+fz.outP(x).toFixed(5)}));
  const befR=xa.map(x=>({x,y:+fz.outR(x).toFixed(5)}));

  // Clipped curves (after)
  const aftD=xa.map(x=>({x,y:+Math.min(a.ditolak,fz.outD(x)).toFixed(5)}));
  const aftP=xa.map(x=>({x,y:+Math.min(a.dipertimbangkan,fz.outP(x)).toFixed(5)}));
  const aftR=xa.map(x=>({x,y:+Math.min(a.direkomendasikan,fz.outR(x)).toFixed(5)}));
  const aggXY=xa.map(x=>({x,y:+Math.max(
    Math.min(a.ditolak,fz.outD(x)),
    Math.min(a.dipertimbangkan,fz.outP(x)),
    Math.min(a.direkomendasikan,fz.outR(x))
  ).toFixed(5)}));

  const optsBef=baseOpts(ct,'Nilai Kelayakan (0–100)');
  const optsAft=baseOpts(ct,'Nilai Kelayakan (0–100)');

  dch('chart-defuzz-before');
  _ch['chart-defuzz-before']=new Chart(document.getElementById('chart-defuzz-before'),{
    type:'line', data:{datasets:[
      {label:'Ditolak',        data:befD, borderColor:'#DC2626', backgroundColor:'rgba(220,38,38,.12)', fill:'origin'},
      {label:'Dipertimbangkan',data:befP, borderColor:'#D97706', backgroundColor:'rgba(217,119,6,.12)', fill:'origin'},
      {label:'Direkomendasikan',data:befR,borderColor:'#1B6B3A', backgroundColor:'rgba(27,107,58,.12)',fill:'origin'},
    ]}, options:optsBef
  });

  dch('chart-defuzz-after');
  _ch['chart-defuzz-after']=new Chart(document.getElementById('chart-defuzz-after'),{
    type:'line', data:{datasets:[
      {label:'Ditolak (clip)',        data:aftD, borderColor:'#DC2626', fill:false},
      {label:'Dipertimbangkan (clip)',data:aftP, borderColor:'#D97706', fill:false},
      {label:'Direkomendasikan (clip)',data:aftR,borderColor:'#1B6B3A', fill:false},
      {label:'Agregasi MAX',          data:aggXY,borderColor:'#6366F1',
       backgroundColor:'rgba(99,102,241,.18)', fill:'origin', borderDash:[5,3]},
    ]}, options:optsAft
  });

  // ── Formulas ──────────────────────────────────────────────────────
  document.getElementById('defuzz-formulas').innerHTML=`
    <div class="fzm-fbox"><h4 style="color:#DC2626">🔴 Ditolak — Trapesium Kiri<br><small>Titik: 0 – 35</small></h4>
      <div class="fzm-ftxt">μ<sub>Ditolak</sub>(z) =<br>
        &nbsp; 1 &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;; z ≤ 0<br>
        &nbsp; (35−z)/35 ; 0 &lt; z &lt; 35<br>
        &nbsp; 0 &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;; z ≥ 35<br><br>
        α = <b>${a.ditolak.toFixed(5)}</b></div></div>
    <div class="fzm-fbox"><h4 style="color:#D97706">🟠 Dipertimbangkan — Segitiga<br><small>Titik: 25 – 50 – 75</small></h4>
      <div class="fzm-ftxt">μ<sub>Dipertimb.</sub>(z) =<br>
        &nbsp; 0 &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;; z≤25 atau z≥75<br>
        &nbsp; (z−25)/25 ; 25 &lt; z &lt; 50<br>
        &nbsp; (75−z)/25 ; 50 &lt; z &lt; 75<br><br>
        α = <b>${a.dipertimbangkan.toFixed(5)}</b></div></div>
    <div class="fzm-fbox"><h4 style="color:#1B6B3A">🟢 Direkomendasikan — Trapesium Kanan<br><small>Titik: 60 – 80 – 100</small></h4>
      <div class="fzm-ftxt">μ<sub>Direkomen.</sub>(z) =<br>
        &nbsp; 0 &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;; z ≤ 60<br>
        &nbsp; (z−60)/20 ; 60 &lt; z &lt; 80<br>
        &nbsp; 1 &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;; z ≥ 80<br><br>
        α = <b>${a.direkomendasikan.toFixed(5)}</b></div></div>`;

  // ── EA / EM numerical integration ────────────────────────────────
  let eaD=0,eaP=0,eaR=0,eaTot=0,emD=0,emP=0,emR=0,emTot=0;
  xa.forEach(x=>{
    const mD=Math.min(a.ditolak,fz.outD(x));
    const mP=Math.min(a.dipertimbangkan,fz.outP(x));
    const mR=Math.min(a.direkomendasikan,fz.outR(x));
    const mA=Math.max(mD,mP,mR);
    eaD+=mD*step; eaP+=mP*step; eaR+=mR*step;
    emD+=x*mD*step; emP+=x*mP*step; emR+=x*mR*step;
    eaTot+=mA*step; emTot+=x*mA*step;
  });
  const f=v=>v.toFixed(4);

  document.getElementById('defuzz-area-table').innerHTML=`
    <table class="fzm-tbl">
      <tr><th>Himpunan Output</th><th>α (Alpha Max)</th><th>Batas Daerah</th><th>Luas (EA)</th><th>Momen (EM)</th></tr>
      <tr><td style="color:#DC2626;font-weight:600">Ditolak</td><td>${a.ditolak.toFixed(5)}</td><td>0 – 35</td><td>${f(eaD)}</td><td>${f(emD)}</td></tr>
      <tr><td style="color:#D97706;font-weight:600">Dipertimbangkan</td><td>${a.dipertimbangkan.toFixed(5)}</td><td>25 – 75</td><td>${f(eaP)}</td><td>${f(emP)}</td></tr>
      <tr><td style="color:#1B6B3A;font-weight:600">Direkomendasikan</td><td>${a.direkomendasikan.toFixed(5)}</td><td>60 – 100</td><td>${f(eaR)}</td><td>${f(emR)}</td></tr>
      <tr style="background:#EFF6FF;font-weight:700"><td colspan="3">Total Agregasi MAX</td><td>${f(eaTot)}</td><td>${f(emTot)}</td></tr>
    </table>`;

  // ── Momen 5 titik sampel ──────────────────────────────────────────
  const samples=[0,25,50,75,100];
  let rows='';
  samples.forEach((z,i)=>{
    const mD=+Math.min(a.ditolak,fz.outD(z)).toFixed(5);
    const mP=+Math.min(a.dipertimbangkan,fz.outP(z)).toFixed(5);
    const mR=+Math.min(a.direkomendasikan,fz.outR(z)).toFixed(5);
    const mA=+Math.max(mD,mP,mR).toFixed(5);
    rows+=`<tr>
      <td style="font-weight:700">Momen ${i+1} &nbsp;(z = ${z})</td>
      <td>${mD}</td><td>${mP}</td><td>${mR}</td>
      <td style="color:#6366F1;font-weight:700">${mA}</td>
      <td style="font-weight:700">${(z*mA).toFixed(5)}</td>
    </tr>`;
  });
  document.getElementById('defuzz-moment-table').innerHTML=`
    <table class="fzm-tbl">
      <tr><th>Titik Sampel</th><th style="color:#DC2626">μ Ditolak</th><th style="color:#D97706">μ Dipertimb.</th>
          <th style="color:#1B6B3A">μ Direkomen.</th><th style="color:#6366F1">μ Agregasi</th><th>z × μ</th></tr>
      ${rows}
    </table>`;

  // ── Centroid box ──────────────────────────────────────────────────
  const computedCt=eaTot>0?(emTot/eaTot):0;
  document.getElementById('defuzz-centroid').innerHTML=`
    <div class="fzm-ctbox">
      <h4>Rumus Defuzzifikasi Centroid (CoA)</h4>
      <div class="cv">X* = ${ct}%</div>
      <div class="cf">X* = EM / EA = ${f(emTot)} / ${f(eaTot)} = <b>${computedCt.toFixed(4)}</b> ≈ ${ct}%</div>
    </div>`;
}
