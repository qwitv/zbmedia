/* ZBMedia 后台交互脚本（无第三方依赖） */
(function () {
  'use strict';
  if (!window.ZBMEDIA) { return; }
  const API = window.ZBMEDIA.api, PLUGIN = window.ZBMEDIA.plugin, CSRF = window.ZBMEDIA.csrf;
  const $ = function (id) { return document.getElementById(id); };

  function post(doName, data, cb) {
    let fd = new FormData();
    fd.append('do', doName);
    fd.append('csrfToken', CSRF);
    if (data) {
      for (let k in data) { if (data.hasOwnProperty(k)) { fd.append(k, data[k]); } }
    }
    let xhr = new XMLHttpRequest();
    xhr.open('POST', API, true);
    xhr.onreadystatechange = function () {
      if (xhr.readyState !== 4) { return; }
      let r = null;
      try { r = JSON.parse(xhr.responseText); } catch (e) {}
      if (!r) { cb({ code: 1, msg: '服务器返回异常（HTTP ' + xhr.status + '）', data: null }); return; }
      cb(r);
    };
    xhr.send(fd);
  }

  function upload(input, kind, cb) {
    if (!input || !input.files || !input.files[0]) { cb({ code: 1, msg: '请先选择文件' }); return; }
    let fd = new FormData();
    fd.append('do', 'upload');
    fd.append('kind', kind);
    fd.append('csrfToken', CSRF);
    fd.append('file', input.files[0]);
    let xhr = new XMLHttpRequest();
    xhr.open('POST', API, true);
    xhr.onreadystatechange = function () {
      if (xhr.readyState !== 4) { return; }
      let r = null;
      try { r = JSON.parse(xhr.responseText); } catch (e) {}
      cb(r || { code: 1, msg: '上传返回异常（HTTP ' + xhr.status + '）' });
    };
    xhr.send(fd);
  }

  function copyText(text, btn) {
    let done = function () {
      if (!btn) { return; }
      let old = btn.textContent; btn.textContent = '已复制';
      setTimeout(function () { btn.textContent = old; }, 1500);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, function () { fallback(text, done); });
    } else { fallback(text, done); }
    function fallback(t, d) {
      let i = document.createElement('textarea');
      i.value = t; i.style.position = 'fixed'; i.style.opacity = '0';
      document.body.appendChild(i); i.select();
      try { document.execCommand('copy'); d(); } catch (e) { alert('复制失败，请手动选中文本复制'); }
      document.body.removeChild(i);
    }
  }

  function selectedIds() {
    let sel = $('zbmPubIds'), out = [];
    if (!sel) { return out; }
    for (let i = 0; i < sel.options.length; i++) {
      if (sel.options[i].selected) { out.push(sel.options[i].value); }
    }
    return out;
  }

  function shortCode(ids) {
    if (!ids.length) { return ''; }
    let w = ($('zbmCodeWidth') || {}).value || '', h = ($('zbmCodeHeight') || {}).value || '', t = ($('zbmCodeTitle') || {}).value || '';
    let s = '[zbmedia ' + (ids.length > 1 ? 'ids="' + ids.join(',') + '" playlist="1"' : 'id="' + ids[0] + '"');
    if (w && w !== '100%') { s += ' width="' + w.replace(/"/g, '') + '"'; }
    if (h) { s += ' height="' + h.replace(/"/g, '') + '"'; }
    if (t) { s += ' title="' + t.replace(/"/g, '&quot;') + '"'; }
    return s + ']';
  }

  function shareUrl(ids, embed) {
    if (!ids.length) { return ''; }
    let u = PLUGIN + 'share.php?' + (ids.length > 1 ? 'ids=' + ids.join(',') : 'm=' + ids[0]);
    if (embed) { u += '&embed=1'; }
    return u;
  }

  function postContent(ids) {
    let short = shortCode(ids);
    let body = short ? short + '\n' : '';
    if ($('zbmPostRich') && $('zbmPostRich').checked) {
      body += '<p>本页影音资源受防盗链保护，播放链接实时签发，请勿盗链。</p>\n';
    }
    return body;
  }

  function genCode() {
    let ids = selectedIds();
    if (!ids.length) { alert('请先选择媒体'); return; }
    let short = shortCode(ids);
    $('zbmOutShort').value = short;
    $('zbmOutShare').value = shareUrl(ids, false);
    $('zbmOutIframe').value = '<iframe src="' + shareUrl(ids, true) + '" width="100%" height="520" frameborder="0" allowfullscreen="allowfullscreen" scrolling="no"></iframe>';
    let sel = $('zbmPubIds');
    if ($('zbmPostTitle') && !$('zbmPostTitle').value && sel) {
      for (let i = 0; i < sel.options.length; i++) {
        if (sel.options[i].selected) {
          $('zbmPostTitle').value = sel.options[i].text.replace(/^#\d+\s*·\s*/, '').replace(/\s*\([^)]*\)\s*$/, '').trim();
          break;
        }
      }
    }
    $('zbmPostContent').value = postContent(ids);
  }

  function ready(fn) {
    if (document.readyState !== 'loading') { fn(); }
    else { document.addEventListener('DOMContentLoaded', fn); }
  }

  ready(function () {

    /* 媒体库：全选 / 批量删除 / 单行删除 */
    let all = $('zbmCheckAll');
    if (all) {
      all.onchange = function () {
        let list = document.getElementsByClassName('zbm-rowchk');
        for (let i = 0; i < list.length; i++) { list[i].checked = all.checked; }
      };
    }
    let batchForm = $('zbmBatchForm');
    if (batchForm) {
      batchForm.onsubmit = function (e) {
        if (!$('zbmAgree') || !$('zbmAgree').checked) { alert('请先勾选「我已确认」'); e.preventDefault(); return false; }
        if (!confirm('确定删除所选媒体记录？此操作不可撤销。')) { e.preventDefault(); return false; }
        return true;
      };
    }
    let dels = document.getElementsByClassName('zbm-del');
    for (let d = 0; d < dels.length; d++) {
      dels[d].onclick = function () {
        let id = this.getAttribute('data-id'), title = this.getAttribute('data-title');
        if (!confirm('确定删除「' + title + '」(#' + id + ')？')) { return; }
        $('zbmDelId').value = id;
        let f = $('zbmDelForm');
        if (confirm('是否同时删除该媒体的本地文件？\n「确定」= 同时删除文件，「取消」= 仅删除记录')) {
          let u = f.querySelector('input[name="unlink"]');
          if (u) { u.checked = true; }
        }
        f.submit();
      };
    }

    /* 编辑媒体：来源切换、上传 */
    let src = $('zbmSource');
    function toggleSource() {
      if (!src) { return; }
      let isLocal = src.value === 'local';
      let isDirect = src.value === 'remote-direct';
      $('zbmLocalBox').style.display = isLocal ? '' : 'none';
      $('zbmRemoteBox').style.display = isLocal ? 'none' : '';
      let tip = $('zbmRemoteTip');
      if (tip) {
        tip.textContent = isDirect
          ? '直跳模式：签名鉴权后由 stream.php 302 到源站，不占用本站带宽，但源站真实地址会暴露给访客，且服务器限速/下载控制对跳转后的流量无效。'
          : '仅支持 http/https；默认禁止内网地址。代理模式下由本站转发，不暴露源站地址。';
      }
    }
    if (src) { src.onchange = toggleSource; toggleSource(); }

    let upBtn = $('zbmUploadBtn');
    if (upBtn) {
      upBtn.onclick = function () {
        let tip = $('zbmFileTip'); tip.textContent = '上传中…';
        upload($('zbmFile'), 'media', function (r) {
          if (r.code !== 0) { tip.textContent = r.msg; alert(r.msg); return; }
          $('zbmFileName').value = r.data.file;
          if ($('zbmSize')) { $('zbmSize').value = r.data.size; }
          if ($('zbmMime')) { $('zbmMime').value = r.data.mime; }
          tip.textContent = '已上传：' + r.data.file + ' (' + Math.round(r.data.size / 1024) + ' KB)';
        });
      };
    }
    let coverBtn = $('zbmCoverBtn');
    if (coverBtn) {
      coverBtn.onclick = function () {
        upload($('zbmCoverFile'), 'cover', function (r) {
          if (r.code !== 0) { alert(r.msg); return; }
          $('zbmCover').value = r.data.url;
          alert('封面已上传');
        });
      };
    }

    /* 复制按钮 */
    let copies = document.getElementsByClassName('zbm-copy');
    for (let c = 0; c < copies.length; c++) {
      copies[c].onclick = function () {
        let el = $(this.getAttribute('data-target'));
        if (el && el.value) { copyText(el.value, this); }
      };
    }

    /* 生成发布 */
    if ($('zbmGenCode')) {
      $('zbmGenCode').onclick = genCode;
      genCode();
      $('zbmPubIds').onchange = genCode;
      let rich = $('zbmPostRich');
      if (rich) { rich.onchange = function () { $('zbmPostContent').value = postContent(selectedIds()); }; }
    }
    let genToken = $('zbmGenToken');
    if (genToken) {
      genToken.onclick = function () {
        let ids = selectedIds();
        if (!ids.length) { alert('请先选择媒体'); return; }
        $('zbmTokenMsg').textContent = '正在生成…';
        post('token', { id: ids[0], expire: $('zbmTokenExpire').value || 3600 }, function (r) {
          if (r.code !== 0) { $('zbmTokenMsg').textContent = r.msg; return; }
          $('zbmOutToken').value = r.data.url;
          $('zbmTokenMsg').textContent = '有效 ' + r.data.expire + ' 秒。' + (r.data.note || '');
        });
      };
    }
    let doPublish = $('zbmDoPublish');
    if (doPublish) {
      doPublish.onclick = function () {
        let ids = selectedIds();
        let content = $('zbmPostContent').value;
        if (!ids.length || !content) { alert('请先选择媒体并生成代码'); return; }
        let title = $('zbmPostTitle').value;
        if (!title) { alert('请填写文章标题'); return; }
        doPublish.disabled = true;
        $('zbmPublishMsg').textContent = '正在发布…';
        post('publish', {
          title: title,
          content: content,
          intro: $('zbmPostIntro').value,
          cateid: $('zbmPostCate').value,
          draft: $('zbmPostDraft').checked ? 1 : 0
        }, function (r) {
          doPublish.disabled = false;
          if (r.code !== 0) { $('zbmPublishMsg').textContent = '失败：' + r.msg; return; }
          $('zbmPublishMsg').innerHTML = '发布成功！<a href="' + r.data.url + '" target="_blank" rel="noopener">查看文章</a>';
        });
      };
    }

    /* 配置：重置密钥 / 清空数据 */
    let reset = $('zbmResetSecret');
    if (reset) {
      reset.onclick = function () {
        if (!confirm('重置后所有已签发的播放链接立即失效，访客需刷新页面。确定继续？')) { return; }
        post('secret_reset', {}, function (r) { alert(r.msg); if (r.code === 0) { location.reload(); } });
      };
    }
    let wipe = $('zbmWipe');
    if (wipe) {
      wipe.onclick = function () {
        if (!confirm('警告：将清空所有媒体记录与日志，且不可恢复。确定继续？')) { return; }
        let withFiles = confirm('是否同时删除本地媒体文件？\n「确定」= 删除文件，「取消」= 保留文件');
        post('wipe', { with_files: withFiles ? 1 : 0 }, function (r) { alert(r.msg); if (r.code === 0) { location.reload(); } });
      };
    }

    /* 日志 */
    let clearLogs = $('zbmClearLogs');
    if (clearLogs) {
      clearLogs.onclick = function () {
        if (!confirm('确定清空全部访问日志？')) { return; }
        post('log_clear', {}, function (r) { alert(r.msg); if (r.code === 0) { location.reload(); } });
      };
    }
  });
})();
