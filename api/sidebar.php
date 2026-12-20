<?php
/**
 * 侧栏增强 API
 * 返回：房间列表（含最新消息预览 / 真实未读数）、好友私信（在线状态 / 私信预览未读）、在线人数
 * 纯本地 JSON，无数据库。
 */
error_reporting(0);
ini_set('display_errors', '0');
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$me = $_SESSION['user']['id'];
$now = time();

$rooms = read_json('rooms.json');
$messages = read_json('messages.json');
$reads = read_json('reads.json');
$users = read_json('users.json');
$pairs = read_json('friends.json');
$onlineRaw = read_json('online.json');

$onlineCut = $now - 300;
$onlineMap = [];
foreach ($onlineRaw as $uid => $v) {
    if (($v['ts'] ?? 0) >= $onlineCut) $onlineMap[$uid] = (int)$v['ts'];
}

function sidebar_preview($m) {
    if (!$m) return '';
    if (!empty($m['recalled'])) return '撤回了一条消息';
    $t = $m['type'] ?? 'text';
    if ($t === 'image') return '[图片]';
    if ($t === 'voice') return '[语音]';
    if ($t === 'file') return '[文件]';
    if ($t === 'location') return '[位置]';
    if ($t === 'survival') return '[生存游戏]';
    if ($t === 'system') return '系统消息';
    $c = trim(preg_replace('/\s+/u', ' ', strip_tags((string)($m['content'] ?? ''))));
    return mb_substr($c, 0, 42);
}

// 按房间汇总：最后一条有效消息 + 未读数（别人发的、晚于我的已读时间、未撤回）
$lastByRoom = [];
$unreadByRoom = [];
foreach ($messages as $m) {
    $rid = $m['room'] ?? '';
    if ($rid === '') continue;
    $ts = (int)($m['timestamp'] ?? 0);
    $isSystemOrRecalled = (!empty($m['recalled']) || (($m['type'] ?? '') === 'system'));
    if (!$isSystemOrRecalled) {
        if (!isset($lastByRoom[$rid]) || $ts >= (int)($lastByRoom[$rid]['timestamp'] ?? 0)) {
            $lastByRoom[$rid] = $m;
        }
    }
    if (($m['user_id'] ?? '') === $me) continue;
    if ($isSystemOrRecalled) continue;
    $readTs = (int)($reads[$rid][$me] ?? 0);
    if ($ts > $readTs) {
        $unreadByRoom[$rid] = ($unreadByRoom[$rid] ?? 0) + 1;
    }
}

function sidebar_last_payload($m) {
    if (!$m) return null;
    return [
        'name' => $m['name'] ?? '',
        'type' => $m['type'] ?? 'text',
        'preview' => sidebar_preview($m),
        'timestamp' => (int)($m['timestamp'] ?? 0),
        'time' => $m['time'] ?? '',
    ];
}

$communities = chatlite_communities();
$servers = chatlite_servers();
$roleNow = chatlite_effective_role($me, $_SESSION['user']['role'] ?? ROLE_USER);
$roomOut = [];
foreach ($rooms as $r) {
    $id = $r['id'] ?? '';
    if ($id === '') continue;
    if (!chatlite_can_access_room($id)) continue;
    $isOwner = ($r['owner_id'] ?? '') === $me;
    $roomOut[] = [
        'id' => $id,
        'name' => $r['name'] ?? $id,
        'desc' => $r['desc'] ?? '',
        'avatar' => $r['avatar'] ?? '',
        'avatar_url' => !empty($r['avatar']) ? 'uploads/avatars/' . rawurlencode($r['avatar']) : '',
        'locked' => !empty($r['password']),
        'owner_id' => $r['owner_id'] ?? '',
        'owner_name' => $r['owner_name'] ?? '',
        'server_id' => $r['server_id'] ?? '',
        'parent_ids' => !empty($r['parent_ids']) && is_array($r['parent_ids']) ? array_values($r['parent_ids']) : (!empty($r['server_id']) ? [$r['server_id']] : [CHATLITE_MAIN_ID]),
        'parents' => chatlite_room_parent_labels($r, $communities, $servers),
        'is_owner' => $isOwner,
        'can_manage' => $id === 'lobby' ? ($roleNow === ROLE_SUPER) : ($isOwner || $roleNow === ROLE_SUPER),
        'created_at' => $r['created_at'] ?? '',
        'last' => sidebar_last_payload($lastByRoom[$id] ?? null),
        'unread' => (int)($unreadByRoom[$id] ?? 0),
    ];
}

// 左栏「服务器」分区：只列我创建的 / 我加入的服务器（完整的去服务器广场）
$serverOut = [];
foreach ($servers as $s) {
    $isMem = ($s['owner_id'] ?? '') === $me || in_array($me, $s['members'] ?? [], true);
    if (!$isMem) continue;
    $chCount = 0;
    foreach ($rooms as $r) if (($r['server_id'] ?? '') === ($s['id'] ?? '')) $chCount++;
    $serverOut[] = [
        'id' => $s['id'] ?? '', 'name' => $s['name'] ?? '服务器', 'desc' => $s['desc'] ?? '',
        'community_id' => $s['community_id'] ?? '', 'community_name' => $s['community_name'] ?? '',
        'channel_count' => $chCount, 'member_count' => count(array_unique(array_merge([$s['owner_id'] ?? ''], $s['members'] ?? []))),
        'is_owner' => ($s['owner_id'] ?? '') === $me,
    ];
}

// 当前可切换的父级：主服务器 / 社区 / 我的服务器
$parentsOut = [['id' => CHATLITE_MAIN_ID, 'type' => 'main', 'name' => chatlite_main_settings()['name'], 'icon' => '🏛️', 'sub' => '官方大厅 · 系统主服务器']];
foreach ($communities as $c) {
    $parentsOut[] = ['id' => $c['id'] ?? '', 'type' => 'community', 'name' => $c['name'] ?? '社区', 'icon' => '🏘️', 'sub' => '用户社区', 'can_manage' => chatlite_user_can_manage_community($c, $me, $roleNow)];
}
foreach ($servers as $s) {
    $isMem = ($s['owner_id'] ?? '') === $me || in_array($me, $s['members'] ?? [], true);
    if (!$isMem && $roleNow > ROLE_ADMIN) continue;
    $parentsOut[] = ['id' => $s['id'] ?? '', 'type' => 'server', 'name' => $s['name'] ?? '服务器', 'icon' => '🖥️', 'sub' => !empty($s['community_name']) ? $s['community_name'] : '服务器', 'can_manage' => chatlite_user_can_manage_server($s, $me, $roleNow)];
}

$lobbyUsed = chatlite_lobby_daily_used($me);
$lobbySet = chatlite_main_settings();

// 好友 + 对应私聊（dm_ 房间）预览
$userMap = [];
foreach ($users as $u) $userMap[$u['id'] ?? ''] = $u;
$friendIds = [];
foreach ($pairs as $p) {
    if (($p[0] ?? '') === $me) $friendIds[] = $p[1] ?? '';
    elseif (($p[1] ?? '') === $me) $friendIds[] = $p[0] ?? '';
}
$friendIds = array_values(array_unique(array_filter($friendIds)));
$friendOut = [];
foreach ($friendIds as $fid) {
    $u = $userMap[$fid] ?? null;
    if (!$u) continue;
    $pair = [$me, $fid];
    sort($pair);
    $dmRoom = 'dm_' . $pair[0] . '_' . $pair[1];
    $friendOut[] = [
        'id' => $fid,
        'name' => $u['name'] ?? $fid,
        'code' => $u['code'] ?? '',
        'avatar' => $u['avatar'] ?? '',
        'online' => isset($onlineMap[$fid]),
        'dm_room' => $dmRoom,
        'last' => sidebar_last_payload($lastByRoom[$dmRoom] ?? null),
        'unread' => (int)($unreadByRoom[$dmRoom] ?? 0),
    ];
}
// 在线好友优先，其次按最近私信时间排序
usort($friendOut, function ($a, $b) {
    if ($a['online'] !== $b['online']) return $a['online'] ? -1 : 1;
    $ta = (int)($a['last']['timestamp'] ?? 0);
    $tb = (int)($b['last']['timestamp'] ?? 0);
    if ($ta !== $tb) return $tb <=> $ta;
    return strcmp($a['name'], $b['name']);
});

echo json_encode([
    'rooms' => $roomOut,
    'friends' => $friendOut,
    'servers' => $serverOut,
    'parents' => $parentsOut,
    'main' => ['id' => CHATLITE_MAIN_ID, 'name' => $lobbySet['name'], 'lobby_daily_limit' => intval($lobbySet['lobby_daily_limit']), 'lobby_used_today' => intval($lobbyUsed), 'lobby_left_today' => intval($lobbySet['lobby_daily_limit']) > 0 ? max(0, intval($lobbySet['lobby_daily_limit']) - intval($lobbyUsed)) : -1],
    'online_count' => count($onlineMap),
    'online_ids' => array_keys($onlineMap),
    'server_time' => $now,
], JSON_UNESCAPED_UNICODE);