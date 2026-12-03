<?php
use Typecho\Widget\Helper\Form\Element\Text;
use Typecho\Widget\Helper\Form\Element\Textarea;
use Typecho\Widget\Helper\Form\Element\Select;
use Typecho\Widget\Helper\Form\Element\Radio;
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

/**
 * 后台「格式化 JSON」按钮的内联脚本。
 *
 * 为什么挂在 description 上而不是 addItem(Layout)：Typecho 1.3 的
 * Element::render() 会把 description 原样输出（允许 HTML），这是唯一
 * 不依赖 Layout 构造签名、也不依赖后台能否加载外部资源的路子。
 * 脚本只为 JSON 文本域插入按钮；Meting 歌单接口不参与格式化。
 *
 * 解析失败时不动原值，只把输入框描红并在旁边说明 —— 避免「点了格式化，
 * 数据被清空」这种最糟的结果。
 */
function sg_admin_json_tools(): string
{
    $names = json_encode([
        'sgSocial',
        'sgProjects',
        'sgProjectList',
        'sgPoster',
        'sgFrontTyping',
    ], JSON_UNESCAPED_SLASHES);

    return <<<HTML
<script>
(function () {
  var fields = {$names};
  var OK = '#646970';
  var BAD = '#d63638';

  function tipOf(el) {
    return document.getElementById('sg-json-tip-' + el.name);
  }

  function format(el) {
    var raw = el.value.trim();
    var tip = tipOf(el);
    if (raw === '') {
      if (tip) { tip.textContent = '当前为空，留空会回落到 dist/data 里的内置示例。'; tip.style.color = OK; }
      el.focus();
      return;
    }
    var data;
    try {
      data = JSON.parse(raw);
    } catch (err) {
      el.style.borderColor = BAD;
      if (tip) { tip.textContent = 'JSON 有语法错误，已保留原内容：' + err.message; tip.style.color = BAD; }
      return;
    }
    el.value = JSON.stringify(data, null, 2);
    el.style.borderColor = '';
    if (tip) { tip.textContent = '已格式化，点「保存设置」后生效。'; tip.style.color = OK; }
  }

  function boot() {
    fields.forEach(function (name) {
      var el = document.querySelector('textarea[name="' + name + '"]');
      if (!el || el.getAttribute('data-sg-json-ready')) { return; }
      el.setAttribute('data-sg-json-ready', '1');

      var wrap = document.createElement('div');
      wrap.style.cssText = 'display:flex;align-items:center;gap:.5rem;margin:.35rem 0 0';

      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-s';
      btn.textContent = '格式化 JSON';
      btn.addEventListener('click', function () { format(el); });

      var tip = document.createElement('span');
      tip.id = 'sg-json-tip-' + name;
      tip.style.cssText = 'font-size:12px;color:' + OK;

      wrap.appendChild(btn);
      wrap.appendChild(tip);
      el.insertAdjacentElement('afterend', wrap);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
</script>
HTML;
}

/**
 * 后台「上传图片」小部件，挂在某个文本域的 description 上。
 *
 * 为什么不用 Typecho 的 Form Element 自己写一个上传控件：
 * 主题设置表单（admin/options-theme.php）没有 enctype="multipart/form-data"，
 * 提交时文件根本到不了 PHP；要支持文件就得接管整个保存流程。
 * 这里走后台自带的 `/action/upload`（Widget\Upload，和写文章页同一个接口）：
 *   选中文件 → fetch 上传 → 接口返回 [url, {...}] → 把 url 写回文本框，
 * 用户再点「保存设置」走原生保存。这样既不碰保存链路，也不改后台表单。
 *
 * 上传地址必须在这里生成：Typecho 的 `_` 令牌是按「生成令牌时的页面地址」
 * 算的，而 protect() 用 Referer 复核 —— 同页面 fetch 天然对得上。
 *
 * 2026-11-13 第二十轮修 bug：以前用 `getRootUrl('/action/upload')` 生成
 * `https://站点/action/upload`，但后台实际入口是 `…/index.php/action/upload`
 * （见 admin/file-upload.php:16 用的就是 `$security->index()`）。
 * 宝塔的 `/{slug}.html` 伪静态不会把裸 `/action/upload` 路由到 index.php，
 * 于是返回 404 的 HTML 页面，前端 `res.json()` 直接抛
 * `Unexpected token '<'` —— 这就是「每日选刊背景图上传失败」的真因。
 * 改用 `getIndex()` 后带上 index.php，两种站点配置都能命中。
 *
 * @param string $field 目标文本域的 name
 */
function sg_admin_upload_tools(string $field): string
{
    $endpoint = '';
    try {
        $endpoint = (string) \Widget\Security::alloc()->getIndex('/action/upload');
    } catch (\Throwable $e) {
        return '';
    }
    if ($endpoint === '') {
        return '';
    }

    $endpointJson = json_encode($endpoint, JSON_UNESCAPED_SLASHES);
    $fieldJson = json_encode($field, JSON_UNESCAPED_SLASHES);

    /* 质量读设置项，越界回落到默认：这个值直接进 canvas.toBlob，
       传 0 或 1.5 都会被浏览器静默当成别的值，不如在这里夹一次。 */
    $quality = (int) sg_opt('sgWallQuality', '82');
    if ($quality < 50 || $quality > 95) {
        $quality = 82;
    }

    /* 附件白名单里没有 webp 时前端必须放弃转码：转出来的 .webp 会被
       Typecho 的 checkFileType 直接拒掉，用户会以为「上传按钮坏了」。
       空数组说明站点没配过类型，按允许处理（与插件 allowsWebp() 一致）。 */
    $webpAllowed = true;
    try {
        $types = (array) \Widget\Options::alloc()->allowedAttachmentTypes;
        $webpAllowed = $types === [] || in_array('webp', $types, true);
    } catch (\Throwable $e) {
        $webpAllowed = true;
    }
    $webpAllowedJson = $webpAllowed ? 'true' : 'false';

    return <<<HTML
<script>
(function () {
  var endpoint = {$endpointJson};
  var field = {$fieldJson};
  var OK = '#646970';
  var BAD = '#d63638';
  var QUALITY = {$quality} / 100;
  var WEBP_ALLOWED = {$webpAllowedJson};
  var MAX_EDGE = 2560;
  var MIN_BYTES = 65536;

  /* 上传前先在浏览器里转 WebP：省的是上传带宽本身，而且插件接管附件时
     服务端看到已是 WebP 就不再编码一次（两次有损只会更糊）。
     GIF 保持原样 —— canvas 只能取第一帧，转了就不是动图了。
     任何一步不支持（老浏览器、透明通道处理失败、转完反而更大）都回退原文件，
     提示文案里不出现「已转 WebP」，用户能看出用的是原图。 */
  function toWebp(file) {
    return new Promise(function (resolve) {
      var fallback = { blob: file, name: file ? file.name : '', note: '' };
      if (!WEBP_ALLOWED) { resolve(fallback); return; }
      if (!file || !file.type || !/^image\/(jpeg|png|bmp)\$/.test(file.type)) { resolve(fallback); return; }
      if (file.size < MIN_BYTES || !window.HTMLCanvasElement) { resolve(fallback); return; }
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () {
        var w = img.naturalWidth || img.width;
        var h = img.naturalHeight || img.height;
        if (!w || !h) { URL.revokeObjectURL(url); resolve(fallback); return; }
        var scale = Math.min(1, MAX_EDGE / Math.max(w, h));
        var canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(w * scale));
        canvas.height = Math.max(1, Math.round(h * scale));
        var ctx = canvas.getContext ? canvas.getContext('2d') : null;
        if (!ctx || !canvas.toBlob) { URL.revokeObjectURL(url); resolve(fallback); return; }
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
        URL.revokeObjectURL(url);
        canvas.toBlob(function (blob) {
          if (!blob || blob.type !== 'image/webp' || blob.size >= file.size) { resolve(fallback); return; }
          resolve({
            blob: blob,
            name: file.name.replace(/\.[^.\/]+\$/, '') + '.webp',
            note: 'WebP ' + Math.round(QUALITY * 100) + '% · '
              + Math.round(file.size / 1024) + '→' + Math.round(blob.size / 1024) + ' KB'
          });
        }, 'image/webp', QUALITY);
      };
      img.onerror = function () { URL.revokeObjectURL(url); resolve(fallback); };
      img.src = url;
    });
  }

  function boot() {
    var input = document.querySelector('input[name="' + field + '"],textarea[name="' + field + '"]');
    if (!input || input.getAttribute('data-sg-upload-ready')) { return; }
    input.setAttribute('data-sg-upload-ready', '1');

    var wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;margin:.5rem 0 0';

    var pick = document.createElement('input');
    pick.type = 'file';
    pick.multiple = input.tagName === 'TEXTAREA';
    pick.accept = 'image/png,image/jpeg,image/webp,image/gif';
    pick.style.display = 'none';

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn btn-s';
    btn.textContent = '选择图片并上传';

    var tip = document.createElement('span');
    tip.style.cssText = 'font-size:12px;color:' + OK;

    var prev = document.createElement('img');
    prev.alt = '';
    prev.style.cssText = 'display:none;width:112px;height:63px;object-fit:cover;border-radius:6px;border:1px solid #dcdcde';

    function paint(src) {
      if (!src) {
        prev.style.display = 'none';
        prev.removeAttribute('src');
        return;
      }
      prev.src = src;
      prev.style.display = 'block';
      prev.onerror = function () { prev.style.display = 'none'; };
    }

    function firstImage() { return input.value.trim().split(String.fromCharCode(10))[0].trim(); }
    paint(firstImage());

    btn.addEventListener('click', function () { pick.click(); });
    input.addEventListener('input', function () { paint(firstImage()); });

    pick.addEventListener('change', async function () {
      var selected = Array.from(pick.files || []);
      for (var selectedFile of selected) {
      if (!selectedFile) { return; }
      var data = new FormData();
      tip.style.color = OK;
      tip.textContent = '处理中…';
      btn.disabled = true;
      var picked = await toWebp(selectedFile);
      data.append('file', picked.blob, picked.name);
      tip.textContent = '上传中…' + (picked.note ? '（' + picked.note + '）' : '');
      await fetch(endpoint, {
        method: 'POST',
        body: data,
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      })
        .then(function (res) {
          /* 不能直接 res.json()：路由没命中时服务器返回的是 HTML 404 页，
             json() 只会抛一句「Unexpected token '<'」，看不出真正原因。
             先读文本再尝试解析，失败时把状态码和正文开头一起带出来。 */
          return res.text().then(function (body) {
            var trimmed = body.replace(/^\s+/, '');
            if (trimmed.charAt(0) !== '[' && trimmed.charAt(0) !== '{') {
              throw new Error('接口返回的不是 JSON（HTTP ' + res.status + '）：'
                + trimmed.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(0, 80));
            }
            try {
              return JSON.parse(trimmed);
            } catch (e) {
              throw new Error('接口返回的 JSON 解析失败（HTTP ' + res.status + '）');
            }
          });
        })
        .then(function (json) {
          var url = Array.isArray(json) ? json[0] : '';
          if (typeof url !== 'string' || url === '') { throw new Error('服务端没有返回图片地址'); }
          input.value = input.tagName === 'TEXTAREA' ? [input.value.trim(), url].filter(Boolean).join(String.fromCharCode(10)) : url;
          paint(firstImage());
          tip.style.color = OK;
          tip.textContent = '已上传' + (picked.note ? '（' + picked.note + '）' : '') + '，记得点最下方「保存设置」生效';
        })
        .catch(function (err) {
          tip.style.color = BAD;
          tip.textContent = '上传失败：' + (err && err.message ? err.message : '请改用地址手填')
            + '（可上传的类型与大小上限见「设置 → 基本设置 → 附件」）';
        })
      }
      btn.disabled = false;
      pick.value = '';
    });

    wrap.appendChild(btn);
    wrap.appendChild(tip);
    wrap.appendChild(prev);
    wrap.appendChild(pick);
    input.insertAdjacentElement('afterend', wrap);
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
</script>
HTML;
}

/**
 * 后台「按城市名查询坐标」按钮（2026-11-20），挂在「站长城市」输入框的 description 上。
 *
 * 为什么要服务端代理：和风 GeoAPI 要用专属 Host + 凭据（API KEY 或 JWT 私钥签名），
 * 私钥不能出现在浏览器里；所以后台只把城市名发到 `/?sg-geo=杭州`，由 PHP 取坐标回传。
 * 该端点只读（返回 lat/lon/tz），不写配置，保存仍然走最下面「保存设置」。
 */
function sg_admin_geo_lookup(): string
{
    $base = '';
    try {
        $base = rtrim((string) \Widget\Options::alloc()->siteUrl, '/');
    } catch (\Throwable $e) {
        return '';
    }
    if ($base === '') {
        return '';
    }

    $endpointJson = json_encode($base . '/?sg-geo=', JSON_UNESCAPED_SLASHES);

    return <<<HTML
<script>
(function () {
  var endpoint = {$endpointJson};
  var OK = '#646970';
  var BAD = '#d63638';
  var ERRORS = {
    'host-missing': '先把上面的「和风 API Host」填好（形如 abc1234xyz.re.qweatherapi.com）',
    'credential-missing': '先把和风 API KEY 或 JWT 三项 + 私钥填好，GeoAPI 用的是同一套凭据',
    'lookup-failed': '和风没识别这个城市，换个写法试试（如 杭州 / Hangzhou / 杭州,CN）',
    'invalid-city': '城市名不能为空，长度不超过 40 个字符',
    'forbidden': '登录状态已失效，请重新登录后台'
  };

  function fieldOf(name) {
    return document.querySelector('input[name="' + name + '"],textarea[name="' + name + '"]');
  }

  function boot() {
    var city = fieldOf('sgSiteCity');
    if (!city || city.getAttribute('data-sg-geo-ready')) { return; }
    city.setAttribute('data-sg-geo-ready', '1');

    var wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;margin:.5rem 0 0';

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn btn-s';
    btn.textContent = '按城市名查询坐标';

    var tip = document.createElement('span');
    tip.style.cssText = 'font-size:12px;color:' + OK;

    btn.addEventListener('click', function () {
      var name = city.value.trim();
      if (name === '') {
        tip.style.color = BAD;
        tip.textContent = '先在上面填城市名，例如 杭州';
        city.focus();
        return;
      }
      btn.disabled = true;
      tip.style.color = OK;
      tip.textContent = '查询中…';
      fetch(endpoint + encodeURIComponent(name), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (res) {
          return res.text().then(function (body) {
            var text = body.replace(/^\s+/, '');
            if (text.charAt(0) !== '{') {
              throw new Error('接口返回的不是 JSON（HTTP ' + res.status + '），检查站点伪静态是否把 /index.php 也拦掉了');
            }
            return JSON.parse(text);
          });
        })
        .then(function (json) {
          if (!json.ok) {
            tip.style.color = BAD;
            tip.textContent = '查询失败：' + (ERRORS[json.error] || ('和风返回 ' + (json.error || '未知错误')));
            return;
          }
          var lat = fieldOf('sgSiteLatitude');
          var lon = fieldOf('sgSiteLongitude');
          var tz = fieldOf('sgSiteTimezone');
          if (lat) { lat.value = json.latitude; }
          if (lon) { lon.value = json.longitude; }
          if (tz && json.timezone) { tz.value = json.timezone; }
          tip.style.color = OK;
          tip.textContent = '已回填 ' + json.name + (json.adm ? '（' + json.adm + '）' : '')
            + ' → ' + json.latitude + ', ' + json.longitude + ' · ' + json.timezone + '；点最下方「保存设置」生效';
        })
        .catch(function (err) {
          tip.style.color = BAD;
          tip.textContent = '查询失败：' + (err && err.message ? err.message : '网络不可达');
        })
        .then(function () { btn.disabled = false; });
    });

    wrap.appendChild(btn);
    wrap.appendChild(tip);
    city.insertAdjacentElement('afterend', wrap);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
</script>
HTML;
}

/**
 * 后台「从 GitHub 拉取仓库」小部件，挂在「仓库清单」文本域的 description 上。
 *
 * 走的是浏览器直连 api.github.com：该接口带 `Access-Control-Allow-Origin: *`，
 * 所以在后台页面 fetch 一下就够，**不需要**在主题里加一个会暴露 Token 的代理端点。
 *
 * 勾选结果只写回文本域（一行一个仓库名），真正的保存仍然点最下面「保存设置」，
 * 和「上传图片」按钮同一套「不接管保存链路」的做法。
 *
 * @param string $field 目标文本域 name（这里是 sgGithubRepos）
 * @param string $user  账号输入框为空时的兜底账号
 */
function sg_admin_github_picker(string $field, string $user = ''): string
{
    $fieldJson = json_encode($field, JSON_UNESCAPED_SLASHES);
    $userJson = json_encode($user, JSON_UNESCAPED_SLASHES);

    return <<<HTML
<script>
(function () {
  var field = {$fieldJson};
  var defaultUser = {$userJson};
  var OK = '#646970';
  var BAD = '#d63638';

  function boot() {
    var input = document.querySelector('textarea[name="' + field + '"]');
    if (!input || input.getAttribute('data-sg-picker-ready')) { return; }
    input.setAttribute('data-sg-picker-ready', '1');

    var wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;margin:.5rem 0 0';

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn btn-s';
    btn.textContent = '从 GitHub 拉取仓库';

    /* 2026-11-22：仓库清单只拉一次，缓存到 cachedRepos。
       「展示仓库」按钮只做折叠，从缓存重绘勾选态，不再请求 GitHub
       （未登录每小时仅 60 次，反复开关很容易撞限流）。 */
    var cachedRepos = null;
    var showBtn = document.createElement('button');
    showBtn.type = 'button';
    showBtn.className = 'btn btn-s';
    showBtn.textContent = '展示仓库';
    showBtn.style.display = 'none';
    var showState = { open: false };

    var tip = document.createElement('span');
    tip.style.cssText = 'font-size:12px;color:' + OK;

    var panel = document.createElement('div');
    panel.style.cssText = 'display:none;width:100%;max-width:640px;margin-top:.5rem;padding:.5rem;'
      + 'border:1px solid #dcdcde;border-radius:6px;background:#fff;max-height:320px;overflow:auto';

    var foot = document.createElement('div');
    foot.style.cssText = 'display:none;gap:.5rem;margin-top:.4rem';

    var applyBtn = document.createElement('button');
    applyBtn.type = 'button';
    applyBtn.className = 'btn btn-s btn-primary';
    applyBtn.textContent = '写入到「项目清单」';

    function account() {
      var box = document.querySelector('input[name="sgGithubUser"]');
      var value = box && box.value ? box.value.trim() : '';
      return value || defaultUser;
    }

    /* 已选仓库：新字段是数组 JSON（每项 name/cover/note），旧的仓库清单是逐行文本。
       两种都读，保证从旧格式迁移过来时勾选状态不丢。 */
    function currentSet() {
      var set = {};
      var raw = String(input.value || '').trim();
      if (raw.charAt(0) === '[') {
        try {
          var arr = JSON.parse(raw);
          if (Array.isArray(arr)) {
            arr.forEach(function (item) {
              var name = String((item && item.name) || '').trim().split('/').pop().trim().toLowerCase();
              if (name) { set[name] = true; }
            });
            return set;
          }
        } catch (err) { /* JSON 暂时写坏，退回逐行解析让勾选仍能显示 */ }
      }
      raw.split(/\\r?\\n/).forEach(function (line) {
        var name = line.split('|')[0].trim().split('/').pop().trim().toLowerCase();
        if (name) { set[name] = true; }
      });
      return set;
    }

    function render(repos) {
      var chosen = currentSet();
      panel.textContent = '';
      repos.forEach(function (repo) {
        var row = document.createElement('label');
        row.style.cssText = 'display:flex;align-items:center;gap:.5rem;padding:.25rem .2rem;font-size:13px;cursor:pointer';

        var box = document.createElement('input');
        box.type = 'checkbox';
        box.value = repo.name;
        box.checked = !!chosen[String(repo.name).toLowerCase()];

        var main = document.createElement('span');
        main.textContent = repo.name;

        var meta = document.createElement('span');
        meta.style.cssText = 'color:#646970;font-size:12px;margin-left:auto';
        var bits = [];
        if (repo.language) { bits.push(repo.language); }
        if (repo.stargazers_count) { bits.push('★' + repo.stargazers_count); }
        if (repo.fork) { bits.push('fork'); }
        if (repo.archived) { bits.push('已归档'); }
        meta.textContent = bits.join(' · ');

        row.appendChild(box);
        row.appendChild(main);
        row.appendChild(meta);
        panel.appendChild(row);
      });
    }

    /* 折叠/展开只重绘已缓存的列表，不碰网络。
       每次展开都重新 render，是为了把输入框里的最新勾选态回填到 checkbox ——
       这样改完清单、保存前再展开，看到的仍是当前勾选。 */
    function togglePanel() {
      showState.open = !showState.open;
      if (showState.open && cachedRepos) { render(cachedRepos); }
      panel.style.display = showState.open ? 'block' : 'none';
      foot.style.display = showState.open ? 'flex' : 'none';
      showBtn.textContent = showState.open ? '收起仓库' : '展示仓库';
      showBtn.setAttribute('aria-expanded', showState.open ? 'true' : 'false');
      if (showState.open) {
        tip.style.color = OK;
        tip.textContent = '已勾选的会高亮，调整后点下面按钮写回（无需重新拉取）';
      }
    }
    showBtn.addEventListener('click', togglePanel);

    btn.addEventListener('click', function () {
      var name = account();
      if (!name) {
        tip.style.color = BAD;
        tip.textContent = '先在上面填 GitHub 账号';
        return;
      }
      tip.style.color = OK;
      tip.textContent = '拉取中…';
      btn.disabled = true;
      fetch('https://api.github.com/users/' + encodeURIComponent(name) + '/repos?per_page=100&sort=pushed', {
        headers: { 'Accept': 'application/vnd.github+json' }
      })
        .then(function (res) {
          if (res.status === 403) { throw new Error('接口限流（未登录每小时 60 次）'); }
          if (res.status === 404) { throw new Error('找不到这个账号'); }
          if (!res.ok) { throw new Error('HTTP ' + res.status); }
          return res.json();
        })
        .then(function (list) {
          if (!Array.isArray(list) || !list.length) { throw new Error('这个账号没有公开仓库'); }
          cachedRepos = list;
          render(list);
          panel.style.display = 'block';
          foot.style.display = 'flex';
          showBtn.style.display = '';
          showBtn.textContent = '收起仓库';
          showBtn.setAttribute('aria-expanded', 'true');
          showState.open = true;
          tip.textContent = '共 ' + list.length + ' 个仓库；以后点「展示/收起仓库」即可调整勾选，不必重新拉取';
        })
        .catch(function (err) {
          tip.style.color = BAD;
          tip.textContent = '拉取失败：' + (err && err.message ? err.message : '网络不通') + '（清单原值未改动）';
        })
        .then(function () { btn.disabled = false; });
    });

    applyBtn.addEventListener('click', function () {
      var names = [];
      panel.querySelectorAll('input[type="checkbox"]').forEach(function (box) {
        if (box.checked) { names.push(box.value); }
      });
      if (!names.length) {
        tip.style.color = BAD;
        tip.textContent = '一个都没勾，清单保持原样；想用自动模式请直接清空清单';
        return;
      }
      /* 先把当前输入框里的 cover/note 按仓库名索引，写回时原样带过去 ——
         这样从 GitHub 重新勾选不会把站长填好的封面和简介冲掉。 */
      var prev = {};
      var raw = String(input.value || '').trim();
      if (raw.charAt(0) === '[') {
        try {
          var old = JSON.parse(raw);
          if (Array.isArray(old)) {
            old.forEach(function (item) {
              var key = String((item && item.name) || '').trim().split('/').pop().trim().toLowerCase();
              if (key) { prev[key] = item; }
            });
          }
        } catch (err) { /* 原值写坏就从空映射重建，不动勾选结果 */ }
      }
      var list = names.map(function (name) {
        var key = name.trim().toLowerCase();
        var item = { name: name };
        var kept = prev[key];
        if (kept) {
          if (kept.cover) { item.cover = kept.cover; }
          if (kept.note) { item.note = kept.note; }
        }
        return item;
      });
      input.value = JSON.stringify(list, null, 2);
      input.dispatchEvent(new Event('input', { bubbles: true }));
      tip.style.color = OK;
      tip.textContent = '已写入 ' + names.length + ' 个仓库（原有封面/简介已保留），记得点最下方「保存设置」';
    });

    foot.appendChild(applyBtn);
    wrap.appendChild(btn);
    wrap.appendChild(showBtn);
    wrap.appendChild(tip);
    wrap.appendChild(panel);
    wrap.appendChild(foot);
    input.insertAdjacentElement('afterend', wrap);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
</script>
HTML;
}

/**
 * 主题设置。Typecho 1.3 中 Textarea / Select 必须提供第 4 个参数 $label。
 * 值以 JSON 存在 options 表 theme:<主题目录名>，模板用 $this->options->字段名 读取。
 */
function themeConfig($form): void
{
    sg_gallery_plugin(); // Upgrade native attachment hooks without resetting cloud settings.
    /* 构建产物自检（P0-3）：dist 在 .gitignore 中、发布后被清，主题目录误传源码时
       前台会静默裸奔。这里在设置页顶部直接给出可见状态，省得站长靠猜。 */
    $sgBuildState = sg_asset_ready()
        ? '<span style="color:#1a7f37">✓ 构建产物就绪（dist/.vite/manifest.json）</span>'
        : '<span style="color:#d63638">✗ 缺少 dist 构建产物：请本地 npm run release 后上传 soraglass.zip（含 dist），勿只传源码目录</span>';
    echo '<p class="description">' . $sgBuildState . '</p>';
    /* ---------------- 身份与导航 ---------------- */
    $form->addInput(new Text('sgAuthorName', null, '博主', _t('博主昵称'), _t('首页个人卡片昵称')));
    $form->addInput(new Text('sgAuthorStatus', null, '', _t('作者状态气泡'), _t('头像右下角气泡，可带 emoji；留空不显示')));
    $form->addInput(new Text('sgAvatarUrl', null, '', _t('头像地址'), _t('留空用内置 SVG 头像')));
    $form->addInput(new Text('sgAboutSignature', null, '', _t('关于页 · 短签名'), _t('标题下一句话签名；留空不显示。可用自定义字段 aboutSignature 覆盖。')));
    $form->addInput(new Text('sgAboutStatus', null, '', _t('关于页 · 状态标签'), _t('逗号分隔，最多 4 个，如：写代码, 调颜色；留空不显示。可用 aboutStatus 覆盖。')));
    $form->addInput(new Textarea('sgAboutDoing', null, '', _t('关于页 · 正在做'), _t('「正在做」卡片内容；留空不显示。可用 aboutDoing 覆盖。')));
    $form->addInput(new Textarea('sgAboutLikes', null, '', _t('关于页 · 喜欢的事'), _t('「喜欢的事」卡片内容；留空不显示。可用 aboutLikes 覆盖。')));
    $form->addInput(new Textarea('sgAboutContact', null, '', _t('关于页 · 联系说明'), _t('「联系方式」卡片说明；留空只显示社交图标。可用 aboutContact 覆盖。')));
    $form->addInput(new Text('sgFavicon', null, '', _t('网站图标'), _t(
        '支持 https 外链或 <code>usr/uploads/…</code> 站内路径；留空用内置 <code>dist/favicon.svg</code>。建议正方形 ≥64×64，PNG / SVG / ICO。'
    )));
    $form->addInput(new Text('sgNavTitle', null, '', _t('导航前缀'), _t('留空用站点名称')));
    $form->addInput(new Text('sgNavSuffix', null, 'の', _t('导航分隔符'), _t('例：の')));
    $form->addInput(new Text('sgNavAfter', null, '空璃', _t('导航后缀'), _t('例：空璃')));
    $form->addInput(new Text('sgFrontTitle', null, '', _t('首屏大标题'), _t('首页首屏大标题整段显示；留空用「导航前缀 + 后缀」拼法。')));
    $form->addInput(new Textarea('sgFrontTyping', null, '', _t('首屏打字机 · JSON'), _t(
        '首屏副标题打字机。<code>{"lines":["第一句","第二句"],"loop":true,"speed":90,"hold":2200,"erase":40}</code>，也可只填字符串数组。'
        . 'lines ≤6 条、每条 ≤120 字；speed 30–400、hold 400–20000、erase 10–300（毫秒）。留空回落站点副标题。'
    ) . sg_admin_json_tools()));

    /* 背景：日间组、夜间组与可暂停轮播（旧通用壁纸 sgBg 已移除）。
       2026-11-20：壁纸与内容之间的背景遮罩整层下线（用户要求内容直接叠在壁纸上），
       `sgBgVeil` 设置项移除，旧值留在库里不再读取。 */
    foreach (['sgBgLight' => '日间', 'sgBgDark' => '夜间'] as $sgBgKey => $sgBgMode) {
        $form->addInput(new Textarea($sgBgKey, null, '', _t('背景壁纸 · ' . $sgBgMode . '（一行一张，可轮播）'), _t('一行一个图片地址，最多 4 张；留空用内置渐变壁纸。') . sg_admin_upload_tools($sgBgKey)));
    }
    /* 首屏独立图设置已移除（2026-11-17）：首页 100vh 首屏与正文壁纸共用同一张
       （壁纸组第一张），视觉连续、少一次请求；旧 sgFrontImg / sgFrontImgDark
       配置值留在库里不再读取。 */
    $form->addInput(new Text('sgBgInterval', null, '9', _t('背景壁纸 · 轮播间隔（秒）'), _t('3–120 秒，默认 9；0 停止轮播。')));
    $form->addInput(new Text('sgWallQuality', null, '82', _t('壁纸上传 · WebP 质量'), _t(
        '上传按钮转 WebP 的质量，50–95，默认 82；长边超 2560 自动等比缩放。GIF 与小于 64KB 的图原样上传。'
    )));
    $blurOptions = ['none' => _t('不模糊'), 'soft' => _t('轻度模糊'), 'strong' => _t('重度模糊')];
    $form->addInput(new Select('sgBgBlur', $blurOptions, 'none', _t('背景模糊（只糊壁纸）'), _t(
        '只糊壁纸层，卡片与文字不受影响。照片壁纸建议轻度，渐变无需模糊。'
    )));
    $form->addInput(new Text('sgThemeColors', null, '#252229,#919795,#d5d2c6,#f9f2e0', _t('呼吸渐变色（壁纸之上的光晕）'), _t(
        '壁纸上层流动光晕；英文逗号分隔十六进制色值，至少两个。'
    )));
    /* 季节粒子：一次只能选一种；2026-11-21 墨分五色整改后，流星与所有「+ 流星」组合
       已整体下线（effects.ts 的 Season 白名单为四种），旧值由 JS 静默忽略。
       JS 侧按英文逗号拆开（effects.ts 的 kinds），所以新增组合只改这里。 */
    $seasonOptions = [
        'none' => _t('关闭'),
        'sakura' => _t('樱花'),
        'snow' => _t('飘雪'),
        'fireflies' => _t('萤火虫'),
        'leaf' => _t('落叶'),
    ];
    $form->addInput(new Select('sgSeason', $seasonOptions, 'none', _t('季节粒子'), _t(
        '移动端与系统「减少动效」下自动关闭。'
    )));
    $effectOptions = ['on' => _t('开启'), 'off' => _t('关闭')];
    $form->addInput(new Radio('sgEffects', $effectOptions, 'on', _t('全局粒子特效'), _t('低配设备或移动端自动降级')));
    $form->addInput(new Radio('sgClickEffect', $effectOptions, 'on', _t('点击涟漪'), _t('点击页面时的粒子反馈')));
    $form->addInput(new Radio('sgSplash', $effectOptions, 'on', _t('开屏动画'), _t('每会话首次进入约 0.6 秒品牌遮罩，站内切页不重放。')));

    /* ---------------- 文章页与侧栏 ---------------- */
    $form->addInput(new Radio('sgCalendarDetail', $effectOptions, 'on', _t('首页详细日期'), _t('显示大日期、农历、生肖与年内第几天；月历与春节倒计时始终保留。')));
    $form->addInput(new Text('sgCalendarTimezone', null, 'Asia/Shanghai', _t('日历时区'), _t('如 Asia/Shanghai；无效值回退上海。')));
    $form->addInput(new Select('sgSidebarLocation', ['off' => _t('关闭欢迎卡'), 'site' => _t('站长城市'), 'visitor' => _t('访客 IP 归属地')], 'site', _t('首页欢迎信息'), _t('访客模式经服务端定位，默认不显示 IP；定位失败显示通用欢迎。')));
    $form->addInput(new Text('sgSiteCity', null, '', _t('站长城市'), _t('用于欢迎、天气与距离基点，可填到区县如「杭州市西湖区」；留空不输出。可点按钮反查坐标与时区。') . sg_admin_geo_lookup()));
    $form->addInput(new Text('sgSiteLatitude', null, '', _t('站长城市纬度'), _t('-90–90；留空按站长城市自动解析（需配好和风 Host 与凭据）。')));
    $form->addInput(new Text('sgSiteLongitude', null, '', _t('站长城市经度'), _t('-180–180；与纬度同填，留空自动解析。')));
    $form->addInput(new Text('sgSiteTimezone', null, 'Asia/Shanghai', _t('站长城市时区'), _t('如 Asia/Shanghai；清空采用 GeoAPI 返回时区。')));
    $sgGeoDescription = '腾讯位置服务 WebService Key，仅访客模式用，密钥留服务端。';
    if (sg_opt('sgSidebarLocation', 'site') === 'visitor' && sg_sidebar_private_dir() === '') $sgGeoDescription .= ' 当前无法使用站点之外的私有临时缓存目录，访客定位将停用；请放行 PHP 临时目录写入，不使用公开 dist 目录。';
    $form->addInput(new Text('sgGeoKey', null, '', _t('访客定位密钥'), _t($sgGeoDescription)));
    $form->addInput(new Radio('sgWeather', $effectOptions, 'off', _t('首页天气'), _t('日历底部显示天气；需配好和风 Host 与密钥，未配置或失败显示「天气暂不可用」。')));
    $form->addInput(new Text('sgWeatherHost', null, '', _t('和风 API Host'), _t('和风控制台「设置 → API Host」的专属域名，如 abc1234xyz.re.qweatherapi.com；只填域名，不含 https:// 或路径。')));
    $form->addInput(new Text('sgWeatherKey', null, '', _t('和风 API Key'), _t('控制台「项目 → 凭据」生成的 API KEY。与下方 JWT 四项目二选一，JWT 填齐优先。')));
    $sgJwtHint = sg_sidebar_jwt_supported()
        ? '当前服务器已支持 Ed25519 签名（sodium）。'
        : '当前 PHP 未启用 sodium 扩展，无法生成 Ed25519 签名；请在 PHP 扩展里启用 sodium（或升级到 PHP 8.4）后再用 JWT。';
    $form->addInput(new Text('sgWeatherJwtKid', null, '', _t('和风 JWT 凭据 ID'), _t('JWT 凭据 ID（header 的 kid）；与下三项填齐自动改用 JWT，API KEY 可留空。')));
    $form->addInput(new Text('sgWeatherDevId', null, '', _t('和风开发者 ID'), _t('开发者 ID，Q 开头 10 位（payload 的 iss）。')));
    $form->addInput(new Text('sgWeatherProjectId', null, '', _t('和风项目 ID'), _t('凭据所属项目 ID（payload 的 sub，非项目名称）。')));
    $form->addInput(new Textarea('sgWeatherJwtKey', null, '', _t('和风 JWT 私钥'), _t('Ed25519 私钥全文，含 BEGIN/END PRIVATE KEY 行；只存服务端。' . $sgJwtHint)));
    /* ---------------- 首页三张卡 ---------------- */
    $form->addInput(new Text('sgDefaultCover', null, '', _t('默认文章封面'), _t(
        '封面兜底图。优先级：文章 <code>cover</code> 字段 &gt; 本栏 &gt; 内置默认。建议 16:9 横图。'
    )));
    $posterModes = ['album' => _t('光影画廊（最新相册）'), 'post' => _t('最新文章'), 'custom' => _t('自定义')];
    $form->addInput(new Select('sgPosterMode', $posterModes, 'album', _t('首页宽幅卡（右侧大海报）'), _t('首页右侧宽幅海报的内容源；背景图取相册 / 文章 cover 或下方 JSON 的 cover。')));
    $form->addInput(new Textarea('sgPoster', null, '', _t('宽幅卡 JSON'), _t('仅「自定义」模式生效。<code>{"title":"…","desc":"…","cover":"…","url":"…","kicker":"PHOTO WALL"}</code>，cover 支持外链与站内路径。')));
    $form->addInput(new Textarea('sgBriefingBg', null, '', _t('AI 日报 · 背景图（一行一个，可轮播）'), _t(
        'AI 日报卡顶部横幅，一行一个图片地址，最多 12 张，两张以上每 7 秒轮播。留空用每期选刊封面。建议 1200×700 深色横图。'
    )));

    /* ---------------- AI 日报 ---------------- */
    $aiProviders = [];
    foreach (sg_ai_providers() as $sgAiKey => $sgAiRow) {
        $aiProviders[$sgAiKey] = _t($sgAiRow['label']);
    }
    $form->addInput(new Select('sgAiProvider', $aiProviders, 'openai', _t('AI 日报 · 服务商'), _t(
        '接口地址与模型留空即用该服务商默认值，可在下面两栏覆盖。<b>留空 Key 即关闭 AI 日报。</b>'
    )));
    $form->addInput(new Select('sgAiTopicMode', ['auto' => _t('AI 每日自动生成 3–5 个主题'), 'manual' => _t('使用手填主题')], 'auto', _t('AI 日报 · 主题来源'), _t('自动模式每日生成一次并缓存；可用宝塔计划任务调用 ai-daily.php。')));
    $form->addInput(new Textarea('sgAiTopics', null, '', _t('AI 日报 · 主题 / 兴趣参考（一行一个）'), _t('自动模式可填兴趣供参考；手动模式每行一个主题，最多 6 个。')));
    $form->addInput(new Text('sgAiEndpoint', null, '', _t('AI 日报 · 接口地址'), _t(
        '留空用服务商默认地址。覆盖时填完整路径，如 <code>https://api.deepseek.com/v1/chat/completions</code>；Gemini 可用 <code>{model}</code> 占位。'
    )));
    $form->addInput(new Text('sgAiKey', null, '', _t('AI 日报 · API Key'), _t('只存服务端，不下发页面。留空关闭 AI 日报。')));
    $form->addInput(new Text('sgAiModel', null, '', _t('AI 日报 · 模型'), _t('留空用默认模型，如 <code>deepseek-chat</code>、<code>glm-4-flash</code>。')));
    $form->addInput(new Text('sgAiCount', null, '6', _t('AI 日报 · 每日条数'), _t('1–12，默认 6。')));
    $form->addInput(new Textarea('sgAiFeedsAi', null, '', _t('AI 日报 · 模型与应用源（RSS）'), _t(
        '「模型与应用」栏目 RSS，一行一个，如 <code>https://hnrss.org/frontpage</code>。'
    )));
    $form->addInput(new Textarea('sgAiFeedsPaper', null, '', _t('AI 日报 · 研究与探索源（RSS）'), _t(
        '「研究与探索」栏目 RSS，一行一个，如 <code>https://export.arxiv.org/rss/cs.AI</code>。两组都留空则该块不输出。'
    )));
    /* 第一百二十三轮：AI 助手复用上面这套 Key / 接口 / 模型，不另开凭据栏。 */
    $form->addInput(new Select('sgAiChat', ['on' => _t('开启'), 'off' => _t('关闭')], 'on', _t('AI 助手'), _t(
        '右侧悬浮按钮里的站内问答面板，<b>与日报共用同一套 Key / 接口 / 模型</b>，不额外填写。关闭后入口整体不渲染。'
    )));
    /* AI 助手联网检索采用独立搜索服务，不依赖聊天模型供应商的工具协议。 */
    $form->addInput(new Select('sgAiChatWebSearch', ['off' => _t('关闭（默认）'), 'on' => _t('开启联网搜索')], 'off', _t('AI 助手 · 联网搜索'), _t(
        '开启后先用独立搜索 API 搜索，再把网页摘要交给上方配置的聊天模型；适用于当前支持的 OpenAI 兼容、Anthropic 等格式。需填写单独的搜索 API Key 与接口地址。引用只显示经过 URL 校验的搜索结果。'
    )));
    $form->addInput(new Text('sgAiChatSearchEndpoint', null, 'https://api.tavily.com/search', _t('AI 助手 · 搜索接口地址'), _t(
        '默认 Tavily Search API。自定义地址须使用 HTTPS，并兼容其 JSON 请求/响应格式及 Bearer 认证。搜索 Key 会发送到此地址，请确保该地址可信。'
    )));
    $form->addInput(new Text('sgAiChatSearchKey', null, '', _t('AI 助手 · 搜索 API Key'), _t(
        '搜索服务的 API Key（默认服务可在 Tavily 控制台创建）。只发送到配置的搜索地址，不下发浏览器，也不会发送给聊天模型。联网搜索关闭时不使用。'
    )));
    $form->addInput(new Text('sgAiChatDaily', null, '80', _t('AI 助手 · 每日上限'), _t(
        '全站每天最多问答次数，1–100。免费接口一天 100 次时建议留 80，给日报留 20 次。超出后访客会看到「今日额度已用完」。'
    )));
    $form->addInput(new Textarea('sgDanmaku', null, '', _t('背景弹幕'), _t('每行一条；留空用内置弹幕。')));

    $form->addInput(new Textarea('sgSocial', null, '', _t('社交链接 JSON'), _t('格式：[{"name":"GitHub","url":"...","icon":"github"}]') . sg_admin_json_tools()));
    /* 友链 JSON（兜底）与导航书签盒 · JSON（兜底）已于第一百零六轮移除：
       两个页面都支持正文直接粘 JSON，后台设置不再参与取数（连读取逻辑一起删）。 */
    $form->addInput(new Textarea('sgProjects', null, '', _t('项目 JSON（兜底）'), _t(
        '优先级：项目页正文粘 JSON &gt; 本栏 &gt; GitHub &gt; 示例。格式：<code>[{"name":"soraglass","description":"…","githubUrl":"…","cover":"","tags":["Typecho"]}]</code>。'
    ) . sg_admin_json_tools()));
    $form->addInput(new Textarea('sgProjectList', null, '', _t('项目清单 · JSON'), _t(
        '数组 JSON，一项一仓库，顺序即展示：<code>[{"name":"soraglass","cover":"https://…/cover.webp","note":"Typecho 主题"}]</code>。'
        . '<code>name</code> 填仓库名或 <code>owner/repo</code>；<code>cover</code> 支持外链与站内路径，留空用语言色渐变；<code>note</code> 覆盖简介。可用按钮拉取仓库勾选。'
    ) . sg_admin_json_tools() . sg_admin_github_picker('sgProjectList', 'oyj135')));
    /* 导航书签盒 · JSON（兜底）已于第一百零六轮移除：书签盒页正文直接粘 JSON，后台设置不再参与取数。 */
    $form->addInput(new Radio('sgZi', ['on' => _t('开启（默认）'), 'off' => _t('关闭')], 'on', _t('字海 · 今日一字挂件'), _t(
        '首页右栏「今日一字」挂件与文章页 <code>?hl=字</code> 回链高亮。'
    )));
    $form->addInput(new Radio('sgGongRing', ['gong' => _t('显示（默认）'), 'off' => _t('关闭')], 'gong', _t('岁候 · 宫内环'), _t(
        '「岁候」页轮盘内侧黄道十二宫环；关闭后内环不渲染，对照表与挂件不受影响。'
    )));
    $form->addInput(new Text('sgGithubUser', null, 'oyj135', _t('GitHub 账号'), _t('项目页列仓库的账号，如 <code>oyj135</code>；留空不启用 GitHub 源。')));
    $form->addInput(new Text('sgGithubLimit', null, '12', _t('仓库上限（个）'), _t('仅自动模式生效，默认 12；0 为全量。手填清单不受限。')));
    $form->addInput(new Textarea('sgTimeMilestones', null, '', _t('时光机 · 站史里程碑'), _t(
        '每行「日期|标题|说明」，说明可省；留空用内置三条。'
    )));
    $form->addInput(new Textarea('sgTimeModels', null, '', _t('时光机 · 使用过的模型与占比'), _t(
        '每行「模型名|占比」，占比 0–100 可带 %；留空不输出该面板。'
    )));
    $form->addInput(new Text('sgPlaylist', null, '', _t('Meting 歌单接口地址'), _t(
        '完整 Meting 接口地址，如 <code>https://api.injahow.cn/meting/?server=netease&amp;type=playlist&amp;id=13257994678</code>；留空不展示。管理员加 <code>?sg-refresh=1</code> 强刷缓存。'
    )));
    $form->addInput(new Text('sgPlaylistLimit', null, '50', _t('歌单上限（条）'), _t('默认 50；0 不限。')));
    $form->addInput(new Text('sgIcp', null, '', _t('备案号'), _t('页脚备案号，如 湘ICP备2023030699号；留空不输出。')));
    $form->addInput(new Text('sgUptimeSince', null, '', _t('建站日期'), _t('格式 2024-01-01；留空取最早已发布文章时间。')));
    $form->addInput(new Text('sgPageSize', null, '200', _t('每页条数上限'), _t('默认 200；0 沿用「设置 → 阅读」每页数。')));
}
