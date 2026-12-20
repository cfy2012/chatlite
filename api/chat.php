<?php
/**
 * 聊天 API - 消息收发
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// 服务器频道访问控制：无权限直接 403
function chat_room_guard($room) {
    if (!chatlite_can_access_room($room)) {
        http_response_code(403);
        echo json_encode(['error' => '无权访问该服务器频道，请先通过邀请码加入服务器']);
        exit;
    }
}

switch ($action) {
    case 'send':      handle_send(); break;
    case 'fetch':     handle_fetch(); break;
    case 'history':   handle_history(); break;
    case 'delete':    handle_delete(); break;
    case 'rooms':     handle_rooms(); break;
    case 'join':      handle_join(); break;
    case 'create':    handle_create(); break;
    case 'members':   handle_members(); break;
    case 'search':    handle_search(); break;
    case 'notice':    handle_notice(); break;
    case 'delete_room': handle_delete_room(); break;
    case 'clear_messages': handle_clear_messages(); break; // 仅清空消息（保留房间）
    case 'recall':     handle_recall(); break;          // 撤回消息（本人 2 分钟内 / 管理员任意）
    case 'heartbeat':  handle_heartbeat(); break;       // 上报在线心跳
    case 'online_list':handle_online_list(); break;     // 在线用户列表
    case 'read':       handle_read(); break;            // 上报已读
    case 'typing':     handle_typing(); break;          // 上报正在输入
    case 'typing_list':handle_typing_list(); break;     // 拉取正在输入列表
    case 'mute':       handle_mute(); break;            // 禁言（管理员）
    case 'kick':       handle_kick(); break;            // 移出房间（管理员）
    case 'search_global': handle_search_global(); break; // 全局搜索消息
    case 'forward':    handle_forward(); break;      // 转发图片/语音/文件到其它房间
    case 'react':      handle_react(); break;        // 表情回应（Discord 风格）
    case 'redpacket_open': handle_redpacket_open(); break; // 领红包（QQ / 微信）
    case 'pin':        handle_pin(); break;          // 置顶 / 取消置顶消息
    case 'pinned':     handle_pinned(); break;       // 当前房间置顶消息列表
    case 'edit':       handle_edit(); break;         // 编辑自己的文本消息
    case 'poll_vote':  handle_poll_vote(); break;    // 群投票
    case 'solitaire_join': handle_solitaire_join(); break; // 群接龙
    case 'checkin':    handle_checkin(); break;      // 每日群签到
    case 'todo_set':   handle_todo_set(); break;     // 设为 / 取消群待办
    case 'todo_done':  handle_todo_done(); break;    // 完成 / 取消完成群待办
    case 'screenshot': handle_screenshot(); break;   // 截屏提醒
    case 'files':      handle_room_files(); break;   // 群文件列表
    case 'room_info':  handle_room_info(); break;    // 群信息 + 父级 + 管理权限
    case 'set_room_parents': handle_set_room_parents(); break; // 设置群聊归属的多个父级
    default:          echo json_encode(['error' => '未知操作']); break;
}

// 删除房间（仅群主/管理员/超管；大厅不可删）
function handle_delete_room() {
    require_login();
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $room = trim($input['room'] ?? '');
    if ($room === '' || $room === 'lobby') {
        echo json_encode(['error' => '不能删除大厅']);
        return;
    }
    $rooms = read_json('rooms.json');
    $target = null;
    foreach ($rooms as $r) {
        if (($r['id'] ?? '') === $room) { $target = $r; break; }
    }
    if (!$target) { echo json_encode(['error' => '房间不存在']); return; }
    $role = $_SESSION['user']['role'] ?? ROLE_USER;
    $is_super = ($role === ROLE_SUPER);
    $is_owner = (($target['owner_id'] ?? '') === ($_SESSION['user']['id'] ?? ''));
    if (!$is_owner && !$is_super) {
        echo json_encode(['error' => '仅群主或超管可删除房间']);
        return;
    }
    $rooms = array_values(array_filter($rooms, function ($r) use ($room) { return ($r['id'] ?? '') !== $room; }));
    write_json('rooms.json', $rooms);
    // 同时清理该房间消息与公告
    $messages = read_json('messages.json');
    $messages = array_values(array_filter($messages, function ($m) use ($room) { return ($m['room'] ?? '') !== $room; }));
    write_json('messages.json', $messages);
    $notices = read_json('notices.json');
    $notices = array_values(array_filter($notices, function ($n) use ($room) { return ($n['room_id'] ?? '') !== $room; }));
    write_json('notices.json', $notices);
    echo json_encode(['success' => true]);
}

// 仅清空指定房间的消息（管理员/群主可用）。大厅仅超管可清。
function handle_clear_messages() {
    require_login();
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $room = trim($input['room'] ?? '');
    if ($room === '') { echo json_encode(['error' => '房间参数缺失']); return; }
    $role = $_SESSION['user']['role'] ?? ROLE_USER;
    $uid = $_SESSION['user']['id'];

    if ($room === 'lobby') {
        // 大厅：仅超管
        if ($role !== ROLE_SUPER) {
            echo json_encode(['error' => '仅超管可清空大厅消息']);
            return;
        }
    } else {
        // 其它房间：超管 / 群主
        $rooms = read_json('rooms.json');
        $is_owner = false;
        foreach ($rooms as $r) {
            if (($r['id'] ?? '') === $room && ($r['owner_id'] ?? '') === $uid) { $is_owner = true; break; }
        }
        if ($role !== ROLE_SUPER && !$is_owner) {
            echo json_encode(['error' => '仅群主或超管可清空消息']);
            return;
        }
    }

    $messages = read_json('messages.json');
    $count = 0;
    foreach ($messages as $m) if (($m['room'] ?? '') === $room) $count++;
    $messages = array_values(array_filter($messages, function ($m) use ($room) { return ($m['room'] ?? '') !== $room; }));
    write_json('messages.json', $messages);

    // 同时清空该房间的公告
    $notices = read_json('notices.json');
    $notices = array_values(array_filter($notices, function ($n) use ($room) { return ($n['room_id'] ?? '') !== $room; }));
    write_json('notices.json', $notices);

    echo json_encode(['success' => true, 'cleared' => $count]);
}

function handle_send() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $msg = trim($input['msg'] ?? '');
    $room = $input['room'] ?? 'lobby';
    chat_room_guard($room);
    $type = $input['type'] ?? 'text'; // text, image, voice, system
    $duration = intval($input['duration'] ?? 0); // 语音时长(秒)

    // 禁言 / 封禁检查（管理员及以上豁免）
    $u = $_SESSION['user'];
    if (($u['role'] ?? ROLE_USER) > ROLE_ADMIN) {
        $mutes = read_json('mutes.json');
        $exp = $mutes[$room][$u['id']] ?? 0;
        if ($exp > time()) {
            $left = ($exp >= PHP_INT_MAX) ? '（永久）' : ('（剩余 ' . ceil(($exp - time()) / 60) . ' 分钟）');
            echo json_encode(['error' => '你已被禁言，无法发言' . $left]);
            return;
        }
    }

    // 大厅每日发言上限（主服务器规则，超级管理员 / 管理员豁免）
    if ($room === 'lobby' && ($u['role'] ?? ROLE_USER) > ROLE_ADMIN) {
        $ms = chatlite_main_settings();
        if (intval($ms['lobby_daily_limit']) > 0) {
            $used = chatlite_lobby_daily_used($u['id']);
            if ($used >= intval($ms['lobby_daily_limit'])) {
                echo json_encode(['error' => '大厅今日发言已达上限（' . intval($ms['lobby_daily_limit']) . ' 条），明天再来，或者去群聊 / 私信继续聊', 'code' => 'lobby_limit'], JSON_UNESCAPED_UNICODE);
                return;
            }
        }
    }

    // 拍一拍 / 戳一戳（微信 / QQ）：校验目标用户
    $pokeTarget = null;
    if ($type === 'poke') {
        $tid = trim((string)($input['target_id'] ?? ''));
        if ($tid === '' || $tid === ($u['id'] ?? '')) {
            echo json_encode(['error' => '不能拍自己，请选择对方的消息']);
            return;
        }
        foreach (read_json('users.json') as $tu) {
            if (($tu['id'] ?? '') === $tid) { $pokeTarget = $tu; break; }
        }
        if (!$pokeTarget) { echo json_encode(['error' => '对方不存在']); return; }
        $msg = $pokeTarget['name'] ?? '对方';
        $type = 'poke';
    }

    // 红包（QQ / 微信）：使用用户金币余额，发送时自动扣除
    $redpacket = null;
    if ($type === 'redpacket') {
        $total = intval(round((float)($input['rp_total'] ?? 0)));
        $count = intval($input['rp_count'] ?? 0);
        $bless = trim((string)($input['rp_bless'] ?? ''));
        if ($total < 1 || $total > 100000) { echo json_encode(['error' => '红包总金币需在 1 ~ 100000 之间']); return; }
        if ($count < 1 || $count > 50) { echo json_encode(['error' => '红包个数需在 1 ~ 50 个之间']); return; }
        if ($total < $count) { echo json_encode(['error' => '红包金币不能少于红包个数（每个至少 1 金币）']); return; }
        if ($bless === '') $bless = '恭喜发财，大吉大利';
        if (mb_strlen($bless) > 40) $bless = mb_substr($bless, 0, 40);
        $wallet = chatlite_econ_wallet($u['id']);
        $balance = intval($wallet['coins'] ?? 0);
        if ($balance < $total) {
            echo json_encode(['error' => '金币不足：当前余额 ' . $balance . ' 金币，发这个红包需要 ' . $total . ' 金币', 'code' => 'coin_not_enough', 'coins' => $balance], JSON_UNESCAPED_UNICODE);
            return;
        }
        [$spentOk, $afterWallet] = chatlite_econ_spend($u['id'], $total, '发红包：' . $bless . '（' . $count . '个）');
        if (!$spentOk) {
            echo json_encode(['error' => '金币扣除失败，请检查余额后重试', 'coins' => intval($afterWallet['coins'] ?? 0)], JSON_UNESCAPED_UNICODE);
            return;
        }
        $msg = $bless;
        $redpacket = [
            'total_coins' => $total,
            'count' => $count,
            'bless' => $bless,
            'claims' => [],
            'sender_id' => $u['id']
        ];
    }

    // 群投票（QQ / 微信群投票）：选项 2~6 个，支持单选/多选
    $poll = null;
    if ($type === 'poll') {
        $question = trim((string)($input['poll_question'] ?? ''));
        $rawOpts = $input['poll_options'] ?? [];
        $multi = !empty($input['poll_multi']);
        if ($question === '' || mb_strlen($question) > 80) { echo json_encode(['error' => '投票问题需为 1~80 字']); return; }
        if (!is_array($rawOpts)) $rawOpts = [];
        $opts = [];
        foreach ($rawOpts as $o) {
            $t = trim((string)$o);
            if ($t === '') continue;
            if (mb_strlen($t) > 40) $t = mb_substr($t, 0, 40);
            $opts[] = ['text' => $t, 'voters' => []];
            if (count($opts) >= 6) break;
        }
        if (count($opts) < 2) { echo json_encode(['error' => '至少填写 2 个选项']); return; }
        $msg = $question;
        $poll = ['question' => $question, 'options' => $opts, 'multi' => $multi];
    }

    // 文件消息（QQ / 微信 / WhatsApp / Discord 文件传输）：只接受 uploads/files/ 下的文件
    $fileMeta = null;
    if ($type === 'file') {
        $url = trim((string)($input['msg'] ?? ''));
        if (!preg_match('#^uploads/files/[A-Za-z0-9_\-.]+$#', $url)) { echo json_encode(['error' => '文件地址无效']); return; }
        $fname = trim((string)($input['file_name'] ?? 'file'));
        $fname = preg_replace('/[\x00-\x1F<>:"\/\\\\]/u', '_', $fname);
        if (mb_strlen($fname) > 100) $fname = mb_substr($fname, 0, 100);
        if ($fname === '') $fname = 'file';
        $msg = $url;
        $fileMeta = ['file_name' => $fname, 'file_size' => max(0, intval($input['file_size'] ?? 0))];
    }

    // 群接龙（微信）：标题 + 接龙条目列表
    $solitaire = null;
    if ($type === 'solitaire') {
        $stitle = trim((string)($input['sol_title'] ?? ''));
        if ($stitle === '' || mb_strlen($stitle) > 100) { echo json_encode(['error' => '接龙标题需为 1~100 字']); return; }
        $first = trim((string)($input['sol_content'] ?? ''));
        if (mb_strlen($first) > 200) $first = mb_substr($first, 0, 200);
        $msg = $stitle;
        $solitaire = ['title' => $stitle, 'items' => []];
        if ($first !== '') $solitaire['items'][] = ['uid' => $u['id'], 'name' => $u['name'], 'text' => $first, 'ts' => time()];
    }

    if (empty($msg) && $type === 'text') {
        echo json_encode(['error' => '消息不能为空']);
        return;
    }
    if (mb_strlen($msg) > 2000) {
        echo json_encode(['error' => '消息过长（最多 2000 字）']);
        return;
    }

    $messages = read_json('messages.json');
    $user = $_SESSION['user'];

    // 引用回复：校验原消息并保存精简快照（原消息被删后仍可显示）
    $replyTo = null;
    $replyId = trim((string)($input['reply_to'] ?? ''));
    if ($replyId !== '') {
        foreach ($messages as $old) {
            if (($old['id'] ?? '') === $replyId && ($old['room'] ?? '') === $room && empty($old['recalled'])) {
                $replyTo = [
                    'id' => $old['id'],
                    'user_id' => $old['user_id'] ?? '',
                    'name' => $old['name'] ?? '匿名',
                    'type' => $old['type'] ?? 'text',
                    'content' => mb_substr((string)($old['content'] ?? ''), 0, 120)
                ];
                break;
            }
        }
    }

    $new_msg = [
        'id' => 'm_' . uniqid(),
        'user_id' => $user['id'],
        'name' => $user['name'],
        'avatar' => $user['avatar'] ?? '',
        'role' => $user['role'],
        'room' => $room,
        'type' => $type,
        'content' => $msg,
        'duration' => intval($input['duration'] ?? 0),
        'time' => date('Y-m-d H:i:s'),
        'timestamp' => time()
    ];
    if ($replyTo) $new_msg['reply_to'] = $replyTo;
    if ($redpacket) $new_msg['redpacket'] = $redpacket;
    if ($poll) $new_msg['poll'] = $poll;
    if ($fileMeta) { $new_msg['file_name'] = $fileMeta['file_name']; $new_msg['file_size'] = $fileMeta['file_size']; }
    if ($solitaire) $new_msg['solitaire'] = $solitaire;
    if ($pokeTarget) {
        $new_msg['target_id'] = $pokeTarget['id'] ?? '';
        $new_msg['target_name'] = $pokeTarget['name'] ?? '对方';
    }

    $messages[] = $new_msg;

    // 数据分流：大厅按主服务器设置自动裁剪（条数 / 体积）；其他房间保留最近 100 条
    if ($room !== 'lobby') {
        $room_msgs = array_filter($messages, function ($m) use ($room) { return $m['room'] === $room; });
        if (count($room_msgs) > 100) {
            $keep = array_slice($room_msgs, -100);
            $keep_keys = [];
            foreach ($keep as $k) $keep_keys[$k['id']] = true;
            $messages = array_values(array_filter($messages, function ($m) use ($room, $keep_keys) {
                return $m['room'] !== $room || isset($keep_keys[$m['id']]);
            }));
        }
    } else {
        chatlite_lobby_prune($messages);
    }

    write_json('messages.json', $messages);
    $aiErr = '';
    if ($type === 'text' && !empty(trim($msg))) {
        $aiErr = chat_try_ai_reply($room, trim($msg));
    }
    $out = ['success' => true, 'msg' => $new_msg, 'ai_error' => $aiErr];
    if ($redpacket) $out['coins'] = intval(chatlite_econ_wallet($user['id'])['coins'] ?? 0);
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
}

// 服务器 AI 机器人：消息以触发词开头时，调用服主配置的 OpenAI 兼容接口并回帖
function chat_try_ai_reply($room, $text) {
    $rooms = read_json('rooms.json');
    $roomObj = null;
    foreach ($rooms as $r) if (($r['id'] ?? '') === $room) { $roomObj = $r; break; }
    if (!$roomObj || empty($roomObj['server_id'])) return '';
    $sid = $roomObj['server_id'];
    $bots = read_json('bots.json');
    $bot = $bots[$sid] ?? null;
    if (!$bot || empty($bot['enabled']) || empty($bot['endpoint'])) return '';
    $trigger = (string)($bot['trigger'] ?? 'AI:');
    if ($trigger === '') $trigger = 'AI:';
    $lt = mb_strtolower($text); $ltr = mb_strtolower($trigger);
    if (mb_strpos($lt, $ltr) !== 0) return '';
    $prompt = trim(mb_substr($text, mb_strlen($trigger)));
    if ($prompt === '') return '请在触发词后面写上你的问题';
    $payload = [
        'model' => $bot['model'] ?: 'gpt-4o-mini',
        'messages' => [
            ['role' => 'system', 'content' => $bot['system'] ?: '你是 ChatLite 服务器里的 AI 助手，请用简洁中文回答。'],
            ['role' => 'user', 'content' => $prompt],
        ],
        'temperature' => 0.7,
        // OpenAI 兼容字段：OpenClaw Gateway 会把 user 当作稳定会话键，同一服务器频道内保持上下文
        'user' => 'chatlite_' . $sid . '_' . $room,
    ];
    $headers = ['Content-Type: application/json'];
    if (!empty($bot['api_key'])) $headers[] = 'Authorization: Bearer ' . $bot['api_key'];
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
    $raw = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($bot['endpoint']);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $raw = curl_exec($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($raw === false) return 'AI 接口连接失败：' . $cerr;
        if ($code < 200 || $code >= 300) {
            $ed = json_decode($raw, true);
            $em = '';
            if (is_array($ed)) {
                if (isset($ed['error']['message'])) $em = (string)$ed['error']['message'];
                elseif (isset($ed['error']) && is_string($ed['error'])) $em = $ed['error'];
                elseif (isset($ed['message'])) $em = (string)$ed['message'];
            }
            return 'AI 接口返回 HTTP ' . $code . ($em !== '' ? '：' . mb_substr($em, 0, 140) : '');
        }
    } else {
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $body, 'timeout' => 25, 'ignore_errors' => true]]);
        $raw = @file_get_contents($bot['endpoint'], false, $ctx);
        if ($raw === false) return 'AI 接口连接失败（服务器未启用 curl）';
    }
    $data = json_decode($raw, true);
    $reply = '';
    if (is_array($data)) {
        if (isset($data['choices'][0]['message']['content'])) $reply = (string)$data['choices'][0]['message']['content'];
        elseif (isset($data['choices'][0]['text'])) $reply = (string)$data['choices'][0]['text'];
        elseif (isset($data['message']['content'])) $reply = (string)$data['message']['content'];
        elseif (isset($data['error']['message'])) return 'AI 返回错误：' . mb_substr((string)$data['error']['message'], 0, 120);
    }
    $reply = trim($reply);
    if ($reply === '') return 'AI 返回了空内容';
    if (mb_strlen($reply) > 2000) $reply = mb_substr($reply, 0, 2000);
    $messages = read_json('messages.json');
    $messages[] = [
        'id' => 'm_ai_' . uniqid(), 'user_id' => 'ai_bot', 'name' => 'AI 助手', 'avatar' => '',
        'role' => 4, 'is_bot' => true, 'room' => $room, 'type' => 'text',
        'content' => $reply, 'time' => date('Y-m-d H:i:s'), 'timestamp' => time(),
    ];
    if ($room !== 'lobby') {
        $rm = array_values(array_filter($messages, fn($m) => ($m['room'] ?? '') === $room));
        if (count($rm) > 100) {
            $keepIds = [];
            foreach (array_slice($rm, -100) as $k) $keepIds[$k['id']] = true;
            $messages = array_values(array_filter($messages, fn($m) => ($m['room'] ?? '') !== $room || isset($keepIds[$m['id']])));
        }
    }
    write_json('messages.json', $messages);
    return '';
}

function handle_fetch() {
    $since = intval($_GET['since'] ?? 0);
    $room = $_GET['room'] ?? 'lobby';
    chat_room_guard($room);
    $messages = read_json('messages.json');

    $result = [];
    $updated = [];
    foreach ($messages as $m) {
        if ($m['room'] !== $room) continue;
        if ($m['timestamp'] > $since) {
            $result[] = $m;
        } elseif (($m['updated_at'] ?? 0) > $since) {
            // 表情回应 / 撤回等旧消息变更，供前端增量刷新
            $updated[] = $m;
        }
    }

    // 只返回最新 50 条
    $result = array_slice($result, -50);
    $updated = array_slice($updated, -50);
    // 返回本房间各用户的「最近已读时间戳」，供前端计算已读回执
    $reads = read_json('reads.json');
    $room_reads = $reads[$room] ?? [];
    echo json_encode(['messages' => $result, 'updated' => $updated, 'server_time' => time(), 'reads' => $room_reads]);
}

// 表情回应：同一用户同一表情再点一次 = 取消
function handle_react() {
    require_login();
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $msg_id = trim((string)($input['id'] ?? ''));
    $emoji = (string)($input['emoji'] ?? '');
    $allowed = ['👍', '❤️', '😂', '😮', '😢', '🔥'];
    if ($msg_id === '' || !in_array($emoji, $allowed, true)) {
        echo json_encode(['error' => '参数无效']);
        return;
    }
    $messages = read_json('messages.json');
    $found = false;
    $reactions = [];
    foreach ($messages as &$m) {
        if (($m['id'] ?? '') !== $msg_id) continue;
        if (!empty($m['recalled']) || ($m['type'] ?? '') === 'system') {
            unset($m);
            echo json_encode(['error' => '该消息不支持表情回应']);
            return;
        }
        $uid = $_SESSION['user']['id'];
        if (!isset($m['reactions']) || !is_array($m['reactions'])) $m['reactions'] = [];
        $list = isset($m['reactions'][$emoji]) && is_array($m['reactions'][$emoji]) ? $m['reactions'][$emoji] : [];
        $idx = array_search($uid, $list, true);
        if ($idx !== false) {
            array_splice($list, $idx, 1);
        } else {
            $list[] = $uid;
            // 每个表情最多记录 200 人，避免数据无限膨胀
            if (count($list) > 200) $list = array_slice($list, -200);
        }
        $list = array_values(array_unique($list));
        if (empty($list)) unset($m['reactions'][$emoji]);
        else $m['reactions'][$emoji] = $list;
        $m['updated_at'] = time();
        $reactions = $m['reactions'];
        $found = true;
        break;
    }
    unset($m);
    if (!$found) { echo json_encode(['error' => '消息不存在']); return; }
    write_json('messages.json', $messages);
    echo json_encode(['success' => true, 'id' => $msg_id, 'reactions' => $reactions]);
}

// 领红包（QQ / 微信拼手气红包；新版使用金币余额，旧版虚拟金额红包保持兼容）
function handle_redpacket_open() {
    $me = $_SESSION['user'];
    $uid = $me['id'];
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $msg_id = trim((string)($input['id'] ?? ''));
    if ($msg_id === '') { echo json_encode(['error' => '缺少红包ID']); return; }
    $messages = read_json('messages.json');
    $found = false;
    $resp = null;
    foreach ($messages as &$m) {
        if (($m['id'] ?? '') !== $msg_id) continue;
        if (($m['type'] ?? '') !== 'redpacket' || empty($m['redpacket']) || !is_array($m['redpacket'])) {
            echo json_encode(['error' => '这不是红包']); return;
        }
        if (!empty($m['recalled'])) { echo json_encode(['error' => '红包消息已撤回']); return; }
        if (($m['user_id'] ?? '') === $uid) { echo json_encode(['error' => '不能领取自己发的红包']); return; }
        $rp = &$m['redpacket'];
        if (!isset($rp['claims']) || !is_array($rp['claims'])) $rp['claims'] = [];
        $isCoin = array_key_exists('total_coins', $rp);
        foreach ($rp['claims'] as $c) {
            if (($c['user_id'] ?? '') === $uid) {
                $alreadyAmt = $isCoin ? intval($c['amount_coins'] ?? 0) : round(intval($c['amount_cents'] ?? 0) / 100, 2);
                unset($rp);
                echo json_encode(['error' => '你已经领过这个红包了', 'already' => true, 'amount' => $alreadyAmt]);
                return;
            }
        }
        $totalCount = intval($rp['count'] ?? 0);
        $claimedCount = count($rp['claims']);
        if ($claimedCount >= $totalCount) { unset($rp); echo json_encode(['error' => '红包已被领完']); return; }
        $remainCount = $totalCount - $claimedCount;
        if ($isCoin) {
            $totalCoins = intval($rp['total_coins'] ?? 0);
            $claimedCoins = 0;
            foreach ($rp['claims'] as $c) $claimedCoins += intval($c['amount_coins'] ?? 0);
            $remain = $totalCoins - $claimedCoins;
            if ($remain <= 0) { unset($rp); echo json_encode(['error' => '红包已被领完']); return; }
            if ($remainCount <= 1) {
                $amt = $remain;
            } else {
                $max = $remain - ($remainCount - 1);
                $avg2 = intdiv($remain, $remainCount) * 2;
                $amt = random_int(1, max(1, min($max, max(1, $avg2))));
                if ($amt > $max) $amt = $max;
            }
            $rp['claims'][] = [
                'user_id' => $uid,
                'name' => $me['name'] ?? '用户',
                'amount_coins' => $amt,
                'time' => date('Y-m-d H:i:s')
            ];
            $m['updated_at'] = time();
            $maxAmt = 0;
            foreach ($rp['claims'] as $c) $maxAmt = max($maxAmt, intval($c['amount_coins'] ?? 0));
            $after = chatlite_econ_add($uid, $amt, '领取红包：' . ($rp['bless'] ?? '拼手气红包'));
            $resp = [
                'success' => true,
                'amount' => $amt,
                'amount_coins' => $amt,
                'currency' => 'coins',
                'is_best' => ($amt >= $maxAmt),
                'claimed' => count($rp['claims']),
                'count' => $totalCount,
                'coins' => intval($after['coins'] ?? 0),
                'redpacket' => $rp
            ];
        } else {
            $totalCents = intval($rp['total_cents'] ?? 0);
            $claimedCents = 0;
            foreach ($rp['claims'] as $c) $claimedCents += intval($c['amount_cents'] ?? 0);
            $remain = $totalCents - $claimedCents;
            if ($remain <= 0) { unset($rp); echo json_encode(['error' => '红包已被领完']); return; }
            if ($remainCount <= 1) {
                $amt = $remain;
            } else {
                $max = $remain - ($remainCount - 1);
                $avg2 = intdiv($remain, $remainCount) * 2;
                $amt = random_int(1, max(1, min($max, max(1, $avg2))));
                if ($amt > $max) $amt = $max;
            }
            $rp['claims'][] = [
                'user_id' => $uid,
                'name' => $me['name'] ?? '用户',
                'amount_cents' => $amt,
                'time' => date('Y-m-d H:i:s')
            ];
            $m['updated_at'] = time();
            $maxAmt = 0;
            foreach ($rp['claims'] as $c) $maxAmt = max($maxAmt, intval($c['amount_cents'] ?? 0));
            $resp = [
                'success' => true,
                'amount' => round($amt / 100, 2),
                'currency' => 'yuan',
                'is_best' => ($amt >= $maxAmt),
                'claimed' => count($rp['claims']),
                'count' => $totalCount,
                'redpacket' => $rp
            ];
        }
        $found = true;
        unset($rp);
        break;
    }
    unset($m);
    if (!$found) { echo json_encode(['error' => '红包不存在']); return; }
    write_json('messages.json', $messages);
    echo json_encode($resp, JSON_UNESCAPED_UNICODE);
}

// 置顶 / 取消置顶消息
function handle_pin() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $msg_id = trim((string)($input['id'] ?? ''));
    if ($msg_id === '') { echo json_encode(['error' => '缺少消息ID']); return; }
    $messages = read_json('messages.json');
    $found = false;
    $pinned = false;
    foreach ($messages as &$m) {
        if (($m['id'] ?? '') !== $msg_id) continue;
        if (!empty($m['recalled']) || ($m['type'] ?? '') === 'system') {
            unset($m); echo json_encode(['error' => '该消息不能置顶']); return;
        }
        $pinned = empty($m['pinned']);
        if ($pinned) $m['pinned'] = true; else unset($m['pinned']);
        $m['updated_at'] = time();
        $found = true;
        unset($m);
        break;
    }
    unset($m);
    if (!$found) { echo json_encode(['error' => '消息不存在']); return; }
    write_json('messages.json', $messages);
    echo json_encode(['success' => true, 'id' => $msg_id, 'pinned' => $pinned]);
}

// 当前房间置顶消息列表
function handle_pinned() {
    $room = $_GET['room'] ?? 'lobby';
    chat_room_guard($room);
    $out = [];
    foreach (read_json('messages.json') as $m) {
        if (($m['room'] ?? '') !== $room || empty($m['pinned']) || !empty($m['recalled'])) continue;
        $out[] = [
            'id' => $m['id'] ?? '',
            'user_id' => $m['user_id'] ?? '',
            'name' => $m['name'] ?? '匿名',
            'type' => $m['type'] ?? 'text',
            'content' => mb_substr((string)($m['content'] ?? ''), 0, 200),
            'time' => $m['time'] ?? '',
            'timestamp' => $m['timestamp'] ?? 0
        ];
    }
    usort($out, function ($a, $b) { return ($b['timestamp'] ?? 0) - ($a['timestamp'] ?? 0); });
    echo json_encode(['pinned' => $out]);
}

// 编辑自己的文本消息（24 小时内）
function handle_edit() {
    $me = $_SESSION['user'];
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $msg_id = trim((string)($input['id'] ?? ''));
    $content = trim((string)($input['content'] ?? ''));
    if ($msg_id === '') { echo json_encode(['error' => '缺少消息ID']); return; }
    if ($content === '' || mb_strlen($content) > 2000) { echo json_encode(['error' => '消息内容需为 1~2000 字']); return; }
    $messages = read_json('messages.json');
    $found = false;
    foreach ($messages as &$m) {
        if (($m['id'] ?? '') !== $msg_id) continue;
        if (($m['user_id'] ?? '') !== $me['id']) { unset($m); echo json_encode(['error' => '只能编辑自己的消息']); return; }
        if (!empty($m['recalled'])) { unset($m); echo json_encode(['error' => '消息已撤回']); return; }
        if (($m['type'] ?? 'text') !== 'text') { unset($m); echo json_encode(['error' => '仅文本消息可编辑']); return; }
        if (time() - intval($m['timestamp'] ?? 0) > 86400) { unset($m); echo json_encode(['error' => '超过 24 小时的消息不能编辑']); return; }
        $m['content'] = $content;
        $m['edited_at'] = time();
        $m['updated_at'] = time();
        $found = true;
        unset($m);
        break;
    }
    unset($m);
    if (!$found) { echo json_encode(['error' => '消息不存在']); return; }
    write_json('messages.json', $messages);
    echo json_encode(['success' => true, 'id' => $msg_id, 'content' => $content, 'edited_at' => time()]);
}

// 群投票：单选替换 / 多选切换
function handle_poll_vote() {
    $me = $_SESSION['user'];
    $uid = $me['id'];
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $msg_id = trim((string)($input['id'] ?? ''));
    $idx = intval($input['option'] ?? -1);
    if ($msg_id === '') { echo json_encode(['error' => '缺少投票ID']); return; }
    $messages = read_json('messages.json');
    $found = false;
    $pollOut = null;
    foreach ($messages as &$m) {
        if (($m['id'] ?? '') !== $msg_id) continue;
        if (($m['type'] ?? '') !== 'poll' || empty($m['poll']) || !is_array($m['poll'])) { unset($m); echo json_encode(['error' => '这不是投票']); return; }
        if (!empty($m['recalled'])) { unset($m); echo json_encode(['error' => '投票已撤回']); return; }
        $p = &$m['poll'];
        $opts = $p['options'] ?? [];
        if ($idx < 0 || $idx >= count($opts)) { unset($p); unset($m); echo json_encode(['error' => '选项不存在']); return; }
        $multi = !empty($p['multi']);
        if (!$multi) {
            foreach ($opts as &$o) {
                $vs = $o['voters'] ?? [];
                $o['voters'] = array_values(array_filter($vs, fn($v) => $v !== $uid));
            }
            unset($o);
        }
        $cur = $opts[$idx]['voters'] ?? [];
        $has = in_array($uid, $cur, true);
        if ($has) {
            $opts[$idx]['voters'] = array_values(array_filter($cur, fn($v) => $v !== $uid));
        } else {
            $cur[] = $uid;
            $opts[$idx]['voters'] = array_values(array_unique($cur));
        }
        $p['options'] = $opts;
        $m['updated_at'] = time();
        $found = true;
        $pollOut = $p;
        unset($p); unset($m);
        break;
    }
    unset($m);
    if (!$found) { echo json_encode(['error' => '投票不存在']); return; }
    write_json('messages.json', $messages);
    echo json_encode(['success' => true, 'id' => $msg_id, 'poll' => $pollOut]);
}

// 群接龙：加入 / 更新自己的条目（每人一条，可修改）
function handle_solitaire_join() {
    $me = $_SESSION['user'];
    $uid = $me['id'];
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $msg_id = trim((string)($input['id'] ?? ''));
    $text = trim((string)($input['text'] ?? ''));
    if ($msg_id === '') { echo json_encode(['error' => '缺少接龙ID']); return; }
    if ($text === '') $text = '我参加';
    if (mb_strlen($text) > 200) $text = mb_substr($text, 0, 200);
    $messages = read_json('messages.json');
    $found = false; $solOut = null;
    foreach ($messages as &$m) {
        if (($m['id'] ?? '') !== $msg_id) continue;
        if (($m['type'] ?? '') !== 'solitaire' || empty($m['solitaire']) || !is_array($m['solitaire'])) { unset($m); echo json_encode(['error' => '这不是接龙']); return; }
        if (!empty($m['recalled'])) { unset($m); echo json_encode(['error' => '接龙已撤回']); return; }
        $s = &$m['solitaire'];
        $items = $s['items'] ?? [];
        $idx = -1;
        foreach ($items as $i => $it) { if (($it['uid'] ?? '') === $uid) { $idx = $i; break; } }
        if ($idx >= 0) {
            $items[$idx]['text'] = $text;
            $items[$idx]['ts'] = time();
        } else {
            if (count($items) >= 100) { unset($s); unset($m); echo json_encode(['error' => '接龙人数已达上限']); return; }
            $items[] = ['uid' => $uid, 'name' => $me['name'], 'text' => $text, 'ts' => time()];
        }
        $s['items'] = array_values($items);
        $m['updated_at'] = time();
        $found = true; $solOut = $s;
        unset($s); unset($m);
        break;
    }
    unset($m);
    if (!$found) { echo json_encode(['error' => '接龙不存在']); return; }
    write_json('messages.json', $messages);
    echo json_encode(['success' => true, 'id' => $msg_id, 'solitaire' => $solOut]);
}

// 每日群签到：连续天数 + 今日成员列表，并写入一条系统消息
function handle_checkin() {
    $me = $_SESSION['user'];
    $uid = $me['id'];
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $room = trim((string)($input['room'] ?? 'lobby'));
    if ($room === '') $room = 'lobby';
    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $all = read_json('checkins.json');
    if (!isset($all[$room]) || !is_array($all[$room])) $all[$room] = [];
    $rec = $all[$room][$uid] ?? null;
    if ($rec && ($rec['last_date'] ?? '') === $today) {
        // 已签到：返回现有统计
        $todayList = [];
        foreach ($all[$room] as $k => $r) {
            if (($r['last_date'] ?? '') === $today) $todayList[] = ['uid' => $k, 'name' => $r['name'] ?? '', 'streak' => intval($r['streak'] ?? 1)];
        }
        usort($todayList, fn($a, $b) => $b['streak'] - $a['streak']);
        echo json_encode(['success' => true, 'already' => true, 'streak' => intval($rec['streak'] ?? 1), 'total' => intval($rec['total'] ?? 1), 'today' => $todayList, 'date' => $today]);
        return;
    }
    $streak = ($rec && ($rec['last_date'] ?? '') === $yesterday) ? (intval($rec['streak'] ?? 0) + 1) : 1;
    $total = intval($rec['total'] ?? 0) + 1;
    $all[$room][$uid] = ['name' => $me['name'], 'last_date' => $today, 'streak' => $streak, 'total' => $total];
    write_json('checkins.json', $all);
    // 写一条系统消息展示在群里
    $messages = read_json('messages.json');
    $sys = [
        'id' => 'm_' . uniqid(),
        'user_id' => $uid,
        'name' => $me['name'] ?? '用户',
        'avatar' => $me['avatar'] ?? '',
        'role' => $me['role'] ?? 4,
        'room' => $room,
        'type' => 'system',
        'content' => '📅 ' . ($me['name'] ?? '用户') . ' 完成了群签到，已连续签到 ' . $streak . ' 天（累计 ' . $total . ' 天）',
        'duration' => 0,
        'time' => date('Y-m-d H:i:s'),
        'timestamp' => time()
    ];
    $messages[] = $sys;
    write_json('messages.json', $messages);
    $todayList = [];
    foreach ($all[$room] as $k => $r) {
        if (($r['last_date'] ?? '') === $today) $todayList[] = ['uid' => $k, 'name' => $r['name'] ?? '', 'streak' => intval($r['streak'] ?? 1)];
    }
    usort($todayList, fn($a, $b) => $b['streak'] - $a['streak']);
    echo json_encode(['success' => true, 'already' => false, 'streak' => $streak, 'total' => $total, 'today' => $todayList, 'date' => $today]);
}

// 群待办（QQ / 钉钉）：给消息挂待办标记，成员可标记完成
function handle_todo_set() {
    $me = $_SESSION['user'];
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $msg_id = trim((string)($input['id'] ?? ''));
    $on = !empty($input['on']);
    if ($msg_id === '') { echo json_encode(['error' => '缺少消息ID']); return; }
    $messages = read_json('messages.json');
    $found = false; $todoOut = null;
    foreach ($messages as &$m) {
        if (($m['id'] ?? '') !== $msg_id) continue;
        if (!empty($m['recalled'])) { unset($m); echo json_encode(['error' => '消息已撤回']); return; }
        if ($on) {
            if (empty($m['todo'])) {
                $m['todo'] = ['created_by' => $me['id'], 'created_by_name' => $me['name'] ?? '成员', 'created_at' => time(), 'done' => []];
            }
        } else {
            unset($m['todo']);
        }
        $m['updated_at'] = time();
        $found = true; $todoOut = $m['todo'] ?? null;
        unset($m);
        break;
    }
    unset($m);
    if (!$found) { echo json_encode(['error' => '消息不存在']); return; }
    write_json('messages.json', $messages);
    echo json_encode(['success' => true, 'id' => $msg_id, 'todo' => $todoOut]);
}

function handle_todo_done() {
    $me = $_SESSION['user'];
    $uid = $me['id'];
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $msg_id = trim((string)($input['id'] ?? ''));
    if ($msg_id === '') { echo json_encode(['error' => '缺少消息ID']); return; }
    $messages = read_json('messages.json');
    $found = false; $todoOut = null;
    foreach ($messages as &$m) {
        if (($m['id'] ?? '') !== $msg_id) continue;
        if (empty($m['todo']) || !is_array($m['todo'])) { unset($m); echo json_encode(['error' => '该消息不是群待办']); return; }
        $done = $m['todo']['done'] ?? [];
        $idx = -1;
        foreach ($done as $i => $it) { if (($it['uid'] ?? '') === $uid) { $idx = $i; break; } }
        if ($idx >= 0) { array_splice($done, $idx, 1); }
        else { $done[] = ['uid' => $uid, 'name' => $me['name'] ?? '成员', 'ts' => time()]; }
        $m['todo']['done'] = array_values($done);
        $m['updated_at'] = time();
        $found = true; $todoOut = $m['todo'];
        unset($m);
        break;
    }
    unset($m);
    if (!$found) { echo json_encode(['error' => '待办不存在']); return; }
    write_json('messages.json', $messages);
    echo json_encode(['success' => true, 'id' => $msg_id, 'todo' => $todoOut]);
}

// 截屏提醒（QQ/钉钉隐私保护）：记住一次截屏事件并在当前房间发系统提示
function handle_screenshot() {
    $me = $_SESSION['user'];
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $room = trim((string)($input['room'] ?? 'lobby'));
    if ($room === '') $room = 'lobby';
    $messages = read_json('messages.json');
    $sys = [
        'id' => 'm_' . uniqid(),
        'user_id' => $me['id'],
        'name' => $me['name'] ?? '用户',
        'avatar' => $me['avatar'] ?? '',
        'role' => $me['role'] ?? 4,
        'room' => $room,
        'type' => 'system',
        'content' => '👀 ' . ($me['name'] ?? '用户') . ' 可能截屏了当前聊天',
        'duration' => 0,
        'time' => date('Y-m-d H:i:s'),
        'timestamp' => time()
    ];
    $messages[] = $sys;
    write_json('messages.json', $messages);
    echo json_encode(['success' => true, 'id' => $sys['id']]);
}

// 群文件列表（QQ 群文件）：列出当前房间所有文件消息
function handle_room_files() {
    require_login();
    $room = trim((string)($_GET['room'] ?? 'lobby'));
    if ($room === '') $room = 'lobby';
    chat_room_guard($room);
    $messages = read_json('messages.json');
    $out = [];
    foreach ($messages as $m) {
        if (($m['room'] ?? '') !== $room) continue;
        if (($m['type'] ?? '') !== 'file' || !empty($m['recalled'])) continue;
        $out[] = [
            'id' => $m['id'] ?? '',
            'name' => $m['file_name'] ?? basename($m['content'] ?? '文件'),
            'size' => intval($m['file_size'] ?? 0),
            'url' => $m['content'] ?? '',
            'user_name' => $m['name'] ?? '',
            'user_id' => $m['user_id'] ?? '',
            'timestamp' => intval($m['timestamp'] ?? 0),
            'time' => $m['time'] ?? ''
        ];
    }
    usort($out, fn($a, $b) => $b['timestamp'] - $a['timestamp']);
    echo json_encode(['files' => $out]);
}

function handle_history() {
    $room = $_GET['room'] ?? 'lobby';
    chat_room_guard($room);
    $page = max(1, intval($_GET['page'] ?? 1));
    $per_page = 30;
    $messages = read_json('messages.json');

    $room_msgs = array_values(array_filter($messages, function ($m) use ($room) { return $m['room'] === $room; }));
    $total = count($room_msgs);
    $room_msgs = array_reverse($room_msgs);
    $offset = ($page - 1) * $per_page;
    $result = array_slice($room_msgs, $offset, $per_page);
    $result = array_reverse($result);

    echo json_encode([
        'messages' => $result,
        'total' => $total,
        'page' => $page,
        'has_more' => ($offset + $per_page) < $total
    ]);
}

function handle_delete() {
    require_login();
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $msg_id = $input['id'] ?? '';
    $messages = read_json('messages.json');
    $target = null;
    foreach ($messages as $m) if (($m['id'] ?? '') === $msg_id) { $target = $m; break; }
    if (!$target) { echo json_encode(['error' => '消息不存在']); return; }
    $role = $_SESSION['user']['role'] ?? ROLE_USER;
    $uid = $_SESSION['user']['id'] ?? '';
    $allowed = ($role <= ROLE_MOD);
    if (!$allowed && ($target['user_id'] ?? '') === $uid) $allowed = true;
    if (!$allowed) {
        $rid = $target['room'] ?? '';
        $rooms = read_json('rooms.json');
        foreach ($rooms as $r) if (($r['id'] ?? '') === $rid && ($r['owner_id'] ?? '') === $uid) { $allowed = true; break; }
    }
    if (!$allowed) { echo json_encode(['error' => '仅群主或管理员可删除该消息']); return; }
    $messages = array_values(array_filter($messages, fn($m) => ($m['id'] ?? '') !== $msg_id));
    write_json('messages.json', $messages);
    echo json_encode(['success' => true]);
}

function handle_rooms() {
    $rooms = read_json('rooms.json');
    $result = [];
    foreach ($rooms as $r) {
        if (!chatlite_can_access_room($r['id'] ?? '')) continue;
        // 不向前端泄露明文密码，仅暴露是否加锁；暴露群主便于前端显示权限
        $result[] = [
            'id' => $r['id'] ?? '',
            'name' => $r['name'] ?? '',
            'desc' => $r['desc'] ?? '',
            'created_at' => $r['created_at'] ?? '',
            'locked' => !empty($r['password']),
            'owner_id' => $r['owner_id'] ?? '',
            'owner_name' => $r['owner_name'] ?? '',
            'server_id' => $r['server_id'] ?? '',
            'invite_code' => $r['id'] ?? ''
        ];
    }
    echo json_encode(['rooms' => $result]);
}

// 加入加锁房间时校验密码
function handle_join() {
    require_login();
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $room = trim($input['room'] ?? '');
    $pwd = $input['password'] ?? '';

    $rooms = read_json('rooms.json');
    $found = null;
    foreach ($rooms as $r) {
        if (($r['id'] ?? '') === $room) { $found = $r; break; }
    }
    if (!$found) {
        echo json_encode(['error' => '房间不存在']);
        return;
    }
    if (!chatlite_can_access_room($room)) {
        echo json_encode(['error' => '该房间属于受保护的服务器，请先使用服务器邀请码加入']);
        return;
    }
    if (!empty($found['password']) && $found['password'] !== $pwd) {
        echo json_encode(['error' => '房间密码错误']);
        return;
    }
    echo json_encode(['success' => true]);
}

// 创建群聊（独立群聊，不自动绑定服务器；金币费用低于创建服务器）
function handle_create() {
    require_login();
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $name = trim($input['name'] ?? '');
    $desc = trim($input['desc'] ?? '');
    $pwd  = $input['password'] ?? '';

    if (empty($name) || mb_strlen($name) > 20) {
        echo json_encode(['error' => '房间名 1-20 字符']);
        return;
    }
    if (mb_strlen($pwd) > 30) {
        echo json_encode(['error' => '密码不能超过 30 字符']);
        return;
    }

    $rooms = read_json('rooms.json');
    $id = 'room_' . substr(bin2hex(random_bytes(4)), 0, 8);
    $uid = $_SESSION['user']['id'];
    $uname = $_SESSION['user']['name'] ?? '';
    $role = $_SESSION['user']['role'] ?? ROLE_USER;
    $er = chatlite_effective_role($uid, $role);

    // 校验父级（可多选）：主服务器 / 可管理的社区 / 可访问的服务器
    $rawParents = $input['parent_ids'] ?? $input['parents'] ?? [];
    if (!is_array($rawParents)) $rawParents = array_filter(array_map('trim', explode(',', (string)$rawParents)));
    $communities = chatlite_communities();
    $servers = chatlite_servers();
    $valid = [];
    foreach (array_unique($rawParents) as $pid) {
        $pid = trim((string)$pid);
        if ($pid === '') continue;
        if ($pid === CHATLITE_MAIN_ID) { $valid[] = CHATLITE_MAIN_ID; continue; }
        foreach ($communities as $c) {
            if (($c['id'] ?? '') === $pid && chatlite_user_can_manage_community($c, $uid, $role)) { $valid[] = $pid; break; }
        }
        foreach ($servers as $s) {
            if (($s['id'] ?? '') === $pid) {
                $isMem = ($s['owner_id'] ?? '') === $uid || in_array($uid, $s['members'] ?? [], true);
                if ($isMem || $role <= ROLE_ADMIN) $valid[] = $pid;
                break;
            }
        }
    }
    $valid = array_values(array_unique($valid));
    if (!$valid) $valid = [CHATLITE_MAIN_ID];

    $cost = chatlite_room_cost($role, $uid);
    if ($cost > 0) {
        [$ok, $w] = chatlite_econ_spend($uid, $cost, '创建群聊「' . $name . '」');
        if (!$ok) {
            echo json_encode(['error' => '金币不足：创建群聊需要 ' . $cost . ' 金币，你当前有 ' . intval($w['coins']) . ' 金币，去签到或做任务赚金币吧', 'code' => 'coins', 'need' => $cost, 'coins' => intval($w['coins'])], JSON_UNESCAPED_UNICODE);
            return;
        }
    }
    $new = [
        'id'         => $id,
        'name'       => $name,
        'desc'       => $desc,
        'password'   => $pwd,
        'owner_id'   => $uid,
        'owner_name' => $uname,
        'server_id'  => '',
        'parent_ids' => $valid,
        'created_at' => date('Y-m-d H:i:s')
    ];
    $rooms[] = $new;
    write_json('rooms.json', $rooms);

    // 系统消息：欢迎
    $messages = read_json('messages.json');
    $messages[] = [
        'id' => 'sys_' . uniqid(),
        'user_id' => 'system',
        'name' => '系统',
        'room' => $id,
        'type' => 'system',
        'content' => $_SESSION['user']['name'] . ' 创建了群聊：' . $name,
        'time' => date('Y-m-d H:i:s'),
        'timestamp' => time()
    ];
    write_json('messages.json', $messages);

    echo json_encode(['success' => true, 'room' => ['id' => $id, 'name' => $name, 'desc' => $desc, 'locked' => !empty($pwd), 'parents' => chatlite_room_parent_labels($new, $communities, $servers)], 'cost' => $cost, 'parent_ids' => $valid], JSON_UNESCAPED_UNICODE);
}

// 群信息 + 可管理的父级选项
function handle_room_info() {
    require_login();
    $room = trim((string)($_GET['room'] ?? ''));
    $rooms = read_json('rooms.json');
    $target = null;
    foreach ($rooms as $r) if (($r['id'] ?? '') === $room) { $target = $r; break; }
    if (!$target) { echo json_encode(['error' => '房间不存在']); return; }
    if (!chatlite_can_access_room($room)) { http_response_code(403); echo json_encode(['error' => '无权访问该房间']); return; }
    $uid = $_SESSION['user']['id']; $role = $_SESSION['user']['role'] ?? ROLE_USER;
    $communities = chatlite_communities(); $servers = chatlite_servers();
    $options = [['id' => CHATLITE_MAIN_ID, 'type' => 'main', 'name' => '主服务器', 'icon' => '🏛️']];
    foreach ($communities as $c) {
        if (chatlite_user_can_manage_community($c, $uid, $role)) $options[] = ['id' => $c['id'], 'type' => 'community', 'name' => $c['name'], 'icon' => '🏛️'];
    }
    foreach ($servers as $s) {
        $isMem = ($s['owner_id'] ?? '') === $uid || in_array($uid, $s['members'] ?? [], true);
        if ($isMem || $role <= ROLE_ADMIN) $options[] = ['id' => $s['id'], 'type' => 'server', 'name' => ($s['community_name'] ? $s['community_name'] . ' / ' : '') . $s['name'], 'icon' => '🖥️'];
    }
    $parents = [];
    if (!empty($target['server_id'])) {
        $parents = [$target['server_id']];
    } elseif (!empty($target['parent_ids']) && is_array($target['parent_ids'])) {
        $parents = $target['parent_ids'];
    } else {
        $parents = [CHATLITE_MAIN_ID];
    }
    $isOwner = ($target['owner_id'] ?? '') === $uid;
    $canManage = $isOwner || $role <= ROLE_ADMIN;
    $msgCount = 0; foreach (read_json('messages.json') as $m) if (($m['room'] ?? '') === $room) $msgCount++;
    echo json_encode([
        'room' => ['id' => $room, 'name' => $target['name'] ?? $room, 'desc' => $target['desc'] ?? '', 'avatar' => $target['avatar'] ?? '', 'owner_id' => $target['owner_id'] ?? '', 'owner_name' => $target['owner_name'] ?? '', 'server_id' => $target['server_id'] ?? '', 'parent_ids' => $parents, 'parents' => chatlite_room_parent_labels($target, $communities, $servers), 'created_at' => $target['created_at'] ?? '', 'msg_count' => $msgCount, 'locked' => !empty($target['password'])],
        'can_manage' => $canManage, 'is_owner' => $isOwner, 'options' => $options,
    ], JSON_UNESCAPED_UNICODE);
}

// 设置群聊所属的多个父级（仅群主 / 管理员）
function handle_set_room_parents() {
    require_login();
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $room = trim((string)($input['room'] ?? ''));
    $raw = $input['parent_ids'] ?? [];
    if (!is_array($raw)) $raw = array_filter(array_map('trim', explode(',', (string)$raw)));
    $uid = $_SESSION['user']['id']; $role = $_SESSION['user']['role'] ?? ROLE_USER;
    $rooms = read_json('rooms.json');
    $idx = -1; $target = null;
    foreach ($rooms as $i => $r) if (($r['id'] ?? '') === $room) { $idx = $i; $target = $r; break; }
    if (!$target) { echo json_encode(['error' => '房间不存在']); return; }
    if ($room === 'lobby') { echo json_encode(['error' => '大厅固定属于主服务器，不能修改归属']); return; }
    if (($target['owner_id'] ?? '') !== $uid && $role > ROLE_ADMIN) { echo json_encode(['error' => '仅群主或管理员可修改归属']); return; }
    if (!empty($target['server_id'])) { echo json_encode(['error' => '服务器频道请在服务器设置里管理归属']); return; }
    $communities = chatlite_communities(); $servers = chatlite_servers();
    $valid = [];
    foreach (array_unique($raw) as $pid) {
        $pid = trim((string)$pid);
        if ($pid === '') continue;
        if ($pid === CHATLITE_MAIN_ID) { $valid[] = $pid; continue; }
        foreach ($communities as $c) if (($c['id'] ?? '') === $pid && chatlite_user_can_manage_community($c, $uid, $role)) { $valid[] = $pid; break; }
        foreach ($servers as $s) if (($s['id'] ?? '') === $pid) {
            $isMem = ($s['owner_id'] ?? '') === $uid || in_array($uid, $s['members'] ?? [], true);
            if ($isMem || $role <= ROLE_ADMIN) $valid[] = $pid;
            break;
        }
    }
    $valid = array_values(array_unique($valid));
    if (!$valid) $valid = [CHATLITE_MAIN_ID];
    $rooms[$idx]['parent_ids'] = $valid;
    write_json('rooms.json', $rooms);
    echo json_encode(['success' => true, 'parent_ids' => $valid, 'parents' => chatlite_room_parent_labels($rooms[$idx], $communities, $servers)], JSON_UNESCAPED_UNICODE);
}

// 房间成员（大厅返回全部在线用户；其它房间返回曾经发过消息的人）
function handle_members() {
    require_login();
    $room = $_GET['room'] ?? 'lobby';
    chat_room_guard($room);
    $mutes = read_json('mutes.json');
    $room_mutes = $mutes[$room] ?? [];
    $mk = function ($u) use ($room_mutes) {
        return [
            'id'   => $u['id'],
            'name' => $u['name'],
            'code' => $u['code'] ?? '',
            'role' => $u['role'] ?? 4,
            'avatar' => $u['avatar'] ?? '',
            'muted' => isset($room_mutes[$u['id']]) && $room_mutes[$u['id']] > time()
        ];
    };
    if ($room === 'lobby') {
        $users = read_json('users.json');
        $members = array_map($mk, array_values(array_filter($users, function ($u) { return ($u['status'] ?? 1) == 1; })));
        echo json_encode(['members' => $members]);
        return;
    }
    // 其它房间：从消息中聚合
    $messages = read_json('messages.json');
    $user_ids = [];
    foreach ($messages as $m) {
        if ($m['room'] === $room && ($m['type'] ?? '') !== 'system' && !empty($m['user_id'])) {
            $user_ids[$m['user_id']] = true;
        }
    }
    $users = read_json('users.json');
    $members = [];
    foreach ($users as $u) {
        if (isset($user_ids[$u['id']])) {
            $members[] = $mk($u);
        }
    }
    // 加上 owner（标记 is_owner）
    $rooms = read_json('rooms.json');
    foreach ($rooms as $r) {
        if (($r['id'] ?? '') === $room && !empty($r['owner_id'])) {
            foreach ($users as $u) {
                if ($u['id'] === $r['owner_id']) {
                    $om = $mk($u); $om['is_owner'] = true;
                    array_unshift($members, $om);
                    break;
                }
            }
            break;
        }
    }
    echo json_encode(['members' => $members]);
}

// 搜索房间内消息（微信式：关键词 + 类型 + 发送人 + 起止日期）
function handle_search() {
    require_login();
    $room = $_GET['room'] ?? 'lobby';
    chat_room_guard($room);
    $q = trim((string)($_GET['q'] ?? ''));
    $type = trim((string)($_GET['type'] ?? 'all'));
    $sender = trim((string)($_GET['sender'] ?? ''));
    $from = trim((string)($_GET['from'] ?? ''));
    $to = trim((string)($_GET['to'] ?? ''));
    $hasFilter = ($q !== '' || $type !== '' && $type !== 'all' || $sender !== '' || $from !== '' || $to !== '');
    if (!$hasFilter) { echo json_encode(['messages' => [], 'total' => 0]); return; }
    $allowedTypes = ['all', 'text', 'image', 'file', 'voice', 'redpacket', 'poll'];
    if (!in_array($type, $allowedTypes, true)) $type = 'all';
    $messages = read_json('messages.json');
    $result = [];
    foreach ($messages as $m) {
        if (($m['room'] ?? '') !== $room) continue;
        if (!empty($m['recalled'])) continue;
        $mt = $m['type'] ?? 'text';
        if ($type === 'text' && !in_array($mt, ['text', 'system', 'solitaire', 'poke'], true)) continue;
        if (in_array($type, ['image', 'file', 'voice', 'redpacket', 'poll'], true) && $mt !== $type) continue;
        if ($sender !== '' && (string)($m['user_id'] ?? '') !== $sender) continue;
        $day = substr((string)($m['time'] ?? ''), 0, 10);
        if ($from !== '' && $day !== '' && $day < $from) continue;
        if ($to !== '' && $day !== '' && $day > $to) continue;
        if ($q !== '') {
            $hay = (string)($m['content'] ?? '') . ' ' . (string)($m['name'] ?? '') . ' ' . (string)($m['file_name'] ?? '');
            if (mb_stripos($hay, $q) === false) continue;
        }
        $result[] = $m;
    }
    $total = count($result);
    $result = array_slice($result, -150);
    echo json_encode(['messages' => $result, 'total' => $total, 'server_time' => time()], JSON_UNESCAPED_UNICODE);
}

// 拉取某房间的群公告（任何登录用户）
function handle_notice() {
    $room = $_GET['room'] ?? 'lobby';
    chat_room_guard($room);
    $notices = read_json('notices.json');
    foreach ($notices as $n) {
        if (($n['room_id'] ?? '') === $room) {
            echo json_encode(['notice' => $n]);
            return;
        }
    }
    echo json_encode(['notice' => null]);
}

// 撤回消息：本人 2 分钟内可撤回；管理员/版主可撤回任意消息
function handle_recall() {
    require_login();
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $msg_id = trim($input['id'] ?? '');
    if ($msg_id === '') { echo json_encode(['error' => '消息 ID 无效']); return; }

    $messages = read_json('messages.json');
    $target = null;
    foreach ($messages as &$m) {
        if (($m['id'] ?? '') === $msg_id) { $target = &$m; break; }
    }
    if (!$target) { echo json_encode(['error' => '消息不存在']); return; }

    $user = $_SESSION['user'];
    $is_self = (($target['user_id'] ?? '') === ($user['id'] ?? ''));
    $is_admin = (($user['role'] ?? ROLE_USER) <= ROLE_MOD);

    if (!$is_self && !$is_admin) {
        echo json_encode(['error' => '只能撤回自己发送的消息']);
        return;
    }
    if ($is_self && !$is_admin) {
        $ts = intval($target['timestamp'] ?? 0);
        if (time() - $ts > 120) { // 2 分钟
            echo json_encode(['error' => '消息已超过 2 分钟，无法撤回']);
            return;
        }
    }
    if (($target['type'] ?? '') === 'system') {
        echo json_encode(['error' => '系统消息不可撤回']);
        return;
    }

    $target['recalled'] = true;
    $target['content'] = '';
    $target['recalled_by'] = $user['name'];
    write_json('messages.json', $messages);
    echo json_encode(['success' => true, 'id' => $msg_id]);
    unset($target);
}

// 转发图片/语音/文件到其它房间：把 uploads/images/voice/files 里的实体文件复制到目标目录，
// 然后按 handle_send 一样的流程在目标房间落一条新消息。
function handle_forward() {
    require_login();
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $msg_id = trim((string)($input['msg_id'] ?? ''));
    $to_room = trim((string)($input['room'] ?? ''));
    if ($msg_id === '' || $to_room === '') { echo json_encode(['error' => '参数缺失']); return; }

    $messages = read_json('messages.json');
    $src = null;
    foreach ($messages as $m) {
        if (($m['id'] ?? '') === $msg_id) { $src = $m; break; }
    }
    if (!$src) { echo json_encode(['error' => '原消息不存在']); return; }
    if (!in_array($src['type'] ?? '', ['image','voice','file'], true)) {
        echo json_encode(['error' => '此类型不支持转发（请用文字/表情直接重发）']);
        return;
    }
    if (!empty($src['recalled'])) { echo json_encode(['error' => '原消息已撤回']); return; }

    // 定位源文件目录
    $type = $src['type'];
    $srcDir = ($type === 'image') ? CHAT_IMG_DIR : (($type === 'voice') ? VOICE_DIR : (__DIR__ . '/../uploads/files'));
    if (!is_dir($srcDir)) mkdir($srcDir, 0755, true);
    $name = basename((string)($src['content'] ?? ''));
    if ($name === '') { echo json_encode(['error' => '原消息内容缺失']); return; }
    $srcPath = $srcDir . '/' . $name;
    if (!is_file($srcPath)) { echo json_encode(['error' => '原文件已不存在（可能已被清理）']); return; }

    // 复制到目标目录（同名）；如果重名则加时间戳后缀
    $newName = $name;
    $dstPath = $srcDir . '/' . $newName;
    if (file_exists($dstPath)) {
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $stem = pathinfo($name, PATHINFO_FILENAME);
        $newName = $stem . '_' . date('His') . ($ext ? '.' . $ext : '');
        $dstPath = $srcDir . '/' . $newName;
    }
    if (!@copy($srcPath, $dstPath)) { echo json_encode(['error' => '复制文件失败']); return; }

    // 落新消息到目标房间
    $user = $_SESSION['user'];
    $forwardMeta = '↪ 转发自 ' . ($src['name'] ?? '匿名') . '：';
    $new = [
        'id'        => uniqid('m_', true),
        'room'      => $to_room,
        'user_id'   => $user['id'],
        'name'      => $user['name'],
        'avatar'    => $user['avatar'] ?? '',
        'role'      => $user['role'] ?? ROLE_USER,
        'type'      => $type,
        'content'   => $newName,
        'duration'  => $src['duration'] ?? '',
        'size'      => $src['size'] ?? '',
        'time'      => date('H:i'),
        'timestamp' => time(),
        'forwarded' => true,
        'forward_tag' => $forwardMeta,
    ];
    $messages[] = $new;
    write_json('messages.json', $messages);
    echo json_encode(['success' => true, 'id' => $new['id'], 'new_name' => $newName, 'room' => $to_room]);
}

// 在线心跳：记录用户最近活跃时间，用于判断在线状态
function handle_heartbeat() {
    require_login();
    $user = $_SESSION['user'];
    $online = read_json('online.json');
    $online[$user['id']] = [
        'name' => $user['name'],
        'avatar' => $user['avatar'] ?? '',
        'ts' => time()
    ];
    // 清理 5 分钟以上无心跳的会话（视为离线）
    $cut = time() - 300;
    foreach ($online as $k => $v) {
        if (($v['ts'] ?? 0) < $cut) unset($online[$k]);
    }
    write_json('online.json', $online);
    echo json_encode(['success' => true, 'server_time' => time()]);
}

// 在线用户列表（返回 5 分钟内心跳过的用户 id 列表）
function handle_online_list() {
    require_login();
    $online = read_json('online.json');
    $cut = time() - 300;
    $ids = [];
    foreach ($online as $uid => $v) {
        if (($v['ts'] ?? 0) >= $cut) $ids[] = $uid;
    }
    echo json_encode(['online' => $ids, 'server_time' => time()]);
}

// 全局搜索消息（跨所有房间，按内容、昵称、房间名匹配）
function handle_search_global() {
    require_login();
    $q = trim($_GET['q'] ?? '');
    if (mb_strlen($q) < 1) { echo json_encode(['messages' => []]); return; }
    $messages = read_json('messages.json');
    $rooms = read_json('rooms.json');
    $room_map = [];
    foreach ($rooms as $r) $room_map[$r['id'] ?? ''] = $r['name'] ?? $r['id'] ?? '';
    $result = [];
    foreach ($messages as $m) {
        $content = $m['content'] ?? '';
        $name = $m['name'] ?? '';
        if (mb_stripos($content, $q) !== false || mb_stripos($name, $q) !== false) {
            $copy = $m;
            $copy['room_name'] = $room_map[$m['room'] ?? ''] ?? $m['room'] ?? '';
            $result[] = $copy;
        }
    }
    $result = array_slice($result, -100);
    echo json_encode(['messages' => $result, 'server_time' => time()]);
}

// ====== 已读回执 ======
// 上报：user 在本房间已读到时间戳 ts 的消息
function handle_read() {
    require_login();
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $room = $input['room'] ?? 'lobby';
    chat_room_guard($room);
    $ts = intval($input['ts'] ?? 0);
    if ($ts <= 0) { echo json_encode(['success' => true]); return; }
    $uid = $_SESSION['user']['id'];
    $reads = read_json('reads.json');
    if (!isset($reads[$room])) $reads[$room] = [];
    if ($ts > ($reads[$room][$uid] ?? 0)) $reads[$room][$uid] = $ts;
    write_json('reads.json', $reads);
    echo json_encode(['success' => true]);
}

// ====== 正在输入 ======
function handle_typing() {
    require_login();
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $room = $input['room'] ?? 'lobby';
    chat_room_guard($room);
    $on = intval($input['on'] ?? 0);
    $uid = $_SESSION['user']['id'];
    $typing = read_json('typing.json');
    if (!isset($typing[$room])) $typing[$room] = [];
    if ($on) {
        $typing[$room][$uid] = time() + 4; // 4 秒有效期，前端需持续上报
    } else {
        unset($typing[$room][$uid]);
    }
    write_json('typing.json', $typing);
    echo json_encode(['success' => true]);
}
function handle_typing_list() {
    require_login();
    $room = $_GET['room'] ?? 'lobby';
    chat_room_guard($room);
    $typing = read_json('typing.json');
    $now = time();
    $out = [];
    foreach (($typing[$room] ?? []) as $uid => $exp) {
        if ($exp >= $now && $uid !== $_SESSION['user']['id']) $out[] = $uid;
    }
    echo json_encode(['typing' => $out, 'server_time' => $now]);
}

// 写入系统消息（群管理操作通知：禁言 / 移出 / 解除等）
function append_system_msg($room, $content) {
    $messages = read_json('messages.json');
    $new_msg = [
        'id' => 'sys_' . uniqid(),
        'user_id' => 'system',
        'name' => '系统',
        'avatar' => '',
        'role' => 0,
        'room' => $room,
        'type' => 'system',
        'content' => $content,
        'duration' => 0,
        'time' => date('Y-m-d H:i:s'),
        'timestamp' => time()
    ];
    $messages[] = $new_msg;
    if ($room !== 'lobby') {
        $room_msgs = array_filter($messages, function ($m) use ($room) { return $m['room'] === $room; });
        if (count($room_msgs) > 100) {
            $keep = array_slice($room_msgs, -100);
            $keep_keys = [];
            foreach ($keep as $k) $keep_keys[$k['id']] = true;
            $messages = array_values(array_filter($messages, function ($m) use ($room, $keep_keys) {
                return $m['room'] !== $room || isset($keep_keys[$m['id']]);
            }));
        }
    } elseif (count($messages) > 2000) {
        $messages = array_slice($messages, -2000);
    }
    write_json('messages.json', $messages);
}

// ====== 群管理：禁言 / 移出 ======
// 禁言：minutes>0 临时禁言；minutes=0 永久；minutes<0 解除
function handle_mute() {
    require_login();
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $room = trim($input['room'] ?? '');
    $uid  = trim($input['uid'] ?? '');
    $minutes = intval($input['minutes'] ?? 0);
    if ($room === '' || $uid === '') { echo json_encode(['error' => '参数缺失']); return; }
    if (!can_manage_room($room)) { echo json_encode(['error' => '仅管理员或群主可操作']); return; }
    if ($uid === $_SESSION['user']['id']) { echo json_encode(['error' => '不能对自己操作']); return; }
    // 不能禁言管理员及以上
    $target = get_user('id', $uid);
    if ($target && ($target['role'] ?? ROLE_USER) <= ROLE_ADMIN) {
        echo json_encode(['error' => '不能禁言管理员']); return;
    }
    $mutes = read_json('mutes.json');
    if (!isset($mutes[$room])) $mutes[$room] = [];
    if ($minutes < 0) {
        unset($mutes[$room][$uid]);
    } else if ($minutes === 0) {
        $mutes[$room][$uid] = PHP_INT_MAX; // 永久
    } else {
        $mutes[$room][$uid] = time() + $minutes * 60;
    }
    write_json('mutes.json', $mutes);
    $tname = $target['name'] ?? $uid;
    if ($minutes < 0) append_system_msg($room, "已解除 {$tname} 的禁言");
    else if ($minutes === 0) append_system_msg($room, "{$tname} 已被永久禁言");
    else append_system_msg($room, "{$tname} 已被禁言 {$minutes} 分钟");
    echo json_encode(['success' => true, 'message' => $minutes < 0 ? '已解除禁言' : '已禁言']);
}

// 是否有权管理该房间：管理员及以上，或该房间的群主
function can_manage_room($room) {
    $role = $_SESSION['user']['role'] ?? ROLE_USER;
    if ($role <= ROLE_ADMIN) return true; // 超管/管理
    $rooms = read_json('rooms.json');
    foreach ($rooms as $r) {
        if (($r['id'] ?? '') === $room && ($r['owner_id'] ?? '') === ($_SESSION['user']['id'] ?? '')) return true;
    }
    return false;
}

// 移出房间：封禁该房间发言权限 30 天（公开房间无"加入列表"，以禁言封禁替代）
function handle_kick() {
    require_login();
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $room = trim($input['room'] ?? '');
    $uid  = trim($input['uid'] ?? '');
    if ($room === '' || $room === 'lobby' || $uid === '') { echo json_encode(['error' => '不能移出大厅']); return; }
    if ($uid === $_SESSION['user']['id']) { echo json_encode(['error' => '不能移出自己']); return; }
    if (!can_manage_room($room)) { echo json_encode(['error' => '仅管理员或群主可操作']); return; }
    $target = get_user('id', $uid);
    if ($target && ($target['role'] ?? ROLE_USER) <= ROLE_ADMIN) {
        echo json_encode(['error' => '不能移出管理员']); return;
    }
    $mutes = read_json('mutes.json');
    if (!isset($mutes[$room])) $mutes[$room] = [];
    $mutes[$room][$uid] = time() + 30 * 86400;
    write_json('mutes.json', $mutes);
    append_system_msg($room, ($target['name'] ?? $uid) . " 已被移出房间（30 天内无法在此房间发言）");
    echo json_encode(['success' => true, 'message' => '已将该成员移出房间（30 天内无法发言）']);
}