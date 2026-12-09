<?php
/* ----------------------------------------------------
 * MusicCenter · 音乐分享模板公共类
 * 位置：kernl/musiccenter/MusicCenter.class.php（安装时释放到站点 kernl/）
 * 说明：只读写本模板自有表 zd_music_*，配置走 zd_system_setting 的 music_* 项；
 *       不单独连库，统一使用系统 $db / $dou（兼容 PHP 7.3）。
 * ---------------------------------------------------- */
class MusicCenter
{
    const TPL = 'qqmusic';

    protected $db  = null;
    protected $dou = null;

    private static $tableCache = array();

    public function __construct($db = null, $dou = null)
    {
        if ($db !== null) {
            $this->db = $db;
        } else {
            $this->db = isset($GLOBALS['db']) ? $GLOBALS['db'] : null;
        }
        if ($dou !== null) {
            $this->dou = $dou;
        } else {
            $this->dou = isset($GLOBALS['dou']) ? $GLOBALS['dou'] : null;
        }
    }

    /* ---------------- 站点基础 ---------------- */

    public function base()
    {
        $host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : 'localhost';
        $proto = defined('PROTOCOL') ? PROTOCOL : 'http://';
        $path = '';
        if (!empty($_SERVER['SCRIPT_NAME'])) {
            $script = str_replace('\\', '/', (string)$_SERVER['SCRIPT_NAME']);
            /* 入口可能在站点根（index.php），也可能在 template/qqmusic/page.php，
               统一截到 /template/ 之前，避免 base 里重复拼模板目录 */
            $pos = strpos($script, '/template/');
            if ($pos !== false) {
                $dir = substr($script, 0, $pos);
            } else {
                $dir = dirname($script);
                $dir = preg_replace('#/admin$#', '', $dir);
            }
            $dir = rtrim((string)$dir, '/');
            if ($dir === '.' || $dir === '/') {
                $dir = '';
            }
            $path = $dir;
        }
        return rtrim($proto . $host . $path, '/');
    }

    public function tpl()
    {
        return $this->base() . '/template/' . self::TPL;
    }

    public function tplFile($file)
    {
        return $this->tpl() . '/' . ltrim((string)$file, '/');
    }

    /** 子页面地址：page.php?act=xxx */
    public function pageUrl($act, $params = array())
    {
        $params = array_merge(array('act' => $act), $params);
        return $this->tplFile('page.php') . '?' . http_build_query($params);
    }

    public function setting($vars, $default = '')
    {
        if ($this->dou && method_exists($this->dou, 'Info')) {
            $v = $this->dou->Info($vars);
            if ($v === null || $v === false || $v === '') {
                return $default;
            }
            return (string)$v;
        }
        return $default;
    }

    public function theme()
    {
        $t = $this->setting('music_theme', '#31c27c');
        return preg_match('/^#[0-9a-fA-F]{3,6}$/', $t) ? $t : '#31c27c';
    }

    /* ---------------- 数据表 ---------------- */

    public function tableExists($table)
    {
        $table = (string)$table;
        if (isset(self::$tableCache[$table])) {
            return self::$tableCache[$table];
        }
        $ok = false;
        if ($this->db && method_exists($this->db, 'query')) {
            $res = @$this->db->query("SHOW TABLES LIKE " . $this->db->quote($table));
            if ($res) {
                $num = method_exists($this->db, 'num_rows') ? (int)$this->db->num_rows($res) : 0;
                $ok = $num > 0;
            }
        }
        self::$tableCache[$table] = $ok;
        return $ok;
    }

    public function rows($sql)
    {
        $out = array();
        if (!$this->db) {
            return $out;
        }
        $res = @$this->db->query($sql);
        if (!$res) {
            return $out;
        }
        while ($row = $this->db->fetch_array($res)) {
            $out[] = $row;
        }
        return $out;
    }

    public function one($sql)
    {
        if (!$this->db) {
            return null;
        }
        $res = @$this->db->query($sql);
        if (!$res) {
            return null;
        }
        $row = $this->db->fetch_array($res);
        return $row ? $row : null;
    }

    public function value($sql, $default = 0)
    {
        $row = $this->one($sql);
        if (!$row) {
            return $default;
        }
        $v = reset($row);
        return $v === null ? $default : $v;
    }

    /* ---------------- 资源地址 ---------------- */

    /** 媒体地址：http(s) 原样；模板相对路径补全；空返回占位图 */
    public function media($path, $placeholder = true)
    {
        $path = trim((string)$path);
        if ($path === '') {
            return $placeholder ? $this->tplFile('static/img/cover-placeholder.svg') : '';
        }
        if (preg_match('#^(https?:)?//#i', $path)) {
            return $path;
        }
        if ($path[0] === '/') {
            return $path;
        }
        return $this->tplFile($path);
    }

    /* ---------------- 歌手 ---------------- */

    public function artists($limit = 0, $onlyHot = false)
    {
        if (!$this->tableExists('zd_music_artist')) {
            return array();
        }
        $sql = "SELECT * FROM `zd_music_artist`";
        if ($onlyHot) {
            $sql .= " WHERE `hot` = 1";
        }
        $sql .= " ORDER BY `sort` ASC, `id` ASC";
        if ($limit > 0) {
            $sql .= " LIMIT " . (int)$limit;
        }
        return $this->rows($sql);
    }

    public function artist($id)
    {
        if (!$this->tableExists('zd_music_artist')) {
            return null;
        }
        return $this->one("SELECT * FROM `zd_music_artist` WHERE `id` = " . (int)$id);
    }

    /* ---------------- 专辑 ---------------- */

    public function albums($artistId = 0, $limit = 0)
    {
        if (!$this->tableExists('zd_music_album')) {
            return array();
        }
        $where = "";
        if ($artistId > 0) {
            $aid   = (int)$artistId;
            $where = " WHERE (a.`artist_id` = " . $aid;
            /* 专辑可绑定多位歌手：合作专辑也算这位歌手的专辑 */
            if ($this->tableExists('zd_music_album_artist')) {
                $where .= " OR a.`id` IN (SELECT `album_id` FROM `zd_music_album_artist` WHERE `artist_id` = " . $aid . ")";
            }
            $where .= ")";
        }
        $sql = "SELECT a.*, r.`name` AS artist_name FROM `zd_music_album` a
                LEFT JOIN `zd_music_artist` r ON r.`id` = a.`artist_id`" . $where
                . " ORDER BY a.`release_date` DESC, a.`id` DESC";
        if ($limit > 0) {
            $sql .= " LIMIT " . (int)$limit;
        }
        return $this->attachAlbumArtists($this->rows($sql));
    }

    public function album($id)
    {
        if (!$this->tableExists('zd_music_album')) {
            return null;
        }
        $row = $this->one("SELECT a.*, r.`name` AS artist_name FROM `zd_music_album` a
                LEFT JOIN `zd_music_artist` r ON r.`id` = a.`artist_id`
                WHERE a.`id` = " . (int)$id);
        if (!$row) {
            return null;
        }
        $list = $this->attachAlbumArtists(array($row));
        return $list[0];
    }

    /**
     * 给专辑行补上「全部歌手」：多歌手（合作专辑）用 " / " 连接，
     * 没有关联记录时保留 artist_name（主歌手）。
     */
    public function attachAlbumArtists(array $rows)
    {
        if (!$rows || !$this->tableExists('zd_music_album_artist')) {
            return $rows;
        }
        $ids = array();
        foreach ($rows as $r) {
            $aid = isset($r['id']) ? (int)$r['id'] : 0;
            if ($aid > 0) {
                $ids[$aid] = $aid;
            }
        }
        if (!$ids) {
            return $rows;
        }
        $rel = $this->rows("SELECT aa.`album_id`, aa.`artist_id`, ar.`name`
            FROM `zd_music_album_artist` aa
            LEFT JOIN `zd_music_artist` ar ON ar.`id` = aa.`artist_id`
            WHERE aa.`album_id` IN (" . implode(',', $ids) . ")
            ORDER BY aa.`sort` ASC, aa.`id` ASC");
        $map   = array();
        $idMap = array();
        foreach ($rel as $x) {
            $al = (int)$x['album_id'];
            $ar = (int)$x['artist_id'];
            $nm = isset($x['name']) ? trim((string)$x['name']) : '';
            if ($al <= 0 || $ar <= 0 || $nm === '') {
                continue;
            }
            $map[$al][]   = $nm;
            $idMap[$al][] = $ar;
        }
        foreach ($rows as $i => $r) {
            $al = isset($r['id']) ? (int)$r['id'] : 0;
            if ($al > 0 && !empty($map[$al])) {
                $rows[$i]['artist_name']  = implode(' / ', $map[$al]);
                $rows[$i]['artist_names'] = $map[$al];
                $rows[$i]['artist_ids']   = $idMap[$al];
            }
        }
        return $rows;
    }

    /* ---------------- 歌曲 ---------------- */

    /**
     * @param string $where 已转义好的条件（调用方负责 quote / int 强转）
     */
    public function tracks($where = '1=1', $order = 't.`play_count` DESC', $limit = 0, $offset = 0)
    {
        if (!$this->tableExists('zd_music_track')) {
            return array();
        }
        $sql = "SELECT t.*, r.`name` AS artist_name, a.`name` AS album_name
                FROM `zd_music_track` t
                LEFT JOIN `zd_music_artist` r ON r.`id` = t.`artist_id`
                LEFT JOIN `zd_music_album` a ON a.`id` = t.`album_id`
                WHERE " . $where . " ORDER BY " . $order;
        if ($limit > 0) {
            $sql .= " LIMIT " . (int)$offset . "," . (int)$limit;
        }
        return $this->attachArtists($this->rows($sql));
    }

    /**
     * 给歌曲行补上「全部歌手」：多歌手（合唱）用 " / " 连接，
     * 没有关联记录时保留 artist_name（主歌手）。
     */
    public function attachArtists(array $rows)
    {
        if (!$rows || !$this->tableExists('zd_music_track_artist')) {
            return $rows;
        }
        $ids = array();
        foreach ($rows as $r) {
            $tid = isset($r['id']) ? (int)$r['id'] : 0;
            if ($tid > 0) {
                $ids[$tid] = $tid;
            }
        }
        if (!$ids) {
            return $rows;
        }
        $rel = $this->rows("SELECT ta.`track_id`, ta.`artist_id`, ar.`name`
            FROM `zd_music_track_artist` ta
            LEFT JOIN `zd_music_artist` ar ON ar.`id` = ta.`artist_id`
            WHERE ta.`track_id` IN (" . implode(',', $ids) . ")
            ORDER BY ta.`sort` ASC, ta.`id` ASC");
        $map  = array();
        $idMap = array();
        foreach ($rel as $x) {
            $tid = (int)$x['track_id'];
            $aid = (int)$x['artist_id'];
            $nm  = isset($x['name']) ? trim((string)$x['name']) : '';
            if ($tid <= 0 || $aid <= 0 || $nm === '') {
                continue;
            }
            $map[$tid][]   = $nm;
            $idMap[$tid][] = $aid;
        }
        foreach ($rows as $i => $r) {
            $tid = isset($r['id']) ? (int)$r['id'] : 0;
            if ($tid > 0 && !empty($map[$tid])) {
                $rows[$i]['artist_name']  = implode(' / ', $map[$tid]);
                $rows[$i]['artist_names'] = $map[$tid];
                $rows[$i]['artist_ids']   = $idMap[$tid];
            }
        }
        return $rows;
    }

    public function track($id)
    {
        $rows = $this->tracks("t.`id` = " . (int)$id, "t.`id` ASC", 1);
        return $rows ? $rows[0] : null;
    }

    public function tracksByIds($ids)
    {
        $clean = array();
        foreach ((array)$ids as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $clean[$id] = $id;
            }
        }
        if (!$clean) {
            return array();
        }
        $idList = implode(',', $clean);
        $rows = $this->tracks("t.`id` IN (" . $idList . ")", "t.`id` ASC", 0);
        $map = array();
        foreach ($rows as $r) {
            $map[(int)$r['id']] = $r;
        }
        $out = array();
        foreach ($clean as $id) {
            if (isset($map[$id])) {
                $out[] = $map[$id];
            }
        }
        return $out;
    }

    public function trackCount($where = '1=1')
    {
        if (!$this->tableExists('zd_music_track')) {
            return 0;
        }
        return (int)$this->value("SELECT COUNT(*) FROM `zd_music_track` t WHERE " . $where, 0);
    }

    /** 歌曲转前端 JS 用的结构 */
    public function trackJson($row)
    {
        $allowDownload = $this->setting('music_download', '0') === '1';
        return array(
            'id'       => (int)$row['id'],
            'title'    => (string)$row['title'],
            'artist'   => isset($row['artist_name']) ? (string)$row['artist_name'] : '',
            'artistId' => (int)$row['artist_id'],
            'album'    => isset($row['album_name']) ? (string)$row['album_name'] : '',
            'albumId'  => (int)$row['album_id'],
            'cover'    => $this->media($row['cover']),
            'url'      => $this->media(!empty($row['proxy']) ? $row['proxy'] : $row['file'], false),
            'source'   => $this->media($row['file'], false),
            'download' => $allowDownload ? 1 : 0,
            'downloadUrl' => $allowDownload ? $this->pageUrl('download', array('id' => (int)$row['id'])) : '',
            'genre'    => isset($row['genre']) ? (string)$row['genre'] : '',
            'mv'       => isset($row['mv']) && trim((string)$row['mv']) !== '' ? $this->media($row['mv'], false) : '',
            'duration' => (int)$row['duration'],
            'lyrics'   => isset($row['lyrics']) ? (string)$row['lyrics'] : '',
        );
    }

    /* ---------------- 歌单 ---------------- */

    public function playlists($featured = false, $limit = 0, $tag = '', $offset = 0)
    {
        if (!$this->tableExists('zd_music_playlist')) {
            return array();
        }
        $w = array('1=1');
        if ($featured) {
            $w[] = "`featured` = 1";
        }
        if ($tag !== '') {
            $w[] = "`tag` = " . $this->db->quote($tag);
        }
        $sql = "SELECT * FROM `zd_music_playlist` WHERE " . implode(' AND ', $w)
            . " ORDER BY `featured` DESC, `sort` ASC, `id` DESC";
        if ($limit > 0) {
            $sql .= " LIMIT " . (int)$offset . "," . (int)$limit;
        }
        return $this->rows($sql);
    }

    public function playlist($id)
    {
        if (!$this->tableExists('zd_music_playlist')) {
            return null;
        }
        return $this->one("SELECT * FROM `zd_music_playlist` WHERE `id` = " . (int)$id);
    }

    public function playlistTracks($id)
    {
        if (!$this->tableExists('zd_music_playlist_track')) {
            return array();
        }
        return $this->attachArtists($this->rows("SELECT t.*, r.`name` AS artist_name, a.`name` AS album_name
            FROM `zd_music_playlist_track` pt
            INNER JOIN `zd_music_track` t ON t.`id` = pt.`track_id`
            LEFT JOIN `zd_music_artist` r ON r.`id` = t.`artist_id`
            LEFT JOIN `zd_music_album` a ON a.`id` = t.`album_id`
            WHERE pt.`playlist_id` = " . (int)$id . " ORDER BY pt.`sort` ASC, pt.`id` ASC"));
    }

    public function playlistTrackCount($id)
    {
        if (!$this->tableExists('zd_music_playlist_track')) {
            return 0;
        }
        return (int)$this->value("SELECT COUNT(*) FROM `zd_music_playlist_track` WHERE `playlist_id` = " . (int)$id, 0);
    }

    public function playlistTags()
    {
        if (!$this->tableExists('zd_music_playlist')) {
            return array();
        }
        return $this->rows("SELECT `tag`, COUNT(*) AS c FROM `zd_music_playlist` WHERE `tag` <> '' GROUP BY `tag` ORDER BY c DESC");
    }

    /* ---------------- 轮播 ---------------- */

    public function banners()
    {
        if (!$this->tableExists('zd_music_banner')) {
            return array();
        }
        return $this->rows("SELECT * FROM `zd_music_banner` WHERE `enabled` = 1 ORDER BY `sort` ASC, `id` ASC");
    }

    /* ---------------- 评论 ---------------- */

    /** 违禁词列表：后台按行/中英文逗号填写 */
    public function commentBannedWords()
    {
        $raw = (string)$this->setting('music_comment_banned', '');
        $raw = str_replace(array("\r\n", "\r", '，', '；', ';', '、'), "\n", $raw);
        $parts = preg_split('/[\n,]+/u', $raw);
        $out = array();
        foreach ((array)$parts as $w) {
            $w = trim((string)$w);
            if ($w === '') {
                continue;
            }
            $out[$w] = $w;
        }
        return array_values($out);
    }

    /** 是否命中违禁词（不区分大小写） */
    public function commentBlocked($text)
    {
        $text = (string)$text;
        foreach ($this->commentBannedWords() as $w) {
            $hit = function_exists('mb_stripos')
                ? (mb_stripos($text, $w, 0, 'UTF-8') !== false)
                : (stripos($text, $w) !== false);
            if ($hit) {
                return true;
            }
        }
        return false;
    }

    public function comments($trackId, $limit = 20, $offset = 0, $onlyVisible = true)
    {
        if (!$this->tableExists('zd_music_comment')) {
            return array();
        }
        $where = "`track_id` = " . (int)$trackId;
        if ($onlyVisible) {
            $where .= " AND `status` = 1";
        }
        return $this->rows("SELECT * FROM `zd_music_comment` WHERE " . $where
            . " ORDER BY `id` DESC LIMIT " . (int)$offset . "," . (int)$limit);
    }

    public function commentCount($trackId, $onlyVisible = true)
    {
        if (!$this->tableExists('zd_music_comment')) {
            return 0;
        }
        $where = "`track_id` = " . (int)$trackId;
        if ($onlyVisible) {
            $where .= " AND `status` = 1";
        }
        return (int)$this->value("SELECT COUNT(*) FROM `zd_music_comment` WHERE " . $where, 0);
    }

    public function comment($id)
    {
        if (!$this->tableExists('zd_music_comment')) {
            return null;
        }
        return $this->one("SELECT * FROM `zd_music_comment` WHERE `id` = " . (int)$id);
    }

    /** 新增评论；返回新评论 id，失败返回 0 */
    public function commentAdd($trackId, $nickname, $content)
    {
        if (!$this->tableExists('zd_music_comment')) {
            return 0;
        }
        $audit = (string)$this->setting('music_comment_audit', '0') === '1';
        $ip = self::clientIp();
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 255) : '';
        $sql = "INSERT INTO `zd_music_comment` (`track_id`,`nickname`,`content`,`ip`,`ua`,`status`,`created_at`)
                VALUES (" . (int)$trackId . "," . $this->db->quote((string)$nickname) . ","
            . $this->db->quote((string)$content) . "," . $this->db->quote($ip) . ","
            . $this->db->quote($ua) . "," . ($audit ? 0 : 1) . ",NOW())";
        if (!@$this->db->query($sql)) {
            return 0;
        }
        return (int)$this->db->insert_id();
    }

    /* ---------------- 榜单 / 搜索 ---------------- */

    public function rank($key, $limit = 50)
    {
        switch ($key) {
            case 'new':
                return $this->tracks('1=1', 't.`created_at` DESC, t.`id` DESC', $limit);
            case 'soar':
                return $this->tracks('1=1', '(t.`play_count` / GREATEST(DATEDIFF(NOW(), t.`created_at`) + 20, 1)) DESC', $limit);
            default:
                return $this->tracks('1=1', 't.`play_count` DESC', $limit);
        }
    }

    public function search($kw, $type = 'all', $limit = 20, $offset = 0)
    {
        $kw = trim((string)$kw);
        $like = $this->db->quote('%' . $kw . '%');
        $out = array('tracks' => array(), 'artists' => array(), 'albums' => array(), 'playlists' => array(), 'counts' => array());
        if ($kw === '') {
            $out['counts'] = array('track' => 0, 'artist' => 0, 'album' => 0, 'playlist' => 0);
            return $out;
        }
        if ($this->tableExists('zd_music_track')) {
            $artistMatch = $this->tableExists('zd_music_track_artist')
                ? " OR EXISTS (SELECT 1 FROM `zd_music_track_artist` ta
                    LEFT JOIN `zd_music_artist` ar ON ar.`id` = ta.`artist_id`
                    WHERE ta.`track_id` = t.`id` AND ar.`name` LIKE " . $like . ")"
                : "";
            /* 专辑的合作歌手也能搜到这张专辑里的歌 */
            if ($this->tableExists('zd_music_album_artist')) {
                $artistMatch .= " OR EXISTS (SELECT 1 FROM `zd_music_album_artist` aa
                    LEFT JOIN `zd_music_artist` aar ON aar.`id` = aa.`artist_id`
                    WHERE aa.`album_id` = t.`album_id` AND aar.`name` LIKE " . $like . ")";
            }
            $out['counts']['track'] = (int)$this->value("SELECT COUNT(*) FROM `zd_music_track` t
                LEFT JOIN `zd_music_artist` r ON r.`id` = t.`artist_id`
                WHERE t.`title` LIKE " . $like . " OR r.`name` LIKE " . $like . $artistMatch, 0);
        }
        if ($this->tableExists('zd_music_artist')) {
            $out['counts']['artist'] = (int)$this->value("SELECT COUNT(*) FROM `zd_music_artist` WHERE `name` LIKE " . $like, 0);
        }
        if ($this->tableExists('zd_music_album')) {
            $out['counts']['album'] = (int)$this->value("SELECT COUNT(*) FROM `zd_music_album` WHERE `name` LIKE " . $like, 0);
        }
        if ($this->tableExists('zd_music_playlist')) {
            $out['counts']['playlist'] = (int)$this->value("SELECT COUNT(*) FROM `zd_music_playlist` WHERE `title` LIKE " . $like . " OR `tag` LIKE " . $like, 0);
        }
        if ($type === 'all' || $type === 'track') {
            $lim = $type === 'track' ? $limit : 20;
            $off = $type === 'track' ? $offset : 0;
            $artistMatch = $this->tableExists('zd_music_track_artist')
                ? " OR EXISTS (SELECT 1 FROM `zd_music_track_artist` ta
                    LEFT JOIN `zd_music_artist` ar ON ar.`id` = ta.`artist_id`
                    WHERE ta.`track_id` = t.`id` AND ar.`name` LIKE " . $like . ")"
                : "";
            if ($this->tableExists('zd_music_album_artist')) {
                $artistMatch .= " OR EXISTS (SELECT 1 FROM `zd_music_album_artist` aa
                    LEFT JOIN `zd_music_artist` aar ON aar.`id` = aa.`artist_id`
                    WHERE aa.`album_id` = t.`album_id` AND aar.`name` LIKE " . $like . ")";
            }
            $out['tracks'] = $this->tracks("(t.`title` LIKE " . $like . " OR r.`name` LIKE " . $like . $artistMatch . ")",
                't.`play_count` DESC', $lim, $off);
        }
        if ($type === 'all' || $type === 'artist') {
            $out['artists'] = $this->rows("SELECT * FROM `zd_music_artist` WHERE `name` LIKE " . $like
                . " ORDER BY `hot` DESC, `id` ASC LIMIT 12");
        }
        if ($type === 'all' || $type === 'album') {
            $out['albums'] = $this->attachAlbumArtists($this->rows("SELECT a.*, r.`name` AS artist_name FROM `zd_music_album` a
                LEFT JOIN `zd_music_artist` r ON r.`id` = a.`artist_id`
                WHERE a.`name` LIKE " . $like . " ORDER BY a.`id` DESC LIMIT 12"));
        }
        if ($type === 'all' || $type === 'playlist') {
            $out['playlists'] = $this->rows("SELECT * FROM `zd_music_playlist`
                WHERE `title` LIKE " . $like . " OR `tag` LIKE " . $like . " ORDER BY `play_count` DESC LIMIT 12");
        }
        return $out;
    }

    /* ---------------- 统计 ---------------- */

    public function counts()
    {
        $c = array('track' => 0, 'artist' => 0, 'album' => 0, 'playlist' => 0);
        foreach ($c as $k => $v) {
            $t = 'zd_music_' . $k;
            if ($this->tableExists($t)) {
                $c[$k] = (int)$this->value("SELECT COUNT(*) FROM `" . $t . "`", 0);
            }
        }
        return $c;
    }

    /* ---------------- 统计 / 频道 / MV ---------------- */

    /** 客户端 IP */
    public static function clientIp()
    {
        $keys = array('HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR');
        foreach ($keys as $k) {
            if (!empty($_SERVER[$k])) {
                $v = (string)$_SERVER[$k];
                $parts = explode(',', $v);
                $ip = trim($parts[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        return '0.0.0.0';
    }

    public static function isPrivateIp($ip)
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return true;
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $ip === '::1' || stripos($ip, 'fe80:') === 0 || stripos($ip, 'fc') === 0 || stripos($ip, 'fd') === 0;
        }
        $long = ip2long($ip);
        foreach (array('10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '127.0.0.0/8', '169.254.0.0/16') as $cidr) {
            list($net, $bits) = explode('/', $cidr);
            $mask = -1 << (32 - (int)$bits);
            if (($long & $mask) === (ip2long($net) & $mask)) {
                return true;
            }
        }
        return false;
    }

    /** UA → 设备 / 系统 / 浏览器 */
    public static function deviceInfo($ua)
    {
        $ua = (string)$ua;
        $u = strtolower($ua);
        $device = 'desktop';
        if (preg_match('/bot|spider|crawl|slurp|bingpreview/i', $u)) {
            $device = 'bot';
        } elseif (preg_match('/ipad|tablet|playbook|silk|kindle/i', $u)) {
            $device = 'tablet';
        } elseif (preg_match('/mobile|iphone|ipod|android.*mobile|windows phone|blackberry|micromessenger/i', $u)) {
            $device = 'mobile';
        }
        $os = '其他';
        if (stripos($u, 'windows') !== false) {
            $os = 'Windows';
        } elseif (stripos($u, 'iphone') !== false || stripos($u, 'ipad') !== false || stripos($u, 'ios') !== false) {
            $os = 'iOS';
        } elseif (stripos($u, 'android') !== false) {
            $os = 'Android';
        } elseif (stripos($u, 'mac os') !== false || stripos($u, 'macintosh') !== false) {
            $os = 'macOS';
        } elseif (stripos($u, 'linux') !== false) {
            $os = 'Linux';
        } elseif (stripos($u, 'harmony') !== false) {
            $os = 'HarmonyOS';
        }
        $browser = '其他';
        if (stripos($u, 'micromessenger') !== false) {
            $browser = '微信';
        } elseif (stripos($u, 'qqbrowser') !== false) {
            $browser = 'QQ浏览器';
        } elseif (stripos($u, 'ucbrowser') !== false) {
            $browser = 'UC';
        } elseif (stripos($u, 'edg') !== false) {
            $browser = 'Edge';
        } elseif (stripos($u, 'chrome') !== false || stripos($u, 'crios') !== false) {
            $browser = 'Chrome';
        } elseif (stripos($u, 'firefox') !== false) {
            $browser = 'Firefox';
        } elseif (stripos($u, 'safari') !== false) {
            $browser = 'Safari';
        } elseif (stripos($u, 'msie') !== false || stripos($u, 'trident') !== false) {
            $browser = 'IE';
        }
        return array('device' => $device, 'os' => $os, 'browser' => $browser);
    }

    /** 简单 HTTP GET（curl 优先，2 秒超时） */
    public static function httpGet($url, $timeout = 2)
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 MusicStat');
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return ($body !== false && $code >= 200 && $code < 300) ? (string)$body : '';
        }
        $ctx = stream_context_create(array('http' => array('timeout' => $timeout, 'user_agent' => 'Mozilla/5.0 MusicStat')));
        $body = @file_get_contents($url, false, $ctx);
        return $body === false ? '' : (string)$body;
    }

    /**
     * IP → 地区。内网直接标“本地/内网”；公网先查 zd_music_geo 缓存，
     * 再依次请求太平洋电脑网（国内准确）与 ip-api.com，成功写缓存。
     */
    public function geo($ip = '')
    {
        $ip = $ip !== '' ? $ip : self::clientIp();
        $empty = array('country' => '', 'province' => '', 'city' => '', 'region' => '未知');
        if ($ip === '' || self::isPrivateIp($ip)) {
            return array('country' => '本地', 'province' => '', 'city' => '', 'region' => '本地/内网');
        }
        $prefix = $ip;
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $p = explode('.', $ip);
            $prefix = $p[0] . '.' . $p[1] . '.' . $p[2];
        }
        if ($this->tableExists('zd_music_geo')) {
            $row = $this->one("SELECT * FROM `zd_music_geo` WHERE `ip_prefix` = " . $this->db->quote($prefix) . " LIMIT 1");
            if ($row) {
                return array('country' => (string)$row['country'], 'province' => (string)$row['province'],
                    'city' => (string)$row['city'], 'region' => (string)$row['region']);
            }
        }
        $res = $empty;
        /* 1) 太平洋电脑网：国内省市较准，返回 GBK */
        $body = self::httpGet('http://whois.pconline.com.cn/ipJson.jsp?json=true&ip=' . urlencode($ip), 2);
        if ($body !== '') {
            $body = str_replace(array('\\"', "\r", "\n"), array('"', '', ''), $body);
            if (function_exists('mb_check_encoding') && !mb_check_encoding($body, 'UTF-8')) {
                $body = @mb_convert_encoding($body, 'UTF-8', 'GBK,GB18030');
            }
            if (preg_match('/"pro"\s*:\s*"([^"]*)"/', $body, $m1)) {
                $pro = trim($m1[1]);
                $city = '';
                if (preg_match('/"city"\s*:\s*"([^"]*)"/', $body, $m2)) {
                    $city = trim($m2[1]);
                }
                if ($pro !== '') {
                    $res['country'] = '中国';
                    $res['province'] = $pro;
                    $res['city'] = $city;
                    $res['region'] = $pro . ($city !== '' && $city !== $pro ? $city : '');
                }
            }
        }
        /* 2) ip-api.com 兜底（含海外） */
        if ($res['region'] === '' || $res['region'] === '未知') {
            $body = self::httpGet('http://ip-api.com/json/' . urlencode($ip) . '?lang=zh-CN&fields=status,country,regionName,city', 2);
            if ($body !== '') {
                $j = json_decode($body, true);
                if (is_array($j) && isset($j['status']) && $j['status'] === 'success') {
                    $res['country'] = isset($j['country']) ? (string)$j['country'] : '';
                    $res['province'] = isset($j['regionName']) ? (string)$j['regionName'] : '';
                    $res['city'] = isset($j['city']) ? (string)$j['city'] : '';
                    $res['region'] = trim($res['country'] . ' ' . $res['province'] . ' ' . $res['city']);
                }
            }
        }
        if ($res['region'] === '') {
            $res['region'] = '未知';
        }
        if ($this->tableExists('zd_music_geo') && $res['region'] !== '未知') {
            @$this->db->query("INSERT INTO `zd_music_geo` (`ip_prefix`,`country`,`province`,`city`,`region`,`updated_at`) VALUES ("
                . $this->db->quote($prefix) . "," . $this->db->quote($res['country']) . ","
                . $this->db->quote($res['province']) . "," . $this->db->quote($res['city']) . ","
                . $this->db->quote($res['region']) . ",NOW()) ON DUPLICATE KEY UPDATE `region`=VALUES(`region`)");
        }
        return $res;
    }

    /** 记录一次页面访问 */
    public function recordVisit($path = '', $trackId = 0)
    {
        if (!$this->db || !$this->tableExists('zd_music_visit')) {
            return;
        }
        $ip  = self::clientIp();
        $ua  = isset($_SERVER['HTTP_USER_AGENT']) ? (string)$_SERVER['HTTP_USER_AGENT'] : '';
        $dev = self::deviceInfo($ua);
        $geo = $this->geo($ip);
        $ref = isset($_SERVER['HTTP_REFERER']) ? (string)$_SERVER['HTTP_REFERER'] : '';
        $path = substr(preg_replace('/[^a-z0-9_\-]/i', '', (string)$path), 0, 60);
        if ($path === '') {
            $path = 'home';
        }
        @$this->db->query("INSERT INTO `zd_music_visit` (`path`,`track_id`,`ip`,`region`,`country`,`province`,`city`,`device`,`os`,`browser`,`referer`,`ua`,`created_at`) VALUES ("
            . $this->db->quote($path) . "," . (int)$trackId . "," . $this->db->quote($ip) . ","
            . $this->db->quote($geo['region']) . "," . $this->db->quote($geo['country']) . ","
            . $this->db->quote($geo['province']) . "," . $this->db->quote($geo['city']) . ","
            . $this->db->quote($dev['device']) . "," . $this->db->quote($dev['os']) . ","
            . $this->db->quote($dev['browser']) . "," . $this->db->quote(mb_substr($ref, 0, 250, 'UTF-8')) . ","
            . $this->db->quote(mb_substr($ua, 0, 250, 'UTF-8')) . ",NOW())");
    }

    /** 记录一次播放（同时累加 track.play_count） */
    public function recordPlay($trackId, $isMv = false)
    {
        $trackId = (int)$trackId;
        if ($trackId <= 0 || !$this->db || !$this->tableExists('zd_music_track')) {
            return false;
        }
        if ($this->tableExists('zd_music_play')) {
            $ip  = self::clientIp();
            $ua  = isset($_SERVER['HTTP_USER_AGENT']) ? (string)$_SERVER['HTTP_USER_AGENT'] : '';
            $dev = self::deviceInfo($ua);
            $geo = $this->geo($ip);
            @$this->db->query("INSERT INTO `zd_music_play` (`track_id`,`ip`,`region`,`device`,`os`,`browser`,`is_mv`,`created_at`) VALUES ("
                . $trackId . "," . $this->db->quote($ip) . "," . $this->db->quote($geo['region']) . ","
                . $this->db->quote($dev['device']) . "," . $this->db->quote($dev['os']) . ","
                . $this->db->quote($dev['browser']) . "," . ($isMv ? 1 : 0) . ",NOW())");
        }
        @$this->db->query("UPDATE `zd_music_track` SET `play_count` = `play_count` + 1 WHERE `id` = " . $trackId);
        return true;
    }

    /** 有 MV 的歌曲 id 列表（前台给列表打 MV 标） */
    public function mvIds()
    {
        if (!$this->tableExists('zd_music_track')) {
            return array();
        }
        $rows = $this->rows("SELECT `id` FROM `zd_music_track` WHERE `mv` <> ''");
        $out = array();
        foreach ($rows as $r) {
            $out[] = (int)$r['id'];
        }
        return $out;
    }

    /** 频道：按流派聚合 */
    public function channels()
    {
        if (!$this->tableExists('zd_music_track')) {
            return array();
        }
        return $this->rows("SELECT `genre` AS name, COUNT(*) AS total, SUM(`play_count`) AS plays
            FROM `zd_music_track` WHERE `genre` <> '' GROUP BY `genre` ORDER BY total DESC, plays DESC");
    }

    public function channelTracks($genre, $limit = 100)
    {
        if (!$this->tableExists('zd_music_track')) {
            return array();
        }
        $genre = trim((string)$genre);
        if ($genre === '') {
            return array();
        }
        return $this->tracks("t.`genre` = " . $this->db->quote($genre), 't.`play_count` DESC', $limit);
    }

    /* ---------------- 格式化 ---------------- */

    public function dur($sec)
    {
        $sec = (int)$sec;
        if ($sec <= 0) {
            return '--:--';
        }
        return sprintf('%d:%02d', floor($sec / 60), $sec % 60);
    }

    public function num($n)
    {
        $n = (int)$n;
        if ($n >= 100000000) {
            return round($n / 100000000, 1) . '亿';
        }
        if ($n >= 10000) {
            return round($n / 10000, 1) . '万';
        }
        return (string)$n;
    }

    /** LRC 歌词 → [{t:秒, text:歌词}] */
    public function parseLyrics($raw)
    {
        $out = array();
        $lines = preg_split('/\r\n|\r|\n/', (string)$raw);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match_all('/\[(\d{1,2}):(\d{1,2})(?:[\.:](\d{1,3}))?\]/', $line, $m, PREG_SET_ORDER)) {
                $text = trim(preg_replace('/\[[^\]]*\]/', '', $line));
                foreach ($m as $one) {
                    $sec = (int)$one[1] * 60 + (int)$one[2];
                    if (!empty($one[3])) {
                        $sec += (int)str_pad($one[3], 3, '0') / 1000;
                    }
                    $out[] = array('t' => round($sec, 2), 'text' => $text);
                }
            } elseif ($line !== '') {
                $out[] = array('t' => -1, 'text' => $line);
            }
        }
        usort($out, array($this, 'cmpLyric'));
        return $out;
    }

    private function cmpLyric($a, $b)
    {
        if ($a['t'] === $b['t']) {
            return 0;
        }
        return $a['t'] < $b['t'] ? -1 : 1;
    }
}
