<?php
/* ----------------------------------------------------
 * 网址导航 · 网址管理
 * 支持按分类筛选、关键词搜索、单条增删改、批量导入。
 * ---------------------------------------------------- */
require __DIR__ . '/_navcommon.inc.php';

$notice     = '';
$noticeType = 'success';
$tablesOk   = $nav->tableExists('zd_nav_category') && $nav->tableExists('zd_nav_link');

/* ---------------- 动作 ---------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['act'])) {
    if (!sm_csrf_ok()) {
        $notice     = '请求已过期（CSRF 校验失败），请刷新页面后重试。';
        $noticeType = 'danger';
    } elseif (!$tablesOk) {
        $notice     = '数据表不存在，请先重新安装模板。';
        $noticeType = 'danger';
    } else {
        $act = (string)$_POST['act'];

        if ($act === 'add' || $act === 'save') {
            $id     = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $catId  = isset($_POST['cat_id']) ? (int)$_POST['cat_id'] : 0;
            $name   = nav_txt(isset($_POST['name']) ? $_POST['name'] : '', 120);
            $url    = nav_url_ok(isset($_POST['url']) ? $_POST['url'] : '');
            $icon   = nav_txt(isset($_POST['icon']) ? $_POST['icon'] : '', 255);
            $descr  = nav_txt(isset($_POST['descr']) ? $_POST['descr'] : '', 255);
            $sort   = isset($_POST['sort']) ? (int)$_POST['sort'] : 100;
            $vis    = (isset($_POST['visible']) && (string)$_POST['visible'] === '0') ? 0 : 1;

            if ($name === '' || $url === '' || $catId <= 0) {
                $notice     = '分类、名称、网址为必填项，且网址需为 http/https 或站内路径。';
                $noticeType = 'danger';
            } else {
                if ($act === 'add') {
                    $sql = "INSERT INTO `zd_nav_link` (`cat_id`,`name`,`url`,`icon`,`descr`,`sort`,`visible`) VALUES ("
                        . (int)$catId . "," . $dou->quote($name) . "," . $dou->quote($url) . ","
                        . $dou->quote($icon) . "," . $dou->quote($descr) . "," . (int)$sort . "," . (int)$vis . ")";
                } else {
                    $sql = "UPDATE `zd_nav_link` SET `cat_id`=" . (int)$catId
                        . ", `name`=" . $dou->quote($name)
                        . ", `url`=" . $dou->quote($url)
                        . ", `icon`=" . $dou->quote($icon)
                        . ", `descr`=" . $dou->quote($descr)
                        . ", `sort`=" . (int)$sort
                        . ", `visible`=" . (int)$vis
                        . " WHERE `id`=" . (int)$id;
                }
                $ok = (bool)$dou->query($sql);
                $dou->OpLog($act === 'add' ? '新增网址导航链接' : '修改网址导航链接', $name . ' ' . $url, $ok ? '成功' : '失败');
                $notice     = $ok ? '网址已保存。' : '保存失败，请检查数据库权限。';
                $noticeType = $ok ? 'success' : 'danger';
                if ($ok) {
                    $editId = 0;
                }
            }
        } elseif ($act === 'del') {
            $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $row = nav_one($dou, "SELECT `name`,`url` FROM `zd_nav_link` WHERE `id` = " . (int)$id . " LIMIT 1");
            if ($id > 0 && $row) {
                $dou->query("DELETE FROM `zd_nav_link` WHERE `id` = " . (int)$id);
                $dou->OpLog('删除网址导航链接', (string)$row['name'], '成功');
                $notice = '已删除「' . (string)$row['name'] . '」。';
            } else {
                $notice     = '记录不存在。';
                $noticeType = 'danger';
            }
        } elseif ($act === 'import') {
            $catId = isset($_POST['cat_id']) ? (int)$_POST['cat_id'] : 0;
            $raw   = isset($_POST['bulk']) ? (string)$_POST['bulk'] : '';
            $added = 0;
            $skip  = 0;
            $bad   = 0;
            if ($catId <= 0) {
                $notice     = '请先选择导入到哪个分类。';
                $noticeType = 'danger';
            } else {
                $exists = array();
                foreach (nav_rows($dou, "SELECT `url` FROM `zd_nav_link` WHERE `cat_id` = " . (int)$catId) as $r) {
                    $exists[(string)$r['url']] = 1;
                }
                $sort = 100;
                foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
                    $line = trim($line);
                    if ($line === '') {
                        continue;
                    }
                    $parts = preg_split('/\s*\|\s*|\t+/', $line);
                    $name = isset($parts[0]) ? nav_txt($parts[0], 120) : '';
                    $url  = isset($parts[1]) ? nav_url_ok($parts[1]) : '';
                    $icon = isset($parts[2]) ? nav_txt($parts[2], 255) : '';
                    $descr = isset($parts[3]) ? nav_txt($parts[3], 255) : '';
                    if ($name === '' || $url === '') {
                        $bad++;
                        continue;
                    }
                    if (isset($exists[$url])) {
                        $skip++;
                        continue;
                    }
                    $sql = "INSERT INTO `zd_nav_link` (`cat_id`,`name`,`url`,`icon`,`descr`,`sort`,`visible`) VALUES ("
                        . (int)$catId . "," . $dou->quote($name) . "," . $dou->quote($url) . ","
                        . $dou->quote($icon) . "," . $dou->quote($descr) . "," . (int)$sort . ",1)";
                    if ($dou->query($sql)) {
                        $added++;
                        $exists[$url] = 1;
                    }
                }
                $dou->OpLog('批量导入网址导航', '新增 ' . $added . ' 条', $added > 0 ? '成功' : '失败');
                $notice = '导入完成：新增 ' . $added . ' 条，重复跳过 ' . $skip . ' 条，格式错误 ' . $bad . ' 条。';
                $noticeType = $added > 0 ? 'success' : 'warning';
            }
        }
    }
}

/* ---------------- 分类选项 ---------------- */
$cats = $tablesOk ? nav_rows($dou, "SELECT * FROM `zd_nav_category` ORDER BY `sort` ASC, `id` ASC") : array();
$catName = array();
foreach ($cats as $c) {
    $catName[(int)$c['id']] = (string)$c['name'];
}

/* ---------------- 筛选与分页 ---------------- */
$kw     = isset($_GET['kw']) ? nav_txt($_GET['kw'], 120) : '';
$catFlt = isset($_GET['cat']) ? (int)$_GET['cat'] : 0;
$page   = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$size   = 30;

$where = array('1=1');
if ($kw !== '') {
    $like = "'%" . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $kw) . "%'";
    $where[] = "(`name` LIKE " . $like . " OR `url` LIKE " . $like . ")";
}
if ($catFlt > 0) {
    $where[] = "`cat_id` = " . (int)$catFlt;
}
$whereSql = implode(' AND ', $where);

$total = 0;
$rows  = array();
if ($tablesOk) {
    $row = nav_one($dou, "SELECT COUNT(*) AS n FROM `zd_nav_link` WHERE " . $whereSql);
    $total = $row ? (int)$row['n'] : 0;
    $offset = ($page - 1) * $size;
    $rows = nav_rows($dou, "SELECT * FROM `zd_nav_link` WHERE " . $whereSql
        . " ORDER BY `cat_id` ASC, `sort` ASC, `id` ASC LIMIT " . (int)$offset . "," . (int)$size);
}
$pages = max(1, (int)ceil($total / $size));
if ($page > $pages) {
    $page = $pages;
}

/* ---------------- 编辑目标 ---------------- */
$editId  = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editRow = null;
if ($editId > 0 && $tablesOk) {
    $editRow = nav_one($dou, "SELECT * FROM `zd_nav_link` WHERE `id` = " . (int)$editId . " LIMIT 1");
    if (!$editRow) {
        $editId = 0;
    }
}

$data = array(
    "TabName" => array("TabName" => "网址管理"),
    array("Name" => "网址列表", "tab" => 'tab-nav-link', "active" => 'active'),
);
$dou->FormCreate($data);
?>
<?php if ($notice !== ''): ?>
<div class="alert alert-<?php echo h($noticeType); ?>"><?php echo h($notice); ?></div>
<?php endif; ?>

<div class="tab-content" id="myTabContent">
    <br />
    <div class="tab-panel fade in active" id="tab-nav-link">

        <div class="page-header" style="margin-bottom:10px">
            <h4 style="margin:0 0 8px">网址导航链接
                <small style="color:#888">当前筛选 <?php echo (int)$total; ?> 条</small>
            </h4>
        </div>

        <!-- 筛选 -->
        <form method="get" action="index.php" class="form-inline" style="margin-bottom:12px">
            <input type="hidden" name="/nav/navlink" value="">
            <div class="form-group" style="margin-right:8px">
                <select class="form-control input-sm" name="cat">
                    <option value="0">全部分类</option>
                    <?php foreach ($cats as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>"<?php echo $catFlt === (int)$c['id'] ? ' selected' : ''; ?>><?php echo h($c['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-right:8px">
                <input type="text" class="form-control input-sm" name="kw" placeholder="按名称 / 网址搜索"
                       value="<?php echo h($kw); ?>" style="width:240px">
            </div>
            <button type="submit" class="btn btn-primary btn-sm">筛选</button>
            <a class="btn btn-default btn-sm" href="index.php?/nav/navlink">重置</a>
        </form>

        <!-- 新增 / 编辑 -->
        <form method="post" class="form-inline" action="index.php?/nav/navlink"
              style="margin-bottom:12px;padding:12px;background:#fafbfd;border:1px solid #eef1f6;border-radius:6px">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="<?php echo $editId > 0 ? 'save' : 'add'; ?>">
            <?php if ($editId > 0): ?><input type="hidden" name="id" value="<?php echo (int)$editId; ?>"><?php endif; ?>
            <div class="form-group" style="margin:0 10px 6px 0">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">分类 *</label>
                <select class="form-control input-sm" name="cat_id" style="width:150px">
                    <?php foreach ($cats as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>"<?php echo ($editRow && (int)$editRow['cat_id'] === (int)$c['id']) ? ' selected' : ''; ?>><?php echo h($c['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin:0 10px 6px 0">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">名称 *</label>
                <input type="text" class="form-control input-sm" name="name" style="width:150px" maxlength="120"
                       value="<?php echo h($editRow ? $editRow['name'] : ''); ?>">
            </div>
            <div class="form-group" style="margin:0 10px 6px 0">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">网址 *</label>
                <input type="text" class="form-control input-sm" name="url" style="width:280px"
                       placeholder="https://example.com/" value="<?php echo h($editRow ? $editRow['url'] : ''); ?>">
            </div>
            <div class="form-group" style="margin:0 10px 6px 0">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">图标地址</label>
                <input type="text" class="form-control input-sm" name="icon" style="width:230px"
                       placeholder="可留空，自动用首字图标" value="<?php echo h($editRow ? $editRow['icon'] : ''); ?>">
            </div>
            <div class="form-group" style="margin:0 10px 6px 0">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">描述</label>
                <input type="text" class="form-control input-sm" name="descr" style="width:180px"
                       placeholder="鼠标悬停提示" value="<?php echo h($editRow ? $editRow['descr'] : ''); ?>">
            </div>
            <div class="form-group" style="margin:0 10px 6px 0">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">排序</label>
                <input type="text" class="form-control input-sm" name="sort" style="width:80px"
                       value="<?php echo (int)($editRow ? $editRow['sort'] : 100); ?>">
            </div>
            <div class="form-group" style="margin:0 10px 6px 0">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">显示</label>
                <select class="form-control input-sm" name="visible" style="width:90px">
                    <option value="1"<?php echo (!$editRow || (int)$editRow['visible'] === 1) ? ' selected' : ''; ?>>显示</option>
                    <option value="0"<?php echo ($editRow && (int)$editRow['visible'] === 0) ? ' selected' : ''; ?>>隐藏</option>
                </select>
            </div>
            <button type="submit" class="btn btn-<?php echo $editId > 0 ? 'primary' : 'success'; ?> btn-sm">
                <?php echo $editId > 0 ? '保存修改' : '新增网址'; ?>
            </button>
            <?php if ($editId > 0): ?>
            <a class="btn btn-default btn-sm" href="index.php?/nav/navlink">取消编辑</a>
            <?php endif; ?>
        </form>

        <!-- 批量导入 -->
        <form method="post" action="index.php?/nav/navlink"
              style="margin-bottom:14px;padding:12px;background:#fafbfd;border:1px dashed #cfe0ff;border-radius:6px">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="import">
            <div class="form-inline" style="margin-bottom:8px">
                <label style="font-size:12px;color:#888;margin-right:8px">批量导入到</label>
                <select class="form-control input-sm" name="cat_id" style="width:160px;margin-right:8px">
                    <?php foreach ($cats as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>"><?php echo h($c['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-info btn-sm"
                        onclick="return confirm('确定导入这些网址吗？同分类下网址重复会自动跳过。');">开始导入</button>
            </div>
            <textarea class="form-control" name="bulk" rows="5"
                      placeholder="每行一条：名称|网址|图标(可空)|描述(可空)&#10;例如：百度|https://www.baidu.com/&#10;也可以用 Tab 分隔（直接从 Excel 粘贴两列）"></textarea>
        </form>

        <!-- 列表 -->
        <table class="table table-bordered table-hover" style="background:#fff">
            <tr>
                <th style="width:60px">编号</th>
                <th style="width:120px">分类</th>
                <th style="width:150px">名称</th>
                <th>网址</th>
                <th style="width:70px">排序</th>
                <th style="width:70px">显示</th>
                <th style="width:130px">操作</th>
            </tr>
            <?php if (empty($rows)): ?>
            <tr><td colspan="7" style="text-align:center;color:#999;padding:24px">暂无数据</td></tr>
            <?php else: ?>
            <?php foreach ($rows as $row): ?>
            <tr<?php echo ((int)$row['id'] === $editId) ? ' style="background:#f2f6ff"' : ''; ?>>
                <td><?php echo (int)$row['id']; ?></td>
                <td><?php echo isset($catName[(int)$row['cat_id']]) ? h($catName[(int)$row['cat_id']]) : '<span style="color:#c00">已删除</span>'; ?></td>
                <td>
                    <?php if (trim((string)$row['icon']) !== ''): ?>
                    <img src="<?php echo h($nav->icon($row['icon'])); ?>" alt="" style="width:16px;height:16px;vertical-align:-3px;margin-right:5px">
                    <?php endif; ?>
                    <?php echo h($row['name']); ?>
                </td>
                <td style="word-break:break-all;max-width:420px;font-size:12px">
                    <a href="<?php echo h($row['url']); ?>" target="_blank" rel="noopener"><?php echo h($row['url']); ?></a>
                </td>
                <td><?php echo (int)$row['sort']; ?></td>
                <td><?php echo ((int)$row['visible'] === 1) ? '显示' : '<span style="color:#c00">隐藏</span>'; ?></td>
                <td>
                    <a class="btn btn-default btn-xs" href="index.php?/nav/navlink&edit=<?php echo (int)$row['id']; ?>">编辑</a>
                    <form method="post" action="index.php?/nav/navlink" style="display:inline"
                          onsubmit="return confirm('确定删除这条网址吗？');">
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

        <?php if ($pages > 1): ?>
        <?php
        $qs = 'index.php?/nav/navlink&cat=' . (int)$catFlt . '&kw=' . urlencode($kw) . '&page=';
        $start = max(1, $page - 3);
        $end   = min($pages, $page + 3);
        ?>
        <ul class="pagination pagination-sm">
            <?php if ($page > 1): ?><li><a href="<?php echo h($qs . ($page - 1)); ?>">上一页</a></li><?php endif; ?>
            <?php for ($i = $start; $i <= $end; $i++): ?>
            <li<?php echo $i === $page ? ' class="active"' : ''; ?>><a href="<?php echo h($qs . $i); ?>"><?php echo $i; ?></a></li>
            <?php endfor; ?>
            <?php if ($page < $pages): ?><li><a href="<?php echo h($qs . ($page + 1)); ?>">下一页</a></li><?php endif; ?>
            <li><span style="color:#888">第 <?php echo (int)$page; ?> / <?php echo (int)$pages; ?> 页</span></li>
        </ul>
        <?php endif; ?>

        <div class="alert alert-info" style="margin-top:12px">
            图标可填 <code>https://…</code>、<code>/xxx.png</code> 或模板内相对路径
            （如 <code>static/navimg/baidu.png</code>，自动补成模板目录）；留空时前台用网站名首字做方块图标。
        </div>
    </div>
</div>
</div>
