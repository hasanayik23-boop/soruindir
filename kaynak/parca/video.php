
/* =====================================================================
 * Online testten seslendirmeli YouTube videosu
 *  - Yöneticiler testin üstünde “🎬 Video” düğmesini görür; video tarayıcıda çizilip kaydedilir
 *  - Seslendirme: Google Cloud Text-to-Speech ya da Gemini (anahtarlar yönetim panelinden)
 *  - Üretilen sesler uploads/soruindir-ses/ klasöründe önbelleğe alınır (aynı metin tekrar ücretlendirilmez)
 * ===================================================================== */
if (!class_exists('OSC_Video')) {
class OSC_Video {
    private static $testler = array();
    public static function kur() {
        add_action('admin_menu', function () { add_submenu_page('edit.php?post_type=osc_quiz', 'Video ve seslendirme', '🎬 Video ve seslendirme', 'manage_options', 'osc-video', array('OSC_Video', 'sayfa')); }, 41);
        add_action('admin_init', array(__CLASS__, 'kaydet'));
        add_action('wp_ajax_osc_video_ses', array(__CLASS__, 'ajax_ses'));
        add_action('wp_footer', array(__CLASS__, 'betik'), 51);
    }
    public static function ayar() { return wp_parse_args((array) get_option('osc_video', array()), array('saglayici' => '', 'g_anahtar' => '', 'g_ses' => 'tr-TR-Wavenet-E', 'g_hiz' => '1.0', 'm_anahtar' => '', 'm_ortak' => 1, 'm_ses' => 'Kore', 'm_model' => 'gemini-2.5-flash-preview-tts', 'sure' => 10)); }
    private static function m_anahtar($a) { return $a['m_ortak'] ? trim((string) get_option('osc_gemini_ucretsiz_key')) : $a['m_anahtar']; }
    public static function ses_hazir() { $a = self::ayar(); return ($a['saglayici'] === 'google' && $a['g_anahtar']) || ($a['saglayici'] === 'gemini' && self::m_anahtar($a)); }
    /** testin üstündeki düğme (yalnızca yöneticiler) */
    public static function dugme($post_id) {
        if (!current_user_can('manage_options')) return '';
        self::$testler[(int) $post_id] = 1;
        return '<button type="button" class="osc-ex-flag osc-vid-dugme" style="margin-left:6px" title="Bu testten seslendirmeli YouTube videosu oluştur (yalnızca yöneticiler görür)" onclick="window.OSCVID&&OSCVID.ac(' . (int) $post_id . ')">🎬 Video</button>';
    }
    public static function betik() {
        if (is_admin() || !self::$testler || !current_user_can('manage_options') || !class_exists('OSC_IG')) return;
        $veri = array();
        foreach (array_keys(self::$testler) as $id) {
            $d = get_post_meta($id, '_osc_data', true); if (!is_array($d)) continue; $s = array();
            foreach ($d as $q) {
                $tip = isset($q['type']) ? $q['type'] : 'multiple';
                if ($tip === 'truefalse') $op = array('Doğru', 'Yanlış');
                elseif ($tip === 'multiple' || $tip === '') $op = array_values(array_filter((array) ($q['options'] ?? array()), function ($x) { return trim(wp_strip_all_tags((string) $x)) !== '' || strpos((string) $x, '<img') !== false; }));
                else continue;
                $c = strtoupper(trim((string) ($q['correct'] ?? ''))); $di = strpos('ABCDE', $c);
                if ($di === false || $di >= count($op) || count($op) < 2) continue;
                $s[] = array('paragraph' => wp_kses_post((string) ($q['paragraph'] ?? '')), 'root' => wp_kses_post((string) ($q['root'] ?? '')), 'options' => array_map('wp_kses_post', $op), 'd' => $di, 'cozum' => wp_strip_all_tags((string) ($q['cozum'] ?? ($q['explanation'] ?? ''))));
            }
            $veri[$id] = array('baslik' => html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8'), 'slug' => get_post_field('post_name', $id), 'url' => get_permalink(get_queried_object_id()) ?: home_url('/'), 'sorular' => $s);
        }
        $a = self::ayar(); $ses = self::ses_hazir() ? ($a['saglayici'] === 'google' ? 'Google' : 'Gemini') : '';
        echo '<script>window.OSCVID_DATA=' . wp_json_encode($veri, JSON_UNESCAPED_UNICODE) . ';window.OSCVID_CFG=' . wp_json_encode(array('ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('osc_video'), 'ses' => $ses, 'es' => $a['saglayici'] === 'google' ? 4 : 1, 'sure' => (int) $a['sure'], 'ayar' => admin_url('edit.php?post_type=osc_quiz&page=osc-video'))) . ';' . self::JS . '</script>';
    }
    /* ---------------- seslendirme ---------------- */
    /** metni seslendirir; dosya yolu + adresi ya da WP_Error */
    public static function seslendir($metin) {
        $a = self::ayar(); $metin = trim(mb_substr(wp_strip_all_tags((string) $metin), 0, 1500));
        if ($metin === '') return new WP_Error('ses', 'Metin boş.');
        if (!self::ses_hazir()) return new WP_Error('ses', 'Seslendirme anahtarı girilmemiş.');
        $up = wp_upload_dir(); $kl = trailingslashit($up['basedir']) . 'soruindir-ses'; wp_mkdir_p($kl); if (!file_exists($kl . '/index.html')) @file_put_contents($kl . '/index.html', '');
        $g = $a['saglayici'] === 'google'; $uz = $g ? 'mp3' : 'wav';
        $ad = md5($a['saglayici'] . '|' . ($g ? $a['g_ses'] . $a['g_hiz'] : $a['m_ses'] . $a['m_model']) . '|' . $metin) . '.' . $uz; $yol = $kl . '/' . $ad; $url = trailingslashit($up['baseurl']) . 'soruindir-ses/' . $ad;
        if (file_exists($yol) && filesize($yol) > 500) return array($yol, $url);
        if (mt_rand(1, 20) === 1) foreach ((array) glob($kl . '/*.{mp3,wav}', GLOB_BRACE) as $f) if (filemtime($f) < time() - 60 * DAY_IN_SECONDS) @unlink($f);   // eski dosyalar
        if ($g) {
            $r = wp_remote_post('https://texttospeech.googleapis.com/v1/text:synthesize?key=' . rawurlencode($a['g_anahtar']), array('timeout' => 60, 'headers' => array('Content-Type' => 'application/json'), 'body' => wp_json_encode(array(
                'input' => array('text' => $metin), 'voice' => array('languageCode' => 'tr-TR', 'name' => $a['g_ses']), 'audioConfig' => array('audioEncoding' => 'MP3', 'speakingRate' => (float) $a['g_hiz'], 'sampleRateHertz' => 44100)))));
            if (is_wp_error($r)) return $r; $kod = (int) wp_remote_retrieve_response_code($r); $j = json_decode(wp_remote_retrieve_body($r), true);
            if ($kod !== 200 || empty($j['audioContent'])) return new WP_Error('ses', ($kod === 429 ? 'Kota doldu (429). ' : '') . 'Google: ' . (isset($j['error']['message']) ? $j['error']['message'] : 'HTTP ' . $kod));
            $bin = base64_decode($j['audioContent']);
        } else {
            $modeller = array_values(array_unique(array_filter(array($a['m_model'], 'gemini-2.5-flash-preview-tts', 'gemini-3.1-flash-tts-preview', 'gemini-2.5-flash-tts'))));
            $veri = ''; $hata = '';
            foreach ($modeller as $model) {
                $r = wp_remote_post('https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode(self::m_anahtar($a)), array('timeout' => 90, 'headers' => array('Content-Type' => 'application/json'), 'body' => wp_json_encode(array(
                    'contents' => array(array('parts' => array(array('text' => "Aşağıdaki metni Türkçe, net, sıcak ve anlaşılır bir öğretmen sesiyle, doğal hızda oku:\n" . $metin)))),
                    'generationConfig' => array('responseModalities' => array('AUDIO'), 'speechConfig' => array('voiceConfig' => array('prebuiltVoiceConfig' => array('voiceName' => $a['m_ses']))))))));
                if (is_wp_error($r)) return $r; $kod = (int) wp_remote_retrieve_response_code($r); $j = json_decode(wp_remote_retrieve_body($r), true);
                $veri = isset($j['candidates'][0]['content']['parts'][0]['inlineData']['data']) ? $j['candidates'][0]['content']['parts'][0]['inlineData']['data'] : '';
                if ($kod === 200 && $veri !== '') break;
                $m = isset($j['error']['message']) ? (string) $j['error']['message'] : 'HTTP ' . $kod;
                if ($kod === 429 && preg_match('/limit:\s*0\b|free.?tier/i', $m)) $hata = 'Bu Gemini anahtarının projesinde seslendirme (TTS) modelleri için ücretsiz kota yok (limit 0). Yeni anahtar aynı projedeyse kota yine 0 olur. Çözüm: “Google Cloud Text-to-Speech”i seçin (ayda 4 milyon karakter ücretsiz) ya da bu projede faturalandırmayı açın.';
                elseif ($kod === 429) { $bs = 0; foreach ((array) ($j['error']['details'] ?? array()) as $dt) if (!empty($dt['retryDelay'])) $bs = (int) ceil((float) $dt['retryDelay']); $hata = 'Kota doldu (429). Gemini dakikalık/günlük sınıra ulaştı. (' . mb_substr($m, 0, 140) . ') [bekle:' . ($bs ?: 20) . ']'; }
                elseif ($kod === 400 && preg_match('/API key not valid|API_KEY_INVALID/i', $m)) return new WP_Error('ses', 'Gemini anahtarı geçersiz. Anahtarı yeniden kopyalayıp yapıştırın.');
                else $hata = 'Gemini (' . $model . '): ' . mb_substr($m, 0, 200);
                $veri = '';
                if ($kod !== 404 && $kod !== 429) break;       // model yoksa ya da kota doluysa sıradaki modeli dene
            }
            if ($veri === '') return new WP_Error('ses', $hata ?: 'Gemini seslendirmesi yapılamadı.');
            $pcm = base64_decode($veri); $hz = 24000;
            $mt = (string) ($j['candidates'][0]['content']['parts'][0]['inlineData']['mimeType'] ?? ''); if (preg_match('/rate=(\d+)/', $mt, $m)) $hz = (int) $m[1];
            $bin = 'RIFF' . pack('V', 36 + strlen($pcm)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, $hz, $hz * 2, 2, 16) . 'data' . pack('V', strlen($pcm)) . $pcm;
        }
        if (!$bin || strlen($bin) < 500 || !@file_put_contents($yol, $bin)) return new WP_Error('ses', 'Ses dosyası kaydedilemedi.');
        return array($yol, $url);
    }
    public static function ajax_ses() {
        if (!current_user_can('manage_options') || !check_ajax_referer('osc_video', 'nonce', false)) wp_send_json_error('Yetkiniz yok.');
        @set_time_limit(120); $s = self::seslendir(wp_unslash($_POST['metin'] ?? ''));
        if (is_wp_error($s)) wp_send_json_error($s->get_error_message()); wp_send_json_success(array('url' => $s[1]));
    }
    /* ---------------- ayar sayfası ---------------- */
    public static function kaydet() {
        if (empty($_POST['osc_video']) || !current_user_can('manage_options')) return; check_admin_referer('osc_video_ayar');
        $a = self::ayar(); $git = array('post_type' => 'osc_quiz', 'page' => 'osc-video');
        $a['saglayici'] = in_array($_POST['saglayici'] ?? '', array('', 'google', 'gemini'), true) ? $_POST['saglayici'] : '';
        foreach (array('g_anahtar', 'm_anahtar') as $k) if (trim((string) ($_POST[$k] ?? '')) !== '') $a[$k] = sanitize_text_field(wp_unslash($_POST[$k]));
        $a['g_ses'] = sanitize_text_field(wp_unslash($_POST['g_ses'] ?? 'tr-TR-Wavenet-E')) ?: 'tr-TR-Wavenet-E';
        $a['g_hiz'] = (string) max(0.7, min(1.3, (float) ($_POST['g_hiz'] ?? 1)));
        $a['m_ortak'] = empty($_POST['m_ortak']) || trim((string) ($_POST['m_anahtar'] ?? '')) !== '' ? 0 : 1;   // yeni anahtar yazıldıysa onu kullan $a['m_ses'] = sanitize_text_field(wp_unslash($_POST['m_ses'] ?? 'Kore')) ?: 'Kore';
        $a['m_model'] = sanitize_text_field(wp_unslash($_POST['m_model'] ?? '')) ?: 'gemini-2.5-flash-preview-tts';
        $a['sure'] = max(5, min(30, (int) ($_POST['sure'] ?? 10)));
        update_option('osc_video', $a, false); $git['ok'] = 1;
        if ($_POST['osc_video'] === 'test') { $s = self::seslendir('Merhaba! Soruindir nokta net soru videolarına hoş geldin. İki üzeri eksi üç artı eksi iki kare işleminin sonucu otuz üç bölü sekizdir.'); if (is_wp_error($s)) $git['hata'] = rawurlencode($s->get_error_message()); else $git['dinle'] = rawurlencode($s[1]); }
        wp_safe_redirect(add_query_arg($git, admin_url('edit.php'))); exit;
    }
    public static function sayfa() {
        $a = self::ayar(); $gk = trim((string) get_option('osc_gemini_ucretsiz_key'));
        echo '<div class="wrap"><h1>🎬 Video ve seslendirme</h1>';
        if (isset($_GET['ok']) && empty($_GET['hata'])) echo '<div class="notice notice-success"><p>Kaydedildi.</p></div>';
        if (!empty($_GET['hata'])) echo '<div class="notice notice-error"><p><b>Seslendirme denemesi başarısız:</b> ' . esc_html(rawurldecode(wp_unslash($_GET['hata']))) . '</p></div>';
        if (!empty($_GET['dinle'])) echo '<div class="notice notice-success"><p><b>Seslendirme çalışıyor ✓</b> Dinleyin:</p><p><audio controls autoplay src="' . esc_url(rawurldecode(wp_unslash($_GET['dinle']))) . '"></audio></p></div>';
        echo '<p style="max-width:860px">Online test sayfalarında yöneticiler <b>🎬 Video</b> düğmesini görür. Düğme seçtiğiniz soruları <b>önce soru → geri sayım → doğru cevap</b> düzeninde YouTube (16:9) ya da Shorts (9:16) videosuna çevirir; soruları, şıkları ve doğru cevabı seslendirir. Video bilgisayarınızın tarayıcısında oluşur (Chrome/Edge önerilir), indirip YouTube Studio’ya yüklersiniz. Aynı metnin sesi bir kez üretilip saklanır, tekrar ücretlendirilmez.</p><p style="max-width:860px;background:#fff8e5;border-left:4px solid #dba617;padding:10px 14px"><b>Hız:</b> Kayıt, videonun süresi kadar sürer (5 soru ≈ 3–4 dk). Ücretsiz Gemini dakikada çok az seslendirmeye izin verdiği için sesler yavaş üretilir. <b>Google Cloud</b> sesleri saniyeler içinde, aynı anda 4’er 4’er üretir; hızlı video için onu seçin. Sesler, video penceresi açılır açılmaz arka planda hazırlanmaya başlar.</p>';
        echo '<form method="post">'; wp_nonce_field('osc_video_ayar');
        echo '<table class="form-table"><tr><th>Seslendirme</th><td><select name="saglayici"><option value="">Kapalı (yalnızca efekt sesleri)</option><option value="google"' . selected($a['saglayici'], 'google', false) . '>Google Cloud Text-to-Speech (önerilir)</option><option value="gemini"' . selected($a['saglayici'], 'gemini', false) . '>Gemini seslendirme</option></select></td></tr>';
        echo '<tr><th>Soru başına süre</th><td><input type="number" name="sure" min="5" max="30" value="' . (int) $a['sure'] . '" style="width:80px"> saniye (geri sayım)</td></tr></table>';
        // Google
        echo '<h2>① Google Cloud Text-to-Speech</h2><div style="max-width:860px;background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:14px 18px"><b>Anahtar nasıl alınır?</b><ol style="line-height:1.75;margin:.6em 0 .6em 1.4em">'
            . '<li><a href="https://console.cloud.google.com/" target="_blank">console.cloud.google.com</a> adresine Google hesabınızla girin; üstten <b>Yeni proje</b> oluşturun (ör. “soruindir”).</li>'
            . '<li>Sol menü › <b>Faturalandırma</b> › bir ödeme hesabı bağlayın. (Google bunu zorunlu tutar; aşağıdaki aylık ücretsiz kotayı aşmadıkça ücret çıkmaz. İsterseniz <b>Bütçe ve uyarılar</b>dan 1 TL’lik bütçe uyarısı kurun.)</li>'
            . '<li>Üstteki arama kutusuna <b>Cloud Text-to-Speech API</b> yazın › açılan sayfada <b>Etkinleştir</b>’e basın.</li>'
            . '<li>Sol menü › <b>API’ler ve Hizmetler › Kimlik bilgileri</b> › <b>Kimlik bilgisi oluştur › API anahtarı</b>. Oluşan anahtarı kopyalayın.</li>'
            . '<li>Güvenlik için anahtarın yanındaki <b>Anahtarı düzenle</b> › <b>API kısıtlamaları</b> › yalnızca “Cloud Text-to-Speech API” seçin › Kaydet.</li>'
            . '<li>Anahtarı aşağıya yapıştırın, <b>Kaydet ve sesi dene</b>’ye basın.</li></ol>'
            . '<p style="margin:.4em 0;color:#50575e">Ücretsiz kota: WaveNet sesleri ayda 4 milyon karakter (3 soruluk bir video yaklaşık 700 karakter). “Chirp3-HD” sesleri daha doğaldır, ayda 1 milyon karakter ücretsizdir.</p>';
        echo '<table class="form-table"><tr><th>API anahtarı</th><td><input type="password" name="g_anahtar" class="regular-text" autocomplete="off" placeholder="' . ($a['g_anahtar'] ? 'Kayıtlı (değiştirmek için yenisini yazın)' : 'AIza…') . '"></td></tr>';
        echo '<tr><th>Ses</th><td><input name="g_ses" list="osc-gses" value="' . esc_attr($a['g_ses']) . '" class="regular-text"><datalist id="osc-gses"><option value="tr-TR-Wavenet-E">Erkek (WaveNet E)</option><option value="tr-TR-Wavenet-B">Erkek (WaveNet B)</option><option value="tr-TR-Wavenet-A">Kadın (WaveNet A)</option><option value="tr-TR-Wavenet-C">Kadın (WaveNet C)</option><option value="tr-TR-Wavenet-D">Kadın (WaveNet D)</option><option value="tr-TR-Chirp3-HD-Charon">Erkek, çok doğal (Chirp3-HD)</option><option value="tr-TR-Chirp3-HD-Aoede">Kadın, çok doğal (Chirp3-HD)</option></datalist> Hız <input type="number" name="g_hiz" step="0.05" min="0.7" max="1.3" value="' . esc_attr($a['g_hiz']) . '" style="width:80px"><p class="description">Listeden seçin ya da Google’daki başka bir tr-TR ses adını yazın.</p></td></tr></table></div>';
        // Gemini
        echo '<h2>② Gemini seslendirme</h2><div style="max-width:860px;background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:14px 18px"><b>Anahtar nasıl alınır?</b><ol style="line-height:1.75;margin:.6em 0 .6em 1.4em">'
            . '<li><a href="https://aistudio.google.com/app/apikey" target="_blank">aistudio.google.com/app/apikey</a> adresine Google hesabınızla girin.</li>'
            . '<li><b>Create API key</b> (API anahtarı oluştur) › bir proje seçin › anahtarı kopyalayın. Kart gerekmez.</li>'
            . '<li>Soru-Cevap’taki yapay zekâ cevapları için girdiğiniz ücretsiz Gemini anahtarını da kullanabilirsiniz (aşağıdaki kutu).</li>'
            . '<li>Anahtarı yapıştırın, <b>Kaydet ve sesi dene</b>’ye basın. Ücretsiz kotada dakikada birkaç istek sınırı olabilir; video oluşturulurken kota dolarsa sistem bekleyip devam eder.</li></ol>';
        echo '<table class="form-table"><tr><th>Anahtar</th><td><p style="margin:0 0 6px">Şu an kullanılan: <b>' . (self::m_anahtar($a) ? '…' . esc_html(substr(self::m_anahtar($a), -4)) . ($a['m_ortak'] ? ' (Soru-Cevap anahtarı)' : ' (ayrı anahtar)') : 'yok') . '</b></p><label><input type="checkbox" name="m_ortak" value="1"' . checked($a['m_ortak'], 1, false) . '> Yapay zekâ cevaplarındaki ücretsiz Gemini anahtarını kullan ' . ($gk ? '<span style="color:#008a20">(kayıtlı)</span>' : '<span style="color:#b32d2e">(girilmemiş)</span>') . '</label><br><input type="password" name="m_anahtar" class="regular-text" autocomplete="off" placeholder="' . ($a['m_anahtar'] ? 'Ayrı anahtar kayıtlı' : 'Ya da ayrı bir anahtar: AIza…') . '" style="margin-top:6px"></td></tr>';
        echo '<tr><th>Ses ve model</th><td><input name="m_ses" list="osc-mses" value="' . esc_attr($a['m_ses']) . '" style="width:160px"><datalist id="osc-mses"><option value="Kore">Kore (kadın, net)</option><option value="Charon">Charon (erkek, bilgilendirici)</option><option value="Puck">Puck (erkek, enerjik)</option><option value="Aoede">Aoede (kadın, akıcı)</option><option value="Fenrir">Fenrir (erkek, coşkulu)</option></datalist> <input name="m_model" value="' . esc_attr($a['m_model']) . '" class="regular-text"><p class="description">Model adı zamanla değişebilir; çalışmazsa Google AI Studio’daki güncel “TTS” model adını yazın.</p></td></tr></table></div>';
        echo '<p style="margin-top:16px"><button class="button button-primary" name="osc_video" value="kaydet">Kaydet</button> <button class="button" name="osc_video" value="test">Kaydet ve sesi dene</button></p></form>';
        echo '<h2>YouTube’a yükleme</h2><ol style="max-width:860px;line-height:1.7;margin-left:1.4em"><li>Bir online test sayfasını açın › sorunun üstündeki <b>🎬 Video</b> düğmesine basın.</li><li>Soruları ve biçimi seçin › <b>Videoyu oluştur</b>. Kayıt bitene kadar sekmeyi açık tutun.</li><li><b>Videoyu indir</b> › <a href="https://studio.youtube.com" target="_blank">YouTube Studio</a> › Oluştur › Video yükle. Hazır başlık ve açıklamayı “Kopyala” ile yapıştırın.</li></ol></div>';
    }
    const JS = <<<'JS'
__VIDEO_JS__
JS;
}
OSC_Video::kur();
}
