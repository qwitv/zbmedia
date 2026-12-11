<?php
/**
 * ZBMedia 独立分享播放页（独立入口）
 *
 * 访客打开分享页时，服务端才为「当前访客」实时签发绑定 IP/UA 的播放地址，
 * 因此分享出去的永远是 share.php 链接，而不是可直接盗链的真实流地址。
 */
define('ZBMEDIA_ENTRY', true);
require_once dirname(__FILE__) . '/core.php';

@ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED & ~E_STRICT);

$c = zbmedia_runtime_config();
if (empty($c['share_enable'])) {
    zbmedia_deny($c, 'sharedisabled', '分享播放页已关闭');
}

/* 站点根地址（兼容子目录安装） */
function zbmedia_share_root()
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
    $script = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/';
    $path = preg_replace('#/zb_users/plugin/zbmedia/.*$#', '/', $script);
    if ($path === '' || $path[0] !== '/') {
        $path = '/';
    }
    return $scheme . '://' . $host . $path;
}

$root = zbmedia_share_root();
$streamBase = zbmedia_plugin_base($c, $root);
$embed = (isset($_GET['embed']) && (int) $_GET['embed'] === 1) ? 1 : 0;

/* Referer：允许直接打开（空 Referer），但命中黑名单一律拒绝 */
$ref = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '';
if ($ref !== '') {
    $refHost = zbmedia_host_of($ref);
    foreach (zbmedia_rule_list($c['denied_domains']) as $rule) {
        if ($refHost !== '' && zbmedia_domain_match($refHost, $rule)) {
            zbmedia_log($c, 'DENY:share-referer', '-', $refHost);
            zbmedia_deny($c, 'referer', '来源站点已被禁止访问该资源');
        }
    }
}

/* 解析媒体：支持 ?m=1 或 ?ids=1,2,3 播放列表 */
$ids = array();
if (isset($_GET['ids']) && $_GET['ids'] !== '') {
    foreach (explode(',', $_GET['ids']) as $v) {
        $v = trim($v);
        if (preg_match('/^\d+$/', $v)) {
            $ids[] = $v;
        }
    }
} elseif (isset($_GET['m']) && preg_match('/^\d+$/', $_GET['m'])) {
    $ids[] = $_GET['m'];
}
if (count($ids) === 0) {
    zbmedia_deny($c, 'noinput', '缺少媒体参数');
}
$ids = array_slice(array_unique($ids), 0, 30);

$items = array();
foreach ($ids as $id) {
    $it = zbmedia_get_media($id);
    if ($it && (int) $it['status'] === 1) {
        $items[] = $it;
    }
}
if (count($items) === 0) {
    zbmedia_log($c, 'DENY:share-notfound', implode(',', $ids), '分享媒体不存在');
    zbmedia_deny($c, 'notfound', '媒体不存在或已下架');
}

/* 会员限制资源不通过分享页对外播放，避免绕过站内权限 */
if ((int) $c['auth_level'] > 0) {
    zbmedia_log($c, 'DENY:share-auth', implode(',', $ids), '会员资源禁止分享页播放');
    zbmedia_deny($c, 'auth', '该资源为会员专属，请从站内文章页登录后观看');
}

$tracks = array();
foreach ($items as $it) {
    $src = $it['source'] === 'local' ? $it['file'] : $it['url'];
    $tracks[] = array(
        'id' => (string) $it['id'],
        'title' => $it['title'],
        'url' => zbmedia_stream_url($it['id'], $c, array('auth' => 0), $streamBase),
        'cover' => $it['cover'],
        'type' => $it['mime'] !== '' ? $it['mime'] : zbmedia_mime($src, $it['type']),
        'hls' => zbmedia_is_hls($src) ? 1 : 0,
    );
}
$first = $items[0];
$attrs = array('theme' => $c['player_theme']);
$player = zbmedia_render_player($first, $attrs, $tracks, $c, $streamBase);
$site = $c['site_name'] !== '' ? $c['site_name'] : '影音分享';
$pageTitle = count($items) > 1 ? $first['title'] . ' 等 ' . count($items) . ' 个媒体' : $first['title'];

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer-when-downgrade');
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
<meta name="robots" content="noindex,nofollow" />
<title><?php echo zbmedia_h($pageTitle); ?> - <?php echo zbmedia_h($site); ?></title>
<link rel="stylesheet" type="text/css" href="./css/player.css?v=<?php echo ZBMEDIA_VERSION; ?>" />
<style>
html,body{margin:0;padding:0;background:#0e1017;color:#e8ecf6;font:15px/1.7 -apple-system,BlinkMacSystemFont,"Segoe UI","Microsoft YaHei",sans-serif}
.zbm-share{max-width:960px;margin:0 auto;padding:28px 18px 48px}
.zbm-share-head{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:18px;flex-wrap:wrap}
.zbm-share-head h1{font-size:19px;margin:0;font-weight:600}
.zbm-share-head .zbm-site{color:#8b93a8;font-size:13px}
.zbm-share-tools{display:flex;gap:8px}
.zbm-share-tools button{background:#232a3d;border:1px solid #333c55;color:#dbe3f5;border-radius:8px;padding:7px 14px;cursor:pointer;font-size:13px}
.zbm-share-tools button:hover{background:#2c3550}
.zbm-share-tip{color:#767f96;font-size:12px;margin-top:16px;text-align:center}
body.zbm-embed .zbm-share{padding:0;max-width:none}
body.zbm-embed .zbm-share-head,body.zbm-embed .zbm-share-tip{display:none}
</style>
</head>
<body class="<?php echo $embed ? 'zbm-embed' : ''; ?>">
<div class="zbm-share">
  <div class="zbm-share-head">
    <div>
      <h1><?php echo zbmedia_h($pageTitle); ?></h1>
      <div class="zbm-site"><?php echo zbmedia_h($site); ?> &middot; 受防盗链保护的播放页</div>
    </div>
    <div class="zbm-share-tools">
      <button type="button" id="zbmCopyLink">复制分享链接</button>
      <?php if (!$embed) { ?><button type="button" id="zbmCopyEmbed">复制嵌入代码</button><?php } ?>
    </div>
  </div>
  <?php echo $player; ?>
  <div class="zbm-share-tip">播放链接由服务端实时签发，绑定当前网络环境且有时效，转发后可能失效；请勿盗链。</div>
</div>
<script type="text/javascript" src="./script/player.js?v=<?php echo ZBMEDIA_VERSION; ?>" data-zbm-player="1" defer></script>
<script type="text/javascript">
(function () {
  function zbmedia_copy(text, btn) {
    let done = function () { let o = btn.textContent; btn.textContent = '已复制'; setTimeout(function () { btn.textContent = o; }, 1500); };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, function () { zbmedia_fallback(text, done); });
    } else { zbmedia_fallback(text, done); }
  }
  function zbmedia_fallback(text, done) {
    let i = document.createElement('textarea'); i.value = text; document.body.appendChild(i); i.select();
    try { document.execCommand('copy'); done(); } catch (e) {}
    document.body.removeChild(i);
  }
  let a = document.getElementById('zbmCopyLink');
  if (a) { a.onclick = function () { zbmedia_copy(window.location.href, a); }; }
  let b = document.getElementById('zbmCopyEmbed');
  if (b) { b.onclick = function () {
    let u = window.location.href + (window.location.search.indexOf('embed=1') === -1 ? (window.location.search ? '&' : '?') + 'embed=1' : '');
    zbmedia_copy('<iframe src="' + u + '" width="100%" height="520" frameborder="0" allowfullscreen scrolling="no"></iframe>', b);
  }; }
})();
</script>
</body>
</html>
