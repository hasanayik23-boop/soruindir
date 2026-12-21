/* Online testten seslendirmeli soru-cevap videosu (yalnızca yöneticiler). Video tarayıcıda çizilir ve kaydedilir. */
(function () {
  if (window.OSCVID || !window.OSCIG || !OSCIG._p) return;
  var P = OSCIG._p, C = window.OSCVID_CFG || {}, FONT = P.FONT, MAVI = '#2B4BAB', KIRMIZI = '#A60000', MUREK = '#13304F', GRI = '#5B7189', YESIL = '#22A06B';
  var HARF = 'ABCDE';

  /* ---------- matematiği okunuşa çevir ---------- */
  var UST = { '⁰': '0', '¹': '1', '²': '2', '³': '3', '⁴': '4', '⁵': '5', '⁶': '6', '⁷': '7', '⁸': '8', '⁹': '9', '⁻': '-', '⁺': '+', 'ⁿ': 'n' };
  function okunus(t) {
    t = String(t || '').replace(/\s+/g, ' ').trim();
    t = t.replace(/([0-9a-zA-ZçğıöşüÇĞİÖŞÜ)\]])\s*([⁻⁺]?[⁰¹²³⁴⁵⁶⁷⁸⁹ⁿ]+)/g, function (m, a, u) {
      var s = u.split('').map(function (c) { return UST[c]; }).join('');
      return a + ' üzeri ' + s.replace(/^-/, 'eksi ').replace(/^\+/, 'artı ');
    });
    t = t.replace(/√\s*\(?([0-9]+)\)?/g, 'karekök $1').replace(/(\d)\s*\/\s*(\d)/g, '$1 bölü $2')
         .replace(/\s*×\s*/g, ' çarpı ').replace(/\s*÷\s*/g, ' bölü ').replace(/\s*=\s*/g, ' eşittir ').replace(/%\s*(\d+)/g, 'yüzde $1')
         .replace(/(^|[\s(])[−-]\s*(?=[0-9(])/g, '$1eksi ').replace(/\s[−-]\s/g, ' eksi ').replace(/\s\+\s/g, ' artı ')
         .replace(/[→⇒]/g, ', ').replace(/\s*≤\s*/g, ' küçük eşit ').replace(/\s*≥\s*/g, ' büyük eşit ').replace(/\s*<\s*/g, ' küçüktür ').replace(/\s*>\s*/g, ' büyüktür ')
         .replace(/[_*#]/g, ' ');
    return t.replace(/\s+/g, ' ').trim();
  }
  function duz(html) { var d = document.createElement('div'); d.innerHTML = String(html || ''); d.querySelectorAll('sup').forEach(function (s) { s.textContent = s.textContent.split('').map(function (c) { return '⁰¹²³⁴⁵⁶⁷⁸⁹'['0123456789'.indexOf(c)] || (c === '-' || c === '−' ? '⁻' : c); }).join(''); }); return (d.textContent || '').replace(/\s+/g, ' ').trim(); }
  function parcalaHtml(html) {
    var d = document.createElement('div'); d.style.cssText = 'position:fixed;left:-9999px;top:0;width:900px'; d.innerHTML = String(html || ''); document.body.appendChild(d);
    var p = P.parcala(d); d.remove(); return p;
  }

  /* ---------- seslendirme (sunucu: Google Cloud ya da Gemini; dosyalar önbelleğe alınır) ---------- */
  var actx, HAZIR = {};
  function bekle(sn, ilerle, on) { return new Promise(function (ok) { var k = sn; (function t() { if (k <= 0) return ok(); ilerle && ilerle(on + k + ' sn…'); k--; setTimeout(t, 1000); })(); }); }
  /** tek metni seslendir (aynı metin için tek istek; sunucu da dosyayı saklar) */
  function ses(metin, ilerle) {
    if (HAZIR[metin]) return HAZIR[metin];
    var dene = 0;
    function iste() {
      var fd = new FormData(); fd.append('action', 'osc_video_ses'); fd.append('nonce', C.nonce); fd.append('metin', metin);
      return fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        if (j && j.success) return fetch(j.data.url).then(function (r) { return r.arrayBuffer(); }).then(function (b) { return actx.decodeAudioData(b); });
        var m = (j && j.data) || 'Seslendirme yapılamadı.', bs = /\[bekle:(\d+)\]/.exec(m);
        if (/kota doldu|429/i.test(m) && !/limit 0|ücretsiz kota yok/i.test(m) && dene < 8) { dene++; return bekle(bs ? Math.min(90, +bs[1] + 2) : 20, ilerle, 'Seslendirme dakikalık sınıra takıldı, bekleniyor: ').then(iste); }
        throw new Error(m.replace(/\s*\[bekle:\d+\]/, ''));
      });
    }
    var pr = iste(); HAZIR[metin] = pr; pr.catch(function () { delete HAZIR[metin]; }); return pr;
  }
  /** metinleri sınırlı eşzamanlılıkla seslendir */
  function hepsi(M, ilerle, bitti) {
    var sonuc = [], sira = 0, n = 0, es = Math.max(1, C.es || 1);
    return new Promise(function (ok, red) {
      var aktif = 0, hata = null;
      function sonraki() {
        if (hata) return; if (sira >= M.length && !aktif) return ok(sonuc);
        while (aktif < es && sira < M.length) (function (i) { aktif++; ses(M[i], ilerle).then(function (a) { sonuc[i] = a; n++; bitti && bitti(n, M.length); aktif--; sonraki(); }, function (e) { hata = e; red(e); }); })(sira++);
      }
      sonraki();
    });
  }

  /* ---------- sahne planı ---------- */
  function plan(V, sesler) {
    var s = [], t = 0, d = function (i) { return sesler[i] ? sesler[i].duration : 0; };
    s.push({ tip: 'giris', b: t, son: t += Math.max(4, d(0) + 0.8), ses: 0 });
    V.sorular.forEach(function (q, i) {
      var oku = d(1 + i * 2), s1 = { tip: 'soru', i: i, b: t, okuma: oku + 0.4, ses: 1 + i * 2 };
      t += s1.okuma + V.sure; s1.son = t; s.push(s1);
      s.push({ tip: 'cevap', i: i, b: t, son: t += Math.max(4.5, d(2 + i * 2) + 1), ses: 2 + i * 2 });
    });
    var so = 1 + V.sorular.length * 2; s.push({ tip: 'son', b: t, son: t += Math.max(5, d(so) + 1), ses: so });
    return { sahne: s, sure: t };
  }
  function metinler(V) {
    var l = [V.baslik + '. ' + V.sorular.length + ' soru var, her biri için ' + V.sure + ' saniyen var. Hazırsan başlıyoruz!'];
    V.sorular.forEach(function (q, i) {
      var o = (i + 1) + '. soru. ' + (q.parD ? q.parD + ' ' : '') + q.kokD + ' ';
      if (V.siklar !== false) o += q.secD.map(function (x, j) { return HARF[j] + ' şıkkı: ' + x + '.'; }).join(' ');
      l.push(okunus(o + ' Süren başladı!'));
      l.push(okunus('Doğru cevap ' + HARF[q.d] + ' şıkkı: ' + q.secD[q.d] + '. ' + (q.cozD || '')));
    });
    l.push('Kaç doğru yaptın? Cevabını yorumlara yaz. Testin tamamını soruindir nokta net sitesinde ücretsiz çözebilirsin. Abone olmayı unutma!');
    return l;
  }

  /* ---------- çizim ---------- */
  function arka(ctx, W, H) {
    var g = ctx.createLinearGradient(0, 0, W, H); g.addColorStop(0, '#EAF1FF'); g.addColorStop(.5, '#F7FAFF'); g.addColorStop(1, '#FFF1F3');
    ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
    ctx.fillStyle = 'rgba(43,75,171,.07)'; ctx.beginPath(); ctx.arc(W - 60, 40, Math.min(W, H) * .42, 0, 7); ctx.fill();
    ctx.fillStyle = 'rgba(166,0,0,.05)'; ctx.beginPath(); ctx.arc(40, H - 40, Math.min(W, H) * .38, 0, 7); ctx.fill();
  }
  function logo(ctx, x, y, h) { if (P.LOGO.naturalWidth) ctx.drawImage(P.LOGO, x, y, h * P.LOGO.naturalWidth / P.LOGO.naturalHeight, h); }
  function ortaYazi(ctx, t, x, y, f, w, renk, maxW) {
    ctx.font = w + ' ' + f + 'px ' + FONT; ctx.fillStyle = renk; ctx.textAlign = 'center';
    var kel = t.split(' '), sat = [], c = '';
    kel.forEach(function (k) { var d = c ? c + ' ' + k : k; if (ctx.measureText(d).width > maxW && c) { sat.push(c); c = k; } else c = d; }); if (c) sat.push(c);
    sat.forEach(function (s, i) { ctx.fillText(s, x, y + i * f * 1.18); }); ctx.textAlign = 'left'; return sat.length * f * 1.18;
  }
  function ust(ctx, W, V, i, cevap, dik) {
    var m = dik ? 60 : 90; logo(ctx, m, dik ? 70 : 50, dik ? 70 : 74);
    // ilerleme noktaları
    var n = V.sorular.length, top = n * 16 + (n - 1) * 12 + 28, x = dik ? W - m - top : W / 2 - top / 2, y = dik ? 105 : 87;
    for (var j = 0; j < n; j++) { var w = j === i ? 44 : 16; ctx.fillStyle = j < i || (j === i && cevap) ? YESIL : (j === i ? MAVI : '#D6E2F5'); P.yuvarlak(ctx, x, y - 8, w, 16, 8); ctx.fill(); x += w + 12; }
    if (!dik) { ctx.font = '700 28px ' + FONT; var et = V.baslik, ew = Math.min(ctx.measureText(et).width + 52, 620); while (ctx.measureText(et).width > 568 && et.length > 5) et = et.slice(0, -2); if (et !== V.baslik) et += '…'; P.yuvarlak(ctx, W - m - ew, 54, ew, 64, 32); ctx.fillStyle = '#fff'; ctx.fill(); ctx.strokeStyle = '#D6E2F5'; ctx.lineWidth = 2; ctx.stroke(); ctx.fillStyle = MAVI; ctx.fillText(et, W - m - ew + 26, 96); }
  }
  // soru kartı yerleşimi (yazı boyunu sığdırır)
  function yerlesim(ctx, q, kw, kh, dik) {
    for (var f = dik ? 56 : 54; f >= 24; f -= 2) {
      var par = q.par && q.par.length ? P.diz(ctx, q.par, kw - 70, f * .78, kh * .3) : null, kok = P.diz(ctx, q.kok, kw - (dik ? 0 : 230), f, kh * .35);
      var kol = dik || q.sec.length < 3 ? 1 : 2, sw = (kw - (kol - 1) * 22) / kol - 120, sec = q.sec.map(function (s) { return P.diz(ctx, s, sw, f * .86, kh * .2); });
      var sh = sec.map(function (l) { return Math.max(P.yukseklik(l), f * 1.5) + 40; }), satir = [];
      for (var i = 0; i < sh.length; i += kol) satir.push(Math.max.apply(null, sh.slice(i, i + kol)));
      var secH = satir.reduce(function (a, b) { return a + b + 20; }, 0);
      var top = (par ? P.yukseklik(par) + 60 : 0) + P.yukseklik(kok) + 40 + secH;
      if (top <= kh || f === 24) return { f: f, par: par, kok: kok, sec: sec, kol: kol, satir: satir, sw: sw, top: top };
    }
  }
  function soruCiz(ctx, W, H, V, q, i, durum) {
    var dik = H > W, m = dik ? 50 : 90, ky = dik ? 220 : 170, kh = H - ky - (dik ? 330 : 150), kw = W - m * 2, ic = dik ? 44 : 60;
    arka(ctx, W, H); ust(ctx, W, V, i, durum.cevap, dik);
    ctx.save(); ctx.shadowColor = 'rgba(19,48,79,.18)'; ctx.shadowBlur = 50; ctx.shadowOffsetY = 18; P.yuvarlak(ctx, m, ky, kw, kh, 40); ctx.fillStyle = '#fff'; ctx.fill(); ctx.restore();
    var L = q._l || (q._l = {}), k = W + 'x' + H; if (!L[k]) L[k] = yerlesim(ctx, q, kw - ic * 2, kh - ic * 2 - (dik ? 190 : 0), dik); var y = yerlesim, Y = L[k];
    var x = m + ic, yy = ky + ic + (dik ? 190 : 0);
    if (Y.par) { var ph = P.yukseklik(Y.par) + 40; P.yuvarlak(ctx, x, yy, kw - ic * 2, ph, 20); ctx.fillStyle = '#F3F7FD'; ctx.fill(); ctx.fillStyle = MAVI; ctx.fillRect(x, yy + 14, 8, ph - 28); P.satirCiz(ctx, Y.par, x + 34, yy + 18, Y.f * .78, '#2A4058'); yy += ph + 20; }
    ctx.save(); P.satirCiz(ctx, Y.kok, x, yy, Y.f, MUREK); ctx.restore(); yy += P.yukseklik(Y.kok) + 40;
    // şıklar kartın altına yaslanır
    var secTop = Y.satir.reduce(function (a, b) { return a + b + 20; }, 0) - 20; yy = Math.max(yy, ky + kh - ic - secTop);
    var sw = (kw - ic * 2 - (Y.kol - 1) * 22) / Y.kol;
    q.sec.forEach(function (s, j) {
      var r = Math.floor(j / Y.kol), c = j % Y.kol, sy = yy + Y.satir.slice(0, r).reduce(function (a, b) { return a + b + 20; }, 0), sx = x + c * (sw + 22), h = Y.satir[r];
      var dogru = durum.cevap && j === q.d, sonuk = durum.cevap && j !== q.d;
      ctx.globalAlpha = sonuk ? .35 : 1;
      if (dogru) { ctx.save(); ctx.shadowColor = 'rgba(34,160,107,.35)'; ctx.shadowBlur = 30; }
      P.yuvarlak(ctx, sx, sy, sw, h, 24); ctx.fillStyle = dogru ? '#E9F8F0' : '#FAFCFF'; ctx.fill(); if (dogru) ctx.restore(); ctx.lineWidth = 3; ctx.strokeStyle = dogru ? YESIL : '#DCE6F3'; ctx.stroke();
      var rr = Y.f * .78, cx = sx + 24 + rr, cy = sy + h / 2; ctx.beginPath(); ctx.arc(cx, cy, rr, 0, 7); ctx.fillStyle = dogru ? YESIL : '#EAF0FB'; ctx.fill(); ctx.strokeStyle = dogru ? YESIL : MAVI; ctx.stroke();
      ctx.font = '800 ' + Y.f * .8 + 'px ' + FONT; ctx.fillStyle = dogru ? '#fff' : MAVI; ctx.textAlign = 'center'; ctx.fillText(HARF[j], cx, cy + Y.f * .28); ctx.textAlign = 'left';
      P.satirCiz(ctx, Y.sec[j], cx + rr + 22, cy - P.yukseklik(Y.sec[j]) / 2 - Y.f * .1, Y.f * .86, MUREK);
      if (dogru) { ctx.font = '800 ' + Y.f * 1.1 + 'px ' + FONT; ctx.fillStyle = YESIL; ctx.textAlign = 'right'; ctx.fillText('✓', sx + sw - 26, cy + Y.f * .38); ctx.textAlign = 'left'; }
      ctx.globalAlpha = 1;
    });
    // sayaç
    if (!durum.cevap) {
      var R = dik ? 74 : 72, cxs = dik ? W / 2 : m + kw - ic - R, cys = dik ? ky + ic + R : ky + ic + R - 6, kal = durum.kalan, oran = kal / V.sure, renk = kal <= 3 && durum.basladi ? '#EF4444' : MAVI;
      ctx.lineWidth = 16; ctx.strokeStyle = '#EEF2F8'; ctx.beginPath(); ctx.arc(cxs, cys, R, 0, 7); ctx.stroke();
      ctx.strokeStyle = renk; ctx.lineCap = 'round'; ctx.beginPath(); ctx.arc(cxs, cys, R, -Math.PI / 2, -Math.PI / 2 + Math.PI * 2 * oran); ctx.stroke(); ctx.lineCap = 'butt';
      ctx.font = '800 60px ' + FONT; ctx.fillStyle = renk; ctx.textAlign = 'center'; ctx.fillText(durum.basladi ? Math.ceil(kal) : V.sure, cxs, cys + 21); ctx.textAlign = 'left';
      ctx.font = '700 ' + (dik ? 38 : 34) + 'px ' + FONT; ctx.fillStyle = '#46607A'; ctx.textAlign = 'center';
      ctx.fillText(durum.basladi ? 'Düşün, cevabını yorumlara yaz! · soruindir.net' : 'Soruyu dinle…', W / 2, H - (dik ? 180 : 52)); ctx.textAlign = 'left';
    } else {
      var cy2 = H - (dik ? 300 : 120), ch = dik ? 230 : 92; P.yuvarlak(ctx, m, cy2, kw, ch, 24); ctx.fillStyle = MUREK; ctx.fill();
      ctx.font = '800 30px ' + FONT; var et = 'Doğru cevap: ' + HARF[q.d], ew = ctx.measureText(et).width + 36; P.yuvarlak(ctx, m + 26, cy2 + 22, ew, 48, 14); ctx.fillStyle = YESIL; ctx.fill(); ctx.fillStyle = '#fff'; ctx.fillText(et, m + 44, cy2 + 57);
      if (q.cozD) { ctx.font = '600 30px ' + FONT; ctx.fillStyle = '#fff'; var cz = q.cozD, mx = dik ? kw - 52 : kw - ew - 100; if (dik) ortaYazi(ctx, cz, W / 2, cy2 + 120, 30, '600', '#fff', mx); else { while (ctx.measureText(cz).width > mx && cz.length > 10) cz = cz.slice(0, -2); ctx.fillText(cz + (cz !== q.cozD ? '…' : ''), m + ew + 60, cy2 + 57); } }
    }
  }
  function girisCiz(ctx, W, H, V) {
    arka(ctx, W, H); var dik = H > W, cx = W / 2, y = H * (dik ? .28 : .2);
    var lh = dik ? 110 : 96, lw = lh * (P.LOGO.naturalWidth || 4) / (P.LOGO.naturalHeight || 1); logo(ctx, cx - lw / 2, y, lh); y += lh + 90;
    ctx.font = '700 30px ' + FONT; ctx.fillStyle = KIRMIZI; ctx.textAlign = 'center'; ctx.fillText('KENDİNİ DENE', cx, y); y += 110;
    y += ortaYazi(ctx, V.baslik, cx, y, dik ? 84 : 88, '800', MUREK, W - 200);
    ctx.font = '600 36px ' + FONT; ctx.fillStyle = GRI; ctx.textAlign = 'center'; ctx.fillText(V.sorular.length + ' soru · her soru için ' + V.sure + ' saniye', cx, y + 30);
    ctx.font = '800 40px ' + FONT; var t = 'Hazır mısın? 🚀', w = ctx.measureText(t).width + 110; P.yuvarlak(ctx, cx - w / 2, y + 90, w, 92, 46); ctx.fillStyle = MAVI; ctx.fill(); ctx.fillStyle = '#fff'; ctx.fillText(t, cx, y + 151); ctx.textAlign = 'left';
  }
  function sonCiz(ctx, W, H) {
    arka(ctx, W, H); var dik = H > W, cx = W / 2, y = H * (dik ? .27 : .18), lh = dik ? 150 : 140, lw = lh * (P.LOGO.naturalWidth || 4) / (P.LOGO.naturalHeight || 1);
    logo(ctx, cx - lw / 2, y, lh); y += lh + 110;
    y += ortaYazi(ctx, 'Kaç doğru yaptın? Yorumlara yaz 👇', cx, y, dik ? 72 : 76, '800', MUREK, W - 240) + 20;
    ctx.font = '600 38px ' + FONT; ctx.fillStyle = GRI; ctx.textAlign = 'center'; ctx.fillText('Testin tamamını ücretsiz çöz: soruindir.net', cx, y); y += 70;
    ctx.font = '800 38px ' + FONT; var a = '▶ Abone ol', b = '🔔 Bildirimleri aç', aw = ctx.measureText(a).width + 90, bw = ctx.measureText(b).width + 90, gx = cx - (aw + bw + 24) / 2;
    P.yuvarlak(ctx, gx, y, aw, 88, 44); ctx.fillStyle = '#E62117'; ctx.fill(); ctx.fillStyle = '#fff'; ctx.fillText(a, gx + aw / 2, y + 58);
    P.yuvarlak(ctx, gx + aw + 24, y, bw, 88, 44); ctx.fillStyle = '#fff'; ctx.fill(); ctx.strokeStyle = '#D6E2F5'; ctx.lineWidth = 3; ctx.stroke(); ctx.fillStyle = MUREK; ctx.fillText(b, gx + aw + 24 + bw / 2, y + 58); ctx.textAlign = 'left';
  }
  function kare(ctx, W, H, V, PL, t) {
    var s = PL.sahne.filter(function (x) { return t >= x.b && t < x.son; })[0] || PL.sahne[PL.sahne.length - 1];
    if (s.tip === 'giris') girisCiz(ctx, W, H, V);
    else if (s.tip === 'son') sonCiz(ctx, W, H);
    else { var q = V.sorular[s.i], gec = t - s.b; soruCiz(ctx, W, H, V, q, s.i, s.tip === 'cevap' ? { cevap: true } : { cevap: false, basladi: gec >= s.okuma, kalan: Math.max(0, V.sure - Math.max(0, gec - s.okuma)) }); }
    // geçişlerde kısa kararma
    var kenar = Math.min(t - s.b, s.son - t); if (kenar < .18) { ctx.fillStyle = 'rgba(255,255,255,' + (1 - kenar / .18) * .7 + ')'; ctx.fillRect(0, 0, W, H); }
  }

  /* ---------- efektler ---------- */
  function bip(dest, z, f, d, v) { var o = actx.createOscillator(), g = actx.createGain(); o.frequency.value = f; o.type = 'sine'; g.gain.setValueAtTime(v, z); g.gain.exponentialRampToValueAtTime(.0001, z + d); o.connect(g); g.connect(dest); o.start(z); o.stop(z + d + .02); }
  function efektler(dest, z0, V, PL) {
    PL.sahne.forEach(function (s) {
      if (s.tip === 'giris') { bip(dest, z0 + .2, 523, .5, .12); bip(dest, z0 + .4, 659, .5, .12); bip(dest, z0 + .6, 784, .8, .12); }
      if (s.tip === 'soru') for (var k = 0; k < V.sure; k++) { var kal = V.sure - k; bip(dest, z0 + s.b + s.okuma + k, kal <= 3 ? 1500 : 1000, .06, kal <= 3 ? .12 : .06); }
      if (s.tip === 'cevap') { bip(dest, z0 + s.b, 784, .9, .16); bip(dest, z0 + s.b + .12, 1047, 1, .14); bip(dest, z0 + s.b + .24, 1319, 1.2, .1); }
    });
  }

  /* ---------- pencere ---------- */
  function stil() {
    if (document.getElementById('oscvid-st')) return; var st = document.createElement('style'); st.id = 'oscvid-st';
    st.textContent = '.oscv-ort{position:fixed;inset:0;background:rgba(10,20,40,.62);z-index:999999;display:flex;align-items:center;justify-content:center;padding:14px;font-family:' + FONT + '}'
      + '.oscv{background:#fff;border-radius:22px;max-width:1060px;width:100%;max-height:96vh;overflow:auto;display:grid;grid-template-columns:minmax(0,1fr) 330px;gap:20px;padding:20px;box-shadow:0 30px 80px -20px rgba(0,0,0,.5)}'
      + '.oscv [hidden]{display:none!important}.oscv canvas,.oscv video{width:100%;border-radius:14px;border:1px solid #E3EBF3;background:#F3F6FB;display:block}.oscv h3{margin:0 0 6px!important;font-size:20px;color:#13304F}.oscv p{margin:0 0 10px!important;font-size:13.5px;color:#5B7189;line-height:1.5}'
      + '.oscv label{display:block;font-size:13.5px;font-weight:700;color:#26405D;margin:0 0 10px}.oscv select,.oscv input[type=number]{width:100%;padding:9px 10px;border:1px solid #DCE6F0;border-radius:10px;font:inherit;margin-top:4px}'
      + '.oscv-q{max-height:180px;overflow:auto;border:1px solid #E3EBF3;border-radius:12px;padding:6px 10px;margin:0 0 10px}.oscv-q label{font-weight:500;display:flex;gap:8px;margin:6px 0;font-size:13px}'
      + '.oscv-b{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;border:0;border-radius:12px;padding:13px;margin:0 0 8px;font:700 15px ' + FONT + ';cursor:pointer;background:#EEF3FB;color:#13304F}.oscv-b.ana{background:linear-gradient(135deg,#E62117,#B91C1C);color:#fff}.oscv-b:disabled{opacity:.55;cursor:wait}'
      + '.oscv-durum{font-size:13.5px;font-weight:600;color:#46607A;min-height:20px;margin:6px 0}.oscv-bar{height:8px;border-radius:99px;background:#EEF2F8;overflow:hidden;margin:4px 0 10px}.oscv-bar i{display:block;height:100%;width:0;background:linear-gradient(90deg,#2B4BAB,#E62117)}'
      + '.oscv textarea{width:100%;box-sizing:border-box;min-height:110px;border:1px solid #DCE6F0;border-radius:12px;padding:10px;font:12.5px/1.5 ' + FONT + '}.oscv-x{float:right;border:0;background:none;font-size:26px;cursor:pointer;color:#5B7189}'
      + '@media(max-width:820px){.oscv{grid-template-columns:1fr}}';
    document.head.appendChild(st);
  }
  function veriHazirla(id) {
    var D = (window.OSCVID_DATA || {})[id]; if (!D) return null;
    return { baslik: D.baslik, sorular: D.sorular.map(function (q) {
      return { par: q.paragraph ? parcalaHtml(q.paragraph) : null, kok: parcalaHtml(q.root).map(function (x) { if (x.t !== undefined) x.b = true; return x; }), sec: q.options.map(parcalaHtml), d: q.d, parD: duz(q.paragraph), kokD: duz(q.root), secD: q.options.map(duz), cozD: duz(q.cozum || '') };
    }) };
  }
  function resimlerYukle(V) {
    var l = []; V.sorular.forEach(function (q) { [q.par, q.kok].concat(q.sec).forEach(function (ps) { (ps || []).forEach(function (p) { if (p.img) l.push(p); }); }); });
    return Promise.all(l.map(function (p) { return P.resimYukle(p.img).then(function (i) { p.el = i; }); })).then(function () { return document.fonts && document.fonts.ready; });
  }

  window.OSCVID = {
    ac: function (id) {
      var D = (window.OSCVID_DATA || {})[id]; if (!D || !D.sorular.length) { alert('Bu testte videoya uygun (çoktan seçmeli) soru yok.'); return; }
      stil(); var ort = document.createElement('div'); ort.className = 'oscv-ort';
      ort.innerHTML = '<div class="oscv"><div><canvas width="1920" height="1080"></canvas><video controls playsinline hidden></video></div><div><button class="oscv-x" aria-label="Kapat">×</button><h3>🎬 YouTube videosu</h3>'
        + '<p>Önce soru, geri sayım, sonra doğru cevap. ' + (C.ses ? 'Sorular ve cevaplar seslendirilir (' + C.ses + ').' : 'Seslendirme kapalı: <a href="' + C.ayar + '" target="_blank">anahtar ekleyin</a>.') + '</p>'
        + '<label>Biçim<select data-v="bicim"><option value="y">YouTube 16:9 (1920×1080)</option><option value="s">YouTube Shorts 9:16 (1080×1920)</option></select></label>'
        + '<label>Soru başına süre (sn)<input type="number" data-v="sure" min="5" max="30" value="' + (C.sure || 10) + '"></label>'
        + '<div class="oscv-q">' + D.sorular.map(function (q, i) { return '<label><input type="checkbox" data-q="' + i + '"' + (i < 3 ? ' checked' : '') + '> ' + (i + 1) + '. ' + duz(q.root).slice(0, 80) + '</label>'; }).join('') + '</div>'
        + (C.ses ? '<label style="font-weight:500"><input type="checkbox" data-v="seslendir" checked> Soruları ve cevapları seslendir</label><label style="font-weight:500"><input type="checkbox" data-v="siklar" checked> Şıkları da oku (kapatınca video kısalır)</label>' : '')
        + '<button class="oscv-b ana" data-i="olustur">🎬 Videoyu oluştur</button><div class="oscv-bar"><i></i></div><div class="oscv-durum"></div>'
        + '<a class="oscv-b" data-i="indir" hidden>⬇️ Videoyu indir</a><textarea data-v="aciklama" hidden></textarea><button class="oscv-b" data-i="kopya" hidden>📋 Başlık ve açıklamayı kopyala</button>'
        + '<p style="margin-top:8px!important;font-size:12px">Video bu tarayıcıda gerçek zamanlı kaydedilir; kayıt bitene kadar bu sekmeyi açık ve önde tutun.</p></div></div>';
      document.body.appendChild(ort);
      var $ = function (s) { return ort.querySelector(s); }, cv = $('canvas'), ctx = cv.getContext('2d'), dur = function (t) { $('.oscv-durum').textContent = t; }, bar = function (o) { $('.oscv-bar i').style.width = Math.round(o * 100) + '%'; };
      function V0() {
        var sec = [].slice.call(ort.querySelectorAll('[data-q]:checked')).map(function (c) { return +c.dataset.q; });
        var V = veriHazirla(id); V.sorular = sec.map(function (i) { return V.sorular[i]; }); V.sure = Math.max(5, Math.min(30, +$('[data-v=sure]').value || 10)); V.siklar = !$('[data-v=siklar]') || $('[data-v=siklar]').checked; return V;
      }
      function onizle() { var V = V0(); if (!V.sorular.length) return; var s = $('[data-v=bicim]').value === 's'; cv.width = s ? 1080 : 1920; cv.height = s ? 1920 : 1080; cv.style.maxHeight = s ? '70vh' : ''; cv.style.width = s ? 'auto' : '100%';
        resimlerYukle(V).then(function () { soruCiz(ctx, cv.width, cv.height, V, V.sorular[0], 0, { cevap: false, basladi: true, kalan: V.sure * .6 }); }); }
      var onHazir = function () { if (!C.ses || !$('[data-v=seslendir]') || !$('[data-v=seslendir]').checked) return; var V = V0(); if (!V.sorular.length) return; actx = actx || new (window.AudioContext || window.webkitAudioContext)(); var M = metinler(V), say = 0; M.forEach(function (m) { if (HAZIR[m]) say++; }); hepsi(M, null, function (n, t) { if (!$('[data-i=olustur]').disabled) dur('Sesler arka planda hazırlanıyor: ' + n + '/' + t + (n === t ? ' ✓ hazır' : '')); }).catch(function () {}); };
      onizle(); setTimeout(onHazir, 300); ort.addEventListener('change', function (e) { if (e.target.matches('[data-q],[data-v=bicim],[data-v=sure]')) onizle(); if (e.target.matches('[data-q],[data-v=siklar],[data-v=seslendir]')) onHazir(); });
      ort.addEventListener('click', function (e) {
        if (e.target === ort || e.target.classList.contains('oscv-x')) { ort.remove(); return; }
        var b = e.target.closest('[data-i]'); if (!b) return;
        if (b.dataset.i === 'kopya') { var ta = $('[data-v=aciklama]'); navigator.clipboard && navigator.clipboard.writeText(ta.value); dur('Kopyalandı.'); return; }
        if (b.dataset.i !== 'olustur') return;
        var V = V0(); if (!V.sorular.length) { dur('En az bir soru seçin.'); return; }
        b.disabled = true; $('video').hidden = true; cv.hidden = false; $('[data-i=indir]').hidden = true;
        actx = actx || new (window.AudioContext || window.webkitAudioContext)(); actx.resume();
        var seslendir = C.ses && $('[data-v=seslendir]') && $('[data-v=seslendir]').checked, M = metinler(V), sesler = [];
        resimlerYukle(V).then(function () {
          if (!seslendir) return;
          dur('Seslendiriliyor…');
          return hepsi(M, dur, function (n, t) { dur('Seslendiriliyor: ' + n + '/' + t); bar(n / t * .3); }).then(function (l) { sesler = l; });
        }).then(function () {
          var PL = plan(V, sesler), dest = actx.createMediaStreamDestination(), z0 = actx.currentTime + .4;
          var akis = cv.captureStream(30); dest.stream.getAudioTracks().forEach(function (t) { akis.addTrack(t); });
          var tipler = ['video/mp4;codecs=avc1.42E01E,mp4a.40.2', 'video/mp4', 'video/webm;codecs=vp9,opus', 'video/webm;codecs=vp8,opus', 'video/webm'], tip = tipler.filter(function (t) { return window.MediaRecorder && MediaRecorder.isTypeSupported(t); })[0];
          if (!tip) throw new Error('Bu tarayıcı video kaydını desteklemiyor. Bilgisayarda Chrome ya da Edge kullanın.');
          var rec = new MediaRecorder(akis, { mimeType: tip, videoBitsPerSecond: 8000000, audioBitsPerSecond: 160000 }), parca = [];
          rec.ondataavailable = function (ev) { if (ev.data.size) parca.push(ev.data); };
          PL.sahne.forEach(function (s) { var a = sesler[s.ses]; if (!a) return; var src = actx.createBufferSource(); src.buffer = a; src.connect(dest); src.start(z0 + s.b + (s.tip === 'giris' ? .3 : .15)); });
          efektler(dest, z0, V, PL);
          return new Promise(function (ok) {
            rec.onstop = function () { ok(new Blob(parca, { type: tip.split(';')[0] })); };
            kare(ctx, cv.width, cv.height, V, PL, 0); rec.start(1000);
            (function dongu() {
              var t = actx.currentTime - z0; kare(ctx, cv.width, cv.height, V, PL, Math.max(0, t)); bar(.3 + .7 * Math.min(1, t / PL.sure)); var mm = function (x) { x = Math.max(0, Math.round(x)); return Math.floor(x / 60) + ':' + ('0' + x % 60).slice(-2); }; dur('Kaydediliyor: ' + mm(t) + ' / ' + mm(PL.sure) + ' (video süresi kadar sürer)');
              if (t < PL.sure + .3) { setTimeout(dongu, 1000 / 30); } else rec.stop();
            })();
          });
        }).then(function (blob) {
          var u = URL.createObjectURL(blob), uz = blob.type.indexOf('mp4') > -1 ? 'mp4' : 'webm', v = $('video'); v.src = u; v.hidden = false; cv.hidden = true;
          var a = $('[data-i=indir]'); a.href = u; a.download = 'soruindir-' + (D.slug || 'test') + '.' + uz; a.hidden = false;
          var ta = $('[data-v=aciklama]'); ta.hidden = false; $('[data-i=kopya]').hidden = false;
          ta.value = D.baslik + ' | ' + V.sorular.length + ' Soruluk Test (Cevaplı)\n\n' + D.baslik + ' konusunda kendini dene! Her soru için ' + V.sure + ' saniyen var; cevabını yorumlara yaz.\n\nTestin tamamını ücretsiz çöz: ' + (D.url || 'https://soruindir.net') + '\n\n#soruindir #test #' + D.baslik.toLocaleLowerCase('tr-TR').replace(/[^a-zçğıöşü0-9]+/g, ' ').trim().split(' ').slice(0, 4).join(' #');
          dur('Hazır ✓ ' + uz.toUpperCase() + ' · ' + Math.round(blob.size / 1048576 * 10) / 10 + ' MB. YouTube Studio › Oluştur › Video yükle.'); bar(1); b.disabled = false;
        }).catch(function (er) { dur('Hata: ' + (er && er.message ? er.message : er)); b.disabled = false; });
      });
    },
    _okunus: okunus, _plan: plan, _metinler: metinler, _kare: kare, _veri: veriHazirla, _resim: resimlerYukle
  };
})();
