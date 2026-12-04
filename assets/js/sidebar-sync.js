/* ==========================================================================
   灵动滚动增强（侧栏 1 : 1.5 联动 + 阻尼惯性 + 顶部进度条）
   --------------------------------------------------------------------------
   在「主内容随整页滚、侧栏按 1.5 倍跟随」的基础上，解决「硬跟随」的生硬感。
   三件事，全部是渐进增强、可回退：

     一、顶部滚动进度条（全站）
         一条 3px 渐变光带，随页面滚动百分比平滑填充，末端有流动光泽。
         「减少动态效果」偏好下不创建。

     二、阻尼惯性跟随（侧栏）
         侧栏不再“目标到哪就瞬移哪”，而是用 lerp 平滑追目标：
           · 滚得快 → 追得紧（系数 0.26）
           · 滚得慢 → 追得柔（系数 0.12）
         滚动停止后侧栏还会自然滑到位，产生丝滑的惯性收尾。

     三、速度感应微形变（侧栏）
         快速滚动时侧栏 track 极轻微放大（最大 1.008 = 0.8%），
         停下回 1 —— 动的时候有速度感，停下立刻清晰可读。

   保持不变的约束：
     · 倍率默认 1.5，可被 <html data-lw-scroll-ratio> 或 ?lwratio= 覆盖
     · raw 无界累计、渲染时 clamp —— 触边不迟滞
     · 触屏（pointer:coarse）不做侧栏联动，回普通文档流
     · prefers-reduced-motion 关闭进度条与形变
     · 暴露 window.LWSidebarSync（ratio / setRatio）兼容旧调用
   ========================================================================== */
(function () {
  'use strict';

  var docEl = document.documentElement;
  var reduceMotion = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);

  /* ======================================================================
     一、全站顶部滚动进度条
     ====================================================================== */
  (function initProgress() {
    if (reduceMotion) { return; }
    var bar = document.createElement('div');
    bar.className = 'lw-scroll-progress';
    bar.setAttribute('aria-hidden', 'true');
    var fill = document.createElement('span');
    fill.className = 'lw-scroll-progress-fill';
    bar.appendChild(fill);
    (document.body || docEl).appendChild(bar);

    var queued = false;
    function paint() {
      queued = false;
      var doc = docEl;
      var h = Math.max(0, doc.scrollHeight - (window.innerHeight || doc.clientHeight));
      var y = window.scrollY || doc.scrollTop || 0;
      var p = h > 0 ? Math.max(0, Math.min(1, y / h)) : 0;
      fill.style.transform = 'scaleX(' + p.toFixed(4) + ')';
      if (p > 0.995) { bar.classList.add('is-end'); }
      else { bar.classList.remove('is-end'); }
    }
    window.addEventListener('scroll', function () {
      if (!queued) { queued = true; window.requestAnimationFrame(paint); }
    }, { passive: true });
    window.addEventListener('resize', paint, { passive: true });
    paint();
  })();

  /* ======================================================================
     二 / 三、侧栏联动（仅首页等存在 #sidebarTrack 的页面）
     ====================================================================== */
  var track = document.getElementById('sidebarTrack');
  if (!track) { return; }
  var host = track.parentElement;          /* .sidebar（overflow:hidden，限高） */
  if (!host) { return; }

  /* ── 倍率：默认 1.5，可被 data 属性或 ?lwratio= 覆盖 ──────────── */
  var ratio = 1.5;
  var attr = docEl.getAttribute('data-lw-scroll-ratio');
  var qs = (function () {
    try { return new URLSearchParams(window.location.search).get('lwratio'); }
    catch (e) { return null; }
  })();
  var picked = parseFloat(qs || attr || '');
  if (!isNaN(picked) && picked > 0 && picked <= 20) { ratio = picked; }

  /* 触屏不启用侧栏联动 */
  if (window.matchMedia && window.matchMedia('(pointer: coarse)').matches) { return; }

  var lastY = window.scrollY;
  var raw = 0;            /* 无界累计位移（不 clamp 存储，避免边界迟滞） */
  var current = 0;        /* 实际渲染位移，阻尼追随 target */
  var velocity = 0;       /* 平滑后的滚动速度 0..1，驱动缓动与形变 */
  var rafId = 0;

  function maxOffset() {
    return Math.max(0, track.scrollHeight - host.clientHeight);
  }
  function targetOf() {
    return Math.max(0, Math.min(maxOffset(), raw));
  }

  /* 单帧：阻尼追随 + 速度衰减 + 微形变，全部在一次写样式里完成 */
  function frame() {
    rafId = 0;
    var target = targetOf();
    var diff = target - current;

    /* 灵动核心：速度越快追得越紧，越慢越柔 */
    var ease = 0.12 + Math.min(1, velocity) * 0.14;   /* 0.12 ~ 0.26 */
    if (Math.abs(diff) < 0.35) { current = target; }
    else { current += diff * ease; }

    /* 速度感应：快速滚动时最大放大 0.8%，停下回 1 */
    var scale = reduceMotion ? 1 : 1 + Math.min(1, velocity) * 0.008;
    track.style.transform = 'translate3d(0,' + (-current).toFixed(2) + 'px,0) scale(' + scale.toFixed(4) + ')';

    velocity *= 0.86;   /* 速度自然衰减 → 侧栏缓动收尾、形变回正 */
    if (Math.abs(diff) >= 0.35 || velocity > 0.006) {
      rafId = window.requestAnimationFrame(frame);
    }
  }
  function kick() { if (!rafId) { rafId = window.requestAnimationFrame(frame); } }

  function onScroll() {
    var y = window.scrollY || window.pageYOffset || 0;
    var delta = y - lastY;
    lastY = y;
    if (!delta) { return; }
    raw += delta * ratio;
    velocity = Math.min(1, velocity + Math.abs(delta) / 90);
    kick();
  }
  window.addEventListener('scroll', onScroll, { passive: true });

  /* 尺寸变化（窗口缩放 / 侧栏内容重排）后重新对齐 */
  var resizeTimer = null;
  window.addEventListener('resize', function () {
    if (resizeTimer) { clearTimeout(resizeTimer); }
    resizeTimer = setTimeout(function () {
      current = targetOf();
      kick();
    }, 120);
  });

  /* 首屏内容渲染完成后（侧栏是 SSR，但图片加载会改变高度）对齐一次 */
  function snapToTarget() { current = targetOf(); kick(); }
  window.addEventListener('load', snapToTarget);
  if (document.readyState === 'complete') { snapToTarget(); }
  else {
    window.addEventListener('DOMContentLoaded', function () { setTimeout(snapToTarget, 60); });
  }

  window.LWSidebarSync = {
    ratio: ratio,
    setRatio: function (r) {
      var v = parseFloat(r);
      if (!isNaN(v) && v > 0 && v <= 20) {
        ratio = v; raw = 0; current = 0; velocity = 0; kick();
      }
    }
  };
})();
