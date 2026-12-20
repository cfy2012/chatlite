<?php
/**
 * WebRTC 通话信令 API（JSON 轮询版，零数据库）
 * 动作：
 *   start     POST {room, mode: audio|video}        发起通话（ringing）
 *   incoming  GET  ?room=xxx                        拉取本房间正在响铃的来电（45 秒内）
 *   answer    POST {id, sdp}                        接听，写入 answer 并把状态改为 active（返回 offer + ice_caller）
 *   state     GET  ?id=xxx                          轮询通话状态（answer / ice / status）
 *   ice       POST {id, candidate}                  追加 ICE 候选
 *   hangup    POST {id}                             挂断/拒绝/取消
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$me = $_SESSION['user'];

function calls_load() {
    $list = read_json('calls.json');
    if (!is_array($list)) $list = [];
    // 清理 5 分钟前的通话
    $now = time();
    $list = array_values(array_filter($list, function ($c) use ($now) { return $now - (int)($c['ts'] ?? 0) < 300; }));
    return $list;
}
function calls_save($list) { write_json('calls.json', array_values($list)); }
function call_public($c) {
    return [
        'id' => $c['id'], 'room' => $c['room'], 'mode' => $c['mode'], 'status' => $c['status'],
        'from' => $c['from'], 'from_name' => $c['from_name'], 'to' => $c['to'] ?? '', 'to_name' => $c['to_name'] ?? '',
        'offer' => $c['offer'] ?? null, 'answer' => $c['answer'] ?? null,
        'ice_caller' => $c['ice_caller'] ?? [], 'ice_callee' => $c['ice_callee'] ?? [],
        'ts' => $c['ts'] ?? 0
    ];
}
function call_find(&$list, $id) {
    foreach ($list as $i => $c) if (($c['id'] ?? '') === $id) return $i;
    return -1;
}

switch ($action) {
    case 'start': {
        $in = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $room = trim($in['room'] ?? '');
        $mode = ($in['mode'] ?? 'audio') === 'video' ? 'video' : 'audio';
        if ($room === '') { echo json_encode(['error' => '未进入房间']); return; }
        $list = calls_load();
        // 同一发起人在同房间先挂掉旧 ringing
        foreach ($list as &$c) {
            if ($c['from'] === $me['id'] && $c['room'] === $room && $c['status'] === 'ringing') $c['status'] = 'ended';
        }
        unset($c);
        $call = [
            'id' => 'call_' . uniqid(),
            'room' => $room, 'mode' => $mode, 'status' => 'ringing',
            'from' => $me['id'], 'from_name' => $me['name'],
            'to' => '', 'to_name' => '',
            'offer' => $in['offer'] ?? null, 'answer' => null, 'ice_caller' => [], 'ice_callee' => [],
            'ts' => time()
        ];
        $list[] = $call;
        calls_save($list);
        echo json_encode(['success' => true, 'call' => call_public($call)]);
        break;
    }
    case 'incoming': {
        $room = trim($_GET['room'] ?? '');
        $now = time();
        $list = calls_load();
        $out = [];
        foreach ($list as $c) {
            if (($c['status'] ?? '') !== 'ringing') continue;
            if (($c['room'] ?? '') !== $room) continue;
            if (($c['from'] ?? '') === $me['id']) continue;
            if ($now - (int)($c['ts'] ?? 0) > 45) continue;
            $out[] = ['id' => $c['id'], 'from' => $c['from'], 'from_name' => $c['from_name'], 'mode' => $c['mode'], 'ts' => $c['ts']];
        }
        echo json_encode(['calls' => $out]);
        break;
    }
    case 'answer': {
        $in = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $id = trim($in['id'] ?? ''); $sdp = $in['sdp'] ?? null;
        $list = calls_load();
        $i = call_find($list, $id);
        if ($i < 0) { echo json_encode(['error' => '通话不存在或已结束']); return; }
        $c = &$list[$i];
        if ($c['status'] !== 'ringing') { echo json_encode(['error' => '通话已被接听或取消']); return; }
        $c['to'] = $me['id']; $c['to_name'] = $me['name'];
        $c['answer'] = $sdp; $c['status'] = 'active';
        calls_save($list);
        echo json_encode(['success' => true, 'call' => call_public($c)]);
        break;
    }
    case 'state': {
        $id = trim($_GET['id'] ?? '');
        $list = calls_load();
        $i = call_find($list, $id);
        if ($i < 0) { echo json_encode(['error' => '通话不存在', 'status' => 'gone']); return; }
        $c = $list[$i];
        if ($c['from'] !== $me['id'] && ($c['to'] ?? '') !== '' && $c['to'] !== $me['id'] && $c['status'] !== 'ringing') {
            echo json_encode(['error' => '无权查看该通话']); return;
        }
        echo json_encode(['call' => call_public($c)]);
        break;
    }
    case 'ice': {
        $in = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $id = trim($in['id'] ?? ''); $cand = $in['candidate'] ?? null;
        if (!$cand) { echo json_encode(['ok' => true]); return; }
        $list = calls_load();
        $i = call_find($list, $id);
        if ($i < 0) { echo json_encode(['ok' => false]); return; }
        $c = &$list[$i];
        if ($c['from'] === $me['id']) $c['ice_caller'][] = $cand;
        elseif (($c['to'] ?? '') === $me['id']) $c['ice_callee'][] = $cand;
        calls_save($list);
        echo json_encode(['ok' => true]);
        break;
    }
    case 'hangup': {
        $in = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $id = trim($in['id'] ?? '');
        $list = calls_load();
        $i = call_find($list, $id);
        if ($i >= 0) {
            $c = &$list[$i];
            if ($c['from'] === $me['id'] || ($c['to'] ?? '') === $me['id'] || $c['status'] === 'ringing') {
                $c['status'] = ($c['status'] === 'ringing' && $c['from'] !== $me['id']) ? 'declined' : 'ended';
                $c['ended_by'] = $me['id'];
                calls_save($list);
            }
        }
        echo json_encode(['success' => true]);
        break;
    }
    default: echo json_encode(['error' => '未知操作']);
}