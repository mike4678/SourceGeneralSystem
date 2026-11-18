<?php
/* ----------------------------------------------------
 * 系统 · 访问控制
 * - 允许任意网址访问 / 仅允许指定网址（域名白名单）
 * - 白名单支持每行一个域名、*.example.com 通配、host:port
 * - 非白名单域名统一跳转 /host_blocked.php，并写入拦截日志
 * - 本机 localhost / 127.0.0.1 始终放行，保存时自动把当前域名加入名单
 * ---------------------------------------------------- */
if (!defined('source')) {
    header("Location: ../login.php");
    exit;
}

require_once ROOT_PATH . 'kernl/HostGuard.class.php';

$notice = '';
$noticeType = 'success';

/* 首次访问自动登记菜单（老站升级无需重装数据库） */
$hasMenu = $dou->fetch_array($dou->query(
    "SELECT `m_e` FROM `zd_adminlist` WHERE `t_e`='system' AND `m_e`='access' LIMIT 1"
));
if (!$hasMenu) {
    $dou->query("INSERT INTO `zd_adminlist` (`t_e`,`m_e`,`table`,`menu`,`url`,`page`,`count`) VALUES "
        . "('system','access','系统','访问控制','index.php?/system/access','system/access.php',6)");
}

function hostguard_put_setting($dou, $key, $value)
{
    $exists = $dou->fetch_array($dou->query(
        "SELECT `vars` FROM `zd_system_setting` WHERE `vars` = " . $dou->quote($key) . " LIMIT 1"
    ));
    if (!$exists) {
        return $dou->query("INSERT INTO `zd_system_setting` (`vars`,`value`,`备注`) VALUES ("
            . $dou->quote($key) . "," . $dou->quote($value) . "," . $dou->quote('访问控制') . ")");
    }
    return $dou->query("UPDATE `zd_system_setting` SET `value`=" . $dou->quote($value)
        . " WHERE `vars`=" . $dou->quote($key));
}

$act = isset($_POST['act']) ? (string)$_POST['act'] : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $act !== '') {
    if (!sm_csrf_ok()) {
        $notice = '安全校验失败，请刷新页面后重试。';
        $noticeType = 'danger';
    } elseif ($act === 'save') {
        $mode = (isset($_POST['host_mode']) && $_POST['host_mode'] === 'white') ? 'white' : 'all';
        $raw  = isset($_POST['host_list']) ? (string)$_POST['host_list'] : '';
        $list = array();
        $bad  = array();
        foreach (preg_split('/[\r\n,;]+/', $raw) as $line) {
            $line = trim($line);
            if ($line === '') { continue; }
            $norm = HostGuard::normalize($line);
            if ($norm === '*') {
                $list[] = '*';
                continue;
            }
            if ($norm === '' || !preg_match('/^[a-z0-9\[\]\*\.\-:]{1,255}$/i', $norm)) {
                $bad[] = $line;
                continue;
            }
            $list[] = $norm;
        }
        $list = array_values(array_unique($list));

        $current = HostGuard::currentHost();
        if ($mode === 'white' && $current !== '' && !in_array('*', $list, true)) {
            $covered = false;
            foreach ($list as $rule) {
                if (HostGuard::matches($rule, $current)) { $covered = true; break; }
            }
            if (!$covered) {
                $rule = preg_replace('/:\d+$/', '', $current);
                if ($rule === '') { $rule = $current; }
                $list[] = $rule;
                $notice .= '已自动把当前访问域名 ' . $rule . ' 加入白名单，避免把自己锁在外面。';
            }
        }

        hostguard_put_setting($dou, 'access_host_mode', $mode);
        hostguard_put_setting($dou, 'access_hosts', implode("\n", $list));
        HostGuard::logAction($db, 'mode=' . $mode . '；域名=' . implode(',', $list));

        if (!empty($bad)) {
            $notice .= ($notice === '' ? '' : ' ') . '以下内容格式不正确，已忽略：' . implode('、', $bad);
            $noticeType = 'warning';
        }
        $notice = ($notice === '' ? '访问控制已保存。' : $notice);
    } elseif ($act === 'clearlog') {
        $dou->query("DELETE FROM `zd_system_log` WHERE `method`=" . $dou->quote(HostGuard::LOG_METHOD)
            . " AND `addr`='blocked'");
        $notice = '拦截记录已清空。';
    }
}

$mode    = HostGuard::mode($db);
$hosts   = HostGuard::hosts($db);
$current = HostGuard::currentHost();
$allowed = HostGuard::isAllowed($db, $current);

$logs = array();
$res = $dou->query("SELECT `id`,`ip`,`data`,`time` FROM `zd_system_log` WHERE `method`="
    . $dou->quote(HostGuard::LOG_METHOD) . " AND `addr`='blocked' ORDER BY `id` DESC LIMIT 30");
while ($res && ($row = $dou->fetch_array($res))) {
    $logs[] = $row;
}
?>

<div class="row">
<div class="col-xs-12">
<div class="box-content">

<?php if ($notice !== ''): ?>
<div class="alert alert-<?php echo h($noticeType); ?>" style="margin-bottom:14px"><?php echo h($notice); ?></div>
<?php endif; ?>

<h4 style="margin:0 0 10px">访问控制</h4>
<p class="help-block" style="color:#888;margin:0 0 16px">
    限制哪些网址可以访问<b>后台管理系统</b>（<code>/admin</code>）。选择“仅指定网址”后，不在白名单内的域名访问后台会返回
    <code>/host_blocked.php</code>「请求被拦截」页面，并记录到拦截日志。<br>
    前台查询中心、软件管家等页面不受此项限制。<br>
    支持每行一个域名，也支持 <code>*.example.com</code> 通配子域名、<code>example.com:81</code> 指定端口。
    本机地址（localhost / 127.0.0.1）始终放行。
</p>

<div class="alert alert-<?php echo $allowed ? 'success' : 'danger'; ?>">
    当前访问域名：<b><?php echo h($current !== '' ? $current : '未识别'); ?></b>
    —— <?php echo $allowed ? '已放行' : '会被拦截（保存前请把该域名加入白名单）'; ?>
</div>

<div class="panel panel-default">
    <div class="panel-heading">后台访问范围</div>
    <div class="panel-body">
        <form method="post" class="form-horizontal">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="save">
            <div class="form-group">
                <label class="col-sm-2 control-label">访问模式</label>
                <div class="col-sm-10">
                    <label class="radio-inline">
                        <input type="radio" name="host_mode" value="all" <?php echo $mode === 'all' ? 'checked' : ''; ?>>
                        允许任意网址访问后台
                    </label>
                    <label class="radio-inline">
                        <input type="radio" name="host_mode" value="white" <?php echo $mode === 'white' ? 'checked' : ''; ?>>
                        仅允许指定网址访问后台
                    </label>
                    <p class="help-block" style="margin:6px 0 0;color:#888">
                        选择“仅允许指定网址”时，下面的白名单才会生效；切换为“任意网址”不会删除名单，方便以后再次启用。
                    </p>
                </div>
            </div>
            <div class="form-group">
                <label class="col-sm-2 control-label">允许的网址</label>
                <div class="col-sm-10">
                    <textarea name="host_list" rows="8" class="form-control" style="font-family:Consolas,Menlo,monospace"
                        placeholder="每行一个，例如：&#10;center.csource.com.cn&#10;*.csource.com.cn&#10;search.csource.com.cn:81"><?php echo h(implode("\n", $hosts)); ?></textarea>
                    <p class="help-block" style="margin:6px 0 0;color:#888">
                        只填域名（可带端口），不要带 http:// 与路径；一行一个。保存时会自动把当前访问域名补进名单。
                    </p>
                </div>
            </div>
            <div class="form-group">
                <div class="col-sm-offset-2 col-sm-10">
                    <button class="btn btn-primary btn-sm waves-effect waves-light" type="submit">保存访问控制</button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="panel panel-default">
    <div class="panel-heading" style="display:flex;justify-content:space-between;align-items:center">
        <span>拦截记录（最近 30 条）</span>
        <form method="post" style="margin:0" onsubmit="return confirm('确定清空拦截记录？');">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="clearlog">
            <button class="btn btn-default btn-xs" type="submit">清空记录</button>
        </form>
    </div>
    <div class="panel-body" style="padding:0">
        <table class="table table-striped" style="margin:0">
            <thead><tr><th style="width:160px">时间</th><th style="width:150px">IP</th><th>被拦截域名 / 路径</th></tr></thead>
            <tbody>
            <?php if (empty($logs)): ?>
                <tr><td colspan="3" style="text-align:center;color:#999;padding:20px">暂无拦截记录</td></tr>
            <?php else: foreach ($logs as $row):
                $j = json_decode((string)$row['data'], true);
                $h = is_array($j) && isset($j['host']) ? (string)$j['host'] : '';
                $u = is_array($j) && isset($j['uri']) ? (string)$j['uri'] : '';
            ?>
                <tr>
                    <td><?php echo h((string)$row['time']); ?></td>
                    <td><?php echo h((string)$row['ip']); ?></td>
                    <td><?php echo h($h); ?><?php echo $u !== '' ? ' <span style="color:#999">' . h($u) . '</span>' : ''; ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

</div>
</div>
</div>
