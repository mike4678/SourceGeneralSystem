<?php
/* ----------------------------------------------------
 * 音乐站 · 站点设置
 * 前台文案、配色、SEO、页脚、关于页都在这里配置（music_*）。
 * ---------------------------------------------------- */
require __DIR__ . '/_musiccommon9.inc.php';

$notice     = '';
$noticeType = 'success';
$errors     = array();

/* 评论设置：违禁词 + 新评论审核，独立于站点设置各选项夹的字段保存 */
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['act']) && $_POST['act'] === 'save_comment_settings') {
    if (!sm_csrf_ok()) {
        $notice     = '请求已过期（CSRF 校验失败），请刷新页面后重试。';
        $noticeType = 'danger';
    } else {
        $banned = isset($_POST['music_comment_banned']) ? (string)$_POST['music_comment_banned'] : '';
        $banned = trim(str_replace(array("\r\n", "\r"), "\n", $banned));
        $banned = music_txt($banned, 2000);
        $audit  = !empty($_POST['music_comment_audit']) ? '1' : '0';
        $ok1 = music_set_setting($dou, 'music_comment_banned', $banned);
        $ok2 = music_set_setting($dou, 'music_comment_audit', $audit);
        $notice = ($ok1 && $ok2) ? '评论设置已保存。' : '保存失败，请检查数据库权限。';
        $noticeType = ($ok1 && $ok2) ? 'success' : 'danger';
        $dou->OpLog('修改音乐评论设置', '违禁词 ' . count($music->commentBannedWords()) . ' 个，审核=' . $audit, ($ok1 && $ok2) ? '成功' : '失败');
    }
}

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['Tab'])) {
    if (!sm_csrf_ok()) {
        $notice     = '请求已过期（CSRF 校验失败），请刷新页面后重试。';
        $noticeType = 'danger';
    } else {
        $defs = array(
            'music_title'              => array('len' => 60),
            'music_page_title'         => array('len' => 120),
            'music_subtitle'           => array('len' => 120),
            'music_logo_text'          => array('len' => 4),
            'music_logo_url'           => array('len' => 255, 'mode' => 'media'),
            'music_favicon'            => array('len' => 255, 'mode' => 'media'),
            'music_keywords'           => array('len' => 200),
            'music_description'        => array('len' => 300, 'multi' => true),
            'music_search_placeholder' => array('len' => 60),
            'music_hot_words'          => array('len' => 600, 'multi' => true, 'mode' => 'words'),
            'music_theme'              => array('len' => 7, 'mode' => 'hex'),
            'music_css'                => array('len' => 8000, 'multi' => true, 'mode' => 'css'),
            'music_ffmpeg'             => array('len' => 255),
            'music_bottom'             => array('len' => 200),
            'music_icp'                => array('len' => 80),
            'music_police'             => array('len' => 80),
            'music_contact'            => array('len' => 120),
            'music_stats'              => array('len' => 6000, 'multi' => true, 'mode' => 'html'),
            'music_about'              => array('len' => 6000, 'multi' => true),
        );
        $labels = array(
            'music_logo_url' => 'Logo 地址', 'music_favicon' => 'Favicon 地址',
            'music_hot_words' => '热搜词', 'music_theme' => '主色',
        );

        $ok = true;
        foreach ($defs as $key => $def) {
            if (!isset($_POST[$key])) {
                continue;
            }
            $val = (string)$_POST[$key];
            $label = isset($labels[$key]) ? $labels[$key] : $key;
            $val = !empty($def['multi']) ? trim(str_replace("\r\n", "\n", $val)) : trim($val);
            $val = music_txt($val, $def['len']);
            $mode = isset($def['mode']) ? $def['mode'] : '';

            if ($mode === 'media' && $val !== '') {
                if (music_media_path($val) === '') {
                    $errors[] = $label . '不是合法地址';
                    continue;
                }
            } elseif ($mode === 'hex' && $val !== '') {
                if (!preg_match('/^#[0-9a-fA-F]{3,6}$/', $val)) {
                    $errors[] = $label . '需为 #RRGGBB 格式';
                    continue;
                }
            } elseif ($mode === 'css') {
                $val = str_ireplace(array('</style', '<script', '<?'), '', $val);
            } elseif ($mode === 'html') {
                $val = str_ireplace(array('<script src="//', '<script src="https://'), array('<script src="//', '<script src="https://'), $val);
            } elseif ($mode === 'words') {
                $val = preg_replace('/[|,，]/u', "\n", $val);
            }

            if (!music_set_setting($dou, $key, $val)) {
                $ok = false;
            }
        }

        if (isset($_POST['Tab']) && $_POST['Tab'] === 'tab-music-base') {
            $download = !empty($_POST['music_download']) ? '1' : '0';
            if (!music_set_setting($dou, 'music_download', $download)) {
                $ok = false;
            }
        }

        $dou->OpLog('修改音乐站设置', isset($_POST['Tab']) ? (string)$_POST['Tab'] : '', empty($errors) && $ok ? '成功' : '失败');
        if (!empty($errors)) {
            $notice     = implode('；', $errors) . '。以上项目未保存，其它项目已保存。';
            $noticeType = 'warning';
        } else {
            $notice     = $ok ? '设置已保存。' : '保存失败，请检查数据库权限。';
            $noticeType = $ok ? 'success' : 'danger';
        }
    }
}

$keys = array(
    'music_title', 'music_page_title', 'music_subtitle', 'music_logo_text', 'music_logo_url', 'music_favicon',
    'music_keywords', 'music_description', 'music_search_placeholder', 'music_hot_words',
    'music_theme', 'music_css', 'music_ffmpeg',
    'music_bottom', 'music_icp', 'music_police', 'music_contact', 'music_stats', 'music_about', 'music_download',
);
$cur = array();
foreach ($keys as $k) {
    $cur[$k] = music_val($dou, $k, '');
}
if ($cur['music_page_title'] === '') { $cur['music_page_title'] = '{title} - 在线音乐'; }
if ($cur['music_theme'] === '')      { $cur['music_theme'] = '#31c27c'; }
if ($cur['music_hot_words'] === '')  { $cur['music_hot_words'] = "周杰伦\n华语流行\n轻音乐\n夜晚\n通勤"; }

$activeTab = isset($_GET['tab']) ? (string)$_GET['tab'] : '';
if ($activeTab === '' && isset($_POST['Tab'])) {
    $activeTab = (string)$_POST['Tab'];
}
if ($activeTab === '') {
    $activeTab = 'tab-music-base';
}
$tabs = array('tab-music-base', 'tab-music-look', 'tab-music-foot', 'tab-music-about', 'tab-music-comment');
if (!in_array($activeTab, $tabs, true)) {
    $activeTab = 'tab-music-base';
}

$tablesOk = $music->tableExists('zd_music_track');

$commentBanned = (string)$music->setting('music_comment_banned', '');
$commentAudit  = (string)$music->setting('music_comment_audit', '0') === '1';

$data = array(
    "TabName" => array("TabName" => "音乐站设置"),
    array("Name" => "基本设置", "tab" => 'tab-music-base', "active" => $activeTab === 'tab-music-base' ? 'active' : ''),
    array("Name" => "外观设置", "tab" => 'tab-music-look', "active" => $activeTab === 'tab-music-look' ? 'active' : ''),
    array("Name" => "页脚与代码", "tab" => 'tab-music-foot', "active" => $activeTab === 'tab-music-foot' ? 'active' : ''),
    array("Name" => "关于页", "tab" => 'tab-music-about', "active" => $activeTab === 'tab-music-about' ? 'active' : ''),
    array("Name" => "评论设置", "tab" => 'tab-music-comment', "active" => $activeTab === 'tab-music-comment' ? 'active' : ''),
);
$dou->FormCreate($data);
?>
<?php if ($notice !== ''): ?>
<div class="alert alert-<?php echo h($noticeType); ?>"><?php echo h($notice); ?></div>
<?php endif; ?>
<?php if (!$tablesOk): ?>
<div class="alert alert-warning">
    数据表 <code>zd_music_track</code> 不存在，前台会显示空内容。
    请在「系统 → 模板管理」重新安装 qqmusic 模板（安装时自动执行 install.sql）。
</div>
<?php endif; ?>

<div class="tab-content" id="musicTabContent">
    <br />

    <!-- ============ 基本设置 ============ -->
    <div class="tab-panel fade in <?php echo $activeTab === 'tab-music-base' ? 'active' : ''; ?>" id="tab-music-base">
        <form method="post" class="form-x" action="index.php?/music/musicinfo&tab=tab-music-base">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" value="tab-music-base" name="Tab">

            <div class="form-group">
                <label for="music_title">站点名称</label>
                <input type="text" class="form-control" id="music_title" name="music_title"
                       placeholder="留空则使用系统设置里的 corp" value="<?php echo h($cur['music_title']); ?>">
            </div>
            <div class="form-group">
                <label for="music_page_title">浏览器标题</label>
                <input type="text" class="form-control" id="music_page_title" name="music_page_title" value="<?php echo h($cur['music_page_title']); ?>">
                <p class="help-block" style="color:#888;margin:4px 0 0">支持变量：<code>{title}</code> 站点名称、<code>{subtitle}</code> 副标题</p>
            </div>
            <div class="form-group">
                <label for="music_subtitle">副标题</label>
                <input type="text" class="form-control" id="music_subtitle" name="music_subtitle"
                       placeholder="例如：发现好音乐 · 听见每一天" value="<?php echo h($cur['music_subtitle']); ?>">
            </div>
            <div class="form-group">
                <label for="music_logo_text">Logo 文字</label>
                <input type="text" class="form-control" id="music_logo_text" name="music_logo_text" maxlength="4"
                       placeholder="留空取站点名前两个字" value="<?php echo h($cur['music_logo_text']); ?>">
            </div>
            <div class="form-group">
                <label for="music_logo_url">Logo 图片地址</label>
                <input type="text" class="form-control" id="music_logo_url" name="music_logo_url"
                       placeholder="https://… 或 static/media/…；留空用文字 Logo" value="<?php echo h($cur['music_logo_url']); ?>">
            </div>
            <div class="form-group">
                <label for="music_favicon">Favicon 地址</label>
                <input type="text" class="form-control" id="music_favicon" name="music_favicon"
                       placeholder="留空使用模板自带图标" value="<?php echo h($cur['music_favicon']); ?>">
            </div>
            <div class="form-group">
                <label for="music_keywords">SEO 关键词</label>
                <input type="text" class="form-control" id="music_keywords" name="music_keywords"
                       placeholder="音乐,在线音乐,歌单,试听" value="<?php echo h($cur['music_keywords']); ?>">
            </div>
            <div class="form-group">
                <label for="music_description">SEO 描述</label>
                <textarea class="form-control" id="music_description" name="music_description" rows="2"><?php echo h($cur['music_description']); ?></textarea>
            </div>
            <div class="form-group">
                <label for="music_search_placeholder">搜索框提示文字</label>
                <input type="text" class="form-control" id="music_search_placeholder" name="music_search_placeholder"
                       placeholder="搜索歌曲、歌手、专辑、歌单" value="<?php echo h($cur['music_search_placeholder']); ?>">
            </div>
            <div class="form-group">
                <label for="music_hot_words">首页热搜词</label>
                <textarea class="form-control" id="music_hot_words" name="music_hot_words" rows="5"><?php echo h($cur['music_hot_words']); ?></textarea>
                <p class="help-block" style="color:#888;margin:4px 0 0">每行一个，显示在首页轮播下方，点击进入搜索结果。</p>
            </div>
            <div class="form-group">
                <label>歌曲下载</label>
                <label style="display:block;font-weight:400;margin:0">
                    <input type="checkbox" name="music_download" value="1"<?php echo $cur['music_download'] === '1' ? ' checked' : ''; ?>>
                    允许访客下载歌曲（关闭后前台不显示下载按钮，下载接口也会拒绝）
                </label>
            </div>
            <div><button class="btn btn-primary btn-sm waves-effect waves-light" type="submit" style="margin-top:20px;">提交</button></div>
        </form>
    </div>

    <!-- ============ 外观设置 ============ -->
    <div class="tab-panel fade in <?php echo $activeTab === 'tab-music-look' ? 'active' : ''; ?>" id="tab-music-look">
        <form method="post" class="form-x" action="index.php?/music/musicinfo&tab=tab-music-look">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" value="tab-music-look" name="Tab">

            <div class="form-group">
                <label for="music_theme">主题主色</label>
                <input type="text" class="form-control" id="music_theme" name="music_theme" style="max-width:200px"
                       placeholder="#31c27c" value="<?php echo h($cur['music_theme']); ?>">
                <p class="help-block" style="color:#888;margin:4px 0 0">QQ 音乐默认绿色 <code>#31c27c</code>，可换成任意 <code>#RRGGBB</code>。</p>
            </div>
            <div class="form-group">
                <label for="music_css">自定义 CSS</label>
                <textarea class="form-control" id="music_css" name="music_css" rows="8" placeholder=".qm-sec-h h2{font-size:24px}"><?php echo h($cur['music_css']); ?></textarea>
                <p class="help-block" style="color:#888;margin:4px 0 0">会输出到前台 <code>&lt;style&gt;</code> 内，不要写 <code>&lt;script&gt;</code>。</p>
            </div>
            <div class="form-group">
                <label for="music_ffmpeg">ffmpeg 路径（音频转码）</label>
                <input type="text" class="form-control" id="music_ffmpeg" name="music_ffmpeg" style="max-width:520px"
                       placeholder="留空自动查找，如 C:\ffmpeg\bin\ffmpeg.exe" value="<?php echo h($cur['music_ffmpeg']); ?>">
                <p class="help-block" style="color:#888;margin:4px 0 0">
                    wma / ape / amr 等浏览器不能直接播放的格式，上传时用 ffmpeg 自动转成 mp3。
                    留空时依次查找：站点 <code>kernl/bin/ffmpeg.exe</code>、<code>C:\ffmpeg\bin\ffmpeg.exe</code>、系统 PATH。
                    当前状态：<?php echo music_ffmpeg() !== '' ? '<b style="color:#31c27c">已找到 ' . h(music_ffmpeg()) . '</b>' : '<b style="color:#e64340">未找到（仅 mp3/wav/flac/ogg/m4a 可直接上传）</b>'; ?>
                </p>
            </div>
            <div><button class="btn btn-primary btn-sm waves-effect waves-light" type="submit" style="margin-top:20px;">提交</button></div>
        </form>
    </div>

    <!-- ============ 页脚与代码 ============ -->
    <div class="tab-panel fade in <?php echo $activeTab === 'tab-music-foot' ? 'active' : ''; ?>" id="tab-music-foot">
        <form method="post" class="form-x" action="index.php?/music/musicinfo&tab=tab-music-foot">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" value="tab-music-foot" name="Tab">

            <div class="form-group">
                <label for="music_bottom">底部版权文字</label>
                <input type="text" class="form-control" id="music_bottom" name="music_bottom"
                       placeholder="留空使用系统 bottom" value="<?php echo h($cur['music_bottom']); ?>">
            </div>
            <div class="form-group">
                <label for="music_icp">ICP 备案号</label>
                <input type="text" class="form-control" id="music_icp" name="music_icp" placeholder="桂ICP备xxxxxxxx号" value="<?php echo h($cur['music_icp']); ?>">
            </div>
            <div class="form-group">
                <label for="music_police">公安备案号</label>
                <input type="text" class="form-control" id="music_police" name="music_police" placeholder="桂公网安备 xxxxxxxxx号" value="<?php echo h($cur['music_police']); ?>">
            </div>
            <div class="form-group">
                <label for="music_contact">联系邮箱</label>
                <input type="text" class="form-control" id="music_contact" name="music_contact" placeholder="hi@example.com" value="<?php echo h($cur['music_contact']); ?>">
            </div>
            <div class="form-group">
                <label for="music_stats">统计 / 第三方代码</label>
                <textarea class="form-control" id="music_stats" name="music_stats" rows="6" placeholder="原样输出到页面底部"><?php echo h($cur['music_stats']); ?></textarea>
                <p class="help-block" style="color:#888;margin:4px 0 0">仅管理员可编辑，请只粘贴可信代码。</p>
            </div>
            <div><button class="btn btn-primary btn-sm waves-effect waves-light" type="submit" style="margin-top:20px;">提交</button></div>
        </form>
    </div>

    <!-- ============ 关于页 ============ -->
    <div class="tab-panel fade in <?php echo $activeTab === 'tab-music-about' ? 'active' : ''; ?>" id="tab-music-about">
        <form method="post" class="form-x" action="index.php?/music/musicinfo&tab=tab-music-about">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" value="tab-music-about" name="Tab">

            <div class="form-group">
                <label for="music_about">关于本站正文</label>
                <textarea class="form-control" id="music_about" name="music_about" rows="12"><?php echo h($cur['music_about']); ?></textarea>
                <p class="help-block" style="color:#888;margin:4px 0 0">纯文本，换行会保留。留空显示默认说明。</p>
            </div>
            <div><button class="btn btn-primary btn-sm waves-effect waves-light" type="submit" style="margin-top:20px;">提交</button></div>
        </form>
    </div>

    <!-- ============ 评论设置 ============ -->
    <div class="tab-panel fade in <?php echo $activeTab === 'tab-music-comment' ? 'active' : ''; ?>" id="tab-music-comment">
        <form method="post" class="form-x" action="index.php?/music/musicinfo&tab=tab-music-comment">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" name="act" value="save_comment_settings">

            <div class="form-group">
                <label for="music_comment_banned">评论违禁词</label>
                <textarea class="form-control" id="music_comment_banned" name="music_comment_banned" rows="8"
                          placeholder="每行一个；也支持中英文逗号、顿号、分号分隔。例如：&#10;广告词&#10;联系方式"><?php echo h($commentBanned); ?></textarea>
                <p class="help-block" style="color:#888;margin:4px 0 0">
                    前台提交评论时，昵称和评论内容会一起检查；命中任意一个词就拒绝提交，不区分大小写。
                    当前生效 <b><?php echo count($music->commentBannedWords()); ?></b> 个词。
                </p>
            </div>
            <div class="form-group">
                <label style="font-weight:normal">
                    <input type="checkbox" name="music_comment_audit" value="1"<?php echo $commentAudit ? ' checked' : ''; ?>>
                    新评论需要审核后显示
                </label>
                <p class="help-block" style="color:#888;margin:4px 0 0">
                    勾选后，新评论进入「评论管理 → 待审核」，点「通过」才会在前台展示；不勾选则直接显示。
                </p>
            </div>
            <div><button class="btn btn-primary btn-sm waves-effect waves-light" type="submit" style="margin-top:20px;">保存评论设置</button></div>
        </form>
    </div>
</div>
</div>
