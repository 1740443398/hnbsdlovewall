<?php
/* 配置取值的安全包装。
 *
 * constants.php 会在 cfg_registry.php 之前被加载的场景下运行
 * （例如某些工具脚本直接 require constants.php），
 * 所以这里不能假定 lwCfg 一定存在 —— 有就用，没有就退回默认值。
 *
 * 这个函数让「后台改配置」能立刻影响常量，而不用改 code。
 */
if (!function_exists('lwCfgStrSafe')) {
    /** 取字符串配置；lwCfg 不可用时退回默认值。 */
    function lwCfgStrSafe($key, $default) {
        if (!function_exists('lwCfg')) {
            return (string)$default;
        }
        try {
            $v = lwCfg($key, $default);
            return ($v === null || $v === '') ? (string)$default : (string)$v;
        } catch (Throwable $e) {
            return (string)$default;
        }
    }
}

if (!function_exists('lwCfgIntSafe')) {
    function lwCfgIntSafe($key, $default) {
        if (!function_exists('lwCfg')) {
            return (int)$default;
        }
        try {
            $v = lwCfg($key, $default);
            return is_numeric($v) ? (int)$v : (int)$default;
        } catch (Throwable $e) {
            return (int)$default;
        }
    }
}

define('SITE_NAME', lwCfgStrSafe('site_name', '淮南北师大实验中学高中部校园交流墙'));
// 预期访问域名白名单：浏览器地址栏域名必须在此名单内才视为本平台，否则可能被 DNS 劫持/仿冒站
// 线上主站 https://hnbsd.dpdns.org，另放行本地开发 127.0.0.1 / localhost（含各端口）
// 注意：必须定义在 SITE_URL 之前 —— SITE_URL 要用它做 Host 头校验。
define('EXPECTED_HOSTS', ['hnbsd.dpdns.org', 'www.hnbsd.dpdns.org', '127.0.0.1', 'localhost']);
define('CANONICAL_HOST', 'hnbsd.dpdns.org');

$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
             (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ||
             (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443) ? 'https' : 'http';

// Host 头完全由客户端控制，直接拿它拼 SITE_URL 就是典型的 Host 头注入：
// 攻击者伪造 Host 后，找回密码邮件里的链接、canonical / og:url / sitemap 里的地址
// 都会指向他的域名（密码重置劫持 + 搜索引擎污染）。
// 因此只信任白名单内的 Host（比对前先剥掉端口，本地开发是 localhost:8899 这种），
// 不在名单内一律回退到线上主域，绝不把外部输入写进绝对链接。
$__host     = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
$__hostOnly = preg_replace('/:\d+$/', '', $__host);
if ($__hostOnly === '' || !in_array($__hostOnly, array_map('strtolower', EXPECTED_HOSTS), true)) {
    $__host = CANONICAL_HOST;
}
define('SITE_URL', $protocol . '://' . $__host);
unset($__host, $__hostOnly);
define('BASE_PATH', __DIR__ . '/..');
define('UPLOAD_DIR', BASE_PATH . '/uploads');
define('UPLOAD_IMAGES_DIR', UPLOAD_DIR . '/images');
define('MAX_UPLOAD_SIZE', 10 * 1024 * 1024);
define('MAX_SINGLE_IMAGE_SIZE', lwCfgIntSafe('max_single_image_mb', 5) * 1024 * 1024);
define('DAILY_UPLOAD_LIMIT', 50 * 1024 * 1024);
define('POST_COOLDOWN', 300);
define('POST_LIMIT_SHORT', 5);
define('SESSION_LIFETIME', lwCfgIntSafe('session_lifetime_hours', 24) * 3600);
define('COOKIE_REMEMBER_DAYS', lwCfgIntSafe('remember_days', 15));
define('BCRYPT_COST', 10);
define('TWOFA_LOCKOUT_ATTEMPTS', lwCfgIntSafe('twofa_lockout_attempts', 5));   // 后台可配
define('TWOFA_LOCKOUT_MINUTES', lwCfgIntSafe('twofa_lockout_minutes', 10));
define('SUPER_ADMIN_QQ', 'admin');
define('SUPER_ADMIN_NICKNAME', '站长');
define('ITEMS_PER_PAGE', lwCfgIntSafe('items_per_page', 20));

// 游客模式：未注册访客可浏览的动态条数上限，其余功能需注册账号
/* 游客模式可浏览的动态条数。
 *
 * 【3 → 5 的取值考虑】
 * 3 条太少：新访客打开首页只看到 3 个卡片，下半截空着，
 * 观感像「这站没什么内容」。5 条能填满一屏多一点，
 * 既显得站点活跃，又保留足够的注册动机。
 *
 * 注意：这个值同时影响 index.php 的 SSR 首屏、api/posts/list.php、
 * api/app_bootstrap.php 和 topic.php / u.php 的截断，改一处即全站生效。
 */
define('GUEST_VISIBLE_POSTS', lwCfgIntSafe('guest_visible_posts', 20));   // 后台可配


// （EXPECTED_HOSTS 已在文件开头定义，SITE_URL 的 Host 头校验需要它）

// GitHub 开源仓库地址
define('GITHUB_REPO_URL', 'https://github.com/1740443398/hnbsdlovewall');
define('GITHUB_REPO_NAME', 'hnbsdlovewall');

// 站长/开发者公开账号 QQ（用于欢迎邮件中的身份担保，从 users 表动态读取其真实信息）
define('DEV_QQ', '1740443398');

/* 站点对外公布的官方联系邮箱。
 *
 * 这是「站内信箱」地址，不是外部 QQ 邮箱：
 *   · 站内用户直接站内投递，即时到达，后台可审计；
 *   · 不依赖某个注册账号能否登录，站长换号 / 账号异常都不影响它收信；
 *   · 任何页面需要留邮箱（条款、FAQ、封禁页、邮件模板、页脚）统一用它，
 *     不要在代码里散写 @qq.com 之类的地址。
 * 信箱列表在后台「邮箱中心 → 站点配置 → 站点官方信箱」维护。
 */
define('SITE_CONTACT_EMAIL', '1740443398@bsd.dpdns.org');
define('DEV_EMAIL', SITE_CONTACT_EMAIL);

// ── 站点档案（线上版 / 比赛演示版的差异开关）────────────────────────────────
// 差异全部声明在 config/site_profile.php 这一个数据文件里（各站自行维护、
// 同步时有意排除），代码里只判断下面这些常量，不再出现「两份各自分叉的代码」。
// 说明与新增方式见 config/site_profile.php 顶部注释。
$_lwProfileFile = __DIR__ . '/site_profile.php';
$_lwProfile = is_file($_lwProfileFile) ? (array) require $_lwProfileFile : [];

// 新生验证题：注册时须答对一道校情题。线上 true / 比赛版 false。
define('LW_REGISTER_GATE', !empty($_lwProfile['register_gate']));

unset($_lwProfile, $_lwProfileFile);