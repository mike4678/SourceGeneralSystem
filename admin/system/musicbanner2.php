<?php
/* ----------------------------------------------------
 * 音乐站 · 首页轮播管理
 * ---------------------------------------------------- */
require __DIR__ . '/_musiccommon2.inc.php';

$notice     = '';
$noticeType = 'success';
$tablesOk   = $music->tableExists('zd_music_banner');

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['act'])) {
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
            $title  = music_txt(isset($_POST['title']) ? $_POST['title'] : '', 120);
            $sub    = music_txt(isset($_POST['subtitle']) ? $_POST['subtitle'] : '', 160);
            $link   = music_txt(isset($_POST['link']) ? $_POST['link'] : '', 255);
            $sort   = isset($_POST['sort']) ? (int)$_POST['sort'] : 100;
            $en     = (isset($_POST['enabled']) && (string)$_POST['enabled'] === '0') ? 0 : 1;
            $image  = music_media_path(isset($_POST['image']) ? $_POST['image'] : '');
            $up = music_upload('image_file', 'cover');
            if ($up !== '') { $image = $up; }

            if ($title === '' || $image === '') {
                $notice     = '标题与图片不能为空（图片请上传或填写地址）。';
                $noticeType = 'danger';
            } else {
                if ($act === 'add') {
                    $sql = "INSERT INTO `zd_music_banner` (`title`,`subtitle`,`image`,`link`,`sort`,`enabled`) VALUES ("
                        . $dou->quote($title) . "," . $dou->quote($sub) . "," . $dou->quote($image) . ","
                        . $dou->quote($link) . "," . (int)$sort . "," . (int)$en . ")";
                } else {
                    $sql = "UPDATE `zd_music_banner` SET `title`=" . $dou->quote($title)
                        . ", `subtitle`=" . $dou->quote($sub)
                        . ", `image`=" . $dou->quote($image)
                        . ", `link`=" . $dou->quote($link)
                        . ", `sort`=" . (int)$sort
                        . ", `enabled`=" . (int)$en
                        . " WHERE `id`=" . (int)$id;
                }
                $ok = (bool)$dou->query($sql);
                $dou->OpLog($act === 'add' ? '新增音乐轮播' : '修改音乐轮播', $title, $ok ? '成功' : '失败');
                $notice     = $ok ? '轮播已保存。' : '保存失败，请检查数据库权限。';
                $noticeType = $ok ? 'success' : 'danger';
                if ($ok) { $editId = 0; }
            }
        } elseif ($act === 'del') {
            $id  = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $row = music_one($dou, "SELECT `title`,`image` FROM `zd_music_banner` WHERE `id` = " . (int)$id . " LIMIT 1");
            if ($id > 0 && $row) {
                $dou->query("DELETE FROM `zd_music_banner` WHERE `id` = " . (int)$id);
                music_del_file($row['image']);
                $dou->OpLog('删除音乐轮播', (string)$row['title'], '成功');
                $notice = '已删除「' . (string)$row['title'] . '」。';
            } else {
                $notice     = '记录不存在。';
                $noticeType = 'danger';
            }
        } elseif ($act === 'batch_del') {
            $ids = music_post_ids();
            if (!$ids) {
                $notice     = '请先勾选要删除的轮播。';
                $noticeType = 'danger';
            } else {
                $done = 0;
                $names = array();
                foreach ($ids as $id) {
                    $row = music_one($dou, "SELECT `title`,`image` FROM `zd_music_banner` WHERE `id` = " . (int)$id . " LIMIT 1");
                    if (!$row) {
                        continue;
                    }
                    $dou->query("DELETE FROM `zd_music_banner` WHERE `id` = " . (int)$id);
                    music_del_file($row['image']);
                    $done++;
                    if (count($names) < 5) { $names[] = (string)$row['title']; }
                }
                if ($done > 0) {
                    $dou->OpLog('批量删除音乐轮播', implode('、', $names) . ($done > 5 ? ' 等' : ''), '成功');
                    $notice = '已删除 ' . $done . ' 张轮播'
                        . ($done < count($ids) ? '（' . (count($ids) - $done) . ' 条不存在）' : '') . '。';
                    $noticeType = 'success';
                } else {
                    $notice     = '没有找到可删除的轮播，请刷新后重试。';
                    $noticeType = 'danger';
                }
            }
        }
    }
}

$rows = $tablesOk ? music_rows($dou, "SELECT * FROM `zd_music_banner` ORDER BY `sort` ASC, `id` ASC") : array();

$editId  = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editRow = ($editId > 0 && $tablesOk)
    ? music_one($dou, "SELECT * FROM `zd_music_banner` WHERE `id` = " . (int)$editId . " LIMIT 1") : null;

$data = array(
    "TabName" => array("TabName" => "轮播管理"),
    array("Name" => "轮播列表", "tab" => 'tab-music-banner', "active" => 'active'),
);
$dou->FormCreate($data);
?>
<?php if ($notice !== ''): ?>
<div class="alert alert-<?php echo h($noticeType); ?>"><?php echo h($notice); ?></div>
<?php endif; ?>
<?php if (!$tablesOk): ?>
<div class="alert alert-warning">数据表 <code>zd_music_banner</code> 不存在，请在「系统 → 模板管理」重新安装 qqmusic 模板。</div>
<?php endif; ?>

<div class="tab-content" id="musicBannerTab">
    <br />
    <div class="tab-panel fade in active" id="tab-music-banner">

        <div class="page-header" style="margin-bottom:10px">
            <button type="button" class="btn btn-success btn-sm pull-right" data-toggle="modal" data-target="#qm-add-banner-modal">＋ 新增轮播</button>
            <h4 style="margin:0 0 8px">首页轮播
                <small style="color:#888">共 <?php echo count($rows); ?> 张，建议尺寸 1680×680</small>
            </h4>
        </div>

        <?php if ($editId > 0): ?>
        <form method="post" action="index.php?/music/musicbanner" enctype="multipart/form-data"
              style="margin-bottom:14px;padding:12px;background:#fafbfd;border:1px solid #eef1f6;border-radius:6px">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="<?php echo $editId > 0 ? 'save' : 'add'; ?>">
            <?php if ($editId > 0): ?><input type="hidden" name="id" value="<?php echo (int)$editId; ?>"><?php endif; ?>
            <div class="form-inline">
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">标题 *</label>
                    <input type="text" class="form-control input-sm" name="title" style="width:220px" maxlength="120"
                           value="<?php echo h($editRow ? $editRow['title'] : ''); ?>">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">副标题</label>
                    <input type="text" class="form-control input-sm" name="subtitle" style="width:240px" maxlength="160"
                           value="<?php echo h($editRow ? $editRow['subtitle'] : ''); ?>">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">跳转链接</label>
                    <input type="text" class="form-control input-sm" name="link" style="width:220px"
                           placeholder="可留空；支持 https://… 或 / 开头路径"
                           value="<?php echo h($editRow ? $editRow['link'] : ''); ?>">
                </div>
            </div>
            <div class="form-inline">
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">图片上传 *</label>
                    <input type="file" name="image_file" accept="image/*" class="form-control input-sm" style="width:220px">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">或图片地址</label>
                    <input type="text" class="form-control input-sm" name="image" style="width:280px"
                           placeholder="https://… 或 static/media/cover/banner.jpg"
                           value="<?php echo h($editRow ? $editRow['image'] : ''); ?>">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">排序</label>
                    <input type="text" class="form-control input-sm" name="sort" style="width:70px"
                           value="<?php echo (int)($editRow ? $editRow['sort'] : 100); ?>">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">状态</label>
                    <select class="form-control input-sm" name="enabled" style="width:90px">
                        <option value="1"<?php echo (!$editRow || (int)$editRow['enabled'] === 1) ? ' selected' : ''; ?>>启用</option>
                        <option value="0"<?php echo ($editRow && (int)$editRow['enabled'] === 0) ? ' selected' : ''; ?>>停用</option>
                    </select>
                </div>
            </div>
            <button type="submit" class="btn btn-<?php echo $editId > 0 ? 'primary' : 'success'; ?> btn-sm">
                <?php echo $editId > 0 ? '保存修改' : '新增轮播'; ?>
            </button>
            <?php if ($editId > 0): ?>
            <a class="btn btn-default btn-sm" href="index.php?/music/musicbanner">取消编辑</a>
            <?php endif; ?>
        </form>
        <?php endif; ?>

        <div class="modal fade" id="qm-add-banner-modal" tabindex="-1" role="dialog" aria-labelledby="qm-add-banner-title">
            <div class="modal-dialog" role="document" style="width:720px;max-width:96%">
                <div class="modal-content">
                    <form method="post" action="index.php?/music/musicbanner" enctype="multipart/form-data">
                        <?php echo sm_csrf_field(); ?>
                        <input type="hidden" name="act" value="add">
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title" id="qm-add-banner-title">新增轮播</h4>
                        </div>
                        <div class="modal-body">
                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>标题 *</label>
                                        <input type="text" class="form-control" name="title" maxlength="120" placeholder="如 夏日信号">
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>副标题</label>
                                        <input type="text" class="form-control" name="subtitle" maxlength="160">
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>图片上传 *</label>
                                        <input type="file" name="image_file" accept="image/*" class="form-control">
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>或图片地址</label>
                                        <input type="text" class="form-control" name="image" placeholder="https://… 或 static/media/cover/banner.jpg">
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>跳转链接</label>
                                        <input type="text" class="form-control" name="link" placeholder="可留空；支持 https://… 或 / 开头路径">
                                    </div>
                                </div>
                                <div class="col-sm-3">
                                    <div class="form-group">
                                        <label>排序</label>
                                        <input type="text" class="form-control" name="sort" value="100">
                                    </div>
                                </div>
                                <div class="col-sm-3">
                                    <div class="form-group">
                                        <label>状态</label>
                                        <select class="form-control" name="enabled">
                                            <option value="1">启用</option>
                                            <option value="0">停用</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="alert alert-info" style="margin-bottom:0;font-size:12px">
                                建议尺寸 1680×680；图片和标题必填，保存后可点列表里的「编辑」继续修改。
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                            <button type="submit" class="btn btn-success">新增轮播</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <form id="qm-batch-banner" method="post" action="index.php?/music/musicbanner" onsubmit="return qmBannerBatchConfirm();" style="margin-bottom:8px">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="batch_del">
            <button type="submit" class="btn btn-danger btn-sm">批量删除</button>
            <span style="color:#999;font-size:12px;margin-left:8px">勾选表格左侧复选框后可批量删除轮播及其图片</span>
        </form>

        <table class="table table-bordered table-hover" style="background:#fff">
            <tr>
                <th style="width:36px"><input type="checkbox" id="qm-check-all-banner" title="全选"></th>
                <th style="width:60px">编号</th>
                <th style="width:160px">预览</th>
                <th style="width:240px">标题</th>
                <th>副标题</th>
                <th style="width:200px">链接</th>
                <th style="width:70px">排序</th>
                <th style="width:70px">状态</th>
                <th style="width:130px">操作</th>
            </tr>
            <?php if (empty($rows)): ?>
            <tr><td colspan="9" style="text-align:center;color:#999;padding:24px">暂无轮播，点右上角「＋ 新增轮播」添加。</td></tr>
            <?php else: ?>
            <?php foreach ($rows as $row): ?>
            <tr<?php echo ((int)$row['id'] === $editId) ? ' style="background:#f2f6ff"' : ''; ?>>
                <td><input type="checkbox" name="ids[]" value="<?php echo (int)$row['id']; ?>" form="qm-batch-banner"></td>
                <td><?php echo (int)$row['id']; ?></td>
                <td><img src="<?php echo h($music->media($row['image'])); ?>" alt="" style="width:150px;height:60px;object-fit:cover;border-radius:4px"></td>
                <td><?php echo h($row['title']); ?></td>
                <td style="font-size:12px;color:#666"><?php echo h($row['subtitle']); ?></td>
                <td style="font-size:12px;word-break:break-all"><?php echo h($row['link']); ?></td>
                <td><?php echo (int)$row['sort']; ?></td>
                <td><?php echo ((int)$row['enabled'] === 1) ? '<span style="color:#31c27c">启用</span>' : '<span style="color:#c00">停用</span>'; ?></td>
                <td>
                    <a class="btn btn-default btn-xs" href="index.php?/music/musicbanner&edit=<?php echo (int)$row['id']; ?>">编辑</a>
                    <form method="post" action="index.php?/music/musicbanner" style="display:inline"
                          onsubmit="return confirm('删除这张轮播？');">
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
    </div>
</div>
</div>
<script>
function qmBannerBatchConfirm() {
    var checked = document.querySelectorAll('input[name="ids[]"][form="qm-batch-banner"]:checked');
    if (!checked.length) {
        alert('请先勾选要删除的轮播。');
        return false;
    }
    return confirm('确定删除选中的 ' + checked.length + ' 张轮播？图片文件也会一并清理。');
}
(function () {
    var all = document.getElementById('qm-check-all-banner');
    if (!all) { return; }
    all.addEventListener('change', function () {
        var list = document.querySelectorAll('input[name="ids[]"][form="qm-batch-banner"]');
        for (var i = 0; i < list.length; i++) { list[i].checked = all.checked; }
    });
})();
(function () {
    var modal = document.getElementById('qm-add-banner-modal');
    if (modal && modal.parentNode !== document.body) {
        document.body.appendChild(modal);
    }
})();
</script>
