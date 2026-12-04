<?php
/* ----------------------------------------------------
 * 网址导航 · 分类管理
 * 分类名称、图标、排序、是否显示、分类跳转地址均可维护。
 * ---------------------------------------------------- */
require __DIR__ . '/_navcommon.inc.php';

$notice     = '';
$noticeType = 'success';
$tablesOk   = $nav->tableExists('zd_nav_category');

/* ---------------- 动作 ---------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['act'])) {
    if (!sm_csrf_ok()) {
        $notice     = '请求已过期（CSRF 校验失败），请刷新页面后重试。';
        $noticeType = 'danger';
    } elseif (!$tablesOk) {
        $notice     = '数据表 zd_nav_category 不存在，请先重新安装模板。';
        $noticeType = 'danger';
    } else {
        $act = (string)$_POST['act'];
        if ($act === 'add' || $act === 'save') {
            $id     = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $name   = nav_txt(isset($_POST['name']) ? $_POST['name'] : '', 60);
            $url    = nav_url_ok(isset($_POST['url']) ? $_POST['url'] : '');
            $icon   = nav_txt(isset($_POST['icon']) ? $_POST['icon'] : '', 255);
            $descr  = nav_txt(isset($_POST['descr']) ? $_POST['descr'] : '', 255);
            $sort   = isset($_POST['sort']) ? (int)$_POST['sort'] : 100;
            $vis    = (isset($_POST['visible']) && (string)$_POST['visible'] === '0') ? 0 : 1;

            if ($name === '') {
                $notice     = '分类名称不能为空。';
                $noticeType = 'danger';
            } else {
                if ($act === 'add') {
                    $sql = "INSERT INTO `zd_nav_category` (`name`,`url`,`icon`,`descr`,`sort`,`visible`) VALUES ("
                        . $dou->quote($name) . "," . $dou->quote($url) . "," . $dou->quote($icon) . ","
                        . $dou->quote($descr) . "," . (int)$sort . "," . (int)$vis . ")";
                } else {
                    $sql = "UPDATE `zd_nav_category` SET `name`=" . $dou->quote($name)
                        . ", `url`=" . $dou->quote($url)
                        . ", `icon`=" . $dou->quote($icon)
                        . ", `descr`=" . $dou->quote($descr)
                        . ", `sort`=" . (int)$sort
                        . ", `visible`=" . (int)$vis
                        . " WHERE `id`=" . (int)$id;
                }
                $ok = (bool)$dou->query($sql);
                $dou->OpLog($act === 'add' ? '新增网址导航分类' : '修改网址导航分类', $name, $ok ? '成功' : '失败');
                $notice     = $ok ? '分类已保存。' : '保存失败，请检查数据库权限。';
                $noticeType = $ok ? 'success' : 'danger';
                if ($ok && $act === 'save') {
                    $editId = 0;
                }
            }
        } elseif ($act === 'del') {
            $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $row = nav_one($dou, "SELECT `name` FROM `zd_nav_category` WHERE `id` = " . (int)$id . " LIMIT 1");
            if ($id > 0 && $row) {
                $dou->query("DELETE FROM `zd_nav_link` WHERE `cat_id` = " . (int)$id);
                $dou->query("DELETE FROM `zd_nav_category` WHERE `id` = " . (int)$id);
                $dou->OpLog('删除网址导航分类', (string)$row['name'], '成功');
                $notice = '分类「' . (string)$row['name'] . '」及其下的网址已删除。';
            } else {
                $notice     = '分类不存在。';
                $noticeType = 'danger';
            }
        }
    }
}

/* ---------------- 编辑目标 ---------------- */
$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editRow = null;
if ($editId > 0 && $tablesOk) {
    $editRow = nav_one($dou, "SELECT * FROM `zd_nav_category` WHERE `id` = " . (int)$editId . " LIMIT 1");
    if (!$editRow) {
        $editId = 0;
    }
}

/* ---------------- 列表 ---------------- */
$cats = array();
$linkCount = array();
if ($tablesOk) {
    $cats = nav_rows($dou, "SELECT * FROM `zd_nav_category` ORDER BY `sort` ASC, `id` ASC");
    foreach (nav_rows($dou, "SELECT `cat_id`, COUNT(*) AS n FROM `zd_nav_link` GROUP BY `cat_id`") as $r) {
        $linkCount[(int)$r['cat_id']] = (int)$r['n'];
    }
}
$totalLinks = array_sum($linkCount);

$data = array(
    "TabName" => array("TabName" => "分类管理"),
    array("Name" => "分类列表", "tab" => 'tab-nav-cat', "active" => 'active'),
);
$dou->FormCreate($data);
?>
<?php if ($notice !== ''): ?>
<div class="alert alert-<?php echo h($noticeType); ?>"><?php echo h($notice); ?></div>
<?php endif; ?>

<div class="tab-content" id="myTabContent">
    <br />
    <div class="tab-panel fade in active" id="tab-nav-cat">

        <div class="page-header" style="margin-bottom:10px">
            <h4 style="margin:0 0 8px">网址导航分类
                <small style="color:#888">共 <?php echo count($cats); ?> 个分类 / <?php echo (int)$totalLinks; ?> 条网址</small>
            </h4>
        </div>

        <form method="post" class="form-inline" action="index.php?/nav/navcategory"
              style="margin-bottom:14px;padding:12px;background:#fafbfd;border:1px solid #eef1f6;border-radius:6px">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="<?php echo $editId > 0 ? 'save' : 'add'; ?>">
            <?php if ($editId > 0): ?><input type="hidden" name="id" value="<?php echo (int)$editId; ?>"><?php endif; ?>
            <div class="form-group" style="margin:0 10px 6px 0">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">分类名称 *</label>
                <input type="text" class="form-control input-sm" name="name" style="width:170px" maxlength="60"
                       value="<?php echo h($editRow ? $editRow['name'] : ''); ?>">
            </div>
            <div class="form-group" style="margin:0 10px 6px 0">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">分类跳转地址</label>
                <input type="text" class="form-control input-sm" name="url" style="width:240px"
                       placeholder="留空则不跳转" value="<?php echo h($editRow ? $editRow['url'] : ''); ?>">
            </div>
            <div class="form-group" style="margin:0 10px 6px 0">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">图标地址</label>
                <input type="text" class="form-control input-sm" name="icon" style="width:220px"
                       placeholder="可留空" value="<?php echo h($editRow ? $editRow['icon'] : ''); ?>">
            </div>
            <div class="form-group" style="margin:0 10px 6px 0">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">描述</label>
                <input type="text" class="form-control input-sm" name="descr" style="width:200px"
                       placeholder="可留空" value="<?php echo h($editRow ? $editRow['descr'] : ''); ?>">
            </div>
            <div class="form-group" style="margin:0 10px 6px 0">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">排序（小在前）</label>
                <input type="text" class="form-control input-sm" name="sort" style="width:90px"
                       value="<?php echo (int)($editRow ? $editRow['sort'] : 100); ?>">
            </div>
            <div class="form-group" style="margin:0 10px 6px 0">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">显示</label>
                <select class="form-control input-sm" name="visible" style="width:100px">
                    <option value="1"<?php echo (!$editRow || (int)$editRow['visible'] === 1) ? ' selected' : ''; ?>>显示</option>
                    <option value="0"<?php echo ($editRow && (int)$editRow['visible'] === 0) ? ' selected' : ''; ?>>隐藏</option>
                </select>
            </div>
            <button type="submit" class="btn btn-<?php echo $editId > 0 ? 'primary' : 'success'; ?> btn-sm">
                <?php echo $editId > 0 ? '保存修改' : '新增分类'; ?>
            </button>
            <?php if ($editId > 0): ?>
            <a class="btn btn-default btn-sm" href="index.php?/nav/navcategory">取消编辑</a>
            <?php endif; ?>
        </form>

        <table class="table table-bordered table-hover" style="background:#fff">
            <tr>
                <th style="width:60px">编号</th>
                <th>分类名称</th>
                <th>跳转地址</th>
                <th style="width:90px">网址数</th>
                <th style="width:70px">排序</th>
                <th style="width:70px">显示</th>
                <th style="width:130px">操作</th>
            </tr>
            <?php if (empty($cats)): ?>
            <tr><td colspan="7" style="text-align:center;color:#999;padding:24px">暂无分类，请先新增</td></tr>
            <?php else: ?>
            <?php foreach ($cats as $row): ?>
            <tr<?php echo ((int)$row['id'] === $editId) ? ' style="background:#f2f6ff"' : ''; ?>>
                <td><?php echo (int)$row['id']; ?></td>
                <td><?php echo h($row['name']); ?></td>
                <td style="word-break:break-all;max-width:320px;color:#8b95a7;font-size:12px"><?php echo h($row['url']); ?></td>
                <td><?php echo isset($linkCount[(int)$row['id']]) ? (int)$linkCount[(int)$row['id']] : 0; ?></td>
                <td><?php echo (int)$row['sort']; ?></td>
                <td><?php echo ((int)$row['visible'] === 1) ? '显示' : '<span style="color:#c00">隐藏</span>'; ?></td>
                <td>
                    <a class="btn btn-default btn-xs" href="index.php?/nav/navcategory&edit=<?php echo (int)$row['id']; ?>">编辑</a>
                    <form method="post" action="index.php?/nav/navcategory" style="display:inline"
                          onsubmit="return confirm('删除分类会同时删除其下所有网址，确定吗？');">
                        <?php echo sm_csrf_field(); ?>
                        <input type="hidden" name="act" value="del">
                        <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                        <button type="submit" class="btn btn-default btn-xs">删除</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
        </table>

        <div class="alert alert-info" style="margin-top:12px">
            数据表：<code>zd_nav_category</code>（分类）/ <code>zd_nav_link</code>（网址）。删除分类会连带删除该分类下的网址。
            前台展示顺序按“排序”升序，排序相同按编号升序。
        </div>
    </div>
</div>
</div>
