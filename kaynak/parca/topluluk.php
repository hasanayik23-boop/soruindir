
/* =====================================================================
 * TOPLULUK: XP / rozet / haftalık liderlik, Soru-Cevap, kullanım
 * istatistiği ve hatırlatma e-postaları
 * ===================================================================== */
if (!class_exists('OSC_Oyun')) {

/** Ortak yardımcılar */
class OSC_Tk {
    public static function kisa_ad($u) {
        $u = is_object($u) ? $u : get_userdata($u); if (!$u) return 'Üye';
        $p = preg_split('/\s+/u', trim($u->display_name)); if (!$p || $p[0] === '') return 'Üye';
        $ad = $p[0]; if (count($p) > 1) $ad .= ' ' . mb_substr(end($p), 0, 1, 'UTF-8') . '.';
        return $ad;
    }
    public static function okul_k($s) { $s = trim(preg_replace('/\s+/u', ' ', mb_strtolower(strtr((string) $s, array('İ' => 'i', 'I' => 'ı')), 'UTF-8'))); return $s === '' ? '' : substr(md5($s), 0, 16); }
    public static function seviye($s) { return preg_match('/(\d{1,2})/', (string) $s, $m) ? (int) $m[1] : 0; }
    public static function rol($uid) { $r = get_user_meta($uid, 'osc_rol', true); return $r ? $r : (user_can($uid, 'edit_others_posts') ? 'yonetici' : 'ogrenci'); }
    public static function yol() { return isset($_SERVER['REQUEST_URI']) ? trim(strtok(wp_unslash($_SERVER['REQUEST_URI']), '?'), '/') : ''; }
    public static function ip() { $r = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : ''; foreach (array('HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR') as $h) { if (empty($_SERVER[$h])) continue; foreach (array_reverse(array_map('trim', explode(',', (string) $_SERVER[$h]))) as $x) if (filter_var($x, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) { $r = $x; break 2; } } return preg_replace('/[^0-9a-f:.]/i', '', $r); }
    /** sanal sayfa: tema başlığı + içerik + tema altlığı */
    public static function sayfa($baslik, $aciklama, $html, $kanonik, $ldjson = null) {
        global $wp_query; $wp_query->is_404 = false; status_header(200);
        add_filter('pre_get_document_title', function () use ($baslik) { return $baslik . ' | ' . get_bloginfo('name'); }, 99);
        add_filter('body_class', function ($c) { return array_diff($c, array('error404')); });
        add_action('wp_head', function () use ($aciklama, $kanonik, $ldjson, $baslik) {
            echo '<meta name="description" content="' . esc_attr(wp_trim_words($aciklama, 30, '…')) . '">' . "\n" . '<link rel="canonical" href="' . esc_url($kanonik) . '">' . "\n";
            echo '<meta property="og:title" content="' . esc_attr($baslik) . '"><meta property="og:description" content="' . esc_attr(wp_trim_words($aciklama, 30, '…')) . '"><meta property="og:url" content="' . esc_url($kanonik) . '"><meta property="og:type" content="article">' . "\n";
            if ($ldjson) echo '<script type="application/ld+json">' . wp_json_encode($ldjson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
        }, 1);
        get_header(); echo $html; get_footer(); exit;
    }
    public static function css() { return '--i:#13304F;--i2:#5B7189;--c:#E3EBF3;--m:#2F80ED;--y:#22A06B;font-family:Figtree,system-ui,-apple-system,"Segoe UI",sans-serif;color:var(--i)'; }
}

/* ---------------------------------------------------------------------
 * XP, seviye, rozet ve haftalık liderlik
 * ------------------------------------------------------------------- */
class OSC_Oyun {
    public static $rozetler = array(
        'ilk'     => array('🌱', 'İlk adım', 'İlk testini çöz'),
        't10'     => array('📘', 'Çalışkan', '10 test çöz'),
        't50'     => array('📚', 'Kitap kurdu', '50 test çöz'),
        't100'    => array('🏛️', 'Test ustası', '100 test çöz'),
        'tam1'    => array('💯', 'Kusursuz', 'Bir testten 100 puan al'),
        'tam10'   => array('🎯', 'Keskin nişancı', '10 testten 100 puan al'),
        'seri3'   => array('🔥', 'Isınıyor', '3 gün üst üste test çöz'),
        'seri7'   => array('⚡', 'Bir hafta durmadan', '7 gün üst üste test çöz'),
        'seri30'  => array('🌋', 'Durdurulamaz', '30 gün üst üste test çöz'),
        'odev5'   => array('📝', 'Sorumluluk sahibi', '5 ödev ya da sınav teslim et'),
        'yardim'  => array('🤝', 'Yardımsever', 'Soru-Cevap’ta 10 cevap yaz'),
        'cozum'   => array('🧠', 'Çözüm ortağı', 'Bir cevabın çözüm olarak seçilsin'),
        'cozum10' => array('🏆', 'Usta çözücü', '10 cevabın çözüm olarak seçilsin'),
    );
    public function __construct() {
        add_action('osc_cozum_kaydedildi', array($this, 'cozum'), 10, 3);
        add_action('osc_teslim_edildi', array($this, 'teslim'), 10, 3);
        add_action('wp_ajax_osc_oyun_ozet', array($this, 'ajax_ozet'));
        add_action('wp_ajax_osc_oyun_profil', array($this, 'ajax_profil'));
        add_shortcode('osc_liderlik', '__return_empty_string');
        add_action('wp_footer', array($this, 'panel_betik'), 50);

    }
    public static function hafta($t = null) { return wp_date('oW', $t ? $t : time()); }
    public static function hk($h = null) { return 'osc_xph_' . ($h ? $h : self::hafta()); }
    public static function seviye($xp) { return (int) floor(sqrt(max(0, $xp) / 40)) + 1; }
    public static function seviye_xp($sv) { return ($sv - 1) * ($sv - 1) * 40; }
    public static function ekle($uid, $xp, $neden = '') {
        $uid = (int) $uid; $xp = (int) $xp; if (!$uid || !$xp) return;
        update_user_meta($uid, 'osc_xp', (int) get_user_meta($uid, 'osc_xp', true) + $xp);
        $k = self::hk(); update_user_meta($uid, $k, (int) get_user_meta($uid, $k, true) + $xp);
        $ks = get_user_meta($uid, 'osc_xph_k', true); $ks = is_array($ks) ? $ks : array();
        if (!in_array($k, $ks, true)) { $ks[] = $k; while (count($ks) > 3) delete_user_meta($uid, array_shift($ks)); update_user_meta($uid, 'osc_xph_k', $ks); }
        $l = get_user_meta($uid, 'osc_xp_log', true); $l = is_array($l) ? $l : array();
        array_unshift($l, array('x' => $xp, 'n' => $neden, 't' => time())); update_user_meta($uid, 'osc_xp_log', array_slice($l, 0, 15));
    }
    private static function say($uid, $k, $n = 1) { $v = (int) get_user_meta($uid, $k, true) + $n; update_user_meta($uid, $k, $v); return $v; }
    public function cozum($uid, $qid, $puan) {
        if (!$uid) return;
        $gun = wp_date('Ymd'); $g = get_user_meta($uid, 'osc_xp_gun', true);
        if (!is_array($g) || ($g['d'] ?? '') !== $gun) $g = array('d' => $gun, 'q' => array());
        $tekrar = in_array((int) $qid, $g['q'], true); $g['q'][] = (int) $qid; $g['q'] = array_slice(array_unique($g['q']), -60); update_user_meta($uid, 'osc_xp_gun', $g);
        self::ekle($uid, $tekrar ? 2 : 10 + (int) floor($puan / 10), $tekrar ? 'Test tekrarı' : 'Test çözüldü (' . (int) $puan . ' puan)');
        if (!$tekrar) self::say($uid, 'osc_n_test');
        if ($puan >= 100 && !$tekrar) self::say($uid, 'osc_n_tam');
        // seri
        $son = (string) get_user_meta($uid, 'osc_seri_gun', true); $dun = wp_date('Ymd', time() - DAY_IN_SECONDS);
        if ($son !== $gun) { $s = $son === $dun ? (int) get_user_meta($uid, 'osc_seri', true) + 1 : 1; update_user_meta($uid, 'osc_seri', $s); update_user_meta($uid, 'osc_seri_gun', $gun); if ($s > (int) get_user_meta($uid, 'osc_seri_max', true)) update_user_meta($uid, 'osc_seri_max', $s); if ($s > 1) self::ekle($uid, min(10, $s), $s . ' günlük seri'); }
        self::rozet_kontrol($uid);
    }
    public function teslim($uid, $ot, $r) {
        if (!$uid) return;
        self::ekle($uid, 20 + (int) floor(((int) ($r['puan'] ?? 0)) / 10), ($ot->tur === 'odev' ? 'Ödev' : 'Sınav') . ' teslim edildi');
        self::say($uid, 'osc_n_odev'); self::rozet_kontrol($uid);
    }
    public static function rozet_ver($uid, $k) {
        $r = get_user_meta($uid, 'osc_rozet', true); $r = is_array($r) ? $r : array();
        if (isset($r[$k]) || !isset(self::$rozetler[$k])) return false;
        $r[$k] = time(); update_user_meta($uid, 'osc_rozet', $r);
        $y = get_user_meta($uid, 'osc_rozet_yeni', true); $y = is_array($y) ? $y : array(); $y[] = $k; update_user_meta($uid, 'osc_rozet_yeni', array_slice($y, -5));
        self::ekle($uid, 25, 'Rozet: ' . self::$rozetler[$k][1]);
        return true;
    }
    public static function rozet_kontrol($uid) {
        $n = (int) get_user_meta($uid, 'osc_n_test', true); $tam = (int) get_user_meta($uid, 'osc_n_tam', true); $seri = (int) get_user_meta($uid, 'osc_seri_max', true); $od = (int) get_user_meta($uid, 'osc_n_odev', true);
        $cv = (int) get_user_meta($uid, 'osc_n_cevap', true); $kb = (int) get_user_meta($uid, 'osc_n_kabul', true);
        $kosul = array('ilk' => $n >= 1, 't10' => $n >= 10, 't50' => $n >= 50, 't100' => $n >= 100, 'tam1' => $tam >= 1, 'tam10' => $tam >= 10, 'seri3' => $seri >= 3, 'seri7' => $seri >= 7, 'seri30' => $seri >= 30, 'odev5' => $od >= 5, 'yardim' => $cv >= 10, 'cozum' => $kb >= 1, 'cozum10' => $kb >= 10);
        foreach ($kosul as $k => $v) if ($v) self::rozet_ver($uid, $k);
    }
    /** haftalık lig: kapsam genel | seviye | okul | sinif */
    public static function lig($kapsam, $uid = 0, $limit = 10, $hafta = null, $seviye = 0) {
        global $wpdb; $k = self::hk($hafta); $um = $wpdb->usermeta;
        $okul = $uid ? (string) get_user_meta($uid, 'osc_okul_k', true) : ''; $sv = $uid ? (int) get_user_meta($uid, 'osc_sinif_k', true) : (int) $seviye;
        $j = "JOIN $um r ON r.user_id = x.user_id AND r.meta_key = 'osc_rol' AND r.meta_value = 'ogrenci' LEFT JOIN $um g ON g.user_id = x.user_id AND g.meta_key = 'osc_lig_gizli'"; $w = "x.meta_key = %s AND (g.meta_value IS NULL OR g.meta_value = '' OR g.meta_value = '0')"; $p = array($k);
        if ($kapsam === 'okul' || $kapsam === 'sinif') { if ($okul === '') return array('liste' => array(), 'sira' => 0, 'eksik' => 'okul'); $j .= " JOIN $um o ON o.user_id = x.user_id AND o.meta_key = 'osc_okul_k' AND o.meta_value = %s"; array_unshift($p, $okul); }
        if ($kapsam === 'seviye' || $kapsam === 'sinif') { if (!$sv) return array('liste' => array(), 'sira' => 0, 'eksik' => 'sinif'); $j .= " JOIN $um s ON s.user_id = x.user_id AND s.meta_key = 'osc_sinif_k' AND s.meta_value = %s"; $p = $kapsam === 'sinif' ? array($okul, (string) $sv, $k) : array((string) $sv, $k); }
        $sat = $wpdb->get_results($wpdb->prepare("SELECT x.user_id, x.meta_value AS xp FROM $um x $j WHERE $w ORDER BY (x.meta_value + 0) DESC, x.user_id ASC LIMIT " . (int) $limit, $p));
        $liste = array(); foreach ($sat as $i => $s) { $u = get_userdata($s->user_id); if (!$u) continue; $liste[] = array('s' => $i + 1, 'ad' => OSC_Tk::kisa_ad($u), 'xp' => (int) $s->xp, 'sv' => self::seviye((int) get_user_meta($s->user_id, 'osc_xp', true)), 'ben' => (int) $s->user_id === (int) $uid ? 1 : 0); }
        $sira = 0;
        if ($uid) { $bx = (int) get_user_meta($uid, $k, true); if ($bx > 0) { $pp = $p; $pp[] = $bx; $sira = 1 + (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $um x $j WHERE $w AND (x.meta_value + 0) > %d", $pp)); } }
        return array('liste' => $liste, 'sira' => $sira);
    }
    public static function ozet($uid) {
        $xp = (int) get_user_meta($uid, 'osc_xp', true); $sv = self::seviye($xp);
        $r = get_user_meta($uid, 'osc_rozet', true); $r = is_array($r) ? $r : array();
        $roz = array(); foreach (self::$rozetler as $k => $v) $roz[] = array('k' => $k, 'ik' => $v[0], 'ad' => $v[1], 'ac' => $v[2], 'var' => isset($r[$k]) ? wp_date('j M Y', $r[$k]) : '');
        $yeni = get_user_meta($uid, 'osc_rozet_yeni', true); delete_user_meta($uid, 'osc_rozet_yeni');
        $okul = (string) get_user_meta($uid, 'osc_okul', true); $sinif = (string) get_user_meta($uid, 'osc_sinif', true);
        if (!get_user_meta($uid, 'osc_sinif_k', true) && $sinif) update_user_meta($uid, 'osc_sinif_k', OSC_Tk::seviye($sinif));
        if ($okul && !get_user_meta($uid, 'osc_okul_k', true)) update_user_meta($uid, 'osc_okul_k', OSC_Tk::okul_k($okul));
        $seri_gun = (string) get_user_meta($uid, 'osc_seri_gun', true); $seri = in_array($seri_gun, array(wp_date('Ymd'), wp_date('Ymd', time() - DAY_IN_SECONDS)), true) ? (int) get_user_meta($uid, 'osc_seri', true) : 0;
        return array('xp' => $xp, 'sv' => $sv, 'sv_bas' => self::seviye_xp($sv), 'sv_son' => self::seviye_xp($sv + 1), 'hafta' => (int) get_user_meta($uid, self::hk(), true), 'seri' => $seri,
            'rozet' => $roz, 'yeni' => is_array($yeni) ? array_values(array_intersect_key(array_map(function ($k) { return OSC_Oyun::$rozetler[$k][0] . ' ' . OSC_Oyun::$rozetler[$k][1]; }, array_combine($yeni, $yeni)), self::$rozetler)) : array(),
            'okul' => $okul, 'sinif' => $sinif, 'seviye' => (int) get_user_meta($uid, 'osc_sinif_k', true), 'gizli' => (int) get_user_meta($uid, 'osc_lig_gizli', true), 'log' => array_map(function ($x) { return array('x' => $x['x'], 'n' => $x['n'], 't' => human_time_diff($x['t']) . ' önce'); }, is_array($lg = get_user_meta($uid, 'osc_xp_log', true)) ? $lg : array()),
            'rol' => OSC_Tk::rol($uid));
    }
    public function ajax_ozet() {
        $uid = get_current_user_id(); if (!$uid) wp_send_json_error('Giriş yapın.');
        $o = self::ozet($uid); $o['lig'] = array();

        wp_send_json_success($o);
    }
    public function ajax_profil() {
        $uid = get_current_user_id(); if (!$uid) wp_send_json_error('Giriş yapın.'); check_ajax_referer('osc_oyun', 'nonce');
        $okul = sanitize_text_field(wp_unslash($_POST['okul'] ?? '')); $okul = mb_substr($okul, 0, 120, 'UTF-8'); $sv = max(0, min(12, (int) ($_POST['seviye'] ?? 0)));
        update_user_meta($uid, 'osc_okul', $okul); update_user_meta($uid, 'osc_okul_k', OSC_Tk::okul_k($okul));
        if ($sv) { update_user_meta($uid, 'osc_sinif_k', $sv); update_user_meta($uid, 'osc_sinif', $sv . '. sınıf'); }
        update_user_meta($uid, 'osc_lig_gizli', !empty($_POST['gizli']) ? 1 : 0);
        $this->ajax_ozet();
    }
    public function ajax_lig() {
        $sv = max(0, min(12, (int) ($_REQUEST['seviye'] ?? 0)));
        $c = 'osc_lig_' . self::hafta() . '_' . $sv; $v = get_transient($c);
        if ($v === false) { $v = self::lig($sv ? 'seviye' : 'genel', 0, 20, null, $sv); set_transient($c, $v, 5 * MINUTE_IN_SECONDS); }
        wp_send_json_success($v);
    }
    /** pazartesi: geçen haftanın her seviyedeki ilk 3'üne rozet */
    public function hafta_kapat() {
        $onceki = self::hafta(time() - 7 * DAY_IN_SECONDS); if (get_option('osc_oyun_kapanan') === $onceki) return;
        update_option('osc_oyun_kapanan', $onceki, false);
        global $wpdb; $um = $wpdb->usermeta; $k = self::hk($onceki);
        foreach (range(1, 12) as $sv) {
            $ids = $wpdb->get_col($wpdb->prepare("SELECT x.user_id FROM $um x JOIN $um s ON s.user_id = x.user_id AND s.meta_key = 'osc_sinif_k' AND s.meta_value = %s JOIN $um r ON r.user_id = x.user_id AND r.meta_key = 'osc_rol' AND r.meta_value = 'ogrenci' WHERE x.meta_key = %s AND (x.meta_value + 0) >= 50 ORDER BY (x.meta_value + 0) DESC LIMIT 3", (string) $sv, $k));
            foreach ($ids as $id) self::rozet_ver((int) $id, 'yildiz');
        }
    }
    public function kisa_kod() {
        $sec = ''; foreach (range(1, 12) as $s) $sec .= '<option value="' . $s . '">' . $s . '. sınıflar</option>';
        return '<div class="osc-lig-k" style="' . OSC_Tk::css() . ';max-width:640px;margin:0 auto"><div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px"><b style="font-size:19px">🏆 Haftanın liderleri</b><select id="osc-lig-sv" style="padding:8px 12px;border-radius:10px;border:1px solid #DCE6F0"><option value="0">Türkiye geneli</option>' . $sec . '</select></div><div id="osc-lig-l">Yükleniyor…</div><p style="color:#8AA2BA;font-size:12.5px;margin-top:8px">Sıralama her pazartesi sıfırlanır. Öğrenci adları gizlilik için kısaltılarak gösterilir.</p></div>
<script>(function(){var s=document.getElementById("osc-lig-sv"),l=document.getElementById("osc-lig-l");function y(){var f=new FormData();f.append("action","osc_oyun_lig");f.append("seviye",s.value);fetch(' . wp_json_encode(admin_url('admin-ajax.php')) . ',{method:"POST",body:f}).then(function(r){return r.json()}).then(function(j){var d=j.data.liste;l.innerHTML=d.length?d.map(function(x){return\'<div style="display:flex;align-items:center;gap:12px;padding:10px 14px;margin-bottom:6px;border-radius:14px;background:\'+(x.s<4?"#FFF8E6":"#F7FAFD")+\'"><b style="width:28px;text-align:center">\'+(["🥇","🥈","🥉"][x.s-1]||x.s)+\'</b><span style="flex:1;font-weight:600">\'+x.ad.replace(/</g,"&lt;")+\' <small style="color:#8AA2BA">Sv \'+x.sv+\'</small></span><b style="color:#2F80ED">\'+x.xp+\' XP</b></div>\'}).join(""):"<p>Bu hafta henüz puan toplayan yok. İlk sen ol!</p>"})}s.onchange=y;y()})();</script>';
    }
    /** öğrenci panelinin içine seviye / rozet / lig kutusu */
    public function panel_betik() {
        if (!is_user_logged_in() || !is_singular()) return; global $post; if (!$post || !has_shortcode($post->post_content, 'osc_ogrenci_paneli')) return; ?>
<style>
.oy-k{margin:16px 0;padding:20px;border-radius:22px;background:#fff;border:1px solid #E3EBF3;box-shadow:0 14px 32px -28px rgba(19,48,79,.5);<?php echo OSC_Tk::css(); ?>}
.oy-ust{display:grid;grid-template-columns:auto 1fr auto;gap:16px;align-items:center}
.oy-sv{width:74px;height:74px;border-radius:50%;display:grid;place-items:center;background:conic-gradient(#2F80ED calc(var(--p)*1%),#E8EEF6 0);position:relative}
.oy-sv:before{content:"";position:absolute;inset:7px;border-radius:50%;background:#fff}
.oy-sv b{position:relative;font-size:22px;line-height:1;text-align:center}.oy-sv b small{display:block;font-size:10px;color:#8AA2BA;font-weight:600}
.oy-ust h3{margin:0 !important;font-size:18px}.oy-ust p{margin:3px 0 0 !important;color:#5B7189;font-size:13.5px}
.oy-cub{height:8px;border-radius:99px;background:#E8EEF6;margin-top:8px;overflow:hidden}.oy-cub i{display:block;height:100%;background:linear-gradient(90deg,#2F80ED,#22A06B);border-radius:99px}
.oy-mini{display:flex;gap:8px}.oy-mini div{padding:8px 12px;border-radius:14px;background:#F7FAFD;text-align:center;min-width:76px}.oy-mini b{display:block;font-size:18px}.oy-mini small{font-size:11.5px;color:#5B7189}
.oy-roz{display:grid;grid-template-columns:repeat(auto-fill,minmax(92px,1fr));gap:8px;margin-top:16px}
.oy-roz div{text-align:center;padding:10px 6px;border-radius:14px;background:#F7FAFD;border:1px solid #EEF3F8;font-size:11.5px;color:#5B7189;line-height:1.3}
.oy-roz div span{display:block;font-size:26px;margin-bottom:4px}.oy-roz div b{display:block;font-size:12px;color:#13304F}
.oy-roz div.yok{opacity:.45;filter:grayscale(1)}.oy-roz div.var{background:#FFF8E6;border-color:#FDE4A7}
.oy-lig{margin-top:18px}.oy-sek{display:flex;gap:6px;flex-wrap:wrap;margin:8px 0}.oy-sek button{border:1px solid #DCE6F0;background:#fff;border-radius:99px;padding:7px 13px;font:600 13px inherit;font-family:inherit;cursor:pointer;color:#46607A}.oy-sek button.on{background:#13304F;color:#fff;border-color:#13304F}
.oy-sat{display:flex;align-items:center;gap:12px;padding:9px 12px;border-radius:12px;background:#F7FAFD;margin-bottom:5px;font-size:14px}.oy-sat.ben{background:#EAF2FD;outline:2px solid #2F80ED}.oy-sat b.s{width:28px;text-align:center}.oy-sat span{flex:1;font-weight:600}.oy-sat em{font-style:normal;font-weight:800;color:#2F80ED}
.oy-form{display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding:12px;border-radius:14px;background:#FFF8E6;margin:8px 0;font-size:13.5px}.oy-form input[type=text],.oy-form select{padding:8px 10px;border:1px solid #E5D3A4;border-radius:10px;font:inherit}.oy-form input[type=text]{flex:1;min-width:180px}.oy-form button{border:0;background:#13304F;color:#fff;border-radius:10px;padding:9px 14px;font-weight:700;cursor:pointer}
.oy-toast{position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:9999;background:#13304F;color:#fff;padding:14px 20px;border-radius:16px;font-weight:700;box-shadow:0 18px 40px -16px rgba(0,0,0,.5)}
@media(max-width:640px){.oy-ust{grid-template-columns:auto 1fr}.oy-mini{grid-column:1/-1}}
</style>
<script>
(function () {
  var A = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, N = <?php echo wp_json_encode(wp_create_nonce('osc_oyun')); ?>, kok = document.getElementById('osc-op'), kap = null, D = null, sek = 'sinif';
  if (!kok) return;
  function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
  function yerlestir() { if (kap && kok.contains(kap)) return true; var k = kok.querySelector('.osc-op-kartlar'); if (!k) return false; kap = kap || document.createElement('div'); kap.className = 'oy-k'; k.insertAdjacentElement('afterend', kap); if (D) ciz(); return true; }
  new MutationObserver(yerlestir).observe(kok, { childList: true, subtree: false });
  function al(fd) { fd = fd || new FormData(); if (!fd.get('action')) fd.append('action', 'osc_oyun_ozet'); return fetch(A, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.success) throw 0; D = j.data; yerlestir(); ciz(); if (D.yeni && D.yeni.length) { var t = document.createElement('div'); t.className = 'oy-toast'; t.textContent = '🎉 Yeni rozet: ' + D.yeni.join(', '); document.body.appendChild(t); setTimeout(function () { t.remove(); }, 5000); } }).catch(function () {}); }
  var AD = { sinif: 'Sınıfım', okul: 'Okulum', seviye: 'Seviyem (Türkiye)', genel: 'Türkiye geneli' };
  function ciz() {
    if (!kap) return;
    var p = D.sv_son > D.sv_bas ? Math.round((D.xp - D.sv_bas) / (D.sv_son - D.sv_bas) * 100) : 0;
    var form = (!D.okul || !D.seviye) ? '<div class="oy-form"><b>Sınıf ve okul ligine katıl:</b><input type="text" id="oy-okul" placeholder="Okulunun adı (ör. Atatürk Ortaokulu, Kadıköy)" value="' + esc(D.okul) + '"><select id="oy-sv"><option value="">Sınıf</option>' + [1,2,3,4,5,6,7,8,9,10,11,12].map(function (s) { return '<option value="' + s + '"' + (D.seviye === s ? ' selected' : '') + '>' + s + '. sınıf</option>'; }).join('') + '</select><button type="button" id="oy-kay">Kaydet</button></div>' : '';
    kap.innerHTML = '<div class="oy-ust"><div class="oy-sv" style="--p:' + p + '"><b>' + D.sv + '<small>SEVİYE</small></b></div><div><h3>' + D.xp + ' XP</h3><p>Bir sonraki seviyeye <b>' + Math.max(0, D.sv_son - D.xp) + ' XP</b> kaldı</p><div class="oy-cub"><i style="width:' + p + '%"></i></div></div><div class="oy-mini"><div><b>' + D.hafta + '</b><small>Bu hafta XP</small></div><div><b>' + (D.seri ? '🔥 ' + D.seri : '0') + '</b><small>Günlük seri</small></div></div></div>' +
      '<div class="oy-roz">' + D.rozet.map(function (r) { return '<div class="' + (r.var ? 'var' : 'yok') + '" title="' + esc(r.ac + (r.var ? ' · ' + r.var : '')) + '"><span>' + r.ik + '</span><b>' + esc(r.ad) + '</b>' + esc(r.var ? r.var : r.ac) + '</div>'; }).join('') + '</div>' +
      '<p style="color:#8AA2BA;font-size:12px;margin:12px 0 0 !important">Her test 10 XP + puanının onda biri, ödev ve sınav teslimi 20 XP, rozetler 25 XP kazandırır. XP ve rozetlerini yalnızca sen görürsün.</p>';

  }
  function kaydet() { var f = new FormData(); f.append('action', 'osc_oyun_profil'); f.append('nonce', N); var o = kap.querySelector('#oy-okul'), s = kap.querySelector('#oy-sv'); f.append('okul', o ? o.value : D.okul); f.append('seviye', s ? s.value : D.seviye); if (kap.querySelector('#oy-gizli').checked) f.append('gizli', 1); al(f); }
  al();
})();
</script>
<?php }
}

/* ---------------------------------------------------------------------
 * SORU-CEVAP
 * ------------------------------------------------------------------- */
class OSC_Forum {
    const TUR = 'osc_soru';
    public static $dersler = array('Matematik', 'Türkçe', 'Fen Bilimleri', 'Sosyal Bilgiler', 'T.C. İnkılap Tarihi', 'İngilizce', 'Din Kültürü', 'Hayat Bilgisi', 'Türk Dili ve Edebiyatı', 'Fizik', 'Kimya', 'Biyoloji', 'Tarih', 'Coğrafya', 'Felsefe', 'Diğer', 'Öğretmenler odası');
    public function __construct() {
        add_action('init', array($this, 'kayit'));
        add_action('template_redirect', array($this, 'yonlendir'), 5);
        foreach (array('sor', 'cevap', 'oy', 'kabul', 'sikayet') as $a) add_action('wp_ajax_osc_sc_' . $a, array($this, 'ajax_' . $a));
        add_action('wp_ajax_nopriv_osc_sc_sor', array($this, 'ajax_misafir_sor'));
        add_action('template_redirect', array($this, 'arama_kaydet'), 1); add_action('wp_ajax_nopriv_osc_sc_cevap', array($this, 'ajax_misafir_cevap'));
        add_action('wp_ajax_nopriv_osc_sc_pow', array($this, 'ajax_pow')); add_action('wp_ajax_osc_sc_pow', array($this, 'ajax_pow'));
        add_action('transition_post_status', function ($y, $e, $p) { if ($p->post_type === self::TUR && $y === 'publish' && $e !== 'publish') { delete_transient('osc_sc_sayi'); } }, 10, 3);
        add_action('admin_init', array($this, 'ayar_kayit'));
        add_action('admin_menu', array($this, 'onay_menu'));
        add_action('admin_post_osc_sc_onay', array($this, 'onay_islem'));
        add_filter('post_row_actions', function ($a, $p) { if ($p->post_type === self::TUR && $p->post_status === 'pending' && current_user_can('edit_others_posts')) $a = array('osc_onay' => '<a style="color:#008a20;font-weight:600" href="' . esc_url(self::onay_url('p', $p->ID, 'onay')) . '">✓ Onayla</a>') + $a; return $a; }, 10, 2);
    }
    public function kayit() {
        register_post_type(self::TUR, array('label' => 'Soru-Cevap', 'labels' => array('name' => 'Soru-Cevap', 'singular_name' => 'Soru', 'menu_name' => 'Soru-Cevap', 'all_items' => 'Tüm sorular'), 'public' => false, 'show_ui' => true, 'menu_icon' => 'dashicons-format-chat', 'menu_position' => 27, 'supports' => array('title', 'editor', 'author', 'comments'), 'capability_type' => 'post'));
    }
    public static function url($id = 0) { if (!$id) return home_url('/soru-cevap/'); $p = get_post($id); return home_url('/soru-cevap/' . (int) $id . '-' . ($p ? sanitize_title(remove_accents(mb_substr($p->post_title, 0, 70, 'UTF-8'))) : '') . '/'); }
    public static function onay_url($tip, $id, $is) { return wp_nonce_url(admin_url('admin-post.php?action=osc_sc_onay&t=' . $tip . '&id=' . (int) $id . '&is=' . $is), 'osc_sc_onay'); }
    public static function bekleyen() { return (int) wp_count_posts(self::TUR)->pending + (int) get_comments(array('type' => 'osc_cevap', 'status' => 'hold', 'count' => true)); }
    public function onay_menu() {
        $n = self::bekleyen();
        add_submenu_page('edit.php?post_type=' . self::TUR, 'Onay bekleyenler', 'Onay bekleyenler' . ($n ? ' <span class="awaiting-mod">' . $n . '</span>' : ''), 'edit_others_posts', 'osc-sc-onay', array($this, 'onay_sayfa'));
        if ($n) { global $menu; foreach ((array) $menu as $i => $m) if (isset($m[2]) && $m[2] === 'edit.php?post_type=' . self::TUR) $menu[$i][0] .= ' <span class="awaiting-mod">' . $n . '</span>'; }
    }
    public function onay_islem() {
        if (!current_user_can('edit_others_posts')) wp_die('Yetkiniz yok.'); check_admin_referer('osc_sc_onay');
        $t = $_GET['t'] ?? ''; $id = (int) ($_GET['id'] ?? 0); $is = $_GET['is'] ?? '';
        if ($t === 'p' && get_post_type($id) === self::TUR) { if ($is === 'onay') wp_update_post(array('ID' => $id, 'post_status' => 'publish')); elseif ($is === 'sil') wp_trash_post($id); }
        if ($t === 'c' && ($c = get_comment($id)) && $c->comment_type === 'osc_cevap') { if ($is === 'onay') { wp_set_comment_status($id, 'approve'); $this->cevap_sayac((int) $c->comment_post_ID); do_action('osc_sc_cevap', (int) $c->comment_post_ID, $id); } elseif ($is === 'sil') wp_trash_comment($id); }
        if ($t === 'hepsi' && $is === 'onay') { foreach (get_posts(array('post_type' => self::TUR, 'post_status' => 'pending', 'numberposts' => 200, 'fields' => 'ids')) as $p) wp_update_post(array('ID' => $p, 'post_status' => 'publish')); foreach (get_comments(array('type' => 'osc_cevap', 'status' => 'hold', 'number' => 200)) as $c) { wp_set_comment_status($c->comment_ID, 'approve'); $this->cevap_sayac((int) $c->comment_post_ID); } }
        wp_safe_redirect(wp_get_referer() ? wp_get_referer() : admin_url('edit.php?post_type=' . self::TUR . '&page=osc-sc-onay')); exit;
    }
    public function onay_sayfa() {
        $ps = get_posts(array('post_type' => self::TUR, 'post_status' => 'pending', 'numberposts' => 100));
        $cs = get_comments(array('type' => 'osc_cevap', 'status' => 'hold', 'number' => 100)); ?>
<div class="wrap"><h1 class="wp-heading-inline">Soru-Cevap: onay bekleyenler</h1>
<?php if ($ps || $cs): ?> <a class="page-title-action" href="<?php echo esc_url(self::onay_url('hepsi', 0, 'onay')); ?>" onclick="return confirm('Bekleyenlerin hepsi onaylansın mı?')">Hepsini onayla</a><?php endif; ?>
<style>.osc-on{background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:14px 16px;margin:10px 0;display:flex;gap:14px;align-items:flex-start}.osc-on .m{flex:1}.osc-on h3{margin:0 0 4px}.osc-on p{margin:6px 0 0;color:#3c434a;white-space:pre-wrap}.osc-on small{color:#646970}.osc-on .b{display:flex;gap:6px;flex-shrink:0}.osc-on .b a.on{background:#008a20;border-color:#008a20;color:#fff}</style>
<h2>Sorular (<?php echo count($ps); ?>)</h2>
<?php if (!$ps) echo '<p>Onay bekleyen soru yok.</p>'; foreach ($ps as $p) { $u = get_userdata($p->post_author); ?>
<div class="osc-on"><div class="m"><h3><?php echo esc_html($p->post_title); ?></h3><small><?php $sxmi = get_post_meta($p->ID, '_sc_misafir', true); echo esc_html($u ? $u->display_name . ' · ' . $u->user_email : ($sxmi ? $sxmi . ' (misafir)' : '')); ?> · <?php echo esc_html(human_time_diff(get_post_time('U', true, $p)) . ' önce'); ?></small><p><?php echo esc_html(wp_strip_all_tags($p->post_content)); ?></p></div>
<div class="b"><a class="button on" href="<?php echo esc_url(self::onay_url('p', $p->ID, 'onay')); ?>">✓ Onayla</a><a class="button" href="<?php echo esc_url(get_edit_post_link($p->ID)); ?>">Düzenle</a><a class="button" style="color:#b32d2e" href="<?php echo esc_url(self::onay_url('p', $p->ID, 'sil')); ?>">Sil</a></div></div>
<?php } ?>
<h2 style="margin-top:24px">Cevaplar (<?php echo count($cs); ?>)</h2>
<?php if (!$cs) echo '<p>Onay bekleyen cevap yok.</p>'; foreach ($cs as $c) { ?>
<div class="osc-on"><div class="m"><h3 style="font-size:14px">Soru: <?php echo esc_html(get_the_title($c->comment_post_ID)); ?></h3><small><?php echo esc_html($c->comment_author . ' · ' . $c->comment_author_email . ' · ' . human_time_diff(strtotime($c->comment_date_gmt . ' UTC')) . ' önce'); ?></small><p><?php echo esc_html($c->comment_content); ?></p></div>
<div class="b"><a class="button on" href="<?php echo esc_url(self::onay_url('c', $c->comment_ID, 'onay')); ?>">✓ Onayla</a><a class="button" style="color:#b32d2e" href="<?php echo esc_url(self::onay_url('c', $c->comment_ID, 'sil')); ?>">Sil</a></div></div>
<?php } ?></div>
<?php }
    /** üye olmadan soru: takma adla, her zaman onaya düşer */
    public function ajax_pow() { nocache_headers(); wp_send_json_success(OSC_Sc_YZ::jeton()); }
    public function ajax_misafir_sor() {
        if (class_exists('OSC_Sc_YZ') && !OSC_Sc_YZ::ayar()['misafir_soru']) wp_send_json_error('Soru sormak için giriş yapın.');
        $hg = OSC_Sc_YZ::denetle_misafir(); if ($hg) wp_send_json_error($hg);
        $ip = md5(OSC_Tk::ip() . wp_salt('nonce')); $kh = 'osc_scm_h_' . $ip; $kg = 'osc_scm_g_' . $ip;
        if ((int) get_transient($kh) >= 2 || (int) get_transient($kg) >= 5) wp_send_json_error('Kısa sürede çok fazla soru gönderdiniz. Daha sonra tekrar deneyin ya da üye olun.');
        if ((int) wp_count_posts(self::TUR)->pending >= 200) wp_send_json_error('Şu anda misafir sorusu alınamıyor. Üye olarak sorabilirsiniz.');
        $ad = trim(preg_replace('/\s+/u', ' ', sanitize_text_field(wp_unslash($_POST['takma'] ?? ''))));
        $b = self::temiz($_POST['baslik'] ?? ''); $m = self::temiz($_POST['metin'] ?? ''); $duz = trim(preg_replace('/\s+/u', ' ', $b . ' ' . $m));
        if (mb_strlen($ad, 'UTF-8') < 2 || mb_strlen($ad, 'UTF-8') > 30) wp_send_json_error('Takma adınız 2–30 karakter olmalı.');
        if (mb_strlen($b, 'UTF-8') < 12 || mb_strlen($b, 'UTF-8') > 150) wp_send_json_error('Başlık 12–150 karakter olmalı. Sorunuzu kısaca özetleyin.');
        if (mb_strlen($m, 'UTF-8') < 20 || mb_strlen($m, 'UTF-8') > 3000) wp_send_json_error('Sorunuzu biraz daha ayrıntılı yazın (20–3000 karakter).');
        if (preg_match('#(https?://|www\.|\.com\b|\.net\b|@)#i', $duz)) wp_send_json_error('Misafir sorularında bağlantı ve e-posta adresi kullanılamaz.');
        if (preg_match('/(.)\1{9,}/u', $duz)) wp_send_json_error('Lütfen anlamlı bir metin yazın.');
        $yasak = array_filter(array_map('trim', explode("\n", mb_strtolower((string) get_option('osc_sc_yasak', ''), 'UTF-8'))));
        foreach ($yasak as $y) if ($y !== '' && mb_strpos(mb_strtolower($duz . ' ' . $ad, 'UTF-8'), $y) !== false) wp_send_json_error('Sorunuz uygun olmayan ifadeler içeriyor.');
        $ders = in_array($_POST['ders'] ?? '', self::$dersler, true) ? $_POST['ders'] : 'Diğer'; $sv = max(0, min(12, (int) ($_POST['sinif'] ?? 0)));
        OSC_Sc_YZ::harca();
        $id = wp_insert_post(array('post_type' => self::TUR, 'post_title' => $b, 'post_content' => $m, 'post_status' => 'pending', 'post_author' => 0, 'comment_status' => 'open', 'post_date_gmt' => current_time('mysql', true)), true);
        if (is_wp_error($id) || !$id) wp_send_json_error('Kaydedilemedi.');
        update_post_meta($id, '_sc_ders', $ders); update_post_meta($id, '_sc_sinif', $sv); update_post_meta($id, '_sc_oy', 0); update_post_meta($id, '_sc_misafir', $ad); update_post_meta($id, '_sc_iz', $ip);
        set_transient($kh, (int) get_transient($kh) + 1, HOUR_IN_SECONDS); set_transient($kg, (int) get_transient($kg) + 1, DAY_IN_SECONDS);
        wp_send_json_success(array('url' => self::url(), 'onay' => 0));
    }
    /** üye olmadan cevap: takma adla, her zaman onaya düşer */
    public function ajax_misafir_cevap() {
        if (!OSC_Sc_YZ::ayar()['misafir_cevap']) wp_send_json_error('Cevap yazmak için giriş yapın.');
        $qid = (int) ($_POST['soru'] ?? 0); $q = get_post($qid);
        if (!$q || $q->post_type !== self::TUR || $q->post_status !== 'publish' || get_post_meta($qid, '_sc_kilit', true)) wp_send_json_error('Bu soruya cevap yazılamıyor.');
        $hg = OSC_Sc_YZ::denetle_misafir(); if ($hg) wp_send_json_error($hg);
        $ip = md5(OSC_Tk::ip() . wp_salt('nonce')); $kh = 'osc_scmc_h_' . $ip; $kg = 'osc_scmc_g_' . $ip;
        if ((int) get_transient($kh) >= 3 || (int) get_transient($kg) >= 8) wp_send_json_error('Kısa sürede çok fazla cevap gönderdiniz. Daha sonra tekrar deneyin ya da üye olun.');
        if ((int) get_comments(array('type' => 'osc_cevap', 'status' => 'hold', 'count' => true)) >= 300) wp_send_json_error('Şu anda misafir cevabı alınamıyor. Üye olarak yazabilirsiniz.');
        $ad = trim(preg_replace('/\s+/u', ' ', sanitize_text_field(wp_unslash($_POST['takma'] ?? '')))); $m = self::temiz($_POST['metin'] ?? ''); $duz = trim(preg_replace('/\s+/u', ' ', $m));
        if (mb_strlen($ad, 'UTF-8') < 2 || mb_strlen($ad, 'UTF-8') > 30) wp_send_json_error('Takma adınız 2–30 karakter olmalı.');
        if (mb_strlen($duz, 'UTF-8') < 15 || mb_strlen($duz, 'UTF-8') > 3000) wp_send_json_error('Cevabınız 15–3000 karakter olmalı.');
        if (preg_match('#(https?://|www\.|\.com\b|\.net\b|@)#i', $duz . ' ' . $ad)) wp_send_json_error('Misafir cevaplarında bağlantı ve e-posta adresi kullanılamaz.');
        if (preg_match('/(.)\1{9,}/u', $duz)) wp_send_json_error('Lütfen anlamlı bir metin yazın.');
        $yasak = array_filter(array_map('trim', explode("\n", mb_strtolower((string) get_option('osc_sc_yasak', ''), 'UTF-8'))));
        foreach ($yasak as $y) if ($y !== '' && mb_strpos(mb_strtolower($duz . ' ' . $ad, 'UTF-8'), $y) !== false) wp_send_json_error('Cevabınız uygun olmayan ifadeler içeriyor.');
        OSC_Sc_YZ::harca();
        $cid = wp_insert_comment(array('comment_post_ID' => $qid, 'comment_content' => $m, 'comment_type' => 'osc_cevap', 'user_id' => 0, 'comment_author' => $ad, 'comment_author_email' => '', 'comment_approved' => 0, 'comment_author_IP' => ''));
        if (!$cid) wp_send_json_error('Kaydedilemedi.');
        update_comment_meta($cid, '_sc_misafir', $ad); set_transient($kh, (int) get_transient($kh) + 1, HOUR_IN_SECONDS); set_transient($kg, (int) get_transient($kg) + 1, DAY_IN_SECONDS);
        wp_send_json_success(array('onay' => 0));
    }
    /** cevabın yazar satırı: yapay zekâ / misafir / üye */
    private static function cevap_yazar($c) {
        if (get_comment_meta($c->comment_ID, '_sc_yz', true)) return '<em class="yz">🤖 Yapay zekâ cevabı</em><span title="Yapay zekâ tarafından üretildi ve otomatik denetimden geçti; yine de hata içerebilir.">kontrol ederek kullanın</span>';
        $mi = get_comment_meta($c->comment_ID, '_sc_misafir', true); if ($mi) return '<b style="color:#46607A">' . esc_html($mi) . '</b><em>Misafir</em>';
        return self::yazar((int) $c->user_id);
    }
    /** sitede yapılan aramaları sayar (Soru-Cevap › Otomatik sorular › Çok arananlar) */
    public function arama_kaydet() {
        if (!is_search() || is_admin() || is_paged() || current_user_can('edit_others_posts')) return;
        $t = trim(preg_replace('/\s+/u', ' ', mb_strtolower(sanitize_text_field(get_search_query(false)), 'UTF-8')));
        if (mb_strlen($t, 'UTF-8') < 3 || mb_strlen($t, 'UTF-8') > 60 || preg_match('#https?://|www\.#i', $t)) return;
        $ck = 'osc_ara_' . md5(OSC_Tk::ip() . $t); if (get_transient($ck)) return; set_transient($ck, 1, HOUR_IN_SECONDS);
        global $wp_query; $l = get_option('osc_arama_log', array()); if (!is_array($l)) $l = array();
        $x = isset($l[$t]) ? $l[$t] : array(0, 0, 0); $l[$t] = array($x[0] + 1, (int) $wp_query->found_posts, time());
        if (count($l) > 600) { uasort($l, function ($a, $b) { return $b[0] - $a[0]; }); $l = array_slice($l, 0, 450, true); }
        update_option('osc_arama_log', $l, false);
    }
    /** sorunun yazar satırı: haftanın sorusu / çok aranan / misafir / üye */
    private static function soru_yazar($p) {
        if (get_post_meta($p->ID, '_sc_oto', true) || get_post_meta($p->ID, '_sc_aranan', true)) return '';
        $mi = get_post_meta($p->ID, '_sc_misafir', true); if ($mi) return '<b style="color:#46607A">' . esc_html($mi) . '</b><em>Misafir</em>';
        return self::yazar((int) $p->post_author);
    }
    private static function soru_yazar_ad($p) {
        if (get_post_meta($p->ID, '_sc_oto', true) || get_post_meta($p->ID, '_sc_aranan', true)) return get_bloginfo('name');
        $mi = get_post_meta($p->ID, '_sc_misafir', true); return $mi ? $mi : OSC_Tk::kisa_ad((int) $p->post_author);
    }
    public function giris_gerek() { wp_send_json_error('Soru sormak ve cevap yazmak için giriş yapın.'); }
    public function ayar_kayit() { register_setting('osc_tk', 'osc_sc_yasak', array('sanitize_callback' => 'sanitize_textarea_field')); }
    /* ---- spam / güvenlik ---- */
    private function denetle($metin, $tur) {
        if (!is_user_logged_in()) wp_send_json_error('Giriş yapın.');
        check_ajax_referer('osc_sc', 'nonce');
        $uid = get_current_user_id();
        if (get_user_meta($uid, 'osc_dogrulama', true)) wp_send_json_error('Önce e-posta adresinizi doğrulayın.');
        if (!empty($_POST['web'])) wp_send_json_error('Gönderilemedi.');   // bal küpü
        $z = (int) ($_POST['z'] ?? 0); $zs = (string) ($_POST['zs'] ?? '');
        if (!$z || !hash_equals(wp_hash('osc_sc' . $z), $zs) || time() - $z < 5) wp_send_json_error('Biraz yavaş: lütfen yazdıklarınızı kontrol edip tekrar gönderin.');
        if (get_user_meta($uid, 'osc_sc_yasakli', true)) wp_send_json_error('Hesabınız Soru-Cevap bölümüne yazamıyor.');
        $lim = $tur === 'soru' ? 4 : 12; $k = 'osc_sc_h_' . $tur . '_' . $uid; $n = (int) get_transient($k);
        $ki = 'osc_sc_ip_' . md5(OSC_Tk::ip()); $ni = (int) get_transient($ki);
        if (!current_user_can('edit_others_posts') && ($n >= $lim || $ni >= 30)) wp_send_json_error('Kısa sürede çok fazla gönderi yaptınız. Biraz sonra tekrar deneyin.');
        $duz = trim(preg_replace('/\s+/u', ' ', $metin));
        if (mb_strlen($duz, 'UTF-8') < ($tur === 'soru' ? 20 : 8)) wp_send_json_error($tur === 'soru' ? 'Sorunuzu biraz daha ayrıntılı yazın (en az 20 karakter).' : 'Cevabınız çok kısa.');
        if (mb_strlen($duz, 'UTF-8') > 5000) wp_send_json_error('Metin çok uzun (en fazla 5000 karakter).');
        if (preg_match('/(.)\1{9,}/u', $duz)) wp_send_json_error('Lütfen anlamlı bir metin yazın.');
        $h = md5(mb_strtolower($duz, 'UTF-8')); $son = get_user_meta($uid, 'osc_sc_son', true);
        if ($son === $h) wp_send_json_error('Bu metni zaten gönderdiniz.');
        $link = preg_match_all('#(https?://|www\.)\S+#i', $duz);
        $yasak = array_filter(array_map('trim', explode("\n", mb_strtolower((string) get_option('osc_sc_yasak', ''), 'UTF-8'))));
        $kotu = false; foreach ($yasak as $y) if ($y !== '' && mb_strpos(mb_strtolower($duz, 'UTF-8'), $y) !== false) $kotu = true;
        $u = get_userdata($uid); $yeni = (time() - strtotime($u->user_registered)) < 2 * DAY_IN_SECONDS && (int) get_user_meta($uid, 'osc_xp', true) < 30;
        if ($link > 2) wp_send_json_error('En fazla 2 bağlantı ekleyebilirsiniz.');
        set_transient($k, $n + 1, HOUR_IN_SECONDS); set_transient($ki, $ni + 1, HOUR_IN_SECONDS); update_user_meta($uid, 'osc_sc_son', $h);
        return array('uid' => $uid, 'onay' => current_user_can('edit_others_posts') || (!$kotu && !$link && !$yeni) || ($link && !$kotu && (int) get_user_meta($uid, 'osc_xp', true) >= 200));
    }
    private static function temiz($s) { return trim(sanitize_textarea_field(wp_unslash($s))); }
    public function ajax_sor() {
        $b = self::temiz($_POST['baslik'] ?? ''); $m = self::temiz($_POST['metin'] ?? '');
        if (mb_strlen($b, 'UTF-8') < 12 || mb_strlen($b, 'UTF-8') > 150) wp_send_json_error('Başlık 12–150 karakter olmalı. Sorunuzu kısaca özetleyin.');
        $d = $this->denetle($b . "\n" . $m, 'soru');
        $ders = in_array($_POST['ders'] ?? '', self::$dersler, true) ? $_POST['ders'] : 'Diğer'; $sv = max(0, min(12, (int) ($_POST['sinif'] ?? 0)));
        $id = wp_insert_post(array('post_type' => self::TUR, 'post_title' => $b, 'post_content' => $m, 'post_status' => $d['onay'] ? 'publish' : 'pending', 'post_author' => $d['uid'], 'comment_status' => 'open'), true);
        if (is_wp_error($id)) wp_send_json_error('Kaydedilemedi.');
        update_post_meta($id, '_sc_ders', $ders); update_post_meta($id, '_sc_sinif', $sv); update_post_meta($id, '_sc_oy', 0);
        if ($d['onay']) { OSC_Oyun::ekle($d['uid'], 3, 'Soru sordun'); do_action('osc_sc_soru', $id); }
        wp_send_json_success(array('url' => self::url($id), 'onay' => $d['onay'] ? 1 : 0));
    }
    public function ajax_cevap() {
        $qid = (int) ($_POST['soru'] ?? 0); $q = get_post($qid);
        if (!$q || $q->post_type !== self::TUR || $q->post_status !== 'publish') wp_send_json_error('Soru bulunamadı.');
        if (get_post_meta($qid, '_sc_kilit', true)) wp_send_json_error('Bu soru cevaplara kapatıldı.');
        $m = self::temiz($_POST['metin'] ?? ''); $d = $this->denetle($m, 'cevap'); $u = get_userdata($d['uid']);
        $cid = wp_insert_comment(array('comment_post_ID' => $qid, 'comment_content' => $m, 'comment_type' => 'osc_cevap', 'user_id' => $d['uid'], 'comment_author' => $u->display_name, 'comment_author_email' => $u->user_email, 'comment_approved' => $d['onay'] ? 1 : 0, 'comment_author_IP' => OSC_Tk::ip()));
        if (!$cid) wp_send_json_error('Kaydedilemedi.');
        if ($d['onay']) { $this->cevap_sayac($qid); if ((int) $q->post_author !== $d['uid']) { OSC_Oyun::ekle($d['uid'], 10, 'Soruya cevap yazdın'); update_user_meta($d['uid'], 'osc_n_cevap', (int) get_user_meta($d['uid'], 'osc_n_cevap', true) + 1); OSC_Oyun::rozet_kontrol($d['uid']); } do_action('osc_sc_cevap', $cid, $qid); }
        wp_send_json_success(array('onay' => $d['onay'] ? 1 : 0));
    }
    private function cevap_sayac($qid) { update_post_meta($qid, '_sc_cevap', (int) get_comments(array('post_id' => $qid, 'type' => 'osc_cevap', 'status' => 'approve', 'count' => true))); }
    public function ajax_oy() {
        if (!is_user_logged_in()) wp_send_json_error('Oy vermek için giriş yapın.'); check_ajax_referer('osc_sc', 'nonce');
        $uid = get_current_user_id(); $tip = ($_POST['tip'] ?? '') === 'c' ? 'c' : 's'; $id = (int) ($_POST['id'] ?? 0);
        $sahip = $tip === 'c' ? (($c = get_comment($id)) && $c->comment_type === 'osc_cevap' ? (int) $c->user_id : -1) : (($p = get_post($id)) && $p->post_type === self::TUR ? (int) $p->post_author : -1);
        if ($sahip < 0) wp_send_json_error('Bulunamadı.'); if ($sahip === $uid) wp_send_json_error('Kendi gönderinize oy veremezsiniz.');
        $get = $tip === 'c' ? 'get_comment_meta' : 'get_post_meta'; $upd = $tip === 'c' ? 'update_comment_meta' : 'update_post_meta';
        $l = $get($id, '_sc_oyl', true); $l = is_array($l) ? $l : array();
        if (in_array($uid, $l, true)) { $l = array_values(array_diff($l, array($uid))); $art = -1; } else { $l[] = $uid; $art = 1; }
        $upd($id, '_sc_oyl', $l); $upd($id, '_sc_oy', count($l));
        if ($art > 0 && $sahip) OSC_Oyun::ekle($sahip, 2, 'Gönderin faydalı bulundu');
        wp_send_json_success(array('oy' => count($l), 'ben' => $art > 0 ? 1 : 0));
    }
    public function ajax_kabul() {
        if (!is_user_logged_in()) wp_send_json_error('Giriş yapın.'); check_ajax_referer('osc_sc', 'nonce');
        $c = get_comment((int) ($_POST['id'] ?? 0)); if (!$c || $c->comment_type !== 'osc_cevap') wp_send_json_error('Bulunamadı.');
        $q = get_post($c->comment_post_ID); $uid = get_current_user_id();
        if ((int) $q->post_author !== $uid && !current_user_can('edit_others_posts')) wp_send_json_error('Yalnızca soruyu soran seçebilir.');
        $eski = (int) get_post_meta($q->ID, '_sc_kabul', true); if ($eski === (int) $c->comment_ID) wp_send_json_success();
        update_post_meta($q->ID, '_sc_kabul', (int) $c->comment_ID); delete_post_meta($q->ID, '_sc_kabul_oto');
        if (!$eski && (int) $c->user_id && (int) $c->user_id !== (int) $q->post_author) { OSC_Oyun::ekle((int) $c->user_id, 30, 'Cevabın çözüm seçildi'); update_user_meta($c->user_id, 'osc_n_kabul', (int) get_user_meta($c->user_id, 'osc_n_kabul', true) + 1); OSC_Oyun::rozet_kontrol((int) $c->user_id); }
        wp_send_json_success();
    }
    public function ajax_sikayet() {
        if (!is_user_logged_in()) wp_send_json_error('Giriş yapın.'); check_ajax_referer('osc_sc', 'nonce');
        $uid = get_current_user_id(); $tip = ($_POST['tip'] ?? '') === 'c' ? 'c' : 's'; $id = (int) ($_POST['id'] ?? 0);
        $get = $tip === 'c' ? 'get_comment_meta' : 'get_post_meta'; $upd = $tip === 'c' ? 'update_comment_meta' : 'update_post_meta';
        $l = $get($id, '_sc_sik', true); $l = is_array($l) ? $l : array(); if (!in_array($uid, $l, true)) $l[] = $uid; $upd($id, '_sc_sik', $l);
        if (count($l) >= 3 || current_user_can('edit_others_posts')) { if ($tip === 'c') wp_set_comment_status($id, 'hold'); else wp_update_post(array('ID' => $id, 'post_status' => 'pending')); }
        wp_send_json_success('Bildiriminiz alındı. Teşekkürler.');
    }
    /* ---- sayfalar ---- */
    public function yonlendir() {
        $y = OSC_Tk::yol(); if (strpos($y, 'soru-cevap') !== 0 || !is_404()) return;
        if ($y === 'soru-cevap') $this->liste();
        if ($y === 'soru-cevap/sor') $this->sor_sayfa();
        if (preg_match('#^soru-cevap/(\d+)(-[^/]*)?$#', $y, $m)) $this->detay((int) $m[1]);
    }
    private static $renk = array('Matematik' => array('#2563EB', '➗'), 'Türkçe' => array('#DC2626', '📖'), 'Fen Bilimleri' => array('#059669', '🔬'), 'Sosyal Bilgiler' => array('#D97706', '🌍'), 'T.C. İnkılap Tarihi' => array('#B91C1C', '🎖️'), 'İngilizce' => array('#7C3AED', '🔤'), 'Din Kültürü' => array('#0F766E', '🕌'), 'Hayat Bilgisi' => array('#EA580C', '🌱'), 'Türk Dili ve Edebiyatı' => array('#BE123C', '✒️'), 'Fizik' => array('#0284C7', '⚛️'), 'Kimya' => array('#9333EA', '⚗️'), 'Biyoloji' => array('#16A34A', '🧬'), 'Tarih' => array('#A16207', '🏛️'), 'Coğrafya' => array('#0891B2', '🗺️'), 'Felsefe' => array('#4F46E5', '💭'), 'Diğer' => array('#64748B', '📚'), 'Öğretmenler odası' => array('#DB2777', '👩‍🏫'));
    private static function dr($d) { return isset(self::$renk[$d]) ? self::$renk[$d] : array('#64748B', '📚'); }
    /** ders rozeti (renkli) */
    private static function ders_et($d, $link = false) { if ($d === '') return ''; $r = self::dr($d); $i = '<em class="d" style="--dr:' . $r[0] . '">' . $r[1] . ' ' . esc_html($d) . '</em>'; return $link ? '<a href="' . esc_url(add_query_arg('ders', $d, self::url())) . '">' . $i . '</a>' : $i; }
    /** baş harfli yuvarlak avatar */
    private static function av($ad, $tip = '') {
        if ($tip === 'yz') return '<span class="sc-av yz" aria-hidden="true">🤖</span>';
        if ($tip === 'ekip') return '<span class="sc-av ekip" aria-hidden="true">S</span>';
        $ad = trim((string) $ad); $h = $ad === '' ? '?' : mb_strtoupper(mb_substr($ad, 0, 1, 'UTF-8'), 'UTF-8');
        $p = array('#2563EB', '#7C3AED', '#DB2777', '#059669', '#D97706', '#0891B2', '#DC2626', '#4F46E5'); $r = $p[abs(crc32($ad)) % count($p)];
        return '<span class="sc-av' . ($tip ? ' ' . $tip : '') . '" style="--av:' . $r . '" aria-hidden="true">' . esc_html($h) . '</span>';
    }
    private static function soru_av($p) {
        if (get_post_meta($p->ID, '_sc_oto', true) || get_post_meta($p->ID, '_sc_aranan', true)) return self::av('', 'ekip');
        $mi = get_post_meta($p->ID, '_sc_misafir', true); return $mi ? self::av($mi, 'mi') : self::av(OSC_Tk::kisa_ad((int) $p->post_author));
    }
    private static function cevap_av($c) {
        if (get_comment_meta($c->comment_ID, '_sc_yz', true)) return self::av('', 'yz');
        $mi = get_comment_meta($c->comment_ID, '_sc_misafir', true); return $mi ? self::av($mi, 'mi') : self::av(OSC_Tk::kisa_ad((int) $c->user_id));
    }
    /** sayılar (15 dk önbellek) */
    private static function istat() {
        $s = get_transient('osc_sc_istat'); if (is_array($s)) return $s; global $wpdb;
        $s = array('soru' => (int) wp_count_posts(self::TUR)->publish, 'cevap' => (int) get_comments(array('type' => 'osc_cevap', 'status' => 'approve', 'count' => true)), 'cozulen' => 0, 'ders' => array());
        $s['cozulen'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_sc_kabul' WHERE p.post_type=%s AND p.post_status='publish' AND m.meta_value<>'' AND m.meta_value<>'0'", self::TUR));
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT m.meta_value d, COUNT(*) n FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_sc_ders' WHERE p.post_type=%s AND p.post_status='publish' GROUP BY m.meta_value", self::TUR)) as $r) $s['ders'][$r->d] = (int) $r->n;
        set_transient('osc_sc_istat', $s, 15 * MINUTE_IN_SECONDS); return $s;
    }
    private static function zaman($t) { return esc_html(human_time_diff($t) . ' önce'); }
    /** yan sütun: soru sor kartı */
    private static function yan_cta() {
        return '<div class="sc-yk sc-cta"><b>Sen de sor ✍️</b><p>Takıldığın soruyu yaz; öğretmenler ve arkadaşların adım adım açıklasın.' . (is_user_logged_in() ? '' : ' Üye olmadan da sorabilirsin.') . '</p><a class="sc-btn beyaz" href="' . esc_url(home_url('/soru-cevap/sor/')) . '">Soru sor</a></div>';
    }
    private static function stil() { return '<style>
.sc{' . OSC_Tk::css() . ';--k:#E6EDF5;--g:0 1px 2px rgba(16,40,70,.04),0 12px 28px -18px rgba(16,40,70,.28);max-width:1180px;margin:0 auto;padding:22px 16px 64px}.sc *{box-sizing:border-box}.sc a{text-decoration:none}
.sc .sc-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;border:0;background:linear-gradient(135deg,#2F80ED,#1D5FD0);color:#fff;font-weight:700;font-size:15px;padding:12px 20px;border-radius:14px;cursor:pointer;font-family:inherit;box-shadow:0 10px 20px -12px rgba(29,95,208,.9);transition:transform .15s,box-shadow .15s}.sc .sc-btn:hover{transform:translateY(-1px);color:#fff;box-shadow:0 14px 24px -12px rgba(29,95,208,.95)}.sc .sc-btn:disabled{opacity:.6;transform:none}
.sc .sc-btn.hafif{background:#fff;color:#13304F;border:1px solid #DCE6F0;box-shadow:none}.sc .sc-btn.beyaz{background:#fff;color:#1D4ED8;box-shadow:0 10px 22px -14px rgba(0,0,0,.5)}
/* kahraman alan */
.sc-hero{position:relative;overflow:hidden;display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:28px;align-items:center;padding:38px 36px;border-radius:30px;color:#fff;background:radial-gradient(900px 300px at 85% -20%,rgba(255,255,255,.18),transparent 60%),linear-gradient(135deg,#0F2A4A 0%,#1D4ED8 55%,#6D28D9 100%);box-shadow:0 30px 60px -36px rgba(29,78,216,.8)}
.sc-hero:before{content:"";position:absolute;width:340px;height:340px;right:-90px;bottom:-170px;border-radius:50%;background:rgba(255,255,255,.07)}.sc-hero:after{content:"?";position:absolute;right:300px;top:-38px;font:900 180px/1 Figtree,sans-serif;color:rgba(255,255,255,.06);pointer-events:none}
.sc-ust-et{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:99px;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.22);font-size:13px;font-weight:700;letter-spacing:.02em}
.sc-hero h1{margin:14px 0 8px !important;font-size:clamp(28px,4vw,44px);line-height:1.08;font-weight:850;letter-spacing:-.03em;color:#fff !important}.sc-hero h1 span{background:linear-gradient(90deg,#FDE68A,#FBCFE8);-webkit-background-clip:text;background-clip:text;color:transparent}
.sc-hero p{margin:0 !important;color:rgba(255,255,255,.85);font-size:16px;max-width:560px;line-height:1.55}
.sc-ara{position:relative;display:flex;gap:8px;margin-top:22px;max-width:620px;background:#fff;border-radius:18px;padding:6px;box-shadow:0 18px 40px -20px rgba(0,0,0,.55)}.sc-ara input{flex:1;min-width:0;border:0 !important;outline:0;background:transparent !important;font:inherit;font-size:16px;padding:10px 12px 10px 40px !important;color:#13304F;box-shadow:none !important}.sc-ara:before{content:"🔍";position:absolute;left:18px;top:50%;transform:translateY(-50%);font-size:16px;opacity:.6}.sc-ara .sc-btn{padding:11px 20px;border-radius:13px}
.sc-sayac{display:flex;gap:26px;margin-top:22px;flex-wrap:wrap}.sc-sayac div{font-size:13px;color:rgba(255,255,255,.75)}.sc-sayac b{display:block;font-size:24px;color:#fff;font-weight:800;letter-spacing:-.02em}
.sc-hero-yan{position:relative;z-index:1;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.2);border-radius:22px;padding:20px;backdrop-filter:blur(6px)}.sc-hero-yan ol{list-style:none;margin:0 0 16px !important;padding:0 !important;display:grid;gap:12px;counter-reset:a}.sc-hero-yan li{counter-increment:a;display:flex;gap:10px;align-items:flex-start;font-size:14px;line-height:1.4;color:rgba(255,255,255,.9)}.sc-hero-yan li:before{content:counter(a);flex:0 0 26px;height:26px;border-radius:9px;background:#fff;color:#1D4ED8;font-weight:800;display:grid;place-items:center;font-size:13px}.sc-hero-yan li b{color:#fff;display:block}.sc-hero-yan .sc-btn{width:100%}
/* ders şeridi */
.sc-dersler{display:flex;gap:8px;overflow-x:auto;padding:18px 2px 6px;scrollbar-width:thin;-webkit-overflow-scrolling:touch}.sc-dersler a{flex:0 0 auto;display:inline-flex;align-items:center;gap:7px;padding:9px 14px;border-radius:14px;background:#fff;border:1px solid var(--k);color:#26405D;font-weight:650;font-size:14px;transition:.15s}.sc-dersler a:hover{border-color:#BFD3EA;transform:translateY(-1px)}.sc-dersler a small{font-size:11.5px;font-weight:700;color:#8AA2BA;background:#F2F6FB;border-radius:99px;padding:1px 7px}.sc-dersler a.on{background:#13304F;border-color:#13304F;color:#fff}.sc-dersler a.on small{background:rgba(255,255,255,.18);color:#fff}
/* düzen */
.sc-duzen>*,.sc-hero>*{min-width:0}.sc-duzen{display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:24px;margin-top:14px;align-items:start}.sc-yan{display:grid;gap:14px;position:sticky;top:90px}
.sc-arac{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px}
.sc-sek{display:inline-flex;max-width:100%;gap:4px;padding:4px;background:#EEF3F9;border-radius:14px}.sc-sek a{padding:8px 14px;border-radius:11px;color:#46607A;font-weight:700;font-size:13.5px;white-space:nowrap}.sc-sek a.on{background:#fff;color:#13304F;box-shadow:0 2px 8px -3px rgba(16,40,70,.25)}
.sc-arac select{padding:9px 12px;border:1px solid var(--k);border-radius:12px;font:inherit;font-size:14px;background:#fff;color:#26405D}
/* soru kartları */
.sc-l{display:grid;gap:12px}.sc .sc-s{position:relative;display:flex;gap:16px;padding:18px 20px;border-radius:20px;background:#fff;border:1px solid var(--k);color:#13304F;box-shadow:var(--g);transition:transform .15s,border-color .15s,box-shadow .15s}.sc .sc-s:hover{transform:translateY(-2px);border-color:#C9DCF0;box-shadow:0 2px 4px rgba(16,40,70,.05),0 22px 40px -22px rgba(16,40,70,.4)}
.sc .sc-s.cozuldu{border-left:4px solid #22A06B;padding-left:17px}
.sc-av{flex:0 0 44px;width:44px;height:44px;border-radius:14px;display:grid;place-items:center;font-weight:800;font-size:18px;color:#fff;background:var(--av,#64748B);box-shadow:inset 0 -8px 16px -8px rgba(0,0,0,.25)}.sc-av.yz{background:linear-gradient(135deg,#8B5CF6,#6D28D9);font-size:22px}.sc-av.ekip{background:linear-gradient(135deg,#2B4BAB,#A60000)}.sc-av.mi{background:#94A3B8}
.sc-ic{flex:1;min-width:0}.sc-s h3{margin:6px 0 0 !important;font-size:17px;line-height:1.35;font-weight:750;letter-spacing:-.01em;color:#13304F}.sc-s p{margin:5px 0 0 !important;color:#5B7189;font-size:14.5px;line-height:1.55;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.sc-say{flex:0 0 auto;display:flex;flex-direction:column;align-items:center;justify-content:center;min-width:66px;padding:10px 8px;border-radius:16px;background:#F4F7FB;color:#6B8299;font-size:11.5px;font-weight:600;align-self:center}.sc-say b{font-size:21px;line-height:1;color:#13304F;font-weight:800;margin-bottom:3px}.sc-say.cozuldu{background:#E8F7EE;color:#15803D}.sc-say.cozuldu b{color:#15803D}.sc-say.bos{background:#FFF7ED;color:#C2410C}.sc-say.bos b{color:#C2410C}
.sc-et{display:flex;flex-wrap:wrap;gap:6px;font-size:12.5px;color:#8AA2BA;align-items:center}.sc-et em{font-style:normal;font-weight:700;padding:3px 10px;border-radius:99px;background:#EAF2FD;color:#2F80ED}.sc-et em.d{background:color-mix(in srgb,var(--dr) 11%,#fff);color:var(--dr)}.sc-et em.s{background:#F3ECFB;color:#7C3AED}.sc-et em.og{background:#E9F7EF;color:#15803D}.sc-et em.cz{background:#22A06B;color:#fff}
.sc-alt{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:10px;font-size:12.5px;color:#8AA2BA}.sc-alt b{color:#46607A}
/* yan kutular */
.sc-yk{background:#fff;border:1px solid var(--k);border-radius:20px;padding:18px;box-shadow:var(--g)}.sc-yk h4{margin:0 0 12px !important;font-size:15px;font-weight:800;color:#13304F}
.sc-cta{background:linear-gradient(140deg,#1D4ED8,#6D28D9);color:#fff;border:0}.sc-cta b{font-size:18px;display:block}.sc-cta p{margin:6px 0 14px !important;font-size:14px;color:rgba(255,255,255,.85);line-height:1.5}.sc-cta .sc-btn{width:100%}
.sc-sinif{display:grid;grid-template-columns:repeat(4,1fr);gap:6px}.sc-sinif a{text-align:center;padding:8px 0;border-radius:11px;background:#F4F7FB;color:#26405D;font-weight:700;font-size:14px}.sc-sinif a:hover{background:#E6EEF8}.sc-sinif a.on{background:#13304F;color:#fff}
.sc-kural{margin:0 !important;padding:0 !important;list-style:none;display:grid;gap:8px;font-size:13.5px;color:#5B7189}.sc-kural li{display:flex;gap:8px;line-height:1.45}
.sc-mini{display:grid;gap:2px}.sc-mini a{display:block;padding:9px 10px;margin:0 -10px;border-radius:12px;color:#13304F;font-weight:650;font-size:14px;line-height:1.4}.sc-mini a:hover{background:#F4F7FB}.sc-mini a small{display:block;color:#8AA2BA;font-weight:600;font-size:12px;margin-top:2px}
/* detay */
.sc-yol{display:flex;gap:6px;align-items:center;flex-wrap:wrap;font-size:14px;color:#8AA2BA;margin:2px 0 14px}.sc-yol a{color:#5B7189;font-weight:650}.sc-yol a:hover{color:#2F80ED}
.sc-kart{position:relative;padding:26px;border-radius:24px;background:#fff;border:1px solid var(--k);box-shadow:var(--g)}.sc-kart+.sc-kart{margin-top:16px}.sc-kart h1{margin:12px 0 0 !important;font-size:clamp(23px,3vw,31px);line-height:1.22;font-weight:850;letter-spacing:-.02em;color:#13304F}
.sc-soru{overflow:hidden}.sc-soru:before{content:"";position:absolute;inset:0 0 auto;height:5px;background:linear-gradient(90deg,var(--dr,#2F80ED),#6D28D9)}
.sc-kim{display:flex;align-items:center;gap:12px;margin-top:16px}.sc-kim .sc-av{flex-basis:40px;width:40px;height:40px;font-size:16px;border-radius:13px}.sc-kim .sc-et{font-size:13px}
.sc-metin{font-size:16.5px;line-height:1.75;color:#1C3653;white-space:pre-wrap;overflow-wrap:anywhere;margin-top:14px}
.sc-eylem{display:flex;gap:8px;flex-wrap:wrap;margin-top:16px}.sc-eylem button,.sc-eylem a{display:inline-flex;align-items:center;gap:6px;border:1px solid #DCE6F0;background:#fff;border-radius:12px;padding:8px 13px;font-family:inherit;font-size:13.5px;font-weight:650;line-height:1.3;color:#46607A;cursor:pointer;transition:.15s}.sc-eylem button:hover,.sc-eylem a:hover{border-color:#B9CCE3;background:#F7FAFD}.sc-eylem button.on{background:#EAF2FD;border-color:#2F80ED;color:#2F80ED}.sc-eylem [data-sce=kabul]{border-color:#9FDDB9;color:#15803D;background:#F1FBF5}.sc-eylem .sag{margin-left:auto}
.sc-cbas{display:flex;align-items:baseline;justify-content:space-between;gap:10px;margin:30px 2px 12px}.sc-cbas h2{margin:0 !important;font-size:21px;font-weight:800;color:#13304F}.sc-cbas span{font-size:13px;color:#8AA2BA}
.sc-c{display:flex;gap:14px;padding:20px 22px;border-radius:22px;background:#fff;border:1px solid var(--k);box-shadow:var(--g)}.sc-c+.sc-c{margin-top:12px}.sc-c .sc-cic{flex:1;min-width:0}.sc-c .sc-metin{margin-top:8px;font-size:16px}
.sc-c.kabul{border:2px solid #22A06B;background:linear-gradient(180deg,#F3FCF6,#fff 120px)}.sc-c .rozet{display:inline-flex;align-items:center;gap:5px;background:#22A06B;color:#fff;border-radius:99px;padding:4px 11px;font-size:12.5px;font-weight:800;margin-bottom:8px}
.sc-c.yzc{border-color:#DDD6FE;background:linear-gradient(180deg,#FAF8FF,#fff 120px)}.sc-c.yzc.kabul{border-color:#22A06B}
.sc-yaz-bas{display:flex;gap:12px;align-items:center;margin-bottom:14px}.sc-yaz-bas>span{flex:0 0 46px;height:46px;border-radius:15px;display:grid;place-items:center;font-size:22px;background:#EEF4FF}.sc-yaz-bas h2{margin:0 !important;font-size:19px;font-weight:800;color:#13304F}.sc-yaz-bas p{margin:2px 0 0 !important;font-size:14px;color:#5B7189}
.sc-form{display:grid;gap:12px}.sc-form label{font-weight:700;font-size:14px;display:grid;gap:7px;color:#26405D}.sc-form input,.sc-form select,.sc-form textarea{padding:13px 15px;border:1.5px solid #DCE6F0;border-radius:14px;font:inherit;font-size:15.5px;font-weight:500;width:100%;background:#FBFCFE;color:#13304F;transition:border-color .15s,box-shadow .15s,background .15s}.sc-form input:focus,.sc-form select:focus,.sc-form textarea:focus{outline:0;border-color:#2F80ED;background:#fff;box-shadow:0 0 0 4px rgba(47,128,237,.12)}.sc-form textarea{min-height:160px;resize:vertical;line-height:1.6}.sc-form .sc-btn{justify-self:start;min-width:200px}
.sc-iki{display:grid;grid-template-columns:1fr 1fr;gap:12px}.sc-not{font-size:13.5px;color:#5B7189;background:#F7FAFD;border:1px solid #E6EDF5;border-radius:14px;padding:11px 14px;margin:0 !important;line-height:1.5}.sc-msj:empty{display:none}.sc-msj{padding:12px 14px;border-radius:12px;font-weight:650}.sc-msj.ok{background:#E9F7EF;color:#15803D}.sc-msj.hata{background:#FEE2E2;color:#B91C1C}
.sc-bilgi{display:flex;gap:10px;align-items:flex-start;background:#F5F9FF;border:1px solid #DCE9FA;border-radius:14px;padding:12px 14px;color:#46607A;font-size:14.5px;line-height:1.5;margin:0 0 14px !important}.sc-bilgi a{font-weight:800;color:#1D4ED8}
.sc-sayfa{display:flex;gap:6px;justify-content:center;flex-wrap:wrap;margin-top:22px}.sc-sayfa a{min-width:40px;text-align:center;padding:9px 13px;border-radius:12px;border:1px solid var(--k);color:#13304F;background:#fff;font-weight:700}.sc-sayfa a.on{background:#13304F;color:#fff;border-color:#13304F}
.sc-bos{text-align:center;padding:44px 20px;color:#5B7189;background:#fff;border:2px dashed #D5E2F0;border-radius:22px}.sc-bos b{display:block;font-size:34px;margin-bottom:6px}
@media(max-width:980px){.sc-hero{grid-template-columns:minmax(0,1fr);padding:30px 24px}.sc-hero:after{display:none}.sc-duzen{grid-template-columns:minmax(0,1fr)}.sc-yan{position:static}}
@media(max-width:640px){.sc{padding:14px 12px 48px}.sc-hero{border-radius:24px;padding:24px 18px;gap:18px}.sc-hero-yan{display:none}.sc-ara{border-radius:16px}.sc-ara .sc-btn{padding:10px 14px}.sc-sayac{gap:18px}.sc-sayac b{font-size:20px}
.sc .sc-s{padding:15px;gap:12px;border-radius:18px;flex-wrap:wrap}.sc .sc-s.cozuldu{padding-left:12px}.sc-s .sc-av{flex-basis:38px;width:38px;height:38px;font-size:16px;border-radius:12px}.sc-s .sc-ic{flex-basis:calc(100% - 50px)}.sc-say{flex-direction:row;gap:5px;min-width:0;padding:5px 10px;border-radius:99px;align-self:auto;position:absolute;top:14px;right:14px}.sc-say b{font-size:13px;margin:0}.sc-s .sc-et.ust{padding-right:84px}
.sc-kart{padding:20px 16px;border-radius:20px}.sc-c{padding:16px;gap:10px;border-radius:18px}.sc-c>.sc-av{flex-basis:34px;width:34px;height:34px;font-size:14px;border-radius:11px}.sc-iki{grid-template-columns:1fr}.sc-form .sc-btn{width:100%}.sc-arac{flex-direction:column;align-items:stretch}.sc-sek{overflow-x:auto}.sc-arac select{width:100%}}
</style>'; }
    private static function hs_stil() { return '<style>.sc-et .hs{background:#FEF3C7!important;color:#92400E!important;font-style:normal}.sc-et .yz{background:#EDE9FE!important;color:#5B21B6!important;font-style:normal}</style>'; }
    private static function form_ek() { $z = time(); return '<input type="text" name="web" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true"><input type="hidden" name="z" value="' . $z . '"><input type="hidden" name="zs" value="' . esc_attr(wp_hash('osc_sc' . $z)) . '"><input type="hidden" name="nonce" value="' . esc_attr(wp_create_nonce('osc_sc')) . '">'; }
    private static function giris_url() { return class_exists('OSC_Sinav') ? OSC_Sinav::sayfa_url('osc_sp_uye_sayfa', array('git' => home_url(add_query_arg(array())))) : wp_login_url(); }
    private static function yazar($uid) {
        $r = OSC_Tk::rol($uid); $et = $r === 'ogretmen' ? '<em class="og">Öğretmen ✓</em>' : ($r === 'yonetici' ? '<em class="og">Editör ✓</em>' : '');
        return '<b style="color:#46607A">' . esc_html(OSC_Tk::kisa_ad($uid)) . '</b>' . $et . '<span>Sv ' . OSC_Oyun::seviye((int) get_user_meta($uid, 'osc_xp', true)) . '</span>';
    }
    private static function betik() { return '<script>(function(){var A=' . wp_json_encode(admin_url('admin-ajax.php')) . ';document.addEventListener("submit",function(e){var f=e.target;if(!f.matches("form[data-sc]"))return;e.preventDefault();var b=f.querySelector("button[type=submit]"),m=f.querySelector(".sc-msj");b.disabled=true;var d=new FormData(f);d.append("action","osc_sc_"+f.dataset.sc);fetch(A,{method:"POST",body:d,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){b.disabled=false;if(!j.success){m.className="sc-msj hata";m.textContent=j.data||"Gönderilemedi.";return}if(f.dataset.sc==="sor"){if(j.data.onay)location.href=j.data.url;else{f.innerHTML=\'<div class="sc-msj ok">Sorunuz alındı. Kısa bir kontrolden sonra yayımlanacak.</div>\'}}else{if(j.data.onay)location.reload();else{f.innerHTML=\'<div class="sc-msj ok">Cevabınız alındı. Kısa bir kontrolden sonra yayımlanacak.</div>\'}}}).catch(function(){b.disabled=false;m.className="sc-msj hata";m.textContent="Bağlantı hatası."})});document.addEventListener("click",function(e){var b=e.target.closest("[data-sce]");if(!b)return;var d=new FormData();d.append("action","osc_sc_"+b.dataset.sce);d.append("id",b.dataset.id);d.append("tip",b.dataset.tip||"s");d.append("nonce",' . wp_json_encode(wp_create_nonce('osc_sc')) . ');if(b.dataset.sce==="sikayet"&&!confirm("Bu gönderiyi uygunsuz olarak bildirmek istiyor musunuz?"))return;fetch(A,{method:"POST",body:d,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){if(!j.success){alert(j.data);return}if(b.dataset.sce==="oy"){b.classList.toggle("on",!!j.data.ben);b.querySelector("b").textContent=j.data.oy}else if(b.dataset.sce==="kabul")location.reload();else{b.textContent="Bildirildi";b.disabled=true}})})})();</script>'; }
    public function liste() {
        $ders = isset($_GET['ders']) && in_array($_GET['ders'], self::$dersler, true) ? $_GET['ders'] : ''; $sv = max(0, min(12, (int) ($_GET['sinif'] ?? 0))); $q = sanitize_text_field(wp_unslash($_GET['q'] ?? '')); $d = in_array($_GET['d'] ?? '', array('cevapsiz', 'cozuldu'), true) ? $_GET['d'] : ''; $sf = max(1, (int) ($_GET['s'] ?? 1));
        $mq = array(); if ($ders) $mq[] = array('key' => '_sc_ders', 'value' => $ders); if ($sv) $mq[] = array('key' => '_sc_sinif', 'value' => $sv);
        if ($d === 'cevapsiz') $mq[] = array('relation' => 'OR', array('key' => '_sc_cevap', 'compare' => 'NOT EXISTS'), array('key' => '_sc_cevap', 'value' => 0)); if ($d === 'cozuldu') $mq[] = array('key' => '_sc_kabul', 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC');
        $sq = new WP_Query(array('post_type' => self::TUR, 'post_status' => 'publish', 'posts_per_page' => 20, 'paged' => $sf, 's' => $q, 'meta_query' => $mq, 'orderby' => 'date', 'order' => 'DESC'));
        $u = function ($e) use ($ders, $sv, $q, $d) { return esc_url(add_query_arg(array_filter(array_merge(array('ders' => $ders, 'sinif' => $sv ?: '', 'q' => $q, 'd' => $d), $e)), self::url())); };
        $is = self::istat(); $sor = esc_url(home_url('/soru-cevap/sor/'));
        $h = self::stil() . self::hs_stil() . '<div class="sc"><section class="sc-hero"><div style="position:relative;z-index:1"><span class="sc-ust-et">💬 Soru-Cevap</span><h1>Takıldığın soruyu sor, <span>birlikte çözelim</span></h1><p>Öğrenciler ve öğretmenler burada birbirine yardım ediyor. Soruyu yaz, cevapları gör, en faydalısını seç.</p>';
        $h .= '<form class="sc-ara" method="get" action="' . esc_url(self::url()) . '" role="search"><input type="search" name="q" value="' . esc_attr($q) . '" placeholder="Sorularda ara… (ör. üslü sayılar)" aria-label="Sorularda ara">' . ($ders ? '<input type="hidden" name="ders" value="' . esc_attr($ders) . '">' : '') . ($sv ? '<input type="hidden" name="sinif" value="' . $sv . '">' : '') . ($d ? '<input type="hidden" name="d" value="' . esc_attr($d) . '">' : '') . '<button class="sc-btn" type="submit">Ara</button></form>';
        $h .= '<div class="sc-sayac"><div><b>' . number_format_i18n($is['soru']) . '</b>soru</div><div><b>' . number_format_i18n($is['cevap']) . '</b>cevap</div><div><b>' . number_format_i18n($is['cozulen']) . '</b>çözüldü</div></div></div>';
        $h .= '<div class="sc-hero-yan"><ol><li><span><b>Sorunu yaz</b>Nerede takıldığını anlat.</span></li><li><span><b>Cevaplar gelsin</b>Öğretmenler ve arkadaşların açıklasın.</span></li><li><span><b>En faydalısını seç</b>Sen de başkalarına yardım et.</span></li></ol><a class="sc-btn beyaz" href="' . $sor . '">✍️ Soru sor</a></div></section>';
        // ders şeridi
        $h .= '<nav class="sc-dersler" aria-label="Dersler"><a class="' . (!$ders ? 'on' : '') . '" href="' . $u(array('ders' => '', 's' => '')) . '">✨ Tümü <small>' . number_format_i18n($is['soru']) . '</small></a>';
        foreach (self::$dersler as $x) { $n = isset($is['ders'][$x]) ? $is['ders'][$x] : 0; if (!$n && $ders !== $x) continue; $r = self::dr($x); $h .= '<a class="' . ($ders === $x ? 'on' : '') . '" href="' . $u(array('ders' => $x, 's' => '')) . '">' . $r[1] . ' ' . esc_html($x) . ' <small>' . $n . '</small></a>'; }
        $h .= '</nav><div class="sc-duzen"><main>';
        $h .= '<div class="sc-arac"><nav class="sc-sek"><a class="' . (!$d ? 'on' : '') . '" href="' . $u(array('d' => '', 's' => '')) . '">🕒 En yeni</a><a class="' . ($d === 'cevapsiz' ? 'on' : '') . '" href="' . $u(array('d' => 'cevapsiz', 's' => '')) . '">⏳ Cevap bekleyenler</a><a class="' . ($d === 'cozuldu' ? 'on' : '') . '" href="' . $u(array('d' => 'cozuldu', 's' => '')) . '">✅ Çözülenler</a></nav>';
        $h .= '<form method="get" action="' . esc_url(self::url()) . '">' . ($ders ? '<input type="hidden" name="ders" value="' . esc_attr($ders) . '">' : '') . ($q ? '<input type="hidden" name="q" value="' . esc_attr($q) . '">' : '') . ($d ? '<input type="hidden" name="d" value="' . esc_attr($d) . '">' : '') . '<select name="sinif" onchange="this.form.submit()" aria-label="Sınıf"><option value="">Tüm sınıflar</option>' . implode('', array_map(function ($x) use ($sv) { return '<option value="' . $x . '"' . selected($sv, $x, false) . '>' . $x . '. sınıf</option>'; }, range(1, 12))) . '</select></form></div>';
        if ($q) $h .= '<p style="margin:0 0 12px !important;color:#5B7189">“<b>' . esc_html($q) . '</b>” için ' . (int) $sq->found_posts . ' sonuç · <a href="' . $u(array('q' => '', 's' => '')) . '">aramayı temizle</a></p>';
        $h .= '<div class="sc-l">';
        foreach ($sq->posts as $p) {
            $cv = (int) get_post_meta($p->ID, '_sc_cevap', true); $kb = (int) get_post_meta($p->ID, '_sc_kabul', true); $sn = (int) get_post_meta($p->ID, '_sc_sinif', true); $dd = (string) get_post_meta($p->ID, '_sc_ders', true); $yz = self::soru_yazar($p);
            $h .= '<a class="sc-s' . ($kb ? ' cozuldu' : '') . '" href="' . esc_url(self::url($p->ID)) . '">' . self::soru_av($p) . '<span class="sc-ic"><span class="sc-et ust">' . self::ders_et($dd) . ($sn ? '<em class="s">' . $sn . '. sınıf</em>' : '') . ($kb ? '<em class="og">✓ Çözüldü</em>' : '') . '</span><h3>' . esc_html($p->post_title) . '</h3><p>' . esc_html(wp_trim_words($p->post_content, 30, '…')) . '</p><span class="sc-alt">' . ($yz ? '<span class="sc-et">' . $yz . '</span><span>·</span>' : '') . '<span>' . self::zaman(get_post_time('U', true, $p)) . '</span></span></span><span class="sc-say' . ($kb ? ' cozuldu' : (!$cv ? ' bos' : '')) . '"><b>' . $cv . '</b>cevap</span></a>';
        }
        if (!$sq->posts) $h .= '<div class="sc-bos"><b>🔎</b>' . ($q || $ders || $sv || $d ? 'Bu filtrelere uyan soru bulunamadı.<br><a class="sc-btn" style="margin-top:14px" href="' . $sor . '">Bu soruyu sen sor</a>' : 'Henüz soru yok. İlk soruyu sen sor!') . '</div>';
        $h .= '</div>';
        if ($sq->max_num_pages > 1) { $h .= '<nav class="sc-sayfa">'; for ($i = 1; $i <= min($sq->max_num_pages, 30); $i++) $h .= '<a class="' . ($i === $sf ? 'on' : '') . '" href="' . $u(array('s' => $i > 1 ? $i : '')) . '">' . $i . '</a>'; $h .= '</nav>'; }
        $h .= '</main><aside class="sc-yan">' . self::yan_cta() . '<div class="sc-yk"><h4>🎒 Sınıfına göre</h4><div class="sc-sinif">' . implode('', array_map(function ($x) use ($sv, $u) { return '<a class="' . ($sv === $x ? 'on' : '') . '" href="' . $u(array('sinif' => $sv === $x ? '' : $x, 's' => '')) . '">' . $x . '</a>'; }, range(1, 12))) . '</div></div>';
        $h .= '<div class="sc-yk"><h4>🤝 Topluluk kuralları</h4><ul class="sc-kural"><li><span>💡</span>Cevabı değil, çözüm yolunu anlat.</li><li><span>🔒</span>Telefon, adres, okul numarası paylaşma.</li><li><span>🙂</span>Nazik ol; reklam ve uygunsuz içerik silinir.</li><li><span>✅</span>İşine yarayan cevabı “faydalı” işaretle.</li></ul></div></aside></div></div>';
        OSC_Tk::sayfa('Soru-Cevap: Ders soruları ve cevapları', 'Matematik, Türkçe, Fen ve tüm dersler için öğrenci ve öğretmenlerin soruları ve cevapları. Takıldığın soruyu sor, hemen yardım al.', $h, self::url());
    }
    public function sor_sayfa() {
        $h = self::stil() . '<div class="sc" style="max-width:1080px"><nav class="sc-yol"><a href="' . esc_url(self::url()) . '">Soru-Cevap</a><span>›</span><span>Soru sor</span></nav><div class="sc-duzen"><main><div class="sc-kart"><div class="sc-yaz-bas"><span>✍️</span><div><h1 style="margin:0 !important;font-size:clamp(22px,3vw,28px)">Soru sor</h1><p>Ne kadar açık yazarsan o kadar hızlı ve doğru cevap alırsın.</p></div></div>';
        if (!is_user_logged_in()) $h .= '<p class="sc-bilgi sc-misafir"><span>👋</span><span>Üye olmadan da soru sorabilirsin; misafir soruları kısa bir kontrolden sonra yayımlanır. <a href="' . esc_url(self::giris_url()) . '">Giriş yap ya da ücretsiz üye ol</a>, sorun hemen yayımlansın.</span></p>';
        if (!is_user_logged_in() && !OSC_Sc_YZ::ayar()['misafir_soru']) $h .= '<a class="sc-btn" href="' . esc_url(self::giris_url()) . '">Giriş yap / üye ol</a>'; else
        $h .= '<form class="sc-form" data-sc="sor"' . (is_user_logged_in() ? '' : ' data-pow="1"') . '>' . self::form_ek() . (is_user_logged_in() ? '' : OSC_Sc_YZ::form_alanlari() . '<label>Takma adın<input name="takma" maxlength="30" required placeholder="Örn: Ece (8. sınıf)"></label>') . '<label>Başlık<input name="baslik" maxlength="150" required placeholder="Örn: Üslü ifadelerde negatif kuvvet nasıl hesaplanır?"></label><div class="sc-iki"><label>Ders<select name="ders" required>' . implode('', array_map(function ($x) { $r = self::dr($x); return '<option value="' . esc_attr($x) . '">' . $r[1] . ' ' . esc_html($x) . '</option>'; }, self::$dersler)) . '</select></label><label>Sınıf<select name="sinif"><option value="0">Seçin</option>' . implode('', array_map(function ($x) { return '<option value="' . $x . '">' . $x . '. sınıf</option>'; }, range(1, 12))) . '</select></label></div><label>Sorun<textarea name="metin" required placeholder="Soruyu ve nerede takıldığını yaz. Ne denediğini de eklersen daha hızlı yardım alırsın."></textarea></label><p class="sc-not">🔒 Kişisel bilgi (telefon, adres, okul numarası) paylaşma. Reklam ve uygunsuz içerik silinir. Yeni üyelerin ilk gönderileri kısa bir kontrolden sonra yayımlanır.</p><div class="sc-msj"></div><button class="sc-btn" type="submit">Soruyu gönder →</button></form>';
        $h .= '</div></main><aside class="sc-yan"><div class="sc-yk"><h4>💡 İyi bir soru nasıl sorulur?</h4><ul class="sc-kural"><li><span>1️⃣</span><span><b>Başlık net olsun:</b> konuyu ve sorunu tek cümlede söyle.</span></li><li><span>2️⃣</span><span><b>Soruyu tam yaz:</b> verilenleri ve şıkları eksiksiz ekle.</span></li><li><span>3️⃣</span><span><b>Nerede takıldın?</b> Denediğin yolu yazarsan nokta atışı cevap gelir.</span></li><li><span>4️⃣</span><span><b>Ders ve sınıfı seç:</b> doğru kişiler görsün.</span></li></ul></div><div class="sc-yk"><h4>🔎 Önce aramayı dene</h4><form class="sc-form" method="get" action="' . esc_url(self::url()) . '"><input type="search" name="q" placeholder="Benzer soru var mı?"></form></div></aside></div></div>' . self::betik() . (is_user_logged_in() ? '' : OSC_Sc_YZ::betik());
        OSC_Tk::sayfa('Soru sor', 'Takıldığın ders sorusunu sor; öğretmenler ve arkadaşların cevaplasın.', $h, home_url('/soru-cevap/sor/'));
    }
    public function detay($id) {
        $p = get_post($id);
        if (!$p || $p->post_type !== self::TUR || ($p->post_status !== 'publish' && !current_user_can('edit_post', $id))) return;
        if (strpos(home_url(OSC_Tk::yol()), rtrim(self::url($id), '/')) === false && $p->post_status === 'publish') { wp_safe_redirect(self::url($id), 301); exit; }
        $uid = get_current_user_id(); $sahip = $uid && ((int) $p->post_author === $uid || current_user_can('edit_others_posts'));
        $kb = (int) get_post_meta($id, '_sc_kabul', true); $sn = (int) get_post_meta($id, '_sc_sinif', true);
        $cv = get_comments(array('post_id' => $id, 'type' => 'osc_cevap', 'status' => 'approve', 'orderby' => 'comment_date_gmt', 'order' => 'ASC'));
        usort($cv, function ($a, $b) use ($kb) { if ((int) $a->comment_ID === $kb) return -1; if ((int) $b->comment_ID === $kb) return 1; return (int) get_comment_meta($b->comment_ID, '_sc_oy', true) - (int) get_comment_meta($a->comment_ID, '_sc_oy', true); });
        $oyb = function ($tip, $oid, $get) use ($uid) { $l = $get($oid, '_sc_oyl', true); $on = $uid && is_array($l) && in_array($uid, $l, true); return '<button type="button" data-sce="oy" data-tip="' . $tip . '" data-id="' . $oid . '" class="' . ($on ? 'on' : '') . '">👍 Faydalı <b>' . (int) $get($oid, '_sc_oy', true) . '</b></button>'; };
        $dd = (string) get_post_meta($id, '_sc_ders', true); $dr = self::dr($dd); $link = self::url($id);
        $h = self::stil() . self::hs_stil() . '<div class="sc"><nav class="sc-yol"><a href="' . esc_url(self::url()) . '">Soru-Cevap</a>' . ($dd ? '<span>›</span><a href="' . esc_url(add_query_arg('ders', $dd, self::url())) . '">' . esc_html($dd) . '</a>' : '') . ($sn ? '<span>›</span><a href="' . esc_url(add_query_arg(array_filter(array('ders' => $dd, 'sinif' => $sn)), self::url())) . '">' . $sn . '. sınıf</a>' : '') . '</nav><div class="sc-duzen"><main>';
        if ($p->post_status !== 'publish') $h .= '<div class="sc-msj hata" style="margin-bottom:12px">Bu soru onay bekliyor; yalnızca siz görüyorsunuz.</div>';
        $sy = self::soru_yazar($p);
        $h .= '<article class="sc-kart sc-soru" style="--dr:' . $dr[0] . '"><span class="sc-et">' . self::ders_et($dd, true) . ($sn ? '<em class="s">' . $sn . '. sınıf</em>' : '') . ($kb ? '<em class="cz">✓ Çözüldü</em>' : '') . '</span><h1>' . esc_html($p->post_title) . '</h1><div class="sc-kim">' . self::soru_av($p) . '<span class="sc-et">' . ($sy ? $sy . '<span>·</span>' : '') . '<span>' . self::zaman(get_post_time('U', true, $p)) . ' soruldu</span></span></div><div class="sc-metin">' . esc_html($p->post_content) . '</div><div class="sc-eylem">' . $oyb('s', $id, 'get_post_meta') . '<a href="https://wa.me/?text=' . rawurlencode($p->post_title . ' ' . $link) . '" target="_blank" rel="noopener nofollow">📤 Paylaş</a><a href="#sc-yaz">✍️ Cevapla</a>' . ($uid ? '<button type="button" class="sag" data-sce="sikayet" data-tip="s" data-id="' . $id . '" title="Uygunsuz içeriği bildir">⚑ Bildir</button>' : '') . '</div></article>';
        $h .= '<div class="sc-cbas"><h2>' . ($cv ? count($cv) . ' cevap' : 'Cevaplar') . '</h2>' . (count($cv) > 1 ? '<span>En faydalı cevaplar üstte</span>' : '') . '</div>';
        foreach ($cv as $c) {
            $k = (int) $c->comment_ID === $kb; $yzc = (bool) get_comment_meta($c->comment_ID, '_sc_yz', true);
            $h .= '<div class="sc-c' . ($k ? ' kabul' : '') . ($yzc ? ' yzc' : '') . '" id="c' . (int) $c->comment_ID . '">' . self::cevap_av($c) . '<div class="sc-cic">' . ($k ? '<span class="rozet">✓ ' . (get_post_meta($id, '_sc_kabul_oto', true) ? 'En faydalı cevap' : 'Çözüm olarak seçildi') . '</span><br>' : '') . '<span class="sc-et">' . self::cevap_yazar($c) . '<span>· ' . self::zaman(strtotime($c->comment_date_gmt . ' UTC')) . '</span></span><div class="sc-metin">' . esc_html($c->comment_content) . '</div><div class="sc-eylem">' . $oyb('c', (int) $c->comment_ID, 'get_comment_meta') . ($sahip && !$k && ((int) $c->user_id !== (int) $p->post_author || current_user_can('edit_others_posts')) ? '<button type="button" data-sce="kabul" data-id="' . (int) $c->comment_ID . '">✓ Çözüm olarak seç</button>' : '') . ($uid ? '<button type="button" class="sag" data-sce="sikayet" data-tip="c" data-id="' . (int) $c->comment_ID . '" title="Uygunsuz içeriği bildir">⚑</button>' : '') . '</div></div></div>';
        }
        if (!$cv) $h .= '<div class="sc-bos"><b>🙋</b>Henüz cevap yok. İlk cevabı sen yaz, bir arkadaşına yardım et!</div>';
        $h .= '<div class="sc-kart" id="sc-yaz" style="margin-top:18px"><div class="sc-yaz-bas"><span>✍️</span><div><h2>Cevabını yaz</h2><p>Sadece sonucu değil, çözüm yolunu adım adım anlat.</p></div></div>';
        if (!$uid && $p->post_status === 'publish' && OSC_Sc_YZ::ayar()['misafir_cevap']) $h .= '<p class="sc-bilgi"><span>👋</span><span>Üye olmadan da cevap yazabilirsin; misafir cevapları kısa bir kontrolden sonra yayımlanır. <a href="' . esc_url(self::giris_url()) . '">Giriş yap</a>, cevabın hemen yayımlansın ve XP kazan.</span></p><form class="sc-form" data-sc="cevap" data-pow="1">' . self::form_ek() . OSC_Sc_YZ::form_alanlari() . '<input type="hidden" name="soru" value="' . $id . '"><label>Takma adın<input name="takma" maxlength="30" required placeholder="Örn: Mehmet Öğretmen"></label><textarea name="metin" required placeholder="Çözümü adım adım açıkla. Yalnızca cevabı değil, nasıl bulunduğunu da yaz."></textarea><div class="sc-msj"></div><button class="sc-btn" type="submit">Cevabı gönder →</button></form>';
        elseif (!$uid) $h .= '<p class="sc-bilgi"><span>🔐</span><span>Cevap yazmak için giriş yap.</span></p><a class="sc-btn" href="' . esc_url(self::giris_url()) . '">Giriş yap / üye ol</a>';
        elseif ($p->post_status === 'publish') $h .= '<form class="sc-form" data-sc="cevap">' . self::form_ek() . '<input type="hidden" name="soru" value="' . $id . '"><textarea name="metin" required placeholder="Çözümü adım adım açıkla. Yalnızca cevabı değil, nasıl bulunduğunu da yaz."></textarea><div class="sc-msj"></div><button class="sc-btn" type="submit">Cevabı gönder →</button></form>';
        $h .= '</div></main><aside class="sc-yan">' . self::yan_cta();
        $ben = new WP_Query(array('post_type' => self::TUR, 'post_status' => 'publish', 'posts_per_page' => 6, 'post__not_in' => array($id), 'meta_key' => '_sc_ders', 'meta_value' => $dd, 'no_found_rows' => true));
        if ($ben->posts) { $h .= '<div class="sc-yk"><h4>' . $dr[1] . ' Benzer sorular</h4><div class="sc-mini">'; foreach ($ben->posts as $b) { $bc = (int) get_post_meta($b->ID, '_sc_cevap', true); $h .= '<a href="' . esc_url(self::url($b->ID)) . '">' . esc_html($b->post_title) . '<small>' . ($bc ? $bc . ' cevap' : 'cevap bekliyor') . (get_post_meta($b->ID, '_sc_kabul', true) ? ' · ✓ çözüldü' : '') . '</small></a>'; } $h .= '</div></div>'; }
        $h .= '<div class="sc-yk"><h4>🤝 İyi bir cevap</h4><ul class="sc-kural"><li><span>🧩</span>Adım adım anlat, kısa bir örnek ver.</li><li><span>🎯</span>Sorunun seviyesine uygun yaz.</li><li><span>🔗</span>Kopyala-yapıştır ve bağlantı ekleme.</li></ul></div></aside></div></div>' . self::betik() . ($uid ? '' : OSC_Sc_YZ::betik());
        $ld = array('@context' => 'https://schema.org', '@type' => 'QAPage', 'mainEntity' => array('@type' => 'Question', 'name' => $p->post_title, 'text' => wp_trim_words($p->post_content, 80), 'answerCount' => count($cv), 'dateCreated' => get_post_time('c', true, $p), 'author' => array('@type' => (get_post_meta($id, '_sc_oto', true) || get_post_meta($id, '_sc_aranan', true)) ? 'Organization' : 'Person', 'name' => self::soru_yazar_ad($p))));
        foreach ($cv as $c) { if (get_comment_meta($c->comment_ID, '_sc_yz', true)) continue; $mi = get_comment_meta($c->comment_ID, '_sc_misafir', true); $a = array('@type' => 'Answer', 'text' => wp_trim_words($c->comment_content, 120), 'upvoteCount' => (int) get_comment_meta($c->comment_ID, '_sc_oy', true), 'dateCreated' => mysql2date('c', $c->comment_date_gmt), 'url' => self::url($id) . '#c' . $c->comment_ID, 'author' => array('@type' => 'Person', 'name' => $mi ? $mi : OSC_Tk::kisa_ad((int) $c->user_id))); if ((int) $c->comment_ID === $kb) $ld['mainEntity']['acceptedAnswer'] = $a; else $ld['mainEntity']['suggestedAnswer'][] = $a; }
        OSC_Tk::sayfa($p->post_title, $p->post_content, $h, self::url($id), $ld);
    }
}

/* ---------------------------------------------------------------------
 * KULLANIM İSTATİSTİĞİ
 * ------------------------------------------------------------------- */
class OSC_Istat {
    const OPT = 'osc_istat_g';
    public static $adlar = array('test_coz' => 'Online test çözümü', 'teslim' => 'Ödev / sınav teslimi', 'oturum_canli' => 'Canlı sınav açıldı', 'oturum_odev' => 'Ödev verildi', 'yazili_indir' => 'Yazılı indirildi', 'evrak' => 'Evrak indirildi', 'uye' => 'Yeni üye', 'forum_soru' => 'Soru-Cevap: soru', 'forum_cevap' => 'Soru-Cevap: cevap', 'test_yayin' => 'Yayımlanan test', 'eposta' => 'Hatırlatma e-postası');
    public function __construct() {
        add_action('osc_cozum_kaydedildi', function () { OSC_Istat::say('test_coz'); });
        add_action('osc_teslim_edildi', function () { OSC_Istat::say('teslim'); });
        add_action('osc_oturum_olustu', function ($tur) { OSC_Istat::say($tur === 'odev' ? 'oturum_odev' : 'oturum_canli'); });
        add_action('user_register', function () { OSC_Istat::say('uye'); });
        add_action('osc_sc_soru', function () { OSC_Istat::say('forum_soru'); });
        add_action('osc_sc_cevap', function () { OSC_Istat::say('forum_cevap'); });
        add_action('transition_post_status', function ($y, $e, $p) { if ($p->post_type === 'osc_quiz' && $y === 'publish' && $e !== 'publish') OSC_Istat::say('test_yayin'); }, 10, 3);
        add_action('wp_ajax_osc_istat', array($this, 'isaret')); add_action('wp_ajax_nopriv_osc_istat', array($this, 'isaret'));
        add_action('admin_menu', array($this, 'menu'));
    }
    public static function say($k, $n = 1) {
        $g = get_option(self::OPT, array()); if (!is_array($g)) $g = array(); $d = wp_date('Y-m-d');
        if (!isset($g[$d])) { $g[$d] = array(); ksort($g); while (count($g) > 400) array_shift($g); }
        $g[$d][$k] = (isset($g[$d][$k]) ? $g[$d][$k] : 0) + $n; update_option(self::OPT, $g, false);
    }
    /** tarayıcıdan gelen indirme işaretleri (evrak, yazılı) */
    public function isaret() {
        $k = isset($_POST['k']) ? sanitize_key($_POST['k']) : ''; if (!preg_match('/^(evrak_[a-z_]{2,20}|yazili_indir)$/', $k)) wp_die();
        $t = 'osc_is_' . md5(OSC_Tk::ip()); $n = (int) get_transient($t); if ($n > 120) wp_die(); set_transient($t, $n + 1, HOUR_IN_SECONDS);
        if (strpos($k, 'evrak_') === 0) { self::say('evrak'); self::say($k); } else self::say($k);
        wp_die();
    }
    public function menu() { add_submenu_page('edit.php?post_type=osc_quiz', 'Kullanım istatistiği', 'İstatistik', 'edit_others_posts', 'osc-istat', array($this, 'sayfa')); }
    public function sayfa() {
        global $wpdb; $g = get_option(self::OPT, array()); if (!is_array($g)) $g = array();
        $gun = (int) ($_GET['g'] ?? 30); if (!in_array($gun, array(7, 30, 90, 365), true)) $gun = 30; $m = isset($_GET['m'], self::$adlar[$_GET['m']]) ? $_GET['m'] : 'test_coz';
        $top = function ($k, $bas, $bit) use ($g) { $s = 0; for ($t = $bas; $t <= $bit; $t += DAY_IN_SECONDS) { $d = wp_date('Y-m-d', $t); if (isset($g[$d][$k])) $s += $g[$d][$k]; } return $s; };
        $bit = time(); $bas = $bit - ($gun - 1) * DAY_IN_SECONDS; $obit = $bas - DAY_IN_SECONDS; $obas = $obit - ($gun - 1) * DAY_IN_SECONDS;
        $rol = $wpdb->get_results("SELECT meta_value AS r, COUNT(*) AS n FROM {$wpdb->usermeta} WHERE meta_key = 'osc_rol' GROUP BY meta_value", OBJECT_K);
        $czt = $wpdb->prefix . 'osc_cozum'; $cz_top = (int) $wpdb->get_var("SELECT COUNT(*) FROM $czt");
        $quiz = wp_count_posts('osc_quiz'); $soru = wp_count_posts('osc_soru');
        $ev = array(); foreach ($g as $d => $v) if (strtotime($d) >= $bas - DAY_IN_SECONDS) foreach ($v as $k => $n) if (strpos($k, 'evrak_') === 0) $ev[substr($k, 6)] = (isset($ev[substr($k, 6)]) ? $ev[substr($k, 6)] : 0) + $n; arsort($ev);
        $evad = class_exists('OSC_Evrak') ? OSC_Evrak::$turler : array();
        $u = function ($e) use ($gun, $m) { return esc_url(add_query_arg(array_merge(array('post_type' => 'osc_quiz', 'page' => 'osc-istat', 'g' => $gun, 'm' => $m), $e), admin_url('edit.php'))); };
        $seri = array(); $mx = 1; for ($t = $bas; $t <= $bit; $t += DAY_IN_SECONDS) { $d = wp_date('Y-m-d', $t); $v = isset($g[$d][$m]) ? (int) $g[$d][$m] : 0; $seri[] = array($d, $v); $mx = max($mx, $v); } ?>
<div class="wrap"><h1>Kullanım istatistiği</h1>
<style>.oi-k{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:12px;margin:14px 0}.oi-k a{display:block;padding:14px 16px;border-radius:14px;background:#fff;border:1px solid #dcdcde;text-decoration:none;color:#1d2327}.oi-k a.on{border:2px solid #2271b1;box-shadow:0 0 0 3px #e7f0f9}.oi-k b{display:block;font-size:26px;margin:4px 0}.oi-k small{color:#646970}.oi-k i{font-style:normal;font-weight:600}.oi-k i.a{color:#008a20}.oi-k i.d{color:#b32d2e}
.oi-g{background:#fff;border:1px solid #dcdcde;border-radius:14px;padding:16px;margin-bottom:16px}.oi-bar{display:flex;align-items:flex-end;gap:2px;height:180px;border-bottom:1px solid #dcdcde}.oi-bar span{flex:1;background:#2271b1;border-radius:3px 3px 0 0;min-height:1px;position:relative}.oi-bar span:hover{background:#135e96}.oi-bar span:hover:after{content:attr(data-t);position:absolute;bottom:100%;left:50%;transform:translateX(-50%);background:#1d2327;color:#fff;padding:3px 7px;border-radius:5px;font-size:11px;white-space:nowrap}
.oi-iki{display:grid;grid-template-columns:1fr 1fr;gap:16px}@media(max-width:900px){.oi-iki{grid-template-columns:1fr}}</style>
<p><?php foreach (array(7, 30, 90, 365) as $x) echo '<a class="button' . ($x === $gun ? ' button-primary' : '') . '" href="' . $u(array('g' => $x)) . '">Son ' . $x . ' gün</a> '; ?></p>
<div class="oi-k"><?php foreach (self::$adlar as $k => $ad) { $s = $top($k, $bas, $bit); $o = $top($k, $obas, $obit); $f = $o ? round(($s - $o) / $o * 100) : ($s ? 100 : 0);
    echo '<a href="' . $u(array('m' => $k)) . '" class="' . ($k === $m ? 'on' : '') . '"><small>' . esc_html($ad) . '</small><b>' . number_format_i18n($s) . '</b><i class="' . ($f >= 0 ? 'a' : 'd') . '">' . ($f >= 0 ? '▲ ' : '▼ ') . abs($f) . '%</i> <small>önceki ' . $gun . ' güne göre</small></a>'; } ?></div>
<div class="oi-g"><h2 style="margin-top:0"><?php echo esc_html(self::$adlar[$m]); ?> — günlük</h2><div class="oi-bar"><?php foreach ($seri as $s) echo '<span style="height:' . round($s[1] / $mx * 100, 1) . '%" data-t="' . esc_attr(wp_date('j M', strtotime($s[0])) . ': ' . $s[1]) . '"></span>'; ?></div><p style="color:#646970;margin-bottom:0"><?php echo esc_html(wp_date('j M Y', $bas) . ' – ' . wp_date('j M Y', $bit)); ?> · en yüksek gün: <?php echo (int) $mx; ?></p></div>
<div class="oi-iki"><div class="oi-g"><h2 style="margin-top:0">Genel toplamlar</h2><table class="widefat striped"><tbody>
<tr><td>Öğretmen üye</td><td><b><?php echo number_format_i18n(isset($rol['ogretmen']) ? $rol['ogretmen']->n : 0); ?></b></td></tr><tr><td>Öğrenci üye</td><td><b><?php echo number_format_i18n(isset($rol['ogrenci']) ? $rol['ogrenci']->n : 0); ?></b></td></tr>
<tr><td>Yayındaki online test</td><td><b><?php echo number_format_i18n((int) ($quiz->publish ?? 0)); ?></b> (onay bekleyen: <?php echo (int) ($quiz->pending ?? 0); ?>)</td></tr><tr><td>Kayıtlı test çözümü (üyeler)</td><td><b><?php echo number_format_i18n($cz_top); ?></b></td></tr>
<tr><td>Soru-Cevap</td><td><b><?php echo number_format_i18n((int) ($soru->publish ?? 0)); ?></b> soru (onay bekleyen: <?php echo (int) ($soru->pending ?? 0); ?>)</td></tr></tbody></table><p style="color:#646970">Sayaçlar bu sürümden itibaren tutulur. Öğrenci bilgisi kaydedilmez; yalnızca günlük toplam sayılar saklanır.</p></div>
<div class="oi-g"><h2 style="margin-top:0">En çok indirilen evraklar (son <?php echo $gun; ?> gün)</h2><?php if ($ev) { echo '<table class="widefat striped"><tbody>'; foreach (array_slice($ev, 0, 15, true) as $k => $n) echo '<tr><td>' . esc_html(isset($evad[$k]) ? $evad[$k] : $k) . '</td><td><b>' . number_format_i18n($n) . '</b></td></tr>'; echo '</tbody></table>'; } else echo '<p>Henüz veri yok.</p>'; ?></div></div>
<?php OSC_Hatirlat::ayar_formu(); ?>
</div>
<?php }
}

/* ---------------------------------------------------------------------
 * HATIRLATMA E-POSTALARI
 * ------------------------------------------------------------------- */
class OSC_Hatirlat {
    public static $ayarlar = array('osc_ht_odev' => 'Ödev son tarihi yaklaşınca öğrenciye hatırlatma (son 24 saat)', 'osc_ht_cevap' => 'Sorusu cevaplanan üyeye bildirim (Soru-Cevap)', 'osc_ht_haftalik' => 'Pazar akşamı öğrencilere haftalık özet (XP, sıralama, rozetler)', 'osc_ht_ogretmen' => 'Pazar akşamı öğretmenlere haftalık sınıf özeti');
    public function __construct() {
        add_action('init', array($this, 'planla')); add_action('osc_tk_gunluk', array($this, 'gunluk'));
        add_action('osc_sc_cevap', array($this, 'cevap_bildir'), 10, 2);
        add_action('admin_init', function () { foreach (array_keys(OSC_Hatirlat::$ayarlar) as $k) register_setting('osc_tk', $k, array('sanitize_callback' => function ($v) { return $v ? 1 : 0; })); });
        add_action('admin_post_osc_ht_deneme', array($this, 'deneme'));
        add_action('template_redirect', array($this, 'iptal'), 1);
    }
    public static function acik($k) { return (int) get_option($k, 1) === 1; }
    public function planla() {
        if (!wp_next_scheduled('osc_tk_gunluk')) { $t = strtotime(wp_date('Y-m-d') . ' 17:30:00 ' . wp_timezone_string()); if ($t < time()) $t += DAY_IN_SECONDS; wp_schedule_event($t, 'daily', 'osc_tk_gunluk'); }
    }
    public static function ayar_formu() { ?>
<div class="oi-g" style="background:#fff;border:1px solid #dcdcde;border-radius:14px;padding:16px"><h2 style="margin-top:0">E-posta hatırlatmaları ve Soru-Cevap ayarları</h2>
<form method="post" action="options.php"><?php settings_fields('osc_tk'); foreach (self::$ayarlar as $k => $ad) echo '<p><label><input type="hidden" name="' . esc_attr($k) . '" value="0"><input type="checkbox" name="' . esc_attr($k) . '" value="1" ' . checked(self::acik($k), true, false) . '> ' . esc_html($ad) . '</label></p>'; ?>
<p><label><b>Soru-Cevap yasaklı sözcükler</b> (her satıra bir tane; içeren gönderiler onaya düşer)<br><textarea name="osc_sc_yasak" rows="4" class="large-text"><?php echo esc_textarea(get_option('osc_sc_yasak', '')); ?></textarea></label></p>
<p class="description">E-postalar her gün 17.30'da gönderilir; her e-postada “bu e-postaları almak istemiyorum” bağlantısı bulunur. Soru-Cevap'ta yeni üyelerin ve bağlantı içeren gönderilerin ilk paylaşımları onaya düşer; onay bekleyenler sol menüdeki “Soru-Cevap” ve “Yorumlar” bölümündedir. 3 kişinin bildirdiği gönderi otomatik gizlenir.</p>
<?php submit_button('Kaydet'); ?></form>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="osc_ht_deneme"><?php wp_nonce_field('osc_ht_deneme'); ?><button class="button">Bana örnek haftalık özet gönder</button></form></div>
<?php }
    public static function iptal_url($uid) { return add_query_arg(array('osc_ht_iptal' => $uid, 't' => substr(wp_hash('osc_ht' . $uid), 0, 20)), home_url('/')); }
    public function iptal() {
        if (!isset($_GET['osc_ht_iptal'])) return; $uid = (int) $_GET['osc_ht_iptal'];
        if (!$uid || !hash_equals(substr(wp_hash('osc_ht' . $uid), 0, 20), (string) ($_GET['t'] ?? ''))) return;
        update_user_meta($uid, 'osc_ht_kapali', 1); status_header(200);
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Abonelik</title><body style="font-family:system-ui;background:#F4F8FC;display:grid;place-items:center;min-height:100vh;margin:0"><div style="background:#fff;padding:32px;border-radius:20px;max-width:420px;text-align:center"><h2>Tamam 👍</h2><p>Artık hatırlatma e-postası almayacaksınız.</p><a href="' . esc_url(home_url('/')) . '">Siteye dön</a></div></body>'; exit;
    }
    public static function gonder($uid, $konu, $baslik, $govde, $dugme = null) {
        $u = get_userdata($uid); if (!$u || !is_email($u->user_email) || get_user_meta($uid, 'osc_ht_kapali', true) || get_user_meta($uid, 'osc_dogrulama', true)) return false;
        $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $h = '<div style="background:#F4F8FC;padding:24px 12px;font-family:Segoe UI,Arial,sans-serif"><div style="max-width:560px;margin:0 auto;background:#fff;border-radius:18px;overflow:hidden;border:1px solid #E3EBF3"><div style="background:#13304F;color:#fff;padding:18px 24px;font-weight:800;font-size:18px">' . esc_html($site) . '</div><div style="padding:24px;color:#1C3653;font-size:15px;line-height:1.6"><h2 style="margin:0 0 12px;font-size:20px;color:#13304F">' . esc_html($baslik) . '</h2>' . $govde .
            ($dugme ? '<p style="margin:22px 0 4px"><a href="' . esc_url($dugme[1]) . '" style="display:inline-block;background:#2F80ED;color:#fff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:12px">' . esc_html($dugme[0]) . '</a></p>' : '') .
            '</div><div style="padding:14px 24px;background:#F7FAFD;color:#8AA2BA;font-size:12px">Bu e-postayı ' . esc_html($site) . ' üyeliğiniz nedeniyle aldınız. <a href="' . esc_url(self::iptal_url($uid)) . '" style="color:#8AA2BA">Hatırlatma e-postalarını kapat</a></div></div></div>';
        $ok = wp_mail($u->user_email, $konu, $h, array('Content-Type: text/html; charset=UTF-8'));
        if ($ok && class_exists('OSC_Istat')) OSC_Istat::say('eposta');
        return $ok;
    }
    public function cevap_bildir($cid, $qid) {
        if (!self::acik('osc_ht_cevap')) return; $q = get_post($qid); $c = get_comment($cid); if (!$q || !$c || (int) $c->user_id === (int) $q->post_author) return;
        $k = 'osc_ht_cv_' . $qid; if (get_transient($k)) return; set_transient($k, 1, 3 * HOUR_IN_SECONDS);   // aynı soru için 3 saatte bir
        self::gonder((int) $q->post_author, 'Sorunuza yeni cevap geldi', 'Sorunuza cevap yazıldı 💬', '<p><b>' . esc_html($q->post_title) . '</b></p><p style="color:#5B7189">' . esc_html(OSC_Tk::kisa_ad((int) $c->user_id)) . ': “' . esc_html(wp_trim_words($c->comment_content, 30, '…')) . '”</p><p>Cevap işinize yaradıysa “Çözüm olarak seç” ile teşekkür edebilirsiniz.</p>', array('Cevabı gör', OSC_Forum::url($qid) . '#c' . $cid));
    }
    public function gunluk() {
        if (self::acik('osc_ht_odev')) $this->odev();
        if (wp_date('N') === '7') { if (self::acik('osc_ht_haftalik')) $this->haftalik_ogrenci(); if (self::acik('osc_ht_ogretmen')) $this->haftalik_ogretmen(); }
    }
    private function odev() {
        global $wpdb; $ot = $wpdb->prefix . 'osc_oturum'; $kt = $wpdb->prefix . 'osc_katilim'; $now = time();
        $l = $wpdb->get_results($wpdb->prepare("SELECT k.id, k.user_id, o.baslik, o.son_tarih, o.kod FROM $kt k JOIN $ot o ON o.id = k.oturum_id WHERE o.tur = 'odev' AND o.son_tarih > %d AND o.son_tarih <= %d AND k.durum <> 'bitti' AND k.user_id > 0 LIMIT 500", $now, $now + 30 * HOUR_IN_SECONDS));
        $g = get_option('osc_ht_gonderilen', array()); $g = is_array($g) ? $g : array();
        foreach ($l as $r) { if (isset($g[$r->id])) continue; $g[$r->id] = $now;
            self::gonder((int) $r->user_id, 'Ödevinin teslim süresi yaklaşıyor', 'Ödevin seni bekliyor ⏰', '<p><b>' . esc_html($r->baslik) . '</b> ödevinin son teslim zamanı: <b>' . esc_html(wp_date('j F l, H:i', (int) $r->son_tarih)) . '</b>.</p><p>Henüz bitirmedin. Teslim edersen <b>20 XP</b> ve puanına göre ek XP kazanırsın.</p>', array('Ödeve devam et', add_query_arg('osc_k', $r->kod, home_url('/')))); }
        foreach ($g as $k => $t) if ($t < $now - 30 * DAY_IN_SECONDS) unset($g[$k]); update_option('osc_ht_gonderilen', $g, false);
    }
    private static function ogrenci_govde($uid) {
        $o = OSC_Oyun::ozet($uid); $lig = array('sira' => 0); $r = array_filter($o['rozet'], function ($x) { return $x['var']; });
        return '<p>Bu hafta <b>' . (int) $o['hafta'] . ' XP</b> topladın' . ($lig['sira'] ? ' ve ' . ($o['seviye'] ? $o['seviye'] . '. sınıflar arasında ' : '') . '<b>' . (int) $lig['sira'] . '. sıradasın</b>' : '') . '. Toplam ' . (int) $o['xp'] . ' XP ile <b>' . (int) $o['sv'] . '. seviyedesin</b>.</p>'
            . ($r ? '<p>Rozetlerin: ' . implode(' ', array_map(function ($x) { return $x['ik']; }, $r)) . '</p>' : '')
            . '<p>Yeni hafta pazartesi başlıyor; lig sıfırlanıyor. Her gün bir test çözersen seri bonusu da kazanırsın 🔥</p>';
    }
    private function haftalik_ogrenci() {
        global $wpdb; $k = OSC_Oyun::hk();
        $ids = $wpdb->get_col($wpdb->prepare("SELECT x.user_id FROM {$wpdb->usermeta} x JOIN {$wpdb->usermeta} r ON r.user_id = x.user_id AND r.meta_key = 'osc_rol' AND r.meta_value = 'ogrenci' WHERE x.meta_key = %s AND (x.meta_value + 0) > 0 LIMIT 1000", $k));
        foreach ($ids as $id) self::gonder((int) $id, 'Haftalık özetin: ' . (int) get_user_meta($id, $k, true) . ' XP', 'Bu haftan nasıl geçti? 🏆', self::ogrenci_govde((int) $id), array('Paneline git', class_exists('OSC_Sinav') ? OSC_Sinav::sayfa_url('osc_sp_ogrenci_sayfa') : home_url('/')));
    }
    private function haftalik_ogretmen() {
        global $wpdb; $ot = $wpdb->prefix . 'osc_oturum'; $kt = $wpdb->prefix . 'osc_katilim'; $bas = time() - 7 * DAY_IN_SECONDS;
        $l = $wpdb->get_results($wpdb->prepare("SELECT o.ogretmen_id, COUNT(DISTINCT o.id) AS ot, COUNT(k.id) AS kt, AVG(CASE WHEN k.durum = 'bitti' THEN k.puan END) AS ort FROM $ot o LEFT JOIN $kt k ON k.oturum_id = o.id WHERE o.olusturma > %d GROUP BY o.ogretmen_id LIMIT 1000", $bas));
        foreach ($l as $r) self::gonder((int) $r->ogretmen_id, 'Haftalık sınıf özetiniz', 'Bu hafta sınıflarınızda neler oldu? 📊', '<p>Bu hafta <b>' . (int) $r->ot . '</b> canlı sınav / ödev açtınız; <b>' . (int) $r->kt . '</b> öğrenci katıldı' . ($r->ort !== null ? ', ortalama puan <b>' . round((float) $r->ort) . '</b>' : '') . '.</p><p>Ayrıntılı sonuçları, konu analizini ve yanlış yapılan soruları panelinizde görebilirsiniz.</p>', array('Öğretmen paneline git', class_exists('OSC_Sinav') ? OSC_Sinav::sayfa_url('osc_sp_panel_sayfa') : home_url('/')));
    }
    public function deneme() {
        check_admin_referer('osc_ht_deneme'); if (!current_user_can('edit_others_posts')) wp_die('Yetkiniz yok.');
        $uid = get_current_user_id(); delete_user_meta($uid, 'osc_ht_kapali');
        $ok = self::gonder($uid, 'Örnek: haftalık özet', 'Bu haftan nasıl geçti? 🏆', self::ogrenci_govde($uid), array('Paneline git', home_url('/')));
        wp_safe_redirect(add_query_arg(array('post_type' => 'osc_quiz', 'page' => 'osc-istat', 'deneme' => $ok ? 1 : 0), admin_url('edit.php'))); exit;
    }
}

new OSC_Oyun(); new OSC_Forum(); new OSC_Istat(); new OSC_Hatirlat();
}

/* =====================================================================
 * Soru-Cevap: otomatik soru (Soru-Cevap › Otomatik sorular)
 * Seçilen site/ekip hesabıyla, haftada birkaç soru kendiliğinden eklenir.
 * ===================================================================== */
if (!class_exists('OSC_Sc_Oto')) {
class OSC_Sc_Oto {
    const GUN = array(1 => 'Pazartesi', 2 => 'Pazartesi, Perşembe', 3 => 'Pazartesi, Çarşamba, Cuma', 4 => 'Pzt, Salı, Perşembe, Cuma', 5 => 'Hafta içi her gün');
    public static function kur() {
        add_action('admin_menu', function () { add_submenu_page('edit.php?post_type=osc_soru', 'Otomatik sorular', 'Otomatik sorular', 'manage_options', 'osc-sc-oto', array('OSC_Sc_Oto', 'sayfa')); }, 30);
        add_action('admin_init', array(__CLASS__, 'islem'));
        add_action('osc_sc_oto_gunluk', array(__CLASS__, 'gunluk'));
        add_action('init', function () { if (!wp_next_scheduled('osc_sc_oto_gunluk')) { $t = new DateTime('tomorrow 10:20', wp_timezone()); wp_schedule_event($t->getTimestamp(), 'daily', 'osc_sc_oto_gunluk'); } }, 40);
    }
    public static function ayar() {
        $a = get_option('osc_sc_oto', null);
        if ($a === null) { $eski = (array) get_option('sxf_sc', array()); $a = array('acik' => (int) ($eski['acik'] ?? 0), 'hafta' => (int) ($eski['hafta'] ?? 3), 'uye' => (int) ($eski['uye'] ?? 0), 'kullanilan' => (array) ($eski['kullanilan'] ?? array()), 'kendi' => array()); }
        return wp_parse_args((array) $a, array('acik' => 0, 'hafta' => 3, 'uye' => 0, 'kullanilan' => array(), 'kendi' => array(), 'cevap' => 1));
    }
    private static function kaydet($a) { update_option('osc_sc_oto', $a, false); }
    /** sıradaki sorular: önce yöneticinin eklediği, sonra hazır havuz */
    public static function kuyruk() { $a = self::ayar(); $l = array(); foreach ((array) $a['kendi'] as $x) { $x[4] = 1; $l[] = $x; } foreach (self::havuz() as $x) if (!in_array(md5($x[2]), (array) $a['kullanilan'], true)) $l[] = $x; return $l; }
    public static function hesaplar() { return get_users(array('role__in' => array('administrator', 'editor'), 'orderby' => 'display_name', 'number' => 100)); }
    /** bir soru ekler; dönüş: [id, hata] */
    public static function ekle() {
        if (!post_type_exists(OSC_Forum::TUR)) return array(0, 'Soru-Cevap bölümü etkin değil.');
        $a = self::ayar(); $uid = (int) $a['uye']; $u = $uid ? get_userdata($uid) : null;
        if (!$u) return array(0, 'Soruları soracak hesap seçilmedi.');
        if (!array_intersect((array) $u->roles, array('administrator', 'editor'))) return array(0, 'Seçilen hesap yönetici ya da editör değil.');
        global $wpdb;
        foreach (self::kuyruk() as $x) {
            if (!empty($x[4])) array_shift($a['kendi']); else $a['kullanilan'][] = md5($x[2]);
            self::kaydet($a);
            if ($wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type=%s AND post_title=%s AND post_status IN ('publish','pending') LIMIT 1", OSC_Forum::TUR, $x[2]))) continue;
            $id = wp_insert_post(array('post_type' => OSC_Forum::TUR, 'post_title' => $x[2], 'post_content' => $x[3], 'post_status' => 'publish', 'post_author' => $uid, 'comment_status' => 'open'), true);
            if (is_wp_error($id) || !$id) return array(0, 'Soru kaydedilemedi.');
            update_post_meta($id, '_sc_ders', in_array($x[0], OSC_Forum::$dersler, true) ? $x[0] : 'Diğer'); update_post_meta($id, '_sc_sinif', (int) $x[1]); update_post_meta($id, '_sc_oy', 0); update_post_meta($id, '_sc_cevap', 0); update_post_meta($id, '_sc_oto', 1);
            delete_transient('osc_sc_sayi'); do_action('osc_sc_soru', $id);
            if (!empty($a['cevap'])) { $cv = !empty($x[5]) ? $x[5] : (isset(self::cevaplar()[md5($x[2])]) ? self::cevaplar()[md5($x[2])] : ''); if ($cv) self::ekip_cevap($id, $cv, $uid); }
            return array($id, '');
        }
        return array(0, 'Sorulacak soru kalmadı. Aşağıdan yeni soru ekleyin.');
    }
    /** site ekibinin ilk cevabı (seçilen hesabın adıyla, onaylı) */
    public static function ekip_cevap($qid, $metin, $uid) {
        $u = get_userdata($uid); if (!$u || !trim($metin)) return 0;
        $cid = wp_insert_comment(array('comment_post_ID' => $qid, 'comment_content' => $metin, 'comment_type' => 'osc_cevap', 'user_id' => $uid, 'comment_author' => $u->display_name, 'comment_author_email' => $u->user_email, 'comment_approved' => 1));
        if ($cid) { update_comment_meta($cid, '_sc_ekip', 1); update_post_meta($qid, '_sc_cevap', (int) get_comments(array('post_id' => $qid, 'type' => 'osc_cevap', 'status' => 'approve', 'count' => true))); }
        return $cid;
    }
    /** çok aranan bir konuyu soruya dönüştürür */
    public static function aranan_ekle($terim, $ders, $sinif, $baslik, $aciklama, $cevap) {
        $a = self::ayar(); $uid = (int) $a['uye']; if (!$uid || !get_userdata($uid)) return array(0, 'Önce yukarıdan hesabı seçip kaydedin.');
        if (mb_strlen($baslik) < 12) return array(0, 'Soru başlığı en az 12 karakter olmalı.');
        $id = wp_insert_post(array('post_type' => OSC_Forum::TUR, 'post_title' => $baslik, 'post_content' => $aciklama !== '' ? $aciklama : $baslik, 'post_status' => 'publish', 'post_author' => $uid, 'comment_status' => 'open'), true);
        if (is_wp_error($id) || !$id) return array(0, 'Soru kaydedilemedi.');
        update_post_meta($id, '_sc_ders', in_array($ders, OSC_Forum::$dersler, true) ? $ders : 'Diğer'); update_post_meta($id, '_sc_sinif', max(0, min(12, (int) $sinif))); update_post_meta($id, '_sc_oy', 0); update_post_meta($id, '_sc_cevap', 0); update_post_meta($id, '_sc_aranan', $terim);
        delete_transient('osc_sc_sayi'); do_action('osc_sc_soru', $id); if ($cevap !== '') self::ekip_cevap($id, $cevap, $uid);
        $is = (array) get_option('osc_arama_islenen', array()); $is[] = $terim; update_option('osc_arama_islenen', array_slice(array_unique($is), -1000), false);
        return array($id, '');
    }
    public static function gunluk() {
        $a = self::ayar(); if (!$a['acik']) return;
        $plan = array(1 => array(1), 2 => array(1, 4), 3 => array(1, 3, 5), 4 => array(1, 2, 4, 5), 5 => array(1, 2, 3, 4, 5));
        if (!in_array((int) wp_date('N'), $plan[max(1, min(5, (int) $a['hafta']))], true) || get_option('osc_sc_oto_son') === wp_date('Y-m-d')) return;
        update_option('osc_sc_oto_son', wp_date('Y-m-d'), false); self::ekle();
    }
    public static function islem() {
        if (empty($_POST['osc_sc_oto']) || !current_user_can('manage_options')) return; check_admin_referer('osc_sc_oto'); $i = sanitize_key($_POST['osc_sc_oto']); $a = self::ayar();
        // ayarlar her düğmede kaydedilir (önce kaydetmeyi unutmak sorun olmasın)
        if (isset($_POST['uye'])) { $a['acik'] = empty($_POST['acik']) ? 0 : 1; $a['hafta'] = max(1, min(5, (int) $_POST['hafta'])); $a['uye'] = (int) $_POST['uye']; $a['cevap'] = empty($_POST['cevap']) ? 0 : 1; self::kaydet($a); }
        if ($i === 'aranan_ekle') { list($id, $h) = self::aranan_ekle(sanitize_text_field(wp_unslash($_POST['terim'] ?? '')), sanitize_text_field(wp_unslash($_POST['ders'] ?? '')), (int) ($_POST['sinif'] ?? 0), mb_substr(trim(sanitize_text_field(wp_unslash($_POST['baslik'] ?? ''))), 0, 150), trim(sanitize_textarea_field(wp_unslash($_POST['aciklama'] ?? ''))), trim(sanitize_textarea_field(wp_unslash($_POST['ilk_cevap'] ?? '')))); if ($id) $git['eklendi'] = 1; else $git['hata'] = rawurlencode($h); $git['b'] = 'aranan'; }
        if ($i === 'aranan_yoksay') { $is = (array) get_option('osc_arama_islenen', array()); $is[] = sanitize_text_field(wp_unslash($_POST['terim'] ?? '')); update_option('osc_arama_islenen', array_slice(array_unique($is), -1000), false); $git['b'] = 'aranan'; }
        $git = array('post_type' => OSC_Forum::TUR, 'page' => 'osc-sc-oto');
        if ($i === 'simdi' || $i === 'alti') { $n = $i === 'alti' ? 6 : 1; $ok = 0; $hata = ''; for ($j = 0; $j < $n; $j++) { list($id, $h) = self::ekle(); if ($id) $ok++; else { $hata = $h; break; } } $git['eklendi'] = $ok; if ($hata) $git['hata'] = rawurlencode($hata); }
        if ($i === 'soru') { $d = sanitize_text_field(wp_unslash($_POST['ders'] ?? '')); $bs = mb_substr(trim(sanitize_text_field(wp_unslash($_POST['baslik'] ?? ''))), 0, 150); $ac = trim(sanitize_textarea_field(wp_unslash($_POST['aciklama'] ?? '')));
            if (mb_strlen($bs) >= 12) { $a['kendi'][] = array($d, max(0, min(12, (int) $_POST['sinif'])), $bs, $ac, 1, trim(sanitize_textarea_field(wp_unslash($_POST['ilk_cevap'] ?? '')))); self::kaydet($a); $git['ok'] = 1; } else $git['hata'] = rawurlencode('Soru başlığı en az 12 karakter olmalı.'); }
        if ($i === 'cikar') { $n = (int) $_POST['n']; $q = self::kuyruk(); if (isset($q[$n])) { if (!empty($q[$n][4])) array_splice($a['kendi'], $n, 1); else $a['kullanilan'][] = md5($q[$n][2]); self::kaydet($a); } $git['ok'] = 1; }
        if ($i === 'ayar') $git['ok'] = 1;
        wp_safe_redirect(add_query_arg($git, admin_url('edit.php'))); exit;
    }
    public static function sayfa() {
        $a = self::ayar(); $q = self::kuyruk();
        echo '<div class="wrap"><h1>Otomatik sorular</h1>';
        if (isset($_GET['eklendi']) && (int) $_GET['eklendi']) echo '<div class="notice notice-success"><p>' . (int) $_GET['eklendi'] . ' soru eklendi. <a href="' . esc_url(OSC_Forum::url()) . '" target="_blank">Soru-Cevap ↗</a></p></div>';
        if (!empty($_GET['hata'])) echo '<div class="notice notice-error"><p>' . esc_html(rawurldecode(wp_unslash($_GET['hata']))) . '</p></div>';
        if (isset($_GET['ok'])) echo '<div class="notice notice-success"><p>Kaydedildi.</p></div>';
        echo '<p>Açıksa seçtiğiniz günlerde sabah 10 sularında sıradaki soru Soru-Cevap’a eklenir (ders ve sınıf etiketiyle); ziyaretçiler cevaplar. Sorular, seçtiğiniz site ekibi hesabının adıyla görünür. Ekip hesabı listede yoksa yönetici ya da editör rolüyle bir hesap açın (ör. görünen adı “Soruindir Ekibi”).</p>';
        echo '<form method="post" style="background:#fff;border:1px solid #c3c4c7;padding:4px 20px 12px;max-width:900px">'; wp_nonce_field('osc_sc_oto');
        echo '<table class="form-table"><tr><th>Otomatik soru</th><td><label><input type="checkbox" name="acik" value="1"' . checked($a['acik'], 1, false) . '> Açık</label></td></tr><tr><th>Haftada</th><td><select name="hafta">';
        foreach (self::GUN as $n => $g) echo '<option value="' . $n . '"' . selected($a['hafta'], $n, false) . '>' . $n . ' soru (' . $g . ')</option>';
        echo '</select></td></tr><tr><th>Site ekibi hesabı</th><td><select name="uye"><option value="0">— Seçin —</option>';
        foreach (self::hesaplar() as $u) echo '<option value="' . (int) $u->ID . '"' . selected($a['uye'], $u->ID, false) . '>' . esc_html($u->display_name . ' (' . $u->user_login . ')') . '</option>';
        echo '</select><p class="description">Otomatik sorularda soran kişi gösterilmez. Ekip cevapları ve çok arananlardan açılan sorular bu hesapla kaydedilir; görünen adı “Soruindir Ekibi” olan bir yönetici ya da editör hesabı önerilir.</p></td></tr><tr><th>Ekip cevabı</th><td><label><input type="checkbox" name="cevap" value="1"' . checked(!empty($a['cevap']), true, false) . '> Hazır sorularda sorunun altına site ekibinin kısa bir ilk cevabını da ekle</label><p class="description">Ziyaretçiler boş bir sayfa yerine başlangıç cevabını görür, kendi cevaplarını üstüne ekler.</p></td></tr></table><p><button class="button button-primary" name="osc_sc_oto" value="ayar">Kaydet</button> <button class="button" name="osc_sc_oto" value="simdi">Bir soruyu şimdi ekle</button> <button class="button" name="osc_sc_oto" value="alti">Başlangıç için 6 soru ekle</button></p></form>';
        echo '<h2>Sıradaki sorular (' . count($q) . ')</h2><table class="widefat striped" style="max-width:900px"><thead><tr><th style="width:36px">#</th><th>Soru</th><th>Ders / sınıf</th><th></th></tr></thead><tbody>';
        foreach (array_slice($q, 0, 80) as $n => $x) echo '<tr><td>' . ($n + 1) . '</td><td>' . esc_html($x[2]) . (!empty($x[4]) ? ' <span style="color:#2271b1">(sizin eklediğiniz)</span>' : '') . '</td><td>' . esc_html($x[0] . ($x[1] ? ' · ' . (int) $x[1] . '. sınıf' : '')) . '</td><td><form method="post" style="display:inline">' . wp_nonce_field('osc_sc_oto', '_wpnonce', true, false) . '<input type="hidden" name="n" value="' . $n . '"><button class="button button-small" name="osc_sc_oto" value="cikar">Sıradan çıkar</button></form></td></tr>';
        if (!$q) echo '<tr><td colspan="4">Sırada soru yok. Aşağıdan ekleyin.</td></tr>';
        echo '</tbody></table><h2>Sıraya soru ekle</h2><form method="post" style="background:#fff;border:1px solid #c3c4c7;padding:4px 20px 12px;max-width:900px">'; wp_nonce_field('osc_sc_oto');
        echo '<table class="form-table"><tr><th>Ders</th><td><select name="ders">'; foreach (OSC_Forum::$dersler as $d) echo '<option>' . esc_html($d) . '</option>'; echo '</select> <select name="sinif"><option value="0">Sınıf yok</option>'; for ($s = 1; $s <= 12; $s++) echo '<option value="' . $s . '">' . $s . '. sınıf</option>'; echo '</select></td></tr>';
        echo '<tr><th>Soru başlığı</th><td><input name="baslik" class="large-text" maxlength="150" placeholder="En az 12 karakter"></td></tr><tr><th>Açıklama</th><td><textarea name="aciklama" rows="4" class="large-text"></textarea></td></tr><tr><th>İlk cevap (isteğe bağlı)</th><td><textarea name="ilk_cevap" rows="4" class="large-text" placeholder="Site ekibinin kısa cevabı; boş bırakabilirsiniz"></textarea></td></tr></table><p><button class="button button-primary" name="osc_sc_oto" value="soru">Sıraya ekle</button></p></form>' . self::aranan_bolum() . '</div>';
    }
    /** hazır soruların ekip cevapları (başlığın md5'ine göre) */
    public static function cevaplar() {
        $l = array(
            '8. sınıf: Üslü ifadelerde negatif üs neden “ters çevirmek” anlamına geliyor?' => "Örüntüye bakalım: 2³ = 8, 2² = 4, 2¹ = 2, 2⁰ = 1. Üs bir azaldıkça sonuç her adımda 2’ye bölünüyor. Aynı kuralı devam ettirirsek 2⁻¹ = 1 ÷ 2 = 1/2, 2⁻² = 1/4, 2⁻³ = 1/8 olur.\nYani a⁻ⁿ = 1/aⁿ. Negatif üs “tersini al, üssü pozitif yap” demektir. Bu kural a ≠ 0 için geçerlidir.",
            '8. sınıf: Paragrafta ana düşünce ile konu arasındaki fark ne?' => "Konu, paragrafta “neden söz ediliyor?” sorusunun cevabıdır ve genellikle bir kelime ya da kelime grubudur (ör. “kitap okumak”).\nAna düşünce ise “yazar bu konu hakkında bize ne söylemek istiyor?” sorusunun cevabıdır ve bir yargı bildiren cümledir (ör. “Kitap okumak insanın hayal gücünü geliştirir.”).\nİpucu: Seçenek tek başına bir yargı bildirmiyorsa ana düşünce olamaz; çoğu zaman paragrafın ilk ya da son cümlesinde yer alır.",
            'Ders başında öğrencilerin dikkatini toplamak için ne yapıyorsunuz?' => "Bizim gözlemlediğimiz, işe yarayan birkaç kısa rutin:\n• Tahtada dersle ilgili tek bir merak uyandıran soru ya da görsel (“Sizce bu neden böyle?”)\n• 3 dakikalık “giriş bileti”: önceki dersten tek soru, cevap kâğıda\n• Her derste aynı başlangıç işareti (ör. sayarak sessizlik, ışık, kısa bir ritim)\nRutinin her gün aynı olması en önemli noktası. Siz neler yapıyorsunuz?",
            '8. sınıf: Katı basıncı ile sıvı basıncı neden farklı hesaplanıyor?' => "Katı cisim ağırlığını yalnızca temas ettiği yüzeye uygular; bu yüzden katı basıncı ağırlık ve yüzey alanına bağlıdır (basınç = ağırlık / yüzey alanı). Aynı tuğla dik konduğunda zemine daha fazla basınç uygular.\nSıvılar ise bulundukları kabın her noktasına basınç uygular. Bir noktadaki sıvı basıncı, o noktanın derinliğine ve sıvının yoğunluğuna bağlıdır; kabın şekline ya da sıvının toplam miktarına bağlı değildir. Barajların alt kısmının daha kalın yapılması bu yüzdendir.",
            '7. sınıf: Rasyonel sayıları sayı doğrusunda nasıl gösteririm?' => "Paydaya bak: payda, iki tam sayı arasını kaç eşit parçaya böleceğini söyler.\n• -3/4: 0 ile -1 arasını 4 eşit parçaya böl, 0’dan sola doğru 3 parça say.\n• 5/2: önce tam sayılı kesre çevir: 5/2 = 2 tam 1/2. 2 ile 3 arasını 2 eşit parçaya böl; tam ortadaki nokta 5/2’dir.\nİkisi aynı doğruda gösterilecekse ortak bir bölme (ör. paydaları 4’e eşitlemek, 5/2 = 10/4) işini kolaylaştırır.",
            '8. sınıf: “Present Perfect” ile “Simple Past” ne zaman kullanılır?' => "Simple Past, zamanı belli ve bitmiş bir geçmiş olayı anlatır: “I visited Istanbul last year.” Yanında genellikle yesterday, last week, in 2020, two days ago gibi zaman ifadeleri olur.\nPresent Perfect ise ne zaman olduğu önemli olmayan bir deneyimi ya da etkisi şimdiye uzanan bir durumu anlatır: “I have visited Istanbul.” (Hayatımda bir kez gittim.) Yanında ever, never, already, yet, just, since, for kullanılır.\nKısaca: zaman belirtiyorsan Simple Past, belirtmiyorsan ya da şimdiyle bağlantı varsa Present Perfect.",
            'Yazılı kâğıtlarını okurken puanlamada tutarlılığı nasıl sağlıyorsunuz?' => "Tutarlılığı artıran birkaç yöntem:\n• Kâğıt kâğıt değil, soru soru okumak (önce tüm kâğıtlarda 1. soru, sonra 2. soru…)\n• Her soru için önceden yazılmış cevap anahtarı ve kısmi puan ölçütleri\n• Öğrenci adlarını görmeden okumak ve kâğıtların sırasını her soruda değiştirmek\n• Okumanın sonunda ilk okunan birkaç kâğıdı yeniden kontrol etmek\nZümre olarak ortak puanlama ölçütü belirlemek de sınıflar arası farkı azaltır.",
            '8. sınıf: Amasya Genelgesi neden bu kadar önemli?' => "Amasya Genelgesi (22 Haziran 1919) Millî Mücadele’nin gerekçesini, amacını ve yöntemini ilk kez açıkça ortaya koyan belgedir.\n• Gerekçe: “Vatanın bütünlüğü, milletin bağımsızlığı tehlikededir.” ve İstanbul Hükûmetinin görevini yerine getiremediği belirtildi.\n• Amaç ve yöntem: “Milletin bağımsızlığını yine milletin azim ve kararı kurtaracaktır.” Bu ifade millî egemenlik anlayışının ilk adımı sayılır.\n• Ayrıca Sivas’ta bir kongre toplanması kararlaştırıldı.\nBu yüzden ihtilal niteliği taşıyan ilk belge olarak anlatılır.",
            '6. sınıf: EBOB ve EKOK problemlerini nasıl ayırt ederim?' => "Kendine şu soruyu sor: Büyük bir şeyi eşit parçalara mı bölüyorum, yoksa tekrar eden şeylerin buluşmasını mı bekliyorum?\n• EBOB: Bölme, eşit gruplara ayırma, “en büyük parça” ifadeleri. Örnek: 12 m ve 18 m’lik kumaşlar hiç artmadan en uzun eşit parçalara bölünecek → EBOB(12, 18) = 6 m.\n• EKOK: Tekrar eden olaylar, “ilk kez birlikte”, “en az kaç”. Örnek: Biri 12, diğeri 18 dakikada bir kalkan iki otobüs birlikte kalktıktan sonra en az 36 dakika sonra (EKOK) yine birlikte kalkar.\nSonuç verilen sayılardan küçükse çoğunlukla EBOB, büyükse EKOK’tur.",
            '8. sınıf: Fiilde çatı konusunu nasıl kolay anlarım?' => "Fiilin çatısını iki soruyla bulabilirsin:\n1. Nesneye göre: Fiile “neyi, kimi?” sorusu sorulabiliyor mu? Sorulabiliyorsa geçişli (kitabı okudu), sorulamıyorsa geçişsiz (çocuk uyudu).\n2. Özneye göre: İşi yapan belli mi? Belliyse etken (Ali kapıyı açtı), işi yapan belli değilse ve fiil genellikle -l / -n eki almışsa edilgen (Kapı açıldı) çatıdır.\nEdilgen cümlelerde özne gibi görünen öge “sözde özne”dir.",
            '9. sınıf: Hız ile sürat arasındaki fark nedir?' => "Sürat, alınan toplam yolun geçen süreye oranıdır; yönü yoktur (skaler).\nHız ise yer değiştirmenin geçen süreye oranıdır; yönü vardır (vektörel).\nPistte bir tur atıp başladığı noktaya dönen koşucunun yer değiştirmesi sıfırdır; bu yüzden ortalama hızı sıfırdır. Ortalama sürati ise pist uzunluğunun koşu süresine bölümüdür ve sıfırdan büyüktür.",
            'Ödev yapmayan öğrenciyle nasıl bir yol izliyorsunuz?' => "Bizim önerdiğimiz sıra:\n1. Önce öğrenciyle baş başa, suçlamadan konuşmak: Ödevi anlamıyor mu, zamanı mı yok, evde bir sorun mu var?\n2. Ödevi daha küçük, takip edilebilir parçalara bölmek ve kısa süreli bir hedef koymak\n3. Durum sürerse veliyle iş birliği; gerekiyorsa rehberlik servisine bilgi vermek\nÖdevin neden önemli olduğunu ve derste nasıl kullanıldığını göstermek de motivasyonu artırıyor.",
            '9. sınıf: Mutlak değerli denklemlerde neden iki durum inceleniyor?' => "|x − 3|, sayı doğrusunda x’in 3’e olan uzaklığıdır. |x − 3| = 5 demek, “3’e uzaklığı 5 birim olan sayıları bul” demektir.\n3’ün sağında 5 birim uzaklıkta 8, solunda 5 birim uzaklıkta −2 vardır. Bu iki nokta, x − 3 = 5 ve x − 3 = −5 denklemlerinin çözümleridir.\nUzaklık iki yöne de ölçülebildiği için iki durum inceleriz.",
            '7. sınıf: Mitoz ve mayoz bölünmeyi karıştırmamak için ipucu var mı?' => "Şu tabloyu akılda tutmak işe yarar:\n• Mitoz: vücut (vücut hücresi) hücrelerinde olur, 1 hücreden 2 hücre oluşur, kromozom sayısı değişmez, yeni hücreler ana hücrenin aynısıdır. Görevi büyüme, gelişme ve onarımdır.\n• Mayoz: üreme ana hücrelerinde olur, 1 hücreden 4 hücre oluşur, kromozom sayısı yarıya iner, hücreler birbirinden farklıdır. Görevi üreme hücresi (sperm, yumurta) oluşturmaktır.\nKısaca: Mitoz “aynısından iki”, mayoz “yarısıyla dört”.",
            '10. sınıf: Halk şiirinde koşma ile semai arasındaki farklar' => "• Koşma: 11’li hece ölçüsüyle (genellikle 6+5 ya da 4+4+3) yazılır, kendine özgü koşma ezgisiyle söylenir. Aşk, doğa, ayrılık, ölüm gibi konuları işler; güzelleme, koçaklama, ağıt ve taşlama türleri vardır.\n• Semai: 8’li hece ölçüsüyle (4+4) yazılır, semai ezgisiyle söylenir. Daha çok aşk ve doğa konularını işler.\nİkisi de dörtlüklerle kurulur ve kafiye düzenleri benzerdir; en belirgin fark hece ölçüsü ve ezgidir.",
            '6. sınıf: İlk Türk devletlerinde kurultayın görevi neydi?' => "Kurultay (toy), ilk Türk devletlerinde devlet işlerinin görüşüldüğü meclistir. Hükümdarın başkanlığında toplanır; hatun, boy beyleri ve devletin ileri gelenleri katılırdı.\nSavaş ve barış, ekonomik konular ve devletin önemli sorunları burada görüşülürdü. Son kararı hükümdar verse de kurultay bir danışma meclisi olarak önemliydi. Günümüzdeki meclislere benzetilebilir.",
            '5. sınıf: Paydaları farklı kesirleri nasıl karşılaştırırım?' => "Birkaç yol var:\n1. Paydaları eşitle: 2/3 = 10/15, 3/5 = 9/15. Paydalar eşitken payı büyük olan büyüktür, yani 2/3 > 3/5.\n2. Paylar eşitse: Payı aynı olan kesirlerde paydası küçük olan büyüktür (1/3 > 1/5).\n3. Bütüne göre düşün: 2/3 bütünün tamamlanmasına 1/3 uzakta, 3/5 ise 2/5 uzakta; 1/3 < 2/5 olduğu için 2/3 bütüne daha yakın ve daha büyük.\nModelle (şerit ya da daire) çizmek de çok yardımcı olur.",
            '10. sınıf: Mol kavramını günlük hayattan bir örnekle anlatabilir misiniz?' => "“Bir düzine” nasıl 12 tane demekse, “bir mol” de 6,02 × 10²³ tane tanecik demektir (Avogadro sayısı). Atomlar çok küçük olduğu için çok büyük bir “paket” sayısı kullanırız.\nBir molün kütlesi maddeye göre değişir: 1 mol karbon atomu 12 g, 1 mol su (H₂O) 18 g’dır. Tıpkı bir düzine yumurtanın bir düzine karpuzdan hafif olması gibi.\nFormüller: mol sayısı = kütle / mol kütlesi = tanecik sayısı / Avogadro sayısı.",
            'Akıllı tahtayı derste en verimli nasıl kullanıyorsunuz?' => "Tahtayı “öğrencinin kullandığı” bir araç hâline getirmek fark yaratıyor:\n• Öğrenciyi tahtaya kaldırıp sürükle-bırak, eşleştirme ve sıralama etkinlikleri yaptırmak\n• Fen ve matematikte etkileşimli simülasyonlar (ör. PhET) ile “değiştir ve gözle” çalışmaları\n• Ders sonunda 3–5 soruluk hızlı bir sınıf yarışması\n• EBA’daki etkileşimli içerikler\nSizin işe yarar bulduğunuz uygulamalar hangileri?",
            '6. sınıf: Kişileştirme ile benzetmeyi nasıl ayırırım?' => "Kişileştirmede insan dışındaki bir varlığa insana ait bir özellik ya da davranış verilir: “Rüzgâr bahçede şarkı söylüyordu.” Şarkı söylemek insana özgü bir davranış olduğu için bu cümlede kişileştirme vardır.\nBenzetmede ise bir varlık, ortak bir özelliği bakımından başka bir varlığa benzetilir ve çoğu zaman “gibi, kadar, sanki” gibi kelimeler kullanılır: “Rüzgâr bir ıslık gibi esiyordu.”\nİpucu: Benzetme edatı yoksa ve varlık insan gibi davranıyorsa kişileştirmedir.",
            '9. sınıf: Haritalarda ölçek büyüdükçe neden ayrıntı artar?' => "Ölçek, gerçek uzunlukların haritada kaç kat küçültüldüğünü gösterir. Paydası küçük olan ölçek büyük ölçektir.\n• 1/25.000: gerçek uzunluklar 25 bin kat küçültülmüştür, az küçültme yapıldığı için ayrıntı fazladır ama gösterilen alan küçüktür.\n• 1/1.000.000: 1 milyon kat küçültülmüştür, geniş bir alan gösterilir ama ayrıntı azdır.\nKısaca: ölçek büyüdükçe küçültme oranı azalır, ayrıntı artar.",
            '6. sınıf: Katılar neden akmaz? Tanecikli yapı ile açıklama' => "Katılarda tanecikler birbirine çok yakındır ve aralarındaki çekim kuvveti büyüktür. Tanecikler yerlerinden ayrılmadan yalnızca titreşir; bu yüzden katıların belirli bir şekli ve hacmi vardır, akmazlar.\nSıvılarda tanecikler yine birbirine yakındır ama birbirinin üzerinden kayabilir; sıvılar akar ve konuldukları kabın şeklini alır.\nGazlarda tanecikler birbirinden çok uzaktır ve her yöne serbestçe hareket eder.",
            '10. sınıf: Osmanlı’da tımar sisteminin devlete faydaları nelerdi?' => "• Askerî: Hazineden para harcamadan çok sayıda atlı asker (tımarlı sipahi) yetiştirildi.\n• Ekonomik: Toprakların boş kalmaması ve üretimin sürekliliği sağlandı; vergiler yerinde toplandı.\n• Yönetim: Taşrada güvenlik ve düzen korundu, merkezî otorite taşrada güçlendi.\n• Sosyal: Köylü toprağa bağlanarak göçler ve toprakların el değiştirmesi kontrol altında tutuldu.",
            '5. sınıf: İngilizcede saatler nasıl söylenir?' => "• Tam saat: 7:00 → It’s seven o’clock.\n• Saati 15 geçe: 7:15 → It’s quarter past seven.\n• Saat buçuk: 7:30 → It’s half past seven.\n• 15 kala: 7:45 → It’s quarter to eight.\nİlk yarım saatte “past” (geçiyor) ve o saatin adı, ikinci yarım saatte “to” (kala) ve bir sonraki saatin adı kullanılır.",
            '11. sınıf: Sinir hücresinde impuls iletimi nasıl gerçekleşir?' => "1. Dinlenme hâli: Hücre dışında Na⁺, içinde K⁺ daha fazladır; zarın içi dışına göre negatiftir. Bu farkı Na⁺-K⁺ pompası korur.\n2. Depolarizasyon: Eşik değerini aşan bir uyarıyla Na⁺ kanalları açılır, Na⁺ iyonları hücre içine girer ve zarın içi pozitif olur.\n3. Repolarizasyon: Na⁺ kanalları kapanır, K⁺ kanalları açılır ve K⁺ dışarı çıkar; zarın içi yeniden negatif olur.\n4. Na⁺-K⁺ pompası iyonları eski dağılımına getirir.\nBu değişim bir sonraki zar bölgesini uyararak impulsun akson boyunca ilerlemesini sağlar.",
            '11. sınıf: Birim çemberi ezberlemeden nasıl kullanırım?' => "Hipotenüsü 1 olan iki özel üçgeni düşün:\n• 30°-60°-90° üçgeninde 30°’nin karşısı 1/2, 60°’nin karşısı √3/2’dir. Bu yüzden sin 30° = 1/2, cos 30° = √3/2, sin 60° = √3/2, cos 60° = 1/2.\n• 45°-45°-90° üçgeninde iki dik kenar eşittir ve √2/2’dir: sin 45° = cos 45° = √2/2.\nKısa yol: 30°, 45°, 60° için sinüs değerleri sırayla √1/2, √2/2, √3/2’dir; kosinüs aynı değerlerin ters sırasıdır.",
            '7. sınıf: Zekât ile sadaka arasındaki fark nedir?' => "• Zekât: İslam’ın farz ibadetlerinden biridir. Temel ihtiyaçları dışında belirli bir zenginlik ölçüsüne (nisap) sahip olan ve bu malın üzerinden bir yıl geçen kişi, malının belirli bir oranını (genellikle kırkta birini) verir. Kimlere verileceği Kur’an’da belirtilmiştir (Tevbe suresi, 60. ayet).\n• Sadaka: Gönüllü yapılan her türlü iyiliktir. Miktarı, zamanı ve kimin vereceği sınırlı değildir; güler yüz ve yardım etmek de sadaka sayılır.",
            '3. sınıf: Çocukların evde yapabileceği basit tasarruf etkinlikleri' => "Velilerle paylaşılabilecek birkaç öneri:\n• Bir hafta boyunca “ışık bekçisi”: Boş odada açık kalan ışıkları kapatıp tabloya işaretlemek\n• Diş fırçalarken musluğu kapatmak ve bardak kullanmak; bir bardakla kaç bardak su kurtardığını hesaplamak\n• Atık kâğıtlardan not defteri, kartondan kalemlik yapmak\n• Faturaları aileyle birlikte inceleyip bir sonraki ayki hedefi belirlemek\nHaftanın sonunda sınıfta kısa bir “tasarruf raporu” paylaşmak motivasyonu artırır.",
            '11. sınıf: Akılcılık ile deneycilik arasındaki temel fark nedir?' => "• Akılcılık (rasyonalizm, ör. Descartes): Bilginin temel kaynağı akıldır. Kesin ve genel geçer bilgiye akıl yürütmeyle ulaşılır; bazı bilgiler (idealar) doğuştandır.\n• Deneycilik (empirizm, ör. Locke): Zihin doğuşta boş bir levha (tabula rasa) gibidir. Bütün bilgiler deneyimle, yani duyumlar ve bunlar üzerine düşünmeyle (iç gözlem) kazanılır.\nKısaca: Akılcılara göre bilgi akıldan, deneycilere göre deneyimden gelir.",
            'Sınav haftasında verimli çalışmak için günlük plan nasıl yapılır?' => "Bir öneri:\n1. Sınav tarihlerini takvime yaz ve her derse “en yakın sınav önce” sırasıyla gün ayır.\n2. Günü 40–50 dakikalık bloklara böl, her bloktan sonra 10 dakika mola ver.\n3. Her blokta önce kısa tekrar, sonra soru çöz; yanlışları ayrı bir yere not et.\n4. Sınavdan önceki akşam yeni konu çalışma; notlarına ve yanlışlarına göz at, erken uyu.\nZor dersleri en dinç olduğun saatlere koymak da fark yaratır.",
        );
        $o = array(); foreach ($l as $b => $c) $o[md5($b)] = $c; return $o;
    }
    /** sitede en çok aranan ve henüz soruya dönüştürülmemiş konular */
    public static function aranan_bolum() {
        $l = get_option('osc_arama_log', array()); if (!is_array($l)) $l = array(); $is = (array) get_option('osc_arama_islenen', array());
        $l = array_filter($l, function ($x, $t) use ($is) { return !in_array($t, $is, true) && $x[0] >= 2; }, ARRAY_FILTER_USE_BOTH);
        uasort($l, function ($a, $b) { return ($b[0] * 10 - min(9, $b[1])) - ($a[0] * 10 - min(9, $a[1])); }); $l = array_slice($l, 0, 25, true);
        $h = '<h2 id="aranan" style="margin-top:34px">🔎 Sitede çok arananlar</h2><p>Ziyaretçilerin sitenin arama kutusuna yazdıkları (en az 2 kez aranan) konular. Sonucu az olanlar önce gelir. Bir konuyu soruya dönüştürdüğünüzde Soru-Cevap’ta <b>🔎 Çok aranan</b> etiketiyle görünür.</p>';
        if (!$l) return $h . '<p><i>Henüz yeterli arama kaydı yok. Ziyaretçiler arama yaptıkça burada listelenecek.</i></p>';
        $dopt = implode('', array_map(function ($d) { return '<option>' . esc_html($d) . '</option>'; }, OSC_Forum::$dersler)); $sopt = '<option value="0">Sınıf yok</option>'; for ($i = 1; $i <= 12; $i++) $sopt .= '<option value="' . $i . '">' . $i . '. sınıf</option>';
        $h .= '<table class="widefat striped" style="max-width:1100px"><thead><tr><th style="width:170px">Aranan</th><th style="width:70px">Arama</th><th style="width:70px">Sonuç</th><th>Soruya dönüştür</th></tr></thead><tbody>';
        foreach ($l as $t => $x) {
            $f = '<form method="post" style="display:grid;gap:6px">' . wp_nonce_field('osc_sc_oto', '_wpnonce', true, false) . '<input type="hidden" name="terim" value="' . esc_attr($t) . '"><input name="baslik" class="large-text" value="' . esc_attr(mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1)) . '" placeholder="Soru başlığı (en az 12 karakter)"><div><select name="ders">' . $dopt . '</select> <select name="sinif">' . $sopt . '</select></div><textarea name="aciklama" rows="2" class="large-text" placeholder="Açıklama (isteğe bağlı)"></textarea><textarea name="ilk_cevap" rows="2" class="large-text" placeholder="Site ekibinin ilk cevabı (isteğe bağlı)"></textarea><div><button class="button button-primary" name="osc_sc_oto" value="aranan_ekle">Soruya dönüştür</button> <button class="button" name="osc_sc_oto" value="aranan_yoksay">Yoksay</button></div></form>';
            $h .= '<tr><td><b>' . esc_html($t) . '</b></td><td>' . (int) $x[0] . '</td><td>' . (int) $x[1] . '</td><td>' . $f . '</td></tr>';
        }
        return $h . '</tbody></table>';
    }
    public static function havuz() {
        return array(
            array('Matematik', 8, '8. sınıf: Üslü ifadelerde negatif üs neden “ters çevirmek” anlamına geliyor?', "2⁻³ = 1/8 olduğunu ezberledim ama nedenini anlamadım. 2³, 2², 2¹, 2⁰ diye giderken her adımda ne oluyor? Örüntüyle açıklayabilecek var mı?"),
            array('Türkçe', 8, '8. sınıf: Paragrafta ana düşünce ile konu arasındaki fark ne?', "LGS denemelerinde ana düşünce sorularında sürekli konuyu işaretliyorum. İkisini ayırt etmek için kendime hangi soruyu sormalıyım?"),
            array('Öğretmenler odası', 0, 'Ders başında öğrencilerin dikkatini toplamak için ne yapıyorsunuz?', "Teneffüsten sonra sınıfın derse odaklanması bazen 10 dakikayı buluyor. İlk 3–5 dakikada uyguladığınız kısa etkinlikler, sorular ya da rutinler neler?"),
            array('Fen Bilimleri', 8, '8. sınıf: Katı basıncı ile sıvı basıncı neden farklı hesaplanıyor?', "Katı basıncında yüzey alanı önemli ama sıvı basıncında kabın şekli önemli değil deniyor. Bunun sebebi nedir? Günlük hayattan örnekle anlatır mısınız?"),
            array('Matematik', 7, '7. sınıf: Rasyonel sayıları sayı doğrusunda nasıl gösteririm?', "-3/4 ve 5/2 sayılarını sayı doğrusunda göstermem gerekiyor. Birim aralığı kaç parçaya böleceğime nasıl karar veriyorum? Adım adım anlatabilir misiniz?"),
            array('İngilizce', 8, '8. sınıf: “Present Perfect” ile “Simple Past” ne zaman kullanılır?', "“I have visited Istanbul.” ile “I visited Istanbul last year.” arasındaki fark ne? Hangi zaman ifadeleri hangisiyle kullanılır?"),
            array('Öğretmenler odası', 0, 'Yazılı kâğıtlarını okurken puanlamada tutarlılığı nasıl sağlıyorsunuz?', "Açık uçlu sorularda ilk okuduğum kâğıtla son okuduğum kâğıt arasında puanlama farkı olabiliyor. Cevap anahtarı, puanlama ölçütü ya da soru soru okuma gibi yöntemler kullanıyor musunuz?"),
            array('T.C. İnkılap Tarihi', 8, '8. sınıf: Amasya Genelgesi neden bu kadar önemli?', "Amasya Genelgesi’nde hangi kararlar alındı ve neden Millî Mücadele’nin gerekçesini ve yöntemini belirleyen belge olarak anlatılıyor?"),
            array('Matematik', 6, '6. sınıf: EBOB ve EKOK problemlerini nasıl ayırt ederim?', "Problemlerde ne zaman EBOB, ne zaman EKOK kullanacağımı karıştırıyorum. Sorunun içindeki hangi ipuçları hangisini gösterir? Örnek bir problemle açıklarsanız çok sevinirim."),
            array('Türkçe', 8, '8. sınıf: Fiilde çatı konusunu nasıl kolay anlarım?', "Etken, edilgen, dönüşlü, işteş… Fiilin çatısını bulurken hangi sırayla düşünmeliyim? Basit örneklerle açıklayabilir misiniz?"),
            array('Fizik', 9, '9. sınıf: Hız ile sürat arasındaki fark nedir?', "Günlük hayatta ikisini aynı anlamda kullanıyoruz ama fizikte farklıymış. Bir koşucu pistte bir tur atıp başladığı yere dönünce hızı ve sürati ne olur?"),
            array('Öğretmenler odası', 0, 'Ödev yapmayan öğrenciyle nasıl bir yol izliyorsunuz?', "Sürekli ödev yapmayan bir öğrenci için önce kendisiyle mi, veliyle mi görüşüyorsunuz? Not düşürme dışında işe yarayan yöntemleriniz neler?"),
            array('Matematik', 9, '9. sınıf: Mutlak değerli denklemlerde neden iki durum inceleniyor?', "|x − 3| = 5 denkleminde x − 3 = 5 ve x − 3 = −5 diye iki ayrı durum yazıyoruz. Bunun mantığını sayı doğrusunda uzaklık olarak anlatabilir misiniz?"),
            array('Fen Bilimleri', 7, '7. sınıf: Mitoz ve mayoz bölünmeyi karıştırmamak için ipucu var mı?', "Mitoz ve mayozun farklarını ezberliyorum ama sınavda karıştırıyorum. Hangi hücrelerde olduğu ve sonucunda kaç hücre oluştuğu açısından kolay bir hatırlama yolu var mı?"),
            array('Türk Dili ve Edebiyatı', 10, '10. sınıf: Halk şiirinde koşma ile semai arasındaki farklar', "Koşma ve semai ikisi de halk şiiri nazım şekli. Ölçü, konu ve ezgi bakımından aralarındaki farkları kısaca özetleyebilir misiniz?"),
            array('Sosyal Bilgiler', 6, '6. sınıf: İlk Türk devletlerinde kurultayın görevi neydi?', "Kurultay hangi konularda karar verirdi, kimler katılırdı? Günümüzdeki hangi kuruma benzetilebilir?"),
            array('Matematik', 5, '5. sınıf: Paydaları farklı kesirleri nasıl karşılaştırırım?', "2/3 mü büyük 3/5 mi? Paydalar farklı olunca hangisinin büyük olduğunu nasıl bulurum? Birden fazla yol varsa hepsini öğrenmek isterim."),
            array('Kimya', 10, '10. sınıf: Mol kavramını günlük hayattan bir örnekle anlatabilir misiniz?', "Mol sayısı, kütle ve tanecik sayısı arasındaki ilişkiyi kurmakta zorlanıyorum. “Düzine” gibi bir benzetmeyle mol nasıl düşünülebilir?"),
            array('Öğretmenler odası', 0, 'Akıllı tahtayı derste en verimli nasıl kullanıyorsunuz?', "Akıllı tahtayı çoğunlukla kitap ve video göstermek için kullanıyoruz. Etkileşimli kullanım için önerebileceğiniz uygulama, site ya da etkinlik var mı?"),
            array('Türkçe', 6, '6. sınıf: Kişileştirme ile benzetmeyi nasıl ayırırım?', "“Rüzgâr bahçede şarkı söylüyordu.” cümlesi kişileştirme mi, benzetme mi? Bu iki söz sanatını karıştırmamak için ipucu var mı?"),
            array('Coğrafya', 9, '9. sınıf: Haritalarda ölçek büyüdükçe neden ayrıntı artar?', "Büyük ölçekli ve küçük ölçekli harita kavramlarını karıştırıyorum. 1/25.000 ile 1/1.000.000 ölçekli haritaları karşılaştırarak anlatır mısınız?"),
            array('Fen Bilimleri', 6, '6. sınıf: Katılar neden akmaz? Tanecikli yapı ile açıklama', "Katı, sıvı ve gaz hâllerinde tanecikler arasındaki boşluk ve hareket nasıl değişiyor? Katıların neden belirli bir şekli olduğunu taneciklerle açıklayabilir misiniz?"),
            array('Tarih', 10, '10. sınıf: Osmanlı’da tımar sisteminin devlete faydaları nelerdi?', "Tımar sistemi askerî, ekonomik ve yönetim açısından devlete ne kazandırıyordu? Kısaca maddeler hâlinde açıklayabilir misiniz?"),
            array('İngilizce', 5, '5. sınıf: İngilizcede saatler nasıl söylenir?', "“Quarter past”, “half past”, “quarter to” ifadelerini karıştırıyorum. 7:15, 7:30 ve 7:45 nasıl söylenir, kolay bir yolu var mı?"),
            array('Biyoloji', 11, '11. sınıf: Sinir hücresinde impuls iletimi nasıl gerçekleşir?', "Dinlenme potansiyeli, depolarizasyon ve repolarizasyon aşamalarında sodyum ve potasyum iyonları nasıl hareket ediyor? Sırasıyla anlatabilecek var mı?"),
            array('Matematik', 11, '11. sınıf: Birim çemberi ezberlemeden nasıl kullanırım?', "Sinüs ve kosinüs değerlerini birim çemberden okumayı anlamaya çalışıyorum. 30°, 45° ve 60° için değerleri ezberlemeden nasıl bulabilirim?"),
            array('Din Kültürü', 7, '7. sınıf: Zekât ile sadaka arasındaki fark nedir?', "Zekât ile sadaka aynı şey mi? Kimlere ve ne zaman verilir? Ders kitabındaki bilgileri kısaca özetleyebilir misiniz?"),
            array('Hayat Bilgisi', 3, '3. sınıf: Çocukların evde yapabileceği basit tasarruf etkinlikleri', "Hayat Bilgisi dersinde su ve elektrik tasarrufu işliyoruz. Velilerle paylaşabileceğim, çocukların evde yapabileceği basit etkinlik önerileriniz var mı?"),
            array('Felsefe', 11, '11. sınıf: Akılcılık ile deneycilik arasındaki temel fark nedir?', "Descartes ve Locke’un bilginin kaynağı hakkındaki görüşleri nasıl ayrılıyor? Kısa ve anlaşılır bir karşılaştırma yapabilir misiniz?"),
            array('Diğer', 0, 'Sınav haftasında verimli çalışmak için günlük plan nasıl yapılır?', "Aynı hafta içinde birden fazla yazılım var. Hangi derse ne kadar zaman ayıracağımı ve tekrar sırasını nasıl planlamalıyım?"),
        );
    }
}
if (class_exists('OSC_Forum')) OSC_Sc_Oto::kur();
}

/* =====================================================================
 * Soru-Cevap: yapay zekâ cevapları (ücretsiz kotalarla, sırayla)
 *  - Ücretsiz Gemini anahtarı + OpenAI uyumlu ücretsiz sağlayıcılar (Groq, OpenRouter, Cerebras, Mistral…)
 *  - Kotası dolan sağlayıcı bekletilir, sıradaki denenir; kota yenilenince yeniden kullanılır
 *  - Cevap ikinci bir denetimden geçer; uygun değilse yayımlanmaz
 *  - Cevaplar “🤖 Yapay zekâ cevabı” etiketiyle görünür
 * ===================================================================== */
if (!class_exists('OSC_Sc_YZ')) {
class OSC_Sc_YZ {
    const HAZIR = array(
        'github' => array('ChatGPT (GitHub Models, ücretsiz)', 'https://models.github.ai/inference/chat/completions', 'openai/gpt-4.1-mini', 'https://github.com/settings/personal-access-tokens/new'),
        'groq' => array('Groq (ücretsiz plan)', 'https://api.groq.com/openai/v1/chat/completions', 'otomatik', 'https://console.groq.com/keys'),
        'openrouter' => array('OpenRouter (yalnızca ücretsiz modeller)', 'https://openrouter.ai/api/v1/chat/completions', 'openrouter/free', 'https://openrouter.ai/keys'),
        'cerebras' => array('Cerebras (ücretsiz plan)', 'https://api.cerebras.ai/v1/chat/completions', 'otomatik', 'https://cloud.cerebras.ai'),
        'mistral' => array('Mistral (Experiment planı)', 'https://api.mistral.ai/v1/chat/completions', 'mistral-small-latest', 'https://console.mistral.ai/api-keys'),
    );
    public static function kur() {
        add_action('admin_menu', function () { add_submenu_page('edit.php?post_type=osc_soru', 'Yapay zekâ cevapları', 'Yapay zekâ cevapları', 'manage_options', 'osc-sc-yz', array('OSC_Sc_YZ', 'sayfa')); }, 31);
        add_action('admin_init', array(__CLASS__, 'islem'));
        add_action('osc_sc_yz_calis', array(__CLASS__, 'calis'));
        add_action('osc_sc_yz_calis', array(__CLASS__, 'cozum_sec'), 5);
        add_action('init', function () { if (!wp_next_scheduled('osc_sc_yz_calis')) wp_schedule_event(time() + 300, 'hourly', 'osc_sc_yz_calis'); }, 40);
        // yeni yayımlanan soru: bekleme süresi sonunda bir kez dene
        add_action('transition_post_status', function ($y, $e, $p) { if ($p->post_type === 'osc_soru' && $y === 'publish' && $e !== 'publish' && OSC_Sc_YZ::ayar()['acik']) wp_schedule_single_event(time() + 60 * max(1, (int) OSC_Sc_YZ::ayar()['bekle']) + 30, 'osc_sc_yz_calis'); }, 20, 3);
    }
    public static function ayar() { $a = self::ayar_ham(); foreach ((array) $a['saglayici'] as $i => $s) { if (in_array($s['model'] ?? '', array('llama-3.3-70b-versatile', 'llama-3.1-8b-instant', 'llama-3.3-70b'), true)) $a['saglayici'][$i]['model'] = 'otomatik'; if (strpos($s['url'] ?? '', 'openrouter.ai') !== false && substr($s['model'] ?? '', -5) === ':free') $a['saglayici'][$i]['model'] = 'openrouter/free'; } return $a; }
    private static function ayar_ham() { return wp_parse_args((array) get_option('osc_sc_yz', array()), array('acik' => 0, 'gunluk' => 40, 'bekle' => 10, 'denetim' => 1, 'ekip_atla' => 1, 'saglayici' => array(), 'ts_site' => '', 'ts_gizli' => '', 'misafir_cevap' => 1, 'misafir_soru' => 1)); }
    /** kullanılabilir sağlayıcılar: [anahtar, ad, tür] (ücretsiz Gemini önce) */
    public static function liste($hepsi = false) {
        $a = self::ayar(); $l = array();
        if (trim((string) get_option('osc_gemini_ucretsiz_key')) && class_exists('OSC_YZ_API')) $l[] = array('gemini', 'Gemini (ücretsiz anahtar)', 'gemini');
        foreach ((array) $a['saglayici'] as $i => $s) if (!empty($s['acik']) && !empty($s['anahtar']) && !empty($s['url']) && !empty($s['model'])) $l[] = array('s' . $i, $s['ad'] ?: 'Sağlayıcı ' . ($i + 1), 'oa', $s);
        if ($hepsi) return $l;
        return array_values(array_filter($l, function ($x) { return !OSC_Sc_YZ::bekliyor($x[0]); }));
    }
    public static function bekliyor($k) { if ($k === 'gemini' && get_transient('osc_yz_ucretsiz_doldu')) return true; $t = (int) get_option('osc_sc_yz_bekle_' . $k); return $t > time(); }
    private static function beklet($k, $sn, $neden) { update_option('osc_sc_yz_bekle_' . $k, time() + max(60, (int) $sn), false); update_option('osc_sc_yz_hata_' . $k, wp_date('d.m H:i') . ' · ' . mb_substr($neden, 0, 180), false); }
    /** kota sıfırlanma süresini yanıttan tahmin et */
    private static function sure($r, $govde) {
        $ra = wp_remote_retrieve_header($r, 'retry-after'); if ($ra !== '' && is_numeric($ra)) return (int) $ra + 5;
        foreach (array('x-ratelimit-reset-requests', 'x-ratelimit-reset-tokens', 'x-ratelimit-reset') as $h) { $v = (string) wp_remote_retrieve_header($r, $h); if ($v === '') continue;
            if (is_numeric($v)) return $v > 1e12 ? (int) ($v / 1000) - time() + 5 : ($v > 1e9 ? (int) $v - time() + 5 : (int) $v + 5);
            if (preg_match('/(?:(\d+)h)?(?:(\d+)m(?!s))?(?:([\d.]+)s)?/', $v, $m)) { $s = (int) @$m[1] * 3600 + (int) @$m[2] * 60 + (int) ceil((float) @$m[3]); if ($s > 0) return $s + 5; } }
        if (preg_match('/per\s*day|daily|PerDay|günlük/i', $govde)) { $t = new DateTime('tomorrow 00:10', new DateTimeZone('UTC')); return $t->getTimestamp() - time(); }
        return HOUR_IN_SECONDS;
    }
    /** “otomatik” ya da artık kullanılamayan model: sağlayıcının güncel listesinden ücretsiz/uygun bir model seç */
    private static function model_bul($c, $haric = '') {
        $u = strtolower($c['url']);
        if (strpos($u, 'openrouter.ai') !== false) {
            if ($haric !== 'openrouter/free' && !get_transient('osc_sc_yz_or_yok')) return 'openrouter/free';
            set_transient('osc_sc_yz_or_yok', 1, DAY_IN_SECONDS);
            $r = wp_remote_get('https://openrouter.ai/api/v1/models', array('timeout' => 20)); $j = is_wp_error($r) ? null : json_decode(wp_remote_retrieve_body($r), true); $ids = array();
            foreach ((array) (isset($j['data']) ? $j['data'] : array()) as $x) { $i = (string) ($x['id'] ?? ''); if ($i === '' || $i === $haric || substr($i, -5) !== ':free' || preg_match('/coder|code|guard|safety|vl|omni|lfm|lightning|stealth/i', $i)) continue; $ids[] = $i; }
            foreach (array('gemma-4-31b', 'nemotron-3-ultra', 'gpt-oss-120b', 'qwen3', 'gemma', 'llama') as $t) foreach ($ids as $i) if (stripos($i, $t) !== false) return $i;
            return $ids ? $ids[0] : '';
        }
        if (strpos($u, 'models.github.ai') !== false) { foreach (array('openai/gpt-4.1-mini', 'openai/gpt-4o-mini', 'openai/gpt-4.1-nano') as $m) if ($m !== $haric) return $m; return ''; }
        $r = wp_remote_get(preg_replace('#/chat/completions/?$#', '/models', $c['url']), array('timeout' => 20, 'headers' => array('Authorization' => 'Bearer ' . $c['anahtar'])));
        $j = is_wp_error($r) ? null : json_decode(wp_remote_retrieve_body($r), true); $ids = array();
        foreach ((array) (isset($j['data']) ? $j['data'] : array()) as $x) if (!empty($x['id']) && (!isset($x['active']) || $x['active'])) $ids[] = (string) $x['id'];
        $ids = array_values(array_filter($ids, function ($i) use ($haric) { return $i !== $haric && !preg_match('/whisper|tts|guard|embed|audio|vision|image|ocr|moderation|playai|orpheus|safeguard|compound|coder|codestral|devstral/i', $i); }));
        if (!$ids) return '';
        foreach (array('gpt-oss-120b', 'mistral-medium', 'mistral-small', 'llama-4-maverick', 'qwen-3-235b', 'qwen3', 'llama-3.3-70b', 'gpt-oss-20b', 'gemma', 'llama') as $t) foreach ($ids as $i) if (stripos($i, $t) !== false) return $i;
        return $ids[0];
    }
    private static function model_kaydet($k, $m) { $a = self::ayar(); $i = (int) substr($k, 1); if (isset($a['saglayici'][$i])) { $a['saglayici'][$i]['model'] = $m; update_option('osc_sc_yz', $a, false); } }
    /** tek sağlayıcıya istem gönder: metin ya da WP_Error */
    private static function sor($s, $istem, $max = 900, $tekrar = true) {
        if ($s[2] === 'gemini') { $t = OSC_YZ_API::tek('gemini_ucretsiz', $istem, $max, 40); if (is_wp_error($t) && preg_match('/quota|limit|429|exhaust/i', $t->get_error_message())) self::beklet('gemini', HOUR_IN_SECONDS, $t->get_error_message()); return $t; }
        $c = $s[3];
        if ($c['model'] === '' || strtolower($c['model']) === 'otomatik') { $m = self::model_bul($c); if (!$m) { self::beklet($s[0], 6 * HOUR_IN_SECONDS, 'Kullanılabilir model bulunamadı (anahtarı kontrol edin).'); return new WP_Error('yzmodel', 'Model bulunamadı'); } $c['model'] = $m; self::model_kaydet($s[0], $m); $s[3] = $c; }
        $g = array('model' => $c['model'], 'temperature' => 0.2, 'max_tokens' => max(1500, $max * 2), 'messages' => array(array('role' => 'user', 'content' => $istem)));
        if (stripos($c['model'], 'gpt-oss') !== false) $g['reasoning_effort'] = 'low';
        $r = wp_remote_post($c['url'], array('timeout' => 60, 'headers' => array('Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $c['anahtar'], 'HTTP-Referer' => home_url('/'), 'X-Title' => get_bloginfo('name')), 'body' => wp_json_encode($g)));
        if (is_wp_error($r)) { self::beklet($s[0], 600, $r->get_error_message()); return $r; }
        $kod = (int) wp_remote_retrieve_response_code($r); $govde = wp_remote_retrieve_body($r); $j = json_decode($govde, true);
        if ($kod === 200 && isset($j['choices'][0]['message']['content']) && trim((string) $j['choices'][0]['message']['content']) !== '') { delete_option('osc_sc_yz_hata_' . $s[0]); return (string) $j['choices'][0]['message']['content']; }
        if ($kod === 200) return new WP_Error('yzbos', 'Boş cevap döndü.');
        $m = isset($j['error']['message']) ? $j['error']['message'] : (isset($j['message']) ? $j['message'] : 'HTTP ' . $kod);
        // model kaldırılmış / ücretli olmuş: güncel listeden yenisini seç ve bir kez daha dene
        if ($tekrar && in_array($kod, array(400, 402, 403, 404), true) && preg_match('/model|not\s*found|does not exist|unavailable|not available|free|access/i', $m)) {
            $yeni = self::model_bul($c, $c['model']);
            if ($yeni && $yeni !== $c['model']) { self::model_kaydet($s[0], $yeni); $s[3]['model'] = $yeni; return self::sor($s, $istem, $max, false); }
        }
        if ($kod === 429 || preg_match('/quota|rate.?limit/i', $m)) self::beklet($s[0], self::sure($r, $govde), $m);
        elseif ($kod === 402) self::beklet($s[0], 24 * HOUR_IN_SECONDS, 'Ücretli plan gerekiyor (402). Mistral için konsoldan ücretsiz “Experiment” planını etkinleştirin: ' . $m);
        elseif ($kod === 401 || $kod === 403) self::beklet($s[0], 12 * HOUR_IN_SECONDS, 'Anahtar geçersiz ya da izin yok: ' . $m);
        elseif ($kod === 404 || $kod === 400) self::beklet($s[0], 6 * HOUR_IN_SECONDS, 'Model ya da istek hatalı: ' . $m);
        else self::beklet($s[0], 900, $m);
        return new WP_Error('yz' . $kod, $m);
    }
    private static function json($t) { if (!is_string($t)) return null; $t = trim(preg_replace('/^```(?:json)?|```$/m', '', trim($t))); $d = json_decode($t, true); if (!is_array($d) && preg_match('/\{.*\}/s', $t, $m)) $d = json_decode($m[0], true); return is_array($d) ? $d : null; }
    /** sağlayıcıları sırayla dener; [veri, sağlayıcı anahtarı] */
    /** başka modüller için: ücretsiz sağlayıcılarla JSON iste (null: sağlayıcı yok/kota dolu) */
    public static function json_iste($istem) { if (!self::liste()) return null; list($d) = self::iste($istem); return $d; }
    private static function iste($istem, $haric = '') {
        $l = self::liste(); if ($haric && count($l) > 1) usort($l, function ($a, $b) use ($haric) { return ($a[0] === $haric) - ($b[0] === $haric); });
        foreach ($l as $s) { $t = self::sor($s, $istem); if (is_wp_error($t)) continue; $d = self::json($t); if ($d) return array($d, $s); }
        return array(null, null);
    }
    private static function temiz_cevap($t) {
        $t = trim(str_replace(array("\r", '**', '__', '###', '##'), array('', '', '', '', ''), (string) $t));
        $t = preg_replace('/^\s*#\s*/m', '', $t); $t = preg_replace('/\\\\\(|\\\\\)|\\\\\[|\\\\\]|\$\$?/', '', $t);
        $t = preg_replace('/\n{3,}/', "\n\n", $t); return trim($t);
    }
    /** bir soruyu cevapla: [durum, açıklama] durum: ok | red | kota */
    public static function cevapla($p) {
        $ders = (string) get_post_meta($p->ID, '_sc_ders', true); $sn = (int) get_post_meta($p->ID, '_sc_sinif', true);
        $istem = "Sen Türkiye’de Millî Eğitim Bakanlığı öğretim programlarını çok iyi bilen, alanında uzman ve dikkatli bir öğretmensin. Bir eğitim sitesinin Soru-Cevap bölümünde aşağıdaki soru soruldu.\n"
            . "Ders: " . ($ders ?: 'belirtilmemiş') . "\nSınıf: " . ($sn ? $sn . '. sınıf' : 'belirtilmemiş') . "\nSoru başlığı: " . $p->post_title . "\nSoru metni: " . wp_strip_all_tags($p->post_content) . "\n\n"
            . "Kurallar:\n- Türkçe, açık, sınıf seviyesine uygun ve doğru bir cevap yaz. Gerekirse adım adım açıkla ve kısa bir örnek ver.\n- En fazla 180 kelime. Başlık, madde işareti için yalnızca “•” kullan; Markdown ve LaTeX kullanma, matematiği düz metinle yaz (ör. x², √2, 3/4).\n- Bilgiden emin değilsen, soru anlaşılmıyorsa, eksikse, eğitimle ilgisizse ya da uygunsuz/kişisel bilgi içeriyorsa cevap yazma ve uygun=false yap.\n- Kaynak, bağlantı veya kişi adı uydurma; kendinden ve yapay zekâ olduğundan bahsetme.\n"
            . "Yalnızca şu JSON’u döndür: {\"uygun\": true, \"guven\": 0-100 arası sayı, \"cevap\": \"...\"}";
        list($d, $s) = self::iste($istem);
        if (!$d) return array('kota', 'Kullanılabilir sağlayıcı yok ya da hepsinin kotası dolu.');
        $cev = self::temiz_cevap(isset($d['cevap']) ? $d['cevap'] : '');
        if (empty($d['uygun']) || (int) (isset($d['guven']) ? $d['guven'] : 0) < 70) return array('red', 'Yapay zekâ bu soruyu cevaplamaya uygun bulmadı.');
        $n = mb_strlen($cev, 'UTF-8');
        if ($n < 60 || $n > 2500 || preg_match('#https?://|www\.#i', $cev) || !preg_match('/[çğışöüÇĞİŞÖÜ]/u', $cev) || preg_match('/yapay zek[âa]|dil modeli|language model|as an ai/iu', $cev)) return array('red', 'Cevap kalite kontrolünden geçmedi.');
        if (self::ayar()['denetim']) {
            $den = "Bir öğretmen gibi denetle. Aşağıdaki cevap, sorunun cevabı olarak doğru mu, soruyla ilgili mi ve " . ($sn ? $sn . '. sınıf' : 'öğrenci') . " seviyesine uygun mu? Küçük üslup sorunlarını önemseme; yalnızca yanlış bilgi, ilgisiz ya da yanıltıcı cevapları reddet.\n\nSoru: " . $p->post_title . "\n" . wp_strip_all_tags($p->post_content) . "\n\nCevap: " . $cev . "\n\nYalnızca şu JSON’u döndür: {\"onay\": true ya da false, \"neden\": \"kısa açıklama\"}";
            list($k, $s2) = self::iste($den, $s[0]);
            if (!$k) return array('kota', 'Denetim için sağlayıcı bulunamadı.');
            if (empty($k['onay'])) return array('red', 'Denetimden geçmedi: ' . mb_substr((string) (isset($k['neden']) ? $k['neden'] : ''), 0, 120));
        }
        $cid = wp_insert_comment(array('comment_post_ID' => $p->ID, 'comment_content' => $cev, 'comment_type' => 'osc_cevap', 'user_id' => 0, 'comment_author' => 'Yapay zekâ asistanı', 'comment_author_email' => '', 'comment_approved' => 1));
        if (!$cid) return array('red', 'Cevap kaydedilemedi.');
        update_comment_meta($cid, '_sc_yz', $s[1] . (isset($s[3]['model']) ? ' · ' . $s[3]['model'] : ''));
        update_post_meta($p->ID, '_sc_cevap', (int) get_comments(array('post_id' => $p->ID, 'type' => 'osc_cevap', 'status' => 'approve', 'count' => true)));
        return array('ok', $s[1]);
    }
    /** zamanlanmış görev: sıradaki soruları cevapla */
    public static function calis($en = 3) {
        $a = self::ayar(); if (!$a['acik'] || !self::liste() || get_transient('osc_sc_yz_kilit')) return 0; set_transient('osc_sc_yz_kilit', 1, 5 * MINUTE_IN_SECONDS);
        $g = get_option('osc_sc_yz_gun', array('', 0)); if ($g[0] !== wp_date('Y-m-d')) $g = array(wp_date('Y-m-d'), 0);
        $q = new WP_Query(array('post_type' => 'osc_soru', 'post_status' => 'publish', 'posts_per_page' => 15, 'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true, 'date_query' => array(array('before' => gmdate('Y-m-d H:i:s', time() - 60 * max(1, (int) $a['bekle'])), 'column' => 'post_date_gmt')), 'meta_query' => array(array('key' => '_sc_yz_durum', 'compare' => 'NOT EXISTS'))));
        $n = 0; $bas = time();
        foreach ($q->posts as $p) {
            if ($n >= $en || $g[1] >= (int) $a['gunluk'] || time() - $bas > 70) break;
            if ($a['ekip_atla'] && get_comments(array('post_id' => $p->ID, 'type' => 'osc_cevap', 'meta_key' => '_sc_ekip', 'count' => true))) { update_post_meta($p->ID, '_sc_yz_durum', 'atla'); continue; }
            if (get_comments(array('post_id' => $p->ID, 'type' => 'osc_cevap', 'meta_key' => '_sc_yz', 'count' => true))) { update_post_meta($p->ID, '_sc_yz_durum', 'ok'); continue; }
            list($d, $acik) = self::cevapla($p);
            if ($d === 'kota') break;                       // kota bitti: sonraki saatte devam
            update_post_meta($p->ID, '_sc_yz_durum', $d); update_post_meta($p->ID, '_sc_yz_not', $acik);
            if ($d === 'ok') { $n++; $g[1]++; update_option('osc_sc_yz_gun', $g, false); }
        }
        delete_transient('osc_sc_yz_kilit'); return $n;
    }
    /** 3 gün içinde çözüm seçilmeyen sorularda: en çok “Faydalı” oyu alan cevap; eşitse ya da hiç oy yoksa ilk cevap */
    public static function cozum_sec() {
        if (get_transient('osc_sc_cozum_kilit')) return 0; set_transient('osc_sc_cozum_kilit', 1, 10 * MINUTE_IN_SECONDS);
        $q = new WP_Query(array('post_type' => 'osc_soru', 'post_status' => 'publish', 'posts_per_page' => 100, 'fields' => 'ids', 'no_found_rows' => true, 'orderby' => 'date', 'order' => 'ASC',
            'date_query' => array(array('before' => gmdate('Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS), 'column' => 'post_date_gmt')),
            'meta_query' => array('relation' => 'AND', array('key' => '_sc_cevap', 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC'), array('relation' => 'OR', array('key' => '_sc_kabul', 'compare' => 'NOT EXISTS'), array('key' => '_sc_kabul', 'value' => 0)))));
        $n = 0;
        foreach ($q->posts as $id) {
            $cv = get_comments(array('post_id' => $id, 'type' => 'osc_cevap', 'status' => 'approve', 'orderby' => 'comment_date_gmt', 'order' => 'ASC'));
            if (!$cv) continue; $sec = $cv[0]; $en = (int) get_comment_meta($sec->comment_ID, '_sc_oy', true);
            foreach ($cv as $c) { $o = (int) get_comment_meta($c->comment_ID, '_sc_oy', true); if ($o > $en) { $en = $o; $sec = $c; } }
            update_post_meta($id, '_sc_kabul', (int) $sec->comment_ID); update_post_meta($id, '_sc_kabul_oto', 1); $n++;
            $p = get_post($id);
            if ((int) $sec->user_id && (int) $sec->user_id !== (int) $p->post_author && class_exists('OSC_Oyun')) { OSC_Oyun::ekle((int) $sec->user_id, 30, 'Cevabın çözüm seçildi'); update_user_meta($sec->user_id, 'osc_n_kabul', (int) get_user_meta($sec->user_id, 'osc_n_kabul', true) + 1); OSC_Oyun::rozet_kontrol((int) $sec->user_id); }
        }
        delete_transient('osc_sc_cozum_kilit'); return $n;
    }
    /* ---------------- yönetim ---------------- */
    public static function islem() {
        if (empty($_POST['osc_sc_yz']) || !current_user_can('manage_options')) return; check_admin_referer('osc_sc_yz'); $i = sanitize_key($_POST['osc_sc_yz']); $a = self::ayar(); $git = array('post_type' => 'osc_soru', 'page' => 'osc-sc-yz');
        if (isset($_POST['gunluk'])) {
            foreach (array('acik', 'denetim', 'ekip_atla', 'misafir_cevap', 'misafir_soru') as $k) $a[$k] = empty($_POST[$k]) ? 0 : 1;
            $a['gunluk'] = max(1, min(500, (int) $_POST['gunluk'])); $a['bekle'] = max(1, min(1440, (int) $_POST['bekle']));
            $a['ts_site'] = sanitize_text_field(wp_unslash($_POST['ts_site'] ?? '')); if (trim((string) ($_POST['ts_gizli'] ?? '')) !== '') $a['ts_gizli'] = sanitize_text_field(wp_unslash($_POST['ts_gizli']));
            if (!empty($_POST['ts_sil'])) { $a['ts_site'] = ''; $a['ts_gizli'] = ''; }
            $yeni = array();
            foreach ((array) ($_POST['s'] ?? array()) as $j => $s) { $s = wp_unslash($s); $eski = isset($a['saglayici'][$j]) ? $a['saglayici'][$j] : array();
                $o = array('ad' => sanitize_text_field($s['ad'] ?? ''), 'url' => esc_url_raw(trim($s['url'] ?? '')), 'model' => sanitize_text_field($s['model'] ?? ''), 'acik' => empty($s['acik']) ? 0 : 1, 'anahtar' => trim((string) ($s['anahtar'] ?? '')) !== '' ? sanitize_text_field($s['anahtar']) : (isset($eski['anahtar']) ? $eski['anahtar'] : ''));
                if (!empty($s['sil']) || ($o['url'] === '' && $o['anahtar'] === '')) continue; $yeni[] = $o; }
            $a['saglayici'] = array_slice($yeni, 0, 8);
            for ($x = 0; $x < 9; $x++) { delete_option('osc_sc_yz_bekle_s' . $x); delete_option('osc_sc_yz_hata_s' . $x); } delete_transient('osc_sc_yz_or_yok');
            if (isset($_POST['gemini']) && trim((string) $_POST['gemini']) !== '') update_option('osc_gemini_ucretsiz_key', sanitize_text_field(wp_unslash($_POST['gemini'])));
            update_option('osc_sc_yz', $a, false); $git['ok'] = 1;
        }
        if ($i === 'simdi') { delete_transient('osc_sc_yz_kilit'); $q = new WP_Query(array('post_type' => 'osc_soru', 'post_status' => 'publish', 'posts_per_page' => 1, 'no_found_rows' => true, 'meta_query' => array(array('key' => '_sc_yz_durum', 'compare' => 'NOT EXISTS'))));
            if (!self::liste()) $git['hata'] = rawurlencode('Kullanılabilir sağlayıcı yok (anahtar girilmedi ya da hepsinin kotası dolu).'); elseif (!$q->posts) $git['hata'] = rawurlencode('Cevaplanacak soru yok.');
            else { list($d, $acik) = self::cevapla($q->posts[0]); if ($d !== 'kota') { update_post_meta($q->posts[0]->ID, '_sc_yz_durum', $d); update_post_meta($q->posts[0]->ID, '_sc_yz_not', $acik); } $git[$d === 'ok' ? 'cevap' : 'hata'] = $d === 'ok' ? $q->posts[0]->ID : rawurlencode($acik); } }
        if ($i === 'test') { $o = array(); foreach (self::liste(true) as $s) { delete_option('osc_sc_yz_bekle_' . $s[0]); $t = self::sor($s, 'Yalnızca şu JSON’u döndür: {"tamam": true}', 30); $m2 = isset($s[3]) ? (string) (self::ayar()['saglayici'][(int) substr($s[0], 1)]['model'] ?? '') : ''; $o[] = $s[1] . ($m2 ? ' (' . $m2 . ')' : '') . ': ' . (is_wp_error($t) ? '✗ ' . mb_substr($t->get_error_message(), 0, 160) : '✓ çalışıyor'); } set_transient('osc_sc_yz_test', $o, 600); $git['test'] = 1; }
        if ($i === 'sifirla') { global $wpdb; $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key='_sc_yz_durum' AND meta_value IN ('red','kota')"); $git['ok'] = 1; }
        wp_safe_redirect(add_query_arg($git, admin_url('edit.php'))); exit;
    }
    public static function sayfa() {
        $a = self::ayar(); $g = get_option('osc_sc_yz_gun', array('', 0)); $bugun = $g[0] === wp_date('Y-m-d') ? (int) $g[1] : 0;
        echo '<div class="wrap"><h1>Yapay zekâ cevapları</h1>';
        if (isset($_GET['ok'])) echo '<div class="notice notice-success"><p>Kaydedildi.</p></div>';
        if (!empty($_GET['cevap'])) echo '<div class="notice notice-success"><p>Soru cevaplandı. <a href="' . esc_url(OSC_Forum::url((int) $_GET['cevap'])) . '" target="_blank">Gör ↗</a></p></div>';
        if (!empty($_GET['hata'])) echo '<div class="notice notice-error"><p>' . esc_html(rawurldecode(wp_unslash($_GET['hata']))) . '</p></div>';
        if (isset($_GET['test']) && ($t = get_transient('osc_sc_yz_test'))) echo '<div class="notice notice-info"><p>' . implode('<br>', array_map('esc_html', $t)) . '</p></div>';
        echo '<p>Açıksa yayımlanan sorular, beklemeden sonra ücretsiz yapay zekâ kotalarıyla cevaplanır. Sağlayıcılar sırayla denenir: kotası dolan sağlayıcı kota yenilenene kadar bekletilir, sıradaki kullanılır; hepsi doluysa cevaplama bir sonraki saate kalır. Her cevap ikinci bir yapay zekâ denetiminden geçer; soruya uygun ya da doğru bulunmayan cevaplar yayımlanmaz. Cevaplar sitede <b>“🤖 Yapay zekâ cevabı”</b> etiketiyle görünür, istediğinizi yorumlar gibi silebilirsiniz. Bugün: <b>' . $bugun . '</b> cevap.</p>';
        echo '<form method="post">'; wp_nonce_field('osc_sc_yz');
        echo '<table class="form-table"><tr><th>Yapay zekâ cevabı</th><td><label><input type="checkbox" name="acik" value="1"' . checked($a['acik'], 1, false) . '> Açık</label></td></tr>';
        echo '<tr><th>Sınırlar</th><td>Günde en fazla <input type="number" name="gunluk" min="1" max="500" style="width:70px" value="' . (int) $a['gunluk'] . '"> cevap · soru yayımlandıktan <input type="number" name="bekle" min="1" max="1440" style="width:70px" value="' . (int) $a['bekle'] . '"> dakika sonra (önce üyelere fırsat)</td></tr>';
        echo '<tr><th>Kalite</th><td><label><input type="checkbox" name="denetim" value="1"' . checked($a['denetim'], 1, false) . '> Her cevabı yayımlamadan önce ikinci bir denetimden geçir (önerilir; kotanın iki katı kullanılır)</label><br><label><input type="checkbox" name="ekip_atla" value="1"' . checked($a['ekip_atla'], 1, false) . '> Site ekibinin cevabı olan sorulara yapay zekâ cevabı ekleme</label></td></tr>';
        $gk = trim((string) get_option('osc_gemini_ucretsiz_key'));
        echo '<tr><th>① Ücretsiz Gemini</th><td><input type="password" name="gemini" class="regular-text" placeholder="' . ($gk ? 'Kayıtlı (değiştirmek için yeni anahtar yazın)' : 'AIza…') . '" autocomplete="off"> <a href="https://aistudio.google.com/app/apikey" target="_blank">Anahtar al ↗</a><p class="description">Faturalandırması kapalı bir Google AI Studio projesinin anahtarı; Yazılı Hazırla ayarlarındaki “ücretsiz Gemini anahtarı” ile aynıdır. Türkçede en iyi sonucu genellikle bu verir.</p></td></tr>';
        echo '<tr><th>② Diğer ücretsiz sağlayıcılar</th><td><p class="description" style="margin-top:0">OpenAI uyumlu her sağlayıcı eklenebilir. “Hazır” listesinden seçince adres ve model dolar; anahtarı sağlayıcının sitesinden ücretsiz alın. Model alanına <b>otomatik</b> yazarsanız sağlayıcının güncel ücretsiz modellerinden uygunu seçilir; bir model kaldırılır ya da ücretli olursa eklenti yenisine kendiliğinden geçer. <b>ChatGPT</b> için OpenAI’ın ücretsiz API’si yoktur; GitHub Models üzerinden ücretsiz (günlük sınırlı) kullanılır: GitHub › Settings › Developer settings › Fine-grained token oluşturup <i>Models: Read</i> iznini verin ve anahtar olarak yapıştırın.</p><table class="widefat" style="max-width:1100px"><thead><tr><th>Açık</th><th>Ad</th><th>Adres</th><th>Model</th><th>Anahtar</th><th>Durum</th><th></th></tr></thead><tbody>';
        $l = (array) $a['saglayici']; $l[] = array('ad' => '', 'url' => '', 'model' => '', 'anahtar' => '', 'acik' => 1);
        foreach ($l as $j => $s) { $k = 's' . $j; $bk = (int) get_option('osc_sc_yz_bekle_' . $k); $hata = (string) get_option('osc_sc_yz_hata_' . $k);
            $dur = !$s['url'] ? '' : ($bk > time() ? '⏸ ' . esc_html(wp_date('d.m H:i', $bk)) . '’e kadar bekliyor' : '✓ hazır') . ($hata ? '<br><small style="color:#b32d2e">' . esc_html($hata) . '</small>' : '');
            echo '<tr><td><input type="checkbox" name="s[' . $j . '][acik]" value="1"' . checked(!empty($s['acik']), true, false) . '></td><td>' . (!$s['url'] ? '<select onchange="var h=this.value&&JSON.parse(this.value),r=this.closest(\'tr\');if(h){r.querySelector(\'[name$=&quot;[ad]&quot;]\').value=h[0];r.querySelector(\'[name$=&quot;[url]&quot;]\').value=h[1];r.querySelector(\'[name$=&quot;[model]&quot;]\').value=h[2];}"><option value="">Hazır…</option>' . implode('', array_map(function ($h) { return '<option value="' . esc_attr(wp_json_encode($h)) . '">' . esc_html($h[0]) . '</option>'; }, self::HAZIR)) . '</select><br>' : '') . '<input name="s[' . $j . '][ad]" value="' . esc_attr($s['ad']) . '" style="width:150px"></td><td><input name="s[' . $j . '][url]" value="' . esc_attr($s['url']) . '" style="width:260px"></td><td><input name="s[' . $j . '][model]" value="' . esc_attr($s['model']) . '" style="width:200px"></td><td><input type="password" name="s[' . $j . '][anahtar]" autocomplete="off" placeholder="' . ($s['anahtar'] ? 'Kayıtlı' : 'Anahtar') . '" style="width:150px"></td><td>' . $dur . '</td><td>' . ($s['url'] ? '<label><input type="checkbox" name="s[' . $j . '][sil]" value="1"> Sil</label>' : '') . '</td></tr>'; }
        echo '</tbody></table><p class="description">Anahtar alma sayfaları: ' . implode(' · ', array_map(function ($h) { return '<a href="' . esc_url($h[3]) . '" target="_blank">' . esc_html($h[0]) . '</a>'; }, self::HAZIR)) . '</p></td></tr>';
        echo '<tr><th>Misafirler</th><td><label><input type="checkbox" name="misafir_soru" value="1"' . checked($a['misafir_soru'], 1, false) . '> Üye olmadan soru sorulabilsin</label><br><label><input type="checkbox" name="misafir_cevap" value="1"' . checked($a['misafir_cevap'], 1, false) . '> Üye olmadan cevap yazılabilsin</label><p class="description">Misafir gönderileri her zaman onayınıza düşer. Bot koruması: gizli tuzak alan, form süresi, tarayıcıda çözülen iş kanıtı (proof-of-work), tek kullanımlık imzalı jeton, IP başına saatlik ve günlük sınır, bağlantı ve e-posta yasağı.</p></td></tr>';
        echo '<tr><th>Cloudflare Turnstile (isteğe bağlı)</th><td><input name="ts_site" class="regular-text" placeholder="Site key" value="' . esc_attr($a['ts_site']) . '"> <input type="password" name="ts_gizli" class="regular-text" placeholder="' . ($a['ts_gizli'] ? 'Secret key kayıtlı' : 'Secret key') . '" autocomplete="off">' . ($a['ts_site'] ? ' <label><input type="checkbox" name="ts_sil" value="1"> Kaldır</label>' : '') . '<p class="description">Ücretsiz, görünmez bot doğrulaması. Girerseniz misafir formlarına eklenir ve sunucuda doğrulanır. <a href="https://dash.cloudflare.com/?to=/:account/turnstile" target="_blank">Anahtar al ↗</a></p></td></tr></table>';
        echo '<p><button class="button button-primary" name="osc_sc_yz" value="ayar">Kaydet</button> <button class="button" name="osc_sc_yz" value="test">Bağlantıyı test et</button> <button class="button" name="osc_sc_yz" value="simdi">Bir soruyu şimdi cevapla</button> <button class="button" name="osc_sc_yz" value="sifirla">Reddedilenleri yeniden dene</button></p></form>';
        $son = get_comments(array('type' => 'osc_cevap', 'meta_key' => '_sc_yz', 'number' => 15, 'status' => 'approve'));
        echo '<h2>Son yapay zekâ cevapları</h2>' . ($son ? '<table class="widefat striped" style="max-width:1100px"><tbody>' . implode('', array_map(function ($c) { return '<tr><td style="width:30%"><a href="' . esc_url(OSC_Forum::url((int) $c->comment_post_ID) . '#c' . $c->comment_ID) . '" target="_blank">' . esc_html(get_the_title($c->comment_post_ID)) . '</a><br><small>' . esc_html(get_comment_meta($c->comment_ID, '_sc_yz', true)) . '</small></td><td>' . esc_html(wp_trim_words($c->comment_content, 40)) . '</td><td style="width:90px"><a href="' . esc_url(admin_url('comment.php?action=editcomment&c=' . $c->comment_ID)) . '">Düzenle</a></td></tr>'; }, $son)) . '</tbody></table>' : '<p>Henüz yok.</p>') . '</div>';
    }
    /* ---------------- misafir güvenliği ---------------- */
    public static function pow_zorluk() { return 4; }  // onaltılık sıfır sayısı (16 bit)
    public static function jeton() { $t = time(); $r = wp_generate_password(12, false); return $t . '.' . $r . '.' . substr(hash_hmac('sha256', $t . '.' . $r, wp_salt('nonce') . 'osc_pow'), 0, 20); }
    /** misafir gönderisi: tuzak alan, süre, iş kanıtı, tek kullanımlık jeton, (varsa) Turnstile */
    public static function denetle_misafir() {
        if (!empty($_POST['web'])) return 'Gönderilemedi.';
        $c = (string) ($_POST['pc'] ?? ''); $n = (string) ($_POST['pn'] ?? ''); $p = explode('.', $c);
        if (count($p) !== 3 || !hash_equals(substr(hash_hmac('sha256', $p[0] . '.' . $p[1], wp_salt('nonce') . 'osc_pow'), 0, 20), $p[2])) return 'Güvenlik doğrulaması tamamlanmadı. Sayfayı yenileyip tekrar deneyin.';
        $yas = time() - (int) $p[0]; if ($yas < 8) return 'Biraz yavaş: lütfen yazdıklarınızı kontrol edip tekrar gönderin.'; if ($yas > 3 * HOUR_IN_SECONDS) return 'Sayfa çok uzun süre açık kaldı. Yenileyip tekrar deneyin.';
        if (!preg_match('/^\d{1,9}$/', $n) || strpos(hash('sha256', $c . ':' . $n), str_repeat('0', self::pow_zorluk())) !== 0) return 'Güvenlik doğrulaması geçersiz.';
        if (get_transient('osc_pow_' . md5($c))) return 'Bu form zaten gönderildi. Sayfayı yenileyin.';
        $a = self::ayar();
        if ($a['ts_site'] && $a['ts_gizli']) {
            $r = wp_remote_post('https://challenges.cloudflare.com/turnstile/v0/siteverify', array('timeout' => 10, 'body' => array('secret' => $a['ts_gizli'], 'response' => (string) ($_POST['cf-turnstile-response'] ?? ''), 'remoteip' => OSC_Tk::ip())));
            $j = is_wp_error($r) ? null : json_decode(wp_remote_retrieve_body($r), true);
            if (!$j || empty($j['success'])) return 'Bot doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.';
        }
        return '';
    }
    /** jetonu tek kullanımlık yap (kayıttan hemen önce) */
    public static function harca() { set_transient('osc_pow_' . md5((string) ($_POST['pc'] ?? '')), 1, 4 * HOUR_IN_SECONDS); }
    public static function form_alanlari() {
        $a = self::ayar(); return '<input type="hidden" name="pc" value=""><input type="hidden" name="pn" value="">' . ($a['ts_site'] ? '<div class="cf-turnstile" data-sitekey="' . esc_attr($a['ts_site']) . '" data-language="tr" style="margin:6px 0"></div>' : '');
    }
    public static function betik() {
        $a = self::ayar(); $js = <<<'JS'
__SHA__
(function(){var A=__AJAX__,Z=__Z__;var F=document.querySelectorAll('form[data-pow]');if(!F.length)return;
fetch(A+'?action=osc_sc_pow',{credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){if(!j.success)return;var c=j.data,n=0,p=new Array(Z+1).join('0');
F.forEach(function(f){f.querySelector('[name=pc]').value=c;});
(function d(){var t=Date.now();while(Date.now()-t<40){if(S(c+':'+n).indexOf(p)===0){F.forEach(function(f){f.querySelector('[name=pn]').value=n;var b=f.querySelector('button[type=submit]');if(b){b.disabled=false;b.textContent=b.dataset.m||b.textContent;}});return}n++}setTimeout(d,0)})();});
F.forEach(function(f){var b=f.querySelector('button[type=submit]');if(b){b.dataset.m=b.textContent;b.disabled=true;b.textContent='Güvenlik kontrolü hazırlanıyor…';}});})();
JS;
        $js = str_replace(array('__SHA__', '__AJAX__', '__Z__'), array(self::SHA, wp_json_encode(admin_url('admin-ajax.php')), (string) self::pow_zorluk()), $js);
        return ($a['ts_site'] ? '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>' : '') . '<script>' . $js . '</script>';
    }
    const SHA = <<<'JS'
function S(a){function r(v,n){return(v>>>n)|(v<<(32-n))}var P=Math.pow,M=P(2,32),i,j,o='',w=[],L=a.length*8,h=S.h=S.h||[],k=S.k=S.k||[],c=k.length,x={};for(var q=2;c<64;q++){if(!x[q]){for(i=0;i<313;i+=q)x[i]=q;h[c]=(P(q,.5)*M)|0;k[c++]=(P(q,1/3)*M)|0}}a+='\x80';while(a.length%64-56)a+='\x00';for(i=0;i<a.length;i++){j=a.charCodeAt(i);if(j>>8)return;w[i>>2]|=j<<((3-i)%4)*8}w[w.length]=((L/M)|0);w[w.length]=L;for(j=0;j<w.length;){var W=w.slice(j,j+=16),O=h;h=h.slice(0,8);for(i=0;i<64;i++){var a5=W[i-15],a2=W[i-2],A=h[0],E=h[4],t1=h[7]+(r(E,6)^r(E,11)^r(E,25))+((E&h[5])^((~E)&h[6]))+k[i]+(W[i]=(i<16)?W[i]:(W[i-16]+(r(a5,7)^r(a5,18)^(a5>>>3))+W[i-7]+(r(a2,17)^r(a2,19)^(a2>>>10)))|0),t2=(r(A,2)^r(A,13)^r(A,22))+((A&h[1])^(A&h[2])^(h[1]&h[2]));h=[(t1+t2)|0].concat(h);h[4]=(h[4]+t1)|0}for(i=0;i<8;i++)h[i]=(h[i]+O[i])|0}for(i=0;i<8;i++)for(j=3;j+1;j--){var b=(h[i]>>(j*8))&255;o+=(b<16?0:'')+b.toString(16)}return o}
JS;
}
OSC_Sc_YZ::kur();
}

/* =====================================================================
 * Yorum kalkanı: WordPress yorumlarında bot ve spam engeli
 *  - Misafir yorumları için tarayıcıda çözülen iş kanıtı + tek kullanımlık imzalı jeton (formsuz, doğrudan
 *    wp-comments-post.php’ye gönderilen bot yorumları reddedilir), gizli tuzak alan, (varsa) Turnstile
 *  - Bağlantı, e-posta, web sitesi alanı, yabancı alfabe (Kiril, Çince…) ve yasaklı kelime içeren yorumlar reddedilir
 *  - IP başına sınır; geri izleme (trackback/pingback) kapalı
 * ===================================================================== */
if (!class_exists('OSC_Yorum_Kalkan')) {
class OSC_Yorum_Kalkan {
    public static function kur() {
        // geri izlemeler: en büyük spam kaynağı
        add_filter('pings_open', '__return_false', 99);
        add_filter('xmlrpc_methods', function ($m) { unset($m['pingback.ping'], $m['pingback.extensions.getPingbacks']); return $m; });
        add_filter('wp_headers', function ($h) { unset($h['X-Pingback']); return $h; });
        // formdan web sitesi alanını kaldır, doğrulama alanlarını ekle
        add_filter('comment_form_default_fields', function ($f) { unset($f['url']); return $f; }, 99);
        add_action('comment_form_after_fields', array(__CLASS__, 'alanlar'));
        add_action('comment_form', array(__CLASS__, 'betik'));
        add_filter('preprocess_comment', array(__CLASS__, 'denetle'), 1);
        add_action('admin_menu', function () { add_comments_page('Yorum kalkanı', 'Yorum kalkanı', 'moderate_comments', 'osc-kalkan', array('OSC_Yorum_Kalkan', 'sayfa')); });
        add_action('admin_init', array(__CLASS__, 'temizle'));
    }
    public static function alanlar() { if (is_user_logged_in()) return; echo '<p style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="web" tabindex="-1" autocomplete="off"></p>' . OSC_Sc_YZ::form_alanlari(); }
    public static function betik() { if (is_user_logged_in()) return; echo '<script>(function(){var f=document.getElementById("commentform")||document.querySelector("form.comment-form");if(f)f.setAttribute("data-pow","1");})();</script>' . OSC_Sc_YZ::betik(); }
    private static function sayac($k) { $s = (array) get_option('osc_kalkan_say', array()); $s[$k] = (isset($s[$k]) ? (int) $s[$k] : 0) + 1; update_option('osc_kalkan_say', $s, false); }
    private static function reddet($neden, $msj) {
        self::sayac($neden); self::sayac('toplam');
        wp_die('<p>' . esc_html($msj) . '</p><p><a href="javascript:history.back()">« Geri dön</a></p>', 'Yorum gönderilemedi', array('response' => 403, 'back_link' => false));
    }
    public static function denetle($c) {
        $tip = isset($c['comment_type']) ? $c['comment_type'] : '';
        if (in_array($tip, array('pingback', 'trackback'), true)) self::reddet('geri_izleme', 'Geri izlemeler kapalı.');
        if (!in_array($tip, array('', 'comment'), true)) return $c;      // soru-cevap vb. kendi denetimini yapar
        if (is_user_logged_in() && current_user_can('moderate_comments')) return $c;
        $metin = (string) ($c['comment_content'] ?? ''); $ad = (string) ($c['comment_author'] ?? ''); $hep = $metin . ' ' . $ad . ' ' . ($c['comment_author_url'] ?? '');
        if (!is_user_logged_in()) {
            $h = OSC_Sc_YZ::denetle_misafir(); if ($h) self::reddet('bot', $h);
            OSC_Sc_YZ::harca();
        }
        if (!empty($c['comment_author_url'])) self::reddet('baglanti', 'Yorumlarda web sitesi adresi kullanılamaz.');
        if (preg_match('#(https?://|www\.|\[url|<a\s|\.(com|net|org|ru|xyz|top|info|biz|io|online|site|shop)\b)#i', $hep)) self::reddet('baglanti', 'Yorumlarda bağlantı paylaşılamaz.');
        if (preg_match('/\p{Cyrillic}|\p{Han}|\p{Hiragana}|\p{Katakana}|\p{Hangul}|\p{Thai}/u', $hep)) self::reddet('alfabe', 'Yorumunuz gönderilemedi.');
        $duz = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($metin)));
        if (mb_strlen($duz, 'UTF-8') < 3 || preg_match('/(.)\1{9,}/u', $duz)) self::reddet('anlamsiz', 'Lütfen anlamlı bir yorum yazın.');
        $yasak = array_filter(array_map('trim', explode("\n", mb_strtolower((string) get_option('osc_sc_yasak', ''), 'UTF-8'))));
        $kk = mb_strtolower($hep, 'UTF-8'); foreach ($yasak as $y) if ($y !== '' && mb_strpos($kk, $y) !== false) self::reddet('yasak', 'Yorumunuz uygun olmayan ifadeler içeriyor.');
        if (!is_user_logged_in()) {
            $ip = md5(OSC_Tk::ip() . wp_salt('nonce')); $k1 = 'osc_yk_s_' . $ip; $k2 = 'osc_yk_g_' . $ip;
            if ((int) get_transient($k1) >= 3 || (int) get_transient($k2) >= 10) self::reddet('sinir', 'Kısa sürede çok fazla yorum gönderdiniz. Daha sonra tekrar deneyin.');
            set_transient($k1, (int) get_transient($k1) + 1, 10 * MINUTE_IN_SECONDS); set_transient($k2, (int) get_transient($k2) + 1, DAY_IN_SECONDS);
        }
        return $c;
    }
    /** bekleyen yorumlarda spam olanları toplu olarak spam’e taşı */
    public static function temizle() {
        if (empty($_POST['osc_kalkan_temizle']) || !current_user_can('moderate_comments')) return; check_admin_referer('osc_kalkan');
        $n = 0;
        foreach (get_comments(array('status' => 'hold', 'type__in' => array('comment', 'pingback', 'trackback'), 'number' => 2000)) as $c) {
            $hep = $c->comment_content . ' ' . $c->comment_author . ' ' . $c->comment_author_url;
            if (in_array($c->comment_type, array('pingback', 'trackback'), true) || $c->comment_author_url || preg_match('#(https?://|www\.|\[url|<a\s)#i', $hep) || preg_match('/\p{Cyrillic}|\p{Han}|\p{Hangul}|\p{Thai}/u', $hep)) { wp_spam_comment($c->comment_ID); $n++; }
        }
        wp_safe_redirect(admin_url('edit-comments.php?page=osc-kalkan&tasindi=' . $n)); exit;
    }
    public static function sayfa() {
        $s = (array) get_option('osc_kalkan_say', array()); $g = function ($k) use ($s) { return isset($s[$k]) ? number_format_i18n((int) $s[$k]) : '0'; };
        $bek = (int) get_comments(array('status' => 'hold', 'type__in' => array('comment', 'pingback', 'trackback'), 'count' => true));
        echo '<div class="wrap"><h1>🛡️ Yorum kalkanı</h1>';
        if (isset($_GET['tasindi'])) echo '<div class="notice notice-success"><p>' . (int) $_GET['tasindi'] . ' yorum spam’e taşındı.</p></div>';
        echo '<p style="max-width:780px">Misafir yorumları artık tarayıcıda çözülen bir güvenlik kontrolünden geçmeden kabul edilmez; formu kullanmadan doğrudan gönderen botlar reddedilir. Bağlantı, web sitesi adresi, Kiril/Çince gibi yabancı alfabe ve yasaklı kelime (Soru-Cevap › Ayarlar) içeren yorumlar, IP başına 10 dakikada 3’ten / günde 10’dan fazla yorum ve geri izlemeler (pingback/trackback) engellenir. Reddedilen yorumlar panele hiç düşmez.</p>';
        echo '<table class="widefat striped" style="max-width:520px"><tbody><tr><th>Toplam engellenen</th><td><b>' . $g('toplam') . '</b></td></tr><tr><td>Bot (güvenlik kontrolü yok)</td><td>' . $g('bot') . '</td></tr><tr><td>Bağlantı / web sitesi</td><td>' . $g('baglanti') . '</td></tr><tr><td>Yabancı alfabe</td><td>' . $g('alfabe') . '</td></tr><tr><td>Yasaklı kelime</td><td>' . $g('yasak') . '</td></tr><tr><td>Çok sık yorum</td><td>' . $g('sinir') . '</td></tr><tr><td>Geri izleme</td><td>' . $g('geri_izleme') . '</td></tr><tr><td>Anlamsız metin</td><td>' . $g('anlamsiz') . '</td></tr></tbody></table>';
        echo '<h2>Mevcut bekleyen yorumlar</h2><p>Onay bekleyen yorum: <b>' . $bek . '</b>. Bağlantı, web sitesi adresi ya da yabancı alfabe içerenleri ve geri izlemeleri tek tıkla spam’e taşıyabilirsiniz (spam klasöründen geri alınabilir).</p><form method="post">';
        wp_nonce_field('osc_kalkan'); echo '<button class="button button-primary" name="osc_kalkan_temizle" value="1">Bekleyen spam yorumları spam’e taşı</button></form>';
        echo '<p class="description" style="margin-top:14px;max-width:780px">Daha da güçlü koruma için <a href="' . esc_url(admin_url('edit.php?post_type=osc_soru&page=osc-sc-yz')) . '">Soru-Cevap › Yapay zekâ cevapları</a> sayfasındaki ücretsiz Cloudflare Turnstile anahtarını girin; yorum formlarına da otomatik eklenir.</p></div>';
    }
}
OSC_Yorum_Kalkan::kur();
}

/* =====================================================================
 * Hız: başka eklentilerin her sayfaya yüklediği ağır kütüphaneleri yalnızca gereken sayfalarda bırak
 *  - three.js (Matematik Yarışı), jsPDF + html2canvas (Resfebe) ≈ 250 KB
 * ===================================================================== */
if (!class_exists('OSC_Hiz')) {
class OSC_Hiz {
    public static function kur() { add_action('wp_enqueue_scripts', array(__CLASS__, 'ayikla'), 9999); add_action('wp_print_scripts', array(__CLASS__, 'ayikla'), 9999); }
    private static function icerik_var($l) {
        if (!is_singular()) return false; $p = get_queried_object(); if (!$p || empty($p->post_content)) return false;
        foreach ($l as $k) if (stripos($p->post_content, $k) !== false) return true; return false;
    }
    public static function ayikla() {
        if (is_admin()) return;
        if (!self::icerik_var(array('matematik_yarisi', 'matematik-yarisi'))) { wp_dequeue_script('threejs-v21'); }
        if (!self::icerik_var(array('resfebe', 'okul_ders_programi', 'ders_programi'))) { wp_dequeue_script('jspdf'); wp_dequeue_script('html2canvas'); }
    }
}
OSC_Hiz::kur();
}

/* =====================================================================
 * Rank Math: odak anahtar kelimeyi otomatik doldur
 *  - Yeni yayımlanan içerikte boşsa başlıktan üretir (ikinci anahtar: kategori adı)
 *  - Araçlar › Odak anahtar kelime: eski içerikleri toplu doldurma, önizleme
 *  - Günlük görev: anahtar kelimesi boş kalan yayımlanmış içerikleri tamamlar
 * ===================================================================== */
if (!class_exists('OSC_RM_Anahtar')) {
class OSC_RM_Anahtar {
    const META = 'rank_math_focus_keyword';
    public static function kur() {
        add_action('wp_after_insert_post', array(__CLASS__, 'kayit'), 50, 4);
        add_action('admin_menu', function () { add_management_page('Odak anahtar kelime', 'Odak anahtar kelime', 'manage_options', 'osc-rm-anahtar', array('OSC_RM_Anahtar', 'sayfa')); });
        add_action('wp_ajax_osc_rm_toplu', array(__CLASS__, 'ajax_toplu'));
        add_action('admin_init', array(__CLASS__, 'kaydet'));
        add_action('osc_rm_gunluk', array(__CLASS__, 'gunluk'));
        add_action('init', function () { if (!wp_next_scheduled('osc_rm_gunluk')) wp_schedule_event(time() + 900, 'daily', 'osc_rm_gunluk'); }, 42);
    }
    public static function ayar() { return wp_parse_args((array) get_option('osc_rm', array()), array('acik' => 1, 'kategori' => 1, 'turler' => array('post', 'page', 'osc_quiz', 'osc_soru'))); }
    /** başlıktan odak anahtar kelime üret */
    public static function uret($baslik) {
        $t = html_entity_decode(wp_strip_all_tags((string) $baslik), ENT_QUOTES, 'UTF-8');
        $t = preg_split('/\s+[|–—]\s+|\s+-\s+/u', $t)[0];
        $t = preg_replace('/\([^)]*\)|\[[^\]]*\]/u', ' ', $t);
        $t = preg_replace('/\b20\d{2}\s*[-–\/]\s*20\d{2}\b|\b20\d{2}\b/u', ' ', $t);
        $t = mb_strtolower(strtr($t, array('İ' => 'i', 'I' => 'ı')), 'UTF-8');
        $gur = array('indir', 'pdf', 'word', 'doc', 'docx', 'online', 'çöz', 'ücretsiz', 'yeni', 'güncel', 'tıkla', 'hemen', 'oku', 'yükle', 'dosyası', 'dosya', 'soruindir', 'soruindir.net');
        $k = array_values(array_filter(preg_split('/[\s,;:!?"“”’\']+/u', $t), function ($w) use ($gur) { return $w !== '' && $w !== '-' && $w !== '–' && !in_array($w, $gur, true); }));
        if (count($k) > 8) {
            $bas = array('soruları', 'sorular', 'testi', 'test', 'sınavı', 'çalışması', 'kağıdı', 'kâğıdı', 'planı', 'programı', 'etkinliği', 'etkinlikleri', 'yazılı', 'yazılısı', 'denemesi', 'özeti', 'notları', 'dilekçesi', 'tutanağı', 'örneği');
            $son = 8; for ($i = 7; $i < min(count($k), 12); $i++) if (in_array($k[$i], $bas, true)) { $son = $i + 1; break; }
            $k = array_slice($k, 0, $son);
        }
        while ($k && (preg_match('/^\d+\.?$/u', end($k)) || in_array(end($k), array('ve', 'ile', 'için', 'de', 'da', 'bir', 'en', 'açık', 'ya', 'veya'), true))) array_pop($k);
        return trim(implode(' ', $k), " .,-");
    }
    /** içerik için öneri: "birincil, kategori" */
    public static function oneri($p) {
        $p = get_post($p); if (!$p) return ''; $a = self::ayar(); $l = array(self::uret($p->post_title));
        if ($a['kategori'] && $p->post_type === 'post') { $c = array_values(array_filter(get_the_category($p->ID), function ($x) { return (int) $x->term_id !== (int) get_option('default_category'); })); if ($c) { $k = self::uret($c[0]->name); if ($k && mb_strlen($k) > 3 && strpos($l[0], $k) === false && strpos($k, $l[0]) === false) $l[] = $k; } }
        if ($p->post_type === 'osc_soru') { $d = (string) get_post_meta($p->ID, '_sc_ders', true); $s = (int) get_post_meta($p->ID, '_sc_sinif', true); if ($d) $l[] = mb_strtolower(($s ? $s . '. sınıf ' : '') . $d, 'UTF-8'); }
        return implode(',', array_values(array_unique(array_filter($l, function ($x) { return mb_strlen($x, 'UTF-8') >= 3; }))));
    }
    private static function doldur($id, $uzerine = false) {
        if (!$uzerine && trim((string) get_post_meta($id, self::META, true)) !== '') return false;
        $o = self::oneri($id); if ($o === '') return false; update_post_meta($id, self::META, $o); return true;
    }
    public static function kayit($id, $p, $guncelleme, $once) {
        $a = self::ayar(); if (!$a['acik'] || wp_is_post_revision($id) || !in_array($p->post_type, (array) $a['turler'], true) || !in_array($p->post_status, array('publish', 'future'), true)) return;
        self::doldur($id);
    }
    private static function eksik_sorgu($limit = 0, $say = false) {
        global $wpdb; $a = self::ayar(); $tur = "'" . implode("','", array_map('esc_sql', (array) $a['turler'])) . "'";
        $s = "FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='" . self::META . "' WHERE p.post_type IN ($tur) AND p.post_status='publish' AND (m.meta_id IS NULL OR m.meta_value='')";
        return $say ? (int) $wpdb->get_var("SELECT COUNT(DISTINCT p.ID) $s") : $wpdb->get_col("SELECT DISTINCT p.ID $s ORDER BY p.ID DESC LIMIT " . (int) $limit);
    }
    public static function gunluk() { $a = self::ayar(); if (!$a['acik']) return; foreach (self::eksik_sorgu(500) as $id) self::doldur((int) $id); }
    public static function ajax_toplu() {
        if (!current_user_can('manage_options') || !check_ajax_referer('osc_rm', 'nonce', false)) wp_send_json_error('Yetkiniz yok.');
        @set_time_limit(120); $n = 0; foreach (self::eksik_sorgu(400) as $id) if (self::doldur((int) $id)) $n++;
        wp_send_json_success(array('yapilan' => $n, 'kalan' => self::eksik_sorgu(0, true)));
    }
    public static function kaydet() {
        if (empty($_POST['osc_rm_kaydet']) || !current_user_can('manage_options')) return; check_admin_referer('osc_rm_ayar');
        $tur = array_values(array_intersect(array_map('sanitize_key', (array) ($_POST['turler'] ?? array())), array('post', 'page', 'osc_quiz', 'osc_soru')));
        update_option('osc_rm', array('acik' => empty($_POST['acik']) ? 0 : 1, 'kategori' => empty($_POST['kategori']) ? 0 : 1, 'turler' => $tur ?: array('post')), false);
        wp_safe_redirect(admin_url('tools.php?page=osc-rm-anahtar&ok=1')); exit;
    }
    public static function sayfa() {
        $a = self::ayar(); $eksik = self::eksik_sorgu(0, true); $rm = defined('RANK_MATH_VERSION') || class_exists('RankMath');
        $adlar = array('post' => 'Yazılar (dosyalar)', 'page' => 'Sayfalar', 'osc_quiz' => 'Online testler', 'osc_soru' => 'Soru-Cevap soruları');
        echo '<div class="wrap"><h1>🎯 Odak anahtar kelime (Rank Math)</h1>';
        if (isset($_GET['ok'])) echo '<div class="notice notice-success"><p>Kaydedildi.</p></div>';
        if (!$rm) echo '<div class="notice notice-warning"><p>Rank Math etkin görünmüyor; anahtar kelimeler yine kaydedilir ama Rank Math açılınca kullanılır.</p></div>';
        echo '<p style="max-width:820px">Odak anahtar kelimesi boş olan içeriklerde, başlıktan otomatik bir anahtar kelime üretilir: “İndir, PDF, Online Çöz, 2026-2027” gibi ekler atılır, başlığın asıl kısmı alınır. Dosyalarda kategori adı ikinci anahtar kelime olarak eklenir. <b>Sizin elle yazdığınız anahtar kelimelere dokunulmaz.</b></p>';
        echo '<form method="post">'; wp_nonce_field('osc_rm_ayar');
        echo '<table class="form-table"><tr><th>Otomatik doldur</th><td><label><input type="checkbox" name="acik" value="1"' . checked($a['acik'], 1, false) . '> Yeni yayımlanan içeriklerde boşsa doldur (her gün eksik kalanlar da tamamlanır)</label></td></tr>';
        echo '<tr><th>İçerik türleri</th><td>' . implode('<br>', array_map(function ($k, $v) use ($a) { return '<label><input type="checkbox" name="turler[]" value="' . $k . '"' . checked(in_array($k, (array) $a['turler'], true), true, false) . '> ' . esc_html($v) . '</label>'; }, array_keys($adlar), $adlar)) . '</td></tr>';
        echo '<tr><th>İkinci anahtar kelime</th><td><label><input type="checkbox" name="kategori" value="1"' . checked($a['kategori'], 1, false) . '> Dosyalarda kategori adını ikinci anahtar kelime olarak ekle</label></td></tr></table>';
        echo '<p><button class="button button-primary" name="osc_rm_kaydet" value="1">Kaydet</button></p></form>';
        echo '<h2>Eski içerikler</h2><p>Odak anahtar kelimesi boş yayımlanmış içerik: <b id="osc-rm-kalan">' . number_format_i18n($eksik) . '</b></p>';
        echo '<p><button class="button button-primary" id="osc-rm-bas"' . ($eksik ? '' : ' disabled') . '>Hepsini otomatik doldur</button> <span id="osc-rm-durum" style="margin-left:8px;font-weight:600"></span></p>';
        $ornek = self::eksik_sorgu(12);
        if ($ornek) { echo '<h3>Önizleme (ilk 12)</h3><table class="widefat striped" style="max-width:1000px"><thead><tr><th>Başlık</th><th>Üretilecek anahtar kelime</th></tr></thead><tbody>'; foreach ($ornek as $id) echo '<tr><td><a href="' . esc_url(get_edit_post_link($id)) . '">' . esc_html(get_the_title($id)) . '</a></td><td><code>' . esc_html(str_replace(',', ', ', self::oneri($id))) . '</code></td></tr>'; echo '</tbody></table>'; }
        echo '<script>(function(){var b=document.getElementById("osc-rm-bas"),d=document.getElementById("osc-rm-durum"),k=document.getElementById("osc-rm-kalan"),top=0;if(!b)return;b.onclick=function(){b.disabled=true;(function adim(){var f=new FormData();f.append("action","osc_rm_toplu");f.append("nonce",' . wp_json_encode(wp_create_nonce('osc_rm')) . ');fetch(ajaxurl,{method:"POST",body:f,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){if(!j.success){d.textContent=j.data||"Hata";b.disabled=false;return}top+=j.data.yapilan;k.textContent=j.data.kalan.toLocaleString("tr-TR");d.textContent=top.toLocaleString("tr-TR")+" içerik dolduruldu…";if(j.data.kalan>0&&j.data.yapilan>0)adim();else d.textContent="Bitti ✓ "+top.toLocaleString("tr-TR")+" içeriğe anahtar kelime eklendi.";}).catch(function(){d.textContent="Bağlantı hatası, tekrar deneyin.";b.disabled=false})})()}})();</script></div>';
    }
}
OSC_RM_Anahtar::kur();
}

/* =====================================================================
 * Okul adı: yazılı dosyalarında ziyaretçinin yazdığı okul adını
 * ZIP içindeki Word belgelerinin ilgili yerine işleyip indirtir
 * ===================================================================== */
if (!class_exists('OSC_Okul')) {
class OSC_Okul {
    // okul türünü bitiren kelime; öncesindeki "İmam Hatip", "Anadolu" gibi kısımlar okul adıyla birlikte değiştirilir
    const TUR = '(?:ORTAOKULU|Ortaokulu|ortaokulu|LİSESİ|Lisesi|lisesi|İLKOKULU|İlkokulu|ilkokulu|OKULU|Okulu|okulu|KOLEJİ|Koleji|koleji)(?![\p{L}])';
    static function kur() {
        add_action('wp_ajax_osc_okul_indir', array(__CLASS__, 'indir'));
        add_action('wp_ajax_nopriv_osc_okul_indir', array(__CLASS__, 'indir'));
        add_action('wp_dashboard_setup', array(__CLASS__, 'pano'));
    }
    public static $ustte = false;
    // kullanım sayacı (okul adları kaydedilmez, yalnız sayılar tutulur)
    static function say($pid, $tur) {
        $s = get_option('osc_okul_sayac'); if (!is_array($s)) $s = array('top' => 0, 'yerine' => 0, 'ustte' => 0, 'ay' => array(), 'dosya' => array());
        $s['top']++; $s[$tur] = (int) ($s[$tur] ?? 0) + 1;
        $ay = wp_date('Y-m'); $s['ay'][$ay] = (int) ($s['ay'][$ay] ?? 0) + 1; $s['ay'] = array_slice($s['ay'], -12, 12, true);
        $s['dosya'][$pid] = (int) ($s['dosya'][$pid] ?? 0) + 1; arsort($s['dosya']); $s['dosya'] = array_slice($s['dosya'], 0, 50, true);
        update_option('osc_okul_sayac', $s, false);
    }
    // Yönetim paneli ana sayfasında yalnız yöneticilerin gördüğü kutu
    static function pano() {
        if (!current_user_can('manage_options')) return;
        wp_add_dashboard_widget('osc_okul_pano', '🏫 Okul adıyla indirme', function () {
            $s = get_option('osc_okul_sayac'); $s = is_array($s) ? $s : array('top' => 0, 'yerine' => 0, 'ustte' => 0, 'ay' => array(), 'dosya' => array());
            $ay = wp_date('Y-m');
            echo '<p style="font-size:14px">Toplam <b style="font-size:20px">' . number_format_i18n($s['top']) . '</b> indirme · Bu ay <b>' . number_format_i18n((int) ($s['ay'][$ay] ?? 0)) . '</b></p>';
            echo '<p style="color:#555">Dosyadaki okul adının yerine yazılan: <b>' . number_format_i18n((int) $s['yerine']) . '</b> · Okul adı bulunamayıp en üste eklenen: <b>' . number_format_i18n((int) $s['ustte']) . '</b></p>';
            if ($s['ay']) { echo '<table class="widefat striped" style="margin:8px 0"><tbody>'; foreach (array_reverse($s['ay'], true) as $k => $v) echo '<tr><td>' . esc_html(date_i18n('F Y', strtotime($k . '-01'))) . '</td><td style="text-align:right"><b>' . number_format_i18n($v) . '</b></td></tr>'; echo '</tbody></table>'; }
            if ($s['dosya']) { echo '<p style="margin:12px 0 4px"><b>En çok kullanılan dosyalar</b></p><ol style="margin:0 0 0 18px">'; foreach (array_slice($s['dosya'], 0, 5, true) as $id => $v) echo '<li><a href="' . esc_url(get_permalink($id)) . '" target="_blank">' . esc_html(get_the_title($id)) . '</a> — ' . number_format_i18n($v) . '</li>'; echo '</ol>'; }
            echo '<p style="color:#888;font-size:12px;margin-top:10px">Yazılan okul adları kaydedilmez, yalnız sayılar tutulur. Bu kutuyu sadece yöneticiler görür.</p>';
        });
    }
    // satırların birinde okul adı alanı var mı?
    static function alan_var($satirlar) {
        foreach ((array) $satirlar as $s) { $t = is_array($s) ? (string) $s[0] : (string) $s; if (self::eslesme($t)) return true; }
        return false;
    }
    // [başlangıç baytı, uzunluk, tür] — tür: 'nokta' (……… ORTAOKULU) ya da 'ad' (YILI ATATÜRK ORTAOKULU)
    static function eslesme($t) {
        // "……… İMAM HATİP ORTAOKULU" → noktalar ve okul türü birlikte
        if (preg_match('/[\.…_]{3,}[\s\.…_]*(?:\p{L}+\s+){0,5}?' . self::TUR . '/u', $t, $m, PREG_OFFSET_CAPTURE)) return array($m[0][1], strlen($m[0][0]), 'nokta');
        // "… YILI MEHMET AKİF ERSOY İMAM HATİP LİSESİ" → okulun adı ve türü birlikte
        if (preg_match('/(?:YILI|Yılı|yılı)\s*:?\s+\K[^\.…_\d\s][^\.…_]{1,90}?' . self::TUR . '/u', $t, $m, PREG_OFFSET_CAPTURE)) return array($m[0][1], strlen($m[0][0]), 'ad');
        // "OCAKLAR ANADOLU LİSESİ 2021-2022 EĞİTİM ÖĞRETİM YILI …" → satır başındaki okul adı
        if (preg_match('/^\s*\K[^\.…_\s:\d][^\.…_:]{1,90}?' . self::TUR . '(?=\s+(?:20\d{2}\s*[-–\/ ]\s*20\d{2}|EĞİTİM|Eğitim))/u', $t, $m, PREG_OFFSET_CAPTURE) && count(preg_split('/\s+/u', trim($m[0][0]))) <= 10) return array($m[0][1], strlen($m[0][0]), 'bas');
        // satırda yalnızca okul adı varsa ("SGAHAHA LİSESİ", "Atatürk Ortaokulu"): satırın tamamı
        if (preg_match('/^\s*\K[^\.…_\s:][^\.…_:]{1,90}?' . self::TUR . '(?=[\s\.]*$)/u', $t, $m, PREG_OFFSET_CAPTURE) && count(preg_split('/\s+/u', trim($m[0][0]))) <= 10 && !preg_match('/SINIF|Sınıf|sınıf|DERS|Ders|SINAV|Sınav|YAZILI|Yazılı/u', $m[0][0])) return array($m[0][1], strlen($m[0][0]), 'satir');
        return null;
    }
    static function buyuk($s) { return mb_strtoupper(strtr($s, array('i' => 'İ', 'ı' => 'I')), 'UTF-8'); }
    static function temizle($ad) {
        $ad = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) $ad)));
        $ad = preg_replace('/[^\p{L}\p{N} \.\'\-]/u', '', $ad);
        $ad = trim(preg_replace('/\s+' . self::TUR . '\s*$/u', '', $ad));
        $ad = trim(preg_replace('/\s+(ortaokulu|lisesi|ilkokulu|okulu)\s*$/iu', '', $ad));
        return mb_substr($ad, 0, 80, 'UTF-8');
    }
    // bir Word XML'inde paragraf paragraf değiştirir (Word yazıyı parçalara bölse bile)
    static function xml_isle($xml, $ad, &$say) {
        if ($xml === '' || strpos($xml, '<w:t') === false) return $xml;
        $d = new DOMDocument(); $eski = libxml_use_internal_errors(true);
        if (!$d->loadXML($xml, LIBXML_NONET | LIBXML_PARSEHUGE)) { libxml_use_internal_errors($eski); return $xml; }
        libxml_use_internal_errors($eski); $d->encoding = 'UTF-8';
        $W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main'; $deg = false;
        foreach ($d->getElementsByTagNameNS($W, 'p') as $p) {
            // yalnız bu paragrafa ait yazılar (içindeki metin kutularının paragrafları ayrıca ele alınır)
            $tl = array(); foreach ($p->getElementsByTagNameNS($W, 't') as $t) { $u = $t->parentNode; while ($u && !($u->localName === 'p' && $u->namespaceURI === $W)) $u = $u->parentNode; if ($u === $p) $tl[] = $t; }
            if (!$tl) continue;
            $tam = ''; foreach ($tl as $t) $tam .= $t->textContent;
            $e = self::eslesme($tam); if (!$e) continue;
            list($bas, $uz, $tur) = $e;
            $ust = preg_replace('/[^\p{L}]/u', '', $tam); $buyuk = $ust !== '' && self::buyuk($ust) === $ust;
            $yeni = $buyuk ? self::buyuk($ad) : $ad;
            $son = $bas + $uz; $pos = 0; $kondu = false;
            foreach ($tl as $t) {
                $x = $t->textContent; $n = strlen($x); $a = $pos; $b = $pos + $n; $pos = $b;
                if ($b <= $bas || $a >= $son) continue;
                $on = $a < $bas ? substr($x, 0, $bas - $a) : '';
                $arka = $b > $son ? substr($x, $son - $a) : '';
                $t->nodeValue = '';
                $t->appendChild($d->createTextNode($on . ($kondu ? '' : $yeni) . $arka));
                $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
                $kondu = true;
            }
            if ($kondu) { $say++; $deg = true; }
        }
        return $deg ? $d->saveXML() : $xml;
    }
    // okul adı alanı olmayan belgelere en üste ortalı, kalın bir satır ekler
    static function basa_ekle($xml, $tam) {
        $d = new DOMDocument(); $eski = libxml_use_internal_errors(true);
        if (!$d->loadXML($xml, LIBXML_NONET | LIBXML_PARSEHUGE)) { libxml_use_internal_errors($eski); return $xml; }
        libxml_use_internal_errors($eski); $d->encoding = 'UTF-8';
        $W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $body = $d->getElementsByTagNameNS($W, 'body')->item(0); if (!$body) return $xml;
        $p = $d->createElementNS($W, 'w:p'); $pp = $d->createElementNS($W, 'w:pPr');
        $sp = $d->createElementNS($W, 'w:spacing'); $sp->setAttributeNS($W, 'w:after', '120'); $pp->appendChild($sp);
        $jc = $d->createElementNS($W, 'w:jc'); $jc->setAttributeNS($W, 'w:val', 'center'); $pp->appendChild($jc); $p->appendChild($pp);
        $r = $d->createElementNS($W, 'w:r'); $rp = $d->createElementNS($W, 'w:rPr'); $rp->appendChild($d->createElementNS($W, 'w:b'));
        $sz = $d->createElementNS($W, 'w:sz'); $sz->setAttributeNS($W, 'w:val', '24'); $rp->appendChild($sz); $r->appendChild($rp);
        $t = $d->createElementNS($W, 'w:t'); $t->appendChild($d->createTextNode(self::buyuk($tam))); $r->appendChild($t); $p->appendChild($r);
        $body->insertBefore($p, $body->firstChild);
        return $d->saveXML();
    }
    static function docx_isle($veri, $ad, &$say, $tam = '') {
        $tmp = tempnam(get_temp_dir(), 'osk'); file_put_contents($tmp, $veri);
        $z = new ZipArchive(); $c = 0;
        if ($z->open($tmp) === true) {
            for ($i = 0; $i < $z->numFiles; $i++) {
                $n = $z->getNameIndex($i);
                if (!preg_match('#^word/(document|header\d*|footer\d*)\.xml$#', $n)) continue;
                $x = (string) $z->getFromIndex($i); $y = self::xml_isle($x, $tam !== '' ? $tam : $ad, $c);
                if ($y !== $x) $z->addFromString($n, $y);
            }
            if (!$c && $tam !== '' && ($x = (string) $z->getFromName('word/document.xml')) !== '') {
                $y = self::basa_ekle($x, $tam); if ($y !== $x) { $z->addFromString('word/document.xml', $y); $c = 1; self::$ustte = true; }
            }
            $z->close();
        }
        $say += $c; $out = $c ? (string) file_get_contents($tmp) : $veri; @unlink($tmp);
        return $out;
    }
    // "Atatürk" → "Atatürk Ortaokulu" (türü başlıktaki sınıftan tahmin eder; yazılmışsa olduğu gibi kalır)
    static function tam_ad($ham, $ad, $pid) {
        $ham = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N} \.\'\-]/u', '', wp_strip_all_tags((string) $ham))));
        if (preg_match('/\b(ortaokulu|lisesi|ilkokulu|okulu|kolej[i]?|koleji)\s*$/iu', $ham) || preg_match('/' . self::TUR . '\s*$/u', $ham)) return mb_substr($ham, 0, 80, 'UTF-8');
        $t = mb_strtolower(strtr(get_the_title($pid), array('I' => 'ı', 'İ' => 'i')), 'UTF-8');
        $sn = preg_match('/(\d{1,2})\s*\.?\s*sınıf/u', $t, $m) ? (int) $m[1] : 0;
        $tur = $sn >= 9 ? 'Lisesi' : ($sn >= 1 && $sn <= 4 ? 'İlkokulu' : 'Ortaokulu');
        return $ad . ' ' . $tur;
    }
    static function yol($pid) {
        $f = function_exists('get_field') ? get_field('boyut', $pid) : get_post_meta($pid, 'boyut', true);
        $id = is_array($f) ? (int) ($f['ID'] ?? 0) : (is_numeric($f) ? (int) $f : 0);
        if ($id && ($p = get_attached_file($id)) && file_exists($p)) return $p;
        $url = is_array($f) ? (string) ($f['url'] ?? '') : (string) $f;
        if ($url === '') return '';
        $up = wp_upload_dir(); $b = preg_replace('#^https?:#', '', $up['baseurl']); $u = preg_replace('#^https?:#', '', strtok($url, '?'));
        if (strpos($u, $b) !== 0) return '';
        $p = realpath($up['basedir'] . rawurldecode(substr($u, strlen($b))));
        return ($p && strpos($p, realpath($up['basedir'])) === 0 && is_file($p)) ? $p : '';
    }
    static function indir() {
        $pid = absint($_POST['pid'] ?? 0); $ad = self::temizle(wp_unslash($_POST['okul'] ?? '')); $tam = self::tam_ad(wp_unslash($_POST['okul'] ?? ''), $ad, $pid);
        $geri = $pid ? get_permalink($pid) : home_url('/');
        if (!$pid || get_post_status($pid) !== 'publish' || mb_strlen($ad, 'UTF-8') < 2) { wp_safe_redirect($geri); exit; }
        // kötüye kullanım sınırı: IP başına 10 dakikada 20 indirme
        $ip = md5(class_exists('OSC_Tk') && method_exists('OSC_Tk', 'ip') ? OSC_Tk::ip() : (string) ($_SERVER['REMOTE_ADDR'] ?? '')); $k = 'osc_okul_' . $ip; $s = (int) get_transient($k);
        if ($s >= 20) wp_die('Çok fazla deneme yaptın. Birkaç dakika sonra tekrar dene.', 'Soruindir', array('response' => 429, 'back_link' => true));
        set_transient($k, $s + 1, 10 * MINUTE_IN_SECONDS);
        $yol = self::yol($pid); if (!$yol || filesize($yol) > 60 * MB_IN_BYTES) { wp_safe_redirect($geri); exit; }
        $ext = strtolower(pathinfo($yol, PATHINFO_EXTENSION)); $say = 0;
        if ($ext === 'docx') { $veri = self::docx_isle((string) file_get_contents($yol), $ad, $say, $tam); }
        elseif ($ext === 'zip' && class_exists('ZipArchive')) {
            $tmp = tempnam(get_temp_dir(), 'osz'); copy($yol, $tmp); $z = new ZipArchive();
            if ($z->open($tmp) === true) {
                for ($i = 0; $i < $z->numFiles; $i++) {
                    $st = $z->statIndex($i);
                    if (!preg_match('/\.docx$/i', $st['name']) || $st['size'] > 30 * MB_IN_BYTES || strpos($st['name'], '__MACOSX') !== false) continue;
                    $x = (string) $z->getFromIndex($i); $y = self::docx_isle($x, $ad, $say, $tam);
                    if ($y !== $x) $z->addFromString($st['name'], $y);
                }
                $z->close();
            }
            $veri = (string) file_get_contents($tmp); @unlink($tmp);
        } else { $veri = (string) file_get_contents($yol); }
        $dosya = sanitize_file_name(pathinfo($yol, PATHINFO_FILENAME) . ($say ? '-' . remove_accents($ad) : '') . '.' . $ext);
        if ($say) self::say($pid, self::$ustte ? 'ustte' : 'yerine');
        // başka bir dosyanın bastığı çıktı (ör. BOM karakteri) ZIP'i bozmasın
        while (ob_get_level()) @ob_end_clean();
        @ini_set('zlib.output_compression', 'Off');
        nocache_headers(); header('X-LiteSpeed-Cache-Control: no-cache');
        header('Content-Type: ' . ($ext === 'zip' ? 'application/zip' : 'application/octet-stream'));
        header('Content-Disposition: attachment; filename="' . $dosya . '"');
        header('Content-Length: ' . strlen($veri));
        header('X-Robots-Tag: noindex');
        echo $veri; exit;
    }
}
OSC_Okul::kur();
}

/* =====================================================================
 * XML-RPC kapalı: botların toplu şifre denemesi (system.multicall) için
 * kullandığı eski arayüz. Sitede bunu kullanan bir eklenti yok.
 * ===================================================================== */
if (!function_exists('osc_xmlrpc_kapat')) {
    function osc_xmlrpc_kapat() {
        if (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST && !apply_filters('osc_xmlrpc_acik', false)) {
            status_header(403); header('Content-Type: text/plain; charset=UTF-8'); echo 'XML-RPC kapalı.'; exit;
        }
    }
    osc_xmlrpc_kapat();
    add_filter('xmlrpc_enabled', '__return_false');
    add_filter('xmlrpc_methods', function () { return array(); });
    add_filter('wp_headers', function ($h) { unset($h['X-Pingback']); return $h; });
    remove_action('wp_head', 'rsd_link');
}

/* =====================================================================
 * Dosya önizlemesi: ZIP içindeki Word/PDF'nin ilk sayfasının gerçek
 * görüntüsü. Görüntü yöneticinin tarayıcısında bir kez çizilir, sunucuya
 * JPG olarak kaydedilir; ziyaretçiler hazır resmi görür.
 * ===================================================================== */
if (!class_exists('OSC_Onizleme')) {
class OSC_Onizleme {
    const KLASOR = 'soruindir-onizleme';
    static function kur() {
        add_action('wp_ajax_osc_onizleme_kaynak', array(__CLASS__, 'kaynak'));
        add_action('wp_ajax_osc_onizleme_kaydet', array(__CLASS__, 'kaydet'));
        add_action('wp_ajax_osc_onizleme_liste', array(__CLASS__, 'liste'));
        add_action('admin_menu', function () { add_management_page('Dosya önizlemeleri', 'Dosya önizlemeleri', 'edit_others_posts', 'osc-onizleme', array(__CLASS__, 'sayfa')); });
    }
    static function yol($pid) { return class_exists('OSC_Okul') ? (string) OSC_Okul::yol($pid) : ''; }
    static function anahtar($pid) { $y = self::yol($pid); return $y ? md5($y . '|' . @filemtime($y) . '|' . @filesize($y)) : ''; }
    /** Güncel önizleme resminin adresi (yoksa boş) */
    static function resim($pid) {
        $m = get_post_meta($pid, '_sxd_resim', true);
        if (!is_array($m) || empty($m['url']) || empty($m['k'])) return '';
        return hash_equals((string) $m['k'], self::anahtar($pid)) ? (string) $m['url'] : '';
    }
    /** Önizlenecek belge: ZIP'teki ilk Word, yoksa ilk PDF */
    static function belge($pid) {
        $y = self::yol($pid); if (!$y || filesize($y) > 80 * MB_IN_BYTES) return null;
        $ext = strtolower(pathinfo($y, PATHINFO_EXTENSION));
        if ($ext === 'docx' || $ext === 'pdf') return array($ext, (string) file_get_contents($y));
        if ($ext !== 'zip' || !class_exists('ZipArchive')) return null;
        $z = new ZipArchive(); if ($z->open($y) !== true) return null;
        $docx = -1; $pdf = -1;
        for ($i = 0; $i < $z->numFiles && $i < 300; $i++) {
            $st = $z->statIndex($i); $n = (string) $st['name']; $b = basename($n);
            if (substr($n, -1) === '/' || strpos($n, '__MACOSX') !== false || strpos($b, '~$') === 0 || strpos($b, '.') === 0 || $st['size'] > 40 * MB_IN_BYTES) continue;
            if ($docx < 0 && preg_match('/\.docx$/i', $n)) $docx = $i;
            if ($pdf < 0 && preg_match('/\.pdf$/i', $n)) $pdf = $i;
        }
        $sec = $docx >= 0 ? array('docx', $docx) : ($pdf >= 0 ? array('pdf', $pdf) : null);
        $out = $sec ? array($sec[0], (string) $z->getFromIndex($sec[1])) : null;
        $z->close();
        return $out;
    }
    static function kaynak() {
        $pid = absint($_GET['pid'] ?? 0);
        if (!$pid || !current_user_can('edit_post', $pid)) { status_header(403); exit; }
        $b = self::belge($pid); if (!$b || $b[1] === '') { status_header(404); exit; }
        while (ob_get_level()) @ob_end_clean();
        nocache_headers();
        header('Content-Type: ' . ($b[0] === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'));
        header('X-Osc-Tur: ' . $b[0]);
        header('Content-Length: ' . strlen($b[1]));
        echo $b[1]; exit;
    }
    static function kaydet() {
        check_ajax_referer('osc_onizleme');
        $pid = absint($_POST['pid'] ?? 0);
        if (!$pid || !current_user_can('edit_post', $pid)) wp_send_json_error('Yetki yok', 403);
        $veri = (string) ($_POST['resim'] ?? '');
        if (strpos($veri, 'data:image/jpeg;base64,') !== 0) wp_send_json_error('Geçersiz resim');
        $bin = base64_decode(substr($veri, 23), true);
        if ($bin === false || strlen($bin) < 2000 || strlen($bin) > 2 * MB_IN_BYTES) wp_send_json_error('Resim boyutu uygun değil');
        $bilgi = @getimagesizefromstring($bin);
        if (!$bilgi || $bilgi[2] !== IMAGETYPE_JPEG) wp_send_json_error('Resim okunamadı');
        $k = self::anahtar($pid); if (!$k) wp_send_json_error('Dosya bulunamadı');
        $up = wp_upload_dir(); $dir = trailingslashit($up['basedir']) . self::KLASOR;
        if (!wp_mkdir_p($dir)) wp_send_json_error('Klasör oluşturulamadı');
        if (!file_exists($dir . '/index.html')) @file_put_contents($dir . '/index.html', '');
        foreach ((array) glob($dir . '/' . $pid . '-*.jpg') as $eski) @unlink($eski);
        $ad = $pid . '-' . substr($k, 0, 10) . '.jpg';
        if (!@file_put_contents($dir . '/' . $ad, $bin)) wp_send_json_error('Kaydedilemedi');
        $url = trailingslashit($up['baseurl']) . self::KLASOR . '/' . $ad;
        update_post_meta($pid, '_sxd_resim', array('url' => $url, 'k' => $k, 'w' => (int) $bilgi[0], 'h' => (int) $bilgi[1]));
        do_action('litespeed_purge_post', $pid);
        wp_send_json_success(array('url' => $url));
    }
    /** Önizlemesi olmayan yazılar (toplu oluşturma için) */
    static function liste() {
        check_ajax_referer('osc_onizleme');
        if (!current_user_can('edit_others_posts')) wp_send_json_error('Yetki yok', 403);
        $ofs = absint($_POST['ofs'] ?? 0); $adet = 60;
        $ids = get_posts(array('post_type' => 'post', 'post_status' => 'publish', 'fields' => 'ids', 'numberposts' => $adet, 'offset' => $ofs, 'orderby' => 'date', 'order' => 'DESC', 'meta_query' => array(array('key' => 'boyut', 'compare' => 'EXISTS'), array('key' => 'boyut', 'value' => '', 'compare' => '!='))));
        $eksik = array();
        foreach ($ids as $id) if (!self::resim($id) && preg_match('/\.(zip|docx|pdf)$/i', self::yol($id))) $eksik[] = array('id' => $id, 'baslik' => get_the_title($id));
        wp_send_json_success(array('eksik' => $eksik, 'sonraki' => count($ids) < $adet ? 0 : $ofs + $adet));
    }
    /** Tarayıcıda çizim yapan betik (yalnız yöneticilere basılır) */
    static function betik() {
        static $basildi = false; if ($basildi) return ''; $basildi = true;
        $ajax = esc_url(admin_url('admin-ajax.php')); $n = wp_create_nonce('osc_onizleme');
        return '<link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin><link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin><script>window.OSCON=window.OSCON||(function(){var A="' . $ajax . '",N="' . $n . '",L={jszip:"https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js",docx:"https://cdn.jsdelivr.net/npm/docx-preview@0.3/dist/docx-preview.min.js",h2c:"https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js",pdf:"https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js",pdfw:"https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js"},Y={};
function js(u){return Y[u]||(Y[u]=new Promise(function(ok,no){var s=document.createElement("script");s.src=u;s.onload=ok;s.onerror=function(){no(new Error("Kütüphane yüklenemedi: "+u))};document.head.appendChild(s)}))}
async function pdfCiz(buf){await js(L.pdf);pdfjsLib.GlobalWorkerOptions.workerSrc=L.pdfw;var d=await pdfjsLib.getDocument({data:buf}).promise,p=await d.getPage(1),v1=p.getViewport({scale:1}),v=p.getViewport({scale:900/v1.width}),c=document.createElement("canvas");c.width=Math.round(v.width);c.height=Math.round(v.height);var x=c.getContext("2d");x.fillStyle="#fff";x.fillRect(0,0,c.width,c.height);await p.render({canvasContext:x,viewport:v}).promise;return c}
function docxHazir(){return Promise.all([js(L.jszip).then(function(){return js(L.docx)}),js(L.h2c)])}
async function docxCiz(buf){await docxHazir();var k=document.createElement("div");k.style.cssText="position:absolute;left:-12000px;top:0;width:1000px;background:#fff;";document.body.appendChild(k);try{await docx.renderAsync(buf,k,null,{inWrapper:false,breakPages:true,ignoreLastRenderedPageBreak:false,experimental:true,useBase64URL:true,renderHeaders:true,renderFooters:false});await new Promise(function(r){setTimeout(r,120)});var s=k.querySelector("section.docx")||k;var w=s.offsetWidth||794,h=Math.min(s.scrollHeight||1123,Math.round(w*1.414));return await html2canvas(s,{backgroundColor:"#ffffff",scale:Math.max(1,900/w),imageTimeout:4000,useCORS:true,logging:false,width:w,height:h,windowWidth:Math.max(1200,w+100)})}finally{k.remove()}}
function pdfHazir(){return js(L.pdf).then(function(){pdfjsLib.GlobalWorkerOptions.workerSrc=L.pdfw;try{var l=document.createElement("link");l.rel="prefetch";l.href=L.pdfw;document.head.appendChild(l)}catch(e){}})}
async function olustur(pid,ipucu,hemen){var on=(ipucu==="pdf"?pdfHazir():docxHazir()).catch(function(){});var r=await fetch(A+"?action=osc_onizleme_kaynak&pid="+pid,{credentials:"same-origin"});if(!r.ok)throw new Error("Dosya alınamadı ("+r.status+")");var tur=r.headers.get("X-Osc-Tur"),buf=await r.arrayBuffer();await on;var c=tur==="pdf"?await pdfCiz(buf):await docxCiz(buf);var w=c.width,h=Math.min(c.height,Math.round(w*1.414)),o=document.createElement("canvas"),ow=Math.min(900,w);o.width=ow;o.height=Math.round(h*ow/w);var ox=o.getContext("2d");ox.fillStyle="#fff";ox.fillRect(0,0,o.width,o.height);ox.drawImage(c,0,0,w,h,0,0,o.width,o.height);var f=new FormData();f.append("action","osc_onizleme_kaydet");f.append("pid",pid);f.append("_wpnonce",N);var veri=o.toDataURL("image/jpeg",0.84);if(typeof hemen==="function")try{hemen(veri)}catch(e){}f.append("resim",veri);var s=await fetch(A,{method:"POST",body:f,credentials:"same-origin"}),j=await s.json();if(!j.success)throw new Error(j.data||"Kaydedilemedi");return j.data.url}
return {olustur:olustur,ajax:A,nonce:N}})();</script>';
    }
    static function sayfa() {
        echo '<div class="wrap"><h1>Dosya önizlemeleri</h1><p>İndirme kutusunda dosyanın <b>gerçek ilk sayfası</b> resim olarak görünür. Resim, ZIP içindeki ilk Word (yoksa PDF) dosyasından bir kez çizilip kaydedilir; ziyaretçiler hazır resmi görür. Yeni eklenen dosyaların resmi, yazıyı yönetici olarak açtığınızda kendiliğinden oluşur. Eski dosyalar için aşağıdaki düğmeyi kullanın; bu sayfa açık kaldığı sürece sırayla oluşturulur.</p>';
        echo '<p><button class="button button-primary" id="oscon-basla">Eksik önizlemeleri oluştur</button> <button class="button" id="oscon-dur" disabled>Durdur</button> <span id="oscon-durum" style="margin-left:10px"></span></p><ol id="oscon-log" style="max-height:420px;overflow:auto;background:#fff;border:1px solid #dcdcde;padding:10px 10px 10px 34px"></ol></div>';
        echo self::betik();
        echo '<script>(function(){var b=document.getElementById("oscon-basla"),d=document.getElementById("oscon-dur"),du=document.getElementById("oscon-durum"),lg=document.getElementById("oscon-log"),dur=false,tamam=0,hata=0;
function yaz(t,r){var li=document.createElement("li");li.innerHTML=t;if(r)li.style.color=r;lg.insertBefore(li,lg.firstChild)}
async function liste(ofs){var f=new FormData();f.append("action","osc_onizleme_liste");f.append("_wpnonce",OSCON.nonce);f.append("ofs",ofs);var r=await fetch(OSCON.ajax,{method:"POST",body:f,credentials:"same-origin"});return (await r.json()).data}
b.onclick=async function(){b.disabled=true;d.disabled=false;dur=false;var ofs=0;do{var l=await liste(ofs);for(var i=0;i<l.eksik.length&&!dur;i++){var e=l.eksik[i];du.textContent="Oluşturuluyor: "+e.baslik+" · tamam "+tamam+", hata "+hata;try{var u=await OSCON.olustur(e.id);tamam++;yaz("<a href=\""+u+"\" target=\"_blank\">"+e.baslik.replace(/</g,"&lt;")+"</a> ✓")}catch(x){hata++;yaz(e.baslik.replace(/</g,"&lt;")+" — "+x.message,"#b32d2e")}}ofs=l.sonraki}while(ofs&&!dur);du.textContent=(dur?"Durduruldu":"Bitti")+" · tamam "+tamam+", hata "+hata;b.disabled=false;d.disabled=true};
d.onclick=function(){dur=true;d.disabled=true}})();</script>';
    }
}
OSC_Onizleme::kur();
}
