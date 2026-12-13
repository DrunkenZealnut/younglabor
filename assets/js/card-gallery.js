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
    function index() {
      var left = track.scrollLeft, best = 0, distance = Infinity;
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
      var target = slides[Math.max(0, Math.min(slides.length - 1, index() + step))];
      track.scrollTo({ left: target.offsetLeft - track.offsetLeft, behavior: 'smooth' });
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
