<?php
/* ----------------------------------------------------
 * 音乐站模板 · 后台公共逻辑
 * 由 musicinfo.php / musicartist.php 等后台页面 include。
 * 仅操作 zd_music_* 表与 zd_system_setting 中的 music_* 配置。
 * ---------------------------------------------------- */
if (!defined('source')) {
    header('Location: ../login.php');
    exit;
}

$musicClassFile = ROOT_PATH . 'kernl/qqmusic/MusicCenter.class.php';
if (!is_file($musicClassFile)) {
    $musicClassFile = __DIR__ . '/../../kernl/qqmusic/MusicCenter.class.php';
}
require_once $musicClassFile;

if (!isset($music) || !($music instanceof MusicCenter)) {
    $music = new MusicCenter($db, $dou);
}

if (!function_exists('music_set_setting')) {
    function music_set_setting($dou, $vars, $value)
    {
        $exists = $dou->fetch_array($dou->query(
            "SELECT `vars` FROM `zd_system_setting` WHERE `vars` = " . $dou->quote($vars) . " LIMIT 1"
        ));
        if (!$exists) {
            return $dou->query("INSERT INTO `zd_system_setting` (`vars`, `value`, `备注`) VALUES ("
                . $dou->quote($vars) . "," . $dou->quote($value) . "," . $dou->quote('音乐站设置') . ")");
        }
        return $dou->query("UPDATE `zd_system_setting` SET `value` = " . $dou->quote($value)
            . " WHERE `vars` = " . $dou->quote($vars));
    }
}

if (!function_exists('music_val')) {
    function music_val($dou, $vars, $default = '')
    {
        $v = $dou->Info($vars);
        if ($v === null || $v === false || $v === '') {
            return $default;
        }
        return (string)$v;
    }
}

if (!function_exists('music_rows')) {
    function music_rows($dou, $sql)
    {
        $rows = array();
        $res = $dou->query($sql);
        if (!$res) {
            return $rows;
        }
        while ($row = $dou->fetch_array($res)) {
            $rows[] = $row;
        }
        return $rows;
    }
}

if (!function_exists('music_one')) {
    function music_one($dou, $sql)
    {
        $res = $dou->query($sql);
        if (!$res) {
            return null;
        }
        $row = $dou->fetch_array($res);
        return $row ? $row : null;
    }
}

if (!function_exists('music_txt')) {
    function music_txt($value, $len = 255)
    {
        $value = trim((string)$value);
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $len, 'UTF-8');
        }
        return substr($value, 0, $len);
    }
}

if (!function_exists('music_post_ids')) {
    /** 批量操作提交的 id 列表：只接受正整数，去重并限制数量 */
    function music_post_ids($key = 'ids', $max = 2000)
    {
        $out = array();
        if (!isset($_POST[$key]) || !is_array($_POST[$key])) {
            return $out;
        }
        foreach ($_POST[$key] as $v) {
            if (!is_scalar($v)) {
                continue;
            }
            $id = (int)$v;
            if ($id > 0 && !isset($out[$id])) {
                $out[$id] = $id;
                if (count($out) >= $max) {
                    break;
                }
            }
        }
        return array_values($out);
    }
}

if (!function_exists('music_media_path')) {
    /** 媒体字段：允许 http(s) 或站内路径 / static 相对路径 */
    function music_media_path($url)
    {
        $raw = trim(str_replace(array("\r", "\n", "\t"), '', (string)$url));
        if ($raw === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $raw)) {
            return $raw;
        }
        if ($raw[0] === '/') {
            return $raw;
        }
        if (preg_match('#^(static|upload|template)/[A-Za-z0-9_\-\./]+$#i', $raw)) {
            return $raw;
        }
        return '';
    }
}

if (!function_exists('music_tpl_dir')) {
    /** 模板根目录：安装后后台页面位于 admin/system，模板自身始终在 ROOT/template/qqmusic */
    function music_tpl_dir()
    {
        if (defined('ROOT_PATH')) {
            $dir = rtrim(ROOT_PATH, '/\\') . '/template/qqmusic';
            if (is_dir($dir)) {
                return $dir;
            }
        }
        return dirname(dirname(__DIR__));
    }
}

if (!function_exists('music_audio_exts')) {
    /** 允许上传的音频扩展名（尽量覆盖常见格式） */
    function music_audio_exts()
    {
        return array('mp3', 'wav', 'flac', 'ogg', 'oga', 'opus', 'm4a', 'aac', 'wma', 'ape',
            'amr', 'aiff', 'aif', 'wv', 'mp2', 'ac3', 'dts', 'mka', 'm4b', 'caf', 'mid', 'midi');
    }

    /** 浏览器 <audio> 可直接播放的扩展名，其余交给 ffmpeg 转 mp3 */
    function music_audio_web_exts()
    {
        return array('mp3', 'wav', 'ogg', 'oga', 'opus', 'flac', 'm4a');
    }

    /** 记录最近一次上传失败原因 */
    function music_last_error($msg = null)
    {
        if ($msg !== null) {
            $GLOBALS['music_upload_error'] = (string)$msg;
        }
        return isset($GLOBALS['music_upload_error']) ? (string)$GLOBALS['music_upload_error'] : '';
    }

    /** 音频实际上限：取 200MB 与 php.ini 限制中的较小值 */
    function music_audio_max()
    {
        $limit = 200 * 1024 * 1024;
        foreach (array('upload_max_filesize', 'post_max_size') as $k) {
            $v = trim((string)ini_get($k));
            if ($v === '') {
                continue;
            }
            $unit = strtolower(substr($v, -1));
            $num = (float)$v;
            if ($unit === 'g') {
                $num *= 1024 * 1024 * 1024;
            } elseif ($unit === 'm') {
                $num *= 1024 * 1024;
            } elseif ($unit === 'k') {
                $num *= 1024;
            }
            if ($k === 'post_max_size' && $num > 2 * 1024 * 1024) {
                $num -= 1024 * 1024; // 留出 multipart 头等开销
            }
            if ($num > 0 && $num < $limit) {
                $limit = (int)$num;
            }
        }
        return $limit;
    }

    function music_can_exec()
    {
        if (!function_exists('exec')) {
            return false;
        }
        $dis = array_map('trim', explode(',', (string)ini_get('disable_functions')));
        return !in_array('exec', $dis, true);
    }

    /** 定位 ffmpeg.exe：站点设置 music_ffmpeg → 常见目录 → PATH */
    function music_ffmpeg()
    {
        static $bin = null;
        if ($bin !== null) {
            return $bin;
        }
        $bin = '';
        if (!music_can_exec()) {
            return $bin;
        }
        $cands = array();
        if (isset($GLOBALS['dou']) && is_object($GLOBALS['dou'])) {
            $c = trim((string)$GLOBALS['dou']->Info('music_ffmpeg'));
            if ($c !== '') {
                $cands[] = $c;
            }
        }
        if (defined('ROOT_PATH')) {
            $cands[] = rtrim(ROOT_PATH, '/\\') . '/kernl/bin/ffmpeg.exe';
            $cands[] = rtrim(ROOT_PATH, '/\\') . '/kernl/bin/ffmpeg';
        }
        $cands[] = 'C:/ffmpeg/bin/ffmpeg.exe';
        $cands[] = 'D:/ffmpeg/bin/ffmpeg.exe';
        $cands[] = 'E:/ffmpeg/bin/ffmpeg.exe';
        $cands[] = 'C:/Program Files/ffmpeg/bin/ffmpeg.exe';
        $cands[] = 'C:/Program Files (x86)/ffmpeg/bin/ffmpeg.exe';
        foreach ($cands as $c) {
            $c = str_replace('\\', '/', trim($c));
            if ($c !== '' && is_file($c)) {
                $bin = $c;
                return $bin;
            }
        }
        $out = array();
        $rc = 1;
        if (DIRECTORY_SEPARATOR === '\\') {
            @exec('where ffmpeg 2>NUL', $out, $rc);
        } else {
            @exec('command -v ffmpeg 2>/dev/null', $out, $rc);
        }
        if ($rc === 0 && !empty($out)) {
            $p = trim((string)$out[0]);
            if ($p !== '' && is_file($p)) {
                $bin = $p;
            }
        }
        return $bin;
    }

    /** 读取音频时长（秒），失败返回 0 */
    function music_audio_probe($abs)
    {
        $bin = music_ffmpeg();
        if ($bin === '' || !is_file($abs)) {
            return 0;
        }
        $probe = preg_replace('/ffmpeg(\.exe)?$/i', 'ffprobe$1', $bin);
        if (!is_file($probe)) {
            return 0;
        }
        $cmd = '"' . $probe . '" -v error -show_entries format=duration -of default=nw=1:nk=1 "' . $abs . '"'
            . (DIRECTORY_SEPARATOR === '\\' ? ' 2>NUL' : ' 2>/dev/null');
        $out = array();
        @exec($cmd, $out, $rc);
        if ($rc === 0 && !empty($out)) {
            $sec = (float)trim((string)$out[0]);
            if ($sec > 0) {
                return (int)round($sec);
            }
        }
        return 0;
    }

    /** 非浏览器格式生成旁路 mp3（保留原文件），成功返回绝对路径 */
    function music_audio_to_mp3($absSrc, $keepSource = false)
    {
        $bin = music_ffmpeg();
        if ($bin === '' || !is_file($absSrc)) {
            return '';
        }
        $base = preg_replace('/\.[A-Za-z0-9]+$/', '', $absSrc);
        $out = $base . ($keepSource ? '.proxy' : '') . '.mp3';
        @set_time_limit(300);
        $cmd = '"' . $bin . '" -hide_banner -loglevel error -y -i "' . $absSrc . '" -vn -acodec libmp3lame -b:a 192k "' . $out . '" 2>&1';
        $log = array();
        $rc = 1;
        @exec($cmd, $log, $rc);
        if ($rc === 0 && is_file($out) && filesize($out) > 2048) {
            if (!$keepSource) {
                @unlink($absSrc);
            }
            return $out;
        }
        if (is_file($out)) {
            @unlink($out);
        }
        return '';
    }

    /** 统一标签编码，返回 UTF-8 字符串 */
    function music_tag_fix($v)
    {
        $v = trim((string)$v);
        if ($v === '') {
            return '';
        }
        if (function_exists('mb_check_encoding') && !mb_check_encoding($v, 'UTF-8')) {
            $v = mb_convert_encoding($v, 'UTF-8', 'GBK,GB18030,ISO-8859-1');
        }
        return $v;
    }

    /** 纯 PHP 读取 ID3v2 文本标签与 APIC 封面（兼容 FLAC 前面挂 ID3、以及无 ffprobe 的 MP3） */
    function music_id3v2_meta($abs)
    {
        $empty = array(
            'title' => '', 'artist' => '', 'album' => '', 'genre' => '',
            'duration' => 0, 'has_cover' => false, 'cover_data' => '', 'cover_ext' => '',
        );
        if (!is_file($abs)) {
            return $empty;
        }
        $fp = @fopen($abs, 'rb');
        if (!$fp) {
            return $empty;
        }
        $head = fread($fp, 10);
        if (strlen($head) < 10 || substr($head, 0, 3) !== 'ID3') {
            fclose($fp);
            return $empty;
        }
        $ver = ord($head[3]);
        $flags = ord($head[5]);
        $size = ((ord($head[6]) & 0x7F) << 21)
              | ((ord($head[7]) & 0x7F) << 14)
              | ((ord($head[8]) & 0x7F) << 7)
              | (ord($head[9]) & 0x7F);
        if ($size <= 0 || $size > 32 * 1024 * 1024) {
            fclose($fp);
            return $empty;
        }
        $body = fread($fp, $size);
        fclose($fp);
        $n = strlen($body);
        $p = 0;
        if (($flags & 0x40) && $n >= 4) {
            if ($ver === 4) {
                $ext = ((ord($body[0]) & 0x7F) << 21) | ((ord($body[1]) & 0x7F) << 14)
                     | ((ord($body[2]) & 0x7F) << 7) | (ord($body[3]) & 0x7F);
                $p += $ext;
            } else {
                $ext = unpack('N', substr($body, 0, 4));
                $p += 4 + (int)$ext[1];
            }
        }

        $tags = array();
        $coverData = '';
        $coverExt = '';
        $frames = 0;
        while ($p + 6 <= $n && $frames < 2000) {
            $frames++;
            if ($ver === 2) {
                $id = substr($body, $p, 3);
                $fsize = (ord($body[$p + 3]) << 16) | (ord($body[$p + 4]) << 8) | ord($body[$p + 5]);
                $header = 6;
            } else {
                $id = substr($body, $p, 4);
                if ($ver === 4) {
                    $fsize = ((ord($body[$p + 4]) & 0x7F) << 21) | ((ord($body[$p + 5]) & 0x7F) << 14)
                           | ((ord($body[$p + 6]) & 0x7F) << 7) | (ord($body[$p + 7]) & 0x7F);
                } else {
                    $fsize = (ord($body[$p + 4]) << 24) | (ord($body[$p + 5]) << 16)
                           | (ord($body[$p + 6]) << 8) | ord($body[$p + 7]);
                }
                $header = 10;
            }
            if (!preg_match('/^[A-Z0-9]{3,4}$/', $id) || $fsize <= 0 || $p + $header + $fsize > $n) {
                break;
            }
            $data = substr($body, $p + $header, $fsize);
            $p += $header + $fsize;

            $map = array(
                'TIT2' => 'title', 'TT2' => 'title',
                'TPE1' => 'artist', 'TP1' => 'artist',
                'TALB' => 'album', 'TAL' => 'album',
                'TCON' => 'genre', 'TCO' => 'genre',
            );
            if (isset($map[$id]) && $data !== '') {
                $val = music_id3_text($data);
                if ($val !== '' && (!isset($tags[$map[$id]]) || $tags[$map[$id]] === '')) {
                    $tags[$map[$id]] = $val;
                }
            } elseif (($id === 'APIC' || $id === 'PIC') && $data !== '' && $coverData === '') {
                $pic = music_id3_picture($data, $ver === 2);
                if ($pic !== null) {
                    $coverData = $pic['data'];
                    $coverExt = $pic['ext'];
                }
            }
        }

        $res = $empty;
        foreach (array('title', 'artist', 'album', 'genre') as $k) {
            if (isset($tags[$k])) {
                $res[$k] = music_tag_fix($tags[$k]);
            }
        }
        if ($coverData !== '' && strlen($coverData) > 256) {
            $res['has_cover'] = true;
            $res['cover_data'] = $coverData;
            $res['cover_ext'] = $coverExt;
        }
        return $res;
    }

    /** ID3 文本帧解码（编码字节 + 文本） */
    function music_id3_text($data)
    {
        if ($data === '') {
            return '';
        }
        $enc = ord($data[0]);
        $s = substr($data, 1);
        if ($enc === 1) {
            if (substr($s, 0, 2) === "\xFE\xFF") {
                $s = mb_convert_encoding(substr($s, 2), 'UTF-8', 'UTF-16BE');
            } elseif (substr($s, 0, 2) === "\xFF\xFE") {
                $s = mb_convert_encoding(substr($s, 2), 'UTF-8', 'UTF-16LE');
            } else {
                $s = mb_convert_encoding($s, 'UTF-8', 'UTF-16');
            }
        } elseif ($enc === 2) {
            $s = mb_convert_encoding($s, 'UTF-8', 'UTF-16BE');
        } elseif ($enc !== 3) {
            if (!mb_check_encoding($s, 'UTF-8')) {
                $s = mb_convert_encoding($s, 'UTF-8', 'GBK,GB18030,ISO-8859-1');
            }
        }
        return trim(str_replace("\x00", '', (string)$s));
    }

    /** ID3 APIC/PIC 封面解析 */
    function music_id3_picture($data, $v22 = false)
    {
        $n = strlen($data);
        $p = 1; // 跳过编码字节
        if ($v22) {
            if ($p + 3 > $n) {
                return null;
            }
            $mime = substr($data, $p, 3);
            $p += 3;
        } else {
            $end = strpos($data, "\x00", $p);
            if ($end === false) {
                return null;
            }
            $mime = substr($data, $p, $end - $p);
            $p = $end + 1;
        }
        if ($p >= $n) {
            return null;
        }
        $p++; // 图片类型
        $enc = ord($data[0]);
        if ($enc === 1 || $enc === 2) {
            while ($p + 1 < $n && !($data[$p] === "\x00" && $data[$p + 1] === "\x00")) {
                $p += 2;
            }
            $p += 2;
        } else {
            $end = strpos($data, "\x00", $p);
            if ($end === false) {
                return null;
            }
            $p = $end + 1;
        }
        if ($p >= $n) {
            return null;
        }
        $pic = substr($data, $p);
        $ext = '';
        if (substr($pic, 0, 2) === "\xFF\xD8") {
            $ext = 'jpg';
        } elseif (substr($pic, 0, 8) === "\x89PNG\r\n\x1A\n") {
            $ext = 'png';
        } elseif (substr($pic, 0, 4) === 'GIF8') {
            $ext = 'gif';
        } elseif (stripos($mime, 'png') !== false) {
            $ext = 'png';
        } elseif (stripos($mime, 'gif') !== false) {
            $ext = 'gif';
        } else {
            $ext = 'jpg';
        }
        return array('data' => $pic, 'ext' => $ext);
    }

    /**
     * 纯 PHP 读取 FLAC（含 ID3v2 前缀）的 Vorbis Comment 与 STREAMINFO。
     * 不依赖 ffprobe，解决部分服务器没有可执行文件、或 ffprobe 警告污染 JSON 时读不到标签的问题。
     * 返回字段与 music_tag_read() 一致，并额外带 cover_data / cover_ext。
     */
    function music_flac_meta($abs)
    {
        $empty = array(
            'title' => '', 'artist' => '', 'album' => '', 'genre' => '',
            'duration' => 0, 'has_cover' => false, 'cover_data' => '', 'cover_ext' => '',
        );
        if (!is_file($abs)) {
            return $empty;
        }
        $fp = @fopen($abs, 'rb');
        if (!$fp) {
            return $empty;
        }

        /* 有些 FLAC 前面带 ID3v2（foobar/部分抓轨工具会这样写），先跳过 */
        $head = fread($fp, 10);
        if (strlen($head) >= 10 && substr($head, 0, 3) === 'ID3') {
            $flags = ord($head[5]);
            $size = ((ord($head[6]) & 0x7F) << 21)
                  | ((ord($head[7]) & 0x7F) << 14)
                  | ((ord($head[8]) & 0x7F) << 7)
                  | (ord($head[9]) & 0x7F);
            $skip = 10 + $size + (($flags & 0x10) ? 10 : 0);
            if (fseek($fp, $skip) !== 0) {
                fclose($fp);
                return $empty;
            }
        } else {
            rewind($fp);
        }

        if (fread($fp, 4) !== 'fLaC') {
            fclose($fp);
            return $empty;
        }

        $res = $empty;
        $tags = array();
        for ($guard = 0; $guard < 128 && !feof($fp); $guard++) {
            $h = fread($fp, 4);
            if (strlen($h) < 4) {
                break;
            }
            $b0    = ord($h[0]);
            $last  = ($b0 & 0x80) !== 0;
            $type  = $b0 & 0x7F;
            $len   = (ord($h[1]) << 16) | (ord($h[2]) << 8) | ord($h[3]);

            if ($type === 0 && $len >= 34) {
                /* STREAMINFO：采样率 20bit + 总采样数 36bit */
                $data = fread($fp, 34);
                if (strlen($data) === 34) {
                    $b = unpack('C8', substr($data, 10, 8));
                    $rate = (($b[1] << 12) | ($b[2] << 4) | ($b[3] >> 4));
                    $total = ((($b[4] & 0x0F) << 32) | ($b[5] << 24) | ($b[6] << 16) | ($b[7] << 8) | $b[8]);
                    if ($rate > 0 && $total > 0) {
                        $res['duration'] = (int)round($total / $rate);
                    }
                }
                if ($len > 34) {
                    fseek($fp, $len - 34, SEEK_CUR);
                }
            } elseif ($type === 4 && $len > 0 && $len <= 4 * 1024 * 1024) {
                /* VORBIS_COMMENT */
                $data = fread($fp, $len);
                $n = strlen($data);
                $p = 0;
                if ($n >= 8) {
                    $vendorLen = unpack('V', substr($data, 0, 4));
                    $p = 4 + (int)$vendorLen[1];
                    if ($p >= 0 && $p + 4 <= $n) {
                        $count = unpack('V', substr($data, $p, 4));
                        $p += 4;
                        $count = min((int)$count[1], 10000);
                        for ($i = 0; $i < $count && $p + 4 <= $n; $i++) {
                            $clen = unpack('V', substr($data, $p, 4));
                            $p += 4;
                            $clen = (int)$clen[1];
                            if ($clen < 0 || $p + $clen > $n) {
                                break;
                            }
                            $line = substr($data, $p, $clen);
                            $p += $clen;
                            $eq = strpos($line, '=');
                            if ($eq === false) {
                                continue;
                            }
                            $k = strtolower(trim(substr($line, 0, $eq)));
                            $v = substr($line, $eq + 1);
                            if ($k !== '' && (!isset($tags[$k]) || trim((string)$tags[$k]) === '')) {
                                $tags[$k] = $v;
                            }
                        }
                    }
                }
            } elseif ($type === 6 && $len > 8 && $len <= 30 * 1024 * 1024) {
                /* PICTURE：内嵌封面 */
                $data = fread($fp, $len);
                $n = strlen($data);
                $p = 0;
                if ($n >= 8) {
                    $picType = unpack('N', substr($data, 0, 4)); $p = 4;
                    $mimeLen = unpack('N', substr($data, $p, 4)); $p += 4;
                    $mimeLen = (int)$mimeLen[1];
                    $mime = ($p + $mimeLen <= $n) ? substr($data, $p, $mimeLen) : '';
                    $p += $mimeLen;
                    if ($p + 4 <= $n) {
                        $descLen = unpack('N', substr($data, $p, 4)); $p += 4;
                        $p += (int)$descLen[1]; // 跳过描述
                    }
                    $p += 16; // 宽、高、色深、颜色数各 4 字节
                    if ($p + 4 <= $n) {
                        $dataLen = unpack('N', substr($data, $p, 4)); $p += 4;
                        $dataLen = (int)$dataLen[1];
                        if ($dataLen > 0 && $p + $dataLen <= $n) {
                            $pic = substr($data, $p, $dataLen);
                            if (strlen($pic) > 256) {
                                $ext = '';
                                if (substr($pic, 0, 2) === "\xFF\xD8") {
                                    $ext = 'jpg';
                                } elseif (substr($pic, 0, 8) === "\x89PNG\r\n\x1A\n") {
                                    $ext = 'png';
                                } elseif (substr($pic, 0, 4) === 'GIF8') {
                                    $ext = 'gif';
                                } elseif (substr($pic, 0, 4) === 'RIFF' && substr($pic, 8, 4) === 'WEBP') {
                                    $ext = 'webp';
                                }
                                if ($ext !== '') {
                                    $res['has_cover'] = true;
                                    $res['cover_data'] = $pic;
                                    $res['cover_ext'] = $ext;
                                }
                            }
                        }
                    }
                }
            } else {
                fseek($fp, $len, SEEK_CUR);
            }
            if ($last) {
                break;
            }
        }
        fclose($fp);

        $pick = function ($keys) use ($tags) {
            foreach ($keys as $k) {
                if (isset($tags[$k]) && trim((string)$tags[$k]) !== '') {
                    return music_tag_fix($tags[$k]);
                }
            }
            return '';
        };
        $res['title']  = $pick(array('title'));
        $res['artist'] = $pick(array('artist', 'album_artist', 'albumartist', 'performer', 'author'));
        $res['album']  = $pick(array('album'));
        $res['genre']  = $pick(array('genre'));
        if (trim($res['title']) === '') {
            $res['title'] = $pick(array('tracktitle', 'song'));
        }
        return $res;
    }

    /** 读取音频标签与时长：title/artist/album/genre/duration/has_cover */
    function music_tag_read($abs)
    {
        $empty = array('title' => '', 'artist' => '', 'album' => '', 'genre' => '',
            'duration' => 0, 'has_cover' => false, 'cover_data' => '', 'cover_ext' => '');
        $bin = music_ffmpeg();
        $res = $empty;
        if ($bin !== '' && is_file($abs)) {
            $probe = preg_replace('/ffmpeg(\.exe)?$/i', 'ffprobe$1', $bin);
            if (is_file($probe)) {
                @set_time_limit(120);
                $cmd = '"' . $probe . '" -v quiet -print_format json -show_format -show_streams "' . $abs . '"'
                    . (DIRECTORY_SEPARATOR === '\\' ? ' 2>NUL' : ' 2>/dev/null');
                $out = array();
                $rc = 1;
                @exec($cmd, $out, $rc);
                if ($rc === 0 && $out) {
                    $raw = implode("\n", $out);
                    /* 只取 JSON 本体，防止个别 ffprobe 版本在 stdout 前输出提示 */
                    $start = strpos($raw, '{');
                    $end = strrpos($raw, '}');
                    if ($start !== false && $end !== false && $end > $start) {
                        $raw = substr($raw, $start, $end - $start + 1);
                    }
                    $json = json_decode($raw, true);
                    if (is_array($json)) {
                        $tags = array();
                        if (isset($json['format']['tags']) && is_array($json['format']['tags'])) {
                            foreach ($json['format']['tags'] as $k => $v) {
                                $tags[strtolower((string)$k)] = $v;
                            }
                        }
                        /* 部分容器（ogg/opus）把标签放在流里 */
                        if (!empty($json['streams']) && is_array($json['streams'])) {
                            foreach ($json['streams'] as $s) {
                                if (isset($s['tags']) && is_array($s['tags'])) {
                                    foreach ($s['tags'] as $k => $v) {
                                        $k = strtolower((string)$k);
                                        if (!isset($tags[$k]) || trim((string)$tags[$k]) === '') {
                                            $tags[$k] = $v;
                                        }
                                    }
                                }
                            }
                        }
                        $pick = function ($keys) use ($tags) {
                            foreach ($keys as $k) {
                                if (isset($tags[$k]) && trim((string)$tags[$k]) !== '') {
                                    return music_tag_fix($tags[$k]);
                                }
                            }
                            return '';
                        };
                        $res['title']  = $pick(array('title'));
                        $res['artist'] = $pick(array('artist', 'album_artist', 'albumartist', 'performer', 'author'));
                        $res['album']  = $pick(array('album'));
                        $res['genre']  = $pick(array('genre'));
                        if (isset($json['format']['duration'])) {
                            $d = (float)$json['format']['duration'];
                            if ($d > 0) {
                                $res['duration'] = (int)round($d);
                            }
                        }
                        if (!empty($json['streams']) && is_array($json['streams'])) {
                            foreach ($json['streams'] as $s) {
                                if (isset($s['codec_type']) && $s['codec_type'] === 'video') {
                                    $res['has_cover'] = true;
                                    break;
                                }
                            }
                        }
                    }
                }
            }
        }

        /* FLAC 用纯 PHP 兜底/补齐，确保没有 ffprobe 也能读到歌曲自身信息 */
        if (strtolower(pathinfo($abs, PATHINFO_EXTENSION)) === 'flac') {
            $native = music_flac_meta($abs);
            foreach (array('title', 'artist', 'album', 'genre') as $k) {
                if (trim((string)$res[$k]) === '' && trim((string)$native[$k]) !== '') {
                    $res[$k] = $native[$k];
                }
            }
            if ((int)$res['duration'] <= 0 && (int)$native['duration'] > 0) {
                $res['duration'] = (int)$native['duration'];
            }
            if (!$res['has_cover'] && $native['has_cover']) {
                $res['has_cover'] = true;
            }
            if ($res['cover_data'] === '' && $native['cover_data'] !== '') {
                $res['cover_data'] = $native['cover_data'];
                $res['cover_ext'] = $native['cover_ext'];
            }
        }

        /* ID3v2 兜底：FLAC 前面挂 ID3、或 MP3 没有 ffprobe 时也能读标签/封面 */
        if (trim((string)$res['title']) === '' || trim((string)$res['artist']) === ''
            || trim((string)$res['album']) === '' || !$res['has_cover']) {
            $id3 = music_id3v2_meta($abs);
            foreach (array('title', 'artist', 'album', 'genre') as $k) {
                if (trim((string)$res[$k]) === '' && trim((string)$id3[$k]) !== '') {
                    $res[$k] = $id3[$k];
                }
            }
            if (!$res['has_cover'] && $id3['has_cover']) {
                $res['has_cover'] = true;
            }
            if ($res['cover_data'] === '' && $id3['cover_data'] !== '') {
                $res['cover_data'] = $id3['cover_data'];
                $res['cover_ext'] = $id3['cover_ext'];
            }
        }
        return $res;
    }

    /** 抽出内嵌封面，返回相对模板路径，失败返回空 */
    function music_cover_extract($abs, $base)
    {
        $dir = music_tpl_dir() . '/static/media/cover';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            return '';
        }

        /* FLAC 内嵌封面优先用纯 PHP 提取，服务器没有 ffmpeg 也能出图 */
        if (strtolower(pathinfo($abs, PATHINFO_EXTENSION)) === 'flac') {
            $native = music_flac_meta($abs);
            if (!empty($native['cover_data']) && strlen($native['cover_data']) > 256) {
                $ext = in_array($native['cover_ext'], array('jpg', 'png', 'gif', 'webp'), true)
                    ? $native['cover_ext'] : 'jpg';
                $name = $base . '.' . $ext;
                if (@file_put_contents($dir . '/' . $name, $native['cover_data']) > 256) {
                    return 'static/media/cover/' . $name;
                }
            }
        }

        $bin = music_ffmpeg();
        if ($bin === '' || !is_file($abs)) {
            return '';
        }
        $name = $base . '.jpg';
        $out = $dir . '/' . $name;
        $cmd = '"' . $bin . '" -hide_banner -loglevel error -y -i "' . $abs . '" -map 0:v:0 -c copy -frames:v 1 "' . $out . '" 2>&1';
        $log = array();
        $rc = 1;
        @exec($cmd, $log, $rc);
        if ($rc !== 0 || !is_file($out) || filesize($out) < 256) {
            $cmd = '"' . $bin . '" -hide_banner -loglevel error -y -i "' . $abs . '" -map 0:v:0 -c:v mjpeg -q:v 2 -frames:v 1 "' . $out . '" 2>&1';
            $log = array();
            $rc = 1;
            @exec($cmd, $log, $rc);
        }
        if ($rc === 0 && is_file($out) && filesize($out) >= 256) {
            return 'static/media/cover/' . $name;
        }
        if (is_file($out)) {
            @unlink($out);
        }
        return '';
    }

    /** 按名称取歌手 id，不存在则创建 */
    function music_artist_id($dou, $name, $avatar = '')
    {
        $name = music_txt($name, 80);
        if ($name === '') {
            return 0;
        }
        $row = music_one($dou, "SELECT `id` FROM `zd_music_artist` WHERE `name` = " . $dou->quote($name) . " LIMIT 1");
        if ($row) {
            return (int)$row['id'];
        }
        $dou->query("INSERT INTO `zd_music_artist` (`name`,`avatar`,`bio`,`hot`,`sort`) VALUES ("
            . $dou->quote($name) . "," . $dou->quote($avatar) . ",'',0,0)");
        return (int)$dou->insert_id();
    }

    /** 按专辑名 + 歌手取专辑 id，不存在则创建（旧签名保留，内部走 music_album_bind 去重） */
    function music_album_id($dou, $name, $artistId, $cover = '')
    {
        if (function_exists('music_album_bind')) {
            return music_album_bind($dou, $name, array((int)$artistId), $cover);
        }
        /* 极端情况（helper 未加载）下的兜底：仅按专辑名匹配 */
        $name = music_txt($name, 120);
        if ($name === '') {
            return 0;
        }
        $row = music_one($dou, "SELECT `id`,`cover` FROM `zd_music_album` WHERE `name` = " . $dou->quote($name) . " LIMIT 1");
        if ($row) {
            if ($cover !== '' && trim((string)$row['cover']) === '') {
                $dou->query("UPDATE `zd_music_album` SET `cover`=" . $dou->quote($cover) . " WHERE `id`=" . (int)$row['id']);
            }
            return (int)$row['id'];
        }
        $dou->query("INSERT INTO `zd_music_album` (`name`,`artist_id`,`cover`,`release_date`,`intro`) VALUES ("
            . $dou->quote($name) . "," . (int)$artistId . "," . $dou->quote($cover) . ","
            . $dou->quote(date('Y-m-d')) . ",'')");
        return (int)$dou->insert_id();
    }

    /** 老库补列：track.proxy / track.genre / track.mv（新装由 install.sql 建好） */
    function music_ensure_track_columns($dou)
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        foreach (array(
            'proxy' => "ALTER TABLE `zd_music_track` ADD COLUMN `proxy` VARCHAR(255) NOT NULL DEFAULT '' AFTER `file`",
            'mv'    => "ALTER TABLE `zd_music_track` ADD COLUMN `mv` VARCHAR(255) NOT NULL DEFAULT '' AFTER `proxy`",
            'genre' => "ALTER TABLE `zd_music_track` ADD COLUMN `genre` VARCHAR(60) NOT NULL DEFAULT '' AFTER `lyrics`",
        ) as $col => $sql) {
            $has = $dou->fetch_array($dou->query("SHOW COLUMNS FROM `zd_music_track` LIKE '" . $col . "'"));
            if (!$has) {
                @$dou->query($sql);
            }
        }
    }

    /** 允许上传的 MV 视频扩展名 */
    function music_video_exts()
    {
        return array('mp4', 'webm', 'm4v', 'mov', 'mkv', 'flv', 'avi');
    }

    /** 浏览器 <video> 可直接播放的视频扩展名 */
    function music_video_web_exts()
    {
        return array('mp4', 'webm', 'm4v', 'mov');
    }

    /** 视频上限：取 500MB 与 php.ini 限制的较小值 */
    function music_video_max()
    {
        $limit = 500 * 1024 * 1024;
        foreach (array('upload_max_filesize', 'post_max_size') as $k) {
            $v = trim((string)ini_get($k));
            if ($v === '') {
                continue;
            }
            $unit = strtolower(substr($v, -1));
            $num = (float)$v;
            if ($unit === 'g') {
                $num *= 1024 * 1024 * 1024;
            } elseif ($unit === 'm') {
                $num *= 1024 * 1024;
            } elseif ($unit === 'k') {
                $num *= 1024;
            }
            if ($k === 'post_max_size' && $num > 2 * 1024 * 1024) {
                $num -= 1024 * 1024;
            }
            if ($num > 0 && $num < $limit) {
                $limit = (int)$num;
            }
        }
        return $limit;
    }

    /** 接收一个 MV 视频文件，返回相对模板路径；失败写 music_last_error */
    function music_import_video($field)
    {
        music_last_error('');
        if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
            return '';
        }
        $f = $_FILES[$field];
        if (!isset($f['error']) || (int)$f['error'] === UPLOAD_ERR_NO_FILE) {
            return '';
        }
        if ((int)$f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            music_last_error('视频上传失败（错误码 ' . (int)$f['error'] . '）');
            return '';
        }
        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, music_video_exts(), true)) {
            music_last_error('不支持的视频格式：' . ($ext === '' ? '未知扩展名' : '.' . $ext));
            return '';
        }
        $max = music_video_max();
        if ((int)$f['size'] <= 0 || (int)$f['size'] > $max) {
            music_last_error('视频文件不能超过 ' . round($max / 1024 / 1024) . 'MB（受 PHP 上传限制）');
            return '';
        }
        $dir = music_tpl_dir() . '/static/media/video';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            music_last_error('媒体目录不可写：static/media/video');
            return '';
        }
        $name = date('Ymd') . '-' . substr(md5(uniqid('', true)), 0, 10) . '.' . $ext;
        if (!@move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
            music_last_error('保存视频失败，请检查目录权限');
            return '';
        }
        return 'static/media/video/' . $name;
    }

    /** 读取上传的 LRC 歌词文件，返回 UTF-8 文本（无时间轴返回空） */
    function music_lrc_read($field)
    {
        music_last_error('');
        if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
            return '';
        }
        $f = $_FILES[$field];
        if (!isset($f['error']) || (int)$f['error'] === UPLOAD_ERR_NO_FILE) {
            return '';
        }
        if ((int)$f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            music_last_error('歌词文件上传失败（错误码 ' . (int)$f['error'] . '）');
            return '';
        }
        if ((int)$f['size'] > 2 * 1024 * 1024) {
            music_last_error('歌词文件不能超过 2MB');
            return '';
        }
        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, array('lrc', 'txt'), true)) {
            music_last_error('歌词仅支持 .lrc / .txt 文件');
            return '';
        }
        $raw = @file_get_contents($f['tmp_name']);
        if ($raw === false) {
            music_last_error('读取歌词文件失败');
            return '';
        }
        $raw = str_replace("\xEF\xBB\xBF", '', $raw);
        if (function_exists('mb_check_encoding') && !mb_check_encoding($raw, 'UTF-8')) {
            $raw = @mb_convert_encoding($raw, 'UTF-8', 'GBK,GB18030,BIG5,ISO-8859-1');
        }
        $raw = str_replace(array("\r\n", "\r"), "\n", (string)$raw);
        if (!preg_match('/\[\d{1,2}:\d{1,2}(?:[.:]\d{1,3})?\]/', $raw)) {
            music_last_error('歌词文件里没有找到 [mm:ss.xx] 时间轴，请确认是 LRC 格式');
            return '';
        }
        return trim($raw);
    }

    /** 音频硬上限：分片上传不受 PHP post_max_size 影响，单独给 1GB 上限 */
    function music_audio_hard_max()
    {
        return 1024 * 1024 * 1024;
    }

    /** 已落盘音频的收尾：读标签、抽封面、按需生成播放副本 */
    function music_import_saved($abs, $ext)
    {
        $res = array('file' => '', 'proxy' => '', 'cover' => '', 'title' => '', 'artist' => '',
            'album' => '', 'genre' => '', 'duration' => 0, 'error' => '');
        $res['file'] = 'static/media/audio/' . basename($abs);
        $meta = music_tag_read($abs);
        $res['title']    = $meta['title'];
        $res['artist']   = $meta['artist'];
        $res['album']    = $meta['album'];
        $res['genre']    = $meta['genre'];
        $res['duration'] = (int)$meta['duration'];
        if (!empty($meta['has_cover'])) {
            $res['cover'] = music_cover_extract($abs, pathinfo($abs, PATHINFO_FILENAME));
        }
        if (!in_array($ext, music_audio_web_exts(), true)) {
            $proxy = music_audio_to_mp3($abs, true);
            if ($proxy !== '') {
                $res['proxy'] = 'static/media/audio/' . basename($proxy);
            } else {
                $res['error'] = '该格式浏览器无法直接播放，且 ffmpeg 生成播放副本失败；原文件已保留，但不建议入库';
            }
        }
        return $res;
    }

    /** 接收服务器本地已有文件（分片上传合并后调用），保留原格式并读标签 */
    function music_import_local($src, $origName, $maxBytes = 0)
    {
        $res = array('file' => '', 'proxy' => '', 'cover' => '', 'title' => '', 'artist' => '',
            'album' => '', 'genre' => '', 'duration' => 0, 'error' => '');
        music_last_error('');
        if (!is_file($src) || !is_readable($src)) {
            $res['error'] = '临时音频文件不存在或不可读';
            return $res;
        }
        $origName = basename(str_replace('\\', '/', (string)$origName));
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, music_audio_exts(), true)) {
            $res['error'] = '不支持的音频格式：' . ($ext === '' ? '未知扩展名' : '.' . $ext);
            return $res;
        }
        $max = $maxBytes > 0 ? (int)$maxBytes : music_audio_max();
        $size = (int)filesize($src);
        if ($size <= 0 || $size > $max) {
            $res['error'] = '音频文件不能超过 ' . round($max / 1024 / 1024) . 'MB';
            return $res;
        }
        $dir = music_tpl_dir() . '/static/media/audio';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            $res['error'] = '媒体目录不可写：static/media/audio';
            return $res;
        }
        $base = date('Ymd') . '-' . substr(md5(uniqid('', true)), 0, 10);
        $abs = $dir . '/' . $base . '.' . $ext;
        $moved = @rename($src, $abs);
        if (!$moved) {
            $moved = @copy($src, $abs);
            if ($moved) {
                @unlink($src);
            }
        }
        if (!$moved) {
            $res['error'] = '保存音频文件失败，请检查目录权限';
            return $res;
        }
        return music_import_saved($abs, $ext);
    }

    /** 接收单个音频文件（内部用）：保留原格式、读标签、抽封面、必要时生成播放旁路 */
    function music_import_file($f)
    {
        music_last_error('');
        if (!is_array($f) || !isset($f['error']) || (int)$f['error'] === UPLOAD_ERR_NO_FILE) {
            return array('file' => '', 'proxy' => '', 'cover' => '', 'title' => '', 'artist' => '',
                'album' => '', 'genre' => '', 'duration' => 0, 'error' => '');
        }
        if ((int)$f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            $errs = array(
                UPLOAD_ERR_INI_SIZE => '文件超过 php.ini 的 upload_max_filesize 限制',
                UPLOAD_ERR_FORM_SIZE => '文件超过表单大小限制',
                UPLOAD_ERR_PARTIAL => '文件只上传了一部分',
                UPLOAD_ERR_NO_TMP_DIR => '缺少临时目录',
                UPLOAD_ERR_CANT_WRITE => '写入临时文件失败',
                UPLOAD_ERR_EXTENSION => '被 PHP 扩展中断',
            );
            $msg = isset($errs[(int)$f['error']]) ? $errs[(int)$f['error']] : '上传失败（错误码 ' . (int)$f['error'] . '）';
            music_last_error($msg);
            return array('file' => '', 'proxy' => '', 'cover' => '', 'title' => '', 'artist' => '',
                'album' => '', 'genre' => '', 'duration' => 0, 'error' => $msg);
        }
        $origName = basename(str_replace('\\', '/', (string)$f['name']));
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, music_audio_exts(), true)) {
            $msg = '不支持的音频格式：' . ($ext === '' ? '未知扩展名' : '.' . $ext);
            music_last_error($msg);
            return array('file' => '', 'proxy' => '', 'cover' => '', 'title' => '', 'artist' => '',
                'album' => '', 'genre' => '', 'duration' => 0, 'error' => $msg);
        }
        $max = music_audio_max();
        if ((int)$f['size'] <= 0 || (int)$f['size'] > $max) {
            $msg = '音频文件不能超过 ' . round($max / 1024 / 1024) . 'MB（受 PHP 上传限制）';
            music_last_error($msg);
            return array('file' => '', 'proxy' => '', 'cover' => '', 'title' => '', 'artist' => '',
                'album' => '', 'genre' => '', 'duration' => 0, 'error' => $msg);
        }
        $dir = music_tpl_dir() . '/static/media/audio';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            $msg = '媒体目录不可写：static/media/audio';
            music_last_error($msg);
            return array('file' => '', 'proxy' => '', 'cover' => '', 'title' => '', 'artist' => '',
                'album' => '', 'genre' => '', 'duration' => 0, 'error' => $msg);
        }
        $base = date('Ymd') . '-' . substr(md5(uniqid('', true)), 0, 10);
        $abs = $dir . '/' . $base . '.' . $ext;
        if (!@move_uploaded_file($f['tmp_name'], $abs)) {
            $msg = '保存上传文件失败，请检查目录权限';
            music_last_error($msg);
            return array('file' => '', 'proxy' => '', 'cover' => '', 'title' => '', 'artist' => '',
                'album' => '', 'genre' => '', 'duration' => 0, 'error' => $msg);
        }
        return music_import_saved($abs, $ext);
    }

/** 接收一个音频文件（支持多文件索引） */
    function music_import_audio($field, $index = null)
    {
        if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
            return music_import_file(null);
        }
        $f = $_FILES[$field];
        if ($index === null) {
            $one = $f;
        } else {
            $one = array();
            foreach (array('name', 'type', 'tmp_name', 'error', 'size') as $k) {
                $one[$k] = isset($f[$k][$index]) ? $f[$k][$index] : '';
            }
        }
        return music_import_file($one);
    }
}

/* 歌曲 INSERT/UPDATE 统一入口（供批量导入与编辑复用） */
if (!function_exists('music_track_save')) {
    function music_track_save($dou, $act, $id, $d)
    {
        if ($act === 'add' || $id <= 0) {
            $sql = "INSERT INTO `zd_music_track` (`title`,`artist_id`,`album_id`,`cover`,`file`,`proxy`,`genre`,`mv`,`duration`,`lyrics`,`play_count`,`created_at`) VALUES ("
                . $dou->quote($d['title']) . "," . (int)$d['artist_id'] . "," . (int)$d['album_id'] . ","
                . $dou->quote($d['cover']) . "," . $dou->quote($d['file']) . "," . $dou->quote($d['proxy']) . ","
                . $dou->quote($d['genre']) . "," . $dou->quote($d['mv']) . "," . (int)$d['duration'] . ","
                . $dou->quote($d['lyrics']) . "," . (int)$d['play_count'] . ",NOW())";
        } else {
            $sql = "UPDATE `zd_music_track` SET `title`=" . $dou->quote($d['title'])
                . ", `artist_id`=" . (int)$d['artist_id']
                . ", `album_id`=" . (int)$d['album_id']
                . ", `cover`=" . $dou->quote($d['cover'])
                . ", `file`=" . $dou->quote($d['file'])
                . ", `proxy`=" . $dou->quote($d['proxy'])
                . ", `genre`=" . $dou->quote($d['genre'])
                . ", `mv`=" . $dou->quote($d['mv'])
                . ", `duration`=" . (int)$d['duration']
                . ", `lyrics`=" . $dou->quote($d['lyrics'])
                . ", `play_count`=" . (int)$d['play_count']
                . " WHERE `id`=" . (int)$id;
        }
        if (!$dou->query($sql)) {
            return 0;
        }
        /* 返回歌曲 id：新增取自增 id，修改返回原 id（便于调用方写歌手关联） */
        return ($act === 'add' || $id <= 0) ? (int)$dou->insert_id() : (int)$id;
    }
}

    
if (!function_exists('music_upload')) {
    /**
     * 处理上传，返回相对模板目录的路径（static/media/...），失败返回空串。
     * $kind: cover | audio
     */
    function music_upload($field, $kind)
    {
        music_last_error('');
        if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
            return '';
        }
        $f = $_FILES[$field];
        if (!isset($f['error']) || (int)$f['error'] === UPLOAD_ERR_NO_FILE) {
            return '';
        }
        if ((int)$f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            $errs = array(
                UPLOAD_ERR_INI_SIZE => '文件超过 php.ini 的 upload_max_filesize 限制',
                UPLOAD_ERR_FORM_SIZE => '文件超过表单大小限制',
                UPLOAD_ERR_PARTIAL => '文件只上传了一部分',
                UPLOAD_ERR_NO_TMP_DIR => '缺少临时目录',
                UPLOAD_ERR_CANT_WRITE => '写入临时文件失败',
                UPLOAD_ERR_EXTENSION => '被 PHP 扩展中断',
            );
            music_last_error(isset($errs[(int)$f['error']]) ? $errs[(int)$f['error']] : '上传失败（错误码 ' . (int)$f['error'] . '）');
            return '';
        }
        $allowed = $kind === 'audio'
            ? music_audio_exts()
            : array('jpg', 'jpeg', 'png', 'gif', 'webp');
        $max = $kind === 'audio' ? music_audio_max() : 5 * 1024 * 1024;
        if ((int)$f['size'] <= 0 || (int)$f['size'] > $max) {
            music_last_error($kind === 'audio'
                ? '音频文件不能超过 ' . round($max / 1024 / 1024) . 'MB（受 PHP 上传限制）'
                : '图片需小于 5MB');
            return '';
        }
        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true)) {
            music_last_error('不支持的音频格式：' . ($ext === '' ? '未知扩展名' : '.' . $ext));
            return '';
        }
        if ($kind !== 'audio') {
            $info = @getimagesize($f['tmp_name']);
            if (!$info || empty($info[2])) {
                music_last_error('图片文件无法识别');
                return '';
            }
        }
        $sub = $kind === 'audio' ? 'audio' : 'cover';
        $tplDir = music_tpl_dir();
        $dir = $tplDir . '/static/media/' . $sub;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            music_last_error('媒体目录不可写：static/media/' . $sub);
            return '';
        }
        $name = date('Ymd') . '-' . substr(md5(uniqid('', true)), 0, 10) . '.' . $ext;
        $abs = $dir . '/' . $name;
        if (!@move_uploaded_file($f['tmp_name'], $abs)) {
            music_last_error('保存上传文件失败，请检查目录权限');
            return '';
        }
        /* audio 入库请走 music_import_audio()：保留原格式 + 读标签 + 按需生成播放副本 */
        return 'static/media/' . $sub . '/' . $name;
    }
}

if (!function_exists('music_del_file')) {
    /** 删除模板内媒体文件（仅 static/media 下） */
    function music_del_file($rel)
    {
        $rel = str_replace('\\', '/', (string)$rel);
        if (strpos($rel, 'static/media/') !== 0) {
            return;
        }
        if (strpos($rel, '..') !== false) {
            return;
        }
        $tplDir = music_tpl_dir();
        $abs = $tplDir . '/' . $rel;
        if (is_file($abs)) {
            @unlink($abs);
        }
    }
}

if (!function_exists('music_ids')) {
    /** 把逗号分隔的 id 串转成干净数组 */
    function music_ids($raw)
    {
        $out = array();
        foreach (preg_split('/[,\s]+/', (string)$raw) as $v) {
            $v = (int)$v;
            if ($v > 0) {
                $out[$v] = $v;
            }
        }
        return array_values($out);
    }
}

/* ============================================================
 * 多歌手（合作/合唱）支持
 * 一首歌可以绑定多位歌手：zd_music_track_artist 存关联，
 * zd_music_track.artist_id 仍保留为「主歌手」，兼容旧页面。
 * ============================================================ */
if (!function_exists('music_ensure_track_artist_table')) {
    /** 关联表不存在时自动创建，并把老数据的 artist_id 回填成一条关联 */
    function music_ensure_track_artist_table($dou)
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $exists = false;
        $res = @$dou->query("SHOW TABLES LIKE 'zd_music_track_artist'");
        if ($res) {
            $exists = (int)$dou->num_rows($res) > 0;
        }
        if (!$exists) {
            @$dou->query("CREATE TABLE IF NOT EXISTS `zd_music_track_artist` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `track_id` int(11) NOT NULL DEFAULT '0',
                `artist_id` int(11) NOT NULL DEFAULT '0',
                `sort` int(11) NOT NULL DEFAULT '100',
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_track_artist` (`track_id`,`artist_id`),
                KEY `idx_artist` (`artist_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
        /* 回填：每首歌至少有一条关联（幂等，只会插入缺失的组合） */
        if (function_exists('music_one')) {
            $has = music_one($dou, "SELECT `id` FROM `zd_music_track_artist` LIMIT 1");
            if (!$has) {
                @$dou->query("INSERT IGNORE INTO `zd_music_track_artist` (`track_id`,`artist_id`,`sort`) "
                    . "SELECT `id`,`artist_id`,100 FROM `zd_music_track` WHERE `artist_id` > 0");
            }
        }
    }
}

if (!function_exists('music_split_artists')) {
    /**
     * 把「刘德华,周杰伦」「刘德华 / 周杰伦」「A feat. B」拆成歌手名数组。
     * 英文名里的空格不会被拆开（如 Taylor Swift）。
     */
    function music_split_artists($value)
    {
        $value = trim((string)$value);
        if ($value === '') {
            return array();
        }
        $value = preg_replace('/\s+(?:feat\.?|ft\.?|featuring)\s+/i', ',', $value);
        $value = preg_replace('/\s*&\s*/', ',', $value);
        $parts = preg_split('/[,，、\/\\\\|;；]+/u', $value);
        if (!is_array($parts)) {
            $parts = preg_split('/[,，、\/\\\\|;；]+/', $value);
        }
        $out = array();
        foreach ((array)$parts as $p) {
            $p = music_txt($p, 80);
            if ($p !== '' && !in_array($p, $out, true)) {
                $out[] = $p;
            }
            if (count($out) >= 10) {
                break;
            }
        }
        return $out;
    }
}

if (!function_exists('music_track_artist_map')) {
    /**
     * 批量取歌曲的歌手 id 列表
     * @return array [track_id => [artist_id, ...]]
     */
    function music_track_artist_map($dou, array $trackIds)
    {
        $ids = array();
        foreach ($trackIds as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if (!$ids) {
            return array();
        }
        music_ensure_track_artist_table($dou);
        $map  = array();
        $rows = music_rows($dou, "SELECT `track_id`,`artist_id` FROM `zd_music_track_artist` "
            . "WHERE `track_id` IN (" . implode(',', $ids) . ") ORDER BY `sort` ASC, `id` ASC");
        foreach ($rows as $r) {
            $t = (int)$r['track_id'];
            $a = (int)$r['artist_id'];
            if ($t > 0 && $a > 0) {
                $map[$t][] = $a;
            }
        }
        return $map;
    }
}

if (!function_exists('music_track_artist_names')) {
    /**
     * 批量取歌曲的歌手名（多个用 " / " 连接）
     * @return array [track_id => '刘德华 / 周杰伦']
     */
    function music_track_artist_names($dou, array $trackIds)
    {
        $map = music_track_artist_map($dou, $trackIds);
        if (!$map) {
            return array();
        }
        $nameMap = array();
        foreach (music_rows($dou, "SELECT `id`,`name` FROM `zd_music_artist`") as $a) {
            $nameMap[(int)$a['id']] = (string)$a['name'];
        }
        $out = array();
        foreach ($map as $tid => $aids) {
            $names = array();
            foreach ($aids as $aid) {
                if ($aid > 0 && isset($nameMap[$aid]) && $nameMap[$aid] !== '') {
                    $names[] = $nameMap[$aid];
                }
            }
            if ($names) {
                $out[$tid] = implode(' / ', $names);
            }
        }
        return $out;
    }
}

if (!function_exists('music_set_track_artists')) {
    /**
     * 保存一首歌的歌手关联，返回主歌手 id（第一个）。
     * $names 为空时不动原关联，返回 0。
     */
    function music_set_track_artists($dou, $trackId, array $names)
    {
        $trackId = (int)$trackId;
        if ($trackId <= 0) {
            return 0;
        }
        $ids = array();
        foreach ($names as $n) {
            $aid = music_artist_id($dou, $n);
            if ($aid > 0 && !in_array($aid, $ids, true)) {
                $ids[] = $aid;
            }
        }
        if (!$ids) {
            return 0;
        }
        music_ensure_track_artist_table($dou);
        $dou->query("DELETE FROM `zd_music_track_artist` WHERE `track_id` = " . $trackId);
        $sort = 100;
        foreach ($ids as $aid) {
            @$dou->query("INSERT IGNORE INTO `zd_music_track_artist` (`track_id`,`artist_id`,`sort`) VALUES ("
                . $trackId . "," . (int)$aid . "," . (int)$sort . ")");
            $sort += 10;
        }
        return (int)$ids[0];
    }
}

/* 老库自动补 proxy / genre 列（新装由 install.sql 建好） */
if (isset($music) && $music instanceof MusicCenter && isset($dou) && is_object($dou)
    && $music->tableExists('zd_music_track')) {
    music_ensure_track_columns($dou);
}

if (!function_exists('music_ensure_upload_menu')) {
    /** 老安装补「歌曲上传」菜单；已有但指向旧文件时切到新版 */
    function music_ensure_upload_menu($dou)
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $has = $dou->fetch_array($dou->query(
            "SELECT `m_e` FROM `zd_adminlist` WHERE `t_e`='music' AND `m_e`='musicupload' LIMIT 1"
        ));
        if (!$has) {
            /* 老安装的歌曲管理/歌单/轮播 count 是 5/6/7，先整体后移，避免与「歌曲上传」抢同一序号 */
            @$dou->query("UPDATE `zd_adminlist` SET `count`=`count`+1 "
                . "WHERE `t_e`='music' AND `m_e` IN ('musictrack','musicplaylist','musicbanner') AND `count`>=5");
            @$dou->query("INSERT INTO `zd_adminlist` (`t_e`,`m_e`,`table`,`menu`,`url`,`page`,`count`) VALUES "
                . "('music','musicupload','音乐站','歌曲上传','index.php?/music/musicupload','system/musicupload3.php',5)");
        } else {
            /* 已安装过旧版：菜单仍指向旧文件名时，切到新版页面 */
            @$dou->query("UPDATE `zd_adminlist` SET `page`='system/musicupload3.php' "
                . "WHERE `t_e`='music' AND `m_e`='musicupload' AND `page`<>'system/musicupload3.php'");
        }
        /* 同步把歌曲/歌手/专辑管理切到新版页面；只在对应文件确实已释放时执行，避免把菜单指空 */
        if (defined('ROOT_PATH')) {
            $map = array(
                'musictrack'    => 'system/musictrack2.php',
                'musicartist'   => 'system/musicartist5.php',
                'musicalbum'    => 'system/musicalbum5.php',
                'musicplaylist' => 'system/musicplaylist2.php',
                'musicbanner'   => 'system/musicbanner2.php',
                'musicinfo'     => 'system/musicinfo7.php',
                'musiccomment'  => 'system/musiccomment6.php',
            );
            foreach ($map as $mE => $mPage) {
                if (is_file(rtrim(ROOT_PATH, '/\\') . '/admin/' . $mPage)) {
                    @$dou->query("UPDATE `zd_adminlist` SET `page`='" . $mPage . "' "
                        . "WHERE `t_e`='music' AND `m_e`='" . $mE . "' AND `page`<>'" . $mPage . "'");
                }
            }
        }
    }
}
if (isset($dou) && is_object($dou)) {
    music_ensure_upload_menu($dou);
}

/* ============================================================
 * 专辑多歌手（合唱专辑 / 合辑）
 *   关联表 zd_music_album_artist；老库首次使用时自动建表，无需重装。
 *   规则：
 *     1. 一张专辑可绑定多位歌手，第一位作为主歌手（album.artist_id）；
 *     2. 上传/编辑歌曲时按「专辑名」查重：已存在就复用并补充歌手，
 *        不再为同一张专辑反复新建记录。
 * ============================================================ */
if (!function_exists('music_ensure_album_artist_table')) {
    function music_ensure_album_artist_table($dou)
    {
        static $done = false;
        if ($done) {
            return true;
        }
        $done = true;
        @$dou->query("CREATE TABLE IF NOT EXISTS `zd_music_album_artist` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `album_id` int(11) NOT NULL DEFAULT '0',
  `artist_id` int(11) NOT NULL DEFAULT '0',
  `sort` int(11) NOT NULL DEFAULT '100',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_album_artist` (`album_id`,`artist_id`),
  KEY `idx_artist` (`artist_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        /* 老数据回填：把专辑原有主歌手补进关联表，保证前后台显示一致 */
        @$dou->query("INSERT IGNORE INTO `zd_music_album_artist` (`album_id`,`artist_id`,`sort`)"
            . " SELECT `id`,`artist_id`,100 FROM `zd_music_album` WHERE `artist_id` > 0");
        return true;
    }
}

if (!function_exists('music_album_artist_map')) {
    /**
     * 批量取专辑的歌手 id 列表
     * @return array [album_id => [artist_id, ...]]
     */
    function music_album_artist_map($dou, array $albumIds)
    {
        $ids = array();
        foreach ($albumIds as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if (!$ids) {
            return array();
        }
        music_ensure_album_artist_table($dou);
        $map  = array();
        $rows = music_rows($dou, "SELECT `album_id`,`artist_id` FROM `zd_music_album_artist` "
            . "WHERE `album_id` IN (" . implode(',', $ids) . ") ORDER BY `sort` ASC, `id` ASC");
        foreach ($rows as $r) {
            $al = (int)$r['album_id'];
            $ar = (int)$r['artist_id'];
            if ($al > 0 && $ar > 0) {
                $map[$al][] = $ar;
            }
        }
        return $map;
    }
}

if (!function_exists('music_album_artist_names')) {
    /**
     * 批量取专辑的歌手名（多个用 " / " 连接）
     * @return array [album_id => '刘德华 / 周杰伦']
     */
    function music_album_artist_names($dou, array $albumIds)
    {
        $map = music_album_artist_map($dou, $albumIds);
        if (!$map) {
            return array();
        }
        $nameMap = array();
        foreach (music_rows($dou, "SELECT `id`,`name` FROM `zd_music_artist`") as $a) {
            $nameMap[(int)$a['id']] = (string)$a['name'];
        }
        $out = array();
        foreach ($map as $al => $aids) {
            $names = array();
            foreach ($aids as $aid) {
                if (isset($nameMap[$aid]) && $nameMap[$aid] !== '') {
                    $names[] = $nameMap[$aid];
                }
            }
            if ($names) {
                $out[$al] = implode(' / ', $names);
            }
        }
        return $out;
    }
}

if (!function_exists('music_set_album_artists')) {
    /**
     * 保存一张专辑的歌手关联，返回主歌手 id（第一个）。
     * $names 为空表示清空关联（主歌手置 0）。
     */
    function music_set_album_artists($dou, $albumId, array $names)
    {
        $albumId = (int)$albumId;
        if ($albumId <= 0) {
            return 0;
        }
        music_ensure_album_artist_table($dou);
        $ids = array();
        foreach ($names as $n) {
            if (is_int($n) || (is_string($n) && ctype_digit(trim($n)))) {
                $aid = (int)$n;
            } else {
                $aid = music_artist_id($dou, $n);
            }
            if ($aid > 0 && !in_array($aid, $ids, true)) {
                $ids[] = $aid;
            }
        }
        @$dou->query("DELETE FROM `zd_music_album_artist` WHERE `album_id` = " . $albumId);
        $sort = 100;
        foreach ($ids as $aid) {
            @$dou->query("INSERT IGNORE INTO `zd_music_album_artist` (`album_id`,`artist_id`,`sort`) VALUES ("
                . $albumId . "," . (int)$aid . "," . (int)$sort . ")");
            $sort += 10;
        }
        $primary = $ids ? (int)$ids[0] : 0;
        @$dou->query("UPDATE `zd_music_album` SET `artist_id`=" . $primary . " WHERE `id`=" . $albumId);
        return $primary;
    }
}

if (!function_exists('music_album_bind')) {
    /**
     * 按专辑名绑定专辑（上传 / 歌曲编辑专用）
     *  · 同名专辑已存在：直接复用，并把本次的歌手补进关联表，不再新建；
     *  · 不存在：新建一张，写入全部歌手。
     * @param mixed $artists 歌手 id / 歌手名，可单个也可数组
     * @return int 专辑 id
     */
    function music_album_bind($dou, $name, $artists, $cover = '')
    {
        $name = music_txt($name, 120);
        if ($name === '') {
            return 0;
        }
        if (!is_array($artists)) {
            $artists = array($artists);
        }
        $ids = array();
        foreach ($artists as $a) {
            if (is_int($a) || (is_string($a) && ctype_digit(trim($a)))) {
                $id = (int)$a;
            } else {
                $id = music_artist_id($dou, $a);
            }
            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        music_ensure_album_artist_table($dou);

        /* 1) 同名专辑：复用 */
        $rows = music_rows($dou, "SELECT `id`,`cover`,`artist_id` FROM `zd_music_album`"
            . " WHERE `name` = " . $dou->quote($name) . " ORDER BY `id` ASC");
        if ($rows) {
            $cands = array();
            foreach ($rows as $r) {
                $cands[(int)$r['id']] = $r;
            }
            $relMap = music_album_artist_map($dou, array_keys($cands));
            $albumId = 0;
            /* 优先复用已经含本次歌手的同名专辑（历史脏数据里同名多张时更准） */
            if ($ids) {
                foreach ($cands as $aid => $r) {
                    $cur = isset($relMap[$aid]) ? $relMap[$aid] : array();
                    if ((int)$r['artist_id'] > 0) {
                        $cur[] = (int)$r['artist_id'];
                    }
                    if (array_intersect($ids, array_unique($cur))) {
                        $albumId = (int)$aid;
                        break;
                    }
                }
            }
            if ($albumId === 0) {
                $keys    = array_keys($cands);
                $albumId = (int)$keys[0];
            }
            if ($ids) {
                $sort = 100;
                foreach ($ids as $aid) {
                    @$dou->query("INSERT IGNORE INTO `zd_music_album_artist` (`album_id`,`artist_id`,`sort`) VALUES ("
                        . $albumId . "," . (int)$aid . "," . (int)$sort . ")");
                    $sort += 10;
                }
                if ((int)$cands[$albumId]['artist_id'] === 0) {
                    @$dou->query("UPDATE `zd_music_album` SET `artist_id`=" . (int)$ids[0]
                        . " WHERE `id`=" . $albumId);
                }
            }
            if ($cover !== '' && trim((string)$cands[$albumId]['cover']) === '') {
                @$dou->query("UPDATE `zd_music_album` SET `cover`=" . $dou->quote($cover)
                    . " WHERE `id`=" . $albumId);
            }
            return $albumId;
        }

        /* 2) 不存在：新建 */
        $primary = $ids ? (int)$ids[0] : 0;
        $dou->query("INSERT INTO `zd_music_album` (`name`,`artist_id`,`cover`,`release_date`,`intro`) VALUES ("
            . $dou->quote($name) . "," . $primary . "," . $dou->quote($cover) . ","
            . $dou->quote(date('Y-m-d')) . ",'')");
        $albumId = (int)$dou->insert_id();
        if ($albumId > 0 && $ids) {
            $sort = 100;
            foreach ($ids as $aid) {
                @$dou->query("INSERT IGNORE INTO `zd_music_album_artist` (`album_id`,`artist_id`,`sort`) VALUES ("
                    . $albumId . "," . (int)$aid . "," . (int)$sort . ")");
                $sort += 10;
            }
        }
        return $albumId;
    }
}


