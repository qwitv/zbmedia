<?php
/**
 * ZBMedia 防盗链媒体流代理（独立入口，不加载完整 Z-BlogPHP 环境）
 *
 * 所有本地 / 远程媒体的真实地址都不会暴露给浏览器，
 * 浏览器只拿到带 HMAC 签名、有时效、可绑定 IP/UA 的 stream.php 地址。
 * 支持 HTTP Range（拖动进度条）、远程源反向代理、限速、防下载与访问日志。
 */
define('ZBMEDIA_ENTRY', true);
require_once dirname(__FILE__) . '/core.php';

@ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED & ~E_STRICT);
if (function_exists('set_time_limit')) {
    @set_time_limit(0);
}
while (ob_get_level() > 0) {
    @ob_end_clean();
}

$c = zbmedia_runtime_config();
$q = $_GET;
$m = isset($q['m']) ? (string) $q['m'] : '-';

/* ---------------- 1. 鉴权 ---------------- */
$r = zbmedia_verify_token($q, $c);
if (!$r[0]) {
    zbmedia_log($c, 'DENY:' . $r[1], $m, $r[2]);
    zbmedia_deny($c, $r[1], $r[2]);
}

$item = zbmedia_token_to_media($m, $c);
if (!$item || (int) $item['status'] !== 1) {
    zbmedia_log($c, 'DENY:notfound', $m, '媒体不存在或已下架');
    zbmedia_deny($c, 'notfound', '媒体不存在或已下架');
}

$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
if ($method !== 'GET' && $method !== 'HEAD') {
    zbmedia_log($c, 'DENY:method', $m, $method);
    zbmedia_deny($c, 'method', '不支持的请求方式');
}
$download = (isset($q['d']) && (int) $q['d'] === 1 && !empty($c['allow_download'])) ? 1 : 0;

/* HLS 分片：由重写后的 m3u8 携带「主签名 + 分片子签名」请求，
   子签名由服务端签发，外部无法伪造，也不会暴露源站地址。 */
if (isset($_GET['seg']) && $_GET['seg'] !== '') {
    $segRaw = zbmedia_b64url_decode($_GET['seg']);
    $ss = isset($_GET['ss']) ? (string) $_GET['ss'] : '';
    if (!$segRaw || $ss === '' || !zbmedia_hash_equals(zbmedia_hmac($segRaw, $c['secret']), $ss)) {
        zbmedia_log($c, 'DENY:segsign', $m, '分片子签名校验失败');
        zbmedia_deny($c, 'segsign', '分片签名校验失败');
    }
    if (preg_match('#^https?://#i', $segRaw)) {
        if (!zbmedia_url_is_safe($c, $segRaw)) {
            zbmedia_deny($c, 'segunsafe', '分片地址不被允许');
        }
        $origin = zbmedia_token_to_media($m, $c);
        if (!$origin || $origin['source'] !== 'remote' || zbmedia_host_of($origin['url']) !== zbmedia_host_of($segRaw)) {
            zbmedia_log($c, 'DENY:seghost', $m, '分片域名与原媒体不一致');
            zbmedia_deny($c, 'seghost', '分片域名与原媒体不一致');
        }
        $item['source'] = 'remote';
        $item['url'] = $segRaw;
    } else {
        $item['source'] = 'local';
        $item['file'] = basename($segRaw);
    }
    $item['mime'] = zbmedia_mime($segRaw, 'video');
}
$isLocal = ($item['source'] === 'local');

/* ---------------- 通用响应头 ---------------- */
function zbmedia_common_headers($c, $item, $download)
{
    $mime = $item['mime'] !== '' ? $item['mime'] : zbmedia_mime($item['file'] . $item['url'], $item['type']);
    header('Content-Type: ' . $mime);
    header('Accept-Ranges: bytes');
    header('Cache-Control: private, max-age=600');
    header('X-Content-Type-Options: nosniff');
    header('X-Download-Options: noopen');
    header('X-Robots-Tag: noindex, nofollow');
    if (!empty($c['cors'])) {
        header('Access-Control-Allow-Origin: ' . $c['cors']);
        header('Access-Control-Allow-Headers: Range');
        header('Access-Control-Expose-Headers: Content-Range, Accept-Ranges, Content-Length');
    }
    $name = zbmedia_filename($item);
    $ascii = preg_replace('/[^\x20-\x7e]/', '_', $name);
    $disp = $download ? 'attachment' : 'inline';
    header('Content-Disposition: ' . $disp . '; filename="' . str_replace('"', '', $ascii) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
}

function zbmedia_output_local($c, $item, $m, $method, $download)
{
    $path = zbmedia_safe_local_path($item['file']);
    if (!$path || !is_file($path) || !is_readable($path)) {
        zbmedia_log($c, 'DENY:nofile', $m, '本地文件不存在');
        zbmedia_deny($c, 'nofile', '媒体文件不存在');
    }
    // 本地 m3u8：把分片文件名重写为带签名的代理地址
    if (preg_match('/\.m3u8(\?|$)/i', $path)) {
        $body = @file_get_contents($path);
        if ($body === false) { $body = ''; }
        if (strlen($body) > 2 * 1024 * 1024) { $body = substr($body, 0, 2 * 1024 * 1024); }
        $new = zbmedia_rewrite_local_m3u8($body, $_GET, $c['secret']);
        $item['mime'] = 'application/vnd.apple.mpegurl';
        zbmedia_common_headers($c, $item, $download);
        header('Content-Length: ' . strlen($new));
        if ($method !== 'HEAD') { echo $new; }
        zbmedia_log($c, 'M3U8', $m, 'local playlist');
        exit;
    }
    $size = @filesize($path);
    if ($size === false) {
        $size = 0;
    }
    $range = zbmedia_parse_range(isset($_SERVER['HTTP_RANGE']) ? $_SERVER['HTTP_RANGE'] : null, $size);
    if ($range === false) {
        header('HTTP/1.1 416 Requested Range Not Satisfiable');
        header('Content-Range: bytes */' . $size);
        zbmedia_log($c, 'DENY:range', $m, '非法 Range');
        exit;
    }
    list($start, $end, $partial) = $range;
    $length = $end - $start + 1;

    zbmedia_common_headers($c, $item, $download);
    header('Content-Length: ' . $length);
    if ($partial) {
        header('HTTP/1.1 206 Partial Content');
        header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
    }
    if ($method === 'HEAD') {
        zbmedia_log($c, 'HEAD', $m, 'local');
        exit;
    }
    zbmedia_log($c, $partial ? 'PART' : 'OK', $m, 'local ' . $item['file']);
    if (!$partial && !isset($_GET['seg'])) {
        zbmedia_inc_views($m);
    }

    $fp = @fopen($path, 'rb');
    if (!$fp) {
        exit;
    }
    @fseek($fp, $start);
    $remaining = $length;
    $chunk = 65536;
    while ($remaining > 0 && !feof($fp)) {
        $read = min($chunk, $remaining);
        $buf = @fread($fp, $read);
        if ($buf === false || $buf === '') {
            break;
        }
        echo $buf;
        $remaining -= strlen($buf);
        zbmedia_chunk_sleep(strlen($buf), $c['rate_limit']);
        if (function_exists('connection_aborted') && connection_aborted()) {
            break;
        }
        @flush();
    }
    @fclose($fp);
    exit;
}

/** 把远程源响应头转换为本地响应头（在第一次写入 body 前调用） */
function zbmedia_remote_headers($status, $lines, $c, $item, $download, $length)
{
    $code = 200;
    if ($status === 206) {
        $code = 206;
    } elseif ($status >= 300 && $status < 400) {
        $code = 502;
    } elseif ($status >= 400) {
        $code = $status;
    }
    if ($code === 206) {
        header('HTTP/1.1 206 Partial Content');
    } elseif ($code >= 400) {
        header('HTTP/1.1 ' . $code . ' Upstream Error');
    }
    zbmedia_common_headers($c, $item, $download);
    $pass = array('content-length', 'content-range', 'accept-ranges', 'etag', 'last-modified', 'expires');
    foreach ($lines as $line) {
        $p = explode(':', $line, 2);
        if (count($p) !== 2) {
            continue;
        }
        $k = strtolower(trim($p[0]));
        if ($length !== null && $k === 'content-length') {
            continue;
        }
        if (in_array($k, $pass)) {
            header($k . ': ' . trim($p[1]));
        }
    }
    if ($length !== null) {
        header('Content-Length: ' . $length);
    }
    if (function_exists('header_remove')) {
        header_remove('Transfer-Encoding');
    }
}

function zbmedia_output_remote($c, $item, $m, $method, $download)
{
    $url = $item['url'];
    if (!zbmedia_url_is_safe($c, $url)) {
        zbmedia_log($c, 'DENY:unsafeurl', $m, '远程源地址不允许');
        zbmedia_deny($c, 'unsafeurl', '远程源地址不被允许');
    }
    if (empty($c['remote_proxy']) || !empty($item['direct'])) {
        /* 全局关闭代理，或该媒体选择了「取消服务器反向代理」：
           签名/时效/设备校验已通过，随后 302 到源站，不占用本站带宽。
           注意：源站真实地址会暴露给访客，且限速、禁下载只对跳转前生效。 */
        zbmedia_log($c, !empty($item['direct']) ? 'REDIRECT:direct' : 'REDIRECT', $m, $url);
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Location: ' . $url);
        exit;
    }
    if (!function_exists('curl_init')) {
        zbmedia_log($c, 'ERROR:nocurl', $m, '服务器缺少 curl 扩展');
        zbmedia_deny($c, 'nocurl', '服务器未启用 curl，无法代理远程媒体，请在后台开启「远程源直跳」');
    }

    $status = 0;
    $lines = array();
    $headersSent = false;
    $body = '';
    $srcPath = parse_url($url, PHP_URL_PATH);
    $isPlaylist = (bool) preg_match('/\.m3u8(\?|$)/i', $srcPath ? $srcPath : $url);
    if ($isPlaylist) {
        $item['mime'] = 'application/vnd.apple.mpegurl';
    }

    $headerFn = function ($ch, $line) use (&$status, &$lines) {
        $len = strlen($line);
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $mm)) {
            $status = (int) $mm[1];
            $lines = array();
        } else {
            $lines[] = rtrim($line, "\r\n");
        }
        return $len;
    };
    $writeFn = function ($ch, $data) use (&$headersSent, &$status, &$lines, $c, $item, $download, &$body, $isPlaylist) {
        if ($isPlaylist) {
            // m3u8 体积很小，先缓存再重写分片地址
            if (strlen($body) < 2 * 1024 * 1024) {
                $body .= $data;
            }
            return strlen($data);
        }
        if (!$headersSent) {
            zbmedia_remote_headers($status, $lines, $c, $item, $download, null);
            $headersSent = true;
        }
        echo $data;
        zbmedia_chunk_sleep(strlen($data), $c['rate_limit']);
        @flush();
        return strlen($data);
    };

    $reqHeaders = array(
        'User-Agent: Mozilla/5.0 (compatible; ZBMedia/1.0; +' . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost') . ')',
        'Accept: */*',
        'Accept-Encoding: identity',
    );
    if (isset($_SERVER['HTTP_RANGE'])) {
        $reqHeaders[] = 'Range: ' . $_SERVER['HTTP_RANGE'];
    }
    if (isset($_SERVER['HTTP_IF_RANGE'])) {
        $reqHeaders[] = 'If-Range: ' . $_SERVER['HTTP_IF_RANGE'];
    }
    // 向远程源发送其自身域名作为 Referer，兼容对 Referer 有校验的对象存储 / CDN
    $scheme = parse_url($url, PHP_URL_SCHEME);
    $reqHeaders[] = 'Referer: ' . ($scheme ? $scheme : 'https') . '://' . zbmedia_host_of($url) . '/';

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $reqHeaders);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 0);
    curl_setopt($ch, CURLOPT_LOW_SPEED_LIMIT, 1024);
    curl_setopt($ch, CURLOPT_LOW_SPEED_TIME, 60);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_HEADERFUNCTION, $headerFn);
    curl_setopt($ch, CURLOPT_WRITEFUNCTION, $writeFn);
    curl_setopt($ch, CURLOPT_NOBODY, $method === 'HEAD');
    curl_setopt($ch, CURLOPT_FAILONERROR, false);
    $ok = curl_exec($ch);
    $errno = curl_errno($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($isPlaylist && $ok !== false && !$errno && $method !== 'HEAD') {
        $new = zbmedia_rewrite_m3u8($body, $url, $_GET, $c['secret']);
        zbmedia_remote_headers($status > 0 ? $status : 200, $lines, $c, $item, $download, strlen($new));
        $headersSent = true;
        echo $new;
        zbmedia_log($c, 'M3U8', $m, 'remote playlist');
    } elseif (!$headersSent) {
        $code = ($ok === false || $errno) ? 502 : ($status > 0 ? $status : 200);
        zbmedia_remote_headers($code, $lines, $c, $item, $download, null);
    }
    if ($ok === false || $errno) {
        zbmedia_log($c, 'ERROR:curl', $m, 'curl ' . $errno . ' ' . $err);
    } else {
        zbmedia_log($c, $method === 'HEAD' ? 'HEAD' : ($status === 206 ? 'PART' : 'OK'), $m, 'remote ' . $status);
        if ($method !== 'HEAD' && !isset($_GET['seg'])) {
            zbmedia_inc_views($m);
        }
    }
    exit;
}

/* ---------------- 2. 输出 ---------------- */
if ($isLocal) {
    zbmedia_output_local($c, $item, $m, $method, $download);
}
zbmedia_output_remote($c, $item, $m, $method, $download);
