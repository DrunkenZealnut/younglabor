// 첫 화면 보라 블록의 기초연구 수치 캐러셀.
// 몇 초마다 다음 수치로 넘어가고, 마우스를 올리거나 안쪽에 포커스가 있으면 멈춘다.
// prefers-reduced-motion이면 자동으로 넘기지 않고, 점 단추로만 고른다. 스크립트가 없으면 첫 수치만 보인다.
(function () {
    'use strict';
    var INTERVAL = 6000;
    document.querySelectorAll('[data-stat-carousel]').forEach(function (root) {
        var slides = Array.prototype.slice.call(root.querySelectorAll('.hero-stat-slide'));
        var dotsBox = root.querySelector('.hero-stat-dots');
        var live = root.querySelector('.hero-stat-slides');
        if (slides.length < 2 || !dotsBox) return;
        var dots = Array.prototype.slice.call(dotsBox.querySelectorAll('button'));
        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var current = 0, timer = null, hovered = false, focused = false;

        function show(index) {
            current = (index + slides.length) % slides.length;
            slides.forEach(function (slide, i) { slide.hidden = i !== current; });
            dots.forEach(function (dot, i) {
                if (i === current) dot.setAttribute('aria-current', 'true'); else dot.removeAttribute('aria-current');
            });
        }
        function stop() { if (timer) { clearInterval(timer); timer = null; } }
        function start() {
            stop();
            if (reduce || hovered || focused || document.hidden) return;
            timer = setInterval(function () { show(current + 1); }, INTERVAL);
        }

        dots.forEach(function (dot, i) {
            dot.addEventListener('click', function () {
                // 직접 고른 수치는 화면낭독기에도 읽어 준다
                live.setAttribute('aria-live', 'polite');
                show(i);
                start();
            });
        });
        root.addEventListener('mouseenter', function () { hovered = true; stop(); });
        root.addEventListener('mouseleave', function () { hovered = false; start(); });
        root.addEventListener('focusin', function () { focused = true; stop(); });
        root.addEventListener('focusout', function (e) {
            if (!root.contains(e.relatedTarget)) { focused = false; start(); }
        });
        document.addEventListener('visibilitychange', function () { if (document.hidden) stop(); else start(); });

        dotsBox.hidden = false;
        root.classList.add('is-carousel');
        show(0);
        start();
    });
})();
