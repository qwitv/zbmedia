<?php
/**
 * ZBMedia 后台表单 UI（main.php 与 settings.php 共用）
 */
if (!defined('ZBP_PATH')) {
    exit;
}
if (defined('ZBMEDIA_ADMIN_UI_LOADED')) {
    return;
}
define('ZBMEDIA_ADMIN_UI_LOADED', true);

function zbmedia_field_text($c, $key, $label, $hint, $placeholder)
{
    $name = zbmedia_h($key);
    $value = zbmedia_h($c[$key]);
    $label = zbmedia_h($label);
    $hint = zbmedia_h($hint);
    $placeholder = zbmedia_h($placeholder);
    echo <<<HTML
<div class="zbm-field"><label>{$label}</label><input type="text" class="zbm-input" name="{$name}" value="{$value}" placeholder="{$placeholder}" /><div class="zbm-hint">{$hint}</div></div>
HTML;
}

function zbmedia_field_num($c, $key, $label, $hint)
{
    $name = zbmedia_h($key);
    $value = zbmedia_h($c[$key]);
    $label = zbmedia_h($label);
    $hint = zbmedia_h($hint);
    echo <<<HTML
<div class="zbm-field"><label>{$label}</label><input type="number" class="zbm-input zbm-short" name="{$name}" value="{$value}" /><div class="zbm-hint">{$hint}</div></div>
HTML;
}

function zbmedia_field_check($c, $key, $label, $hint)
{
    $name = zbmedia_h($key);
    $checked = !empty($c[$key]) ? ' checked="checked"' : '';
    $label = zbmedia_h($label);
    $hint = zbmedia_h($hint);
    echo <<<HTML
<div class="zbm-field zbm-check"><label><input type="checkbox" name="{$name}" value="1"{$checked} /> {$label}</label><div class="zbm-hint">{$hint}</div></div>
HTML;
}

function zbmedia_field_area($c, $key, $label, $hint)
{
    $name = zbmedia_h($key);
    $value = zbmedia_h($c[$key]);
    $label = zbmedia_h($label);
    $hint = zbmedia_h($hint);
    echo <<<HTML
<div class="zbm-field"><label>{$label}</label><textarea class="zbm-input" name="{$name}" rows="3">{$value}</textarea><div class="zbm-hint">{$hint}</div></div>
HTML;
}

function zbmedia_field_select($c, $key, $label, $hint, $options)
{
    $name = zbmedia_h($key);
    $label = zbmedia_h($label);
    $hint = zbmedia_h($hint);
    $html = "<div class=\"zbm-field\"><label>{$label}</label><select class=\"zbm-input zbm-short\" name=\"{$name}\">";
    foreach ($options as $v => $t) {
        $val = zbmedia_h($v);
        $text = zbmedia_h($t);
        $selected = (string) $c[$key] === (string) $v ? ' selected="selected"' : '';
        $html .= "<option value=\"{$val}\"{$selected}>{$text}</option>";
    }
    $html .= "</select><div class=\"zbm-hint\">{$hint}</div></div>";
    echo $html;
}

function zbmedia_field_csrf()
{
    global $zbp;
    $token = method_exists($zbp, 'GetCSRFToken') ? zbmedia_h($zbp->GetCSRFToken()) : '';
    echo <<<HTML
<input type="hidden" name="csrfToken" value="{$token}" />
HTML;
}

/** 渲染参数设置表单；$formAction 决定提交回管理页还是独立设置页 */
function zbmedia_render_config_form($c, $formAction)
{
    ?>
    <form method="post" action="<?php echo zbmedia_h($formAction); ?>">
      <?php zbmedia_field_csrf(); ?>
      <input type="hidden" name="do" value="save_config" />
      <div class="zbm-grid">
        <div class="zbm-card">
          <div class="zbm-card-title">基础 / 密钥</div>
          <div class="zbm-field"><label>签名密钥（Secret）</label>
            <input type="text" class="zbm-input" value="<?php echo zbmedia_h($c['secret']); ?>" readonly />
            <div class="zbm-hint">自动生成并保存在 data/config.php。重置后所有已签发链接立即失效。</div></div>
          <?php
          zbmedia_field_num($c, 'expire', '播放链接有效期（秒）', '访客打开页面时实时签发，过期后必须刷新页面；默认 7200。');
          zbmedia_field_num($c, 'clock_skew', '时钟容差（秒）', '允许客户端与服务器之间的时间偏差，默认 300。');
          zbmedia_field_text($c, 'cdn_domain', 'CDN 加速域名', '留空使用本站域名；填写如 https://cdn.example.com，需把 /zb_users/plugin/zbmedia/ 回源到主站。', '留空');
          zbmedia_field_text($c, 'cors', 'CORS 允许来源', 'HLS(m3u8) 跨域播放需要；填 * 或具体域名，留空则不输出 CORS 头。', '*');
          zbmedia_field_text($c, 'site_domains', '本站域名（自动填充）', 'Referer 白名单的基础项，多个用逗号分隔。', 'example.com');
          zbmedia_field_text($c, 'site_name', '站点名称', '用于水印文字与拒绝页显示。', '我的站点');
          ?>
        </div>
        <div class="zbm-card">
          <div class="zbm-card-title">防盗链核心</div>
          <?php
          zbmedia_field_check($c, 'enable_sign', '启用 HMAC-SHA256 签名校验', '强烈建议开启；关闭后仅校验时效，安全性大幅降低。');
          zbmedia_field_check($c, 'device_bind', '手机兼容 · 设备 Cookie 绑定', '推荐开启：链接绑定访客浏览器而非 IP，手机 WiFi/4G 切换也能播放；复制到其它设备仍会失效。关闭后使用下面的 IP/UA 绑定。');
          zbmedia_field_check($c, 'bind_ip', '签名绑定访客 IP', '仅在关闭设备 Cookie 绑定时生效；链接转发到其它网络环境即失效。');
          zbmedia_field_check($c, 'bind_ua', '签名绑定 User-Agent', '仅在关闭设备 Cookie 绑定时生效；链接在其它浏览器 / 下载工具中打开即失效。');
          zbmedia_field_check($c, 'nonce_once', '一次性令牌（防重放）', '每个链接仅允许首次请求；与 CDN 缓存 / Range 分段请求冲突时请关闭。');
          zbmedia_field_check($c, 'check_referer', '校验 Referer', '校验来源页面域名，拦截直接外链。');
          zbmedia_field_check($c, 'allow_empty_referer', '允许空 Referer', '兼容 App、微信内置浏览器与隐私模式；关闭会更严格但可能误伤。');
          zbmedia_field_area($c, 'allowed_domains', '允许的来源域名', '逗号分隔，支持 *.example.com；留空则仅允许本站域名。');
          zbmedia_field_area($c, 'denied_domains', '拒绝的来源域名', '命中即返回 403，优先级高于允许列表。');
          zbmedia_field_select($c, 'auth_level', '最低会员等级', '在文章页渲染时判定，签名中携带授权位，stream.php 二次校验。', array(
              '0' => '0 · 所有人可播放', '1' => '1 · 登录用户', '2' => '2 · 作者及以上', '3' => '3 · 管理员',
          ));
          ?>
        </div>
        <div class="zbm-card">
          <div class="zbm-card-title">传输 / 下载控制</div>
          <?php
          zbmedia_field_num($c, 'rate_limit', '单连接限速（KB/s）', '0 表示不限速；用于防止被批量拖库。');
          zbmedia_field_check($c, 'allow_download', '允许 ?d=1 下载', '开启后后台可生成带附件头的下载直链。');
          zbmedia_field_check($c, 'allow_temp_link', '允许后台生成临时直链', '临时直链不绑定 IP/UA，用于调试或外部投放。');
          zbmedia_field_num($c, 'temp_max', '临时直链最大有效期（秒）', '默认 86400，防止生成永久外链。');
          zbmedia_field_check($c, 'remote_proxy', '远程源反向代理（全局默认）', '由本站转发远程媒体并隐藏真实地址；关闭则 302 直跳（会暴露源地址）。单个媒体可在添加/编辑页选「远程 URL（取消服务器反向代理）」覆盖此设置。');
          zbmedia_field_check($c, 'allow_inline_src', '允许 [zbvideo src=...] 直链短代码', '内联远程地址会被编码进签名载荷，不可篡改；关闭后只能用媒体库 ID。');
          zbmedia_field_check($c, 'allow_private_url', '允许远程源为内网地址', '存在 SSRF 风险，仅在内网资源确有需要时开启。');
          zbmedia_field_check($c, 'trust_proxy', '信任 X-Forwarded-For', '站点位于反向代理 / CDN 之后时开启，否则 IP 绑定会取到代理 IP。');
          zbmedia_field_check($c, 'debug', '调试模式', '向远程源附带额外 Referer 信息（一般保持关闭）。');
          ?>
        </div>
        <div class="zbm-card">
          <div class="zbm-card-title">播放器 / 分享页</div>
          <?php
          zbmedia_field_select($c, 'player_theme', '播放器主题', '深色 / 浅色外观。', array('dark' => '深色', 'light' => '浅色'));
          zbmedia_field_check($c, 'autoplay', '默认自动播放', '浏览器策略要求静音自动播放，视频会自动加 muted。');
          zbmedia_field_check($c, 'loop', '默认循环播放', '对单个媒体生效。');
          zbmedia_field_select($c, 'video_ratio', '视频宽高比', '播放器按此比例自适应宽度，手机窄屏不会被拉高；短代码可用 ratio="4:3" 单独指定。', array(
              '16:9' => '16:9 · 宽屏（推荐）', '4:3' => '4:3 · 标准', '1:1' => '1:1 · 方形', '9:16' => '9:16 · 竖屏',
          ));
          zbmedia_field_text($c, 'video_height', '视频最大高度', '仅限制上限，不影响比例；可填 480 / 480px，留空或 auto 表示不限制。', '480');
          zbmedia_field_text($c, 'hls_js', 'hls.js 地址', '播放 m3u8 时动态加载；可换为自建 CDN 地址。', 'https://cdn.jsdelivr.net/npm/hls.js@1.5.17/dist/hls.min.js');
          zbmedia_field_text($c, 'watermark_text', '水印文字', '留空则使用站点名称；关闭「显示水印」后不显示。', '留空');
          zbmedia_field_select($c, 'watermark_pos', '水印位置', '播放器浮层位置。', array(
              'bottom-right' => '右下', 'bottom-left' => '左下', 'top-right' => '右上', 'top-left' => '左上',
          ));
          zbmedia_field_check($c, 'share_watermark', '显示水印', '在播放器与分享页显示站点水印。');
          zbmedia_field_check($c, 'share_enable', '启用独立分享播放页', '关闭后 share.php 返回 403。');
          zbmedia_field_check($c, 'disable_contextmenu', '禁用播放器右键菜单', '降低直接「另存为」的便利性（不能替代签名防盗链）。');
          zbmedia_field_check($c, 'parse_intro', '列表页解析摘要中的短代码', '若列表模板输出的是摘要且摘要含短代码，请开启。');
          ?>
        </div>
        <div class="zbm-card">
          <div class="zbm-card-title">日志 / 拒绝策略</div>
          <?php
          zbmedia_field_check($c, 'log_enable', '记录访问日志', '记录播放、拒绝、错误等信息到 data/logs/。');
          zbmedia_field_num($c, 'log_days', '日志保留天数', '过期日志在写入时自动清理，默认 14 天。');
          zbmedia_field_select($c, 'deny_mode', '拒绝时返回', '403 页面 / 跳转到指定地址 / 返回 1x1 透明图片。', array(
              '403' => '403 提示页', 'redirect' => '302 跳转', 'image' => '透明图片',
          ));
          zbmedia_field_text($c, 'deny_redirect', '拒绝跳转地址', 'deny_mode 为 302 跳转时生效。', 'https://example.com/');
          ?>
        </div>
      </div>
      <div class="zbm-card zbm-actions">
        <button type="submit" class="zbm-btn primary">保存设置</button>
        <button type="button" class="zbm-btn danger" id="zbmResetSecret">重置签名密钥</button>
        <button type="button" class="zbm-btn danger" id="zbmWipe">清空全部数据</button>
        <span class="zbm-hint">保存后独立运行配置会同步写入 data/config.php，前台立即生效。</span>
      </div>
    </form>
    <?php
}
