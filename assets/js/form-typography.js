/* ==========================================================================
 * 表单字间距自适应（JS 侧）
 * --------------------------------------------------------------------------
 * CSS 负责"基准与聚焦"，这里负责"按已输入字数动态分级"：
 *   0~11 字   → 不加标记（用基准字距）
 *   12~23 字  → data-ls-tight="1"（略紧）
 *   ≥24 字    → data-ls-tight="2"（最紧）
 *
 * 为什么用事件委托而不是逐个绑定：
 *   站点大量动态插入表单（弹窗、评论区、动态卡片），逐个绑定会漏；
 *   委托到 document 上，新插入的输入框自动生效。
 *
 * 兼容性：
 *   - IME 组合输入期间不改字距（isComposing），避免中文打字时光标跳动
 *   - 密码框 / 验证码框不参与（改字距会干扰逐字符核对）
 * ========================================================================== */
(function () {
  'use strict';

  var SKIP_TYPES = {
    checkbox: 1, radio: 1, range: 1, color: 1, file: 1,
    button: 1, submit: 1, reset: 1, image: 1
  };

  function isEditable(el) {
    if (!el || !el.tagName) { return false; }
    var tag = el.tagName.toUpperCase();
    if (tag === 'TEXTAREA') { return true; }
    if (tag !== 'INPUT') { return false; }
    var type = (el.getAttribute('type') || 'text').toLowerCase();
    if (SKIP_TYPES[type]) { return false; }
    // 密码 / 验证码：不改字距
    if (type === 'password') { return false; }
    var cls = (el.className || '') + ' ' + (el.getAttribute('data-role') || '');
    if (/captcha|verify-code|验证码/i.test(cls)) { return false; }
    return true;
  }

  function apply(el) {
    if (!isEditable(el)) { return; }
    var len = (el.value || '').length;
    if (len >= 24) {
      el.setAttribute('data-ls-tight', '2');
    } else if (len >= 12) {
      el.setAttribute('data-ls-tight', '1');
    } else {
      el.removeAttribute('data-ls-tight');
    }
  }

  document.addEventListener('input', function (e) {
    var el = e.target;
    if (!el) { return; }
    // 中文输入法组合期间不改，避免光标跳动
    if (e.isComposing || el.__lwComposing) { return; }
    apply(el);
  }, true);

  // 组合输入结束后再补一次
  document.addEventListener('compositionend', function (e) {
    apply(e.target);
  }, true);

  // 首屏已有内容（服务端渲染回填）的输入框也分级
  function sweep() {
    var list = document.querySelectorAll('input, textarea');
    for (var i = 0; i < list.length; i++) { apply(list[i]); }
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', sweep);
  } else {
    sweep();
  }

  window.LWFormTypography = { apply: apply, sweep: sweep };
})();
