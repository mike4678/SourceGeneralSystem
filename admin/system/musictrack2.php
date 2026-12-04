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
                    if ($arName !== '') { $arId = music_artist_id($dou, $arName); } else { $arId = $old ? (int)$old['artist_id'] : 0; }
                    if ($alName !== '' && $arId > 0) { $alId = music_album_id($dou, $alName, $arId, $cover); } else { $alId = $old ? (int)$old['album_id'] : 0; }
                    if ($titleIn === '') { $titleIn = $old ? (string)$old['title'] : ''; }
                    if ($titleIn === '') {
                        $notice = '歌曲名不能为空。';
                        $noticeType = 'danger';
                    } else {
                        $ok = music_track_save($dou, $act, $id, array(
                            'title' => $titleIn, 'artist_id' => $arId, 'album_id' => $alId,
                            'cover' => $cover, 'file' => $file, 'proxy' => $proxy, 'genre' => $genre,
                            'mv' => $mv, 'duration' => $durIn > 0 ? $durIn : ($old ? (int)$old['duration'] : 0),
                            'lyrics' => $lyrics, 'play_count' => $plays,
                        ));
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
                        $oneArName = $arName !== '' ? $arName : $imp['artist'];
                        $oneAlName = $alName !== '' ? $alName : $imp['album'];
                        $oneArId = $oneArName !== '' ? music_artist_id($dou, $oneArName) : (int)$old['artist_id'];
                        $oneAlId = ($oneAlName !== '' && $oneArId > 0) ? music_album_id($dou, $oneAlName, $oneArId, $imp['cover']) : (int)$old['album_id'];
                        $oneCover = $cover !== '' ? $cover : ($imp['cover'] !== '' ? $imp['cover'] : (string)$old['cover']);
                        $ok = music_track_save($dou, 'save', $id, array(
                            'title' => $oneTitle, 'artist_id' => $oneArId, 'album_id' => $oneAlId,
                            'cover' => $oneCover, 'file' => $imp['file'], 'proxy' => $imp['proxy'],
                            'genre' => $imp['genre'] !== '' ? $imp['genre'] : $genre,
                            'mv' => $mv, 'duration' => $durIn > 0 ? $durIn : (int)$imp['duration'],
                            'lyrics' => $lyrics !== '' ? $lyrics : (string)$old['lyrics'], 'play_count' => $plays,
                        ));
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
                    $oneAl = $alName !== '' ? $alName : $imp['album'];
                    $oneArId = $oneAr !== '' ? music_artist_id($dou, $oneAr) : 0;
                    $oneAlId = ($oneAl !== '' && $oneArId > 0) ? music_album_id($dou, $oneAl, $oneArId, $imp['cover']) : 0;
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

                    $ok = music_track_save($dou, 'add', 0, array(
                        'title' => $oneTitle, 'artist_id' => $oneArId, 'album_id' => $oneAlId,
                        'cover' => $oneCover, 'file' => $imp['file'], 'proxy' => $imp['proxy'],
                        'genre' => $oneGenre, 'mv' => $oneMv, 'duration' => $oneDur,
                        'lyrics' => $oneLyrics, 'play_count' => $onePlays,
                    ));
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
    $where[] = "`title` LIKE " . $like;
}
if ($arFlt > 0) {
    $where[] = "`artist_id` = " . (int)$arFlt;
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
            <button type="button" class="btn btn-success btn-sm pull-right" data-toggle="modal" data-target="#qm-add-track-modal">＋ 新增歌曲</button>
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

        <?php if ($editId > 0): ?>
        <form method="post" action="index.php?/music/musictrack" enctype="multipart/form-data"
              style="margin-bottom:14px;padding:12px;background:#fafbfd;border:1px solid #eef1f6;border-radius:6px">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="<?php echo $editId > 0 ? 'save' : 'add'; ?>">
            <?php if ($editId > 0): ?><input type="hidden" name="id" value="<?php echo (int)$editId; ?>"><?php endif; ?>
            <div class="form-inline">
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">歌曲名 *</label>
                    <input type="text" class="form-control input-sm" name="title" style="width:220px" maxlength="120"
                           value="<?php echo h($editRow ? $editRow['title'] : ''); ?>">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">歌手（留空自动识别，不存在自动创建）</label>
                    <input type="text" class="form-control input-sm" name="artist_name" list="qm-artist-list" style="width:180px"
                           placeholder="如 林一叶" value="<?php echo h($editRow ? (isset($arName[$editRow['artist_id']]) ? $arName[$editRow['artist_id']] : '') : ''); ?>">
                    <datalist id="qm-artist-list">
                        <?php foreach ($artists as $a): ?><option value="<?php echo h($a['name']); ?>"></option><?php endforeach; ?>
                    </datalist>
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">专辑（留空自动识别，不存在自动创建）</label>
                    <input type="text" class="form-control input-sm" name="album_name" list="qm-album-list" style="width:200px"
                           placeholder="如 城市微光" value="<?php echo h($editRow ? (isset($alName[$editRow['album_id']]) ? $alName[$editRow['album_id']] : '') : ''); ?>">
                    <datalist id="qm-album-list">
                        <?php foreach ($albums as $a): ?><option value="<?php echo h($a['name']); ?>"></option><?php endforeach; ?>
                    </datalist>
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">时长（秒）</label>
                    <input type="text" class="form-control input-sm" name="duration" style="width:80px"
                           value="<?php echo (int)($editRow ? $editRow['duration'] : 0); ?>">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">播放次数</label>
                    <input type="text" class="form-control input-sm" name="play_count" style="width:80px"
                           value="<?php echo (int)($editRow ? $editRow['play_count'] : 0); ?>">
                </div>
            </div>
            <div class="form-inline">
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">音频上传 *（可多选批量，原格式保存，单文件 ≤<?php echo round(music_audio_max() / 1048576); ?>MB）</label>
                    <input type="file" name="audio_files[]" multiple accept="audio/*,.mp3,.wav,.flac,.ogg,.oga,.opus,.m4a,.aac,.wma,.ape,.amr,.aiff,.aif,.wv,.mp2,.ac3,.mka,.mid,.midi" class="form-control input-sm" style="width:290px">
                    <span style="display:block;font-size:11px;color:#aaa;margin-top:3px">
                        支持一次选择多个音频批量导入；每个文件自动读取标签（歌名/歌手/专辑/流派/时长/内嵌封面），
                        歌手、专辑不存在会自动创建并绑定。歌曲名只在单个文件时生效，批量以标签为准；
                        flac/ogg 等原样播放，wma/ape 保留原文件并另存一份 mp3 仅用于浏览器播放。
                    </span>
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">或音频地址</label>
                    <input type="text" class="form-control input-sm" name="file" style="width:280px"
                           placeholder="https://… 或 static/media/audio/x.mp3"
                           value="<?php echo h($editRow ? $editRow['file'] : ''); ?>">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">封面上传</label>
                    <input type="file" name="cover_file" accept="image/*" class="form-control input-sm" style="width:180px">
                </div>
                <div class="form-group" style="margin:0 10px 6px 0">
                    <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">或封面地址</label>
                    <input type="text" class="form-control input-sm" name="cover" style="width:230px"
                           placeholder="https://… 或 static/media/cover/x.png"
                           value="<?php echo h($editRow ? $editRow['cover'] : ''); ?>">
                </div>
            </div>
            <div class="form-group" style="margin:6px 0 8px">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">MV 视频（mp4 / webm / mov / mkv 等，≤<?php echo round(music_video_max() / 1048576); ?>MB）</label>
                <div class="form-inline">
                    <input type="file" name="mv_file" accept="video/*,.mp4,.webm,.m4v,.mov,.mkv,.flv,.avi" class="form-control input-sm" style="width:260px;margin-right:8px">
                    <input type="text" class="form-control input-sm" name="mv" style="width:300px" placeholder="或 MV 地址 https://… / static/media/video/x.mp4"
                           value="<?php echo h($editRow && isset($editRow['mv']) ? $editRow['mv'] : ''); ?>">
                    <?php if ($editRow && !empty($editRow['mv'])): ?>
                    <label style="font-weight:normal;font-size:12px;margin-left:8px"><input type="checkbox" name="mv_del" value="1"> 删除现有 MV</label>
                    <?php endif; ?>
                </div>
                <p class="help-block" style="color:#888;margin:4px 0 0">上传后前台播放器会出现「MV」按钮；mp4/webm 浏览器可直接播放，mkv/flv 等可能无法播放。</p>
            </div>
            <div class="form-group" style="margin:6px 0 8px">
                <label style="display:block;font-size:12px;color:#888;margin-bottom:4px">歌词（LRC 格式，可上传 .lrc 文件或直接粘贴）</label>
                <input type="file" name="lyrics_file" accept=".lrc,.txt,text/plain" class="form-control input-sm" style="width:260px;margin-bottom:6px">
                <textarea class="form-control" name="lyrics" rows="4" style="max-width:820px;font-family:Consolas,monospace"><?php echo h($editRow ? $editRow['lyrics'] : ''); ?></textarea>
                <p class="help-block" style="color:#888;margin:4px 0 0">上传 .lrc 会覆盖下方文本并自动转 UTF-8；支持 <code>[00:12.30]</code>、<code>[00:12.30][00:45.10]</code> 多时间标签与 <code>[mm:ss]</code> 简写，前台按时间轴滚动。</p>
            </div>
            <button type="submit" class="btn btn-<?php echo $editId > 0 ? 'primary' : 'success'; ?> btn-sm">
                <?php echo $editId > 0 ? '保存修改' : '新增歌曲'; ?>
            </button>
            <?php if ($editId > 0): ?>
            <a class="btn btn-default btn-sm" href="index.php?/music/musictrack">取消编辑</a>
            <?php endif; ?>
        </form>
        <?php endif; ?>

        <div class="modal fade" id="qm-add-track-modal" tabindex="-1" role="dialog" aria-labelledby="qm-add-track-title">
            <div class="modal-dialog" role="document" style="width:820px;max-width:96%">
                <div class="modal-content">
                    <form method="post" action="index.php?/music/musictrack" enctype="multipart/form-data">
                        <?php echo sm_csrf_field(); ?>
                        <input type="hidden" name="act" value="add">
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title" id="qm-add-track-title">新增歌曲</h4>
                        </div>
                        <div class="modal-body">
                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>歌曲名 <span style="color:#aaa;font-weight:normal">（留空自动读取标签）</span></label>
                                        <input type="text" class="form-control" name="title" maxlength="120" placeholder="可留空，上传后自动识别">
                                    </div>
                                </div>
                                <div class="col-sm-3">
                                    <div class="form-group">
                                        <label>歌手</label>
                                        <input type="text" class="form-control" name="artist_name" list="qm-add-artist-list" maxlength="80" placeholder="留空自动识别">
                                        <datalist id="qm-add-artist-list">
                                            <?php foreach ($artists as $a): ?><option value="<?php echo h($a['name']); ?>"></option><?php endforeach; ?>
                                        </datalist>
                                    </div>
                                </div>
                                <div class="col-sm-3">
                                    <div class="form-group">
                                        <label>专辑</label>
                                        <input type="text" class="form-control" name="album_name" list="qm-add-album-list" maxlength="120" placeholder="留空自动识别">
                                        <datalist id="qm-add-album-list">
                                            <?php foreach ($albums as $a): ?><option value="<?php echo h($a['name']); ?>"></option><?php endforeach; ?>
                                        </datalist>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>音频文件</label>
                                        <input type="file" name="audio_files[]" multiple accept="audio/*,.mp3,.wav,.flac,.ogg,.oga,.opus,.m4a,.aac,.wma,.ape,.amr,.aiff,.aif,.wv,.mp2,.ac3,.mka,.mid,.midi" class="form-control">
                                        <p class="help-block" style="font-size:12px;margin-bottom:0">可多选；自动读歌名/歌手/专辑/时长/内嵌封面，歌手和专辑不存在会自动创建。大文件建议用左侧菜单「歌曲上传」分片传。</p>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label>或音频地址</label>
                                        <input type="text" class="form-control" name="file" placeholder="https://… 或 static/media/audio/x.mp3">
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
                            <div class="alert alert-info" style="margin-bottom:0;font-size:12px">
                                不填歌曲名时使用音频标签里的歌名；标签也没有才用文件名。歌词、MV、播放次数可在新增完成后点「编辑」补充。
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                            <button type="submit" class="btn btn-success">新增歌曲</button>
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
                <td><?php echo isset($arName[(int)$row['artist_id']]) ? h($arName[(int)$row['artist_id']]) : '<span style="color:#c00">未指定</span>'; ?></td>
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
    var modal = document.getElementById('qm-add-track-modal');
    if (modal && modal.parentNode !== document.body) {
        document.body.appendChild(modal);
    }
})();
</script>
