<?php
/* ----------------------------------------------------
 * 音乐站 · 歌手管理
 * ---------------------------------------------------- */
require __DIR__ . '/_musiccommon2.inc.php';

$notice     = '';
$noticeType = 'success';
$tablesOk   = $music->tableExists('zd_music_artist');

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
            $id   = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $name = music_txt(isset($_POST['name']) ? $_POST['name'] : '', 60);
            $bio  = music_txt(isset($_POST['bio']) ? $_POST['bio'] : '', 1000);
            $hot  = (isset($_POST['hot']) && (string)$_POST['hot'] === '1') ? 1 : 0;
            $sort = isset($_POST['sort']) ? (int)$_POST['sort'] : 100;
            $avatar = music_media_path(isset($_POST['avatar']) ? $_POST['avatar'] : '');
            $up = music_upload('avatar_file', 'cover');
            if ($up !== '') {
                $avatar = $up;
            }
            if ($name === '') {
                $notice     = '歌手名不能为空。';
                $noticeType = 'danger';
            } else {
                if ($act === 'add') {
                    $sql = "INSERT INTO `zd_music_artist` (`name`,`avatar`,`bio`,`hot`,`sort`) VALUES ("
                        . $dou->quote($name) . "," . $dou->quote($avatar) . "," . $dou->quote($bio) . ","
                        . (int)$hot . "," . (int)$sort . ")";
                } else {
                    $sql = "UPDATE `zd_music_artist` SET `name`=" . $dou->quote($name)
                        . ", `avatar`=" . $dou->quote($avatar)
                        . ", `bio`=" . $dou->quote($bio)
                        . ", `hot`=" . (int)$hot
                        . ", `sort`=" . (int)$sort
                        . " WHERE `id`=" . (int)$id;
                }
                $ok = (bool)$dou->query($sql);
                $dou->OpLog($act === 'add' ? '新增音乐歌手' : '修改音乐歌手', $name, $ok ? '成功' : '失败');
                $notice     = $ok ? '歌手已保存。' : '保存失败，请检查数据库权限。';
                $noticeType = $ok ? 'success' : 'danger';
                if ($ok) { $editId = 0; }
            }
        } elseif ($act === 'del') {
            $id  = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $row = music_one($dou, "SELECT `name`,`avatar` FROM `zd_music_artist` WHERE `id` = " . (int)$id . " LIMIT 1");
            if ($id > 0 && $row) {
                $dou->query("DELETE FROM `zd_music_artist` WHERE `id` = " . (int)$id);
                music_del_file($row['avatar']);
                $dou->OpLog('删除音乐歌手', (string)$row['name'], '成功');
                $notice = '已删除「' . (string)$row['name'] . '」。';
            } else {
                $notice     = '记录不存在。';
                $noticeType = 'danger';
            }
        } elseif ($act === 'batch_del') {
            $ids = music_post_ids();
            if (!$ids) {
                $notice     = '请先勾选要删除的歌手。';
                $noticeType = 'danger';
            } else {
                $done = 0;
                $names = array();
                foreach ($ids as $id) {
                    $row = music_one($dou, "SELECT `name`,`avatar` FROM `zd_music_artist` WHERE `id` = " . (int)$id . " LIMIT 1");
                    if (!$row) {
                        continue;
                    }
                    $dou->query("DELETE FROM `zd_music_artist` WHERE `id` = " . (int)$id);
                    music_del_file($row['avatar']);
                    $done++;
                    if (count($names) < 5) { $names[] = (string)$row['name']; }
                }
                if ($done > 0) {
                    $dou->OpLog('批量删除音乐歌手', implode('、', $names) . ($done > 5 ? ' 等' : ''), '成功');
                    $notice = '已删除 ' . $done . ' 位歌手'
                        . ($done < count($ids) ? '（' . (count($ids) - $done) . ' 条不存在）' : '') . '；其歌曲保留，但会失去歌手关联。';
                    $noticeType = 'success';
                } else {
                    $notice     = '没有找到可删除的歌手，请刷新后重试。';
                    $noticeType = 'danger';
                }
            }
        }
    }
}

$kw   = isset($_GET['kw']) ? music_txt($_GET['kw'], 60) : '';
$like = "'%" . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $kw) . "%'";
$rows = $tablesOk ? music_rows($dou, "SELECT * FROM `zd_music_artist`"
    . ($kw !== '' ? " WHERE `name` LIKE " . $like : "")
    . " ORDER BY `sort` ASC, `id` ASC LIMIT 500") : array();

$editId  = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editRow = ($editId > 0 && $tablesOk)
    ? music_one($dou, "SELECT * FROM `zd_music_artist` WHERE `id` = " . (int)$editId . " LIMIT 1") : null;

$trackCnt = array();
if ($tablesOk && $music->tableExists('zd_music_track')) {
    foreach (music_rows($dou, "SELECT `artist_id`, COUNT(*) AS n FROM `zd_music_track` GROUP BY `artist_id`") as $r) {
        $trackCnt[(int)$r['artist_id']] = (int)$r['n'];
    }
}

$data = array(
    "TabName" => array("TabName" => "歌手管理"),
    array("Name" => "歌手列表", "tab" => 'tab-music-artist', "active" => 'active'),
);
$dou->FormCreate($data);
?>
<?php if ($notice !== ''): ?>
<div class="alert alert-<?php echo h($noticeType); ?>"><?php echo h($notice); ?></div>
<?php endif; ?>
<?php if (!$tablesOk): ?>
<div class="alert alert-warning">数据表 <code>zd_music_artist</code> 不存在，请在「系统 → 模板管理」重新安装 qqmusic 模板。</div>
<?php endif; ?>

<div class="tab-content" id="musicArtistTab">
    <br />
    <div class="tab-panel fade in active" id="tab-music-artist">

        <div class="page-header" style="margin-bottom:10px">
            <button type="button" class="btn btn-success btn-sm pull-right" data-toggle="modal" data-target="#qm-add-artist-modal">＋ 新增歌手</button>
            <h4 style="margin:0 0 8px">歌手
                <small style="color:#888">共 <?php echo count($rows); ?> 位</small>
            </h4>
        </div>

        <form method="get" action="index.php" class="form-inline" style="margin-bottom:12px">
            <input type="hidden" name="/music/musicartist" value="">
            <div class="form-group" style="margin-right:8px">
                <input type="text" class="form-control input-sm" name="kw" placeholder="按歌手名搜索"
                       value="<?php echo h($kw); ?>" style="width:220px">
            </div>
            <button type="submit" class="btn btn-primary btn-sm">筛选</button>
            <a class="btn btn-default btn-sm" href="index.php?/music/musicartist">重置</a>
        </form>

        <?php if ($editId > 0): ?>
        <form method="post" action="index.php?/music/musicartist" enctype="multipart/form-data"
              style="margin-bottom:14px;padding:12px;background:#fafbfd;border:1px solid #eef1f6;border-radius:6px">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="<?php echo $editId > 0 ? 'save' : 'add'; ?>">
            <?php if ($editId > 0): ?><input type="hidden" name="id" value="<?php echo (int)$editId; ?>"><?php endif; ?>
            <div class="form-inline">
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">歌手名 *</label>
                    <input type="text" class="form-control input-sm" name="name" style="width:180px" maxlength="60"
                           value="<?php echo h($editRow ? $editRow['name'] : ''); ?>">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">头像上传</label>
                    <input type="file" name="avatar_file" accept="image/*" class="form-control input-sm" style="width:190px">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">头像地址（可留空）</label>
                    <input type="text" class="form-control input-sm" name="avatar" style="width:230px"
                           placeholder="https://… 或 static/media/cover/x.png"
                           value="<?php echo h($editRow ? $editRow['avatar'] : ''); ?>">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">排序</label>
                    <input type="text" class="form-control input-sm" name="sort" style="width:70px"
                           value="<?php echo (int)($editRow ? $editRow['sort'] : 100); ?>">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">热门</label>
                    <select class="form-control input-sm" name="hot" style="width:80px">
                        <option value="0"<?php echo (!$editRow || (int)$editRow['hot'] === 0) ? ' selected' : ''; ?>>普通</option>
                        <option value="1"<?php echo ($editRow && (int)$editRow['hot'] === 1) ? ' selected' : ''; ?>>热门</option>
                    </select>
                </div>
            </div>
            <div class="form-group" style="margin:6px 0 8px">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">简介</label>
                <textarea class="form-control" name="bio" rows="2" style="max-width:760px"><?php echo h($editRow ? $editRow['bio'] : ''); ?></textarea>
            </div>
            <button type="submit" class="btn btn-<?php echo $editId > 0 ? 'primary' : 'success'; ?> btn-sm">
                <?php echo $editId > 0 ? '保存修改' : '新增歌手'; ?>
            </button>
            <?php if ($editId > 0): ?>
            <a class="btn btn-default btn-sm" href="index.php?/music/musicartist">取消编辑</a>
            <?php endif; ?>
        </form>
        <?php endif; ?>

        <div class="modal fade" id="qm-add-artist-modal" tabindex="-1" role="dialog" aria-labelledby="qm-add-artist-title">
            <div class="modal-dialog" role="document" style="width:680px;max-width:96%">
                <div class="modal-content">
                    <form method="post" action="index.php?/music/musicartist" enctype="multipart/form-data">
                        <?php echo sm_csrf_field(); ?>
                        <input type="hidden" name="act" value="add">
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title" id="qm-add-artist-title">新增歌手</h4>
                        </div>
                        <div class="modal-body">
                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>歌手名 *</label>
                                        <input type="text" class="form-control" name="name" maxlength="60" placeholder="如 林一叶">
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
                                        <label>热门</label>
                                        <select class="form-control" name="hot">
                                            <option value="0">普通</option>
                                            <option value="1">热门</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>头像上传</label>
                                        <input type="file" name="avatar_file" accept="image/*" class="form-control">
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>或头像地址</label>
                                        <input type="text" class="form-control" name="avatar" placeholder="https://… 或 static/media/cover/x.png">
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label>简介</label>
                                <textarea class="form-control" name="bio" rows="3"></textarea>
                            </div>
                            <div class="alert alert-info" style="margin-bottom:0;font-size:12px">
                                头像建议正方形；不传时前台用歌手名首字圆形占位。保存后可点列表里的「编辑」继续修改。
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                            <button type="submit" class="btn btn-success">新增歌手</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <form id="qm-batch-artist" method="post" action="index.php?/music/musicartist" onsubmit="return qmArtistBatchConfirm();" style="margin-bottom:8px">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="batch_del">
            <button type="submit" class="btn btn-danger btn-sm">批量删除</button>
            <span style="color:#999;font-size:12px;margin-left:8px">勾选表格左侧复选框后可批量删除歌手；歌曲不会删除，但会失去歌手关联</span>
        </form>

        <table class="table table-bordered table-hover" style="background:#fff">
            <tr>
                <th style="width:36px"><input type="checkbox" id="qm-check-all-artist" title="全选"></th>
                <th style="width:60px">编号</th>
                <th style="width:70px">头像</th>
                <th style="width:180px">歌手名</th>
                <th>简介</th>
                <th style="width:80px">歌曲数</th>
                <th style="width:70px">热门</th>
                <th style="width:70px">排序</th>
                <th style="width:130px">操作</th>
            </tr>
            <?php if (empty($rows)): ?>
            <tr><td colspan="9" style="text-align:center;color:#999;padding:24px">暂无歌手，点右上角「＋ 新增歌手」添加。</td></tr>
            <?php else: ?>
            <?php foreach ($rows as $row): ?>
            <tr<?php echo ((int)$row['id'] === $editId) ? ' style="background:#f2f6ff"' : ''; ?>>
                <td><input type="checkbox" name="ids[]" value="<?php echo (int)$row['id']; ?>" form="qm-batch-artist"></td>
                <td><?php echo (int)$row['id']; ?></td>
                <td>
                    <?php if (trim((string)$row['avatar']) !== ''): ?>
                        <img src="<?php echo h($music->media($row['avatar'])); ?>" alt="" style="width:40px;height:40px;border-radius:50%;object-fit:cover">
                    <?php else: ?>
                        <span style="display:inline-block;width:40px;height:40px;border-radius:50%;background:#eef3f8;color:#9fb0c2;text-align:center;line-height:40px"><?php echo h(mb_substr($row['name'], 0, 1, 'UTF-8')); ?></span>
                    <?php endif; ?>
                </td>
                <td><?php echo h($row['name']); ?></td>
                <td style="font-size:12px;color:#666"><?php echo h(mb_substr((string)$row['bio'], 0, 60, 'UTF-8')); ?></td>
                <td><?php echo isset($trackCnt[(int)$row['id']]) ? (int)$trackCnt[(int)$row['id']] : 0; ?></td>
                <td><?php echo ((int)$row['hot'] === 1) ? '<span style="color:#31c27c">热门</span>' : '普通'; ?></td>
                <td><?php echo (int)$row['sort']; ?></td>
                <td>
                    <a class="btn btn-default btn-xs" href="index.php?/music/musicartist&edit=<?php echo (int)$row['id']; ?>">编辑</a>
                    <form method="post" action="index.php?/music/musicartist" style="display:inline"
                          onsubmit="return confirm('删除该歌手？其歌曲不会被删除，但会失去歌手关联。');">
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
            头像建议正方形，上传后保存到 <code>static/media/cover/</code>；不传头像时前台用歌手名首字圆形占位。
        </div>
    </div>
</div>
</div>
<script>
function qmArtistBatchConfirm() {
    var checked = document.querySelectorAll('input[name="ids[]"][form="qm-batch-artist"]:checked');
    if (!checked.length) {
        alert('请先勾选要删除的歌手。');
        return false;
    }
    return confirm('确定删除选中的 ' + checked.length + ' 位歌手？歌曲不会删除，但会失去歌手关联。');
}
(function () {
    var all = document.getElementById('qm-check-all-artist');
    if (!all) { return; }
    all.addEventListener('change', function () {
        var list = document.querySelectorAll('input[name="ids[]"][form="qm-batch-artist"]');
        for (var i = 0; i < list.length; i++) { list[i].checked = all.checked; }
    });
})();
(function () {
    var modal = document.getElementById('qm-add-artist-modal');
    if (modal && modal.parentNode !== document.body) {
        document.body.appendChild(modal);
    }
})();
</script>
