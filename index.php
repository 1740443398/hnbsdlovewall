<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/site_footer.php';
/* 空间动态横滑条要用到 lwQzoneHomeStrip()；
   单独 require 而不是靠 function_exists 兜底 ——
   否则依赖缺失时首页会「静默不显示」，排查起来很难。 */
require_once __DIR__ . '/includes/qzone_sync.php';

$fs = getFS();

$maintenanceMode = function_exists('lwCfgBool')
    ? lwCfgBool('maintenance_mode', false)
    : (getSetting('maintenance_mode', '0') == '1');
$maintenanceMsg = function_exists('lwCfg')
    ? (string)lwCfg('maintenance_message', '网站正在维护中，请稍后再来。')
    : getSetting('maintenance_message', '网站正在维护中，请稍后再来。');
if ($maintenanceMode) {
    $user = getCurrentUser();
    $isAdmin = $user && in_array($user['role'], ['admin', 'super_admin']);
    if (!$isAdmin) {
        require_once __DIR__ . '/pages/maintenance.php';
        exit();
    }
}

// 已登录用户正常访问；游客模式（未注册先逛逛）可浏览受限内容；其余跳登录页
$user = requireLoginOrGuest();
if ($user) {
    $user = checkBanned($user);
}
$isGuest = ($user === null);
// 记录本次访问（总访问量 + 该用户访问次数）
/* 统一走新版统计（includes/visit_stats.php）：它按「访客×天」落行，
       看板卡片与下方明细读的是同一份数据，不会再出现「卡片 0、明细 39」的错位。
       旧 trackVisit 只在极端情况下（模块缺失）兜底。 */
    if (function_exists('lwVisitTrack')) { lwVisitTrack($user); } else { trackVisit($user); }
$isSponsor = false;
if ($user && isset($user['qq'])) {
    $sponsors = $fs->read('sponsors');
    $sponsorQQs = array_column($sponsors, 'qq');
    $isSponsor = in_array($user['qq'], $sponsorQQs);
}
$bannedMsg = '';
if ($user && $user['is_banned']) {
    $bannedMsg = '账号已被封禁：' . ($user['ban_reason'] ?? '');
    if ($user['ban_until']) {
        $bannedMsg .= '（解封时间：' . $user['ban_until'] . '）';
    }
}

$announcement = getSetting('announcement', '');
$siteName = getSetting('site_name', '淮南北师大实验中学高中部校园交流墙');

$categories = [
    ['key' => 'lost_found', 'name' => t('cat.lost_found')],
    ['key' => 'study_help', 'name' => t('cat.study_help')],
    ['key' => 'social_chat', 'name' => t('cat.social_chat')],
    ['key' => 'confession', 'name' => t('cat.confession')],
    ['key' => 'school_info', 'name' => t('cat.school_info')],
    ['key' => 'other', 'name' => t('cat.other')],
];
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($LANG_CODE) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<?php require_once __DIR__ . '/includes/pwa_head.php'; ?>
<?php
/* =====================================================================
 * 两个小文件内联 —— 每个省一次「2 秒起步」的请求
 * =====================================================================
 * ssr-cards.css  1.3 KB  首屏 SSR 卡片样式，只有首页用
 * anti_hijack.js 1.6 KB  反劫持检测，必须最早执行
 *
 * 加起来 3 KB，而主机上任何额外请求都固定 2 秒。
 * 内联后少 2 个请求，且 anti_hijack 执行得更早（不用等下载）。
 * ===================================================================== */
$__ssrCss = __DIR__ . '/assets/css/ssr-cards.css';
if (is_file($__ssrCss)) {
    echo '<style>' . file_get_contents($__ssrCss) . '</style>' . "\n";
}
$__ahJs = __DIR__ . '/assets/js/anti_hijack.min.js';
if (!is_file($__ahJs)) {
    $__ahJs = __DIR__ . '/assets/js/anti_hijack.js';
}
if (is_file($__ahJs)) {
    echo '<script>' . file_get_contents($__ahJs) . '</script>' . "\n";
}
?>
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title><?= htmlspecialchars($siteName) ?></title>
    <?php require __DIR__ . '/includes/seo_meta.php'; ?>
    <meta name="description" content="<?= htmlspecialchars(t('site.meta_desc')) ?>">
    <style>
    .lw-checkin{flex:0 0 auto;display:inline-flex;align-items:center;gap:5px;padding:7px 12px;border-radius:999px;border:1px solid var(--border,#dfe4ea);background:var(--card-bg,#fff);color:var(--text-secondary,#4a5568);font-size:.82rem;cursor:pointer;white-space:nowrap;transition:all .15s}
    .lw-checkin:hover{border-color:var(--primary);color:var(--primary)}
    .lw-checkin.done{background:rgba(46,139,87,.10);border-color:rgba(46,139,87,.3);color:#2E8B57;font-weight:600}
    .hs-wrap{position:relative;flex:1}
    .hs-wrap .search-input{width:100%}
    .hs-suggest{position:absolute;left:0;right:0;top:calc(100% + 6px);background:var(--card-bg,#fff);border:1px solid var(--border,#dfe4ea);border-radius:10px;box-shadow:0 10px 28px rgba(0,0,0,.12);overflow:hidden;z-index:60;display:none}
    .hs-item{display:block;padding:9px 12px;font-size:.85rem;color:var(--text);text-decoration:none;border-bottom:1px solid var(--border-light,#edf1f5);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .hs-item:last-child{border-bottom:none}
    .hs-item:hover,.hs-item.is-sel{background:rgba(47,91,154,.08)}
    .hs-empty{padding:10px 12px;font-size:.82rem;color:var(--text-muted,#a0aec0)}
    .hs-cat{display:inline-block;font-size:11px;padding:0 6px;margin-right:6px;border-radius:5px;background:rgba(47,91,154,.10);color:var(--primary,#2F5B9A);vertical-align:1px}
    </style>
    <?php if (!empty($__bundleOffForPage)): ?>
    <link rel="stylesheet" href="<?= asset_url('/assets/css/style.css') ?>?v=<?= asset_ver('/assets/css/style.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('/assets/css/enhancements.css') ?>?v=<?= asset_ver('/assets/css/enhancements.css') ?>">
    <?php endif; ?>
    <script>
        const SITE_URL = '<?= SITE_URL ?>';
        const IS_LOGGED_IN = <?= $user ? 'true' : 'false' ?>;
        const USER_DATA = <?= $user ? json_encode(['id' => $user['id'], 'qq' => $user['qq'], 'uuid' => $user['uuid'] ?? '', 'nickname' => $user['nickname'], 'avatar' => $user['avatar'], 'role' => $user['role']], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) : 'null' ?>;
        const CSRF_TOKEN = '<?= generateCSRFToken() ?>';
        const IS_SPONSOR = <?= $isSponsor ? 'true' : 'false' ?>;
        const IS_GUEST = <?= $isGuest ? 'true' : 'false' ?>;
        const GUEST_VISIBLE_POSTS = <?= (int) GUEST_VISIBLE_POSTS ?>;
        const GUEST_BLOCKED_MSG = <?= json_encode(t('guest.blocked_detail'), JSON_UNESCAPED_UNICODE) ?>;
        const PAGE_LANG = '<?= $LANG_CODE ?>';
        const LANG_DICT = <?= json_encode($LANG, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    </script>
<style>
/* 空间动态卡片：复用 .post-card 结构，让它在信息流里就是一条普通帖子。 */
.qz-post-card .post-card-images img { width: 100%; height: auto; max-height: 68vh; object-fit: contain; border-radius: 10px; display: block; }
.qz-post-card .post-card-images { margin: 6px 0 8px; }
.qz-av { display: inline-flex; align-items: center; justify-content: center; border-radius: 50%;
         background: linear-gradient(135deg, #3B6FB6, #58A8D6); color: #fff; font-size: .72rem; font-weight: 600; }
.qz-badge { font-size: .66rem; font-weight: 500; color: var(--text-muted); background: var(--bg-secondary);
            border-radius: 999px; padding: 1px 6px; margin-left: 4px; vertical-align: 1px; }
</style>
</head>
<body>
    <a class="skip-to-content" href="#main-content">跳到主内容</a>
    <?php if ($bannedMsg): ?>
    <div class="ban-banner">
        <div class="container">
            <span class="ban-text"><?= htmlspecialchars($bannedMsg) ?></span>
        </div>
    </div>
    <?php endif; ?>

    <?php require __DIR__ . '/includes/site_header.php'; ?>

    <?php require __DIR__ . '/includes/ai_widget.php'; ?>

    <?php if ($isGuest): ?>
    <div class="guest-bar">
        <div class="container">
            <span class="guest-bar-text">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                <?= t('guest.banner') ?><span class="guest-bar-limit">（前 <?= (int) GUEST_VISIBLE_POSTS ?> 条）</span>
            </span>
            <a href="<?= SITE_URL ?>/pages/register.php" class="guest-bar-btn"><?= t('guest.register_cta') ?></a>
        </div>
    </div>
    <?php endif; ?>

    <?php
    /* 站内抽奖入口：有「进行中」的抽奖时在首页顶部给一条横幅，点进去参与 */
    $__lotteryActive = [];
    if (is_file(__DIR__ . '/includes/lottery.php')) {
        require_once __DIR__ . '/includes/lottery.php';
        foreach (lwLotteryAll() as $__l) {
            if (($__l['status'] ?? '') === 'open' && strtotime((string)($__l['draw_at'] ?? '')) > time()) {
                $__lotteryActive[] = $__l;
            }
        }
    }
    ?>
    <?php if ($__lotteryActive): $__firstLot = $__lotteryActive[0]; ?>
    <div class="lottery-banner">
        <div class="container">
            <a href="/pages/lottery.php?id=<?= (int) $__firstLot['id'] ?>">
                🎁 抽奖进行中：<?= htmlspecialchars((string) $__firstLot['title']) ?>
                <span class="lottery-banner-prize">奖品：<?= htmlspecialchars((string) $__firstLot['prize']) ?> × <?= (int) $__firstLot['prize_count'] ?></span>
                <span class="lottery-banner-go">去参与 →</span>
            </a>
        </div>
    </div>
    <style>
    .lottery-banner { background: linear-gradient(90deg, rgba(47,91,154,.10), rgba(47,91,154,.04)); border-bottom: 1px solid var(--border); }
    .lottery-banner a { display: flex; align-items: center; gap: 10px; padding: 9px 0; font-size: 13.5px; font-weight: 600; color: var(--primary); text-decoration: none; }
    .lottery-banner-prize { font-weight: 400; color: var(--text-muted); font-size: 12.5px; }
    .lottery-banner-go { margin-left: auto; font-size: 12.5px; }
    @media (max-width: 640px) {
      .lottery-banner-prize { display: none; }
      /* 整行链接触控目标 ≥44px（公共 a11y-touch.css 未覆盖此类） */
      .lottery-banner a { min-height: 44px; align-items: center; }
      .lottery-banner a:active { opacity: .7; }
    }
    @media (prefers-reduced-motion: reduce) { .lottery-banner a { transition: none !important; } }
    </style>
    <?php endif; ?>

    <?php if ($announcement): ?>
    <div class="announcement-bar">
        <div class="container">
            <div class="announcement-scroll">
                <span><?= htmlspecialchars($announcement) ?></span>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <main id="main-content" class="site-main">
        <div class="container">
            <div class="content-wrapper">
                <div class="main-content">
                    <?php if (!$isGuest): ?>
                    <div class="feed-sticky">
                    <div class="feed-toolbar">
                        <form class="search-box" action="/pages/search.php" method="get" style="display:flex;gap:6px">
                            <div class="hs-wrap">
                                <input type="search" id="searchInput" name="q" placeholder="<?= t('home.search_ph') ?>" class="search-input" autocomplete="off">
                                <div class="hs-suggest" id="hsSuggest"></div>
                            </div>
                            <button type="button" class="lw-checkin" id="lwCheckin" title="每日签到">📅 <span id="lwCheckinText">签到</span></button>
                            <button class="btn-icon" type="submit" id="searchBtn" aria-label="<?= t('home.search_aria') ?>">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><line x1="16.5" y1="16.5" x2="21" y2="21"/></svg>
                            </button>
                        </form>
                        <div class="sort-tabs">
                            <button class="sort-tab active" data-sort="latest"><?= t('home.latest') ?></button>
                            <button class="sort-tab" data-sort="hot"><?= t('home.hot') ?></button>
                            <button class="sort-tab" data-sort="following" title="只看我关注的人">关注</button>
                            <a class="sort-tab" href="<?= SITE_URL ?>/pages/ranking.php"><?= t('rank.page_title') ?></a>
                            <a class="sort-tab sort-tab-room" href="<?= SITE_URL ?>/pages/room.php" title="进入公共聊天室">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                                聊天室
                            </a>
                        </div>
                    </div>

                    <div class="category-filters">
                        <button class="cat-filter active" data-cat="all"><?= t('home.all') ?></button>
                        <?php foreach ($categories as $cat): ?>
                        <button class="cat-filter" data-cat="<?= $cat['key'] ?>"><?= htmlspecialchars($cat['name']) ?></button>
                        <?php endforeach; ?>
                    </div>
                    </div><!-- /.feed-sticky：手机端吸顶，桌面端 display:contents 等于不存在 -->
                    <?php endif; ?>

                    <div class="posts-container" id="postsContainer">
                        <?php
                        /*
                         * 首屏服务端预渲染。
                         *
                         * 为什么需要：帖子列表本来是 JS 异步拉的，首屏先出骨架、
                         * 等 /api/posts/list.php 回来才填内容 —— 移动端上就是
                         * 「白屏 1~2 秒，然后突然刷出一堆卡片」。
                         *
                         * 这里先由 PHP 直出前 N 条（结构刻意与 main.js 的
                         * createPostCard 保持一致，但只保留静态部分），
                         * JS 拉到数据后会用同一套结构整体替换，用户感知不到。
                         *
                         * 只做「能立刻看到内容」这件事：不渲染交互按钮的初期状态，
                         * 避免和 JS 的双重绑定打架。
                         */
                        // 首屏直出的卡片数。游客给 GUEST_VISIBLE_POSTS（10），
        // 登录用户给 8 —— 反正 JS 会继续加载后面的，首屏多几条观感更好。
        $ssrLimit = $isGuest ? GUEST_VISIBLE_POSTS : 8;
                        $ssrPosts = $fs->read('posts');
                        // 只取公开可见的，按时间倒序
                        $ssrPosts = array_values(array_filter($ssrPosts, function ($it) {
                            return ($it['status'] ?? 'published') === 'published'
                                && ($it['visibility'] ?? 'public') === 'public';
                        }));
                        usort($ssrPosts, function ($a, $b) {
                            return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
                        });
                        $ssrPosts = array_slice($ssrPosts, 0, $ssrLimit);
                        $ssrUsers = [];
                        foreach ($fs->read('users') as $u) {
                            $ssrUsers[(int)$u['id']] = $u;
                        }
                        foreach ($ssrPosts as $sp):
                            $au = $ssrUsers[(int)($sp['user_id'] ?? 0)] ?? null;
                            $nick = $sp['is_anonymous'] ? '匿名同学' : ($au['nickname'] ?? '同学');
                            $avatar = $sp['is_anonymous'] ? '/assets/images/default-avatar.svg' : ($au['avatar'] ?? '/assets/images/default-avatar.svg');
                            $title = trim((string)($sp['title'] ?? ''));
                            $body = trim((string)($sp['content'] ?? ''));
                            if (mb_strlen($body) > 120) {
                                $body = mb_substr($body, 0, 120) . '…';
                            }
                        ?>
                        <div class="post-card ssr-card" data-post-id="<?= (int)$sp['id'] ?>">
                            <div class="post-card-author">
                                <span class="lw-av" style="--lw-av:32px;width:32px;height:32px;position:relative;display:inline-flex;align-items:center;justify-content:center;border-radius:50%">
                                    <img src="<?= htmlspecialchars($avatar) ?>" class="lw-av-img" width="28" height="28" alt="" loading="lazy" decoding="async" onerror="this.src='/assets/images/default-avatar.svg'">
                                </span>
                                <span class="post-card-author-name"><?= htmlspecialchars($nick) ?></span>
                                <span class="post-card-time"><?= htmlspecialchars((string)($sp['created_at'] ?? '')) ?></span>
                            </div>
                            <?php if ($title !== ''): ?>
                            <h3 class="post-card-title" style="font-size:1.05rem;margin-bottom:8px;"><?= htmlspecialchars($title) ?></h3>
                            <?php endif; ?>
                            <div class="post-card-content"><?= nl2br(htmlspecialchars($body)) ?></div>
                            <div class="post-card-actions" aria-hidden="true">
                                <span class="ssr-stat">♡ <?= (int)($sp['likes'] ?? 0) ?></span>
                                <span class="ssr-stat">评论 <?= (int)($sp['comments'] ?? 0) ?></span>
                                <?php $vc = (int)($sp['views'] ?? 0); if ($vc > 0): ?>
                                <span class="ssr-stat">阅读 <?= $vc ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <div class="loading-skeleton" style="display:none">
                            <div class="skeleton-item"></div>
                            <div class="skeleton-item"></div>
                            <div class="skeleton-item"></div>
                        </div>
                    </div>

                    <?php if ($isGuest): ?>
                    <div class="guest-cta">
                        <div class="guest-cta-title"><?= t('guest.cta_title') ?></div>
                        <p class="guest-cta-desc"><?= t('guest.cta_desc') ?></p>
                        <div class="guest-cta-actions">
                            <a href="<?= SITE_URL ?>/pages/register.php" class="btn btn-primary"><?= t('guest.register_cta') ?></a>
                            <a href="<?= SITE_URL ?>/pages/login.php" class="btn btn-outline"><?= t('nav.login') ?></a>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="load-more" id="loadMore" style="display:none">
                        <button class="btn btn-outline" id="loadMoreBtn"><?= t('home.load_more') ?></button>
                    </div>
                    <div class="no-more" id="noMore" style="display:none">
                        <span><?= t('home.no_more') ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <aside class="sidebar">
                    <div class="sidebar-track" id="sidebarTrack">
                    <div class="widget widget-rules">
                        <h3><?= t('sidebar.rules') ?></h3>
                        <div class="widget-content rules-preview">
                            <ul>
                                <li><?= t('sidebar.rules.i1') ?></li>
                                <li><?= t('sidebar.rules.i2') ?></li>
                                <li><?= t('sidebar.rules.i3') ?></li>
                                <li><?= t('sidebar.rules.i4') ?></li>
                            </ul>
                        </div>
                    </div>
                    <div class="widget">
                        <h3><?= t('sidebar.links') ?></h3>
                        <div class="widget-content">
                            <a href="<?= $isGuest ? SITE_URL . '/pages/register.php' : '/pages/post.php' ?>"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" style="vertical-align:middle;margin-right:4px"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" fill="none" stroke="currentColor" stroke-width="2"/><polyline points="14 2 14 8 20 8" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 18v-6m0 0-2 2m2-2 2 2" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg><?= t('sidebar.post') ?></a>
                            <a href="/pages/tools.php">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" style="vertical-align:middle;margin-right:4px"><circle cx="12" cy="12" r="3" fill="currentColor"/><path d="M12 2v4m0 12v4M2 12h4m12 0h4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="1.5" opacity="0.5"/></svg>
                                <?= t('nav.tools') ?>
                            </a>
                            <?php if ($isGuest): ?>
                            <a href="<?= SITE_URL ?>/pages/register.php"><?= t('guest.register_cta') ?></a>
                            <a href="<?= SITE_URL ?>/pages/login.php"><?= t('nav.login') ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="widget widget-weekly">
            <h3>🔥 本周活跃榜</h3>
            <div class="widget-content">
                <?php
                $__wTop = [];
                try {
                    $__posts = getFS()->read('posts');
                    $__users = [];
                    foreach ((array) getFS()->read('users') as $__u) { $__users[(int) ($__u['id'] ?? 0)] = $__u; }
                    $__count = function (int $win) use ($__posts) {
                        $c = []; $from = $win > 0 ? time() - $win * 86400 : 0;
                        foreach ((array) $__posts as $__p) {
                            if (!is_array($__p) || !empty($__p['is_deleted'])) { continue; }
                            if (($__p['status'] ?? '') !== 'published') { continue; }
                            $ts = strtotime((string) ($__p['created_at'] ?? '')) ?: 0;
                            if ($ts < $from) { continue; }
                            $uid = (int) ($__p['user_id'] ?? 0);
                            if ($uid > 0) { $c[$uid] = ($c[$uid] ?? 0) + 1; }
                        }
                        return $c;
                    };
                    $__cnt = $__count(7); $__label = '近 7 天';
                    if (!$__cnt) { $__cnt = $__count(30); $__label = '近 30 天'; }
                    if (!$__cnt) { $__cnt = $__count(0); $__label = '累计'; }
                    arsort($__cnt);
                    foreach (array_slice($__cnt, 0, 5, true) as $__uid => $__n) {
                        if (!isset($__users[$__uid])) { continue; }
                        $__wTop[] = ['id' => $__uid, 'name' => (string) (($__users[$__uid]['nickname'] ?? '') !== '' ? $__users[$__uid]['nickname'] : ('用户' . $__uid)), 'n' => $__n];
                    }
                } catch (Throwable $__e) {}
                ?>
                <?php if ($__wTop): ?>
                <div style="font-size:12px;color:var(--text-muted);margin-bottom:8px"><?= htmlspecialchars($__label) ?>发帖</div>
                <ol style="list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:8px">
                    <?php foreach ($__wTop as $__i => $__row): ?>
                    <li style="display:flex;align-items:center;gap:8px;font-size:13px">
                        <span style="width:18px;text-align:center;font-weight:700;color:<?= $__i < 3 ? 'var(--primary)' : 'var(--text-muted)' ?>"><?= $__i + 1 ?></span>
                        <a href="/pages/user_center.php?id=<?= (int) $__row['id'] ?>" style="flex:1;text-decoration:none;color:var(--text);overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($__row['name']) ?></a>
                        <span style="color:var(--text-muted);font-size:12px"><?= (int) $__row['n'] ?> 篇</span>
                    </li>
                    <?php endforeach; ?>
                </ol>
                <?php else: ?>
                <div style="font-size:13px;color:var(--text-muted)">本周还没有人发帖，来做第一个吧。</div>
                <?php endif; ?>
                <a href="/pages/ranking.php" style="display:block;margin-top:10px;font-size:12.5px;color:var(--primary);text-decoration:none">查看完整排行榜 →</a>
            </div>
        </div>

        <div class="widget widget-lottery">
            <h3>🎁 最近的抽奖</h3>
            <div class="widget-content">
                <?php
                $__lots = [];
                try {
                    require_once __DIR__ . '/includes/lottery.php';
                    foreach (lwLotteryAll() as $__l) {
                        if ((string) ($__l['status'] ?? 'open') !== 'open') { continue; }
                        $__ts = strtotime((string) ($__l['draw_at'] ?? '')) ?: 0;
                        if ($__ts <= time()) { continue; }
                        $__lots[] = ['id' => (int) $__l['id'], 'title' => (string) ($__l['title'] ?? ''), 'prize' => (string) ($__l['prize'] ?? ''), 'ts' => $__ts];
                        if (count($__lots) >= 2) { break; }
                    }
                } catch (Throwable $__e) {}
                ?>
                <?php if ($__lots): ?>
                <ul style="list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:10px">
                    <?php foreach ($__lots as $__l): ?>
                    <li>
                        <a href="/pages/lottery.php?id=<?= (int) $__l['id'] ?>" style="display:block;text-decoration:none;color:var(--text);font-size:13.5px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($__l['title']) ?></a>
                        <div style="display:flex;align-items:center;gap:8px;margin-top:4px">
                            <span style="font-size:12px;color:var(--text-muted);overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($__l['prize']) ?></span>
                            <span class="lot-badge" data-ts="<?= (int) $__l['ts'] ?>" style="font-size:11px"><i></i><span class="lot-badge-text">—</span></span>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <a href="/pages/lottery.php" style="display:block;margin-top:10px;font-size:12.5px;color:var(--primary);text-decoration:none">全部抽奖 →</a>
                <?php else: ?>
                <div style="font-size:13px;color:var(--text-muted)">暂时没有进行中的抽奖</div>
                <?php endif; ?>
            </div>
        </div>

    </div>
                    </div>
    </aside>
            </div>
        </div>
    </main>
<script>
/* 每日签到：状态以服务端为准，按钮直观显示「已签 N 天」 */
(function () {
    var btn = document.getElementById('lwCheckin');
    var txt = document.getElementById('lwCheckinText');
    if (!btn || !txt) return;
    function setState(d) {
        if (!d) return;
        if (d.checked_today) {
            btn.classList.add('done');
            txt.textContent = '已签 ' + (d.streak || 1) + ' 天';
            btn.title = '连续签到 ' + (d.streak || 1) + ' 天 · 累计 ' + (d.total || 1) + ' 天';
        } else {
            btn.classList.remove('done');
            txt.textContent = '签到';
            btn.title = '每日签到';
        }
    }
    function post(action) {
        var fd = new URLSearchParams();
        fd.set('action', action);
        fd.set('csrf_token', CSRF_TOKEN);
        return fetch('/api/checkin.php', { method: 'POST', credentials: 'same-origin', body: fd })
            .then(function (r) { return r.json(); });
    }
    post('status').then(function (d) { if (d && d.success) setState(d.data); }).catch(function () {});
    btn.addEventListener('click', function () {
        btn.disabled = true;
        post('checkin').then(function (d) {
            if (d && d.success) {
                setState(d.data);
                if (window.App && App.showToast) App.showToast(d.message || '签到成功', 'success');
            } else if (window.App && App.showToast) {
                App.showToast((d && d.message) || '签到失败', 'error');
            }
        }).catch(function () {}).then(function () { btn.disabled = false; });
    });
})();

/* 首页搜索框联想：输入 ≥2 字后查 quick.php，↑↓ 选择、回车/点击进入帖子详情 */
(function () {
    var box = document.getElementById('hsSuggest');
    var input = document.getElementById('searchInput');
    if (!box || !input) return;
    var timer = null, lastQ = '', items = [], sel = -1;

    function escHtml(x) { return String(x == null ? '' : x).replace(/[<>&"]/g, function (c) { return { '<': '&lt;', '>': '&gt;', '&': '&amp;', '"': '&quot;' }[c]; }); }
    function hide() { box.style.display = 'none'; box.innerHTML = ''; items = []; sel = -1; }
    function paint() {
        Array.prototype.forEach.call(box.querySelectorAll('.hs-item'), function (el, i) {
            el.classList.toggle('is-sel', i === sel);
        });
    }
    function render(posts, q) {
        items = posts.slice(0, 6);
        sel = -1;
        if (!items.length) {
            box.innerHTML = '<div class="hs-empty">没有相关帖子，回车搜索「' + escHtml(q) + '」</div>';
            box.style.display = 'block';
            return;
        }
        box.innerHTML = items.map(function (p, i) {
            var cat = p.category_name ? '<span class="hs-cat">' + escHtml(p.category_name) + '</span>' : '';
            return '<a class="hs-item" data-i="' + i + '" href="/pages/post_detail.php?id=' + encodeURIComponent(p.id) + '">' +
                cat + escHtml(p.title || '（无标题）') + '</a>';
        }).join('');
        box.style.display = 'block';
    }
    function query(q) {
        if (q.length < 2 || q === lastQ) { if (q.length < 2) hide(); return; }
        lastQ = q;
        fetch('/api/search/quick.php?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                var posts = (d && d.data && d.data.posts) || (d && d.posts) || [];
                render(posts, q);
            })
            .catch(function () { hide(); });
    }
    input.addEventListener('input', function () {
        var q = (input.value || '').trim();
        clearTimeout(timer);
        if (!q) { hide(); return; }
        timer = setTimeout(function () { query(q); }, 260);
    });
    input.addEventListener('keydown', function (e) {
        if (box.style.display === 'none' || !items.length) return;
        if (e.key === 'ArrowDown') { e.preventDefault(); sel = (sel + 1) % items.length; paint(); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); sel = sel <= 0 ? items.length - 1 : sel - 1; paint(); }
        else if (e.key === 'Enter' && sel >= 0) { e.preventDefault(); location.href = '/pages/post_detail.php?id=' + encodeURIComponent(items[sel].id); }
        else if (e.key === 'Escape') { hide(); }
    });
    document.addEventListener('click', function (e) { if (!e.target.closest('.hs-wrap')) hide(); });
    var sbtn = document.getElementById('searchBtn');
    if (sbtn) sbtn.addEventListener('click', function () { hide(); });
})();
</script>

    <div class="modal-overlay" id="guideModal" style="display:none;">
        <div class="modal" style="max-width:520px;">
            <div class="modal-header">
                <h3 class="modal-title"><?= t('guide.title') ?></h3>
            </div>
            <div class="modal-body" style="font-size:0.9rem;color:var(--text);line-height:1.9;">
                <p style="margin-bottom:4px;"><?= t('guide.p1') ?></p>
                <ul style="padding-left:18px;margin:8px 0 4px;">
                    <li><?= t('guide.l1') ?></li>
                    <li><?= t('guide.l2') ?></li>
                    <li><?= t('guide.l3') ?></li>
                    <li><?= t('guide.l4') ?></li>
                </ul>
                <p style="font-size:0.82rem;color:var(--text-muted);"><?= t('guide.p2') ?></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" id="guideOk"><?= t('guide.start') ?></button>
            </div>
        </div>
    </div>

    <?php /* 「回到顶部」已并入右下的统一浮动按钮（polish.js 的 .lw-fab），
             此处不再单独渲染静态按钮，避免同屏出现两个回顶入口。 */ ?>

    <?php
    $mobileNavActive = 'home';
    require __DIR__ . '/includes/mobile_bottom_nav.php';
    ?>

    <div class="toast-container" id="toastContainer"></div>

    <div class="modal-overlay" id="sponsorModal" style="display:none">
        <div class="modal sponsor-modal">
            <div class="modal-header">
                <h3><?= t('sponsor.title') ?></h3>
                <button class="modal-close sponsor-close" aria-label="<?= t('sponsor.close') ?>">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="18" y1="6" x2="6" y2="18"/>
                        <line x1="6" y1="6" x2="18" y2="18"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body sponsor-body">
                <p class="sponsor-desc"><?= t('sponsor.desc') ?></p>
                <div class="sponsor-qr-group">
                    <div class="sponsor-qr">
                        <img src="/zanzhu/zanzhu.png" alt="微信赞助码" class="sponsor-img" loading="lazy" decoding="async" onerror="this.style.display='none';this.nextElementSibling.style.display='block'">
                        <p class="sponsor-qr-placeholder" style="display:none"><?= t('sponsor.loading') ?></p>
                        <p class="sponsor-hint"><?= t('sponsor.wechat') ?></p>
                    </div>
                    <div class="sponsor-qr">
                        <img src="/zanzhu/zz.jpg" alt="支付宝赞助码" class="sponsor-img" loading="lazy" decoding="async" onerror="this.style.display='none';this.nextElementSibling.style.display='block'">
                        <p class="sponsor-qr-placeholder" style="display:none"><?= t('sponsor.loading') ?></p>
                        <p class="sponsor-hint"><?= t('sponsor.alipay') ?></p>
                    </div>
                </div>
                <div class="sponsor-info" id="sponsorInfo">
                    <div class="sponsor-amount"><?= t('sponsor.total') ?><strong id="sponsorAmount">--</strong> 元</div>
                    <div class="sponsor-list" id="sponsorList"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary sponsor-close"><?= t('sponsor.close') ?></button>
            </div>
        </div>
    </div>

    <?php lwRenderFooter(['sponsor' => true]); ?>

    <script>
    (function(){
      /**
       * 赞助窗的「主动打开」：页脚入口只放一个按钮，弹窗本体放在首页，
       * 其它页面点了就带 #sponsor 回首页 —— 避免在每个页面重复渲染一份十六进制二维码。
       */
      var spModal = document.getElementById('sponsorModal');
      var spAmount = document.getElementById('sponsorAmount');
      var spList = document.getElementById('sponsorList');
      var spPoll = null;
      var spLast = null;
      var spReduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

      function spFmt(n) {
        try { return Number(n || 0).toLocaleString('zh-CN', {minimumFractionDigits:2, maximumFractionDigits:2}); }
        catch (e) { return Number(n || 0).toFixed(2); }
      }
      function spAnimate(from, to) {
        if (!spAmount) return;
        if (spReduce || from === to) { spAmount.textContent = spFmt(to); return; }
        var t0 = performance.now(), d = 620;
        (function step(now){
          var p = Math.min(1, (now - t0) / d);
          var e = 1 - Math.pow(1 - p, 3);
          spAmount.textContent = spFmt(from + (to - from) * e);
          if (p < 1) requestAnimationFrame(step);
          else spAmount.textContent = spFmt(to);
        })(t0);
      }
      function spNode(tag, cls, text) {
        var el = document.createElement(tag);
        if (cls) el.className = cls;
        if (text != null) el.textContent = String(text);
        return el;
      }
      function spRenderList(rows) {
        if (!spList) return;
        spList.textContent = '';
        if (!Array.isArray(rows) || !rows.length) return;
        rows.slice(0, 20).forEach(function (it) {
          var row = spNode('div', 'sponsor-item');
          row.appendChild(spNode('span', '', it.nickname || it.name || '匿名同学'));
          row.appendChild(spNode('span', '', '\u00a5 ' + spFmt(it.amount)));
          spList.appendChild(row);
        });
      }
      function spRefresh() {
        fetch('/api/sponsor.php', { credentials: 'same-origin', cache: 'no-store' })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            if (!res || !res.success || !res.data) return;
            var amt = Number(res.data.current_amount || res.data.total_amount || 0);
            spAnimate(spLast == null ? 0 : spLast, amt);
            spLast = amt;
            spRenderList(res.data.sponsor_list);
          }).catch(function () {});
      }
      function spStopPoll() { if (spPoll) { clearInterval(spPoll); spPoll = null; } }
      function spStartPoll() { if (!spPoll) spPoll = setInterval(spRefresh, 60000); }
      function openSponsor(){
        if (!spModal) { location.href = '/index.php#sponsor'; return; }
        spModal.style.display = 'flex';
        spRefresh();       // 每次打开都拉取，不再一次性锁死
        spStartPoll();     // 弹窗打开期间自动刷新
      }
      window.lwOpenSponsor = openSponsor;
      if (location.hash === '#sponsor') setTimeout(openSponsor, 400);
      document.querySelectorAll('[data-open-sponsor]').forEach(function(b){
        b.addEventListener('click', function(e){ e.preventDefault(); openSponsor(); });
      });

      var spClose = document.querySelectorAll('.sponsor-close');
      for (var i=0; i<spClose.length; i++) {
        spClose[i].onclick = function(){ if(spModal) spModal.style.display='none'; spStopPoll(); };
      }
      document.addEventListener('visibilitychange', function(){
        if (document.hidden) { spStopPoll(); }
        else if (spModal && spModal.style.display === 'flex') { spRefresh(); spStartPoll(); }
      });
      var navItems = document.querySelectorAll('.mobile-nav-item');
      var currentPath = window.location.pathname;
      navItems.forEach(function(item) {
        var href = item.getAttribute('href');
        if (href === '/' || href === '/index.php') {
          if (currentPath === '/' || currentPath === '/index.php' || currentPath === '') item.classList.add('active');
        } else if (href && currentPath.indexOf(href.replace(/\/pages\/.*/, '')) === 0) {
        }
        if (href && (currentPath === href || (href !== '/' && currentPath.indexOf(href.split('#')[0]) === 0))) {
          navItems.forEach(function(n) { n.classList.remove('active'); });
          item.classList.add('active');
        }
      });
    })();
    </script>
    <script>
    (function () {
      // 新用户新手指引：登录用户首次访问时展示一次
      try {
        if (typeof IS_LOGGED_IN === 'undefined' || !IS_LOGGED_IN) return;
        var KEY = 'lovewall_guide_v1';
        if (localStorage.getItem(KEY) === '1') return;
        var modal = document.getElementById('guideModal');
        var okBtn = document.getElementById('guideOk');
        if (!modal || !okBtn) return;
        function show(done) {
          modal.style.display = 'flex';
          okBtn.addEventListener('click', function () {
            localStorage.setItem(KEY, '1');
            modal.style.display = 'none';
            done();
          });
        }
        // 与赞助弹窗、社区规范等统一排队，依次展示，避免同时叠加弹出
        // （main.js 以 defer 加载，需等它执行完、PopupQueue 就绪后再入队）
        document.addEventListener('DOMContentLoaded', function () {
          if (window.PopupQueue) window.PopupQueue.push(show);
          else show(function () {});
        });
      } catch (e) {}
    })();
    </script>
    <?php if (!empty($__bundleOffForPage)): ?>
    <script src="<?= asset_url('/assets/js/main.js') ?>?v=<?= asset_ver('/assets/js/main.js') ?>" defer></script>
    <script src="<?= asset_url('/assets/js/enhancements.js') ?>?v=<?= asset_ver('/assets/js/enhancements.js') ?>" defer></script>
    <?php endif; ?>
    <?php require_once __DIR__ . '/includes/lang_ui.php'; ?>

<script>
/* 首页每会话触发一次同步检查（tick.php 自身还会判断是否满 24h） */
(function () {
    try {
        if (sessionStorage.getItem('lwQzTick')) { return; }
        sessionStorage.setItem('lwQzTick', '1');
    } catch (e) {}
    setTimeout(function () {
        fetch('/api/qzone/tick.php', { credentials: 'same-origin' }).catch(function () {});
    }, 1500);
})();
</script>

<script>
(function () {
  function fmt(left) {
    if (left <= 0) return '即将开奖';
    var h = Math.floor(left / 3600), m = Math.floor((left % 3600) / 60), sec = left % 60;
    if (h >= 24) return Math.floor(h / 24) + ' 天后开奖';
    if (h > 0) return '剩 ' + h + ' 小时 ' + m + ' 分';
    if (m > 0) return '剩 ' + m + ' 分 ' + sec + ' 秒';
    return '剩 ' + sec + ' 秒';
  }
  function tick() {
    var now = Math.floor(Date.now() / 1000);
    document.querySelectorAll('.lot-badge[data-ts]').forEach(function (el) {
      var ts = parseInt(el.getAttribute('data-ts'), 10) || 0, left = ts - now;
      var txt = el.querySelector('.lot-badge-text') || el;
      txt.textContent = fmt(left);
      el.classList.toggle('urgent', left > 0 && left < 86400);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', tick); else tick();
  setInterval(tick, 1000);
})();
</script>
</body>
</html>
