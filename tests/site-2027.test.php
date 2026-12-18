<?php
// 2027 재구성 1단계: 하는 일 3분류·옛 주소 넘김·시점 표시·운영위원 역할·소식 받기 검증
$root = dirname(__DIR__);
function fail2027(string $m): void { fwrite(STDERR, $m . "\n"); exit(1); }
$_SERVER['HTTP_HOST'] = 'localhost:8080';
require $root . '/config.php';
require $root . '/includes/Plan2027.php';
require $root . '/includes/ContactValidation.php';
require $root . '/includes/Services.php';

// 하는 일 = 신청서의 3개 사업활동, 주소는 .htaccess·개발 라우터와 같다
$cats = siteWorkCategories();
if (array_keys($cats) !== ['content', 'school', 'voice']) fail2027('하는 일 3분류 순서가 다릅니다.');
if (array_column($cats, 'verb') !== ['만든다', '만난다', '바꾼다']) fail2027('만든다·만난다·바꾼다가 아닙니다.');
foreach ($cats as $slug => $c) {
    if (!$c['units']) fail2027("$slug: 단위사업이 없습니다.");
    foreach ($c['units'] as $u) {
        if (trim($u['when']) === '' || str_contains($u['when'], '준비 중')) fail2027("$slug/{$u['title']}: 시점 표시가 없습니다.");
        foreach ($u['links'] as $l) if (!str_starts_with($l['href'], 'https://') && !preg_match('~^[a-z0-9/#-]+$~', $l['href'])) fail2027("{$u['title']}: 링크 형식이 잘못됐습니다.");
    }
}
if (!str_contains(file_get_contents($root . '/.htaccess'), 'RewriteRule ^work/(content|school|voice)/?$ work/category.php?slug=$1')) fail2027('.htaccess에 3분류 주소가 없습니다.');
if (!str_contains(file_get_contents($root . '/tests/support/dev-router.php'), "'~^/work/(content|school|voice)/?$~'=>'work/category.php'")) fail2027('개발 라우터에 3분류 주소가 없습니다.');

// 옛 4분류 주소 → 새 주소, 모르는 slug는 404
foreach (['education' => 'work/content', 'tools' => 'work/content', 'community' => 'work/school', 'voice' => 'work/voice', 'missing' => null] as $old => $new) {
    if (legacyWorkAreaTarget($old) !== $new) fail2027("/work/areas/$old 넘김이 잘못됐습니다.");
}

// 운영위원은 실명 없이 역할만(신청서의 박**·민**·김** 같은 이름이 들어가지 않는다)
$roles = siteOperatingRoles();
if (count($roles) !== 4) fail2027('운영위원 역할은 4개입니다.');
foreach ($roles as $r) if (preg_match('/[박민김]\*\*|김동규|박내현|김도현|민경인/u', $r)) fail2027('운영위원 실명이 들어 있습니다.');
foreach (['about.php', 'includes/Plan2027.php'] as $f) if (preg_match('/김동규|박내현|김도현|민경인/u', file_get_contents($root . '/' . $f))) fail2027("$f에 운영위원 실명이 있습니다.");

// 예정인 서비스에는 시점을 표시하고, 공개된 채널에는 개설 일정을 표시하지 않는다
ob_start(); renderServiceStatus(['status' => 'upcoming', 'opensLabel' => '2027 상반기 공개']); $status = ob_get_clean();
if (!str_contains($status, '2027 상반기 공개') || str_contains($status, '준비 중')) fail2027('서비스 상태 표시가 시점이 아닙니다.');
$youtubeUnits = array_values(array_filter($cats['content']['units'], static fn($unit) => in_array('services/youtube', array_column($unit['links'], 'href'), true)));
if (count($youtubeUnits) !== 1 || $youtubeUnits[0]['when'] !== '공식 채널') fail2027('유튜브 단위사업이 현재 채널 상태를 안내하지 않습니다.');
foreach (['index.php', 'includes/header.php', 'services/view.php', 'club.php', 'join.php'] as $f) if (str_contains(file_get_contents($root . '/' . $f), "'준비 중'") || str_contains(file_get_contents($root . '/' . $f), '>준비 중<')) fail2027("$f에 '준비 중' 표시가 남아 있습니다.");

// 이름 맞추기: AI 바이브코딩체험단
$club = file_get_contents($root . '/club.php');
require_once $root . '/includes/WorkPresenter.php';
if (CLUB_RECRUITMENT_LABEL !== '2027년 모집' || !str_contains($club, 'CLUB_RECRUITMENT_LABEL')) fail2027('체험단 모집 표기는 CLUB_RECRUITMENT_LABEL(2027년 모집)을 써야 합니다.');
foreach (['AI 바이브코딩체험단', '3~12월', '학생 10명'] as $needle) if (!str_contains($club, $needle)) fail2027("체험단 페이지에 '$needle'이 없습니다.");
if (str_contains(strip_tags(preg_replace('~//.*~', '', $club)), '바이브코딩동아리')) fail2027('체험단 페이지에 옛 이름이 보입니다.');

// 소식 받기: 이메일+동의 필수, 문의함 유형 newsletter
$ok = validateSubscribeInput(['email' => 'a@example.org', 'consent' => 'yes']);
if ($ok['errors'] || $ok['values']['inquiry_type'] !== 'newsletter') fail2027('정상 소식 받기가 거절됩니다.');
$bad = validateSubscribeInput(['email' => 'nope', 'consent' => '']);
if (!isset($bad['errors']['email'], $bad['errors']['consent'])) fail2027('이메일·동의 검증이 빠졌습니다.');
if (validateSubscribeInput(['email' => ['x'], 'consent' => 'yes'])['errors'] === []) fail2027('배열 이메일을 받습니다.');
if (inquiryTypeLabel('newsletter') !== '소식 받기') fail2027('관리 화면에 소식 받기 유형 이름이 없습니다.');
ob_start(); renderSubscribeForm('t'); $form = ob_get_clean();
foreach (['type="email"', 'name="consent"', 'required', htmlspecialchars(url('privacy') . '#subscribe', ENT_QUOTES), htmlspecialchars(url('api/subscribe.php'), ENT_QUOTES)] as $needle) if (!str_contains($form, $needle)) fail2027("소식 받기 폼에 '$needle'이 없습니다.");
if (!str_contains(file_get_contents($root . '/privacy.php'), 'id="subscribe"')) fail2027('개인정보 안내에 소식 받기 항목이 없습니다.');
// 소식 받기 이중 동의: 신청 API는 명부(inquiries)에 직접 넣지 않고, 확인 페이지는 GET으로 확정하지 않는다
$api = file_get_contents($root . '/api/subscribe.php');
if (str_contains($api, 'INSERT INTO inquiries') || !str_contains($api, 'NewsletterService')) fail2027('신청 API가 확인 없이 명부에 넣습니다.');
$confirmPage = file_get_contents($root . '/subscribe-confirm.php');
$postAt = strpos($confirmPage, 'if($_SERVER[\'REQUEST_METHOD\']===\'POST\'){'); $confirmAt = strpos($confirmPage, '->confirm(');
if ($postAt === false || $confirmAt === false || $confirmAt < $postAt || substr_count($confirmPage, '->confirm(') !== 1) fail2027('확인 페이지가 POST에서만 확정해야 합니다.');
// 함께하는 곳: 협약·협력 기관 이름은 첫 화면에 공개하지 않는다(아름다운재단 지원 표기와 안내 문구만)
$home = file_get_contents($root . '/index.php');
// 12-17 주인 결정: 2027 한눈에(올해의 흐름)와 인큐베이팅 소개 구역을 뺀다. 바닥글의 작은 지원 표기는 남긴다
foreach (['index.php', 'work/index.php', 'about.php'] as $f) { $src = file_get_contents($root . '/' . $f); foreach (['renderTimeline2027', '올해의 흐름', '2027 한눈에', 'partners-home', '인큐베이팅', '재정·지원', 'renderWorkTabs'] as $gone) if (str_contains($src, $gone)) fail2027("{$f}에 뺀 구역({$gone})이 남아 있습니다."); }
if (function_exists('siteTimeline2027') || str_contains(file_get_contents($root . '/includes/Plan2027.php'), 'siteTimeline2027')) fail2027('2027 일정 데이터가 남아 있습니다.');
if (!str_contains(file_get_contents($root . '/work/incubating.php'), "header('Location: '.url('work'),true,301)")) fail2027('옛 지원사업 주소가 하는 일로 넘어가지 않습니다.');
$footer = file_get_contents($root . '/includes/footer.php');
if (!str_contains($footer, 'siteSupportPartners()') || !str_contains($footer, 'beautiful-foundation-ci.png')) fail2027('바닥글 지원 표기가 없습니다.');
foreach (['반올림', '우리동네노동권찾기', '교육청', '한비네', '노동환경건강연구소', '희망씨'] as $org) if (str_contains($home, $org)) fail2027("첫 화면에 기관 이름($org)이 있습니다.");
// 체험단 이름: 시드와 운영 DB용 SQL
if (str_contains(file_get_contents($root . '/includes/RenewalSeed.php'), '바이브코딩동아리')) fail2027('시드에 옛 이름이 남아 있습니다.');
$renameSql = file_get_contents($root . '/database/migrations/20261217_rename_vibecoding_club.sql');
if (!str_contains($renameSql, "SET title = 'AI 바이브코딩체험단'") || !str_contains($renameSql, "slug = 'vibecoding-club' AND title = '바이브코딩동아리'")) fail2027('체험단 이름 변경 SQL이 없습니다.');
// 소식 받기 만료 기록 정리: 새 신청과 무관한 경로(공개 방문·관리 화면)에서도 돈다
foreach (['includes/PageTracker.php', 'admin/dashboard.php', 'admin/contacts.php'] as $f) if (!str_contains(file_get_contents($root . '/' . $f), 'NewsletterService::purgeExpired(')) fail2027("$f에서 만료 기록을 정리하지 않습니다.");
// 메일 대신 로그(MAIL_LOG_ONLY)는 로컬에서만
if (!preg_match("/isLocal\(\) && filter_var\(env\('MAIL_LOG_ONLY'/", $api)) fail2027('MAIL_LOG_ONLY가 로컬로 제한되지 않았습니다.');
// 확인 메일 본문: Mailer가 base64 머리글을 붙이므로 인코딩된 본문을 넘겨야 링크가 보인다
require_once $root . '/includes/NewsletterService.php';
if (!str_contains($api, 'NewsletterService::confirmationMailPayload(') || str_contains($api, 'confirmationMailBody(')) fail2027('확인 메일 본문을 base64로 넘기지 않습니다.');
$payload = NewsletterService::confirmationMailPayload('https://younglabor.kr/subscribe-confirm?token=' . str_repeat('a', 64));
if (max(array_map('strlen', explode("\r\n", $payload))) > 76 || !str_contains((string)base64_decode(str_replace("\r\n", '', $payload), true), 'subscribe-confirm?token=' . str_repeat('a', 64))) fail2027('확인 메일 base64 본문이 올바르지 않습니다.');
// 방향 카드의 미래 일정 라벨에는 '예정' 아이콘(화면낭독기용 이름 포함)
ob_start(); renderDirectionGrid(); $grid = ob_get_clean();
if (substr_count($grid, 'class="upcoming-icon" role="img" aria-label="예정"') !== count(array_filter(siteWorkCategories(), static fn($c) => !empty($c['highlightUpcoming'])))) fail2027('방향 카드 예정 아이콘 수가 다릅니다.');
if (!str_contains($grid, '교과서, 앱, 영상 등 노동안전보건 콘텐츠를 만듭니다.')) fail2027('콘텐츠 카드 설명이 다릅니다.');
if (preg_match('/노동안전(?!보건)(교육| 콘텐츠|을 )/u', $grid . file_get_contents($root . '/includes/Plan2027.php'))) fail2027("'노동안전보건'으로 맞추지 않은 문구가 있습니다.");
echo "PASS 2027 재구성 1단계\n";
// 첫 화면 방향 카드 제목(주인 문구)과 체험단 일정에서 '2월'을 뺀 것
ob_start(); renderDirectionGrid(); $grid2 = ob_get_clean();
foreach (['교육 현장 당사자들의 이야기가 안전한 일터로 이어질 수 있도록!', '인식 개선과 제도화 모색', '2027년 AI 바이브코딩체험단 모집'] as $needle) if (!str_contains($grid2, $needle)) fail2027("방향 카드에 '$needle'이 없습니다.");
if (siteWorkCategories()['school']['title'] !== '학교와 청소년 만나기') fail2027('학교 분류 이름은 짧은 이름을 유지해야 합니다.');
foreach (['includes/Plan2027.php', 'club.php', 'join.php'] as $f) if (str_contains(file_get_contents(dirname(__DIR__) . '/' . $f), '2월 모집')) fail2027("$f 에 '2월 모집'이 남아 있습니다.");
// 2026 「보이지 않는…」은 기수 없이 '2026 강좌', 2027 하반기 과정이 1기. 2기라는 말은 쓰지 않는다
$r = dirname(__DIR__);
foreach (['includes/Plan2027.php', 'work/program.php', 'tools/seed-posts/youth-labor-course-1-2026/post.md', 'database/migrations/20261217_seed_history_posts.sql'] as $f) {
    $src = file_get_contents($r . '/' . $f);
    if (str_contains($src, '2기') || str_contains($src, '1기를 마쳤') || str_contains($src, '1기 기록') || str_contains($src, '1기(2026')) fail2027("$f 에 옛 기수 표기가 남아 있습니다.");
}
if (siteWorkCategories()['voice']['title'] !== '인식 개선과 제도화 모색') fail2027('알리기 분류 이름이 다릅니다.');
if (!str_contains($grid2, 'href="' . url('research/semiconductor-textbook') . '"') || !str_contains($grid2, '기초연구 보고서 보기')) fail2027('콘텐츠 카드에 기초연구 보고서 링크가 없습니다.');
if (preg_match('~<a\b(?:(?!</a>).)*<a\b~s', $grid2)) fail2027('방향 카드에 링크 안 링크가 있습니다.');
echo "PASS 12-17 주인 피드백\n";
// 세부 페이지도 첫 화면 지향 문장·세 방향·체험단 설명과 맞춘다(12-17)
if (siteMission()['lead'] !== '청쎈은 중소·영세 제조업 청년노동자가 안전하게 일할 수 있는 일터를 만들고자 노동안전보건교육의 제도화에 힘씁니다.') fail2027('지향 문장이 다릅니다.');
foreach (['work/index.php' => '사회에 알립니다', 'club.php' => '자연스럽게 다룹니다', 'services/index.php' => '노동안전을', 'includes/Services.php' => '노동안전을 다루는'] as $f => $old) if (str_contains(file_get_contents($r . '/' . $f), $old)) fail2027("$f 에 옛 문구 '$old'이 남아 있습니다.");
if (!str_contains(file_get_contents($r . '/club.php'), '일상의 문제부터 전공교과서 학습까지')) fail2027('체험단 설명이 첫 화면과 다릅니다.');
// 게시판 등 프로그램 카드의 체험단 상태도 '상시모집' 대신 같은 표기(접수를 닫으면 '접수 종료')
$clubRow = ['kind' => 'club', 'slug' => 'vibecoding-club', 'status' => 'published', 'recruitment_status' => 'open', 'recruitment_mode' => 'rolling', 'deadline_at' => null, 'application_url' => 'https://example.org/apply'];
if (programStateLabel($clubRow) !== '2027년 모집' || programStateLabel(['recruitment_status' => 'closed'] + $clubRow) !== '접수 종료') fail2027('체험단 카드 상태 표기가 다릅니다.');
if (programStateLabel(['kind' => 'course', 'slug' => 'x'] + $clubRow) !== '상시모집') fail2027('다른 프로그램의 상시모집 표기는 그대로여야 합니다.');
if (!str_contains(siteWorkCategories()['voice']['summary'], '인식을 바꾸고 제도화를 모색합니다')) fail2027('알리기 설명이 다릅니다.');
echo "PASS 세부 페이지 문구\n";
