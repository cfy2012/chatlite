<?php
/**
 * 联机对战 API - 邀请/接受/同步/走子/认输
 * data/games.json 游戏房间
 * 同步机制：双方轮询 get（JSON 文件存储下的轻量方案）
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    case 'invite':       game_invite(); break;      // 发起对战邀请
    case 'accept':       game_accept(); break;      // 同意邀请（开始对局）
    case 'decline':      game_decline(); break;     // 拒绝邀请
    case 'list_invites': list_invites(); break;     // 我收到的待接受邀请
    case 'list_active':  list_active(); break;      // 我参与中的对局
    case 'get':          game_get(); break;         // 拉取房间状态（双方轮询）
    case 'move':         game_move(); break;        // 走子
    case 'resign':       game_resign(); break;      // 认输
    default:             echo json_encode(['error' => '未知操作']); break;
}

function me() { return $_SESSION['user']; }

// 新建初始棋盘
function new_board($type) {
    if ($type === 'reversi') {
        $b = array_fill(0, 8, array_fill(0, 8, 0));
        $b[3][3] = 1; $b[4][4] = 1; $b[3][4] = 2; $b[4][3] = 2;
        return $b;
    }
    if ($type === 'chess') {
        // 8x8：[r][c] = {p: 棋子字符, c: 'w'|'b'} 或 null
        $back = ['r','n','b','q','k','b','n','r'];
        $b = array_fill(0, 8, array_fill(0, 8, null));
        for ($c = 0; $c < 8; $c++) {
            $b[0][$c] = ['p' => $back[$c], 'c' => 'b'];
            $b[1][$c] = ['p' => 'p', 'c' => 'b'];
            $b[6][$c] = ['p' => 'p', 'c' => 'w'];
            $b[7][$c] = ['p' => $back[$c], 'c' => 'w'];
        }
        return $b;
    }
    // 默认五子棋：15x15
    return array_fill(0, 15, array_fill(0, 15, 0));
}

// 判断棋子颜色（用于 chess）
function chess_color($board, $r, $c) {
    return $board[$r][$c] ? $board[$r][$c]['c'] : null;
}

// chess 走子生成（基础版，不含王车易位/吃过路兵/升变，但含"送王过滤"和将死判定）
function chess_moves($board, $r, $c) {
    $p = $board[$r][$c];
    if (!$p) return [];
    $moves = [];
    $add = function($tr, $tc) use (&$moves, $board, $p) {
        if ($tr < 0 || $tr >= 8 || $tc < 0 || $tc >= 8) return;
        $t = $board[$tr][$tc];
        if ($t && $t['c'] === $p['c']) return;
        $moves[] = ['r' => $tr, 'c' => $tc];
    };
    $slide = function($dirs) use (&$moves, $board, $r, $c, $p) {
        foreach ($dirs as $d) {
            $rr = $r + $d[0]; $cc = $c + $d[1];
            while ($rr >= 0 && $rr < 8 && $cc >= 0 && $cc < 8) {
                $t = $board[$rr][$cc];
                if (!$t) { $moves[] = ['r' => $rr, 'c' => $cc]; }
                else { if ($t['c'] !== $p['c']) $moves[] = ['r' => $rr, 'c' => $cc]; break; }
                $rr += $d[0]; $cc += $d[1];
            }
        }
    };
    $dirs8 = [[-1,-1],[-1,0],[-1,1],[0,-1],[0,1],[1,-1],[1,0],[1,1]];
    $dirsR = [[-1,0],[1,0],[0,-1],[0,1]];
    $dirsB = [[-1,-1],[-1,1],[1,-1],[1,1]];
    $knight = [[-2,-1],[-2,1],[-1,-2],[-1,2],[1,-2],[1,2],[2,-1],[2,1]];
    switch ($p['p']) {
        case 'p': {
            $dir = $p['c'] === 'w' ? -1 : 1;
            $start = $p['c'] === 'w' ? 6 : 1;
            $promoR = $p['c'] === 'w' ? 0 : 7;
            if (!$board[$r + $dir][$c]) {
                $moves[] = ['r' => $r + $dir, 'c' => $c, 'promo' => ($r + $dir === $promoR)];
            }
            if ($r === $start && !$board[$r + $dir][$c] && !$board[$r + 2 * $dir][$c]) {
                $moves[] = ['r' => $r + 2 * $dir, 'c' => $c];
            }
            foreach ([[$r + $dir, $c - 1], [$r + $dir, $c + 1]] as $sq) {
                $rr = $sq[0]; $cc = $sq[1];
                if ($rr >= 0 && $rr < 8 && $cc >= 0 && $cc < 8 && $board[$rr][$cc] && $board[$rr][$cc]['c'] !== $p['c']) {
                    $moves[] = ['r' => $rr, 'c' => $cc, 'promo' => ($rr === $promoR)];
                }
            }
            break;
        }
        case 'n': foreach ($knight as $d) $add($r + $d[0], $c + $d[1]); break;
        case 'b': $slide($dirsB); break;
        case 'r': $slide($dirsR); break;
        case 'q': $slide($dirs8); break;
        case 'k': foreach ($dirs8 as $d) $add($r + $d[0], $c + $d[1]); break;
    }
    // 过滤送王走法
    $filtered = [];
    foreach ($moves as $m) {
        $cap = $board[$m['r']][$m['c']];
        $board[$m['r']][$m['c']] = $board[$r][$c];
        $board[$r][$c] = null;
        if (!chess_in_check($board, $p['c'])) $filtered[] = $m;
        $board[$r][$c] = $board[$m['r']][$m['c']];
        $board[$m['r']][$m['c']] = $cap;
    }
    return $filtered;
}

function chess_find_king($board, $color) {
    for ($r = 0; $r < 8; $r++) for ($c = 0; $c < 8; $c++) {
        $p = $board[$r][$c];
        if ($p && $p['p'] === 'k' && $p['c'] === $color) return ['r' => $r, 'c' => $c];
    }
    return null;
}

function chess_in_check($board, $color) {
    $k = chess_find_king($board, $color);
    if (!$k) return true;
    $opp = $color === 'w' ? 'b' : 'w';
    for ($r = 0; $r < 8; $r++) for ($c = 0; $c < 8; $c++) {
        $p = $board[$r][$c];
        if (!$p || $p['c'] !== $opp) continue;
        $ms = chess_attack_squares($board, $r, $c);
        foreach ($ms as $m) if ($m['r'] === $k['r'] && $m['c'] === $k['c']) return true;
    }
    return false;
}

// 是否有任何合法走子
function chess_has_move($board, $color) {
    for ($r = 0; $r < 8; $r++) for ($c = 0; $c < 8; $c++) {
        $p = $board[$r][$c];
        if ($p && $p['c'] === $color && count(chess_moves($board, $r, $c))) return true;
    }
    return false;
}

// 不带"送王过滤"的原始攻击范围（用于 in_check 计算，避免递归）
function chess_attack_squares($board, $r, $c) {
    $p = $board[$r][$c];
    if (!$p) return [];
    $moves = [];
    $dirs8 = [[-1,-1],[-1,0],[-1,1],[0,-1],[0,1],[1,-1],[1,0],[1,1]];
    $dirsR = [[-1,0],[1,0],[0,-1],[0,1]];
    $dirsB = [[-1,-1],[-1,1],[1,-1],[1,1]];
    $knight = [[-2,-1],[-2,1],[-1,-2],[-1,2],[1,-2],[1,2],[2,-1],[2,1]];
    switch ($p['p']) {
        case 'p': {
            $dir = $p['c'] === 'w' ? -1 : 1;
            foreach ([[$r + $dir, $c - 1], [$r + $dir, $c + 1]] as $sq) {
                $rr = $sq[0]; $cc = $sq[1];
                if ($rr >= 0 && $rr < 8 && $cc >= 0 && $cc < 8) $moves[] = ['r' => $rr, 'c' => $cc];
            }
            break;
        }
        case 'n': foreach ($knight as $d) if ($r+$d[0]>=0 && $r+$d[0]<8 && $c+$d[1]>=0 && $c+$d[1]<8) $moves[] = ['r'=>$r+$d[0],'c'=>$c+$d[1]]; break;
        case 'b': foreach ($dirsB as $d) { $rr=$r+$d[0]; $cc=$c+$d[1]; while ($rr>=0 && $rr<8 && $cc>=0 && $cc<8) { $moves[] = ['r'=>$rr,'c'=>$cc]; $rr+=$d[0]; $cc+=$d[1]; } } break;
        case 'r': foreach ($dirsR as $d) { $rr=$r+$d[0]; $cc=$c+$d[1]; while ($rr>=0 && $rr<8 && $cc>=0 && $cc<8) { $moves[] = ['r'=>$rr,'c'=>$cc]; $rr+=$d[0]; $cc+=$d[1]; } } break;
        case 'q': foreach ($dirs8 as $d) { $rr=$r+$d[0]; $cc=$c+$d[1]; while ($rr>=0 && $rr<8 && $cc>=0 && $cc<8) { $moves[] = ['r'=>$rr,'c'=>$cc]; $rr+=$d[0]; $cc+=$d[1]; } } break;
        case 'k': foreach ($dirs8 as $d) if ($r+$d[0]>=0 && $r+$d[0]<8 && $c+$d[1]>=0 && $c+$d[1]<8) $moves[] = ['r'=>$r+$d[0],'c'=>$c+$d[1]]; break;
    }
    return $moves;
}

// 发起对战邀请
function game_invite() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $to = trim($input['to'] ?? '');
    $type = in_array($input['type'] ?? '', ['gomoku', 'reversi', 'chess', 'survival']) ? $input['type'] : 'gomoku';
    $user = me();
    if ($to === '' || $to === $user['id']) { echo json_encode(['error' => '无效对手']); return; }
    // 不能同时有多个等待中的邀请
    $games = read_json('games.json');
    foreach ($games as $g) {
        if ($g['status'] === 'waiting' && in_array($user['id'], [$g['p0'], $g['p1']])) {
            echo json_encode(['error' => '你有一笔待接受的对战邀请，先处理它']); return;
        }
    }
    $gameId = 'g_' . uniqid();
    $entry = [
        'id' => $gameId,
        'type' => $type,
        'p0' => $user['id'],        // 发起者（先手）
        'p0_name' => $user['name'],
        'p1' => $to,
        'p1_name' => '',
        'status' => 'waiting',
        'turn' => 0,                 // 0=p0, 1=p1
        'winner' => null,
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s')
    ];
    if ($type === 'survival') {
        // 废墟生存：共享同一个联机世界（无需棋盘），用随机房间号便于识别
        $entry['survival_room'] = substr(md5($gameId), 0, 6);
    } else {
        $entry['board'] = new_board($type);
    }
    $games[] = $entry;
    write_json('games.json', $games);
    echo json_encode(['success' => true, 'game_id' => $gameId]);
}

// 同意邀请
function game_accept() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id = trim($input['id'] ?? '');
    $user = me();
    $games = read_json('games.json');
    foreach ($games as &$g) {
        if ($g['id'] === $id && $g['p1'] === $user['id'] && $g['status'] === 'waiting') {
            $g['status'] = 'active';
            $g['p1_name'] = $user['name'];
            $g['updated_at'] = date('Y-m-d H:i:s');
            write_json('games.json', $games);
            echo json_encode(['success' => true, 'game' => $g]);
            return;
        }
    }
    echo json_encode(['error' => '邀请不存在或已处理']);
}

// 拒绝邀请
function game_decline() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id = trim($input['id'] ?? '');
    $user = me();
    $games = read_json('games.json');
    $new = [];
    foreach ($games as $g) {
        if ($g['id'] === $id && $g['p1'] === $user['id'] && $g['status'] === 'waiting') continue;
        $new[] = $g;
    }
    write_json('games.json', $new);
    echo json_encode(['success' => true]);
}

// 我收到的待接受邀请
function list_invites() {
    $user = me();
    $games = read_json('games.json');
    $out = [];
    foreach ($games as $g) {
        if ($g['status'] === 'waiting' && $g['p1'] === $user['id']) {
            $out[] = ['id' => $g['id'], 'type' => $g['type'], 'from' => $g['p0'], 'from_name' => $g['p0_name']];
        }
    }
    echo json_encode(['invites' => $out]);
}

// 我参与中的对局
function list_active() {
    $user = me();
    $games = read_json('games.json');
    $out = [];
    foreach ($games as $g) {
        if ($g['status'] === 'active' && ($g['p0'] === $user['id'] || $g['p1'] === $user['id'])) {
            $out[] = ['id' => $g['id'], 'type' => $g['type'], 'turn' => $g['turn']];
        }
    }
    echo json_encode(['active' => $out]);
}

// 拉取房间状态
function game_get() {
    $id = trim($_GET['id'] ?? '');
    $user = me();
    $games = read_json('games.json');
    foreach ($games as $g) {
        if ($g['id'] === $id && ($g['p0'] === $user['id'] || $g['p1'] === $user['id'])) {
            echo json_encode(['game' => $g]);
            return;
        }
    }
    echo json_encode(['error' => '对局不存在']);
}

// 走子（需校验轮到谁）
function game_move() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id = trim($input['id'] ?? '');
    $r = intval($input['r'] ?? -1);
    $c = intval($input['c'] ?? -1);
    $user = me();
    $games = read_json('games.json');
    foreach ($games as &$g) {
        if ($g['id'] !== $id) continue;
        if ($g['status'] !== 'active') { echo json_encode(['error' => '对局未开始或已结束']); return; }
        $me_idx = ($g['p0'] === $user['id']) ? 0 : 1;
        if ($me_idx !== $g['turn']) { echo json_encode(['error' => '还没轮到你']); return; }
        // 校验落子合法性
        $board = $g['board'];
        if ($r < 0 || $c < 0) { echo json_encode(['error' => '非法位置']); return; }
        if ($g['type'] === 'gomoku') {
            if ($r >= 15 || $c >= 15 || $board[$r][$c] !== 0) { echo json_encode(['error' => '非法落子']); return; }
            $board[$r][$c] = $g['turn'] + 1; // 1=黑(p0), 2=白(p1)
            if (check_gomoku_win($board, $r, $c, $g['turn'] + 1)) $g['winner'] = $g['turn'];
        } elseif ($g['type'] === 'chess') {
            if ($r < 0 || $r >= 8 || $c < 0 || $c >= 8) { echo json_encode(['error' => '非法位置']); return; }
            $fr = intval($input['from_r'] ?? -1);
            $fc = intval($input['from_c'] ?? -1);
            if ($fr < 0 || $fr >= 8 || $fc < 0 || $fc >= 8) { echo json_encode(['error' => '请用选择+落子两步操作']); return; }
            $me_color = ($me_idx === 0) ? 'w' : 'b';
            $pc = $board[$fr][$fc];
            if (!$pc || $pc['c'] !== $me_color) { echo json_encode(['error' => '请先选中己方棋子']); return; }
            $legal = chess_moves($board, $fr, $fc);
            $match = null;
            foreach ($legal as $lm) if ($lm['r'] === $r && $lm['c'] === $c) { $match = $lm; break; }
            if (!$match) { echo json_encode(['error' => '非法走子']); return; }
            // 应用走子（含兵升变 → 默认升后）
            $cap = $board[$r][$c];
            $movedPiece = $board[$fr][$fc];
            $board[$r][$c] = $movedPiece;
            $board[$fr][$fc] = null;
            if (!empty($match['promo'])) {
                $board[$r][$c]['p'] = 'q'; // 默认升后
            }
            // 将死/逼和判定
            $oppColor = $me_color === 'w' ? 'b' : 'w';
            if (chess_in_check($board, $oppColor)) {
                if (!chess_has_move($board, $oppColor)) {
                    $g['winner'] = $me_idx; // 将死
                }
            } else {
                if (!chess_has_move($board, $oppColor)) {
                    $g['winner'] = -1; // 逼和（无子可走）
                }
            }
        } else { // reversi
            if ($r >= 8 || $c >= 8) { echo json_encode(['error' => '非法落子']); return; }
            $color = $g['turn'] + 1;
            $flips = reversi_flips($board, $r, $c, $color);
            if (!count($flips)) { echo json_encode(['error' => '该位置无效']); return; }
            $board[$r][$c] = $color;
            foreach ($flips as $f) $board[$f[0]][$f[1]] = $color;
            // 简单终局：无合法落子且无空位
            $empty = 0;
            foreach ($board as $row) foreach ($row as $v) if ($v === 0) $empty++;
            if ($empty === 0) $g['winner'] = -1; // 平局
        }
        $g['board'] = $board;
        $g['turn'] = $g['turn'] === 0 ? 1 : 0;
        $g['updated_at'] = date('Y-m-d H:i:s');
        write_json('games.json', $games);
        echo json_encode(['success' => true, 'game' => $g]);
        return;
    }
    echo json_encode(['error' => '对局不存在']);
}

// 认输
function game_resign() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id = trim($input['id'] ?? '');
    $user = me();
    $games = read_json('games.json');
    foreach ($games as &$g) {
        if ($g['id'] !== $id || ($g['p0'] !== $user['id'] && $g['p1'] !== $user['id'])) continue;
        if ($g['status'] !== 'active') { echo json_encode(['error' => '对局已结束']); return; }
        $g['status'] = 'finished';
        $g['winner'] = ($g['p0'] === $user['id']) ? 1 : 0;
        $g['updated_at'] = date('Y-m-d H:i:s');
        write_json('games.json', $games);
        echo json_encode(['success' => true]);
        return;
    }
    echo json_encode(['error' => '对局不存在']);
}

function check_gomoku_win($b, $r, $c, $v) {
    $dirs = [[1,0],[0,1],[1,1],[1,-1]];
    foreach ($dirs as $d) {
        $cnt = 1;
        for ($s = 1; $s < 5; $s++) { $rr = $r + $d[1]*$s; $cc = $c + $d[0]*$s; if ($rr<0||$rr>=15||$cc<0||$cc>=15||$b[$rr][$cc] !== $v) break; $cnt++; }
        for ($s = 1; $s < 5; $s++) { $rr = $r - $d[1]*$s; $cc = $c - $d[0]*$s; if ($rr<0||$rr>=15||$cc<0||$cc>=15||$b[$rr][$cc] !== $v) break; $cnt++; }
        if ($cnt >= 5) return true;
    }
    return false;
}

function reversi_flips($b, $r, $c, $color) {
    if ($b[$r][$c] !== 0) return [];
    $opp = $color === 1 ? 2 : 1;
    $flips = [];
    $dirs = [[-1,-1],[-1,0],[-1,1],[0,-1],[0,1],[1,-1],[1,0],[1,1]];
    foreach ($dirs as $d) {
        $line = [];
        $rr = $r + $d[0]; $cc = $c + $d[1];
        while ($rr>=0 && $rr<8 && $cc>=0 && $cc<8 && $b[$rr][$cc] === $opp) { $line[] = [$rr,$cc]; $rr += $d[0]; $cc += $d[1]; }
        if ($rr>=0 && $rr<8 && $cc>=0 && $cc<8 && $b[$rr][$cc] === $color && count($line)) $flips = array_merge($flips, $line);
    }
    return $flips;
}
