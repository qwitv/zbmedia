<?php
/**
 * ZBMedia 插件入口（Z-BlogPHP 加载）
 */
if (defined('ZBMEDIA_PLUGIN_LOADED')) {
    return;
}
define('ZBMEDIA_PLUGIN_LOADED', true);

require_once dirname(__FILE__) . '/core.php';
require_once dirname(__FILE__) . '/function.php';

RegisterPlugin('zbmedia', 'ActivePlugin_zbmedia');

function ActivePlugin_zbmedia()
{
    // 前台：引入播放器资源、解析文章 / 列表中的短代码
    Add_Filter_Plugin('Filter_Plugin_Index_Begin', 'zbmedia_assets');
    Add_Filter_Plugin('Filter_Plugin_ViewPost_Template', 'zbmedia_viewpost');
    Add_Filter_Plugin('Filter_Plugin_ViewList_Template', 'zbmedia_viewlist');
    Add_Filter_Plugin('Filter_Plugin_ViewSearch_Template', 'zbmedia_viewlist');

    // 后台：左侧菜单栏、正文编辑区插入按钮与脚本
    Add_Filter_Plugin('Filter_Plugin_Admin_LeftMenu', 'zbmedia_leftmenu');
    Add_Filter_Plugin('Filter_Plugin_Edit_Response5', 'zbmedia_edit_button');
    Add_Filter_Plugin('Filter_Plugin_Edit_End', 'zbmedia_edit_js');
}

function InstallPlugin_zbmedia()
{
    global $zbp;
    zbmedia_ensure_dirs();

    $d = zbmedia_default_config();
    foreach (array_keys($d) as $k) {
        if (!$zbp->HasConfig('zbmedia') || !$zbp->Config('zbmedia')->HasKey($k)) {
            $zbp->Config('zbmedia')->$k = $d[$k];
        }
    }
    if (!$zbp->Config('zbmedia')->HasKey('secret') || $zbp->Config('zbmedia')->secret === '') {
        $zbp->Config('zbmedia')->secret = zbmedia_random_hex(32);
    }
    if ($zbp->Config('zbmedia')->site_domains === '') {
        $zbp->Config('zbmedia')->site_domains = zbmedia_host_of($zbp->host);
    }
    if ($zbp->Config('zbmedia')->site_name === '') {
        $zbp->Config('zbmedia')->site_name = $zbp->name;
    }
    $zbp->Config('zbmedia')->version = ZBMEDIA_VERSION;
    $zbp->SaveConfig('zbmedia');

    $c = zbmedia_read_zbp_config();
    zbmedia_write_runtime_config($c);
    zbmedia_log($c, 'INSTALL', '-', '插件安装完成');
}

/** 停用插件时默认保留配置与媒体库，避免误删数据 */
function UninstallPlugin_zbmedia()
{
    global $zbp;
    $c = zbmedia_read_zbp_config();
    zbmedia_log($c, 'UNINSTALL', '-', '插件已停用（数据保留）');
}

function UpdatePlugin_zbmedia()
{
    InstallPlugin_zbmedia();
}

/** 兼容旧版本 Z-BlogPHP 的更新回调命名 */
function zbmedia_Updated()
{
    UpdatePlugin_zbmedia();
}
