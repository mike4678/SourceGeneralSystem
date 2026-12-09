<?php
/* ---------------------------------------------------- */
/* 程序名称: Redis 会话存储（可选）
/* 用途：多台 PHP 机器/容器共用同一个 Redis 时，登录态可以共享，
/*       不再依赖各机器本地的 session 文件。
/* 说明：
/*  1. 只有后台把「Redis 会话共享」打开、且 Redis 连接正常时才启用；
/*  2. key 形如 scsess:<站点哈希>:<sessionId>，TTL 取 session.gc_maxlifetime；
/*  3. 读写异常一律吞掉（返回空串），保证前台不会因为 Redis 抖动而 500，
/*     最坏情况是本次请求掉登录态；
/*  4. 需要扩展 session 模块时再调用 session_set_save_handler()。
/* ---------------------------------------------------- */

class RedisSessionHandler implements SessionHandlerInterface
{
    /** @var RedisClient */
    private $redis;
    private $prefix = 'scsess:';
    private $ttl = 1440;
    private $error = '';

    public function __construct(RedisClient $redis, $siteHash = '', $ttl = 0)
    {
        $this->redis = $redis;
        $this->prefix = 'scsess:' . ($siteHash !== '' ? $siteHash . ':' : '');
        if ((int)$ttl > 0) {
            $this->ttl = (int)$ttl;
        } else {
            $life = (int)ini_get('session.gc_maxlifetime');
            $this->ttl = $life > 0 ? $life : 1440;
        }
    }

    public function lastError()
    {
        return $this->error;
    }

    public function open($savePath, $sessionName)
    {
        return true;
    }

    public function close()
    {
        return true;
    }

    public function read($sessionId)
    {
        try {
            $val = $this->redis->get($this->prefix . $sessionId);
            return $val === null ? '' : (string)$val;
        } catch (Exception $e) {
            $this->error = $e->getMessage();
            return '';
        }
    }

    public function write($sessionId, $data)
    {
        try {
            $this->redis->set($this->prefix . $sessionId, (string)$data, $this->ttl);
            return true;
        } catch (Exception $e) {
            $this->error = $e->getMessage();
            return false;
        }
    }

    public function destroy($sessionId)
    {
        try {
            $this->redis->del($this->prefix . $sessionId);
            return true;
        } catch (Exception $e) {
            $this->error = $e->getMessage();
            return false;
        }
    }

    public function gc($maxLifetime)
    {
        /* Redis 自身按 TTL 过期，这里无需处理 */
        return 0;
    }
}