<?php
/**
 * Plugin Name: Soruindir Forum
 * Description: Öğretmen ve öğrenciler için modern forum: kategoriler, bölümler, konular, alıntı, beğeni, arama, moderasyon ve spam koruması.
 * Version: 1.0.0
 * Author: soruindir.net
 */
if (!defined('ABSPATH')) exit;

if (!class_exists('SXF')) {
class SXF {
    const DB = 5;
    const YOL = 'forum';
    const KONU_SAYFA = 20;
    const MESAJ_SAYFA = 15;
    private static $o = null;
    private $sayfa = null;   // çözümlenen forum sayfası
    public static function o() { return self::$o ?: (self::$o = new self()); }

    private function __construct() {
        add_action('init', array($this, 'kur'), 5);
        add_action('template_redirect', array($this, 'yonlendir'), 1);
        // forum adresleri için gerçek bir WordPress kuralı: “sayfa bulunamadı” sayılmaz, 404 yönlendirme eklentileri (anasayfaya / benzer yazıya) devreye girmez
        add_action('init', function () {
            add_rewrite_tag('%sxf%', '(.*)');
            add_rewrite_rule('^' . SXF::YOL . '/?$', 'index.php?sxf=ana', 'top');
            add_rewrite_rule('^' . SXF::YOL . '/(.+?)/?$', 'index.php?sxf=$matches[1]', 'top');
            if (get_option('sxf_kural') !== '2') { flush_rewrite_rules(false); update_option('sxf_kural', '2'); }
        }, 6);
        add_filter('query_vars', function ($v) { $v[] = 'sxf'; return $v; });
        // forum adresleri WordPress için “bulunamadı” sayılmasın; benzer yazıya otomatik yönlendirme (ör. /forum/ilkokul/ → …ilkokul… yazısı) yapılmasın
        add_filter('pre_handle_404', function ($d) { return SXF::o()->forum_mu() ? true : $d; }, 1);
        add_filter('redirect_canonical', function ($u) { return SXF::o()->forum_mu() ? false : $u; }, 1);
        add_filter('do_redirect_guess_404_permalink', function ($d) { return SXF::o()->forum_mu() ? false : $d; }, 1);
        add_action('wp', function () { if (SXF::o()->forum_mu()) { remove_action('template_redirect', 'wp_old_slug_redirect'); remove_action('template_redirect', 'redirect_canonical'); } }, 0);
        add_action('admin_menu', array($this, 'menu'));
        add_action('admin_init', array($this, 'admin_islem'));
        add_action('init', function () { if (function_exists('wp_register_sitemap_provider') && class_exists('WP_Sitemaps_Provider')) wp_register_sitemap_provider('sxforum', new SXF_Harita()); }, 20);
    }

    /* =========================================================
     * Veritabanı
     * ========================================================= */
    public static function t($ad) { global $wpdb; return $wpdb->prefix . 'sxf_' . $ad; }
    public function kur() {
        if ((int) get_option('sxf_db') >= self::DB) return;
        global $wpdb; require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE " . self::t('bolum') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  ust bigint(20) unsigned NOT NULL DEFAULT 0,
  ad varchar(190) NOT NULL DEFAULT '',
  slug varchar(190) NOT NULL DEFAULT '',
  aciklama text,
  ikon varchar(32) NOT NULL DEFAULT '',
  renk varchar(16) NOT NULL DEFAULT '',
  sira int(11) NOT NULL DEFAULT 0,
  kilitli tinyint(1) NOT NULL DEFAULT 0,
  konu_say int(11) NOT NULL DEFAULT 0,
  mesaj_say int(11) NOT NULL DEFAULT 0,
  son_mesaj bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY ust (ust),
  KEY slug (slug)
) $c;");
        dbDelta("CREATE TABLE " . self::t('konu') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  bolum bigint(20) unsigned NOT NULL DEFAULT 0,
  baslik varchar(190) NOT NULL DEFAULT '',
  slug varchar(190) NOT NULL DEFAULT '',
  uye bigint(20) unsigned NOT NULL DEFAULT 0,
  tarih datetime NOT NULL DEFAULT '2000-01-01 00:00:00',
  son_tarih datetime NOT NULL DEFAULT '2000-01-01 00:00:00',
  son_uye bigint(20) unsigned NOT NULL DEFAULT 0,
  son_mesaj bigint(20) unsigned NOT NULL DEFAULT 0,
  ilk_mesaj bigint(20) unsigned NOT NULL DEFAULT 0,
  cevap int(11) NOT NULL DEFAULT 0,
  goruntu int(11) NOT NULL DEFAULT 0,
  sabit tinyint(1) NOT NULL DEFAULT 0,
  kilitli tinyint(1) NOT NULL DEFAULT 0,
  durum tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  KEY bolum (bolum,durum,sabit,son_tarih),
  KEY uye (uye)
) $c;");
        dbDelta("CREATE TABLE " . self::t('mesaj') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  konu bigint(20) unsigned NOT NULL DEFAULT 0,
  bolum bigint(20) unsigned NOT NULL DEFAULT 0,
  uye bigint(20) unsigned NOT NULL DEFAULT 0,
  icerik longtext,
  tarih datetime NOT NULL DEFAULT '2000-01-01 00:00:00',
  duzenleme datetime NOT NULL DEFAULT '2000-01-01 00:00:00',
  duzenleyen bigint(20) unsigned NOT NULL DEFAULT 0,
  durum tinyint(1) NOT NULL DEFAULT 1,
  begeni int(11) NOT NULL DEFAULT 0,
  iz varchar(64) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY konu (konu,durum,tarih),
  KEY uye (uye),
  KEY durum (durum)
) $c;");
        dbDelta("CREATE TABLE " . self::t('begeni') . " (
  mesaj bigint(20) unsigned NOT NULL DEFAULT 0,
  uye bigint(20) unsigned NOT NULL DEFAULT 0,
  tarih datetime NOT NULL DEFAULT '2000-01-01 00:00:00',
  PRIMARY KEY  (mesaj,uye)
) $c;");
        dbDelta("CREATE TABLE " . self::t('sikayet') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  mesaj bigint(20) unsigned NOT NULL DEFAULT 0,
  uye bigint(20) unsigned NOT NULL DEFAULT 0,
  neden varchar(255) NOT NULL DEFAULT '',
  tarih datetime NOT NULL DEFAULT '2000-01-01 00:00:00',
  durum tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY durum (durum)
) $c;");
        dbDelta("CREATE TABLE " . self::t('takip') . " (
  konu bigint(20) unsigned NOT NULL DEFAULT 0,
  uye bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (konu,uye),
  KEY uye (uye)
) $c;");
        if (!get_option('sxf_kurulus')) update_option('sxf_kurulus', time(), false);
        if (!(int) $wpdb->get_var("SELECT COUNT(*) FROM " . self::t('bolum'))) $this->ornek_bolumler();
        if (!get_option('sxf_sinif_bolum')) { $this->sinif_bolumleri(); update_option('sxf_sinif_bolum', 1, false); self::$bl_sifirla = true; }
        update_option('sxf_db', self::DB);
    }
    private function ornek_bolumler() {
        global $wpdb; $s = 0;
        $l = array(
            array('Genel', '🏠', '#2563eb', array(array('Duyurular', '📣', 'Site ve forumla ilgili duyurular', 1), array('Tanışma ve sohbet', '👋', 'Kendinizi tanıtın, meslektaşlarınızla sohbet edin'))),
            array('Öğretmenler Odası', '🧑‍🏫', '#0f766e', array(array('Mevzuat ve özlük hakları', '⚖️', 'Yönetmelikler, izinler, ek ders, maaş ve özlük işlemleri'), array('Atama, tayin ve sınavlar', '🧭', 'Atama, il içi / iller arası yer değiştirme, AGS ve EKYS'), array('Ölçme-değerlendirme ve yazılılar', '📝', 'Ortak yazılılar, senaryolar, performans görevleri ve puanlama'), array('Evrak ve yazışmalar', '🗂️', 'Tutanaklar, planlar, dilekçeler ve resmî yazışma'), array('Sınıf yönetimi ve rehberlik', '🧩', 'Sınıf yönetimi, kaynaştırma, BEP ve rehberlik çalışmaları'))),
            array('Branşlar', '📚', '#7c3aed', array(array('Türkçe ve Türk dili-edebiyatı', '📖', ''), array('Matematik', '➗', ''), array('Fen bilimleri, fizik, kimya, biyoloji', '🔬', ''), array('Sosyal bilgiler, tarih, coğrafya', '🌍', ''), array('Yabancı diller', '🗣️', ''), array('Sınıf öğretmenliği ve okul öncesi', '🎒', ''), array('Din kültürü, felsefe ve diğer dersler', '🕊️', ''), array('Meslek dersleri', '🛠️', ''))),
            array('Öğrenciler ve sınavlar', '🎓', '#ea580c', array(array('LGS', '🎯', 'LGS hazırlık, tercih ve sonuçlar'), array('YKS', '🏛️', 'TYT, AYT, YDT ve üniversite tercihleri'), array('KPSS, ALES, DGS ve diğer sınavlar', '📋', ''))),
            array('Soruindir', '💡', '#475569', array(array('Öneri, istek ve hata bildirimi', '💬', 'Siteyle ilgili öneri ve isteklerinizi yazın'))),
        );
        foreach ($l as $k) {
            $wpdb->insert(self::t('bolum'), array('ust' => 0, 'ad' => $k[0], 'slug' => self::slug($k[0]), 'ikon' => $k[1], 'renk' => $k[2], 'sira' => ++$s, 'aciklama' => ''));
            $kid = $wpdb->insert_id;
            foreach ($k[3] as $f) $wpdb->insert(self::t('bolum'), array('ust' => $kid, 'ad' => $f[0], 'slug' => self::benzersiz_slug(self::slug($f[0])), 'ikon' => $f[1], 'aciklama' => $f[2], 'kilitli' => empty($f[3]) ? 0 : 1, 'sira' => ++$s));
        }
    }
    public static $bl_sifirla = false;
    /** “Sınıf sınıf” kategorisi: kademe bölümleri ve sınıf alt bölümleri */
    private function sinif_bolumleri() {
        global $wpdb; $B = self::t('bolum'); $s = (int) $wpdb->get_var("SELECT MAX(sira) FROM $B");
        // Öğretmenler Odası’ndan hemen sonra görünsün
        $oo = $wpdb->get_row("SELECT * FROM $B WHERE ust=0 AND slug='ogretmenler-odasi'"); $sira = $oo ? (int) $oo->sira : $s;
        $wpdb->query($wpdb->prepare("UPDATE $B SET sira=sira+40 WHERE sira>%d", $sira + (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $B WHERE ust=%d", $oo ? $oo->id : 0))));
        $wpdb->insert($B, array('ust' => 0, 'ad' => 'Sınıf Sınıf Paylaşım', 'slug' => self::slug('Sınıf Sınıf Paylaşım'), 'ikon' => '🏫', 'renk' => '#db2777', 'sira' => $sira + 20, 'aciklama' => ''));
        $kid = $wpdb->insert_id; $i = $sira + 20;
        $l = array(
            array('Birleştirilmiş Sınıflar', '🏡', 'Köy okulları ve birleştirilmiş sınıflarda görev yapan öğretmenler için', array()),
            array('İlk Okuma Yazma', '✍️', 'Ses temelli cümle yöntemi, okuma güçlüğü ve ilk okuma yazma materyalleri', array()),
            array('İlkokul (1–4. Sınıf)', '🎒', 'İlkokul sınıflarına ait dersler, etkinlikler ve materyaller', array('1. Sınıf', '2. Sınıf', '3. Sınıf', '4. Sınıf')),
            array('Ortaokul (5–8. Sınıf)', '📗', 'Ortaokul sınıflarına ait konular, yazılılar ve etkinlikler', array('5. Sınıf', '6. Sınıf', '7. Sınıf', '8. Sınıf')),
            array('Lise (9–12. Sınıf)', '🎓', 'Lise sınıflarına ait konular, yazılılar ve sınav hazırlığı', array('9. Sınıf', '10. Sınıf', '11. Sınıf', '12. Sınıf')),
            array('Özel Eğitim ve Kaynaştırma', '🧩', 'Özel eğitim sınıfları, destek eğitim odası, BEP ve kaynaştırma uygulamaları', array()),
        );
        foreach ($l as $f) {
            $wpdb->insert($B, array('ust' => $kid, 'ad' => $f[0], 'slug' => self::benzersiz_slug(self::slug(preg_replace('/\s*\(.*\)$/u', '', $f[0]))), 'ikon' => $f[1], 'aciklama' => $f[2], 'sira' => ++$i)); $fid = $wpdb->insert_id;
            foreach ($f[3] as $a) $wpdb->insert($B, array('ust' => $fid, 'ad' => $a, 'slug' => self::benzersiz_slug(self::slug($a)), 'ikon' => '📒', 'aciklama' => $a . ' konuları', 'sira' => ++$i));
        }
    }
    public static function slug($s) { $s = strtr(mb_strtolower((string) $s, 'UTF-8'), array('ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'İ' => 'i', 'i̇' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'â' => 'a', 'î' => 'i', 'û' => 'u')); $s = preg_replace('/[^a-z0-9]+/', '-', remove_accents($s)); return trim(substr($s, 0, 80), '-') ?: 'konu'; }
    private static function benzersiz_slug($s) { global $wpdb; $b = $s; $i = 2; $yasak = array('konu', 'ara', 'uye', 'mesaj', 'son-mesajlar', 'duzenle', 'yeni-konu'); while (in_array($s, $yasak, true) || $wpdb->get_var($wpdb->prepare("SELECT id FROM " . self::t('bolum') . " WHERE slug=%s", $s))) $s = $b . '-' . $i++; return $s; }

    /* =========================================================
     * Yardımcılar
     * ========================================================= */
    public static function url($p = '') { return home_url('/' . self::YOL . '/' . ($p !== '' ? trim($p, '/') . '/' : '')); }
    public static function konu_url($k, $sayfa = 1) { return self::url('konu/' . (int) $k->id . '-' . $k->slug) . ($sayfa > 1 ? '?s=' . (int) $sayfa : ''); }
    public static function bolum_url($b) { return self::url($b->slug); }
    public static function uye_url($id) { return self::url('uye/' . (int) $id); }
    /* yetki: yalnızca site yöneticisi ve forumda moderatör olarak atanan üyeler (WordPress rolünden bağımsız) */
    public static $bctx = 0;
    public static function mod_bolumleri($uid = null) { $uid = $uid === null ? get_current_user_id() : (int) $uid; if (!$uid) return array(); $l = get_user_meta($uid, 'sxf_mod_bolum', true); return is_array($l) ? array_values(array_map('intval', $l)) : array(); }
    public static function genel_mod($uid = null) { $uid = $uid === null ? get_current_user_id() : (int) $uid; return $uid && (user_can($uid, 'manage_options') || get_user_meta($uid, 'sxf_mod_genel', true)); }
    public static function mod($bolum = null, $uid = null) { $uid = $uid === null ? get_current_user_id() : (int) $uid; if (!$uid) return false; if (self::genel_mod($uid)) return true; if (!$bolum) return false; $l = self::mod_bolumleri($uid); if (in_array((int) $bolum, $l, true)) return true; foreach (self::zincir(self::bolum($bolum)) as $x) if (in_array((int) $x->id, $l, true)) return true; return false; }
    public static function herhangi_mod($uid = null) { return self::genel_mod($uid) || (bool) self::mod_bolumleri($uid); }
    public static function simdi() { return current_time('mysql', true); }
    public static function once($t) {
        $f = time() - strtotime($t . ' UTC'); if ($f < 60) return 'az önce'; if ($f < 3600) return floor($f / 60) . ' dk önce'; if ($f < 86400) return floor($f / 3600) . ' saat önce';
        if ($f < 172800) return 'dün ' . wp_date('H:i', strtotime($t . ' UTC')); if ($f < 604800) return floor($f / 86400) . ' gün önce'; return wp_date('d.m.Y', strtotime($t . ' UTC'));
    }
    public static function tam_tarih($t) { return wp_date('d.m.Y H:i', strtotime($t . ' UTC')); }
    public static function uye($id) {
        static $c = array(); $id = (int) $id; if (isset($c[$id])) return $c[$id];
        $u = $id ? get_userdata($id) : null;
        $ad = $u ? ($u->display_name ?: $u->user_login) : 'Misafir';
        return $c[$id] = (object) array('id' => $id, 'ad' => $ad, 'var' => (bool) $u, 'kayit' => $u ? $u->user_registered : '', 'mesaj' => $u ? (int) get_user_meta($id, 'sxf_mesaj', true) : 0, 'yonetici' => $u && user_can($u, 'manage_options'), 'mod' => $u && self::genel_mod($id), 'modb' => $u ? self::mod_bolumleri($id) : array(), 'imza' => $u ? (string) get_user_meta($id, 'sxf_imza', true) : '', 'unvan' => $u ? (string) get_user_meta($id, 'sxf_unvan', true) : '');
    }
    /** seviyeler: mesaj sayısına göre (eğitim temalı) */
    public static function seviyeler() { return array(array(0, '🌱', 'Yeni Üye', 'n'), array(10, '✏️', 'Katılımcı', 'o'), array(50, '📘', 'Etkin Üye', 'a'), array(150, '🎓', 'Deneyimli Üye', 'k'), array(400, '🏅', 'Usta Paylaşımcı', 'u'), array(1000, '🏛️', 'Forum Bilgesi', 'b')); }
    public static function seviye($n) { $s = self::seviyeler(); $r = $s[0]; $no = 1; foreach ($s as $i => $x) if ($n >= $x[0]) { $r = $x; $no = $i + 1; } return array('ad' => $r[2], 'ik' => $r[1], 'kod' => $r[3], 'no' => $no); }
    /** görünen unvan: yönetici / moderatör / seviye. $bolum verilirse bölüm moderatörlüğü de gösterilir */
    public static function rutbe($u, $bolum = null) {
        if ($u->yonetici) return array('Yönetici', 'y'); if ($u->mod) return array('Moderatör', 'm');
        if ($bolum && in_array((int) $bolum, $u->modb, true)) return array('Bölüm Moderatörü', 'm');
        if (!$bolum && $u->modb) return array('Bölüm Moderatörü', 'm');
        $s = self::seviye($u->mesaj); return array($s['ik'] . ' ' . $s['ad'], $s['kod']);
    }
    /** rozet tanımları: anahtar => [simge, ad, açıklama] */
    public static function rozet_tanim() {
        return array(
            'ilk_konu' => array('💡', 'İlk Konu', 'Forumda ilk konusunu açtı'), 'konu_10' => array('📝', 'Konu Açıcı', '10 konu açtı'), 'konu_50' => array('🗂️', 'Tartışma Başlatıcı', '50 konu açtı'), 'konu_150' => array('🏛️', 'Forum Mimarı', '150 konu açtı'),
            'ilk_cevap' => array('✋', 'Parmak Kaldıran', 'Bir konuya ilk cevabını yazdı'),
            'begeni_25' => array('👍', 'Beğenilen', 'Mesajları toplam 25 beğeni aldı'), 'begeni_100' => array('⭐', 'Yardımsever', 'Mesajları toplam 100 beğeni aldı'), 'begeni_500' => array('🏆', 'Topluluk Yıldızı', 'Mesajları toplam 500 beğeni aldı'),
            'populer' => array('🔥', 'Popüler Konu', 'Açtığı bir konu 50 cevabı geçti'), 'okunan' => array('👀', 'Çok Okunan', 'Açtığı bir konu 1.000 kez görüntülendi'),
            'kurucu' => array('🌱', 'Kurucu Üye', 'Forumun ilk üç ayında katkı verdi'), 'yil' => array('🎂', 'Kıdem', 'Her üyelik yılı için'),
            'onayli_ogretmen' => array('✅', 'Onaylı Öğretmen', 'Öğretmen olduğu doğrulandı'), 'rehber' => array('🧭', 'Rehber Öğretmen', 'Rehberlik alanında katkı verir'), 'okul_yoneticisi' => array('🏫', 'Okul Yöneticisi', 'Okul yöneticisi olarak görev yapıyor'), 'uzman' => array('🧠', 'Uzman Katkıcı', 'Alanında nitelikli cevaplarıyla öne çıktı'), 'destekci' => array('💙', 'Destekçi', 'Siteye ve foruma destek oldu'),
        );
    }
    public static function ozel_rozetler() { return array('onayli_ogretmen', 'rehber', 'okul_yoneticisi', 'uzman', 'destekci'); }
    /** üyenin kazandığı rozetleri hesaplar (12 saatlik önbellek) */
    public static function rozetler($uid, $yenile = false) {
        $uid = (int) $uid; if (!$uid) return array();
        $c = get_user_meta($uid, 'sxf_rozet', true); $t = (int) get_user_meta($uid, 'sxf_rozet_t', true);
        if (!$yenile && is_array($c) && time() - $t < 12 * HOUR_IN_SECONDS) return $c;
        global $wpdb; $K = self::t('konu'); $M = self::t('mesaj'); $r = array();
        $kn = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $K WHERE uye=%d AND durum=1", $uid));
        foreach (array(1 => 'ilk_konu', 10 => 'konu_10', 50 => 'konu_50', 150 => 'konu_150') as $e => $k) if ($kn >= $e) $r[] = $k;
        if ($wpdb->get_var($wpdb->prepare("SELECT m.id FROM $M m JOIN $K k ON k.id=m.konu WHERE m.uye=%d AND m.durum=1 AND m.id<>k.ilk_mesaj LIMIT 1", $uid))) $r[] = 'ilk_cevap';
        $bg = (int) $wpdb->get_var($wpdb->prepare("SELECT SUM(begeni) FROM $M WHERE uye=%d AND durum=1", $uid));
        foreach (array(25 => 'begeni_25', 100 => 'begeni_100', 500 => 'begeni_500') as $e => $k) if ($bg >= $e) $r[] = $k;
        if ($wpdb->get_var($wpdb->prepare("SELECT id FROM $K WHERE uye=%d AND durum=1 AND cevap>=50 LIMIT 1", $uid))) $r[] = 'populer';
        if ($wpdb->get_var($wpdb->prepare("SELECT id FROM $K WHERE uye=%d AND durum=1 AND goruntu>=1000 LIMIT 1", $uid))) $r[] = 'okunan';
        $kur = (int) get_option('sxf_kurulus'); if (!$kur) { $kur = time(); update_option('sxf_kurulus', $kur, false); }
        $ilk = $wpdb->get_var($wpdb->prepare("SELECT MIN(tarih) FROM $M WHERE uye=%d AND durum=1", $uid)); if ($ilk && strtotime($ilk . ' UTC') < $kur + 90 * DAY_IN_SECONDS) $r[] = 'kurucu';
        $u = get_userdata($uid); if ($u) { $y = (int) floor((time() - strtotime($u->user_registered . ' UTC')) / (365.25 * DAY_IN_SECONDS)); if ($y >= 1) $r[] = 'yil:' . $y; }
        update_user_meta($uid, 'sxf_rozet', $r); update_user_meta($uid, 'sxf_rozet_t', time());
        return $r;
    }
    /** gösterilecek rozet listesi: [simge, ad, açıklama] (özel rozetler önce) */
    public static function rozet_liste($uid) {
        $T = self::rozet_tanim(); $o = array(); $oz = get_user_meta($uid, 'sxf_ozel_rozet', true);
        foreach ((array) $oz as $k) if (isset($T[$k])) $o[] = $T[$k];
        foreach (array_reverse(self::rozetler($uid)) as $k) { if (strpos($k, 'yil:') === 0) { $y = (int) substr($k, 4); $o[] = array('🎂', $y . '. Yıl', $y . ' yıldır üye'); continue; } if (isset($T[$k])) $o[] = $T[$k]; }
        // aynı gruptan yalnızca en yükseği
        $grup = array(array('Forum Mimarı', 'Tartışma Başlatıcı', 'Konu Açıcı', 'İlk Konu'), array('Topluluk Yıldızı', 'Yardımsever', 'Beğenilen'));
        foreach ($grup as $g) { $ilk = null; foreach ($g as $ad) foreach ($o as $i => $x) if ($x[1] === $ad) { if ($ilk === null) $ilk = $i; else unset($o[$i]); } }
        return array_values($o);
    }
    public static function avatar($u, $boy = 44) {
        $renk = array('#2563eb', '#0f766e', '#7c3aed', '#db2777', '#ea580c', '#0891b2', '#4f46e5', '#16a34a', '#b45309', '#be123c');
        $p = preg_split('/\s+/u', trim($u->ad)); $h = mb_strtoupper(mb_substr($p[0], 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : ''), 'UTF-8');
        return '<span class="sxf-av" style="--b:' . (int) $boy . 'px;background:' . $renk[$u->id % count($renk)] . '" aria-hidden="true">' . esc_html($h ?: '?') . '</span>';
    }
    public static function giris_url() {
        $git = isset($_SERVER['REQUEST_URI']) ? home_url(wp_unslash($_SERVER['REQUEST_URI'])) : self::url();
        if (class_exists('OSC_Sinav') && method_exists('OSC_Sinav', 'sayfa_url')) return OSC_Sinav::sayfa_url('osc_sp_uye_sayfa', array('git' => $git));
        return wp_login_url($git);
    }
    public static function ayar($k) {
        $v = wp_parse_args((array) get_option('sxf_ayar', array()), array('konu_onay' => 0, 'hepsi_onay' => 0, 'link_esik' => 3, 'yeni_onay' => 0, 'yasakli' => '', 'aralik' => 20, 'saatlik_konu' => 6, 'aciklama' => 'Öğretmenler, öğrenciler ve veliler için soru, deneyim ve bilgi paylaşım forumu.'));
        return $v[$k];
    }

    /* =========================================================
     * Reklam alanları (kodlar Forum › Reklamlar'dan girilir)
     * ========================================================= */
    public static function reklam_yerleri() {
        return array(
            'ust' => array('Sayfa başı (başlık altında)', 'Ana sayfa, bölüm, konu ve arama sayfalarında başlığın hemen altında. Yatay / duyarlı reklam önerilir.'),
            'konu_ilk' => array('Konuda ilk mesajın altı', 'En çok tıklanan yer: okuyucu sorunun altında cevaplara geçerken görür. Duyarlı ya da “in-article” reklam önerilir.'),
            'konu_ara' => array('Konuda mesajlar arası', 'Her N mesajda bir (aşağıdan ayarlanır) cevapların arasında gösterilir.'),
            'liste_ara' => array('Konu listesi ve kategoriler arası', 'Bölüm sayfasında 5. konudan sonra, ana sayfada 2. kategoriden sonra. “In-feed” reklam önerilir.'),
            'alt' => array('Sayfa sonu', 'Cevap formundan ve istatistiklerden önce; sayfanın sonuna kadar okuyanlar için.'),
        );
    }
    public static function reklam($yer) {
        $r = (array) get_option('sxf_reklam', array());
        if (empty($r[$yer]) || !trim($r[$yer])) return '';
        if (!empty($r['uyeye_gizle']) && is_user_logged_in()) return '';
        if (!empty($r['yoneticiye_gizle']) && self::herhangi_mod()) return '';
        return '<div class="sxf-reklam sxf-reklam-' . esc_attr($yer) . '"><span class="sxf-reklam-et">Reklam</span>' . $r[$yer] . '</div>';
    }
    public static function reklam_aralik() { $r = (array) get_option('sxf_reklam', array()); return max(2, (int) (isset($r['aralik']) ? $r['aralik'] : 5)); }

    /* =========================================================
     * BBCode → güvenli HTML
     * ========================================================= */
    public static function bicim($m) {
        $s = esc_html(str_replace("\r", '', (string) $m));
        $kod = array();
        $s = preg_replace_callback('#\[code\](.*?)\[/code\]#is', function ($x) use (&$kod) { $kod[] = '<pre class="sxf-kod"><code>' . trim($x[1], "\n") . '</code></pre>'; return "\x01" . (count($kod) - 1) . "\x01"; }, $s);
        $guvenli = function ($u) { $u = html_entity_decode(trim($u), ENT_QUOTES, 'UTF-8'); return preg_match('#^https?://#i', $u) ? esc_url($u) : ''; };
        $s = preg_replace_callback('#\[img\](.*?)\[/img\]#i', function ($x) use ($guvenli) { $u = $guvenli($x[1]); return $u ? '<img src="' . $u . '" alt="" loading="lazy" class="sxf-img">' : ''; }, $s);
        $s = preg_replace_callback('#\[url=([^\]]+)\](.*?)\[/url\]#is', function ($x) use ($guvenli) { $u = $guvenli($x[1]); return $u ? '<a href="' . $u . '" rel="nofollow ugc noopener" target="_blank">' . $x[2] . '</a>' : $x[2]; }, $s);
        $s = preg_replace_callback('#\[url\](.*?)\[/url\]#i', function ($x) use ($guvenli) { $u = $guvenli($x[1]); return $u ? '<a href="' . $u . '" rel="nofollow ugc noopener" target="_blank">' . $x[1] . '</a>' : $x[1]; }, $s);
        // çıplak bağlantılar
        $s = preg_replace_callback('#(?<![="\'>])\bhttps?://[^\s<\[\]]+#i', function ($x) { $u = esc_url(html_entity_decode($x[0], ENT_QUOTES, 'UTF-8')); $g = mb_strlen($x[0]) > 60 ? mb_substr($x[0], 0, 45) . '…' . mb_substr($x[0], -10) : $x[0]; return '<a href="' . $u . '" rel="nofollow ugc noopener" target="_blank">' . $g . '</a>'; }, $s);
        foreach (array('b' => 'strong', 'i' => 'em', 'u' => 'u', 's' => 's') as $b => $h) $s = preg_replace('#\[' . $b . '\](.*?)\[/' . $b . '\]#is', '<' . $h . '>$1</' . $h . '>', $s);
        $s = preg_replace('#\[(center|right)\](.*?)\[/\1\]#is', '<div style="text-align:$1">$2</div>', $s);
        $s = preg_replace_callback('#\[list\](.*?)\[/list\]#is', function ($x) { $l = array_filter(array_map('trim', explode('[*]', $x[1])), 'strlen'); return '<ul class="sxf-liste">' . implode('', array_map(function ($y) { return '<li>' . $y . '</li>'; }, $l)) . '</ul>'; }, $s);
        for ($i = 0; $i < 4; $i++) {
            $s = preg_replace_callback('#\[quote(?:=([^\]]{1,80}))?\](?!.*\[quote)(.*?)\[/quote\]#is', function ($x) { $k = trim($x[1], " \"'"); return '<blockquote class="sxf-alinti">' . ($k !== '' ? '<cite>' . $k . ' yazdı:</cite>' : '') . trim($x[2]) . '</blockquote>'; }, $s);
        }
        $s = preg_replace('#\[/?(quote|b|i|u|s|url|img|list|center|right)[^\]]*\]#i', '', $s);
        // site içi bağlantılar: nofollow yok, aynı sekmede açılır
        $ev = preg_quote((string) wp_parse_url(home_url(), PHP_URL_HOST), '#');
        $s = preg_replace('#<a href="(https?://(?:www\.)?' . $ev . '(?::\d+)?(?:[/?\#][^"]*)?)" rel="nofollow ugc noopener" target="_blank">#i', '<a href="$1">', $s);
        $s = nl2br($s);
        $s = preg_replace('#<br />\s*(<(?:blockquote|/blockquote|ul|/ul|li|/li|pre|div|/div)[^>]*>)#', '$1', $s);
        $s = preg_replace('#(</(?:blockquote|ul|pre|div)>|<(?:ul|blockquote)[^>]*>|</li>)\s*<br />#', '$1', $s);
        $s = preg_replace_callback("#\x01(\d+)\x01#", function ($x) use ($kod) { return $kod[(int) $x[1]]; }, $s);
        return $s;
    }
    public static function ozet($m, $n = 160) { $t = preg_replace('#\[quote[^\]]*\].*?\[/quote\]#is', '', (string) $m); $t = preg_replace('#\[/?[a-z\*]+[^\]]*\]#i', '', $t); $t = trim(preg_replace('/\s+/u', ' ', $t)); return mb_strlen($t) > $n ? mb_substr($t, 0, $n - 1) . '…' : $t; }

    /* =========================================================
     * Veri sorguları
     * ========================================================= */
    public static function bolumler() {
        static $l = null; if ($l !== null) return $l; global $wpdb;
        $l = $wpdb->get_results("SELECT * FROM " . self::t('bolum') . " ORDER BY sira ASC, id ASC"); return $l ?: array();
    }
    public static function bolum($id) { foreach (self::bolumler() as $b) if ((int) $b->id === (int) $id) return $b; return null; }
    /** alt bölümler (ör. İlkokul › 1. Sınıf) */
    public static function altlar($id) { return array_values(array_filter(self::bolumler(), function ($b) use ($id) { return (int) $b->ust === (int) $id; })); }
    public static function kategori_mi($b) { return $b && !$b->ust; }
    /** bölümün üst zinciri: [kategori, (üst bölüm), …] */
    public static function zincir($b) { $l = array(); $x = $b ? self::bolum($b->ust) : null; $i = 0; while ($x && $i++ < 5) { array_unshift($l, $x); $x = $x->ust ? self::bolum($x->ust) : null; } return $l; }
    public static function kategori($b) { $z = self::zincir($b); return $z ? $z[0] : null; }
    private function kir_zincir($b, $son = true) { $o = array(); foreach (self::zincir($b) as $x) $o[] = array($x->ad, $x->ust ? self::bolum_url($x) : ''); $o[] = array($b->ad, $son ? '' : self::bolum_url($b)); return $o; }
    public static function bolum_slug($s) { foreach (self::bolumler() as $b) if ($b->ust && $b->slug === $s) return $b; return null; }
    public static function konu($id) { global $wpdb; return $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::t('konu') . " WHERE id=%d", $id)); }
    public static function mesaj($id) { global $wpdb; return $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::t('mesaj') . " WHERE id=%d", $id)); }
    /** konu ve bölüm sayaçlarını yeniden hesapla */
    public static function say_konu($kid) {
        global $wpdb; $M = self::t('mesaj');
        $n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $M WHERE konu=%d AND durum=1", $kid));
        $son = $wpdb->get_row($wpdb->prepare("SELECT id, uye, tarih FROM $M WHERE konu=%d AND durum=1 ORDER BY tarih DESC, id DESC LIMIT 1", $kid));
        $ilk = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM $M WHERE konu=%d ORDER BY tarih ASC, id ASC LIMIT 1", $kid));
        $wpdb->update(self::t('konu'), array('cevap' => max(0, $n - 1), 'son_mesaj' => $son ? $son->id : 0, 'son_uye' => $son ? $son->uye : 0, 'son_tarih' => $son ? $son->tarih : self::simdi(), 'ilk_mesaj' => $ilk), array('id' => $kid));
    }
    public static function say_bolum($bid) {
        global $wpdb; $K = self::t('konu'); $M = self::t('mesaj');
        $kn = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $K WHERE bolum=%d AND durum=1", $bid));
        $mn = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $M m JOIN $K k ON k.id=m.konu WHERE k.bolum=%d AND k.durum=1 AND m.durum=1", $bid));
        $son = (int) $wpdb->get_var($wpdb->prepare("SELECT m.id FROM $M m JOIN $K k ON k.id=m.konu WHERE k.bolum=%d AND k.durum=1 AND m.durum=1 ORDER BY m.tarih DESC, m.id DESC LIMIT 1", $bid));
        $wpdb->update(self::t('bolum'), array('konu_say' => $kn, 'mesaj_say' => $mn, 'son_mesaj' => $son), array('id' => $bid));
    }
    public static function say_uye($uid) { global $wpdb; if (!$uid) return; delete_user_meta($uid, 'sxf_rozet_t'); update_user_meta($uid, 'sxf_mesaj', (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . self::t('mesaj') . " WHERE uye=%d AND durum=1", $uid))); }
    public static function istatistik() {
        $c = get_transient('sxf_ist'); if (is_array($c)) return $c; global $wpdb;
        $c = array('konu' => (int) $wpdb->get_var("SELECT COUNT(*) FROM " . self::t('konu') . " WHERE durum=1"), 'mesaj' => (int) $wpdb->get_var("SELECT COUNT(*) FROM " . self::t('mesaj') . " WHERE durum=1"),
            'uye' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users}"), 'yeni' => (int) $wpdb->get_var("SELECT ID FROM {$wpdb->users} ORDER BY ID DESC LIMIT 1"));
        set_transient('sxf_ist', $c, 10 * MINUTE_IN_SECONDS); return $c;
    }
    /** çevrimiçi: son 10 dakikada forumu açanlar (IP saklanmaz, özet tutulur) */
    private static function cevrimici() {
        $l = get_transient('sxf_online'); if (!is_array($l)) $l = array(); $t = time();
        $k = is_user_logged_in() ? 'u' . get_current_user_id() : 'g' . substr(md5((isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '') . wp_salt('nonce')), 0, 12);
        $l[$k] = $t; foreach ($l as $a => $z) if ($t - $z > 600) unset($l[$a]);
        if (count($l) < 5000) set_transient('sxf_online', $l, 900);
        $u = array(); $g = 0; foreach (array_keys($l) as $a) { if ($a[0] === 'u') $u[] = (int) substr($a, 1); else $g++; }
        return array($u, $g);
    }

    /* =========================================================
     * Yönlendirme
     * ========================================================= */
    private function yol() { $p = isset($_SERVER['REQUEST_URI']) ? (string) strtok(wp_unslash($_SERVER['REQUEST_URI']), '?') : ''; $b = trim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/'); $p = trim($p, '/'); if ($b !== '' && strpos($p, $b . '/') === 0) $p = substr($p, strlen($b) + 1); return rawurldecode($p); }
    public function forum_mu() { $y = $this->yol(); return $y === self::YOL || strpos($y, self::YOL . '/') === 0; }
    public function yonlendir() {
        $y = $this->yol(); if ($y !== self::YOL && strpos($y, self::YOL . '/') !== 0) return;
        $r = trim(substr($y, strlen(self::YOL)), '/'); $p = $r === '' ? array() : explode('/', $r);
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sxf_islem'])) $this->islem();
        $s = max(1, isset($_GET['s']) ? (int) $_GET['s'] : 1);
        if (!$p) return $this->v_ana();
        if ($p[0] === 'konu' && isset($p[1]) && preg_match('/^(\d+)/', $p[1], $m)) return $this->v_konu((int) $m[1], $s, $p[1]);
        if ($p[0] === 'mesaj' && isset($p[1])) return $this->git_mesaj((int) $p[1]);
        if ($p[0] === 'yeni-konu') return $this->v_yeni();
        if ($p[0] === 'rozetler') return $this->v_rozetler();
        if ($p[0] === 'moderasyon') return $this->v_moderasyon();
        if ($p[0] === 'ara') return $this->v_ara($s);
        if ($p[0] === 'son-mesajlar') return $this->v_son($s);
        if ($p[0] === 'uye' && isset($p[1])) return $this->v_uye((int) $p[1]);
        if ($p[0] === 'duzenle' && isset($p[1])) return $this->v_duzenle((int) $p[1]);
        $b = self::bolum_slug($p[0]);
        if ($b && isset($p[1]) && $p[1] === 'yeni-konu') return $this->v_yeni($b);
        if ($b && !isset($p[1])) return $this->v_bolum($b, $s);
        $this->v_bos();
    }
    public static $forum_sayfasi = false;
    private function sayfa($baslik, $aciklama, $kanonik, $html, $ld = null, $noindex = false) {
        self::$forum_sayfasi = true;
        global $wp_query; if ($wp_query) { $wp_query->is_404 = false; $wp_query->is_page = true; } status_header(200);
        $tam = $baslik . ' | ' . get_bloginfo('name');
        add_filter('pre_get_document_title', function () use ($tam) { return $tam; }, 99);
        add_filter('wpseo_title', function () use ($tam) { return $tam; }, 99); add_filter('rank_math/frontend/title', function () use ($tam) { return $tam; }, 99);
        add_filter('wpseo_canonical', function () use ($kanonik) { return $kanonik; }, 99); add_filter('rank_math/frontend/canonical', function () use ($kanonik) { return $kanonik; }, 99);
        add_filter('wpseo_metadesc', function () use ($aciklama) { return $aciklama; }, 99); add_filter('rank_math/frontend/description', function () use ($aciklama) { return $aciklama; }, 99);
        if ($noindex) add_filter('wp_robots', function ($r) { $r['noindex'] = true; $r['follow'] = true; return $r; });
        remove_action('wp_head', 'rel_canonical');
        add_action('wp_head', function () use ($aciklama, $kanonik, $baslik, $ld) {
            if (!defined('WPSEO_VERSION') && !class_exists('RankMath')) echo '<meta name="description" content="' . esc_attr($aciklama) . '">' . "\n" . ($kanonik ? '<link rel="canonical" href="' . esc_url($kanonik) . '">' . "\n" : '') . '<meta property="og:title" content="' . esc_attr($baslik) . '"><meta property="og:description" content="' . esc_attr($aciklama) . '">' . "\n";
            if ($ld) echo '<script type="application/ld+json">' . wp_json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
            echo '<style id="sxf-css">' . SXF_Gorunum::css() . '</style>';
        }, 3);
        get_header();
        echo '<div class="sxf" id="sxf">' . $html . '</div><script id="sxf-js">' . SXF_Gorunum::js() . '</script>';
        get_footer(); exit;
    }
    private function v_bos() { $this->sayfa('Sayfa bulunamadı', 'Aradığınız forum sayfası bulunamadı.', '', $this->ust(array(array('Bulunamadı', ''))) . '<div class="sxf-kutu sxf-bosluk"><div class="sxf-bos-ik">🔎</div><h1>Aradığınız sayfa bulunamadı</h1><p>Konu silinmiş ya da taşınmış olabilir.</p><a class="sxf-btn" href="' . esc_url(self::url()) . '">Foruma dön</a></div>', null, true); }
    private function git_mesaj($id) {
        $m = self::mesaj($id); if (!$m || ($m->durum != 1 && !self::mod($m->bolum))) return $this->v_bos();
        global $wpdb; $k = self::konu($m->konu); if (!$k) return $this->v_bos();
        $once = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . self::t('mesaj') . " WHERE konu=%d AND durum=1 AND (tarih<%s OR (tarih=%s AND id<%d))", $k->id, $m->tarih, $m->tarih, $m->id));
        wp_safe_redirect(self::konu_url($k, (int) floor($once / self::MESAJ_SAYFA) + 1) . '#m' . $m->id, 302); exit;
    }

    /* =========================================================
     * Ortak parçalar
     * ========================================================= */
    private function ust($kirinti, $ara = true) {
        $u = wp_get_current_user(); $h = '<div class="sxf-ust"><nav class="sxf-kir" aria-label="Sayfa yolu"><a href="' . esc_url(home_url('/')) . '">Ana sayfa</a><span>›</span><a href="' . esc_url(self::url()) . '">Forum</a>';
        foreach ($kirinti as $k) $h .= '<span>›</span>' . ($k[1] ? '<a href="' . esc_url($k[1]) . '">' . esc_html($k[0]) . '</a>' : '<b>' . esc_html($k[0]) . '</b>');
        $h .= '</nav><div class="sxf-ust-sag">';
        if ($ara) $h .= '<form class="sxf-ara" action="' . esc_url(self::url('ara')) . '" method="get" role="search"><input type="search" name="q" placeholder="Forumda ara…" value="' . esc_attr(isset($_GET['q']) ? wp_unslash($_GET['q']) : '') . '" aria-label="Forumda ara"><button aria-label="Ara"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg></button></form>';
        $h .= '<a class="sxf-ust-l" href="' . esc_url(self::url('son-mesajlar')) . '">Yeni mesajlar</a>';
        if ($u->ID) $h .= '<a class="sxf-ust-l sxf-ust-yeni" href="' . esc_url(self::url('yeni-konu')) . '">✍️ Yeni konu</a>';
        if ($u->ID && self::herhangi_mod()) { $bn = self::mod_bekleyen(); $h .= '<a class="sxf-ust-l sxf-ust-mod" href="' . esc_url(self::url('moderasyon')) . '">🛡️ Moderasyon' . ($bn ? ' <b>' . $bn . '</b>' : '') . '</a>'; }
        $h .= $u->ID ? '<a class="sxf-ust-l sxf-ben" href="' . esc_url(self::uye_url($u->ID)) . '">' . self::avatar(self::uye($u->ID), 28) . '<span>' . esc_html(self::uye($u->ID)->ad) . '</span></a>' : '<a class="sxf-btn sxf-btn-k" href="' . esc_url(self::giris_url()) . '">Giriş yap / Üye ol</a>';
        return $h . '</div></div>' . $this->bildirim();
    }
    public static function mod_bekleyen() {
        global $wpdb; $bl = self::mod_bolumleri(); $kos = self::genel_mod() ? '1=1' : ($bl ? 'm.bolum IN (' . implode(',', array_map('intval', $bl)) . ')' : '1=0');
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM " . self::t('mesaj') . " m WHERE m.durum=0 AND $kos") + (int) $wpdb->get_var("SELECT COUNT(*) FROM " . self::t('sikayet') . " s JOIN " . self::t('mesaj') . " m ON m.id=s.mesaj WHERE s.durum=0 AND m.durum>=0 AND $kos");
    }
    private function bildirim() {
        if (empty($_GET['sxf'])) return ''; $k = sanitize_key($_GET['sxf']);
        $l = array('onay' => array('Mesajınız alındı. Spam önlemi nedeniyle moderatör onayından sonra yayımlanacak.', 'b'), 'silindi' => array('Silindi.', 'i'), 'tasindi' => array('Konu taşındı.', 'i'), 'kaydedildi' => array('Değişiklikler kaydedildi.', 'i'), 'sikayet' => array('Bildiriminiz moderatörlere iletildi. Teşekkürler.', 'i'));
        return isset($l[$k]) ? '<div class="sxf-uyari ' . $l[$k][1] . '">' . esc_html($l[$k][0]) . '</div>' : '';
    }
    private function sayfalama($top, $her, $s, $taban) {
        $n = (int) ceil($top / $her); if ($n < 2) return '';
        $u = function ($i) use ($taban) { return $i > 1 ? add_query_arg('s', $i, $taban) : remove_query_arg('s', $taban); };
        $h = '<nav class="sxf-sayfa" aria-label="Sayfalar"><span class="sxf-sayfa-bilgi">Sayfa ' . $s . ' / ' . $n . '</span>';
        if ($s > 1) $h .= '<a href="' . esc_url($u($s - 1)) . '" rel="prev">‹</a>';
        $son = 0; for ($i = 1; $i <= $n; $i++) { if ($i > 2 && $i < $n - 1 && abs($i - $s) > 2) { if ($son !== -1) $h .= '<span class="nokta">…</span>'; $son = -1; continue; } $son = $i; $h .= $i === $s ? '<b>' . $i . '</b>' : '<a href="' . esc_url($u($i)) . '">' . $i . '</a>'; }
        if ($s < $n) $h .= '<a href="' . esc_url($u($s + 1)) . '" rel="next">›</a>';
        return $h . '</nav>';
    }
    private function son_hucre($mid) {
        if (!$mid) return '<span class="sxf-yok">Henüz mesaj yok</span>';
        global $wpdb; $r = $wpdb->get_row($wpdb->prepare("SELECT m.id, m.uye, m.tarih, k.baslik, k.id kid, k.slug FROM " . self::t('mesaj') . " m JOIN " . self::t('konu') . " k ON k.id=m.konu WHERE m.id=%d", $mid));
        if (!$r) return '<span class="sxf-yok">—</span>'; $u = self::uye($r->uye);
        return '<div class="sxf-son">' . self::avatar($u, 32) . '<div><a class="sxf-son-k" href="' . esc_url(self::url('mesaj/' . $r->id)) . '" title="' . esc_attr($r->baslik) . '">' . esc_html(mb_strimwidth($r->baslik, 0, 46, '…')) . '</a><small><a href="' . esc_url(self::uye_url($u->id)) . '">' . esc_html($u->ad) . '</a> · ' . esc_html(self::once($r->tarih)) . '</small></div></div>';
    }
    private function alt_bilgi() {
        $i = self::istatistik(); list($on, $misafir) = self::cevrimici(); $yeni = $i['yeni'] ? self::uye($i['yeni']) : null;
        $adlar = array_slice(array_map(function ($id) { $u = SXF::uye($id); return '<a href="' . esc_url(SXF::uye_url($id)) . '">' . esc_html($u->ad) . '</a>'; }, $on), 0, 40);
        return '<section class="sxf-kutu sxf-ist"><div class="sxf-ist-bas">📊 Forum istatistikleri</div><div class="sxf-ist-ic"><div class="sxf-ist-sayi"><div><b>' . number_format_i18n($i['konu']) . '</b><span>Konu</span></div><div><b>' . number_format_i18n($i['mesaj']) . '</b><span>Mesaj</span></div><div><b>' . number_format_i18n($i['uye']) . '</b><span>Üye</span></div><div><b>' . (count($on) + $misafir) . '</b><span>Çevrimiçi</span></div></div>' .
            '<p class="sxf-ist-on"><span class="sxf-yesil"></span>Şu an <b>' . count($on) . '</b> üye ve <b>' . $misafir . '</b> ziyaretçi forumda' . ($adlar ? ': ' . implode(', ', $adlar) : '') . '</p>' . ($yeni && $yeni->var ? '<p class="sxf-ist-on">👋 En yeni üyemiz: <a href="' . esc_url(self::uye_url($yeni->id)) . '">' . esc_html($yeni->ad) . '</a></p>' : '') . '</div></section>';
    }

    /* =========================================================
     * Görünümler
     * ========================================================= */
    private function v_ana() {
        global $wpdb; $L = self::bolumler(); $h = $this->ust(array(), true);
        $h .= '<section class="sxf-hero"><div><span class="sxf-et">Topluluk</span><h1>Forum</h1><p>' . esc_html(self::ayar('aciklama')) . '</p></div><div class="sxf-hero-d">' . '<a class="sxf-btn" href="' . esc_url(is_user_logged_in() ? self::url('yeni-konu') : self::giris_url()) . '">✍️ Yeni konu aç</a>' . '<a class="sxf-btn sxf-btn-k" href="' . esc_url(self::url('son-mesajlar')) . '">🔥 Son mesajlar</a></div></section>';
        $h .= self::reklam('ust') . '<div id="sxf-bolumler">'; $ks = 0;
        foreach ($L as $k) {
            if ($k->ust) continue; $alt = array_filter($L, function ($b) use ($k) { return (int) $b->ust === (int) $k->id; }); if (!$alt) continue;
            if (++$ks === 3) $h .= self::reklam('liste_ara');
            $h .= '<section class="sxf-kutu sxf-kat" style="--r:' . esc_attr($k->renk ?: '#2563eb') . '"><header class="sxf-kat-bas"><h2><span>' . esc_html($k->ikon) . '</span>' . esc_html($k->ad) . '</h2><div class="sxf-kat-sut"><span>Konu</span><span>Mesaj</span><span>Son mesaj</span></div></header>';
            foreach ($alt as $b) $h .= $this->bolum_satir($b);
            $h .= '</section>';
        }
        $h .= '</div>';
        // son konular
        $son = $wpdb->get_results("SELECT * FROM " . self::t('konu') . " WHERE durum=1 ORDER BY son_tarih DESC LIMIT 8");
        if ($son) { $h .= '<section class="sxf-kutu sxf-kat" style="--r:#0ea5e9"><header class="sxf-kat-bas"><h2><span>🔥</span>Son hareketli konular</h2><div class="sxf-kat-sut"><span>Cevap</span><span>Görüntü</span><span>Son mesaj</span></div></header>'; foreach ($son as $k) $h .= $this->konu_satir($k, true); $h .= '</section>'; }
        $h .= self::reklam('alt') . $this->alt_bilgi();
        $this->sayfa('Forum', self::ayar('aciklama'), self::url(), $h, array('@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => 'Forum', 'url' => self::url(), 'description' => self::ayar('aciklama')));
    }
    /** bölüm satırı: alt bölümleri varsa sayılar toplanır ve alt bölümler çip olarak listelenir */
    private function bolum_satir($b) {
        $alt = self::altlar($b->id); $kn = (int) $b->konu_say; $mn = (int) $b->mesaj_say; $son = (int) $b->son_mesaj;
        foreach ($alt as $x) { $kn += (int) $x->konu_say; $mn += (int) $x->mesaj_say; $son = max($son, (int) $x->son_mesaj); }
        $cip = $alt ? '<div class="sxf-altb">' . implode('', array_map(function ($x) { return '<a href="' . esc_url(SXF::bolum_url($x)) . '">' . esc_html($x->ad) . ($x->konu_say ? ' <i>' . (int) $x->konu_say . '</i>' : '') . '</a>'; }, $alt)) . '</div>' : '';
        return '<div class="sxf-satir"><div class="sxf-ik">' . esc_html($b->ikon ?: '💬') . '</div><div class="sxf-ad"><a href="' . esc_url(self::bolum_url($b)) . '">' . esc_html($b->ad) . '</a>' . ($b->kilitli ? ' <span class="sxf-rozet">yalnızca yönetim</span>' : '') . ($b->aciklama ? '<p>' . esc_html($b->aciklama) . '</p>' : '') . $cip . '</div><div class="sxf-sayi"><b>' . number_format_i18n($kn) . '</b><span>konu</span></div><div class="sxf-sayi"><b>' . number_format_i18n($mn) . '</b><span>mesaj</span></div><div class="sxf-sonh">' . $this->son_hucre($son) . '</div></div>';
    }
    private function konu_satir($k, $bolum_goster = false) {
        $u = self::uye($k->uye); $n = (int) ceil(($k->cevap + 1) / self::MESAJ_SAYFA); $yeni = time() - strtotime($k->son_tarih . ' UTC') < 86400;
        $ik = $k->sabit ? '📌' : ($k->kilitli ? '🔒' : ($k->cevap >= 20 ? '🔥' : '💬'));
        $sl = ''; if ($n > 1) { $sl = '<span class="sxf-ks">'; for ($i = 1; $i <= $n; $i++) { if ($n > 5 && $i > 3 && $i < $n) { if ($i === 4) $sl .= '<i>…</i>'; continue; } $sl .= '<a href="' . esc_url(self::konu_url($k, $i)) . '">' . $i . '</a>'; } $sl .= '</span>'; }
        $b = $bolum_goster ? self::bolum($k->bolum) : null;
        return '<div class="sxf-satir sxf-konu' . ($k->sabit ? ' sabit' : '') . ($k->durum != 1 ? ' bekle' : '') . '"><div class="sxf-ik k">' . $ik . '</div><div class="sxf-ad">' . ($k->sabit ? '<span class="sxf-rozet s">Sabit</span> ' : '') . ($k->durum != 1 ? '<span class="sxf-rozet b">Onay bekliyor</span> ' : '') . '<a href="' . esc_url(self::konu_url($k)) . '">' . esc_html($k->baslik) . '</a>' . ($yeni ? ' <span class="sxf-rozet y">yeni</span>' : '') . '<p>' . esc_html($u->ad) . ' · ' . esc_html(self::once($k->tarih)) . ($b ? ' · <a href="' . esc_url(self::bolum_url($b)) . '">' . esc_html($b->ad) . '</a>' : '') . $sl . '</p></div><div class="sxf-sayi"><b>' . number_format_i18n($k->cevap) . '</b><span>cevap</span></div><div class="sxf-sayi"><b>' . number_format_i18n($k->goruntu) . '</b><span>görüntülenme</span></div><div class="sxf-sonh">' . $this->son_hucre($k->son_mesaj) . '</div></div>';
    }
    private function v_bolum($b, $s) {
        global $wpdb; $K = self::t('konu'); $mod = self::mod($b->id);
        $kosul = $mod ? 'durum>=0' : 'durum=1';
        $top = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $K WHERE bolum=%d AND $kosul", $b->id));
        $l = $wpdb->get_results($wpdb->prepare("SELECT * FROM $K WHERE bolum=%d AND $kosul ORDER BY sabit DESC, son_tarih DESC LIMIT %d OFFSET %d", $b->id, self::KONU_SAYFA, ($s - 1) * self::KONU_SAYFA));
        $kat = self::kategori($b); $acabilir = is_user_logged_in() && (!$b->kilitli || $mod);
        $h = $this->ust($this->kir_zincir($b));
        $h .= '<section class="sxf-bb"><div class="sxf-bb-ik">' . esc_html($b->ikon ?: '💬') . '</div><div><h1>' . esc_html($b->ad) . '</h1>' . ($b->aciklama ? '<p>' . esc_html($b->aciklama) . '</p>' : '') . '<small>' . number_format_i18n($b->konu_say + array_sum(array_map(function ($x) { return (int) $x->konu_say; }, self::altlar($b->id)))) . ' konu · ' . number_format_i18n($b->mesaj_say + array_sum(array_map(function ($x) { return (int) $x->mesaj_say; }, self::altlar($b->id)))) . ' mesaj</small></div><div class="sxf-bb-d">' . ($acabilir ? '<a class="sxf-btn" href="' . esc_url(self::url($b->slug . '/yeni-konu')) . '">✍️ Yeni konu aç</a>' : (!is_user_logged_in() ? '<a class="sxf-btn" href="' . esc_url(self::giris_url()) . '">Konu açmak için giriş yapın</a>' : '')) . '</div></section>';
        $taban = self::bolum_url($b); $h .= self::reklam('ust');
        $alt = self::altlar($b->id);
        if ($alt) { $h .= '<section class="sxf-kutu sxf-kat" style="--r:' . esc_attr($kat && $kat->renk ? $kat->renk : '#2563eb') . '"><header class="sxf-kat-bas"><h2>Alt bölümler</h2><div class="sxf-kat-sut"><span>Konu</span><span>Mesaj</span><span>Son mesaj</span></div></header>'; foreach ($alt as $x) $h .= $this->bolum_satir($x); $h .= '</section>'; }
        $h .= $this->sayfalama($top, self::KONU_SAYFA, $s, $taban);
        if (!($alt && !$l && $s === 1)) {
        $h .= '<section class="sxf-kutu sxf-kat" style="--r:' . esc_attr($kat && $kat->renk ? $kat->renk : '#2563eb') . '"><header class="sxf-kat-bas"><h2>Konular</h2><div class="sxf-kat-sut"><span>Cevap</span><span>Görüntü</span><span>Son mesaj</span></div></header>';
        if (!$l) $h .= '<div class="sxf-bosluk"><div class="sxf-bos-ik">🌱</div><p>Bu bölümde henüz konu yok. İlk konuyu siz açın!</p></div>';
        $sabit = false; $i = 0; foreach ($l as $k) { if ($sabit && !$k->sabit) $h .= '<div class="sxf-ayrac">Konular</div>'; $sabit = (bool) $k->sabit; $h .= $this->konu_satir($k); if (++$i === 5 && count($l) > 7) $h .= self::reklam('liste_ara'); }
        $h .= '</section>' . $this->sayfalama($top, self::KONU_SAYFA, $s, $taban) . self::reklam('alt');
        }
        $this->sayfa($b->ad . ($s > 1 ? ' – Sayfa ' . $s : '') . ' – Forum', $b->aciklama ?: ($b->ad . ' hakkında sorular, deneyimler ve paylaşımlar.'), $s > 1 ? add_query_arg('s', $s, $taban) : $taban, $h);
    }
    private function v_konu($id, $s, $parca) {
        global $wpdb; $k = self::konu($id); $mod = $k ? self::mod($k->bolum) : false; $uid = get_current_user_id();
        if (!$k || $k->durum < 0 || ($k->durum == 0 && !$mod && (int) $k->uye !== $uid)) return $this->v_bos();
        if ($parca !== $k->id . '-' . $k->slug) { wp_safe_redirect(self::konu_url($k, $s), 301); exit; }
        $b = self::bolum($k->bolum); $kat = $b ? self::kategori($b) : null; $M = self::t('mesaj');
        if (empty($_COOKIE['sxf_g_' . $k->id])) { $wpdb->query($wpdb->prepare("UPDATE " . self::t('konu') . " SET goruntu=goruntu+1 WHERE id=%d", $k->id)); setcookie('sxf_g_' . $k->id, '1', time() + 3600, COOKIEPATH ?: '/', COOKIE_DOMAIN); $k->goruntu++; }
        $kosul = $mod ? 'durum>=0' : ($uid ? $wpdb->prepare('(durum=1 OR (durum=0 AND uye=%d))', $uid) : 'durum=1');
        $top = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $M WHERE konu=%d AND $kosul", $k->id));
        $n = max(1, (int) ceil($top / self::MESAJ_SAYFA)); if ($s > $n) $s = $n;
        $l = $wpdb->get_results($wpdb->prepare("SELECT * FROM $M WHERE konu=%d AND $kosul ORDER BY tarih ASC, id ASC LIMIT %d OFFSET %d", $k->id, self::MESAJ_SAYFA, ($s - 1) * self::MESAJ_SAYFA));
        $benim = array(); if ($uid && $l) { $ids = implode(',', array_map('intval', wp_list_pluck($l, 'id'))); $benim = array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT mesaj FROM " . self::t('begeni') . " WHERE uye=%d AND mesaj IN ($ids)", $uid))); }
        $taban = self::konu_url($k);
        $h = $this->ust(array_merge($b ? $this->kir_zincir($b, false) : array(), array(array(mb_strimwidth($k->baslik, 0, 60, '…'), ''))));
        $h .= '<section class="sxf-kb"><div><h1>' . ($k->sabit ? '<span class="sxf-rozet s">Sabit</span> ' : '') . ($k->kilitli ? '<span class="sxf-rozet k">🔒 Kilitli</span> ' : '') . esc_html($k->baslik) . '</h1><small>' . esc_html(self::uye($k->uye)->ad) . ' başlattı · ' . esc_html(self::tam_tarih($k->tarih)) . ' · ' . number_format_i18n($k->cevap) . ' cevap · ' . number_format_i18n($k->goruntu) . ' görüntülenme</small></div><div class="sxf-bb-d">' . ($uid ? '<button type="button" class="sxf-btn sxf-btn-k sxf-takip' . (in_array((int) $k->id, self::takipler($uid), true) ? ' on' : '') . '" data-takip="' . (int) $k->id . '">' . (in_array((int) $k->id, self::takipler($uid), true) ? '🔔 Takip ediliyor' : '🔕 Takip et') . '</button>' : '') . ($uid && (!$k->kilitli || $mod) ? '<a class="sxf-btn" href="#sxf-cevap">↩ Cevap yaz</a>' : '') . '</div></section>';
        if ($mod) $h .= $this->mod_cubuk($k);
        $h .= $this->sayfalama($top, self::MESAJ_SAYFA, $s, $taban) . self::reklam('ust');
        $sira = ($s - 1) * self::MESAJ_SAYFA; $ar = self::reklam_aralik(); $i = 0;
        foreach ($l as $m) { $h .= $this->mesaj_html($m, $k, ++$sira, in_array((int) $m->id, $benim, true)); $i++;
            if ($i < count($l)) { if ($sira === 1) $h .= self::reklam('konu_ilk'); elseif ($i % $ar === 0) $h .= self::reklam('konu_ara'); } elseif ($sira === 1) $h .= self::reklam('konu_ilk'); }
        $h .= $this->sayfalama($top, self::MESAJ_SAYFA, $s, $taban) . self::reklam('alt');
        if ($k->kilitli && !$mod) $h .= '<div class="sxf-kutu sxf-bosluk"><p>🔒 Bu konu kilitlendi; yeni cevap yazılamaz.</p></div>';
        elseif (!$uid) $h .= '<div class="sxf-kutu sxf-bosluk sxf-katil"><div class="sxf-bos-ik">💬</div><h3>Tartışmaya katılın</h3><p>Cevap yazmak için giriş yapın ya da ücretsiz üye olun.</p><a class="sxf-btn" href="' . esc_url(self::giris_url()) . '">Giriş yap / Üye ol</a></div>';
        else $h .= '<section class="sxf-kutu sxf-yaz" id="sxf-cevap"><h3>↩ Cevap yaz</h3>' . $this->editor('cevap', '', array('konu' => $k->id)) . '</section>';
        // benzer konular
        $bz = $wpdb->get_results($wpdb->prepare("SELECT * FROM " . self::t('konu') . " WHERE bolum=%d AND durum=1 AND id<>%d ORDER BY son_tarih DESC LIMIT 5", $k->bolum, $k->id));
        if ($bz) { $h .= '<section class="sxf-kutu sxf-kat" style="--r:#64748b"><header class="sxf-kat-bas"><h2>Bu bölümdeki diğer konular</h2><div class="sxf-kat-sut"><span>Cevap</span><span>Görüntü</span><span>Son mesaj</span></div></header>'; foreach ($bz as $x) $h .= $this->konu_satir($x); $h .= '</section>'; }
        $ilk = $l ? $l[0] : self::mesaj($k->ilk_mesaj); $ac = $ilk ? self::ozet($ilk->icerik, 155) : $k->baslik;
        $ld = array('@context' => 'https://schema.org', '@type' => 'DiscussionForumPosting', 'headline' => $k->baslik, 'url' => $taban, 'datePublished' => gmdate('c', strtotime($k->tarih . ' UTC')), 'author' => array('@type' => 'Person', 'name' => self::uye($k->uye)->ad, 'url' => self::uye_url($k->uye)), 'text' => $ilk ? self::ozet($ilk->icerik, 500) : '', 'interactionStatistic' => array(array('@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/CommentAction', 'userInteractionCount' => (int) $k->cevap), array('@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/ViewAction', 'userInteractionCount' => (int) $k->goruntu)));
        $this->sayfa($k->baslik . ($s > 1 ? ' – Sayfa ' . $s : ''), $ac, $s > 1 ? add_query_arg('s', $s, $taban) : $taban, $h, $ld, $k->durum != 1);
    }
    private function mod_cubuk($k) {
        $opt = ''; foreach (self::bolumler() as $b) if ($b->ust && self::mod($b->id)) $opt .= '<option value="' . (int) $b->id . '"' . selected($b->id, $k->bolum, false) . '>' . esc_html($b->ad) . '</option>';
        $f = function ($islem, $etiket, $ek = '', $onay = '') use ($k) { return '<form method="post" class="sxf-satirici"' . ($onay ? ' data-onay="' . esc_attr($onay) . '"' : '') . '>' . wp_nonce_field('sxf_mod', '_sxf', false, false) . '<input type="hidden" name="sxf_islem" value="' . $islem . '"><input type="hidden" name="konu" value="' . (int) $k->id . '">' . $ek . '<button class="sxf-mbtn">' . $etiket . '</button></form>'; };
        return '<div class="sxf-mod"><span>🛡️ Moderasyon</span>' . ($k->durum == 0 ? $f('konu_onay', '✓ Konuyu onayla') : '') . $f('sabitle', $k->sabit ? 'Sabitlemeyi kaldır' : '📌 Sabitle') . $f('kilitle', $k->kilitli ? '🔓 Kilidi aç' : '🔒 Kilitle') . (substr_count($opt, '<option') > 1 ? $f('tasi', 'Taşı', '<select name="bolum">' . $opt . '</select>') : '') . $f('konu_sil', '🗑 Konuyu sil', '', 'Konu ve tüm mesajları silinsin mi?') . '</div>';
    }
    private function mesaj_html($m, $k, $no, $begendim) {
        $u = self::uye($m->uye); $r = self::rutbe($u, $k->bolum); $uid = get_current_user_id(); $mod = self::mod($k->bolum); $kendi = $uid && (int) $m->uye === $uid;
        $h = '<article class="sxf-mesaj' . ($m->durum != 1 ? ' bekle' : '') . '" id="m' . (int) $m->id . '"><aside class="sxf-yazar">' . self::avatar($u, 64) . '<div class="sxf-yazar-ic"><a class="sxf-yazar-ad" href="' . esc_url(self::uye_url($u->id)) . '">' . esc_html($u->ad) . '</a><span class="sxf-rutbe r-' . $r[1] . '">' . esc_html($r[0]) . '</span>' . ($u->unvan ? '<span class="sxf-unvan">' . esc_html($u->unvan) . '</span>' : '') . self::rozet_satir($u->id) . '<dl><div><dt>Mesaj</dt><dd>' . number_format_i18n($u->mesaj) . '</dd></div>' . ($u->kayit ? '<div><dt>Katılım</dt><dd>' . esc_html(wp_date('M Y', strtotime($u->kayit . ' UTC'))) . '</dd></div>' : '') . '</dl></div></aside>';
        $h .= '<div class="sxf-govde"><header class="sxf-mbas"><time datetime="' . esc_attr(gmdate('c', strtotime($m->tarih . ' UTC'))) . '" title="' . esc_attr(self::tam_tarih($m->tarih)) . '">' . esc_html(self::once($m->tarih)) . '</time>' . ($m->durum != 1 ? '<span class="sxf-rozet b">Onay bekliyor</span>' : '') . '<a class="sxf-no" href="' . esc_url(self::url('mesaj/' . $m->id)) . '" data-kopya title="Bağlantıyı kopyala">#' . $no . '</a></header>';
        $h .= '<div class="sxf-icerik">' . self::bicim($m->icerik) . '</div>';
        if ($m->duzenleyen) $h .= '<p class="sxf-duz">✎ ' . esc_html(self::uye($m->duzenleyen)->ad) . ' tarafından ' . esc_html(self::once($m->duzenleme)) . ' düzenlendi</p>';
        if ($u->imza) $h .= '<div class="sxf-imza">' . self::bicim($u->imza) . '</div>';
        $h .= '<div class="sxf-malt"><button type="button" class="sxf-begen' . ($begendim ? ' on' : '') . '" data-begen="' . (int) $m->id . '"' . (!$uid || $kendi ? ' disabled' : '') . ' title="' . ($kendi ? 'Kendi mesajınızı beğenemezsiniz' : 'Beğen') . '">👍 <span>' . (int) $m->begeni . '</span></button><div class="sxf-malt-sag">';
        if ($uid && (!$k->kilitli || $mod)) $h .= '<button type="button" class="sxf-l" data-alinti="' . (int) $m->id . '" data-ad="' . esc_attr($u->ad) . '">❝ Alıntıla</button>';
        if ($kendi || $mod) $h .= '<a class="sxf-l" href="' . esc_url(self::url('duzenle/' . $m->id)) . '">✎ Düzenle</a>';
        if ($mod) { if ($m->durum == 0) $h .= '<form method="post" class="sxf-satirici">' . wp_nonce_field('sxf_mod', '_sxf', false, false) . '<input type="hidden" name="sxf_islem" value="mesaj_onay"><input type="hidden" name="mesaj" value="' . (int) $m->id . '"><button class="sxf-l ok">✓ Onayla</button></form>'; if ((int) $m->id !== (int) $k->ilk_mesaj) $h .= '<form method="post" class="sxf-satirici" data-onay="Mesaj silinsin mi?">' . wp_nonce_field('sxf_mod', '_sxf', false, false) . '<input type="hidden" name="sxf_islem" value="mesaj_sil"><input type="hidden" name="mesaj" value="' . (int) $m->id . '"><button class="sxf-l sil">🗑 Sil</button></form>'; }
        if ($uid && !$kendi) $h .= '<button type="button" class="sxf-l" data-sikayet="' . (int) $m->id . '">⚑ Bildir</button>';
        $h .= '</div></div><textarea hidden class="sxf-ham" data-ham="' . (int) $m->id . '">' . esc_textarea($m->icerik) . '</textarea></div></article>';
        return $h;
    }
    public static function rozet_satir($uid, $en = 6) {
        if (!$uid) return ''; $l = array_slice(self::rozet_liste($uid), 0, $en); if (!$l) return '';
        return '<a class="sxf-rozetler" href="' . esc_url(self::uye_url($uid)) . '#rozetler">' . implode('', array_map(function ($x) { return '<span title="' . esc_attr($x[1] . ' – ' . $x[2]) . '">' . $x[0] . '</span>'; }, $l)) . '</a>';
    }
    /** imzalı zaman damgası: formun en az birkaç saniye açık kalmasını şart koşar (bot önlemi) */
    private static function damga() { $t = time(); return $t . '.' . substr(hash_hmac('sha256', (string) $t, wp_salt('nonce')), 0, 16); }
    private static function damga_ok($d) { $p = explode('.', (string) $d); if (count($p) !== 2 || !hash_equals(substr(hash_hmac('sha256', $p[0], wp_salt('nonce')), 0, 16), $p[1])) return false; $f = time() - (int) $p[0]; return $f >= 3 && $f < 86400; }
    private function editor($islem, $deger, $gizli = array(), $baslik = null, $ek = '') {
        $h = '<form method="post" class="sxf-form" data-editor>' . wp_nonce_field('sxf_yaz', '_sxf', false, false) . '<input type="hidden" name="sxf_islem" value="' . esc_attr($islem) . '"><input type="hidden" name="sxf_d" value="' . esc_attr(self::damga()) . '">';
        foreach ($gizli as $k => $v) $h .= '<input type="hidden" name="' . esc_attr($k) . '" value="' . esc_attr($v) . '">';
        $h .= '<div class="sxf-hp" aria-hidden="true"><label>Web siteniz<input type="text" name="web_adresi" tabindex="-1" autocomplete="off"></label></div>';
        $h .= $ek;
        if ($baslik !== null) $h .= '<label class="sxf-bas-l"><span>Konu başlığı</span><input type="text" name="baslik" maxlength="150" required minlength="5" value="' . esc_attr($baslik) . '" placeholder="Konuyu kısaca ve açıkça anlatan bir başlık"></label>';
        $h .= '<div class="sxf-ed"><div class="sxf-arac" role="toolbar">' .
            '<button type="button" data-t="b" title="Kalın"><b>B</b></button><button type="button" data-t="i" title="İtalik"><i>I</i></button><button type="button" data-t="u" title="Altı çizili"><u>U</u></button><button type="button" data-t="s" title="Üstü çizili"><s>S</s></button><span class="ay"></span>' .
            '<button type="button" data-t="url" title="Bağlantı">🔗</button><button type="button" data-t="img" title="Resim (bağlantı)">🖼️</button><button type="button" data-t="quote" title="Alıntı">❝</button><button type="button" data-t="code" title="Kod">&lt;/&gt;</button><button type="button" data-t="list" title="Liste">☰</button><span class="ay"></span>' .
            '<button type="button" data-emo title="İfade">😊</button><div class="sxf-emo" hidden>' . implode('', array_map(function ($e) { return '<button type="button">' . $e . '</button>'; }, array('😊', '😂', '🙂', '😉', '😍', '🤔', '😢', '😮', '😎', '🙏', '👍', '👎', '👏', '💪', '🎉', '❤️', '✅', '❌', '📚', '📝', '💡', '⚠️'))) . '</div>' .
            '<span class="sxf-arac-sag"><button type="button" class="sxf-sek on" data-sek="yaz">Yaz</button><button type="button" class="sxf-sek" data-sek="onizle">Önizle</button></span></div>' .
            '<textarea name="icerik" rows="9" required minlength="2" maxlength="20000" placeholder="Mesajınızı yazın… Saygılı bir dil kullanın; kişisel bilgilerinizi paylaşmayın.">' . esc_textarea($deger) . '</textarea><div class="sxf-onizle sxf-icerik" hidden></div></div>';
        return $h . '<div class="sxf-form-alt"><small>Biçimlendirme için araç çubuğunu kullanın. Bağlantılar “nofollow” olarak eklenir.</small><button class="sxf-btn" type="submit">' . ($islem === 'yeni_konu' ? 'Konuyu aç' : ($islem === 'duzenle' ? 'Kaydet' : 'Cevabı gönder')) . '</button></div></form>';
    }
    /** yeni konu: bölüm verilmezse konu açan kişi listeden seçer */
    private function v_yeni($b = null) {
        if (!is_user_logged_in()) { wp_safe_redirect(self::giris_url()); exit; }
        if (!$b && !empty($_GET['bolum'])) $b = self::bolum_slug(sanitize_title(wp_unslash($_GET['bolum'])));
        if ($b && $b->kilitli && !self::mod($b->id)) $b = null;
        $sec = $b ? (int) $b->id : (int) (isset($_POST['bolum']) ? $_POST['bolum'] : 0);
        $opt = '<option value="">— Bölüm seçin —</option>'; $L = self::bolumler();
        foreach ($L as $k) { if ($k->ust) continue; $alt = '';
            foreach (self::altlar($k->id) as $x) { if (!$x->kilitli || self::mod($x->id)) $alt .= '<option value="' . (int) $x->id . '"' . selected($sec, $x->id, false) . '>' . esc_html(($x->ikon ? $x->ikon . ' ' : '') . $x->ad) . '</option>';
                foreach (self::altlar($x->id) as $y) if (!$y->kilitli || self::mod($y->id)) $alt .= '<option value="' . (int) $y->id . '"' . selected($sec, $y->id, false) . '>&nbsp;&nbsp;&nbsp;↳ ' . esc_html($y->ad) . '</option>'; }
            if ($alt) $opt .= '<optgroup label="' . esc_attr($k->ad) . '">' . $alt . '</optgroup>'; }
        $secim = '<label class="sxf-bas-l"><span>Bölüm</span><select name="bolum" required class="sxf-sec">' . $opt . '</select><small class="sxf-not">Konunuz hangi bölümle ilgiliyse onu seçin; doğru bölüm daha hızlı cevap almanızı sağlar.</small></label>';
        $h = $this->ust($b ? array_merge($this->kir_zincir($b, false), array(array('Yeni konu', ''))) : array(array('Yeni konu', '')), false);
        $h .= '<section class="sxf-kutu sxf-yaz"><h1>✍️ Yeni konu aç</h1><ul class="sxf-ipucu"><li>Başlık konuyu net anlatsın; “Yardım!” gibi başlıklar yerine sorunuzu yazın.</li><li>Aynı konuyu birden fazla bölümde açmayın; önce aramayı deneyin.</li><li>Öğrenci adı, T.C. kimlik no, telefon gibi kişisel bilgileri paylaşmayın.</li></ul>' . $this->editor('yeni_konu', isset($_POST['icerik']) ? wp_unslash($_POST['icerik']) : '', array(), isset($_POST['baslik']) ? wp_unslash($_POST['baslik']) : '', $secim) . '</section>';
        $this->sayfa('Yeni konu aç – Forum', 'Forumda yeni konu açın', '', $h, null, true);
    }
    private function v_rozetler() {
        $h = $this->ust(array(array('Seviye ve rozetler', ''))) . '<section class="sxf-bb"><div class="sxf-bb-ik">🏅</div><div><h1>Seviye ve rozetler</h1><p>Foruma katkı verdikçe seviyeniz yükselir ve rozet kazanırsınız. Rozetler mesajlarınızda ve profilinizde görünür; herkese açık bir sıralama yoktur.</p></div></section>';
        $h .= '<section class="sxf-kutu sxf-yaz"><h3>Seviyeler (mesaj sayısına göre)</h3><div class="sxf-rozet-izgara">'; foreach (self::seviyeler() as $i => $x) $h .= '<div><span>' . $x[1] . '</span><b>Seviye ' . ($i + 1) . ' · ' . esc_html($x[2]) . '</b><small>' . ($x[0] ? number_format_i18n($x[0]) . '+ mesaj' : 'Yeni katılan') . '</small></div>'; $h .= '</div></section>';
        $T = self::rozet_tanim(); $oz = self::ozel_rozetler(); $kaz = ''; $ozl = '';
        foreach ($T as $k => $x) { $c = '<div><span>' . $x[0] . '</span><b>' . esc_html($x[1]) . '</b><small>' . esc_html($x[2]) . '</small></div>'; if (in_array($k, $oz, true)) $ozl .= $c; else $kaz .= $c; }
        $h .= '<section class="sxf-kutu sxf-yaz"><h3>Katkıyla kazanılan rozetler</h3><div class="sxf-rozet-izgara">' . $kaz . '</div></section><section class="sxf-kutu sxf-yaz"><h3>Yönetimin verdiği rozetler</h3><p class="sxf-not" style="margin-bottom:10px">Bu rozetler başvuru ya da değerlendirme sonrasında forum yönetimi tarafından verilir.</p><div class="sxf-rozet-izgara">' . $ozl . '</div></section>';
        $this->sayfa('Seviye ve rozetler – Forum', 'Forum seviyeleri ve rozetleri: konu açarak, cevap yazarak ve beğeni alarak kazanılır.', self::url('rozetler'), $h);
    }
    /** ön yüz moderasyon paneli: moderatörler yönetim paneline girmeden kendi bölümlerini yönetir */
    private function v_moderasyon() {
        if (!self::herhangi_mod()) return $this->v_bos();
        global $wpdb; $genel = self::genel_mod(); $bl = self::mod_bolumleri(); $M = self::t('mesaj'); $K = self::t('konu');
        $kos = $genel ? '1=1' : ($bl ? 'm.bolum IN (' . implode(',', array_map('intval', $bl)) . ')' : '1=0');
        $bek = $wpdb->get_results("SELECT m.*, k.baslik FROM $M m JOIN $K k ON k.id=m.konu WHERE m.durum=0 AND $kos ORDER BY m.tarih ASC LIMIT 100");
        $sk = $wpdb->get_results("SELECT s.*, m.icerik, m.uye muye, m.bolum, k.baslik FROM " . self::t('sikayet') . " s JOIN $M m ON m.id=s.mesaj JOIN $K k ON k.id=m.konu WHERE s.durum=0 AND m.durum>=0 AND $kos ORDER BY s.tarih DESC LIMIT 100");
        $f = function ($islem, $ad, $alan, $deger, $sinif = '', $onay = '') { return '<form method="post" class="sxf-satirici"' . ($onay ? ' data-onay="' . esc_attr($onay) . '"' : '') . '>' . wp_nonce_field('sxf_mod', '_sxf', false, false) . '<input type="hidden" name="sxf_islem" value="' . $islem . '"><input type="hidden" name="' . $alan . '" value="' . (int) $deger . '"><input type="hidden" name="geri" value="1"><button class="sxf-mbtn ' . $sinif . '">' . $ad . '</button></form>'; };
        $h = $this->ust(array(array('Moderasyon', ''))) . '<section class="sxf-bb"><div class="sxf-bb-ik">🛡️</div><div><h1>Moderasyon</h1><p>' . ($genel ? 'Tüm bölümlerde moderatörsünüz.' : 'Moderatör olduğunuz bölümler: ' . esc_html(implode(', ', array_filter(array_map(function ($id) { $b = SXF::bolum($id); return $b ? $b->ad : ''; }, $bl))))) . '</p><small>Konu sayfalarında sabitleme, kilitleme, taşıma ve silme düğmeleri yalnızca bu bölümlerde görünür.</small></div></section>';
        $h .= '<section class="sxf-kutu sxf-kat" style="--r:#f59e0b"><header class="sxf-kat-bas"><h2>⏳ Onay bekleyen mesajlar (' . count($bek) . ')</h2></header>';
        foreach ($bek as $m) { $b = self::bolum($m->bolum); $h .= '<div class="sxf-modsat"><div><a href="' . esc_url(self::url('mesaj/' . $m->id)) . '"><b>' . esc_html($m->baslik) . '</b></a><small>' . esc_html(self::uye($m->uye)->ad) . ' · ' . esc_html(self::once($m->tarih)) . ($b ? ' · ' . esc_html($b->ad) : '') . '</small><p>' . esc_html(self::ozet($m->icerik, 260)) . '</p></div><div class="sxf-modd">' . $f('mesaj_onay', '✓ Onayla', 'mesaj', $m->id, 'ok') . $f('mesaj_sil', '🗑 Sil', 'mesaj', $m->id, 'sil', 'Mesaj silinsin mi?') . '</div></div>'; }
        if (!$bek) $h .= '<div class="sxf-bosluk"><p>Onay bekleyen mesaj yok. 👍</p></div>';
        $h .= '</section><section class="sxf-kutu sxf-kat" style="--r:#dc2626"><header class="sxf-kat-bas"><h2>⚑ Bildirilen mesajlar (' . count($sk) . ')</h2></header>';
        foreach ($sk as $x) { $h .= '<div class="sxf-modsat"><div><a href="' . esc_url(self::url('mesaj/' . $x->mesaj)) . '"><b>' . esc_html($x->baslik) . '</b></a><small>Yazan: ' . esc_html(self::uye($x->muye)->ad) . ' · Bildiren: ' . esc_html(self::uye($x->uye)->ad) . ($x->neden ? ' · “' . esc_html($x->neden) . '”' : '') . '</small><p>' . esc_html(self::ozet($x->icerik, 260)) . '</p></div><div class="sxf-modd">' . $f('sikayet_kapat', 'Sorun yok', 'sikayet', $x->id) . $f('mesaj_sil', '🗑 Mesajı sil', 'mesaj', $x->mesaj, 'sil', 'Mesaj silinsin mi?') . '</div></div>'; }
        if (!$sk) $h .= '<div class="sxf-bosluk"><p>Bildirilen mesaj yok.</p></div>';
        $h .= '</section>';
        $this->sayfa('Moderasyon – Forum', 'Moderasyon', '', $h, null, true);
    }
    private function v_duzenle($id) {
        $m = self::mesaj($id); $uid = get_current_user_id(); if (!$m || !$uid || ((int) $m->uye !== $uid && !self::mod($m->bolum))) return $this->v_bos();
        $k = self::konu($m->konu); $ilk = (int) $k->ilk_mesaj === (int) $m->id; $b = self::bolum($k->bolum);
        $h = $this->ust(array(array($b ? $b->ad : '', $b ? self::bolum_url($b) : ''), array(mb_strimwidth($k->baslik, 0, 50, '…'), self::konu_url($k)), array('Düzenle', '')), false);
        $h .= '<section class="sxf-kutu sxf-yaz"><h1>✎ Mesajı düzenle</h1>' . $this->editor('duzenle', $m->icerik, array('mesaj' => $m->id), $ilk ? $k->baslik : null) . '</section>';
        $this->sayfa('Mesajı düzenle', 'Mesajı düzenle', '', $h, null, true);
    }
    private function v_ara($s) {
        global $wpdb; $q = trim(sanitize_text_field(isset($_GET['q']) ? wp_unslash($_GET['q']) : '')); $h = $this->ust(array(array('Arama', '')));
        $h .= '<section class="sxf-bb"><div class="sxf-bb-ik">🔎</div><div><h1>' . ($q !== '' ? '“' . esc_html($q) . '” için sonuçlar' : 'Forumda ara') . '</h1></div></section>';
        if (mb_strlen($q) >= 2) {
            $like = '%' . $wpdb->esc_like($q) . '%'; $K = self::t('konu'); $M = self::t('mesaj');
            $top = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT k.id) FROM $K k JOIN $M m ON m.konu=k.id AND m.durum=1 WHERE k.durum=1 AND (k.baslik LIKE %s OR m.icerik LIKE %s)", $like, $like));
            $l = $wpdb->get_results($wpdb->prepare("SELECT DISTINCT k.* FROM $K k JOIN $M m ON m.konu=k.id AND m.durum=1 WHERE k.durum=1 AND (k.baslik LIKE %s OR m.icerik LIKE %s) ORDER BY (k.baslik LIKE %s) DESC, k.son_tarih DESC LIMIT %d OFFSET %d", $like, $like, $like, self::KONU_SAYFA, ($s - 1) * self::KONU_SAYFA));
            $taban = add_query_arg('q', rawurlencode($q), self::url('ara'));
            $h .= '<p class="sxf-sonuc-say">' . number_format_i18n($top) . ' konu bulundu.</p>' . self::reklam('ust') . '<section class="sxf-kutu sxf-kat" style="--r:#2563eb"><header class="sxf-kat-bas"><h2>Sonuçlar</h2><div class="sxf-kat-sut"><span>Cevap</span><span>Görüntü</span><span>Son mesaj</span></div></header>';
            $i = 0; foreach ($l as $k) { $h .= $this->konu_satir($k, true); if (++$i === 5 && count($l) > 7) $h .= self::reklam('liste_ara'); }
            if (!$l) $h .= '<div class="sxf-bosluk"><p>Sonuç bulunamadı. Farklı kelimelerle deneyin ya da yeni bir konu açın.</p></div>';
            $h .= '</section>' . $this->sayfalama($top, self::KONU_SAYFA, $s, $taban);
        }
        $this->sayfa($q ? 'Forumda ara: ' . $q : 'Forumda ara', 'Forum konularında arama', self::url('ara'), $h, null, true);
    }
    private function v_son($s) {
        global $wpdb; $K = self::t('konu'); $top = min(200, (int) $wpdb->get_var("SELECT COUNT(*) FROM $K WHERE durum=1"));
        $l = $wpdb->get_results($wpdb->prepare("SELECT * FROM $K WHERE durum=1 ORDER BY son_tarih DESC LIMIT %d OFFSET %d", self::KONU_SAYFA, ($s - 1) * self::KONU_SAYFA));
        $h = $this->ust(array(array('Son mesajlar', ''))) . '<section class="sxf-bb"><div class="sxf-bb-ik">🔥</div><div><h1>Son mesajlar</h1><p>Forumda en son cevap yazılan konular</p></div></section><section class="sxf-kutu sxf-kat" style="--r:#ea580c"><header class="sxf-kat-bas"><h2>Konular</h2><div class="sxf-kat-sut"><span>Cevap</span><span>Görüntü</span><span>Son mesaj</span></div></header>';
        $i = 0; foreach ($l as $k) { $h .= $this->konu_satir($k, true); if (++$i === 5 && count($l) > 7) $h .= self::reklam('liste_ara'); } if (!$l) $h .= '<div class="sxf-bosluk"><p>Henüz konu açılmadı.</p></div>';
        $h .= '</section>' . $this->sayfalama($top, self::KONU_SAYFA, $s, self::url('son-mesajlar'));
        $this->sayfa('Son mesajlar – Forum', 'Forumda en son cevap yazılan konular.', self::url('son-mesajlar'), $h, null, $s > 1);
    }
    private function v_uye($id) {
        global $wpdb; $u = self::uye($id); if (!$u->var) return $this->v_bos(); $r = self::rutbe($u); $ben = get_current_user_id() === $u->id;
        $konular = $wpdb->get_results($wpdb->prepare("SELECT * FROM " . self::t('konu') . " WHERE uye=%d AND durum=1 ORDER BY tarih DESC LIMIT 10", $id));
        $mesajlar = $wpdb->get_results($wpdb->prepare("SELECT m.*, k.baslik, k.slug FROM " . self::t('mesaj') . " m JOIN " . self::t('konu') . " k ON k.id=m.konu WHERE m.uye=%d AND m.durum=1 AND k.durum=1 ORDER BY m.tarih DESC LIMIT 10", $id));
        $begeni = (int) $wpdb->get_var($wpdb->prepare("SELECT SUM(begeni) FROM " . self::t('mesaj') . " WHERE uye=%d AND durum=1", $id));
        $h = $this->ust(array(array('Üyeler', ''), array($u->ad, '')));
        $h .= '<section class="sxf-kutu sxf-profil">' . self::avatar($u, 96) . '<div><h1>' . esc_html($u->ad) . '</h1><span class="sxf-rutbe r-' . $r[1] . '">' . esc_html($r[0]) . '</span>' . ($u->unvan ? ' <span class="sxf-unvan">' . esc_html($u->unvan) . '</span>' : '') . '<div class="sxf-ist-sayi"><div><b>' . number_format_i18n($u->mesaj) . '</b><span>Mesaj</span></div><div><b>' . number_format_i18n(count($konular)) . ($wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . self::t('konu') . " WHERE uye=%d AND durum=1", $id)) > 10 ? '+' : '') . '</b><span>Konu</span></div><div><b>' . number_format_i18n($begeni) . '</b><span>Beğeni</span></div><div><b>' . esc_html($u->kayit ? wp_date('d.m.Y', strtotime($u->kayit . ' UTC')) : '—') . '</b><span>Katılım</span></div></div></div></section>';
        $rl = self::rozet_liste($id); $sv = self::seviye($u->mesaj); $svl = self::seviyeler(); $sonraki = isset($svl[$sv['no']]) ? $svl[$sv['no']] : null;
        $h .= '<section class="sxf-kutu sxf-yaz" id="rozetler"><h3>🏅 Seviye ve rozetler</h3><div class="sxf-seviye"><span class="sxf-rutbe r-' . $sv['kod'] . '">' . $sv['ik'] . ' Seviye ' . $sv['no'] . ' · ' . esc_html($sv['ad']) . '</span>' . ($sonraki ? '<div class="sxf-ilerle"><i style="width:' . min(100, round(($u->mesaj - $svl[$sv['no'] - 1][0]) / max(1, $sonraki[0] - $svl[$sv['no'] - 1][0]) * 100)) . '%"></i></div><small>Sonraki seviye: ' . $sonraki[1] . ' ' . esc_html($sonraki[2]) . ' (' . number_format_i18n($sonraki[0] - $u->mesaj) . ' mesaj kaldı)</small>' : '<small>En yüksek seviyeye ulaştı.</small>') . '</div>';
        $h .= $rl ? '<div class="sxf-rozet-izgara">' . implode('', array_map(function ($x) { return '<div><span>' . $x[0] . '</span><b>' . esc_html($x[1]) . '</b><small>' . esc_html($x[2]) . '</small></div>'; }, $rl)) . '</div>' : '<p class="sxf-not">Henüz rozet kazanmadı. İlk konusunu açınca ya da ilk cevabını yazınca rozetler gelmeye başlar.</p>';
        $h .= '<p class="sxf-not" style="margin-top:10px"><a href="' . esc_url(self::url('rozetler')) . '">Tüm seviye ve rozetleri gör →</a></p></section>';
        if ($ben) $h .= '<section class="sxf-kutu sxf-yaz"><h3>Profil ayarları</h3><form method="post" class="sxf-form">' . wp_nonce_field('sxf_yaz', '_sxf', false, false) . '<input type="hidden" name="sxf_islem" value="profil"><label class="sxf-bas-l"><span>Unvan / branş (ör. Matematik Öğretmeni)</span><input name="unvan" maxlength="40" value="' . esc_attr($u->unvan) . '"></label><label class="sxf-bas-l"><span>İmza (mesajlarınızın altında görünür, en fazla 200 karakter)</span><textarea name="imza" rows="2" maxlength="200">' . esc_textarea($u->imza) . '</textarea></label><label class="sxf-onay-l"><input type="checkbox" name="eposta" value="1"' . checked(!get_user_meta($u->id, 'sxf_eposta_kapali', true), true, false) . '> Konularıma ve takip ettiğim konulara cevap gelince e-posta al</label><label class="sxf-onay-l"><input type="checkbox" name="ozet" value="1"' . checked((bool) get_user_meta($u->id, 'sxf_ozet', true), true, false) . '> Haftalık “Forumda bu hafta” özetini e-postayla al</label><div class="sxf-form-alt"><span></span><button class="sxf-btn">Kaydet</button></div></form></section>';
        $h .= '<div class="sxf-iki"><section class="sxf-kutu sxf-kat" style="--r:#2563eb"><header class="sxf-kat-bas"><h2>Açtığı konular</h2></header>' . ($konular ? implode('', array_map(function ($k) { return '<a class="sxf-liste-s" href="' . esc_url(SXF::konu_url($k)) . '"><b>' . esc_html($k->baslik) . '</b><small>' . esc_html(SXF::once($k->tarih)) . ' · ' . (int) $k->cevap . ' cevap</small></a>'; }, $konular)) : '<div class="sxf-bosluk"><p>Henüz konu açmadı.</p></div>') . '</section>';
        $h .= '<section class="sxf-kutu sxf-kat" style="--r:#0f766e"><header class="sxf-kat-bas"><h2>Son mesajları</h2></header>' . ($mesajlar ? implode('', array_map(function ($m) { return '<a class="sxf-liste-s" href="' . esc_url(SXF::url('mesaj/' . $m->id)) . '"><b>' . esc_html($m->baslik) . '</b><small>' . esc_html(SXF::ozet($m->icerik, 90)) . ' · ' . esc_html(SXF::once($m->tarih)) . '</small></a>'; }, $mesajlar)) : '<div class="sxf-bosluk"><p>Henüz mesaj yazmadı.</p></div>') . '</section></div>';
        $this->sayfa($u->ad . ' – Üye profili', $u->ad . ' adlı üyenin forum profili, konuları ve mesajları.', self::uye_url($id), $h, null, $u->mesaj < 3);
    }

    /* =========================================================
     * İşlemler (POST)
     * ========================================================= */
    private function hata($m) {
        if (!empty($_POST['sxf_ajax'])) wp_send_json_error($m);
        $this->sayfa('Hata', 'Hata', '', $this->ust(array(array('Hata', '')), false) . '<div class="sxf-kutu sxf-bosluk"><div class="sxf-bos-ik">⚠️</div><h1>İşlem yapılamadı</h1><p>' . esc_html($m) . '</p><button class="sxf-btn" onclick="history.back()">← Geri dön</button></div>', null, true);
    }
    private function islem() {
        $is = sanitize_key($_POST['sxf_islem']); $uid = get_current_user_id();
        if (!$uid) $this->hata('Bu işlem için giriş yapmalısınız.');
        if ($is === 'onizle') { check_ajax_referer('sxf_yaz', '_sxf'); wp_send_json_success(self::bicim(wp_unslash(isset($_POST['icerik']) ? $_POST['icerik'] : ''))); }
        if ($is === 'begen') return $this->begen();
        if ($is === 'sikayet') return $this->sikayet();
        if ($is === 'takip') { if (!wp_verify_nonce(isset($_POST['_sxf']) ? $_POST['_sxf'] : '', 'sxf_yaz')) wp_send_json_error('Oturum süresi doldu.'); $kid = (int) $_POST['konu']; $on = !in_array($kid, self::takipler($uid), true); self::takip($uid, $kid, $on); wp_send_json_success(array('on' => $on)); }
        if (in_array($is, array('yeni_konu', 'cevap', 'duzenle', 'profil'), true)) { if (!wp_verify_nonce(isset($_POST['_sxf']) ? $_POST['_sxf'] : '', 'sxf_yaz')) $this->hata('Oturum süresi doldu. Sayfayı yenileyip tekrar deneyin.'); }
        else { if (!self::herhangi_mod() || !wp_verify_nonce(isset($_POST['_sxf']) ? $_POST['_sxf'] : '', 'sxf_mod')) $this->hata('Bu işlem için yetkiniz yok.'); return $this->mod_islem($is); }
        if ($is === 'yeni_konu') self::$bctx = (int) (isset($_POST['bolum']) ? $_POST['bolum'] : 0); elseif ($is === 'cevap') { $kk = self::konu((int) (isset($_POST['konu']) ? $_POST['konu'] : 0)); self::$bctx = $kk ? (int) $kk->bolum : 0; }
        if ($is === 'profil') { if (empty($_POST['eposta'])) update_user_meta($uid, 'sxf_eposta_kapali', 1); else delete_user_meta($uid, 'sxf_eposta_kapali'); if (empty($_POST['ozet'])) delete_user_meta($uid, 'sxf_ozet'); else update_user_meta($uid, 'sxf_ozet', 1); update_user_meta($uid, 'sxf_unvan', mb_substr(sanitize_text_field(wp_unslash($_POST['unvan'] ?? '')), 0, 40)); update_user_meta($uid, 'sxf_imza', mb_substr(sanitize_textarea_field(wp_unslash($_POST['imza'] ?? '')), 0, 200)); wp_safe_redirect(add_query_arg('sxf', 'kaydedildi', self::uye_url($uid))); exit; }
        $icerik = trim(str_replace("\r", '', wp_unslash(isset($_POST['icerik']) ? (string) $_POST['icerik'] : '')));
        $icerik = wp_check_invalid_utf8(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $icerik));
        if ($is !== 'duzenle') $this->spam_kontrol($icerik);
        if (mb_strlen($icerik) < 2) $this->hata('Mesaj çok kısa.'); if (mb_strlen($icerik) > 20000) $this->hata('Mesaj çok uzun (en fazla 20.000 karakter).');
        global $wpdb; $simdi = self::simdi(); $onay = $this->onay_gerekli($icerik) ? 0 : 1;
        if ($is === 'yeni_konu') {
            $b = self::bolum((int) (isset($_POST['bolum']) ? $_POST['bolum'] : 0)); if (!$b || !$b->ust || ($b->kilitli && !self::mod($b->id))) $this->hata('Lütfen konunuz için bir bölüm seçin.');
            $baslik = trim(preg_replace('/\s+/u', ' ', sanitize_text_field(wp_unslash($_POST['baslik'] ?? ''))));
            if (mb_strlen($baslik) < 5) $this->hata('Başlık en az 5 karakter olmalı.'); if (mb_strlen($baslik) > 150) $baslik = mb_substr($baslik, 0, 150);
            if (preg_match('/^[^a-zçğıöşü]*$/u', $baslik) && mb_strlen($baslik) > 12) $baslik = mb_convert_case(mb_strtolower($baslik, 'UTF-8'), MB_CASE_TITLE, 'UTF-8'); // tamamı büyük harf başlık
            $saat = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . self::t('konu') . " WHERE uye=%d AND tarih>%s", $uid, gmdate('Y-m-d H:i:s', time() - 3600)));
            if ($saat >= (int) self::ayar('saatlik_konu') && !self::mod($b->id)) $this->hata('Bir saat içinde açabileceğiniz konu sınırına ulaştınız. Biraz sonra tekrar deneyin.');
            $wpdb->insert(self::t('konu'), array('bolum' => $b->id, 'baslik' => $baslik, 'slug' => self::slug($baslik), 'uye' => $uid, 'tarih' => $simdi, 'son_tarih' => $simdi, 'son_uye' => $uid, 'durum' => $onay));
            $kid = $wpdb->insert_id; if (!$kid) $this->hata('Konu kaydedilemedi.');
            $wpdb->insert(self::t('mesaj'), array('konu' => $kid, 'bolum' => $b->id, 'uye' => $uid, 'icerik' => $icerik, 'tarih' => $simdi, 'durum' => $onay, 'iz' => $this->iz()));
            self::say_konu($kid); self::say_bolum($b->id); self::say_uye($uid); delete_transient('sxf_ist'); set_transient('sxf_son_' . $uid, time(), 600); self::takip($uid, $kid, true);
            if (!$onay) $this->bildir_mod('Onay bekleyen yeni konu: ' . $baslik);
            wp_safe_redirect($onay ? self::konu_url(self::konu($kid)) : add_query_arg('sxf', 'onay', self::bolum_url($b))); exit;
        }
        if ($is === 'cevap') {
            $k = self::konu((int) $_POST['konu']); if (!$k || $k->durum != 1) $this->hata('Konu bulunamadı.'); if ($k->kilitli && !self::mod($k->bolum)) $this->hata('Bu konu kilitli.');
            $wpdb->insert(self::t('mesaj'), array('konu' => $k->id, 'bolum' => $k->bolum, 'uye' => $uid, 'icerik' => $icerik, 'tarih' => $simdi, 'durum' => $onay, 'iz' => $this->iz()));
            $mid = $wpdb->insert_id; if (!in_array((int) $k->id, self::takipler($uid), true)) self::takip($uid, $k->id, true); self::say_konu($k->id); self::say_bolum($k->bolum); self::say_uye($uid); delete_transient('sxf_ist'); set_transient('sxf_son_' . $uid, time(), 600);
            if (!$onay) { $this->bildir_mod('Onay bekleyen cevap: ' . $k->baslik); wp_safe_redirect(add_query_arg('sxf', 'onay', self::konu_url($k))); exit; }
            $this->eposta_bildir($k, $uid, $mid);
            wp_safe_redirect(self::url('mesaj/' . $mid)); exit;
        }
        if ($is === 'duzenle') {
            $m = self::mesaj((int) $_POST['mesaj']); if (!$m || ((int) $m->uye !== $uid && !self::mod($m->bolum))) $this->hata('Bu mesajı düzenleyemezsiniz.');
            $this->yasakli_kontrol($icerik);
            $wpdb->update(self::t('mesaj'), array('icerik' => $icerik, 'duzenleme' => $simdi, 'duzenleyen' => $uid), array('id' => $m->id));
            $k = self::konu($m->konu);
            if ((int) $k->ilk_mesaj === (int) $m->id && !empty($_POST['baslik'])) { $bs = mb_substr(trim(sanitize_text_field(wp_unslash($_POST['baslik']))), 0, 150); if (mb_strlen($bs) >= 5) { $wpdb->update(self::t('konu'), array('baslik' => $bs, 'slug' => self::slug($bs)), array('id' => $k->id)); } }
            wp_safe_redirect(self::url('mesaj/' . $m->id)); exit;
        }
    }
    private function iz() { return substr(hash('sha256', (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '') . wp_salt('auth')), 0, 32); }
    private function yasakli_kontrol($icerik) {
        $l = array_filter(array_map('trim', explode("\n", (string) self::ayar('yasakli')))); $t = mb_strtolower($icerik, 'UTF-8');
        foreach ($l as $w) if ($w !== '' && mb_strpos($t, mb_strtolower($w, 'UTF-8')) !== false) $this->hata('Mesajınız uygun olmayan ifadeler içeriyor. Lütfen düzenleyin.');
    }
    /** spam önlemleri: tuzak alan, form süresi, gönderim aralığı, tekrar mesaj, bağlantı sınırı, yasaklı kelimeler */
    private function spam_kontrol($icerik) {
        global $wpdb; $uid = get_current_user_id();
        if (!empty($_POST['web_adresi'])) $this->hata('Mesaj gönderilemedi.');
        if (!self::damga_ok(isset($_POST['sxf_d']) ? $_POST['sxf_d'] : '')) $this->hata('Form çok hızlı gönderildi ya da süresi doldu. Sayfayı yenileyip tekrar deneyin.');
        if (self::mod(self::$bctx)) return;
        $son = (int) get_transient('sxf_son_' . $uid); $ara = (int) self::ayar('aralik');
        if ($son && time() - $son < $ara) $this->hata('Çok sık mesaj gönderiyorsunuz. ' . ($ara - (time() - $son)) . ' saniye sonra tekrar deneyin.');
        if ($wpdb->get_var($wpdb->prepare("SELECT id FROM " . self::t('mesaj') . " WHERE uye=%d AND icerik=%s AND tarih>%s LIMIT 1", $uid, $icerik, gmdate('Y-m-d H:i:s', time() - 86400)))) $this->hata('Bu mesajı zaten gönderdiniz.');
        $this->yasakli_kontrol($icerik);
        $link = preg_match_all('#https?://|\[url|www\.#i', $icerik);
        if ($link > 8) $this->hata('Mesajda çok fazla bağlantı var.');
        if (preg_match('/(.)\1{25,}/u', $icerik)) $this->hata('Mesaj anlamsız tekrarlar içeriyor.');
    }
    private function onay_gerekli($icerik) {
        if (self::mod(self::$bctx)) return false; $uid = get_current_user_id(); $n = (int) get_user_meta($uid, 'sxf_mesaj', true);
        if (self::ayar('konu_onay') && (isset($_POST['sxf_islem']) && $_POST['sxf_islem'] === 'yeni_konu')) return true;   // tüm yeni konular onaylı
        if (self::ayar('hepsi_onay')) return true;                                                                       // tüm mesajlar onaylı
        if ((int) self::ayar('yeni_onay') > 0 && $n < (int) self::ayar('yeni_onay')) return true;           // ilk N mesaj onaylı
        $kendi = preg_replace('#\[quote[^\]]*\].*?\[/quote\]#is', '', $icerik); // alıntılanan metindeki bağlantılar sayılmaz
        if ($n < (int) self::ayar('link_esik') && preg_match('#https?://|\[url|\[img|www\.#i', $kendi)) return true; // yeni üyelerin bağlantılı mesajları
        return false;
    }
    private function bildir_mod($konu) { $e = get_option('admin_email'); $son = (int) get_transient('sxf_mod_mail'); if ($e && time() - $son > 900) { set_transient('sxf_mod_mail', time(), 3600); wp_mail($e, '[' . get_bloginfo('name') . '] Forum: onay bekleyen içerik', $konu . "\n\nOnaylamak için: " . admin_url('admin.php?page=sxf-onay')); } }
    /* konu takibi: konu sahibi ve takip edenler yeni cevapta e-posta alır (6 saatte en fazla bir kez) */
    public static function takipler($uid) { $l = get_user_meta($uid, 'sxf_takip', true); return is_array($l) ? array_map('intval', $l) : array(); }
    public static function takip($uid, $kid, $on) {
        global $wpdb; $l = self::takipler($uid); $l = array_values(array_diff($l, array((int) $kid))); if ($on) array_unshift($l, (int) $kid); update_user_meta($uid, 'sxf_takip', array_slice($l, 0, 300));
        $T = self::t('takip'); if ($on) $wpdb->replace($T, array('konu' => (int) $kid, 'uye' => (int) $uid)); else $wpdb->delete($T, array('konu' => (int) $kid, 'uye' => (int) $uid));
    }
    private function eposta_bildir($k, $uid, $mid) {
        global $wpdb; $alici = array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT uye FROM " . self::t('takip') . " WHERE konu=%d", $k->id))); $alici[] = (int) $k->uye;
        $m = self::mesaj($mid); $ad = self::uye($uid)->ad;
        foreach (array_unique($alici) as $a) {
            if (!$a || $a === (int) $uid || get_user_meta($a, 'sxf_eposta_kapali', true)) continue; $u = get_userdata($a); if (!$u || !$u->user_email) continue;
            $key = 'sxf_bil_' . $k->id . '_' . $a; if (get_transient($key)) continue; set_transient($key, 1, 6 * HOUR_IN_SECONDS);
            wp_mail($u->user_email, ((int) $k->uye === $a ? 'Konunuza yeni cevap: ' : 'Takip ettiğiniz konuda yeni cevap: ') . $k->baslik, $ad . ' yazdı:' . "\n\n" . self::ozet($m ? $m->icerik : '', 300) . "\n\nCevabı okumak için: " . self::url('mesaj/' . $mid) . "\n\nE-posta bildirimlerini forum profilinizden kapatabilirsiniz: " . self::uye_url($a));
        }
    }
    private function begen() {
        if (!wp_verify_nonce(isset($_POST['_sxf']) ? $_POST['_sxf'] : '', 'sxf_yaz')) wp_send_json_error('Oturum süresi doldu.');
        global $wpdb; $uid = get_current_user_id(); $m = self::mesaj((int) $_POST['mesaj']); if (!$m || $m->durum != 1 || (int) $m->uye === $uid) wp_send_json_error('Beğenilemedi.');
        $T = self::t('begeni'); $var = $wpdb->get_var($wpdb->prepare("SELECT mesaj FROM $T WHERE mesaj=%d AND uye=%d", $m->id, $uid));
        if ($var) $wpdb->delete($T, array('mesaj' => $m->id, 'uye' => $uid)); else $wpdb->insert($T, array('mesaj' => $m->id, 'uye' => $uid, 'tarih' => self::simdi()));
        $n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $T WHERE mesaj=%d", $m->id)); $wpdb->update(self::t('mesaj'), array('begeni' => $n), array('id' => $m->id)); delete_user_meta($m->uye, 'sxf_rozet_t');
        wp_send_json_success(array('n' => $n, 'on' => !$var));
    }
    private function sikayet() {
        if (!wp_verify_nonce(isset($_POST['_sxf']) ? $_POST['_sxf'] : '', 'sxf_yaz')) wp_send_json_error('Oturum süresi doldu.');
        global $wpdb; $uid = get_current_user_id(); $m = self::mesaj((int) $_POST['mesaj']); if (!$m) wp_send_json_error('Mesaj bulunamadı.');
        if ($wpdb->get_var($wpdb->prepare("SELECT id FROM " . self::t('sikayet') . " WHERE mesaj=%d AND uye=%d", $m->id, $uid))) wp_send_json_success('Bu mesajı zaten bildirdiniz.');
        $wpdb->insert(self::t('sikayet'), array('mesaj' => $m->id, 'uye' => $uid, 'neden' => mb_substr(sanitize_text_field(wp_unslash($_POST['neden'] ?? '')), 0, 250), 'tarih' => self::simdi()));
        $this->bildir_mod('Bildirilen mesaj #' . $m->id); wp_send_json_success('Bildiriminiz moderatörlere iletildi. Teşekkürler.');
    }
    private function mod_islem($is) {
        global $wpdb; $K = self::t('konu');
        if ($is === 'mesaj_onay' || $is === 'mesaj_sil') {
            $m = self::mesaj((int) $_POST['mesaj']); if (!$m) $this->hata('Mesaj bulunamadı.'); if (!self::mod($m->bolum)) $this->hata('Bu bölümde moderatör yetkiniz yok.'); $k = self::konu($m->konu);
            $wpdb->update(self::t('mesaj'), array('durum' => $is === 'mesaj_onay' ? 1 : -1), array('id' => $m->id));
            if ($is === 'mesaj_sil' && $k && (int) $k->ilk_mesaj === (int) $m->id) $wpdb->update($K, array('durum' => -1), array('id' => $k->id));
            $wpdb->update(self::t('sikayet'), array('durum' => 1), array('mesaj' => $m->id));
            if (!empty($_POST['geri'])) { self::say_konu($m->konu); self::say_bolum($m->bolum); self::say_uye($m->uye); delete_transient('sxf_ist'); wp_safe_redirect(add_query_arg('sxf', 'kaydedildi', self::url('moderasyon'))); exit; }
            if ($is === 'mesaj_onay' && $k && $k->durum == 0 && (int) $k->ilk_mesaj === (int) $m->id) $wpdb->update($K, array('durum' => 1), array('id' => $k->id));
            self::say_konu($m->konu); self::say_bolum($m->bolum); self::say_uye($m->uye); delete_transient('sxf_ist');
            wp_safe_redirect($is === 'mesaj_onay' ? self::url('mesaj/' . $m->id) : add_query_arg('sxf', 'silindi', self::konu_url($k))); exit;
        }
        if ($is === 'sikayet_kapat') { $sk = $wpdb->get_row($wpdb->prepare("SELECT s.*, m.bolum FROM " . self::t('sikayet') . " s JOIN " . self::t('mesaj') . " m ON m.id=s.mesaj WHERE s.id=%d", (int) $_POST['sikayet'])); if (!$sk || !self::mod($sk->bolum)) $this->hata('Bu işlem için yetkiniz yok.'); $wpdb->update(self::t('sikayet'), array('durum' => 1), array('mesaj' => $sk->mesaj)); wp_safe_redirect(add_query_arg('sxf', 'kaydedildi', self::url('moderasyon'))); exit; }
        $k = self::konu((int) $_POST['konu']); if (!$k) $this->hata('Konu bulunamadı.'); if (!self::mod($k->bolum)) $this->hata('Bu bölümde moderatör yetkiniz yok.');
        if ($is === 'sabitle') $wpdb->update($K, array('sabit' => $k->sabit ? 0 : 1), array('id' => $k->id));
        if ($is === 'kilitle') $wpdb->update($K, array('kilitli' => $k->kilitli ? 0 : 1), array('id' => $k->id));
        if ($is === 'konu_onay') { $wpdb->update($K, array('durum' => 1), array('id' => $k->id)); $wpdb->update(self::t('mesaj'), array('durum' => 1), array('id' => $k->ilk_mesaj)); self::say_konu($k->id); self::say_bolum($k->bolum); self::say_uye($k->uye); }
        if ($is === 'tasi') { $b = self::bolum((int) $_POST['bolum']); if ($b && $b->ust && (int) $b->id !== (int) $k->bolum && self::mod($b->id)) { $wpdb->update($K, array('bolum' => $b->id), array('id' => $k->id)); $wpdb->update(self::t('mesaj'), array('bolum' => $b->id), array('konu' => $k->id)); self::say_bolum($k->bolum); self::say_bolum($b->id); } wp_safe_redirect(add_query_arg('sxf', 'tasindi', self::konu_url($k))); exit; }
        if ($is === 'konu_sil') { $uyeler = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT uye FROM " . self::t('mesaj') . " WHERE konu=%d", $k->id)); $wpdb->update($K, array('durum' => -1), array('id' => $k->id)); $wpdb->update(self::t('mesaj'), array('durum' => -1), array('konu' => $k->id)); self::say_bolum($k->bolum); foreach ($uyeler as $u) self::say_uye($u); delete_transient('sxf_ist'); $b = self::bolum($k->bolum); wp_safe_redirect(add_query_arg('sxf', 'silindi', $b ? self::bolum_url($b) : self::url())); exit; }
        delete_transient('sxf_ist'); wp_safe_redirect(self::konu_url(self::konu($k->id))); exit;
    }

    /* =========================================================
     * Yönetim paneli
     * ========================================================= */
    public function menu() {
        global $wpdb; $n = 0; if ((int) get_option('sxf_db') >= self::DB) $n = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . self::t('mesaj') . " WHERE durum=0") + (int) $wpdb->get_var("SELECT COUNT(*) FROM " . self::t('sikayet') . " WHERE durum=0");
        add_menu_page('Forum', 'Forum' . ($n ? ' <span class="awaiting-mod">' . $n . '</span>' : ''), 'manage_options', 'sxf-onay', array($this, 'a_onay'), 'dashicons-format-chat', 27);
        add_submenu_page('sxf-onay', 'Onay ve bildirimler', 'Onay ve bildirimler', 'manage_options', 'sxf-onay', array($this, 'a_onay'));
        add_submenu_page('sxf-onay', 'Moderatörler ve rozetler', 'Moderatörler ve rozetler', 'manage_options', 'sxf-mod', array($this, 'a_mod'));
        add_submenu_page('sxf-onay', 'Bölümler', 'Bölümler', 'manage_options', 'sxf-bolum', array($this, 'a_bolum'));
        add_submenu_page('sxf-onay', 'Ayarlar', 'Ayarlar', 'manage_options', 'sxf-ayar', array($this, 'a_ayar'));
        add_submenu_page('sxf-onay', 'Reklamlar', 'Reklamlar', 'manage_options', 'sxf-reklam', array($this, 'a_reklam'));
    }
    public function admin_islem() {
        if (empty($_POST['sxf_a']) || !current_user_can('manage_options')) return; check_admin_referer('sxf_a'); global $wpdb; $a = sanitize_key($_POST['sxf_a']); $B = self::t('bolum');
        if (in_array($a, array('bolum_kaydet', 'bolum_sil', 'ayar'), true) && !current_user_can('manage_options')) return;
        if ($a === 'bolum_kaydet') {
            $id = (int) $_POST['id']; $ad = sanitize_text_field(wp_unslash($_POST['ad'])); if ($ad === '') return;
            $d = array('ust' => (int) $_POST['ust'], 'ad' => $ad, 'aciklama' => sanitize_text_field(wp_unslash($_POST['aciklama'] ?? '')), 'ikon' => mb_substr(sanitize_text_field(wp_unslash($_POST['ikon'] ?? '')), 0, 8), 'renk' => sanitize_hex_color(wp_unslash($_POST['renk'] ?? '')) ?: '', 'sira' => (int) $_POST['sira'], 'kilitli' => empty($_POST['kilitli']) ? 0 : 1);
            if ($id) { $eski = self::bolum($id); if ($eski && $eski->ad !== $ad && !empty($_POST['slug_yenile'])) $d['slug'] = self::benzersiz_slug(self::slug($ad)); $wpdb->update($B, $d, array('id' => $id)); }
            else { $d['slug'] = self::benzersiz_slug(self::slug($ad)); $wpdb->insert($B, $d); }
            wp_safe_redirect(admin_url('admin.php?page=sxf-bolum&ok=1')); exit;
        }
        if ($a === 'bolum_sil') {
            $id = (int) $_POST['id']; $alt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $B WHERE ust=%d", $id)); $kn = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . self::t('konu') . " WHERE bolum=%d AND durum>=0", $id));
            if (!$alt && !$kn) $wpdb->delete($B, array('id' => $id)); wp_safe_redirect(admin_url('admin.php?page=sxf-bolum&' . ($alt || $kn ? 'hata=1' : 'ok=1'))); exit;
        }
        if ($a === 'ayar') {
            update_option('sxf_ayar', array('konu_onay' => empty($_POST['konu_onay']) ? 0 : 1, 'hepsi_onay' => empty($_POST['hepsi_onay']) ? 0 : 1, 'link_esik' => max(0, (int) $_POST['link_esik']), 'yeni_onay' => max(0, (int) $_POST['yeni_onay']), 'yasakli' => sanitize_textarea_field(wp_unslash($_POST['yasakli'] ?? '')), 'aralik' => max(0, min(600, (int) $_POST['aralik'])), 'saatlik_konu' => max(1, (int) $_POST['saatlik_konu']), 'aciklama' => sanitize_text_field(wp_unslash($_POST['aciklama'] ?? ''))));
            wp_safe_redirect(admin_url('admin.php?page=sxf-ayar&ok=1')); exit;
        }
        if ($a === 'mod_kaydet') {
            $q = trim(sanitize_text_field(wp_unslash($_POST['kullanici'] ?? ''))); $u = $q === '' ? null : (is_numeric($q) ? get_userdata((int) $q) : (get_user_by('login', $q) ?: get_user_by('email', $q)));
            if (!$u) { $l = get_users(array('search' => '*' . $q . '*', 'search_columns' => array('display_name', 'user_nicename', 'user_login', 'user_email'), 'number' => 2)); if (count($l) === 1) $u = $l[0]; }
            if (!$u) { wp_safe_redirect(admin_url('admin.php?page=sxf-mod&hata=' . rawurlencode($q))); exit; }
            $bl = array_values(array_filter(array_map('intval', (array) ($_POST['bolumler'] ?? array())))); $gen = empty($_POST['genel']) ? 0 : 1;
            if ($bl) update_user_meta($u->ID, 'sxf_mod_bolum', $bl); else delete_user_meta($u->ID, 'sxf_mod_bolum');
            if ($gen) update_user_meta($u->ID, 'sxf_mod_genel', 1); else delete_user_meta($u->ID, 'sxf_mod_genel');
            $oz = array_values(array_intersect((array) ($_POST['rozet'] ?? array()), self::ozel_rozetler())); if ($oz) update_user_meta($u->ID, 'sxf_ozel_rozet', $oz); else delete_user_meta($u->ID, 'sxf_ozel_rozet');
            wp_safe_redirect(admin_url('admin.php?page=sxf-mod&ok=' . $u->ID)); exit;
        }
        if ($a === 'mod_kaldir') { $id = (int) $_POST['id']; delete_user_meta($id, 'sxf_mod_bolum'); delete_user_meta($id, 'sxf_mod_genel'); wp_safe_redirect(admin_url('admin.php?page=sxf-mod&ok=1')); exit; }
        if ($a === 'baslangic' && current_user_can('manage_options')) { $n = SXF_Baslangic::ekle(get_current_user_id()); wp_safe_redirect(admin_url('admin.php?page=sxf-ayar&eklendi=' . $n)); exit; }
        if ($a === 'reklam' && current_user_can('manage_options')) {
            $v = array('aralik' => max(2, min(20, (int) $_POST['aralik'])), 'uyeye_gizle' => empty($_POST['uyeye_gizle']) ? 0 : 1, 'yoneticiye_gizle' => empty($_POST['yoneticiye_gizle']) ? 0 : 1);
            foreach (array_keys(self::reklam_yerleri()) as $y) { $k = trim(wp_unslash(isset($_POST['r_' . $y]) ? $_POST['r_' . $y] : '')); $v[$y] = current_user_can('unfiltered_html') ? $k : wp_kses_post($k); }
            update_option('sxf_reklam', $v, false); wp_safe_redirect(admin_url('admin.php?page=sxf-reklam&ok=1')); exit;
        }
        if ($a === 'onay' || $a === 'sil') {
            foreach (array_map('intval', (array) ($_POST['m'] ?? array())) as $mid) {
                $m = self::mesaj($mid); if (!$m) continue; $k = self::konu($m->konu);
                $wpdb->update(self::t('mesaj'), array('durum' => $a === 'onay' ? 1 : -1), array('id' => $mid));
                if ($k && (int) $k->ilk_mesaj === $mid) $wpdb->update(self::t('konu'), array('durum' => $a === 'onay' ? 1 : -1), array('id' => $k->id));
                self::say_konu($m->konu); self::say_bolum($m->bolum); self::say_uye($m->uye);
            }
            delete_transient('sxf_ist'); wp_safe_redirect(admin_url('admin.php?page=sxf-onay&ok=1')); exit;
        }
        if ($a === 'sikayet_kapat' || $a === 'sikayet_sil') {
            $s = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::t('sikayet') . " WHERE id=%d", (int) $_POST['id']));
            if ($s) { $wpdb->update(self::t('sikayet'), array('durum' => 1), array('mesaj' => $s->mesaj)); if ($a === 'sikayet_sil') { $m = self::mesaj($s->mesaj); if ($m) { $k = self::konu($m->konu); $wpdb->update(self::t('mesaj'), array('durum' => -1), array('id' => $m->id)); if ($k && (int) $k->ilk_mesaj === (int) $m->id) $wpdb->update(self::t('konu'), array('durum' => -1), array('id' => $k->id)); self::say_konu($m->konu); self::say_bolum($m->bolum); self::say_uye($m->uye); } } }
            wp_safe_redirect(admin_url('admin.php?page=sxf-onay&ok=1')); exit;
        }
    }
    public function a_onay() {
        global $wpdb; $l = $wpdb->get_results("SELECT m.*, k.baslik FROM " . self::t('mesaj') . " m LEFT JOIN " . self::t('konu') . " k ON k.id=m.konu WHERE m.durum=0 ORDER BY m.tarih ASC LIMIT 200");
        $s = $wpdb->get_results("SELECT s.*, m.icerik, m.uye muye, k.baslik FROM " . self::t('sikayet') . " s LEFT JOIN " . self::t('mesaj') . " m ON m.id=s.mesaj LEFT JOIN " . self::t('konu') . " k ON k.id=m.konu WHERE s.durum=0 ORDER BY s.tarih DESC LIMIT 200");
        echo '<div class="wrap"><h1>Forum – onay ve bildirimler</h1><p><a class="button" href="' . esc_url(self::url()) . '" target="_blank">Forumu aç ↗</a></p>' . (isset($_GET['ok']) ? '<div class="notice notice-success"><p>İşlem tamam.</p></div>' : '');
        echo '<h2>Onay bekleyen mesajlar (' . count($l) . ')</h2>';
        if ($l) { echo '<form method="post">'; wp_nonce_field('sxf_a'); echo '<table class="widefat striped"><thead><tr><td style="width:30px"><input type="checkbox" onclick="document.querySelectorAll(\'.sxfm\').forEach(function(c){c.checked=this.checked}.bind(this))"></td><th>Konu</th><th>Mesaj</th><th>Üye</th><th>Tarih</th></tr></thead><tbody>';
            foreach ($l as $m) echo '<tr><td><input type="checkbox" class="sxfm" name="m[]" value="' . (int) $m->id . '"></td><td><a href="' . esc_url(self::url('mesaj/' . $m->id)) . '" target="_blank">' . esc_html($m->baslik) . '</a></td><td>' . esc_html(self::ozet($m->icerik, 220)) . '</td><td>' . esc_html(self::uye($m->uye)->ad) . ' (' . (int) self::uye($m->uye)->mesaj . ' mesaj)</td><td>' . esc_html(self::tam_tarih($m->tarih)) . '</td></tr>';
            echo '</tbody></table><p><button class="button button-primary" name="sxf_a" value="onay">✓ Seçilenleri onayla</button> <button class="button" name="sxf_a" value="sil" onclick="return confirm(\'Silinsin mi?\')">Seçilenleri sil</button></p></form>'; }
        else echo '<p>Onay bekleyen mesaj yok.</p>';
        echo '<h2>Bildirilen mesajlar (' . count($s) . ')</h2>';
        if ($s) { echo '<table class="widefat striped"><thead><tr><th>Konu</th><th>Mesaj</th><th>Bildiren / neden</th><th>İşlem</th></tr></thead><tbody>';
            foreach ($s as $x) echo '<tr><td><a href="' . esc_url(self::url('mesaj/' . $x->mesaj)) . '" target="_blank">' . esc_html($x->baslik) . '</a></td><td>' . esc_html(self::ozet($x->icerik, 200)) . '<br><small>Yazan: ' . esc_html(self::uye($x->muye)->ad) . '</small></td><td>' . esc_html(self::uye($x->uye)->ad) . '<br><small>' . esc_html($x->neden) . '</small></td><td><form method="post" style="display:inline">' . wp_nonce_field('sxf_a', '_wpnonce', true, false) . '<input type="hidden" name="id" value="' . (int) $x->id . '"><button class="button" name="sxf_a" value="sikayet_kapat">Sorun yok</button> <button class="button" name="sxf_a" value="sikayet_sil" onclick="return confirm(\'Mesaj silinsin mi?\')">Mesajı sil</button></form></td></tr>';
            echo '</tbody></table>'; }
        else echo '<p>Bildirilen mesaj yok.</p>';
        echo '</div>';
    }
    public function a_bolum() {
        $L = self::bolumler(); $duz = isset($_GET['duz']) ? self::bolum((int) $_GET['duz']) : null;
        echo '<div class="wrap"><h1>Forum bölümleri</h1>' . (isset($_GET['ok']) ? '<div class="notice notice-success"><p>Kaydedildi.</p></div>' : '') . (isset($_GET['hata']) ? '<div class="notice notice-error"><p>İçinde alt bölüm ya da konu olan bir bölüm silinemez.</p></div>' : '');
        echo '<p>Kategoriler (üst bölüm boş) ana sayfada başlık olur; altındaki bölümlere konu açılır. Bir bölümün altına alt bölüm de ekleyebilirsiniz (ör. İlkokul › 1. Sınıf); alt bölümler ana sayfada bölümün altında listelenir. Sıra numarası küçük olan önce görünür.</p><table class="widefat striped"><thead><tr><th>Sıra</th><th>Ad</th><th>Adres</th><th>Konu / mesaj</th><th></th></tr></thead><tbody>';
        foreach ($L as $k) { if ($k->ust) continue; $sat = function ($b, $ic) { echo '<tr><td>' . (int) $b->sira . '</td><td>' . ($ic ? str_repeat('&nbsp;&nbsp;&nbsp;&nbsp;', (int) $ic) . '↳ ' : '<b>') . esc_html($b->ikon . ' ' . $b->ad) . ($ic ? '' : '</b> <small>(kategori)</small>') . ($b->kilitli ? ' 🔒' : '') . '</td><td>' . ($ic ? '<a href="' . esc_url(SXF::bolum_url($b)) . '" target="_blank">/' . SXF::YOL . '/' . esc_html($b->slug) . '/</a>' : '—') . '</td><td>' . ($ic ? (int) $b->konu_say . ' / ' . (int) $b->mesaj_say : '') . '</td><td><a class="button button-small" href="' . esc_url(admin_url('admin.php?page=sxf-bolum&duz=' . $b->id)) . '">Düzenle</a> <form method="post" style="display:inline" onsubmit="return confirm(\'Silinsin mi?\')">' . wp_nonce_field('sxf_a', '_wpnonce', true, false) . '<input type="hidden" name="id" value="' . (int) $b->id . '"><button class="button button-small" name="sxf_a" value="bolum_sil">Sil</button></form></td></tr>'; };
            $sat($k, false); foreach (self::altlar($k->id) as $b) { $sat($b, true); foreach (self::altlar($b->id) as $c) $sat($c, 2); } }
        echo '</tbody></table><h2>' . ($duz ? 'Bölümü düzenle: ' . esc_html($duz->ad) : 'Yeni bölüm / kategori ekle') . '</h2><form method="post">'; wp_nonce_field('sxf_a');
        $v = $duz ?: (object) array('id' => 0, 'ust' => 0, 'ad' => '', 'aciklama' => '', 'ikon' => '💬', 'renk' => '', 'sira' => count($L) + 1, 'kilitli' => 0);
        echo '<input type="hidden" name="id" value="' . (int) $v->id . '"><table class="form-table"><tr><th>Üst kategori</th><td><select name="ust"><option value="0">— Yok (bu bir kategori) —</option>';
        foreach ($L as $k) if (!$k->ust) { echo '<option value="' . (int) $k->id . '"' . selected($v->ust, $k->id, false) . '>' . esc_html($k->ad) . ' (kategori)</option>'; foreach (self::altlar($k->id) as $x) if ((int) $x->id !== (int) $v->id) echo '<option value="' . (int) $x->id . '"' . selected($v->ust, $x->id, false) . '>&nbsp;&nbsp;↳ ' . esc_html($x->ad) . ' (alt bölüm olarak)</option>'; }
        echo '</select></td></tr><tr><th>Ad</th><td><input name="ad" class="regular-text" required value="' . esc_attr($v->ad) . '">' . ($duz ? ' <label><input type="checkbox" name="slug_yenile" value="1"> Adresi yeni ada göre değiştir</label>' : '') . '</td></tr><tr><th>Açıklama</th><td><input name="aciklama" class="large-text" value="' . esc_attr($v->aciklama) . '"></td></tr><tr><th>Simge (emoji)</th><td><input name="ikon" size="4" value="' . esc_attr($v->ikon) . '"></td></tr><tr><th>Renk (kategori)</th><td><input name="renk" type="color" value="' . esc_attr($v->renk ?: '#2563eb') . '"></td></tr><tr><th>Sıra</th><td><input name="sira" type="number" value="' . (int) $v->sira . '"></td></tr><tr><th>Konu açma</th><td><label><input type="checkbox" name="kilitli" value="1"' . checked($v->kilitli, 1, false) . '> Yalnızca yönetici/moderatör konu açabilsin (ör. Duyurular)</label></td></tr></table><p><button class="button button-primary" name="sxf_a" value="bolum_kaydet">Kaydet</button>' . ($duz ? ' <a class="button" href="' . esc_url(admin_url('admin.php?page=sxf-bolum')) . '">Vazgeç</a>' : '') . '</p></form></div>';
    }
    public function a_mod() {
        $L = self::bolumler(); $duz = isset($_GET['duz']) ? get_userdata((int) $_GET['duz']) : null;
        $kim = get_users(array('meta_query' => array('relation' => 'OR', array('key' => 'sxf_mod_bolum', 'compare' => 'EXISTS'), array('key' => 'sxf_mod_genel', 'compare' => 'EXISTS'), array('key' => 'sxf_ozel_rozet', 'compare' => 'EXISTS')), 'number' => 200));
        echo '<div class="wrap"><h1>Moderatörler ve rozetler</h1>' . (isset($_GET['ok']) ? '<div class="notice notice-success"><p>Kaydedildi.</p></div>' : '') . (isset($_GET['hata']) ? '<div class="notice notice-error"><p>“' . esc_html(wp_unslash($_GET['hata'])) . '” ile eşleşen tek bir kullanıcı bulunamadı. Kullanıcı adını ya da e-posta adresini tam yazın.</p></div>' : '');
        echo '<p>Moderatörler yalnızca forumun kendi sayfalarından (<a href="' . esc_url(self::url('moderasyon')) . '" target="_blank">/forum/moderasyon/</a> ve konu sayfaları) <b>atandıkları bölümlerde</b> sabitleme, kilitleme, taşıma, silme ve onaylama yapabilir. Kullanıcının WordPress rolü değişmez; yönetim paneline erişim verilmez. Editör rolündeki kullanıcılar artık otomatik moderatör değildir.</p>';
        echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>Üye</th><th>Moderatörlük</th><th>Özel rozetler</th><th></th></tr></thead><tbody>';
        $T = self::rozet_tanim();
        foreach ($kim as $u) { $bl = self::mod_bolumleri($u->ID); $gn = get_user_meta($u->ID, 'sxf_mod_genel', true); $oz = (array) get_user_meta($u->ID, 'sxf_ozel_rozet', true);
            echo '<tr><td><b>' . esc_html($u->display_name) . '</b><br><small>' . esc_html($u->user_login) . ' · ' . esc_html($u->user_email) . '</small></td><td>' . ($gn ? '<b>Tüm bölümler</b>' : (esc_html(implode(', ', array_filter(array_map(function ($id) { $b = SXF::bolum($id); return $b ? $b->ad : ''; }, $bl)))) ?: '—')) . '</td><td>' . esc_html(implode(' ', array_map(function ($k) use ($T) { return isset($T[$k]) ? $T[$k][0] . ' ' . $T[$k][1] : ''; }, array_filter($oz)))) . '</td><td><a class="button button-small" href="' . esc_url(admin_url('admin.php?page=sxf-mod&duz=' . $u->ID)) . '">Düzenle</a> ' . (($bl || $gn) ? '<form method="post" style="display:inline" onsubmit="return confirm(\'Moderatörlük kaldırılsın mı?\')">' . wp_nonce_field('sxf_a', '_wpnonce', true, false) . '<input type="hidden" name="id" value="' . (int) $u->ID . '"><button class="button button-small" name="sxf_a" value="mod_kaldir">Moderatörlüğü kaldır</button></form>' : '') . '</td></tr>'; }
        if (!$kim) echo '<tr><td colspan="4">Henüz moderatör ya da özel rozetli üye yok.</td></tr>';
        echo '</tbody></table>';
        $bl = $duz ? self::mod_bolumleri($duz->ID) : array(); $gn = $duz ? get_user_meta($duz->ID, 'sxf_mod_genel', true) : 0; $oz = $duz ? (array) get_user_meta($duz->ID, 'sxf_ozel_rozet', true) : array();
        echo '<h2>' . ($duz ? 'Düzenle: ' . esc_html($duz->display_name) : 'Moderatör ata / rozet ver') . '</h2><form method="post" style="background:#fff;border:1px solid #c3c4c7;padding:6px 20px 14px;max-width:1100px">'; wp_nonce_field('sxf_a');
        echo '<table class="form-table"><tr><th>Üye</th><td><input name="kullanici" class="regular-text" required value="' . esc_attr($duz ? $duz->user_login : '') . '" placeholder="Kullanıcı adı ya da e-posta"' . ($duz ? ' readonly' : '') . '></td></tr>';
        echo '<tr><th>Moderatörlük</th><td><label style="display:block;margin-bottom:8px"><input type="checkbox" name="genel" value="1"' . checked($gn, 1, false) . '> <b>Tüm bölümlerde</b> moderatör (genel moderatör)</label><div style="columns:3;max-width:900px">';
        foreach ($L as $k) { if ($k->ust) continue; echo '<p style="margin:6px 0 2px;break-after:avoid"><b>' . esc_html($k->ad) . '</b></p>'; foreach (self::altlar($k->id) as $b) { echo '<label style="display:block"><input type="checkbox" name="bolumler[]" value="' . (int) $b->id . '"' . checked(in_array((int) $b->id, $bl, true), true, false) . '> ' . esc_html($b->ad) . (self::altlar($b->id) ? ' <small>(alt bölümleriyle)</small>' : '') . '</label>'; foreach (self::altlar($b->id) as $c) echo '<label style="display:block;margin-left:20px"><input type="checkbox" name="bolumler[]" value="' . (int) $c->id . '"' . checked(in_array((int) $c->id, $bl, true), true, false) . '> ' . esc_html($c->ad) . '</label>'; } }
        echo '</div><p class="description">Yalnızca seçtiğiniz bölümlerde yetkili olur. Hiçbirini seçmezseniz moderatör olmaz.</p></td></tr><tr><th>Özel rozetler</th><td>';
        foreach (self::ozel_rozetler() as $k) echo '<label style="display:inline-block;margin:0 16px 6px 0"><input type="checkbox" name="rozet[]" value="' . esc_attr($k) . '"' . checked(in_array($k, $oz, true), true, false) . '> ' . $T[$k][0] . ' ' . esc_html($T[$k][1]) . '</label>';
        echo '<p class="description">Bu rozetler üyenin mesajlarında ve profilinde görünür. Diğer rozetler katkıya göre kendiliğinden kazanılır.</p></td></tr></table><p><button class="button button-primary" name="sxf_a" value="mod_kaydet">Kaydet</button>' . ($duz ? ' <a class="button" href="' . esc_url(admin_url('admin.php?page=sxf-mod')) . '">Vazgeç</a>' : '') . '</p></form></div>';
    }
    public function a_reklam() {
        $r = (array) get_option('sxf_reklam', array());
        echo '<div class="wrap"><h1>Forum reklamları</h1>' . (isset($_GET['ok']) ? '<div class="notice notice-success"><p>Kaydedildi.</p></div>' : '') . '<p>Her alana AdSense reklam biriminin kodunu olduğu gibi yapıştırın (<code>&lt;ins class="adsbygoogle"…&gt;</code> ve <code>(adsbygoogle = window.adsbygoogle || []).push({});</code> satırları). Boş bıraktığınız alanda reklam gösterilmez. Reklam alanları mesaj ve düğmelerden boşlukla ayrılır; yanlışlıkla tıklamayı önlemek için “Reklam” etiketi eklenir.</p>';
        if (!current_user_can('unfiltered_html')) echo '<div class="notice notice-warning"><p>Hesabınızın betik kodu kaydetme yetkisi yok; reklam kodları kaydedilirken temizlenebilir.</p></div>';
        echo '<form method="post">'; wp_nonce_field('sxf_a'); echo '<table class="form-table">';
        foreach (self::reklam_yerleri() as $y => $d) echo '<tr><th>' . esc_html($d[0]) . '</th><td><textarea name="r_' . esc_attr($y) . '" rows="6" class="large-text code" placeholder="&lt;ins class=&quot;adsbygoogle&quot; …&gt;&lt;/ins&gt;">' . esc_textarea(isset($r[$y]) ? $r[$y] : '') . '</textarea><p class="description">' . esc_html($d[1]) . '</p></td></tr>';
        echo '<tr><th>Mesajlar arası sıklık</th><td>Her <input type="number" name="aralik" min="2" max="20" style="width:70px" value="' . (int) self::reklam_aralik() . '"> mesajda bir</td></tr>';
        echo '<tr><th>Gösterim</th><td><label><input type="checkbox" name="yoneticiye_gizle" value="1"' . checked(!empty($r['yoneticiye_gizle']), true, false) . '> Yönetici ve moderatörlere gösterme (kendi tıklamalarınızı önler)</label><br><label><input type="checkbox" name="uyeye_gizle" value="1"' . checked(!empty($r['uyeye_gizle']), true, false) . '> Giriş yapmış üyelere gösterme</label></td></tr>';
        echo '</table><p><button class="button button-primary" name="sxf_a" value="reklam">Kaydet</button></p></form><p class="description">AdSense ana betiği (<code>adsbygoogle.js?client=ca-pub-…</code>) sitenizde zaten yüklüyse reklam kodlarına tekrar eklemenize gerek yok; eklerseniz de sorun olmaz.</p></div>';
    }
    public function a_ayar() {
        echo '<div class="wrap"><h1>Forum ayarları</h1>' . (isset($_GET['ok']) ? '<div class="notice notice-success"><p>Kaydedildi.</p></div>' : '') . (isset($_GET['eklendi']) ? '<div class="notice notice-success"><p>' . (int) $_GET['eklendi'] . ' başlangıç konusu eklendi. <a href="' . esc_url(self::url()) . '" target="_blank">Foruma bak ↗</a></p></div>' : '');
        $bk = count(SXF_Baslangic::liste());
        echo '<div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;padding:12px 18px;margin:16px 0;max-width:900px"><h2 style="margin-top:0">Başlangıç konuları</h2><p>Forum boş görünmesin diye bölümlere ' . $bk . ' tartışma başlatıcı konu ekler (kurallar, tanışma, ek ders, ortak yazılılar, LGS, YKS…). Konular <b>sizin adınızla</b> açılır; sahte üye ya da sahte cevap oluşturulmaz. Daha önce eklenen başlıklar tekrar eklenmez; istemediğiniz konuyu forumda “Konuyu sil” ile kaldırabilirsiniz.</p><form method="post">' . wp_nonce_field('sxf_a', '_wpnonce', true, false) . '<button class="button button-primary" name="sxf_a" value="baslangic">Başlangıç konularını ekle</button></form></div>';
        echo '<form method="post">'; wp_nonce_field('sxf_a');
        echo '<table class="form-table"><tr><th>Forum açıklaması</th><td><input name="aciklama" class="large-text" value="' . esc_attr(self::ayar('aciklama')) . '"></td></tr>';
        echo '<tr><th>Onay</th><td><label><input type="checkbox" name="konu_onay" value="1"' . checked((int) self::ayar('konu_onay'), 1, false) . '> Üyelerin açtığı <b>tüm yeni konular</b> onayımdan sonra yayımlansın</label><br><label><input type="checkbox" name="hepsi_onay" value="1"' . checked((int) self::ayar('hepsi_onay'), 1, false) . '> <b>Tüm mesajlar</b> (konu ve cevaplar) onayımdan sonra yayımlansın</label><p class="description">İkisi de kapalıyken içerik hemen yayımlanır; aşağıdaki spam kuralları yine çalışır. Yönetici ve moderatörlerin mesajları her zaman doğrudan yayımlanır.</p></td></tr>';
        echo '<tr><th>Bağlantı kısıtı</th><td>Mesaj sayısı <input type="number" name="link_esik" min="0" style="width:70px" value="' . (int) self::ayar('link_esik') . '"> ’ün altındaki üyelerin bağlantı/resim içeren mesajları onaya düşsün</td></tr>';
        echo '<tr><th>Yeni üye onayı</th><td>Her üyenin ilk <input type="number" name="yeni_onay" min="0" style="width:70px" value="' . (int) self::ayar('yeni_onay') . '"> mesajı onaya düşsün (0 = kapalı)</td></tr>';
        echo '<tr><th>Gönderim aralığı</th><td>İki mesaj arasında en az <input type="number" name="aralik" min="0" max="600" style="width:70px" value="' . (int) self::ayar('aralik') . '"> saniye</td></tr>';
        echo '<tr><th>Konu sınırı</th><td>Bir üye saatte en fazla <input type="number" name="saatlik_konu" min="1" style="width:70px" value="' . (int) self::ayar('saatlik_konu') . '"> konu açabilsin</td></tr>';
        echo '<tr><th>Yasaklı kelimeler</th><td><textarea name="yasakli" rows="6" class="large-text" placeholder="Her satıra bir kelime ya da ifade">' . esc_textarea(self::ayar('yasakli')) . '</textarea><p class="description">Bu ifadeleri içeren mesajlar gönderilemez.</p></td></tr></table><p><button class="button button-primary" name="sxf_a" value="ayar">Kaydet</button></p></form>';
        echo '<p class="description">Spam önlemleri her zaman açıktır: üyelik zorunluluğu, gizli tuzak alan, form süre kontrolü, gönderim aralığı, aynı mesajı tekrar engeli, bağlantı sınırı. Moderatörleri “Moderatörler ve rozetler” sayfasından bölüm bölüm atayabilirsiniz.</p></div>';
    }
}

/** site haritası: forum konuları */
if (class_exists('WP_Sitemaps_Provider')) {
class SXF_Harita extends WP_Sitemaps_Provider {
    public function __construct() { $this->name = 'sxforum'; $this->object_type = 'sxforum'; }
    public function get_url_list($page_num, $object_subtype = '') {
        global $wpdb; $l = array();
        if ($page_num == 1) { $l[] = array('loc' => SXF::url()); foreach (SXF::bolumler() as $b) if ($b->ust) $l[] = array('loc' => SXF::bolum_url($b)); }
        foreach ($wpdb->get_results($wpdb->prepare("SELECT id, slug, son_tarih FROM " . SXF::t('konu') . " WHERE durum=1 ORDER BY id DESC LIMIT 2000 OFFSET %d", ($page_num - 1) * 2000)) as $k) $l[] = array('loc' => SXF::konu_url($k), 'lastmod' => gmdate('c', strtotime($k->son_tarih . ' UTC')));
        return $l;
    }
    public function get_max_num_pages($object_subtype = '') { global $wpdb; return max(1, (int) ceil((int) $wpdb->get_var("SELECT COUNT(*) FROM " . SXF::t('konu') . " WHERE durum=1") / 2000)); }
}
}

/* =========================================================
 * Görünüm: stil ve betik (sayfaya gömülü)
 * ========================================================= */
class SXF_Gorunum {
    public static function css() { return <<<'CSS'
.sxf{--a:#2563eb;--a2:#1d4ed8;--k:#0f172a;--g:#64748b;--c:#e5eaf1;--z:#f6f8fb;font-family:Figtree,"Plus Jakarta Sans",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:var(--k);max-width:1180px;margin:0 auto;padding:18px 16px 50px;font-size:15px;line-height:1.55;box-sizing:border-box}
.sxf *,.sxf *::before,.sxf *::after{box-sizing:border-box}.sxf a{color:inherit;text-decoration:none}.sxf h1,.sxf h2,.sxf h3{margin:0;line-height:1.25;color:var(--k);letter-spacing:-.01em}.sxf p{margin:0}.sxf button{font-family:inherit}
.sxf-ust{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px}
.sxf-kir{font-size:13.5px;color:var(--g);display:flex;flex-wrap:wrap;gap:6px;align-items:center}.sxf-kir a:hover{color:var(--a)}.sxf-kir b{color:var(--k);font-weight:600}
.sxf-ust-sag{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.sxf-ara{display:flex;align-items:center;background:#fff;border:1px solid var(--c);border-radius:999px;padding:3px 4px 3px 14px;min-width:240px}.sxf-ara input{border:0;outline:0;background:transparent;font:inherit;font-size:14px;flex:1;min-width:0;padding:6px 0;color:var(--k)}.sxf-ara button{border:0;background:var(--a);color:#fff;width:32px;height:32px;border-radius:50%;display:grid;place-items:center;cursor:pointer}
.sxf-ust-l{font-size:14px;font-weight:600;padding:8px 12px;border-radius:999px;color:#334155!important}.sxf-ust-l:hover{background:#eef2ff}.sxf-ben{display:inline-flex;align-items:center;gap:8px;padding:4px 12px 4px 4px;background:#fff;border:1px solid var(--c)}
.sxf-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;border:0;cursor:pointer;background:linear-gradient(135deg,var(--a),#4f46e5);color:#fff!important;font-weight:700;font-size:14.5px;padding:11px 18px;border-radius:12px;box-shadow:0 10px 22px -14px rgba(37,99,235,.9);transition:transform .15s,box-shadow .15s;white-space:nowrap}.sxf-btn:hover{transform:translateY(-1px);box-shadow:0 14px 26px -14px rgba(37,99,235,.95)}
.sxf-btn-k{background:#fff;color:var(--k)!important;border:1px solid var(--c);box-shadow:none}.sxf-btn-k:hover{border-color:var(--a);color:var(--a)!important;box-shadow:none}
.sxf-hero{display:flex;justify-content:space-between;align-items:center;gap:20px;flex-wrap:wrap;padding:30px 30px;border-radius:24px;margin-bottom:18px;color:#fff;background:radial-gradient(600px 240px at 90% -40%,rgba(129,140,248,.55),transparent 60%),radial-gradient(500px 220px at 0% 120%,rgba(14,165,233,.35),transparent 60%),linear-gradient(135deg,#0b1430,#1e3a8a 55%,#312e81);box-shadow:0 26px 50px -36px rgba(30,58,138,.9)}
.sxf-hero h1{color:#fff;font-size:clamp(30px,4vw,42px);font-weight:800;margin:6px 0 6px}.sxf-hero p{color:#cbd5e1;max-width:620px;font-size:16px}.sxf-et{display:inline-block;font-size:12px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.2);padding:5px 11px;border-radius:999px}
.sxf-hero-d{display:flex;gap:10px;flex-wrap:wrap}.sxf-hero .sxf-btn-k{background:rgba(255,255,255,.1);color:#fff!important;border-color:rgba(255,255,255,.25)}
.sxf-kutu{background:#fff;border:1px solid var(--c);border-radius:18px;margin-bottom:16px;overflow:hidden;box-shadow:0 18px 36px -32px rgba(15,23,42,.35)}
.sxf-kat-bas{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px 18px;background:linear-gradient(90deg,color-mix(in srgb,var(--r) 12%,#fff),#fff);border-bottom:1px solid var(--c);border-left:4px solid var(--r)}
.sxf-kat-bas h2{font-size:16.5px;font-weight:800;display:flex;align-items:center;gap:9px}.sxf-kat-bas h2 span{font-size:20px}
.sxf-kat-sut{display:grid;grid-template-columns:80px 80px 250px;font-size:12px;font-weight:700;color:var(--g);text-transform:uppercase;letter-spacing:.04em;text-align:center}.sxf-kat-sut span:last-child{text-align:left;padding-left:6px}
.sxf-satir{display:grid;grid-template-columns:48px minmax(0,1fr) 80px 80px 250px;gap:0 12px;align-items:center;padding:13px 18px;border-bottom:1px solid #eef2f7;transition:background .15s}.sxf-satir:last-child{border-bottom:0}.sxf-satir:hover{background:#fafcff}
.sxf-ik{width:42px;height:42px;border-radius:12px;background:#f1f5fb;display:grid;place-items:center;font-size:21px}.sxf-ik.k{background:#f5f7fb;font-size:18px}
.sxf-ad a{font-weight:700;font-size:15.5px;color:var(--k)}.sxf-ad>a:hover{color:var(--a)}.sxf-ad p{color:var(--g);font-size:13.2px;margin-top:2px}.sxf-ad p a{font-weight:600;font-size:13px;color:#475569}
.sxf-sayi{text-align:center}.sxf-sayi b{display:block;font-size:15px}.sxf-sayi span{display:block;font-size:11px;color:#94a3b8;margin-top:1px}
.sxf-son{display:flex;gap:9px;align-items:center;min-width:0}.sxf-son>div{min-width:0}.sxf-son-k{display:block;font-weight:600;font-size:13.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.sxf-son-k:hover{color:var(--a)}.sxf-son small{color:var(--g);font-size:12.5px}.sxf-son small a{font-weight:600;color:#334155}.sxf-yok{color:#94a3b8;font-size:13px}
.sxf-av{flex:none;display:inline-grid;place-items:center;width:var(--b);height:var(--b);border-radius:50%;color:#fff;font-weight:800;font-size:calc(var(--b)*.38);letter-spacing:.02em;box-shadow:inset 0 -2px 0 rgba(0,0,0,.12)}
.sxf-rozet{display:inline-block;font-size:11px;font-weight:800;letter-spacing:.03em;padding:2px 8px;border-radius:999px;background:#eef2ff;color:#4338ca;vertical-align:middle}.sxf-rozet.s{background:#fef3c7;color:#92400e}.sxf-rozet.y{background:#dcfce7;color:#166534}.sxf-rozet.b{background:#fee2e2;color:#991b1b}.sxf-rozet.k{background:#f1f5f9;color:#334155}
.sxf-ks{display:inline-flex;gap:3px;margin-left:8px}.sxf-ks a,.sxf-ks i{font-size:11.5px;font-style:normal;padding:0 6px;border:1px solid var(--c);border-radius:6px;color:var(--g)!important}
.sxf-konu.sabit{background:#fffdf5}.sxf-konu.bekle,.sxf-mesaj.bekle{background:#fff7f7}
.sxf-ayrac{padding:7px 18px;background:var(--z);font-size:12px;font-weight:700;color:var(--g);text-transform:uppercase;letter-spacing:.05em;border-bottom:1px solid #eef2f7}
.sxf-bb,.sxf-kb{display:flex;align-items:center;gap:16px;flex-wrap:wrap;background:#fff;border:1px solid var(--c);border-radius:18px;padding:20px 22px;margin-bottom:14px}.sxf-bb>div:nth-child(2),.sxf-kb>div:first-child{flex:1;min-width:240px}
.sxf-bb-ik{width:56px;height:56px;border-radius:16px;background:linear-gradient(135deg,#eff6ff,#e0e7ff);display:grid;place-items:center;font-size:28px}.sxf-bb h1,.sxf-kb h1{font-size:clamp(21px,2.6vw,27px);font-weight:800}.sxf-bb p{color:var(--g);margin-top:3px}.sxf-bb small,.sxf-kb small{display:block;color:var(--g);font-size:13px;margin-top:5px}
.sxf-sayfa{display:flex;align-items:center;gap:5px;flex-wrap:wrap;margin:0 0 14px;justify-content:flex-end}.sxf-sayfa a,.sxf-sayfa b{min-width:34px;height:34px;padding:0 8px;display:inline-grid;place-items:center;border-radius:10px;border:1px solid var(--c);background:#fff;font-weight:700;font-size:14px}.sxf-sayfa b{background:var(--a);border-color:var(--a);color:#fff}.sxf-sayfa a:hover{border-color:var(--a);color:var(--a)}.sxf-sayfa-bilgi{color:var(--g);font-size:13px;margin-right:auto}.sxf-sayfa .nokta{color:var(--g)}
.sxf-mesaj{display:grid;grid-template-columns:190px minmax(0,1fr);background:#fff;border:1px solid var(--c);border-radius:18px;margin-bottom:14px;overflow:hidden;box-shadow:0 18px 36px -34px rgba(15,23,42,.4);scroll-margin-top:90px}
.sxf-mesaj:target{box-shadow:0 0 0 3px rgba(37,99,235,.35)}
.sxf-yazar{background:linear-gradient(180deg,#f8fafd,#f3f6fb);border-right:1px solid var(--c);padding:20px 14px;text-align:center;display:flex;flex-direction:column;align-items:center;gap:10px}
.sxf-yazar-ic{display:flex;flex-direction:column;align-items:center;gap:5px;width:100%}.sxf-yazar-ad{font-weight:800;font-size:15px;color:var(--k);word-break:break-word}.sxf-yazar-ad:hover{color:var(--a)}
.sxf-rutbe{font-size:11.5px;font-weight:800;padding:3px 9px;border-radius:999px;background:#e2e8f0;color:#334155}.r-y{background:linear-gradient(135deg,#dc2626,#f97316);color:#fff}.r-m{background:linear-gradient(135deg,#059669,#10b981);color:#fff}.r-u{background:linear-gradient(135deg,#7c3aed,#c026d3);color:#fff}.r-k{background:#ede9fe;color:#5b21b6}.r-a{background:#dbeafe;color:#1e40af}.r-o{background:#e0f2fe;color:#075985}
.sxf-unvan{font-size:12.5px;color:var(--g)}
.sxf-yazar dl{margin:6px 0 0;width:100%;font-size:12.5px}.sxf-yazar dl div{display:flex;justify-content:space-between;padding:4px 2px;border-top:1px dashed #dde3ec}.sxf-yazar dt{color:var(--g)}.sxf-yazar dd{margin:0;font-weight:700}
.sxf-govde{display:flex;flex-direction:column;min-width:0}
.sxf-mbas{display:flex;align-items:center;gap:10px;padding:11px 20px;border-bottom:1px solid #eef2f7;color:var(--g);font-size:13px}.sxf-no{margin-left:auto;font-weight:700;color:#94a3b8!important}.sxf-no:hover{color:var(--a)!important}
.sxf-icerik{padding:18px 20px;font-size:15.5px;line-height:1.75;word-wrap:break-word;overflow-wrap:anywhere;flex:1}.sxf-icerik a{color:var(--a);text-decoration:underline;text-underline-offset:2px}
.sxf-icerik .sxf-img{max-width:100%;height:auto;border-radius:10px;margin:6px 0}
.sxf-alinti{margin:8px 0 12px;padding:10px 14px;border-left:4px solid #93c5fd;background:#f5f9ff;border-radius:0 12px 12px 0;font-size:14.5px;color:#334155}.sxf-alinti cite{display:block;font-style:normal;font-weight:700;font-size:12.5px;color:#1e40af;margin-bottom:4px}
.sxf-kod{background:#0f172a;color:#e2e8f0;border-radius:12px;padding:12px 14px;overflow-x:auto;font-size:13.5px;line-height:1.55;margin:8px 0}.sxf-liste{margin:6px 0 8px;padding-left:22px}
.sxf-duz{padding:0 20px 8px;font-size:12.5px;color:#94a3b8;font-style:italic}
.sxf-imza{margin:0 20px 12px;padding-top:8px;border-top:1px dashed #e2e8f0;font-size:13px;color:var(--g)}
.sxf-malt{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:9px 14px;border-top:1px solid #eef2f7;background:#fcfdff;flex-wrap:wrap}.sxf-malt-sag{display:flex;gap:4px;flex-wrap:wrap;align-items:center}
.sxf-l,.sxf-begen{border:0;background:transparent;font-size:13px;font-weight:600;color:#475569;padding:7px 10px;border-radius:9px;cursor:pointer}.sxf-l:hover{background:#eef2ff;color:var(--a)}.sxf-l.sil:hover{background:#fef2f2;color:#dc2626}.sxf-l.ok{color:#15803d}
.sxf-begen{border:1px solid var(--c);background:#fff;border-radius:999px;padding:6px 12px}.sxf-begen.on{background:#eff6ff;border-color:#93c5fd;color:#1d4ed8}.sxf-begen:disabled{cursor:default;opacity:.75}.sxf-begen:not(:disabled):hover{border-color:var(--a)}
.sxf-satirici{display:inline-flex;gap:4px;margin:0}
.sxf-mod{display:flex;align-items:center;gap:6px;flex-wrap:wrap;padding:10px 14px;border:1px dashed #86efac;background:#f0fdf4;border-radius:14px;margin-bottom:14px;font-size:13px}.sxf-mod>span{font-weight:800;color:#166534;margin-right:6px}.sxf-mbtn{border:1px solid #bbf7d0;background:#fff;border-radius:9px;padding:6px 10px;font-size:13px;font-weight:600;cursor:pointer}.sxf-mbtn:hover{border-color:#16a34a}.sxf-mod select{border:1px solid #bbf7d0;border-radius:9px;padding:5px;font:inherit;font-size:13px;max-width:200px}
.sxf-yaz{padding:20px 22px}.sxf-yaz h1,.sxf-yaz h3{font-size:19px;font-weight:800;margin-bottom:12px}
.sxf-ipucu{margin:0 0 14px;padding:12px 14px 12px 32px;background:#f8fafc;border:1px solid var(--c);border-radius:12px;color:#475569;font-size:13.5px}
.sxf-form{display:flex;flex-direction:column;gap:12px}.sxf-sec{border:1px solid var(--c);border-radius:12px;padding:11px 13px;font:inherit;font-size:15px;background:#fff;max-width:520px}.sxf-not{font-weight:500;color:var(--g);font-size:12.5px}.sxf-ust-yeni{background:#eef2ff;color:#3730a3!important}.sxf-bas-l{display:flex;flex-direction:column;gap:6px;font-weight:700;font-size:14px}.sxf-bas-l input,.sxf-bas-l textarea{border:1px solid var(--c);border-radius:12px;padding:11px 13px;font:inherit;font-weight:500;font-size:15px;outline:0}.sxf-bas-l input:focus,.sxf-bas-l textarea:focus{border-color:var(--a);box-shadow:0 0 0 3px rgba(37,99,235,.12)}
.sxf-ed{border:1px solid var(--c);border-radius:14px;overflow:hidden;background:#fff}.sxf-ed:focus-within{border-color:var(--a);box-shadow:0 0 0 3px rgba(37,99,235,.12)}
.sxf-arac{display:flex;align-items:center;gap:2px;flex-wrap:wrap;padding:6px 8px;background:var(--z);border-bottom:1px solid var(--c);position:relative}.sxf-arac>button,.sxf-arac-sag button{border:0;background:transparent;min-width:34px;height:32px;border-radius:8px;cursor:pointer;font-size:15px;color:#334155;padding:0 8px}.sxf-arac>button:hover{background:#e2e8f0}.sxf-arac .ay{width:1px;height:20px;background:#d6dde8;margin:0 4px}
.sxf-arac-sag{margin-left:auto;display:flex;gap:2px;background:#e8edf4;border-radius:10px;padding:2px}.sxf-arac-sag button{font-size:13px;font-weight:700;height:28px}.sxf-arac-sag button.on{background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.08)}
.sxf-emo{position:absolute;top:100%;left:8px;z-index:5;background:#fff;border:1px solid var(--c);border-radius:12px;padding:6px;display:grid;grid-template-columns:repeat(8,34px);gap:2px;box-shadow:0 14px 30px -12px rgba(0,0,0,.25)}.sxf-emo[hidden]{display:none}.sxf-emo button{border:0;background:none;font-size:19px;height:34px;border-radius:8px;cursor:pointer}.sxf-emo button:hover{background:#f1f5f9}
.sxf-ed textarea{display:block;width:100%;border:0;outline:0;resize:vertical;min-height:180px;padding:14px;font:inherit;font-size:15px;line-height:1.65}.sxf-onizle{min-height:180px}
.sxf-form-alt{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.sxf-form-alt small{color:var(--g);font-size:12.5px}
.sxf-hp{position:absolute!important;left:-9999px!important;width:1px;height:1px;overflow:hidden}
.sxf-bosluk{padding:34px 20px;text-align:center;color:var(--g)}.sxf-bosluk h1,.sxf-bosluk h3{margin:6px 0;font-size:20px}.sxf-bosluk .sxf-btn{margin-top:12px}.sxf-bos-ik{font-size:38px}
.sxf-uyari{padding:12px 16px;border-radius:12px;margin-bottom:14px;font-weight:600;font-size:14px}.sxf-uyari.b{background:#fffbeb;border:1px solid #fde68a;color:#92400e}.sxf-uyari.i{background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46}
.sxf-ist-bas{padding:13px 18px;font-weight:800;border-bottom:1px solid var(--c);background:var(--z)}.sxf-ist-ic{padding:16px 18px}
.sxf-ist-sayi{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:10px}.sxf-ist-sayi div{background:var(--z);border:1px solid #edf1f6;border-radius:14px;padding:12px;text-align:center}.sxf-ist-sayi b{display:block;font-size:20px;font-weight:800}.sxf-ist-sayi span{font-size:12.5px;color:var(--g)}
.sxf-ist-on{font-size:13.5px;color:#475569;margin-top:6px}.sxf-ist-on a{font-weight:700;color:var(--a)}.sxf-yesil{display:inline-block;width:9px;height:9px;border-radius:50%;background:#22c55e;margin-right:7px;box-shadow:0 0 0 3px rgba(34,197,94,.2)}
.sxf-sonuc-say{color:var(--g);margin:-4px 0 12px;font-size:14px}
.sxf-profil{display:flex;gap:22px;align-items:center;padding:24px;flex-wrap:wrap}.sxf-profil>div{flex:1;min-width:260px}.sxf-profil h1{font-size:26px;font-weight:800;margin-bottom:6px}.sxf-profil .sxf-ist-sayi{margin-top:14px}
.sxf-iki{display:grid;grid-template-columns:1fr 1fr;gap:16px}.sxf-iki .sxf-kutu{margin-bottom:0}
.sxf-liste-s{display:block;padding:12px 18px;border-bottom:1px solid #eef2f7}.sxf-liste-s:last-child{border-bottom:0}.sxf-liste-s b{display:block;font-size:14.5px}.sxf-liste-s small{color:var(--g);font-size:12.5px}.sxf-liste-s:hover b{color:var(--a)}
.sxf-reklam{margin:6px 0 20px;padding:8px 0 4px;text-align:center;min-height:100px;overflow:hidden;clear:both}.sxf-reklam-et{display:block;font-size:10.5px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:#a0aec0;margin-bottom:6px}.sxf-reklam ins{display:block;margin:0 auto}
.sxf-kat .sxf-reklam{margin:0;padding:12px 18px 10px;border-bottom:1px solid #eef2f7;background:#fcfdff}.sxf-reklam-konu_ilk,.sxf-reklam-konu_ara{margin:4px 0 22px}
.osc-yzt-fab{display:none!important}
.sxf-altb{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}.sxf-ad .sxf-altb a{font-size:12.5px;font-weight:600;color:#334155;background:#f1f5f9;border:1px solid #e2e8f0;padding:3px 10px;border-radius:999px;transition:all .15s}.sxf-ad .sxf-altb a:hover{background:#eff6ff;border-color:#93c5fd;color:var(--a)}.sxf-altb i{font-style:normal;color:#94a3b8;font-weight:700;margin-left:2px}
.sxf-takip.on{background:#eff6ff;border-color:#93c5fd;color:#1d4ed8!important}.sxf-bb-d{display:flex;gap:8px;flex-wrap:wrap}.sxf-onay-l{display:flex;gap:8px;align-items:center;font-size:14px;color:#334155}
.sxf-rozetler{display:flex;flex-wrap:wrap;justify-content:center;gap:3px;margin-top:2px}.sxf-rozetler span{width:26px;height:26px;display:grid;place-items:center;border-radius:8px;background:#fff;border:1px solid #e2e8f0;font-size:14px;cursor:help}
.r-b{background:linear-gradient(135deg,#0f766e,#2563eb);color:#fff}
.sxf-seviye{display:flex;flex-direction:column;gap:8px;margin-bottom:14px;max-width:420px}.sxf-seviye .sxf-rutbe{align-self:flex-start;font-size:13px}.sxf-ilerle{height:8px;border-radius:99px;background:#e2e8f0;overflow:hidden}.sxf-ilerle i{display:block;height:100%;background:linear-gradient(90deg,#2563eb,#7c3aed);border-radius:99px}.sxf-seviye small{color:var(--g);font-size:12.5px}
.sxf-rozet-izgara{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:10px}.sxf-rozet-izgara>div{display:grid;grid-template-columns:40px 1fr;grid-template-rows:auto auto;column-gap:10px;align-items:center;padding:10px 12px;border:1px solid var(--c);border-radius:14px;background:#fbfcfe}.sxf-rozet-izgara span{grid-row:1/3;font-size:26px;text-align:center}.sxf-rozet-izgara b{font-size:14px}.sxf-rozet-izgara small{color:var(--g);font-size:12.3px;line-height:1.35}
.sxf-ust-mod{background:#ecfdf5;color:#065f46!important}.sxf-ust-mod b{background:#dc2626;color:#fff;border-radius:99px;padding:0 7px;font-size:12px;margin-left:3px}
.sxf-modsat{display:flex;gap:14px;justify-content:space-between;align-items:flex-start;padding:14px 18px;border-bottom:1px solid #eef2f7}.sxf-modsat:last-child{border-bottom:0}.sxf-modsat small{display:block;color:var(--g);font-size:12.5px;margin:2px 0 6px}.sxf-modsat p{font-size:14px;color:#334155}.sxf-modd{display:flex;gap:6px;flex-wrap:wrap;flex:none}.sxf-mbtn.ok{border-color:#86efac;color:#166534}.sxf-mbtn.sil{border-color:#fecaca;color:#b91c1c}
@media (max-width:720px){.sxf-rozetler{justify-content:flex-start;width:100%}.sxf-modsat{flex-direction:column}}
.sxf-tost{position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:9999;background:#0f172a;color:#fff;padding:11px 18px;border-radius:12px;font-weight:600;font-size:14px;box-shadow:0 18px 40px -16px rgba(0,0,0,.5)}
@media (max-width:980px){.sxf-satir{grid-template-columns:44px minmax(0,1fr) 70px 70px}.sxf-sonh,.sxf-kat-sut span:last-child{display:none}.sxf-kat-sut{grid-template-columns:70px 70px}}
@media (max-width:720px){
.sxf{padding:12px 12px 40px}.sxf-hero{padding:22px 18px;border-radius:20px}.sxf-ara{min-width:0;flex:1 1 100%}.sxf-ust-sag{width:100%;gap:6px}.sxf-ust-sag .sxf-btn-k{padding:8px 12px;font-size:13.5px;margin-left:auto}.sxf-ben{margin-left:auto}.sxf-ust-l:not(.sxf-ben){padding:8px 8px}
.sxf-kat-sut{display:none}.sxf-satir{grid-template-columns:40px minmax(0,1fr);padding:12px 14px}.sxf-satir .sxf-sayi{display:none}.sxf-ik{width:38px;height:38px;font-size:18px}
.sxf-mesaj{grid-template-columns:1fr}.sxf-yazar{flex-direction:row;text-align:left;padding:12px 14px;border-right:0;border-bottom:1px solid var(--c)}.sxf-yazar .sxf-av{--b:44px!important}.sxf-yazar-ic{align-items:flex-start;flex-direction:row;flex-wrap:wrap;gap:6px 8px}.sxf-yazar dl{display:none}
.sxf-icerik{padding:14px 15px}.sxf-mbas{padding:10px 15px}.sxf-iki{grid-template-columns:1fr}.sxf-ist-sayi{grid-template-columns:repeat(2,1fr)}.sxf-sayfa-bilgi{width:100%}
.sxf-emo{grid-template-columns:repeat(6,34px)}}
CSS;
    }
    public static function js() {
        $ajax = esc_url_raw(SXF::url()); $n = is_user_logged_in() ? wp_create_nonce('sxf_yaz') : '';
        return '(function(){var U=' . wp_json_encode($ajax) . ',N=' . wp_json_encode($n) . ';' . <<<'JS'
function tost(m){var t=document.createElement('div');t.className='sxf-tost';t.textContent=m;document.body.appendChild(t);setTimeout(function(){t.remove();},2600);}
function post(d){var f=new FormData();f.append('_sxf',N);f.append('sxf_ajax','1');for(var k in d)f.append(k,d[k]);return fetch(U,{method:'POST',body:f,credentials:'same-origin'}).then(function(r){return r.json();});}
document.querySelectorAll('form[data-onay]').forEach(function(f){f.addEventListener('submit',function(e){if(!confirm(f.getAttribute('data-onay')))e.preventDefault();});});
document.querySelectorAll('[data-editor]').forEach(function(f){
  var ta=f.querySelector('textarea[name=icerik]'),on=f.querySelector('.sxf-onizle'),emo=f.querySelector('.sxf-emo');
  function sar(a,b,ic){var s=ta.selectionStart,e=ta.selectionEnd,v=ta.value,sec=v.slice(s,e)||ic||'';ta.value=v.slice(0,s)+a+sec+b+v.slice(e);ta.focus();ta.selectionStart=s+a.length;ta.selectionEnd=s+a.length+sec.length;}
  f.querySelectorAll('[data-t]').forEach(function(b){b.onclick=function(){var t=b.dataset.t;
    if(t==='url'){var u=prompt('Bağlantı adresi (https://…)','https://');if(!u)return;sar('[url='+u+']','[/url]','bağlantı metni');}
    else if(t==='img'){var i=prompt('Resim adresi (https://…)','https://');if(!i)return;sar('[img]'+i,'[/img]','');}
    else if(t==='list'){sar('[list]\n[*]','\n[*]\n[/list]','madde');}
    else sar('['+t+']','[/'+t+']','');};});
  var eb=f.querySelector('[data-emo]');if(eb){eb.onclick=function(){emo.hidden=!emo.hidden;};emo.querySelectorAll('button').forEach(function(b){b.onclick=function(){sar(b.textContent,'','');emo.hidden=true;};});}
  f.querySelectorAll('[data-sek]').forEach(function(b){b.onclick=function(){f.querySelectorAll('[data-sek]').forEach(function(x){x.classList.toggle('on',x===b);});
    if(b.dataset.sek==='onizle'){on.innerHTML='<p style="color:#94a3b8">Önizleme hazırlanıyor…</p>';on.hidden=false;ta.hidden=true;post({sxf_islem:'onizle',icerik:ta.value}).then(function(r){on.innerHTML=r.success?(r.data||'<p style="color:#94a3b8">Boş</p>'):'';}).catch(function(){on.textContent='Önizleme alınamadı.';});}
    else{on.hidden=true;ta.hidden=false;ta.focus();}};});
  f.addEventListener('submit',function(){var s=f.querySelector('[type=submit]');setTimeout(function(){s.disabled=true;s.textContent='Gönderiliyor…';},0);});
  ta.addEventListener('keydown',function(e){if((e.ctrlKey||e.metaKey)&&e.key==='Enter'){f.requestSubmit?f.requestSubmit():f.submit();}});
});
document.querySelectorAll('[data-alinti]').forEach(function(b){b.onclick=function(){var ta=document.querySelector('#sxf-cevap textarea[name=icerik]');if(!ta)return;var h=document.querySelector('[data-ham="'+b.dataset.alinti+'"]').value.replace(/\[quote[^\]]*\][\s\S]*?\[\/quote\]\s*/g,'').trim();
  ta.value+=(ta.value?'\n':'')+'[quote='+b.dataset.ad+']'+h+'[/quote]\n';document.getElementById('sxf-cevap').scrollIntoView({behavior:'smooth'});setTimeout(function(){ta.focus();ta.selectionStart=ta.selectionEnd=ta.value.length;},300);};});
document.querySelectorAll('[data-begen]').forEach(function(b){b.onclick=function(){if(b.disabled)return;b.disabled=true;post({sxf_islem:'begen',mesaj:b.dataset.begen}).then(function(r){b.disabled=false;if(!r.success)return tost(r.data||'Olmadı');b.classList.toggle('on',r.data.on);b.querySelector('span').textContent=r.data.n;}).catch(function(){b.disabled=false;});};});
document.querySelectorAll('[data-takip]').forEach(function(b){b.onclick=function(){b.disabled=true;post({sxf_islem:'takip',konu:b.dataset.takip}).then(function(r){b.disabled=false;if(!r.success)return tost(r.data||'Olmadı');b.classList.toggle('on',r.data.on);b.textContent=r.data.on?'🔔 Takip ediliyor':'🔕 Takip et';tost(r.data.on?'Konuya yeni cevap gelince e-posta alacaksınız.':'Konu takibi bırakıldı.');}).catch(function(){b.disabled=false;});};});
document.querySelectorAll('[data-sikayet]').forEach(function(b){b.onclick=function(){var n=prompt('Bu mesajı neden bildiriyorsunuz? (spam, hakaret, kişisel bilgi…)');if(n===null)return;post({sxf_islem:'sikayet',mesaj:b.dataset.sikayet,neden:n}).then(function(r){tost(r.success?r.data:(r.data||'Gönderilemedi'));});};});
document.querySelectorAll('[data-kopya]').forEach(function(a){a.onclick=function(e){if(!navigator.clipboard)return;e.preventDefault();navigator.clipboard.writeText(a.href).then(function(){tost('Mesaj bağlantısı kopyalandı');});};});
JS
        . '})();';
    }
}

require_once __DIR__ . '/baslangic.php';
require_once __DIR__ . '/ekler.php';
SXF::o();
}
