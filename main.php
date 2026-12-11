<?php
/**
 * ZBMedia 后台管理主页
 */
require_once dirname(__FILE__) . '/../../../zb_system/function/c_system_base.php';
require_once dirname(__FILE__) . '/../../../zb_system/function/c_system_admin.php';
$zbp->Load();

$action = 'root';
if (!$zbp->CheckRights($action)) {
    $zbp->ShowError(6);
    die();
}
if (!$zbp->CheckPlugin('zbmedia')) {
    $zbp->ShowError(48);
    die();
}
require_once dirname(__FILE__) . '/core.php';
require_once dirname(__FILE__) . '/function.php';
require_once dirname(__FILE__) . '/admin_ui.php';
zbmedia_ensure_dirs();

$c = zbmedia_read_zbp_config();
$pluginUrl = zbmedia_plugin_url();
$act = isset($_GET['act']) ? (string) $_GET['act'] : 'overview';
$allowedActs = array('overview', 'media', 'edit', 'publish', 'config', 'logs', 'help');
if (!in_array($act, $allowedActs)) {
    $act = 'overview';
}
/* 单一左侧菜单「影音中心」高亮（必须用 a 标签 id） */
if (function_exists('ActiveLeftMenu')) {
    ActiveLeftMenu('aZbMedia');
}
$notice = isset($_GET['saved']) ? '保存成功' : (isset($_GET['deleted']) ? '删除成功' : '');

/* ---------------- POST 操作 ---------------- */
if (count($_POST) > 0) {
    if (function_exists('CheckIsRefererValid')) {
        CheckIsRefererValid();
    }
    $do = isset($_POST['do']) ? (string) $_POST['do'] : '';
    switch ($do) {
        case 'save_media':
            $id = zbmedia_save_media($_POST);
            Redirect('main.php?act=edit&id=' . $id . '&saved=1');
            exit;
        case 'delete_media':
            zbmedia_delete_media(isset($_POST['id']) ? $_POST['id'] : 0, isset($_POST['unlink']) ? 1 : 0);
            Redirect('main.php?act=media&deleted=1');
            exit;
        case 'batch_delete':
            $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? $_POST['ids'] : array();
            foreach ($ids as $one) {
                zbmedia_delete_media($one, 0);
            }
            Redirect('main.php?act=media&deleted=1');
            exit;
        case 'save_config':
            zbmedia_save_zbp_config($_POST);
            Redirect('main.php?act=config&saved=1');
            exit;
        case 'publish':
            $r = zbmedia_publish_article($_POST);
            $hint = $r[0] ? urlencode('文章已发布：' . $r[3]) : urlencode($r[1]);
            Redirect('main.php?act=publish&msg=' . $hint);
            exit;
        case 'reset_secret':
            zbmedia_reset_secret();
            Redirect('main.php?act=config&saved=1');
            exit;
        case 'clear_logs':
            $dir = ZBMEDIA_DATA . '/logs';
            $dh = @opendir($dir);
            if ($dh) {
                while (($f = readdir($dh)) !== false) {
                    if (substr($f, -4) === '.log') {
                        @unlink($dir . '/' . $f);
                    }
                }
                closedir($dh);
            }
            Redirect('main.php?act=logs&saved=1');
            exit;
    }
}

/* ---------------- 页面 ---------------- */
/* admin_header.php 只输出 <head>；admin_top.php 才输出后台顶部导航与左侧菜单，两者必须都引入 */
require_once dirname(__FILE__) . '/../../../zb_system/admin/admin_header.php';
?>
<link rel="stylesheet" type="text/css" href="<?php echo zbmedia_h($pluginUrl); ?>css/admin.css?v=<?php echo ZBMEDIA_VERSION; ?>" />
<?php
require_once dirname(__FILE__) . '/../../../zb_system/admin/admin_top.php';
?>
<script type="text/javascript">window.ZBMEDIA = <?php echo json_encode(array(
    'api' => $pluginUrl . 'api.php',
    'plugin' => $pluginUrl,
    'csrf' => method_exists($zbp, 'GetCSRFToken') ? $zbp->GetCSRFToken() : '',
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;</script>
<script type="text/javascript" src="<?php echo zbmedia_h($pluginUrl); ?>script/admin.js?v=<?php echo ZBMEDIA_VERSION; ?>" defer></script>

<div id="divMain">
  <div class="divHeader">影音中心 · 防盗链播放器 <span class="zbm-ver">v<?php echo ZBMEDIA_VERSION; ?></span></div>
  <?php
  /* 顶部快捷操作：与页内 TAB 互联，当前位置高亮 */
  $zbmQuick = array(
      array('overview', '插件概览'),
      array('media', '媒体库'),
      array('edit', '添加媒体'),
      array('publish', '生成发布'),
      array('logs', '播放日志'),
      array('config', '参数设置'),
      array('help', '使用说明'),
  );
  ?>
  <div class="zbm-quickbar" role="navigation" aria-label="影音中心快捷操作">
    <span class="zbm-quickbar-label">快捷操作</span>
    <?php foreach ($zbmQuick as $q) { ?>
    <a href="main.php?act=<?php echo zbmedia_h($q[0]); ?>" class="zbm-quick-item<?php echo $act === $q[0] ? ' on' : ''; ?>"<?php echo $act === $q[0] ? ' aria-current="page"' : ''; ?>><?php echo zbmedia_h($q[1]); ?></a>
    <?php } ?>
  </div>
  <div class="SubMenu zbm-tabs">
    <a href="main.php?act=overview" class="<?php echo $act === 'overview' ? 'on' : ''; ?>">插件概览</a>
    <a href="main.php?act=media" class="<?php echo in_array($act, array('media', 'edit', 'publish')) ? 'on' : ''; ?>">影音管家</a>
    <a href="main.php?act=logs" class="<?php echo $act === 'logs' ? 'on' : ''; ?>">播放日志</a>
    <a href="main.php?act=help" class="<?php echo $act === 'help' ? 'on' : ''; ?>">使用说明</a>
    <a href="main.php?act=config" class="<?php echo $act === 'config' ? 'on' : ''; ?>">参数设置</a>
  </div>
  <div id="divMain2" class="zbm-admin">

  <?php if ($notice !== '') { ?><div class="zbm-notice ok"><?php echo zbmedia_h($notice); ?></div><?php } ?>
  <?php if (isset($_GET['msg']) && $_GET['msg'] !== '') { ?><div class="zbm-notice"><?php echo zbmedia_h($_GET['msg']); ?></div><?php } ?>
  <?php if (empty($c['secret'])) { ?><div class="zbm-notice warn">签名密钥为空，请到「参数设置」保存一次配置以初始化。</div><?php } ?>

  <?php if (in_array($act, array('media', 'edit', 'publish'))) { ?>
  <div class="zbm-subtabs">
    <a href="main.php?act=media" class="<?php echo $act === 'media' ? 'on' : ''; ?>">媒体库</a>
    <a href="main.php?act=edit" class="<?php echo $act === 'edit' ? 'on' : ''; ?>">添加 / 编辑媒体</a>
    <a href="main.php?act=publish" class="<?php echo $act === 'publish' ? 'on' : ''; ?>">生成发布</a>
  </div>
  <?php } ?>

<?php
/* ============================ 插件概览 ============================ */
if ($act === 'overview') {
    $db = zbmedia_db_read();
    $items = (isset($db['items']) && is_array($db['items'])) ? $db['items'] : array();
    $total = count($items);
    $videoCount = 0;
    $audioCount = 0;
    $totalViews = 0;
    foreach ($items as $it) {
        $t = isset($it['type']) ? (string) $it['type'] : '';
        if ($t === 'audio') {
            $audioCount++;
        } else {
            $videoCount++;
        }
        $totalViews += isset($it['views']) ? (int) $it['views'] : 0;
    }
    $dates = zbmedia_log_dates();
    $today = date('Y-m-d');
    $todayLines = zbmedia_log_lines($today, 5000);
    $todayPlays = 0;
    $todayDeny = 0;
    foreach ($todayLines as $ln) {
        $st = strtolower((string) $ln['status']);
        if (strpos($st, 'deny') !== false) {
            $todayDeny++;
        } elseif ($st === 'ok' || $st === 'part' || $st === 'head') {
            $todayPlays++;
        }
    }
    $mediaSize = 0;
    $mediaFiles = @glob(ZBMEDIA_MEDIA . '/*');
    if (is_array($mediaFiles)) {
        foreach ($mediaFiles as $f) {
            if (is_file($f)) {
                $mediaSize += @filesize($f);
            }
        }
    }
    $sizeText = $mediaSize >= 1048576
        ? round($mediaSize / 1048576, 2) . ' MB'
        : round($mediaSize / 1024, 1) . ' KB';
    $dirOk = is_writable(ZBMEDIA_DATA) && is_writable(ZBMEDIA_MEDIA);
    ?>
    <div class="zbm-grid zbm-overview">
      <div class="zbm-card">
        <div class="zbm-card-title">媒体库概览</div>
        <div class="zbm-stats">
          <div class="zbm-stat"><span class="zbm-stat-num"><?php echo (int) $total; ?></span><span class="zbm-stat-label">媒体总数</span></div>
          <div class="zbm-stat"><span class="zbm-stat-num"><?php echo (int) $videoCount; ?></span><span class="zbm-stat-label">视频</span></div>
          <div class="zbm-stat"><span class="zbm-stat-num"><?php echo (int) $audioCount; ?></span><span class="zbm-stat-label">音乐</span></div>
          <div class="zbm-stat"><span class="zbm-stat-num"><?php echo (int) $totalViews; ?></span><span class="zbm-stat-label">累计播放</span></div>
        </div>
      </div>
      <div class="zbm-card">
        <div class="zbm-card-title">今日播放（<?php echo zbmedia_h($today); ?>）</div>
        <div class="zbm-stats">
          <div class="zbm-stat"><span class="zbm-stat-num"><?php echo (int) $todayPlays; ?></span><span class="zbm-stat-label">成功请求</span></div>
          <div class="zbm-stat"><span class="zbm-stat-num zbm-stat-warn"><?php echo (int) $todayDeny; ?></span><span class="zbm-stat-label">拦截次数</span></div>
          <div class="zbm-stat"><span class="zbm-stat-num"><?php echo (int) count($dates); ?></span><span class="zbm-stat-label">日志天数</span></div>
          <div class="zbm-stat"><span class="zbm-stat-num"><?php echo zbmedia_h($sizeText); ?></span><span class="zbm-stat-label">本地占用</span></div>
        </div>
      </div>
      <div class="zbm-card">
        <div class="zbm-card-title">运行状态</div>
        <table class="zbm-table zbm-status-table">
          <tr><th>插件版本</th><td>v<?php echo ZBMEDIA_VERSION; ?></td></tr>
          <tr><th>签名防盗链</th><td><?php echo !empty($c['enable_sign']) ? '<span class="zbm-ok">已开启</span>' : '<span class="zbm-bad">已关闭</span>'; ?></td></tr>
          <tr><th>签名密钥</th><td><?php echo empty($c['secret']) ? '<span class="zbm-bad">未初始化</span>' : '<span class="zbm-ok">已生成</span>'; ?></td></tr>
          <tr><th>访问日志</th><td><?php echo !empty($c['log_enable']) ? '<span class="zbm-ok">已开启</span>' : '<span class="zbm-bad">已关闭</span>'; ?></td></tr>
          <tr><th>目录权限</th><td><?php echo $dirOk ? '<span class="zbm-ok">data / media 可写</span>' : '<span class="zbm-bad">不可写，请检查权限</span>'; ?></td></tr>
          <tr><th>播放地址有效期</th><td><?php echo (int) $c['expire']; ?> 秒</td></tr>
        </table>
      </div>
    </div>
    <div class="zbm-hint zbm-overview-hint">顶部快捷操作可直接切换各功能；新建 / 编辑文章时，在标题下方的正文编辑栏点「插入影音媒体」，即可把防盗链短代码插入到光标处。</div>
    <?php
}
/* ============================ 媒体库 ============================ */
elseif ($act === 'media') {
    $kw = isset($_GET['kw']) ? trim((string) $_GET['kw']) : '';
    $type = isset($_GET['type']) ? trim((string) $_GET['type']) : '';
    $status = isset($_GET['status']) ? (string) $_GET['status'] : '';
    $list = zbmedia_list_media($kw, $type, $status);
    ?>
    <div class="zbm-card">
      <form method="get" action="main.php" class="zbm-filter">
        <input type="hidden" name="act" value="media" />
        <input type="text" name="kw" class="zbm-input" placeholder="搜索标题 / 分类 / 标签" value="<?php echo zbmedia_h($kw); ?>" />
        <select name="type" class="zbm-input zbm-short">
          <option value="">全部类型</option>
          <option value="video"<?php echo $type === 'video' ? ' selected' : ''; ?>>视频</option>
          <option value="audio"<?php echo $type === 'audio' ? ' selected' : ''; ?>>音乐</option>
        </select>
        <select name="status" class="zbm-input zbm-short">
          <option value="">全部状态</option>
          <option value="1"<?php echo $status === '1' ? ' selected' : ''; ?>>已启用</option>
          <option value="0"<?php echo $status === '0' ? ' selected' : ''; ?>>已下架</option>
        </select>
        <button type="submit" class="zbm-btn">筛选</button>
        <a class="zbm-btn primary" href="main.php?act=edit">＋ 添加媒体</a>
      </form>
    </div>

    <form method="post" action="main.php?act=media" id="zbmBatchForm">
      <?php zbmedia_field_csrf(); ?>
      <input type="hidden" name="do" value="batch_delete" />
      <div class="zbm-card zbm-table-wrap">
        <table class="zbm-table zbm-table-media">
          <thead><tr>
            <th><input type="checkbox" id="zbmCheckAll" /></th>
            <th>ID</th><th>标题</th><th>类型</th>
            <th>来源</th><th>状态</th>
            <th>播放量</th><th>更新时间</th><th>操作</th>
          </tr></thead>
          <tbody>
          <?php if (count($list) === 0) { ?>
            <tr><td colspan="9" class="zbm-empty">暂无媒体。点击右上角「添加媒体」开始，或在文章编辑页使用「插入影音媒体」。</td></tr>
          <?php } else { foreach ($list as $it) { ?>
            <tr>
              <td><input type="checkbox" class="zbm-rowchk" name="ids[]" value="<?php echo (int) $it['id']; ?>" /></td>
              <td><?php echo (int) $it['id']; ?></td>
              <td><strong><?php echo zbmedia_h($it['title']); ?></strong>
                  <?php if ($it['category'] !== '') { ?><span class="zbm-badge"><?php echo zbmedia_h($it['category']); ?></span><?php } ?>
                  <div class="zbm-sub"><?php echo zbmedia_h($it['source'] === 'local' ? $it['file'] : $it['url']); ?></div></td>
              <td><?php echo $it['type'] === 'audio' ? '音乐' : '视频'; ?></td>
              <td><?php echo $it['source'] === 'local' ? '本地' : (!empty($it['direct']) ? '远程 · 直跳' : '远程 · 代理'); ?></td>
              <td><?php echo (int) $it['status'] === 1 ? '<span class="zbm-ok">启用</span>' : '<span class="zbm-off">下架</span>'; ?></td>
              <td><?php echo (int) $it['views']; ?></td>
              <td class="zbm-sub"><?php echo zbmedia_h($it['updated']); ?></td>
              <td class="zbm-ops">
                <a href="main.php?act=edit&id=<?php echo (int) $it['id']; ?>">编辑</a>
                <a href="main.php?act=publish&id=<?php echo (int) $it['id']; ?>">生成发布</a>
                <a href="<?php echo zbmedia_h($pluginUrl . 'share.php?m=' . $it['id']); ?>" target="_blank" rel="noopener">预览</a>
                <a href="javascript:;" class="zbm-del" data-id="<?php echo (int) $it['id']; ?>" data-title="<?php echo zbmedia_h($it['title']); ?>">删除</a>
              </td>
            </tr>
          <?php } } ?>
          </tbody>
        </table>
      </div>
      <div class="zbm-card zbm-bar">
        <label><input type="checkbox" id="zbmAgree" /> 我已确认</label>
        <button type="submit" class="zbm-btn danger" id="zbmBatchDel">批量删除所选</button>
        <span class="zbm-hint">删除仅移除记录，不会自动删除本地媒体文件。</span>
      </div>
    </form>

    <form method="post" action="main.php?act=media" id="zbmDelForm" class="zbm-hidden">
      <?php zbmedia_field_csrf(); ?>
      <input type="hidden" name="do" value="delete_media" />
      <input type="hidden" name="id" id="zbmDelId" value="" />
      <label class="zbm-inline"><input type="checkbox" name="unlink" value="1" /> 同时删除本地文件</label>
    </form>
    <?php
}
/* ============================ 添加 / 编辑媒体 ============================ */
elseif ($act === 'edit') {
    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    $it = $id > 0 ? zbmedia_get_media($id) : null;
    if (!$it) {
        $it = array(
            'id' => 0, 'title' => '', 'type' => 'video', 'source' => 'local', 'file' => '', 'url' => '',
            'cover' => '', 'artist' => '', 'category' => '', 'tag' => '', 'description' => '',
            'duration' => '', 'mime' => '', 'size' => 0, 'width' => '', 'height' => '',
            'sort' => 0, 'status' => 1, 'autoplay' => 0, 'loop' => 0, 'views' => 0,
        );
    }
    ?>
    <div class="zbm-card">
      <div class="zbm-card-title"><?php echo $id > 0 ? '编辑媒体 #' . $id : '添加新媒体'; ?></div>
      <form method="post" action="main.php?act=edit" id="zbmMediaForm">
        <?php zbmedia_field_csrf(); ?>
        <input type="hidden" name="do" value="save_media" />
        <input type="hidden" name="id" value="<?php echo (int) $it['id']; ?>" />
        <input type="hidden" name="size" id="zbmSize" value="<?php echo (int) $it['size']; ?>" />
        <input type="hidden" name="mime" id="zbmMime" value="<?php echo zbmedia_h($it['mime']); ?>" />
        <div class="zbm-grid">
          <div>
            <div class="zbm-field"><label>标题 <em>*</em></label>
              <input type="text" class="zbm-input" name="title" value="<?php echo zbmedia_h($it['title']); ?>" placeholder="例如：产品演示视频" required /></div>
            <div class="zbm-field"><label>媒体类型</label>
              <select class="zbm-input" name="type">
                <option value="video"<?php echo $it['type'] === 'video' ? ' selected' : ''; ?>>视频</option>
                <option value="audio"<?php echo $it['type'] === 'audio' ? ' selected' : ''; ?>>音乐 / 音频</option>
              </select></div>
            <div class="zbm-field"><label>来源方式</label>
              <select class="zbm-input" name="source" id="zbmSource">
                <option value="local"<?php echo $it['source'] === 'local' ? ' selected' : ''; ?>>本地上传（推荐，真实地址完全隐藏）</option>
                <option value="remote"<?php echo $it['source'] === 'remote' && empty($it['direct']) ? ' selected' : ''; ?>>远程 URL（由服务器反向代理）</option>
                <option value="remote-direct"<?php echo $it['source'] === 'remote' && !empty($it['direct']) ? ' selected' : ''; ?>>远程 URL（取消服务器反向代理，302 直跳）</option>
              </select></div>
            <div id="zbmLocalBox" class="zbm-field">
              <label>本地媒体文件</label>
              <div class="zbm-upload">
                <input type="file" id="zbmFile" accept=".mp4,.m4v,.webm,.ogv,.mov,.flv,.mkv,.ts,.mp3,.m4a,.aac,.wav,.ogg,.flac,.wma" />
                <button type="button" class="zbm-btn" id="zbmUploadBtn">上传</button>
                <span id="zbmFileTip" class="zbm-hint"><?php echo $it['file'] !== '' ? '当前文件：' . zbmedia_h($it['file']) : '未上传'; ?></span>
              </div>
              <input type="text" class="zbm-input" name="file" id="zbmFileName" value="<?php echo zbmedia_h($it['file']); ?>" placeholder="上传后自动填入文件名，也可手动填写 media/ 目录下的文件名" />
              <div class="zbm-hint">上传目录受 .htaccess 保护，只能通过带签名的 stream.php 输出。</div>
            </div>
            <div id="zbmRemoteBox" class="zbm-field">
              <label>远程媒体 URL</label>
              <input type="text" class="zbm-input" name="url" value="<?php echo zbmedia_h($it['url']); ?>" placeholder="https://example.com/video.mp4" />
              <div class="zbm-hint" id="zbmRemoteTip">仅支持 http/https；默认禁止内网地址。代理模式下由本站转发，不暴露源站地址。</div>
            </div>
          </div>
          <div>
            <div class="zbm-field"><label>封面图</label>
              <div class="zbm-upload">
                <input type="file" id="zbmCoverFile" accept=".jpg,.jpeg,.png,.gif,.webp" />
                <button type="button" class="zbm-btn" id="zbmCoverBtn">上传封面</button>
              </div>
              <input type="text" class="zbm-input" name="cover" id="zbmCover" value="<?php echo zbmedia_h($it['cover']); ?>" placeholder="封面图片 URL" />
              <div class="zbm-hint">封面会上传到 zb_users/upload/zbmedia/ 以便正常显示。</div></div>
            <div class="zbm-field"><label>歌手 / 副标题</label>
              <input type="text" class="zbm-input" name="artist" value="<?php echo zbmedia_h($it['artist']); ?>" /></div>
            <div class="zbm-field"><label>分类 / 标签 / 时长</label>
              <div class="zbm-row3">
                <input type="text" class="zbm-input" name="category" value="<?php echo zbmedia_h($it['category']); ?>" placeholder="分类" />
                <input type="text" class="zbm-input" name="tag" value="<?php echo zbmedia_h($it['tag']); ?>" placeholder="标签" />
                <input type="text" class="zbm-input" name="duration" value="<?php echo zbmedia_h($it['duration']); ?>" placeholder="时长" />
              </div></div>
            <div class="zbm-field"><label>简介</label>
              <textarea class="zbm-input" name="description" rows="3"><?php echo zbmedia_h($it['description']); ?></textarea></div>
            <div class="zbm-field"><label>排序值 / 状态</label>
              <div class="zbm-row3">
                <input type="number" class="zbm-input" name="sort" value="<?php echo (int) $it['sort']; ?>" placeholder="越大越靠前" />
                <select class="zbm-input" name="status">
                  <option value="1"<?php echo (int) $it['status'] === 1 ? ' selected' : ''; ?>>启用</option>
                  <option value="0"<?php echo (int) $it['status'] === 0 ? ' selected' : ''; ?>>下架</option>
                </select>
                <div class="zbm-checks">
                  <label><input type="checkbox" name="autoplay" value="1"<?php echo !empty($it['autoplay']) ? ' checked' : ''; ?> /> 自动播放</label>
                  <label><input type="checkbox" name="loop" value="1"<?php echo !empty($it['loop']) ? ' checked' : ''; ?> /> 循环</label>
                </div>
              </div></div>
          </div>
        </div>
        <div class="zbm-actions">
          <button type="submit" class="zbm-btn primary">保存媒体</button>
          <a class="zbm-btn" href="main.php?act=media">返回列表</a>
          <?php if ($id > 0) { ?><a class="zbm-btn" href="main.php?act=publish&id=<?php echo $id; ?>">生成发布 →</a><?php } ?>
        </div>
      </form>
    </div>
    <?php
}
/* ============================ 生成发布 ============================ */
elseif ($act === 'publish') {
    $preselect = isset($_GET['id']) ? array((string) (int) $_GET['id']) : array();
    $all = zbmedia_list_media('', '', 1);
    $cats = array();
    if (method_exists($zbp, 'GetCategoryList')) {
        $r = $zbp->GetCategoryList();
        if (is_array($r)) {
            foreach ($r as $cat) {
                $cats[] = array('id' => is_object($cat) ? $cat->ID : $cat['ID'], 'name' => is_object($cat) ? $cat->Name : $cat['Name']);
            }
        }
    }
    ?>
    <div class="zbm-grid">
      <div class="zbm-card">
        <div class="zbm-card-title">1. 选择媒体</div>
        <div class="zbm-field"><label>可多选（多选将生成播放列表）</label>
          <select id="zbmPubIds" class="zbm-input" multiple="multiple" size="10">
            <?php foreach ($all as $it) { ?>
              <option value="<?php echo (int) $it['id']; ?>"<?php echo in_array((string) $it['id'], $preselect) ? ' selected' : ''; ?>>
                #<?php echo (int) $it['id']; ?> · <?php echo zbmedia_h($it['title']); ?> (<?php echo $it['type'] === 'audio' ? '音乐' : '视频'; ?>)
              </option>
            <?php } ?>
          </select>
          <?php if (count($all) === 0) { ?><div class="zbm-hint">媒体库为空，请先<a href="main.php?act=edit">添加媒体</a>。</div><?php } ?>
        </div>
        <div class="zbm-field"><label>附加参数</label>
          <div class="zbm-row3">
            <input type="text" class="zbm-input" id="zbmCodeWidth" value="100%" placeholder="宽度" />
            <input type="text" class="zbm-input" id="zbmCodeHeight" value="" placeholder="高度(留空默认)" />
            <input type="text" class="zbm-input" id="zbmCodeTitle" value="" placeholder="覆盖标题" />
          </div></div>
        <button type="button" class="zbm-btn primary" id="zbmGenCode">生成代码</button>
      </div>

      <div class="zbm-card">
        <div class="zbm-card-title">2. 生成结果</div>
        <div class="zbm-field"><label>短代码（粘贴到文章正文）</label>
          <textarea class="zbm-code" id="zbmOutShort" rows="2" readonly></textarea>
          <button type="button" class="zbm-btn zbm-copy" data-target="zbmOutShort">复制</button></div>
        <div class="zbm-field"><label>分享页链接</label>
          <textarea class="zbm-code" id="zbmOutShare" rows="2" readonly></textarea>
          <button type="button" class="zbm-btn zbm-copy" data-target="zbmOutShare">复制</button></div>
        <div class="zbm-field"><label>iframe 嵌入代码</label>
          <textarea class="zbm-code" id="zbmOutIframe" rows="3" readonly></textarea>
          <button type="button" class="zbm-btn zbm-copy" data-target="zbmOutIframe">复制</button></div>
        <div class="zbm-field"><label>临时直链（不绑定 IP/UA，谨慎外传）</label>
          <div class="zbm-row3">
            <input type="number" class="zbm-input" id="zbmTokenExpire" value="3600" placeholder="有效秒数" />
            <button type="button" class="zbm-btn" id="zbmGenToken">生成直链</button>
            <span></span>
          </div>
          <textarea class="zbm-code" id="zbmOutToken" rows="2" readonly></textarea>
          <button type="button" class="zbm-btn zbm-copy" data-target="zbmOutToken">复制</button>
          <div class="zbm-hint" id="zbmTokenMsg"></div></div>
      </div>
    </div>

    <div class="zbm-card">
      <div class="zbm-card-title">3. 一键生成文章并发布</div>
      <div class="zbm-grid">
        <div>
          <div class="zbm-field"><label>文章标题</label>
            <input type="text" class="zbm-input" id="zbmPostTitle" placeholder="留空则自动使用媒体标题" /></div>
          <div class="zbm-field"><label>分类</label>
            <?php if (count($cats) > 0) { ?>
              <select class="zbm-input" id="zbmPostCate">
                <?php foreach ($cats as $cat) { ?><option value="<?php echo (int) $cat['id']; ?>"><?php echo zbmedia_h($cat['name']); ?></option><?php } ?>
              </select>
            <?php } else { ?>
              <input type="number" class="zbm-input" id="zbmPostCate" value="0" placeholder="分类 ID" />
            <?php } ?></div>
          <div class="zbm-field"><label>摘要 / 引言</label>
            <textarea class="zbm-input" id="zbmPostIntro" rows="2" placeholder="可选，写在播放器上方"></textarea></div>
          <div class="zbm-checks">
            <label><input type="checkbox" id="zbmPostDraft" /> 存为草稿</label>
            <label><input type="checkbox" id="zbmPostRich" checked /> 附加防盗链说明文字</label>
          </div>
        </div>
        <div>
          <div class="zbm-field"><label>文章正文（自动生成，可修改）</label>
            <textarea class="zbm-input" id="zbmPostContent" rows="8"></textarea>
            <div class="zbm-hint">正文中的短代码会在前台渲染为带签名播放地址的播放器。</div></div>
          <button type="button" class="zbm-btn primary" id="zbmDoPublish">发布文章</button>
          <div id="zbmPublishMsg" class="zbm-hint"></div>
        </div>
      </div>
    </div>
    <?php
}
/* ============================ 防盗链设置 ============================ */
elseif ($act === 'config') {
    ?>
    <?php zbmedia_render_config_form($c, 'main.php?act=config'); ?>
    <?php
}
/* ============================ 访问日志 ============================ */
elseif ($act === 'logs') {
    $dates = zbmedia_log_dates();
    $date = isset($_GET['date']) ? (string) $_GET['date'] : (count($dates) ? $dates[0] : date('Y-m-d'));
    $lines = zbmedia_log_lines($date, 500);
    ?>
    <div class="zbm-card">
      <form method="get" action="main.php" class="zbm-filter">
        <input type="hidden" name="act" value="logs" />
        <select class="zbm-input zbm-short" name="date">
          <?php if (count($dates) === 0) { ?><option value="<?php echo zbmedia_h($date); ?>"><?php echo zbmedia_h($date); ?></option><?php } ?>
          <?php foreach ($dates as $d) { ?><option value="<?php echo zbmedia_h($d); ?>"<?php echo $d === $date ? ' selected' : ''; ?>><?php echo zbmedia_h($d); ?></option><?php } ?>
        </select>
        <button type="submit" class="zbm-btn">查看</button>
        <button type="button" class="zbm-btn danger" id="zbmClearLogs">清空全部日志</button>
        <span class="zbm-hint">最多显示最近 500 条；状态 OK / PART 为正常播放，DENY:* 为被拦截。</span>
      </form>
    </div>
    <div class="zbm-card zbm-table-wrap">
      <table class="zbm-table zbm-table-logs">
        <thead><tr><th>时间</th><th>IP</th><th>状态</th><th>媒体</th><th>详情</th></tr></thead>
        <tbody>
        <?php if (count($lines) === 0) { ?>
          <tr><td colspan="5" class="zbm-empty">暂无日志记录。</td></tr>
        <?php } else { foreach ($lines as $l) { ?>
          <tr>
            <td class="zbm-sub"><?php echo zbmedia_h($l['time']); ?></td>
            <td class="zbm-sub"><?php echo zbmedia_h($l['ip']); ?></td>
            <td><?php echo strpos($l['status'], 'DENY') === 0 || strpos($l['status'], 'ERROR') === 0
                ? '<span class="zbm-off">' . zbmedia_h($l['status']) . '</span>'
                : '<span class="zbm-ok">' . zbmedia_h($l['status']) . '</span>'; ?></td>
            <td class="zbm-sub"><?php echo zbmedia_h($l['m']); ?></td>
            <td class="zbm-sub"><?php echo zbmedia_h($l['msg']); ?></td>
          </tr>
        <?php } } ?>
        </tbody>
      </table>
    </div>
    <?php
}
/* ============================ 使用帮助 ============================ */
elseif ($act === 'help') {
    ?>
    <div class="zbm-card zbm-help">
      <div class="zbm-card-title">安装与启用</div>
      <ol>
        <li>把整个 <code>zbmedia</code> 目录上传到 <code>zb_users/plugin/</code>，在后台「插件管理」启用「影音管家」。</li>
        <li>确保 <code>zbmedia/data</code>、<code>zbmedia/media</code> 可写；Apache 下自带的 .htaccess 已禁止直接访问，Nginx 请按下方规则配置。</li>
        <li>首次启用会自动生成签名密钥与 <code>data/config.php</code>；随后在「影音中心」的「参数设置」TAB 调整相关参数并保存一次。</li>
        <li>点击后台左侧菜单「影音中心」进入，页面顶部 TAB 可切换：插件概览 / 影音管家 / 播放日志 / 使用说明 / 参数设置；「影音管家」内部还有媒体库、添加 / 编辑媒体、生成发布三个二级 TAB。</li>
        <li>新建 / 编辑文章时，在标题下方的正文编辑栏点「插入影音媒体」，短代码会插入到正文光标处。</li>
      </ol>

      <div class="zbm-card-title">短代码语法</div>
      <pre>[zbmedia id="1"]                          按媒体库 ID 渲染（自动识别视频/音乐）
[zbmedia id="1" width="100%" ratio="16:9" height="480" theme="dark" autoplay="0" loop="0" poster="封面URL"]
[zbmedia ids="1,2,3" playlist="1"]     多media 合并为播放列表
[zbvideo src="https://x.com/a.mp4"]    内联远程视频（地址写入签名，不可篡改）
[zbaudio src="https://x.com/a.mp3"]    内联远程音频
[zbmedia id="1" expire="1800"]         缩短本次链接有效期（不得超过后台设定值）</pre>

      <div class="zbm-card-title">防盗链机制（完整版）</div>
      <ul>
        <li><strong>HMAC-SHA256 签名</strong>：媒体 ID、过期时间、签发时间、随机数、授权位、访客标识全部参与签名，任何参数被改动即 403。</li>
        <li><strong>实时签发</strong>：签名在访客打开文章页时生成，浏览器只拿到 <code>stream.php</code> 地址，本地/远程真实地址永不暴露。</li>
        <li><strong>设备 Cookie 绑定（默认）</strong>：链接绑定访客浏览器而不是 IP，手机 WiFi/4G 切换不会 403；链接复制到其它手机、浏览器或下载工具仍然失效。关闭后退回 IP/UA 绑定。</li>
        <li><strong>时效 + 时钟容差</strong>：链接到期必须刷新页面重新签发，长期外链自动失效。</li>
        <li><strong>IP / UA 绑定（可选）</strong>：关闭设备 Cookie 绑定后生效，链接被转发到其它网络或下载工具即失效。</li>
        <li><strong>Referer 域名白名单 / 黑名单</strong>：支持通配符，可配置是否允许空 Referer。</li>
        <li><strong>一次性令牌（Nonce）</strong>：可选，阻止链接重放（注意与 CDN 缓存、Range 分段请求冲突）。</li>
        <li><strong>会员等级</strong>：页面渲染时判定权限并把授权位写进签名，流代理二次校验。</li>
        <li><strong>HTTP Range / 206</strong>：完整支持拖动进度条、边下边播；远程源由 curl 代理转发 Range。</li>
        <li><strong>限速 / 禁止下载</strong>：可限制单连接速率，默认拒绝 <code>?d=1</code> 下载请求，视频标签带 <code>nodownload</code>。</li>
        <li><strong>拒绝策略</strong>：403 提示页 / 302 跳转 / 透明图片，三选一；全部拦截都会写入访问日志。</li>
        <li><strong>防 SSRF</strong>：远程源仅允许公网 http/https，内网地址默认拒绝。</li>
      </ul>

      <div class="zbm-card-title">Nginx 规则（强烈建议）</div>
      <pre># 禁止直接访问插件数据与本地媒体原文件（放在 server 段）
location ~* ^/zb_users/plugin/zbmedia/(data|media)/ {
    deny all;
    return 404;
}
# 禁止把媒体文件当作静态资源直出（若媒体放在 upload 目录也需同样保护）
location ~* ^/zb_users/upload/.*\.(mp4|m4v|webm|mov|flv|mkv|ts|mp3|m4a|aac|wav|ogg|flac)(\?|$) {
    deny all;
    return 404;
}</pre>
      <p>Apache 用户无需额外配置，插件目录自带的 <code>.htaccess</code> 已生效。若站点使用 CDN，请把 <code>/zb_users/plugin/zbmedia/stream.php</code> 设为<strong>不缓存</strong>（带签名参数，必须回源）。</p>

      <div class="zbm-card-title">关于「生成发布」</div>
      <ul>
        <li><strong>短代码</strong>：粘贴进文章正文，前台自动渲染播放器并实时签发链接。</li>
        <li><strong>分享页链接 / iframe</strong>：<code>share.php</code> 对访客实时签发，适合微信、QQ 等外部分享；带会员限制的媒体禁止通过分享页播放。</li>
        <li><strong>临时直链</strong>：绕过 IP/UA 绑定的调试链接，有效期受「临时直链最大有效期」限制，请勿外传。</li>
        <li><strong>一键发布文章</strong>：自动把短代码写入新文章正文，可指定标题、分类、摘要、草稿/直接发布。</li>
      </ul>

      <div class="zbm-card-title">常见问题</div>
      <ul>
        <li><strong>视频不能拖动进度条？</strong>确认服务器未对 <code>stream.php</code> 做 gzip/缓存代理；Nginx 关闭 <code>proxy_buffering</code>，或改用本地文件。</li>
        <li><strong>提示「签名校验失败」？</strong>多为 CDN 缓存了文章页，导致访客拿到别人的设备 Cookie 签名；请把文章页设为不缓存。若关闭了设备 Cookie 绑定，可尝试关闭 IP 绑定。</li>
        <li><strong>手机无法播放？</strong>默认按浏览器 Cookie 绑定，切换 WiFi/4G 不会 403；请确认未开启「一次性令牌」（会拦截 Range 分段请求）、未对 <code>stream.php</code> 做缓存。微信 / QQ 内置浏览器已启用 X5 内联播放；m3u8 优先加载插件自带 hls.js，不依赖外部 CDN。</li>
        <li><strong>播放器太高 / 比例不协调？</strong>默认按 16:9 自适应宽度，<code>height</code> 只作为最大高度上限；可用短代码 <code>ratio="4:3"</code> 或后台「视频宽高比」调整。</li>
        <li><strong>m3u8 无法播放？</strong>确认已配置 hls.js 地址且源站允许 CORS；本插件会自动重写 m3u8 列表，把分片 / 子列表 / 密钥地址替换为带签名的本地代理地址，真实源站地址不会暴露。若使用<strong>本地 m3u8</strong>，请把列表文件与全部分片（.ts / .m4s / .key 等）一并上传到插件的 <code>media/</code> 目录，文件名保持列表中引用的相对名称。</li>
        <li><strong>远程源 403？</strong>部分对象存储校验 Referer，本插件会回传源站自身域名；也可在后台关闭反向代理改用 302（会暴露源地址）。</li>
        <li><strong>远程 URL（取消服务器反向代理）？</strong>在添加/编辑媒体的「来源方式」中选择该项：访客仍需通过签名、时效、设备校验，随后由 <code>stream.php</code> 302 跳到源站，不占用本站带宽。代价是源站真实地址会暴露给访客，且服务器限速、禁下载只对跳转前生效；m3u8 请保持代理模式，否则分片不会重签名。</li>
        <li><strong>短代码里的引号被编辑器改成中文引号？</strong>解析器已自动兼容弯引号 <code>“ ”</code>、全角 <code>＂</code> 与 <code>&amp;quot;</code> 实体；富文本编辑器插入时按纯文本写入，不再把直引号转成实体。更新后刷新文章即可，无需改短代码。</li>
        <li><strong>列表页不显示播放器？</strong>在「参数设置」开启「列表页解析摘要中的短代码」，或让主题列表输出完整 Content。</li>
      </ul>
    </div>
    <?php
}
?>
  </div>
</div>
<?php
require dirname(__FILE__) . '/../../../zb_system/admin/admin_footer.php';
