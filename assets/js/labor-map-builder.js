(() => {
    'use strict';

    const builder = document.querySelector('[data-map-builder]');
    if (!builder) return;
    const find = selector => builder.querySelector(selector);
    const format = find('#embed-format');
    const code = find('#embed-code');
    const status = find('[data-embed-status]');
    const preview = find('.map-preview');
    const previewToggle = find('[data-embed-preview]');
    const previewContent = find('[data-embed-preview-content]');
    const label = '내 곁의 노동인권 지도';
    const inputs = ['region', 'topic', 'org', 'view'].map(name => [name, find('#embed-' + name)]).filter(([, el]) => Boolean(el));

    function address(base) {
        const url = new URL(base, window.location.href);
        for (const [name, select] of inputs) {
            if (select.value && Array.from(select.options).some(option => option.value === select.value)) {
                url.searchParams.set(name, select.value);
            }
        }
        return url.href;
    }

    function quote(value) {
        return value.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
    }

    function update() {
        const href = address(builder.dataset.mapUrl);
        const src = address(builder.dataset.embedUrl);
        const style = 'display:block;width:100%;border:0';
        const linkStyle = 'display:inline-block;padding:12px 16px;border:1px solid #111;background:#cee84f;color:#111;font-weight:700;text-decoration:none';
        const iframe = '<iframe src="' + quote(src) + '" title="' + label + '" width="100%" height="720" loading="lazy" style="' + style + '"></iframe>';
        const link = '<a href="' + quote(href) + '" target="_blank" rel="noopener noreferrer" style="' + linkStyle + '">' + label + ' · 청쎈 ↗</a>';
        const widget = '<script src="' + quote(builder.dataset.widgetUrl) + '" async></script>';
        code.value = format.value === 'link' ? link : iframe + (format.value === 'widget' ? '\n' + widget : '');
        status.textContent = '';
        if (!preview.hidden) {
            if (format.value === 'link') {
                const button = document.createElement('a');
                button.href = href;
                button.className = 'map-action map-action-primary';
                button.target = '_blank';
                button.rel = 'noopener noreferrer';
                button.textContent = label + ' · 청쎈 ↗';
                previewContent.replaceChildren(button);
            } else {
                const frame = document.createElement('iframe');
                frame.src = src;
                frame.title = label + ' 미리보기';
                frame.className = 'map-preview-frame';
                previewContent.replaceChildren(frame);
            }
        }
    }

    for (const [, input] of inputs) input.addEventListener('change', update);
    format.addEventListener('change', update);
    previewToggle.addEventListener('click', () => {
        preview.hidden = !preview.hidden;
        previewToggle.setAttribute('aria-expanded', String(!preview.hidden));
        previewToggle.textContent = preview.hidden ? '미리보기' : '미리보기 닫기';
        if (preview.hidden) previewContent.replaceChildren();
        update();
    });
    find('[data-embed-copy]').addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(code.value);
            status.textContent = 'HTML 코드를 복사했어요.';
        } catch {
            code.focus();
            code.select();
            status.textContent = '코드를 선택했어요. 기기의 복사 명령으로 복사하세요.';
        }
    });
    update();
})();
