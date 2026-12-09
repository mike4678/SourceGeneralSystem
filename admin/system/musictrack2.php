<?php
/* ----------------------------------------------------
 * 音乐站 · 歌曲管理
 * ---------------------------------------------------- */
require __DIR__ . '/_musiccommon2.inc.php';

$notice     = '';
$noticeType = 'success';
$tablesOk   = $music->tableExists('zd_music_track');

/* ---------------- 新增 / 编辑 ---------------- */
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
            $id      = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $titleIn = music_txt(isset($_POST['title']) ? $_POST['title'] : '', 120);
            $arName  = music_txt(isset($_POST['artist_name']) ? $_POST['artist_name'] : '', 80);
            $alName  = music_txt(isset($_POST['album_name']) ? $_POST['album_name'] : '', 120);
            $durIn   = isset($_POST['duration']) ? (int)$_POST['duration'] : 0;
            $lyrics  = music_txt(isset($_POST['lyrics']) ? $_POST['lyrics'] : '', 20000);
            $plays   = isset($_POST['play_count']) ? (int)$_POST['play_count'] : 0;
            $cover   = music_media_path(isset($_POST['cover']) ? $_POST['cover'] : '');
            $fileIn  = music_media_path(isset($_POST['file']) ? $_POST['file'] : '');
            $mv      = music_media_path(isset($_POST['mv']) ? $_POST['mv'] : '');
            $mvDel   = !empty($_POST['mv_del']);
            $proxy   = '';
            $genre   = '';

            $old = ($act === 'save' && $id > 0)
                ? music_one($dou, "SELECT * FROM `zd_music_track` WHERE `id` = " . (int)$id . " LIMIT 1") : null;
            if ($old) {
                $proxy = isset($old['proxy']) ? (string)$old['proxy'] : '';
                $genre = isset($old['genre']) ? (string)$old['genre'] : '';
                if ($mv === '') { $mv = isset($old['mv']) ? (string)$old['mv'] : ''; }
            }
            if ($mvDel) { $mv = ''; }

            /* 封面：手工上传 > 手工地址 */
            $upC = music_upload('cover_file', 'cover');
            if ($upC !== '') { $cover = $upC; }

            /* MV：上传覆盖地址 */
            $upMv = music_import_video('mv_file');
            if ($upMv !== '') { $mv = $upMv; }
            elseif (music_last_error() !== '' && isset($_FILES['mv_file']) && (int)$_FILES['mv_file']['error'] !== UPLOAD_ERR_NO_FILE) {
                $notice = 'MV 上传失败：' . music_last_error();
                $noticeType = 'danger';
            }

            /* LRC 文件覆盖文本框 */
            $lrc = music_lrc_read('lyrics_file');
            if ($lrc !== '') { $lyrics = $lrc; }
            elseif (music_last_error() !== '' && isset($_FILES['lyrics_file']) && (int)$_FILES['lyrics_file']['error'] !== UPLOAD_ERR_NO_FILE) {
                $notice = '歌词上传失败：' . music_last_error();
                $noticeType = 'danger';
            }

            /* 收集待导入音频（批量 audio_files[] 或单个 audio_file） */
            $batch = array();
            if (isset($_FILES['audio_files']) && is_array($_FILES['audio_files']) && isset($_FILES['audio_files']['name']) && is_array($_FILES['audio_files']['name'])) {
                foreach ($_FILES['audio_files']['name'] as $i => $nm) {
                    if ((int)$_FILES['audio_files']['error'][$i] !== UPLOAD_ERR_NO_FILE) {
                        $batch[] = $i;
                    }
                }
            }
            $legacy = isset($_FILES['audio_file']) && is_array($_FILES['audio_file'])
                && isset($_FILES['audio_file']['error']) && (int)$_FILES['audio_file']['error'] !== UPLOAD_ERR_NO_FILE;
            $isBatch = (count($batch) > 1);
            if (!$batch && $legacy) { $batch = array(null); }

            /* 没有音频文件：走纯编辑/外链分支 */
            if (!$batch) {
                if ($fileIn === '' && !$old) {
                    if ($noticeType !== 'danger') {
                        $notice = '请上传音频文件，或填写音频地址。';
                        $noticeType = 'danger';
                    }
                } else {
                    if ($fileIn !== '') { $file = $fileIn; } else { $file = (string)$old['file']; }
                    /* 多歌手：用 , 、 / & 分隔；第一个作为主歌手 */
                    $arNames = music_split_artists($arName);
                    $arId    = $old ? (int)$old['artist_id'] : 0;
                    if ($arNames) {
                        $firstAr = music_artist_id($dou, $arNames[0]);
                        if ($firstAr > 0) { $arId = $firstAr; }
                    }
                    if ($alName !== '') { $alId = music_album_bind($dou, $alName, $arNames, $cover); } else { $alId = $old ? (int)$old['album_id'] : 0; }
                    if ($titleIn === '') { $titleIn = $old ? (string)$old['title'] : ''; }
                    if ($titleIn === '') {
                        $notice = '歌曲名不能为空。';
                        $noticeType = 'danger';
                    } else {
                        $tid = music_track_save($dou, $act, $id, array(
                            'title' => $titleIn, 'artist_id' => $arId, 'album_id' => $alId,
                            'cover' => $cover, 'file' => $file, 'proxy' => $proxy, 'genre' => $genre,
                            'mv' => $mv, 'duration' => $durIn > 0 ? $durIn : ($old ? (int)$old['duration'] : 0),
                            'lyrics' => $lyrics, 'play_count' => $plays,
                        ));
                        if ($tid > 0 && $arNames) {
                            $arId = music_set_track_artists($dou, $tid, $arNames);
                            if ($arId > 0) { @$dou->query("UPDATE `zd_music_track` SET `artist_id`=" . (int)$arId . " WHERE `id`=" . (int)$tid); }
                        }
                        $ok = $tid > 0;
                        $dou->OpLog($act === 'add' ? '新增音乐歌曲' : '修改音乐歌曲', $titleIn, $ok ? '成功' : '失败');
                        $notice = $ok ? '歌曲已保存。' : '保存失败，请检查数据库权限。';
                        $noticeType = $ok ? 'success' : 'danger';
                        if ($ok) { $editId = 0; }
                    }
                }
            } else {
                /* 有音频：逐个导入（批量时每首歌用各自标签） */
                $okCount = 0;
                $failMsgs = array();
                $firstNames = array();
                foreach ($batch as $idx) {
                    $imp = ($idx === null) ? music_import_audio('audio_file') : music_import_audio('audio_files', $idx);
                    if ($imp['file'] === '') {
                        if ($imp['error'] !== '') { $failMsgs[] = $imp['error']; }
                        continue;
                    }
                    /* 编辑模式：替换当前歌曲的音频，不新增记录 */
                    if ($act === 'save' && $id > 0 && $old) {
                        $oneTitle = $titleIn !== '' ? $titleIn : ($imp['title'] !== '' ? $imp['title'] : (string)$old['title']);
                        $oneNames = music_split_artists($arName !== '' ? $arName : $imp['artist']);
                        $oneArId  = $old ? (int)$old['artist_id'] : 0;
                        if ($oneNames) {
                            $fid = music_artist_id($dou, $oneNames[0]);
                            if ($fid > 0) { $oneArId = $fid; }
                        }
                        $oneAlName = $alName !== '' ? $alName : $imp['album'];
                        $oneAlId = $oneAlName !== '' ? music_album_bind($dou, $oneAlName, $oneNames, $imp['cover']) : (int)$old['album_id'];
                        $oneCover = $cover !== '' ? $cover : ($imp['cover'] !== '' ? $imp['cover'] : (string)$old['cover']);
                        $tid = music_track_save($dou, 'save', $id, array(
                            'title' => $oneTitle, 'artist_id' => $oneArId, 'album_id' => $oneAlId,
                            'cover' => $oneCover, 'file' => $imp['file'], 'proxy' => $imp['proxy'],
                            'genre' => $imp['genre'] !== '' ? $imp['genre'] : $genre,
                            'mv' => $mv, 'duration' => $durIn > 0 ? $durIn : (int)$imp['duration'],
                            'lyrics' => $lyrics !== '' ? $lyrics : (string)$old['lyrics'], 'play_count' => $plays,
                        ));
                        if ($tid > 0 && $oneNames) {
                            $oneArId = music_set_track_artists($dou, $tid, $oneNames);
                            if ($oneArId > 0) { @$dou->query("UPDATE `zd_music_track` SET `artist_id`=" . (int)$oneArId . " WHERE `id`=" . (int)$tid); }
                        }
                        $ok = $tid > 0;
                        if ($ok) {
                            music_del_file((string)$old['file']);
                            if (!empty($old['proxy']) && $old['proxy'] !== $imp['proxy']) { music_del_file((string)$old['proxy']); }
                            $okCount++;
                            $firstNames[] = $oneTitle;
                        } else {
                            $failMsgs[] = '「' . $oneTitle . '」写入数据库失败';
                        }
                        break;
                    }
                    $oneTitle = $titleIn;
                    if ($oneTitle === '' || $isBatch) {
                        $oneTitle = $imp['title'] !== '' ? $imp['title'] : music_tag_fix(pathinfo($imp['file'], PATHINFO_FILENAME));
                    }
                    $oneAr = $arName !== '' ? $arName : $imp['artist'];
                    $oneNames = music_split_artists($oneAr);
                    $oneArId = 0;
                    if ($oneNames) {
                        $fid = music_artist_id($dou, $oneNames[0]);
                        if ($fid > 0) { $oneArId = $fid; }
                    }
                    $oneAl = $alName !== '' ? $alName : $imp['album'];
                    $oneAlId = $oneAl !== '' ? music_album_bind($dou, $oneAl, $oneNames, $imp['cover']) : 0;
                    $oneCover = $cover !== '' ? $cover : $imp['cover'];
                    if ($oneCover === '' && $oneAlId > 0) {
                        $al = music_one($dou, "SELECT `cover` FROM `zd_music_album` WHERE `id` = " . (int)$oneAlId . " LIMIT 1");
                        if ($al && (string)$al['cover'] !== '') { $oneCover = (string)$al['cover']; }
                    }
                    $oneDur = (!$isBatch && $durIn > 0) ? $durIn : (int)$imp['duration'];
                    $oneLyrics = $isBatch ? '' : $lyrics;
                    $oneMv = $isBatch ? '' : $mv;
                    $onePlays = $isBatch ? 0 : $plays;
                    $oneGenre = $imp['genre'] !== '' ? $imp['genre'] : $genre;

                    $tid = music_track_save($dou, 'add', 0, array(
                        'title' => $oneTitle, 'artist_id' => $oneArId, 'album_id' => $oneAlId,
                        'cover' => $oneCover, 'file' => $imp['file'], 'proxy' => $imp['proxy'],
                        'genre' => $oneGenre, 'mv' => $oneMv, 'duration' => $oneDur,
                        'lyrics' => $oneLyrics, 'play_count' => $onePlays,
                    ));
                    if ($tid > 0 && $oneNames) {
                        $oneArId = music_set_track_artists($dou, $tid, $oneNames);
                        if ($oneArId > 0) { @$dou->query("UPDATE `zd_music_track` SET `artist_id`=" . (int)$oneArId . " WHERE `id`=" . (int)$tid); }
                    }
                    $ok = $tid > 0;
                    if ($ok) {
                        $okCount++;
                        if (count($firstNames) < 3) { $firstNames[] = $oneTitle; }
                    } else {
                        $failMsgs[] = '「' . $oneTitle . '」写入数据库失败';
                    }
                }
                $dou->OpLog('批量导入音乐歌曲', implode('、', $firstNames), $okCount > 0 ? '成功' : '失败');
                if ($okCount > 0) {
                    $notice = ($act === 'save')
                        ? '歌曲已保存：' . implode('、', $firstNames)
                        : '已导入 ' . $okCount . ' 首歌曲：' . implode('、', $firstNames) . ($okCount > 3 ? ' 等' : '')
                          . '（自动读取标签并创建歌手/专辑）';
                    $noticeType = 'success';
                } else {
                    $notice = '导入失败：' . ($failMsgs ? implode('；', array_unique($failMsgs)) : '未收到有效音频文件');
                    $noticeType = 'danger';
                }
                if ($failMsgs && $okCount > 0) {
                    $notice .= '；另有 ' . count($failMsgs) . ' 个文件失败：' . implode('；', array_slice(array_unique($failMsgs), 0, 3));
                }
            }
        } elseif ($act === 'del') {
            $id  = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $row = music_one($dou, "SELECT `title`,`cover`,`file`,`proxy`,`mv` FROM `zd_music_track` WHERE `id` = " . (int)$id . " LIMIT 1");
            if ($id > 0 && $row) {
                $dou->query("DELETE FROM `zd_music_track` WHERE `id` = " . (int)$id);
                if ($music->tableExists('zd_music_playlist_track')) {
                    $dou->query("DELETE FROM `zd_music_playlist_track` WHERE `track_id` = " . (int)$id);
                }
                music_del_file($row['cover']);
                music_del_file($row['file']);
                if (!empty($row['proxy'])) { music_del_file($row['proxy']); }
                if (!empty($row['mv'])) { music_del_file($row['mv']); }
                $dou->OpLog('删除音乐歌曲', (string)$row['title'], '成功');
                $notice = '已删除「' . (string)$row['title'] . '」。';
            } else {
                $notice     = '记录不存在。';
                $noticeType = 'danger';
            }
        } elseif ($act === 'batch_del') {
            $ids = music_post_ids();
            if (!$ids) {
                $notice     = '请先勾选要删除的歌曲。';
                $noticeType = 'danger';
            } else {
                $done = 0;
                $names = array();
                $playlistOk = $music->tableExists('zd_music_playlist_track');
                foreach ($ids as $id) {
                    $row = music_one($dou, "SELECT `title`,`cover`,`file`,`proxy`,`mv` FROM `zd_music_track` WHERE `id` = " . (int)$id . " LIMIT 1");
                    if (!$row) {
                        continue;
                    }
                    $dou->query("DELETE FROM `zd_music_track` WHERE `id` = " . (int)$id);
                    if ($playlistOk) {
                        $dou->query("DELETE FROM `zd_music_playlist_track` WHERE `track_id` = " . (int)$id);
                    }
                    music_del_file($row['cover']);
                    music_del_file($row['file']);
                    if (!empty($row['proxy'])) { music_del_file($row['proxy']); }
                    if (!empty($row['mv'])) { music_del_file($row['mv']); }
                    $done++;
                    if (count($names) < 5) { $names[] = (string)$row['title']; }
                }
                if ($done > 0) {
                    $dou->OpLog('批量删除音乐歌曲', implode('、', $names) . ($done > 5 ? ' 等' : ''), '成功');
                    $notice = '已删除 ' . $done . ' 首歌曲'
                        . ($done < count($ids) ? '（' . (count($ids) - $done) . ' 条不存在）' : '') . '。';
                    $noticeType = 'success';
                } else {
                    $notice     = '没有找到可删除的歌曲，请刷新后重试。';
                    $noticeType = 'danger';
                }
            }
        }
    }
}


$artists = $music->tableExists('zd_music_artist')
    ? music_rows($dou, "SELECT `id`,`name` FROM `zd_music_artist` ORDER BY `sort` ASC, `id` ASC") : array();
$albums = $music->tableExists('zd_music_album')
    ? music_rows($dou, "SELECT `id`,`name`,`artist_id` FROM `zd_music_album` ORDER BY `id` DESC") : array();
$arName = array();
foreach ($artists as $a) { $arName[(int)$a['id']] = (string)$a['name']; }
$alName = array();
foreach ($albums as $a) { $alName[(int)$a['id']] = (string)$a['name']; }

$kw    = isset($_GET['kw']) ? music_txt($_GET['kw'], 60) : '';
$arFlt = isset($_GET['artist']) ? (int)$_GET['artist'] : 0;
$page  = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$size  = 30;

$where = array('1=1');
if ($kw !== '') {
    $like = "'%" . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $kw) . "%'";
    $where[] = "(`title` LIKE " . $like . " OR `id` IN (SELECT `track_id` FROM `zd_music_track_artist` "
        . "WHERE `artist_id` IN (SELECT `id` FROM `zd_music_artist` WHERE `name` LIKE " . $like . ")))";
}
if ($arFlt > 0) {
    /* 多歌手：主歌手或任一关联歌手命中都算 */
    $where[] = "(`artist_id` = " . (int)$arFlt . " OR `id` IN (SELECT `track_id` FROM `zd_music_track_artist` WHERE `artist_id` = " . (int)$arFlt . "))";
}
$whereSql = implode(' AND ', $where);

$total = 0;
$rows  = array();
if ($tablesOk) {
    $r = music_one($dou, "SELECT COUNT(*) AS n FROM `zd_music_track` WHERE " . $whereSql);
    $total = $r ? (int)$r['n'] : 0;
    $pages = max(1, (int)ceil($total / $size));
    if ($page > $pages) { $page = $pages; }
    $rows = music_rows($dou, "SELECT * FROM `zd_music_track` WHERE " . $whereSql
        . " ORDER BY `id` DESC LIMIT " . (int)(($page - 1) * $size) . "," . (int)$size);
}

$editId  = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editRow = ($editId > 0 && $tablesOk)
    ? music_one($dou, "SELECT * FROM `zd_music_track` WHERE `id` = " . (int)$editId . " LIMIT 1") : null;

/* 当前页歌曲的歌手名（多歌手用 " / " 连接），用于列表显示与编辑回填 */
$rowIds   = array();
foreach ($rows as $r) { $rowIds[] = (int)$r['id']; }
$rowArtistNames = $rowIds ? music_track_artist_names($dou, $rowIds) : array();
$editArtistList = array();
if ($editRow) {
    $tmp = music_track_artist_names($dou, array((int)$editRow['id']));
    if (isset($tmp[(int)$editRow['id']])) {
        $editArtistList = explode(' / ', $tmp[(int)$editRow['id']]);
    } elseif (isset($arName[(int)$editRow['artist_id']])) {
        $editArtistList = array($arName[(int)$editRow['artist_id']]);
    }
}

$data = array(
    "TabName" => array("TabName" => "歌曲管理"),
    array("Name" => "歌曲列表", "tab" => 'tab-music-track', "active" => 'active'),
);
$dou->FormCreate($data);
?>
<?php if ($notice !== ''): ?>
<div class="alert alert-<?php echo h($noticeType); ?>"><?php echo h($notice); ?></div>
<?php endif; ?>
<?php if (!$tablesOk): ?>
<div class="alert alert-warning">数据表 <code>zd_music_track</code> 不存在，请在「系统 → 模板管理」重新安装 qqmusic 模板。</div>
<?php endif; ?>

<div class="tab-content" id="musicTrackTab">
    <br />
    <div class="tab-panel fade in active" id="tab-music-track">

        <div class="page-header" style="margin-bottom:10px">
            <button type="button" class="btn btn-success btn-sm pull-right" data-toggle="modal" data-target="#qm-track-modal">＋ 新增歌曲</button>
            <h4 style="margin:0 0 8px">歌曲
                <small style="color:#888">共 <?php echo (int)$total; ?> 首</small>
            </h4>
        </div>

        <form method="get" action="index.php" class="form-inline" style="margin-bottom:12px">
            <input type="hidden" name="/music/musictrack" value="">
            <div class="form-group" style="margin-right:8px">
                <input type="text" class="form-control input-sm" name="kw" placeholder="按歌名搜索" value="<?php echo h($kw); ?>" style="width:200px">
            </div>
            <div class="form-group" style="margin-right:8px">
                <select class="form-control input-sm" name="artist">
                    <option value="0">全部歌手</option>
                    <?php foreach ($artists as $a): ?>
                    <option value="<?php echo (int)$a['id']; ?>"<?php echo $arFlt === (int)$a['id'] ? ' selected' : ''; ?>><?php echo h($a['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">筛选</button>
            <a class="btn btn-default btn-sm" href="index.php?/music/musictrack">重置</a>
        </form>

<div class="modal fade" id="qm-track-modal" tabindex="-1" role="dialog" aria-labelledby="qm-track-modal-title">
            <div class="modal-dialog" role="document" style="width:880px;max-width:96%">
                <div class="modal-content">
                    <form method="post" action="index.php?/music/musictrack" enctype="multipart/form-data" id="qm-track-form">
                        <?php echo sm_csrf_field(); ?>
                        <input type="hidden" name="act" value="<?php echo $editRow ? 'save' : 'add'; ?>">
                        <?php if ($editRow): ?><input type="hidden" name="id" value="<?php echo (int)$editId; ?>"><?php endif; ?>
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title" id="qm-track-modal-title"><?php echo $editRow ? '编辑歌曲' : '新增歌曲'; ?></h4>
                        </div>
                        <div class="modal-body">
                            <div class="row">
                                <div class="col-sm-5">
                                    <div class="form-group">
                                        <label>歌曲名 <span style="color:#aaa;font-weight:normal">（新增留空自动读标签）</span></label>
                                        <input type="text" class="form-control" name="title" maxlength="120" placeholder="可留空，上传后自动识别"
                                               value="<?php echo h($editRow ? $editRow['title'] : ''); ?>">
                                    </div>
                                </div>
                                <div class="col-sm-7">
                                    <div class="form-group">
                                        <label>歌手 <span style="color:#aaa;font-weight:normal">（可绑定多位，合唱请分别添加）</span></label>
                                        <input type="hidden" name="artist_name" id="qm-track-artists" value="">
                                        <div id="qm-track-artist-tags" style="min-height:34px;border:1px solid #ddd;border-radius:4px;padding:4px 6px;display:flex;flex-wrap:wrap;gap:6px;align-items:center;background:#fff"></div>
                                        <div style="display:flex;gap:6px;margin-top:6px">
                                            <input type="text" class="form-control" id="qm-track-artist-input" list="qm-track-artist-list"
                                                   placeholder="输入歌手名后回车，或从列表选择" style="max-width:260px">
                                            <button type="button" class="btn btn-default" id="qm-track-artist-add">添加</button>
                                        </div>
                                        <datalist id="qm-track-artist-list">
                                            <?php foreach ($artists as $a): ?><option value="<?php echo h($a['name']); ?>"></option><?php endforeach; ?>
                                        </datalist>
                                        <p class="help-block" style="font-size:12px;margin:4px 0 0">例如「刘德华」「周杰伦」各添加一次，唱这首歌的两位歌手都会被绑定；不存在的歌手会自动创建。</p>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-sm-5">
                                    <div class="form-group">
                                        <label>专辑</label>
                                        <input type="text" class="form-control" name="album_name" list="qm-track-album-list" maxlength="120" placeholder="留空自动识别"
                                               value="<?php echo h($editRow && isset($alName[(int)$editRow['album_id']]) ? $alName[(int)$editRow['album_id']] : ''); ?>">
                                        <datalist id="qm-track-album-list">
                                            <?php foreach ($albums as $a): ?><option value="<?php echo h($a['name']); ?>"></option><?php endforeach; ?>
                                        </datalist>
                                    </div>
                                </div>
                                <div class="col-sm-3">
                                    <div class="form-group">
                                        <label>时长（秒）</label>
                                        <input type="text" class="form-control" name="duration" value="<?php echo (int)($editRow ? $editRow['duration'] : 0); ?>">
                                    </div>
                                </div>
                                <div class="col-sm-4">
                                    <div class="form-group">
                                        <label>播放次数</label>
                                        <input type="text" class="form-control" name="play_count" value="<?php echo (int)($editRow ? $editRow['play_count'] : 0); ?>">
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>音频文件 <span style="color:#aaa;font-weight:normal">（≤<?php echo round(music_audio_max() / 1048576); ?>MB，可多选批量）</span></label>
                                        <input type="file" name="audio_files[]" multiple accept="audio/*,.mp3,.wav,.flac,.ogg,.oga,.opus,.m4a,.aac,.wma,.ape,.amr,.aiff,.aif,.wv,.mp2,.ac3,.mka,.mid,.midi" class="form-control">
                                        <p class="help-block" style="font-size:12px;margin:4px 0 0">编辑时可留空，留空表示不替换原音频；大文件建议用左侧「歌曲上传」分片传。</p>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>或音频地址</label>
                                        <input type="text" class="form-control" name="file" placeholder="https://… 或 static/media/audio/x.mp3"
                                               value="<?php echo h($editRow ? $editRow['file'] : ''); ?>">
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
                            <div class="row">
                                <div class="col-sm-7">
                                    <div class="form-group">
                                        <label>MV 视频 <span style="color:#aaa;font-weight:normal">（≤<?php echo round(music_video_max() / 1048576); ?>MB）</span></label>
                                        <input type="file" name="mv_file" accept="video/*,.mp4,.webm,.m4v,.mov,.mkv,.flv,.avi" class="form-control">
                                    </div>
                                </div>
                                <div class="col-sm-5">
                                    <div class="form-group">
                                        <label>或 MV 地址</label>
                                        <input type="text" class="form-control" name="mv" placeholder="https://… / static/media/video/x.mp4"
                                               value="<?php echo h($editRow && isset($editRow['mv']) ? $editRow['mv'] : ''); ?>">
                                        <?php if ($editRow && !empty($editRow['mv'])): ?>
                                        <label style="font-weight:normal;font-size:12px;margin-top:6px;display:block"><input type="checkbox" name="mv_del" value="1"> 删除现有 MV</label>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label>歌词 <span style="color:#aaa;font-weight:normal">（LRC 格式，可上传文件或直接粘贴）</span></label>
                                <input type="file" name="lyrics_file" accept=".lrc,.txt,text/plain" class="form-control" style="margin-bottom:6px">
                                <textarea class="form-control" name="lyrics" rows="4" style="font-family:Consolas,monospace"><?php echo h($editRow ? $editRow['lyrics'] : ''); ?></textarea>
                                <p class="help-block" style="font-size:12px;margin:4px 0 0">上传 .lrc 会覆盖上方文本并自动转 UTF-8；支持 <code>[00:12.30]</code> 多时间标签。</p>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                            <button type="submit" class="btn btn-<?php echo $editRow ? 'primary' : 'success'; ?>"><?php echo $editRow ? '保存修改' : '新增歌曲'; ?></button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <form id="qm-batch-track" method="post" action="index.php?/music/musictrack" onsubmit="return qmTrackBatchConfirm();" style="margin-bottom:8px">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="batch_del">
            <button type="submit" class="btn btn-danger btn-sm">批量删除</button>
            <span style="color:#999;font-size:12px;margin-left:8px">勾选表格左侧复选框后可批量删除歌曲、歌单引用和本地文件</span>
        </form>

        <table class="table table-bordered table-hover" style="background:#fff">
            <tr>
                <th style="width:36px"><input type="checkbox" id="qm-check-all-track" title="全选"></th>
                <th style="width:60px">编号</th>
                <th style="width:64px">封面</th>
                <th>歌曲名</th>
                <th style="width:130px">歌手</th>
                <th style="width:160px">专辑</th>
                <th style="width:70px">时长</th>
                <th style="width:80px">播放</th>
                <th style="width:130px">操作</th>
            </tr>
            <?php if (empty($rows)): ?>
            <tr><td colspan="9" style="text-align:center;color:#999;padding:24px">暂无歌曲，点右上角「＋ 新增歌曲」添加。</td></tr>
            <?php else: ?>
            <?php foreach ($rows as $row): ?>
            <tr<?php echo ((int)$row['id'] === $editId) ? ' style="background:#f2f6ff"' : ''; ?>>
                <td><input type="checkbox" name="ids[]" value="<?php echo (int)$row['id']; ?>" form="qm-batch-track"></td>
                <td><?php echo (int)$row['id']; ?></td>
                <td><img src="<?php echo h($music->media($row['cover'])); ?>" alt="" style="width:40px;height:40px;border-radius:4px;object-fit:cover"></td>
                <td><?php echo h($row['title']); ?>
                    <?php if (trim((string)$row['lyrics']) !== ''): ?><span style="color:#31c27c;font-size:11px">（歌词）</span><?php endif; ?>
                    <?php if (isset($row['mv']) && trim((string)$row['mv']) !== ''): ?><span style="background:#31c27c;color:#fff;font-size:10px;border-radius:3px;padding:1px 4px;margin-left:4px">MV</span><?php endif; ?>
                </td>
                <td><?php
                    $oneNames = isset($rowArtistNames[(int)$row['id']])
                        ? $rowArtistNames[(int)$row['id']]
                        : (isset($arName[(int)$row['artist_id']]) ? $arName[(int)$row['artist_id']] : '');
                    echo $oneNames !== '' ? h($oneNames) : '<span style="color:#c00">未指定</span>';
                ?></td>
                <td><?php echo isset($alName[(int)$row['album_id']]) ? h($alName[(int)$row['album_id']]) : '—'; ?></td>
                <td><?php echo h($music->dur($row['duration'])); ?></td>
                <td><?php echo (int)$row['play_count']; ?></td>
                <td>
                    <a class="btn btn-default btn-xs" href="index.php?/music/musictrack&edit=<?php echo (int)$row['id']; ?>">编辑</a>
                    <form method="post" action="index.php?/music/musictrack" style="display:inline"
                          onsubmit="return confirm('删除该歌曲？同时会移除它在歌单中的引用。');">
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

        <?php if (isset($pages) && $pages > 1): ?>
        <?php
        $qs = 'index.php?/music/musictrack&artist=' . (int)$arFlt . '&kw=' . urlencode($kw) . '&page=';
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
            上传的音频保存到 <code>static/media/audio/</code>，封面保存到 <code>static/media/cover/</code>。
            也可以直接填写外链地址（外链需允许跨域访问，否则浏览器可能无法播放）。
        </div>
    </div>
</div>
</div>
<script>
function qmTrackBatchConfirm() {
    var checked = document.querySelectorAll('input[name="ids[]"][form="qm-batch-track"]:checked');
    if (!checked.length) {
        alert('请先勾选要删除的歌曲。');
        return false;
    }
    return confirm('确定删除选中的 ' + checked.length + ' 首歌曲？歌曲文件、封面、MV 和歌单引用都会一并清理。');
}
(function () {
    var all = document.getElementById('qm-check-all-track');
    if (!all) { return; }
    all.addEventListener('change', function () {
        var list = document.querySelectorAll('input[name="ids[]"][form="qm-batch-track"]');
        for (var i = 0; i < list.length; i++) { list[i].checked = all.checked; }
    });
})();
(function () {
    /* 后台 #wrapper 带 transform/overflow，Bootstrap 弹窗放 body 下才不会偏移或被裁切 */
    var modal = document.getElementById('qm-track-modal');
    if (modal && modal.parentNode !== document.body) {
        document.body.appendChild(modal);
    }
    <?php if ($editRow): ?>
    /* 自动弹出：后台脚本在页面底部才加载 jQuery，这里等它就绪再 show */
    (function () {
        var tries = 0;
        function qmShowModal() {
            if (window.jQuery && window.jQuery.fn && window.jQuery.fn.modal) {
                window.jQuery('#qm-track-modal').modal('show');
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
/* 多歌手标签输入：把多位歌手拼成 "A,B" 放到隐藏字段 */
(function () {
    var hidden = document.getElementById('qm-track-artists');
    var box    = document.getElementById('qm-track-artist-tags');
    var input  = document.getElementById('qm-track-artist-input');
    var addBtn = document.getElementById('qm-track-artist-add');
    if (!hidden || !box || !input) { return; }

    var initial = <?php echo json_encode($editArtistList, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var names = [];
    for (var i = 0; i < initial.length; i++) {
        var n = String(initial[i] || '').trim();
        if (n && names.indexOf(n) < 0) { names.push(n); }
    }

    function sync() {
        hidden.value = names.join(',');
    }
    function render() {
        box.innerHTML = '';
        if (!names.length) {
            var tip = document.createElement('span');
            tip.style.color = '#aaa';
            tip.style.fontSize = '12px';
            tip.textContent = '未选择歌手（留空则自动读取音频标签）';
            box.appendChild(tip);
        }
        names.forEach(function (n, idx) {
            var chip = document.createElement('span');
            chip.style.cssText = 'display:inline-flex;align-items:center;gap:4px;background:#eef4ff;color:#1d4fd8;border-radius:12px;padding:2px 8px;font-size:12px';
            chip.appendChild(document.createTextNode(n));
            var x = document.createElement('a');
            x.href = 'javascript:;';
            x.textContent = '×';
            x.style.cssText = 'color:#7a8aa8;text-decoration:none;font-size:13px';
            x.onclick = function () { names.splice(idx, 1); render(); };
            chip.appendChild(x);
            box.appendChild(chip);
        });
        sync();
    }
    function addName() {
        var v = String(input.value || '').trim();
        if (!v) { return; }
        /* 粘贴「刘德华,周杰伦」这种也能一次拆开 */
        var parts = v.split(/[,，、\/&＆;；|]+/);
        parts.forEach(function (p) {
            p = String(p).replace(/\s*(feat\.?|ft\.?)\s*/i, '').trim();
            if (p && names.indexOf(p) < 0 && names.length < 10) { names.push(p); }
        });
        input.value = '';
        render();
    }
    addBtn && addBtn.addEventListener('click', addName);
    input.addEventListener('keydown', function (e) {
        if (e.which === 13) { e.preventDefault(); addName(); }
    });
    input.addEventListener('change', function () {
        if (input.value && document.querySelector('#qm-track-artist-list')) { addName(); }
    });
    var form = document.getElementById('qm-track-form');
    form && form.addEventListener('submit', sync);
    render();
})();
</script>
