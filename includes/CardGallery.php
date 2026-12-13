<?php
/**
 * 카드뉴스 갤러리(공개 상세 페이지). 1080x1350 세로 카드를 순서대로 가로 스크롤 스냅으로 보여 준다.
 * 휴대폰은 손가락으로 넘기고, 스크립트가 있으면 이전·다음 버튼과 'n / 전체' 표시가 붙는다(assets/js/card-gallery.js).
 */
function renderCardGallery(array $gallery, string $title): void
{
    $total = count($gallery);
    if ($total === 0) return;
    $esc = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ?>
<section class="card-gallery" aria-label="<?php echo $esc($title . ' 카드뉴스 ' . $total . '장'); ?>" data-card-gallery>
<div class="card-gallery-bar"><p class="card-gallery-count"><span data-gallery-current>1</span> / <?php echo $total; ?></p><div class="card-gallery-nav" data-gallery-nav hidden><button type="button" data-gallery-prev aria-label="이전 카드">←</button><button type="button" data-gallery-next aria-label="다음 카드">→</button></div></div>
<ol class="card-gallery-track" tabindex="0" aria-label="옆으로 넘겨 보는 카드 목록">
<?php foreach ($gallery as $index => $card): $width = (int)$card['file_width']; ?>
<li class="card-gallery-slide" aria-label="<?php echo ($index + 1) . ' / ' . $total; ?>"><img src="<?php echo $esc(url('media/' . (int)$card['file_id'])); ?>" srcset="<?php echo $esc(contentImageSrcset($card)); ?>" sizes="(max-width: 600px) 86vw, 420px" alt="<?php echo $esc($card['file_alt_text']); ?>"<?php if ($width > 0): ?> width="<?php echo $width; ?>" height="<?php echo (int)$card['file_height']; ?>"<?php endif; ?><?php echo $index > 0 ? ' loading="lazy"' : ''; ?> decoding="async"></li>
<?php endforeach; ?>
</ol>
<p class="card-gallery-hint">옆으로 넘겨 <?php echo $total; ?>장을 모두 볼 수 있습니다.</p>
</section>
<script src="<?php echo $esc(assetUrl('assets/js/card-gallery.js')); ?>" defer></script>
<?php
}
