/* ==========================================================================
   侧栏滚动联动（1 : 1.5 速度差）
   --------------------------------------------------------------------------
   需求：主内容随整页滚动；侧栏不再独立滚动，而是被主内容的滚动带着走，
        且速度是主内容的 1.5 倍 —— 主内容滚 2 步，侧栏走 3 步。

   实现要点：
     1. 驱动源是 **window 滚动**（主内容已回归整页滚动，不是内部容器）
     2. 记录 raw 累计位移，渲染时再 clamp 到 [0, max]：
        这样侧栏触到边界后不会"迟滞" —— 继续滚时 raw 照记，
        往回滚时侧栏立刻跟着往回走，不用先滚回同等距离才恢复响应
     3. 倍率可通过 <html data-lw-scroll-ratio="5"> 或 URL 参数 ?lwratio= 调整
     4. 触屏（pointer:coarse）不启用：触屏在"页面里套位移层"上手势不友好
     5. 用 requestAnimationFrame 节流，避免高频 scroll 事件里写样式

   只在首页生效：侧栏里没有 #sidebarTrack 的页面直接跳过。
   ========================================================================== */
(function () {
  'use strict';

  var track = document.getElementById('sidebarTrack');
  if (!track) { return; }
  var host = track.parentElement;          /* .sidebar（overflow:hidden，限高） */
  if (!host) { return; }

  /* ── 倍率：默认 1.5，可被 data 属性或 ?lwratio= 覆盖 ──────────── */
  var ratio = 1.5;
  var attr = document.documentElement.getAttribute('data-lw-scroll-ratio');
  var qs = (function () {
    try { return new URLSearchParams(window.location.search).get('lwratio'); }
    catch (e) { return null; }
  })();
  var picked = parseFloat(qs || attr || '');
  if (!isNaN(picked) && picked > 0 && picked <= 20) { ratio = picked; }

  /* 触屏不启用 */
  if (window.matchMedia && window.matchMedia('(pointer: coarse)').matches) { return; }

  var lastY = window.scrollY;
  var raw = 0;            /* 无界累计位移（不 clamp 存储，避免边界迟滞） */
  var queued = false;

  function maxOffset() {
    return Math.max(0, track.scrollHeight - host.clientHeight);
  }

  function apply() {
    var max = maxOffset();
    var shown = Math.max(0, Math.min(max, raw));
    track.style.transform = 'translate3d(0,' + (-shown) + 'px,0)';
  }

  function onScroll() {
    var y = window.scrollY || window.pageYOffset || 0;
    var delta = y - lastY;
    lastY = y;
    if (!delta) { return; }
    raw += delta * ratio;
    if (!queued) {
      queued = true;
      window.requestAnimationFrame(function () {
        queued = false;
        apply();
      });
    }
  }

  window.addEventListener('scroll', onScroll, { passive: true });

  /* 尺寸变化（窗口缩放 / 侧栏内容重排）后重新对齐 */
  var resizeTimer = null;
  window.addEventListener('resize', function () {
    if (resizeTimer) { clearTimeout(resizeTimer); }
    resizeTimer = setTimeout(function () { apply(); }, 120);
  });

  /* 首屏内容渲染完成后（侧栏是 SSR，但图片加载会改变高度）对齐一次 */
  window.addEventListener('load', function () { apply(); });
  if (document.readyState === 'complete') { apply(); }
  else {
    window.addEventListener('DOMContentLoaded', function () { setTimeout(apply, 60); });
  }

  window.LWSidebarSync = {
    ratio: ratio,
    setRatio: function (r) {
      var v = parseFloat(r);
      if (!isNaN(v) && v > 0 && v <= 20) { ratio = v; raw = 0; apply(); }
    }
  };
})();
