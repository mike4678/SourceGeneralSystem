<?php
/* ----------------------------------------------------
 * 网址导航 · 站点设置
 * 所有前台文案与链接都在这里配置，写入 zd_system_setting（nav_ 前缀）。
 * ---------------------------------------------------- */
require __DIR__ . '/_navcommon.inc.php';

$notice     = '';
$noticeType = 'success';
$errors     = array();

/* ---------------- 保存 ---------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['Tab'])) {
    if (!sm_csrf_ok()) {
        $notice     = '请求已过期（CSRF 校验失败），请刷新页面后重试。';
        $noticeType = 'danger';
    } else {
        $defs = array(
            /* 基本 */
            'nav_title'              => array('len' => 60),
            'nav_page_title'         => array('len' => 120),
            'nav_subtitle'           => array('len' => 120),
            'nav_eyebrow'            => array('len' => 40),
            'nav_notice'             => array('len' => 300, 'multi' => true),
            'nav_logo_text'          => array('len' => 4),
            'nav_logo_url'           => array('len' => 255, 'mode' => 'url'),
            'nav_favicon'            => array('len' => 255, 'mode' => 'url'),
            'nav_keywords'           => array('len' => 200),
            'nav_description'        => array('len' => 300, 'multi' => true),
            'nav_top_links'          => array('len' => 2000, 'multi' => true, 'mode' => 'pairs'),
            /* 搜索 */
            'nav_show_search'        => array('len' => 1, 'mode' => 'switch'),
            'nav_search_placeholder' => array('len' => 60),
            'nav_search_engines'     => array('len' => 2000, 'multi' => true, 'mode' => 'engines'),
            'nav_search_default'     => array('len' => 30),
            'nav_hot_words'          => array('len' => 1000, 'multi' => true, 'mode' => 'words'),
            'nav_hot_title'          => array('len' => 30),
            /* 外观 */
            'nav_theme'              => array('len' => 7, 'mode' => 'hex'),
            'nav_css'                => array('len' => 8000, 'multi' => true, 'mode' => 'css'),
            /* 页脚 */
            'nav_bottom'             => array('len' => 200),
            'nav_icp'                => array('len' => 80),
            'nav_police'             => array('len' => 80),
            'nav_contact'            => array('len' => 120),
            'nav_footer_links'       => array('len' => 2000, 'multi' => true, 'mode' => 'pairs'),
            'nav_stats'              => array('len' => 6000, 'multi' => true, 'mode' => 'html'),
            /* 关于 */
            'nav_about'              => array('len' => 6000, 'multi' => true),
        );
        $labels = array(
            'nav_logo_url' => 'Logo 地址', 'nav_favicon' => 'Favicon 地址',
            'nav_top_links' => '顶部导航链接', 'nav_footer_links' => '页脚链接',
            'nav_search_engines' => '搜索引擎列表', 'nav_hot_words' => '热搜词',
        );

        $ok = true;
        foreach ($defs as $key => $def) {
            if (!isset($_POST[$key])) {
                continue;
            }
            $val = (string)$_POST[$key];
            $label = isset($labels[$key]) ? $labels[$key] : $key;
            $val = $def['multi'] ? trim(str_replace("\r\n", "\n", $val)) : trim($val);
            $val = nav_txt($val, $def['len']);
            $mode = isset($def['mode']) ? $def['mode'] : '';

            if ($mode === 'url' && $val !== '') {
                if (nav_url_ok($val) === '') {
                    $errors[] = $label . '不是合法地址（需 http/https 或以 / 开头的站内路径）';
                    continue;
                }
            } elseif ($mode === 'hex' && $val !== '') {
                if (!preg_match('/^#[0-9a-fA-F]{3,6}$/', $val)) {
                    $errors[] = $label . '需为 #RRGGBB 格式的颜色值';
                    continue;
                }
            } elseif ($mode === 'css') {
                $val = str_ireplace(array('</style', '<script', '<?'), '', $val);
            } elseif ($mode === 'switch') {
                $val = ($val === '1') ? '1' : '0';
            } elseif ($mode === 'pairs') {
                $bad = 0;
                foreach (preg_split('/\n/', $val) as $line) {
                    $line = trim($line);
                    if ($line === '') {
                        continue;
                    }
                    $parts = explode('|', $line, 2);
                    if (count($parts) < 2 || trim($parts[0]) === '' || nav_url_ok(trim($parts[1])) === '') {
                        $bad++;
                    }
                }
                if ($bad > 0) {
                    $errors[] = $label . '有 ' . $bad . ' 行格式不正确，应为“名称|地址”';
                    continue;
                }
            } elseif ($mode === 'engines') {
                $bad = 0;
                foreach (preg_split('/\n/', $val) as $line) {
                    $line = trim($line);
                    if ($line === '') {
                        continue;
                    }
                    $parts = explode('|', $line, 2);
                    if (count($parts) < 2 || trim($parts[0]) === '' || !preg_match('#^https?://#i', trim($parts[1]))) {
                        $bad++;
                    }
                }
                if ($bad > 0) {
                    $errors[] = $label . '有 ' . $bad . ' 行格式不正确，应为“名称|https://…/search?wd={q}”';
                    continue;
                }
            }

            if (!nav_set_setting($dou, $key, $val)) {
                $ok = false;
            }
        }

        $dou->OpLog('修改网址导航设置', isset($_POST['Tab']) ? (string)$_POST['Tab'] : '', empty($errors) && $ok ? '成功' : '失败');
        if (!empty($errors)) {
            $notice     = implode('；', $errors) . '。以上项目未保存，其它项目已保存。';
            $noticeType = 'warning';
        } else {
            $notice     = $ok ? '站点设置已保存。' : '保存失败，请检查数据库权限。';
            $noticeType = $ok ? 'success' : 'danger';
        }
    }
}

/* ---------------- 当前值 ---------------- */
$cur = array();
foreach (array(
    'nav_title', 'nav_page_title', 'nav_subtitle', 'nav_eyebrow', 'nav_notice', 'nav_logo_text',
    'nav_logo_url', 'nav_favicon', 'nav_keywords', 'nav_description', 'nav_top_links',
    'nav_show_search', 'nav_search_placeholder', 'nav_search_engines', 'nav_search_default', 'nav_hot_words', 'nav_hot_title',
    'nav_theme', 'nav_css',
    'nav_bottom', 'nav_icp', 'nav_police', 'nav_contact', 'nav_footer_links', 'nav_stats', 'nav_about',
) as $k) {
    $cur[$k] = nav_val($dou, $k, '');
}
if ($cur['nav_show_search'] === '') { $cur['nav_show_search'] = '1'; }
if ($cur['nav_theme'] === '')      { $cur['nav_theme'] = '#0b6cff'; }
if ($cur['nav_hot_title'] === '')   { $cur['nav_hot_title'] = '热门推荐'; }
if ($cur['nav_page_title'] === '') { $cur['nav_page_title'] = '{title} - 网址导航'; }
if ($cur['nav_top_links'] === '') {
    $cur['nav_top_links'] = "首页|/\n关于本站|{tpl}/about.php";
}
if ($cur['nav_search_engines'] === '') {
    $cur['nav_search_engines'] = "百度|https://www.baidu.com/s?wd={q}\n必应|https://cn.bing.com/search?q={q}\n谷歌|https://www.google.com/search?q={q}\n搜狗|https://www.sogou.com/web?query={q}";
}

$activeTab = isset($_GET['tab']) ? (string)$_GET['tab'] : '';
if ($activeTab === '' && isset($_POST['Tab'])) {
    $activeTab = (string)$_POST['Tab'];
}
if ($activeTab === '') {
    $activeTab = 'tab-nav-base';
}
$tabs = array('tab-nav-base', 'tab-nav-search', 'tab-nav-look', 'tab-nav-foot', 'tab-nav-about');
if (!in_array($activeTab, $tabs, true)) {
    $activeTab = 'tab-nav-base';
}

$tablesOk = $nav->tableExists('zd_nav_category') && $nav->tableExists('zd_nav_link');

$data = array(
    "TabName" => array("TabName" => "网址导航设置"),
    array("Name" => "基本设置", "tab" => 'tab-nav-base',   "active" => $activeTab === 'tab-nav-base' ? 'active' : ''),
    array("Name" => "搜索设置", "tab" => 'tab-nav-search', "active" => $activeTab === 'tab-nav-search' ? 'active' : ''),
    array("Name" => "外观设置", "tab" => 'tab-nav-look',   "active" => $activeTab === 'tab-nav-look' ? 'active' : ''),
    array("Name" => "页脚与代码", "tab" => 'tab-nav-foot', "active" => $activeTab === 'tab-nav-foot' ? 'active' : ''),
    array("Name" => "关于页", "tab" => 'tab-nav-about',    "active" => $activeTab === 'tab-nav-about' ? 'active' : ''),
);
$dou->FormCreate($data);
?>
<?php if ($notice !== ''): ?>
<div class="alert alert-<?php echo h($noticeType); ?>"><?php echo h($notice); ?></div>
<?php endif; ?>
<?php if (!$tablesOk): ?>
<div class="alert alert-warning">
    数据表 <code>zd_nav_category</code> / <code>zd_nav_link</code> 不存在，前台会显示空导航。
    请在「系统 → 模板管理」重新安装 wangzhidaohang 模板（安装时自动执行 install.sql）。
</div>
<?php endif; ?>

<div class="tab-content" id="myTabContent">
    <br />

    <!-- ============ 基本设置 ============ -->
    <div class="tab-panel fade in <?php echo $activeTab === 'tab-nav-base' ? 'active' : ''; ?>" id="tab-nav-base">
        <form method="post" class="form-x" action="index.php?/nav/navinfo&tab=tab-nav-base">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" value="tab-nav-base" name="Tab">

            <div class="form-group">
                <label for="nav_title">站点名称</label>
                <input type="text" class="form-control" id="nav_title" name="nav_title"
                       placeholder="留空则使用系统设置里的 corp" value="<?php echo h($cur['nav_title']); ?>">
            </div>
            <div class="form-group">
                <label for="nav_page_title">浏览器标题</label>
                <input type="text" class="form-control" id="nav_page_title" name="nav_page_title"
                       value="<?php echo h($cur['nav_page_title']); ?>">
                <p class="help-block" style="color:#888;margin:4px 0 0">支持变量：<code>{title}</code> 站点名称、<code>{subtitle}</code> 副标题</p>
            </div>
            <div class="form-group">
                <label for="nav_subtitle">副标题</label>
                <input type="text" class="form-control" id="nav_subtitle" name="nav_subtitle"
                       placeholder="例如：精选优质网址 · 上网从这里开始" value="<?php echo h($cur['nav_subtitle']); ?>">
            </div>
            <div class="form-group">
                <label for="nav_eyebrow">标题上方小字</label>
                <input type="text" class="form-control" id="nav_eyebrow" name="nav_eyebrow"
                       placeholder="例如：Web Directory" value="<?php echo h($cur['nav_eyebrow']); ?>">
            </div>
            <div class="form-group">
                <label for="nav_notice">顶部公告</label>
                <textarea class="form-control" id="nav_notice" name="nav_notice" rows="3"
                          placeholder="留空则不显示"><?php echo h($cur['nav_notice']); ?></textarea>
            </div>
            <div class="form-group">
                <label for="nav_logo_text">Logo 文字</label>
                <input type="text" class="form-control" id="nav_logo_text" name="nav_logo_text" maxlength="4"
                       placeholder="留空取站点名首字" value="<?php echo h($cur['nav_logo_text']); ?>">
            </div>
            <div class="form-group">
                <label for="nav_logo_url">Logo 图片地址</label>
                <input type="text" class="form-control" id="nav_logo_url" name="nav_logo_url"
                       placeholder="https://… 或 /template/wangzhidaohang/static/xxx.png；留空用文字 Logo"
                       value="<?php echo h($cur['nav_logo_url']); ?>">
            </div>
            <div class="form-group">
                <label for="nav_favicon">Favicon 地址</label>
                <input type="text" class="form-control" id="nav_favicon" name="nav_favicon"
                       placeholder="留空使用模板自带 /template/wangzhidaohang/static/favicon.ico"
                       value="<?php echo h($cur['nav_favicon']); ?>">
            </div>
            <div class="form-group">
                <label for="nav_keywords">SEO 关键词</label>
                <input type="text" class="form-control" id="nav_keywords" name="nav_keywords"
                       placeholder="网址导航,网址大全,上网导航" value="<?php echo h($cur['nav_keywords']); ?>">
            </div>
            <div class="form-group">
                <label for="nav_description">SEO 描述</label>
                <textarea class="form-control" id="nav_description" name="nav_description" rows="2"><?php echo h($cur['nav_description']); ?></textarea>
            </div>
            <div class="form-group">
                <label for="nav_top_links">顶部导航链接</label>
                <textarea class="form-control" id="nav_top_links" name="nav_top_links" rows="4"><?php echo h($cur['nav_top_links']); ?></textarea>
                <p class="help-block" style="color:#888;margin:4px 0 0">
                    每行一条，格式 <code>名称|地址</code>。地址可用 <code>{tpl}</code> 代表模板目录，例如
                    <code>关于本站|{tpl}/about.php</code>。留空则显示默认“首页 / 关于本站”。
                </p>
            </div>

            <div><button class="btn btn-primary btn-sm waves-effect waves-light" type="submit" style="margin-top:20px;">提交</button></div>
        </form>
    </div>

    <!-- ============ 搜索设置 ============ -->
    <div class="tab-panel fade in <?php echo $activeTab === 'tab-nav-search' ? 'active' : ''; ?>" id="tab-nav-search">
        <form method="post" class="form-x" action="index.php?/nav/navinfo&tab=tab-nav-search">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" value="tab-nav-search" name="Tab">

            <div class="form-group">
                <label for="nav_show_search">是否显示搜索框</label>
                <select class="form-control" id="nav_show_search" name="nav_show_search" style="max-width:220px">
                    <option value="1"<?php echo $cur['nav_show_search'] === '1' ? ' selected' : ''; ?>>显示</option>
                    <option value="0"<?php echo $cur['nav_show_search'] === '0' ? ' selected' : ''; ?>>隐藏</option>
                </select>
            </div>
            <div class="form-group">
                <label for="nav_search_placeholder">搜索框提示文字</label>
                <input type="text" class="form-control" id="nav_search_placeholder" name="nav_search_placeholder"
                       placeholder="输入关键词，一键搜索" value="<?php echo h($cur['nav_search_placeholder']); ?>">
            </div>
            <div class="form-group">
                <label for="nav_search_engines">搜索引擎列表</label>
                <textarea class="form-control" id="nav_search_engines" name="nav_search_engines" rows="6"><?php echo h($cur['nav_search_engines']); ?></textarea>
                <p class="help-block" style="color:#888;margin:4px 0 0">
                    每行一条，格式 <code>名称|搜索地址</code>，用 <code>{q}</code> 表示关键词，例如
                    <code>百度|https://www.baidu.com/s?wd={q}</code>。第一个为下拉默认值。
                </p>
            </div>
            <div class="form-group">
                <label for="nav_search_default">默认搜索引擎</label>
                <input type="text" class="form-control" id="nav_search_default" name="nav_search_default"
                       placeholder="填上面的名称，例如 百度；留空取第一项" value="<?php echo h($cur['nav_search_default']); ?>">
            </div>
            <div class="form-group">
                <label for="nav_hot_words">热搜词</label>
                <textarea class="form-control" id="nav_hot_words" name="nav_hot_words" rows="5"><?php echo h($cur['nav_hot_words']); ?></textarea>
                <p class="help-block" style="color:#888;margin:4px 0 0">
                    每行一条：只写词则点击后直接搜索；写 <code>词|https://…</code> 则跳转到指定地址。留空不显示。
                </p>
            </div>
            <div class="form-group">
                <label for="nav_hot_title">热搜标题</label>
                <input type="text" class="form-control" id="nav_hot_title" name="nav_hot_title" style="max-width:260px"
                       placeholder="热门推荐" value="<?php echo h($cur['nav_hot_title']); ?>">
                <p class="help-block" style="color:#888;margin:4px 0 0">热搜词区域的标题，必应风格下显示为卡片标题。</p>
            </div>

            <div><button class="btn btn-primary btn-sm waves-effect waves-light" type="submit" style="margin-top:20px;">提交</button></div>
        </form>
    </div>

    <!-- ============ 外观设置 ============ -->
    <div class="tab-panel fade in <?php echo $activeTab === 'tab-nav-look' ? 'active' : ''; ?>" id="tab-nav-look">
        <form method="post" class="form-x" action="index.php?/nav/navinfo&tab=tab-nav-look">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" value="tab-nav-look" name="Tab">

            <div class="form-group">
                <label for="nav_theme">主色</label>
                <input type="text" class="form-control" id="nav_theme" name="nav_theme" style="max-width:160px"
                       placeholder="#0b6cff" value="<?php echo h($cur['nav_theme']); ?>">
                <p class="help-block" style="color:#888;margin:4px 0 0">影响搜索按钮、卡片标题小竖条等强调色，格式 #RRGGBB</p>
            </div>
            <div class="form-group">
                <label for="nav_css">自定义 CSS</label>
                <textarea class="form-control" id="nav_css" name="nav_css" rows="6"
                          placeholder="例如：.nz-cat{padding:16px 20px}"><?php echo h($cur['nav_css']); ?></textarea>
                <p class="help-block" style="color:#888;margin:4px 0 0">原样输出到首页 &lt;style&gt; 内，可微调间距、圆角、字号等；不支持 &lt;script&gt;。</p>
            </div>

            <div><button class="btn btn-primary btn-sm waves-effect waves-light" type="submit" style="margin-top:20px;">提交</button></div>
        </form>
    </div>

    <!-- ============ 页脚与代码 ============ -->
    <div class="tab-panel fade in <?php echo $activeTab === 'tab-nav-foot' ? 'active' : ''; ?>" id="tab-nav-foot">
        <form method="post" class="form-x" action="index.php?/nav/navinfo&tab=tab-nav-foot">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" value="tab-nav-foot" name="Tab">

            <div class="form-group">
                <label for="nav_bottom">底部版权</label>
                <input type="text" class="form-control" id="nav_bottom" name="nav_bottom"
                       placeholder="留空则使用系统设置里的 bottom" value="<?php echo h($cur['nav_bottom']); ?>">
            </div>
            <div class="form-group">
                <label for="nav_icp">ICP 备案号</label>
                <input type="text" class="form-control" id="nav_icp" name="nav_icp"
                       placeholder="例如 桂ICP备2026000000号-1" value="<?php echo h($cur['nav_icp']); ?>">
            </div>
            <div class="form-group">
                <label for="nav_police">公安备案号</label>
                <input type="text" class="form-control" id="nav_police" name="nav_police"
                       placeholder="例如 桂公网安备 45010000000000号" value="<?php echo h($cur['nav_police']); ?>">
            </div>
            <div class="form-group">
                <label for="nav_contact">联系 / 收录邮箱</label>
                <input type="text" class="form-control" id="nav_contact" name="nav_contact"
                       placeholder="admin@example.com" value="<?php echo h($cur['nav_contact']); ?>">
            </div>
            <div class="form-group">
                <label for="nav_footer_links">页脚链接</label>
                <textarea class="form-control" id="nav_footer_links" name="nav_footer_links" rows="4"><?php echo h($cur['nav_footer_links']); ?></textarea>
                <p class="help-block" style="color:#888;margin:4px 0 0">每行一条，格式 <code>名称|地址</code>，例如 <code>关于本站|{tpl}/about.php</code></p>
            </div>
            <div class="form-group">
                <label for="nav_stats">统计 / 第三方代码</label>
                <textarea class="form-control" id="nav_stats" name="nav_stats" rows="5"
                          placeholder="例如百度统计 JS、CNZZ 代码，会原样输出到 &lt;/body&gt; 前"><?php echo h($cur['nav_stats']); ?></textarea>
                <p class="help-block" style="color:#888;margin:4px 0 0">仅管理员可编辑，请勿粘贴来源不明的脚本。</p>
            </div>

            <div><button class="btn btn-primary btn-sm waves-effect waves-light" type="submit" style="margin-top:20px;">提交</button></div>
        </form>
    </div>

    <!-- ============ 关于页 ============ -->
    <div class="tab-panel fade in <?php echo $activeTab === 'tab-nav-about' ? 'active' : ''; ?>" id="tab-nav-about">
        <form method="post" class="form-x" action="index.php?/nav/navinfo&tab=tab-nav-about">
            <?php echo sm_csrf_field(); ?>
            <input type="hidden" value="tab-nav-about" name="Tab">

            <div class="form-group">
                <label for="nav_about">关于本站内容</label>
                <textarea class="form-control" id="nav_about" name="nav_about" rows="10"
                          placeholder="留空显示默认介绍"><?php echo h($cur['nav_about']); ?></textarea>
                <p class="help-block" style="color:#888;margin:4px 0 0">纯文本，空行分段；页面地址为 <code>/template/wangzhidaohang/about.php</code>。</p>
            </div>

            <div><button class="btn btn-primary btn-sm waves-effect waves-light" type="submit" style="margin-top:20px;">提交</button></div>
        </form>
    </div>
</div>
</div>
