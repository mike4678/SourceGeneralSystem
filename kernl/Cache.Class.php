<?php
/* ---------------------------------------------------- */
/* 程序名称: 统一缓存层（Redis / 文件 / 关闭）
/* 设计要点：
/*  1. 驱动顺序 auto：Redis 可用就用 Redis，连不上自动降级为文件缓存，
/*     两者都不可用时静默降级为“不缓存”，绝不影响站点正常访问；
/*  2. 配置全部存在 zd_system_setting，后台「系统 → 缓存与Redis」可视化修改；
/*  3. key 自动加站点前缀（sc:<站点哈希>:<自定义前缀>:），同一台 Redis 可被多站共用；
/*  4. 系统设置表整表缓存（System::Info 不再每次查库），写库时由 Db 层自动失效；
/*  5. 提供命中率统计，便于后台观察效果。
/* ---------------------------------------------------- */

class Cache
{
    /** 驱动：redis / file / none */
    private static $driver = 'none';
    /** 是否启用缓存 */
    private static $enabled = false;
    /** 站点级前缀，形如 sc:1a2b3c4d: */
    private static $sitePrefix = 'sc:';
    /** 用户自定义前缀 */
    private static $userPrefix = 'sc';
    /** @var RedisClient|null */
    private static $redis = null;
    /** 连接/运行错误（用于后台展示） */
    private static $error = '';
    /** 本进程内命中的 key => 值（省掉重复的网络往返） */
    private static $memo = array();
    private static $hits = 0;
    private static $misses = 0;
    private static $booted = false;
    /** 系统设置数组缓存 */
    private static $settings = null;
    private static $defaultTtl = 300;
    /** 模板页面缓存（整页），默认开启：缓存可用时所有前台模板自动生效 */
    private static $pageCache = true;
    private static $pageTtl = 120;

    /* ================= 启动 ================= */

    /** @param Db $db */
    public static function boot($db)
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        $cfg = self::loadConfig($db);
        self::$userPrefix = $cfg['prefix'] !== '' ? $cfg['prefix'] : 'sc';
        self::$sitePrefix = 'sc:' . substr(md5(defined('ROOT_PATH') ? ROOT_PATH : __DIR__), 0, 8) . ':' . self::$userPrefix . ':';
        self::$defaultTtl = (int)$cfg['ttl'] > 0 ? (int)$cfg['ttl'] : 300;
        self::$pageCache  = $cfg['page_cache'] !== '0';
        self::$pageTtl    = (int)$cfg['page_ttl'] > 0 ? (int)$cfg['page_ttl'] : 120;

        if ($cfg['driver'] === 'none') {
            self::$driver = 'none';
            self::$enabled = false;
            return;
        }
        self::$enabled = true;

        if ($cfg['driver'] === 'file') {
            self::$driver = 'file';
            return;
        }

        /* auto / redis：先尝试 Redis，失败则降级文件 */
        if ($cfg['host'] !== '') {
            try {
                self::$redis = new RedisClient(array(
                    'host'     => $cfg['host'],
                    'port'     => $cfg['port'],
                    'password' => $cfg['password'],
                    'database' => $cfg['database'],
                    'timeout'  => $cfg['timeout'],
                ));
                self::$redis->connect();
                self::$redis->ping();
                self::$driver = 'redis';
                return;
            } catch (Exception $e) {
                self::$error = $e->getMessage();
                self::$redis = null;
                self::log('Redis 不可用，已降级为文件缓存：' . $e->getMessage());
            }
        }

        self::$driver = 'file';
        if ($cfg['driver'] === 'redis' && self::$error !== '') {
            /* 明确要求用 Redis 但连不上：仍然降级，只是把错误留在后台显示 */
            self::$driver = 'file';
        }
    }

    /** 从数据库读配置（此时不能走 System::Info，避免递归） */
    private static function loadConfig($db)
    {
        $cfg = array(
            'driver'   => 'auto',
            'host'     => '',
            'port'     => 6379,
            'password' => '',
            'database' => 0,
            'prefix'   => 'sc',
            'timeout'  => 2,
            'ttl'      => 300,
            'page_cache' => '1',
            'page_ttl'   => 120,
        );
        $map = array(
            'cache_driver'   => 'driver',
            'redis_host'     => 'host',
            'redis_port'     => 'port',
            'redis_password' => 'password',
            'redis_db'       => 'database',
            'redis_prefix'   => 'prefix',
            'redis_timeout'  => 'timeout',
            'cache_ttl'      => 'ttl',
            'page_cache'     => 'page_cache',
            'page_cache_ttl' => 'page_ttl',
        );
        if (!is_object($db) || !method_exists($db, 'query')) {
            return $cfg;
        }
        $res = @$db->query("SELECT `vars`,`value` FROM `zd_system_setting` WHERE `vars` IN ('cache_driver','redis_host','redis_port','redis_password','redis_db','redis_prefix','redis_timeout','cache_ttl','page_cache','page_cache_ttl')");
        if (!$res) {
            return $cfg;
        }
        while ($row = $db->fetch_assoc($res)) {
            if (!isset($map[$row['vars']])) {
                continue;
            }
            $key = $map[$row['vars']];
            $val = (string)$row['value'];
            if ($key === 'port' || $key === 'database' || $key === 'ttl' || $key === 'page_ttl') {
                $cfg[$key] = (int)$val;
            } elseif ($key === 'timeout') {
                $cfg[$key] = (float)$val;
            } elseif ($key === 'password') {
                $cfg[$key] = $val;   // 允许加密串，由后台写入时决定
            } else {
                $cfg[$key] = $val;
            }
        }
        if ($cfg['driver'] === '') {
            $cfg['driver'] = 'auto';
        }
        if (!in_array($cfg['driver'], array('auto', 'redis', 'file', 'none'), true)) {
            $cfg['driver'] = 'auto';
        }
        if ($cfg['port'] <= 0) {
            $cfg['port'] = 6379;
        }
        if ($cfg['timeout'] <= 0) {
            $cfg['timeout'] = 2;
        }
        return $cfg;
    }

    /* ================= 状态 ================= */

    public static function isEnabled()
    {
        return self::$enabled && self::$driver !== 'none';
    }

    public static function driver()
    {
        return self::$driver;
    }

    /** 模板整页缓存是否开启（后台“缓存与Redis”可关） */
    public static function pageCacheEnabled()
    {
        return self::isEnabled() && self::$pageCache;
    }

    /** 模板整页缓存过期时间（秒） */
    public static function pageTtl()
    {
        return self::$pageTtl > 0 ? self::$pageTtl : 120;
    }

    public static function driverLabel()
    {
        if (self::$driver === 'redis') {
            return 'Redis';
        }
        if (self::$driver === 'file') {
            return '文件缓存';
        }
        return '未启用';
    }

    /** @return RedisClient|null */
    public static function redis()
    {
        return self::$redis;
    }

    public static function error()
    {
        return self::$error;
    }

    public static function stats()
    {
        $total = self::$hits + self::$misses;
        return array(
            'driver'   => self::$driver,
            'enabled'  => self::$enabled,
            'hits'     => self::$hits,
            'misses'   => self::$misses,
            'hit_rate' => $total > 0 ? round(self::$hits * 100 / $total, 1) : 0,
            'keys'     => self::count(),
            'error'    => self::$error,
            'prefix'   => self::$sitePrefix,
        );
    }

    public static function count()
    {
        if (!self::isEnabled()) {
            return 0;
        }
        if (self::$driver === 'redis' && self::$redis) {
            try {
                $keys = self::$redis->keysByPrefix(self::$sitePrefix, 1000);
                return count($keys);
            } catch (Exception $e) {
                self::degrade($e);
                return 0;
            }
        }
        $files = glob(self::fileDir() . '/*.cache');
        return is_array($files) ? count($files) : 0;
    }

    /* ================= 读写 ================= */

    public static function get($key, $default = null)
    {
        if (!self::isEnabled()) {
            return $default;
        }
        $full = self::key($key);
        if (array_key_exists($full, self::$memo)) {
            self::$hits++;
            return self::$memo[$full];
        }
        if (self::$driver === 'redis' && self::$redis) {
            try {
                $raw = self::$redis->get($full);
            } catch (Exception $e) {
                self::degrade($e);
                return self::get($key, $default);
            }
            if ($raw === null || $raw === false) {
                self::$misses++;
                return $default;
            }
            $value = self::decode($raw);
            if ($value === self::MISS()) {
                self::$misses++;
                return $default;
            }
            self::$hits++;
            self::$memo[$full] = $value;
            return $value;
        }

        /* 文件驱动 */
        $value = self::fileGet($full);
        if ($value === self::MISS()) {
            self::$misses++;
            return $default;
        }
        self::$hits++;
        self::$memo[$full] = $value;
        return $value;
    }

    public static function set($key, $value, $ttl = 0)
    {
        if (!self::isEnabled()) {
            return false;
        }
        $full = self::key($key);
        $ttl = $ttl > 0 ? (int)$ttl : self::$defaultTtl;
        unset(self::$memo[$full]);

        if (self::$driver === 'redis' && self::$redis) {
            try {
                self::$redis->set($full, self::encode($value), $ttl);
                return true;
            } catch (Exception $e) {
                self::degrade($e);
                return self::fileSet($full, $value, $ttl);
            }
        }
        return self::fileSet($full, $value, $ttl);
    }

    public static function delete($key)
    {
        if (!self::isEnabled()) {
            return false;
        }
        $full = self::key($key);
        unset(self::$memo[$full]);
        if (self::$driver === 'redis' && self::$redis) {
            try {
                self::$redis->del($full);
                return true;
            } catch (Exception $e) {
                self::degrade($e);
            }
        }
        $file = self::filePath($full);
        if (is_file($file)) {
            @unlink($file);
        }
        return true;
    }

    /** 别名，语义更贴近“让缓存失效” */
    public static function forget($key)
    {
        return self::delete($key);
    }

    /**
     * 缓存穿透保护：命中直接返回，未命中执行 $callback 并写入。
     * $callback 返回 null / false 时不写缓存。
     */
    public static function remember($key, $ttl, $callback)
    {
        if (!self::isEnabled()) {
            return call_user_func($callback);
        }
        $sentinel = new stdClass();
        $value = self::get($key, $sentinel);
        if ($value !== $sentinel) {
            return $value;
        }
        $value = call_user_func($callback);
        if ($value !== null && $value !== false) {
            self::set($key, $value, $ttl);
        }
        return $value;
    }

    /** 计数器（播放量、访问量等），返回自增后的值 */
    public static function incr($key, $by = 1, $ttl = 0)
    {
        if (!self::isEnabled()) {
            return false;
        }
        $full = self::key($key);
        unset(self::$memo[$full]);
        if (self::$driver === 'redis' && self::$redis) {
            try {
                $val = self::$redis->incrBy($full, $by);
                if ($ttl > 0 && $val === (int)$by) {
                    self::$redis->expire($full, $ttl);
                }
                return $val;
            } catch (Exception $e) {
                self::degrade($e);
                return false;
            }
        }
        $current = (int)self::fileGet($full);
        $current += (int)$by;
        self::fileSet($full, $current, $ttl > 0 ? $ttl : self::$defaultTtl);
        return $current;
    }

    /** 清空本站前缀下的所有缓存 */
    public static function flush()
    {
        if (!self::isEnabled()) {
            return 0;
        }
        self::$memo = array();
        $removed = 0;
        if (self::$driver === 'redis' && self::$redis) {
            try {
                /* 页面缓存会按 URL 生成大量键，单轮 SCAN 有上限，循环清到扫不到为止 */
                for ($round = 0; $round < 50; $round++) {
                    $keys = self::$redis->keysByPrefix(self::$sitePrefix, 10000);
                    if (!$keys) {
                        break;
                    }
                    foreach (array_chunk($keys, 200) as $chunk) {
                        if ($chunk) {
                            self::$redis->del($chunk);
                            $removed += count($chunk);
                        }
                    }
                }
                return $removed;
            } catch (Exception $e) {
                self::degrade($e);
            }
        }
        foreach ((array)glob(self::fileDir() . '/*.cache') as $f) {
            if (is_file($f) && @unlink($f)) {
                $removed++;
            }
        }
        return $removed;
    }

    /* ================= 系统设置缓存 ================= */

    /** 返回全部系统设置（关联数组），正常情况下每个请求只查一次库 */
    public static function settings($db = null)
    {
        if (self::$settings !== null) {
            return self::$settings;
        }
        $loader = function () use ($db) {
            $out = array();
            if (!is_object($db) || !method_exists($db, 'query')) {
                return $out;
            }
            $res = @$db->query("SELECT `vars`,`value` FROM `zd_system_setting`");
            if (!$res) {
                return $out;
            }
            while ($row = $db->fetch_assoc($res)) {
                $out[(string)$row['vars']] = (string)$row['value'];
            }
            return $out;
        };
        $data = self::isEnabled() ? self::remember('sys:settings', 900, $loader) : $loader();
        if (!is_array($data)) {
            $data = $loader();
        }
        self::$settings = $data;
        return self::$settings;
    }

    /** 设置被修改后调用（Db 写 zd_system_setting 时自动触发） */
    public static function forgetSettings()
    {
        self::$settings = null;
        if (self::isEnabled()) {
            self::delete('sys:settings');
        }
    }

    /* ================= 内部：key / 编解码 / 文件 ================= */

    public static function key($key)
    {
        $key = (string)$key;
        if (strpos($key, self::$sitePrefix) === 0) {
            return $key;
        }
        return self::$sitePrefix . $key;
    }

    private static function encode($value)
    {
        $data = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($data === false) {
            /* 资源/闭包等无法 JSON 化的值不缓存 */
            return 's:' . base64_encode(serialize(null));
        }
        return 'j:' . $data;
    }

    private static function decode($raw)
    {
        $raw = (string)$raw;
        if ($raw === '' || strpos($raw, ':') === false) {
            return self::MISS();
        }
        $tag = substr($raw, 0, 2);
        $body = substr($raw, 2);
        if ($tag === 'j:') {
            $val = json_decode($body, true);
            if ($val === null && strtolower($body) !== 'null') {
                return self::MISS();
            }
            return $val;
        }
        if ($tag === 's:') {
            $val = @unserialize(base64_decode($body));
            return $val;
        }
        return self::MISS();
    }

    private static function MISS()
    {
        static $m = null;
        if ($m === null) {
            $m = new stdClass();
        }
        return $m;
    }

    private static function fileDir()
    {
        $dir = (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__) . '/') . 'kernl/cache/store';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        return rtrim($dir, '/\\');
    }

    private static function filePath($fullKey)
    {
        return self::fileDir() . '/' . sha1($fullKey) . '.cache';
    }

    private static function fileGet($fullKey)
    {
        $file = self::filePath($fullKey);
        if (!is_file($file)) {
            return self::MISS();
        }
        $fp = @fopen($file, 'rb');
        if (!$fp) {
            return self::MISS();
        }
        $expire = (int)fgets($fp);
        if ($expire > 0 && $expire < time()) {
            fclose($fp);
            @unlink($file);
            return self::MISS();
        }
        $body = stream_get_contents($fp);
        fclose($fp);
        $val = self::decode($body);
        return $val;
    }

    private static function fileSet($fullKey, $value, $ttl)
    {
        $file = self::filePath($fullKey);
        $tmp = $file . '.' . getmypid() . '.tmp';
        $payload = (time() + max(1, (int)$ttl)) . "\n" . self::encode($value);
        if (@file_put_contents($tmp, $payload, LOCK_EX) === false) {
            return false;
        }
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            return false;
        }
        return true;
    }

    /* ================= 降级与日志 ================= */

    private static function degrade(Exception $e)
    {
        self::$error = $e->getMessage();
        self::$redis = null;
        self::$driver = self::$enabled ? 'file' : 'none';
        self::log('Redis 运行异常，本请求内降级为文件缓存：' . $e->getMessage());
    }

    private static function log($msg)
    {
        $dir = (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__) . '/') . 'logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        @file_put_contents($dir . '/cache.log', '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL, FILE_APPEND);
    }
}