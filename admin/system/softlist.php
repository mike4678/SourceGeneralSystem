<?php
/* ----------------------------------------------------
 * 软件管家 · 软件管理（列表 + 新增/编辑，独立页面）
 * 背景：原系统该菜单指向通用 content.php，需要 zd_content_data 里有 soft 配置才能出页面；
 *      模板化后没有该配置，点进来就报“模块加载失败”。
 *      本页直接读 zd_software：支持按软件名 / 分类 / 客户端筛选，支持新增、编辑、删除。
 * 路由：index.php?/software/soft（列表）
 *       index.php?/software/soft/add（新增）
 *       index.php?/software/soft/edit/id/<编号>（编辑）
 * 上传：安装包 .zip 直接写入「软件源目录」；Logo / 运行截图写入 zd_imgdata 并由 zd_software 关联。
 * 数据表：zd_software（系统核心表）、zd_imgdata、zd_system_setting（软件源目录）
 * ---------------------------------------------------- */
if (!defined('source')) {
    header("Location: ../login.php");
    exit;
}

$notice = '';
$noticeType = 'success';

/* ================= 公共小工具 ================= */

/** 前台模板目录名（图片输出端点 /template/<name>/pic.php） */
$smTplName = 'softmanager';
if (!is_dir(rtrim(ROOT_PATH, '/\\') . '/template/softmanager')) {
    $smTplName = 'default';
}

/** 软件源目录：设置项优先，回落 LocalSource / 站点根 software */
function sm_src_dir($dou)
{
    $val = trim((string)$dou->Info('softmanager_sourcedir'));
    if ($val === '') {
        $val = defined('LocalSource') ? LocalSource : (ROOT_PATH . 'software');
    }
    $val = str_replace('\\', '/', $val);
    $isAbs = (bool)preg_match('#^[A-Za-z]:/#', $val) || substr($val, 0, 1) === '/';
    if (!$isAbs) {
        $val = rtrim(str_replace('\\', '/', ROOT_PATH), '/') . '/' . ltrim($val, '/');
    }
    return rtrim($val, '/');
}

/** 写入/更新 zd_system_setting 单项 */
function sm_put_setting($dou, $vars, $value)
{
    $exists = $dou->fetch_array($dou->query(
        "SELECT `vars` FROM `zd_system_setting` WHERE `vars` = " . $dou->quote($vars) . " LIMIT 1"
    ));
    if (!$exists) {
        return $dou->query("INSERT INTO `zd_system_setting` (`vars`, `value`, `备注`) VALUES ("
            . $dou->quote($vars) . "," . $dou->quote($value) . "," . $dou->quote('软件管家设置') . ")");
    }
    return $dou->query("UPDATE `zd_system_setting` SET `value` = " . $dou->quote($value)
        . " WHERE `vars` = " . $dou->quote($vars));
}

/** 取上传文件（返回错误字符串，空串表示没有上传或正常） */
function sm_take_file($field, &$tmp, &$origName)
{
    $tmp = '';
    $origName = '';
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        return '';
    }
    $f = $_FILES[$field];
    if (!isset($f['error']) || (int)$f['error'] === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    if ((int)$f['error'] === UPLOAD_ERR_INI_SIZE || (int)$f['error'] === UPLOAD_ERR_FORM_SIZE) {
        return '上传文件超过服务器 upload_max_filesize 限制';
    }
    if ((int)$f['error'] !== UPLOAD_ERR_OK) {
        return '上传失败，错误码：' . (int)$f['error'];
    }
    if (!is_uploaded_file($f['tmp_name'])) {
        return '上传文件校验失败';
    }
    $tmp = $f['tmp_name'];
    $origName = (string)$f['name'];
    return '';
}

/** 是否是合法的网络图片地址（http/https） */
function sm_is_url($u)
{
    $u = trim((string)$u);
    if ($u === '' || strlen($u) > 500) {
        return false;
    }
    if (preg_match('/[\x00-\x20\x7f"\'<>\\\\]/', $u)) {
        return false;
    }
    return (bool)preg_match('/^https?:\/\/[^\/\s]+/i', $u);
}

/** 解析多行/逗号分隔的图片地址，去重并限制数量 */
function sm_parse_urls($raw, $max = 20)
{
    $out = array();
    $raw = str_replace(array("\r\n", "\r"), "\n", (string)$raw);
    $parts = preg_split('/[\n,]+/', $raw);
    foreach ($parts as $p) {
        $p = trim($p);
        if ($p === '' || !sm_is_url($p)) {
            continue;
        }
        if (!in_array($p, $out, true)) {
            $out[] = $p;
        }
        if (count($out) >= $max) {
            break;
        }
    }
    return $out;
}

/** 取多文件上传（name="xxx[]"），$list 为 array(array('tmp'=>, 'name'=>)) */
function sm_take_files($field, &$list)
{
    $list = array();
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        return '';
    }
    $f = $_FILES[$field];
    if (!isset($f['name'])) {
        return '';
    }
    if (!is_array($f['name'])) {
        $one = array('name' => (string)$f['name'], 'tmp_name' => (string)$f['tmp_name'], 'error' => (int)$f['error']);
        $f = array('name' => array($one['name']), 'tmp_name' => array($one['tmp_name']), 'error' => array($one['error']));
    }
    $err = '';
    $n = count($f['name']);
    for ($i = 0; $i < $n; $i++) {
        $e = isset($f['error'][$i]) ? (int)$f['error'][$i] : UPLOAD_ERR_NO_FILE;
        if ($e === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($e === UPLOAD_ERR_INI_SIZE || $e === UPLOAD_ERR_FORM_SIZE) {
            $err = '上传文件超过服务器 upload_max_filesize 限制';
            continue;
        }
        if ($e !== UPLOAD_ERR_OK) {
            $err = '上传失败，错误码：' . $e;
            continue;
        }
        $tmp = isset($f['tmp_name'][$i]) ? (string)$f['tmp_name'][$i] : '';
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            $err = '上传文件校验失败';
            continue;
        }
        $list[] = array('tmp' => $tmp, 'name' => isset($f['name'][$i]) ? (string)$f['name'][$i] : '');
    }
    return $err;
}

/** 图片文件校验并返回二进制（失败返回 false） */
function sm_read_image($tmp)
{
    $info = @getimagesize($tmp);
    if ($info === false) {
        return false;
    }
    $mime = isset($info['mime']) ? strtolower((string)$info['mime']) : '';
    $allow = array('image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/bmp');
    if (!in_array($mime, $allow, true)) {
        return false;
    }
    $data = @file_get_contents($tmp);
    if ($data === false || $data === '') {
        return false;
    }
    return $data;
}

/** 关联 zd_imgdata 并回写 zd_software 字段 */
function sm_attach_img($dou, $softId, $type, $blob)
{
    $qc = substr(md5(uniqid((string)mt_rand(), true)), 0, 8);
    $sql = "INSERT INTO `zd_imgdata` (`type`,`data`,`querycode`,`softwareid`) VALUES ("
        . (int)$type . "," . $dou->quote($blob) . "," . $dou->quote($qc) . "," . (int)$softId . ")";
    if (!$dou->query($sql)) {
        return '';
    }
    if ($type === 0) {
        $dou->query("UPDATE `zd_software` SET `logotype`=0, `logodata`=" . $dou->quote($qc)
            . " WHERE `id`=" . (int)$softId);
    } else {
        $row = $dou->fetch_array($dou->query("SELECT `runpic`,`runpictype` FROM `zd_software` WHERE `id`=" . (int)$softId . " LIMIT 1"));
        $old = isset($row['runpic']) ? trim((string)$row['runpic']) : '';
        $oldType = isset($row['runpictype']) ? (int)$row['runpictype'] : 0;
        /* 原来存的是网络地址（type=1）时不能混入二进制码，直接以新图替换 */
        $new = ($old === '' || $old === '0' || $oldType === 1) ? $qc : $old . ',' . $qc;
        $dou->query("UPDATE `zd_software` SET `runpictype`=0, `runpic`=" . $dou->quote($new)
            . " WHERE `id`=" . (int)$softId);
    }
    return $qc;
}

/** 时间字段统一展示：兼容时间戳（1626229920）与日期字符串（2021-07-14 08:32:00） */
function sm_time_text($v)
{
    $v = trim((string)$v);
    if ($v === '' || $v === '0' || strtoupper($v) === 'NULL') {
        return '—';
    }
    if (preg_match('/^\d{9,11}$/', $v)) {
        $ts = (int)$v;
        if ($ts > 0) {
            return date('Y-m-d H:i:s', $ts);
        }
        return '—';
    }
    $ts = strtotime($v);
    if ($ts === false) {
        return $v;
    }
    return date('Y-m-d H:i:s', $ts);
}

/** 扫描软件源目录下的 .zip 安装包（按修改时间倒序，最多 200 个） */
function sm_scan_pkgs($dir)
{
    $out = array();
    if (!is_dir($dir)) {
        return $out;
    }
    $items = @glob(rtrim($dir, '/\\') . '/*.zip');
    if (!is_array($items)) {
        return $out;
    }
    foreach ($items as $f) {
        if (!is_file($f)) {
            continue;
        }
        $out[] = array(
            'name'  => basename($f),
            'size'  => (int)filesize($f),
            'mtime' => (int)filemtime($f),
        );
    }
    usort($out, function ($a, $b) {
        return $b['mtime'] - $a['mtime'];
    });
    if (count($out) > 200) {
        $out = array_slice($out, 0, 200);
    }
    return $out;
}

/* ================= 软件源目录保存 ================= */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['act']) && $_POST['act'] === 'srcsave') {
    if (!sm_csrf_ok()) {
        $notice = '请求已过期（CSRF 校验失败），请刷新页面后重试。';
        $noticeType = 'danger';
    } else {
        $src = isset($_POST['softmanager_sourcedir']) ? trim((string)$_POST['softmanager_sourcedir']) : '';
        $src = str_replace('\\', '/', $src);
        $bad = '';
        if ($src !== '') {
            if (strlen($src) > 240) {
                $bad = '路径过长';
            } elseif (strpos($src, '..') !== false || preg_match('#[\r\n\t<>"\'|*?]#', $src)) {
                $bad = '路径含非法字符';
            }
        }
        if ($bad !== '') {
            $notice = '软件源目录保存失败：' . $bad . '。';
            $noticeType = 'danger';
        } else {
            $ok = sm_put_setting($dou, 'softmanager_sourcedir', $src);
            $dou->OpLog('修改软件源目录', $src === '' ? '(清空，回落默认)' : $src, $ok ? '成功' : '失败');
            $notice = $ok ? '软件源目录已保存。' : '保存失败，请检查 zd_system_setting 表权限。';
            $noticeType = $ok ? 'success' : 'danger';
        }
    }
}

/* ================= 新增 / 编辑 / 删除 ================= */

$mode = isset($addr[3]) ? (string)$addr[3] : '';
if (!in_array($mode, array('add', 'edit'), true)) {
    $mode = '';
}
$softId = 0;
if ($mode === 'edit') {
    $softId = isset($addr[5]) ? (int)$addr[5] : (isset($addr[4]) ? (int)$addr[4] : 0);
}

/* ---------- 保存 ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['act']) && $_POST['act'] === 'save') {
    if (!sm_csrf_ok()) {
        $notice = '请求已过期（CSRF 校验失败），请刷新页面后重试。';
        $noticeType = 'danger';
    } else {
        $name     = isset($_POST['softname']) ? trim((string)$_POST['softname']) : '';
        $ver      = isset($_POST['version']) ? trim((string)$_POST['version']) : '';
        $size     = isset($_POST['size']) ? to_int($_POST['size'], 0) : 0;
        $type     = isset($_POST['type']) ? trim((string)$_POST['type']) : '';
        $client   = isset($_POST['softwaretype']) && $_POST['softwaretype'] === 'mobile' ? 'mobile' : 'pc';
        $synopsis = isset($_POST['synopsis']) ? trim((string)$_POST['synopsis']) : '';
        $introduce= isset($_POST['introduce']) ? (string)$_POST['introduce'] : '';
        $updateinf= isset($_POST['updateinfo']) ? (string)$_POST['updateinfo'] : '';
        $remark   = isset($_POST['remark']) ? trim((string)$_POST['remark']) : '';
        $hash     = isset($_POST['hash']) ? trim((string)$_POST['hash']) : '';
        $runcode  = isset($_POST['run']) ? trim((string)$_POST['run']) : '';
        $dlType   = isset($_POST['downloadtype']) ? to_int($_POST['downloadtype'], 0) : 0;
        $dlAddr   = isset($_POST['downloadaddr']) ? trim((string)$_POST['downloadaddr']) : '';
        $editId   = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $now      = date('Y-m-d H:i:s');

        /* ---- 从源目录选中已有安装包：读包算 Hash，并直接保存 ---- */
        $skipSave = false;
        $pkgNote  = '';
        if (!empty($_POST['pkguse'])) {
            $pickRaw = isset($_POST['pkg_pick']) ? (string)$_POST['pkg_pick'] : '';
            $pick    = basename(str_replace('\\', '/', $pickRaw));
            $srcDirP = sm_src_dir($dou);
            $realDir = realpath($srcDirP);
            $realPk  = realpath($srcDirP . '/' . $pick);
            if ($pick === '' || strtolower(pathinfo($pick, PATHINFO_EXTENSION)) !== 'zip'
                || $realDir === false || $realPk === false || !is_file($realPk)
                || strpos($realPk, $realDir . DIRECTORY_SEPARATOR) !== 0) {
                $notice = '请先在「安装包」下拉框里选中一个已存在的 .zip 安装包。';
                $noticeType = 'danger';
                $skipSave = true;
            } else {
                $remark  = pathinfo($pick, PATHINFO_FILENAME);
                $size    = (int)ceil(filesize($realPk) / 1024);
                $hash    = strtoupper(hash_file('crc32b', $realPk));
                $dlType  = 0;
                $_POST['remark'] = $remark;
                $_POST['size']   = $size;
                $_POST['hash']   = $hash;
                $_POST['downloadtype'] = '0';
                $pkgNote = '安装包 ' . $pick . '，Hash ' . $hash . '，' . $size . ' KB';
                $noticeType = 'success';
            }
        }

        if ($skipSave) {
            /* 仅回填，跳过入库 */
        } else {
        /* ---- 安装包上传：先落盘，再用文件名做 remark ---- */
        $pkgTmp = $pkgName = '';
        $upErr = sm_take_file('pkg_file', $pkgTmp, $pkgName);
        if ($upErr !== '') {
            $notice = '安装包上传失败：' . $upErr . '。';
            $noticeType = 'danger';
        }
        $pkgSaved = '';
        if ($notice === '' && $pkgTmp !== '') {
            $ext = strtolower(pathinfo($pkgName, PATHINFO_EXTENSION));
            if ($ext !== 'zip') {
                $notice = '安装包必须是 .zip 文件。';
                $noticeType = 'danger';
            } else {
                $srcDir = sm_src_dir($dou);
                if (!is_dir($srcDir)) { @mkdir($srcDir, 0755, true); }
                if (!is_dir($srcDir)) {
                    $notice = '软件源目录不存在且无法创建：' . h($srcDir) . '，请先在下方设置正确的目录。';
                    $noticeType = 'danger';
                } else {
                    $base = pathinfo($pkgName, PATHINFO_FILENAME);
                    $base = preg_replace('/[^\p{Han}A-Za-z0-9_\-\. ]/u', '', $base);
                    $base = trim($base);
                    if ($base === '' || strpos($base, '..') !== false) {
                        $notice = '安装包文件名非法。';
                        $noticeType = 'danger';
                    } else {
                        $dest = $srcDir . '/' . $base . '.zip';
                        if (!@move_uploaded_file($pkgTmp, $dest)) {
                            $notice = '安装包写入软件源目录失败，请检查目录权限。';
                            $noticeType = 'danger';
                        } else {
                            @chmod($dest, 0644);
                            $remark   = $base;
                            $pkgSaved = $base . '.zip';
                            if ($size <= 0) { $size = (int)ceil(filesize($dest) / 1024); }
                        }
                    }
                }
            }
        }

        /* ---- 图片（Logo / 运行截图）：支持网络地址，也支持本地上传 ---- */
        $logoTmp = $logoName = '';
        $shotFiles = array();
        $imgErr  = '';
        $e1 = sm_take_file('logo_img', $logoTmp, $logoName);
        if ($e1 !== '') { $imgErr = 'Logo 上传失败：' . $e1; }
        $e2 = sm_take_files('shot_img', $shotFiles);
        if ($e2 !== '' && $imgErr === '') { $imgErr = '运行截图上传失败：' . $e2; }
        $logoUrlIn  = isset($_POST['logo_url']) ? trim((string)$_POST['logo_url']) : '';
        $logoClear  = !empty($_POST['logo_del']);
        $shotUrls   = sm_parse_urls(isset($_POST['shot_urls']) ? $_POST['shot_urls'] : '');
        $shotClear  = !empty($_POST['shot_clear']);
        if ($logoUrlIn !== '' && !sm_is_url($logoUrlIn)) {
            $imgErr = 'Logo 网络地址无效（需以 http:// 或 https:// 开头，且不含引号/尖括号）。';
        }

        $err = '';
        if ($notice !== '' && $noticeType === 'danger') {
            $err = 'upload';
        } elseif ($name === '') { $err = '请填写软件名称'; }
        elseif ($ver === '') { $err = '请填写软件版本'; }
        elseif ($type === '') { $err = '请选择软件分类'; }
        elseif ($dlType === 0 && $remark === '') { $err = '本地安装包模式需填写安装包文件名，或直接上传 .zip'; }
        elseif ($dlType === 1 && $dlAddr === '') { $err = '远程地址模式需填写下载地址'; }

        if ($err !== '') {
            if ($noticeType !== 'danger') {
                $notice = $err . '。';
                $noticeType = 'danger';
            }
            $mode = $editId > 0 ? 'edit' : 'add';
            $softId = $editId;
        } else {
            if ($editId > 0) {
                $sql = "UPDATE `zd_software` SET "
                    . "`softname`=" . $dou->quote($name) . ","
                    . "`version`=" . $dou->quote($ver) . ","
                    . "`size`=" . $size . ","
                    . "`type`=" . $dou->quote($type) . ","
                    . "`softwaretype`=" . $dou->quote($client) . ","
                    . "`synopsis`=" . $dou->quote($synopsis) . ","
                    . "`introduce`=" . $dou->quote($introduce) . ","
                    . "`updateinfo`=" . $dou->quote($updateinf) . ","
                    . "`remark`=" . $dou->quote($remark) . ","
                    . "`hash`=" . $dou->quote($hash) . ","
                    . "`run`=" . $dou->quote($runcode) . ","
                    . "`downloadtype`=" . $dlType . ","
                    . "`downloadaddr`=" . $dou->quote($dlAddr) . ","
                    . "`updatetime`=" . $dou->quote($now)
                    . " WHERE `id`=" . $editId;
                $ok = (bool)$dou->query($sql);
                $newId = $editId;
                $dou->OpLog('修改软件', 'id=' . $editId . ' ' . $name, $ok ? '成功' : '失败');
                $notice = $ok ? '已保存修改。' : '保存失败。';
                $noticeType = $ok ? 'success' : 'danger';
                if ($ok) { $mode = ''; }
            } else {
                $sql = "INSERT INTO `zd_software`"
                    . " (`softname`,`version`,`size`,`synopsis`,`updatetime`,`logotype`,`logodata`,`hash`,`run`,`type`,`introduce`,"
                    . "`downloadtype`,`downloadaddr`,`runpictype`,`remark`,`runpic`,`nowrunfile`,`updateinfo`,`downloadcount`,`softwaretype`) VALUES ("
                    . $dou->quote($name) . "," . $dou->quote($ver) . "," . $size . ","
                    . $dou->quote($synopsis) . "," . $dou->quote($now) . ",0,''," . $dou->quote($hash) . ","
                    . $dou->quote($runcode) . "," . $dou->quote($type) . "," . $dou->quote($introduce) . ","
                    . $dlType . "," . $dou->quote($dlAddr) . ",0," . $dou->quote($remark) . ",0,'',"
                    . $dou->quote($updateinf) . ",0," . $dou->quote($client) . ")";
                $ok = (bool)$dou->query($sql);
                $newId = $ok ? (int)$dou->insert_id() : 0;
                $dou->OpLog('新增软件', $name . '（id=' . $newId . '）', $ok ? '成功' : '失败');
                $notice = $ok ? '已新增软件：' . $name : '新增失败。';
                $noticeType = $ok ? 'success' : 'danger';
                if ($ok) { $mode = ''; }
            }

            /* ---- 图片入库（需先有软件 id） ---- */
            if ($ok && $newId > 0) {
                $extra = array();
                /* Logo：网络地址 > 清除 > 本地上传，最终只保留一张 */
                if ($logoUrlIn !== '' && sm_is_url($logoUrlIn)) {
                    $dou->query("UPDATE `zd_software` SET `logotype`=1, `logodata`=" . $dou->quote($logoUrlIn)
                        . " WHERE `id`=" . (int)$newId);
                    $extra[] = 'Logo 已设为网络图片';
                } elseif ($logoClear) {
                    $dou->query("UPDATE `zd_software` SET `logotype`=0, `logodata`='' WHERE `id`=" . (int)$newId);
                    $extra[] = 'Logo 已清除';
                } elseif ($logoTmp !== '') {
                    $blob = sm_read_image($logoTmp);
                    if ($blob !== false && sm_attach_img($dou, $newId, 0, $blob) !== '') {
                        $extra[] = 'Logo 已保存';
                    } else {
                        $extra[] = 'Logo 保存失败（仅支持 png/jpg/gif/webp/bmp）';
                    }
                }
                if ($imgErr !== '') { $extra[] = $imgErr; }

                /* 运行截图：网络地址列表（可多张）/ 本地多图上传 / 清空 */
                if ($shotClear) {
                    $dou->query("UPDATE `zd_software` SET `runpictype`=0, `runpic`='' WHERE `id`=" . (int)$newId);
                    $extra[] = '运行截图已清空';
                }
                if (!empty($shotUrls)) {
                    $row = $dou->fetch_array($dou->query("SELECT `runpic`,`runpictype` FROM `zd_software` WHERE `id`=" . (int)$newId . " LIMIT 1"));
                    $list = $shotUrls;
                    if (!$shotClear && (int)$row['runpictype'] === 1 && trim((string)$row['runpic']) !== '') {
                        $old = array_filter(array_map('trim', explode(',', (string)$row['runpic'])));
                        $list = array_values(array_unique(array_merge($old, $shotUrls)));
                    }
                    $dou->query("UPDATE `zd_software` SET `runpictype`=1, `runpic`=" . $dou->quote(implode(',', $list))
                        . " WHERE `id`=" . (int)$newId);
                    $extra[] = '运行截图已设为网络图片（共 ' . count($list) . ' 张）';
                }
                if (!empty($shotFiles)) {
                    $okShots = 0;
                    $badShots = 0;
                    foreach ($shotFiles as $sf) {
                        $blob = sm_read_image($sf['tmp']);
                        if ($blob !== false && sm_attach_img($dou, $newId, 1, $blob) !== '') {
                            $okShots++;
                        } else {
                            $badShots++;
                        }
                    }
                    if ($okShots > 0) { $extra[] = '运行截图已上传 ' . $okShots . ' 张'; }
                    if ($badShots > 0) { $extra[] = $badShots . ' 张截图格式不支持（仅 png/jpg/gif/webp/bmp）'; }
                }
                if ($pkgSaved !== '') { array_unshift($extra, '安装包已上传：' . $pkgSaved); }
                if ($pkgNote !== '') { array_unshift($extra, $pkgNote); }
                if (!empty($extra)) { $notice .= '（' . implode('；', $extra) . '）'; }
            }
        }
    }
}
}

/* ---------- 删除 ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['act']) && $_POST['act'] === 'del') {
    if (!sm_csrf_ok()) {
        $notice = '请求已过期（CSRF 校验失败），请刷新页面后重试。';
        $noticeType = 'danger';
    } else {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $ok = false;
        if ($id > 0) {
            $ok = (bool)$dou->query("DELETE FROM `zd_software` WHERE `id` = " . $id);
            if ($ok) { $dou->query("DELETE FROM `zd_imgdata` WHERE `softwareid` = " . $id); }
        }
        $dou->OpLog('删除软件', 'id=' . $id, $ok ? '成功' : '失败');
        $notice = $ok ? '已删除该软件。' : '删除失败。';
        $noticeType = $ok ? 'success' : 'danger';
    }
}

/* ---------- 分类下拉 ---------- */
$types = array();
$res = $dou->query("SELECT `type` FROM `zd_softmanager_type` ORDER BY `uid` ASC");
if ($res) {
    while ($r = $dou->fetch_array($res)) {
        if (!empty($r['type'])) { $types[] = (string)$r['type']; }
    }
}
$typeTable = 'zd_softmanager_type';

/* ---------- 软件源目录（用于判断本地安装包是否就绪） ---------- */
$srcDir = sm_src_dir($dou);
$srcExists = is_dir($srcDir);

/* 软件源目录小面板（列表页和新增/编辑页都显示，避免找不到设置入口） */
function sm_src_panel($dou, $srcDir, $srcExists)
{
    ?>
<div class="alert alert-info" style="margin-bottom:14px">
    <form method="post" action="index.php?/software/soft" class="form-inline">
        <?php echo sm_csrf_field(); ?>
        <input type="hidden" name="act" value="srcsave">
        <strong style="margin-right:8px">软件源目录</strong>
        <input type="text" class="form-control input-sm" name="softmanager_sourcedir" style="width:420px"
               placeholder="例如 D:/web_root/SourceCenter/software 或 software"
               value="<?php echo h((string)$dou->Info('softmanager_sourcedir')); ?>">
        <button type="submit" class="btn btn-primary btn-sm" style="margin-left:6px">保存</button>
        <span style="margin-left:10px">当前实际读取：<code><?php echo h($srcDir); ?></code>
            <span class="label <?php echo $srcExists ? 'label-success' : 'label-danger'; ?>"><?php echo $srcExists ? '目录存在' : '目录不存在'; ?></span>
        </span>
        <span style="color:#888;margin-left:8px;font-size:12px">本地下载会在此目录找 <code>&lt;安装包文件名&gt;.zip</code>；留空则用站点根 <code>software</code></span>
    </form>
</div>
    <?php
}

/* ---------- 新增 / 编辑表单 ---------- */
if ($mode === 'add' || $mode === 'edit') {
    $data = array(
        'id' => 0, 'softname' => '', 'version' => '', 'size' => 0, 'type' => '',
        'softwaretype' => 'pc', 'synopsis' => '', 'introduce' => '', 'updateinfo' => '',
        'remark' => '', 'hash' => '', 'run' => '', 'downloadtype' => 0, 'downloadaddr' => '',
        'logodata' => '', 'logotype' => 0, 'runpic' => '', 'runpictype' => 0,
    );
    if ($mode === 'edit') {
        if ($softId <= 0) {
            echo '<div class="alert alert-danger">缺少软件编号。</div>';
            return;
        }
        $row = $dou->fetch_array($dou->query("SELECT * FROM `zd_software` WHERE `id` = " . $softId . " LIMIT 1"));
        if (empty($row)) {
            echo '<div class="alert alert-danger">软件不存在或已被删除。</div>';
            return;
        }
        $data = array_merge($data, $row);
    }
    /* 选包回填：把刚才表单里已填的内容 + 从安装包算出的 remark/size/hash 带回表单 */
    if (!empty($_POST['pkguse'])) {
        $keep = array('softname', 'version', 'type', 'softwaretype', 'synopsis', 'introduce',
                      'updateinfo', 'remark', 'hash', 'run', 'downloadtype', 'downloadaddr');
        foreach ($keep as $k) {
            if (isset($_POST[$k])) { $data[$k] = (string)$_POST[$k]; }
        }
        if (isset($_POST['size'])) { $data['size'] = to_int($_POST['size'], 0); }
        if (isset($_POST['id']) && (int)$_POST['id'] > 0) { $data['id'] = (int)$_POST['id']; }
    }
    ?>
<div class="col-xs-12">
<div class="box-content">
    <?php if ($notice !== ''): ?>
    <div class="alert alert-<?php echo h($noticeType); ?>"><?php echo h($notice); ?></div>
    <?php endif; ?>
    <?php sm_src_panel($dou, $srcDir, $srcExists); ?>
    <div class="page-header">
        <h4 style="margin:0 0 10px"><?php echo $mode === 'edit' ? '编辑软件' : '新增软件'; ?>
            <small><a href="index.php?/software/soft">返回软件列表</a></small>
        </h4>
    </div>
    <form method="post" action="index.php?/software/soft" enctype="multipart/form-data">
        <?php echo sm_csrf_field(); ?>
        <input type="hidden" name="act" value="save">
        <input type="hidden" name="id" value="<?php echo (int)$data['id']; ?>">
        <?php $pkgs = sm_scan_pkgs($srcDir); ?>
        <?php
        /* 选项夹：基本信息 / 安装包与下载 / Logo 与截图（沿用原模板 FormCreate 的选项夹样式） */
        $tabData = array(
            'TabName' => array('TabName' => '软件管理'),
            array('Name' => '基本信息', 'tab' => '#sm-tab-basic', 'active' => 'active'),
            array('Name' => '安装包与下载', 'tab' => '#sm-tab-file', 'active' => ''),
            array('Name' => 'Logo 与截图', 'tab' => '#sm-tab-img', 'active' => ''),
        );
        $dou->FormCreate($tabData);
        ?>
        <div class="tab-content" id="smTabContent">
        <div class="tab-panel fade in active" id="sm-tab-basic">
        <table class="table" style="background:#fff">
            <tr><td style="width:150px">软件名称 <span style="color:#e74c3c">*</span></td>
                <td><input type="text" class="form-control" name="softname" value="<?php echo h($data['softname']); ?>" required></td></tr>
            <tr><td>客户端</td>
                <td>
                    <select class="form-control" name="softwaretype" style="max-width:200px">
                        <option value="pc"<?php echo $data['softwaretype'] === 'pc' ? ' selected' : ''; ?>>PC 端</option>
                        <option value="mobile"<?php echo $data['softwaretype'] === 'mobile' ? ' selected' : ''; ?>>手机端</option>
                    </select>
                </td></tr>
            <tr><td>软件分类 <span style="color:#e74c3c">*</span></td>
                <td>
                    <select class="form-control" name="type" style="max-width:200px" required>
                        <option value="">请选择分类</option>
                        <?php foreach ($types as $tname): ?>
                        <option value="<?php echo h($tname); ?>"<?php echo (string)$data['type'] === $tname ? ' selected' : ''; ?>><?php echo h($tname); ?></option>
                        <?php endforeach; ?>
                    </select>
                </td></tr>
            <tr><td>软件版本 <span style="color:#e74c3c">*</span></td>
                <td><input type="text" class="form-control" name="version" value="<?php echo h($data['version']); ?>" required></td></tr>
            <?php if ($mode === 'edit'): ?>
            <tr><td>当前更新时间</td>
                <td><span style="color:#555"><?php echo h(sm_time_text(isset($data['updatetime']) ? $data['updatetime'] : '')); ?></span>
                    <span style="color:#888;font-size:12px">（保存时自动更新为当前时间，原始值：<?php echo h(isset($data['updatetime']) ? (string)$data['updatetime'] : ''); ?>）</span></td></tr>
            <?php endif; ?>
            <tr><td>容量（KB）</td>
                <td><input type="text" class="form-control" name="size" value="<?php echo (int)$data['size']; ?>">
                    <span style="color:#888;font-size:12px">上传安装包后留空则自动按文件大小填写</span></td></tr>
            <tr><td>软件简介</td>
                <td><input type="text" class="form-control" name="synopsis" value="<?php echo h($data['synopsis']); ?>"></td></tr>
            <tr><td>详细介绍</td>
                <td><textarea class="form-control" name="introduce" rows="6"><?php echo h($data['introduce']); ?></textarea></td></tr>
            <tr><td>更新说明</td>
                <td><textarea class="form-control" name="updateinfo" rows="3"><?php echo h($data['updateinfo']); ?></textarea></td></tr>
        </table>
        </div><!-- /sm-tab-basic -->

        <div class="tab-panel fade in" id="sm-tab-file">
        <?php if (!empty($pkgs)): ?>
        <div class="alert alert-info" style="margin-bottom:14px">
            <strong>从软件源目录选择已有安装包</strong>
            <span style="color:#666">（共 <?php echo count($pkgs); ?> 个，选中后点按钮自动读取文件名 / 容量 / Hash 并保存）</span>
            <div class="row" style="margin-top:8px">
                <div class="col-xs-12 col-md-8">
                    <select class="form-control" name="pkg_pick" id="sm_pkgpick">
                        <option value="">— 请选择安装包 —</option>
                        <?php foreach ($pkgs as $pk):
                            $base = pathinfo($pk['name'], PATHINFO_FILENAME);
                            $sel  = ($data['remark'] !== '' && $data['remark'] === $base) ? ' selected' : '';
                        ?>
                        <option value="<?php echo h($pk['name']); ?>"<?php echo $sel; ?>><?php echo h($pk['name']); ?>（<?php echo number_format($pk['size'] / 1024, 0); ?> KB，<?php echo h(date('Y-m-d H:i', $pk['mtime'])); ?>）</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-xs-12 col-md-4" style="margin-top:8px">
                    <button type="submit" name="pkguse" value="1" class="btn btn-primary btn-sm">使用选中安装包（自动算 Hash 并保存）</button>
                </div>
            </div>
            <p style="color:#888;font-size:12px;margin:8px 0 0">
                只列软件源目录 <code><?php echo h($srcDir); ?></code> 下的 .zip（按修改时间倒序，最多 200 个）。
                点按钮会直接保存本条记录：安装包文件名取 zip 名（去 .zip），容量按实际大小，Hash 取 CRC32B。
                「基本信息」里没填完的必填项（软件名称 / 版本 / 分类）会先校验，缺哪项就提示哪项，表单内容不会丢。
            </p>
        </div>
        <?php else: ?>
        <div class="alert alert-warning" style="margin-bottom:14px">
            软件源目录 <code><?php echo h($srcDir); ?></code> 里还没有 .zip 安装包。可以先用下方「安装包文件」上传一个，上传后刷新本页就能在这里选。
        </div>
        <?php endif; ?>
        <table class="table" style="background:#fff">
            <tr><td>下载方式</td>
                <td>
                    <select class="form-control" name="downloadtype" id="sm_dltype" style="max-width:220px">
                        <option value="0"<?php echo (int)$data['downloadtype'] !== 1 ? ' selected' : ''; ?>>本地安装包（软件源目录）</option>
                        <option value="1"<?php echo (int)$data['downloadtype'] === 1 ? ' selected' : ''; ?>>远程下载地址</option>
                    </select>
                </td></tr>
            <tr><td>安装包文件</td>
                <td>
                    <input type="file" name="pkg_file" accept=".zip" id="sm_pkg">
                    <p style="color:#888;font-size:12px;margin:6px 0 0">
                        选择 .zip 后会直接上传到软件源目录 <code><?php echo h($srcDir); ?></code>，并把「安装包文件名」自动设为上传的文件名（不含 .zip）。
                        服务器上传上限受 PHP <code>upload_max_filesize</code> 限制。
                    </p>
                </td></tr>
            <tr><td>安装包文件名</td>
                <td><input type="text" class="form-control" name="remark" id="sm_remark" value="<?php echo h($data['remark']); ?>" placeholder="如 unlockmusic_1.10.8（不含 .zip）">
                    <span style="color:#888;font-size:12px">本地模式：在软件源目录里找同名 <code>.zip</code></span></td></tr>
            <tr><td>远程下载地址</td>
                <td><input type="text" class="form-control" name="downloadaddr" value="<?php echo h($data['downloadaddr']); ?>" placeholder="http(s)://…"></td></tr>
            <tr><td>软件 Hash</td>
                <td><input type="text" class="form-control" name="hash" value="<?php echo h($data['hash']); ?>">
                    <span style="color:#888;font-size:12px">选包按钮会自动算好（CRC32B，8 位大写），也可手工填</span></td></tr>
            <tr><td>执行程式</td>
                <td><input type="text" class="form-control" name="run" value="<?php echo h($data['run']); ?>"></td></tr>
        </table>
        </div><!-- /sm-tab-file -->

        <div class="tab-panel fade in" id="sm-tab-img">
        <table class="table" style="background:#fff">
            <tr><td>软件 Logo</td>
                <td>
                    <?php
                    $logoQ    = trim((string)$data['logodata']);
                    $logoType = isset($data['logotype']) ? (int)$data['logotype'] : 0;
                    $logoView = '';
                    $logoKind = '';
                    if ($logoQ !== '' && strtoupper($logoQ) !== 'NULL') {
                        if ($logoType === 1 && sm_is_url($logoQ)) {
                            $logoView = $logoQ;
                            $logoKind = '网络图片';
                        } elseif (strpos($logoQ, '.') !== false) {
                            $logoView = '/' . ltrim($logoQ, '/');
                            $logoKind = '站点文件';
                        } elseif (preg_match('/^[A-Za-z0-9]{1,40}$/', $logoQ)) {
                            $logoView = '/template/' . $smTplName . '/pic.php?sid=' . (int)$data['id'] . '&code=' . rawurlencode($logoQ) . '&t=0';
                            $logoKind = '数据库图片（本地上传）';
                        }
                    }
                    ?>
                    <?php if ($logoView !== ''): ?>
                    <div style="margin-bottom:8px">
                        <img src="<?php echo h($logoView); ?>" style="max-height:64px" alt="当前 Logo">
                        <span style="color:#888;font-size:12px">当前：<?php echo h($logoKind); ?></span>
                        <label style="margin-left:10px;font-weight:normal;font-size:12px"><input type="checkbox" name="logo_del" value="1"> 清除该 Logo</label>
                    </div>
                    <?php endif; ?>
                    <div style="margin-bottom:6px">
                        <input type="text" class="form-control" name="logo_url" style="max-width:520px" placeholder="网络图片地址，如 https://example.com/logo.png">
                    </div>
                    <div>
                        <input type="file" name="logo_img" accept="image/*">
                        <span style="color:#888;font-size:12px">或上传本地图片</span>
                    </div>
                    <p style="color:#888;font-size:12px;margin:6px 0 0">
                        只保留一张：填了网络地址会直接覆盖当前 Logo；勾选「清除」则清空；两者都填以网络地址优先。
                    </p>
                </td></tr>
            <tr><td>运行截图</td>
                <td>
                    <?php
                    $shotQ    = trim((string)$data['runpic']);
                    $shotType = isset($data['runpictype']) ? (int)$data['runpictype'] : 0;
                    $shotViews = array();
                    if ($shotQ !== '' && $shotQ !== '0') {
                        foreach (explode(',', $shotQ) as $x) {
                            $x = trim($x);
                            if ($x === '') { continue; }
                            if ($shotType === 1) {
                                if (sm_is_url($x)) { $shotViews[] = $x; }
                            } elseif (strpos($x, '.') !== false) {
                                $shotViews[] = '/' . ltrim($x, '/');
                            } elseif (preg_match('/^[A-Za-z0-9]{1,40}$/', $x)) {
                                $shotViews[] = '/template/' . $smTplName . '/pic.php?sid=' . (int)$data['id'] . '&code=' . rawurlencode($x) . '&t=1';
                            }
                        }
                    }
                    ?>
                    <?php if (!empty($shotViews)): ?>
                    <div style="margin-bottom:8px">
                        <?php foreach (array_slice($shotViews, 0, 6) as $sv): ?>
                        <img src="<?php echo h($sv); ?>" style="max-height:60px;margin-right:6px" alt="截图">
                        <?php endforeach; ?>
                        <span style="color:#888;font-size:12px">共 <?php echo count($shotViews); ?> 张（<?php echo $shotType === 1 ? '网络图片' : '本地上传'; ?>）</span>
                        <label style="margin-left:10px;font-weight:normal;font-size:12px"><input type="checkbox" name="shot_clear" value="1"> 清空全部截图</label>
                    </div>
                    <?php endif; ?>
                    <div style="margin-bottom:6px">
                        <textarea class="form-control" name="shot_urls" rows="3" style="max-width:520px" placeholder="网络图片地址，每行一个（最多 20 张）"></textarea>
                    </div>
                    <div>
                        <input type="file" name="shot_img[]" accept="image/*" multiple>
                        <span style="color:#888;font-size:12px">或一次上传多张本地图片</span>
                    </div>
                    <p style="color:#888;font-size:12px;margin:6px 0 0">
                        支持网络地址与本地上传。同一条软件只保留一种来源：提交网络地址会切换为网络图片并保留已有的网络地址；上传本地图片会追加到本地上传列表（原有网络图片会被替换，避免混排）。
                    </p>
                </td></tr>
        </table>
        </div><!-- /sm-tab-img -->
        </div><!-- /smTabContent -->
        <div style="margin-top:14px">
            <button type="submit" class="btn btn-primary">保存</button>
            <a class="btn btn-default" href="index.php?/software/soft">取消</a>
        </div>
    </form>
    <script>
    (function () {
        var pkg = document.getElementById('sm_pkg');
        var remark = document.getElementById('sm_remark');
        if (!pkg || !remark) { return; }
        pkg.addEventListener('change', function () {
            if (!pkg.files || !pkg.files.length) { return; }
            var n = pkg.files[0].name.replace(/\.zip$/i, '');
            if (!remark.value) { remark.value = n; }
        });
    })();
    </script>
</div>
</div>
    <?php
    return;
}

/* ---------- 列表 ---------- */
$fKw     = isset($_GET['kw']) ? trim((string)$_GET['kw']) : '';
$fType   = isset($_GET['stype']) ? trim((string)$_GET['stype']) : '';
$fClient = isset($_GET['client']) ? trim((string)$_GET['client']) : '';
$page    = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$size    = 20;

$where = array();
if ($fKw !== '')   { $where[] = "`softname` LIKE " . $dou->quote('%' . $fKw . '%'); }
if ($fType !== '') { $where[] = "`type` = " . $dou->quote($fType); }
if ($fClient !== '') { $where[] = "`softwaretype` = " . $dou->quote($fClient); }
$whereSql = empty($where) ? '' : ' WHERE ' . implode(' AND ', $where);

$total = 0;
$res = $dou->query("SELECT COUNT(*) AS c FROM `zd_software`" . $whereSql);
if ($res) {
    $row = $dou->fetch_array($res);
    $total = isset($row['c']) ? (int)$row['c'] : 0;
}
$pages = max(1, (int)ceil($total / $size));
if ($page > $pages) { $page = $pages; }
$offset = ($page - 1) * $size;

$rows = array();
$res = $dou->query("SELECT `id`,`softname`,`version`,`size`,`type`,`softwaretype`,`downloadtype`,`downloadcount`,`remark`,`updatetime`,`logodata`"
    . " FROM `zd_software`" . $whereSql . " ORDER BY `id` DESC LIMIT " . (int)$offset . "," . (int)$size);
if ($res) {
    while ($r = $dou->fetch_array($res)) { $rows[] = $r; }
}

$queryBase = 'index.php?/software/soft&kw=' . urlencode($fKw)
    . '&stype=' . urlencode($fType) . '&client=' . urlencode($fClient) . '&page=';
?>
<div class="col-xs-12">
<div class="box-content">

<?php if ($notice !== ''): ?>
<div class="alert alert-<?php echo h($noticeType); ?>"><?php echo $notice; ?></div>
<?php endif; ?>

<?php sm_src_panel($dou, $srcDir, $srcExists); ?>

<div class="page-header">
    <h4 style="margin:0 0 10px">软件管理
        <small style="color:#888">共 <?php echo (int)$total; ?> 个软件</small>
    </h4>
    <p style="color:#888;margin:0 0 12px">
        这里维护软件管家前台展示的软件与下载信息。本地下载会按「安装包文件名」在
        上方「软件源目录」里查找同名 <code>.zip</code>。
    </p>
</div>

<form method="get" action="index.php" class="form-inline" style="margin-bottom:14px">
    <input type="hidden" name="/software/soft" value="">
    <div class="form-group" style="margin-right:8px">
        <input type="text" class="form-control" name="kw" placeholder="软件名包含…" value="<?php echo h($fKw); ?>">
    </div>
    <div class="form-group" style="margin-right:8px">
        <select class="form-control" name="stype">
            <option value="">全部分类</option>
            <?php foreach ($types as $tname): ?>
            <option value="<?php echo h($tname); ?>"<?php echo $fType === $tname ? ' selected' : ''; ?>><?php echo h($tname); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group" style="margin-right:8px">
        <select class="form-control" name="client">
            <option value="">全部客户端</option>
            <option value="pc"<?php echo $fClient === 'pc' ? ' selected' : ''; ?>>PC 端</option>
            <option value="mobile"<?php echo $fClient === 'mobile' ? ' selected' : ''; ?>>手机端</option>
        </select>
    </div>
    <button type="submit" class="btn btn-primary btn-sm">筛选</button>
    <a class="btn btn-default btn-sm" href="index.php?/software/soft">重置</a>
    <a class="btn btn-success btn-sm" href="index.php?/software/soft/add">＋ 新增软件</a>
</form>

<table class="table table-bordered table-hover" style="background:#fff">
    <tr>
        <th style="width:60px">编号</th>
        <th style="width:56px">Logo</th>
        <th>软件名称</th>
        <th style="width:110px">版本</th>
        <th style="width:80px">容量</th>
        <th style="width:120px">分类</th>
        <th style="width:80px">客户端</th>
        <th style="width:110px">下载方式</th>
        <th style="width:70px">下载量</th>
        <th style="width:150px">安装包</th>
        <th style="width:150px">更新时间</th>
        <th style="width:120px">操作</th>
    </tr>
    <?php if (empty($rows)): ?>
    <tr><td colspan="12" style="text-align:center;color:#999;padding:24px">暂无软件，点右上角「新增软件」添加</td></tr>
    <?php else: ?>
    <?php foreach ($rows as $row): ?>
    <tr>
        <td><?php echo (int)$row['id']; ?></td>
        <td><?php
            $logoQ = trim((string)(isset($row['logodata']) ? $row['logodata'] : ''));
            $logoV = '';
            if ($logoQ !== '' && $logoQ !== 'NULL') {
                if ((int)$row['logotype'] === 1 && sm_is_url($logoQ)) {
                    $logoV = $logoQ;
                } elseif (strpos($logoQ, '.') !== false) {
                    $logoV = '/' . ltrim($logoQ, '/');
                } elseif (preg_match('/^[A-Za-z0-9]{1,40}$/', $logoQ)) {
                    $logoV = '/template/' . $smTplName . '/pic.php?sid=' . (int)$row['id'] . '&code=' . rawurlencode($logoQ) . '&t=0';
                }
            }
            if ($logoV !== '') {
                echo '<img src="' . h($logoV) . '" style="max-height:32px;max-width:48px">';
            } else {
                echo '<span style="color:#bbb">—</span>';
            }
        ?></td>
        <td><?php echo h($row['softname']); ?></td>
        <td><?php echo h($row['version']); ?></td>
        <td><?php echo (int)$row['size']; ?> KB</td>
        <td><?php echo h($row['type']); ?></td>
        <td><?php echo $row['softwaretype'] === 'mobile' ? '手机端' : 'PC 端'; ?></td>
        <td><?php echo (int)$row['downloadtype'] === 1 ? '远程地址' : '本地安装包'; ?></td>
        <td><?php echo (int)$row['downloadcount']; ?></td>
        <td style="word-break:break-all;color:#888">
            <?php
            if ((int)$row['downloadtype'] === 1) {
                echo '远程地址';
            } else {
                $rk = basename(str_replace('\\', '/', (string)$row['remark']));
                $zipPath = $srcDir . '/' . $rk . '.zip';
                echo h($rk);
                echo is_file($zipPath)
                    ? ' <span class="label label-success">就绪</span>'
                    : ' <span class="label label-warning" title="' . h($zipPath) . '">缺包</span>';
            }
            ?>
        </td>
        <td><?php echo h(sm_time_text($row['updatetime'])); ?></td>
        <td>
            <a class="btn btn-default btn-xs" href="index.php?/software/soft/edit/id/<?php echo (int)$row['id']; ?>">编辑</a>
            <form method="post" action="index.php?/software/soft" style="display:inline"
                  onsubmit="return confirm('确定删除这个软件吗？');">
                <?php echo sm_csrf_field(); ?>
                <input type="hidden" name="act" value="del">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                <button type="submit" class="btn btn-danger btn-xs">删除</button>
            </form>
        </td>
    </tr>
    <?php endforeach; ?>
    <?php endif; ?>
</table>

<?php if ($pages > 1): ?>
<ul class="pagination pagination-sm">
    <?php $start = max(1, $page - 3); $end = min($pages, $page + 3); ?>
    <?php if ($page > 1): ?><li><a href="<?php echo h($queryBase . ($page - 1)); ?>">上一页</a></li><?php endif; ?>
    <?php for ($i = $start; $i <= $end; $i++): ?>
    <li<?php echo $i === $page ? ' class="active"' : ''; ?>><a href="<?php echo h($queryBase . $i); ?>"><?php echo $i; ?></a></li>
    <?php endfor; ?>
    <?php if ($page < $pages): ?><li><a href="<?php echo h($queryBase . ($page + 1)); ?>">下一页</a></li><?php endif; ?>
    <li><span style="color:#888">第 <?php echo (int)$page; ?> / <?php echo (int)$pages; ?> 页</span></li>
</ul>
<?php endif; ?>

</div>
</div>
