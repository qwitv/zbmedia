# ZBMedia · 影音中心（Z-BlogPHP 视频音乐插件）

ZBMedia 是面向 Z-BlogPHP 的视频 / 音乐播放插件。它把真实媒体地址藏在带 HMAC 签名的 `stream.php` 后面，提供时效、设备、IP/UA、Referer、会员等级等多层防盗链能力，同时内置媒体库、后台管理、编辑器插入、短代码、独立分享页和一键发布文章。

- 插件 ID：`zbmedia`
- 当前版本：`1.0.8`
- 适配：Z-BlogPHP 1.7+
- PHP：5.6+
- 安装包：`zbmedia-v1.0.8.zip`

---

## 1. 功能概览

### 1.1 防盗链

- HMAC-SHA256 签名：媒体 ID、签发时间、过期时间、随机数、授权位、访客标识等均参与签名，参数被改动即拒绝。
- 实时签发：访客打开文章页时才生成播放地址，浏览器只看到 `stream.php?...`，本地 / 远程真实地址不暴露。
- 时效控制：默认链接有效期 7200 秒，过期需刷新页面重新签发；短代码可用 `expire` 单独缩短。
- 设备 Cookie 绑定（默认）：链接绑定访客浏览器，手机 WiFi / 4G 切换不会 403；复制到其它设备或浏览器仍然失效。
- IP / UA 绑定（可选）：关闭设备绑定后生效，适合更严格的场景。
- Referer 黑白名单：支持 `*.example.com` 通配符，可配置是否允许空 Referer。
- 一次性令牌（Nonce）：可选，防链接重放；与 CDN 缓存、Range 分段请求冲突时应关闭。
- 会员等级：按登录用户等级写入授权位，流入口二次校验。
- 拒绝策略：403 提示页 / 302 跳转 / 1×1 透明图片三选一，拦截写入日志。
- 防下载：默认拒绝 `?d=1` 下载请求，播放器带 `nodownload`。
- 限速：可按单连接 KB/s 限制传输速度，降低被批量拖库风险。
- 防 SSRF：远程源默认只允许公网 http/https，内网地址需手动开启。

### 1.2 媒体与播放

- 媒体库使用 JSON + 文件锁存储，无需新建数据库表。
- 支持本地上传、远程 URL 服务器反向代理、远程 URL 302 直跳三种来源。
- 支持视频 / 音频、播放列表、封面、歌手 / 副标题、分类、标签、简介、排序、上下架。
- 完整支持 HTTP Range / 206 分段请求，可拖动进度条、边下边播。
- HLS / m3u8：自动重写分片、子列表和密钥地址为带签名的本地代理地址；播放优先使用插件自带 `hls.min.js`。
- 响应式播放器：默认 16:9，可用 `ratio` 覆盖；`height` 只作为最大高度上限，避免手机端播放器过高。
- 微信 / QQ 内置浏览器与 iOS Safari 已启用 X5 / `playsinline` 内联播放参数。
- 支持深色 / 浅色主题、水印、自动播放、循环、右键菜单禁用等。

### 1.3 后台与发布

- 后台左侧单一入口「影音中心」，顶部快捷操作与页内 TAB 联动高亮。
- 功能页：插件概览、媒体库、添加 / 编辑媒体、生成发布、参数设置、播放日志、使用说明。
- 文章编辑页提供「插入影音媒体」按钮，可搜索媒体并插入短代码到正文光标处。
- 生成发布页可输出：短代码、分享页链接、iframe 嵌入代码、临时直链。
- 可一键创建文章并发布 / 存草稿，自动写入播放器短代码。
- CSRF 校验、root 权限校验；停用插件默认保留配置与媒体数据。

---

## 2. 安装

1. 将源码中的 `zbmedia` 目录上传到站点 `zb_users/plugin/` 下，最终路径应为：

   ```text
   zb_users/plugin/zbmedia/
   ```

2. 在 Z-BlogPHP 后台「插件管理」启用「影音管家 · 防盗链播放器」。

3. 确认以下目录可写：

   ```text
   zb_users/plugin/zbmedia/data/
   zb_users/plugin/zbmedia/media/
   zb_users/plugin/zbmedia/publish/
   ```

4. 首次启用会自动生成签名密钥、`data/config.php` 和空的 `data/media.json`。建议进入「影音中心 → 参数设置」检查并保存一次配置，使运行配置同步到 `data/config.php`。

5. 如果使用 Nginx，按第 7 节配置目录保护；Apache 下 `data/` 与 `media/` 自带 `.htaccess` 保护。

6. 若站点使用 CDN，请将 `stream.php` 和 `share.php` 设置为不缓存，避免访客拿到别人的签名。

---

## 3. 后台使用

进入后台左侧菜单「影音中心」后：

| 页面 | 作用 |
| --- | --- |
| 插件概览 | 查看媒体数量、今日播放 / 拦截、目录权限、签名状态等 |
| 媒体库 | 搜索、筛选、编辑、预览、删除、批量删除媒体 |
| 添加 / 编辑媒体 | 上传本地文件、填写远程 URL、设置封面与播放参数 |
| 生成发布 | 生成短代码、分享页、iframe、临时直链，或一键发布文章 |
| 参数设置 | 配置签名、Referer、限速、播放器、日志、拒绝策略等 |
| 播放日志 | 按日期查看最近 500 条播放 / 拦截记录，可清空日志 |
| 使用说明 | 后台内置的安装、短代码、防盗链与常见问题说明 |

`settings.php` 保留为兼容入口，访问时会跳转到 `main.php?act=config`。

---

## 4. 添加媒体

在「添加 / 编辑媒体」页，来源方式有三种：

| 来源方式 | 行为 | 适用场景 | 注意 |
| --- | --- | --- | --- |
| 本地上传（推荐） | 文件上传到 `media/`，只能通过签名接口输出 | 自有文件、最高隐藏性 | 需要目录可写 |
| 远程 URL（服务器反向代理） | 由本站 curl 转发，隐藏源站地址 | 对象存储 / 第三方源，希望隐藏真实 URL | 占用本站带宽；源站需允许回源 |
| 远程 URL（取消服务器反向代理，302 直跳） | 鉴权通过后 302 跳到源站 | 希望节省本站带宽 | 源站地址会暴露；限速 / 禁下载只在跳转前生效 |

远程源默认拒绝内网地址（防 SSRF）。如确有内网资源需求，可在「参数设置」中开启 `allow_private_url`，但请评估风险。

---

## 5. 短代码

### 5.1 基本写法

```text
[zbmedia id="1"]
[zbmedia ids="1,2,3" playlist="1"]
[zbvideo src="https://example.com/video.mp4"]
[zbaudio src="https://example.com/audio.mp3"]
[zbmedia id="1" expire="1800"]
```

### 5.2 参数

| 参数 | 示例 | 说明 |
| --- | --- | --- |
| `id` | `id="1"` | 媒体库 ID |
| `ids` | `ids="1,2,3"` | 多个 ID，配合 `playlist="1"` 生成播放列表 |
| `src` | `src="https://..."` | `zbvideo` / `zbaudio` 的内联远程地址，需后台开启直链短代码 |
| `width` | `width="100%"` | 播放器最大宽度 |
| `height` | `height="480"` | 播放器最大高度，留空 / `auto` 表示不限制 |
| `ratio` | `ratio="4:3"` | 视频宽高比，支持 `16:9`、`4:3`、`1:1`、`9:16` 或自定义 `x:y` |
| `theme` | `theme="light"` | 播放器主题：`dark` / `light` |
| `autoplay` | `autoplay="1"` | 自动播放（浏览器会要求静音） |
| `loop` | `loop="1"` | 循环播放 |
| `poster` | `poster="封面URL"` | 覆盖媒体封面 |
| `title` | `title="自定义标题"` | 覆盖播放器标题 |
| `expire` | `expire="1800"` | 本次链接有效期，不能超过后台设定值 |

短代码解析器已兼容富文本编辑器写入的弯引号 `“ ”`、全角引号 `＂` 和 `&quot;` / `&#34;` 实体；文章编辑页插入时按纯文本写入，避免引号被改写。

---

## 6. 生成与发布

「生成发布」页提供四种输出：

- **短代码**：粘贴到文章正文，前台渲染播放器并实时签发链接。
- **分享页链接**：`share.php?m=<id>`，适合微信 / QQ 等外部分享；受会员等级限制的媒体不允许通过分享页播放。
- **iframe 嵌入代码**：嵌入分享页。
- **临时直链**：不绑定 IP/UA，有效期受「临时直链最大有效期」限制，仅供调试或短期投放，请勿外传。

一键发布可指定标题、分类、摘要，并选择直接发布或存为草稿。

---

## 7. Nginx 保护规则（强烈建议）

将以下规则放入 Nginx `server` 段：

```nginx
location ~* ^/zb_users/plugin/zbmedia/(data|media)/ {
    deny all;
    return 404;
}

location ~* ^/zb_users/upload/.*\.(mp4|m4v|webm|mov|flv|mkv|ts|mp3|m4a|aac|wav|ogg|flac)(\?|$) {
    deny all;
    return 404;
}
```

同时建议：

```nginx
location ~* /zb_users/plugin/zbmedia/(stream|share)\.php {
    proxy_buffering off;
    gzip off;
}
```

CDN 场景中，`stream.php` 必须回源，不能缓存带签名参数的响应。

---

## 8. 配置说明

所有配置在「影音中心 → 参数设置」中修改，保存后同步写入 `zbmedia/data/config.php`。

| 分组 | 关键配置 | 默认值 | 说明 |
| --- | --- | --- | --- |
| 基础 / 密钥 | `expire` | 7200 | 播放链接有效期（秒） |
| 基础 / 密钥 | `clock_skew` | 300 | 时钟容差（秒） |
| 基础 / 密钥 | `cdn_domain` | 空 | CDN 加速域名，留空用本站 |
| 基础 / 密钥 | `cors` | `*` | HLS 跨域允许来源 |
| 防盗链 | `enable_sign` | 开启 | HMAC 签名校验总开关 |
| 防盗链 | `device_bind` | 开启 | 设备 Cookie 绑定，手机切网兼容 |
| 防盗链 | `bind_ip` / `bind_ua` | 开启 | 仅在设备绑定关闭时作为兜底生效 |
| 防盗链 | `nonce_once` | 关闭 | 一次性令牌；与 Range / CDN 冲突时关闭 |
| 防盗链 | `check_referer` | 开启 | Referer 校验 |
| 防盗链 | `allow_empty_referer` | 开启 | 兼容微信 / App / 隐私模式 |
| 防盗链 | `auth_level` | 0 | 最低播放权限：游客 / 登录 / 作者 / 管理员 |
| 传输 | `rate_limit` | 0 | 单连接限速 KB/s，0 不限速 |
| 传输 | `allow_download` | 关闭 | 是否允许 `?d=1` 下载 |
| 传输 | `allow_temp_link` | 开启 | 是否允许后台生成临时直链 |
| 传输 | `temp_max` | 86400 | 临时直链最大有效期（秒） |
| 传输 | `remote_proxy` | 开启 | 远程源默认走反向代理 |
| 传输 | `allow_inline_src` | 开启 | 是否允许 `src` 直链短代码 |
| 传输 | `allow_private_url` | 关闭 | 是否允许远程源为内网地址 |
| 传输 | `trust_proxy` | 关闭 | 是否信任 `X-Forwarded-For` |
| 播放器 | `player_theme` | dark | 深色 / 浅色 |
| 播放器 | `video_ratio` | 16:9 | 默认视频比例 |
| 播放器 | `video_height` | 480 | 最大高度上限 |
| 播放器 | `hls_js` | jsDelivr 地址 | hls.js 回退地址，插件自带本地库优先 |
| 播放器 | `share_watermark` | 开启 | 显示水印 |
| 播放器 | `share_enable` | 开启 | 启用独立分享页 |
| 播放器 | `parse_intro` | 关闭 | 列表页摘要解析短代码 |
| 日志 | `log_enable` | 开启 | 记录访问日志 |
| 日志 | `log_days` | 14 | 日志保留天数 |
| 日志 | `deny_mode` | 403 | 拒绝时返回 403 / 302 / 透明图片 |

重置签名密钥会使所有已签发链接立即失效。清空全部数据会重置媒体库、日志与运行配置，请谨慎操作。

---

## 9. 目录结构

```text
zbmedia/
├── plugin.xml              插件元数据
├── include.php             插件注册与钩子
├── core.php                核心库：配置、签名、媒体库、播放器、日志
├── function.php            前台过滤、短代码、后台菜单、编辑器插入、发布
├── main.php                后台「影音中心」主页
├── admin_ui.php            后台配置表单
├── api.php                 后台 JSON 接口（root + CSRF）
├── stream.php              签名鉴权与流输出入口
├── share.php               独立分享播放页
├── settings.php            旧设置页兼容跳转
├── css/
│   ├── admin.css
│   └── player.css
├── script/
│   ├── admin.js
│   ├── player.js
│   └── hls.min.js
├── data/                   运行配置、媒体 JSON、日志、Nonce
│   └── .htaccess
├── media/                  本地媒体文件
│   └── .htaccess
├── publish/                生成内容目录
├── logo.png
└── zbignore.txt
```

数据文件：

- `data/config.php`：独立运行配置，直接访问只返回空白，不泄露内容。
- `data/media.json`：媒体库记录，使用文件锁避免并发写坏。
- `data/logs/YYYY-MM-DD.log`：访问与拦截日志。
- `data/nonce/*.tok`：一次性令牌标记，过期自动清理。

---

## 10. 常见问题

**Q：手机切换 WiFi / 4G 后 403？**  
默认使用设备 Cookie 绑定，不应因切网失效。若仍异常，请确认未开启「一次性令牌」、`stream.php` 未被 CDN 缓存，且未手动改成 IP 绑定。

**Q：播放器太高 / 比例不协调？**  
默认 16:9 自适应，`height` 只是最大高度。可用 `ratio="4:3"` 或后台「视频宽高比」调整。

**Q：m3u8 不能播放？**  
确认源站允许跨域；本插件会重写 m3u8 分片地址为签名代理地址。本地 m3u8 需把列表和全部分片（`.ts` / `.m4s` / `.key`）一并放到 `media/`，并保持列表中引用的文件名一致。

**Q：视频不能拖动进度条？**  
确认 `stream.php` 没有被 gzip 或缓存代理处理；Nginx 可关闭 `proxy_buffering`，或改用本地文件来源。

**Q：短代码里的引号变成中文引号？**  
解析器已兼容弯引号、全角引号和 HTML 实体；刷新文章页即可，无需手动改短代码。

**Q：列表页不显示播放器？**  
在「参数设置」开启「列表页解析摘要中的短代码」，或让主题列表模板输出完整 `Content`。

**Q：远程 URL 302 直跳有什么风险？**  
访客最终会看到源站真实地址，且本站限速 / 禁下载只对跳转前生效。需要隐藏源地址时请使用反向代理模式。

---

## 11. 开发与校验

仓库提供统一 lint 入口，本地与 CI 使用同一脚本：

```bash
bash _build/lint.sh
```

检查内容包括：

1. 所有 PHP 文件 `php -l` 语法检查。
2. `admin.js`、`player.js`、`hls.min.js` 与 PHP 内联脚本 `node --check`。
3. `plugin.xml` XML 结构校验。
4. 插件内部函数 / 文件 / 版本一致性检查。

GitHub Actions 配置文件为 `.github/workflows/lint.yml`，推送或 PR 时自动运行。

打包时请确保 ZIP 内保留完整 `zbmedia/` 目录结构，尤其是 `data/.htaccess`、`media/.htaccess` 与 `script/hls.min.js`。

---

## 12. 版本记录

### 1.0.8

- 补齐构建 / lint 脚本与 GitHub Actions。
- 统一 PHP 函数前缀与 JS 变量声明，移除遗留 `var`。
- 调整后台 echo 片段与样式组织，减少内联样式。
- 完整支持远程 URL 302 直跳、HLS 分片签名、短代码引号兼容。
- 播放器改为响应式比例，优化手机端播放与 X5 内联播放。
- 后台统一为「影音中心」单入口，TAB 化概览 / 媒体 / 发布 / 日志 / 说明 / 设置。
