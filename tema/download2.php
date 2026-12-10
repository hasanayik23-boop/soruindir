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
<?php
// Forum ve Soru-Cevap bağlantıları (eklentiler etkinse)
$sxd_forum = class_exists('SXF') ? home_url('/forum/') : '';
$sxd_sc = class_exists('OSC_Forum');
$sxd_link = get_permalink();
?>
<!-- soruindir-download-v3 (renkli cam) -->
<style>
    .sxd-dis { --b:#2563EB; --bd:#1D4ED8; --ink:#16233F; --ink2:#4A5468; --mute:#6B7A93; --pink:#E0457B; --pinkd:#BE185D; --paper:#FDF0F7; --line:rgba(110,100,170,.16);
        position:relative; margin:8px 0 0; padding:22px; border-radius:30px; overflow:hidden; font-family:'Figtree',system-ui,-apple-system,'Segoe UI',sans-serif; color:var(--ink); line-height:1.5;
        background:linear-gradient(120deg,#60A5FA 0%,#818CF8 35%,#F472B6 75%,#FB923C 100%); }
    .sxd-dis::before, .sxd-dis::after { content:''; position:absolute; border-radius:50%; pointer-events:none; }
    .sxd-dis::before { width:340px; height:340px; top:-150px; left:-90px; background:rgba(255,255,255,.18); }
    .sxd-dis::after { width:260px; height:260px; bottom:-110px; right:30px; background:rgba(255,255,255,.14); }
    .sxd-dis *, .sxd-dis *::before, .sxd-dis *::after { box-sizing:border-box; }
    .sxd-dis a { text-decoration:none !important; box-shadow:none; }
    .sxd-dis a:focus-visible, .sxd-dis button:focus-visible { outline:3px solid #fff; outline-offset:2px; border-radius:14px; }
    .sxd { position:relative; z-index:1; border-radius:24px; overflow:hidden; background:rgba(255,255,255,.82); -webkit-backdrop-filter:blur(14px); backdrop-filter:blur(14px); border:1px solid rgba(255,255,255,.9); box-shadow:0 20px 40px -20px rgba(60,40,120,.55); }
    .sxd-top { display:flex; align-items:center; gap:16px; padding:20px 22px; }
    .sxd-file { position:relative; flex:0 0 56px; height:66px; border-radius:8px 16px 8px 8px; background:#fff; display:grid; place-items:end center; padding-bottom:9px; box-shadow:0 8px 18px -10px rgba(60,40,120,.6); }
    .sxd-file::before { content:''; position:absolute; right:0; top:0; width:16px; height:16px; border-radius:0 16px 0 6px; background:#EEF1F8; }
    .sxd-file b { font-size:12.5px; font-weight:800; color:#fff; padding:3px 7px; border-radius:6px; background:var(--tone,#475569); letter-spacing:.02em; }
    .sxd-file.t-pdf { --tone:#D93025; } .sxd-file.t-word { --tone:#2B579A; } .sxd-file.t-excel { --tone:#217346; } .sxd-file.t-ppt { --tone:#C4471F; } .sxd-file.t-zip { --tone:#7C3AED; }
    .sxd-head { min-width:0; flex:1; }
    .sxd-head h2 { margin:0; font-family:'Bricolage Grotesque','Figtree',sans-serif; font-size:21px; font-weight:800; line-height:1.2; color:var(--ink); letter-spacing:-.01em; }
    .sxd-head p { margin:3px 0 0; font-size:14.5px; color:var(--ink2); }
    .sxd-rozet { display:flex; gap:8px; flex:0 0 auto; }
    .sxd-rozet > span { display:inline-flex; align-items:center; gap:6px; padding:7px 12px; border-radius:999px; background:#fff; font-size:13.5px; font-weight:700; color:var(--ink); box-shadow:0 6px 14px -10px rgba(0,0,0,.45); white-space:nowrap; }
    .sxd-facts { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:1px; margin:0; background:var(--line); border-top:1px solid var(--line); border-bottom:1px solid var(--line); }
    .sxd-facts > div { padding:13px 20px; background:rgba(255,255,255,.72); min-width:0; }
    .sxd-facts dt { margin:0; font-size:12.5px; font-weight:600; color:var(--mute); }
    .sxd-facts dd { margin:3px 0 0; font-size:15px; font-weight:700; color:var(--ink); overflow-wrap:anywhere; }
    .sxd-facts dd a { color:var(--bd); }
    .sxd-facts dd a:hover { text-decoration:underline !important; text-underline-offset:3px; }
    .sxd-ad { padding:10px 16px 16px; min-height:130px; text-align:center; overflow:hidden; border-bottom:1px solid var(--line); background:rgba(255,255,255,.55); }
    .sxd-ad > small { display:block; margin-bottom:6px; font-size:12px; font-weight:600; color:var(--mute); }
    .sxd-actions { display:grid; grid-template-columns:minmax(0,1.6fr) minmax(0,1fr); gap:12px; padding:18px 20px 20px; }
    .sxd .sxd-dl { display:flex; align-items:center; justify-content:center; gap:14px; padding:14px 22px; border-radius:999px; color:#fff; background:linear-gradient(135deg,#3B82F6,#1D4ED8); box-shadow:0 16px 30px -14px rgba(29,78,216,.95); transition:transform .15s, box-shadow .15s, filter .15s; }
    .sxd .sxd-dl:hover { color:#fff; transform:translateY(-2px); filter:brightness(1.06); box-shadow:0 20px 34px -14px rgba(29,78,216,1); }
    .sxd .sxd-dl:active { transform:translateY(1px); }
    .sxd-dl i { flex:0 0 40px; height:40px; border-radius:50%; background:#fff; color:var(--bd); display:grid; place-items:center; }
    .sxd-dl svg { width:21px; height:21px; }
    .sxd-dl strong { display:block; font-family:'Bricolage Grotesque','Figtree',sans-serif; font-size:18px; font-weight:800; line-height:1.15; }
    .sxd-dl small { display:block; font-size:12.5px; color:rgba(255,255,255,.85); margin-top:2px; }
    .sxd .sxd-thx { display:flex; align-items:center; justify-content:center; gap:10px; width:100%; padding:14px 16px; border-radius:999px; border:1.5px solid #FBCFE8; background:#fff; color:var(--pinkd); font:inherit; font-weight:800; font-size:16px; cursor:pointer; transition:border-color .15s, background .15s, transform .15s; }
    .sxd .sxd-thx:hover { border-color:var(--pink); transform:translateY(-1px); }
    .sxd-thx > span { white-space:nowrap; } .sxd-thx svg { width:21px; height:21px; color:var(--pink); transition:transform .25s cubic-bezier(.2,.9,.3,1.4); }
    .sxd-thx.is-done { background:var(--paper); border-color:var(--pink); cursor:default; }
    .sxd-thx.is-done svg { fill:var(--pink); transform:scale(1.15); }
    .sxd-thx [data-sxd-thx-label] em { font-style:normal; font-weight:600; }
    .sxd-thx .sxd-n { font-style:normal; font-size:13.5px; font-weight:800; color:var(--pinkd); background:#FCE7F3; border-radius:999px; padding:2px 10px; }
    .sxd-missing { margin:18px 20px 0; padding:14px 16px; border-radius:14px; background:var(--paper); color:var(--pinkd); font-weight:600; font-size:15px; }
    .sxd-alt { position:relative; z-index:1; display:flex; gap:10px; align-items:center; flex-wrap:wrap; margin-top:16px; }
    .sxd-alt a, .sxd-alt button { display:inline-flex; align-items:center; gap:8px; padding:11px 17px; border-radius:999px; border:0; background:rgba(255,255,255,.92); color:var(--ink); font:inherit; font-size:14.5px; font-weight:700; cursor:pointer; box-shadow:0 10px 20px -14px rgba(0,0,0,.55); transition:transform .15s; }
    .sxd-alt a:hover, .sxd-alt button:hover { transform:translateY(-2px); color:var(--ink); }
    .sxd-alt .sxd-forum { background:#16233F; color:#fff; } .sxd-alt .sxd-forum:hover { color:#fff; }
    .sxd-alt .sxd-forum small { font-size:12px; font-weight:600; opacity:.75; }
    .sxd-note { margin:0 0 0 auto; font-size:14px; font-weight:600; color:#fff; text-shadow:0 1px 6px rgba(0,0,0,.25); }
    .sxd-alt .sxd-note a { display:inline; padding:0; background:none; box-shadow:none; color:#fff; text-decoration:underline !important; text-underline-offset:3px; font-weight:800; }
    .sxd-sc { margin-top:16px; padding:18px; border-radius:22px; background:linear-gradient(135deg,#EEF4FF,#F7F2FF 60%,#FFF4F8); border:1px solid #DCE4F7; font-family:'Figtree',system-ui,sans-serif; color:#16233F; }
    .sxd-sc-bas { display:flex; gap:12px; align-items:flex-start; }
    .sxd-sc-bas i { flex:0 0 44px; height:44px; border-radius:14px; display:grid; place-items:center; background:#fff; font-style:normal; font-size:22px; box-shadow:0 6px 14px -8px rgba(30,60,120,.5); }
    .sxd-sc-bas b { display:block; font-size:16px; line-height:1.35; } .sxd-sc-bas span { display:block; margin-top:3px; font-size:13.5px; color:#55657F; line-height:1.45; }
    .sxd-sc-l { display:grid; gap:6px; margin-top:12px; }
    .sxd-sc a { text-decoration:none !important; box-shadow:none; }
    .sxd-sc-l a { display:flex; justify-content:space-between; gap:10px; align-items:center; padding:10px 12px; border-radius:12px; background:rgba(255,255,255,.88); color:#16233F; font-weight:650; font-size:14px; }
    .sxd-sc-l a:hover { background:#fff; color:#16233F; } .sxd-sc-l em { flex:0 0 auto; font-style:normal; font-size:12px; font-weight:700; color:#2563EB; background:#EAF2FD; padding:2px 9px; border-radius:99px; }
    .sxd-sc-d { display:flex; gap:8px; flex-wrap:wrap; margin-top:12px; } .sxd-sc-d a { display:inline-flex; align-items:center; padding:10px 16px; border-radius:12px; font-weight:700; font-size:14px; }
    .sxd-sc-d .s { background:linear-gradient(135deg,#3B82F6,#1D4ED8); color:#fff; } .sxd-sc-d .s:hover { color:#fff; } .sxd-sc-d .t { background:#fff; color:#1D4ED8; border:1px solid #D6E2F5; }
    /* eski single.php eklemeleri varsa tekrar görünmesin */
    .sxd .sxs-forum-b, .sxd-dis ~ div > .sxs-forum-b, .sxd-sc ~ .sxs-sc { display:none !important; }
    @media (max-width:600px) {
        .sxd-dis { padding:14px; border-radius:24px; }
        .sxd { border-radius:20px; }
        .sxd-top { padding:16px; gap:12px; flex-wrap:wrap; }
        .sxd-file { flex-basis:48px; height:58px; }
        .sxd-head h2 { font-size:19px; }
        .sxd-rozet { width:100%; }
        .sxd-facts { grid-template-columns:repeat(2,minmax(0,1fr)); }
        .sxd-facts > div { padding:11px 14px; }
        .sxd-actions { grid-template-columns:minmax(0,1fr); padding:14px; }
        .sxd-alt a, .sxd-alt button { flex:1 1 auto; justify-content:center; }
        .sxd-note { margin:4px 0 0; width:100%; text-align:center; }
        .sxd-sc-d a { flex:1; justify-content:center; }
    }
    @media (prefers-reduced-motion: reduce) { .sxd-dis * { transition:none !important; } }
</style>

<div class="sxd-dis">
<section class="sxd" aria-labelledby="sxd-h-<?php echo $sxd_pid; ?>" data-sxd data-pid="<?php echo $sxd_pid; ?>" data-ajax="<?php echo esc_url($sxd_ajax); ?>">
    <div class="sxd-top">
        <span class="sxd-file t-<?php echo esc_attr($sxd_tone); ?>" aria-hidden="true"><b><?php echo esc_html($sxd_badge); ?></b></span>
        <div class="sxd-head">
            <h2 id="sxd-h-<?php echo $sxd_pid; ?>">Dosyayı indir</h2>
            <p>Ücretsiz, üyelik gerekmez. Butona bas, dosya cihazına insin.</p>
        </div>
        <div class="sxd-rozet" aria-hidden="true"><span>⬇️ <span data-sxd-count="indirme"><?php echo number_format_i18n($sxd_down); ?></span></span><span>❤️ <span data-sxd-count="tesekkur"><?php echo number_format_i18n($sxd_thanks); ?></span></span></div>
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
            <i aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v11M7 10l5 5 5-5"/><path d="M5 20h14"/></svg></i>
            <span><strong>Dosyayı indir</strong><?php if ($sxd_cta_sub !== ''): ?><small><?php echo esc_html($sxd_cta_sub); ?></small><?php endif; ?></span>
        </a>
        <?php endif; ?>
        <button type="button" class="sxd-thx" data-sxd-thanks aria-pressed="false">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21l7.8-7.5 1-1.1a5.5 5.5 0 0 0 0-7.8z"/></svg>
            <span data-sxd-thx-label>Teşekkür et</span>
            <em class="sxd-n" data-sxd-count="tesekkur"><?php echo number_format_i18n($sxd_thanks); ?></em>
        </button>
    </div>
</section>
<div class="sxd-alt">
    <?php if ($sxd_forum): ?><a class="sxd-forum" href="<?php echo esc_url($sxd_forum); ?>">💬 Forumda konuş <small>Soru sor, fikrini paylaş</small></a><?php endif; ?>
    <button type="button" data-sxd-share data-title="<?php echo esc_attr(get_the_title()); ?>" data-url="<?php echo esc_url($sxd_link); ?>">📤 Paylaş</button>
    <p class="sxd-note">Sen de dosya paylaşmak ister misin? <a href="https://soruindir.net/icerik-gonder/">İçerik gönder →</a></p>
</div>
</div>
<?php
// Soru-Cevap kartı: başlıktan ders ve sınıfı tahmin eder, ilgili soruları gösterir
if ($sxd_sc) {
    $sxd_tt = function_exists('mb_strtolower') ? mb_strtolower(strtr(get_the_title(), array('İ' => 'i', 'I' => 'ı')), 'UTF-8') : strtolower(get_the_title());
    $sxd_ders = ''; $sxd_sn = preg_match('/(\d{1,2})\s*\.?\s*sınıf/u', $sxd_tt, $sxd_m) ? (int) $sxd_m[1] : 0; if ($sxd_sn < 1 || $sxd_sn > 12) $sxd_sn = 0;
    foreach (array('Fen Bilimleri' => 'fen', 'Sosyal Bilgiler' => 'sosyal', 'T.C. İnkılap Tarihi' => 'inkılap', 'Türk Dili ve Edebiyatı' => 'edebiyat', 'Matematik' => 'matematik', 'Türkçe' => 'türkçe', 'İngilizce' => 'ingilizce', 'Din Kültürü' => 'din kültürü', 'Hayat Bilgisi' => 'hayat bilgisi', 'Fizik' => 'fizik', 'Kimya' => 'kimya', 'Biyoloji' => 'biyoloji', 'Coğrafya' => 'coğrafya', 'Tarih' => 'tarih', 'Felsefe' => 'felsefe') as $sxd_d => $sxd_k) if (strpos($sxd_tt, $sxd_k) !== false) { $sxd_ders = $sxd_d; break; }
    $sxd_mq = $sxd_ders ? array(array('key' => '_sc_ders', 'value' => $sxd_ders)) : array();
    $sxd_q = get_posts(array('post_type' => 'osc_soru', 'post_status' => 'publish', 'numberposts' => 3, 'meta_query' => $sxd_sn ? array_merge($sxd_mq, array(array('key' => '_sc_sinif', 'value' => $sxd_sn))) : $sxd_mq));
    if ($sxd_sn && count($sxd_q) < 3) $sxd_q = array_merge($sxd_q, get_posts(array('post_type' => 'osc_soru', 'post_status' => 'publish', 'numberposts' => 3 - count($sxd_q), 'exclude' => wp_list_pluck($sxd_q, 'ID'), 'meta_query' => $sxd_mq)));
    $sxd_scu = add_query_arg(array_filter(array('ders' => $sxd_ders, 'sinif' => $sxd_sn ?: '')), home_url('/soru-cevap/'));
    echo '<div class="sxd-sc"><div class="sxd-sc-bas"><i aria-hidden="true">🙋</i><div><b>' . ($sxd_ders ? esc_html($sxd_ders) . ' konusunda takıldığın bir soru mu var?' : 'Takıldığın bir soru mu var?') . '</b><span>Soru-Cevap’ta sor; öğretmenler ve öğrenciler adım adım açıklasın. Üye olmadan da sorabilirsin.</span></div></div>';
    if ($sxd_q) { echo '<div class="sxd-sc-l">'; foreach ($sxd_q as $sxd_p) { $sxd_c = (int) get_post_meta($sxd_p->ID, '_sc_cevap', true); echo '<a href="' . esc_url(OSC_Forum::url($sxd_p->ID)) . '"><span>' . esc_html($sxd_p->post_title) . '</span><em>' . ($sxd_c ? $sxd_c . ' cevap' : 'cevap bekliyor') . '</em></a>'; } echo '</div>'; }
    echo '<div class="sxd-sc-d"><a class="s" href="' . esc_url(home_url('/soru-cevap/sor/')) . '">✍️ Soru sor</a><a class="t" href="' . esc_url($sxd_scu) . '">' . ($sxd_ders ? esc_html($sxd_ders) . ' sorularını gör' : 'Tüm soruları gör') . ' →</a></div></div>';
}
?>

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
        var els = document.querySelectorAll('[data-sxd-count="' + name + '"]');
        for (var i = 0; i < els.length; i++) { var n = parseInt(els[i].textContent.replace(/\D/g, ''), 10); if (!isNaN(n)) els[i].textContent = (n + 1).toLocaleString('tr-TR'); }
    }
    var key = 'sxd_thx_' + pid, done = false;
    try { done = localStorage.getItem(key) === '1'; } catch (e) {}
    var thx = box.querySelector('[data-sxd-thanks]'), label = box.querySelector('[data-sxd-thx-label]');
    function markDone() { thx.classList.add('is-done'); thx.setAttribute('aria-pressed', 'true'); label.innerHTML = 'Teşekkür edildi'; }
    if (done) markDone();
    thx.addEventListener('click', function () {
        if (thx.classList.contains('is-done')) return;
        post('tesekkur'); bump('tesekkur'); markDone();
        try { localStorage.setItem(key, '1'); } catch (e) {}
    });
    box._sxdDownload = function () { post('indirme'); post('osc_track_download'); bump('indirme'); };
    var dl = box.querySelector('[data-sxd-download]');
    if (dl) dl.addEventListener('click', box._sxdDownload);
    var sh = document.querySelector('[data-sxd-share]');
    if (sh) sh.addEventListener('click', function () {
        var t = sh.getAttribute('data-title'), u = sh.getAttribute('data-url');
        if (navigator.share) { navigator.share({ title: t, url: u }).catch(function () {}); return; }
        window.open('https://wa.me/?text=' + encodeURIComponent(t + ' ' + u), '_blank', 'noopener');
    });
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
