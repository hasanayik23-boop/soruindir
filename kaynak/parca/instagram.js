/* Soruyu Instagram görseline çevirir (yalnızca yönetici/editör). Görsel tarayıcıda çizilir; site dışına veri gönderilmez. */
(function () {
  if (window.OSCIG) return;
  var C = window.OSCIG_CFG || {};
  var W = 1080, MARJ = 84, MAVI = '#2B4BAB', KIRMIZI = '#A60000', MUREK = '#13304F', GRI = '#5B7189';
  var FONT = '"Figtree","Segoe UI",Roboto,Helvetica,Arial,sans-serif';
  var UST = { '0': '⁰', '1': '¹', '2': '²', '3': '³', '4': '⁴', '5': '⁵', '6': '⁶', '7': '⁷', '8': '⁸', '9': '⁹', '+': '⁺', '-': '⁻', '−': '⁻', '=': '⁼', '(': '⁽', ')': '⁾', 'n': 'ⁿ', 'x': 'ˣ' };
  var ALT = { '0': '₀', '1': '₁', '2': '₂', '3': '₃', '4': '₄', '5': '₅', '6': '₆', '7': '₇', '8': '₈', '9': '₉', '+': '₊', '-': '₋', '=': '₌', '(': '₍', ')': '₎' };
  function cevir(t, m) { return t.split('').map(function (c) { return m[c] || c; }).join(''); }

  /* ---------- HTML -> parçalar: {t, b, u} | {br} | {img} ---------- */
  function parcala(el) {
    var out = [];
    function yuru(n, b, u) {
      if (n.nodeType === 3) { var t = n.nodeValue.replace(/\s+/g, ' '); if (t) out.push({ t: t, b: b, u: u }); return; }
      if (n.nodeType !== 1) return;
      var tag = n.tagName, st = window.getComputedStyle ? getComputedStyle(n) : null;
      if (/^(SCRIPT|STYLE|BUTTON|TEXTAREA|INPUT|NOSCRIPT)$/.test(tag) || (st && st.display === 'none')) return;
      if (tag === 'IMG') { if (n.src) out.push({ img: n.src }); return; }
      if (tag === 'BR') { out.push({ br: 1 }); return; }
      if (tag === 'SUP' || tag === 'SUB') { out.push({ t: cevir(n.textContent, tag === 'SUP' ? UST : ALT), b: b, u: u }); return; }
      var blok = /^(P|DIV|LI|TR|H\d|UL|OL|TABLE|BLOCKQUOTE)$/.test(tag);
      var bb = b || tag === 'B' || tag === 'STRONG' || (st && parseInt(st.fontWeight, 10) >= 650);
      var uu = u || tag === 'U' || (st && /underline/.test(st.textDecorationLine || st.textDecoration || ''));
      if (blok) out.push({ br: 1 });
      if (tag === 'LI') out.push({ t: '• ', b: bb, u: false });
      for (var i = 0; i < n.childNodes.length; i++) {
        yuru(n.childNodes[i], bb, uu);
        if (tag === 'TR' && n.childNodes[i].nodeType === 1 && i < n.childNodes.length - 1) out.push({ t: '  |  ', b: false, u: false });
      }
      if (blok) out.push({ br: 1 });
    }
    yuru(el, false, false);
    // baştaki/sondaki ve art arda satır sonlarını sadeleştir
    var s = [], onceBr = true;
    out.forEach(function (p) { if (p.br) { if (!onceBr) s.push(p); onceBr = true; } else if (p.t !== undefined && !p.t.trim() && onceBr) { } else { s.push(p); onceBr = !!p.img; } });
    while (s.length && s[s.length - 1].br) s.pop();
    return s;
  }
  function soruOku(kok) {
    var q = { konu: '', par: null, kok: null, sec: [] };
    var k = kok.querySelector('.osc-ex-konu'); if (k) q.konu = k.textContent.trim();
    var p = kok.querySelector('.osc-q-paragraph'); if (p) q.par = parcala(p);
    var r = kok.querySelector('.osc-q-root'); if (r) q.kok = parcala(r);
    kok.querySelectorAll('.osc-opt-btn').forEach(function (b) {
      var h = b.querySelector('.osc-opt-char'), t = b.querySelector('.osc-opt-text');
      if (h && t) q.sec.push({ h: h.textContent.trim(), p: parcala(t) });
    });
    return q;
  }
  function duzMetin(ps) { return (ps || []).map(function (p) { return p.br ? '\n' : p.img ? '' : p.t; }).join('').replace(/[ \t]+\n/g, '\n').replace(/\n{2,}/g, '\n').trim(); }

  /* ---------- görselleri yükle (aynı alan adı; değilse CORS ile) ---------- */
  function resimYukle(src) {
    return new Promise(function (ok) {
      var i = new Image(); i.crossOrigin = 'anonymous';
      i.onload = function () { ok(i); }; i.onerror = function () { ok(null); };
      i.src = src;
    });
  }
  function resimler(q) {
    var l = [];
    [q.par, q.kok].concat(q.sec.map(function (s) { return s.p; })).forEach(function (ps) { (ps || []).forEach(function (p) { if (p.img) l.push(p); }); });
    return Promise.all(l.map(function (p) { return resimYukle(p.img).then(function (i) { p.el = i; }); }));
  }

  /* ---------- satırlara böl ve yerleşim ---------- */
  function font(ctx, f, b) { ctx.font = (b ? '700 ' : '500 ') + f + 'px ' + FONT; }
  // ps: parçalar, gen: genişlik, f: yazı boyu; döner: [{tip:'satir', kel:[{t,b,u,x}], h} | {tip:'img', el, w, h}]
  function diz(ctx, ps, gen, f, imgMax) {
    var satirlar = [], cur = [], x = 0, lh = Math.round(f * 1.38);
    function bitir(zorla) { if (cur.length || zorla) satirlar.push({ tip: 'satir', kel: cur, h: lh }); cur = []; x = 0; }
    (ps || []).forEach(function (p) {
      if (p.br) { bitir(true); return; }
      if (p.img) {
        bitir(false); if (!p.el) return;
        var w = p.el.naturalWidth, h = p.el.naturalHeight, o = Math.min(gen / w, imgMax / h, 2.2);
        satirlar.push({ tip: 'img', el: p.el, w: w * o, h: h * o + f * 0.5 }); return;
      }
      font(ctx, f, p.b);
      p.t.split(/(\s+)/).forEach(function (w) {
        if (!w) return;
        var bos = /^\s+$/.test(w); if (bos && !cur.length) return;
        var ww = ctx.measureText(bos ? ' ' : w).width;
        if (!bos && x + ww > gen && cur.length) { while (cur.length && /^\s+$/.test(cur[cur.length - 1].t)) cur.pop(); bitir(false); }
        if (!bos && ww > gen) { // çok uzun kelime: harf harf kır
          w.split('').forEach(function (c) { var cw = ctx.measureText(c).width; if (x + cw > gen) bitir(false); cur.push({ t: c, b: p.b, u: p.u, x: x, w: cw }); x += cw; }); return;
        }
        cur.push({ t: bos ? ' ' : w, b: p.b, u: p.u, x: x, w: ww }); x += ww;
      });
    });
    bitir(false);
    // boş satır yığılmasını önle
    return satirlar.filter(function (s, i) { return !(s.tip === 'satir' && !s.kel.length && (i === 0 || (satirlar[i - 1].tip === 'satir' && !satirlar[i - 1].kel.length))); });
  }
  function yukseklik(l) { return l.reduce(function (a, s) { return a + (s.tip === 'satir' && !s.kel.length ? s.h * 0.45 : s.h); }, 0); }

  // içerik bloklarını hazırla (f yazı boyunda)
  function bloklar(ctx, q, f, alanH) {
    var gen = W - MARJ * 2, b = [], imgMax = alanH * 0.42;
    if (q.par && q.par.length) { var l = diz(ctx, q.par, gen - 48, f * 0.92, imgMax); b.push({ tip: 'par', l: l, h: yukseklik(l) + 44, f: f * 0.92 }); }
    if (q.kok && q.kok.length) { var k = diz(ctx, q.kok, gen, f, imgMax); b.push({ tip: 'kok', l: k, h: yukseklik(k) + f * 0.6, f: f }); }
    q.sec.forEach(function (s) {
      var g = gen - f * 2.6 - 34, l = diz(ctx, s.p, g, f * 0.95, imgMax * 0.6);
      b.push({ tip: 'sec', harf: s.h, h: 0, l: l, hh: Math.max(yukseklik(l), f * 1.9) + 26, f: f * 0.95 });
    });
    b.forEach(function (x) { if (x.tip === 'sec') x.h = x.hh + 14; });
    return b;
  }

  /* ---------- çizim ---------- */
  function yuvarlak(ctx, x, y, w, h, r) { ctx.beginPath(); ctx.moveTo(x + r, y); ctx.arcTo(x + w, y, x + w, y + h, r); ctx.arcTo(x + w, y + h, x, y + h, r); ctx.arcTo(x, y + h, x, y, r); ctx.arcTo(x, y, x + w, y, r); ctx.closePath(); }
  function satirCiz(ctx, l, x, y, f, renk) {
    l.forEach(function (s) {
      if (s.tip === 'img') { ctx.drawImage(s.el, x, y, s.w, s.h - f * 0.5); y += s.h; return; }
      if (!s.kel.length) { y += s.h * 0.45; return; }
      s.kel.forEach(function (k) {
        font(ctx, f, k.b); ctx.fillStyle = renk; ctx.fillText(k.t, x + k.x, y + f);
        if (k.u && k.t.trim()) { ctx.fillRect(x + k.x, y + f + f * 0.14, k.w, Math.max(2, f * 0.07)); }
      });
      y += s.h;
    });
    return y;
  }
  function marka(ctx, x, y, f, hiza) {
    ctx.font = '800 ' + f + 'px ' + FONT; ctx.textBaseline = 'alphabetic';
    var a = ctx.measureText('soru').width, b = ctx.measureText('indir').width; ctx.font = '700 ' + f * 0.62 + 'px ' + FONT; var c = ctx.measureText('.net').width;
    var top = a + b + c + 4; if (hiza === 'orta') x -= top / 2; else if (hiza === 'sag') x -= top;
    ctx.font = '800 ' + f + 'px ' + FONT; ctx.fillStyle = MAVI; ctx.fillText('soru', x, y); ctx.fillStyle = KIRMIZI; ctx.fillText('indir', x + a, y);
    ctx.font = '700 ' + f * 0.62 + 'px ' + FONT; ctx.fillStyle = GRI; ctx.fillText('.net', x + a + b + 4, y);
  }
  function arka(ctx, H) {
    var g = ctx.createLinearGradient(0, 0, W, H); g.addColorStop(0, '#EAF1FF'); g.addColorStop(0.55, '#F7FAFF'); g.addColorStop(1, '#FFF1F1');
    ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
    ctx.fillStyle = 'rgba(43,75,171,.07)'; ctx.beginPath(); ctx.arc(W - 40, 70, 210, 0, 7); ctx.fill();
    ctx.fillStyle = 'rgba(166,0,0,.05)'; ctx.beginPath(); ctx.arc(40, H - 60, 240, 0, 7); ctx.fill();
  }
  // tek görsel: bloklar sırayla; dön: canvas
  function sayfa(q, bl, f, o) {
    var H = o.H, cv = document.createElement('canvas'); cv.width = W; cv.height = H; var ctx = cv.getContext('2d');
    arka(ctx, H);
    // üst bant
    marka(ctx, MARJ, o.ustY + 58, 58, 'sol');
    var etiket = String(o.etiket || ''); ctx.font = '700 27px ' + FONT; if (ctx.measureText(etiket).width > 470) { while (etiket.length > 4 && ctx.measureText(etiket + '…').width > 470) etiket = etiket.slice(0, -1); etiket = etiket.replace(/\s+\S*$/, '') + '…'; }
    if (etiket) { ctx.font = '700 27px ' + FONT; var ew = ctx.measureText(etiket).width + 40; yuvarlak(ctx, W - MARJ - ew, o.ustY + 14, ew, 54, 27); ctx.fillStyle = '#fff'; ctx.fill(); ctx.strokeStyle = '#D6E2F5'; ctx.lineWidth = 2; ctx.stroke(); ctx.fillStyle = MAVI; ctx.fillText(etiket, W - MARJ - ew + 20, o.ustY + 51); }
    // kart
    var kx = MARJ - 34, ky = o.ustY + 104, kw = W - (MARJ - 34) * 2, kh = H - ky - o.altH;
    ctx.save(); ctx.shadowColor = 'rgba(19,48,79,.12)'; ctx.shadowBlur = 40; ctx.shadowOffsetY = 14; yuvarlak(ctx, kx, ky, kw, kh, 36); ctx.fillStyle = '#fff'; ctx.fill(); ctx.restore();
    // soru rozeti
    var y = ky + 34; ctx.font = '800 26px ' + FONT; var sr = (o.no ? 'SORU ' + o.no : 'SORU') + (o.devam ? ' (devamı)' : ''), sw = ctx.measureText(sr).width + 36;
    yuvarlak(ctx, MARJ, y, sw, 48, 24); ctx.fillStyle = MAVI; ctx.fill(); ctx.fillStyle = '#fff'; ctx.fillText(sr, MARJ + 18, y + 34);
    if (q.konu && !o.devam) { ctx.font = '600 25px ' + FONT; ctx.fillStyle = GRI; var kt = q.konu.length > 48 ? q.konu.slice(0, 47) + '…' : q.konu; ctx.fillText(kt, MARJ + sw + 18, y + 33); }
    y += 48 + 30;
    // içerik dikey ortalama (az içerikte)
    var topH = bl.reduce(function (a, b) { return a + b.h; }, 0), bos = (ky + kh - 40) - y - topH; if (bos > 0) y += Math.min(bos / 2, 140);
    bl.forEach(function (b) {
      if (b.tip === 'par') { yuvarlak(ctx, MARJ, y, W - MARJ * 2, b.h - 22, 22); ctx.fillStyle = '#F3F7FD'; ctx.fill(); ctx.fillStyle = MAVI; ctx.fillRect(MARJ, y + 16, 6, b.h - 54); satirCiz(ctx, b.l, MARJ + 30, y + 14, b.f, '#2A4058'); y += b.h; }
      else if (b.tip === 'kok') { satirCiz(ctx, b.l, MARJ, y, b.f, MUREK); y += b.h; }
      else if (b.tip === 'sec') {
        yuvarlak(ctx, MARJ, y, W - MARJ * 2, b.hh, 20); ctx.fillStyle = '#FAFCFF'; ctx.fill(); ctx.strokeStyle = '#DCE6F3'; ctx.lineWidth = 2; ctx.stroke();
        var r = b.f * 0.95, cx = MARJ + 18 + r, cy = y + b.hh / 2; ctx.beginPath(); ctx.arc(cx, cy, r, 0, 7); ctx.fillStyle = '#EAF0FB'; ctx.fill(); ctx.strokeStyle = MAVI; ctx.lineWidth = 3; ctx.stroke();
        ctx.font = '800 ' + b.f + 'px ' + FONT; ctx.fillStyle = MAVI; ctx.textAlign = 'center'; ctx.fillText(b.harf, cx, cy + b.f * 0.36); ctx.textAlign = 'left';
        var ih = yukseklik(b.l); satirCiz(ctx, b.l, MARJ + 18 + r * 2 + 22, y + (b.hh - ih) / 2 - b.f * 0.12, b.f, MUREK); y += b.h;
      }
    });
    // filigran
    ctx.save(); ctx.translate(W / 2, ky + kh / 2); ctx.rotate(-0.42); ctx.globalAlpha = 0.045; marka(ctx, 0, 0, 150, 'orta'); ctx.restore();
    // alt bant
    var ay = H - o.altH + 30;
    ctx.font = '800 36px ' + FONT; ctx.fillStyle = MUREK; ctx.textAlign = 'center'; ctx.fillText(o.altYazi, W / 2, ay + 38);
    ctx.font = '600 27px ' + FONT; ctx.fillStyle = GRI; ctx.fillText(o.altYazi2, W / 2, ay + 84); ctx.textAlign = 'left';
    if (o.sayfa) { ctx.font = '700 24px ' + FONT; ctx.fillStyle = GRI; ctx.textAlign = 'right'; ctx.fillText(o.sayfa, W - MARJ, ay + 84); ctx.textAlign = 'left'; }
    return cv;
  }
  function uret(q, o) {
    var H = o.hikaye ? 1920 : 1350, ustY = o.hikaye ? 150 : 46, altH = o.hikaye ? 300 : 150;
    var ctx = document.createElement('canvas').getContext('2d');
    var kartIc = function () { return H - (ustY + 104) - altH - 34 - 78 - 40; };
    var alan = kartIc(), f, bl;
    for (f = o.hikaye ? 58 : 48; f >= 26; f -= 2) { bl = bloklar(ctx, q, f, alan); if (bl.reduce(function (a, b) { return a + b.h; }, 0) <= alan) break; }
    var ortak = { H: H, ustY: ustY, altH: altH, etiket: o.etiket, no: o.no, altYazi: q.sec.length ? 'Cevabın hangisi? Yorumlara yaz 👇' : 'Cevabını yorumlara yaz 👇', altYazi2: 'Binlerce soru ve test ücretsiz: soruindir.net' };
    if (bl.reduce(function (a, b) { return a + b.h; }, 0) <= alan) return [sayfa(q, bl, f, ortak)];
    // sığmıyor: sayfalara böl (ör. 1. görsel paragraf + soru, 2. görsel şıklar)
    f = 32; bl = bloklar(ctx, q, f, alan); var sayfalar = [[]], h = 0;
    bl.forEach(function (b) { if (h + b.h > alan && sayfalar[sayfalar.length - 1].length) { sayfalar.push([]); h = 0; } sayfalar[sayfalar.length - 1].push(b); h += b.h; });
    return sayfalar.map(function (s, i) {
      var son = i === sayfalar.length - 1;
      return sayfa(q, s, f, Object.assign({}, ortak, { devam: i > 0, sayfa: (i + 1) + '/' + sayfalar.length, altYazi: son ? ortak.altYazi : 'Devamı sonraki görselde ➜', altYazi2: son ? ortak.altYazi2 : 'soruindir.net' }));
    });
  }

  /* ---------- açıklama (caption) ---------- */
  function etiketler(baslik, konu) {
    var t = (baslik + ' ' + konu).toLocaleLowerCase('tr-TR'), h = ['#soruindir', '#soruçöz', '#test'];
    var m = { 'lgs': '#lgs', 'yks': '#yks', 'tyt': '#tyt', 'ayt': '#ayt', 'kpss': '#kpss', 'matematik': '#matematik', 'türkçe': '#türkçe', 'fen': '#fenbilimleri', 'sosyal': '#sosyalbilgiler', 'ingilizce': '#ingilizce', 'tarih': '#tarih', 'coğrafya': '#coğrafya', 'fizik': '#fizik', 'kimya': '#kimya', 'biyoloji': '#biyoloji', 'edebiyat': '#edebiyat', 'din kültürü': '#dinkültürü', 'hayat bilgisi': '#hayatbilgisi', 'inkılap': '#inkılaptarihi', 'geometri': '#geometri' };
    Object.keys(m).forEach(function (k) { if (t.indexOf(k) > -1 && h.indexOf(m[k]) < 0) h.push(m[k]); });
    var s = t.match(/(\d{1,2})\.\s*sınıf/); if (s) h.push('#' + s[1] + 'sınıf');
    h.push('#eğitim', '#öğretmen', '#öğrenci'); return h.join(' ');
  }
  function aciklama(q, o) {
    var s = (o.etiket ? o.etiket + ' · ' : '') + 'Soru ' + (o.no || '') + '\n\n';
    var p = duzMetin(q.par), k = duzMetin(q.kok);
    if (p) s += p + '\n\n'; if (k) s += k + '\n\n';
    q.sec.forEach(function (x) { s += x.h + ') ' + (duzMetin(x.p) || '(görsel)') + '\n'; });
    s += '\n' + (q.sec.length ? 'Sence cevap hangisi? Yorumlara yaz 👇' : 'Cevabını yorumlara yaz 👇') + '\nBinlerce ücretsiz test ve soru: soruindir.net (bağlantı profilde)\n\n' + etiketler(o.etiket || '', q.konu || '');
    return s.length > 2150 ? s.slice(0, 2100) + '…' : s;
  }

  /* ---------- pencere ---------- */
  var stilEk = false;
  function stil() {
    if (stilEk) return; stilEk = true; var st = document.createElement('style');
    st.textContent = '.oscig-ort{position:fixed;inset:0;background:rgba(10,20,40,.6);z-index:999999;display:flex;align-items:center;justify-content:center;padding:14px;font-family:' + FONT + '}'
      + '.oscig{background:#fff;border-radius:22px;max-width:980px;width:100%;max-height:96vh;overflow:auto;display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:20px;padding:20px;box-shadow:0 30px 80px -20px rgba(0,0,0,.5)}'
      + '.oscig-on{display:flex;gap:10px;overflow-x:auto;scroll-snap-type:x mandatory}.oscig-on img{width:100%;min-width:100%;height:auto;border-radius:12px;border:1px solid #E3EBF3;scroll-snap-align:start}'
      + '.oscig h3{margin:0 0 6px!important;font-size:20px;color:#13304F}.oscig p{margin:0 0 10px!important;font-size:13.5px;color:#5B7189;line-height:1.5}'
      + '.oscig-b{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;border:0;border-radius:12px;padding:13px 14px;margin:0 0 8px;font-weight:700;font-size:15px;cursor:pointer;background:#EEF3FB;color:#13304F;font-family:inherit}'
      + '.oscig-b.ana{background:linear-gradient(135deg,#F58529,#DD2A7B 50%,#8134AF);color:#fff}.oscig-b.yay{background:#2B4BAB;color:#fff}.oscig-b:disabled{opacity:.6;cursor:wait}'
      + '.oscig-sek{display:flex;gap:6px;margin:0 0 12px}.oscig-sek button{flex:1;border:1px solid #DCE6F3;background:#fff;border-radius:10px;padding:8px;font-weight:700;cursor:pointer;font-family:inherit;color:#46607A}.oscig-sek button.ak{background:#13304F;color:#fff;border-color:#13304F}'
      + '.oscig textarea{width:100%;box-sizing:border-box;min-height:150px;border:1px solid #DCE6F3;border-radius:12px;padding:10px;font:13px/1.5 ' + FONT + ';color:#13304F;margin:0 0 8px;resize:vertical}'
      + '.oscig-msj{font-size:13.5px;font-weight:600;margin:4px 0 0;min-height:18px}.oscig-kapat{float:right;border:0;background:none;font-size:26px;line-height:1;cursor:pointer;color:#5B7189}'
      + '@media(max-width:760px){.oscig{grid-template-columns:1fr;padding:14px}}';
    document.head.appendChild(st);
  }
  function blob(cv, tip) { return new Promise(function (ok) { cv.toBlob(function (b) { ok(b); }, tip, 0.93); }); }

  window.OSCIG = {
    ac: function (kok, no, etiket) {
      if (!kok) return; stil();
      var q = soruOku(kok);
      if (!(q.kok && q.kok.length) && !(q.par && q.par.length)) { alert('Soru bulunamadı.'); return; }
      var o = { no: String(no || '').trim(), etiket: String(etiket || '').trim(), hikaye: false }, gorseller = [];
      var ort = document.createElement('div'); ort.className = 'oscig-ort';
      ort.innerHTML = '<div class="oscig"><div><div class="oscig-on"></div></div><div><button class="oscig-kapat" aria-label="Kapat">×</button><h3>📸 Instagram görseli</h3><p>Görsel bu tarayıcıda hazırlanır. Telefonda “Paylaş” ile doğrudan Instagram’ı seçebilirsiniz.</p>'
        + '<div class="oscig-sek"><button data-t="0" class="ak">Gönderi 4:5</button><button data-t="1">Hikâye 9:16</button></div>'
        + '<button class="oscig-b ana" data-i="paylas">📲 Paylaş (Instagram)</button><button class="oscig-b" data-i="indir">⬇️ Görseli indir</button>'
        + (C.yayin ? '<button class="oscig-b yay" data-i="yayinla">🚀 Instagram’da hemen yayınla</button>' : '')
        + '<textarea aria-label="Açıklama"></textarea><button class="oscig-b" data-i="kopya">📋 Açıklamayı kopyala</button><div class="oscig-msj"></div>'
        + (C.yayin ? '' : (C.ayar ? '<p style="margin-top:8px!important">Tek tıkla otomatik yayın için <a href="' + C.ayar + '" target="_blank">Instagram bağlantısını kurun</a>.</p>' : '')) + '</div></div>';
      document.body.appendChild(ort);
      var $ = function (s) { return ort.querySelector(s); }, msj = function (t, r) { var m = $('.oscig-msj'); m.textContent = t; m.style.color = r || '#15803D'; };
      $('textarea').value = aciklama(q, o);
      function ciz() {
        var on = $('.oscig-on'); on.innerHTML = '<p>Hazırlanıyor…</p>';
        return resimler(q).then(function () { return document.fonts && document.fonts.ready; }).then(function () {
          gorseller = uret(q, o); on.innerHTML = '';
          gorseller.forEach(function (c) { var i = new Image(); try { i.src = c.toDataURL('image/jpeg', 0.85); } catch (e) { msj('Bir görsel başka bir siteden geldiği için eklenemedi.', '#B91C1C'); } on.appendChild(i); });
          if (gorseller.length > 1) msj(gorseller.length + ' görsel hazırlandı (kaydırmalı gönderi).', '#46607A');
        });
      }
      ciz();
      ort.addEventListener('click', function (e) {
        if (e.target === ort || e.target.classList.contains('oscig-kapat')) { ort.remove(); return; }
        var t = e.target.closest('[data-t]'); if (t) { ort.querySelectorAll('[data-t]').forEach(function (b) { b.classList.toggle('ak', b === t); }); o.hikaye = t.dataset.t === '1'; ciz(); return; }
        var b = e.target.closest('[data-i]'); if (!b) return; var is = b.dataset.i, ad = 'soruindir-soru-' + (o.no || 'x');
        if (is === 'kopya') { var ta = $('textarea'); (navigator.clipboard ? navigator.clipboard.writeText(ta.value) : Promise.reject()).then(function () { msj('Açıklama kopyalandı.'); }, function () { ta.select(); document.execCommand('copy'); msj('Açıklama kopyalandı.'); }); return; }
        if (is === 'indir') { gorseller.forEach(function (c, i) { blob(c, 'image/jpeg').then(function (bl) { var a = document.createElement('a'); a.href = URL.createObjectURL(bl); a.download = ad + (gorseller.length > 1 ? '-' + (i + 1) : '') + '.jpg'; document.body.appendChild(a); a.click(); a.remove(); }); }); msj('İndirildi. Açıklamayı da kopyalamayı unutmayın.'); return; }
        if (is === 'paylas') {
          Promise.all(gorseller.map(function (c, i) { return blob(c, 'image/jpeg').then(function (bl) { return new File([bl], ad + '-' + (i + 1) + '.jpg', { type: 'image/jpeg' }); }); })).then(function (fs) {
            var ta = $('textarea'); try { navigator.clipboard && navigator.clipboard.writeText(ta.value); } catch (e) {}
            if (navigator.canShare && navigator.canShare({ files: fs })) navigator.share({ files: fs }).then(function () { msj('Paylaşıldı. Açıklama panoya kopyalandı; Instagram’da yapıştırın.'); }, function () {});
            else msj('Bu tarayıcı doğrudan paylaşımı desteklemiyor: görseli indirip Instagram’a yükleyin (telefonda Chrome/Safari ile “Paylaş” çalışır).', '#B45309');
          }); return;
        }
        if (is === 'yayinla') {
          if (!confirm((o.hikaye ? 'Hikâye' : 'Gönderi') + ' Instagram hesabınızda hemen yayımlanacak. Emin misiniz?')) return;
          b.disabled = true; msj('Yükleniyor ve yayınlanıyor… (20–60 sn sürebilir)', '#46607A');
          var fd = new FormData(); fd.append('action', 'osc_ig_yayinla'); fd.append('nonce', C.nonce); fd.append('hikaye', o.hikaye ? 1 : 0); fd.append('aciklama', $('textarea').value);
          Promise.all(gorseller.map(function (c) { return blob(c, 'image/jpeg'); })).then(function (bl) {
            bl.forEach(function (x, i) { fd.append('g' + i, x, 'g' + i + '.jpg'); });
            return fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
          }).then(function (j) { b.disabled = false; if (j && j.success) msj('Yayınlandı ✓ ' + (j.data && j.data.link ? '' : ''), '#15803D'); else msj((j && j.data) || 'Yayınlanamadı.', '#B91C1C'); if (j && j.success && j.data && j.data.link) { var a = document.createElement('a'); a.href = j.data.link; a.target = '_blank'; a.textContent = ' Gönderiyi aç ↗'; $('.oscig-msj').appendChild(a); } })
            .catch(function () { b.disabled = false; msj('Bağlantı hatası.', '#B91C1C'); });
        }
      });
    },
    // test ve dışarıdan kullanım için
    _uret: function (kok, o) { var q = soruOku(kok); return resimler(q).then(function () { return uret(q, o || {}); }); },
    _aciklama: function (kok, o) { return aciklama(soruOku(kok), o || {}); }
  };
})();
