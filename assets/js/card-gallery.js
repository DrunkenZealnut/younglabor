// 카드뉴스 갤러리: 이전·다음 버튼과 현재 장 표시 (스크립트가 없어도 가로 스크롤로 모두 볼 수 있음)
(function () {
  document.querySelectorAll('[data-card-gallery]').forEach(function (gallery) {
    if (gallery.dataset.ready) return;
    gallery.dataset.ready = '1';
    var track = gallery.querySelector('.card-gallery-track');
    var slides = Array.prototype.slice.call(track.children);
    var current = gallery.querySelector('[data-gallery-current]');
    var nav = gallery.querySelector('[data-gallery-nav]');
    var prev = gallery.querySelector('[data-gallery-prev]');
    var next = gallery.querySelector('[data-gallery-next]');
    if (slides.length < 2) return;
    nav.hidden = false;
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)');
    function index() {
      var left = track.scrollLeft, best = 0, distance = Infinity;
      // 넓은 화면에서는 마지막 카드가 왼쪽 끝까지 오지 못하고 스크롤이 멈춘다: 끝에 닿았으면 마지막 장
      if (left >= track.scrollWidth - track.clientWidth - 2) return slides.length - 1;
      slides.forEach(function (slide, i) {
        var d = Math.abs(slide.offsetLeft - track.offsetLeft - left);
        if (d < distance) { distance = d; best = i; }
      });
      return best;
    }
    function update() {
      var i = index();
      current.textContent = String(i + 1);
      prev.disabled = i === 0;
      next.disabled = i === slides.length - 1;
    }
    function go(step) {
      var max = track.scrollWidth - track.clientWidth;
      var i = Math.max(0, Math.min(slides.length - 1, index() + step));
      // 끝에서 뒤로 갈 때: 시작점이 스크롤 한계 너머인 카드는 건너뛰어 실제로 움직이게 한다
      while (step < 0 && i > 0 && slides[i].offsetLeft - track.offsetLeft >= max - 2) i--;
      var target = slides[i];
      track.scrollTo({ left: target.offsetLeft - track.offsetLeft, behavior: reduceMotion && reduceMotion.matches ? 'auto' : 'smooth' });
    }
    prev.addEventListener('click', function () { go(-1); });
    next.addEventListener('click', function () { go(1); });
    track.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowRight') { event.preventDefault(); go(1); }
      if (event.key === 'ArrowLeft') { event.preventDefault(); go(-1); }
    });
    var pending = false;
    track.addEventListener('scroll', function () {
      if (pending) return;
      pending = true;
      window.requestAnimationFrame(function () { pending = false; update(); });
    }, { passive: true });
    update();
  });
})();
