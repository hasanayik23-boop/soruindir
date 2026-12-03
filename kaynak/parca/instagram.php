
/* =====================================================================
 * Instagram: soruyu tek tıkla görsel yap (soruindir.net markalı) ve paylaş
 *  - Yönetici/editör sorunun yanında “📸 Instagram” düğmesini görür
 *  - Görsel tarayıcıda çizilir; telefonda Paylaş ile Instagram seçilir ya da indirilir
 *  - İsteğe bağlı: Instagram API bağlanırsa “hemen yayınla” (gönderi, kaydırmalı ya da hikâye)
 * ===================================================================== */
if (!class_exists('OSC_IG')) {
class OSC_IG {
    const API = 'https://graph.instagram.com/v25.0/';
    public static function kur() {
        add_action('wp_footer', array(__CLASS__, 'betik'), 50);
        add_action('admin_menu', function () { add_submenu_page('edit.php?post_type=osc_quiz', 'Instagram', 'Instagram', 'manage_options', 'osc-ig', array('OSC_IG', 'sayfa')); }, 40);
        add_action('admin_init', array(__CLASS__, 'kaydet'));
        add_action('wp_ajax_osc_ig_yayinla', array(__CLASS__, 'yayinla'));
        add_action('osc_ig_yenile', array(__CLASS__, 'yenile'));
        add_action('init', function () { if (!wp_next_scheduled('osc_ig_yenile')) wp_schedule_event(time() + 3600, 'daily', 'osc_ig_yenile'); }, 41);
    }
    public static function yetkili() { return is_user_logged_in() && current_user_can('edit_others_posts'); }
    public static function ayar() { return wp_parse_args((array) get_option('osc_ig', array()), array('token' => '', 'uid' => '', 'kullanici' => '', 'yenilendi' => 0)); }
    /** sorunun yanındaki düğme (yalnızca yetkililer) */
    public static function dugme($kok_js, $no_js, $etiket) {
        if (!self::yetkili()) return '';
        return '<button type="button" class="osc-ex-flag osc-ig-dugme" style="margin-left:6px" title="Bu soruyu Instagram görseli yap (yalnızca yöneticiler görür)" onclick="window.OSCIG&&OSCIG.ac(' . esc_attr($kok_js) . ',' . esc_attr($no_js) . ',' . esc_attr(wp_json_encode((string) $etiket)) . ')">📸 Instagram</button>';
    }
    public static function betik() {
        if (is_admin() || !self::yetkili() || !is_singular()) return;
        $a = self::ayar();
        $cfg = array('ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('osc_ig'), 'yayin' => ($a['token'] && $a['uid'] && current_user_can('manage_options')) ? 1 : 0, 'ayar' => current_user_can('manage_options') ? admin_url('edit.php?post_type=osc_quiz&page=osc-ig') : '');
        echo '<script>window.OSCIG_CFG=' . wp_json_encode($cfg) . ';' . self::JS . '</script>';
    }
    /* ---------------- Instagram API ---------------- */
    private static function api($yol, $veri = null, $yontem = 'POST') {
        $a = self::ayar(); if (!$a['token']) return new WP_Error('ig', 'Instagram bağlı değil.');
        $u = self::API . ltrim($yol, '/');
        $r = $yontem === 'GET' ? wp_remote_get(add_query_arg(array_merge((array) $veri, array('access_token' => $a['token'])), $u), array('timeout' => 30))
            : wp_remote_post($u, array('timeout' => 60, 'body' => array_merge((array) $veri, array('access_token' => $a['token']))));
        if (is_wp_error($r)) return $r;
        $j = json_decode(wp_remote_retrieve_body($r), true);
        if (!empty($j['error'])) return new WP_Error('ig', isset($j['error']['error_user_msg']) ? $j['error']['error_user_msg'] : (isset($j['error']['message']) ? $j['error']['message'] : 'Instagram hatası'));
        return is_array($j) ? $j : new WP_Error('ig', 'Instagram yanıtı okunamadı.');
    }
    private static function bekle($id) {
        for ($i = 0; $i < 20; $i++) { $d = self::api($id, array('fields' => 'status_code'), 'GET'); if (is_wp_error($d)) return $d; if (($d['status_code'] ?? '') === 'FINISHED') return true; if (($d['status_code'] ?? '') === 'ERROR') return new WP_Error('ig', 'Instagram görseli işleyemedi.'); sleep(2); }
        return new WP_Error('ig', 'Instagram işlemi zaman aşımına uğradı; birazdan hesabınızı kontrol edin.');
    }
    public static function yayinla() {
        if (!current_user_can('manage_options') || !check_ajax_referer('osc_ig', 'nonce', false)) wp_send_json_error('Yetkiniz yok.');
        $a = self::ayar(); if (!$a['token'] || !$a['uid']) wp_send_json_error('Önce Instagram hesabını bağlayın.');
        @set_time_limit(180);
        $up = wp_upload_dir(); $kl = trailingslashit($up['basedir']) . 'soruindir-ig'; wp_mkdir_p($kl);
        if (!file_exists($kl . '/index.html')) @file_put_contents($kl . '/index.html', '');
        foreach ((array) glob($kl . '/*.jpg') as $eski) if (filemtime($eski) < time() - 3 * DAY_IN_SECONDS) @unlink($eski);   // eski geçici görseller
        $url = array();
        for ($i = 0; $i < 10; $i++) {
            if (empty($_FILES['g' . $i]['tmp_name'])) break; $f = $_FILES['g' . $i];
            if ($f['size'] > 8 * MB_IN_BYTES) wp_send_json_error('Görsel çok büyük.');
            $bil = @getimagesize($f['tmp_name']); if (!$bil || $bil[2] !== IMAGETYPE_JPEG) wp_send_json_error('Geçersiz görsel.');
            $ad = 'soru-' . wp_date('Ymd-His') . '-' . wp_generate_password(10, false) . '-' . $i . '.jpg';
            if (!@move_uploaded_file($f['tmp_name'], $kl . '/' . $ad) && !@copy($f['tmp_name'], $kl . '/' . $ad)) wp_send_json_error('Görsel kaydedilemedi.');
            $url[] = set_url_scheme(trailingslashit($up['baseurl']) . 'soruindir-ig/' . $ad, 'https');
        }
        if (!$url) wp_send_json_error('Görsel gelmedi.');
        $hik = !empty($_POST['hikaye']); $acik = mb_substr(sanitize_textarea_field(wp_unslash($_POST['aciklama'] ?? '')), 0, 2200);
        if ($hik) {
            $son = '';
            foreach ($url as $u) { $c = self::api($a['uid'] . '/media', array('image_url' => $u, 'media_type' => 'STORIES')); if (is_wp_error($c)) wp_send_json_error($c->get_error_message()); $b = self::bekle($c['id']); if (is_wp_error($b)) wp_send_json_error($b->get_error_message());
                $p = self::api($a['uid'] . '/media_publish', array('creation_id' => $c['id'])); if (is_wp_error($p)) wp_send_json_error($p->get_error_message()); $son = $p['id']; }
            wp_send_json_success(array('id' => $son));
        }
        if (count($url) === 1) { $c = self::api($a['uid'] . '/media', array('image_url' => $url[0], 'caption' => $acik)); if (is_wp_error($c)) wp_send_json_error($c->get_error_message()); $kid = $c['id']; }
        else {
            $cocuk = array();
            foreach ($url as $u) { $c = self::api($a['uid'] . '/media', array('image_url' => $u, 'is_carousel_item' => 'true')); if (is_wp_error($c)) wp_send_json_error($c->get_error_message()); $cocuk[] = $c['id']; }
            foreach ($cocuk as $x) { $b = self::bekle($x); if (is_wp_error($b)) wp_send_json_error($b->get_error_message()); }
            $c = self::api($a['uid'] . '/media', array('media_type' => 'CAROUSEL', 'children' => implode(',', $cocuk), 'caption' => $acik)); if (is_wp_error($c)) wp_send_json_error($c->get_error_message()); $kid = $c['id'];
        }
        $b = self::bekle($kid); if (is_wp_error($b)) wp_send_json_error($b->get_error_message());
        $p = self::api($a['uid'] . '/media_publish', array('creation_id' => $kid)); if (is_wp_error($p)) wp_send_json_error($p->get_error_message());
        $l = self::api($p['id'], array('fields' => 'permalink'), 'GET');
        update_option('osc_ig_son', array(time(), is_array($l) && !empty($l['permalink']) ? $l['permalink'] : ''), false);
        wp_send_json_success(array('id' => $p['id'], 'link' => is_array($l) && !empty($l['permalink']) ? $l['permalink'] : ''));
    }
    /** uzun ömürlü anahtar 60 gün geçerli: 20 günde bir yenile */
    public static function yenile() {
        $a = self::ayar(); if (!$a['token'] || time() - (int) $a['yenilendi'] < 20 * DAY_IN_SECONDS) return;
        $r = wp_remote_get(add_query_arg(array('grant_type' => 'ig_refresh_token', 'access_token' => $a['token']), 'https://graph.instagram.com/refresh_access_token'), array('timeout' => 30));
        $j = is_wp_error($r) ? null : json_decode(wp_remote_retrieve_body($r), true);
        if (!empty($j['access_token'])) { $a['token'] = $j['access_token']; $a['yenilendi'] = time(); update_option('osc_ig', $a, false); delete_option('osc_ig_hata'); }
        else update_option('osc_ig_hata', wp_date('d.m.Y H:i') . ' · anahtar yenilenemedi: ' . (is_array($j) && isset($j['error']['message']) ? $j['error']['message'] : 'bağlantı hatası'), false);
    }
    /* ---------------- ayar sayfası ---------------- */
    public static function kaydet() {
        if (empty($_POST['osc_ig']) || !current_user_can('manage_options')) return; check_admin_referer('osc_ig_ayar');
        $a = self::ayar(); $git = array('post_type' => 'osc_quiz', 'page' => 'osc-ig');
        if ($_POST['osc_ig'] === 'kes') { delete_option('osc_ig'); $git['ok'] = 'kes'; }
        else {
            $t = trim((string) wp_unslash($_POST['token'] ?? ''));
            if ($t !== '') { $a['token'] = sanitize_text_field($t); $a['yenilendi'] = time(); }
            update_option('osc_ig', $a, false);
            $me = self::api('me', array('fields' => 'user_id,username'), 'GET');
            if (is_wp_error($me)) $git['hata'] = rawurlencode($me->get_error_message());
            else { $a['uid'] = (string) ($me['user_id'] ?? ($me['id'] ?? '')); $a['kullanici'] = (string) ($me['username'] ?? ''); update_option('osc_ig', $a, false); $git['ok'] = 1; }
        }
        wp_safe_redirect(add_query_arg($git, admin_url('edit.php'))); exit;
    }
    public static function sayfa() {
        $a = self::ayar(); $son = get_option('osc_ig_son'); $h = get_option('osc_ig_hata');
        echo '<div class="wrap"><h1>📸 Instagram</h1>';
        if (isset($_GET['ok'])) echo '<div class="notice notice-success"><p>' . ($_GET['ok'] === 'kes' ? 'Bağlantı kaldırıldı.' : 'Bağlandı: @' . esc_html($a['kullanici'])) . '</p></div>';
        if (!empty($_GET['hata'])) echo '<div class="notice notice-error"><p>' . esc_html(rawurldecode(wp_unslash($_GET['hata']))) . '</p></div>';
        if ($h) echo '<div class="notice notice-warning"><p>' . esc_html($h) . '</p></div>';
        echo '<p style="max-width:820px">Online soru çözme sayfalarında, yönetici ve editörler her sorunun üstünde <b>📸 Instagram</b> düğmesini görür (ziyaretçiler görmez). Düğme, soruyu ve şıklarını <b>soruindir.net</b> markalı bir görsele çevirir (gönderi 4:5 ya da hikâye 9:16), açıklama ve etiketleri hazırlar. Telefonda <b>Paylaş</b> ile Instagram’ı seçmeniz yeterli; bilgisayarda görseli indirip yükleyebilirsiniz. <b>Bu kısım için hiçbir ayar gerekmez.</b></p>';
        echo '<h2>Tek tıkla otomatik yayın (isteğe bağlı)</h2>';
        if ($a['uid']) echo '<p>Durum: <b style="color:#15803D">Bağlı — @' . esc_html($a['kullanici']) . '</b>' . ($son ? ' · son yayın: ' . esc_html(wp_date('d.m.Y H:i', (int) $son[0])) . ($son[1] ? ' <a href="' . esc_url($son[1]) . '" target="_blank">gör ↗</a>' : '') : '') . '</p>';
        echo '<ol style="max-width:820px;line-height:1.7"><li>Instagram hesabınız <b>İşletme</b> ya da <b>İçerik üreticisi</b> hesabı olmalı (Instagram › Ayarlar › Hesap türü). Facebook sayfası gerekmez.</li>'
            . '<li><a href="https://developers.facebook.com/apps/" target="_blank">developers.facebook.com</a> › Uygulama oluştur › kullanım durumu olarak <b>“Instagram ile mesajları ve içeriği yönet”</b>i seçin.</li>'
            . '<li>Uygulamada <b>Instagram › API setup with Instagram login</b> bölümünde “Add account” ile kendi Instagram hesabınızı ekleyin ve <b>Generate token</b> düğmesiyle anahtar oluşturun (izinler: instagram_business_basic, instagram_business_content_publish).</li>'
            . '<li>Anahtarı aşağıya yapıştırıp kaydedin. Anahtar 60 gün geçerlidir; eklenti onu otomatik yeniler. Uygulamanın yayımlanması (App Review) gerekmez, çünkü yalnızca kendi hesabınızda kullanılır.</li></ol>';
        echo '<form method="post">'; wp_nonce_field('osc_ig_ayar');
        echo '<p><input type="password" name="token" class="large-text" autocomplete="off" placeholder="' . ($a['token'] ? 'Anahtar kayıtlı (değiştirmek için yenisini yapıştırın)' : 'IGAA… ile başlayan Instagram erişim anahtarı') . '" style="max-width:640px"></p>';
        echo '<p><button class="button button-primary" name="osc_ig" value="kaydet">' . ($a['token'] ? 'Kaydet ve bağlantıyı test et' : 'Bağla') . '</button>' . ($a['token'] ? ' <button class="button" name="osc_ig" value="kes" onclick="return confirm(\'Bağlantı kaldırılsın mı?\')">Bağlantıyı kaldır</button>' : '') . '</p></form>';
        echo '<p class="description" style="max-width:820px">Not: Instagram aynı hesaba günde en fazla 50 gönderi izin verir. Otomatik yayında görsel, Instagram’ın indirebilmesi için kısa süreliğine sitenizin <code>wp-content/uploads/soruindir-ig/</code> klasörüne konur ve 3 gün sonra silinir.</p></div>';
    }
    const JS = <<<'JS'
__IG_JS__
JS;
}
OSC_IG::kur();
}
