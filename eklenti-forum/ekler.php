<?php
if (!defined('ABSPATH')) exit;

/* =========================================================
 * Forum ekleri:
 *  - sitenin diğer sayfalarında "Forumda konuşulanlar" kutusu
 *  - anasayfa "Forumda konuşulanlar" bölümü (SXF_Ek::anasayfa_html)
 *  - haftalık otomatik konu (site ekibi hesabıyla, açıkça)
 *  - haftalık "Forumda bu hafta" özet e-postası (isteğe bağlı)
 * ========================================================= */
class SXF_Ek {
    public static function kur() {
        add_action('get_footer', array(__CLASS__, 'alt_kutu'), 5);
        add_shortcode('forum_son_konular', array(__CLASS__, 'anasayfa_html'));
        add_action('sxf_gunluk', array(__CLASS__, 'gunluk'));
        add_action('init', function () {
            if (!wp_next_scheduled('sxf_gunluk')) { $t = new DateTime('tomorrow 10:05', wp_timezone()); wp_schedule_event($t->getTimestamp(), 'daily', 'sxf_gunluk'); }
        }, 30);
        add_action('admin_menu', function () { add_submenu_page('sxf-onay', 'Otomatik konular', 'Otomatik konular', 'manage_options', 'sxf-oto', array('SXF_Ek', 'a_oto')); }, 20);
        add_action('admin_init', array(__CLASS__, 'a_islem'));
    }

    /* ---------------- konu açma (site ekibi hesabıyla) ---------------- */
    public static function konu_ac($uid, $slug, $baslik, $icerik, $sabit = 0) {
        global $wpdb; $b = SXF::bolum_slug($slug); if (!$b || !$uid || !get_userdata($uid)) return 0;
        if ($wpdb->get_var($wpdb->prepare("SELECT id FROM " . SXF::t('konu') . " WHERE baslik=%s AND durum>=0", $baslik))) return 0;
        $tarih = SXF::simdi();
        $wpdb->insert(SXF::t('konu'), array('bolum' => $b->id, 'baslik' => $baslik, 'slug' => SXF::slug($baslik), 'uye' => $uid, 'tarih' => $tarih, 'son_tarih' => $tarih, 'son_uye' => $uid, 'sabit' => $sabit, 'durum' => 1));
        $kid = $wpdb->insert_id; if (!$kid) return 0;
        $wpdb->insert(SXF::t('mesaj'), array('konu' => $kid, 'bolum' => $b->id, 'uye' => $uid, 'icerik' => $icerik, 'tarih' => $tarih, 'durum' => 1));
        SXF::say_konu($kid); SXF::say_bolum($b->id); SXF::say_uye($uid); delete_transient('sxf_ist');
        return $kid;
    }

    /* ---------------- otomatik konular ---------------- */
    public static function ayar() { return wp_parse_args((array) get_option('sxf_oto', array()), array('acik' => 0, 'hafta' => 3, 'uye' => 0, 'kendi' => array(), 'kullanilan' => array(), 'uyarildi' => 0, 'yz' => 1)); }
    /** yapay zekâ kullanılabilir mi (Soru-Cevap › Yapay zekâ cevapları’ndaki ücretsiz anahtarlar) */
    public static function yz_var() { return class_exists('OSC_Sc_YZ') && method_exists('OSC_Sc_YZ', 'json_iste') && OSC_Sc_YZ::liste(); }
    private static function benzer($a, $l) { $a = mb_strtolower($a, 'UTF-8'); foreach ($l as $b) { similar_text($a, mb_strtolower($b, 'UTF-8'), $y); if ($y >= 72) return true; } return false; }
    /** yapay zekâyla yeni konu önerileri üretip kuyruğa ekler; eklenen sayı */
    public static function yz_uret($adet = 6) {
        if (!self::yz_var()) return 0; global $wpdb; @set_time_limit(240);
        $K = SXF::t('konu'); $bl = array_values(array_filter(SXF::bolumler(), function ($b) { return $b->ust && empty($b->kilitli); }));
        if (!$bl) return 0;
        // en az konusu olan bölümlerden başla
        $say = array(); foreach ($wpdb->get_results("SELECT bolum, COUNT(*) n FROM $K WHERE durum>=0 GROUP BY bolum") as $r) $say[(int) $r->bolum] = (int) $r->n;
        usort($bl, function ($a, $b) use ($say) { return (isset($say[$a->id]) ? $say[$a->id] : 0) - (isset($say[$b->id]) ? $say[$b->id] : 0); });
        $tum = $wpdb->get_col("SELECT baslik FROM $K WHERE durum>=0 ORDER BY id DESC LIMIT 400"); foreach (self::kuyruk() as $x) $tum[] = $x[1];
        $ay = array(1 => 'Ocak (1. dönem sonu, karne ve yarıyıl tatili)', 2 => 'Şubat (2. dönem başlangıcı)', 3 => 'Mart (2. dönem 1. yazılılar, LGS/YKS hazırlık)', 4 => 'Nisan (ara tatil, sınav hazırlığı)', 5 => 'Mayıs (2. dönem 2. yazılılar, yıl sonu)', 6 => 'Haziran (LGS ve YKS dönemi, karne, yaz tatili)', 7 => 'Temmuz (yaz tatili, tercih dönemi)', 8 => 'Ağustos (yeni öğretim yılına hazırlık)', 9 => 'Eylül (okulların açılışı, uyum haftası, planlar)', 10 => 'Ekim (1. dönem ilk yazılılar, veli toplantıları)', 11 => 'Kasım (ara tatil, 1. dönem yazılıları, Öğretmenler Günü)', 12 => 'Aralık (1. dönem 2. yazılılar, dönem sonu hazırlığı)');
        $n = 0; $a = self::ayar(); $deneme = 0;
        foreach ($bl as $i => $b) {
            if ($n >= $adet || $deneme >= $adet + 4) break; $deneme++;
            $ust = SXF::bolum((int) $b->ust); $son = $wpdb->get_col($wpdb->prepare("SELECT baslik FROM $K WHERE bolum=%d AND durum>=0 ORDER BY id DESC LIMIT 25", $b->id));
            $istem = "Türkiye’de öğretmenlerin, öğrencilerin ve velilerin kullandığı bir eğitim forumu için yeni bir tartışma konusu yaz.\n"
                . "Bölüm: " . $b->ad . ($ust ? ' (' . $ust->ad . ')' : '') . ($b->aciklama ? "\nBölüm açıklaması: " . $b->aciklama : '') . "\nTarih: " . wp_date('j') . ' ' . $ay[(int) wp_date('n')] . ' ' . wp_date('Y') . "\n"
                . ($son ? "Bu bölümde zaten açılmış konular (bunlara benzeyen konu YAZMA):\n- " . implode("\n- ", array_map(function ($x) { return mb_substr($x, 0, 90); }, $son)) . "\n" : '')
                . "Kurallar:\n- Bölüme ve döneme uygun, üyelerin deneyimini paylaşmak isteyeceği, pratik ve olumlu bir konu seç (ör. sınıf içi uygulama, materyal, ölçme-değerlendirme, ders çalışma yöntemi, veli iletişimi).\n- Güncel haber, tarih, istatistik, yönetmelik maddesi, kişi ya da kurum adı UYDURMA; doğruluğundan emin olmadığın bilgi verme. Siyaset ve tartışmalı gündem konularına girme.\n- Başlık 6–14 kelime, merak uyandıran ama abartısız; büyük harf ve emoji kullanma.\n- İçerik 60–130 kelime: konuyu kısaca aç, kendi küçük bir önerini ya da örneğini ver, sonda üyelere 1–2 soru sor. Samimi ama özenli Türkçe; ‘biz ekip olarak’ gibi ifadeler kullanma.\n- Gerekirse [b]kalın[/b] ve [list][*]madde[/list] kullanabilirsin; bağlantı ekleme.\n"
                . "Yalnızca şu JSON’u döndür: {\"baslik\": \"...\", \"icerik\": \"...\"}";
            $d = OSC_Sc_YZ::json_iste($istem);
            if (!$d) break;                                              // kota dolu / sağlayıcı yok
            $bs = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) ($d['baslik'] ?? '')))); $ic = trim(str_replace("\r", '', wp_strip_all_tags((string) ($d['icerik'] ?? ''))));
            $bs = rtrim($bs, '.'); $ic = preg_replace('/\*\*(.+?)\*\*/u', '[b]$1[/b]', $ic);
            $lb = mb_strlen($bs, 'UTF-8'); $li = mb_strlen($ic, 'UTF-8');
            if ($lb < 12 || $lb > 130 || $li < 150 || $li > 1600 || preg_match('#https?://|www\.|yapay zek|dil modeli#iu', $bs . ' ' . $ic) || !preg_match('/[çğışöü]/iu', $ic) || self::benzer($bs, $tum)) continue;
            $a = self::ayar(); $a['kendi'][] = array($b->slug, $bs, $ic, 1, 'yz'); $a['uyarildi'] = 0; update_option('sxf_oto', $a, false);
            $tum[] = $bs; $n++;
        }
        return $n;
    }
    /** sıradaki konular: önce yöneticinin eklediği konular, sonra hazır havuz */
    public static function kuyruk() {
        $a = self::ayar(); $k = array();
        foreach ((array) $a['kendi'] as $x) $k[] = $x;
        foreach (SXF_Otomatik::havuz() as $x) if (!in_array(md5($x[1]), (array) $a['kullanilan'], true)) $k[] = $x;
        return $k;
    }
    public static function gun_uygun($n) { $g = (int) wp_date('N'); $plan = array(1 => array(1), 2 => array(1, 4), 3 => array(1, 3, 5), 4 => array(1, 2, 4, 5), 5 => array(1, 2, 3, 4, 5)); return in_array($g, isset($plan[$n]) ? $plan[$n] : $plan[3], true); }
    public static function siradaki_ac() {
        $a = self::ayar(); $uid = (int) $a['uye']; if (!$uid || !get_userdata($uid)) return 0;
        foreach (self::kuyruk() as $x) {
            global $wpdb; $kendi = !empty($x[3]); $kid = 0;
            $var = $wpdb->get_var($wpdb->prepare("SELECT id FROM " . SXF::t('konu') . " WHERE baslik=%s AND durum>=0", $x[1]));
            if (!$var) $kid = self::konu_ac($uid, $x[0], $x[1], $x[2]);
            if ($kendi) array_shift($a['kendi']); else $a['kullanilan'][] = md5($x[1]);
            update_option('sxf_oto', $a, false);
            if (!$var && !empty($kid)) return $kid;
        }
        return 0;
    }
    public static function gunluk() {
        $a = self::ayar();
        if ($a['acik'] && self::gun_uygun((int) $a['hafta'])) {
            $son = get_option('sxf_oto_son'); if ($son !== wp_date('Y-m-d')) { update_option('sxf_oto_son', wp_date('Y-m-d'), false); self::siradaki_ac(); }
            $kalan = count(self::kuyruk());
            if ($kalan <= 4 && $a['yz'] && self::yz_var() && get_option('sxf_oto_yz_son') !== wp_date('Y-m-d')) { update_option('sxf_oto_yz_son', wp_date('Y-m-d'), false); $kalan += self::yz_uret(6); $a = self::ayar(); }
            if ($kalan <= 3 && !$a['uyarildi']) { $a = self::ayar(); $a['uyarildi'] = 1; update_option('sxf_oto', $a, false); wp_mail(get_option('admin_email'), 'Forum: otomatik konu kuyruğu bitmek üzere', 'Otomatik açılacak ' . $kalan . ' konu kaldı. Yönetim panelinde Forum › Otomatik konular sayfasından yeni konu ekleyebilirsiniz: ' . admin_url('admin.php?page=sxf-oto')); }
        }
        if ((int) wp_date('N') === 1 && get_option('sxf_ozet_son') !== wp_date('o-W')) { update_option('sxf_ozet_son', wp_date('o-W'), false); self::haftalik_ozet(); }
    }
    /** haftalık özet: yalnızca profilinden isteyen üyelere */
    public static function haftalik_ozet() {
        global $wpdb; $l = $wpdb->get_results($wpdb->prepare("SELECT * FROM " . SXF::t('konu') . " WHERE durum=1 AND son_tarih>%s ORDER BY cevap DESC, goruntu DESC LIMIT 8", gmdate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS)));
        if (!$l) return; $metin = "Forumda bu hafta öne çıkan konular:\n\n";
        foreach ($l as $k) $metin .= '• ' . $k->baslik . ' (' . (int) $k->cevap . " cevap)\n  " . SXF::konu_url($k) . "\n\n";
        $metin .= "Foruma git: " . SXF::url() . "\n\nBu e-postayı almak istemiyorsanız forum profilinizden kapatabilirsiniz.";
        $uyeler = get_users(array('meta_key' => 'sxf_ozet', 'meta_value' => '1', 'fields' => array('ID', 'user_email'), 'number' => 2000));
        foreach ($uyeler as $u) if ($u->user_email) wp_mail($u->user_email, 'Forumda bu hafta – ' . get_bloginfo('name'), $metin . "\n" . SXF::uye_url($u->ID));
    }

    /* ---------------- yönetim: otomatik konular ---------------- */
    public static function a_islem() {
        if (empty($_POST['sxf_oto']) || !current_user_can('manage_options')) return; check_admin_referer('sxf_oto'); $a = self::ayar(); $i = sanitize_key($_POST['sxf_oto']);
        if (isset($_POST['uye'])) { $a['acik'] = empty($_POST['acik']) ? 0 : 1; $a['hafta'] = max(1, min(5, (int) $_POST['hafta'])); $a['uye'] = (int) $_POST['uye']; $a['yz'] = empty($_POST['yz']) ? 0 : 1; }
        if ($i === 'yz_uret') { update_option('sxf_oto', $a, false); $n = self::yz_uret(max(1, min(12, (int) ($_POST['adet'] ?? 6)))); wp_safe_redirect(admin_url('admin.php?page=sxf-oto&yz=' . $n)); exit; }
        if ($i === 'yeni_bolum') { update_option('sxf_oto', $a, false); $n = 0; foreach (SXF_Otomatik::sinif_konulari() as $x) if (self::konu_ac((int) $a['uye'], $x[0], $x[1], $x[2]) && ++$n) { $a = self::ayar(); $a['kullanilan'][] = md5($x[1]); update_option('sxf_oto', $a, false); } wp_safe_redirect(admin_url('admin.php?page=sxf-oto&yb=' . $n)); exit; }
        if ($i === 'ekle') { $b = SXF::bolum((int) $_POST['bolum']); $bs = mb_substr(trim(sanitize_text_field(wp_unslash($_POST['baslik'] ?? ''))), 0, 150); $ic = trim(sanitize_textarea_field(wp_unslash($_POST['icerik'] ?? '')));
            if ($b && $b->ust && mb_strlen($bs) >= 5 && mb_strlen($ic) >= 10) { $a['kendi'][] = array($b->slug, $bs, $ic, 1); $a['uyarildi'] = 0; } }
        if ($i === 'sil') { $n = (int) $_POST['n']; $q = self::kuyruk(); if (isset($q[$n])) { if (!empty($q[$n][3])) { array_splice($a['kendi'], $n, 1); } else $a['kullanilan'][] = md5($q[$n][1]); } }
        if ($i === 'sc_ayar') { $c = SXF_Sc::ayar(); $c['acik'] = empty($_POST['sc_acik']) ? 0 : 1; $c['hafta'] = max(1, min(5, (int) $_POST['sc_hafta'])); $c['uye'] = (int) $_POST['sc_uye']; update_option('sxf_sc', $c, false); wp_safe_redirect(admin_url('admin.php?page=sxf-oto&ok=1#sc')); exit; }
        if ($i === 'simdi') { update_option('sxf_oto', $a, false); $kid = self::siradaki_ac(); wp_safe_redirect(admin_url('admin.php?page=sxf-oto&acildi=' . (int) $kid)); exit; }
        update_option('sxf_oto', $a, false); wp_safe_redirect(admin_url('admin.php?page=sxf-oto&ok=1')); exit;
    }
    public static function a_oto() {
        $a = self::ayar(); $q = self::kuyruk(); $adminler = get_users(array('role__in' => array('administrator', 'editor'), 'number' => 50));
        echo '<div class="wrap"><h1>Otomatik konular</h1>' . (isset($_GET['ok']) ? '<div class="notice notice-success"><p>Kaydedildi.</p></div>' : '') . (isset($_GET['acildi']) ? '<div class="notice notice-' . ((int) $_GET['acildi'] ? 'success' : 'error') . '"><p>' . ((int) $_GET['acildi'] ? 'Konu açıldı. <a href="' . esc_url(SXF::url('son-mesajlar')) . '" target="_blank">Gör ↗</a>' : 'Konu açılamadı: önce konuları açacak hesabı seçip kaydedin.') . '</p></div>' : '');
        echo '<p>Açıksa sıradaki konu seçtiğiniz günlerde sabah 10 sularında, aşağıda seçtiğiniz hesabın adıyla kendiliğinden açılır. Konular forumda bu hesabın adı ve “Yönetici” etiketiyle görünür; başka üyeler adına konu ya da cevap yazılmaz. Önce sizin eklediğiniz ve yapay zekânın önerdiği konular, sonra hazır konular açılır. Hazır konular bitince, yapay zekâ açıksa kuyruk kendiliğinden yeni konularla dolar; kapalıysa kuyrukta 3 konu kalınca size e-posta gelir.</p>';
        echo '<form method="post" style="background:#fff;border:1px solid #c3c4c7;padding:4px 20px 12px;max-width:900px">'; wp_nonce_field('sxf_oto');
        echo '<table class="form-table"><tr><th>Otomatik konu</th><td><label><input type="checkbox" name="acik" value="1"' . checked($a['acik'], 1, false) . '> Açık</label></td></tr><tr><th>Haftada</th><td><select name="hafta">';
        $gun = array(1 => 'Pazartesi', 2 => 'Pazartesi, Perşembe', 3 => 'Pazartesi, Çarşamba, Cuma', 4 => 'Pzt, Salı, Perşembe, Cuma', 5 => 'Hafta içi her gün');
        foreach ($gun as $n => $g) echo '<option value="' . $n . '"' . selected($a['hafta'], $n, false) . '>' . $n . ' konu (' . $g . ')</option>';
        echo '</select></td></tr><tr><th>Yapay zekâ</th><td><label><input type="checkbox" name="yz" value="1"' . checked($a['yz'], 1, false) . '> Kuyruk azalınca yapay zekâyla yeni konu önerileri üret ve kuyruğa ekle</label><p class="description">' . (self::yz_var() ? '✓ Ücretsiz yapay zekâ anahtarları hazır. Kuyrukta 4 konu kalınca günde bir kez 6 yeni konu üretilir; bölüm, dönem (ör. yazılı haftaları) ve daha önce açılan konular dikkate alınır, benzer başlıklar elenir. Konular açılmadan önce aşağıdaki listede görünür; beğenmediğinizi “Kuyruktan çıkarın”.' : '⚠ Ücretsiz yapay zekâ anahtarı yok. <a href="' . esc_url(admin_url('edit.php?post_type=osc_soru&page=osc-sc-yz')) . '">Soru-Cevap › Yapay zekâ cevapları</a> sayfasında anahtar girince bu özellik çalışır (aynı anahtarlar kullanılır).') . '</p></td></tr><tr><th>Konuları açan hesap</th><td><select name="uye"><option value="0">— Seçin —</option>';
        foreach ($adminler as $u) echo '<option value="' . (int) $u->ID . '"' . selected($a['uye'], $u->ID, false) . '>' . esc_html($u->display_name . ' (' . $u->user_login . ')') . '</option>';
        echo '</select><p class="description">Görünen adı “Soruindir Ekibi” olan bir yönetici hesabı önerilir (Kullanıcılar › Profil › Herkese açık görünen ad).</p></td></tr></table><p><button class="button button-primary" name="sxf_oto" value="ayar">Kaydet</button> <button class="button" name="sxf_oto" value="simdi">Sıradaki konuyu şimdi aç</button> <button class="button" name="sxf_oto" value="yz_uret" onclick="this.textContent=\'Üretiliyor… (1–2 dk)\'"' . (self::yz_var() ? '' : ' disabled') . '>🤖 Yapay zekâyla 6 konu üret</button> <button class="button" name="sxf_oto" value="yeni_bolum" onclick="return confirm(\'Sınıf Sınıf Paylaşım bölümlerine ' . count(SXF_Otomatik::sinif_konulari()) . ' konu şimdi açılsın mı?\')">Yeni sınıf bölümlerinin konularını şimdi aç</button></p></form>' . (isset($_GET['yz']) ? '<div class="notice notice-' . ((int) $_GET['yz'] ? 'success' : 'error') . ' inline"><p>' . ((int) $_GET['yz'] ? (int) $_GET['yz'] . ' yeni konu önerisi kuyruğa eklendi. Aşağıdan kontrol edin.' : 'Konu üretilemedi: yapay zekâ anahtarlarının kotası dolu olabilir. “Soru-Cevap › Yapay zekâ cevapları” sayfasından durumu kontrol edin.') . '</p></div>' : '') . (isset($_GET['yb']) ? '<div class="notice notice-' . ((int) $_GET['yb'] ? 'success' : 'error') . ' inline"><p>' . ((int) $_GET['yb'] ? (int) $_GET['yb'] . ' konu açıldı.' : 'Konu açılamadı: konuları açacak hesabı seçin (ya da konular zaten açılmış).') . '</p></div>' : '');
        echo '<h2>Sıradaki konular (' . count($q) . ')</h2><table class="widefat striped" style="max-width:900px"><thead><tr><th style="width:40px">#</th><th>Başlık</th><th>Bölüm</th><th></th></tr></thead><tbody>';
        foreach (array_slice($q, 0, 60) as $n => $x) { $b = SXF::bolum_slug($x[0]); echo '<tr><td>' . ($n + 1) . '</td><td>' . esc_html($x[1]) . (!empty($x[4]) && $x[4] === 'yz' ? ' <span style="color:#7c3aed">(yapay zekâ önerisi)</span> <details style="display:inline"><summary style="cursor:pointer;color:#2271b1;display:inline">içerik</summary><div style="white-space:pre-wrap;background:#f6f7f7;padding:8px;margin-top:4px">' . esc_html($x[2]) . '</div></details>' : (!empty($x[3]) ? ' <span style="color:#2271b1">(sizin eklediğiniz)</span>' : '')) . '</td><td>' . esc_html($b ? $b->ad : $x[0]) . '</td><td><form method="post" style="display:inline">' . wp_nonce_field('sxf_oto', '_wpnonce', true, false) . '<input type="hidden" name="n" value="' . $n . '"><button class="button button-small" name="sxf_oto" value="sil">Kuyruktan çıkar</button></form></td></tr>'; }
        if (!$q) echo '<tr><td colspan="4">Kuyruk boş. Aşağıdan konu ekleyin.</td></tr>';
        echo '</tbody></table><h2>Kuyruğa konu ekle</h2><form method="post" style="background:#fff;border:1px solid #c3c4c7;padding:4px 20px 12px;max-width:900px">'; wp_nonce_field('sxf_oto');
        echo '<table class="form-table"><tr><th>Bölüm</th><td><select name="bolum">'; foreach (SXF::bolumler() as $b) if ($b->ust) echo '<option value="' . (int) $b->id . '">' . esc_html($b->ad) . '</option>'; echo '</select></td></tr>';
        echo '<tr><th>Başlık</th><td><input name="baslik" class="large-text" maxlength="150"></td></tr><tr><th>İçerik</th><td><textarea name="icerik" rows="7" class="large-text" placeholder="[b]kalın[/b], [list][*]madde[/list], [url=https://…]bağlantı[/url] kullanabilirsiniz"></textarea></td></tr></table><p><button class="button button-primary" name="sxf_oto" value="ekle">Kuyruğa ekle</button></p></form>' . (class_exists('OSC_Sc_Oto') ? '<p style="margin-top:24px">Soru-Cevap için otomatik sorular: <a href="' . esc_url(admin_url('edit.php?post_type=osc_soru&page=osc-sc-oto')) . '">Soru-Cevap › Otomatik sorular</a></p>' : '') . '</div>';
    }

    /* ---------------- sayfa altı kutusu ---------------- */
    private static function bolum_tahmin() {
        $yol = isset($_SERVER['REQUEST_URI']) ? strtolower((string) strtok(wp_unslash($_SERVER['REQUEST_URI']), '?')) : '';
        $h = ' ' . $yol . ' ';
        if (is_singular()) { $p = get_queried_object(); if ($p) { $h .= ' ' . $p->post_name . ' ' . SXF::slug($p->post_title); foreach ((array) get_the_category($p->ID) as $c) $h .= ' ' . $c->slug; } }
        elseif (is_category() || is_tag() || is_tax()) { $t = get_queried_object(); if ($t && isset($t->slug)) $h .= ' ' . $t->slug; }
        if (preg_match('#(^|[^0-9])(1[0-2]|[1-9])-sinif#', $h, $m)) { $b = SXF::bolum_slug($m[2] . '-sinif'); if ($b && $b->konu_say >= 2) return $b; }
        $harita = array(
            'lgs' => array('lgs'), 'yks' => array('yks', 'tyt', 'ayt', 'ydt', 'universite'), 'kpss-ales-dgs-ve-diger-sinavlar' => array('kpss', 'ales', 'dgs', 'msu', 'yds', 'ekpss', 'aof', 'tus', 'dus', 'ehliyet'),
            'atama-tayin-ve-sinavlar' => array('ags', 'ekys', 'atama', 'tayin', 'norm'), 'mevzuat-ve-ozluk-haklari' => array('ek-ders', 'maas', 'izin', 'ozluk', 'mevzuat', 'yonetmelik'),
            'olcme-degerlendirme-ve-yazililar' => array('yazili', 'senaryo', 'ortak-sinav', 'performans', 'oys', 'kelebek', 'sinav-takvim', 'sinav-tutanak', 'deneme', 'test'),
            'sinif-yonetimi-ve-rehberlik' => array('bep', 'rehberlik', 'kaynastirma', 'veli', 'ogrenci-gorusme', 'oturma', 'devamsizlik'),
            'evrak-ve-yazismalar' => array('zumre', 'tutanak', 'evrak', 'dilekce', 'yillik-plan', 'gunluk-ders-plani', 'plan', 'nobet', 'kulup', 'gezi', 'egzersiz', 'iyep', 'dyk', 'karne', 'belirli-gun', 'demirbas'),
            'matematik' => array('matematik', 'geometri'), 'turkce-ve-turk-dili-edebiyati' => array('turkce', 'edebiyat'), 'fen-bilimleri-fizik-kimya-biyoloji' => array('fen-bilimleri', 'fizik', 'kimya', 'biyoloji'),
            'sosyal-bilgiler-tarih-cografya' => array('sosyal-bilgiler', 'tarih', 'cografya', 'inkilap'), 'yabanci-diller' => array('ingilizce', 'almanca', 'arapca', 'fransizca'),
            'sinif-ogretmenligi-ve-okul-oncesi' => array('hayat-bilgisi', '1-sinif', '2-sinif', '3-sinif', '4-sinif', 'okul-oncesi', 'ilkokul'), 'din-kulturu-felsefe-ve-diger-dersler' => array('din-kulturu', 'felsefe', 'psikoloji', 'sosyoloji', 'mantik'), 'meslek-dersleri' => array('meslek', 'mtal', 'atolye'),
        );
        foreach ($harita as $slug => $l) foreach ($l as $w) if (preg_match('#(^|[^a-z0-9])' . preg_quote($w, '#') . '([^a-z]|$)#', $h)) { $b = SXF::bolum_slug($slug); if ($b) return $b; }
        return null;
    }
    public static function alt_kutu() {
        if (SXF::$forum_sayfasi || is_admin() || is_feed() || is_404() || is_front_page() || is_home() || (int) get_option('sxf_db') < 1) return;
        global $wpdb; $b = self::bolum_tahmin(); $K = SXF::t('konu'); $l = array();
        if ($b) $l = $wpdb->get_results($wpdb->prepare("SELECT * FROM $K WHERE bolum=%d AND durum=1 ORDER BY sabit DESC, son_tarih DESC LIMIT 4", $b->id));
        if (count($l) < 2) { $b = null; $l = $wpdb->get_results("SELECT * FROM $K WHERE durum=1 ORDER BY son_tarih DESC LIMIT 4"); }
        if (!$l) return;
        $sor = is_user_logged_in() ? SXF::url('yeni-konu') . ($b ? '?bolum=' . rawurlencode($b->slug) : '') : SXF::giris_url();
        echo '<style>.sxk{max-width:1180px;margin:34px auto 26px;padding:0 16px;box-sizing:border-box;font-family:Figtree,"Plus Jakarta Sans",system-ui,-apple-system,"Segoe UI",sans-serif}.sxk *{box-sizing:border-box}.sxk-ic{border:1px solid #e3ebf3;border-radius:22px;background:linear-gradient(135deg,#f5f9ff,#fff 60%);padding:20px 22px;box-shadow:0 18px 36px -32px rgba(19,48,79,.45)}.sxk-ust{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px}.sxk h2{margin:0!important;font-size:19px!important;font-weight:800;color:#13304f;line-height:1.3}.sxk h2 small{display:block;font-size:13.5px;font-weight:500;color:#5b7189;margin-top:3px}.sxk-d{display:flex;gap:8px;flex-wrap:wrap}.sxk-d a{display:inline-flex;align-items:center;gap:6px;padding:10px 15px;border-radius:12px;font-weight:700;font-size:14px;text-decoration:none!important;white-space:nowrap}.sxk-d .a{background:linear-gradient(135deg,#2563eb,#4f46e5);color:#fff!important}.sxk-d .b{background:#fff;border:1px solid #dbe5f0;color:#13304f!important}.sxk-l{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.sxk-l a{display:flex;gap:11px;align-items:center;padding:12px 14px;border:1px solid #e8eef5;border-radius:14px;background:#fff;text-decoration:none!important;color:#13304f!important;transition:border-color .15s,transform .15s}.sxk-l a:hover{border-color:#93c5fd;transform:translateY(-1px)}.sxk-l i{flex:none;font-style:normal;width:36px;height:36px;border-radius:11px;background:#eff6ff;display:grid;place-items:center;font-size:17px}.sxk-l b{display:block;font-size:14.5px;line-height:1.35}.sxk-l small{color:#6b7f95;font-size:12.5px}@media(max-width:720px){.sxk-l{grid-template-columns:1fr}.sxk-ic{padding:16px}}@media print{.sxk{display:none}}</style>';
        echo '<section class="sxk" aria-label="Forum"><div class="sxk-ic"><div class="sxk-ust"><h2>💬 ' . ($b ? 'Forumda konuşulanlar: ' . esc_html($b->ad) : 'Forumda konuşulanlar') . '<small>Sorunuz mu var? Meslektaşlarınıza sorun, deneyimlerinizi paylaşın.</small></h2><div class="sxk-d"><a class="a" href="' . esc_url($sor) . '">✍️ Forumda sor</a><a class="b" href="' . esc_url($b ? SXF::bolum_url($b) : SXF::url()) . '">Tümünü gör →</a></div></div><div class="sxk-l">';
        foreach ($l as $k) echo '<a href="' . esc_url(SXF::konu_url($k)) . '"><i>' . ($k->sabit ? '📌' : '💬') . '</i><span><b>' . esc_html($k->baslik) . '</b><small>' . (int) $k->cevap . ' cevap · ' . esc_html(SXF::once($k->son_tarih)) . '</small></span></a>';
        echo '</div></div></section>';
    }

    /* ---------------- anasayfa bölümü ---------------- */
    public static function anasayfa_html() {
        if ((int) get_option('sxf_db') < 1) return ''; global $wpdb;
        $l = $wpdb->get_results("SELECT * FROM " . SXF::t('konu') . " WHERE durum=1 ORDER BY son_tarih DESC LIMIT 6"); if (!$l) return '';
        $i = SXF::istatistik(); $sor = is_user_logged_in() ? SXF::url('yeni-konu') : SXF::giris_url();
        $h = '<style>.sxa{max-width:1180px;margin:0 auto;padding:0 16px;box-sizing:border-box;font-family:Figtree,"Plus Jakarta Sans",system-ui,-apple-system,"Segoe UI",sans-serif}.sxa *{box-sizing:border-box}.sph2 .sxa{padding:0;max-width:none}.sxa-ic{border-radius:26px;padding:26px;background:radial-gradient(520px 220px at 100% -20%,rgba(129,140,248,.18),transparent 60%),linear-gradient(135deg,#f3f7ff,#fff 55%);border:1px solid #e3ebf3}.sxa-ust{display:flex;justify-content:space-between;align-items:flex-end;gap:14px;flex-wrap:wrap;margin-bottom:16px}.sxa h2{margin:0!important;font-size:clamp(22px,2.3vw,28px)!important;font-weight:800;color:#13304f}.sxa-ust p{margin:4px 0 0!important;color:#5b7189;font-size:15px}.sxa-d{display:flex;gap:8px;flex-wrap:wrap}.sxa-d a{display:inline-flex;align-items:center;gap:6px;padding:11px 16px;border-radius:12px;font-weight:700;font-size:14.5px;text-decoration:none!important}.sxa-d .a{background:linear-gradient(135deg,#2563eb,#4f46e5);color:#fff!important;box-shadow:0 10px 22px -14px rgba(37,99,235,.9)}.sxa-d .b{background:#fff;border:1px solid #dbe5f0;color:#13304f!important}.sxa-l{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.sxa-l a{display:flex;flex-direction:column;gap:8px;padding:16px;border:1px solid #e8eef5;border-radius:18px;background:#fff;text-decoration:none!important;color:#13304f!important;transition:transform .15s,box-shadow .15s}.sxa-l a:hover{transform:translateY(-2px);box-shadow:0 16px 30px -22px rgba(19,48,79,.5)}.sxa-l em{font-style:normal;align-self:flex-start;font-size:11.5px;font-weight:700;color:#4338ca;background:#eef2ff;padding:3px 9px;border-radius:99px}.sxa-l b{font-size:15.5px;line-height:1.4}.sxa-l small{color:#6b7f95;font-size:12.5px;margin-top:auto}.sxa-say{display:flex;gap:16px;color:#5b7189;font-size:13.5px;margin-top:14px;flex-wrap:wrap}.sxa-say b{color:#13304f}@media(max-width:900px){.sxa-l{grid-template-columns:1fr 1fr}}@media(max-width:600px){.sxa-l{grid-template-columns:1fr}.sxa-l a:nth-child(n+5){display:none}.sxa-ic{padding:18px}}</style>';
        $h .= '<section class="sxa" aria-labelledby="sxa-h"><div class="sxa-ic"><div class="sxa-ust"><div><h2 id="sxa-h">💬 Forumda konuşulanlar</h2><p>Öğretmenler, öğrenciler ve veliler soruyor, cevaplıyor, deneyim paylaşıyor.</p></div><div class="sxa-d"><a class="a" href="' . esc_url($sor) . '">✍️ Soru sor</a><a class="b" href="' . esc_url(SXF::url()) . '">Foruma git →</a></div></div><div class="sxa-l">';
        foreach ($l as $k) { $b = SXF::bolum($k->bolum); $h .= '<a href="' . esc_url(SXF::konu_url($k)) . '"><em>' . esc_html($b ? ($b->ikon . ' ' . $b->ad) : 'Forum') . '</em><b>' . esc_html($k->baslik) . '</b><small>' . (int) $k->cevap . ' cevap · ' . esc_html(SXF::once($k->son_tarih)) . '</small></a>'; }
        $h .= '</div><div class="sxa-say"><span><b>' . number_format_i18n($i['konu']) . '</b> konu</span><span><b>' . number_format_i18n($i['mesaj']) . '</b> mesaj</span><span><b>' . number_format_i18n($i['uye']) . '</b> üye</span></div></div></section>';
        return $h;
    }
}
SXF_Ek::kur();
