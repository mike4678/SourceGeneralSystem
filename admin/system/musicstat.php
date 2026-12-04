<?php
/* ----------------------------------------------------
 * 音乐站 · 数据统计
 * 播放量 / 曲库规模 / 访问地区 / 设备 / 浏览器 / 趋势 / 最近访问
 * 数据来源：zd_music_play、zd_music_visit、zd_music_track.play_count
 * ---------------------------------------------------- */
require __DIR__ . '/_musiccommon.inc.php';

$tablesOk = $music->tableExists('zd_music_track');

/* 老库自动补统计表（新装由 install.sql 建好） */
if ($tablesOk) {
    @$dou->query("CREATE TABLE IF NOT EXISTS `zd_music_visit` (
      `id` bigint(20) NOT NULL AUTO_INCREMENT,
      `path` varchar(60) NOT NULL DEFAULT '', `track_id` int(11) NOT NULL DEFAULT '0',
      `ip` varchar(45) NOT NULL DEFAULT '', `region` varchar(120) NOT NULL DEFAULT '',
      `country` varchar(60) NOT NULL DEFAULT '', `province` varchar(60) NOT NULL DEFAULT '',
      `city` varchar(60) NOT NULL DEFAULT '', `device` varchar(20) NOT NULL DEFAULT '',
      `os` varchar(30) NOT NULL DEFAULT '', `browser` varchar(30) NOT NULL DEFAULT '',
      `referer` varchar(255) NOT NULL DEFAULT '', `ua` varchar(255) NOT NULL DEFAULT '',
      `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_time` (`created_at`), KEY `idx_ip` (`ip`),
      KEY `idx_region` (`region`), KEY `idx_device` (`device`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    @$dou->query("CREATE TABLE IF NOT EXISTS `zd_music_play` (
      `id` bigint(20) NOT NULL AUTO_INCREMENT, `track_id` int(11) NOT NULL DEFAULT '0',
      `ip` varchar(45) NOT NULL DEFAULT '', `region` varchar(120) NOT NULL DEFAULT '',
      `device` varchar(20) NOT NULL DEFAULT '', `os` varchar(30) NOT NULL DEFAULT '',
      `browser` varchar(30) NOT NULL DEFAULT '', `is_mv` tinyint(1) NOT NULL DEFAULT '0',
      `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_time` (`created_at`), KEY `idx_track` (`track_id`), KEY `idx_device` (`device`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

$days = isset($_GET['days']) ? (int)$_GET['days'] : 30;
if (!in_array($days, array(7, 30, 90), true)) { $days = 30; }

$counts = $music->counts();
$sumPlay = $tablesOk ? (int)$music->value("SELECT IFNULL(SUM(`play_count`),0) FROM `zd_music_track`", 0) : 0;
$todayPlay = 0;
$todayPv = 0;
$todayUv = 0;
$trend = array();
$regions = array();
$devices = array();
$browsers = array();
$topTracks = array();
$recent = array();
$mvCount = 0;
$lrcCount = 0;

if ($tablesOk) {
    $hasPlay = $music->tableExists('zd_music_play');
    $hasVisit = $music->tableExists('zd_music_visit');
    if ($hasPlay) {
        $todayPlay = (int)$music->value("SELECT COUNT(*) FROM `zd_music_play` WHERE `created_at` >= CURDATE()", 0);
    }
    if ($hasVisit) {
        $todayPv = (int)$music->value("SELECT COUNT(*) FROM `zd_music_visit` WHERE `created_at` >= CURDATE()", 0);
        $todayUv = (int)$music->value("SELECT COUNT(DISTINCT `ip`) FROM `zd_music_visit` WHERE `created_at` >= CURDATE()", 0);
    }
    $mvCount = (int)$music->value("SELECT COUNT(*) FROM `zd_music_track` WHERE `mv` <> ''", 0);
    $lrcCount = (int)$music->value("SELECT COUNT(*) FROM `zd_music_track` WHERE `lyrics` <> ''", 0);

    /* 近 N 天播放趋势（同时取访问量） */
    $map = array();
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime('-' . $i . ' day'));
        $map[$d] = array('d' => $d, 'play' => 0, 'pv' => 0);
    }
    if ($hasPlay) {
        $rows = music_rows($dou, "SELECT DATE(`created_at`) AS d, COUNT(*) AS n FROM `zd_music_play`
            WHERE `created_at` >= DATE_SUB(CURDATE(), INTERVAL " . ($days - 1) . " DAY)
            GROUP BY DATE(`created_at`)");
        foreach ($rows as $r) { if (isset($map[$r['d']])) { $map[$r['d']]['play'] = (int)$r['n']; } }
    }
    if ($hasVisit) {
        $rows = music_rows($dou, "SELECT DATE(`created_at`) AS d, COUNT(*) AS n FROM `zd_music_visit`
            WHERE `created_at` >= DATE_SUB(CURDATE(), INTERVAL " . ($days - 1) . " DAY)
            GROUP BY DATE(`created_at`)");
        foreach ($rows as $r) { if (isset($map[$r['d']])) { $map[$r['d']]['pv'] = (int)$r['n']; } }
    }
    $trend = array_values($map);

    if ($hasVisit) {
        $regions = music_rows($dou, "SELECT IF(`region`='', '未知', `region`) AS region, COUNT(*) AS n
            FROM `zd_music_visit` WHERE `created_at` >= DATE_SUB(CURDATE(), INTERVAL " . $days . " DAY)
            GROUP BY `region` ORDER BY n DESC LIMIT 10");
        $devices = music_rows($dou, "SELECT `device`, COUNT(*) AS n FROM `zd_music_visit`
            WHERE `created_at` >= DATE_SUB(CURDATE(), INTERVAL " . $days . " DAY)
            GROUP BY `device` ORDER BY n DESC");
        $browsers = music_rows($dou, "SELECT `browser`, COUNT(*) AS n FROM `zd_music_visit`
            WHERE `created_at` >= DATE_SUB(CURDATE(), INTERVAL " . $days . " DAY)
            GROUP BY `browser` ORDER BY n DESC LIMIT 8");
        $recent = music_rows($dou, "SELECT `path`,`ip`,`region`,`device`,`os`,`browser`,`created_at`
            FROM `zd_music_visit` ORDER BY `id` DESC LIMIT 15");
    }
    $topTracks = music_rows($dou, "SELECT t.`id`, t.`title`, t.`play_count`, t.`mv`, r.`name` AS artist_name
        FROM `zd_music_track` t LEFT JOIN `zd_music_artist` r ON r.`id` = t.`artist_id`
        ORDER BY t.`play_count` DESC LIMIT 10");
}

$deviceMap = array('desktop' => '电脑', 'mobile' => '手机', 'tablet' => '平板', 'bot' => '爬虫', '' => '未知');
$deviceTotal = 0;
foreach ($devices as $d) { $deviceTotal += (int)$d['n']; }
$regionTotal = 0;
foreach ($regions as $r) { $regionTotal += (int)$r['n']; }
$browserTotal = 0;
foreach ($browsers as $b) { $browserTotal += (int)$b['n']; }

$maxTrend = 1;
foreach ($trend as $t) { if ($t['play'] > $maxTrend) { $maxTrend = $t['play']; } }

$data = array(
    "TabName" => array("TabName" => "数据统计"),
    array("Name" => "概览", "tab" => 'tab-music-stat', "active" => 'active'),
);
$dou->FormCreate($data);
?>
<?php if (!$tablesOk): ?>
<div class="alert alert-warning">数据表 <code>zd_music_track</code> 不存在，请在「系统 → 模板管理」重新安装 qqmusic 模板。</div>
<?php endif; ?>

<style>
.qmstat-cards{display:flex;flex-wrap:wrap;gap:12px;margin:14px 0}
.qmstat-card{flex:1 1 160px;background:#fff;border:1px solid #eef1f6;border-radius:8px;padding:14px 16px}
.qmstat-card b{display:block;font-size:24px;color:#1f2d3d;line-height:1.2}
.qmstat-card span{color:#8a94a6;font-size:12px}
.qmstat-card em{color:#31c27c;font-style:normal;font-size:12px;margin-left:6px}
.qmstat-box{background:#fff;border:1px solid #eef1f6;border-radius:8px;padding:14px 16px;margin-bottom:14px}
.qmstat-box h4{margin:0 0 12px;font-size:14px;color:#1f2d3d}
.qmstat-chart{display:flex;align-items:flex-end;gap:3px;height:150px}
.qmstat-bar{flex:1;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;min-width:3px}
.qmstat-bar i{display:block;width:100%;background:#31c27c;border-radius:2px 2px 0 0;min-height:2px}
.qmstat-bar u{display:block;width:100%;background:#bde9d4;border-radius:2px 2px 0 0;min-height:1px;margin-top:1px}
.qmstat-x{display:flex;gap:3px;margin-top:4px;color:#aab;font-size:10px}
.qmstat-x span{flex:1;text-align:center;overflow:hidden;white-space:nowrap}
.qmstat-list li{display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px dashed #f0f2f6;font-size:13px}
.qmstat-list li:last-child{border-bottom:0}
.qmstat-list em{color:#8a94a6;font-style:normal}
.qmstat-barline{height:6px;background:#f1f4f8;border-radius:4px;overflow:hidden;margin-top:4px}
.qmstat-barline i{display:block;height:100%;background:#31c27c}
.qmstat-two{display:flex;gap:14px;flex-wrap:wrap}
.qmstat-two>div{flex:1 1 320px}
.qmstat-table{font-size:12px}
</style>

<div class="tab-content">
    <br />
    <div class="tab-panel fade in active" id="tab-music-stat">

        <div class="page-header" style="margin-bottom:6px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
            <h4 style="margin:0">数据概览 <small style="color:#888">统计近 <?php echo (int)$days; ?> 天</small></h4>
            <div>
                <?php foreach (array(7 => '近 7 天', 30 => '近 30 天', 90 => '近 90 天') as $d => $txt): ?>
                <a class="btn btn-<?php echo $d === $days ? 'primary' : 'default'; ?> btn-sm" href="index.php?/music/musicstat&days=<?php echo $d; ?>"><?php echo $txt; ?></a>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="qmstat-cards">
            <div class="qmstat-card"><b><?php echo number_format($sumPlay); ?></b><span>累计播放次数</span><em>今日 +<?php echo (int)$todayPlay; ?></em></div>
            <div class="qmstat-card"><b><?php echo number_format($counts['track']); ?></b><span>歌曲总数</span><em>MV <?php echo (int)$mvCount; ?> · 歌词 <?php echo (int)$lrcCount; ?></em></div>
            <div class="qmstat-card"><b><?php echo number_format($counts['artist']); ?></b><span>歌手数</span></div>
            <div class="qmstat-card"><b><?php echo number_format($counts['album']); ?></b><span>专辑数</span></div>
            <div class="qmstat-card"><b><?php echo number_format($counts['playlist']); ?></b><span>歌单数</span></div>
            <div class="qmstat-card"><b><?php echo number_format($todayPv); ?></b><span>今日访问量 (PV)</span><em>访客 <?php echo (int)$todayUv; ?></em></div>
        </div>

        <div class="qmstat-box">
            <h4>近 <?php echo (int)$days; ?> 天播放趋势 <span style="color:#8a94a6;font-weight:normal;font-size:12px">（绿色：播放，浅绿：访问）</span></h4>
            <div class="qmstat-chart">
                <?php foreach ($trend as $t): ?>
                <?php $h1 = max(2, (int)round($t['play'] / $maxTrend * 120)); $h2 = max(1, min(30, (int)round($t['pv'] / max(1, $maxTrend) * 60))); ?>
                <div class="qmstat-bar" title="<?php echo h($t['d']); ?>：播放 <?php echo (int)$t['play']; ?> / 访问 <?php echo (int)$t['pv']; ?>">
                    <i style="height:<?php echo $h1; ?>px"></i><u style="height:<?php echo $h2; ?>px"></u>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="qmstat-x">
                <?php foreach ($trend as $i => $t): ?>
                <?php if ($i % max(1, (int)floor(count($trend) / 10)) === 0 || $i === count($trend) - 1): ?>
                <span><?php echo date('m-d', strtotime($t['d'])); ?></span>
                <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="qmstat-two">
            <div class="qmstat-box">
                <h4>访问地区 <span style="color:#8a94a6;font-weight:normal;font-size:12px">共 <?php echo (int)$regionTotal; ?> 次</span></h4>
                <ul class="qmstat-list" style="list-style:none;padding:0;margin:0">
                    <?php if (!$regions): ?><li><em>暂无数据</em></li><?php endif; ?>
                    <?php foreach ($regions as $r): $pct = $regionTotal > 0 ? round($r['n'] / $regionTotal * 100, 1) : 0; ?>
                    <li><span><?php echo h($r['region']); ?><span class="qmstat-barline"><i style="width:<?php echo $pct; ?>%"></i></span></span><em><?php echo (int)$r['n']; ?> · <?php echo $pct; ?>%</em></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="qmstat-box">
                <h4>访问设备</h4>
                <ul class="qmstat-list" style="list-style:none;padding:0;margin:0">
                    <?php if (!$devices): ?><li><em>暂无数据</em></li><?php endif; ?>
                    <?php foreach ($devices as $d): $key = (string)$d['device']; $pct = $deviceTotal > 0 ? round($d['n'] / $deviceTotal * 100, 1) : 0; ?>
                    <li><span><?php echo h(isset($deviceMap[$key]) ? $deviceMap[$key] : $key); ?><span class="qmstat-barline"><i style="width:<?php echo $pct; ?>%"></i></span></span><em><?php echo (int)$d['n']; ?> · <?php echo $pct; ?>%</em></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="qmstat-box">
                <h4>浏览器</h4>
                <ul class="qmstat-list" style="list-style:none;padding:0;margin:0">
                    <?php if (!$browsers): ?><li><em>暂无数据</em></li><?php endif; ?>
                    <?php foreach ($browsers as $b): $pct = $browserTotal > 0 ? round($b['n'] / $browserTotal * 100, 1) : 0; ?>
                    <li><span><?php echo h($b['browser'] !== '' ? $b['browser'] : '未知'); ?><span class="qmstat-barline"><i style="width:<?php echo $pct; ?>%"></i></span></span><em><?php echo (int)$b['n']; ?> · <?php echo $pct; ?>%</em></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="qmstat-box">
            <h4>热门歌曲 Top 10</h4>
            <table class="table table-condensed qmstat-table" style="margin:0">
                <tr><th style="width:50px">#</th><th>歌曲</th><th style="width:160px">歌手</th><th style="width:90px">播放</th><th style="width:50px">MV</th></tr>
                <?php if (!$topTracks): ?><tr><td colspan="5" style="text-align:center;color:#999">暂无数据</td></tr><?php endif; ?>
                <?php foreach ($topTracks as $i => $t): ?>
                <tr>
                    <td><?php echo $i + 1; ?></td>
                    <td><?php echo h($t['title']); ?></td>
                    <td><?php echo h($t['artist_name']); ?></td>
                    <td><?php echo number_format($t['play_count']); ?></td>
                    <td><?php echo trim((string)$t['mv']) !== '' ? '<span style="color:#31c27c">有</span>' : '—'; ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <div class="qmstat-box">
            <h4>最近访问</h4>
            <table class="table table-condensed qmstat-table" style="margin:0">
                <tr><th style="width:130px">时间</th><th style="width:140px">地区</th><th style="width:120px">IP</th><th style="width:70px">设备</th><th style="width:90px">系统</th><th style="width:90px">浏览器</th><th>页面</th></tr>
                <?php if (!$recent): ?><tr><td colspan="7" style="text-align:center;color:#999">暂无访问记录，前台浏览后即可看到数据。</td></tr><?php endif; ?>
                <?php foreach ($recent as $r): ?>
                <tr>
                    <td><?php echo h($r['created_at']); ?></td>
                    <td><?php echo h($r['region']); ?></td>
                    <td><?php echo h($r['ip']); ?></td>
                    <td><?php echo h(isset($deviceMap[$r['device']]) ? $deviceMap[$r['device']] : $r['device']); ?></td>
                    <td><?php echo h($r['os']); ?></td>
                    <td><?php echo h($r['browser']); ?></td>
                    <td><?php echo h($r['path']); ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <div class="alert alert-info" style="margin-top:12px">
            播放数在每次点击播放时 +1（含 MV 播放）；访问记录在每次打开前台页面时写入一条。
            地区识别优先用本地缓存，公网 IP 依次查询太平洋电脑网与 ip-api.com，内网 IP 记为「本地/内网」。
            地区识别失败时显示「未知」，不影响其它统计。
        </div>
    </div>
</div>
</div>
