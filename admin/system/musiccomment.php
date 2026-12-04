<?php
/* ----------------------------------------------------
 * 音乐站 · 评论管理 + 违禁词设置
 * ---------------------------------------------------- */
require __DIR__ . '/_musiccommon2.inc.php';

$notice     = '';
$noticeType = 'success';
$table      = 'zd_music_comment';
$tablesOk   = $music->tableExists($table);

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['act'])) {
    if (!sm_csrf_ok()) {
        $notice     = '请求已过期（CSRF 校验失败），请刷新页面后重试。';
        $noticeType = 'danger';
    } elseif (!$tablesOk) {
        $notice     = '数据表不存在，请先重新安装模板。';
        $noticeType = 'danger';
    } else {
        $act = (string)$_POST['act'];

        if ($act === 'save_setting') {
            $banned = isset($_POST['banned']) ? (string)$_POST['banned'] : '';
            $banned = str_replace(array("\r\n", "\r"), "\n", $banned);
            $banned = trim($banned);
            $audit  = !empty($_POST['audit']) ? '1' : '0';
            $ok1 = music_set_setting($dou, 'music_comment_banned', $banned);
            $ok2 = music_set_setting($dou, 'music_comment_audit', $audit);
            $notice = ($ok1 && $ok2) ? '评论设置已保存。' : '保存失败，请检查数据库权限。';
            $noticeType = ($ok1 && $ok2) ? 'success' : 'danger';
            $dou->OpLog('保存音乐评论设置', '违禁词 ' . count($music->commentBannedWords()) . ' 个，审核=' . $audit, $noticeType === 'success' ? '成功' : '失败');
        } elseif ($act === 'del') {
            $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $row = $id > 0 ? music_one($dou, "SELECT * FROM `$table` WHERE `id` = " . $id . " LIMIT 1") : null;
            if ($row && $dou->query("DELETE FROM `$table` WHERE `id` = " . $id)) {
                $dou->OpLog('删除音乐评论', '评论 #' . $id . '：' . music_txt((string)$row['content'], 30), '成功');
                $notice = '评论已删除。';
            } else {
                $notice = '评论不存在或删除失败。';
                $noticeType = 'danger';
            }
        } elseif ($act === 'batch_del') {
            $ids = music_post_ids('ids');
            $done = 0;
            foreach ($ids as $id) {
                if ($dou->query("DELETE FROM `$table` WHERE `id` = " . (int)$id)) {
                    $done++;
                }
            }
            if ($done > 0) {
                $dou->OpLog('批量删除音乐评论', '共 ' . $done . ' 条', '成功');
                $notice = '已删除 ' . $done . ' 条评论。';
            } else {
                $notice = '没有找到可删除的评论。';
                $noticeType = 'danger';
            }
        } elseif ($act === 'status') {
            $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $status = !empty($_POST['status']) ? 1 : 0;
            if ($id > 0 && $dou->query("UPDATE `$table` SET `status` = " . $status . " WHERE `id` = " . $id)) {
                $notice = $status ? '评论已显示。' : '评论已隐藏。';
                $dou->OpLog($status ? '显示音乐评论' : '隐藏音乐评论', '评论 #' . $id, '成功');
            } else {
                $notice = '操作失败。';
                $noticeType = 'danger';
            }
        }
    }
}

$kw      = isset($_GET['kw']) ? music_txt($_GET['kw'], 60) : '';
$statusF = isset($_GET['status']) ? (string)$_GET['status'] : '';
$trackF  = isset($_GET['track']) ? (int)$_GET['track'] : 0;
$page    = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$size    = 30;

$where = array('1=1');
if ($kw !== '') {
    $like = $dou->quote('%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $kw) . '%');
    $where[] = "(`c`.`content` LIKE " . $like . " OR `c`.`nickname` LIKE " . $like . ")";
}
if ($statusF === '0' || $statusF === '1') {
    $where[] = "`c`.`status` = " . (int)$statusF;
}
if ($trackF > 0) {
    $where[] = "`c`.`track_id` = " . $trackF;
}
$whereSql = implode(' AND ', $where);

$total = 0;
$rows  = array();
$pending = 0;
if ($tablesOk) {
    $r = music_one($dou, "SELECT COUNT(*) AS n FROM `$table` c WHERE " . $whereSql);
    $total = $r ? (int)$r['n'] : 0;
    $pages = max(1, (int)ceil($total / $size));
    if ($page > $pages) { $page = $pages; }
    $rows = music_rows($dou, "SELECT c.*, t.`title` AS track_title, t.`artist_id`
        FROM `$table` c LEFT JOIN `zd_music_track` t ON t.`id` = c.`track_id`
        WHERE " . $whereSql . " ORDER BY c.`id` DESC LIMIT " . (int)(($page - 1) * $size) . "," . (int)$size);
    $pending = (int)$music->value("SELECT COUNT(*) FROM `$table` WHERE `status` = 0", 0);
}

$bannedRaw = $music->setting('music_comment_banned', '');
$auditOn   = (string)$music->setting('music_comment_audit', '0') === '1';
$bannedList = $music->commentBannedWords();

$data = array(
    "TabName" => array("TabName" => "评论管理"),
    array("Name" => "评论列表", "tab" => 'tab-music-comment', "active" => 'active'),
);
$dou->FormCreate($data);
?>
<?php if ($notice !== ''): ?>
<div class="alert alert-<?php echo h($noticeType); ?>"><?php echo h($notice); ?></div>
<?php endif; ?>
<?php if (!$tablesOk): ?>
<div class="alert alert-warning">数据表 <code>zd_music_comment</code> 不存在，请在「系统 → 模板管理」重新安装 qqmusic 模板。</div>
<?php endif; ?>

<div class="tab-content" id="musicCommentTab">
    <br />
    <div class="tab-panel fade in active" id="tab-music-comment">

        <div class="page-header" style="margin-bottom:10px">
            <h4 style="margin:0 0 8px">评论
                <small style="color:#888">共 <?php echo (int)$total; ?> 条，待审核 <?php echo (int)$pending; ?> 条</small>
            </h4>
        </div>

        <form method="post" action="index.php?/music/musiccomment" style="margin-bottom:14px;padding:12px;background:#fafbfd;border:1px solid #eef1f6;border-radius:6px">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="save_setting">
            <div class="form-group" style="margin-bottom:8px">
                <label style="display:block;font-size:13px;color:#555;margin-bottom:4px">违禁词（每行一个，也可用逗号分隔；命中后评论会被拒绝，不区分大小写）</label>
                <textarea class="form-control" name="banned" rows="4" style="max-width:760px;font-family:Consolas,monospace"
                          placeholder="例如：&#10;广告词&#10;联系方式"><?php echo h($bannedRaw); ?></textarea>
                <p class="help-block" style="color:#888;margin:4px 0 0">当前生效 <?php echo (int)count($bannedList); ?> 个词。前台提交时昵称和评论内容都会检查。</p>
            </div>
            <label style="font-weight:normal;margin-right:16px">
                <input type="checkbox" name="audit" value="1"<?php echo $auditOn ? ' checked' : ''; ?>> 新评论需要审核后显示
            </label>
            <button type="submit" class="btn btn-primary btn-sm" style="margin-left:8px">保存设置</button>
        </form>

        <form method="get" action="index.php" class="form-inline" style="margin-bottom:12px">
            <input type="hidden" name="/music/musiccomment" value="">
            <div class="form-group" style="margin-right:8px">
                <input type="text" class="form-control input-sm" name="kw" placeholder="搜索评论/昵称" value="<?php echo h($kw); ?>" style="width:200px">
            </div>
            <div class="form-group" style="margin-right:8px">
                <input type="text" class="form-control input-sm" name="track" placeholder="歌曲 ID" value="<?php echo $trackF > 0 ? (int)$trackF : ''; ?>" style="width:90px">
            </div>
            <div class="form-group" style="margin-right:8px">
                <select class="form-control input-sm" name="status">
                    <option value="">全部状态</option>
                    <option value="1"<?php echo $statusF === '1' ? ' selected' : ''; ?>>已显示</option>
                    <option value="0"<?php echo $statusF === '0' ? ' selected' : ''; ?>>待审核/已隐藏</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">筛选</button>
            <a class="btn btn-default btn-sm" href="index.php?/music/musiccomment">重置</a>
        </form>

        <form id="qm-batch-comment" method="post" action="index.php?/music/musiccomment" onsubmit="return qmCommentBatchConfirm();" style="margin-bottom:8px">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="batch_del">
            <button type="submit" class="btn btn-danger btn-sm">批量删除</button>
            <span style="color:#999;font-size:12px;margin-left:8px">勾选表格左侧复选框后可批量删除评论</span>
        </form>

        <table class="table table-bordered table-hover" style="background:#fff">
            <tr>
                <th style="width:36px"><input type="checkbox" id="qm-check-all-comment" title="全选"></th>
                <th style="width:56px">编号</th>
                <th style="width:180px">歌曲</th>
                <th style="width:110px">昵称</th>
                <th>评论内容</th>
                <th style="width:120px">IP / 时间</th>
                <th style="width:70px">状态</th>
                <th style="width:120px">操作</th>
            </tr>
            <?php if (empty($rows)): ?>
            <tr><td colspan="8" style="text-align:center;color:#999;padding:24px">暂无评论。</td></tr>
            <?php else: ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td><input type="checkbox" name="ids[]" value="<?php echo (int)$row['id']; ?>" form="qm-batch-comment"></td>
                <td><?php echo (int)$row['id']; ?></td>
                <td>
                    <?php if (!empty($row['track_title'])): ?>
                        <a href="index.php?/music/musictrack&edit=<?php echo (int)$row['track_id']; ?>"><?php echo h($row['track_title']); ?></a>
                        <span style="color:#aaa;font-size:11px">#<?php echo (int)$row['track_id']; ?></span>
                    <?php else: ?>
                        <span style="color:#c00">歌曲 #<?php echo (int)$row['track_id']; ?> 已删除</span>
                    <?php endif; ?>
                </td>
                <td><?php echo h($row['nickname']); ?></td>
                <td style="word-break:break-word"><?php echo nl2br(h(music_txt((string)$row['content'], 160))); ?><?php if ((function_exists('mb_strlen') ? mb_strlen((string)$row['content'], 'UTF-8') : strlen((string)$row['content'])) > 160): ?><span style="color:#aaa">…</span><?php endif; ?></td>
                <td><span style="font-size:11px;color:#888"><?php echo h($row['ip']); ?></span><br><span style="font-size:11px;color:#aaa"><?php echo h($row['created_at']); ?></span></td>
                <td>
                    <?php if ((int)$row['status'] === 1): ?>
                        <span class="label label-success">显示</span>
                    <?php else: ?>
                        <span class="label label-warning">待审</span>
                    <?php endif; ?>
                </td>
                <td>
                    <form method="post" action="index.php?/music/musiccomment" style="display:inline">
                        <?php echo sm_csrf_field(); ?>
                        <input type="hidden" name="act" value="status">
                        <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                        <input type="hidden" name="status" value="<?php echo (int)$row['status'] === 1 ? '0' : '1'; ?>">
                        <button type="submit" class="btn btn-default btn-xs"><?php echo (int)$row['status'] === 1 ? '隐藏' : '通过'; ?></button>
                    </form>
                    <form method="post" action="index.php?/music/musiccomment" style="display:inline"
                          onsubmit="return confirm('删除这条评论？');">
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
        $qs = 'index.php?/music/musiccomment&kw=' . urlencode($kw) . '&track=' . (int)$trackF . '&status=' . urlencode($statusF) . '&page=';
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
            前台歌曲详情页：<code>page.php?act=track&amp;id=歌曲ID</code>。播放器点歌名或评论图标也能进入。
        </div>
    </div>
</div>
</div>
<script>
function qmCommentBatchConfirm() {
    var checked = document.querySelectorAll('input[name="ids[]"][form="qm-batch-comment"]:checked');
    if (!checked.length) {
        alert('请先勾选要删除的评论。');
        return false;
    }
    return confirm('确定删除选中的 ' + checked.length + ' 条评论？');
}
(function () {
    var all = document.getElementById('qm-check-all-comment');
    if (!all) { return; }
    all.addEventListener('change', function () {
        var list = document.querySelectorAll('input[name="ids[]"][form="qm-batch-comment"]');
        for (var i = 0; i < list.length; i++) { list[i].checked = all.checked; }
    });
})();
</script>
