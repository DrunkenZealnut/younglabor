<section class="map-builder" id="map-embed-builder" aria-labelledby="map-builder-title"
    data-map-builder data-embed-url="<?php echo $escape(url('map/embed')); ?>"
    data-map-url="<?php echo $escape(url('map')); ?>"
    data-widget-url="<?php echo $escape(assetUrl('assets/js/labor-map-widget.js')); ?>">
    <div class="container">
        <h2 id="map-builder-title">다른 홈페이지에 지도 넣기</h2>
        <p>처음 보여 줄 지역과 상담 분야를 고른 뒤 코드를 복사해 홈페이지의 HTML 영역에 넣으세요.</p>
        <noscript><p>자바스크립트 없이 사이트에 연결하려면 <a href="<?php echo $escape(url('map')); ?>">지도 주소</a>를 사용하세요.</p></noscript>
        <div class="map-builder-grid">
            <div>
                <div class="map-builder-fields">
                    <div><label for="embed-region">지역</label><select id="embed-region">
                        <option value="">전국</option>
                        <?php foreach ($regions as $code => $region): ?>
                        <option value="<?php echo $escape((string) $code); ?>"><?php echo $escape($region['name']); ?></option>
                        <?php endforeach; ?>
                    </select></div>
                    <div><label for="embed-topic">상담 분야</label><select id="embed-topic">
                        <option value="">모든 상황</option>
                        <?php foreach ($topics as $code => $topic): ?>
                        <option value="<?php echo $escape($code); ?>"><?php echo $escape($topic); ?></option>
                        <?php endforeach; ?>
                    </select></div>
                    <div><label for="embed-org">기관 성격</label><select id="embed-org">
                        <option value="">전체 성격</option>
                        <?php foreach (laborMapOrgTypes() as $code => $type): ?>
                        <option value="<?php echo $escape($code); ?>"><?php echo $escape($type['label']); ?></option>
                        <?php endforeach; ?>
                    </select></div>
                    <div><label for="embed-view">첫 화면</label><select id="embed-view">
                        <option value="map">지도와 기관</option><option value="list">기관 목록</option>
                    </select></div>
                    <div><label for="embed-format">삽입 방식</label><select id="embed-format">
                        <option value="iframe">반응형 iframe</option><option value="widget">높이 자동 조절 위젯</option><option value="link">전체 지도 링크 버튼</option>
                    </select></div>
                </div>
                <div class="map-builder-code">
                    <label for="embed-code">복사할 HTML</label>
                    <textarea id="embed-code" readonly spellcheck="false" aria-describedby="embed-code-help"></textarea>
                    <p id="embed-code-help">복사 버튼을 쓸 수 없으면 코드 상자에서 전체 선택한 뒤 복사하세요.</p>
                    <div class="map-result-actions">
                        <button type="button" class="map-action map-action-primary" data-embed-copy>코드 복사</button>
                        <button type="button" class="map-action" data-embed-preview aria-expanded="false" aria-controls="embed-preview">미리보기</button>
                        <a class="map-action map-guide-link" href="<?php echo $escape(url('map/guide')); ?>" target="_blank" rel="noopener">붙이는 방법 매뉴얼 보기<span class="sr-only"> (새 탭)</span> <span aria-hidden="true">↗</span></a>
                        <a class="map-action" href="<?php echo $escape(url('map/embed-test')); ?>" target="_blank" rel="noopener">외부 페이지 붙이기 테스트<span class="sr-only"> (새 탭)</span> <span aria-hidden="true">↗</span></a>
                    </div>
                    <p role="status" data-embed-status></p>
                </div>
            </div>
            <div class="map-preview" id="embed-preview" hidden>
                <p>미리보기</p>
                <div data-embed-preview-content></div>
            </div>
        </div>
    </div>
</section>
<script src="<?php echo $escape(assetUrl('assets/js/labor-map-builder.js')); ?>" defer></script>
