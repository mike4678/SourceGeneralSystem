-- ------------------------------------------------------------
-- Source 后台管理系统 · 安装用基础库结构（不含任何模板的表）
-- 由安装向导 install/index.php 自动导入，字符集统一 utf8mb4
-- ------------------------------------------------------------

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------- 管理员账号 ----------
DROP TABLE IF EXISTS `zd_admin_user`;
CREATE TABLE `zd_admin_user` (
  `username` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `password` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `lastip`   text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `lasttime` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

-- ---------- 后台菜单 ----------
DROP TABLE IF EXISTS `zd_adminlist`;
CREATE TABLE `zd_adminlist` (
  `t_e`   text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `m_e`   text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `table` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `menu`  text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `url`   text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `page`  text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `count` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

-- ---------- 域名 → 模板绑定 ----------
DROP TABLE IF EXISTS `zd_bindaddress`;
CREATE TABLE `zd_bindaddress` (
  `address`       varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `id`            int(11) NOT NULL AUTO_INCREMENT,
  `template_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `bind_params`   varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT '',
  `备注`          varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `idx_address` (`address`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

-- ---------- 软件管家/模板共用的配置表（结构保留，数据为空） ----------
DROP TABLE IF EXISTS `zd_config`;
CREATE TABLE `zd_config` (
  `versionnumber` varchar(255) DEFAULT NULL COMMENT '主版本号',
  `Forcedupdate` int(11) DEFAULT NULL COMMENT '强制更新',
  `Downloadlink` text COMMENT '下载地址',
  `Updatetime` text COMMENT '更新时间',
  `Updatecontent` text COMMENT '更新内容',
  `AnnouncementContent` text COMMENT '公告',
  `Nversion` text COMMENT '子版本号',
  `UpdateDownloadLink` text COMMENT '更新包下载地址',
  `softwarelogo` mediumblob COMMENT 'Logo',
  `ClientVerification` varchar(1) DEFAULT NULL,
  `ClientVerificationType` varchar(1) DEFAULT NULL,
  `ClientVerificationData` varchar(9000) DEFAULT NULL,
  `ClientVerificationVersion` varchar(255) DEFAULT NULL,
  `Mobile_MainVersion` varchar(255) DEFAULT NULL,
  `Mobile_SecondVersion` varchar(255) DEFAULT NULL,
  `Mobile_Downloadlink` text,
  `LicenseAgreement` text,
  `PrivacyPolicy` text,
  `ipFirewall_Control` int(1) DEFAULT NULL,
  `ipFirewall_Mode` int(1) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------- IP 防火墙规则 ----------
DROP TABLE IF EXISTS `zd_ipfirewall`;
CREATE TABLE `zd_ipfirewall` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `start_ip` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '起始IP',
  `end_ip` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '结束IP',
  `remark` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL COMMENT '备注',
  `ControlMode` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;
-- ---------- 后台列表页配置（模板安装时写入自己的行） ----------
DROP TABLE IF EXISTS `zd_content_data`;
CREATE TABLE `zd_content_data` (
  `list`       text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '对应菜单项',
  `list_name`  text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '列表标题',
  `script`     text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '页面里的脚本',
  `table_head` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '列表顶部',
  `table`      text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '列表内容'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

-- ---------- 图片数据 ----------
DROP TABLE IF EXISTS `zd_imgdata`;
CREATE TABLE `zd_imgdata` (
  `id`         int(11) unsigned NOT NULL AUTO_INCREMENT,
  `type`       int(11) NOT NULL DEFAULT 0 COMMENT '0为logo图片 1为运行截图',
  `data`       mediumblob COMMENT '图片二进制',
  `querycode`  varchar(64) DEFAULT NULL COMMENT '图片随机查询码',
  `softwareid` int(11) NOT NULL DEFAULT 0 COMMENT '所属软件ID',
  PRIMARY KEY (`id`),
  KEY `idx_q` (`softwareid`,`querycode`,`type`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------- 软件库 ----------
DROP TABLE IF EXISTS `zd_software`;
CREATE TABLE `zd_software` (
  `id`             int(11) NOT NULL AUTO_INCREMENT,
  `softname`       varchar(255) NOT NULL COMMENT '软件名',
  `version`        text NOT NULL COMMENT '软件版本',
  `size`           bigint(20) NOT NULL DEFAULT 0 COMMENT '容量(单位kb)',
  `synopsis`       text,
  `updatetime`     text NOT NULL COMMENT '更新时间',
  `logotype`       int(1) DEFAULT NULL COMMENT 'Logo类型，0为本地源 1为外部链接',
  `logodata`       text COMMENT 'Logo数据，为1时该值为外部网址',
  `hash`           text COMMENT '软件hash值',
  `run`            text COMMENT '可执行程序名',
  `type`           text,
  `introduce`      text NOT NULL,
  `downloadtype`   int(11) NOT NULL DEFAULT 0 COMMENT '下载类型，0为本地源，1为外部链接',
  `downloadaddr`   text COMMENT '下载地址，下载类型为1时生效',
  `runpictype`     int(1) DEFAULT NULL COMMENT '运行截图，0为本地源，1为外部链接',
  `remark`         text COMMENT '标识符',
  `runpic`         text COMMENT '运行截图',
  `nowrunfile`     text COMMENT '预执行文件',
  `updateinfo`     text,
  `downloadcount`  bigint(20) DEFAULT 0,
  `softwaretype`   varchar(255) NOT NULL DEFAULT 'pc',
  PRIMARY KEY (`id`),
  KEY `idx_id` (`id`),
  KEY `idx_softname` (`softname`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

-- ---------- 操作日志 ----------
DROP TABLE IF EXISTS `zd_system_log`;
CREATE TABLE `zd_system_log` (
  `id`     int(11) NOT NULL AUTO_INCREMENT,
  `method` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `ip`     text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `data`   text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `addr`   text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `time`   text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

-- ---------- 系统设置 ----------
DROP TABLE IF EXISTS `zd_system_setting`;
CREATE TABLE `zd_system_setting` (
  `vars`  varchar(768) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `value` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `备注`  text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  UNIQUE KEY `idx_vars_unique` (`vars`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

-- ------------------------------------------------------------
-- 默认后台菜单（只含系统本身；模板安装时自行注册所属菜单）
-- ------------------------------------------------------------
INSERT INTO `zd_adminlist` (`t_e`,`m_e`,`table`,`menu`,`url`,`page`,`count`) VALUES
('start','index','系统','关于','index.php','system/main.php',5),
('system','setting','系统','系统设置','index.php?/system/setting','system/system.php',2),
('system','log','系统','系统日志','index.php?/system/log','system/content.php',4),
('system','info','系统','系统信息','index.php?/system/info','system/info.php',4),
('system','database','系统','数据库管理','index.php?/system/database','system/database.php',2),
('system','template','系统','模板管理','index.php?/system/template','system/template.php',3),
('system','ipfirewall','安全防御','IP 防火墙','index.php?/system/ipfirewall','system/ipfirewall.php',5),
('system','access','系统','访问控制','index.php?/system/access','system/access.php',6),
('system','update','系统','版本更新','index.php?/system/update','system/update.php',5);

-- ------------------------------------------------------------
-- 系统默认设置（站点名/版权等在安装向导里会再覆盖）
-- ------------------------------------------------------------
INSERT INTO `zd_system_setting` (`vars`,`value`,`备注`) VALUES
('server_status','0','维护开关：1 关闭前台'),
('corp','Source','站点公司/版权主体'),
('name','Source 后台管理系统','站点名称'),
('version','1.7.0','系统版本号'),
('logo','../images/main.png','后台 Logo'),
('bottom','Copyright © 2001-2029 Source. All Rights Reserved.','前台底部版权'),
('server_infomaction','The system is under maintenance. Please visit later.<br>','维护提示'),
('upload_size','29','上传大小上限（MB）'),
('encrypted','source','密码加密盐值（勿随意修改）'),
('bugreport','2','错误上报级别'),
('reportaddress','','错误上报地址'),
('pagedisplay','20','列表默认每页条数'),
('index_status','0','首页状态'),
('index_page','/template/default/index.php','默认前台模板入口'),
('index_page_all','','备用首页配置'),
('update_status','custom','更新模式'),
('system_table','系统','左侧菜单分组'),
('upload_frame','system;png、jpg、gif;../../images/|module;zip;../../module/|softlogo;png;../../images/|program;zip;../../file/|logoview;png、ico;../../file/| imgview;png、jpg、bmp;../../file/|','上传白名单与目录'),
('MaxCount','4','登录失败最大次数'),
('VaildCode','1','是否开启验证码：0 开启'),
('AllowDatabase','system_log;','允许备份/清理的表'),
('BackupFilePath','backup','备份目录'),
('bind_address','','旧版域名绑定（推荐用 zd_bindaddress）'),
('Is_FirstRun','1','是否首次运行（1 表示已完成）'),
('defense_csrf','1','CSRF 同源校验'),
('defense_xss','1','XSS 关键字拦截'),
('defense_wscs','1','请求特征拦截'),
('defense_sql','1','SQL 注入特征拦截'),
('iptable_version','2025410','IP 库版本标记'),
('ipfw_enable','0','IP防火墙：1 启用'),
('ipfw_mode','black','IP防火墙：black 黑名单 / white 白名单'),
('access_host_mode','all','访问控制：all 任意网址 / white 仅指定网址访问后台'),
('access_hosts','','访问控制：后台域名白名单，每行一个'),
('update_server','http://update.csource.com.cn:81/','版本更新服务器地址'),
('update_last_time','','上次版本更新时间');

SET FOREIGN_KEY_CHECKS = 1;
