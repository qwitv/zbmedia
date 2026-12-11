<?php
/**
 * ZBMedia 插件逻辑层（依赖 Z-BlogPHP 运行环境）
 */
if (!defined('ZBP_PATH')) {
    exit;
}

/* 防止插件入口、后台页、AJAX 接口在同一请求中重复引入本文件 */
if (defined('ZBMEDIA_FUNCTION_LOADED')) {
    return;
}
define('ZBMEDIA_FUNCTION_LOADED', true);

/* ---------------- 配置 ---------------- */

function zbmedia_read_zbp_config()
{
    global $zbp;
    $d = zbmedia_default_config();
    $out = array();
    foreach (array_keys($d) as $k) {
        if ($zbp->HasConfig('zbmedia') && $zbp->Config('zbmedia')->HasKey($k)) {
            $out[$k] = $zbp->Config('zbmedia')->$k;
        } else {
            $out[$k] = $d[$k];
        }
    }
    return $out;
}

function zbmedia_save_zbp_config($post)
{
    global $zbp;
    $boolKeys = array(
        'enable_sign', 'check_referer', 'allow_empty_referer', 'device_bind', 'bind_ip', 'bind_ua',
        'nonce_once', 'allow_download', 'allow_temp_link', 'remote_proxy',
        'allow_inline_src', 'allow_private_url', 'trust_proxy', 'share_enable',
        'share_watermark', 'disable_contextmenu', 'log_enable', 'autoplay', 'loop',
        'parse_intro', 'debug',
    );
    $intKeys = array('expire', 'clock_skew', 'auth_level', 'rate_limit', 'temp_max', 'log_days');
    $skip = array('secret', 'version');

    foreach (array_keys(zbmedia_default_config()) as $k) {
        if (in_array($k, $skip)) {
            continue;
        }
        if (in_array($k, $boolKeys)) {
            $v = isset($post[$k]) ? 1 : 0;
        } elseif (in_array($k, $intKeys)) {
            $v = isset($post[$k]) ? (int) $post[$k] : 0;
        } else {
            $v = isset($post[$k]) ? trim((string) $post[$k]) : '';
        }
        $zbp->Config('zbmedia')->$k = $v;
    }
    // 密钥只增不减，空则自动生成
    if (!$zbp->Config('zbmedia')->HasKey('secret') || $zbp->Config('zbmedia')->secret === '') {
        $zbp->Config('zbmedia')->secret = zbmedia_random_hex(32);
    }
    if ($zbp->Config('zbmedia')->site_domains === '') {
        $zbp->Config('zbmedia')->site_domains = zbmedia_host_of($zbp->host);
    }
    if ($zbp->Config('zbmedia')->site_name === '') {
        $zbp->Config('zbmedia')->site_name = $zbp->name;
    }
    if ((int) $zbp->Config('zbmedia')->expire < 60) {
        $zbp->Config('zbmedia')->expire = 7200;
    }
    $zbp->Config('zbmedia')->version = ZBMEDIA_VERSION;
    $zbp->SaveConfig('zbmedia');

    $c = zbmedia_read_zbp_config();
    zbmedia_write_runtime_config($c);
    return $c;
}

function zbmedia_reset_secret()
{
    global $zbp;
    $zbp->Config('zbmedia')->secret = zbmedia_random_hex(32);
    $zbp->SaveConfig('zbmedia');
    zbmedia_write_runtime_config(zbmedia_read_zbp_config());
}

/** 把 Z-BlogPHP 用户等级映射为本插件的授权分：0游客 1登录 2作者 3管理 */
function zbmedia_current_auth_level()
{
    global $zbp;
    if (!isset($zbp->user) || !is_object($zbp->user) || (int) $zbp->user->ID <= 0) {
        return 0;
    }
    $lv = (int) $zbp->user->Level;
    if ($lv <= 2) {
        return 3;
    }
    if ($lv <= 4) {
        return 2;
    }
    return 1;
}

function zbmedia_plugin_url()
{
    global $zbp;
    // 后台资源与接口固定走主站，不经过 CDN
    return rtrim((string) $zbp->host, '/') . '/zb_users/plugin/zbmedia/';
}

function zbmedia_admin_url()
{
    return zbmedia_plugin_url() . 'main.php';
}

/* ---------------- 前台资源与内容过滤 ---------------- */

function zbmedia_assets()
{
    global $zbp;
    $c = zbmedia_runtime_config();
    $base = zbmedia_plugin_base($c, $zbp->host);
    $zbp->header .= "\r\n" . zbmedia_player_assets($base) . "\r\n";
}

function zbmedia_viewpost(&$template)
{
    $a = $template->GetTags('article');
    if (!is_object($a)) {
        return;
    }
    $a->Content = zbmedia_replace_shortcodes($a->Content, 'post');
    $template->SetTags('article', $a);
}

function zbmedia_viewlist(&$template)
{
    $c = zbmedia_runtime_config();
    $articles = $template->GetTags('articles');
    if (!is_array($articles)) {
        return;
    }
    foreach ($articles as $k => $a) {
        if (!is_object($a)) {
            continue;
        }
        $a->Content = zbmedia_replace_shortcodes($a->Content, 'list');
        if (!empty($c['parse_intro'])) {
            $a->Intro = zbmedia_replace_shortcodes($a->Intro, 'list');
        }
        $articles[$k] = $a;
    }
    $template->SetTags('articles', $articles);
}

function zbmedia_replace_shortcodes($content, $context)
{
    $content = (string) $content;
    if (stripos($content, '[zb') === false) {
        return $content;
    }
    return preg_replace_callback(
        '/\[(zbmedia|zbvideo|zbaudio)([^\]]*)\]/i',
        'zbmedia_shortcode_callback',
        $content
    );
}

function zbmedia_error_box($msg)
{
    return '<div class="zbmedia zbmedia-error">' . zbmedia_h($msg) . '</div>';
}

function zbmedia_shortcode_callback($m)
{
    global $zbp;
    $tag = strtolower($m[1]);
    $attrs = zbmedia_parse_attrs($m[2]);
    $c = zbmedia_runtime_config();
    $base = zbmedia_plugin_base($c, $zbp->host);
    $auth = zbmedia_current_auth_level();

    if ($auth < (int) $c['auth_level']) {
        return zbmedia_error_box('该媒体需要登录后才能播放');
    }

    $ids = array();
    if (isset($attrs['ids']) && $attrs['ids'] !== '') {
        foreach (explode(',', $attrs['ids']) as $v) {
            $v = rtrim(zbmedia_clean_attr_value($v), '，,。;；');
            if (preg_match('/^\d+$/', $v)) {
                $ids[] = $v;
            }
        }
    }
    if (($tag === 'zbvideo' || $tag === 'zbaudio') && isset($attrs['src']) && $attrs['src'] !== '') {
        $url = rtrim(zbmedia_clean_attr_value($attrs['src']), '，,。;；');
        if (!zbmedia_url_is_safe($c, $url)) {
            return zbmedia_error_box('媒体地址不被允许');
        }
        if (empty($c['allow_inline_src'])) {
            return zbmedia_error_box('短代码直链模式已在后台关闭，请改用媒体库 ID');
        }
        $ids[] = zbmedia_inline_id($url);
    }
    if (isset($attrs['id']) && $attrs['id'] !== '') {
        $one = rtrim(zbmedia_clean_attr_value($attrs['id']), '，,。;；');
        if ($one !== '') {
            $ids[] = $one;
        }
    }
    $ids = array_slice(array_unique($ids), 0, 30);
    if (count($ids) === 0) {
        return zbmedia_error_box('短代码缺少 id / ids / src 参数');
    }

    list($first, $tracks) = zbmedia_build_tracks($ids, $c, $base, $auth, $attrs);
    if ($first === null || count($tracks) === 0) {
        return zbmedia_error_box('媒体不存在或已下架');
    }
    // 强制类型：zbvideo / zbaudio 标签决定播放器类型
    if ($tag === 'zbvideo') {
        $first['type'] = 'video';
    } elseif ($tag === 'zbaudio') {
        $first['type'] = 'audio';
    }
    return zbmedia_render_player($first, $attrs, $tracks, $c, $base);
}

function zbmedia_build_tracks($ids, $c, $base, $auth, $attrs)
{
    $tracks = array();
    $first = null;
    $expire = (int) $c['expire'];
    if (isset($attrs['expire'])) {
        $want = (int) $attrs['expire'];
        if ($want > 0 && $want < $expire) {
            $expire = $want;
        }
    }
    foreach ($ids as $id) {
        $it = zbmedia_token_to_media($id, $c);
        if (!$it || (int) $it['status'] !== 1) {
            continue;
        }
        if ($first === null) {
            $first = $it;
        }
        $src = $it['source'] === 'local' ? $it['file'] : $it['url'];
        $tracks[] = array(
            'id' => (string) $it['id'],
            'title' => $it['title'] !== '' ? $it['title'] : '媒体 ' . $it['id'],
            'url' => zbmedia_stream_url($it['id'], $c, array('auth' => $auth, 'expire' => $expire), $base),
            'cover' => $it['cover'],
            'type' => $it['mime'] !== '' ? $it['mime'] : zbmedia_mime($src, $it['type']),
            'hls' => zbmedia_is_hls($src) ? 1 : 0,
        );
    }
    return array($first, $tracks);
}

/* ---------------- 后台菜单与编辑器 ---------------- */

/** 后台左侧菜单：单一入口「影音中心」，内部用 TAB 切换各功能 */
function zbmedia_leftmenu(&$leftmenus)
{
    if (!function_exists('MakeLeftMenu')) {
        return;
    }
    $leftmenus['nav_zbmedia'] = MakeLeftMenu(
        'root',
        '影音中心',
        zbmedia_admin_url(),
        'nav_zbmedia',
        'aZbMedia',
        '',
        'icon-puzzle-fill'
    );
}

function zbmedia_edit_button()
{
    $base = zbmedia_h(zbmedia_plugin_url());
    $v = ZBMEDIA_VERSION;
    echo <<<HTML
<link rel="stylesheet" type="text/css" href="{$base}css/admin.css?v={$v}" />
<div class="zbm-editor-bar" id="zbmEditorBar">
  <button type="button" class="zbm-open-btn" onclick="zbmedia_openModal()">插入影音媒体</button>
  <span class="zbm-editor-hint">选择媒体后，短代码将插入到正文光标处</span>
</div>
<div id="zbmModal" class="zbm-modal zbm-hidden">
  <div class="zbm-modal-mask" onclick="zbmedia_closeModal()"></div>
  <div class="zbm-modal-box">
    <div class="zbm-modal-head"><strong>插入影音媒体</strong><a href="javascript:;" onclick="zbmedia_closeModal()">&times;</a></div>
    <div class="zbm-modal-search">
      <input type="text" id="zbmSearch" placeholder="搜索标题 / 分类 / 标签" />
      <select id="zbmType"><option value="">全部类型</option><option value="video">视频</option><option value="audio">音乐</option></select>
      <button type="button" onclick="zbmedia_load(1)">搜索</button>
    </div>
    <div id="zbmList" class="zbm-modal-list">正在加载…</div>
    <div class="zbm-modal-foot">
      <label><input type="checkbox" id="zbmAsList" /> 合并为播放列表</label>
      <label>宽 <input type="text" id="zbmWidth" value="100%" size="7" /></label>
      <label>高 <input type="text" id="zbmHeight" value="" size="7" placeholder="默认" /></label>
      <button type="button" class="zbm-primary" onclick="zbmedia_insertCode()">插入短代码</button>
    </div>
  </div>
</div>
HTML;
}

function zbmedia_edit_js()
{
    global $zbp;
    $api = zbmedia_plugin_url() . 'api.php';
    $token = method_exists($zbp, 'GetCSRFToken') ? $zbp->GetCSRFToken() : '';
    $js = <<<'ZBMJS'
<script type="text/javascript">
window.ZBMEDIA_API = "%%API%%";
window.ZBMEDIA_TOKEN = "%%TOKEN%%";
let zbmCaret = -1;
function zbmedia_openModal(){
  let ta=document.getElementById('edtContent');
  if(ta&&ta.tagName==='TEXTAREA'&&ta.selectionStart!==undefined) zbmCaret=ta.selectionStart;
  let d=document.getElementById('zbmModal'); if(d){d.classList.remove('zbm-hidden'); zbmedia_load(1);}
}
function zbmedia_closeModal(){ let d=document.getElementById('zbmModal'); if(d){d.classList.add('zbm-hidden');} }
function zbmedia_load(p){
  let box=document.getElementById('zbmList'); if(!box) return;
  box.innerHTML='正在加载…';
  let kw=encodeURIComponent((document.getElementById('zbmSearch')||{}).value||'');
  let ty=encodeURIComponent((document.getElementById('zbmType')||{}).value||'');
  let url=window.ZBMEDIA_API+'?do=list&kw='+kw+'&type='+ty+'&_='+Date.now();
  let xhr=new XMLHttpRequest();
  xhr.open('GET',url,true);
  xhr.onreadystatechange=function(){
    if(xhr.readyState!==4) return;
    let data=null; try{ data=JSON.parse(xhr.responseText); }catch(e){}
    if(!data||data.code!==0){ box.innerHTML='<div class="zbm-empty">加载失败，请确认已登录后台并启用插件</div>'; return; }
    let list=data.data||[]; if(!list.length){ box.innerHTML='<div class="zbm-empty">暂无媒体，请先到「影音管家」添加</div>'; return; }
    let h='';
    for (let i=0;i<list.length;i++){
      let it=list[i];
      h+='<label class="zbm-item"><input type="checkbox" class="zbm-chk" value="'+it.id+'" />'
        +'<span class="zbm-tag">'+(it.type==='audio'?'音乐':'视频')+'</span>'
        +'<span class="zbm-name">'+zbmedia_esc(it.title)+'</span>'
        +'<span class="zbm-meta">#'+it.id+' · '+(it.source==='local'?'本地':'远程')+'</span></label>';
    }
    box.innerHTML=h;
  };
  xhr.send();
}
function zbmedia_esc(s){ return String(s==null?'':s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); }
function zbmedia_selected(){ let a=[],c=document.getElementsByClassName('zbm-chk'); for (let i=0;i<c.length;i++){ if(c[i].checked) a.push(c[i].value); } return a; }
function zbmedia_insertText(text){
  // 目标：正文编辑栏光标处插入；按 ZBP 内置编辑器 → UEditor → CKEditor → TinyMCE → textarea 顺序兼容
  try{
    if(window.editor_api&&editor_api.editor&&editor_api.editor.content){
      let c=editor_api.editor.content;
      // 新版本 ZBP 编辑器提供 insert()，直接插入到光标处
      if(typeof c.insert==='function'){ c.insert(text); return true; }
      // 旧版本只有 get/put，get() 可读取当前正文，put() 写回；尽量追加到末尾
      if(typeof c.get==='function'&&typeof c.put==='function'){ c.put(c.get()+text); return true; }
      if(typeof c.get==='function'&&typeof c.set==='function'){ c.set(c.get()+text); return true; }
    }
  }catch(e){}
  /* 富文本编辑器按 HTML 插入会把直引号转成 &quot;，需转义后按纯文本插入 */
  let asText=String(text).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
  try{
    if(window.UE&&typeof UE.getEditor==='function'){
      let ue=UE.getEditor('edtContent');
      if(ue&&typeof ue.execCommand==='function'){ ue.execCommand('insertHtml',asText); return true; }
    }
  }catch(e){}
  try{
    if(window.CKEDITOR&&CKEDITOR.instances){
      let ed=CKEDITOR.instances.edtContent||CKEDITOR.instances['edtContent'];
      if(ed){
        if(typeof ed.insertText==='function'){ ed.insertText(text); }
        else { ed.insertHtml(asText); }
        return true;
      }
    }
  }catch(e){}
  try{
    if(window.tinymce&&tinymce.activeEditor){
      let tm=window.tinymce.activeEditor;
      if(typeof tm.insertContent==='function'){
        try{ tm.insertContent(text,{format:'text'}); }catch(e2){ tm.insertContent(asText); }
        return true;
      }
    }
  }catch(e){}
  let ta=document.getElementById('edtContent');
  if(ta&&ta.tagName==='TEXTAREA'){
    let s=(zbmCaret>=0&&zbmCaret<=ta.value.length)?zbmCaret:(ta.selectionStart!==undefined?ta.selectionStart:ta.value.length);
    ta.value=ta.value.slice(0,s)+text+ta.value.slice(s); ta.focus();
    if(ta.setSelectionRange) ta.setSelectionRange(s+text.length,s+text.length);
    zbmCaret=-1;
    return true;
  }
  return false;
}
function zbmedia_insertCode(){
  let ids=zbmedia_selected();
  if(!ids.length){ alert('请至少选择一个媒体'); return; }
  let asList=document.getElementById('zbmAsList')&&document.getElementById('zbmAsList').checked;
  let code='[zbmedia '+(asList&&ids.length>1?'ids="'+ids.join(',')+'" playlist="1"':'id="'+ids[0]+'"');
  let w=(document.getElementById('zbmWidth')||{}).value||'';
  let h=(document.getElementById('zbmHeight')||{}).value||'';
  if(w&&w!=='100%') code+=' width="'+zbmedia_esc(w)+'"';
  if(h) code+=' height="'+zbmedia_esc(h)+'"';
  code+=']';
  // 独占一行，避免与正文文字连在一起；富文本编辑器会把它当作普通文本节点
  let payload='\n'+code+'\n';
  if(zbmedia_insertText(payload)){ zbmedia_closeModal(); } else { prompt('编辑器未能自动插入，请复制以下短代码手动粘贴：',code); }
}
</script>
ZBMJS;
    $js = str_replace(array('%%API%%', '%%TOKEN%%'), array($api, $token), $js);
    echo $js;
}

/* ---------------- 一键生成并发布文章 ---------------- */

function zbmedia_publish_article($in)
{
    global $zbp;
    $title = isset($in['title']) ? trim((string) $in['title']) : '';
    $content = isset($in['content']) ? trim((string) $in['content']) : '';
    if ($title === '' || $content === '') {
        return array(false, '文章标题和正文不能为空', 0, '');
    }
    $p = new Post();
    $p->Title = $title;
    $p->Content = $content;
    $p->Intro = isset($in['intro']) ? trim((string) $in['intro']) : '';
    $p->CateID = isset($in['cateid']) ? (int) $in['cateid'] : 0;
    $p->AuthorID = (int) $zbp->user->ID;
    $p->PostTime = time();
    $p->Type = 0;
    $p->Status = empty($in['draft'])
        ? (defined('ZC_POST_STATUS_PUBLIC') ? ZC_POST_STATUS_PUBLIC : 0)
        : (defined('ZC_POST_STATUS_DRAFT') ? ZC_POST_STATUS_DRAFT : 1);
    $p->IsTop = 0;
    $p->IsLock = 0;
    $p->Save();
    $id = (int) $p->ID;
    $url = '';
    if (method_exists($p, 'GetUrl')) {
        $url = $p->Url;
    } else {
        $url = $p->Url;
    }
    if ($id <= 0) {
        return array(false, '文章保存失败，请检查 Z-BlogPHP 版本与权限', 0, '');
    }
    return array(true, 'ok', $id, $url);
}

/** 生成可发布内容（后台「生成发布」页与 API 共用） */
function zbmedia_generate_content($ids, $mode, $title, $intro)
{
    $ids = array_slice(array_unique($ids), 0, 30);
    if (count($ids) === 0) {
        return '';
    }
    $short = count($ids) > 1
        ? '[zbmedia ids="' . implode(',', $ids) . '" playlist="1"]'
        : '[zbmedia id="' . $ids[0] . '"]';
    $body = '';
    if ($title !== '') {
        $body .= '<p>' . zbmedia_h($title) . '</p>' . "\n";
    }
    if ($intro !== '') {
        $body .= '<p>' . nl2br(zbmedia_h($intro)) . '</p>' . "\n";
    }
    $body .= $short . "\n";
    if ($mode === 'rich') {
        $body .= '<p>本页影音资源受防盗链保护，播放链接实时签发，请勿盗链。</p>' . "\n";
    }
    return $body;
}
