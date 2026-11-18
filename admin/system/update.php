<?php
/* ----------------------------------------------------
 * 系统 · 版本更新
 * - 进入页面自动向 update.csource.com.cn 检查更新（AJAX，不阻塞页面）
 * - 发现新版本弹窗提示，用户同意后下载并安装
 * - 更新包可包含 SQL，安装时自动执行（update.sql / sql/*.sql / update.json 指定）
 * - 覆盖前自动备份到 kernl/cache/update/backup_*
 * ---------------------------------------------------- */
if (!defined('source')) {
    header("Location: ../login.php");
    exit;
}

require_once ROOT_PATH . 'kernl/Updater.class.php';

$notice = '';
$noticeType = 'success';
$report = null;

/* 首次访问自动登记菜单 */
$hasMenu = $dou->fetch_array($dou->query(
    "SELECT `m_e` FROM `zd_adminlist` WHERE `t_e`='system' AND `m_e`='update' LIMIT 1"
));
if (!$hasMenu) {
    $dou->query("INSERT INTO `zd_adminlist` (`t_e`,`m_e`,`table`,`menu`,`url`,`page`,`count`) VALUES "
        . "('system','update','系统','版本更新','index.php?/system/update','system/update.php',5)");
}

$act = isset($_POST['act']) ? (string)$_POST['act'] : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $act !== '') {
    if (!sm_csrf_ok()) {
        $notice = '安全校验失败，请刷新页面后重试。';
        $noticeType = 'danger';
    } elseif ($act === 'save_server') {
        $url = isset($_POST['update_server']) ? trim((string)$_POST['update_server']) : '';
        if ($url === '' || !preg_match('#^http(s)?://#i', $url)) {
            $notice = '更新服务器地址必须以 http:// 或 https:// 开头。';
            $noticeType = 'danger';
        } else {
            Updater::putSetting($db, 'update_server', rtrim($url, '/') . '/');
            @unlink(ROOT_PATH . 'kernl/cache/update_check.json');
            $dou->OpLog('修改更新服务器', '地址=' . rtrim($url, '/') . '/');
            $notice = '更新服务器地址已保存。';
        }
    } elseif ($act === 'install') {
        $expect = isset($_POST['version']) ? (string)$_POST['version'] : '';
        $res = Updater::install($db, null, $expect);
        if (empty($res['ok'])) {
            $notice = '更新失败：' . $res['error'];
            $noticeType = 'danger';
            $dou->OpLog('系统版本更新', '失败：' . $res['error'], '失败');
        } else {
            $report = $res;
            $notice = '已更新到 ' . $res['version'] . '：覆盖 ' . (int)$res['files'] . ' 个文件，备份 ' . (int)$res['backup']
                . ' 个，执行 SQL ' . (int)$res['sql'] . ' 条。';
            $noticeType = 'success';
            $dou->OpLog('系统版本更新', '更新到 ' . $res['version'] . '；文件=' . (int)$res['files']
                . '；SQL=' . (int)$res['sql'] . '；备份=' . $res['backup_dir']);
        }
    }
}

$current = Updater::currentVersion($db);
$server  = Updater::server($db);
$last    = Updater::setting($db, 'update_last_time', '-');
?>

<div class="row">
<div class="col-xs-12">
<div class="box-content">

<?php if ($notice !== ''): ?>
<div class="alert alert-<?php echo h($noticeType); ?>" style="margin-bottom:14px"><?php echo h($notice); ?></div>
<?php endif; ?>

<?php if (is_array($report)): ?>
<div class="panel panel-default">
    <div class="panel-heading">更新结果</div>
    <div class="panel-body">
        <p style="margin:0 0 8px">版本：<b><?php echo h($report['version']); ?></b>　
            覆盖文件：<?php echo (int)$report['files']; ?>　
            备份文件：<?php echo (int)$report['backup']; ?>　
            执行 SQL：<?php echo (int)$report['sql']; ?> 条</p>
        <p style="margin:0 0 8px;color:#666">备份目录：<code><?php echo h($report['backup_dir']); ?></code></p>
        <?php if (!empty($report['skipped'])): ?>
            <p style="margin:0;color:#b26a00">跳过：<?php echo h(implode('、', $report['skipped'])); ?></p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<h4 style="margin:0 0 10px">版本更新</h4>
<p class="help-block" style="color:#888;margin:0 0 16px">
    页面会自动连接更新服务器检查新版本；发现更新后会弹窗询问，确认后自动下载、校验、备份并安装。
    更新包内的 <code>update.sql</code>、<code>sql/*.sql</code> 会自动执行，覆盖的文件备份在
    <code>kernl/cache/update/backup_*</code>。
</p>

<div class="row">
    <div class="col-md-6">
        <div class="panel panel-default">
            <div class="panel-heading">当前版本</div>
            <div class="panel-body">
                <p style="font-size:26px;font-weight:600;margin:0 0 6px;color:#2b6cff">
                    V<?php echo h($current); ?>
                </p>
                <p style="margin:0;color:#888">上次更新：<?php echo h($last !== '' ? $last : '-'); ?></p>
                <p style="margin:8px 0 0;color:#888">更新服务器：<code><?php echo h($server); ?></code></p>
                <p style="margin:14px 0 0">
                    <button type="button" class="btn btn-primary btn-sm" id="sm-check-update">立即检查更新</button>
                </p>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="panel panel-default">
            <div class="panel-heading">更新服务器</div>
            <div class="panel-body">
                <form method="post">
                    <?php echo sm_csrf_field(); ?>
                    <input type="hidden" name="act" value="save_server">
                    <div class="form-group" style="margin-bottom:8px">
                        <input type="text" class="form-control" name="update_server"
                               value="<?php echo h($server); ?>" placeholder="http://update.csource.com.cn:81/">
                    </div>
                    <button class="btn btn-default btn-sm" type="submit">保存地址</button>
                    <span class="help-block" style="margin:6px 0 0;color:#999">留空或格式错误时使用默认地址。</span>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="panel panel-default">
    <div class="panel-heading">检查结果</div>
    <div class="panel-body" id="sm-update-result">
        <p style="margin:0;color:#888">正在连接更新服务器…</p>
    </div>
</div>

<form method="post" id="sm-update-form" style="display:none">
    <?php echo sm_csrf_field(); ?>
    <input type="hidden" name="act" value="install">
    <input type="hidden" name="version" id="sm-update-version" value="">
</form>

<div class="panel panel-default">
    <div class="panel-heading">更新包格式</div>
    <div class="panel-body" style="color:#666;line-height:1.9">
        <p style="margin:0 0 6px">1. zip 根目录就是站点根目录，按原目录结构放文件（如 <code>admin/system/xxx.php</code>）。</p>
        <p style="margin:0 0 6px">2. 需要执行 SQL 时，放 <code>update.sql</code> 或 <code>sql/*.sql</code>；<code>install.sql</code> 不会自动执行。</p>
        <p style="margin:0 0 6px">3. 可选 <code>update.json</code>：<code>{"version":"1.1.0","root":"package","sql":["sql/upgrade.sql"]}</code>。</p>
        <p style="margin:0">4. 覆盖 <code>kernl/config.Class.php</code>、<code>kernl/cache/</code>、<code>admin/backup/</code> 等敏感文件会被跳过。</p>
    </div>
</div>

</div>
</div>
</div>

<script>
(function () {
    var box = document.getElementById('sm-update-result');
    var btn = document.getElementById('sm-check-update');
    var form = document.getElementById('sm-update-form');
    var verInput = document.getElementById('sm-update-version');
    var checking = false;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
        });
    }
    function notesHtml(s) {
        return esc(s).replace(/\r?\n/g, '<br>');
    }

    function render(data) {
        if (!data) { box.innerHTML = '<p style="margin:0;color:#c00">检查失败</p>'; return; }
        if (!data.ok) {
            box.innerHTML = '<p style="margin:0;color:#c00">检查失败：' + esc(data.error || '未知错误') + '</p>'
                + '<p style="margin:6px 0 0;color:#999">服务器：' + esc(data.server || '') + '</p>';
            return;
        }
        if (!data.has_update) {
            box.innerHTML = '<p style="margin:0;color:#090">当前已是最新版本（V' + esc(data.current) + '）。</p>'
                + '<p style="margin:6px 0 0;color:#999">检查时间：' + esc(data.checked_at || '') + '</p>';
            return;
        }
        box.innerHTML = '<div style="padding:2px 0">'
            + '<p style="margin:0 0 6px;font-size:16px">发现新版本：<b style="color:#2b6cff">V' + esc(data.version) + '</b>'
            + (data.force ? ' <span style="color:#c00">（强制更新）</span>' : '') + '</p>'
            + (data.release_date ? '<p style="margin:0 0 6px;color:#888">发布时间：' + esc(data.release_date) + '</p>' : '')
            + (data.notes ? '<div style="margin:8px 0;padding:10px 12px;background:#f7f9fc;border-radius:6px;color:#555">' + notesHtml(data.notes) + '</div>' : '')
            + '<p style="margin:8px 0 0"><button type="button" class="btn btn-primary btn-sm" id="sm-do-update">下载并安装</button></p>'
            + '</div>';
        var doBtn = document.getElementById('sm-do-update');
        if (doBtn) {
            doBtn.onclick = function () { askInstall(data); };
        }
        if (data.force) {
            setTimeout(function () { askInstall(data); }, 300);
        }
    }

    function askInstall(data) {
        var msg = '发现新版本 V' + data.version + '，是否立即下载并安装？';
        if (data.notes) {
            var plain = String(data.notes).replace(/\r/g, '').split('\n').slice(0, 6).join('\n');
            msg += '\n\n更新说明：\n' + plain;
        }
        if (!confirm(msg)) { return; }
        verInput.value = data.version;
        box.innerHTML = '<p style="margin:0;color:#2b6cff">正在下载并安装，请勿关闭页面…</p>';
        form.submit();
    }

    function check(force) {
        if (checking) { return; }
        checking = true;
        if (btn) { btn.disabled = true; btn.innerHTML = '检查中…'; }
        box.innerHTML = '<p style="margin:0;color:#888">正在连接更新服务器…</p>';
        var xhr = new XMLHttpRequest();
        xhr.open('GET', 'update_check.php' + (force ? '?force=1' : '') + '&_=' + new Date().getTime(), true);
        xhr.timeout = 15000;
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) { return; }
            checking = false;
            if (btn) { btn.disabled = false; btn.innerHTML = '立即检查更新'; }
            if (xhr.status !== 200) {
                box.innerHTML = '<p style="margin:0;color:#c00">检查失败：接口返回 HTTP ' + xhr.status + '</p>';
                return;
            }
            var data = null;
            try { data = JSON.parse(xhr.responseText); } catch (e) {}
            render(data);
        };
        xhr.ontimeout = function () {
            checking = false;
            if (btn) { btn.disabled = false; btn.innerHTML = '立即检查更新'; }
            box.innerHTML = '<p style="margin:0;color:#c00">检查超时，请确认更新服务器可访问。</p>';
        };
        xhr.send();
    }

    if (btn) { btn.onclick = function () { check(true); }; }
    check(false);   // 进入页面自动检查
})();
</script>
