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
/* ---------- v4: poster tasarımı, ZIP içinden gerçek önizleme ---------- */
if (!class_exists('SXD_Pdf')) {
    // PDF'nin ilk sayfasındaki yazıyı satır satır çıkarır (ek kütüphane gerekmez)
    class SXD_Pdf {
        private $o = array(); private $ham = '';
        static function satirlar($veri, $max = 16) { $p = new self(); return $p->oku((string) $veri, $max); }
        private function ac($s, $d) {
            if (preg_match('#/Filter\s*/FlateDecode|/Filter\s*\[\s*/FlateDecode\s*\]#', $d)) { $r = @gzuncompress($s); if ($r === false) $r = @gzinflate(substr($s, 2)); return $r === false ? '' : $r; }
            return preg_match('#/Filter#', $d) ? '' : $s;
        }
        private function nesneler() {
            if (!preg_match_all('#(?<![0-9])(\d+)\s+(\d+)\s+obj\b#', $this->ham, $m, PREG_OFFSET_CAPTURE)) return;
            foreach ($m[1] as $i => $n) {
                $bas = $m[0][$i][1] + strlen($m[0][$i][0]); $son = strpos($this->ham, 'endobj', $bas); if ($son === false) $son = strlen($this->ham);
                $g = substr($this->ham, $bas, $son - $bas); $d = $g; $s = null;
                if (($k = strpos($g, 'stream')) !== false) {
                    $d = substr($g, 0, $k); $sb = $k + 6; if (substr($g, $sb, 2) === "\r\n") $sb += 2; elseif ($g[$sb] === "\n" || $g[$sb] === "\r") $sb++;
                    $len = preg_match('#/Length\s+(\d+)(?!\s+\d+\s+R)#', $d, $lm) ? (int) $lm[1] : -1;
                    $s = $len > 0 ? substr($g, $sb, $len) : substr($g, $sb, max(0, strrpos($g, 'endstream') - $sb));
                }
                $this->o[(int) $n[0]] = array($d, $s);
            }
            // nesne akışları (Word'ün yeni PDF'leri)
            foreach ($this->o as $no => $x) {
                if ($x[1] === null || strpos($x[0], '/ObjStm') === false) continue;
                $a = $this->ac($x[1], $x[0]); $ilk = preg_match('#/First\s+(\d+)#', $x[0], $f) ? (int) $f[1] : 0; $say = preg_match('#/N\s+(\d+)#', $x[0], $f) ? (int) $f[1] : 0;
                $b = preg_split('/\s+/', trim(substr($a, 0, $ilk)));
                for ($i = 0; $i < $say; $i++) {
                    $nn = (int) ($b[$i * 2] ?? 0); $of = (int) ($b[$i * 2 + 1] ?? 0); $sn = isset($b[$i * 2 + 3]) ? (int) $b[$i * 2 + 3] : strlen($a) - $ilk;
                    if ($nn && !isset($this->o[$nn])) $this->o[$nn] = array(substr($a, $ilk + $of, $sn - $of), null);
                }
            }
        }
        private function r($d, $anahtar) { return preg_match('#/' . $anahtar . '\s+(\d+)\s+\d+\s+R#', $d, $m) ? (int) $m[1] : 0; }
        private function sozluk($d, $anahtar) {
            if ($r = $this->r($d, $anahtar)) return $this->o[$r][0] ?? '';
            if (($k = strpos($d, '/' . $anahtar)) === false) return '';
            $k = strpos($d, '<<', $k); if ($k === false) return '';
            $der = 0; $n = strlen($d);
            for ($i = $k; $i < $n - 1; $i++) { if ($d[$i] === '<' && $d[$i + 1] === '<') { $der++; $i++; } elseif ($d[$i] === '>' && $d[$i + 1] === '>') { $der--; $i++; if (!$der) return substr($d, $k, $i - $k + 1); } }
            return '';
        }
        private function ilk_sayfa() {
            $kok = 0; foreach ($this->o as $no => $x) if (preg_match('#/Type\s*/Pages\b#', $x[0]) && !preg_match('#/Parent\s+\d#', $x[0])) { $kok = $no; break; }
            for ($j = 0; $kok && $j < 20; $j++) {
                $d = $this->o[$kok][0];
                if (preg_match('#/Type\s*/Page\b#', $d)) return $kok;
                if (!preg_match('#/Kids\s*\[\s*(\d+)\s+\d+\s+R#', $d, $m)) break; $kok = (int) $m[1];
            }
            foreach ($this->o as $no => $x) if (preg_match('#/Type\s*/Page\b#', $x[0])) return $no;
            return 0;
        }
        private function cmap($no) {
            $x = $this->o[$no] ?? null; if (!$x || $x[1] === null) return array(array(), 1);
            $c = $this->ac($x[1], $x[0]); $h = array(); $bay = 1;
            if (preg_match('#begincodespacerange\s*<([0-9a-fA-F]+)>#', $c, $m)) $bay = max(1, strlen($m[1]) >> 1);
            $u = function ($hx) { $b = @hex2bin(strlen($hx) % 2 ? '0' . $hx : $hx); return $b === false ? '' : (string) @mb_convert_encoding($b, 'UTF-8', 'UTF-16BE'); };
            if (preg_match_all('#beginbfchar(.*?)endbfchar#s', $c, $bl)) foreach ($bl[1] as $b) if (preg_match_all('#<([0-9a-fA-F]+)>\s*<([0-9a-fA-F]*)>#', $b, $mm, PREG_SET_ORDER)) foreach ($mm as $e) $h[hexdec($e[1])] = $u($e[2]);
            if (preg_match_all('#beginbfrange(.*?)endbfrange#s', $c, $bl)) foreach ($bl[1] as $b) {
                if (preg_match_all('#<([0-9a-fA-F]+)>\s*<([0-9a-fA-F]+)>\s*(<[0-9a-fA-F]+>|\[[^\]]*\])#', $b, $mm, PREG_SET_ORDER)) foreach ($mm as $e) {
                    $a = hexdec($e[1]); $z = min(hexdec($e[2]), $a + 2000);
                    if ($e[3][0] === '[') { preg_match_all('#<([0-9a-fA-F]+)>#', $e[3], $l); foreach ($l[1] as $i => $v) $h[$a + $i] = $u($v); }
                    else { $v = hexdec(trim($e[3], '<>')); for ($k = $a; $k <= $z; $k++) $h[$k] = (string) @mb_convert_encoding(pack('n', $v + $k - $a), 'UTF-8', 'UTF-16BE'); }
                }
            }
            return array($h, $bay);
        }
        private function yazi($b, $f) {
            if ($f && $f['h']) { $s = ''; $n = strlen($b); for ($i = 0; $i + $f['b'] <= $n; $i += $f['b']) { $k = $f['b'] === 2 ? (ord($b[$i]) << 8) | ord($b[$i + 1]) : ord($b[$i]); $s .= $f['h'][$k] ?? ''; } return $s; }
            if (substr($b, 0, 2) === "\xFE\xFF") return (string) @mb_convert_encoding(substr($b, 2), 'UTF-8', 'UTF-16BE');
            return (string) @mb_convert_encoding($b, 'UTF-8', 'Windows-1254');
        }
        private function dizgi($s, &$i) {
            $n = strlen($s);
            if ($s[$i] === '<') { $j = strpos($s, '>', $i); $hx = preg_replace('/\s+/', '', substr($s, $i + 1, $j - $i - 1)); $i = $j + 1; return (string) @hex2bin(strlen($hx) % 2 ? $hx . '0' : $hx); }
            $o = ''; $der = 1; $i++;
            while ($i < $n) {
                $c = $s[$i++];
                if ($c === '\\') { $c = $s[$i++] ?? '';
                    $es = array('n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f");
                    if (isset($es[$c])) $o .= $es[$c];
                    elseif ($c >= '0' && $c <= '7') { $oc = $c; while (strlen($oc) < 3 && isset($s[$i]) && $s[$i] >= '0' && $s[$i] <= '7') $oc .= $s[$i++]; $o .= chr(octdec($oc) & 255); }
                    elseif ($c === "\r" || $c === "\n") { if ($c === "\r" && ($s[$i] ?? '') === "\n") $i++; }
                    else $o .= $c;
                } elseif ($c === '(') { $der++; $o .= $c; } elseif ($c === ')') { if (!--$der) break; $o .= $c; } else $o .= $c;
            }
            return $o;
        }
        function oku($veri, $max) {
            $this->ham = $veri; if (strncmp($veri, '%PDF', 4) !== 0) return array();
            $this->nesneler(); $sy = $this->ilk_sayfa(); if (!$sy) return array();
            $d = $this->o[$sy][0];
            // kaynaklar (sayfada yoksa üst düğümden)
            $res = $this->sozluk($d, 'Resources'); $ust = $d;
            for ($j = 0; $res === '' && $j < 10 && ($p = $this->r($ust, 'Parent')); $j++) { $ust = $this->o[$p][0] ?? ''; $res = $this->sozluk($ust, 'Resources'); }
            $fd = $this->sozluk($res, 'Font'); $fontlar = array();
            if (preg_match_all('#/([^\s/<>\[\]()]+)\s+(\d+)\s+\d+\s+R#', $fd, $mm, PREG_SET_ORDER)) foreach ($mm as $e) {
                $fo = $this->o[(int) $e[2]][0] ?? ''; $tu = $this->r($fo, 'ToUnicode');
                list($h, $b) = $tu ? $this->cmap($tu) : array(array(), 1);
                if (!$tu && strpos($fo, 'Identity-H') !== false) $b = 2;
                $fontlar[$e[1]] = array('h' => $h, 'b' => $b, 'kalin' => (bool) preg_match('#/BaseFont\s*/[^\s/]*(Bold|Black|Heavy|Semibold)#i', $fo));
            }
            $gen = preg_match('#/MediaBox\s*\[\s*[-\d.]+\s+[-\d.]+\s+([-\d.]+)#', $d . $ust, $m) ? (float) $m[1] : 595;
            // içerik akış(lar)ı
            $ic = ''; $refs = array();
            if (preg_match('#/Contents\s*\[([^\]]*)\]#', $d, $m)) { preg_match_all('#(\d+)\s+\d+\s+R#', $m[1], $r); $refs = $r[1]; }
            elseif ($c = $this->r($d, 'Contents')) { $refs = array($c); if (($this->o[$c][1] ?? null) === null && preg_match_all('#(\d+)\s+\d+\s+R#', $this->o[$c][0] ?? '', $r)) $refs = $r[1]; }
            foreach ($refs as $rf) { $x = $this->o[(int) $rf] ?? null; if ($x && $x[1] !== null) $ic .= $this->ac($x[1], $x[0]) . "\n"; }
            if ($ic === '') return array();
            // basit içerik çözücü
            $sat = array(); $cur = null; $f = null; $y = null; $x0 = 0; $ty = 0; $tx = 0; $ld = 0; $yigin = array();
            $ekle = function ($t) use (&$cur, &$sat, &$f, &$y, &$ty, &$tx) {
                if ($t === '') return;
                if ($cur === null || abs($ty - $y) > 2.5) { if ($cur !== null) $sat[] = $cur; $cur = array('t' => '', 'x' => $tx, 'b' => 0, 'n' => 0); $y = $ty; }
                $cur['t'] .= $t; $cur['n'] += mb_strlen($t, 'UTF-8'); if ($f && $f['kalin']) $cur['b'] += mb_strlen($t, 'UTF-8');
            };
            $n = strlen($ic); $i = 0;
            while ($i < $n && count($sat) < $max + 4) {
                $c = $ic[$i];
                if (ctype_space($c)) { $i++; continue; }
                if ($c === '%') { $j = strpos($ic, "\n", $i); $i = $j === false ? $n : $j; continue; }
                if ($c === '(' || ($c === '<' && ($ic[$i + 1] ?? '') !== '<')) { $yigin[] = array('s', $this->dizgi($ic, $i)); continue; }
                if ($c === '[') { $dz = array(); $i++;
                    while ($i < $n && $ic[$i] !== ']') { $k = $ic[$i]; if ($k === '(' || $k === '<') $dz[] = $this->dizgi($ic, $i); elseif (preg_match('/\G-?[\d.]+/', $ic, $mm, 0, $i)) { if ((float) $mm[0] < -180) $dz[] = ' '; $i += strlen($mm[0]); } else $i++; }
                    $i++; $yigin[] = array('a', $dz); continue; }
                if ($c === '<' || $c === '>') { $i += 2; continue; }
                if (!preg_match('#\G(/[^\s/<>\[\]()%]+|[-+]?(?:\d+\.?\d*|\.\d+)|[A-Za-z\'"*]+[0-9]?)#', $ic, $mm, 0, $i)) { $i++; continue; }
                $tk = $mm[1]; $i += strlen($tk);
                if ($tk[0] === '/' || is_numeric($tk)) { $yigin[] = array('v', $tk); continue; }
                $v = function ($k) use ($yigin) { $e = $yigin[count($yigin) - $k] ?? null; return $e ? $e[1] : 0; };
                switch ($tk) {
                    case 'BT': $tx = 0; $ty = 0; $x0 = 0; break;
                    case 'Tf': $nm = ltrim((string) $v(2), '/'); $f = $fontlar[$nm] ?? null; break;
                    case 'TL': $ld = (float) $v(1); break;
                    case 'Td': case 'TD': $x0 += (float) $v(2); $tx = $x0; $ty += (float) $v(1); if ($tk === 'TD') $ld = -(float) $v(1); break;
                    case 'Tm': $x0 = $tx = (float) $v(2); $ty = (float) $v(1); break;
                    case 'T*': $ty -= $ld; $tx = $x0; break;
                    case 'Tj': $e = end($yigin); if ($e && $e[0] === 's') $ekle($this->yazi($e[1], $f)); break;
                    case "'": case '"': $ty -= $ld; $tx = $x0; $e = end($yigin); if ($e && $e[0] === 's') $ekle($this->yazi($e[1], $f)); break;
                    case 'TJ': $e = end($yigin); if ($e && $e[0] === 'a') { $t = ''; foreach ($e[1] as $p) $t .= $p === ' ' ? ' ' : $this->yazi($p, $f); $ekle($t); } break;
                    case 'cm': if (abs((float) $v(1)) > 0 || abs((float) $v(2)) > 0) {} break;
                }
                $yigin = array();
            }
            if ($cur !== null) $sat[] = $cur;
            $out = array(); $minx = null;
            foreach ($sat as $s) { $t = trim(preg_replace('/\s+/u', ' ', $s['t'])); if ($t === '' || preg_match('/^[\s._…\-]+$/u', $t)) continue; $minx = $minx === null ? $s['x'] : min($minx, $s['x']); }
            foreach ($sat as $s) {
                $t = trim(preg_replace('/\s+/u', ' ', $s['t'])); if ($t === '' || preg_match('/^[\s._…\-\d]+$/u', $t)) continue;
                $orta = $minx !== null && $s['x'] - $minx > $gen * 0.12 && mb_strlen($t, 'UTF-8') < 70;
                $out[] = array(mb_substr($t, 0, 150, 'UTF-8'), ($s['n'] && $s['b'] * 2 >= $s['n']) ? 1 : 0, $orta ? 1 : 0);
                if (count($out) >= $max) break;
            }
            return $out;
        }
    }
}
$sxd_forum = class_exists('SXF') ? home_url('/forum/') : '';
$sxd_sc = class_exists('OSC_Forum');
$sxd_link = get_permalink();
$sxd_title = html_entity_decode(get_the_title(), ENT_QUOTES, 'UTF-8');
$sxd_cats = get_the_category();

// ZIP (ya da DOCX) içindeki ilk Word belgesinin ilk satırlarını okur; sonuç yazıya kaydedilir, dosya değişince yenilenir
$sxd_onizle = function () use ($sxd_file, $sxd_url, $sxd_pid) {
    $yol = '';
    if (is_array($sxd_file) && !empty($sxd_file['ID'])) $yol = (string) get_attached_file((int) $sxd_file['ID']);
    elseif (is_numeric($sxd_file)) $yol = (string) get_attached_file((int) $sxd_file);
    if ((!$yol || !file_exists($yol)) && $sxd_url) {
        $up = wp_upload_dir(); $b = preg_replace('#^https?:#', '', $up['baseurl']); $u = preg_replace('#^https?:#', '', strtok($sxd_url, '?'));
        if (strpos($u, $b) === 0) $yol = $up['basedir'] . rawurldecode(substr($u, strlen($b)));
    }
    $var = $yol && @file_exists($yol);
    $anahtar = md5($sxd_url . '|' . ($var ? filemtime($yol) . '-' . filesize($yol) : 'yok'));
    $c = get_post_meta($sxd_pid, '_sxd_onizleme', true);
    if (is_array($c) && isset($c['k'], $c['v']) && $c['k'] === $anahtar && (int) $c['v'] === 6) return $c;
    $s = array('v' => 6, 'docx' => 0, 'k' => $anahtar, 'satir' => array(), 'dosyalar' => array());
    if ($var && class_exists('ZipArchive') && filesize($yol) < 80 * MB_IN_BYTES) {
        $docx = ''; $pdf = ''; $pdfi = -1; $ext = strtolower(pathinfo($yol, PATHINFO_EXTENSION));
        if ($ext === 'docx') $docx = (string) @file_get_contents($yol);
        elseif ($ext === 'pdf') $pdf = (string) @file_get_contents($yol);
        else {
            $z = new ZipArchive();
            if ($z->open($yol) === true) {
                for ($i = 0; $i < $z->numFiles && $i < 300; $i++) {
                    $st = $z->statIndex($i); $n = (string) $st['name'];
                    if (substr($n, -1) === '/' || strpos($n, '__MACOSX') !== false || strpos(basename($n), '.') === 0) continue;
                    if (!mb_check_encoding($n, 'UTF-8')) $n = mb_convert_encoding($n, 'UTF-8', 'CP857');
                    if (count($s['dosyalar']) < 12) $s['dosyalar'][] = basename($n);
                    if ($docx === '' && preg_match('/\.docx$/i', $n) && $st['size'] < 30 * MB_IN_BYTES) $docx = (string) $z->getFromIndex($i);
                    if ($pdfi < 0 && preg_match('/\.pdf$/i', $n) && $st['size'] < 30 * MB_IN_BYTES) $pdfi = $i;
                }
                if ($docx === '' && $pdfi >= 0) $pdf = (string) $z->getFromIndex($pdfi);
                $z->close();
            }
        }
        if ($docx !== '') {
            $tmp = tempnam(get_temp_dir(), 'sxd'); @file_put_contents($tmp, $docx); $d = new ZipArchive();
            if ($d->open($tmp) === true) {
                $xml = (string) $d->getFromName('word/document.xml'); $d->close(); $s['docx'] = 1;
                $xml = preg_replace(array('#<w:tab[^>]*/>#', '#<w:br[^>]*/>#'), array(' ', ' '), $xml);
                if (preg_match_all('#<w:p[ >].*?</w:p>#s', $xml, $m)) foreach ($m[0] as $p) {
                    $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($p), ENT_QUOTES | ENT_XML1, 'UTF-8')));
                    if ($t === '' || preg_match('/^[\s._…\-]+$/u', $t)) continue;
                    $s['satir'][] = array(mb_substr($t, 0, 150, 'UTF-8'), (strpos($p, '<w:b/>') !== false || strpos($p, '<w:b w:val="1"') !== false || strpos($p, '<w:b w:val="true"') !== false) ? 1 : 0, strpos($p, '<w:jc w:val="center"') !== false ? 1 : 0);
                    if (count($s['satir']) >= 16) break;
                }
            }
            @unlink($tmp);
        }
        if (!$s['satir'] && $pdf !== '') { try { $s['satir'] = SXD_Pdf::satirlar($pdf, 16); } catch (\Throwable $e) { $s['satir'] = array(); } }
    }
    update_post_meta($sxd_pid, '_sxd_onizleme', $s);
    return $s;
};
$sxd_on = $sxd_onizle();
// gerçek sayfa görüntüsü (yönetici tarayıcısında bir kez çizilip kaydedilir)
$sxd_resim = class_exists('OSC_Onizleme') ? OSC_Onizleme::resim($sxd_pid) : '';
$sxd_cizer = !$sxd_resim && $sxd_url && class_exists('OSC_Onizleme') && current_user_can('edit_post', $sxd_pid);
$sxd_kagit = $sxd_resim || $sxd_cizer;
$sxd_cevap = (bool) preg_match('/cevap|yanıt anahtar/iu', $sxd_title . ' ' . implode(' ', $sxd_on['dosyalar']) . ' ' . wp_strip_all_tags((string) get_post_field('post_content', $sxd_pid)));

// kutudaki açıklama (sayfanın üstündeki özet paragrafı buraya taşınır)
$sxd_acik = isset($sxs_summary) ? (string) $sxs_summary : '';
if ($sxd_acik === '' && function_exists('sxs_auto_summary') && function_exists('sxs_auto_facts')) $sxd_acik = (string) sxs_auto_summary(sxs_auto_facts(get_post($sxd_pid)));
if ($sxd_acik === '') $sxd_acik = 'Bu sayfada <strong>' . esc_html($sxd_title) . '</strong> yer alıyor. ' . esc_html(trim(($sxd_type !== '' ? $sxd_type . ' biçiminde' : '') . ($sxd_size !== '' ? ' ve ' . $sxd_size . ' boyutundaki' : ''))) . ' dosyayı ücretsiz indirip yazdırabilirsin.';
// gönderenin yazdığı açıklama: sade metinse kutuya taşınır (kısa kodlu, tablolu, videolu içerikler yerinde kalır)
$sxd_ham = (string) get_post_field('post_content', $sxd_pid);
$sxd_tasi = trim(wp_strip_all_tags($sxd_ham)) !== ''
    && !preg_match('/<(iframe|script|table|form|video|audio|embed|object)\b|<!-- wp:(?!paragraph|heading|list)/i', $sxd_ham)
    && !preg_match('/' . get_shortcode_regex() . '/', $sxd_ham)
    && count(preg_split('/\s+/u', trim(wp_strip_all_tags($sxd_ham)), -1, PREG_SPLIT_NO_EMPTY)) <= 600;
// yazılılarda okul adı alanı (Word belgesinde "……… ORTAOKULU" gibi bir yer varsa)
$sxd_okul = class_exists('OSC_Okul') && !empty($sxd_on['docx']) && $sxd_url
    && !preg_grep('/\.pdf$/i', (array) $sxd_on['dosyalar'])
    && strpos(mb_strtolower(strtr($sxd_title, array('I' => 'ı', 'İ' => 'i')), 'UTF-8'), 'yazılı') !== false;
$sxd_okul_alan = $sxd_okul && OSC_Okul::alan_var($sxd_on['satir']);
// kutudaki kısa başlık ("İndir", yıl gibi ekler atılır; dönem/ünite kısmı vurgulanır)
$sxd_kisa = trim(preg_replace(array('/\s*[|–—-]\s*soru\s*indir.*$/iu', '/\b20\d{2}\s*[-–\/]\s*20\d{2}\b|\b20\d{2}\b/u', '/\s+(indir|pdf|word|ücretsiz|online)\b/iu', '/\(\s*\)/'), ' ', $sxd_title));
$sxd_kisa = trim(preg_replace('/\s+/u', ' ', $sxd_kisa), " -–|");
$sxd_kisa_h = preg_replace('/(\d+\s*\.\s*Dönem\s*\d+\s*\.\s*(?:Ortak\s+)?(?:Yazılı)?|\d+\s*\.\s*Ünite|Ünite\s*\d+|\d+\s*\.\s*Dönem)/iu', '<em>$1</em>', esc_html($sxd_kisa), 1);

// Soru-Cevap: başlıktan ders ve sınıf → ilgili 2 soru
$sxd_ders = ''; $sxd_sn = 0; $sxd_q = array();
if ($sxd_sc) {
    $sxd_tt = mb_strtolower(strtr($sxd_title, array('İ' => 'i', 'I' => 'ı')), 'UTF-8');
    $sxd_sn = preg_match('/(\d{1,2})\s*\.?\s*sınıf/u', $sxd_tt, $sxd_m) ? (int) $sxd_m[1] : 0; if ($sxd_sn < 1 || $sxd_sn > 12) $sxd_sn = 0;
    foreach (array('Fen Bilimleri' => 'fen', 'Sosyal Bilgiler' => 'sosyal', 'T.C. İnkılap Tarihi' => 'inkılap', 'Türk Dili ve Edebiyatı' => 'edebiyat', 'Matematik' => 'matematik', 'Türkçe' => 'türkçe', 'İngilizce' => 'ingilizce', 'Din Kültürü' => 'din kültürü', 'Hayat Bilgisi' => 'hayat bilgisi', 'Fizik' => 'fizik', 'Kimya' => 'kimya', 'Biyoloji' => 'biyoloji', 'Coğrafya' => 'coğrafya', 'Tarih' => 'tarih', 'Felsefe' => 'felsefe') as $sxd_d => $sxd_k) if (mb_strpos($sxd_tt, $sxd_k) !== false) { $sxd_ders = $sxd_d; break; }
    $sxd_mq = $sxd_ders ? array(array('key' => '_sc_ders', 'value' => $sxd_ders)) : array();
    $sxd_q = get_posts(array('post_type' => 'osc_soru', 'post_status' => 'publish', 'numberposts' => 2, 'meta_query' => $sxd_sn ? array_merge($sxd_mq, array(array('key' => '_sc_sinif', 'value' => $sxd_sn))) : $sxd_mq));
    if (count($sxd_q) < 2) $sxd_q = array_merge($sxd_q, get_posts(array('post_type' => 'osc_soru', 'post_status' => 'publish', 'numberposts' => 2 - count($sxd_q), 'exclude' => wp_list_pluck($sxd_q, 'ID'), 'meta_query' => $sxd_mq)));
}
$sxd_sor = add_query_arg(array_filter(array('ders' => $sxd_ders, 'sinif' => $sxd_sn ?: '')), home_url('/soru-cevap/sor/'));
$sxd_yeni = time() < strtotime('2027-02-01');
?>
<!-- soruindir-download-v4 (poster) -->
<style>
    .sxd-dis { --m:#16233F; --cz:#E4E7EE; --krem:#F5F6FA; --mavi:#E8F0FA; --pembe:#FDF0F4; --nane:#E9F7F0; --mor:#E8F0FA; --ana:#1E5AA8; --ana-d:#174A8B; --gri:#7A8396; --golge:0 6px 22px rgba(22,35,63,.07);
        margin:8px 0 0; font-family:'Figtree',system-ui,-apple-system,'Segoe UI',sans-serif; color:var(--m); line-height:1.5; }
    .sxd-dis *, .sxd-dis *::before, .sxd-dis *::after { box-sizing:border-box; }
    .sxd-dis a { text-decoration:none !important; box-shadow:none; color:inherit; }
    .sxd-dis a:focus-visible, .sxd-dis button:focus-visible { outline:3px solid #93C5FD; outline-offset:2px; }
    .sxd { border:1px solid var(--cz); border-radius:20px; background:#fff; box-shadow:var(--golge); overflow:hidden; }
    .sxd-bas { display:flex; justify-content:space-between; align-items:center; gap:10px; padding:12px 20px; background:var(--krem); border-bottom:1px solid var(--cz); }
    .sxd-bas b { font-size:13.5px; font-weight:800; letter-spacing:.08em; }
    .sxd-bas span { font-size:12.5px; font-weight:700; background:var(--m); color:var(--krem); padding:5px 11px; border-radius:99px; white-space:nowrap; }
    .sxd-gv { display:grid; grid-template-columns:310px minmax(0,1fr); gap:30px; padding:26px 22px; }
    .sxd-solk { min-width:0; display:flex; flex-direction:column; gap:22px; }
    .sxd-solk .sxd-yg { width:270px; margin:8px auto 0; }
    .sxd-ir { display:flex; gap:10px; align-items:stretch; }
    .sxd-okul { margin-top:16px; padding:12px 14px; border:1px dashed #B9C9E2; border-radius:14px; background:#F7FAFF; }
    .sxd-okul label { display:block; margin-bottom:7px; font-size:14px; font-weight:700; color:var(--m); }
    .sxd-okul label em { font-style:normal; font-weight:600; font-size:12px; color:var(--gri); margin-left:4px; }
    .sxd-okul input[type=text] { width:100%; padding:11px 13px; border:1px solid #CBD5E1; border-radius:11px; background:#fff; font:inherit; font-size:15px; color:var(--m); }
    .sxd-okul input[type=text]:focus { outline:none; border-color:var(--ana); box-shadow:0 0 0 3px rgba(30,90,168,.15); }
    .sxd-okul-n { margin:-2px 0 9px; font-size:13.5px; line-height:1.5; color:#4A5468; }
    .sxd-okul small { display:block; margin-top:6px; font-size:12px; color:var(--gri); }
    .sxd-kg.sxd-res { padding:0; overflow:hidden; background:#fff; }
    .sxd-kg.sxd-res img { display:block; width:100%; height:100%; object-fit:cover; object-position:top center; }
    .sxd-ciz { display:flex; height:100%; align-items:center; justify-content:center; padding:20px; text-align:center; font:600 13px/1.4 'Figtree',sans-serif; color:#64748B; }
    .sxd-bk-ic.sxd-bk-res { padding:14px; font-family:'Figtree',sans-serif; }
    .sxd-bk-res img { display:block; width:100%; height:auto; border:1px solid #E4E7EE; border-radius:6px; }
    .sxd-gv.sxd-tek { grid-template-columns:minmax(0,1fr); }
    .sxd-gv.sxd-tek .sxd-solk { order:2; }
    .sxd-gv.sxd-tek .sxd-solk .sxd-uc { max-width:520px; }
    .sxd-ir { margin-top:16px; }
    .sxd .sxd-ir .sxd-dl { flex:1; min-width:0; margin:0; padding:15px 16px 15px 22px; gap:12px; }
    .sxd-ir .sxd-dl > span { min-width:0; }
    .sxd-ir .sxd-dl strong { font-size:22px; white-space:nowrap; }
    .sxd-ir .sxd-dl small { font-size:12px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .sxd-ir .sxd-dl i { flex:0 0 46px; height:46px; }
    .sxd-ir .sxd-dl i svg { width:20px; height:20px; }
    .sxd-ir .sxd-missing { flex:1; margin:0; }
    .sxd .sxd-ir .sxd-thx { flex:0 0 116px; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:3px; padding:8px 4px; border:1px solid #F6D3DF; border-radius:16px; font:inherit; font-size:12.5px; font-weight:700; color:var(--m); cursor:pointer; transition:transform .12s; }
    .sxd .sxd-ir .sxd-thx:hover { transform:translateY(-1px); }
    .sxd .sxd-ir .sxd-thx svg { width:22px; height:22px; }
    /* gerçek kâğıt önizlemesi */
    .sxd-yg { position:relative; height:330px; cursor:zoom-in; border:0; background:none; padding:0; font:inherit; color:inherit; text-align:left; }
    .sxd-kg { position:absolute; inset:0; border:1px solid #DCE1EA; border-radius:6px; background:#fff; box-shadow:0 4px 14px rgba(22,35,63,.08); }
    .sxd-kg.k3 { transform:rotate(-4deg) translate(-5px,5px); background:#F1F4F9; }
    .sxd-kg.k2 { transform:rotate(2.5deg) translate(5px,2px); background:#F7F8FB; }
    .sxd-kg.k1 { padding:18px 16px; overflow:hidden; font-family:'Times New Roman',Georgia,serif; color:#111; }
    .sxd-kg.k1 p { margin:0 0 5px; font-size:9.5px; line-height:1.35; overflow-wrap:anywhere; }
    .sxd-kg.k1 p.b { font-weight:700; } .sxd-kg.k1 p.c { text-align:center; }
    .sxd-kg.k1 p.dosya { font-family:'Figtree',sans-serif; font-size:10.5px; padding:5px 7px; border:1px dashed var(--cz); border-radius:6px; margin-bottom:6px; }
    .sxd-sol { position:absolute; inset:auto 0 0; height:120px; border-radius:0 0 8px 8px; background:linear-gradient(transparent,#fff 62%); display:flex; align-items:flex-end; justify-content:center; padding-bottom:12px; }
    .sxd-sol span { font-family:'Figtree',sans-serif; font-size:11.5px; font-weight:700; border:0; border-radius:99px; padding:5px 12px; background:var(--ana); color:#fff; }
    .sxd-rz { position:absolute; z-index:2; top:-10px; left:-8px; font-size:12px; font-weight:800; color:var(--ana); background:var(--mavi); border:1px solid var(--cz); border-radius:8px; padding:3px 9px; box-shadow:var(--golge); }
    .sxd-rz.t-pdf { background:#FECACA; } .sxd-rz.t-word { background:var(--mavi); } .sxd-rz.t-excel { background:var(--nane); } .sxd-rz.t-ppt { background:#FED7AA; }
    .sxd-sag { min-width:0; }
    .sxd-sag h2 { margin:0; font-family:'Bricolage Grotesque','Figtree',sans-serif; font-size:28px; font-weight:800; line-height:1.15; letter-spacing:-.02em; color:var(--m); }
    .sxd-sag h2 em { font-style:normal; color:var(--ana); }
    .sxd-acik { margin:0; font-size:16px; line-height:1.65; color:#4A5468; }
    .sxd-acik strong, .sxd-acik b { color:var(--m); font-weight:700; }
    .sxd-acik-k { position:relative; max-height:192px; overflow:hidden; }
    .sxd-acik-k.acik { max-height:none; }
    .sxd-acik-k.uzun:not(.acik)::after { content:''; position:absolute; left:0; right:0; bottom:0; height:64px; background:linear-gradient(rgba(255,255,255,0),#fff); pointer-events:none; }
    .sxd-devam { margin-top:6px; padding:0; border:0; background:none; font:inherit; font-size:14px; font-weight:700; color:var(--ana); cursor:pointer; }
    .sxd-devam[hidden], .sxd-not[hidden] { display:none !important; }
    .sxd-not { margin-top:12px; padding:12px 14px; border-left:3px solid var(--ana); border-radius:0 12px 12px 0; background:var(--krem); font-size:15px; line-height:1.6; color:#4A5468; }
    .sxd-not-b { display:block; margin-bottom:4px; font-size:13px; color:var(--m); }
    .sxd-not p { margin:0 0 8px; } .sxd-not p:last-child { margin:0; } .sxd-not img { max-width:100%; height:auto; border-radius:8px; }
    .sxd-not h2, .sxd-not h3, .sxd-not h4 { margin:10px 0 6px; font-size:16px; color:var(--m); }
    .sxd-not ul, .sxd-not ol { margin:0 0 8px; padding-left:20px; }
    .sxs-body:has(.sxd-dis.sxd-tasi) > .sxs-prose { display:none !important; }
    .sxs-body:has(.sxd-dis) > .sxs-summary { display:none !important; }
    .sxd-et { display:flex; flex-wrap:wrap; gap:7px; margin-top:14px; }
    .sxd-et > * { font-size:12.5px; font-weight:700; padding:5px 11px; border:1px solid var(--cz); border-radius:9px; background:#fff; }
    .sxd-et > * { background:var(--krem) !important; color:#4A5468; font-weight:600; } .sxd-et > a:first-child { background:var(--mavi) !important; color:var(--ana) !important; }
    .sxd .sxd-dl { display:flex; align-items:center; justify-content:space-between; gap:14px; margin-top:18px; padding:15px 18px 15px 22px; border:1px solid var(--cz); border-radius:16px; background:var(--ana); color:#fff !important; box-shadow:var(--golge); transition:transform .12s, box-shadow .12s; }
    .sxd .sxd-dl:hover { background:var(--ana-d); transform:translateY(-1px); box-shadow:0 10px 24px rgba(30,90,168,.28); }
    .sxd .sxd-dl:active { transform:none; }
    .sxd-dl strong { display:block; font-family:'Bricolage Grotesque','Figtree',sans-serif; font-size:23px; font-weight:800; line-height:1.1; }
    .sxd-dl small { display:block; font-size:12.5px; font-weight:600; opacity:.88; margin-top:3px; }
    .sxd-dl i { flex:0 0 50px; height:50px; border-radius:50%; background:rgba(255,255,255,.18); color:#fff; border:0; display:grid; place-items:center; }
    .sxd-dl i svg { width:24px; height:24px; }
    .sxd-missing { margin:18px 0 0; padding:12px 14px; border:1px solid var(--cz); border-radius:12px; background:var(--pembe); font-weight:700; }
    .sxd-uc { display:flex; gap:10px; } .sxd-uc > * { flex:1 1 0; min-width:0; }
    .sxd .sxd-sorb { background:var(--nane); border-color:#CBEBDA; color:#14794C; }
    .sxd-uc > a, .sxd-uc > button, .sxd-pay > button { display:flex; align-items:center; justify-content:center; gap:7px; width:100%; padding:11px 8px; border:1px solid var(--cz); border-radius:13px; background:#fff; color:var(--m); font:inherit; font-size:14px; font-weight:700; cursor:pointer; box-shadow:var(--golge); transition:transform .12s, box-shadow .12s; white-space:nowrap; }
    .sxd-uc > a:hover, .sxd-uc > button:hover, .sxd-pay > button:hover { transform:translateY(-1px); border-color:#B9C9E2; }
    .sxd .sxd-thx { background:var(--pembe); border-color:#F6D3DF; } .sxd .sxd-thx svg { width:18px; height:18px; color:#DB2777; }
    .sxd .sxd-thx.is-done { background:#FBCFE8; cursor:default; } .sxd .sxd-thx.is-done svg { fill:#DB2777; }
    .sxd-thx .sxd-n { font-style:normal; font-size:12px; font-weight:800; background:#fff; border:1px solid var(--cz); border-radius:99px; padding:0 7px; }
    .sxd .sxd-forum { position:relative; background:var(--mavi); border-color:#CFE0F5; color:var(--ana); }
    .sxd-forum b { position:absolute; top:-9px; right:-6px; font-size:10px; font-weight:800; background:#E0457B; color:#fff; border:0; border-radius:99px; padding:0 6px; letter-spacing:.04em; }
    .sxd-say { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); border:1px solid var(--cz); border-radius:14px; overflow:hidden; margin:16px 0 0; }
    .sxd-say > div { padding:9px 14px; background:#FBFCFE; border-right:1px solid var(--cz); font-size:12px; font-weight:600; color:#475569; min-width:0; }
    .sxd-say > div:last-child { border-right:0; }
    .sxd-say dd { margin:0; font-family:'Bricolage Grotesque','Figtree',sans-serif; font-size:18px; font-weight:800; color:var(--m); overflow-wrap:anywhere; }
    .sxd-say dt { margin:0; }
    .sxd-bil { display:flex; flex-wrap:wrap; gap:6px 18px; padding:11px 20px; border-top:1px solid var(--cz); background:#FAFAF7; font-size:13px; color:#475569; }
    .sxd-bil b { color:var(--m); } .sxd-bil a { color:var(--ana) !important; font-weight:700; }
    .sxd-ad { margin:0; padding:0; text-align:center; overflow:hidden; }
    .sxd-ad > small { display:none; margin-bottom:6px; font-size:12px; font-weight:600; color:#94A3B8; }
    .sxd-ad ins[data-ad-status="unfilled"] { display:none !important; }
    .sxd-ad:has(ins[data-ad-status="filled"]) { margin-top:16px; padding:8px 12px 12px; border:1px solid var(--cz); border-radius:14px; background:#F7F9FC; }
    .sxd-ad:has(ins[data-ad-status="filled"]) > small { display:block; }
    /* sohbet */
    .sxd-sh { margin-top:20px; padding:18px; border:1px solid var(--cz); border-radius:20px; background:#fff; box-shadow:var(--golge); }
    .sxd-ms { display:flex; gap:10px; align-items:flex-end; margin:6px 0; }
    .sxd-av { flex:0 0 36px; height:36px; border-radius:50%; border:0; background:var(--ana); color:#fff; display:grid; place-items:center; font-weight:800; font-size:14px; }
    .sxd-bb { max-width:82%; padding:10px 15px; border:1px solid var(--cz); border-radius:16px 16px 16px 4px; background:#fff; font-size:14.5px; }
    .sxd-ms.ben { justify-content:flex-end; } .sxd-ms.ben .sxd-bb { background:var(--mavi); border-color:#CFE0F5; border-radius:16px 16px 4px 16px; }
    .sxd-bb .sxd-ql { display:grid; gap:6px; margin-top:8px; }
    .sxd-bb .sxd-ql a { display:flex; justify-content:space-between; gap:10px; padding:8px 10px; border:1.5px solid #CBD5E1; border-radius:10px; background:#F8FAFC; font-size:13.5px; font-weight:650; }
    .sxd-bb .sxd-ql a:hover { border-color:var(--m); }
    .sxd-bb .sxd-ql em { flex:0 0 auto; font-style:normal; font-size:11.5px; font-weight:700; color:var(--ana); }
    .sxd-hz { display:flex; flex-wrap:wrap; gap:8px; margin:12px 0 2px 46px; }
    .sxd-hz > * { font:inherit; font-size:13px; font-weight:700; padding:7px 13px; border:1px solid var(--cz); border-radius:99px; background:#fff; color:var(--m); cursor:pointer; box-shadow:var(--golge); }
    .sxd-hz > *:hover { border-color:var(--ana); color:var(--ana); }
    .sxd-hz .g { background:var(--ana); color:#fff; border-color:var(--ana); } .sxd-hz .g:hover { color:#fff; background:var(--ana-d); }
    /* paylaş menüsü */
    .sxd-pay { position:relative; }
    .sxd-pay-m { position:absolute; z-index:30; right:0; bottom:calc(100% + 10px); width:300px; padding:12px; border:1px solid var(--cz); border-radius:18px; background:#fff; box-shadow:var(--golge); display:none; }
    .sxd-pay.acik .sxd-pay-m { display:grid; grid-template-columns:repeat(3,1fr); gap:6px; }
    .sxd-pay-m a, .sxd-pay-m button { display:flex; flex-direction:column; align-items:center; gap:6px; padding:10px 4px; border:0; border-radius:12px; background:none; font:inherit; font-size:12.5px; font-weight:700; color:#33445F; cursor:pointer; }
    .sxd-pay-m a:hover, .sxd-pay-m button:hover { background:#F3F6FB; }
    .sxd-pay-m [hidden] { display:none !important; }
    .sxd-pay-m span { width:44px; height:44px; border-radius:50%; display:grid; place-items:center; color:#fff; }
    .sxd-pay-m svg { width:22px; height:22px; fill:currentColor; }
    /* büyük önizleme */
    .sxd-bk { position:fixed; inset:0; z-index:99999; background:rgba(15,23,42,.6); display:none; align-items:center; justify-content:center; padding:16px; }
    .sxd-bk.acik { display:flex; }
    .sxd-bk-ic { position:relative; width:min(640px,100%); max-height:92vh; overflow:auto; background:#fff; border:1px solid var(--cz); border-radius:14px; box-shadow:var(--golge); padding:34px 34px 24px; font-family:'Times New Roman',Georgia,serif; color:#111; }
    .sxd-bk-ic p { margin:0 0 8px; font-size:15.5px; line-height:1.5; } .sxd-bk-ic p.b { font-weight:700; } .sxd-bk-ic p.c { text-align:center; }
    .sxd-bk-ic .sxd-bk-alt { font-family:'Figtree',sans-serif; margin-top:18px; padding-top:14px; border-top:2px dashed #CBD5E1; display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; font-size:13.5px; color:#475569; }
    .sxd-bk-ic .sxd-bk-alt a { padding:10px 16px; border:1px solid var(--cz); border-radius:12px; background:var(--ana); color:#fff !important; font-weight:800; box-shadow:var(--golge); }
    .sxd-bk-x { position:absolute; top:8px; right:12px; border:0; background:none; font-size:28px; line-height:1; cursor:pointer; color:#475569; }
    /* eski single.php eklemeleri varsa tekrar görünmesin */
    .sxd .sxs-forum-b, .sxd-dis ~ div > .sxs-forum-b, .sxd-dis ~ .sxs-sc { display:none !important; }
    @media (max-width:640px) {
        .sxd-dis { width:100vw; max-width:100vw; margin-left:calc(50% - 50vw); margin-right:calc(50% - 50vw); }
        .sxd { border-radius:0; border-left:0; border-right:0; box-shadow:none; }
        .sxd-gv { grid-template-columns:1fr; gap:22px; padding:20px 14px; }
        .sxd-solk .sxd-yg { width:210px; height:250px; }
        .sxd-solk { gap:20px; }
        .sxd-uz { display:none; }
        .sxd-acik-k { max-height:215px; }
        .sxd-sag h2 { font-size:23px; }
        .sxd-say > div { padding:8px 10px; } .sxd-say dd { font-size:16px; }
        .sxd-bil { padding:10px 14px; }
        .sxd-sh { margin-top:16px; padding:16px 12px; border-radius:0; border-left:0; border-right:0; box-shadow:none; }
        .sxd-hz { margin-left:0; }
        .sxd-pay-m { right:auto; left:50%; transform:translateX(-50%); width:min(300px, calc(100vw - 30px)); }
    }
    @media (prefers-reduced-motion: reduce) { .sxd-dis * { transition:none !important; } }
</style>

<div class="sxd-dis<?php echo $sxd_tasi ? ' sxd-tasi' : ''; ?>">
<section class="sxd" aria-label="Dosya indirme" data-sxd data-pid="<?php echo $sxd_pid; ?>" data-ajax="<?php echo esc_url($sxd_ajax); ?>">
    <div class="sxd-gv<?php echo $sxd_kagit ? '' : ' sxd-tek'; ?>">
        <div class="sxd-solk">
        <?php if ($sxd_kagit): ?>
        <button type="button" class="sxd-yg" data-sxd-on aria-label="Belgenin ilk sayfasını büyüt">
            <span class="sxd-rz t-<?php echo esc_attr($sxd_tone); ?>"><?php echo esc_html($sxd_badge); ?></span>
            <span class="sxd-kg k3"></span><span class="sxd-kg k2"></span>
            <span class="sxd-kg k1 sxd-res" data-sxd-res><?php if ($sxd_resim): ?><img src="<?php echo esc_url($sxd_resim); ?>" alt="<?php echo esc_attr($sxd_title . ' ilk sayfa önizlemesi'); ?>" width="900" height="1273" decoding="async"><?php else: ?><span class="sxd-ciz">Önizleme hazırlanıyor…</span><?php endif; ?><span class="sxd-sol"><span>👁 İlk sayfayı büyüt</span></span></span>
        </button>
        <?php endif; ?>
        <div class="sxd-uc">
            <?php if ($sxd_forum): ?><a class="sxd-forum" href="<?php echo esc_url($sxd_forum); ?>">💬 Forumda konuş<?php if ($sxd_yeni): ?><b data-sxd-yeni>YENİ</b><?php endif; ?></a><?php endif; ?>
            <?php $sxd_eu = rawurlencode($sxd_link); $sxd_et = rawurlencode($sxd_title); ?>
            <div class="sxd-pay" data-sxd-pay>
                <button type="button" aria-haspopup="true" aria-expanded="false" data-sxd-pay-ac>📤 Paylaş</button>
                <div class="sxd-pay-m" role="menu">
        <a role="menuitem" href="https://wa.me/?text=<?php echo $sxd_et . '%20' . $sxd_eu; ?>" target="_blank" rel="noopener nofollow"><span style="background:#25D366"><svg viewBox="0 0 24 24"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6a2.7 2.7 0 0 0 1.8-1.3 2.2 2.2 0 0 0 .2-1.3c-.1-.1-.3-.2-.6-.3z"/></svg></span>WhatsApp</a>
        <a role="menuitem" href="https://www.facebook.com/sharer/sharer.php?u=<?php echo $sxd_eu; ?>" target="_blank" rel="noopener nofollow"><span style="background:#1877F2"><svg viewBox="0 0 24 24"><path d="M14 8.5V6.8c0-.8.2-1.3 1.4-1.3H17V2.3A21 21 0 0 0 14.7 2C12.3 2 10.7 3.4 10.7 6v2.5H8V12h2.7v10H14V12h2.7l.4-3.5z"/></svg></span>Facebook</a>
        <a role="menuitem" href="https://x.com/intent/post?text=<?php echo $sxd_et; ?>&amp;url=<?php echo $sxd_eu; ?>" target="_blank" rel="noopener nofollow"><span style="background:#0F1419"><svg viewBox="0 0 24 24"><path d="M17.8 3h3.1l-6.8 7.7L22 21h-6.2l-4.9-6.4L5.3 21H2.2l7.2-8.3L2 3h6.4l4.4 5.8zm-1.1 16.2h1.7L7.4 4.7H5.6z"/></svg></span>X</a>
        <a role="menuitem" href="https://t.me/share/url?url=<?php echo $sxd_eu; ?>&amp;text=<?php echo $sxd_et; ?>" target="_blank" rel="noopener nofollow"><span style="background:#229ED9"><svg viewBox="0 0 24 24"><path d="M21.4 4.1 2.9 11.2c-1.3.5-1.2 1.2-.2 1.5l4.7 1.5 1.8 5.6c.2.6.4.8.9.8s.7-.2 1-.5l2.3-2.2 4.8 3.5c.9.5 1.5.2 1.7-.8l3.1-14.7c.3-1.3-.5-1.9-1.6-1.4zM8.7 13.6l9.4-5.9c.5-.3.9-.1.5.2l-7.9 7.2-.3 3.4z"/></svg></span>Telegram</a>
        <a role="menuitem" href="https://pinterest.com/pin/create/button/?url=<?php echo $sxd_eu; ?>&amp;description=<?php echo $sxd_et; ?>" target="_blank" rel="noopener nofollow"><span style="background:#E60023"><svg viewBox="0 0 24 24"><path d="M12 2a10 10 0 0 0-3.6 19.3c-.1-.8-.2-2 0-2.9l1.2-5s-.3-.6-.3-1.5c0-1.4.8-2.5 1.8-2.5.9 0 1.3.6 1.3 1.4 0 .9-.6 2.2-.8 3.4-.3 1 .5 1.8 1.5 1.8 1.8 0 3.2-1.9 3.2-4.6 0-2.4-1.7-4.1-4.2-4.1a4.3 4.3 0 0 0-4.5 4.3c0 .9.3 1.8.7 2.3.1.1.1.2.1.3l-.3 1.1c0 .2-.2.2-.4.1-1.3-.6-2.1-2.5-2.1-4 0-3.3 2.4-6.3 6.9-6.3 3.6 0 6.4 2.6 6.4 6 0 3.6-2.3 6.5-5.4 6.5-1.1 0-2.1-.6-2.4-1.2l-.7 2.5c-.2.9-.9 2.1-1.3 2.8A10 10 0 1 0 12 2z"/></svg></span>Pinterest</a>
        <button type="button" role="menuitem" data-sxd-kopya data-url="<?php echo esc_url($sxd_link); ?>"><span style="background:#64748B"><svg viewBox="0 0 24 24"><path d="M10.6 13.4a1 1 0 0 1 0-1.4l3.5-3.5a1 1 0 1 1 1.4 1.4l-3.5 3.5a1 1 0 0 1-1.4 0zm-2.8 5.3a4 4 0 0 1-2.8-6.8l2.1-2.1a1 1 0 1 1 1.4 1.4l-2.1 2.1a2 2 0 1 0 2.8 2.8l2.1-2.1a1 1 0 1 1 1.4 1.4l-2.1 2.1a4 4 0 0 1-2.8 1.2zm7.8-5.2a1 1 0 0 1-.7-1.7l2.1-2.1a2 2 0 1 0-2.8-2.8l-2.1 2.1a1 1 0 1 1-1.4-1.4l2.1-2.1a4 4 0 0 1 5.6 5.6l-2.1 2.1a1 1 0 0 1-.7.3z"/></svg></span><em style="font-style:normal" data-sxd-kopya-y>Linki kopyala</em></button>
        <button type="button" role="menuitem" data-sxd-diger hidden style="grid-column:1 / -1; flex-direction:row; justify-content:center; gap:10px; padding:12px; margin-top:2px; border-top:1px solid #EEF2F8; border-radius:0 0 12px 12px;"><span style="background:linear-gradient(135deg,#6366F1,#EC4899); width:34px; height:34px;"><svg viewBox="0 0 24 24" style="width:18px;height:18px"><circle cx="5" cy="12" r="2.2"/><circle cx="12" cy="12" r="2.2"/><circle cx="19" cy="12" r="2.2"/></svg></span>Telefonun diğer uygulamaları</button>
        </div>
            </div>
        </div>
        </div>
        <div class="sxd-sag">
            <div class="sxd-acik-k" data-sxd-acik>
                <p class="sxd-acik"><?php echo wp_kses($sxd_acik, array('strong' => array(), 'b' => array(), 'em' => array())); ?></p>
                <?php if ($sxd_tasi): ?><div class="sxd-not" data-sxd-not hidden><b class="sxd-not-b">📝 Gönderenin açıklaması</b></div><?php endif; ?>
            </div>
            <button type="button" class="sxd-devam" data-sxd-devam hidden>Devamını oku <span aria-hidden="true">▾</span></button>
            <div class="sxd-et">
                <?php if (!empty($sxd_cats)): ?><a href="<?php echo esc_url(get_category_link($sxd_cats[0]->term_id)); ?>">📂 <?php echo esc_html($sxd_cats[0]->name); ?></a><?php else: ?><span>📂 Dosya</span><?php endif; ?>
                <span>📅 <?php echo esc_html(get_the_date('j F Y')); ?></span>
                <span>👤 <?php echo esc_html($sxd_sender !== '' ? $sxd_sender : 'Soruindir'); ?></span>
            </div>
            <dl class="sxd-say">
            <div><dd data-sxd-count="indirme"><?php echo number_format_i18n($sxd_down); ?></dd><dt>indirme</dt></div>
            <div><dd data-sxd-count="tesekkur"><?php echo number_format_i18n($sxd_thanks); ?></dd><dt>teşekkür</dt></div>
            <div><dd><?php echo esc_html($sxd_badge); ?></dd><dt><?php echo esc_html($sxd_type !== '' ? $sxd_type : 'biçim'); ?></dt></div>
            <div><dd><?php echo esc_html($sxd_size !== '' ? $sxd_size : '—'); ?></dd><dt>boyut</dt></div>
            </dl>
            <div class="sxd-ad">
            <small>Reklam</small>
            <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-9051149436664884" crossorigin="anonymous"></script>
            <!-- Soruindir görüntülü esnek -->
            <ins class="adsbygoogle" style="display:block" data-ad-client="ca-pub-9051149436664884" data-ad-slot="4994562959" data-ad-format="auto" data-full-width-responsive="true"></ins>
            <script>(adsbygoogle = window.adsbygoogle || []).push({});</script>
            </div>
            <?php if ($sxd_okul): ?>
            <form class="sxd-okul" method="post" action="<?php echo esc_url($sxd_ajax); ?>" data-sxd-okul>
                <input type="hidden" name="action" value="osc_okul_indir"><input type="hidden" name="pid" value="<?php echo $sxd_pid; ?>">
                <label for="sxd-okul-<?php echo $sxd_pid; ?>">🏫 Okul adını yaz, dosyaya işlensin</label>
                <p class="sxd-okul-n">Okulunun adı dosyaya yazılmış iner, düzeltmeden yazdırırsın.</p>
                <input type="text" id="sxd-okul-<?php echo $sxd_pid; ?>" name="okul" maxlength="80" placeholder="Örn. Atatürk Ortaokulu" autocomplete="off" data-sxd-okul-ad>
                <small>İsteğe bağlı. Boş bırakırsan dosya olduğu gibi iner.</small>
            </form>
            <?php endif; ?>
            <div class="sxd-ir">
            <?php if ($sxd_url): ?>
            <a class="sxd-dl" href="<?php echo esc_url($sxd_url); ?>" data-sxd-download rel="nofollow">
            <span><strong>Dosyayı indir</strong><small>Ücretsiz · üyelik gerekmez</small></span>
            <i aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v11M7 10l5 5 5-5"/><path d="M5 20h14"/></svg></i>
            </a>
            <?php else: ?>
            <p class="sxd-missing">Bu dosya şu an indirilemiyor. Kısa süre içinde yeniden eklenecek.</p>
            <?php endif; ?>
            <button type="button" class="sxd-thx" data-sxd-thanks aria-pressed="false"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21l7.8-7.5 1-1.1a5.5 5.5 0 0 0 0-7.8z"/></svg><span data-sxd-thx-label>Teşekkür Et</span><em class="sxd-n" data-sxd-count="tesekkur"><?php echo number_format_i18n($sxd_thanks); ?></em></button>
            </div>
            <div class="sxd-ad sxd-ad2">
            <small>Reklam</small>
                        <!-- Soruindir görüntülü esnek -->
            <ins class="adsbygoogle" style="display:block" data-ad-client="ca-pub-9051149436664884" data-ad-slot="4994562959" data-ad-format="auto" data-full-width-responsive="true"></ins>
            <script>(adsbygoogle = window.adsbygoogle || []).push({});</script>
            </div>
        </div>
    </div>
</section>



<div class="sxd-sh" aria-label="Yardım">
    <div class="sxd-ms"><span class="sxd-av" aria-hidden="true">S</span><div class="sxd-bb">Dosyan indi mi? 🙂 <?php echo $sxd_cevap ? 'İçinde <b>cevap anahtarı</b> da var. ' : ''; ?>İşine yaradıysa bir teşekkür bırak, bir arkadaşına da gönder.</div></div>
    <?php if ($sxd_sc): ?>
    <div class="sxd-ms ben"><div class="sxd-bb">Bu konuda takıldığım bir soru var.</div></div>
    <div class="sxd-ms"><span class="sxd-av" aria-hidden="true">S</span><div class="sxd-bb">Hemen sor! Soru-Cevap’ta öğretmenler ve öğrenciler adım adım cevaplıyor<?php echo $sxd_ders ? ' (' . esc_html($sxd_ders) . ' soruları burada)' : ''; ?>. Senin de paylaşacak bir dosyan varsa çok seviniriz.
        <?php if ($sxd_q): ?><span class="sxd-ql"><?php foreach ($sxd_q as $sxd_p) { $sxd_c = (int) get_post_meta($sxd_p->ID, '_sc_cevap', true); echo '<a href="' . esc_url(OSC_Forum::url($sxd_p->ID)) . '"><span>' . esc_html($sxd_p->post_title) . '</span><em>' . ($sxd_c ? $sxd_c . ' cevap' : 'cevap bekliyor') . '</em></a>'; } ?></span><?php endif; ?>
    </div></div>
    <?php endif; ?>
    <div class="sxd-hz">
        <button type="button" data-sxd-git="thx">♡ Teşekkür et</button>
        <?php if ($sxd_sc): ?><a href="<?php echo esc_url($sxd_sor); ?>">✍️ Soru sor</a><?php endif; ?>
        <?php if ($sxd_forum): ?><a href="<?php echo esc_url($sxd_forum); ?>">💬 Forum</a><?php endif; ?>
        <button type="button" data-sxd-git="pay">📤 Paylaş</button>
        <a class="g" href="https://soruindir.net/icerik-gonder/">📁 Ben de dosya göndereyim</a>
    </div>
</div>

<?php if ($sxd_kagit): ?><div class="sxd-bk" data-sxd-bk role="dialog" aria-modal="true" aria-label="Belge önizlemesi"><div class="sxd-bk-ic sxd-bk-res"><button type="button" class="sxd-bk-x" data-sxd-bk-x aria-label="Kapat">×</button><div data-sxd-bk-res><?php if ($sxd_resim): ?><img src="<?php echo esc_url($sxd_resim); ?>" alt="" loading="lazy"><?php endif; ?></div><div class="sxd-bk-alt"><span>Belgenin ilk sayfası · devamı dosyada</span><?php if ($sxd_url): ?><a href="<?php echo esc_url($sxd_url); ?>" data-sxd-download2 rel="nofollow">⬇ Dosyayı indir</a><?php endif; ?></div></div></div><?php endif; ?>
<?php if ($sxd_cizer) { echo OSC_Onizleme::betik(); ?><script>(function(){var r=document.querySelector('[data-sxd-res]');if(!r||!window.OSCON)return;var koy=function(u){var c=r.querySelector('.sxd-ciz'),i=r.querySelector('img');if(i)i.src=u;else if(c)c.outerHTML='<img src="'+u+'" alt="">';var b=document.querySelector('[data-sxd-bk-res]');if(b)b.innerHTML='<img src="'+u+'" alt="">';};OSCON.olustur(<?php echo (int) $sxd_pid; ?>,'<?php echo !empty($sxd_on['docx']) ? 'docx' : 'pdf'; ?>',koy).then(koy).catch(function(e){var c=r.querySelector('.sxd-ciz');if(c)c.textContent='Önizleme oluşturulamadı: '+e.message;console.warn(e);});})();</script><?php } ?>
</div>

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
    function markDone() { thx.classList.add('is-done'); thx.setAttribute('aria-pressed', 'true'); label.innerHTML = 'Teşekkürler'; }
    if (done) markDone();
    thx.addEventListener('click', function () {
        if (thx.classList.contains('is-done')) return;
        post('tesekkur'); bump('tesekkur'); markDone();
        try { localStorage.setItem(key, '1'); } catch (e) {}
    });
    box._sxdDownload = function () { post('indirme'); post('osc_track_download'); bump('indirme'); };
    var dl = box.querySelector('[data-sxd-download]');
    if (dl) dl.addEventListener('click', box._sxdDownload);
    // okul adı yazıldıysa indirme, adı işlenmiş dosyayla yapılır
    var of = box.querySelector('[data-sxd-okul]'), oa = of && of.querySelector('[data-sxd-okul-ad]');
    if (of && oa) {
        try { oa.value = localStorage.getItem('sxd_okul') || ''; } catch (e) {}
        var ok = function () { return oa.value.replace(/\s+/g, ' ').trim(); };
        var gonder = function () { try { localStorage.setItem('sxd_okul', ok()); } catch (e) {} of.submit(); };
        box.addEventListener('click', function (e) { var a = e.target.closest && e.target.closest('[data-sxd-download]'); if (a && ok().length >= 2) { e.preventDefault(); gonder(); } }, true);
        var d2b = document.querySelector('[data-sxd-download2]'); if (d2b) d2b.addEventListener('click', function (e) { if (ok().length >= 2) { e.preventDefault(); gonder(); } }, true);
        of.addEventListener('submit', function (e) { if (ok().length < 2) { e.preventDefault(); return; } try { localStorage.setItem('sxd_okul', ok()); } catch (er) {} if (box._sxdDownload) box._sxdDownload(); });
        oa.addEventListener('input', function () { if (!ok()) try { localStorage.removeItem('sxd_okul'); } catch (e) {} });
    }
    var d2 = document.querySelector('[data-sxd-download2]'); if (d2) d2.addEventListener('click', box._sxdDownload);
    var bk = document.querySelector('[data-sxd-bk]'), on = box.querySelector('[data-sxd-on]');
    if (bk && on) {
        on.addEventListener('click', function () { bk.classList.add('acik'); });
        bk.addEventListener('click', function (e) { if (e.target === bk || e.target.hasAttribute('data-sxd-bk-x')) bk.classList.remove('acik'); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') bk.classList.remove('acik'); });
    }
    document.querySelectorAll('[data-sxd-git]').forEach(function (b) { b.addEventListener('click', function (e) {
        if (b.dataset.sxdGit === 'thx') { thx.scrollIntoView({ behavior: 'smooth', block: 'center' }); thx.click(); }
        else { e.stopPropagation(); var p = document.querySelector('[data-sxd-pay]'); if (p) { p.scrollIntoView({ behavior: 'smooth', block: 'center' }); p.classList.add('acik'); } }
    }); });
    // gönderenin açıklamasını kutuya taşı, uzunsa "Devamını oku"
    var ak = box.querySelector('[data-sxd-acik]'), dv = box.querySelector('[data-sxd-devam]'), not = box.querySelector('[data-sxd-not]');
    if (not) {
        var dis = box.closest('.sxd-dis'), gv = dis && dis.closest('.sxs-body'), pr = gv && gv.querySelector(':scope > .sxs-prose');
        if (pr && pr.textContent.trim()) { while (pr.firstChild) not.appendChild(pr.firstChild); not.hidden = false; pr.remove(); }
        else if (dis) dis.classList.remove('sxd-tasi');
    }
    if (ak && dv) {
        var olc = function () { var u = ak.scrollHeight > ak.clientHeight + 8; ak.classList.toggle('uzun', u); if (!ak.classList.contains('acik')) dv.hidden = !u; };
        olc(); window.addEventListener('load', olc);
        dv.addEventListener('click', function () { var a = ak.classList.toggle('acik'); dv.firstChild.nodeValue = a ? 'Daha az göster ' : 'Devamını oku '; dv.lastChild.textContent = a ? '▴' : '▾'; if (!a) { olc(); ak.scrollIntoView({ block: 'nearest' }); } });
    }
    var yn = document.querySelector('[data-sxd-yeni]');
    if (yn) { try { if (localStorage.getItem('sxd_forum_gordu') === '1') yn.remove(); } catch (e) {}
        var fb = document.querySelector('.sxd-forum'); if (fb) fb.addEventListener('click', function () { try { localStorage.setItem('sxd_forum_gordu', '1'); } catch (e) {} }); }
    var pay = document.querySelector('[data-sxd-pay]');
    if (pay) {
        var ac = pay.querySelector('[data-sxd-pay-ac]');
        ac.addEventListener('click', function (e) { e.stopPropagation(); var a = pay.classList.toggle('acik'); ac.setAttribute('aria-expanded', a ? 'true' : 'false'); });
        document.addEventListener('click', function (e) { if (!pay.contains(e.target)) { pay.classList.remove('acik'); ac.setAttribute('aria-expanded', 'false'); } });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') pay.classList.remove('acik'); });
        var dg = pay.querySelector('[data-sxd-diger]');
        if (dg && navigator.share) { dg.hidden = false; dg.addEventListener('click', function () { pay.classList.remove('acik'); navigator.share({ title: document.title, url: kp ? kp.getAttribute('data-url') : location.href }).catch(function () {}); }); }
        var kp = pay.querySelector('[data-sxd-kopya]');
        if (kp) kp.addEventListener('click', function () {
            var u = kp.getAttribute('data-url'), y = kp.querySelector('[data-sxd-kopya-y]');
            function ok() { y.textContent = 'Kopyalandı!'; setTimeout(function () { y.textContent = 'Linki kopyala'; }, 1800); }
            if (navigator.clipboard) navigator.clipboard.writeText(u).then(ok, function () {}); else { var t = document.createElement('textarea'); t.value = u; document.body.appendChild(t); t.select(); try { document.execCommand('copy'); ok(); } catch (e) {} t.remove(); }
        });
    }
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
