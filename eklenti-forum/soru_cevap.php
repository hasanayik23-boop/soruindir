<?php
if (!defined('ABSPATH')) exit;

/* =========================================================
 * Soru-Cevap bölümüne otomatik soru (Online Soru Çöz › osc_soru)
 * Sorular yöneticinin seçtiği site hesabıyla, açıkça sorulur.
 * ========================================================= */
class SXF_Sc {
    public static function ayar() { return wp_parse_args((array) get_option('sxf_sc', array()), array('acik' => 0, 'hafta' => 3, 'uye' => 0, 'kullanilan' => array())); }
    public static function kalan() { $a = self::ayar(); $n = 0; foreach (self::havuz() as $x) if (!in_array(md5($x[2]), (array) $a['kullanilan'], true)) $n++; return $n; }
    public static function siradaki() {
        if (!post_type_exists('osc_soru')) return 0; $a = self::ayar(); $uid = (int) $a['uye']; if (!$uid || !get_userdata($uid)) return 0;
        global $wpdb;
        foreach (self::havuz() as $x) {
            $k = md5($x[2]); if (in_array($k, (array) $a['kullanilan'], true)) continue;
            $a['kullanilan'][] = $k; update_option('sxf_sc', $a, false);
            if ($wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type='osc_soru' AND post_title=%s AND post_status IN ('publish','pending') LIMIT 1", $x[2]))) continue;
            $id = wp_insert_post(array('post_type' => 'osc_soru', 'post_title' => $x[2], 'post_content' => $x[3], 'post_status' => 'publish', 'post_author' => $uid, 'comment_status' => 'open'), true);
            if (is_wp_error($id) || !$id) return 0;
            update_post_meta($id, '_sc_ders', $x[0]); update_post_meta($id, '_sc_sinif', (int) $x[1]); update_post_meta($id, '_sc_oy', 0); update_post_meta($id, '_sc_cevap', 0);
            delete_transient('osc_sc_sayi'); do_action('osc_sc_soru', $id);
            return $id;
        }
        return 0;
    }
    public static function yonetim($gun, $adminler) {
        $c = self::ayar(); $kalan = self::kalan(); $h = '<h1 id="sc" style="margin-top:34px">Soru-Cevap: otomatik soru</h1>';
        if (isset($_GET['sc'])) { $id = (int) $_GET['sc']; $u = $id && class_exists('OSC_Forum') ? OSC_Forum::url($id) : home_url('/soru-cevap/'); $h .= '<div class="notice notice-' . ($id ? 'success' : 'error') . '"><p>' . ($id ? 'Soru eklendi. <a href="' . esc_url($u) . '" target="_blank">Gör ↗</a>' : 'Soru eklenemedi: Soru-Cevap bölümü etkin değil, sorulacak soru kalmadı ya da soruları soracak hesap seçilmedi.') . '</p></div>'; }
        if (!post_type_exists('osc_soru')) $h .= '<div class="notice notice-warning"><p>Soru-Cevap bölümü (Online Soru Çöz eklentisi) etkin görünmüyor.</p></div>';
        $h .= '<p>Açıksa seçtiğiniz günlerde Soru-Cevap bölümüne hazır havuzdan bir soru eklenir (ders ve sınıf etiketiyle). Sorular seçtiğiniz hesabın adıyla görünür; ziyaretçiler cevaplar. Havuzda <b>' . $kalan . '</b> soru kaldı.</p><form method="post" style="background:#fff;border:1px solid #c3c4c7;padding:4px 20px 12px;max-width:900px">' . wp_nonce_field('sxf_oto', '_wpnonce', true, false);
        $h .= '<table class="form-table"><tr><th>Otomatik soru</th><td><label><input type="checkbox" name="sc_acik" value="1"' . checked($c['acik'], 1, false) . '> Açık</label></td></tr><tr><th>Haftada</th><td><select name="sc_hafta">';
        foreach ($gun as $n => $g) $h .= '<option value="' . $n . '"' . selected($c['hafta'], $n, false) . '>' . $n . ' soru (' . $g . ')</option>';
        $h .= '</select></td></tr><tr><th>Soruları soran hesap</th><td><select name="sc_uye"><option value="0">— Seçin —</option>';
        foreach ($adminler as $u) $h .= '<option value="' . (int) $u->ID . '"' . selected($c['uye'], $u->ID, false) . '>' . esc_html($u->display_name . ' (' . $u->user_login . ')') . '</option>';
        return $h . '</select></td></tr></table><p><button class="button button-primary" name="sxf_oto" value="sc_ayar">Kaydet</button> <button class="button" name="sxf_oto" value="sc_simdi">Bir soruyu şimdi ekle</button> <button class="button" name="sxf_oto" value="sc_alti">Başlangıç için 6 soru ekle</button></p></form>';
    }
    /** [ders, sınıf (0 = genel), başlık, açıklama]; ders adları Soru-Cevap’taki listeyle aynı */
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
            array('Türkçe', 7, '7. sınıf: Fiilde çatı konusunu nasıl kolay anlarım?', "Etken, edilgen, dönüşlü, işteş… Fiilin çatısını bulurken hangi sırayla düşünmeliyim? Basit örneklerle açıklayabilir misiniz?"),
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
