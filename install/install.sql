SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;

DROP TABLE IF EXISTS `zd_admin_user`;
CREATE TABLE `zd_admin_user` (
  `username` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `password` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `lastip` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `lasttime` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

DROP TABLE IF EXISTS `zd_adminlist`;
CREATE TABLE `zd_adminlist` (
  `t_e` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `m_e` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `table` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `menu` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `url` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `page` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `count` int(11) NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

DROP TABLE IF EXISTS `zd_bindaddress`;
CREATE TABLE `zd_bindaddress` (
  `address` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `template_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `bind_params` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT '',
  `备注` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `idx_address` (`address`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

DROP TABLE IF EXISTS `zd_config`;
CREATE TABLE `zd_config` (
  `versionnumber` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL COMMENT '主版本号',
  `Forcedupdate` int(11) DEFAULT NULL COMMENT '强制更新',
  `Downloadlink` text COLLATE utf8mb4_general_ci COMMENT '下载地址',
  `Updatetime` text COLLATE utf8mb4_general_ci COMMENT '更新时间',
  `Updatecontent` text COLLATE utf8mb4_general_ci COMMENT '更新内容',
  `AnnouncementContent` text COLLATE utf8mb4_general_ci COMMENT '公告',
  `Nversion` text COLLATE utf8mb4_general_ci COMMENT '子版本号',
  `UpdateDownloadLink` text COLLATE utf8mb4_general_ci COMMENT '更新包下载地址',
  `softwarelogo` mediumblob COMMENT 'Logo',
  `ClientVerification` varchar(1) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `ClientVerificationType` varchar(1) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `ClientVerificationData` varchar(9000) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `ClientVerificationVersion` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `Mobile_MainVersion` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `Mobile_SecondVersion` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `Mobile_Downloadlink` text COLLATE utf8mb4_general_ci,
  `LicenseAgreement` text COLLATE utf8mb4_general_ci,
  `PrivacyPolicy` text COLLATE utf8mb4_general_ci,
  `ipFirewall_Control` int(1) DEFAULT NULL,
  `ipFirewall_Mode` int(1) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP TABLE IF EXISTS `zd_content_data`;
CREATE TABLE `zd_content_data` (
  `list` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '对应菜单项',
  `list_name` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '列表标题',
  `script` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '页面里的脚本',
  `table_head` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '列表顶部',
  `table` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '列表内容'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

DROP TABLE IF EXISTS `zd_imgdata`;
CREATE TABLE `zd_imgdata` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `type` int(11) NOT NULL DEFAULT '0' COMMENT '0为logo图片 1为运行截图',
  `data` mediumblob COMMENT '图片二进制',
  `querycode` varchar(64) COLLATE utf8mb4_general_ci DEFAULT NULL COMMENT '图片随机查询码',
  `softwareid` int(11) NOT NULL DEFAULT '0' COMMENT '所属软件ID',
  PRIMARY KEY (`id`),
  KEY `idx_q` (`softwareid`,`querycode`,`type`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP TABLE IF EXISTS `zd_software`;
CREATE TABLE `zd_software` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `softname` varchar(255) COLLATE utf8mb4_general_ci NOT NULL COMMENT '软件名',
  `version` text COLLATE utf8mb4_general_ci NOT NULL COMMENT '软件版本',
  `size` bigint(20) NOT NULL DEFAULT '0' COMMENT '容量(单位kb)',
  `synopsis` text COLLATE utf8mb4_general_ci,
  `updatetime` text COLLATE utf8mb4_general_ci NOT NULL COMMENT '更新时间',
  `logotype` int(1) DEFAULT NULL COMMENT 'Logo类型，0为本地源 1为外部链接',
  `logodata` text COLLATE utf8mb4_general_ci COMMENT 'Logo数据，为1时该值为外部网址',
  `hash` text COLLATE utf8mb4_general_ci COMMENT '软件hash值',
  `run` text COLLATE utf8mb4_general_ci COMMENT '可执行程序名',
  `type` text COLLATE utf8mb4_general_ci,
  `introduce` text COLLATE utf8mb4_general_ci NOT NULL,
  `downloadtype` int(11) NOT NULL DEFAULT '0' COMMENT '下载类型，0为本地源，1为外部链接',
  `downloadaddr` text COLLATE utf8mb4_general_ci COMMENT '下载地址，下载类型为1时生效',
  `runpictype` int(1) DEFAULT NULL COMMENT '运行截图，0为本地源，1为外部链接',
  `remark` text COLLATE utf8mb4_general_ci COMMENT '标识符',
  `runpic` text COLLATE utf8mb4_general_ci COMMENT '运行截图',
  `nowrunfile` text COLLATE utf8mb4_general_ci COMMENT '预执行文件',
  `updateinfo` text COLLATE utf8mb4_general_ci,
  `downloadcount` bigint(20) DEFAULT '0',
  `softwaretype` varchar(255) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pc',
  PRIMARY KEY (`id`),
  KEY `idx_id` (`id`),
  KEY `idx_softname` (`softname`)
) ENGINE=InnoDB AUTO_INCREMENT=56 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

DROP TABLE IF EXISTS `zd_system_log`;
CREATE TABLE `zd_system_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `method` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `ip` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `data` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `addr` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `time` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=1765 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

DROP TABLE IF EXISTS `zd_system_setting`;
CREATE TABLE `zd_system_setting` (
  `vars` varchar(768) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `value` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `备注` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  UNIQUE KEY `idx_vars_unique` (`vars`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

SET FOREIGN_KEY_CHECKS=1;
