<?php
/**
 * 账号全量数据导出 - 仅导出当前登录用户本人在服务器上的数据
 * GET api/export.php  返回可下载的 JSON 备份文件
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
require_login();

$me = $_SESSION['user'];
$uid = $me['id'];

function ex_read($name) {
    $d = read_json($name);
    return is_array($d) ? $d : [];
}

$users = ex_read('users.json');
$userRow = null;
$umap = [];
foreach ($users as $u) {
    $umap[$u['id'] ?? ''] = $u;
    if (($u['id'] ?? '') === $uid) $userRow = $u;
}

// 账号资料：剔除密码哈希/盐/校验摘要等凭据
$account = $userRow ?: $me;
foreach (['password_hash', 'pwd_salt', 'pwd_algo', 'pwd_updated_at', 'code_hash', 'password'] as $k) {
    unset($account[$k]);
}
if (isset($account['email']) && $account['email'] === '') $account['email'] = '';
$account['id'] = $uid;

$friendsPairs = ex_read('friends.json');
$friendIds = [];
foreach ($friendsPairs as $p) {
    if (!is_array($p)) continue;
    if (($p[0] ?? '') === $uid) $friendIds[] = $p[1] ?? '';
    elseif (($p[1] ?? '') === $uid) $friendIds[] = $p[0] ?? '';
}
$friendIds = array_values(array_unique(array_filter($friendIds)));
$friends = [];
foreach ($friendIds as $fid) {
    $fu = $umap[$fid] ?? null;
    $friends[] = $fu ? [
        'id' => $fu['id'] ?? $fid,
        'name' => $fu['name'] ?? '',
        'avatar' => $fu['avatar'] ?? '',
        'role' => $fu['role'] ?? null,
        'created_at' => $fu['created_at'] ?? ''
    ] : ['id' => $fid];
}

$friendReqs = [];
foreach (ex_read('friend_req.json') as $r) {
    if (($r['from'] ?? '') === $uid || ($r['to'] ?? '') === $uid) $friendReqs[] = $r;
}

// 可访问的房间：大厅、自己创建的、有已读记录/发言记录/私聊的
$reads = ex_read('reads.json');
$allMessages = ex_read('messages.json');
$favorites = [];
foreach (ex_read('favorites.json') as $f) {
    if (($f['user_id'] ?? '') === $uid) $favorites[] = $f;
}
$myReadRooms = [];
if (isset($reads) && is_array($reads)) {
    foreach ($reads as $rid => $rmap) {
        if (is_array($rmap) && (isset($rmap[$uid]) || array_key_exists($uid, $rmap))) $myReadRooms[$rid] = true;
    }
}
$myMsgRooms = [];
foreach ($allMessages as $m) {
    if (($m['user_id'] ?? '') === $uid && !empty($m['room'])) $myMsgRooms[$m['room']] = true;
}
foreach ($favorites as $f) {
    if (!empty($f['room']) && strpos((string)$f['room'], 'room_') === 0) $myReadRooms[$f['room']] = true;
}

$rooms = [];
$roomsOut = [];
$accessibleRoomIds = [];
foreach (ex_read('rooms.json') as $r) {
    $rid = $r['id'] ?? '';
    if ($rid === '') continue;
    $owned = (($r['owner_id'] ?? '') === $uid);
    $isLobby = ($rid === 'lobby');
    $isDm = (strpos($rid, 'dm_') === 0 && strpos($rid, $uid) !== false);
    $roomAllowed = $isLobby || $owned || $isDm || isset($myReadRooms[$rid]) || isset($myMsgRooms[$rid]);
    if (!$roomAllowed) continue;
    $accessibleRoomIds[$rid] = true;
    $copy = $r;
    if (!$owned) unset($copy['password']); // 不导出别人的房间密码
    $copy['_relation'] = $owned ? 'owner' : ($isDm ? 'dm' : ($isLobby ? 'lobby' : 'participant'));
    $roomsOut[] = $copy;
    $rooms[] = $copy;
}

// 私聊虚拟房间（dm_ 房间不在 rooms.json 中）
$dmRoomIds = [];
foreach (array_merge(array_keys($myMsgRooms), array_keys($myReadRooms)) as $rid) {
    if (strpos((string)$rid, 'dm_') === 0 && strpos((string)$rid, $uid) !== false) $dmRoomIds[$rid] = true;
}
foreach (array_keys($dmRoomIds) as $rid) {
    if (isset($accessibleRoomIds[$rid])) continue;
    $accessibleRoomIds[$rid] = true;
    $roomsOut[] = ['id' => $rid, 'name' => '好友私聊', 'type' => 'dm', '_relation' => 'dm'];
    $rooms[] = ['id' => $rid, 'name' => '好友私聊', 'type' => 'dm', '_relation' => 'dm'];
}

$messages = [];
foreach ($allMessages as $m) {
    if (($m['user_id'] ?? '') === $uid || isset($accessibleRoomIds[$m['room'] ?? ''])) {
        $messages[] = $m;
    }
}

// 朋友圈：自己发布的完整动态 + 自己在别人动态下的互动
$ownMoments = [];
$momentInteractions = [];
foreach (ex_read('moments.json') as $mo) {
    if (($mo['user_id'] ?? '') === $uid) {
        $ownMoments[] = $mo;
        continue;
    }
    $liked = in_array($uid, $mo['likes'] ?? [], true);
    $myComments = [];
    foreach (($mo['comments'] ?? []) as $c) {
        if (($c['user_id'] ?? '') === $uid || (($c['user_id'] ?? '') === '' && ($c['name'] ?? '') === ($me['name'] ?? ''))) {
            $myComments[] = $c;
        }
    }
    if ($liked || $myComments) {
        $momentInteractions[] = [
            'moment_id' => $mo['id'] ?? '',
            'author_id' => $mo['user_id'] ?? '',
            'author_name' => $mo['name'] ?? '',
            'content' => $mo['content'] ?? '',
            'images' => $mo['images'] ?? [],
            'time' => $mo['time'] ?? '',
            'my_like' => $liked,
            'my_comments' => $myComments
        ];
    }
}

$notifications = [];
foreach (ex_read('notifications.json') as $n) {
    $to = $n['to'] ?? '';
    if ($to !== '' && $to !== $uid) continue;
    $rb = $n['read_by'] ?? [];
    $n['read'] = in_array($uid, $rb, true);
    unset($n['read_by'], $n['to']);
    $notifications[] = $n;
}

$sitesMine = [];
$sitesStarred = [];
foreach (ex_read('sites.json') as $s) {
    if (($s['user_id'] ?? '') === $uid) $sitesMine[] = $s;
    elseif (in_array($uid, $s['stars'] ?? [], true)) $sitesStarred[] = [
        'id' => $s['id'] ?? '', 'url' => $s['url'] ?? '', 'title' => $s['title'] ?? '',
        'desc' => $s['desc'] ?? '', 'owner_id' => $s['user_id'] ?? '', 'starred' => true
    ];
}

$gamesAdded = [];
foreach (ex_read('games.json') as $g) {
    if (($g['added_by_id'] ?? '') === $uid) $gamesAdded[] = $g;
}

$myMutes = [];
$mutes = ex_read('mutes.json');
if (is_array($mutes)) {
    foreach ($mutes as $rid => $mmap) {
        if (is_array($mmap) && array_key_exists($uid, $mmap)) $myMutes[$rid] = $mmap[$uid];
    }
}

$myReads = [];
if (is_array($reads)) {
    foreach ($reads as $rid => $rmap) {
        if (is_array($rmap) && array_key_exists($uid, $rmap)) $myReads[$rid] = $rmap[$uid];
    }
}

$loginLog = [];
foreach (ex_read('login_log.json') as $l) {
    if (($l['user_id'] ?? '') === $uid) $loginLog[] = $l;
}

$calls = [];
foreach (ex_read('calls.json') as $c) {
    if (($c['from'] ?? '') === $uid || ($c['to'] ?? '') === $uid) {
        $calls[] = [
            'id' => $c['id'] ?? '', 'room' => $c['room'] ?? '', 'mode' => $c['mode'] ?? '',
            'status' => $c['status'] ?? '', 'from' => $c['from'] ?? '', 'from_name' => $c['from_name'] ?? '',
            'to' => $c['to'] ?? '', 'to_name' => $c['to_name'] ?? '', 'ts' => $c['ts'] ?? 0
        ];
    }
}

// 群公告：与当前用户可访问房间相关的公告
$roomNotices = [];
foreach (ex_read('notices.json') as $n) {
    if (isset($accessibleRoomIds[$n['room_id'] ?? ''])) $roomNotices[] = $n;
}

// 生存模式聊天记录（如为自己发送）
$survivalChat = [];
foreach (ex_read('survival_chat.json') as $m) {
    if (is_array($m) && (($m['user_id'] ?? $m['from'] ?? '') === $uid)) $survivalChat[] = $m;
}

// 打包服务器上属于该用户的本地文件（头像、自己消息/动态/收藏引用的上传文件）
$filePaths = [];
$addFile = function ($rel) use (&$filePaths) {
    $rel = trim((string)$rel);
    if ($rel === '') return;
    if (strpos($rel, 'http://') === 0 || strpos($rel, 'https://') === 0) return;
    $rel = ltrim($rel, '/');
    if (strpos($rel, 'uploads/') !== 0 || strpos($rel, '..') !== false) return;
    $filePaths[$rel] = true;
};
$avatar = $userRow['avatar'] ?? '';
if ($avatar && strpos($avatar, 'preset_') !== 0) {
    $addFile(strpos($avatar, 'uploads/') === 0 ? $avatar : 'uploads/avatars/' . basename($avatar));
}
$scanText = function ($text) use ($addFile) {
    if (!is_string($text) || $text === '') return;
    if (preg_match_all('#uploads/(?:avatars|images|voice)/[A-Za-z0-9._-]+#', $text, $m)) {
        foreach ($m[0] as $p) $addFile($p);
    }
};
foreach ($messages as $m) {
    if (($m['user_id'] ?? '') === $uid) {
        $scanText($m['content'] ?? '');
        if (!empty($m['url'])) $addFile($m['url']);
    }
}
foreach ($ownMoments as $mo) {
    foreach (($mo['images'] ?? []) as $img) $addFile($img);
}
foreach ($favorites as $f) {
    $scanText($f['content'] ?? '');
    foreach (($f['meta'] ?? []) as $v) if (is_string($v)) $addFile($v);
}

$files = [];
foreach (array_keys($filePaths) as $rel) {
    $abs = dirname(__DIR__) . '/' . $rel;
    if (!is_file($abs)) continue;
    $size = filesize($abs);
    if ($size === false || $size > 10 * 1024 * 1024) {
        $files[] = ['path' => $rel, 'exists' => true, 'size' => $size ?: 0, 'skipped' => '文件超过 10MB，未内嵌'];
        continue;
    }
    $files[] = [
        'path' => $rel,
        'exists' => true,
        'size' => $size,
        'mime' => mime_content_type($abs) ?: 'application/octet-stream',
        'base64' => base64_encode(file_get_contents($abs))
    ];
}

$export = [
    'format' => 'ChatLite Account Backup',
    'format_version' => 1,
    'exported_at' => date('Y-m-d H:i:s'),
    'exported_at_ts' => time(),
    'site' => SITE_NAME,
    'summary' => [
        'account' => 1,
        'friends' => count($friends),
        'friend_requests' => count($friendReqs),
        'rooms' => count($roomsOut),
        'messages' => count($messages),
        'moments' => count($ownMoments),
        'moment_interactions' => count($momentInteractions),
        'favorites' => count($favorites),
        'notifications' => count($notifications),
        'community_sites' => count($sitesMine),
        'starred_sites' => count($sitesStarred),
        'games_added' => count($gamesAdded),
        'calls' => count($calls),
        'login_log' => count($loginLog),
        'files' => count($files)
    ],
    'account' => $account,
    'friends' => $friends,
    'friend_requests' => $friendReqs,
    'rooms' => $roomsOut,
    'messages' => $messages,
    'moments' => $ownMoments,
    'moment_interactions' => $momentInteractions,
    'favorites' => $favorites,
    'notifications' => $notifications,
    'community_sites' => $sitesMine,
    'starred_sites' => $sitesStarred,
    'games_added' => $gamesAdded,
    'calls' => $calls,
    'reads' => $myReads,
    'mutes' => $myMutes,
    'login_log' => $loginLog,
    'room_notices' => $roomNotices,
    'survival_chat' => $survivalChat,
    'files' => $files,
    'notes' => [
        '本文件仅包含当前登录账号本人在服务器上的数据；不包含密码哈希、他人登录凭据、他人房间密码。',
        'files 中的 base64 可直接解码还原 uploads/ 下对应文件；聊天中他人的消息仅在你有权访问的房间内导出。',
        '浏览器本地缓存（localStorage）和离线草稿不在服务器上，不在本备份范围内。'
    ]
];

$json = json_encode($export, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
if ($json === false) {
    echo json_encode(['error' => '数据编码失败']);
    exit;
}
$safeCode = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($userRow['code'] ?? $uid));
if ($safeCode === '') $safeCode = 'account';
$filename = 'ChatLite_Backup_' . $safeCode . '_' . date('Ymd_His') . '.json';
header('Content-Disposition: attachment; filename="' . $filename . '"');
echo $json;