<?php
// 旧房间设置独立页 → 统一跳回 ChatLite 主应用内弹窗
$room = trim((string)($_GET['room'] ?? 'lobby'));
if ($room === '') $room = 'lobby';
header('Location: index.php?room=' . urlencode($room) . '&detail=1', true, 302);
exit;