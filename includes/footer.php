    </main>

    <footer class="footer">
        <div class="container">

            <div class="footer-grid">
                <div class="footer-brand">
            <nav class="footer-menu" aria-label="푸터 메뉴">
                <?php foreach(['about'=>'청쎈 소개','work'=>'하는 일','services'=>'서비스','board'=>'소식','youth-labor'=>'청년과노동','resources'=>'연구·자료','join'=>'함께하기','privacy'=>'개인정보 안내'] as $path=>$label): ?><a href="<?php echo publicEscape(url($path)); ?>"><?php echo $label; ?></a><?php endforeach; ?>
            </nav>
                    <div class="footer-wordmark"><?php echo htmlspecialchars('청쎈', ENT_QUOTES, 'UTF-8'); ?></div>
                    <p class="footer-copyright">&copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($site['name'], ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
                <div>
                    <div class="footer-label">Contact</div>
                    <p class="footer-text">
                        <?php if (($site['email'] ?: 'admin@younglabor.kr') !== ''): ?><a href="mailto:<?php echo htmlspecialchars($site['email'] ?: 'admin@younglabor.kr', ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($site['email'] ?: 'admin@younglabor.kr', ENT_QUOTES, 'UTF-8'); ?></a><br><?php endif; ?>
                        대표: <?php echo htmlspecialchars($site['representative'], ENT_QUOTES, 'UTF-8'); ?>
                    </p>
                </div>
                <div>
                    <div class="footer-label">Support</div>
                    <?php foreach (siteSupportPartners() as $partner): ?>
                        <div class="footer-support">
                            <span><?php echo htmlspecialchars($partner['relationship'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <img src="<?php echo url('assets/images/beautiful-foundation-ci.png'); ?>" width="524" height="126" loading="lazy" decoding="async" alt="아름다운재단">
                            <span><?php echo htmlspecialchars($partner['program'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php // 단체 등록 정보: 이 도메인이 청년노동자인권센터의 공식 웹사이트임을 한글·영문으로 밝힌다(includes/SiteContent.php의 siteOrganization())
            $org = siteOrganization(); $orgText = static fn(string $key): string => htmlspecialchars($org[$key], ENT_QUOTES, 'UTF-8'); ?>
            <div class="footer-org">
                <p><?php echo $orgText('name'); ?>(약칭 <?php echo $orgText('short_name'); ?>) · 대표 <?php echo $orgText('representative'); ?> · 고유번호 <?php echo $orgText('registration_number'); ?> · (<?php echo $orgText('postal_code'); ?>) <?php echo $orgText('address'); ?></p>
                <p><?php echo $orgText('domain'); ?>은 <?php echo $orgText('name'); ?>가 직접 운영하는 공식 웹사이트입니다.</p>
                <p lang="en"><?php echo $orgText('name_en'); ?> · Unique Identification Number issued by the National Tax Service of the Republic of Korea: <?php echo $orgText('registration_number'); ?> · Representative: <?php echo $orgText('representative_en'); ?> · <?php echo $orgText('address_en'); ?></p>
                <p lang="en"><?php echo $orgText('domain'); ?> is the official website and domain of <?php echo $orgText('name_en'); ?>.</p>
            </div>

        </div>
    </footer>

    <script>
    function toggleMenu() {
        const nav = document.getElementById('nav');
        const btn = document.querySelector('.mobile-menu-btn');
        const isOpen = nav.classList.toggle('active');
        btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        btn.setAttribute('aria-label', isOpen ? '메뉴 닫기' : '메뉴 열기');
        btn.textContent = isOpen ? '✕' : '☰';
    }

    // 헤더 '서비스' 하위 메뉴(데스크톱 드롭다운). 모바일 메뉴에서는 CSS가 하위 메뉴를 펼쳐 두고 단추를 숨긴다
    document.querySelectorAll('.nav-group').forEach(group => {
        const toggle = group.querySelector('.nav-group-toggle');
        const label = toggle.querySelector('.sr-only');
        const setOpen = open => {
            group.classList.toggle('open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            label.textContent = (group.dataset.menuName || '하위') + (open ? ' 하위 메뉴 접기' : ' 하위 메뉴 펼치기');
        };
        toggle.addEventListener('click', () => setOpen(!group.classList.contains('open')));
        // Esc는 document에서 받는다: Safari는 마우스로 누른 단추에 포커스를 주지 않아 group 안에서 keydown이 안 생길 수 있다
        const toggleShown = () => toggle.offsetParent !== null;
        document.addEventListener('keydown', event => { if (event.key === 'Escape' && group.classList.contains('open') && toggleShown()) { event.stopImmediatePropagation(); setOpen(false); toggle.focus(); } }, true);
        // 마우스로 열어 단추에 포커스가 없었어도, 포커스가 그룹 밖으로 가면 닫는다
        document.addEventListener('focusin', event => { if (!group.contains(event.target)) setOpen(false); });
        // 모바일 폭으로 바뀌면 단추가 숨으므로 열린 상태를 지운다
        if (window.matchMedia) {
            const mobileQuery = window.matchMedia('(max-width: 799px)');
            const closeOnMobile = event => { if (event.matches) setOpen(false); };
            // 구형 Safari(14 이전)는 MediaQueryList.addEventListener가 없어 addListener로 대신한다. 예외가 나면 아래 스크립트가 모두 멈춘다
            if (mobileQuery.addEventListener) mobileQuery.addEventListener('change', closeOnMobile);
            else if (mobileQuery.addListener) mobileQuery.addListener(closeOnMobile);
        }
        group.addEventListener('focusout', event => { if (event.relatedTarget && !group.contains(event.relatedTarget)) setOpen(false); });
        // 바깥 누르기는 pointerdown: iOS Safari는 클릭할 수 없는 곳을 탭하면 click을 보내지 않는다
        document.addEventListener('pointerdown', event => { if (!group.contains(event.target)) setOpen(false); });
    });

    document.addEventListener('keydown', event => { if(event.key === 'Escape' && document.getElementById('nav').classList.contains('active')) { toggleMenu(); document.querySelector('.mobile-menu-btn').focus(); } });

    // 글자 크기·화면 폭에 따라 바뀌는 헤더 높이를 앵커·포커스 여백(--header-h, style.css의 scroll-margin-top)에 반영
    const siteHeader = document.querySelector('.header');
    if (siteHeader) {
        const setHeaderHeight = () => document.documentElement.style.setProperty('--header-h', siteHeader.getBoundingClientRect().height + 'px');
        setHeaderHeight();
        if ('ResizeObserver' in window) new ResizeObserver(setHeaderHeight).observe(siteHeader);
        else window.addEventListener('resize', setHeaderHeight);
        // 모바일 메뉴를 연 채 Tab으로 헤더 밖에 포커스가 가면 메뉴를 닫는다. 드롭다운은 --header-h에 들어가지 않아 열려 있으면 본문 포커스를 가린다
        siteHeader.addEventListener('focusout', event => { if (event.relatedTarget && !siteHeader.contains(event.relatedTarget) && document.getElementById('nav').classList.contains('active')) toggleMenu(); });
    }

    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) entry.target.classList.add('visible');
            });
        }, { threshold: 0.1 });
        document.querySelectorAll('.fade-in').forEach((element) => observer.observe(element));
    } else {
        document.querySelectorAll('.fade-in').forEach((element) => element.classList.add('visible'));
    }
    </script>
</body>
</html>
