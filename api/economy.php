<?php
/**
 * ChatLite 金币经济 API
 * 动作：wallet / checkin / claim_task / shop / buy / game_access / app_spend
 * 金币不可充值，只能通过签到、任务、管理员发放获得。
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$uid = $_SESSION['user']['id'];
$role = $_SESSION['user']['role'] ?? ROLE_USER;
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) $input = $_POST;

function econ_err($msg, $code = 400, $extra = []) {
    http_response_code($code);
    echo json_encode(array_merge(['error' => $msg], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}
function econ_today() { return date('Y-m-d'); }
function econ_yesterday() { return date('Y-m-d', strtotime('-1 day')); }
function econ_count_owned_servers($uid) {
    $n = 0;
    foreach (chatlite_servers() as $s) if (($s['owner_id'] ?? '') === $uid) $n++;
    return $n;
}
function econ_tasks_state($uid, $wallet) {
    $today = econ_today();
    $claimed = $wallet['tasks'][$today] ?? [];
    // 今日是否发过消息
    $chatted = false;
    foreach (read_json('messages.json') as $m) {
        if (($m['user_id'] ?? '') === $uid && strpos((string)($m['time'] ?? ''), $today) === 0) { $chatted = true; break; }
    }
    return [
        ['key' => 'login', 'title' => '每日登录', 'desc' => '打开 ChatLite 签个到', 'reward' => 5, 'claimed' => !empty($claimed['login'])],
        ['key' => 'explore', 'title' => '逛逛服务器广场', 'desc' => '看看大家又建了什么新服务器', 'reward' => 3, 'claimed' => !empty($claimed['explore'])],
        ['key' => 'chat', 'title' => '在任意频道发言', 'desc' => '今天发一条消息即可领取', 'reward' => 5, 'claimed' => !empty($claimed['chat']), 'need' => $chatted],
    ];
}
function econ_shop_items() {
    return [
        ['id' => 'vip7', 'name' => 'VIP 体验卡（7 天）', 'desc' => '7 天内享 VIP 身份：可创建社区、建群聊 40 金币 / 建服务器 150 金币', 'price' => 300, 'icon' => '👑'],
        ['id' => 'frame_xmas', 'name' => '圣诞限定装扮', 'desc' => '解锁圣诞树主页装扮标识', 'price' => 80, 'icon' => '🎄'],
    ];
}
function econ_wallet_view($uid, $role) {
    $promoTry = chatlite_promo_try($uid);
    $w = chatlite_econ_wallet($uid);
    $today = econ_today();
    $checked = ($w['last_checkin'] ?? '') === $today;
    $nextStreak = ($w['last_checkin'] ?? '') === econ_yesterday() ? intval($w['streak']) + 1 : 1;
    $d = chatlite_econ_raw();
    $ledger = [];
    foreach (array_reverse($d['ledger']) as $l) {
        if (($l['uid'] ?? '') !== $uid) continue;
        $ledger[] = ['amount' => intval($l['amount']), 'reason' => $l['reason'] ?? '', 'time' => $l['time'] ?? ''];
        if (count($ledger) >= 20) break;
    }
    $free = chatlite_active_event('free_games');
    if (($_SESSION['user']['id'] ?? '') === $uid) $role = $_SESSION['user']['role'] ?? $role;
    $er = chatlite_effective_role($uid, $role);
    $promo = chatlite_promo_info($uid, $w);
    return [
        'coins' => intval($w['coins']),
        'streak' => intval($w['streak']),
        'best_streak' => max(intval($w['best_streak'] ?? 0), intval($w['streak'] ?? 0)),
        'checked_in_today' => $checked,
        'next_checkin_reward' => min(10 + ($nextStreak - 1) * 2, 30),
        'vip_until' => intval($w['vip_until']) * 1000,
        'vip_active' => intval($w['vip_until']) >= time(),
        'extra_slots' => intval($w['extra_slots']),
        'items' => $w['items'] ?? [],
        'earned' => intval($w['earned']),
        'spent' => intval($w['spent']),
        'effective_role' => $er,
        'role_name' => chatlite_role_label($er),
        'server_cap' => 0,
        'server_unlimited' => true,
        'owned_servers' => econ_count_owned_servers($uid),
        'server_cost' => chatlite_server_cost($er, $uid),
        'room_cost' => chatlite_room_cost($er, $uid),
        'promo' => $promo,
        'promoted' => !empty($promoTry['promoted']),
        'can_create_community' => $er <= ROLE_VIP,
        'tasks' => econ_tasks_state($uid, $w),
        'ledger' => $ledger,
        'shop' => econ_shop_items(),
        'free_games_event' => $free ? ['title' => $free['title'], 'end' => $free['end']] : null,
        'game_cost' => 10,
    ];
}

switch ($action) {
    case 'wallet': {
        echo json_encode(econ_wallet_view($uid, $role), JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'checkin': {
        $d = chatlite_econ_raw();
        $w = $d['wallets'][$uid] ?? chatlite_econ_default_wallet();
        $w = $w + chatlite_econ_default_wallet();
        $today = econ_today();
        if (($w['last_checkin'] ?? '') === $today) {
            econ_err('今天已经签到过啦，明天再来', 400, ['wallet' => econ_wallet_view($uid, $role)]);
        }
        $streak = (($w['last_checkin'] ?? '') === econ_yesterday()) ? intval($w['streak']) + 1 : 1;
        $reward = min(10 + ($streak - 1) * 2, 30);
        // 直接写钱包，避免二次读取覆盖签到字段
        $w['last_checkin'] = $today;
        $w['streak'] = $streak;
        $w['best_streak'] = max(intval($w['best_streak'] ?? 0), $streak);
        $w['coins'] = intval($w['coins']) + $reward;
        $w['earned'] = intval($w['earned']) + $reward;
        $d['wallets'][$uid] = $w;
        $d['ledger'][] = ['uid' => $uid, 'amount' => $reward, 'reason' => '每日签到（连续 ' . $streak . ' 天）', 'time' => date('Y-m-d H:i:s')];
        $d['ledger'] = array_slice($d['ledger'], -500);
        write_json('economy.json', $d);
        echo json_encode(['success' => true, 'reward' => $reward, 'streak' => $streak, 'wallet' => econ_wallet_view($uid, $role)], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'claim_task': {
        $key = trim((string)($input['task'] ?? ''));
        $rewards = ['login' => 5, 'explore' => 3, 'chat' => 5];
        if (!isset($rewards[$key])) econ_err('未知任务');
        $today = econ_today();
        $d = chatlite_econ_raw();
        $w = ($d['wallets'][$uid] ?? chatlite_econ_default_wallet()) + chatlite_econ_default_wallet();
        if (!empty($w['tasks'][$today][$key])) econ_err('今天已经领过这个任务奖励了');
        if ($key === 'chat') {
            $chatted = false;
            foreach (read_json('messages.json') as $m) {
                if (($m['user_id'] ?? '') === $uid && strpos((string)($m['time'] ?? ''), $today) === 0) { $chatted = true; break; }
            }
            if (!$chatted) econ_err('今天还没在任意频道发过言哦');
        }
        $reward = $rewards[$key];
        $w['coins'] = intval($w['coins']) + $reward;
        $w['earned'] = intval($w['earned']) + $reward;
        $w['tasks'][$today][$key] = true;
        $d['wallets'][$uid] = $w;
        $labels = ['login' => '每日登录', 'explore' => '逛逛服务器广场', 'chat' => '每日发言'];
        $d['ledger'][] = ['uid' => $uid, 'amount' => $reward, 'reason' => '任务：' . $labels[$key], 'time' => date('Y-m-d H:i:s')];
        $d['ledger'] = array_slice($d['ledger'], -500);
        write_json('economy.json', $d);
        echo json_encode(['success' => true, 'reward' => $reward, 'wallet' => econ_wallet_view($uid, $role)], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'shop': {
        echo json_encode(['items' => econ_shop_items(), 'wallet' => econ_wallet_view($uid, $role)], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'buy': {
        $itemId = trim((string)($input['item'] ?? ''));
        $items = econ_shop_items();
        $item = null;
        foreach ($items as $it) if ($it['id'] === $itemId) { $item = $it; break; }
        if (!$item) econ_err('商品不存在');
        $d = chatlite_econ_raw();
        $w = ($d['wallets'][$uid] ?? chatlite_econ_default_wallet()) + chatlite_econ_default_wallet();
        if (intval($w['coins']) < $item['price']) econ_err('金币不足，还差 ' . ($item['price'] - intval($w['coins'])) . ' 金币', 400, ['wallet' => econ_wallet_view($uid, $role)]);
        if ($itemId === 'frame_xmas' && in_array('frame_xmas', $w['items'] ?? [], true)) econ_err('你已经拥有这个装扮了');
        $w['coins'] = intval($w['coins']) - $item['price'];
        $w['spent'] = intval($w['spent']) + $item['price'];
        if ($itemId === 'vip7') {
            $base = max(time(), intval($w['vip_until'] ?? 0));
            $w['vip_until'] = $base + 7 * 86400;
        } elseif ($itemId === 'slot1') {
            $w['extra_slots'] = intval($w['extra_slots'] ?? 0) + 1;
        } elseif ($itemId === 'frame_xmas') {
            $w['items'][] = 'frame_xmas';
        }
        $d['wallets'][$uid] = $w;
        $d['ledger'][] = ['uid' => $uid, 'amount' => -$item['price'], 'reason' => '商店购买：' . $item['name'], 'time' => date('Y-m-d H:i:s')];
        $d['ledger'] = array_slice($d['ledger'], -500);
        write_json('economy.json', $d);
        echo json_encode(['success' => true, 'item' => $item, 'wallet' => econ_wallet_view($uid, $role)], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'game_access': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') econ_err('请使用 POST', 405);
        $gid = trim((string)($input['game'] ?? ''));
        $game = null;
        foreach (read_json('games.json') as $g) if (($g['id'] ?? '') === $gid) { $game = $g; break; }
        if (!$game) econ_err('游戏不存在', 404);
        $freeEvent = chatlite_active_event('free_games');
        $today = econ_today();
        $d = chatlite_econ_raw();
        $w = ($d['wallets'][$uid] ?? chatlite_econ_default_wallet()) + chatlite_econ_default_wallet();
        $paidMap = $w['game_paid'] ?? [];
        $alreadyPaid = ($paidMap[$today][$gid] ?? false) === true;
        if ($freeEvent || $alreadyPaid) {
            echo json_encode(['success' => true, 'allowed' => true, 'free' => true, 'reason' => $freeEvent ? $freeEvent['title'] : '今日已付费', 'coins' => intval($w['coins'])], JSON_UNESCAPED_UNICODE);
            break;
        }
        $cost = 10;
        if (intval($w['coins']) < $cost) econ_err('金币不足，玩游戏需要 ' . $cost . ' 金币，去签到或做任务赚金币吧', 400, ['coins' => intval($w['coins']), 'need' => $cost]);
        $w['coins'] = intval($w['coins']) - $cost;
        $w['spent'] = intval($w['spent']) + $cost;
        $w['game_paid'][$today][$gid] = true;
        $d['wallets'][$uid] = $w;
        $d['ledger'][] = ['uid' => $uid, 'amount' => -$cost, 'reason' => '游戏入场：' . ($game['name'] ?? $gid), 'time' => date('Y-m-d H:i:s')];
        $d['ledger'] = array_slice($d['ledger'], -500);
        write_json('economy.json', $d);
        echo json_encode(['success' => true, 'allowed' => true, 'free' => false, 'cost' => $cost, 'coins' => intval($w['coins'])], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'app_spend': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') econ_err('请使用 POST', 405);
        $appId = trim((string)($input['app'] ?? ''));
        $amount = intval($input['amount'] ?? 0);
        $reason = trim((string)($input['reason'] ?? '小程序消费'));
        if ($amount < 1 || $amount > 100) econ_err('单次扣费需在 1~100 金币之间');
        if (mb_strlen($reason) > 40) $reason = mb_substr($reason, 0, 40);
        $apps = read_json('apps.json');
        $app = null;
        foreach ($apps as $a) if (($a['id'] ?? '') === $appId) { $app = $a; break; }
        if (!$app) econ_err('小程序不存在', 404);
        [$ok, $w] = chatlite_econ_spend($uid, $amount, '小程序「' . ($app['name'] ?? $appId) . '」：' . $reason);
        if (!$ok) econ_err('金币不足', 400, ['coins' => intval($w['coins'])]);
        echo json_encode(['success' => true, 'spent' => $amount, 'coins' => intval($w['coins'])], JSON_UNESCAPED_UNICODE);
        break;
    }
    default:
        econ_err('未知操作');
}