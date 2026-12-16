// 소식 받기 폼(data-subscribe-form). 한 화면에 여러 개가 있어도 각자 동작한다
document.querySelectorAll('form[data-subscribe-form]').forEach(form => {
    const result = form.querySelector('.subscribe-result');
    const button = form.querySelector('button[type="submit"]');
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (button.disabled) return;
        button.disabled = true;
        result.textContent = '신청 중…';
        form.querySelectorAll('[aria-invalid]').forEach(field => { field.removeAttribute('aria-invalid'); field.removeAttribute('aria-describedby'); });
        form.querySelectorAll('.contact-field-error').forEach(el => el.remove());
        try {
            const data = Object.fromEntries(new FormData(form));
            const response = await fetch(form.action, { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(data) });
            const body = await response.json();
            result.textContent = body.message || '신청 결과를 확인하지 못했습니다. 다시 확인해 주세요.';
            for (const [key, message] of Object.entries(body.errors || {})) {
                const field = form.elements.namedItem(key);
                if (!field) continue;
                const error = document.createElement('p');
                error.id = `${form.id}-${key}-error`; error.className = 'contact-field-error'; error.textContent = message;
                field.setAttribute('aria-invalid', 'true'); field.setAttribute('aria-describedby', error.id);
                (field.closest('label') || field).after(error);
            }
            if (response.ok && body.success === true) form.reset();
            const first = form.querySelector('[aria-invalid="true"]');
            (first || result).focus();
        } catch (error) {
            result.textContent = '신청 결과를 확인하지 못했습니다. 잠시 후 다시 시도하거나 admin@younglabor.kr로 알려 주세요.';
            result.focus();
        } finally { button.disabled = false; }
    });
});
