<?php
/**
 * Soruindir.net indirme kutusu (v2)
 * single.php içinden, yazı döngüsünün içinde çağrılır. Tam bir HTML sayfası değil, yalnızca kutuyu basar.
 * ACF alanları: boyut (dosya), dosya_boyutu (KB), dosya_turu, gonderen, indirme_sayisi, tesekkur_sayisi
 * AJAX: indirme, tesekkur (functions.php) ve osc_track_download (Online Soru Çöz eklentisi, haftalık sayaç)
 */
if (!defined('ABSPATH')) exit;

$sxd_get = function ($key) { return function_exists('get_field') ? get_field($key) : get_post_meta(get_the_ID(), $key, true); };

$sxd_file   = $sxd_get('boyut');
$sxd_url    = is_array($sxd_file) ? ($sxd_file['url'] ?? '') : (is_numeric($sxd_file) ? wp_get_attachment_url((int) $sxd_file) : (string) $sxd_file);
// Dosya boyutu (KB). "1.820", "1820", "1,5", "1.820,5", "2 MB" gibi tüm yazımları doğru okur.
$sxd_parse_kb = function ($raw) {
    $s = function_exists('mb_strtolower') ? mb_strtolower(trim((string) $raw), 'UTF-8') : strtolower(trim((string) $raw));
    if ($s === '') return 0;
    $mult = 1;
    if (preg_match('/\bgb\b/u', $s)) $mult = 1048576; elseif (preg_match('/\bmb\b/u', $s)) $mult = 1024; elseif (preg_match('/\b(bayt|byte|b)\b/u', $s) && !preg_match('/kb/u', $s)) $mult = 1 / 1024;
    $n = preg_replace('/[^0-9.,]/', '', $s);
    if ($n === '') return 0;
    if (strpos($n, '.') !== false && strpos($n, ',') !== false) {            // 1.820,5 -> 1820.5
        $n = str_replace('.', '', $n); $n = str_replace(',', '.', $n);
    } elseif (strpos($n, '.') !== false) {                                    // 1.820 binlik mi, 1.5 ondalık mı?
        $n = preg_match('/^\d{1,3}(\.\d{3})+$/', $n) ? str_replace('.', '', $n) : $n;
    } elseif (strpos($n, ',') !== false) {                                    // 1,820 binlik mi, 1,5 ondalık mı?
        $n = preg_match('/^\d{1,3}(,\d{3})+$/', $n) ? str_replace(',', '', $n) : str_replace(',', '.', $n);
    }
    return floatval($n) * $mult;
};
$sxd_kb     = $sxd_parse_kb($sxd_get('dosya_boyutu'));
$sxd_type   = trim((string) $sxd_get('dosya_turu'));
$sxd_sender = trim((string) $sxd_get('gonderen'));
$sxd_down   = intval($sxd_get('indirme_sayisi'));
$sxd_thanks = intval($sxd_get('tesekkur_sayisi'));
$sxd_pid    = get_the_ID();

if ($sxd_type === '' && $sxd_url) {
    $ext = strtolower(pathinfo(wp_parse_url($sxd_url, PHP_URL_PATH), PATHINFO_EXTENSION));
    $map = array('pdf' => 'PDF', 'doc' => 'Word', 'docx' => 'Word', 'xls' => 'Excel', 'xlsx' => 'Excel', 'ppt' => 'PowerPoint', 'pptx' => 'PowerPoint', 'zip' => 'ZIP', 'rar' => 'RAR', 'jpg' => 'Resim', 'jpeg' => 'Resim', 'png' => 'Resim');
    $sxd_type = $map[$ext] ?? strtoupper($ext);
}
$sxd_t = function_exists('mb_strtolower') ? mb_strtolower($sxd_type, 'UTF-8') : strtolower($sxd_type);
$sxd_badge = 'DOSYA'; $sxd_tone = 'doc';
if (strpos($sxd_t, 'pdf') !== false) { $sxd_badge = 'PDF'; $sxd_tone = 'pdf'; }
elseif (strpos($sxd_t, 'word') !== false || strpos($sxd_t, 'doc') !== false) { $sxd_badge = 'DOC'; $sxd_tone = 'word'; }
elseif (strpos($sxd_t, 'excel') !== false || strpos($sxd_t, 'xls') !== false) { $sxd_badge = 'XLS'; $sxd_tone = 'excel'; }
elseif (strpos($sxd_t, 'power') !== false || strpos($sxd_t, 'ppt') !== false) { $sxd_badge = 'PPT'; $sxd_tone = 'ppt'; }
elseif (strpos($sxd_t, 'zip') !== false || strpos($sxd_t, 'rar') !== false) { $sxd_badge = 'ZIP'; $sxd_tone = 'zip'; }

$sxd_size = '';
if ($sxd_kb > 0) $sxd_size = $sxd_kb >= 10240 ? number_format_i18n($sxd_kb / 1024, 1) . ' MB' : number_format_i18n(max(1, round($sxd_kb))) . ' KB';
$sxd_cta_sub = trim(($sxd_type !== '' ? $sxd_type : '') . ($sxd_size !== '' ? ($sxd_type !== '' ? ', ' : '') . $sxd_size : ''));
$sxd_ajax = admin_url('admin-ajax.php');
?>
<!-- soruindir-download-v2 -->
<style>
    .sxd { --b:#1E5AA8; --bd:#174A8B; --bl:#E8F0FA; --ink:#16233F; --ink2:#4A5468; --mute:#7A8396; --pink:#E0457B; --pinkd:#B92D5F; --paper:#FDF0F4; --line:#E4E7EE; --soft:#F5F6FA;
        margin:8px 0 0; border:1.5px solid var(--line); border-radius:24px; overflow:hidden; background:#fff; font-family:'Figtree',system-ui,-apple-system,'Segoe UI',sans-serif; color:var(--ink); line-height:1.5; }
    .sxd *, .sxd *::before, .sxd *::after { box-sizing:border-box; }
    .sxd a { text-decoration:none !important; box-shadow:none; }
    .sxd a:focus-visible, .sxd button:focus-visible { outline:3px solid var(--pink); outline-offset:2px; border-radius:12px; }
    .sxd-top { display:flex; align-items:center; gap:18px; padding:22px 24px; background:var(--bl); position:relative; overflow:hidden; }
    .sxd-top::after { content:''; position:absolute; right:-14px; top:-16px; width:180px; height:110px; opacity:.5; pointer-events:none;
        background-image:radial-gradient(circle, transparent 7px, rgba(30,90,168,.28) 7.5px, rgba(30,90,168,.28) 9px, transparent 9.5px); background-size:30px 30px;
        -webkit-mask-image:linear-gradient(240deg, #000 20%, transparent 80%); mask-image:linear-gradient(240deg, #000 20%, transparent 80%); }
    .sxd-file { position:relative; z-index:1; flex:0 0 58px; height:70px; border-radius:8px 18px 8px 8px; background:#fff; display:grid; place-items:end center; padding-bottom:10px; box-shadow:0 8px 18px -10px rgba(22,35,63,.45); }
    .sxd-file::before { content:''; position:absolute; right:0; top:0; width:18px; height:18px; border-radius:0 18px 0 6px; background:var(--soft); }
    .sxd-file b { font-family:'Bricolage Grotesque','Figtree',sans-serif; font-size:13px; font-weight:800; color:#fff; padding:3px 7px; border-radius:6px; background:var(--tone, #475569); letter-spacing:.02em; }
    .sxd-file.t-pdf { --tone:#D93025; } .sxd-file.t-word { --tone:#2B579A; } .sxd-file.t-excel { --tone:#217346; } .sxd-file.t-ppt { --tone:#C4471F; } .sxd-file.t-zip { --tone:#7C3AED; }
    .sxd-head { position:relative; z-index:1; min-width:0; }
    .sxd-head h2 { margin:0; font-family:'Bricolage Grotesque','Figtree',sans-serif; font-size:21px; font-weight:800; line-height:1.2; color:var(--ink); letter-spacing:-0.01em; }
    .sxd-head p { margin:4px 0 0; font-size:15px; color:var(--ink2); }
    .sxd-facts { display:grid; grid-template-columns:repeat(3, minmax(0,1fr)); margin:0; border-bottom:1.5px solid var(--line); }
    .sxd-facts > div { padding:14px 18px; border-right:1.5px solid var(--line); border-top:1.5px solid var(--line); min-width:0; }
    .sxd-facts > div:nth-child(3n) { border-right:0; }
    .sxd-facts > div:nth-child(-n+3) { border-top:0; }
    .sxd-facts dt { margin:0; font-size:13px; font-weight:600; color:var(--mute); }
    .sxd-facts dd { margin:2px 0 0; font-size:15.5px; font-weight:700; color:var(--ink); overflow-wrap:anywhere; }
    .sxd-facts dd a { color:var(--b); }
    .sxd-facts dd a:hover { text-decoration:underline !important; text-underline-offset:3px; }
    .sxd-ad { padding:10px 16px 16px; min-height:130px; text-align:center; overflow:hidden; border-bottom:1.5px solid var(--line); background:var(--soft); }
    .sxd-ad > small { display:block; margin-bottom:6px; font-size:12px; font-weight:600; color:var(--mute); }
    .sxd-actions { display:grid; grid-template-columns:minmax(0,1.6fr) minmax(0,1fr); gap:12px; padding:20px 24px 8px; }
    .sxd .sxd-dl { display:flex; align-items:center; justify-content:center; gap:12px; padding:15px 20px; border-radius:16px; background:var(--b); color:#fff; box-shadow:4px 4px 0 var(--ink); transition:background .15s, transform .15s, box-shadow .15s; }
    .sxd .sxd-dl:hover { background:var(--bd); color:#fff; transform:translate(-1px,-1px); box-shadow:5px 5px 0 var(--ink); }
    .sxd .sxd-dl:active { transform:translate(2px,2px); box-shadow:1px 1px 0 var(--ink); }
    .sxd-dl svg { width:24px; height:24px; flex:0 0 auto; }
    .sxd-dl strong { display:block; font-size:17px; font-weight:700; line-height:1.2; }
    .sxd-dl small { display:block; font-size:13px; color:rgba(255,255,255,.82); margin-top:2px; }
    .sxd .sxd-thx { display:flex; align-items:center; justify-content:center; gap:10px; width:100%; padding:15px 16px; border-radius:16px; border:2px solid var(--line); background:#fff; color:var(--ink); font:inherit; font-weight:700; font-size:16px; cursor:pointer; transition:border-color .15s, background .15s, color .15s; }
    .sxd .sxd-thx:hover { border-color:var(--pink); color:var(--pinkd); }
    .sxd-thx svg { width:21px; height:21px; color:var(--pink); transition:transform .25s cubic-bezier(.2,.9,.3,1.4); }
    .sxd-thx.is-done { border-color:var(--pink); background:var(--paper); color:var(--pinkd); cursor:default; }
    .sxd-thx.is-done svg { fill:var(--pink); transform:scale(1.15); }
    .sxd-thx em { font-style:normal; font-weight:600; color:var(--mute); }
    .sxd-thx.is-done em { color:var(--pinkd); }
    .sxd-note { margin:0; padding:10px 24px 20px; font-size:14px; color:var(--mute); text-align:center; }
    .sxd-note a { color:var(--b); font-weight:600; }
    .sxd-note a:hover { text-decoration:underline !important; }
    .sxd-missing { margin:20px 24px 4px; padding:14px 16px; border-radius:14px; background:var(--paper); color:var(--pinkd); font-weight:600; font-size:15px; }
    @media (max-width: 600px) {
        .sxd { border-radius:20px; }
        .sxd-top { padding:18px; gap:14px; }
        .sxd-file { flex-basis:50px; height:62px; }
        .sxd-head h2 { font-size:19px; }
        .sxd-facts { grid-template-columns:repeat(2, minmax(0,1fr)); }
        .sxd-facts > div { padding:12px 14px; border-top:1.5px solid var(--line) !important; border-right:1.5px solid var(--line) !important; }
        .sxd-facts > div:nth-child(2n) { border-right:0 !important; }
        .sxd-facts > div:nth-child(-n+2) { border-top:0 !important; }
        .sxd-actions { grid-template-columns:minmax(0,1fr); padding:16px 16px 6px; }
        .sxd-note { padding:10px 16px 18px; }
    }
    @media (prefers-reduced-motion: reduce) { .sxd * { transition:none !important; } }
</style>

<section class="sxd" aria-labelledby="sxd-h-<?php echo $sxd_pid; ?>" data-sxd data-pid="<?php echo $sxd_pid; ?>" data-ajax="<?php echo esc_url($sxd_ajax); ?>">
    <div class="sxd-top">
        <span class="sxd-file t-<?php echo esc_attr($sxd_tone); ?>" aria-hidden="true"><b><?php echo esc_html($sxd_badge); ?></b></span>
        <div class="sxd-head">
            <h2 id="sxd-h-<?php echo $sxd_pid; ?>">Dosyayı indir</h2>
            <p>Ücretsiz, üyelik gerekmez. Butona bas, dosya cihazına insin.</p>
        </div>
    </div>

    <dl class="sxd-facts">
        <?php $cats = get_the_category(); if (!empty($cats)): ?>
        <div><dt>Kategori</dt><dd><a href="<?php echo esc_url(get_category_link($cats[0]->term_id)); ?>"><?php echo esc_html($cats[0]->name); ?></a></dd></div>
        <?php endif; ?>
        <div><dt>Eklenme tarihi</dt><dd><?php echo esc_html(get_the_date('j F Y')); ?></dd></div>
        <div><dt>Dosya</dt><dd><?php echo esc_html($sxd_cta_sub !== '' ? $sxd_cta_sub : 'Belge'); ?></dd></div>
        <div><dt>Gönderen</dt><dd><?php echo esc_html($sxd_sender !== '' ? $sxd_sender : 'Soruindir'); ?></dd></div>
        <div><dt>İndirme</dt><dd><span data-sxd-count="indirme"><?php echo number_format_i18n($sxd_down); ?></span></dd></div>
        <div><dt>Teşekkür</dt><dd><span data-sxd-count="tesekkur"><?php echo number_format_i18n($sxd_thanks); ?></span></dd></div>
    </dl>

    <div class="sxd-ad">
        <small>Reklam</small>
        <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-9051149436664884" crossorigin="anonymous"></script>
        <!-- Soruindir görüntülü esnek -->
        <ins class="adsbygoogle" style="display:block" data-ad-client="ca-pub-9051149436664884" data-ad-slot="4994562959" data-ad-format="auto" data-full-width-responsive="true"></ins>
        <script>(adsbygoogle = window.adsbygoogle || []).push({});</script>
    </div>

    <?php if (!$sxd_url): ?>
        <p class="sxd-missing">Bu dosya şu an indirilemiyor. Kısa süre içinde yeniden eklenecek.</p>
    <?php endif; ?>

    <div class="sxd-actions">
        <?php if ($sxd_url): ?>
        <a class="sxd-dl" href="<?php echo esc_url($sxd_url); ?>" data-sxd-download rel="nofollow">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
            <span><strong>Dosyayı indir</strong><?php if ($sxd_cta_sub !== ''): ?><small><?php echo esc_html($sxd_cta_sub); ?></small><?php endif; ?></span>
        </a>
        <?php endif; ?>
        <button type="button" class="sxd-thx" data-sxd-thanks aria-pressed="false">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21l7.8-7.5 1-1.1a5.5 5.5 0 0 0 0-7.8z"/></svg>
            <span data-sxd-thx-label>Teşekkür et</span>
        </button>
    </div>
    <p class="sxd-note">Sen de dosya paylaşmak ister misin? <a href="https://soruindir.net/icerik-gonder/">İçerik gönder</a></p>
</section>

<script>
/* Eski şablonla uyumluluk: başka yerlerden çağrılırsa çalışsın */
function dosyayıIndir() { var b = document.querySelector('[data-sxd]'); if (b && b._sxdDownload) b._sxdDownload(); }
function tesekkurEt() { var b = document.querySelector('[data-sxd-thanks]'); if (b) b.click(); }
(function () {
    var box = document.querySelector('[data-sxd]'); if (!box) return;
    var pid = box.getAttribute('data-pid'), url = box.getAttribute('data-ajax');
    function post(action, extra) {
        var fd = new FormData(); fd.append('action', action); fd.append('post_id', pid);
        if (extra) for (var k in extra) fd.append(k, extra[k]);
        if (navigator.sendBeacon) { try { if (navigator.sendBeacon(url, fd)) return; } catch (e) {} }
        try { fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true }); } catch (e) {}
    }
    function bump(name) {
        var el = box.querySelector('[data-sxd-count="' + name + '"]'); if (!el) return;
        var n = parseInt(el.textContent.replace(/\D/g, ''), 10); if (!isNaN(n)) el.textContent = (n + 1).toLocaleString('tr-TR');
    }
    var key = 'sxd_thx_' + pid, done = false;
    try { done = localStorage.getItem(key) === '1'; } catch (e) {}
    var thx = box.querySelector('[data-sxd-thanks]'), label = box.querySelector('[data-sxd-thx-label]');
    function markDone() { thx.classList.add('is-done'); thx.setAttribute('aria-pressed', 'true'); label.innerHTML = 'Teşekkürler <em>gönderildi</em>'; }
    if (done) markDone();
    thx.addEventListener('click', function () {
        if (thx.classList.contains('is-done')) return;
        post('tesekkur'); bump('tesekkur'); markDone();
        try { localStorage.setItem(key, '1'); } catch (e) {}
    });
    box._sxdDownload = function () { post('indirme'); post('osc_track_download'); bump('indirme'); };
    var dl = box.querySelector('[data-sxd-download]');
    if (dl) dl.addEventListener('click', box._sxdDownload);
})();
</script>
<?php
// Yapısal veri (Google zengin sonuçları)
$sxd_schema = array(
    '@context' => 'https://schema.org',
    '@type' => 'CreativeWork',
    'name' => get_the_title(),
    'url' => get_permalink(),
    'author' => array('@type' => 'Person', 'name' => $sxd_sender !== '' ? $sxd_sender : get_the_author()),
    'datePublished' => get_the_date('c'),
    'dateModified' => get_the_modified_date('c'),
    'description' => wp_strip_all_tags(get_the_excerpt()),
    'inLanguage' => 'tr-TR',
    'interactionStatistic' => array(array('@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/DownloadAction', 'userInteractionCount' => $sxd_down)),
);
if ($sxd_type !== '') $sxd_schema['encodingFormat'] = $sxd_type;
if ($sxd_size !== '') $sxd_schema['contentSize'] = $sxd_size;
echo '<script type="application/ld+json">' . wp_json_encode($sxd_schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
