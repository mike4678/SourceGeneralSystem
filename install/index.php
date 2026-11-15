<?php
/* ---------------------------------------------------- */
/* Source 后台管理系统 · 安装向导
/* 用法：把整包解压到站点根目录，浏览器访问 /install/index.php
/* 流程：环境检查 → 填数据库与管理员账号 → 自动建库/导表/写配置
/* 安装完成后请删除 install 目录，再做模板安装。
/* ---------------------------------------------------- */
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');
@ini_set('default_charset', 'utf-8');
header('Content-Type: text/html; charset=utf-8');
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}
@session_start();

$ROOT         = dirname(__DIR__);
$configFile   = $ROOT . '/kernl/config.Class.php';
$sqlFile      = __DIR__ . '/install.sql';
$layoutFile   = __DIR__ . '/seed_index_head.html';
$installed    = is_file($configFile);
$errors       = array();
$success      = false;
$post         = $_SERVER['REQUEST_METHOD'] === 'POST';

function e($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

/* ---------- 环境检查 ---------- */
function env_checks($root)
{
    $checks = array();
    $checks[] = array('PHP 版本 ≥ 7.0', PHP_VERSION_ID >= 70000, '当前 ' . PHP_VERSION);
    $checks[] = array('mysqli 扩展', extension_loaded('mysqli'), '安装向导与系统都依赖 mysqli');
    $checks[] = array('json 扩展', extension_loaded('json'), '模板配置解析依赖');
    $checks[] = array('session 可用', function_exists('session_start'), '后台登录依赖');
    $checks[] = array('ZipArchive（模板安装用）', class_exists('ZipArchive'), '缺此项仍可装系统，但后台上传模板会失败');
    foreach (array('kernl' => '写入配置', 'logs' => '写错误日志', 'template' => '模板目录', 'admin/system' => '释放后台页', 'software' => '本地软件目录') as $dir => $why) {
        $path = $root . '/' . $dir;
        if (!is_dir($path)) {
            @mkdir($path, 0755, true);
        }
        $checks[] = array($dir . '/ 可写', is_dir($path) && is_writable($path), $why);
    }
    return $checks;
}

$checks  = env_checks($ROOT);
$envOk   = true;
foreach ($checks as $c) {
    if (!$c[1] && strpos($c[0], 'ZipArchive') === false) {
        $envOk = false;
    }
}

/* ---------- 工具：按引号安全拆分 SQL ---------- */
function sql_split($sql)
{
    $out = array();
    $cur = '';
    $len = strlen($sql);
    $inS = false; $inD = false; $inB = false; $esc = false; $inLine = false; $inBlock = false;
    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $nx = ($i + 1 < $len) ? $sql[$i + 1] : '';
        if ($inLine) {
            if ($ch === "\n") { $inLine = false; $cur .= "\n"; }
            continue;
        }
        if ($inBlock) {
            if ($ch === '*' && $nx === '/') { $inBlock = false; $i++; }
            continue;
        }
        if (!$inS && !$inD && !$inB) {
            if ($ch === '-' && $nx === '-') { $inLine = true; $i++; continue; }
            if ($ch === '#') { $inLine = true; continue; }
            if ($ch === '/' && $nx === '*') { $inBlock = true; $i++; continue; }
        }
        if ($esc) { $cur .= $ch; $esc = false; continue; }
        if ($ch === '\\' && ($inS || $inD)) { $cur .= $ch; $esc = true; continue; }
        if ($ch === "'" && !$inD && !$inB) { $inS = !$inS; $cur .= $ch; continue; }
        if ($ch === '"' && !$inS && !$inB) { $inD = !$inD; $cur .= $ch; continue; }
        if ($ch === '`' && !$inS && !$inD) { $inB = !$inB; $cur .= $ch; continue; }
        if ($ch === ';' && !$inS && !$inD && !$inB) {
            if (trim($cur) !== '') { $out[] = trim($cur); }
            $cur = '';
            continue;
        }
        $cur .= $ch;
    }
    if (trim($cur) !== '') { $out[] = trim($cur); }
    return $out;
}

/** 与原系统 Account::PwdEnc 完全一致的密码加密（保证登录可用） */
function pwd_enc($data, $key)
{
    $data = (string)$data;
    $key  = md5((string)$key);
    $x = 0; $len = strlen($data); $l = strlen($key); $char = ''; $str = '';
    for ($i = 0; $i < $len; $i++) {
        if ($x == $l) { $x = 0; }
        $char .= $key[$x];
        $x++;
    }
    for ($i = 0; $i < $len; $i++) {
        $str .= chr((ord($data[$i]) + ord($char[$i])) % 256);
    }
    return base64_encode($str);
}

function guess_host()
{
    if (!empty($_SERVER['HTTP_HOST'])) {
        return 'http://' . $_SERVER['HTTP_HOST'];
    }
    return 'http://localhost';
}

/* ---------- 安装处理 ---------- */
if ($post && !$installed) {
    $dbHost = trim((string)(isset($_POST['db_host']) ? $_POST['db_host'] : '127.0.0.1'));
    $dbPort = trim((string)(isset($_POST['db_port']) ? $_POST['db_port'] : '3306'));
    $dbUser = trim((string)(isset($_POST['db_user']) ? $_POST['db_user'] : ''));
    $dbPass = (string)(isset($_POST['db_pass']) ? $_POST['db_pass'] : '');
    $dbName = trim((string)(isset($_POST['db_name']) ? $_POST['db_name'] : ''));
    $dbCreate = !empty($_POST['db_create']);
    $admUser = trim((string)(isset($_POST['admin_user']) ? $_POST['admin_user'] : 'admin'));
    $admPass = (string)(isset($_POST['admin_pass']) ? $_POST['admin_pass'] : '');
    $admPass2 = (string)(isset($_POST['admin_pass2']) ? $_POST['admin_pass2'] : '');
    $siteName = trim((string)(isset($_POST['site_name']) ? $_POST['site_name'] : ''));
    $siteUrl  = trim((string)(isset($_POST['site_url']) ? $_POST['site_url'] : ''));

    if (!$envOk) { $errors[] = '环境检查未通过，请先解决上面标红项。'; }
    if ($dbHost === '' || $dbUser === '' || $dbName === '') { $errors[] = '数据库主机、用户名、库名不能为空。'; }
    if (!preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $dbName)) { $errors[] = '数据库名只允许字母、数字、下划线、横线。'; }
    if ($dbPort === '') { $dbPort = '3306'; }
    if (!preg_match('/^\d{1,5}$/', $dbPort)) { $errors[] = '数据库端口不合法。'; }
    if ($admUser === '' || !preg_match('/^[A-Za-z0-9_.\-]{2,32}$/', $admUser)) { $errors[] = '管理员账号需 2–32 位字母、数字、下划线、点或横线。'; }
    if (strlen($admPass) < 6) { $errors[] = '管理员密码至少 6 位。'; }
    if ($admPass !== $admPass2) { $errors[] = '两次输入的管理员密码不一致。'; }
    if ($siteName === '') { $siteName = 'Source 后台管理系统'; }

    if (!$errors) {
        $hostForMysql = ($dbPort === '3306') ? $dbHost : ($dbHost . ':' . $dbPort);
        mysqli_report(MYSQLI_REPORT_OFF);
        $link = @mysqli_connect($hostForMysql, $dbUser, $dbPass);
        if (!$link) {
            $errNo = mysqli_connect_errno();
            $errMsg = mysqli_connect_error();
            $errors[] = '数据库连接失败（' . $errNo . '）：' . ($errMsg !== '' ? $errMsg : '无法连接到 ' . $hostForMysql . '，请确认 MySQL 已启动、主机/端口/账号密码正确。');
        } else {
            mysqli_set_charset($link, 'utf8mb4');
            $exists = @mysqli_query($link, 'SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = \'' . mysqli_real_escape_string($link, $dbName) . '\'');
            $has = $exists ? (mysqli_num_rows($exists) > 0) : false;
            if (!$has) {
                if (!$dbCreate) {
                    $errors[] = '数据库 ' . $dbName . ' 不存在，且未勾选“自动创建”。';
                } elseif (!@mysqli_query($link, 'CREATE DATABASE `' . str_replace('`', '', $dbName) . '` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci')) {
                    $errors[] = '创建数据库失败：' . mysqli_error($link);
                }
            }
            if (mysqli_select_db($link, $dbName)) {
                mysqli_set_charset($link, 'utf8mb4');
            } elseif (!$errors) {
                $errors[] = '选择数据库失败：' . mysqli_error($link);
            }

            if (!$errors) {
                $statements = sql_split((string)file_get_contents($sqlFile));
                $done = 0;
                foreach ($statements as $stmt) {
                    if (!@mysqli_query($link, $stmt)) {
                        $errors[] = '导入 SQL 失败（第 ' . ($done + 1) . ' 条）：' . mysqli_error($link);
                        break;
                    }
                    $done++;
                }

                if (!$errors) {
                    // 页面外壳模板（后台渲染用），从文件读取，避免长文本塞进 SQL
                    $layout = is_file($layoutFile) ? (string)file_get_contents($layoutFile) : '';
                    mysqli_query($link, "DELETE FROM `zd_system_setting` WHERE `vars`='Index_head_New'");
                    $sql = "INSERT INTO `zd_system_setting` (`vars`,`value`,`备注`) VALUES ('Index_head_New','"
                        . mysqli_real_escape_string($link, $layout) . "','后台页面外壳模板（勿删）')";
                    if (!mysqli_query($link, $sql)) {
                        $errors[] = '写入后台页面模板失败：' . mysqli_error($link);
                    }
                }

                if (!$errors) {
                    // 后台列表页外壳（系统日志页），同样从文件读取
                    $parts = array(
                        'script'     => 'seed_log_script.html',
                        'table_head' => 'seed_log_table_head.html',
                        'table'      => 'seed_log_table.html',
                    );
                    $vals = array();
                    foreach ($parts as $field => $file) {
                        $path = __DIR__ . '/' . $file;
                        $vals[$field] = is_file($path) ? (string)file_get_contents($path) : '';
                    }
                    mysqli_query($link, "DELETE FROM `zd_content_data` WHERE `list`='log'");
                    $sql = "INSERT INTO `zd_content_data` (`list`,`list_name`,`script`,`table_head`,`table`) VALUES ('log','zd_system_log','"
                        . mysqli_real_escape_string($link, $vals['script']) . "','"
                        . mysqli_real_escape_string($link, $vals['table_head']) . "','"
                        . mysqli_real_escape_string($link, $vals['table']) . "')";
                    if (!mysqli_query($link, $sql)) {
                        $errors[] = '写入后台列表页模板失败：' . mysqli_error($link);
                    }
                }

                if (!$errors) {
                    mysqli_query($link, "UPDATE `zd_system_setting` SET `value`='" . mysqli_real_escape_string($link, $siteName) . "' WHERE `vars` IN ('name','corp')");
                    if ($siteUrl !== '') {
                        mysqli_query($link, "INSERT INTO `zd_system_setting` (`vars`,`value`,`备注`) VALUES ('siteurl','" . mysqli_real_escape_string($link, $siteUrl) . "','站点访问地址') ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)");
                    }
                    // 管理员账号（密码算法与原系统一致）
                    $hash = pwd_enc($admPass, 'source');
                    mysqli_query($link, "DELETE FROM `zd_admin_user`");
                    $sql = "INSERT INTO `zd_admin_user` (`username`,`password`,`lastip`,`lasttime`) VALUES ('"
                        . mysqli_real_escape_string($link, $admUser) . "','" . mysqli_real_escape_string($link, $hash) . "','','')";
                    if (!mysqli_query($link, $sql)) {
                        $errors[] = '写入管理员账号失败：' . mysqli_error($link);
                    }

                    // 安装即视为“已完成首次运行”（Is_FirstRun=1），避免装完还被引导去初始化页
                    mysqli_query($link, "INSERT INTO `zd_system_setting` (`vars`,`value`,`备注`) VALUES ('Is_FirstRun','1','是否首次运行') ON DUPLICATE KEY UPDATE `value`='1'");

                    // IP 防火墙默认值（关闭 / 黑名单）
                    mysqli_query($link, "INSERT INTO `zd_system_setting` (`vars`,`value`,`备注`) VALUES ('ipfw_enable','0','IP防火墙：1 启用') ON DUPLICATE KEY UPDATE `vars`=`vars`");
                    mysqli_query($link, "INSERT INTO `zd_system_setting` (`vars`,`value`,`备注`) VALUES ('ipfw_mode','black','IP防火墙：black 黑名单 / white 白名单') ON DUPLICATE KEY UPDATE `vars`=`vars`");

                    // IP 防火墙菜单（幂等）
                    mysqli_query($link, "INSERT INTO `zd_adminlist` (`t_e`,`m_e`,`table`,`menu`,`url`,`page`,`count`) "
                        . "SELECT 'system','ipfirewall','安全防御','IP 防火墙','index.php?/system/ipfirewall','system/ipfirewall.php',5 "
                        . "FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `zd_adminlist` WHERE `t_e`='system' AND `m_e`='ipfirewall')");
                }
            }
            mysqli_close($link);
        }

        /* ---------- 写配置文件 ---------- */
        if (!$errors) {
            $cfg = "<?php\n"
                . "/* 由安装向导于 " . date('Y-m-d H:i:s') . " 生成 */\n"
                . "date_default_timezone_set(\"Asia/Shanghai\");\n"
                . "define(\"DBSERVER\", " . var_export($hostForMysql, true) . ");\n"
                . "define(\"USER\", " . var_export($dbUser, true) . ");\n"
                . "define(\"PASSWORD\", " . var_export($dbPass, true) . ");\n"
                . "define(\"DB\", " . var_export($dbName, true) . ");\n"
                . "define(\"Time\", date(\"Y/m/d H:i:s\", time()));\n"
                . "define(\"Debug\", \"Off\");\n"
                . "define(\"ip_key\", \"\");\n"
                . "define(\"ip_license\", \"\");\n";
            if (@file_put_contents($configFile, $cfg, LOCK_EX) === false) {
                $errors[] = '配置写入失败：kernl/ 目录不可写，请手动创建 kernl/config.Class.php 或调整权限。';
            } elseif (!is_dir($ROOT . '/template/.manifests')) {
                @mkdir($ROOT . '/template/.manifests', 0755, true);
            }
        }
    }

    if (!$errors) {
        $success = true;
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>安装向导 · Source 后台管理系统</title>
<style>
* { box-sizing: border-box; }
body { margin: 0; background: #f4f6fb; color: #2c3345; font: 14px/1.7 -apple-system, "Segoe UI", "Microsoft YaHei", sans-serif; }
.wrap { max-width: 880px; margin: 32px auto 60px; padding: 0 16px; }
.card { background: #fff; border-radius: 10px; box-shadow: 0 6px 24px rgba(24, 39, 75, .08); padding: 26px 28px; margin-bottom: 18px; }
h1 { font-size: 22px; margin: 0 0 6px; }
h2 { font-size: 15px; margin: 0 0 12px; color: #556; letter-spacing: .4px; }
.sub { color: #78829d; margin: 0 0 18px; }
table { width: 100%; border-collapse: collapse; }
td { padding: 6px 0; vertical-align: middle; }
.lbl { width: 150px; color: #556; }
input[type=text], input[type=password] { width: 100%; padding: 9px 11px; border: 1px solid #d8dded; border-radius: 6px; font-size: 14px; background: #fbfcff; }
input:focus { outline: none; border-color: #4a7dff; background: #fff; }
.ok { color: #12a05c; }
.bad { color: #d33; }
.muted { color: #929ab0; }
.note { background: #f4f7ff; border-left: 3px solid #4a7dff; padding: 10px 14px; border-radius: 0 6px 6px 0; color: #556; }
.btn { display: inline-block; border: 0; border-radius: 7px; background: #4a7dff; color: #fff; padding: 11px 26px; font-size: 15px; cursor: pointer; }
.btn:hover { background: #3768e6; }
.btn[disabled] { background: #b9c4dd; cursor: not-allowed; }
.err { background: #fff1f0; border: 1px solid #ffd0c9; color: #b3261e; border-radius: 7px; padding: 12px 14px; margin-bottom: 14px; }
.err ul { margin: 0; padding-left: 18px; }
.done { text-align: center; padding: 10px 0 4px; }
.done .tick { font-size: 42px; color: #12a05c; line-height: 1; }
.kv { display: flex; flex-wrap: wrap; gap: 10px; justify-content: center; margin-top: 14px; }
.kv a { background: #f0f4ff; border: 1px solid #dbe4ff; color: #2d55c8; text-decoration: none; padding: 9px 16px; border-radius: 7px; }
.kv a:hover { background: #e5ecff; }
footer { text-align: center; color: #a3abc2; font-size: 12px; }
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <h1>Source 后台管理系统 · 安装向导</h1>
    <p class="sub">本包只含系统本体与默认模板 default；其它模板安装后再从「后台 → 模板管理」上传。</p>

<?php if ($installed): ?>
    <div class="note">检测到 <code>kernl/config.Class.php</code> 已存在，系统已安装，安装向导已锁定。<br>
      如需重新安装，请先备份并删除该配置文件（会丢失现有数据，务必谨慎）。</div>
    <div class="kv" style="margin-top:18px">
      <a href="../admin/login.php">进入后台登录</a>
      <a href="../index.php">打开前台</a>
    </div>
<?php elseif ($success): ?>
    <div class="done">
      <div class="tick">✓</div>
      <h1 style="margin-top:8px">安装完成</h1>
      <p class="sub">数据库已导入，配置文件已生成，管理员账号已创建。</p>
      <div class="kv">
        <a href="../admin/login.php">进入后台登录</a>
        <a href="../index.php">打开前台（default 模板）</a>
      </div>
      <p class="note" style="text-align:left;margin-top:20px">安全提示：请立即删除站点根目录下的 <code>install/</code> 文件夹，或用 Nginx/Apache 规则禁止访问，避免被他人重复安装。</p>
    </div>
<?php else: ?>
    <?php if ($errors): ?>
      <div class="err"><strong>安装未完成，请修正以下问题：</strong><ul><?php foreach ($errors as $er): ?><li><?php echo e($er); ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <h2>一、环境检查</h2>
    <table>
    <?php foreach ($checks as $c): ?>
      <tr>
        <td class="lbl"><?php echo e($c[0]); ?></td>
        <td style="width:70px" class="<?php echo $c[1] ? 'ok' : 'bad'; ?>"><?php echo $c[1] ? '通过' : '未通过'; ?></td>
        <td class="muted"><?php echo e($c[2]); ?></td>
      </tr>
    <?php endforeach; ?>
    </table>

    <h2 style="margin-top:26px">二、数据库与管理员</h2>
    <form method="post" action="">
      <table>
        <tr><td class="lbl">数据库主机</td><td><input type="text" name="db_host" value="<?php echo e(isset($_POST['db_host']) ? $_POST['db_host'] : '127.0.0.1'); ?>" placeholder="127.0.0.1 或 localhost"></td></tr>
        <tr><td class="lbl">端口</td><td><input type="text" name="db_port" value="<?php echo e(isset($_POST['db_port']) ? $_POST['db_port'] : '3306'); ?>"></td></tr>
        <tr><td class="lbl">用户名</td><td><input type="text" name="db_user" value="<?php echo e(isset($_POST['db_user']) ? $_POST['db_user'] : 'root'); ?>"></td></tr>
        <tr><td class="lbl">密码</td><td><input type="password" name="db_pass" value="<?php echo e(isset($_POST['db_pass']) ? $_POST['db_pass'] : ''); ?>"></td></tr>
        <tr><td class="lbl">数据库名</td><td><input type="text" name="db_name" value="<?php echo e(isset($_POST['db_name']) ? $_POST['db_name'] : 'newsource'); ?>" placeholder="库不存在时按下方勾选处理"></td></tr>
        <tr><td class="lbl">自动建库</td><td><label><input type="checkbox" name="db_create" value="1" <?php echo (!isset($_POST['db_create']) || $_POST['db_create']) ? 'checked' : ''; ?>> 库不存在时自动创建（utf8mb4）</label></td></tr>
        <tr><td class="lbl">管理员账号</td><td><input type="text" name="admin_user" value="<?php echo e(isset($_POST['admin_user']) ? $_POST['admin_user'] : 'admin'); ?>"></td></tr>
        <tr><td class="lbl">管理员密码</td><td><input type="password" name="admin_pass" value="" placeholder="至少 6 位"></td></tr>
        <tr><td class="lbl">确认密码</td><td><input type="password" name="admin_pass2" value=""></td></tr>
        <tr><td class="lbl">站点名称</td><td><input type="text" name="site_name" value="<?php echo e(isset($_POST['site_name']) ? $_POST['site_name'] : 'Source 后台管理系统'); ?>"></td></tr>
        <tr><td class="lbl">站点地址</td><td><input type="text" name="site_url" value="<?php echo e(isset($_POST['site_url']) ? $_POST['site_url'] : guess_host()); ?>"></td></tr>
      </table>
      <p style="margin:22px 0 0">
        <button class="btn" type="submit" <?php echo $envOk ? '' : 'disabled'; ?>>开始安装</button>
        <span class="muted" style="margin-left:12px">将创建 9 张系统表，导入默认后台菜单与设置；不会写入任何模板数据。</span>
      </p>
    </form>
<?php endif; ?>
  </div>
  <footer>Source Admin System · 安装向导</footer>
</div>
</body>
</html>
