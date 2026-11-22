-- 已有站点升级：把更新服务器/模板服务器地址统一改为线上更新域名
UPDATE `zd_system_setting` SET `value`='http://update.csource.com.cn:81' WHERE `vars`='update_server';
UPDATE `zd_system_setting` SET `value`='http://update.csource.com.cn:81' WHERE `vars`='module_server';
