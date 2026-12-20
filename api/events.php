<?php
/**
 * ChatLite 节日事件 API
 * 动作：active / wish / save（管理员+）
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$uid = $_SESSION['user']['id'];
$role = $_SESSION['user']['role'] ?? ROLE_USER;
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) $input = $_POST;

function evt_err($msg, $code = 400) { http_response_code($code); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit; }

switch ($action) {
    case 'active': {
        $active = [];
        foreach (chatlite_events_all() as $ev) {
            if (chatlite_event_active($ev)) $active[] = $ev;
        }
        $wishes = read_json('event_wishes.json');
        if (!is_array($wishes)) $wishes = [];
        echo json_encode(['events' => $active, 'wishes' => array_slice(array_reverse($wishes), 0, 60)], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'wish': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') evt_err('请使用 POST', 405);
        $eid = trim((string)($input['event_id'] ?? ''));
        $text = trim((string)($input['text'] ?? ''));
        $ornament = trim((string)($input['ornament'] ?? '⭐'));
        $ev = null;
        foreach (chatlite_events_all() as $e) if (($e['id'] ?? '') === $eid && chatlite_event_active($e)) { $ev = $e; break; }
        if (!$ev) evt_err('活动未开始或已结束');
        if ($text === '' || mb_strlen($text) > 80) evt_err('祝福语需为 1~80 个字符');
        if (mb_strlen($ornament) > 8) $ornament = '⭐';
        $wishes = read_json('event_wishes.json');
        if (!is_array($wishes)) $wishes = [];
        $mineToday = 0;
        $today = date('Y-m-d');
        foreach ($wishes as $w) {
            if (($w['uid'] ?? '') === $uid && strpos((string)($w['time'] ?? ''), $today) === 0) $mineToday++;
        }
        if ($mineToday >= 3) evt_err('今天已经挂了 3 条祝福，明天再来吧');
        $wishes[] = [
            'id' => 'wish_' . bin2hex(random_bytes(4)),
            'event_id' => $eid,
            'uid' => $uid,
            'name' => $_SESSION['user']['name'] ?? '匿名',
            'avatar' => $_SESSION['user']['avatar'] ?? '',
            'text' => $text,
            'ornament' => $ornament,
            'time' => date('Y-m-d H:i:s'),
        ];
        if (count($wishes) > 500) $wishes = array_slice($wishes, -500);
        write_json('event_wishes.json', $wishes);
        echo json_encode(['success' => true, 'wish' => end($wishes)], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'list': {
        if ($role > ROLE_ADMIN) evt_err('仅管理员可查看全部活动配置', 403);
        echo json_encode(['events' => chatlite_events_all()], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'save': {
        if ($role > ROLE_ADMIN) evt_err('仅管理员可修改活动', 403);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') evt_err('请使用 POST', 405);
        $id = trim((string)($input['id'] ?? ''));
        $events = chatlite_events_all();
        $found = false;
        foreach ($events as &$ev) {
            if (($ev['id'] ?? '') !== $id) continue;
            $found = true;
            if (isset($input['title'])) $ev['title'] = mb_substr(trim((string)$input['title']), 0, 40);
            if (isset($input['desc'])) $ev['desc'] = mb_substr(trim((string)$input['desc']), 0, 100);
            if (isset($input['start'])) $ev['start'] = substr(trim((string)$input['start']), 0, 16);
            if (isset($input['end'])) $ev['end'] = substr(trim((string)$input['end']), 0, 16);
            if (isset($input['enabled'])) $ev['enabled'] = !empty($input['enabled']);
            break;
        }
        unset($ev);
        if (!$found) evt_err('活动不存在', 404);
        write_json('events.json', $events);
        echo json_encode(['success' => true, 'events' => $events], JSON_UNESCAPED_UNICODE);
        break;
    }
    default:
        evt_err('未知操作');
}