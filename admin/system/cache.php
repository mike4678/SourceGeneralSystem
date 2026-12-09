<?php
/* ----------------------------------------------------
 * 系统 · 缓存与 Redis
 * - 缓存驱动：自动（Redis 优先，连不上自动降级文件）/ 仅 Redis / 仅文件 / 关闭
 * - Redis 连接参数：主机、端口、密码、库号、前缀、超时、默认过期时间
 * - 可选：Redis 会话共享（多台 PHP 机器共用登录态）
 * - 一键测试连接、清空本站缓存、查看缓存日志
 * ---------------------------------------------------- */
if (!defined('source')) {
    header("Location: ../login.php");
    exit;
}

$notice = '';
$noticeType = 'success';

/* 首次访问自动登记菜单（老站升级无需重装数据库） */
$hasMenu = $dou->fetch_array($dou->query(
    "SELECT `m_e` FROM `zd_adminlist` WHERE `t_e`='system' AND `m_e`='cache' LIMIT 1"
));
if (!$hasMenu) {
    $dou->query("INSERT INTO `zd_adminlist` (`t_e`,`m_e`,`table`,`menu`,`url`,`page`,`count`) VALUES "
        . "('system','cache','系统','缓存与Redis','index.php?/system/cache','system/cache.php',7)");
}

function scache_put($dou, $key, $value, $note = '缓存设置')
{
    $exists = $dou->fetch_array($dou->query(
        "SELECT `vars` FROM `zd_system_setting` WHERE `vars` = " . $dou->quote($key) . " LIMIT 1"
    ));
    if (!$exists) {
        return $dou->query("INSERT INTO `zd_system_setting` (`vars`,`value`,`备注`) VALUES ("
            . $dou->quote($key) . "," . $dou->quote($value) . "," . $dou->quote($note) . ")");
    }
    return $dou->query("UPDATE `zd_system_setting` SET `value`=" . $dou->quote($value)
        . " WHERE `vars`=" . $dou->quote($key));
}

$act = isset($_POST['act']) ? (string)$_POST['act'] : '';

/* ---------- 处理提交 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $act !== '') {
    if (!sm_csrf_ok()) {
        $notice = '安全校验失败，请刷新页面后重试。';
        $noticeType = 'danger';
    } elseif ($act === 'save') {
        $driver = isset($_POST['cache_driver']) ? (string)$_POST['cache_driver'] : 'auto';
        if (!in_array($driver, array('auto', 'redis', 'file', 'none'), true)) {
            $driver = 'auto';
        }
        $host    = trim((string)(isset($_POST['redis_host']) ? $_POST['redis_host'] : ''));
        $host    = preg_replace('/^[a-z]+:\/\//i', '', $host);
        $host    = preg_replace('/[^A-Za-z0-9\.\-_:\[\]]/', '', $host);
        if (strpos($host, ':') !== false && substr_count($host, ':') === 1) {
            /* 允许直接粘贴 host:port */
            list($host, $portIn) = explode(':', $host, 2);
            if (isset($_POST['redis_port']) && trim((string)$_POST['redis_port']) === '' && (int)$portIn > 0) {
                $_POST['redis_port'] = (int)$portIn;
            }
        }
        $port    = (int)(isset($_POST['redis_port']) ? $_POST['redis_port'] : 6379);
        if ($port <= 0 || $port > 65535) { $port = 6379; }
        $dbNum   = (int)(isset($_POST['redis_db']) ? $_POST['redis_db'] : 0);
        if ($dbNum < 0) { $dbNum = 0; }
        $prefix  = trim((string)(isset($_POST['redis_prefix']) ? $_POST['redis_prefix'] : 'sc'));
        $prefix  = preg_replace('/[^A-Za-z0-9_\-]/', '', $prefix);
        if ($prefix === '') { $prefix = 'sc'; }
        $prefix  = substr($prefix, 0, 20);
        $timeout = (float)(isset($_POST['redis_timeout']) ? $_POST['redis_timeout'] : 2);
        if ($timeout <= 0 || $timeout > 30) { $timeout = 2; }
        $ttl     = (int)(isset($_POST['cache_ttl']) ? $_POST['cache_ttl'] : 300);
        if ($ttl < 10) { $ttl = 10; }
        if ($ttl > 86400 * 7) { $ttl = 86400 * 7; }
        $session = (isset($_POST['redis_session']) && (string)$_POST['redis_session'] === '1') ? '1' : '0';
        /* 模板整页缓存：默认开启，启用后所有前台模板自动接入，不需要逐个模板改代码 */
        $pageCache = (isset($_POST['page_cache']) && (string)$_POST['page_cache'] === '0') ? '0' : '1';
        $pageTtl   = (int)(isset($_POST['page_cache_ttl']) ? $_POST['page_cache_ttl'] : 120);
        if ($pageTtl < 10) { $pageTtl = 10; }
        if ($pageTtl > 3600) { $pageTtl = 3600; }

        /* 密码：留空表示不修改；填 1 个字符 "-" 表示清空（避免把密码明文回显到页面上） */
        $pwdInput = (string)(isset($_POST['redis_password']) ? $_POST['redis_password'] : '');
        $pwdNow   = (string)$dou->Info('redis_password');
        if ($pwdInput === '-') {
            $pwdNow = '';
        } elseif ($pwdInput !== '') {
            $pwdNow = $pwdInput;
        }

        scache_put($dou, 'cache_driver', $driver);
        scache_put($dou, 'redis_host', $host);
        scache_put($dou, 'redis_port', (string)$port);
        scache_put($dou, 'redis_db', (string)$dbNum);
        scache_put($dou, 'redis_prefix', $prefix);
        scache_put($dou, 'redis_timeout', (string)$timeout);
        scache_put($dou, 'cache_ttl', (string)$ttl);
        scache_put($dou, 'redis_password', $pwdNow);
        scache_put($dou, 'redis_session', $session);
        scache_put($dou, 'page_cache', $pageCache);
        scache_put($dou, 'page_cache_ttl', (string)$pageTtl);

        Cache::flush();
        Cache::forgetSettings();
        $dou->OpLog('修改缓存与Redis设置', '驱动=' . $driver . '；地址=' . $host . ':' . $port . '；库=' . $dbNum
            . '；会话共享=' . $session . '；模板页面缓存=' . $pageCache . '（' . $pageTtl . '秒）');
        $notice = '已保存。缓存已清空，配置立即生效（当前请求仍按旧配置运行，刷新页面即可看到新状态）。';
        if ($session === '1' && $driver === 'file') {
            $notice .= ' 注意：会话共享只有“Redis”可用时才会生效，当前为文件缓存。';
            $noticeType = 'warning';
        }
    } elseif ($act === 'flush') {
        $n = Cache::flush();
        Cache::forgetSettings();
        $dou->OpLog('清空缓存', '删除键数=' . (int)$n);
        $notice = '已清空本站缓存，共删除 ' . (int)$n . ' 个键。';
    } elseif ($act === 'test') {
        $host  = trim((string)(isset($_POST['redis_host']) ? $_POST['redis_host'] : ''));
        $host  = preg_replace('/^[a-z]+:\/\//i', '', $host);
        $port  = (int)(isset($_POST['redis_port']) ? $_POST['redis_port'] : 6379);
        $dbNum = (int)(isset($_POST['redis_db']) ? $_POST['redis_db'] : 0);
        $pwdIn = (string)(isset($_POST['redis_password']) ? $_POST['redis_password'] : '');
        $pwd   = ($pwdIn === '' || $pwdIn === '-') ? ((string)$dou->Info('redis_password')) : $pwdIn;
        $to    = (float)(isset($_POST['redis_timeout']) ? $_POST['redis_timeout'] : 2);
        try {
            $cli = new RedisClient(array(
                'host' => $host, 'port' => $port, 'password' => $pwd,
                'database' => $dbNum, 'timeout' => $to > 0 ? $to : 2,
            ));
            $pong = $cli->ping();
            $info = $cli->serverInfo();
            $msg  = '连接成功：PING → ' . (is_array($pong) ? json_encode($pong) : (string)$pong);
            if (!empty($info['redis_version'])) {
                $msg .= '；版本 ' . $info['redis_version'];
            }
            if (!empty($info['uptime_in_seconds'])) {
                $msg .= '；已运行 ' . round((int)$info['uptime_in_seconds'] / 86400, 1) . ' 天';
            }
            $msg .= '；当前库键数 ' . $cli->dbSize();
            $cli->close();
            $notice = $msg;
        } catch (Exception $e) {
            $notice = '连接失败：' . $e->getMessage();
            $noticeType = 'danger';
        }
    }
}

/* ---------- 当前状态 ---------- */
$cur = array(
    'driver'   => (string)$dou->Info('cache_driver'),
    'host'     => (string)$dou->Info('redis_host'),
    'port'     => (string)$dou->Info('redis_port'),
    'db'       => (string)$dou->Info('redis_db'),
    'prefix'   => (string)$dou->Info('redis_prefix'),
    'timeout'  => (string)$dou->Info('redis_timeout'),
    'ttl'      => (string)$dou->Info('cache_ttl'),
    'session'  => (string)$dou->Info('redis_session'),
    'page'     => (string)$dou->Info('page_cache'),
    'page_ttl' => (string)$dou->Info('page_cache_ttl'),
    'has_pwd'  => (string)$dou->Info('redis_password') !== '',
);
if ($cur['driver'] === '')  { $cur['driver'] = 'auto'; }
if ($cur['page'] === '')    { $cur['page'] = '1'; }
if ($cur['page_ttl'] === '') { $cur['page_ttl'] = '120'; }
if ($cur['port'] === '')    { $cur['port'] = '6379'; }
if ($cur['db'] === '')      { $cur['db'] = '0'; }
if ($cur['prefix'] === '')  { $cur['prefix'] = 'sc'; }
if ($cur['timeout'] === '') { $cur['timeout'] = '2'; }
if ($cur['ttl'] === '')     { $cur['ttl'] = '300'; }

$stats = Cache::stats();
$redisInfo = array();
$redisOk = false;
$redisErr = Cache::error();
if (Cache::redis() !== null) {
    try {
        $redisInfo = Cache::redis()->serverInfo();
        $redisOk = true;
    } catch (Exception $e) {
        $redisErr = $e->getMessage();
    }
}

/* 缓存日志（最近 20 行） */
$logLines = array();
$logFile = ROOT_PATH . 'logs/cache.log';
if (is_file($logFile)) {
    $all = @file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (is_array($all)) {
        $logLines = array_slice($all, -20);
        $logLines = array_reverse($logLines);
    }
}
?>

<div class="row">
<div class="col-xs-12">
<div class="box-content">

<?php if ($notice !== ''): ?>
<div class="alert alert-<?php echo h($noticeType); ?>" style="margin-bottom:14px"><?php echo h($notice); ?></div>
<?php endif; ?>

<h4 style="margin:0 0 10px">缓存与 Redis</h4>
<p class="help-block" style="color:#888;margin:0 0 16px">
    开启后，系统设置、查询中心查询结果、音乐站首页数据等会缓存到 Redis（未安装 Redis 时自动用文件缓存），
    减少数据库查询。<b>所有前台模板的整页缓存也统一在这里控制</b>：启用后无需逐个模板改代码，自动接入。
    Redis 连不上时会自动降级，不会影响站点访问。<br>
    本系统使用纯 PHP 实现的 Redis 客户端，<b>不需要安装 phpredis 扩展</b>，也不需要 composer 依赖。
</p>

<div class="row" style="margin-bottom:14px">
    <div class="col-sm-3">
        <div class="panel panel-default" style="margin:0">
            <div class="panel-body">
                <div style="color:#999;font-size:12px">当前驱动</div>
                <div style="font-size:20px;font-weight:600;color:<?php echo $stats['driver'] === 'redis' ? '#31c27c' : ($stats['driver'] === 'file' ? '#f0a020' : '#999'); ?>">
                    <?php echo h(Cache::driverLabel()); ?>
                </div>
                <div style="color:#999;font-size:12px;margin-top:6px">键前缀 <code><?php echo h($stats['prefix']); ?></code></div>
            </div>
        </div>
    </div>
    <div class="col-sm-3">
        <div class="panel panel-default" style="margin:0">
            <div class="panel-body">
                <div style="color:#999;font-size:12px">本站缓存键</div>
                <div style="font-size:20px;font-weight:600"><?php echo (int)$stats['keys']; ?></div>
                <div style="color:#999;font-size:12px;margin-top:6px">本次请求命中 <?php echo (int)$stats['hits']; ?> / 未命中 <?php echo (int)$stats['misses']; ?></div>
            </div>
        </div>
    </div>
    <div class="col-sm-3">
        <div class="panel panel-default" style="margin:0">
            <div class="panel-body">
                <div style="color:#999;font-size:12px">本次请求命中率</div>
                <div style="font-size:20px;font-weight:600"><?php echo h((string)$stats['hit_rate']); ?>%</div>
                <div style="color:#999;font-size:12px;margin-top:6px">单次请求内的命中比例</div>
            </div>
        </div>
    </div>
    <div class="col-sm-3">
        <div class="panel panel-default" style="margin:0">
            <div class="panel-body">
                <div style="color:#999;font-size:12px">Redis 服务</div>
                <div style="font-size:20px;font-weight:600;color:<?php echo $redisOk ? '#31c27c' : '#c00'; ?>">
                    <?php echo $redisOk ? '已连接' : '未连接'; ?>
                </div>
                <div style="color:#999;font-size:12px;margin-top:6px">
                    <?php if ($redisOk): ?>
                        版本 <?php echo h(isset($redisInfo['redis_version']) ? $redisInfo['redis_version'] : '-'); ?>
                        · 内存 <?php echo h(isset($redisInfo['used_memory_human']) ? $redisInfo['used_memory_human'] : '-'); ?>
                    <?php else: ?>
                        <?php echo h($redisErr !== '' ? $redisErr : '未配置'); ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($stats['driver'] === 'file' && $cur['driver'] === 'redis'): ?>
<div class="alert alert-warning">
    你选择了“仅 Redis”，但当前 Redis 不可用，系统已临时降级为文件缓存。请检查地址/端口/密码，或用下方“测试连接”排查。
</div>
<?php endif; ?>

<div class="panel panel-default">
    <div class="panel-heading">缓存与 Redis 设置</div>
    <div class="panel-body">
        <form method="post" class="form-horizontal">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="save">

            <div class="form-group">
                <label class="col-sm-2 control-label">缓存驱动</label>
                <div class="col-sm-10">
                    <select name="cache_driver" class="form-control" style="max-width:320px">
                        <option value="auto"  <?php echo $cur['driver'] === 'auto' ? 'selected' : ''; ?>>自动（优先 Redis，连不上用文件缓存）</option>
                        <option value="redis" <?php echo $cur['driver'] === 'redis' ? 'selected' : ''; ?>>仅 Redis（连不上时仍降级文件）</option>
                        <option value="file"  <?php echo $cur['driver'] === 'file' ? 'selected' : ''; ?>>仅文件缓存（不用 Redis）</option>
                        <option value="none"  <?php echo $cur['driver'] === 'none' ? 'selected' : ''; ?>>关闭缓存</option>
                    </select>
                    <p class="help-block" style="margin:6px 0 0;color:#888">推荐“自动”。关闭缓存后系统回到每次查库的模式，功能不受影响，只是慢一些。</p>
                </div>
            </div>

            <div class="form-group">
                <label class="col-sm-2 control-label">Redis 地址</label>
                <div class="col-sm-4">
                    <input type="text" name="redis_host" class="form-control" value="<?php echo h($cur['host']); ?>" placeholder="127.0.0.1">
                </div>
                <label class="col-sm-1 control-label">端口</label>
                <div class="col-sm-2">
                    <input type="number" name="redis_port" class="form-control" value="<?php echo h($cur['port']); ?>" placeholder="6379">
                </div>
                <label class="col-sm-1 control-label">库号</label>
                <div class="col-sm-2">
                    <input type="number" name="redis_db" class="form-control" value="<?php echo h($cur['db']); ?>" min="0" max="15">
                </div>
            </div>

            <div class="form-group">
                <label class="col-sm-2 control-label">密码</label>
                <div class="col-sm-4">
                    <input type="text" name="redis_password" class="form-control" autocomplete="new-password"
                           placeholder="<?php echo $cur['has_pwd'] ? '已设置（留空不修改，填 - 清空）' : '没有密码就留空'; ?>">
                    <p class="help-block" style="margin:6px 0 0;color:#888">出于安全考虑不回显已保存的密码。</p>
                </div>
                <label class="col-sm-1 control-label">超时</label>
                <div class="col-sm-2">
                    <input type="number" step="0.5" name="redis_timeout" class="form-control" value="<?php echo h($cur['timeout']); ?>" min="0.5" max="30">
                    <p class="help-block" style="margin:6px 0 0;color:#888">秒</p>
                </div>
            </div>

            <div class="form-group">
                <label class="col-sm-2 control-label">键前缀</label>
                <div class="col-sm-4">
                    <input type="text" name="redis_prefix" class="form-control" value="<?php echo h($cur['prefix']); ?>" maxlength="20">
                    <p class="help-block" style="margin:6px 0 0;color:#888">多个站点共用一个 Redis 时用来区分，只用字母数字下划线。</p>
                </div>
                <label class="col-sm-1 control-label">默认过期</label>
                <div class="col-sm-2">
                    <input type="number" name="cache_ttl" class="form-control" value="<?php echo h($cur['ttl']); ?>" min="10">
                    <p class="help-block" style="margin:6px 0 0;color:#888">秒</p>
                </div>
            </div>

            <div class="form-group">
                <label class="col-sm-2 control-label">会话共享</label>
                <div class="col-sm-10">
                    <label class="radio-inline">
                        <input type="radio" name="redis_session" value="0" <?php echo $cur['session'] !== '1' ? 'checked' : ''; ?>> 关闭（用本机 session 文件）
                    </label>
                    <label class="radio-inline">
                        <input type="radio" name="redis_session" value="1" <?php echo $cur['session'] === '1' ? 'checked' : ''; ?>> 开启（登录态存 Redis，多台机器共享）
                    </label>
                    <p class="help-block" style="margin:6px 0 0;color:#888">
                        单机部署不需要开；只有在多台 PHP 前置、需要同一个后台登录态时才开。
                        开启后如果 Redis 挂掉，用户会掉登录态（页面仍可访问）。
                    </p>
                </div>
            </div>

            <div class="form-group">
                <label class="col-sm-2 control-label">模板页面缓存</label>
                <div class="col-sm-10">
                    <label class="radio-inline">
                        <input type="radio" name="page_cache" value="1" <?php echo $cur['page'] !== '0' ? 'checked' : ''; ?>> 开启（所有前台模板自动接入）
                    </label>
                    <label class="radio-inline">
                        <input type="radio" name="page_cache" value="0" <?php echo $cur['page'] === '0' ? 'checked' : ''; ?>> 关闭
                    </label>
                    <label class="control-label" style="margin-left:16px;font-weight:normal">页面缓存时长</label>
                    <input type="number" name="page_cache_ttl" class="form-control" style="display:inline-block;width:100px;margin-left:6px"
                           value="<?php echo h($cur['page_ttl']); ?>" min="10" max="3600"> <span style="color:#999">秒</span>
                    <p class="help-block" style="margin:6px 0 0;color:#888">
                        开启后，只要上面的缓存可用（Redis 或文件缓存），<b>所有前台模板</b>（qqmusic、searchcenter、导航站等）
                        都会自动缓存整页 HTML，无需修改模板代码；只对未登录的访客 GET 请求生效，后台登录态与提交请求一律不缓存。
                        建议 60–300 秒，后台改完内容后最多等这么久前台就会更新（也可点下方「清空本站缓存」立即生效）。
                    </p>
                </div>
            </div>

            <div class="form-group">
                <div class="col-sm-offset-2 col-sm-10">
                    <button class="btn btn-primary btn-sm waves-effect waves-light" type="submit">保存设置</button>
                    <button class="btn btn-default btn-sm" type="submit" name="act" value="test" formnovalidate>测试连接</button>
                    <span style="color:#999;font-size:12px;margin-left:10px">测试会使用上面表单里填的内容（不改动已保存的配置）</span>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="panel panel-default">
    <div class="panel-heading">维护</div>
    <div class="panel-body">
        <form method="post" style="display:inline" onsubmit="return confirm('确定清空本站所有缓存键？清空后首次访问会重新查库。');">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="flush">
            <button class="btn btn-danger btn-sm" type="submit">清空本站缓存</button>
        </form>
        <span style="color:#999;font-size:12px;margin-left:10px">
            只删除前缀 <code><?php echo h($stats['prefix']); ?></code> 下的键，不会动同一个 Redis 里其它站点的数据。
        </span>
    </div>
</div>

<div class="panel panel-default">
    <div class="panel-heading">缓存日志（最近 20 行）</div>
    <div class="panel-body" style="padding:0">
        <?php if (empty($logLines)): ?>
            <div style="padding:20px;text-align:center;color:#999">暂无日志（logs/cache.log）。Redis 正常时不会写日志，出现降级/异常才记录。</div>
        <?php else: ?>
            <pre style="margin:0;padding:12px 16px;max-height:260px;overflow:auto;font-size:12px;line-height:1.6;background:#fbfcfe"><?php
                foreach ($logLines as $line) {
                    echo h($line) . "\n";
                }
            ?></pre>
        <?php endif; ?>
    </div>
</div>

</div>
</div>
</div>