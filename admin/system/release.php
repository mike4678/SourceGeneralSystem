<?php
/* ----------------------------------------------------
 * 系统 · 更新中心发布
 * - 发布后台系统新版本（上传完整更新 zip）
 * - 创建前台模板，并为模板发布后续版本
 * - 已发布版本供更新中心 API 提供给其它后台系统检查更新 / 在线安装
 * ---------------------------------------------------- */
if (!defined('source')) {
    header('Location: ../login.php');
    exit;
}

require_once ROOT_PATH . 'kernl/updatecenter/ReleaseCenter.class.php';
ReleaseCenter::ensureSchema($db);

/* 首次访问自动登记后台菜单 */
$hasMenu = $dou->fetch_array($dou->query(
    "SELECT `m_e` FROM `zd_adminlist` WHERE `t_e`='system' AND `m_e`='release' LIMIT 1"
));
if (!$hasMenu) {
    $dou->query("INSERT INTO `zd_adminlist` (`t_e`,`m_e`,`table`,`menu`,`url`,`page`,`count`) VALUES "
        . "('system','release','系统','更新中心','index.php?/system/release','system/release.php',3)");
}

$msg = '';
$msgType = 'success';

function rc_product_by_id($db, $id)
{
    $id = (int)$id;
    $res = $db->query("SELECT * FROM `zd_updatecenter_products` WHERE `id`={$id} LIMIT 1");
    return ($res && ($row = $db->fetch_assoc($res))) ? $row : null;
}

/** 确保后台系统产品存在（代码固定 source，与 Updater 的产品标识一致） */
function rc_ensure_system_product($db, $dou)
{
    $product = ReleaseCenter::product($db, 'system', ReleaseCenter::SYSTEM_CODE);
    if ($product) {
        return $product;
    }
    $now = date('Y-m-d H:i:s');
    $name = trim((string)$dou->Info('name'));
    if ($name === '') {
        $name = 'Source 后台管理系统';
    }
    $db->query("INSERT INTO `zd_updatecenter_products`
        (`type`,`code`,`name`,`description`,`author`,`template_dir`,`status`,`created_at`,`updated_at`)
        VALUES ('system','" . ReleaseCenter::SYSTEM_CODE . "'," . $db->quote($name)
        . "," . $db->quote('后台管理系统完整更新包') . "," . $db->quote('Source') . ",'',1,"
        . $db->quote($now) . "," . $db->quote($now) . ")");
    return ReleaseCenter::product($db, 'system', ReleaseCenter::SYSTEM_CODE);
}

function rc_version_by_id($db, $id)
{
    $id = (int)$id;
    $res = $db->query("SELECT v.*, p.`code`, p.`type`, p.`name` AS `product_name`
        FROM `zd_updatecenter_versions` v
        INNER JOIN `zd_updatecenter_products` p ON p.`id`=v.`product_id`
        WHERE v.`id`={$id} LIMIT 1");
    return ($res && ($row = $db->fetch_assoc($res))) ? $row : null;
}

function rc_upload_package($field, $product, $version, $dou, &$err)
{
    $err = '';
    if (empty($_FILES[$field]) || !is_array($_FILES[$field])) {
        $err = '未接收到压缩包';
        return null;
    }
    $f = $_FILES[$field];
    if ((int)$f['error'] !== UPLOAD_ERR_OK) {
        $err = '文件上传失败，错误码 ' . (int)$f['error'];
        return null;
    }
    if (!is_uploaded_file($f['tmp_name'])) {
        $err = '上传文件校验失败';
        return null;
    }
    $limitMb = max(1, (int)$dou->Info('upload_size'));
    if ((int)$f['size'] > $limitMb * 1024 * 1024) {
        $err = '压缩包超过系统限制（' . $limitMb . 'MB）';
        return null;
    }
    if (strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) !== 'zip') {
        $err = '只允许 .zip 格式';
        return null;
    }

    list($zipOk, $zipErr) = ReleaseCenter::scanZip($f['tmp_name'], $db);
    if (!$zipOk) {
        $err = $zipErr;
        return null;
    }

    if ($product['type'] === 'template') {
        $meta = ReleaseCenter::templateJson($f['tmp_name']);
        if (!$meta) {
            $err = '模板包根目录缺少 template.json（name 必须是模板目录名）';
            return null;
        }
        $metaName = isset($meta['name']) ? ReleaseCenter::safeCode($meta['name']) : '';
        $expect = ReleaseCenter::safeCode($product['template_dir'] !== '' ? $product['template_dir'] : $product['code']);
        if ($metaName === '' || $metaName !== $expect) {
            $err = '模板包 template.json 的 name 必须是“' . $expect . '”，当前为“' . ($metaName !== '' ? $metaName : '空') . '”';
            return null;
        }
    }

    $rel  = ReleaseCenter::packageRel($product['type'], $product['code'], $version);
    $abs  = ReleaseCenter::packageAbs($rel);
    $dir  = dirname($abs);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        $err = '无法创建发布目录，请检查 data 目录权限';
        return null;
    }
    if (!@move_uploaded_file($f['tmp_name'], $abs)) {
        $err = '保存发布包失败，请检查 data/releases 目录权限';
        return null;
    }
    @chmod($abs, 0644);

    return array(
        'package'        => $rel,
        'package_size'   => (int)filesize($abs),
        'package_md5'    => md5_file($abs),
        'package_sha256' => hash_file('sha256', $abs),
    );
}

function rc_bind_package_status(&$fields, $status)
{
    $fields['status'] = $status === 'published' ? 'published' : 'draft';
    $fields['release_date'] = $fields['status'] === 'published' ? date('Y-m-d H:i:s') : null;
}

/* 系统产品固定为 source；首次打开本页时自动创建，发布时就不会出现 product_id=0 */
$systemProduct = rc_ensure_system_product($db, $dou);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = isset($_POST['act']) ? (string)$_POST['act'] : '';
    if (!sm_csrf_ok()) {
        $msg = '安全校验失败，请刷新页面后重试';
        $msgType = 'danger';
    } else {
        if ($act === 'create_template') {
            $code = ReleaseCenter::safeCode(isset($_POST['code']) ? $_POST['code'] : '');
            $name = trim((string)(isset($_POST['name']) ? $_POST['name'] : ''));
            $dir  = ReleaseCenter::safeCode(isset($_POST['template_dir']) ? $_POST['template_dir'] : '');
            $author = trim((string)(isset($_POST['author']) ? $_POST['author'] : ''));
            $desc = trim((string)(isset($_POST['description']) ? $_POST['description'] : ''));
            if ($code === '' || $name === '') {
                $msg = '模板标识和模板名称不能为空';
                $msgType = 'danger';
            } elseif (ReleaseCenter::product($db, 'template', $code)) {
                $msg = '模板标识已存在：' . $code;
                $msgType = 'danger';
            } else {
                $dir = $dir !== '' ? $dir : $code;
                $now = date('Y-m-d H:i:s');
                $sql = "INSERT INTO `zd_updatecenter_products`
                    (`type`,`code`,`name`,`description`,`author`,`template_dir`,`status`,`created_at`,`updated_at`)
                    VALUES ('template'," . $db->quote($code) . "," . $db->quote($name) . ","
                    . $db->quote($desc) . "," . $db->quote($author) . "," . $db->quote($dir) . ",1,"
                    . $db->quote($now) . "," . $db->quote($now) . ")";
                if ($db->query($sql)) {
                    $dou->OpLog('更新中心创建模板', '标识=' . $code . '；名称=' . $name . '；目录=' . $dir);
                    $msg = '模板已创建，可以继续发布第一个版本。';
                } else {
                    $msg = '创建模板失败：' . $db->SystemError();
                    $msgType = 'danger';
                }
            }
        } elseif ($act === 'publish') {
            $productId = (int)(isset($_POST['product_id']) ? $_POST['product_id'] : 0);
            $product = rc_product_by_id($db, $productId);
            if (!$product && $productId === 0 && $systemProduct) {
                $product = $systemProduct;
                $productId = (int)$product['id'];
            }
            if (!$product) {
                $msg = '产品不存在';
                $msgType = 'danger';
            } else {
                $version = ReleaseCenter::safeVersion(isset($_POST['version']) ? $_POST['version'] : '');
                $notes = trim((string)(isset($_POST['notes']) ? $_POST['notes'] : ''));
                $status = isset($_POST['draft']) ? 'draft' : 'published';
                if ($version === '') {
                    $msg = '版本号不能为空';
                    $msgType = 'danger';
                } else {
                    $existing = null;
                    $res = $db->query("SELECT * FROM `zd_updatecenter_versions` WHERE `product_id`={$productId}
                        AND `version`=" . $db->quote($version) . " LIMIT 1");
                    if ($res && ($row = $db->fetch_assoc($res))) {
                        $existing = $row;
                    }

                    $hasFile = isset($_FILES['package']) && is_array($_FILES['package'])
                        && (int)$_FILES['package']['error'] !== UPLOAD_ERR_NO_FILE;
                    $pkg = null;
                    if ($hasFile) {
                        $pkg = rc_upload_package('package', $product, $version, $dou, $upErr);
                        if ($pkg === null) {
                            $msg = $upErr;
                            $msgType = 'danger';
                        }
                    } elseif (!$existing) {
                        $msg = '首次发布这个版本必须上传 zip 包';
                        $msgType = 'danger';
                    }

                    if ($msg === '') {
                        $now = date('Y-m-d H:i:s');
                        $force = isset($_POST['force']) ? 1 : 0;
                        if ($existing) {
                            $sql = "UPDATE `zd_updatecenter_versions` SET `notes`=" . $db->quote($notes)
                                . ",`is_force`={$force},`status`=" . $db->quote($status)
                                . ",`release_date`=" . ($status === 'published' ? $db->quote($now) : 'NULL')
                                . ",`updated_at`=" . $db->quote($now);
                            if ($pkg !== null) {
                                $sql .= ",`package`=" . $db->quote($pkg['package'])
                                    . ",`package_size`={$pkg['package_size']}"
                                    . ",`package_md5`=" . $db->quote($pkg['package_md5'])
                                    . ",`package_sha256`=" . $db->quote($pkg['package_sha256']);
                                if ($existing['package'] !== '' && $existing['package'] !== $pkg['package']) {
                                    @unlink(ReleaseCenter::packageAbs($existing['package']));
                                }
                            }
                            $sql .= " WHERE `id`=" . (int)$existing['id'];
                            $ok = $db->query($sql);
                        } else {
                            $sql = "INSERT INTO `zd_updatecenter_versions`
                                (`product_id`,`version`,`notes`,`is_force`,`package`,`package_size`,`package_md5`,`package_sha256`,
                                 `status`,`downloads`,`release_date`,`created_at`,`updated_at`)
                                VALUES ({$productId}," . $db->quote($version) . "," . $db->quote($notes) . ",{$force},"
                                . $db->quote($pkg['package']) . ",{$pkg['package_size']},"
                                . $db->quote($pkg['package_md5']) . "," . $db->quote($pkg['package_sha256']) . ","
                                . $db->quote($status) . ",0,"
                                . ($status === 'published' ? $db->quote($now) : 'NULL') . ","
                                . $db->quote($now) . "," . $db->quote($now) . ")";
                            $ok = $db->query($sql);
                        }
                        if ($ok) {
                            $dou->OpLog('更新中心发布版本', $product['type'] . '/' . $product['code'] . ' v' . $version
                                . '；状态=' . $status . '；强制=' . $force);
                            $msg = ($existing ? '版本已更新：' : '版本已发布：') . $version;
                        } else {
                            $msg = '发布失败：' . $db->SystemError();
                            $msgType = 'danger';
                        }
                    }
                }
            }
        } elseif ($act === 'toggle_version') {
            $id = (int)(isset($_POST['id']) ? $_POST['id'] : 0);
            $v = rc_version_by_id($db, $id);
            if (!$v) {
                $msg = '版本记录不存在';
                $msgType = 'danger';
            } else {
                $new = $v['status'] === 'published' ? 'draft' : 'published';
                $sql = "UPDATE `zd_updatecenter_versions` SET `status`=" . $db->quote($new)
                    . ",`release_date`=" . ($new === 'published' ? $db->quote(date('Y-m-d H:i:s')) : 'NULL')
                    . ",`updated_at`=" . $db->quote(date('Y-m-d H:i:s')) . " WHERE `id`={$id}";
                if ($db->query($sql)) {
                    $msg = $new === 'published' ? '已发布。' : '已转为草稿。';
                    $dou->OpLog('更新中心版本状态', $v['type'] . '/' . $v['code'] . ' v' . $v['version'] . ' → ' . $new);
                } else {
                    $msg = '操作失败：' . $db->SystemError();
                    $msgType = 'danger';
                }
            }
        } elseif ($act === 'delete_version') {
            $id = (int)(isset($_POST['id']) ? $_POST['id'] : 0);
            $v = rc_version_by_id($db, $id);
            if (!$v) {
                $msg = '版本记录不存在';
                $msgType = 'danger';
            } else {
                if ($v['package'] !== '') {
                    @unlink(ReleaseCenter::packageAbs($v['package']));
                }
                $db->query("DELETE FROM `zd_updatecenter_versions` WHERE `id`={$id}");
                $dou->OpLog('更新中心删除版本', $v['type'] . '/' . $v['code'] . ' v' . $v['version']);
                $msg = '版本已删除。';
            }
        } elseif ($act === 'toggle_product') {
            $id = (int)(isset($_POST['id']) ? $_POST['id'] : 0);
            $p = rc_product_by_id($db, $id);
            if (!$p) {
                $msg = '产品不存在';
                $msgType = 'danger';
            } else {
                $new = (int)$p['status'] === 1 ? 0 : 1;
                $db->query("UPDATE `zd_updatecenter_products` SET `status`={$new},`updated_at`="
                    . $db->quote(date('Y-m-d H:i:s')) . " WHERE `id`={$id}");
                $msg = $new ? '模板已启用。' : '模板已停用。';
            }
        }
    }
}

/* 每次进入发布页都同步根目录 version.json / templates.json，供没有伪静态的服务器直接读取 */
$syncErr = ReleaseCenter::syncPublicFiles($db);
if ($syncErr !== '') {
    $msg = ($msg !== '' ? $msg . ' ' : '') . '静态接口文件未生成：' . $syncErr;
    $msgType = 'danger';
}

$tab = isset($_GET['tab']) && in_array($_GET['tab'], array('system', 'templates'), true)
    ? (string)$_GET['tab'] : 'system';

$systemVersions = $systemProduct ? ReleaseCenter::versions($db, (int)$systemProduct['id'], false) : array();
$templates = ReleaseCenter::products($db, 'template');
$currentVersion = (string)$dou->Info('version');
$publicDir = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', dirname((string)$_SERVER['SCRIPT_NAME'])) : '';
if ($publicDir === '/' || $publicDir === '.') {
    $publicDir = '';
}
$adminPos = strpos($publicDir, '/admin');
if ($adminPos !== false) {
    $publicDir = substr($publicDir, 0, $adminPos);
}
$publicBase = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://')
    . (isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : 'localhost') . rtrim($publicDir, '/');
?>

<style>
.rc-admin-head{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;flex-wrap:wrap;margin-bottom:16px}
.rc-admin-head h4{margin:0;font-size:18px}
.rc-admin-head p{margin:4px 0 0;color:#8a94a6;font-size:12px}
.rc-admin-link{font-size:12px}
.rc-card{border:1px solid #e6e9f2;border-radius:10px;background:#fff;padding:18px 20px;margin-bottom:18px}
.rc-card h5{margin:0 0 12px;font-size:15px;font-weight:600}
.rc-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px}
.rc-meta{color:#8a94a6;font-size:12px}
.rc-badge{display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;line-height:18px;background:#eef3ff;color:#2b6cff}
.rc-badge.gray{background:#f2f4f8;color:#6b7280}
.rc-badge.green{background:#e9f9f0;color:#12805c}
.rc-actions form{display:inline-block;margin:0 4px 4px 0}
.rc-empty{padding:28px 12px;text-align:center;color:#98a2b3}
.rc-product{border:1px solid #e6e9f2;border-radius:10px;padding:16px 18px;background:#fbfcff}
.rc-product h5{margin:0 0 4px;font-size:15px}
.rc-table-wrap{overflow-x:auto}
.rc-upload-note{color:#8a94a6;font-size:11px;margin-top:4px}
</style>

<div class="row">
<div class="col-xs-12">
  <div class="rc-admin-head">
    <div>
      <h4>更新中心</h4>
      <p>在这里发布后台系统版本与模板版本；用户后台通过更新服务器请求这里的数据。</p>
    </div>
    <div class="rc-admin-link">
      更新中心地址：<a href="<?php echo h($publicBase); ?>/templates.json" target="_blank"><?php echo h($publicBase); ?></a>
    </div>
  </div>

  <?php if ($msg !== ''): ?>
    <div class="alert alert-<?php echo h($msgType); ?>"><?php echo h($msg); ?></div>
  <?php endif; ?>

  <ul class="nav nav-tabs" role="tablist" style="margin-bottom:16px">
    <li role="presentation" class="<?php echo $tab === 'system' ? 'active' : ''; ?>">
      <a href="index.php?/system/release&amp;tab=system">后台系统版本</a>
    </li>
    <li role="presentation" class="<?php echo $tab === 'templates' ? 'active' : ''; ?>">
      <a href="index.php?/system/release&amp;tab=templates">模板与版本</a>
    </li>
  </ul>

  <?php if ($tab === 'system'): ?>
  <div class="rc-card">
    <h5>发布后台系统新版本</h5>
    <p class="rc-meta" style="margin:-4px 0 14px">
      当前后台版本：<b>V<?php echo h($currentVersion); ?></b>　
      更新包根目录就是站点根目录；包内可带 <code>update.json</code>、<code>update.sql</code> 或 <code>sql/*.sql</code>。
    </p>
    <form method="post" action="index.php?/system/release&amp;tab=system" enctype="multipart/form-data" class="form-x">
      <?php echo sm_csrf_field(); ?>
      <input type="hidden" name="act" value="publish">
      <input type="hidden" name="product_id" value="<?php echo $systemProduct ? (int)$systemProduct['id'] : 0; ?>">
      <div class="row">
        <div class="col-md-3">
          <div class="form-group">
            <label for="rc_sys_version">新版本号</label>
            <input type="text" class="form-control" id="rc_sys_version" name="version" placeholder="例如 1.8.0" required>
          </div>
        </div>
        <div class="col-md-5">
          <div class="form-group">
            <label for="rc_sys_package">更新包 zip</label>
            <input type="file" id="rc_sys_package" name="package" accept=".zip" required>
            <p class="rc-upload-note">最大 <?php echo (int)$dou->Info('upload_size'); ?> MB；首次发布必须上传。</p>
          </div>
        </div>
        <div class="col-md-4">
          <div class="form-group">
            <label>发布选项</label>
            <div class="checkbox"><label><input type="checkbox" name="force" value="1"> 强制更新</label></div>
            <div class="checkbox"><label><input type="checkbox" name="draft" value="1"> 先存草稿，不对外发布</label></div>
          </div>
        </div>
      </div>
      <div class="form-group">
        <label for="rc_sys_notes">更新说明</label>
        <textarea class="form-control" id="rc_sys_notes" name="notes" rows="5" placeholder="每个版本写清楚新增、修复、数据库变更等。"></textarea>
      </div>
      <button class="btn btn-primary btn-sm" type="submit">发布系统版本</button>
    </form>
  </div>

  <div class="rc-card">
    <h5>系统版本发布记录</h5>
    <?php if (empty($systemVersions)): ?>
      <div class="rc-empty">还没有发布过后台系统版本。</div>
    <?php else: ?>
    <div class="rc-table-wrap">
      <table class="table table-bordered table-hover">
        <thead><tr><th>版本</th><th>状态</th><th>强制</th><th>包大小</th><th>下载</th><th>发布时间</th><th>说明</th><th>操作</th></tr></thead>
        <tbody>
        <?php foreach ($systemVersions as $v): ?>
          <tr>
            <td><b>V<?php echo h($v['version']); ?></b></td>
            <td><?php echo $v['status'] === 'published' ? '<span class="rc-badge green">已发布</span>' : '<span class="rc-badge gray">草稿</span>'; ?></td>
            <td><?php echo !empty($v['is_force']) ? '是' : '-'; ?></td>
            <td><?php echo h(ReleaseCenter::humanSize((int)$v['package_size'])); ?></td>
            <td><?php echo (int)$v['downloads']; ?></td>
            <td><?php echo h(ReleaseCenter::datetime($v['release_date'])); ?></td>
            <td style="max-width:360px;white-space:pre-wrap"><?php echo h($v['notes']); ?></td>
            <td class="rc-actions">
              <form method="post" action="index.php?/system/release&amp;tab=system">
                <?php echo sm_csrf_field(); ?><input type="hidden" name="act" value="toggle_version"><input type="hidden" name="id" value="<?php echo (int)$v['id']; ?>">
                <button class="btn btn-default btn-xs" type="submit"><?php echo $v['status'] === 'published' ? '转草稿' : '发布'; ?></button>
              </form>
              <form method="post" action="index.php?/system/release&amp;tab=system" onsubmit="return confirm('确定删除这个版本和发布包吗？');">
                <?php echo sm_csrf_field(); ?><input type="hidden" name="act" value="delete_version"><input type="hidden" name="id" value="<?php echo (int)$v['id']; ?>">
                <button class="btn btn-danger btn-xs" type="submit">删除</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <?php else: ?>
  <div class="rc-card">
    <h5>创建一个新模板</h5>
    <form method="post" action="index.php?/system/release&amp;tab=templates" class="form-x">
      <?php echo sm_csrf_field(); ?>
      <input type="hidden" name="act" value="create_template">
      <div class="row">
        <div class="col-md-3"><div class="form-group"><label for="rc_tpl_code">模板标识</label><input type="text" class="form-control" id="rc_tpl_code" name="code" placeholder="例如 softmanager" required><p class="rc-upload-note">小写字母/数字/横线，作为 API 中的 name。</p></div></div>
        <div class="col-md-3"><div class="form-group"><label for="rc_tpl_name">模板名称</label><input type="text" class="form-control" id="rc_tpl_name" name="name" placeholder="例如 软件管家" required></div></div>
        <div class="col-md-3"><div class="form-group"><label for="rc_tpl_dir">模板目录名</label><input type="text" class="form-control" id="rc_tpl_dir" name="template_dir" placeholder="默认同模板标识"><p class="rc-upload-note">必须与 template.json 的 name 一致。</p></div></div>
        <div class="col-md-3"><div class="form-group"><label for="rc_tpl_author">作者</label><input type="text" class="form-control" id="rc_tpl_author" name="author" placeholder="Source"></div></div>
      </div>
      <div class="form-group"><label for="rc_tpl_desc">模板简介</label><textarea class="form-control" id="rc_tpl_desc" name="description" rows="3"></textarea></div>
      <button class="btn btn-primary btn-sm" type="submit">创建模板</button>
    </form>
  </div>

  <div class="rc-card">
    <h5>模板列表与版本发布</h5>
    <?php if (empty($templates)): ?>
      <div class="rc-empty">还没有模板，请先在上方创建。</div>
    <?php else: ?>
      <div class="rc-grid">
      <?php foreach ($templates as $p): ?>
        <?php
          $versions = ReleaseCenter::versions($db, (int)$p['id'], false);
          $latest = ReleaseCenter::latest($db, (int)$p['id'], true);
          $dir = $p['template_dir'] !== '' ? $p['template_dir'] : $p['code'];
        ?>
        <div class="rc-product">
          <h5><?php echo h($p['name']); ?>
            <?php echo (int)$p['status'] === 1 ? '<span class="rc-badge green">启用</span>' : '<span class="rc-badge gray">停用</span>'; ?>
          </h5>
          <div class="rc-meta">标识：<?php echo h($p['code']); ?>　目录：<?php echo h($dir); ?>　作者：<?php echo h($p['author']); ?></div>
          <div class="rc-meta" style="margin:6px 0 10px">当前版本：<?php echo $latest ? '<b>V' . h($latest['version']) . '</b>（' . h(ReleaseCenter::dateOnly($latest['release_date'])) . '）' : '尚未发布'; ?></div>

          <details style="margin-bottom:10px">
            <summary style="cursor:pointer;color:#2b6cff;font-size:12px">发布新版本</summary>
            <form method="post" action="index.php?/system/release&amp;tab=templates" enctype="multipart/form-data" style="margin-top:10px">
              <?php echo sm_csrf_field(); ?>
              <input type="hidden" name="act" value="publish">
              <input type="hidden" name="product_id" value="<?php echo (int)$p['id']; ?>">
              <div class="form-group"><label>版本号</label><input type="text" class="form-control input-sm" name="version" placeholder="例如 2.2.3" required></div>
              <div class="form-group"><label>模板 zip</label><input type="file" name="package" accept=".zip" required><p class="rc-upload-note">template.json 的 name 必须是 <?php echo h($dir); ?></p></div>
              <div class="form-group"><label>更新说明</label><textarea class="form-control" name="notes" rows="3"></textarea></div>
              <div class="checkbox"><label><input type="checkbox" name="force" value="1"> 强制更新</label></div>
              <div class="checkbox"><label><input type="checkbox" name="draft" value="1"> 先存草稿</label></div>
              <button class="btn btn-primary btn-xs" type="submit">发布模板版本</button>
            </form>
          </details>

          <form method="post" action="index.php?/system/release&amp;tab=templates" style="display:inline-block;margin:0 0 8px">
            <?php echo sm_csrf_field(); ?><input type="hidden" name="act" value="toggle_product"><input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
            <button class="btn btn-default btn-xs" type="submit"><?php echo (int)$p['status'] === 1 ? '停用模板' : '启用模板'; ?></button>
          </form>

          <?php if (!empty($versions)): ?>
          <div style="max-height:180px;overflow:auto;border-top:1px solid #eff1f6;margin-top:6px;padding-top:6px">
            <?php foreach ($versions as $v): ?>
              <div style="display:flex;justify-content:space-between;gap:8px;font-size:12px;padding:4px 0">
                <span>V<?php echo h($v['version']); ?> <?php echo $v['status'] === 'published' ? '<span class="rc-badge green">发布</span>' : '<span class="rc-badge gray">草稿</span>'; ?></span>
                <span style="white-space:nowrap">
                  <form method="post" action="index.php?/system/release&amp;tab=templates" style="display:inline">
                    <?php echo sm_csrf_field(); ?><input type="hidden" name="act" value="toggle_version"><input type="hidden" name="id" value="<?php echo (int)$v['id']; ?>">
                    <button class="btn btn-link btn-xs" type="submit" style="padding:0"><?php echo $v['status'] === 'published' ? '草稿' : '发布'; ?></button>
                  </form>
                  <form method="post" action="index.php?/system/release&amp;tab=templates" style="display:inline" onsubmit="return confirm('删除版本 V<?php echo h($v['version']); ?>？');">
                    <?php echo sm_csrf_field(); ?><input type="hidden" name="act" value="delete_version"><input type="hidden" name="id" value="<?php echo (int)$v['id']; ?>">
                    <button class="btn btn-link btn-xs" type="submit" style="padding:0;color:#d9534f">删除</button>
                  </form>
                </span>
              </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="rc-card" style="background:#f8faff">
    <h5>对接方式</h5>
    <p class="rc-meta" style="line-height:1.9;margin:0">
      后台系统检查更新：<code><?php echo h($publicBase); ?>/update.php?action=check&amp;product=source&amp;version=当前版本</code><br>
      模板在线列表：<code><?php echo h($publicBase); ?>/templates.json</code>　
      模板下载：<code><?php echo h($publicBase); ?>/download.php?type=template&amp;code=模板标识&amp;version=版本号</code><br>
      把“系统设置 → 更新与模块”里的更新服务器和在线模板服务器都填成 <code><?php echo h($publicBase); ?>/</code> 即可。
    </p>
  </div>
</div>
</div>
