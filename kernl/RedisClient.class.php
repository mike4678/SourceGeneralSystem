<?php
/* ---------------------------------------------------- */
/* 程序名称: 纯 PHP Redis 客户端（RESP 协议）
/* 说明：
/*  1. 不依赖 phpredis 扩展、不依赖 composer 包，任何 PHP 5.6+ / 7.x / 8.x 都能用；
/*  2. 只实现本站用到的命令（字符串、哈希、SCAN、INFO 等），够用且没有额外负担；
/*  3. 连接失败/超时/服务端报错统一抛 ScRedisException，由 Cache 层捕获并自动降级；
/*  4. 支持 AUTH、SELECT、前缀由上层拼接（本类不隐藏 key）。
/* ---------------------------------------------------- */

class ScRedisException extends Exception
{
}

class RedisClient
{
    private $host = '127.0.0.1';
    private $port = 6379;
    private $timeout = 2.0;
    private $password = '';
    private $database = 0;

    private $socket = null;
    private $connected = false;
    private $lastError = '';

    public function __construct(array $conf = array())
    {
        if (isset($conf['host']) && $conf['host'] !== '') {
            $this->host = (string)$conf['host'];
        }
        if (isset($conf['port']) && (int)$conf['port'] > 0) {
            $this->port = (int)$conf['port'];
        }
        if (isset($conf['timeout']) && (float)$conf['timeout'] > 0) {
            $this->timeout = (float)$conf['timeout'];
        }
        if (isset($conf['password'])) {
            $this->password = (string)$conf['password'];
        }
        if (isset($conf['database'])) {
            $this->database = max(0, (int)$conf['database']);
        }
    }

    /* ---------------- 连接 ---------------- */

    public function connect()
    {
        if ($this->connected && is_resource($this->socket)) {
            return true;
        }
        $target = 'tcp://' . $this->host . ':' . $this->port;
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client($target, $errno, $errstr, $this->timeout);
        if (!$fp) {
            /* Windows 下 $errstr 是 GBK 文本，转成 UTF-8 并给出人话提示 */
            $why = '';
            if ($errstr !== '') {
                $why = function_exists('mb_convert_encoding')
                    ? @mb_convert_encoding($errstr, 'UTF-8', 'GBK,CP936,GB18030')
                    : $errstr;
                if (!preg_match('//u', (string)$why)) {
                    $why = @iconv('GBK', 'UTF-8//IGNORE', (string)$why);
                }
            }
            if ($errno === 10061 || stripos((string)$why, 'refused') !== false) {
                $why = '目标主机拒绝连接（服务未启动或端口不对）';
            } elseif ($errno === 10060 || stripos((string)$why, 'timed out') !== false || stripos((string)$why, 'timeout') !== false) {
                $why = '连接超时（检查地址、端口、防火墙）';
            }
            $this->lastError = '无法连接 ' . $this->host . ':' . $this->port
                . ($why !== '' ? '，' . trim($why) : '');
            throw new ScRedisException($this->lastError);
        }
        stream_set_timeout($fp, (int)ceil($this->timeout));
        $this->socket = $fp;
        $this->connected = true;

        try {
            if ($this->password !== '') {
                $reply = $this->cmd(array('AUTH', $this->password));
                if ($reply !== 'OK') {
                    throw new ScRedisException('AUTH 失败：' . $this->stringify($reply));
                }
            }
            if ($this->database > 0) {
                $this->cmd(array('SELECT', (string)$this->database));
            }
        } catch (ScRedisException $e) {
            $this->close();
            throw $e;
        }
        return true;
    }

    public function close()
    {
        if (is_resource($this->socket)) {
            @fclose($this->socket);
        }
        $this->socket = null;
        $this->connected = false;
    }

    public function isConnected()
    {
        return $this->connected && is_resource($this->socket);
    }

    public function lastError()
    {
        return $this->lastError;
    }

    /* ---------------- 协议 ---------------- */

    /** 执行一条命令，返回解析后的结果（string / int / array / null） */
    public function cmd(array $args)
    {
        $this->connect();
        $payload = '*' . count($args) . "\r\n";
        foreach ($args as $arg) {
            $arg = (string)$arg;
            $payload .= '$' . strlen($arg) . "\r\n" . $arg . "\r\n";
        }
        /* 大值（如整页 HTML）单次 fwrite 可能短写，必须循环写满 */
        $total = strlen($payload);
        $sent  = 0;
        while ($sent < $total) {
            $n = @fwrite($this->socket, substr($payload, $sent, 65536));
            if ($n === false || $n === 0) {
                $this->lastError = '写入失败，连接可能已断开';
                $this->close();
                throw new ScRedisException($this->lastError);
            }
            $sent += $n;
        }
        return $this->readReply();
    }

    private function readReply()
    {
        $line = $this->readLine();
        if ($line === '' || $line === false) {
            $this->lastError = '读取超时或连接已关闭';
            $this->close();
            throw new ScRedisException($this->lastError);
        }
        $type = $line[0];
        $body = substr($line, 1);

        switch ($type) {
            case '+':
                return $body;
            case '-':
                $this->lastError = $body;
                throw new ScRedisException($body);
            case ':':
                return (int)$body;
            case '$':
                $len = (int)$body;
                if ($len < 0) {
                    return null;
                }
                $data = '';
                $need = $len + 2;
                while (strlen($data) < $need) {
                    $chunk = @fread($this->socket, $need - strlen($data));
                    if ($chunk === false || $chunk === '') {
                        $this->lastError = '读取数据中断';
                        $this->close();
                        throw new ScRedisException($this->lastError);
                    }
                    $data .= $chunk;
                }
                return substr($data, 0, $len);
            case '*':
                $count = (int)$body;
                if ($count < 0) {
                    return null;
                }
                $out = array();
                for ($i = 0; $i < $count; $i++) {
                    $out[] = $this->readReply();
                }
                return $out;
            default:
                $this->lastError = '无法识别的应答: ' . $line;
                throw new ScRedisException($this->lastError);
        }
    }

    private function readLine()
    {
        $line = @fgets($this->socket);
        if ($line === false) {
            return false;
        }
        return rtrim($line, "\r\n");
    }

    private function stringify($value)
    {
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        return (string)$value;
    }

    /* ---------------- 常用命令 ---------------- */

    public function ping()
    {
        return $this->cmd(array('PING'));
    }

    public function serverInfo($section = '')
    {
        $args = array('INFO');
        if ($section !== '') {
            $args[] = $section;
        }
        $raw = $this->cmd($args);
        $out = array();
        if (!is_string($raw)) {
            return $out;
        }
        foreach (preg_split('/\r?\n/', $raw) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $pos = strpos($line, ':');
            if ($pos === false) {
                continue;
            }
            $out[substr($line, 0, $pos)] = substr($line, $pos + 1);
        }
        return $out;
    }

    public function select($db)
    {
        return $this->cmd(array('SELECT', (string)max(0, (int)$db)));
    }

    public function get($key)
    {
        return $this->cmd(array('GET', $key));
    }

    /** set($key,$value) 或 set($key,$value,$ttl秒) */
    public function set($key, $value, $ttl = 0)
    {
        if ((int)$ttl > 0) {
            return $this->cmd(array('SETEX', $key, (string)(int)$ttl, (string)$value));
        }
        return $this->cmd(array('SET', $key, (string)$value));
    }

    public function setNx($key, $value)
    {
        return $this->cmd(array('SETNX', $key, (string)$value));
    }

    public function add($key, $ttl, $value)
    {
        return $this->cmd(array('SETEX', $key, (string)(int)$ttl, (string)$value));
    }

    public function del($keys)
    {
        $args = array('DEL');
        foreach ((array)$keys as $k) {
            $args[] = (string)$k;
        }
        return $this->cmd($args);
    }

    public function exists($key)
    {
        return (int)$this->cmd(array('EXISTS', $key));
    }

    public function expire($key, $ttl)
    {
        return (int)$this->cmd(array('EXPIRE', $key, (string)(int)$ttl));
    }

    public function ttl($key)
    {
        return (int)$this->cmd(array('TTL', $key));
    }

    public function incrBy($key, $by = 1)
    {
        return (int)$this->cmd(array('INCRBY', $key, (string)(int)$by));
    }

    public function type($key)
    {
        return $this->cmd(array('TYPE', $key));
    }

    public function dbSize()
    {
        return (int)$this->cmd(array('DBSIZE'));
    }

    public function flushDb()
    {
        return $this->cmd(array('FLUSHDB'));
    }

    /** 单次 SCAN，返回 array(cursor, keys) */
    public function scan($cursor, $pattern = '*', $count = 500)
    {
        $reply = $this->cmd(array('SCAN', (string)$cursor, 'MATCH', (string)$pattern, 'COUNT', (string)(int)$count));
        if (!is_array($reply) || count($reply) < 2) {
            return array('0', array());
        }
        return array((string)$reply[0], is_array($reply[1]) ? $reply[1] : array());
    }

    /** 按前缀取出全部 key（内部循环 SCAN，最多 $limit 个，防止大库卡死） */
    public function keysByPrefix($prefix, $limit = 5000)
    {
        $out = array();
        $cursor = '0';
        $guard = 0;
        do {
            list($cursor, $keys) = $this->scan($cursor, $prefix . '*', 500);
            foreach ($keys as $k) {
                $out[] = $k;
                if (count($out) >= $limit) {
                    return $out;
                }
            }
            $guard++;
        } while ($cursor !== '0' && $guard < 200);
        return $out;
    }

    /* 哈希 */
    public function hGet($key, $field)
    {
        return $this->cmd(array('HGET', $key, (string)$field));
    }

    public function hSet($key, $field, $value)
    {
        return (int)$this->cmd(array('HSET', $key, (string)$field, (string)$value));
    }

    public function hGetAll($key)
    {
        $flat = $this->cmd(array('HGETALL', $key));
        if (!is_array($flat)) {
            return array();
        }
        $out = array();
        $n = count($flat);
        for ($i = 0; $i + 1 < $n; $i += 2) {
            $out[$flat[$i]] = $flat[$i + 1];
        }
        return $out;
    }

    public function hDel($key, $field)
    {
        return (int)$this->cmd(array('HDEL', $key, (string)$field));
    }

    public function hIncrBy($key, $field, $by = 1)
    {
        return (int)$this->cmd(array('HINCRBY', $key, (string)$field, (string)(int)$by));
    }

    public function __destruct()
    {
        $this->close();
    }
}