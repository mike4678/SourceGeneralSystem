<?php
/* 系统 · 模块安装：已安装模块 / 本地安装 / 在线安装 */
if (!defined('source')) {
    header('Location: ../login.php');
    exit;
}

function mod_meta($dir, $fallback)
{
    $m = array('name' => $fallback, 'title' => $fallback, 'version' => '-', 'author' => '-', 'description' => '');
    $jf = rtrim($dir, '/\\') . '/module.json';
    if (is_file($jf)) {
        $j = json_decode((string)@file_get_contents($jf), true);
        if (is_array($j)) {
            foreach ($m as $k => $v) {
                if (isset($j[$k]) && $j[$k] !== '') { $m[$k] = (string)$j[$k]; }
            }
        }
    }
    foreach (array('install.xml', 'uninstall.xml') as $xf) {
        $xf = rtrim($dir, '/\\') . '/' . $xf;
        if (!is_file($xf)) { continue; }
        $x = @simplexml_load_string((string)@file_get_contents($xf));
        if ($x === false) { continue; }
        foreach (array('Name' => 'title', 'Title' => 'title', 'Version' => 'version', 'Author' => 'author', 'Description' => 'description') as $a => $b) {
            $v = trim((string)$x->$a);
            if ($v !== '') { $m[$b] = $v; }
        }
        break;
    }
    if ($m['title'] === '') { $m['title'] = $m['name']; }
    return $m;
}

function mod_list()
{
    $out = array();
    $root = rtrim(ROOT_PATH, '/\\') . '/module';
    if (!is_dir($root)) { return $out; }
    foreach ((array)glob($root . '/*', GLOB_ONLYDIR) as $dir) {
        $name = basename($dir);
        if ($name === '' || $name[0] === '_' || $name[0] === '.') { continue; }
        $m = mod_meta($dir, $name);
        $m['dir'] = $name;
        $m['installed'] = is_file($dir . '/Init.Lock') || is_file($dir . '/uninstall.xml');
        $out[] = $m;
    }
    return $out;
}

function mod_rel_ok($p)
{
    $p = str_replace('\\', '/', (string)$p);
    return $p !== '' && strpos($p, '..') === false && $p[0] !== '/'
        && !preg_match('#^[A-Za-z]:#', $p) && preg_match('/^[A-Za-z0-9_\-\/.]+$/', $p);
}

function mod_copy($src, $dst, &$err)
{
    if (is_file($src)) {
        if (!is_dir(dirname($dst)) && !@mkdir(dirname($dst), 0755, true)) { $err = '无法创建目录'; return false; }
        if (!@copy($src, $dst)) { $err = '复制文件失败：' . basename($src); return false; }
        return true;
    }
    if (!is_dir($src)) { $err = '源文件不存在：' . $src; return false; }
    if (!is_dir($dst) && !@mkdir($dst, 0755, true)) { $err = '无法创建目录：' . $dst; return false; }
    foreach ((array)@scandir($src) as $it) {
        if ($it === '.' || $it === '..') { continue; }
        if (!mod_copy($src . '/' . $it, $dst . '/' . $it, $err)) { return false; }
    }
    return true;
}

function mod_rm($dir)
{
    if (!is_dir($dir)) { @unlink($dir); return; }
    foreach ((array)@scandir($dir) as $it) {
        if ($it === '.' || $it === '..') { continue; }
        mod_rm($dir . '/' . $it);
    }
    @rmdir($dir);
}

function mod_install_dir($name, $dir, $dou, &$msg)
{
    $xf = $dir . '/install.xml';
    if (!is_file($xf)) { $msg = '模块包缺少 install.xml'; return false; }
    $x = @simplexml_load_string((string)@file_get_contents($xf));
    if ($x === false) { $msg = 'install.xml 格式无效'; return false; }

    $sqlCount = 0;
    $sf = $dir . '/data.sql';
    if ((string)$x->Type === '1' && is_file($sf)) {
        $sql = (string)@file_get_contents($sf);
        if ($sql !== '' && !preg_match('/[\x{4e00}-\x{9fff}]/u', $sql)) {
            $cv = @iconv('GB18030', 'UTF-8//IGNORE', $sql);
            if ($cv !== false) { $sql = $cv; }
        }
        $sql = str_replace('$InstallSystemTable$', (string)$dou->Info('system_table'), $sql);
        if ((string)$x->Index === '1') {
            $idx = (string)$dou->Info('index_page_all');
            $sql = str_replace('$InstallSystemIndex$', $idx, $sql);
            $sql = str_replace('$InstallSystemIndexCount$', $idx !== '' ? count(explode('|', $idx)) : 1, $sql);
        }
        foreach (preg_split('/;\s*(?:\r\n|\n|$)/', $sql) as $st) {
            $st = trim($st);
            if ($st === '' || $st[0] === '#') { continue; }
            if ($dou->query($st)) { $sqlCount++; }
        }
    }

    $copied = 0;
    foreach (array('IndexFile' => '', 'KernlFile' => 'kernl/', 'ManagerFile' => 'admin/') as $field => $prefix) {
        $raw = trim((string)$x->$field);
        if ($raw === '') { continue; }
        foreach (explode(';', $raw) as $entry) {
            $entry = trim(str_replace('\\', '/', $entry));
            if ($entry === '' || !mod_rel_ok($entry)) { continue; }
            $src = $dir . '/' . $entry;
            $dst = rtrim(ROOT_PATH, '/\\') . '/' . $prefix . $entry;
            $err = '';
            if (!mod_copy($src, $dst, $err)) { $msg = '模块文件释放失败：' . $err; return false; }
            $copied++;
        }
    }
    @rename($xf, $dir . '/uninstall.xml');
    @file_put_contents($dir . '/Init.Lock', date('Y-m-d H:i:s'));
    $msg = '模块安装成功：SQL ' . $sqlCount . ' 条，文件组 ' . $copied . ' 个。';
    return true;
}

function mod_install_zip($zipPath, $fallback, $dou, &$msg)
{
    if (!class_exists('ZipArchive')) { $msg = '服务器未启用 ZipArchive'; return false; }
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) { $msg = '压缩包无法打开'; return false; }
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $e = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        if ($e === '' || strpos($e, "\0") !== false || strpos($e, '..') !== false || $e[0] === '/' || preg_match('#^[A-Za-z]:#', $e)) {
            $zip->close(); $msg = '压缩包内含非法路径：' . $e; return false;
        }
    }
    $tmp = rtrim(ROOT_PATH, '/\\') . '/logs/tmp/module_' . bin2hex(random_bytes(4));
    if (!is_dir(dirname($tmp)) && !@mkdir(dirname($tmp), 0750, true)) { $zip->close(); $msg = '无法创建临时目录'; return false; }
    if (!@mkdir($tmp, 0750, true)) { $zip->close(); $msg = '无法创建解压目录'; return false; }
    if (!$zip->extractTo($tmp)) { $zip->close(); mod_rm($tmp); $msg = '解压失败'; return false; }
    $zip->close();

    $root = $tmp;
    $kids = array_values(array_filter((array)@scandir($tmp), function ($v) { return $v !== '.' && $v !== '..'; }));
    if (count($kids) === 1 && is_file($tmp . '/' . $kids[0] . '/install.xml')) { $root = $tmp . '/' . $kids[0]; }
    if (!is_file($root . '/install.xml')) { mod_rm($tmp); $msg = '模块包缺少 install.xml'; return false; }

    $name = '';
    if (is_file($root . '/module.json')) {
        $j = json_decode((string)@file_get_contents($root . '/module.json'), true);
        if (is_array($j) && isset($j['name'])) { $name = preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$j['name']); }
    }
    if ($name === '') { $name = preg_replace('/[^A-Za-z0-9_\-]/', '', pathinfo((string)$fallback, PATHINFO_FILENAME)); }
    if ($name === '') { mod_rm($tmp); $msg = '模块名不合法'; return false; }

    $rootDir = rtrim(ROOT_PATH, '/\\') . '/module';
    if (!is_dir($rootDir)) { @mkdir($rootDir, 0755, true); }
    $target = $rootDir . '/' . $name;
    if (file_exists($target)) {
        if (!is_dir($rootDir . '/_removed')) { @mkdir($rootDir . '/_removed', 0755, true); }
        @rename($target, $rootDir . '/_removed/' . $name . '_' . date('YmdHis'));
    }
    $err = '';
    if (!mod_copy($root, $target, $err)) { mod_rm($tmp); $msg = '模块文件写入失败：' . $err; return false; }
    mod_rm($tmp);
    return mod_install_dir($name, $target, $dou, $msg);
}

/* 读取远程文本（模块列表 JSON），只返回内容，不落盘 */
function mod_fetch($url, $max, &$err)
{
    $err = '';
    if (!preg_match('#^https?://#i', $url)) { $err = '地址必须以 http:// 或 https:// 开头'; return false; }
    if (!function_exists('curl_init')) { $err = '服务器未启用 curl'; return false; }
    $ch = curl_init($url);
    curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_USERAGENT => 'SourceCenter-Module/1.0'));
    $body = curl_exec($ch);
    if ($body === false) { $err = '下载失败：' . curl_error($ch); curl_close($ch); return false; }
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code < 200 || $code >= 300) { $err = '服务器返回 HTTP ' . $code; return false; }
    if ($max > 0 && strlen($body) > $max) { $err = '返回内容超过大小限制'; return false; }
    return $body;
}

/* 下载模块 zip 到临时文件，不把远程内容读入内存 */
function mod_download($url, $path, $max, &$err)
{
    $err = '';
    if (!preg_match('#^https?://#i', $url)) { $err = '地址必须以 http:// 或 https:// 开头'; return false; }
    if (!function_exists('curl_init')) { $err = '服务器未启用 curl'; return false; }
    $fp = @fopen($path, 'wb');
    if (!$fp) { $err = '临时文件无法写入'; return false; }
    $ch = curl_init($url);
    curl_setopt_array($ch, array(CURLOPT_FILE => $fp, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_USERAGENT => 'SourceCenter-Module/1.0'));
    $ok = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    fclose($fp);
    if ($ok === false) { @unlink($path); $err = '下载失败：' . $cerr; return false; }
    if ($code < 200 || $code >= 300) { @unlink($path); $err = '服务器返回 HTTP ' . $code; return false; }
    if ($max > 0 && filesize($path) > $max) { @unlink($path); $err = '模块包超过大小限制'; return false; }
    return true;
}

function mod_remote($server, &$err)
{
    $err = '';
    $base = rtrim($server, '/');
    $resBase = preg_replace('#/[^/]*\.json$#i', '', $base);
    $urls = array();
    if (preg_match('/\.json$/i', $base)) {
        $urls[] = $base;
    } else {
        foreach (array('/modules.json', '/module/list.json', '/modules/list.json', '/module.json', '/index.json') as $p) {
            $urls[] = $base . $p;
        }
    }
    $last = '';
    foreach ($urls as $u) {
        $body = mod_fetch($u, 2 * 1024 * 1024, $e);
        if ($body === false || trim($body) === '') { $last = $e ?: '返回为空'; continue; }
        $data = json_decode($body, true);
        if (!is_array($data)) { $last = '接口不是 JSON 格式'; continue; }
        $rows = isset($data['modules']) ? $data['modules'] : (isset($data['data']) ? $data['data'] : (isset($data['items']) ? $data['items'] : $data));
        $out = array();
        foreach ((array)$rows as $key => $row) {
            if (!is_array($row)) { continue; }
            $name = isset($row['name']) ? (string)$row['name'] : (is_string($key) ? $key : '');
            $dl = '';
            foreach (array('download', 'url', 'file', 'package', 'zip') as $k) {
                if (isset($row[$k]) && is_string($row[$k]) && $row[$k] !== '') { $dl = $row[$k]; break; }
            }
            if ($name === '' || $dl === '') { continue; }
            if (!preg_match('#^https?://#i', $dl)) { $dl = $resBase . '/' . ltrim($dl, '/'); }
            $dir = rtrim(ROOT_PATH, '/\\') . '/module/' . $name;
            $out[] = array(
                'name' => $name,
                'title' => isset($row['title']) && $row['title'] !== '' ? (string)$row['title'] : $name,
                'version' => isset($row['version']) && $row['version'] !== '' ? (string)$row['version'] : '-',
                'author' => isset($row['author']) ? (string)$row['author'] : '-',
                'description' => isset($row['description']) ? (string)$row['description'] : '',
                'download' => $dl,
                'size' => isset($row['size']) ? (string)$row['size'] : '',
                'installed' => is_dir($dir) && (is_file($dir . '/Init.Lock') || is_file($dir . '/uninstall.xml')),
            );
        }
        if ($out) { return $out; }
        $last = '接口没有可安装模块';
    }
    $err = $last ?: '没有找到模块列表接口';
    return false;
}

function mod_install_page($dou)
{
    $notice = '';
    $noticeType = 'success';
    $tab = isset($_GET['tab']) && in_array($_GET['tab'], array('installed', 'local', 'online'), true) ? (string)$_GET['tab'] : 'installed';

    $server = trim((string)$dou->Info('module_server'));
    $server = rtrim($server !== '' ? $server : 'http://update.csource.com.cn:81/', '/') . '/';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        $action = (string)$_POST['action'];
        $limit = max(1, (int)$dou->Info('upload_size')) * 1024 * 1024;
        if (!sm_csrf_ok()) {
            $notice = '安全校验失败，请刷新页面后重试。';
            $noticeType = 'danger';
        } elseif ($action === 'local_install') {
            $tab = 'local';
            $f = isset($_FILES['zip']) ? $_FILES['zip'] : null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK || (int)$f['size'] <= 0 || (int)$f['size'] > $limit) {
                $notice = '未接收到模块包或大小超限';
                $noticeType = 'danger';
            } elseif (strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) !== 'zip') {
                $notice = '仅支持 .zip';
                $noticeType = 'danger';
            } else {
                $ok = mod_install_zip($f['tmp_name'], (string)$f['name'], $dou, $notice);
                $noticeType = $ok ? 'success' : 'danger';
                $dou->OpLog('安装本地模块', $f['name'] . '：' . $notice, $ok ? '' : '失败');
            }
        } elseif ($action === 'online_install') {
            $tab = 'online';
            $url = isset($_POST['url']) ? trim((string)$_POST['url']) : '';
            $name = isset($_POST['name']) ? preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$_POST['name']) : '';
            $tmp = rtrim(ROOT_PATH, '/\\') . '/logs/tmp/module_dl_' . bin2hex(random_bytes(4)) . '.zip';
            if (!is_dir(dirname($tmp)) && !@mkdir(dirname($tmp), 0750, true)) {
                $notice = '无法创建临时目录';
                $noticeType = 'danger';
            } elseif (!mod_download($url, $tmp, 0, $e)) {
                $notice = '模块下载失败：' . $e;
                $noticeType = 'danger';
            } else {
                $ok = mod_install_zip($tmp, $name !== '' ? $name : basename(parse_url($url, PHP_URL_PATH)), $dou, $notice);
                @unlink($tmp);
                $noticeType = $ok ? 'success' : 'danger';
                $dou->OpLog('在线安装模块', $url . '：' . $notice, $ok ? '' : '失败');
            }
        }
    }

    $installed = mod_list();
    $remote = false;
    $remoteErr = '';
    if ($tab === 'online') { $remote = mod_remote($server, $remoteErr); }
    ?>
<div class="row">
  <div class="col-xs-12">
    <?php if ($notice !== ''): ?>
      <div class="alert alert-<?php echo $noticeType === 'danger' ? 'danger' : 'success'; ?>"><?php echo h($notice); ?></div>
    <?php endif; ?>
    <div class="box-content">
      <ul class="nav nav-tabs" role="tablist">
        <li class="<?php echo $tab === 'installed' ? 'active' : ''; ?>"><a href="index.php?/system/module&tab=installed">已安装模块</a></li>
        <li class="<?php echo $tab === 'local' ? 'active' : ''; ?>"><a href="index.php?/system/module&tab=local">本地安装</a></li>
        <li class="<?php echo $tab === 'online' ? 'active' : ''; ?>"><a href="index.php?/system/module&tab=online">在线安装</a></li>
      </ul>
      <div class="tab-content" style="padding-top:16px">
        <div class="tab-pane <?php echo $tab === 'installed' ? 'active in' : ''; ?>">
          <table class="table table-bordered table-hover">
            <thead><tr><th style="width:130px">目录名</th><th>模块名称</th><th style="width:90px">版本</th><th style="width:110px">作者</th><th style="width:90px">状态</th><th>说明</th></tr></thead>
            <tbody>
            <?php if (!$installed): ?>
              <tr><td colspan="6" style="text-align:center;color:#98a2b3;padding:26px">尚未安装任何模块。</td></tr>
            <?php else: foreach ($installed as $m): ?>
              <tr>
                <td><code><?php echo h($m['dir']); ?></code></td>
                <td><?php echo h($m['title']); ?></td>
                <td><?php echo h($m['version']); ?></td>
                <td><?php echo h($m['author']); ?></td>
                <td><span class="label <?php echo $m['installed'] ? 'label-success' : 'label-default'; ?>"><?php echo $m['installed'] ? '已安装' : '待安装'; ?></span></td>
                <td style="color:#7a8699;font-size:12px"><?php echo h($m['description']); ?></td>
              </tr>
            <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>

        <div class="tab-pane <?php echo $tab === 'local' ? 'active in' : ''; ?>">
          <div class="alert alert-info" style="line-height:1.9">
            zip 根目录需含 <code>install.xml</code>，可选 <code>data.sql</code>、<code>module.json</code>；
            文件释放字段为 <code>IndexFile / KernlFile / ManagerFile</code>，分号分隔。
          </div>
          <form method="post" action="index.php?/system/module&tab=local" enctype="multipart/form-data" class="form-inline">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="action" value="local_install">
            <input type="file" name="zip" accept=".zip" required>
            <button class="btn btn-primary btn-sm" type="submit">上传并安装</button>
            <span class="text-muted">上限：<?php echo (int)$dou->Info('upload_size'); ?> MB</span>
          </form>
        </div>

        <div class="tab-pane <?php echo $tab === 'online' ? 'active in' : ''; ?>">
          <div class="alert alert-info" style="line-height:1.9">
            模块服务器：<code><?php echo h($server); ?></code>
            <a href="index.php?/system/setting" style="margin-left:8px">到系统设置修改</a><br>
            接口依次尝试 <code>modules.json / module/list.json / modules/list.json / module.json / index.json</code>，
            字段支持 <code>name/title/version/author/description/download/size</code>。
          </div>
          <a class="btn btn-default btn-sm" href="index.php?/system/module&tab=online&_=<?php echo time(); ?>">刷新模块列表</a>
          <div style="margin-top:14px">
          <?php if ($remote === false): ?>
            <div class="alert alert-danger">读取失败：<?php echo h($remoteErr); ?></div>
          <?php elseif (!$remote): ?>
            <div class="alert alert-warning">服务器没有返回可安装模块。</div>
          <?php else: foreach ($remote as $m): ?>
            <div style="border:1px solid #e8ebf2;border-radius:8px;padding:14px 16px;margin-bottom:12px;background:#fff">
              <h5 style="margin:0 0 6px;font-size:15px"><?php echo h($m['title']); ?>
                <span style="color:#98a2b3;font-weight:400">v<?php echo h($m['version']); ?></span>
                <?php if ($m['installed']): ?><span class="label label-success">已安装</span><?php endif; ?>
              </h5>
              <div style="color:#8a94a6;font-size:12px;margin-bottom:6px">
                目录：<?php echo h($m['name']); ?>　作者：<?php echo h($m['author']); ?>
                <?php echo $m['size'] !== '' ? '　大小：' . h($m['size']) : ''; ?>
              </div>
              <?php if ($m['description'] !== ''): ?><div style="color:#7a8699;font-size:12px;line-height:1.7"><?php echo h($m['description']); ?></div><?php endif; ?>
              <form method="post" action="index.php?/system/module&tab=online" style="margin-top:8px"
                    onsubmit="return confirm('确定安装模块 <?php echo h(addslashes($m['name'])); ?> 吗？');">
                <?php echo sm_csrf_field(); ?>
                <input type="hidden" name="action" value="online_install">
                <input type="hidden" name="url" value="<?php echo h($m['download']); ?>">
                <input type="hidden" name="name" value="<?php echo h($m['name']); ?>">
                <button class="btn btn-primary btn-xs" type="submit"><?php echo $m['installed'] ? '重新安装' : '安装'; ?></button>
              </form>
            </div>
          <?php endforeach; endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
<?php
}

mod_install_page($dou);
