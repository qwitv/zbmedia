<?php
/**
 * ZBMedia 后台 AJAX 接口（JSON）
 */
ob_start();
require_once dirname(__FILE__) . '/../../../zb_system/function/c_system_base.php';
require_once dirname(__FILE__) . '/../../../zb_system/function/c_system_admin.php';
$zbp->Load();
require_once dirname(__FILE__) . '/core.php';
require_once dirname(__FILE__) . '/function.php';

function zbmedia_api_out($code, $msg, $data)
{
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(
        array('code' => (int) $code, 'msg' => (string) $msg, 'data' => $data),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

if (!$zbp->CheckRights('root')) {
    zbmedia_api_out(6, '无权限执行该操作', null);
}
if (!$zbp->CheckPlugin('zbmedia')) {
    zbmedia_api_out(48, '插件未启用', null);
}

$do = isset($_REQUEST['do']) ? (string) $_REQUEST['do'] : '';
$isPost = (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST');
if ($isPost) {
    if (function_exists('CheckIsRefererValid')) {
        CheckIsRefererValid();
    } elseif (method_exists($zbp, 'GetCSRFToken')) {
        $t = isset($_POST['csrfToken']) ? $_POST['csrfToken'] : '';
        if ($t === '' || $t !== $zbp->GetCSRFToken()) {
            zbmedia_api_out(403, 'CSRF 校验失败', null);
        }
    }
}

$c = zbmedia_runtime_config();
zbmedia_ensure_dirs();

switch ($do) {

    /* 编辑器弹窗：媒体列表 */
    case 'list':
        $kw = isset($_GET['kw']) ? trim((string) $_GET['kw']) : '';
        $type = isset($_GET['type']) ? trim((string) $_GET['type']) : '';
        $list = zbmedia_list_media($kw, $type, 1);
        $out = array();
        foreach ($list as $it) {
            $out[] = array(
                'id' => (int) $it['id'],
                'title' => $it['title'],
                'type' => $it['type'],
                'source' => $it['source'],
                'cover' => $it['cover'],
            );
        }
        zbmedia_api_out(0, 'ok', $out);
        break;

    /* 上传本地媒体 / 封面 */
    case 'upload':
        if (!isset($_FILES['file'])) {
            zbmedia_api_out(1, '没有收到上传文件', null);
        }
        $f = $_FILES['file'];
        if (!isset($f['error']) || $f['error'] !== UPLOAD_ERR_OK) {
            zbmedia_api_out(1, '上传失败，错误码：' . (isset($f['error']) ? $f['error'] : '?'), null);
        }
        if ($f['size'] > 200 * 1024 * 1024) {
            zbmedia_api_out(1, '文件超过 200MB 限制', null);
        }
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        $kind = isset($_POST['kind']) ? (string) $_POST['kind'] : 'media';
        $allow = $kind === 'cover'
            ? array('jpg', 'jpeg', 'png', 'gif', 'webp')
            : array('mp4', 'm4v', 'webm', 'ogv', 'mov', 'flv', 'mkv', 'ts', 'mp3', 'm4a', 'aac', 'wav', 'ogg', 'oga', 'opus', 'flac', 'wma');
        if (!in_array($ext, $allow)) {
            zbmedia_api_out(1, '不允许的文件类型：.' . $ext, null);
        }
        $name = date('Ymd_His') . '_' . zbmedia_random_hex(10) . '.' . $ext;
        $url = '';
        if ($kind === 'cover') {
            $root = realpath(dirname(__FILE__) . '/../../../');
            $dir = $root . '/zb_users/upload/zbmedia';
            if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
                zbmedia_api_out(1, '无法创建封面目录，请检查 zb_users/upload 权限', null);
            }
            $dest = $dir . '/' . $name;
            $url = $zbp->host . 'zb_users/upload/zbmedia/' . $name;
        } else {
            $dest = ZBMEDIA_MEDIA . '/' . $name;
        }
        if (!@move_uploaded_file($f['tmp_name'], $dest)) {
            zbmedia_api_out(1, '保存文件失败，请检查插件 media 目录权限', null);
        }
        @chmod($dest, 0644);
        zbmedia_api_out(0, 'ok', array(
            'file' => $name,
            'url' => $url,
            'size' => (int) $f['size'],
            'ext' => $ext,
            'mime' => zbmedia_mime($name, 'video'),
        ));
        break;

    /* 生成临时直链（不绑定访客 IP/UA，用于调试 / 外部投放） */
    case 'token':
        $id = isset($_POST['id']) ? trim((string) $_POST['id']) : '';
        $it = zbmedia_get_media($id);
        if (!$it) {
            zbmedia_api_out(1, '媒体不存在', null);
        }
        if (empty($c['allow_temp_link'])) {
            zbmedia_api_out(1, '临时直链已在后台关闭', null);
        }
        $expire = isset($_POST['expire']) ? (int) $_POST['expire'] : 3600;
        $max = (int) $c['temp_max'];
        if ($max < 60) {
            $max = 86400;
        }
        $expire = min(max($expire, 60), $max);
        $download = (isset($_POST['download']) && (int) $_POST['download'] === 1 && !empty($c['allow_download'])) ? 1 : 0;
        $q = zbmedia_make_token($id, $c, array(
            'kind' => 1,
            'auth' => zbmedia_current_auth_level(),
            'expire' => $expire,
            'download' => $download,
        ));
        $url = zbmedia_plugin_base($c, $zbp->host) . 'stream.php?' . http_build_query($q, '', '&');
        zbmedia_api_out(0, 'ok', array('url' => $url, 'expire' => $expire, 'note' => '该链接不绑定 IP/UA，请勿随意外传'));
        break;

    /* 一键生成并发布文章 */
    case 'publish':
        $r = zbmedia_publish_article(array(
            'title' => isset($_POST['title']) ? $_POST['title'] : '',
            'content' => isset($_POST['content']) ? $_POST['content'] : '',
            'intro' => isset($_POST['intro']) ? $_POST['intro'] : '',
            'cateid' => isset($_POST['cateid']) ? $_POST['cateid'] : 0,
            'draft' => isset($_POST['draft']) ? $_POST['draft'] : 0,
        ));
        zbmedia_api_out($r[0] ? 0 : 1, $r[1], array('id' => $r[2], 'url' => $r[3]));
        break;

    /* 重置签名密钥（立即作废所有已签发链接） */
    case 'secret_reset':
        zbmedia_reset_secret();
        zbmedia_api_out(0, '密钥已重置，所有旧链接立即失效', null);
        break;

    /* 清空访问日志 */
    case 'log_clear':
        $dir = ZBMEDIA_DATA . '/logs';
        $dh = @opendir($dir);
        $n = 0;
        if ($dh) {
            while (($f = readdir($dh)) !== false) {
                if (substr($f, -4) === '.log') {
                    if (@unlink($dir . '/' . $f)) {
                        $n++;
                    }
                }
            }
            closedir($dh);
        }
        zbmedia_api_out(0, '已清空 ' . $n . ' 个日志文件', null);
        break;

    /* 清空全部插件数据 */
    case 'wipe':
        $withFiles = (isset($_POST['with_files']) && (int) $_POST['with_files'] === 1);
        zbmedia_db_write(zbmedia_db_empty());
        $dirs = array(ZBMEDIA_DATA . '/logs', ZBMEDIA_DATA . '/nonce');
        foreach ($dirs as $dir) {
            $dh = @opendir($dir);
            if (!$dh) {
                continue;
            }
            while (($f = readdir($dh)) !== false) {
                if ($f === '.' || $f === '..' || $f === 'index.php') {
                    continue;
                }
                @unlink($dir . '/' . $f);
            }
            closedir($dh);
        }
        if ($withFiles) {
            $dh = @opendir(ZBMEDIA_MEDIA);
            if ($dh) {
                while (($f = readdir($dh)) !== false) {
                    if ($f === '.' || $f === '..' || $f === 'index.php' || $f === '.htaccess') {
                        continue;
                    }
                    $p = zbmedia_safe_local_path($f);
                    if ($p) {
                        @unlink($p);
                    }
                }
                closedir($dh);
            }
        }
        zbmedia_api_out(0, '数据已清空' . ($withFiles ? '（含本地媒体文件）' : ''), null);
        break;

    /* 单个媒体详情 */
    case 'media_get':
        $id = isset($_GET['id']) ? trim((string) $_GET['id']) : '';
        $it = zbmedia_get_media($id);
        if (!$it) {
            zbmedia_api_out(1, '媒体不存在', null);
        }
        zbmedia_api_out(0, 'ok', $it);
        break;

    default:
        zbmedia_api_out(1, '未知操作：' . $do, null);
}
