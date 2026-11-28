<?php
/**
 * AI / 开发者 数据同步端点（秘密通道）
 * ----------------------------------------
 * 用途：供站长（含 AI 助手）在「已在本机部署并可直连本服务」的前提下，
 * 不经过邮件验证码申请流程，直接用密钥拉取 / 写回全站 JSON 数据，用于更新或同步本地数据。
 *
 * 鉴权（时间戳 + HMAC 签名，算法与密钥管理见 includes/sync_auth.php）：
 *   密钥（种子）不再写死：首次使用时自动生成并写入 config/sync_config.php，90 天自动轮换。
 *   调用方每次请求带两个请求头，请求里不出现种子本体：
 *     X-Sync-Timestamp: <Unix 秒>
 *     X-Sync-Key:       hex(HMAC-SHA256(种子, 规范串))
 *     规范串 = 时间戳 \n 方法 \n 路径 \n sha256(请求体)
 *   服务端校验时间戳偏差 ≤ 300 秒、签名恒时间比对，并保证同一签名只被接受一次（防重放）。
 *   签名可用 tools/lw-sync-key.bat 现算，不必手工拼串。
 *   另外支持把同一套签名放进查询参数（?ts=&sig=），方便直接在浏览器地址栏打开；
 *   这类链接同样是 5 分钟内有效且只能用一次。
 *
 * 接口：
 *   GET  /api/ai_sync.php                → 返回全站完整备份 JSON（等同「导出完整备份」）
 *   POST /api/ai_sync.php                → 用请求体中的 { 表名: [记录,...] } 全量覆盖写回 data/ 各 JSON 表
 *
 * GET 查询参数（全部可选，组合使用）：
 *   ?tables=a,b,c    只拉取指定表（不传 = 全部表）
 *   ?stats=1         只返回统计摘要，不返回表数据（体检/巡检用）
 *   ?media=1         附带媒体文件清单（uploads/ 与 data/qzone_media/ 的路径+大小+时间）
 *   ?media_limit=N   媒体清单条数上限（默认 2000，最大 20000）
 *   ?since=YYYY-MM-DD 只返回 created_at 不早于该日期的记录（增量同步）
 *   ?pretty=1        美化输出（默认紧凑，体积约为美化版的 40%）
 *
 * POST 查询参数：
 *   ?mode=merge      按 id 合并写回（保留本地独有记录），默认 mode=replace 全量覆盖
 *   ?dry=1           只校验不落盘（演练）
 *
 * 注意事项：
 *   - POST 到 /api/ 下受 WAF 的 Referer 空校验影响：非 XHR 且无 CSRF 的 POST 会被 403 拦截。
 *     因此本端点的写回请求必须带请求头：X-Requested-With: XMLHttpRequest（见下方用法示例）。
 *   - 请求体单次上限 2MB（网关统一限制），数据较大时可分表多次写回。
 *   - 本端点不校验登录会话，完全以签名种子为准；请勿在公网暴露或泄露种子。
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/sync_auth.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

// ---------- 读取请求并校验签名 ----------
// php://input 只安全读取一次，这里读出来后一路复用（验证签名与写回用的是同一份内容）
$method = $_SERVER['REQUEST_METHOD'];
$rawBody = ($method === 'POST') ? (string)file_get_contents('php://input') : '';
$reqPath = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);

$auth = sync_verify_request($method, $reqPath, $rawBody);
if (!$auth['ok']) {
    http_response_code($auth['code']);
    echo json_encode(['success' => false, 'message' => $auth['message']], JSON_UNESCAPED_UNICODE);
    exit;
}

$fs = getFS();
$dataDir = __DIR__ . '/../data';

/* ── 查询参数解析 ─────────────────────────────────────────────────────── */
$qTables = trim((string)($_GET['tables'] ?? ''));
$qStats  = (string)($_GET['stats'] ?? '') === '1';
$qMedia  = (string)($_GET['media'] ?? '') === '1';
$qPretty = (string)($_GET['pretty'] ?? '') === '1';
$qSince  = trim((string)($_GET['since'] ?? ''));
$mediaLimit = (int)($_GET['media_limit'] ?? 2000);
if ($mediaLimit < 1) { $mediaLimit = 2000; }
if ($mediaLimit > 20000) { $mediaLimit = 20000; }
if ($qSince !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}/', $qSince)) { $qSince = ''; }

/** 媒体清单：uploads/ 与 data/qzone_media/ 下所有文件的路径+大小+修改时间 */
$collectMedia = function (string $rootDir, string $prefix, int $limit) use (&$collectMedia): array {
    $out = [];
    if (!is_dir($rootDir)) { return $out; }
    $it = @scandir($rootDir);
    if ($it === false) { return $out; }
    foreach ($it as $name) {
        if ($name === '.' || $name === '..') { continue; }
        $full = $rootDir . '/' . $name;
        if (is_dir($full)) {
            if (count($out) >= $limit) { break; }
            $out = array_merge($out, $collectMedia($full, $prefix . $name . '/', $limit - count($out)));
        } else {
            $out[] = [
                'path' => $prefix . $name,
                'size' => (int)@filesize($full),
                'mtime' => (int)@filemtime($full),
            ];
            if (count($out) >= $limit) { break; }
        }
    }
    return $out;
};

if ($method === 'GET') {
    // ---------- 拉取全站数据 ----------
    $wanted = [];
    if ($qTables !== '') {
        foreach (preg_split('/[\s,]+/', $qTables) as $t) {
            $t = trim($t);
            if ($t !== '' && preg_match('/^[A-Za-z0-9_]{1,64}$/', $t)) { $wanted[] = $t; }
        }
    }

    $backup = [];
    $stats = [];
    $totalRows = 0;
    $files = glob($dataDir . '/*.json') ?: [];
    sort($files);
    foreach ($files as $path) {
        $name = basename($path, '.json');
        if ($wanted && !in_array($name, $wanted, true)) { continue; }
        $rows = $fs->getAll($name);
        if (!is_array($rows)) { $rows = []; }
        // 增量过滤：只保留 created_at 不早于 since 的记录
        if ($qSince !== '') {
            $kept = [];
            foreach ($rows as $r) {
                $ca = is_array($r) ? (string)($r['created_at'] ?? '') : '';
                if ($ca === '' || strtotime($ca) >= strtotime($qSince)) { $kept[] = $r; }
            }
            $rows = $kept;
        }
        $backup[$name] = $rows;
        $n = count($rows);
        $totalRows += $n;
        $stats[$name] = ['rows' => $n, 'bytes' => (int)@filesize($path)];
    }

    // 指定了表但磁盘上没有的表，显式回一个空数组，避免调用方误判"表被删了"
    if ($wanted) {
        foreach ($wanted as $t) {
            if (!array_key_exists($t, $backup)) {
                $backup[$t] = [];
                $stats[$t] = ['rows' => 0, 'bytes' => 0];
            }
        }
    }

    $meta = [
        'app' => 'love_wall',
        'exported_at' => date('Y-m-d H:i:s'),
        'version' => 2,
        'generator' => 'ai_sync_pull',
        'site_name' => defined('SITE_NAME') ? SITE_NAME : '',
        'canonical_host' => defined('CANONICAL_HOST') ? CANONICAL_HOST : '',
        'total_tables' => count($backup),
        'total_rows' => $totalRows,
        'since' => $qSince,
    ];

    if ($qStats) {
        // 只要摘要：巡检 / 比对用，体积极小
        $backup = ['_meta' => $meta, '_stats' => $stats];
    } else {
        if ($qMedia) {
            $media = [];
            $media = array_merge($media, $collectMedia(__DIR__ . '/../uploads', 'uploads/', $mediaLimit));
            $media = array_merge($media, $collectMedia($dataDir . '/qzone_media', 'data/qzone_media/', $mediaLimit - count($media)));
            $meta['media_count'] = count($media);
            $meta['media_bytes'] = array_sum(array_map(function ($m) { return (int)$m['size']; }, $media));
            $backup['_media'] = $media;
        }
        $backup['_meta'] = $meta;
        $backup['_stats'] = $stats;
    }

    $flags = $qPretty
        ? (JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        : (JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    echo json_encode($backup, $flags);
    exit;
}

if ($method === 'POST') {
    // ---------- 写回全站数据（全量覆盖单表）----------
    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => '请求体需为合法的 JSON 对象'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 保护白名单：严禁覆盖 `_meta` 与系统运行时文件。
    // 运行时 / 会话态表必须列在这里 —— 它们的「当前值」才是有效值，用几天前的备份
    // 覆盖会造成线上事故：remember_tokens / password_reset_tokens 被替换 → 用户莫名掉线、
    // 重置链接失效；rate_limits / waf_rate_limits 被回滚 → 限流计数器倒退，等于给刷量开口子。
    $protected = [
        '_meta',
        'illegal_access_logs',
        'waf_rate_limits', 'waf_rate_limits.alt', 'waf_logs',
        'rate_limits',
        'online_users',
        'remember_tokens', 'password_reset_tokens', 'password_reset_codes',
        'ai_logs', 'operation_logs',
    ];
    $written = 0;
    $failed = [];
    $mode = ((string)($_GET['mode'] ?? 'replace')) === 'merge' ? 'merge' : 'replace';
    $dry = (string)($_GET['dry'] ?? '') === '1';

    foreach ($payload as $table => $records) {
        if (!is_string($table) || $table === '') {
            continue;
        }
        // 表名仅允许 字母/数字/下划线，杜绝路径穿越
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $table)) {
            $failed[] = $table;
            continue;
        }
        if (in_array($table, $protected, true)) {
            $failed[] = $table;
            continue;
        }
        $records = is_array($records) ? array_values($records) : [];

        /* merge 模式：按 id 合并，远端同 id 覆盖，本地独有的记录保留。
           用于"只想更新部分表/部分记录"的增量同步，不会像 replace 那样把本地其余记录抹掉。 */
        if ($mode === 'merge') {
            $local = $fs->getAll($table);
            $local = is_array($local) ? array_values($local) : [];
            $byId = [];
            foreach ($local as $i => $rec) {
                if (is_array($rec) && isset($rec['id'])) { $byId[(string)$rec['id']] = $i; }
            }
            $merged = $local;
            foreach ($records as $rec) {
                if (is_array($rec) && isset($rec['id']) && isset($byId[(string)$rec['id']])) {
                    $merged[$byId[(string)$rec['id']]] = $rec;
                } else {
                    $merged[] = $rec;
                }
            }
            $records = $merged;
        }

        if ($dry) {
            $written++;
            continue;
        }
        if ($fs->write($table, $records)) {
            $written++;
        } else {
            $failed[] = $table;
        }
    }

    // 记录本次同步
    if (function_exists('logOperation') && !$dry) {
        logOperation(0, 'ai_sync', 'ai_data_sync', 'table', (string)$written, 'AI 数据同步端点写回 ' . $written . ' 张表（' . $mode . '）');
    }

    if ($failed) {
        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => $dry ? '演练完成（未落盘）' : '写回完成',
            'data' => ['written' => $written, 'failed' => $failed, 'mode' => $mode, 'dry' => $dry ? 1 : 0],
        ], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode([
            'success' => true,
            'message' => $dry ? '演练完成（未落盘）' : '写回完成',
            'data' => ['written' => $written, 'failed' => [], 'mode' => $mode, 'dry' => $dry ? 1 : 0],
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => '仅支持 GET / POST'], JSON_UNESCAPED_UNICODE);