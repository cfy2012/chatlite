<?php
/**
 * ChatLite 开放 API 令牌管理（仅登录会话可用，令牌只在创建时明文显示一次）
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$me = $_SESSION['user']['id'];
$role = $_SESSION['user']['role'] ?? ROLE_USER;
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) $input = $_POST;

function tok_out($t) {
    return [
        'id' => $t['id'] ?? '',
        'name' => $t['name'] ?? '',
        'prefix' => $t['prefix'] ?? '',
        'scopes' => $t['scopes'] ?? [],
        'created_at' => $t['created_at'] ?? '',
        'last_used_at' => $t['last_used_at'] ?? '',
        'revoked' => !empty($t['revoked']),
    ];
}
function tok_err($m, $code = 400) { http_response_code($code); echo json_encode(['error' => $m]); exit; }

switch ($action) {
    case 'list': {
        $out = [];
        foreach (read_json('api_tokens.json') as $t) {
            if (($t['user_id'] ?? '') !== $me) continue;
            $out[] = tok_out($t);
        }
        echo json_encode(['tokens' => $out]);
        break;
    }
    case 'create': {
        $name = trim((string)($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 30) tok_err('令牌名称需为 1~30 个字符');
        $rawScopes = $input['scopes'] ?? ['read'];
        if (!is_array($rawScopes)) $rawScopes = [$rawScopes];
        $scopes = [];
        foreach (['read', 'write'] as $sc) if (in_array($sc, $rawScopes, true)) $scopes[] = $sc;
        if (!$scopes) tok_err('至少选择一个权限范围（read / write）');
        $tokens = read_json('api_tokens.json');
        $active = 0;
        foreach ($tokens as $t) if (($t['user_id'] ?? '') === $me && empty($t['revoked'])) $active++;
        if ($active >= 10) tok_err('最多同时保留 10 个有效令牌，请先撤销不用的');
        $token = 'cl_' . bin2hex(random_bytes(24));
        $item = [
            'id' => 'tok_' . bin2hex(random_bytes(5)),
            'user_id' => $me,
            'name' => $name,
            'prefix' => substr($token, 0, 11) . '…',
            'token_hash' => hash('sha256', $token),
            'scopes' => $scopes,
            'created_at' => date('Y-m-d H:i:s'),
            'last_used_at' => '',
            'revoked' => false,
        ];
        $tokens[] = $item;
        write_json('api_tokens.json', $tokens);
        echo json_encode(['success' => true, 'token' => $token, 'info' => tok_out($item)]);
        break;
    }
    case 'revoke': {
        $id = trim((string)($input['id'] ?? ''));
        if ($id === '') tok_err('缺少令牌 ID');
        $tokens = read_json('api_tokens.json');
        $found = false;
        foreach ($tokens as &$t) {
            if (($t['id'] ?? '') === $id && (($t['user_id'] ?? '') === $me || $role <= ROLE_ADMIN)) {
                $t['revoked'] = true; $found = true; break;
            }
        }
        unset($t);
        if (!$found) tok_err('令牌不存在或无权操作', 404);
        write_json('api_tokens.json', $tokens);
        echo json_encode(['success' => true]);
        break;
    }
    default:
        tok_err('未知操作');
}