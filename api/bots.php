<?php
/**
 * ChatLite 服务器 AI 机器人配置 API（OpenAI 兼容接口）
 * 动作：get / save
 * 算力走服主自己配置的 API 端点或本地模型，不占 ChatLite 服务器。
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$uid = $_SESSION['user']['id'];
$role = $_SESSION['user']['role'] ?? ROLE_USER;
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) $input = $_POST;

function bot_err($msg, $code = 400) { http_response_code($code); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit; }
function bot_all() { $b = read_json('bots.json'); return is_array($b) ? $b : []; }

switch ($action) {
    case 'get': {
        $sid = trim((string)($_GET['server_id'] ?? $input['server_id'] ?? ''));
        $srv = chatlite_server_find($sid);
        if (!$srv) bot_err('服务器不存在', 404);
        if (!chatlite_user_can_manage_server($srv, $uid, $role)) bot_err('仅服主或管理员可查看 AI 配置', 403);
        $all = bot_all();
        $b = $all[$sid] ?? null;
        if (!$b) {
            echo json_encode(['bot' => null], JSON_UNESCAPED_UNICODE); exit;
        }
        $key = (string)($b['api_key'] ?? '');
        unset($b['api_key']);
        $b['api_key_set'] = $key !== '';
        $b['api_key_hint'] = $key !== '' ? (substr($key, 0, 3) . '…' . substr($key, -4)) : '';
        echo json_encode(['bot' => $b], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'save': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') bot_err('请使用 POST', 405);
        $sid = trim((string)($input['server_id'] ?? ''));
        $srv = chatlite_server_find($sid);
        if (!$srv) bot_err('服务器不存在', 404);
        if (!chatlite_user_can_manage_server($srv, $uid, $role)) bot_err('仅服主或管理员可配置 AI 机器人', 403);
        $endpoint = trim((string)($input['endpoint'] ?? ''));
        $model = trim((string)($input['model'] ?? ''));
        $trigger = trim((string)($input['trigger'] ?? 'AI:'));
        $system = trim((string)($input['system'] ?? ''));
        $enabled = !empty($input['enabled']);
        if ($enabled && !preg_match('#^https?://[^\s]+$#i', $endpoint)) bot_err('请填写有效的 OpenAI 兼容接口地址（http/https）');
        if (mb_strlen($endpoint) > 300) bot_err('接口地址过长');
        if (mb_strlen($model) > 60) $model = mb_substr($model, 0, 60);
        if ($trigger === '') $trigger = 'AI:';
        if (mb_strlen($trigger) > 12) bot_err('触发词不能超过 12 个字符');
        if (mb_strlen($system) > 300) $system = mb_substr($system, 0, 300);
        $all = bot_all();
        $old = $all[$sid] ?? [];
        $key = trim((string)($input['api_key'] ?? ''));
        if ($key === '' && !empty($input['keep_key'])) $key = $old['api_key'] ?? '';
        if (mb_strlen($key) > 200) bot_err('API Key 过长');
        $all[$sid] = [
            'server_id' => $sid, 'enabled' => $enabled, 'endpoint' => $endpoint, 'model' => $model,
            'api_key' => $key, 'trigger' => $trigger, 'system' => $system,
            'updated_at' => date('Y-m-d H:i:s'), 'updated_by' => $uid,
        ];
        write_json('bots.json', $all);
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        break;
    }
    default:
        bot_err('未知操作');
}