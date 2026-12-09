<?php
/* ----------------------------------------------------
 * 音乐站 · 专辑管理
 * ---------------------------------------------------- */
require __DIR__ . '/_musiccommon2.inc.php';

$notice     = '';
$noticeType = 'success';
$tablesOk   = $music->tableExists('zd_music_album');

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
            $name   = music_txt(isset($_POST['name']) ? $_POST['name'] : '', 120);
            /* 多歌手：artist_names 支持 "A,B" / "A / B" / "A、B" 等写法 */
            $arRaw  = isset($_POST['artist_names']) ? (string)$_POST['artist_names'] : '';
            if ($arRaw === '' && isset($_POST['artist_id'])) {
                $arRaw = (string)(int)$_POST['artist_id'];
            }
            $arNames = music_split_artists($arRaw);
            $arNames = array_values(array_filter($arNames, 'strlen'));
            $arId    = $arNames ? music_artist_id($dou, $arNames[0]) : 0;
            $date   = music_txt(isset($_POST['release_date']) ? $_POST['release_date'] : '', 20);
            $intro  = music_txt(isset($_POST['intro']) ? $_POST['intro'] : '', 2000);
            $cover  = music_media_path(isset($_POST['cover']) ? $_POST['cover'] : '');
            $up = music_upload('cover_file', 'cover');
            if ($up !== '') {
                $cover = $up;
            }
            if ($date !== '' && !preg_match('/^\d{4}(-\d{2}(-\d{2})?)?$/', $date)) {
                $date = '';
            }
            if ($name === '') {
                $notice     = '专辑名不能为空。';
                $noticeType = 'danger';
            } else {
                $saveId = 0;
                $dup    = null;
                $keepIds = array();
                if ($act === 'add') {
                    /* 同名专辑已存在则直接复用并补歌手，避免重复建专辑 */
                    $dup = music_one($dou, "SELECT `id`,`artist_id` FROM `zd_music_album` WHERE `name` = " . $dou->quote($name) . " ORDER BY `id` ASC LIMIT 1");
                    if ($dup) {
                        $saveId = (int)$dup['id'];
                        /* 已有歌手保留，只做追加合并（第一位仍是原主歌手） */
                        $existMap = music_album_artist_map($dou, array($saveId));
                        $keepIds  = isset($existMap[$saveId]) ? $existMap[$saveId] : array();
                        if (!$keepIds && (int)$dup['artist_id'] > 0) {
                            $keepIds = array((int)$dup['artist_id']);
                        }
                        if ($cover !== '') {
                            $dou->query("UPDATE `zd_music_album` SET `cover`=" . $dou->quote($cover)
                                . ($date !== '' ? ", `release_date`=" . $dou->quote($date) : '')
                                . ($intro !== '' ? ", `intro`=" . $dou->quote($intro) : '')
                                . " WHERE `id`=" . $saveId);
                        } elseif ($date !== '' || $intro !== '') {
                            $dou->query("UPDATE `zd_music_album` SET "
                                . ($date !== '' ? "`release_date`=" . $dou->quote($date) . ", " : '')
                                . "`intro`=" . $dou->quote($intro)
                                . " WHERE `id`=" . $saveId);
                        }
                        $ok = true;
                    } else {
                        $sql = "INSERT INTO `zd_music_album` (`name`,`artist_id`,`cover`,`release_date`,`intro`) VALUES ("
                            . $dou->quote($name) . "," . (int)$arId . "," . $dou->quote($cover) . ","
                            . $dou->quote($date) . "," . $dou->quote($intro) . ")";
                        $ok     = (bool)$dou->query($sql);
                        $saveId = (int)$dou->insert_id();
                    }
                } else {
                    $sql = "UPDATE `zd_music_album` SET `name`=" . $dou->quote($name)
                        . ", `artist_id`=" . (int)$arId
                        . ", `cover`=" . $dou->quote($cover)
                        . ", `release_date`=" . $dou->quote($date)
                        . ", `intro`=" . $dou->quote($intro)
                        . " WHERE `id`=" . (int)$id;
                    $ok     = (bool)$dou->query($sql);
                    $saveId = (int)$id;
                }
                if ($ok && $saveId > 0) {
                    $finalNames = $arNames;
                    if ($keepIds) {
                        $finalNames = array_merge($keepIds, $arNames);
                    }
                    music_set_album_artists($dou, $saveId, $finalNames);
                }
                $dou->OpLog($act === 'add' ? '新增音乐专辑' : '修改音乐专辑', $name, $ok ? '成功' : '失败');
                $notice     = $ok ? (($act === 'add' && !empty($dup)) ? '该专辑已存在，已复用并更新歌手信息。' : '专辑已保存。') : '保存失败，请检查数据库权限。';
                $noticeType = $ok ? 'success' : 'danger';
                if ($ok) { $editId = 0; }
            }
        } elseif ($act === 'del') {
            $id  = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $row = music_one($dou, "SELECT `name`,`cover` FROM `zd_music_album` WHERE `id` = " . (int)$id . " LIMIT 1");
            if ($id > 0 && $row) {
                $dou->query("DELETE FROM `zd_music_album` WHERE `id` = " . (int)$id);
                music_ensure_album_artist_table($dou);
                $dou->query("DELETE FROM `zd_music_album_artist` WHERE `album_id` = " . (int)$id);
                music_del_file($row['cover']);
                $dou->OpLog('删除音乐专辑', (string)$row['name'], '成功');
                $notice = '已删除「' . (string)$row['name'] . '」。';
            } else {
                $notice     = '记录不存在。';
                $noticeType = 'danger';
            }
        } elseif ($act === 'batch_del') {
            $ids = music_post_ids();
            if (!$ids) {
                $notice     = '请先勾选要删除的专辑。';
                $noticeType = 'danger';
            } else {
                music_ensure_album_artist_table($dou);
                $done = 0;
                $names = array();
                foreach ($ids as $id) {
                    $row = music_one($dou, "SELECT `name`,`cover` FROM `zd_music_album` WHERE `id` = " . (int)$id . " LIMIT 1");
                    if (!$row) {
                        continue;
                    }
                    $dou->query("DELETE FROM `zd_music_album` WHERE `id` = " . (int)$id);
                    $dou->query("DELETE FROM `zd_music_album_artist` WHERE `album_id` = " . (int)$id);
                    music_del_file($row['cover']);
                    $done++;
                    if (count($names) < 5) { $names[] = (string)$row['name']; }
                }
                if ($done > 0) {
                    $dou->OpLog('批量删除音乐专辑', implode('、', $names) . ($done > 5 ? ' 等' : ''), '成功');
                    $notice = '已删除 ' . $done . ' 张专辑'
                        . ($done < count($ids) ? '（' . (count($ids) - $done) . ' 条不存在）' : '') . '；歌曲保留，但会失去专辑关联。';
                    $noticeType = 'success';
                } else {
                    $notice     = '没有找到可删除的专辑，请刷新后重试。';
                    $noticeType = 'danger';
                }
            }
        }
    }
}

$artists = $music->tableExists('zd_music_artist')
    ? music_rows($dou, "SELECT `id`,`name` FROM `zd_music_artist` ORDER BY `sort` ASC, `id` ASC") : array();
$arName = array();
foreach ($artists as $a) {
    $arName[(int)$a['id']] = (string)$a['name'];
}

$kw   = isset($_GET['kw']) ? music_txt($_GET['kw'], 60) : '';
$like = "'%" . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $kw) . "%'";
$rows = $tablesOk ? music_rows($dou, "SELECT * FROM `zd_music_album`"
    . ($kw !== '' ? " WHERE `name` LIKE " . $like : "")
    . " ORDER BY `release_date` DESC, `id` DESC LIMIT 500") : array();

$editId  = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editRow = ($editId > 0 && $tablesOk)
    ? music_one($dou, "SELECT * FROM `zd_music_album` WHERE `id` = " . (int)$editId . " LIMIT 1") : null;

$trackCnt = array();
if ($tablesOk && $music->tableExists('zd_music_track')) {
    foreach (music_rows($dou, "SELECT `album_id`, COUNT(*) AS n FROM `zd_music_track` GROUP BY `album_id`") as $r) {
        $trackCnt[(int)$r['album_id']] = (int)$r['n'];
    }
}

/* 专辑绑定的全部歌手（多歌手用 " / " 显示） */
$albumIds = array();
foreach ($rows as $r) {
    $albumIds[] = (int)$r['id'];
}
if ($editRow) {
    $albumIds[] = (int)$editRow['id'];
}
$albumArtNames = $tablesOk ? music_album_artist_names($dou, $albumIds) : array();
$editArtNames  = '';
if ($editRow) {
    if (!empty($albumArtNames[(int)$editRow['id']])) {
        $editArtNames = $albumArtNames[(int)$editRow['id']];
    } elseif (!empty($arName[(int)$editRow['artist_id']])) {
        $editArtNames = $arName[(int)$editRow['artist_id']];
    }
}

$data = array(
    "TabName" => array("TabName" => "专辑管理"),
    array("Name" => "专辑列表", "tab" => 'tab-music-album', "active" => 'active'),
);
$dou->FormCreate($data);
?>
<?php if ($notice !== ''): ?>
<div class="alert alert-<?php echo h($noticeType); ?>"><?php echo h($notice); ?></div>
<?php endif; ?>
<?php if (!$tablesOk): ?>
<div class="alert alert-warning">数据表 <code>zd_music_album</code> 不存在，请在「系统 → 模板管理」重新安装 qqmusic 模板。</div>
<?php endif; ?>

<div class="tab-content" id="musicAlbumTab">
    <br />
    <div class="tab-panel fade in active" id="tab-music-album">

        <div class="page-header" style="margin-bottom:10px">
            <button type="button" class="btn btn-success btn-sm pull-right" data-toggle="modal" data-target="#qm-album-modal">＋ 新增专辑</button>
            <h4 style="margin:0 0 8px">专辑
                <small style="color:#888">共 <?php echo count($rows); ?> 张</small>
            </h4>
        </div>

        <form method="get" action="index.php" class="form-inline" style="margin-bottom:12px">
            <input type="hidden" name="/music/musicalbum" value="">
            <div class="form-group" style="margin-right:8px">
                <input type="text" class="form-control input-sm" name="kw" placeholder="按专辑名搜索"
                       value="<?php echo h($kw); ?>" style="width:220px">
            </div>
            <button type="submit" class="btn btn-primary btn-sm">筛选</button>
            <a class="btn btn-default btn-sm" href="index.php?/music/musicalbum">重置</a>
        </form>

<div class="modal fade" id="qm-album-modal" tabindex="-1" role="dialog" aria-labelledby="qm-album-modal-title">
            <div class="modal-dialog" role="document" style="width:720px;max-width:96%">
                <div class="modal-content">
                    <form method="post" action="index.php?/music/musicalbum" enctype="multipart/form-data">
                        <?php echo sm_csrf_field(); ?>
                        <input type="hidden" name="act" value="<?php echo $editRow ? 'save' : 'add'; ?>">
                        <?php if ($editRow): ?><input type="hidden" name="id" value="<?php echo (int)$editId; ?>"><?php endif; ?>
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title" id="qm-album-modal-title"><?php echo $editRow ? '编辑专辑' : '新增专辑'; ?></h4>
                        </div>
                        <div class="modal-body">
                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>专辑名 *</label>
                                        <input type="text" class="form-control" name="name" maxlength="120" placeholder="如 城市微光"
                                               value="<?php echo h($editRow ? $editRow['name'] : ''); ?>">
                                    </div>
                                </div>
                                <div class="col-sm-3">
                                    <div class="form-group">
                                        <label>歌手（可多个，用逗号或 / 分隔）</label>
                                        <input type="text" class="form-control" id="qm-album-artists" list="qm-artist-list"
                                               placeholder="如 周杰伦, 方文山" autocomplete="off"
                                               value="<?php echo h($editArtNames); ?>">
                                        <input type="hidden" name="artist_names" id="qm-album-artists-val" value="<?php echo h($editArtNames); ?>">
                                        <datalist id="qm-artist-list">
                                            <?php foreach ($artists as $a): ?>
                                            <option value="<?php echo h($a['name']); ?>"></option>
                                            <?php endforeach; ?>
                                        </datalist>
                                        <small style="color:#999">第一位为主歌手；合作专辑可填多位。</small>
                                    </div>
                                </div>
                                <div class="col-sm-3">
                                    <div class="form-group">
                                        <label>发行日期</label>
                                        <input type="text" class="form-control" name="release_date" placeholder="2026-01-01"
                                               value="<?php echo h($editRow ? $editRow['release_date'] : ''); ?>">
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
                                        <input type="text" class="form-control" name="cover" placeholder="https://… 或 static/media/cover/x.png"
                                               value="<?php echo h($editRow ? $editRow['cover'] : ''); ?>">
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label>专辑介绍</label>
                                <textarea class="form-control" name="intro" rows="3"><?php echo h($editRow ? $editRow['intro'] : ''); ?></textarea>
                            </div>
                            <div class="alert alert-info" style="margin-bottom:0;font-size:12px">
                                封面建议 1:1 正方形。
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                            <button type="submit" class="btn btn-<?php echo $editRow ? 'primary' : 'success'; ?>"><?php echo $editRow ? '保存修改' : '新增专辑'; ?></button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <form id="qm-batch-album" method="post" action="index.php?/music/musicalbum" onsubmit="return qmAlbumBatchConfirm();" style="margin-bottom:8px">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="batch_del">
            <button type="submit" class="btn btn-danger btn-sm">批量删除</button>
            <span style="color:#999;font-size:12px;margin-left:8px">勾选表格左侧复选框后可批量删除专辑；歌曲不会删除，但会失去专辑关联</span>
        </form>

        <table class="table table-bordered table-hover" style="background:#fff">
            <tr>
                <th style="width:36px"><input type="checkbox" id="qm-check-all-album" title="全选"></th>
                <th style="width:60px">编号</th>
                <th style="width:64px">封面</th>
                <th style="width:220px">专辑名</th>
                <th style="width:150px">歌手</th>
                <th style="width:110px">发行日期</th>
                <th style="width:80px">歌曲数</th>
                <th style="width:130px">操作</th>
            </tr>
            <?php if (empty($rows)): ?>
            <tr><td colspan="8" style="text-align:center;color:#999;padding:24px">暂无专辑，点右上角「＋ 新增专辑」添加。</td></tr>
            <?php else: ?>
            <?php foreach ($rows as $row): ?>
            <tr<?php echo ((int)$row['id'] === $editId) ? ' style="background:#f2f6ff"' : ''; ?>>
                <td><input type="checkbox" name="ids[]" value="<?php echo (int)$row['id']; ?>" form="qm-batch-album"></td>
                <td><?php echo (int)$row['id']; ?></td>
                <td><img src="<?php echo h($music->media($row['cover'])); ?>" alt="" style="width:44px;height:44px;border-radius:4px;object-fit:cover"></td>
                <td><?php echo h($row['name']); ?></td>
                <td><?php
                    $alArt = !empty($albumArtNames[(int)$row['id']])
                        ? $albumArtNames[(int)$row['id']]
                        : (isset($arName[(int)$row['artist_id']]) ? $arName[(int)$row['artist_id']] : '');
                    echo $alArt !== '' ? h($alArt) : '<span style="color:#c00">未指定</span>';
                ?></td>
                <td><?php echo h($row['release_date']); ?></td>
                <td><?php echo isset($trackCnt[(int)$row['id']]) ? (int)$trackCnt[(int)$row['id']] : 0; ?></td>
                <td>
                    <a class="btn btn-default btn-xs" href="index.php?/music/musicalbum&edit=<?php echo (int)$row['id']; ?>">编辑</a>
                    <form method="post" action="index.php?/music/musicalbum" style="display:inline"
                          onsubmit="return confirm('删除该专辑？歌曲不会被删除，但会失去专辑关联。');">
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
            封面建议 1:1 正方形，上传后保存到 <code>static/media/cover/</code>；留空前台使用模板自带占位封面。
        </div>
    </div>
</div>
</div>
<script>
(function () {
    var inp = document.getElementById('qm-album-artists');
    var hid = document.getElementById('qm-album-artists-val');
    if (!inp || !hid) { return; }
    var form = inp.form;
    function sync() { hid.value = inp.value; }
    inp.addEventListener('change', sync);
    inp.addEventListener('blur', sync);
    if (form) { form.addEventListener('submit', sync); }
})();
function qmAlbumBatchConfirm() {
    var checked = document.querySelectorAll('input[name="ids[]"][form="qm-batch-album"]:checked');
    if (!checked.length) {
        alert('请先勾选要删除的专辑。');
        return false;
    }
    return confirm('确定删除选中的 ' + checked.length + ' 张专辑？歌曲不会删除，但会失去专辑关联。');
}
(function () {
    var all = document.getElementById('qm-check-all-album');
    if (!all) { return; }
    all.addEventListener('change', function () {
        var list = document.querySelectorAll('input[name="ids[]"][form="qm-batch-album"]');
        for (var i = 0; i < list.length; i++) { list[i].checked = all.checked; }
    });
})();
(function () {
    var modal = document.getElementById('qm-album-modal');
    if (modal && modal.parentNode !== document.body) {
        document.body.appendChild(modal);
    }
    <?php if ($editRow): ?>
    /* 自动弹出：后台脚本在页面底部才加载 jQuery，这里等它就绪再 show */
    (function () {
        var tries = 0;
        function qmShowModal() {
            if (window.jQuery && window.jQuery.fn && window.jQuery.fn.modal) {
                window.jQuery('#qm-album-modal').modal('show');
                return;
            }
            if (++tries > 200) { return; }
            setTimeout(qmShowModal, 30);
        }
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', qmShowModal);
        } else {
            qmShowModal();
        }
    })();
    <?php endif; ?>
})();
</script>
