<?php
/**
 * Özel Footer Template (Soruindir.net Modern Tasarım)
 */
do_action('bunyad_footer_before');
?>
    
    <footer style="background: #0f172a; color: #94a3b8; padding: 70px 0 25px 0; font-family: 'Segoe UI', Roboto, sans-serif; margin-top: 60px; border-top: 4px solid #3b82f6; position: relative; overflow: hidden;">
        
        <div style="position: absolute; top: -100px; left: -100px; width: 300px; height: 300px; background: radial-gradient(circle, rgba(59,130,246,0.1) 0%, rgba(15,23,42,0) 70%); border-radius: 50%; pointer-events: none;"></div>

        <div style="max-width: 1200px; margin: 0 auto; padding: 0 20px; position: relative; z-index: 2;">
            <div class="osc-footer-grid">

                
                <div>
                    <div style="margin-bottom: 20px;">
                        <a href="<?php echo home_url(); ?>" style="display: inline-block;">
                            <img src="https://soruindir.net/wp-content/uploads/2021/02/soruindirlogo.png" alt="Soruİndir Logo" style="max-width: 220px; height: auto; display: block; filter: drop-shadow(0 4px 6px rgba(0,0,0,0.2));">
                        </a>
                    </div>
                    <p style="font-size: 14.5px; line-height: 1.7; margin-bottom: 25px; color: #cbd5e1;">Türkiye'nin en yenilikçi online test çözme ve eğitim materyali indirme platformu. Binlerce güncel soru ile sınavlarda bir adım önde olun.</p>
                   <div style="display: flex; gap: 12px;">
                        <?php 
                        $soc_twitter = get_option('sp_gp_social_twitter');
                        $soc_instagram = get_option('sp_gp_social_instagram');
                        $soc_facebook = get_option('sp_gp_social_facebook');
                        
                        if(!empty($soc_twitter)): ?>
                        <a href="<?php echo esc_url($soc_twitter); ?>" target="_blank" rel="noopener noreferrer" style="width: 40px; height: 40px; background: rgba(255,255,255,0.05); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #fff; transition: 0.3s;" onmouseover="this.style.background='#1da1f2'; this.style.transform='translateY(-4px)'; this.style.boxShadow='0 5px 15px rgba(29, 161, 242, 0.4)';" onmouseout="this.style.background='rgba(255,255,255,0.05)'; this.style.transform='translateY(0)'; this.style.boxShadow='none';">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M24 4.557c-.883.392-1.832.656-2.828.775 1.017-.609 1.798-1.574 2.165-2.724-.951.564-2.005.974-3.127 1.195-.897-.957-2.178-1.555-3.594-1.555-3.179 0-5.515 2.966-4.797 6.045-4.091-.205-7.719-2.165-10.148-5.144-1.29 2.213-.669 5.108 1.523 6.574-.806-.026-1.566-.247-2.229-.616-.054 2.281 1.581 4.415 3.949 4.89-.693.188-1.452.232-2.224.084.626 1.956 2.444 3.379 4.6 3.419-2.07 1.623-4.678 2.348-7.29 2.04 2.179 1.397 4.768 2.212 7.548 2.212 9.142 0 14.307-7.721 13.995-14.646.962-.695 1.797-1.562 2.457-2.549z"/></svg>
                        </a>
                        <?php endif; ?>

                        <?php if(!empty($soc_instagram)): ?>
                        <a href="<?php echo esc_url($soc_instagram); ?>" target="_blank" rel="noopener noreferrer" style="width: 40px; height: 40px; background: rgba(255,255,255,0.05); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #fff; transition: 0.3s;" onmouseover="this.style.background='#c13584'; this.style.transform='translateY(-4px)'; this.style.boxShadow='0 5px 15px rgba(193, 53, 132, 0.4)';" onmouseout="this.style.background='rgba(255,255,255,0.05)'; this.style.transform='translateY(0)'; this.style.boxShadow='none';">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>
                        </a>
                        <?php endif; ?>

                        <?php if(!empty($soc_facebook)): ?>
                        <a href="<?php echo esc_url($soc_facebook); ?>" target="_blank" rel="noopener noreferrer" style="width: 40px; height: 40px; background: rgba(255,255,255,0.05); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #fff; transition: 0.3s;" onmouseover="this.style.background='#1877f2'; this.style.transform='translateY(-4px)'; this.style.boxShadow='0 5px 15px rgba(24, 119, 242, 0.4)';" onmouseout="this.style.background='rgba(255,255,255,0.05)'; this.style.transform='translateY(0)'; this.style.boxShadow='none';">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M9 8h-3v4h3v12h5v-12h3.642l.358-4h-4v-1.667c0-.955.192-1.333 1.115-1.333h2.885v-5h-3.808c-3.596 0-5.192 1.583-5.192 4.615v3.385z"/></svg>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>

                <div>
                    <h3 style="color: #fff; font-size: 18px; font-weight: 800; margin: 0 0 25px 0; border-bottom: 2px solid rgba(59, 130, 246, 0.3); padding-bottom: 12px; display: inline-block;">Keşfet</h3>
                    <ul style="list-style: none; padding: 0; margin: 0;">
                        <li style="margin-bottom: 12px;"><a href="<?php echo home_url(); ?>" style="color: #94a3b8; text-decoration: none; font-size: 15px; font-weight: 600; transition: 0.3s; display: flex; align-items: center; gap: 8px;" onmouseover="this.style.color='#3b82f6'; this.style.paddingLeft='6px';" onmouseout="this.style.color='#94a3b8'; this.style.paddingLeft='0';"><span style="color:#3b82f6; font-size:18px;">›</span> Ana Sayfa</a></li>
                        <li style="margin-bottom: 12px;"><a href="https://soruindir.net/test-coz/" style="color: #94a3b8; text-decoration: none; font-size: 15px; font-weight: 600; transition: 0.3s; display: flex; align-items: center; gap: 8px;" onmouseover="this.style.color='#10b981'; this.style.paddingLeft='6px';" onmouseout="this.style.color='#94a3b8'; this.style.paddingLeft='0';"><span style="color:#10b981; font-size:18px;">›</span> Online Testler</a></li>
                        <li style="margin-bottom: 12px;"><a href="https://soruindir.net/category/yillik-planlar/" style="color: #94a3b8; text-decoration: none; font-size: 15px; font-weight: 600; transition: 0.3s; display: flex; align-items: center; gap: 8px;" onmouseover="this.style.color='#f59e0b'; this.style.paddingLeft='6px';" onmouseout="this.style.color='#94a3b8'; this.style.paddingLeft='0';"><span style="color:#f59e0b; font-size:18px;">›</span> Yıllık Planlar</a></li>
                        <li style="margin-bottom: 12px;"><a href="https://soruindir.net/category/yazili-sorulari/" style="color: #94a3b8; text-decoration: none; font-size: 15px; font-weight: 600; transition: 0.3s; display: flex; align-items: center; gap: 8px;" onmouseover="this.style.color='#8b5cf6'; this.style.paddingLeft='6px';" onmouseout="this.style.color='#94a3b8'; this.style.paddingLeft='0';"><span style="color:#8b5cf6; font-size:18px;">›</span> Yazılı Soruları</a></li>
                        <li style="margin-bottom: 12px;"><a href="https://soruindir.net/category/zumre-toplanti-tutanaklari/" style="color: #94a3b8; text-decoration: none; font-size: 15px; font-weight: 600; transition: 0.3s; display: flex; align-items: center; gap: 8px;" onmouseover="this.style.color='#8b5cf6'; this.style.paddingLeft='6px';" onmouseout="this.style.color='#94a3b8'; this.style.paddingLeft='0';"><span style="color:#8b5cf6; font-size:18px;">›</span> Zümre Tutanakları</a></li>
                        <li style="margin-bottom: 12px;"><a href="<?php echo esc_url(home_url('/forum/')); ?>" style="color: #94a3b8; text-decoration: none; font-size: 15px; font-weight: 600; transition: 0.3s; display: flex; align-items: center; gap: 8px;" onmouseover="this.style.color='#0ea5e9'; this.style.paddingLeft='6px';" onmouseout="this.style.color='#94a3b8'; this.style.paddingLeft='0';"><span style="color:#0ea5e9; font-size:18px;">›</span> Forum</a></li>
                    </ul>
                </div>

                <div>
                    <h3 style="color: #fff; font-size: 18px; font-weight: 800; margin: 0 0 25px 0; border-bottom: 2px solid rgba(59, 130, 246, 0.3); padding-bottom: 12px; display: inline-block;">Kurumsal</h3>
                    <ul style="list-style: none; padding: 0; margin: 0;">
                        <li style="margin-bottom: 12px;"><a href="https://soruindir.net/hakkimizda/" style="color: #94a3b8; text-decoration: none; font-size: 15px; font-weight: 600; transition: 0.3s; display: flex; align-items: center; gap: 8px;" onmouseover="this.style.color='#e2e8f0'; this.style.paddingLeft='6px';" onmouseout="this.style.color='#94a3b8'; this.style.paddingLeft='0';"><span style="opacity:0.5;">—</span> Hakkımızda</a></li>
                        <li style="margin-bottom: 12px;"><a href="https://soruindir.net/iletisim/" style="color: #94a3b8; text-decoration: none; font-size: 15px; font-weight: 600; transition: 0.3s; display: flex; align-items: center; gap: 8px;" onmouseover="this.style.color='#e2e8f0'; this.style.paddingLeft='6px';" onmouseout="this.style.color='#94a3b8'; this.style.paddingLeft='0';"><span style="opacity:0.5;">—</span> İletişim</a></li>
                        <li style="margin-bottom: 12px;"><a href="https://soruindir.net/gizlilik-politikasi/" style="color: #94a3b8; text-decoration: none; font-size: 15px; font-weight: 600; transition: 0.3s; display: flex; align-items: center; gap: 8px;" onmouseover="this.style.color='#e2e8f0'; this.style.paddingLeft='6px';" onmouseout="this.style.color='#94a3b8'; this.style.paddingLeft='0';"><span style="opacity:0.5;">—</span> Gizlilik Politikası</a></li>
                        <li style="margin-bottom: 12px;"><a href="https://soruindir.net/kullanim-kosullari/" style="color: #94a3b8; text-decoration: none; font-size: 15px; font-weight: 600; transition: 0.3s; display: flex; align-items: center; gap: 8px;" onmouseover="this.style.color='#e2e8f0'; this.style.paddingLeft='6px';" onmouseout="this.style.color='#94a3b8'; this.style.paddingLeft='0';"><span style="opacity:0.5;">—</span> Kullanım Koşulları</a></li>
                        <li style="margin-bottom: 12px;"><a href="https://soruindir.net/icerik-gonder/" style="color: #94a3b8; text-decoration: none; font-size: 15px; font-weight: 600; transition: 0.3s; display: flex; align-items: center; gap: 8px;" onmouseover="this.style.color='#e2e8f0'; this.style.paddingLeft='6px';" onmouseout="this.style.color='#94a3b8'; this.style.paddingLeft='0';"><span style="opacity:0.5;">—</span> İçerik Gönder</a></li>
                    </ul>
                </div>

                <div>
                    <div style="background: linear-gradient(135deg, rgba(59, 130, 246, 0.15), rgba(16, 185, 129, 0.1)); border: 1px solid rgba(255,255,255,0.08); padding: 30px 25px; border-radius: 20px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.2);">
                        <svg viewBox="0 0 24 24" width="45" height="45" fill="none" stroke="#3b82f6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom: 15px; filter: drop-shadow(0 4px 6px rgba(59,130,246,0.4));"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                        <h4 style="color: #fff; font-size: 18px; font-weight: 900; margin: 0 0 10px 0; letter-spacing: 0.5px;">Test Çözmeye Başla!</h4>
                        <p style="font-size: 13px; margin-bottom: 20px; color: #94a3b8; line-height: 1.6;">Binlerce test ve indirebilir dosya seni bekliyor. Kendini test et, Liderlik Tablosunda yerini al.</p>
                        <a href="https://soruindir.net/test-coz/" style="display: block; background: linear-gradient(135deg, #3b82f6, #2563eb); color: #fff; text-decoration: none; padding: 12px 20px; border-radius: 50px; font-weight: 800; font-size: 14px; transition: 0.3s; box-shadow: 0 4px 15px rgba(59, 130, 246, 0.4); text-transform: uppercase; letter-spacing: 1px;" onmouseover="this.style.transform='translateY(-3px)'; this.style.boxShadow='0 8px 25px rgba(59, 130, 246, 0.6)';" onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 4px 15px rgba(59, 130, 246, 0.4)';">Sistemi Keşfet</a>
                    </div>
                </div>

            </div>
            
            <div style="border-top: 1px solid rgba(255,255,255,0.08); padding-top: 30px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 15px;">
                <p style="margin: 0; font-size: 14px; color: #64748b; font-weight: 500;">&copy; <?php echo date('Y'); ?> <strong style="color:#e2e8f0;">soruindir.net</strong>. Tüm Hakları Saklıdır.</p>
               
            </div>
            
        </div>
        
                        <style>
            @keyframes pulseHeart { 0% { transform: scale(1); } 50% { transform: scale(1.2); } 100% { transform: scale(1); } }
            
            /* FOOTER YERLEŞİMİ (Masaüstü ve Mobil Uyumu) */
            .osc-footer-grid {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
                gap: 40px;
                margin-bottom: 50px;
            }
            
            /* Sadece Telefondaki Görünüm (Taşma Engelleyici Korumalı) */
            @media (max-width: 768px) {
                .osc-footer-grid {
                    /* minmax(0, 1fr) kodu uzun kelimelerin ekranı patlatmasını kesin olarak önler */
                    grid-template-columns: repeat(2, minmax(0, 1fr)); 
                    gap: 15px;
                }
                .osc-footer-grid > div {
                    min-width: 0; 
                }
                /* 1. ve 4. kutular tam genişlik (1. çizgiden 3. çizgiye kadar) */
                .osc-footer-grid > div:nth-child(1),
                .osc-footer-grid > div:nth-child(4) {
                    grid-column: 1 / 3; 
                }
                
                /* Mobilde yazılar birbirini itmesin diye ufak font ve satır ayarı */
                .osc-footer-grid ul li a {
                    font-size: 13px !important;
                    letter-spacing: -0.3px;
                    line-height: 1.3;
                }
                .osc-footer-grid h3 {
                    font-size: 16px !important;
                }
            }
        </style>


    </footer>
    
    <?php do_action('bunyad_footer_after'); ?>

</div><?php get_template_part('partials/search-modal'); ?>

<?php wp_footer(); ?>

</body>
</html>