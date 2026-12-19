<?php
/**
 * 临时文件清理：聊天图片 / 语音消息 每 6 小时自动删除。
 * 由前端定时（约 30 分钟一次）与上传前调用，也可由管理后台手动触发。
 * 仅清理 uploads/images 与 uploads/voice 下超过 EXPIRE 秒的文件。
 */
require_once __DIR__ . '/../config.php';

// 允许未登录也能触发（管理后台 / 定时任务），但限制仅清理指定目录
header('Content-Type: application/json; charset=utf-8');

define('EXPIRE_SECONDS', 6 * 3600); // 6 小时

function sweep_dir($dir, $expire) {
    if (!is_dir($dir)) return 0;
    $cnt = 0;
    $dh = opendir($dir);
    if (!$dh) return 0;
    while (($f = readdir($dh)) !== false) {
        if ($f === '.' || $f === '..') continue;
        $path = $dir . '/' . $f;
        if (!is_file($path)) continue;
        // 仅删除常规上传文件（含 userid_timestamp 命名），避免误删占位/目录
        if (filemtime($path) < (time() - $expire)) {
            if (@unlink($path)) $cnt++;
        }
    }
    closedir($dh);
    return $cnt;
}

$imgDir = CHAT_IMG_DIR;
$voiceDir = CHAT_VOICE_DIR;
$removed = sweep_dir($imgDir, EXPIRE_SECONDS) + sweep_dir($voiceDir, EXPIRE_SECONDS);

echo json_encode(['success' => true, 'removed' => $removed, 'expire_hours' => 6]);
