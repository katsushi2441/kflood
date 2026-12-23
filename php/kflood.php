<?php
// Kurage 洪水・内水ハザードマップ (kflood) — kurage.exbridge.jp 上の公開入口。
// 自宅サーバー :18386 への透過プロキシ。UIは相対パス(api/...)なので
// /kflood.php/ (末尾スラッシュ) を起点に PATH_INFO で中継する。
// バックエンドURLは同ディレクトリの kflood_config.php で定義する(リポジトリには含めない)
//   <?php define('KFLOOD_BACKEND', 'http://あなたのサーバー:18386');
$__cfg = __DIR__ . '/kflood_config.php';
if (is_file($__cfg)) { require_once $__cfg; }
$BACKEND = defined('KFLOOD_BACKEND') ? KFLOOD_BACKEND : 'http://127.0.0.1:18386';

// /kflood.php → /kflood.php/ へ(相対URL解決のため)
if (!isset($_SERVER['PATH_INFO']) || $_SERVER['PATH_INFO'] === '') {
    if (substr($_SERVER['REQUEST_URI'], -1) !== '/' && strpos($_SERVER['REQUEST_URI'], '?') === false) {
        header('Location: /kflood.php/', true, 302); exit;
    }
}
$path = isset($_SERVER['PATH_INFO']) ? $_SERVER['PATH_INFO'] : '/';
$qs = isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '';

// 電子書籍『ハザードマップと防災AIチャットボットを作って分かったこと』の案内（2026-12-19）。
// kurage.exbridge.jp で動いているときだけ出す。お客さまが自社のドメインに置いた版・proto などでは空を返す。
function kbook_box_html($where) {
    $host = strtolower((string)preg_replace('/:\d+$/', '', isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : ''));
    if ($host !== 'kurage.exbridge.jp') return '';
    $where = preg_replace('/[^a-z0-9]/', '', strtolower((string)$where));
    if ($where === '') $where = 'top';
    $u = 'https://www.exdirect.net/mind/hazardmap-bousai-ai#ref=kflood-' . $where . '-book';
    return '<!-- kbook-box --><a href="' . htmlspecialchars($u, ENT_QUOTES, 'UTF-8') . '" class="kbook-box noprint" style="display:flex;gap:14px;align-items:center;max-width:1000px;margin:16px auto;padding:14px 16px;box-sizing:border-box;text-decoration:none;color:#1f2d38;border:2px solid #ecd9a6;border-radius:12px;background:#fffaf0;text-align:left">'
        . '<img src="https://www.exdirect.net/mind/pub/hazardmap-bousai-ai/cover.jpg" alt="電子書籍『ハザードマップと防災AIチャットボットを作って分かったこと』の表紙" width="72" height="115" loading="lazy" style="width:72px;height:auto;flex:none;border-radius:4px;box-shadow:0 2px 8px rgba(0,0,0,.15)">'
        . '<span style="display:block;min-width:0"><span style="display:block;font-size:12px;font-weight:700;color:#7a5a00">防災データの調査と提言の本</span>'
        . '<span style="display:block;font-size:17px;font-weight:800;line-height:1.45;color:#1f2d38;margin:2px 0 4px">ハザードマップと防災AIチャットボットを作って分かったこと</span>'
        . '<span style="display:block;font-size:13.5px;line-height:1.7;color:#33414d">国と自治体のオープンデータを API で集めてこのハザードマップや防災AIチャットのシステムを作り、市区町村の資料と突き合わせた記録です。国のデータが自治体の更新から遅れていることや、住所で引けない PDF のハザードマップなど、作って分かったことと、国と自治体への提言をまとめました。</span>'
        . '<span style="display:inline-block;margin-top:6px;font-size:13.5px;font-weight:700;color:#0b5d8f">本の中身を見る ▸</span></span></a><!-- /kbook-box -->' . '<p class="noprint" style="max-width:1000px;margin:-8px auto 16px;padding:0 4px;box-sizing:border-box;font-size:13px;line-height:1.7;color:#33414d;text-align:left">この本のもとになった調べの一部は、ブログ <a href="https://exbridge.jp/vibeblog/2026-12-19-hazardmap-bousai-ai-chatbot-tsukutte-wakatta.html#ref=kurage-kflood-exbridge-blog">ハザードマップと防災AIチャットボットを作って分かったこと（exbridge.jp）</a> にも書いています。</p>';
}

// 停電への備えの案内（2026-12-21）。X-Direct（www.exdirect.net）の停電対策の記事・電菱/未来舎の電源機器と、
// 電子書籍『サブバッテリーの組み方』へ。ref は kurage-kflood-<行き先>。kurage.exbridge.jp で動いているときだけ出す。
function kteiden_box_html() {
    $host = strtolower((string)preg_replace('/:\d+$/', '', isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : ''));
    if ($host !== 'kurage.exbridge.jp') return '';
    $r = 'kurage-kflood-';
    $btn = 'display:inline-block;margin:6px 8px 0 0;padding:7px 14px;border-radius:999px;background:#fff;border:1px solid #e0b84a;color:#7a4a00;font-weight:700;font-size:13.5px;line-height:1.4;text-decoration:none';
    return '<!-- kteiden-box --><aside class="kteiden-box noprint" aria-label="停電への備え" style="max-width:1000px;margin:16px auto;padding:14px 16px;box-sizing:border-box;border:2px solid #f0b429;border-radius:12px;background:#fff8e1;color:#1f2d38;text-align:left;overflow-wrap:anywhere">'
        . '<span style="display:block;font-size:12px;font-weight:700;color:#7a5a00">停電への備え</span>'
        . '<span style="display:block;font-size:17px;font-weight:800;line-height:1.45;margin:2px 0 4px">停電のときに、バッテリーから家電の電気を取る</span>'
        . '<span style="display:block;font-size:13.5px;line-height:1.7;color:#33414d">大雨や浸水のあとは、家が浸からなくても停電が続くことがあります。バッテリーと正弦波インバーターがあれば、スマートフォンの充電や照明に使えます。このサイトを運営するエクスブリッジの通販 X-Direct（エックスダイレクト）で、電菱・未来舎のインバーターや充電器を扱っています。</span>'
        . '<span style="display:block">'
        . '<a href="https://www.exdirect.net/guide/teiden-sonae-inverter-ups#ref=' . $r . 'exdirect-guide" style="' . $btn . '">停電への備え方を読む →</a>'
        . '<a href="https://www.exdirect.net/product-group/904#ref=' . $r . 'exdirect-denryo" style="' . $btn . '">電菱の電源機器 →</a>'
        . '<a href="https://www.exdirect.net/product-group/905#ref=' . $r . 'exdirect-miraisha" style="' . $btn . '">未来舎の電源機器 →</a></span>'
        . '<a href="https://www.exdirect.net/mind/sub-battery#ref=' . $r . 'exdirect-subbattery" style="display:flex;gap:12px;align-items:center;margin-top:12px;padding-top:10px;border-top:1px dashed #e0b84a;text-decoration:none;color:#1f2d38">'
        . '<img src="https://www.exdirect.net/mind/pub/sub-battery/cover.jpg" alt="電子書籍『サブバッテリーの組み方』の表紙" width="48" height="77" loading="lazy" style="width:48px;height:auto;flex:none;border-radius:3px;box-shadow:0 2px 6px rgba(0,0,0,.15)">'
        . '<span style="display:block;min-width:0;font-size:13.5px;line-height:1.6"><b style="font-size:14.5px">電子書籍『サブバッテリーの組み方』</b><br>使う電気の量からバッテリーの容量を計算し、走行充電器・インバーターをつなぐまでを配線図つきでまとめました。<span style="font-weight:700;color:#0b5d8f">本の中身を見る ▸</span></span></a>'
        . '</aside><!-- /kteiden-box -->';
}



$ch = curl_init($BACKEND . $path . $qs);
$headers = array('X-Forwarded-Proto: https', 'X-Forwarded-Host: kurage.exbridge.jp');
if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) { $headers[] = 'X-Forwarded-For: ' . $_SERVER['HTTP_X_FORWARDED_FOR']; }
elseif (!empty($_SERVER['REMOTE_ADDR'])) { $headers[] = 'X-Forwarded-For: ' . $_SERVER['REMOTE_ADDR']; }
// CSV一括判定(multipart)は Content-Type の boundary が要る。中継しないと FastAPI が file を受け取れない
if (!empty($_SERVER['CONTENT_TYPE']) && empty($_FILES)) { $headers[] = 'Content-Type: ' . $_SERVER['CONTENT_TYPE']; }
curl_setopt_array($ch, array(
    CURLOPT_CUSTOMREQUEST => $_SERVER['REQUEST_METHOD'],
    CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
    CURLOPT_HTTPHEADER => $headers, CURLOPT_ENCODING => '',
    CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => false,
));
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    if (!empty($_FILES)) {
        // multipart は php://input で読めない（PHP が $_FILES に展開してしまう）。CURLFile で組み直して送る
        $fields = $_POST;
        foreach ($_FILES as $k => $f) {
            if (isset($f['tmp_name']) && is_uploaded_file($f['tmp_name'])) {
                $fields[$k] = new CURLFile($f['tmp_name'], $f['type'] ? $f['type'] : 'application/octet-stream', $f['name']);
            }
        }
        curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
    } else {
        curl_setopt($ch, CURLOPT_POSTFIELDS, file_get_contents('php://input'));
    }
}
$res = curl_exec($ch);
if ($res === false) { http_response_code(502); header('Content-Type: text/plain; charset=utf-8');
    echo '洪水・内水判定のバックエンドに接続できません'; exit; }
$status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
$hsize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
curl_close($ch);
http_response_code($status);
foreach (explode("\r\n", substr($res, 0, $hsize)) as $h) {
    if (stripos($h, 'Content-Type:') === 0 || stripos($h, 'Cache-Control:') === 0 || stripos($h, 'Content-Disposition:') === 0) { header($h); }
}
// 計測タグ(kurage系はsimpletrack)をHTMLにだけ差し込む
$body = substr($res, $hsize);
if (stripos((string)$status . implode('', headers_list()), 'text/html') !== false || strpos($body, '<!doctype html') === 0) {
    // 当社の計測タグ（simpletrack・GA）は kurage.exbridge.jp で動いているときだけ出す。
    // お客さまが自社のサーバーに置いたときは、当社へ計測が飛ばないようにする（2026-12-23）
    $__host = strtolower(preg_replace('/:\d+$/', '', isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : ''));
    $tag = '';
    if ($__host === 'kurage.exbridge.jp') {
        $tag = '<script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script>';
        $tag .= '<script async src="https://www.googletagmanager.com/gtag/js?id=G-BP0650KDFR"></script>'
              . "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','G-BP0650KDFR');</script>";
    }
    // 再販パートナー募集の枠（中身は kurage_web/partner-bar.js。kurage.exbridge.jp 以外では何も出さない）
    $tag .= '<script src="https://kurage.exbridge.jp/partner-bar.js" defer></script>';
    $body = str_replace('</head>', $tag . '</head>', $body);
    // 電子書籍の案内（kurage.exbridge.jp だけ）。住所の判定結果（#out）の直下に、ほかの画面は本文の最後に。地図の画面には出さない
    $__seg = strtok(trim($path, '/'), '/');
    if ($__seg !== 'map' && ($__book = kbook_box_html($__seg === false ? 'top' : $__seg)) !== '') {
        $__book .= kteiden_box_html();
        $__p = strpos($body, '<div id="out"></div>');
        if ($__p !== false) { $__p += strlen('<div id="out"></div>'); } else { $__p = strripos($body, '</main>'); }
        if ($__p !== false) { $body = substr_replace($body, $__book, $__p, 0); }
    }
    // 「エクスブリッジについて」の欄（正本 kurage_web/exbridge-about.html の写し・文言は正本で直す）。
    // 当社の公開先（kurage.exbridge.jp・proto.exbridge.jp・exbridge.jp）で動いているときだけ、既存フッターの直前に出す。
    // お客さまが自社のドメインに置いたときは出さない。
    $__host = strtolower(preg_replace('/:\d+$/', '', isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : ''));
    if (in_array($__host, array('kurage.exbridge.jp', 'proto.exbridge.jp', 'exbridge.jp'), true) && ($__fp = strpos($body, '<footer')) !== false) {
        $__about = <<<'EXB_ABOUT'
<!-- xd-banner -->
<aside aria-label="X-Direct のご案内" style="max-width:1080px;margin:28px auto 0;padding:0 16px;box-sizing:border-box;text-align:left"><div style="display:flex;align-items:center;gap:14px;padding:14px 16px;border:2px solid #f0b429;border-radius:14px;background:#fff8e1;color:#1f2d38;box-sizing:border-box"><a href="https://www.exdirect.net/#ref=xd-bn-kflood" style="flex:none;line-height:0"><img src="https://exbridge.jp/images/kurage-mascot-cutout-300.webp" alt="Kurage" width="265" height="300" loading="lazy" style="width:64px;height:auto;display:block"></a><div style="flex:1;min-width:0"><p style="margin:0;font-size:16px;line-height:1.5;font-weight:700;color:#1f2d38">停電・浸水への備えに、発電機・水中ポンプ・投光器</p><p style="margin:2px 0 0;font-size:13px;line-height:1.6;color:#33414d">工具・計測機器の通販 <a href="https://www.exdirect.net/#ref=xd-bn-kflood" style="color:#0b5cad;font-weight:700">X-Direct（エックスダイレクト）</a>。このサイトを運営するエクスブリッジの通販です。</p><div><a href="https://www.exdirect.net/product-list/274#ref=xd-bn-kflood" style="display:inline-block;margin:6px 8px 0 0;padding:7px 14px;border-radius:999px;background:#d9480f;color:#fff;font-weight:700;font-size:14px;line-height:1.4;text-decoration:none">発電機 →</a><a href="https://www.exdirect.net/product-list/308#ref=xd-bn-kflood" style="display:inline-block;margin:6px 8px 0 0;padding:7px 14px;border-radius:999px;background:#d9480f;color:#fff;font-weight:700;font-size:14px;line-height:1.4;text-decoration:none">水中ポンプ →</a><a href="https://www.exdirect.net/product-list/292#ref=xd-bn-kflood" style="display:inline-block;margin:6px 8px 0 0;padding:7px 14px;border-radius:999px;background:#d9480f;color:#fff;font-weight:700;font-size:14px;line-height:1.4;text-decoration:none">投光器・作業灯 →</a></div></div></div></aside>
<!-- /xd-banner -->
<section class="exb-about" style="max-width:1080px;margin:32px auto 0;padding:18px 16px 8px;border-top:1px solid #d6dde3;font-size:13.5px;line-height:1.75;color:#33414d;background:transparent;box-sizing:border-box;text-align:left">
  <h2 style="font-size:15px;line-height:1.5;margin:0 0 6px;color:#1f2d38;font-weight:700">エクスブリッジについて</h2>
  <p style="margin:0 0 8px">このページは、名古屋のシステム開発会社・株式会社エクスブリッジが運営しています。AIを使って中小企業の業務システムを作り、保守契約・月額のシステム利用料・要件定義なしで使える買い切りの業務システムを <a href="https://kappstore.exbridge.jp/#ref=exb-about-kflood">Kurage App Store</a> で販売しています。</p>
  <dl style="display:grid;grid-template-columns:auto 1fr;gap:2px 12px;margin:0 0 8px">
    <dt style="font-weight:700">会社名</dt><dd style="margin:0">株式会社エクスブリッジ（EXBRIDGE, Inc.）</dd>
    <dt style="font-weight:700">所在地</dt><dd style="margin:0">愛知県名古屋市瑞穂区内浜町34-9 305</dd>
    <dt style="font-weight:700">設立</dt><dd style="margin:0">2004年4月</dd>
    <dt style="font-weight:700">資本金</dt><dd style="margin:0">1億250万円</dd>
    <dt style="font-weight:700">代表取締役</dt><dd style="margin:0">小嶋 篤</dd>
    <dt style="font-weight:700">法人番号</dt><dd style="margin:0">4180001056508</dd>
    <dt style="font-weight:700">事業</dt><dd style="margin:0">AIを使った業務システムの開発、Kurage App Store の運営、AI-IT顧問</dd>
  </dl>
  <p style="margin:0"><a href="https://exbridge.jp/profile.html#ref=exb-about-kflood">会社概要</a>　<a href="https://exbridge.jp/vibeblog/2026-11-03-exbridge-yameta-3tsu-hoshu-getsugaku-youken.html#ref=exb-about-kflood">エクスブリッジがやめた3つ</a>　<a href="https://exbridge.jp/ai-it-komon.html#ref=exb-about-kflood">AI-IT顧問</a>　<a href="https://exbridge.jp/contact.php#ref=exb-about-kflood">お問い合わせ</a></p>
</section>
<!-- xd-line -->
<p style="max-width:1080px;margin:0 auto;padding:6px 16px 10px;font-size:13.5px;line-height:1.75;color:#33414d;box-sizing:border-box;text-align:left">エクスブリッジは、工具・計測機器の通販 <a href="https://www.exdirect.net/#ref=xd-line-kflood">X-Direct（エックスダイレクト）</a> も運営しています。</p>
<!-- /xd-line -->
EXB_ABOUT;
        $body = substr_replace($body, $__about . "\n", $__fp, 0);
    }
}
echo $body;
