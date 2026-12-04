<?php
/* ----------------------------------------------------
 * 音乐站 · 歌单管理
 * ---------------------------------------------------- */
require __DIR__ . '/_musiccommon2.inc.php';

$notice     = '';
$noticeType = 'success';
$tablesOk   = $music->tableExists('zd_music_playlist') && $music->tableExists('zd_music_playlist_track');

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
            $tag    = music_txt(isset($_POST['tag']) ? $_POST['tag'] : '', 30);
            $intro  = music_txt(isset($_POST['intro']) ? $_POST['intro'] : '', 2000);
            $feat   = (isset($_POST['featured']) && (string)$_POST['featured'] === '1') ? 1 : 0;
            $sort   = isset($_POST['sort']) ? (int)$_POST['sort'] : 100;
            $plays  = isset($_POST['play_count']) ? (int)$_POST['play_count'] : 0;
            $cover  = music_media_path(isset($_POST['cover']) ? $_POST['cover'] : '');
            $up = music_upload('cover_file', 'cover');
            if ($up !== '') { $cover = $up; }

            $trackIds = array();
            if (isset($_POST['tracks']) && is_array($_POST['tracks'])) {
                foreach ($_POST['tracks'] as $v) {
                    $v = (int)$v;
                    if ($v > 0 && !in_array($v, $trackIds, true)) { $trackIds[] = $v; }
                }
            }

            if ($title === '') {
                $notice     = '歌单标题不能为空。';
                $noticeType = 'danger';
            } else {
                if ($act === 'add') {
                    $sql = "INSERT INTO `zd_music_playlist` (`title`,`cover`,`intro`,`tag`,`featured`,`play_count`,`sort`) VALUES ("
                        . $dou->quote($title) . "," . $dou->quote($cover) . "," . $dou->quote($intro) . ","
                        . $dou->quote($tag) . "," . (int)$feat . "," . (int)$plays . "," . (int)$sort . ")";
                    $ok = (bool)$dou->query($sql);
                    if ($ok) { $id = (int)$dou->insert_id(); }
                } else {
                    $sql = "UPDATE `zd_music_playlist` SET `title`=" . $dou->quote($title)
                        . ", `cover`=" . $dou->quote($cover)
                        . ", `intro`=" . $dou->quote($intro)
                        . ", `tag`=" . $dou->quote($tag)
                        . ", `featured`=" . (int)$feat
                        . ", `play_count`=" . (int)$plays
                        . ", `sort`=" . (int)$sort
                        . " WHERE `id`=" . (int)$id;
                    $ok = (bool)$dou->query($sql);
                }

                if ($ok && $id > 0) {
                    $dou->query("DELETE FROM `zd_music_playlist_track` WHERE `playlist_id` = " . (int)$id);
                    $i = 0;
                    foreach ($trackIds as $tid) {
                        $dou->query("INSERT INTO `zd_music_playlist_track` (`playlist_id`,`track_id`,`sort`) VALUES ("
                            . (int)$id . "," . (int)$tid . "," . (int)(++$i) . ")");
                    }
                }
                $dou->OpLog($act === 'add' ? '新增音乐歌单' : '修改音乐歌单', $title, $ok ? '成功' : '失败');
                $notice     = $ok ? ('歌单已保存，共 ' . count($trackIds) . ' 首歌曲。') : '保存失败，请检查数据库权限。';
                $noticeType = $ok ? 'success' : 'danger';
                if ($ok) { $editId = 0; }
            }
        } elseif ($act === 'del') {
            $id  = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $row = music_one($dou, "SELECT `title`,`cover` FROM `zd_music_playlist` WHERE `id` = " . (int)$id . " LIMIT 1");
            if ($id > 0 && $row) {
                $dou->query("DELETE FROM `zd_music_playlist` WHERE `id` = " . (int)$id);
                $dou->query("DELETE FROM `zd_music_playlist_track` WHERE `playlist_id` = " . (int)$id);
                music_del_file($row['cover']);
                $dou->OpLog('删除音乐歌单', (string)$row['title'], '成功');
                $notice = '已删除「' . (string)$row['title'] . '」。';
            } else {
                $notice     = '记录不存在。';
                $noticeType = 'danger';
            }
        } elseif ($act === 'batch_del') {
            $ids = music_post_ids();
            if (!$ids) {
                $notice     = '请先勾选要删除的歌单。';
                $noticeType = 'danger';
            } else {
                $done = 0;
                $names = array();
                foreach ($ids as $id) {
                    $row = music_one($dou, "SELECT `title`,`cover` FROM `zd_music_playlist` WHERE `id` = " . (int)$id . " LIMIT 1");
                    if (!$row) {
                        continue;
                    }
                    $dou->query("DELETE FROM `zd_music_playlist` WHERE `id` = " . (int)$id);
                    $dou->query("DELETE FROM `zd_music_playlist_track` WHERE `playlist_id` = " . (int)$id);
                    music_del_file($row['cover']);
                    $done++;
                    if (count($names) < 5) { $names[] = (string)$row['title']; }
                }
                if ($done > 0) {
                    $dou->OpLog('批量删除音乐歌单', implode('、', $names) . ($done > 5 ? ' 等' : ''), '成功');
                    $notice = '已删除 ' . $done . ' 个歌单'
                        . ($done < count($ids) ? '（' . (count($ids) - $done) . ' 条不存在）' : '') . '；歌曲本身保留。';
                    $noticeType = 'success';
                } else {
                    $notice     = '没有找到可删除的歌单，请刷新后重试。';
                    $noticeType = 'danger';
                }
            }
        }
    }
}

$rows = $tablesOk ? music_rows($dou, "SELECT * FROM `zd_music_playlist` ORDER BY `sort` ASC, `id` DESC LIMIT 500") : array();
$cnt  = array();
if ($tablesOk) {
    foreach (music_rows($dou, "SELECT `playlist_id`, COUNT(*) AS n FROM `zd_music_playlist_track` GROUP BY `playlist_id`") as $r) {
        $cnt[(int)$r['playlist_id']] = (int)$r['n'];
    }
}

$editId  = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editRow = ($editId > 0 && $tablesOk)
    ? music_one($dou, "SELECT * FROM `zd_music_playlist` WHERE `id` = " . (int)$editId . " LIMIT 1") : null;

$selected = array();
if ($editRow && $tablesOk) {
    foreach (music_rows($dou, "SELECT `track_id` FROM `zd_music_playlist_track` WHERE `playlist_id` = " . (int)$editId . " ORDER BY `sort` ASC") as $r) {
        $selected[] = (int)$r['track_id'];
    }
}

$allTracks = $music->tableExists('zd_music_track')
    ? music_rows($dou, "SELECT t.`id`, t.`title`, r.`name` AS artist
        FROM `zd_music_track` t LEFT JOIN `zd_music_artist` r ON r.`id` = t.`artist_id`
        ORDER BY t.`id` DESC LIMIT 500") : array();

$data = array(
    "TabName" => array("TabName" => "歌单管理"),
    array("Name" => "歌单列表", "tab" => 'tab-music-playlist', "active" => 'active'),
);
$dou->FormCreate($data);
?>
<?php if ($notice !== ''): ?>
<div class="alert alert-<?php echo h($noticeType); ?>"><?php echo h($notice); ?></div>
<?php endif; ?>
<?php if (!$tablesOk): ?>
<div class="alert alert-warning">数据表 <code>zd_music_playlist</code> 不存在，请在「系统 → 模板管理」重新安装 qqmusic 模板。</div>
<?php endif; ?>

<div class="tab-content" id="musicPlaylistTab">
    <br />
    <div class="tab-panel fade in active" id="tab-music-playlist">

        <div class="page-header" style="margin-bottom:10px">
            <button type="button" class="btn btn-success btn-sm pull-right" data-toggle="modal" data-target="#qm-add-playlist-modal">＋ 新增歌单</button>
            <h4 style="margin:0 0 8px">歌单
                <small style="color:#888">共 <?php echo count($rows); ?> 个</small>
            </h4>
        </div>

        <?php if ($editId > 0): ?>
        <form method="post" action="index.php?/music/musicplaylist" enctype="multipart/form-data"
              style="margin-bottom:16px;padding:12px;background:#fafbfd;border:1px solid #eef1f6;border-radius:6px">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="<?php echo $editId > 0 ? 'save' : 'add'; ?>">
            <?php if ($editId > 0): ?><input type="hidden" name="id" value="<?php echo (int)$editId; ?>"><?php endif; ?>
            <div class="form-inline">
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">歌单标题 *</label>
                    <input type="text" class="form-control input-sm" name="title" style="width:240px" maxlength="120"
                           value="<?php echo h($editRow ? $editRow['title'] : ''); ?>">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">标签</label>
                    <input type="text" class="form-control input-sm" name="tag" style="width:110px" maxlength="30"
                           placeholder="流行 / 轻音乐" value="<?php echo h($editRow ? $editRow['tag'] : ''); ?>">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">封面图</label>
                    <input type="file" name="cover_file" accept="image/*" class="form-control input-sm" style="width:180px">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">封面地址</label>
                    <input type="text" class="form-control input-sm" name="cover" style="width:220px"
                           placeholder="https://… 或 static/media/cover/x.png"
                           value="<?php echo h($editRow ? $editRow['cover'] : ''); ?>">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">推荐</label>
                    <select class="form-control input-sm" name="featured" style="width:90px">
                        <option value="0"<?php echo (!$editRow || (int)$editRow['featured'] === 0) ? ' selected' : ''; ?>>普通</option>
                        <option value="1"<?php echo ($editRow && (int)$editRow['featured'] === 1) ? ' selected' : ''; ?>>首页推荐</option>
                    </select>
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">排序</label>
                    <input type="text" class="form-control input-sm" name="sort" style="width:70px"
                           value="<?php echo (int)($editRow ? $editRow['sort'] : 100); ?>">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">播放次数</label>
                    <input type="text" class="form-control input-sm" name="play_count" style="width:80px"
                           value="<?php echo (int)($editRow ? $editRow['play_count'] : 0); ?>">
                </div>
            </div>
            <div class="form-group" style="margin:6px 0 8px">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">简介</label>
                <textarea class="form-control" name="intro" rows="2" style="max-width:820px"><?php echo h($editRow ? $editRow['intro'] : ''); ?></textarea>
            </div>

            <div class="form-group" style="margin:6px 0 10px">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:6px">
                    选择歌曲（勾选后按歌曲编号顺序加入歌单，最多显示 500 首）
                </label>
                <div style="max-height:260px;overflow:auto;border:1px solid #e6ebf2;border-radius:6px;background:#fff;padding:8px 12px">
                    <?php if (empty($allTracks)): ?>
                        <p style="color:#999;margin:6px 0">还没有歌曲，请先到「歌曲管理」添加。</p>
                    <?php else: ?>
                        <?php foreach ($allTracks as $t): ?>
                        <label style="display:block;font-size:13px;padding:3px 0;font-weight:400">
                            <input type="checkbox" name="tracks[]" value="<?php echo (int)$t['id']; ?>"
                                <?php echo in_array((int)$t['id'], $selected, true) ? ' checked' : ''; ?>>
                            <span style="color:#999;display:inline-block;width:56px">#<?php echo (int)$t['id']; ?></span>
                            <?php echo h($t['title']); ?>
                            <span style="color:#999"> — <?php echo h($t['artist']); ?></span>
                        </label>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <button type="submit" class="btn btn-<?php echo $editId > 0 ? 'primary' : 'success'; ?> btn-sm">
                <?php echo $editId > 0 ? '保存修改' : '新增歌单'; ?>
            </button>
            <?php if ($editId > 0): ?>
            <a class="btn btn-default btn-sm" href="index.php?/music/musicplaylist">取消编辑</a>
            <?php endif; ?>
        </form>
        <?php endif; ?>

        <div class="modal fade" id="qm-add-playlist-modal" tabindex="-1" role="dialog" aria-labelledby="qm-add-playlist-title">
            <div class="modal-dialog" role="document" style="width:760px;max-width:96%">
                <div class="modal-content">
                    <form method="post" action="index.php?/music/musicplaylist" enctype="multipart/form-data">
                        <?php echo sm_csrf_field(); ?>
                        <input type="hidden" name="act" value="add">
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title" id="qm-add-playlist-title">新增歌单</h4>
                        </div>
                        <div class="modal-body">
                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>歌单标题 *</label>
                                        <input type="text" class="form-control" name="title" maxlength="120" placeholder="如 深夜循环">
                                    </div>
                                </div>
                                <div class="col-sm-3">
                                    <div class="form-group">
                                        <label>标签</label>
                                        <input type="text" class="form-control" name="tag" maxlength="30" placeholder="流行 / 轻音乐">
                                    </div>
                                </div>
                                <div class="col-sm-3">
                                    <div class="form-group">
                                        <label>推荐</label>
                                        <select class="form-control" name="featured">
                                            <option value="0">普通</option>
                                            <option value="1">首页推荐</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>封面上传</label>
                                        <input type="file" name="cover_file" accept="image/*" class="form-control">
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>或封面地址</label>
                                        <input type="text" class="form-control" name="cover" placeholder="https://… 或 static/media/cover/x.png">
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-sm-3">
                                    <div class="form-group">
                                        <label>排序</label>
                                        <input type="text" class="form-control" name="sort" value="100">
                                    </div>
                                </div>
                                <div class="col-sm-3">
                                    <div class="form-group">
                                        <label>播放次数</label>
                                        <input type="text" class="form-control" name="play_count" value="0">
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>简介</label>
                                        <input type="text" class="form-control" name="intro">
                                    </div>
                                </div>
                            </div>
                            <div class="form-group" style="margin-bottom:0">
                                <label>选择歌曲 <span style="color:#aaa;font-weight:normal">（可多选，最多显示 500 首）</span></label>
                                <div style="max-height:260px;overflow:auto;border:1px solid #e6ebf2;border-radius:6px;background:#fff;padding:8px 12px">
                                    <?php if (empty($allTracks)): ?>
                                        <p style="color:#999;margin:6px 0">还没有歌曲，请先到「歌曲管理」添加。</p>
                                    <?php else: ?>
                                        <?php foreach ($allTracks as $t): ?>
                                        <label style="display:block;font-size:13px;padding:3px 0;font-weight:400">
                                            <input type="checkbox" name="tracks[]" value="<?php echo (int)$t['id']; ?>">
                                            <span style="color:#999;display:inline-block;width:56px">#<?php echo (int)$t['id']; ?></span>
                                            <?php echo h($t['title']); ?>
                                            <span style="color:#999"> — <?php echo h($t['artist']); ?></span>
                                        </label>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                            <button type="submit" class="btn btn-success">新增歌单</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <form id="qm-batch-playlist" method="post" action="index.php?/music/musicplaylist" onsubmit="return qmPlaylistBatchConfirm();" style="margin-bottom:8px">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="batch_del">
            <button type="submit" class="btn btn-danger btn-sm">批量删除</button>
            <span style="color:#999;font-size:12px;margin-left:8px">勾选表格左侧复选框后可批量删除歌单；歌曲本身不会删除</span>
        </form>

        <table class="table table-bordered table-hover" style="background:#fff">
            <tr>
                <th style="width:36px"><input type="checkbox" id="qm-check-all-playlist" title="全选"></th>
                <th style="width:60px">编号</th>
                <th style="width:64px">封面</th>
                <th>标题</th>
                <th style="width:100px">标签</th>
                <th style="width:80px">歌曲数</th>
                <th style="width:80px">推荐</th>
                <th style="width:80px">播放</th>
                <th style="width:70px">排序</th>
                <th style="width:130px">操作</th>
            </tr>
            <?php if (empty($rows)): ?>
            <tr><td colspan="10" style="text-align:center;color:#999;padding:24px">暂无歌单，点右上角「＋ 新增歌单」添加。</td></tr>
            <?php else: ?>
            <?php foreach ($rows as $row): ?>
            <tr<?php echo ((int)$row['id'] === $editId) ? ' style="background:#f2f6ff"' : ''; ?>>
                <td><input type="checkbox" name="ids[]" value="<?php echo (int)$row['id']; ?>" form="qm-batch-playlist"></td>
                <td><?php echo (int)$row['id']; ?></td>
                <td><img src="<?php echo h($music->media($row['cover'])); ?>" alt="" style="width:44px;height:44px;border-radius:4px;object-fit:cover"></td>
                <td><?php echo h($row['title']); ?></td>
                <td><?php echo h($row['tag']); ?></td>
                <td><?php echo isset($cnt[(int)$row['id']]) ? (int)$cnt[(int)$row['id']] : 0; ?></td>
                <td><?php echo ((int)$row['featured'] === 1) ? '<span style="color:#31c27c">推荐</span>' : '—'; ?></td>
                <td><?php echo (int)$row['play_count']; ?></td>
                <td><?php echo (int)$row['sort']; ?></td>
                <td>
                    <a class="btn btn-default btn-xs" href="index.php?/music/musicplaylist&edit=<?php echo (int)$row['id']; ?>">编辑</a>
                    <form method="post" action="index.php?/music/musicplaylist" style="display:inline"
                          onsubmit="return confirm('删除该歌单？歌曲本身不会被删除。');">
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
function qmPlaylistBatchConfirm() {
    var checked = document.querySelectorAll('input[name="ids[]"][form="qm-batch-playlist"]:checked');
    if (!checked.length) {
        alert('请先勾选要删除的歌单。');
        return false;
    }
    return confirm('确定删除选中的 ' + checked.length + ' 个歌单？歌曲本身不会被删除。');
}
(function () {
    var all = document.getElementById('qm-check-all-playlist');
    if (!all) { return; }
    all.addEventListener('change', function () {
        var list = document.querySelectorAll('input[name="ids[]"][form="qm-batch-playlist"]');
        for (var i = 0; i < list.length; i++) { list[i].checked = all.checked; }
    });
})();
(function () {
    var modal = document.getElementById('qm-add-playlist-modal');
    if (modal && modal.parentNode !== document.body) {
        document.body.appendChild(modal);
    }
})();
</script>
