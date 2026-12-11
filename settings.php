<?php
/**
 * 兼容旧链接：参数设置已合并到「影音中心」的 TAB，本文件仅做跳转。
 */
require_once dirname(__FILE__) . '/../../../zb_system/function/c_system_base.php';
$zbp->Load();
Redirect('main.php?act=config');
exit;
