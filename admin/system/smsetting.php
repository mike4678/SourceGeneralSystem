<?php
/* ---------------------------------------------------- */
/* 软件管家设置（独立页名 smsetting，避免站点上旧 softinfo.php 被安装器跳过后无法升级：字段名、标签、区块均保持原样）
/* 数据来源：统一库 newsource 的 zd_config（模板安装时自动创建）
/* 说明：本页沿用原模板“基础设置”的全部字段
/*       软件公告 / 软件主版本号 / 软件子版本号 / 更新服务器 / 软件服务器 / 软件Logo
/*       以及“服务状态”“系统重置”两个原有区块。
/*       另加一个“前台显示”标签页，用于本系统前台模板的标题/分页等参数。
/* 安全：POST 校验 CSRF；写入用 quote() 转义；回显统一 h() 转义。
/* ---------------------------------------------------- */
if (!defined('source')) {
    header("Location: ../login.php");
    exit;
}

$notice     = '';
$noticeType = 'success';

/* zd_config 是否存在（模板未安装或未升级时给出提示而不是白屏） */
$cfgTableSql = "SHOW TABLES LIKE " . $dou->quote('zd_config');
$cfgTable    = $dou->query($cfgTableSql);
$cfgReady    = $cfgTable && (int)$dou->num_rows($cfgTable) > 0;

/** 更新/创建单个设置项（zd_system_setting） */
if (!function_exists('sm_set_setting')) {
    function sm_set_setting($dou, $vars, $value)
    {
        $exists = $dou->fetch_array($dou->query(
            "SELECT `vars` FROM `zd_system_setting` WHERE `vars` = " . $dou->quote($vars) . " LIMIT 1"
        ));
        if (!$exists) {
            return $dou->query("INSERT INTO `zd_system_setting` (`vars`, `value`, `备注`) VALUES ("
                . $dou->quote($vars) . "," . $dou->quote($value) . "," . $dou->quote('软件管家设置') . ")");
        }
        return $dou->query("UPDATE `zd_system_setting` SET `value` = " . $dou->quote($value)
            . " WHERE `vars` = " . $dou->quote($vars));
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['Tab'])) {
    if (!sm_csrf_ok()) {
        $notice     = '请求已过期（CSRF 校验失败），请刷新页面后重试。';
        $noticeType = 'danger';
    } else {
        switch ($_POST['Tab']) {

            /* ---------- 基础设置：原模板字段 + 下载常量 ---------- */
            case 'tab-system':
                $fields = array(
                    'AnnouncementContent' => isset($_POST['AnnouncementContent']) ? (string)$_POST['AnnouncementContent'] : '',
                    'versionnumber'       => isset($_POST['versionnumber']) ? (string)$_POST['versionnumber'] : '',
                    'Nversion'            => isset($_POST['Nversion']) ? (string)$_POST['Nversion'] : '',
                    'UpdateDownloadLink'  => isset($_POST['UpdateDownloadLink']) ? (string)$_POST['UpdateDownloadLink'] : '',
                    'Downloadlink'        => isset($_POST['Downloadlink']) ? (string)$_POST['Downloadlink'] : '',
                    /* 下载/更新常量（原模板 zd_config 同名字段，之前缺设置位置） */
                    'Forcedupdate'        => isset($_POST['Forcedupdate']) ? to_int($_POST['Forcedupdate'], 0) : 0,
                    'Updatetime'          => isset($_POST['Updatetime']) ? (string)$_POST['Updatetime'] : '',
                    'Updatecontent'       => isset($_POST['Updatecontent']) ? (string)$_POST['Updatecontent'] : '',
                    'Mobile_MainVersion'  => isset($_POST['Mobile_MainVersion']) ? (string)$_POST['Mobile_MainVersion'] : '',
                    'Mobile_SecondVersion'=> isset($_POST['Mobile_SecondVersion']) ? (string)$_POST['Mobile_SecondVersion'] : '',
                    'Mobile_Downloadlink' => isset($_POST['Mobile_Downloadlink']) ? (string)$_POST['Mobile_Downloadlink'] : '',
                    'LicenseAgreement'    => isset($_POST['LicenseAgreement']) ? (string)$_POST['LicenseAgreement'] : '',
                    'PrivacyPolicy'       => isset($_POST['PrivacyPolicy']) ? (string)$_POST['PrivacyPolicy'] : '',
                    'ClientVerification'  => isset($_POST['ClientVerification']) ? to_int($_POST['ClientVerification'], 0) : 0,
                    'ClientVerificationType'    => isset($_POST['ClientVerificationType']) ? (string)$_POST['ClientVerificationType'] : '',
                    'ClientVerificationData'    => isset($_POST['ClientVerificationData']) ? (string)$_POST['ClientVerificationData'] : '',
                    'ClientVerificationVersion' => isset($_POST['ClientVerificationVersion']) ? (string)$_POST['ClientVerificationVersion'] : '',
                    'ipFirewall_Control'  => isset($_POST['ipFirewall_Control']) ? to_int($_POST['ipFirewall_Control'], 0) : 0,
                    'ipFirewall_Mode'     => isset($_POST['ipFirewall_Mode']) ? to_int($_POST['ipFirewall_Mode'], 0) : 0,
                );

                /* 下载/更新地址常量做基本格式校验，不合法就清空并提示 */
                foreach (array('Downloadlink', 'UpdateDownloadLink', 'Mobile_Downloadlink') as $kUrl) {
                    if ($fields[$kUrl] !== '' && !preg_match('#^(https?://|/)[^\s"\'<>]+$#i', $fields[$kUrl])) {
                        $fields[$kUrl] = '';
                        $notice     = $kUrl . ' 不是合法链接（需 http(s):// 或站内绝对路径），已清空；其它项已保存。';
                        $noticeType = 'warning';
                    }
                }

                if (!$cfgReady) {
                    $notice     = '数据表 zd_config 不存在，请先在“模板管理”里重新安装 softmanager 模板。';
                    $noticeType = 'danger';
                    $dou->OpLog('修改软件管家设置', '失败：zd_config 不存在');
                    break;
                }

                /* 软件源目录：存放软件安装包（<remark>.zip）的目录，单独存 zd_system_setting */
                $srcDir = isset($_POST['softmanager_sourcedir']) ? trim((string)$_POST['softmanager_sourcedir']) : '';
                if ($srcDir !== '' && !preg_match('#^([A-Za-z]:[\\\\/]|[\\\\/])#', $srcDir)) {
                    /* 相对路径：允许，按站点根解析，这里只做长度与非法字符校验 */
                    if (strlen($srcDir) > 200 || strpos($srcDir, '..') !== false) {
                        $srcDir = '';
                        $notice     = '软件源目录格式不合法，已清空；其它项已保存。';
                        $noticeType = 'warning';
                    }
                } elseif ($srcDir !== '' && strlen($srcDir) > 240) {
                    $srcDir = '';
                    $notice     = '软件源目录路径过长，已清空；其它项已保存。';
                    $noticeType = 'warning';
                }
                sm_set_setting($dou, 'softmanager_sourcedir', $srcDir);

                $query = $dou->select_all('zd_config');
                if ($dou->num_rows($query) > 0) {
                    $sets = array();
                    foreach ($fields as $k => $v) {
                        $sets[] = "`" . $k . "` = " . $dou->quote($v);
                    }
                    $sql = "UPDATE `zd_config` SET " . implode(', ', $sets);
                } else {
                    $vals = array();
                    foreach ($fields as $v) {
                        $vals[] = $dou->quote($v);
                    }
                    $sql = "INSERT INTO `zd_config` (`" . implode('`,`', array_keys($fields)) . "`) VALUES (" . implode(',', $vals) . ")";
                }

                if (!$dou->query($sql)) {
                    $notice     = '更新失败：' . h($dou->SystemError());
                    $noticeType = 'danger';
                    $dou->OpLog('修改软件管家设置', '公告/版本号/下载链接 写入失败');
                } else {
                    if ($noticeType !== 'warning') {
                        $notice = '参数已更新！';
                    }
                    $dou->OpLog('修改软件管家设置', '公告/版本号/下载链接/下载常量 已更新');
                }
                $dou->cookie("set", 'active');
                break;

            /* ---------- 前台显示：本系统前台模板参数 ---------- */
            case 'tab-front':
                $title    = isset($_POST['sm_title']) ? trim((string)$_POST['sm_title']) : '';
                $subtitle = isset($_POST['sm_subtitle']) ? trim((string)$_POST['sm_subtitle']) : '';
                $bottom   = isset($_POST['sm_bottom']) ? trim((string)$_POST['sm_bottom']) : '';
                $pagesize = isset($_POST['sm_pagesize']) ? to_int($_POST['sm_pagesize'], 20) : 20;
                $android  = isset($_POST['sm_android_url']) ? trim((string)$_POST['sm_android_url']) : '';

                if ($pagesize < 1 || $pagesize > 200) {
                    $pagesize = 20;
                }
                if ($android !== '' && !preg_match('#^(https?://|/)[^\s"\'<>]+$#i', $android)) {
                    $android    = '';
                    $notice     = '客户端下载地址不是合法链接，已清空；其它项已保存。';
                    $noticeType = 'warning';
                }
                if (function_exists('mb_substr')) {
                    $title    = mb_substr($title, 0, 120, 'UTF-8');
                    $subtitle = mb_substr($subtitle, 0, 120, 'UTF-8');
                    $bottom   = mb_substr($bottom, 0, 200, 'UTF-8');
                }

                $ok = sm_set_setting($dou, 'softmanager_title', $title);
                $ok = sm_set_setting($dou, 'softmanager_subtitle', $subtitle) && $ok;
                $ok = sm_set_setting($dou, 'softmanager_bottom', $bottom) && $ok;
                $ok = sm_set_setting($dou, 'softmanager_pagesize', (string)$pagesize) && $ok;
                $ok = sm_set_setting($dou, 'softmanager_android_url', $android) && $ok;

                $dou->OpLog('修改软件管家设置', '前台标题/副标题/底部/每页数量/客户端地址', $ok ? '成功' : '失败');
                if ($noticeType !== 'warning') {
                    $notice     = $ok ? '前台显示参数已保存。' : '保存失败，请检查数据库权限。';
                    $noticeType = $ok ? 'success' : 'danger';
                }
                $dou->cookie("set", 'active');
                break;

            default:
                $dou->cookie("set", 'active');
                break;
        }
    }
}

/* ---------- 前台显示当前值 ---------- */
$curTitle    = (string)$dou->Info('softmanager_title');
$curSubtitle = (string)$dou->Info('softmanager_subtitle');
$curBottom   = (string)$dou->Info('softmanager_bottom');
$curPagesize = (string)$dou->Info('softmanager_pagesize');
$curAndroid  = (string)$dou->Info('softmanager_android_url');
if ($curPagesize === '' || (int)$curPagesize < 1) {
    $curPagesize = (string)to_int($dou->Info('pagedisplay'), 20);
}

/* ---------- 标题与标签（保持原模板命名） ---------- */
$smFrontTab = (isset($_COOKIE['set']) && $_COOKIE['set'] === 'data');
$data = array(
    "TabName" => array("TabName" => "软件管家设置"),
    array("Name" => "基础设置", "tab" => 'tab-set', "active" => $smFrontTab ? '' : 'active'),
    array("Name" => "更新与移动端", "tab" => 'tab-update', "active" => ''),
    array("Name" => "授权与安全", "tab" => 'tab-auth', "active" => ''),
    array("Name" => "Logo 与维护", "tab" => 'tab-logo', "active" => ''),
    array("Name" => "前台显示", "tab" => 'tab-front', "active" => $smFrontTab ? 'active' : ''),
);
$dou->FormCreate($data);
?>
<script type="text/javascript" src="../js/jquery.form.js"></script>
<script language="javascript">   //文件上传处理（原模板逻辑）
$(function () {
	var bar = $('.bar');
	var percent = $('.percent');
	var showimg = $('#showimg');
	var progress = $(".progress");
	var files = $(".files");
	var btn = $(".btn span");
	$("#fileupload").wrap("<form id='myupload' action='system/upload.php?act=add&ifr=softlogo' method='post' enctype='multipart/form-data'></form>");
    $("#fileupload").change(function(){
		$("#myupload").ajaxSubmit({
			dataType:  'json',
			beforeSend: function() {
				showimg.empty();
				progress.show();
				var percentVal = '0%';
				bar.width(percentVal);
				percent.html(percentVal);
				btn.html("上传中...");
			},
			uploadProgress: function(event, position, total, percentComplete) {
				var percentVal = percentComplete + '%';
				bar.width(percentVal);
				percent.html(percentVal);
			},
			success:function(data) {
				if(data.status == '0' || data.status == null)
				{
					var img = "../images/" + data.pic;
					showimg.html($("<input type='hidden' name='path'>").val(img).after($('<img>').attr('src', img)));
					$("#fileupload").show();
					progress.hide();
					files.hide();
				} else {
					btn.html("上传失败");
					bar.width('0');
					files.html($('<span>').text(data.message));
				}
			}
		});
	});
});
</script>
<?php if ($notice !== ''): ?>
<div class="alert alert-<?php echo h($noticeType); ?>"><?php echo h($notice); ?></div>
<?php endif; ?>
<div class="tab-content" id="myTabContent">
    <br />

    <!-- ============ 基础设置（原模板字段，名称未改） ============ -->
    <div class="tab-panel fade in <?php echo $smFrontTab ? '' : 'active'; ?>" id="tab-set">
        <form method="post" class="form-x" action="index.php?/software/smsetting">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" value="tab-system" id="Tab" name="Tab">
            <div class="form-group">
                <label>服务状态</label>
                <?php
                $fp = @fsockopen("127.0.0.1", 7777, $errno, $errstr, 1);
                if (!$fp) {
                    echo '<a style="color:#c00;"> &nbsp;&nbsp;未运行</a>';
                } else {
                    echo '<a style="color:#090;"> &nbsp;&nbsp;正在运行</a>';
                    fclose($fp);
                }
                ?>
            </div>
            <div class="form-group">
                <label for="AnnouncementContent">软件公告</label>
                <textarea name="AnnouncementContent" cols="50" rows="5" class="form-control" id="AnnouncementContent"><?php echo h((string)$dou->SInfo('AnnouncementContent')); ?></textarea>
            </div>
            <div class="form-group">
                <label for="versionnumber">软件主版本号</label>
                <input type="text" class="form-control" id="versionnumber" name="versionnumber" size="50" value="<?php echo h((string)$dou->SInfo('versionnumber')); ?>" />
            </div>
            <div class="form-group">
                <label for="Nversion">软件子版本号</label>
                <input type="text" class="form-control" id="Nversion" name="Nversion" size="50" value="<?php echo h((string)$dou->SInfo('Nversion')); ?>" />
            </div>
            <div class="form-group">
                <label for="UpdateDownloadLink">更新服务器</label>
                <input type="text" class="form-control" id="UpdateDownloadLink" name="UpdateDownloadLink" size="50" value="<?php echo h((string)$dou->SInfo('UpdateDownloadLink')); ?>">
            </div>
            <div class="form-group">
                <label for="Downloadlink">软件服务器</label>
                <input type="text" class="form-control" id="Downloadlink" name="Downloadlink" size="50" value="<?php echo h((string)$dou->SInfo('Downloadlink')); ?>">
            </div>
            <div class="form-group">
                <label for="softmanager_sourcedir">软件源目录</label>
                <input type="text" class="form-control" id="softmanager_sourcedir" name="softmanager_sourcedir" size="50"
                       placeholder="例如 D:\\Desktop\\SourceCenter\\software 或 software" value="<?php echo h((string)$dou->Info('softmanager_sourcedir')); ?>">
                <p class="help-block" style="color:#888;margin:6px 0 0">
                    本站下载本地安装包时，按「软件管理」里填写的安装包文件名（如 <code>unlockmusic_1.10.8</code>）在
                    <b>该目录</b> 下查找 <code>unlockmusic_1.10.8.zip</code>。可填绝对路径（Windows 盘符路径或 <code>/</code> 开头），也可填相对站点根的路径；
                    留空则使用系统默认常量 <code>LocalSource</code>（站点根目录下的 <code>software</code>）。
                </p>
                <?php
                $srcVal = trim((string)$dou->Info('softmanager_sourcedir'));
                $srcShow = $srcVal === '' ? rtrim(str_replace('\\', '/', ROOT_PATH), '/') . '/software' : $srcVal;
                $srcReal = realpath($srcShow);
                ?>
                <p class="help-block" style="margin:2px 0 0;color:<?php echo $srcReal === false ? '#c0392b' : '#27ae60'; ?>">
                    当前实际读取：<code><?php echo h(str_replace('\\', '/', $srcShow)); ?></code>
                    —— <?php echo $srcReal === false ? '目录不存在（下载会提示安装包未就绪，请检查路径）' : '目录存在'; ?>
                </p>
            </div>

            <hr />
            </div><!-- /tab-set -->

            <div class="tab-panel fade in" id="tab-update">
            <h4 style="margin:10px 0 4px">下载 / 更新常量（zd_config 同名字段）</h4>
            <p class="help-block" style="color:#888;margin:0 0 10px">
                软件服务器 = <code>Downloadlink</code>（客户端软件下载地址常量）；更新服务器 = <code>UpdateDownloadLink</code>（更新包下载地址常量）；
                以下为其余下载相关常量，之前没有设置位置，现已补齐。
            </p>
            <div class="form-group">
                <label for="Forcedupdate">强制更新</label>
                <select class="form-control" id="Forcedupdate" name="Forcedupdate" style="max-width:180px">
                    <?php $fv = (int)$dou->SInfo('Forcedupdate'); ?>
                    <option value="0"<?php echo $fv === 0 ? ' selected' : ''; ?>>否</option>
                    <option value="1"<?php echo $fv === 1 ? ' selected' : ''; ?>>是</option>
                </select>
            </div>
            <div class="form-group">
                <label for="Updatetime">更新时间</label>
                <input type="text" class="form-control" id="Updatetime" name="Updatetime" size="50" placeholder="例如 2026-11-15" value="<?php echo h((string)$dou->SInfo('Updatetime')); ?>">
            </div>
            <div class="form-group">
                <label for="Updatecontent">更新内容</label>
                <textarea class="form-control" id="Updatecontent" name="Updatecontent" cols="50" rows="4"><?php echo h((string)$dou->SInfo('Updatecontent')); ?></textarea>
            </div>
            </div><!-- /tab-update -->

            <div class="tab-panel fade in" id="tab-mobile">
            <div class="form-group">
                <label for="Mobile_MainVersion">手机端主版本号</label>
                <input type="text" class="form-control" id="Mobile_MainVersion" name="Mobile_MainVersion" size="50" value="<?php echo h((string)$dou->SInfo('Mobile_MainVersion')); ?>">
            </div>
            <div class="form-group">
                <label for="Mobile_SecondVersion">手机端子版本号</label>
                <input type="text" class="form-control" id="Mobile_SecondVersion" name="Mobile_SecondVersion" size="50" value="<?php echo h((string)$dou->SInfo('Mobile_SecondVersion')); ?>">
            </div>
            <div class="form-group">
                <label for="Mobile_Downloadlink">手机端下载地址</label>
                <input type="text" class="form-control" id="Mobile_Downloadlink" name="Mobile_Downloadlink" size="50" placeholder="http(s):// 或站内绝对路径" value="<?php echo h((string)$dou->SInfo('Mobile_Downloadlink')); ?>">
            </div>
            </div><!-- /tab-mobile -->

            <div class="tab-panel fade in" id="tab-auth">
            <div class="form-group">
                <label for="LicenseAgreement">许可协议</label>
                <textarea class="form-control" id="LicenseAgreement" name="LicenseAgreement" cols="50" rows="4"><?php echo h((string)$dou->SInfo('LicenseAgreement')); ?></textarea>
            </div>
            <div class="form-group">
                <label for="PrivacyPolicy">隐私政策</label>
                <textarea class="form-control" id="PrivacyPolicy" name="PrivacyPolicy" cols="50" rows="4"><?php echo h((string)$dou->SInfo('PrivacyPolicy')); ?></textarea>
            </div>
            <div class="form-group">
                <label for="ClientVerification">客户端验证</label>
                <select class="form-control" id="ClientVerification" name="ClientVerification" style="max-width:180px">
                    <?php $cv = (int)$dou->SInfo('ClientVerification'); ?>
                    <option value="0"<?php echo $cv === 0 ? ' selected' : ''; ?>>关闭</option>
                    <option value="1"<?php echo $cv === 1 ? ' selected' : ''; ?>>开启</option>
                </select>
            </div>
            <div class="form-group">
                <label for="ClientVerificationType">验证类型</label>
                <input type="text" class="form-control" id="ClientVerificationType" name="ClientVerificationType" size="50" value="<?php echo h((string)$dou->SInfo('ClientVerificationType')); ?>">
            </div>
            <div class="form-group">
                <label for="ClientVerificationData">验证数据</label>
                <textarea class="form-control" id="ClientVerificationData" name="ClientVerificationData" cols="50" rows="3"><?php echo h((string)$dou->SInfo('ClientVerificationData')); ?></textarea>
            </div>
            <div class="form-group">
                <label for="ClientVerificationVersion">验证版本</label>
                <input type="text" class="form-control" id="ClientVerificationVersion" name="ClientVerificationVersion" size="50" value="<?php echo h((string)$dou->SInfo('ClientVerificationVersion')); ?>">
            </div>
            <div class="form-group">
                <label for="ipFirewall_Control">IP 防火墙</label>
                <select class="form-control" id="ipFirewall_Control" name="ipFirewall_Control" style="max-width:180px">
                    <?php $ipc = (int)$dou->SInfo('ipFirewall_Control'); ?>
                    <option value="0"<?php echo $ipc === 0 ? ' selected' : ''; ?>>关闭</option>
                    <option value="1"<?php echo $ipc === 1 ? ' selected' : ''; ?>>开启</option>
                </select>
            </div>
            <div class="form-group">
                <label for="ipFirewall_Mode">防火墙模式</label>
                <input type="text" class="form-control" id="ipFirewall_Mode" name="ipFirewall_Mode" size="50" placeholder="原模板 int 值，如 0 黑名单 / 1 白名单" value="<?php echo h((string)$dou->SInfo('ipFirewall_Mode')); ?>">
            </div>
            </div><!-- /tab-auth -->

            <div class="tab-panel fade in" id="tab-logo">
            <div class="form-group">
                <label for="logo">软件Logo<br />(即时生效)</label>
                <input id="fileupload" type="file" name="mypic" class="form-control">
                <div class="progress" style="display:none;position:relative;top:5px;height:18px"><span class="bar"></span><span class="percent">0%</span></div>
                <div id="showimg"><iframe src="system/imgview.php?m=logosetting" style="width:100px;height:100px;border:0"></iframe></div>
                <div class="files"></div>
            </div>
            <div><button class="btn btn-primary btn-sm waves-effect waves-light" type="submit" style="margin-top:30px;">提交</button></div>
        </form>
        </div><!-- /tab-logo -->

    <!-- ============ 前台显示（本系统前台模板参数） ============ -->
    <div class="tab-panel fade in <?php echo $smFrontTab ? 'active' : ''; ?>" id="tab-front">
        <form method="post" class="form-x" action="index.php?/software/smsetting">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" value="tab-front" name="Tab">
            <div class="form-group">
                <label for="sm_title">站点标题</label>
                <input type="text" class="form-control" id="sm_title" name="sm_title"
                       placeholder="留空则使用系统设置里的 corp" value="<?php echo h($curTitle); ?>">
            </div>
            <div class="form-group">
                <label for="sm_subtitle">副标题</label>
                <input type="text" class="form-control" id="sm_subtitle" name="sm_subtitle"
                       placeholder="例如：软件下载中心" value="<?php echo h($curSubtitle); ?>">
            </div>
            <div class="form-group">
                <label for="sm_bottom">底部版权</label>
                <input type="text" class="form-control" id="sm_bottom" name="sm_bottom"
                       placeholder="留空则使用系统设置里的 bottom" value="<?php echo h($curBottom); ?>">
            </div>
            <div class="form-group">
                <label for="sm_pagesize">每页显示数量</label>
                <input type="number" class="form-control" id="sm_pagesize" name="sm_pagesize"
                       min="1" max="200" style="max-width:180px" value="<?php echo h($curPagesize); ?>">
                <p class="help-block" style="color:#888;margin:4px 0 0">1 – 200，默认取系统设置的分页数。</p>
            </div>
            <div class="form-group">
                <label for="sm_android_url">手机端客户端下载地址</label>
                <input type="text" class="form-control" id="sm_android_url" name="sm_android_url"
                       placeholder="http(s):// 或站内绝对路径，留空则按钮不跳转"
                       value="<?php echo h($curAndroid); ?>">
            </div>
            <div><button class="btn btn-primary btn-sm waves-effect waves-light" type="submit" style="margin-top:30px;">提交</button></div>
        </form>
    </div>
</div><!-- /myTabContent -->

<form method="post" action="system/reset.php" onsubmit="return confirm('系统重置会清空软件、分类、反馈与配置数据（含网站 Logo），且不可恢复，确定继续？');">
    <?php echo sm_csrf_field(); ?>
    <div class="form-group">
        <label>系统重置 &nbsp;&nbsp;&nbsp;</label>
        <button class="btn btn-warning btn-sm waves-effect waves-light" type="submit">立即重置</button>
    </div>
</form>
</div>
