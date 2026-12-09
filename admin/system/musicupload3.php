<?php
/* ----------------------------------------------------
 * 音乐站 · 歌曲上传（独立页面）
 * - 支持拖拽 / 多选，前端按 512KB 分片上传，绕开 Nginx 413
 * - 上传完成自动读标签、抽封面、建歌手/专辑并入库
 * ---------------------------------------------------- */
require __DIR__ . '/_musiccommon2.inc.php';

/* 上传页含前端交互脚本，禁止浏览器缓存旧版本（已被后台框架输出时自动跳过） */
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

if (!function_exists('music_upload_json')) {
    function music_upload_json($data, $code = 200)
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (!function_exists('music_upload_rmdir')) {
    function music_upload_rmdir($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = @scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                music_upload_rmdir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}

if (!function_exists('music_upload_session_dir')) {
    function music_upload_session_dir($id)
    {
        if (!preg_match('/^[a-f0-9]{16,64}$/', (string)$id)) {
            return '';
        }
        return rtrim(ROOT_PATH, '/\\') . '/kernl/cache/music_upload/' . $id;
    }
}

if (!function_exists('music_upload_gc')) {
    function music_upload_gc()
    {
        $root = rtrim(ROOT_PATH, '/\\') . '/kernl/cache/music_upload';
        if (!is_dir($root)) {
            return;
        }
        $items = @scandir($root);
        if (!is_array($items)) {
            return;
        }
        $now = time();
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $root . '/' . $item;
            if (is_dir($path) && ($now - (int)@filemtime($path)) > 86400) {
                music_upload_rmdir($path);
            }
        }
    }
}

/* ---------------- AJAX 接口 ---------------- */
if (isset($_GET['ajax']) && $_GET['ajax'] !== '') {
    $ajax = (string)$_GET['ajax'];
    if (!sm_csrf_ok()) {
        music_upload_json(array('ok' => false, 'error' => '请求已过期，请刷新页面后重试。'), 403);
    }
    $tablesOk = $music->tableExists('zd_music_track')
        && $music->tableExists('zd_music_artist')
        && $music->tableExists('zd_music_album');
    if (!$tablesOk) {
        music_upload_json(array('ok' => false, 'error' => '数据表不存在，请先重新安装 qqmusic 模板。'), 500);
    }

    if ($ajax === 'chunk') {
        $id = isset($_POST['upload_id']) ? (string)$_POST['upload_id'] : '';
        $index = isset($_POST['chunk_index']) ? (int)$_POST['chunk_index'] : -1;
        $chunks = isset($_POST['chunks']) ? (int)$_POST['chunks'] : 0;
        if ($index < 0 || $chunks <= 0 || $chunks > 10000 || $index >= $chunks) {
            music_upload_json(array('ok' => false, 'error' => '分片序号不合法。'), 400);
        }
        $dir = music_upload_session_dir($id);
        if ($dir === '') {
            music_upload_json(array('ok' => false, 'error' => '上传会话标识不合法。'), 400);
        }
        if (!isset($_FILES['chunk']) || !is_array($_FILES['chunk'])) {
            music_upload_json(array('ok' => false, 'error' => '没有收到分片文件。'), 400);
        }
        $f = $_FILES['chunk'];
        if ((int)$f['error'] === UPLOAD_ERR_INI_SIZE || (int)$f['error'] === UPLOAD_ERR_FORM_SIZE) {
            music_upload_json(array('ok' => false, 'error' => '分片超过 PHP 上传限制，请把 upload_max_filesize / post_max_size 调到 2M 以上。'), 413);
        }
        if ((int)$f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            music_upload_json(array('ok' => false, 'error' => '分片上传失败（错误码 ' . (int)$f['error'] . '）。'), 400);
        }
        if ((int)$f['size'] <= 0 || (int)$f['size'] > 2 * 1024 * 1024) {
            music_upload_json(array('ok' => false, 'error' => '单个分片不能超过 2MB。'), 413);
        }
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            music_upload_json(array('ok' => false, 'error' => '无法创建上传临时目录，请检查 kernl/cache 写权限。'), 500);
        }
        $part = $dir . '/part-' . sprintf('%05d', $index);
        if (!@move_uploaded_file($f['tmp_name'], $part)) {
            music_upload_json(array('ok' => false, 'error' => '保存分片失败，请检查目录权限。'), 500);
        }
        music_upload_json(array('ok' => true, 'index' => $index));
    }

    if ($ajax === 'abort') {
        $dir = music_upload_session_dir(isset($_POST['upload_id']) ? $_POST['upload_id'] : '');
        if ($dir !== '') {
            music_upload_rmdir($dir);
        }
        music_upload_json(array('ok' => true));
    }

    if ($ajax === 'finish') {
        music_upload_gc();
        $id = isset($_POST['upload_id']) ? (string)$_POST['upload_id'] : '';
        $name = isset($_POST['name']) ? basename(str_replace('\\', '/', (string)$_POST['name'])) : '';
        $size = isset($_POST['size']) ? (int)$_POST['size'] : 0;
        $chunks = isset($_POST['chunks']) ? (int)$_POST['chunks'] : 0;
        $dir = music_upload_session_dir($id);
        if ($dir === '' || !is_dir($dir)) {
            music_upload_json(array('ok' => false, 'error' => '上传会话不存在或已过期，请重新上传。'), 400);
        }
        if ($chunks <= 0 || $chunks > 10000 || $size <= 0 || $size > music_audio_hard_max()) {
            music_upload_json(array('ok' => false, 'error' => '文件大小或分片数量不合法。'), 400);
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, music_audio_exts(), true)) {
            music_upload_rmdir($dir);
            music_upload_json(array('ok' => false, 'error' => '不支持的音频格式：' . ($ext === '' ? '未知扩展名' : '.' . $ext)), 400);
        }
        $assembled = $dir . '/source.' . $ext;
        @set_time_limit(300);
        $out = @fopen($assembled, 'wb');
        if (!$out) {
            music_upload_json(array('ok' => false, 'error' => '无法创建合并文件，请检查目录权限。'), 500);
        }
        $total = 0;
        for ($i = 0; $i < $chunks; $i++) {
            $part = $dir . '/part-' . sprintf('%05d', $i);
            if (!is_file($part)) {
                fclose($out);
                music_upload_rmdir($dir);
                music_upload_json(array('ok' => false, 'error' => '缺少第 ' . ($i + 1) . ' 个分片，请重新上传。'), 400);
            }
            $in = @fopen($part, 'rb');
            if (!$in) {
                fclose($out);
                music_upload_json(array('ok' => false, 'error' => '读取分片失败，请重新上传。'), 500);
            }
            while (!feof($in)) {
                $buf = fread($in, 1048576);
                if ($buf === false) {
                    break;
                }
                $total += strlen($buf);
                if ($total > music_audio_hard_max()) {
                    fclose($in);
                    fclose($out);
                    music_upload_rmdir($dir);
                    music_upload_json(array('ok' => false, 'error' => '文件超过 1GB 上限。'), 413);
                }
                fwrite($out, $buf);
            }
            fclose($in);
        }
        fclose($out);
        if ((int)filesize($assembled) !== $size) {
            music_upload_rmdir($dir);
            music_upload_json(array('ok' => false, 'error' => '文件合并后大小不一致（' . (int)filesize($assembled) . ' / ' . $size . ' 字节），请重新上传。'), 400);
        }

        $imp = music_import_local($assembled, $name, music_audio_hard_max());
        if ($imp['file'] === '') {
            music_upload_rmdir($dir);
            music_upload_json(array('ok' => false, 'error' => $imp['error'] !== '' ? $imp['error'] : '音频入库失败。'), 400);
        }

        $title = trim((string)$imp['title']);
        if ($title === '') {
            $title = music_tag_fix(pathinfo($name, PATHINFO_FILENAME));
        }
        $title = music_txt($title, 120);
        if ($title === '') {
            $title = '未命名歌曲';
        }
        $artist = music_txt($imp['artist'], 80);
        if ($artist === '') {
            $artist = '未知歌手';
        }
        $album = music_txt($imp['album'], 120);
        /* 多歌手：标签里可能是「A/B」「A、B」等，拆开后逐个绑定 */
        $arNames = music_split_artists($artist);
        if (!$arNames) {
            $arNames = array('未知歌手');
            $artist  = '未知歌手';
        }
        $arId = music_artist_id($dou, $arNames[0]);
        /* 专辑按名称查重：已存在就复用并合并歌手，不重复建专辑 */
        $alId = $album !== '' ? music_album_bind($dou, $album, $arNames, $imp['cover']) : 0;
        $cover = $imp['cover'];
        if ($cover === '' && $alId > 0) {
            $al = music_one($dou, "SELECT `cover` FROM `zd_music_album` WHERE `id` = " . (int)$alId . " LIMIT 1");
            if ($al && (string)$al['cover'] !== '') {
                $cover = (string)$al['cover'];
            }
        }
        $ok = music_track_save($dou, 'add', 0, array(
            'title' => $title,
            'artist_id' => $arId,
            'album_id' => $alId,
            'cover' => $cover,
            'file' => $imp['file'],
            'proxy' => $imp['proxy'],
            'genre' => $imp['genre'],
            'mv' => '',
            'duration' => (int)$imp['duration'],
            'lyrics' => '',
            'play_count' => 0,
        ));
        if (!$ok) {
            music_del_file($imp['file']);
            if ($imp['proxy'] !== '') { music_del_file($imp['proxy']); }
            if ($cover !== '') { music_del_file($cover); }
            music_upload_rmdir($dir);
            music_upload_json(array('ok' => false, 'error' => '写入歌曲表失败，请检查数据库权限。'), 500);
        }
        $trackId = (int)$dou->insert_id();
        if ($trackId > 0 && count($arNames) > 0) {
            $arId = music_set_track_artists($dou, $trackId, $arNames);
            if ($arId > 0) { @$dou->query("UPDATE `zd_music_track` SET `artist_id`=" . (int)$arId . " WHERE `id`=" . (int)$trackId); }
        }
        if ($arNames) { $artist = implode(' / ', $arNames); }
        $dou->OpLog('上传音乐歌曲', $title, '成功');
        music_upload_rmdir($dir);
        music_upload_json(array(
            'ok' => true,
            'id' => $trackId,
            'title' => $title,
            'artist' => $artist,
            'album' => $album,
            'duration' => (int)$imp['duration'],
            'cover' => $cover !== '' ? $music->media($cover) : '',
            'file' => $imp['file'],
            'warning' => $imp['error'] !== '' ? $imp['error'] : '',
            'edit_url' => 'index.php?/music/musictrack&edit=' . $trackId,
        ));
    }

    music_upload_json(array('ok' => false, 'error' => '未知操作。'), 400);
}

/* ---------------- 页面 ---------------- */
$data = array(
    "TabName" => array("TabName" => "歌曲上传"),
    array("Name" => "上传歌曲", "tab" => 'tab-music-upload', "active" => 'active'),
);
$dou->FormCreate($data);
$maxMb = round(music_audio_hard_max() / 1024 / 1024);
?>
<div class="tab-content" id="musicUploadTab">
    <div class="tab-panel fade in active" id="tab-music-upload">
        <div class="page-header" style="margin-bottom:12px">
            <h4 style="margin:0 0 6px">上传歌曲
                <small style="color:#888;font-weight:normal">拖入或选择多个音频，自动读标签、建歌手/专辑</small>
            </h4>
            <p style="margin:0;color:#888;font-size:12px">
                支持 mp3 / flac / wav / ogg / m4a / ape / wma 等；单文件最大 <?php echo (int)$maxMb; ?>MB。
                采用 512KB 分片上传，不会再因多选文件触发 413。
                <a href="index.php?/music/musictrack" style="margin-left:8px">返回歌曲管理</a>
            </p>
        </div>

        <label for="qm-file" id="qm-drop" style="display:block;border:2px dashed #cfd8e3;border-radius:10px;background:#fafcff;padding:38px 18px;text-align:center;cursor:pointer;transition:.2s">
            <div style="font-size:38px;line-height:1;color:#31c27c;margin-bottom:10px">＋</div>
            <div style="font-size:16px;color:#333;margin-bottom:6px">把音频文件拖到这里，或点击选择</div>
            <div style="font-size:12px;color:#9aa7b6">支持一次选择多个文件，队列会自动逐个上传</div>
        </label>
        <input type="file" id="qm-file" multiple accept="audio/*,.mp3,.wav,.flac,.ogg,.oga,.opus,.m4a,.aac,.wma,.ape,.amr,.aiff,.aif,.wv,.mp2,.ac3,.mka,.mid,.midi" style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0">

        <div style="display:flex;align-items:center;gap:10px;margin:14px 0 8px">
            <label for="qm-file" class="btn btn-success btn-sm" id="qm-pick" style="margin:0">选择文件</label>
            <button type="button" class="btn btn-default btn-sm" id="qm-clear">清空已完成</button>
            <span id="qm-summary" style="color:#888;font-size:12px"></span>
        </div>

        <div id="qm-queue"></div>

        <div class="alert alert-info" style="margin-top:14px">
            上传完成后会立即写入歌曲库，可在「歌曲管理」里继续改歌名、歌手、专辑、封面、歌词和 MV。
            若服务器装有 ffmpeg，wma/ape 会自动生成播放副本；FLAC 的原文件会原样保留。
        </div>
        <div id="qm-version" data-version="1.3.7" style="margin-top:10px;color:#9aa7b6;font-size:12px">
            上传组件版本：<strong style="color:#31c27c">v1.3.8</strong>。如果这里不是 v1.3.8，说明浏览器仍在用旧页面，请按 Ctrl+F5 强制刷新。
        </div>
    </div>
</div>

<script>
(function () {
    var cfg = {
        endpoint: 'musicupload_ajax3.php',
        csrf: <?php echo json_encode(SM_CSRF); ?>,
        chunkSize: 512 * 1024,
        maxBytes: <?php echo (int)music_audio_hard_max(); ?>
    };
    var queue = [];
    var running = false;
    var drop = document.getElementById('qm-drop');
    var input = document.getElementById('qm-file');
    var list = document.getElementById('qm-queue');
    var summary = document.getElementById('qm-summary');

    function fmtSize(n) {
        if (n >= 1048576) { return (n / 1048576).toFixed(1) + ' MB'; }
        if (n >= 1024) { return (n / 1024).toFixed(0) + ' KB'; }
        return n + ' B';
    }
    function newId() {
        var s = '';
        if (window.crypto && window.crypto.getRandomValues) {
            var a = new Uint8Array(16);
            window.crypto.getRandomValues(a);
            for (var i = 0; i < a.length; i++) { s += ('0' + a[i].toString(16)).slice(-2); }
        } else {
            for (var j = 0; j < 32; j++) { s += Math.floor(Math.random() * 16).toString(16); }
        }
        return s;
    }
    function post(url, data) {
        return new Promise(function (resolve, reject) {
            var xhr = new XMLHttpRequest();
            xhr.open('POST', url, true);
            xhr.timeout = 300000;
            xhr.ontimeout = function () { reject(new Error('请求超时，服务器未在 5 分钟内返回。')); };
            xhr.onload = function () {
                var body = null;
                try { body = JSON.parse(xhr.responseText); } catch (e) {}
                if (xhr.status === 413) {
                    reject(new Error('服务器返回 413：分片仍超过限制，请把 Nginx client_max_body_size 调到 2m 以上。'));
                    return;
                }
                if (!body) {
                    reject(new Error('服务器返回异常（HTTP ' + xhr.status + '）。'));
                    return;
                }
                if (!body.ok) {
                    reject(new Error(body.error || '上传失败。'));
                    return;
                }
                resolve(body);
            };
            xhr.onerror = function () { reject(new Error('网络连接失败。')); };
            var fd = new FormData();
            Object.keys(data).forEach(function (k) {
                if (k === 'chunk') { fd.append('chunk', data[k]); }
                else { fd.append(k, data[k]); }
            });
            fd.append('csrf', cfg.csrf);
            xhr.send(fd);
        });
    }
    function setStatus(item, status, text) {
        item.status = status;
        item.statusText = text || ({
            waiting: '等待上传', uploading: '上传中', processing: '读取标签', done: '已入库', error: '失败'
        })[status] || status;
        renderItem(item);
    }
    function renderItem(item) {
        var row = document.getElementById('qm-row-' + item.id);
        if (!row) { return; }
        var bar = row.querySelector('.qm-bar-inner');
        var badge = row.querySelector('.qm-badge');
        var meta = row.querySelector('.qm-meta');
        var err = row.querySelector('.qm-error');
        if (bar) { bar.style.width = Math.max(0, Math.min(100, item.progress || 0)) + '%'; }
        if (badge) {
            badge.textContent = item.statusText;
            badge.className = 'qm-badge label ' + (
                item.status === 'done' ? 'label-success' :
                item.status === 'error' ? 'label-danger' :
                item.status === 'uploading' || item.status === 'processing' ? 'label-info' : 'label-default'
            );
        }
        if (meta) {
            if (item.meta) { meta.innerHTML = item.meta; }
            else { meta.textContent = fmtSize(item.file.size); }
        }
        if (err) {
            err.textContent = item.error || '';
            err.style.display = item.error ? 'block' : 'none';
        }
    }
    function addFiles(files) {
        for (var i = 0; i < files.length; i++) {
            var f = files[i];
            if (!/\.(mp3|wav|flac|ogg|oga|opus|m4a|aac|wma|ape|amr|aiff|aif|wv|mp2|ac3|dts|mka|m4b|caf|mid|midi)$/i.test(f.name)) {
                continue;
            }
            if (f.size <= 0) { continue; }
            if (f.size > cfg.maxBytes) {
                alert(f.name + ' 超过 ' + (cfg.maxBytes / 1073741824).toFixed(0) + 'GB 上限。');
                continue;
            }
            var item = { id: newId(), file: f, status: 'waiting', statusText: '等待上传', progress: 0, meta: '', error: '' };
            queue.push(item);
            var row = document.createElement('div');
            row.id = 'qm-row-' + item.id;
            row.style.cssText = 'border:1px solid #e6ebf2;border-radius:8px;background:#fff;padding:10px 12px;margin-bottom:8px';
            row.innerHTML =
                '<div style="display:flex;align-items:center;gap:10px">' +
                    '<div style="flex:1;min-width:0">' +
                        '<div style="display:flex;align-items:center;gap:8px">' +
                            '<strong class="qm-name" style="font-size:13px;color:#333;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></strong>' +
                            '<span class="qm-badge label label-default" style="font-weight:normal">等待上传</span>' +
                        '</div>' +
                        '<div class="qm-meta" style="font-size:12px;color:#8a97a6;margin-top:3px"></div>' +
                        '<div style="height:6px;background:#eef2f7;border-radius:4px;overflow:hidden;margin-top:8px">' +
                            '<div class="qm-bar-inner" style="height:100%;width:0;background:#31c27c;transition:width .2s"></div>' +
                        '</div>' +
                        '<div class="qm-error" style="display:none;color:#d9534f;font-size:12px;margin-top:6px"></div>' +
                    '</div>' +
                    '<div class="qm-actions" style="white-space:nowrap"></div>' +
                '</div>';
            row.querySelector('.qm-name').textContent = f.name;
            row.querySelector('.qm-meta').textContent = fmtSize(f.size);
            list.insertBefore(row, list.firstChild);
            renderItem(item);
        }
        updateSummary();
        run();
    }
    function updateSummary() {
        var done = 0, err = 0, active = 0;
        queue.forEach(function (x) {
            if (x.status === 'done') { done++; }
            else if (x.status === 'error') { err++; }
            else if (x.status !== 'waiting') { active++; }
        });
        summary.textContent = '共 ' + queue.length + ' 个，已入库 ' + done + (err ? '，失败 ' + err : '') + (active ? '，进行中 ' + active : '');
    }
    function run() {
        if (running) { return; }
        var item = null;
        for (var i = 0; i < queue.length; i++) {
            if (queue[i].status === 'waiting') { item = queue[i]; break; }
        }
        if (!item) { return; }
        running = true;
        uploadItem(item).then(function () {
            running = false;
            updateSummary();
            run();
        }, function (err) {
            item.error = err.message || String(err);
            setStatus(item, 'error', '失败');
            updateSummary();
            running = false;
            run();
        });
    }
    async function uploadItem(item) {
        setStatus(item, 'uploading', '上传中');
        var chunks = Math.ceil(item.file.size / cfg.chunkSize);
        for (var i = 0; i < chunks; i++) {
            var start = i * cfg.chunkSize;
            var blob = item.file.slice(start, Math.min(start + cfg.chunkSize, item.file.size));
            await post(cfg.endpoint + '?ajax=chunk', {
                act: 'chunk',
                upload_id: item.id,
                chunk_index: i,
                chunks: chunks,
                chunk: blob
            });
            item.progress = Math.round(((i + 1) / chunks) * 85);
            renderItem(item);
        }
        setStatus(item, 'processing', '读取标签');
        item.progress = 90;
        renderItem(item);
        var res = await post(cfg.endpoint + '?ajax=finish', {
            act: 'finish',
            upload_id: item.id,
            name: item.file.name,
            size: item.file.size,
            chunks: chunks
        });
        item.progress = 100;
        item.meta = '<span style="color:#31c27c">' + escapeHtml(res.title) + '</span>' +
            (res.artist ? ' · ' + escapeHtml(res.artist) : '') +
            (res.album ? ' · ' + escapeHtml(res.album) : '') +
            (res.duration ? ' · ' + Math.floor(res.duration / 60) + ':' + ('0' + (res.duration % 60)).slice(-2) : '');
        if (res.warning) { item.error = res.warning; }
        setStatus(item, 'done', '已入库');
        var actions = document.querySelector('#qm-row-' + item.id + ' .qm-actions');
        if (actions) {
            var a = document.createElement('a');
            a.href = res.edit_url;
            a.className = 'btn btn-default btn-xs';
            a.textContent = '编辑';
            actions.appendChild(a);
        }
        updateSummary();
    }
    function escapeHtml(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    input.onchange = function () { addFiles(input.files); input.value = ''; };
    ['dragenter', 'dragover'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.style.borderColor = '#31c27c'; drop.style.background = '#f3fff9'; });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.style.borderColor = '#cfd8e3'; drop.style.background = '#fafcff'; });
    });
    drop.addEventListener('drop', function (e) {
        if (e.dataTransfer && e.dataTransfer.files) { addFiles(e.dataTransfer.files); }
    });
    document.getElementById('qm-clear').onclick = function () {
        queue = queue.filter(function (x) { return x.status !== 'done'; });
        Array.prototype.slice.call(list.querySelectorAll('[id^="qm-row-"]')).forEach(function (row) {
            var id = row.id.replace('qm-row-', '');
            if (!queue.some(function (x) { return x.id === id; })) { row.remove(); }
        });
        updateSummary();
    };
    window.addEventListener('beforeunload', function (e) {
        if (queue.some(function (x) { return x.status === 'uploading' || x.status === 'processing'; })) {
            e.preventDefault();
            e.returnValue = '';
        }
    });
})();
</script>
