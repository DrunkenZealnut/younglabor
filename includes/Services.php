<?php
/**
 * 청쎈이 만든 서비스(앱·웹서비스) — 한 곳에 모은 데이터.
 *
 * 새 서비스는 siteServices()에 항목 하나를 더하면 된다. 서비스 목록(/services),
 * 서비스별 소개(/services/{slug}), 헤더 '서비스' 메뉴가 모두 이 배열에서 그린다.
 * 문구는 각 서비스의 스토어 설명·사이트·저장소에서 확인한 것만 쓴다.
 *
 * 항목 필드
 *   slug      주소 /services/{slug}. 공유된 뒤에는 바꾸지 않는다(소문자·숫자·하이픈)
 *   type      'app'(스토어 앱) | 'web'(웹사이트) | 'channel'(영상 채널) — siteServiceTypes()의 키
 *   status    (선택) 'upcoming'이면 아직 열지 않음. opensLabel(예: '2027 상반기 공개')을 함께 채워 '준비 중' 대신 시점을 보인다. primary·links는 비워 두고(features·screens는 선택),
 *             소개 페이지는 바로가기 대신 개설 예정 블록(facts의 '개설 예정', upcomingNote)과 문의 경로를 보여 준다
 *   name, tagline(한 줄), intro(소개 문단), audience(누가 쓰나요)
 *   icon      정사각형 아이콘(선택). 없으면 이름 첫 글자 블록을 그린다
 *   primary   ['label' => 단추 글, 'url' => 바로가기]
 *   features  [['title', 'body'], ...]
 *   screens   [['src', 'caption'], ...] — screenOrientation이 'portrait'(폰)·'landscape'(웹), screenSize(선택) [가로, 세로]
 *   screensAiGenerated(선택) true면 장면마다 'AI 생성 이미지' 표기
 *   featuresTitle·screensTitle(선택) 섹션 제목(기본 '주요 기능'·'화면'), screensNote(선택) 화면 위 설명
 *   facts     ['라벨' => '값'], notes(주의 문장, 첫 줄 굵게), links([['label','url']])
 */

function siteServiceTypes(): array
{
    return [
        'app' => ['label' => '앱', 'title' => '앱', 'description' => '스마트폰에 설치해 쓰는 앱'],
        'web' => ['label' => '웹서비스', 'title' => '웹서비스', 'description' => '설치 없이 브라우저로 여는 웹사이트'],
        'channel' => ['label' => '영상 채널', 'title' => '영상 채널', 'description' => '영상으로 보고 듣는 채널'],
    ];
}

function siteServices(): array
{
    return [
        [
            'slug' => 'safecam',
            'type' => 'app',
            'name' => 'SafeCam',
            'icon' => 'assets/images/apps/safecam-icon.png',
            'tagline' => '작업장의 위험을 찍으면, AI가 위험 유형·등급·권고를 정리합니다.',
            'intro' => 'SafeCam은 일하는 사람이 작업 환경의 위험을 직접 기록하도록 돕는 앱입니다. 난간이 없는 곳, 바닥의 전선, 열린 개구부처럼 위험해 보이는 곳을 찍으면 AI가 분석해 리포트로 정리합니다.',
            'audience' => '작업 현장에서 위험을 발견하고 기록해 두고 싶은 노동자',
            'primary' => ['label' => 'App Store에서 받기', 'url' => 'https://apps.apple.com/kr/app/safecam/id6834228414'],
            'features' => [
                ['title' => '찍고, 가리고, 보냅니다', 'body' => '사진에 사람이 찍히면 기기가 얼굴을 찾아 모자이크하고, 명찰이나 차량 번호판은 직접 가릴 수 있습니다. 가린 사진만 분석을 위해 보내집니다.'],
                ['title' => 'AI 분석 리포트', 'body' => '위험 유형, 위험 등급, 권고 사항, 참고할 산업안전보건 법령 조문을 정리하고 PDF로 만들어 공유할 수 있습니다.'],
                ['title' => '사진 없이 기록', 'body' => '촬영이 어려운 곳에서는 작업 주제별 점검표로 기억을 기록합니다. 이 기록은 서버로 보내지 않고 기기에만 남습니다.'],
                ['title' => '안전 정보 찾기', 'body' => '장비나 작업 상황으로 안전 자료를 찾고, 화학물질 이름이나 CAS 번호로 한국산업안전보건공단이 공개하는 물질안전보건자료(MSDS)의 요점을 볼 수 있습니다.'],
                ['title' => '익명으로', 'body' => '이름·연락처·위치를 받지 않습니다. 서버의 사진과 분석 결과는 7일 뒤 자동으로 지워지고, 언제든 앱에서 직접 지울 수 있습니다.'],
            ],
            'screenOrientation' => 'portrait',
            'screens' => [
                ['src' => 'assets/images/apps/safecam-home.jpg', 'caption' => '홈 — 촬영, 사진 없이 기록, 장비·상황 검색'],
                ['src' => 'assets/images/apps/safecam-result.jpg', 'caption' => '분석 결과 — 위험 분류·등급·근거·권고'],
            ],
            'facts' => [
                '출시' => '2026년 11월 · App Store',
                '가격' => '무료',
                '지원 기기' => 'iPhone · iOS 16.4 이상',
                '계정' => '필요 없음 (익명 이용)',
            ],
            'notes' => [
                'AI 분석은 참고 정보이며 법적 효력이 없습니다. 작업의 안전 여부는 안전관리자의 확인이 필요합니다.',
                '자동 얼굴 인식은 작거나 옆을 본 얼굴을 놓칠 수 있으니 보내기 전에 확대해서 확인해 주세요.',
                'Android(Google Play) 버전은 아직 공개되지 않았습니다.',
            ],
            'links' => [
                ['label' => '개인정보 처리방침', 'url' => 'https://safecam-privacy.vercel.app/'],
                ['label' => '이용약관', 'url' => 'https://safecam-privacy.vercel.app/terms'],
                ['label' => '문의·데이터 삭제 안내', 'url' => 'https://safecam-privacy.vercel.app/support'],
            ],
        ],
        [
            'slug' => 'laborconsult',
            'type' => 'app',
            'name' => '기초 노동상담',
            'icon' => 'assets/images/apps/laborconsult-icon.png',
            'tagline' => '일하다 생긴 질문에, 법령·판례·행정해석을 근거로 답을 정리합니다.',
            'intro' => '기초 노동상담은 청년노동자인권센터가 운영하는 무료 노동법 정보 앱입니다. 임금·퇴직금·해고·연차·주휴수당·직장 내 괴롭힘처럼 일하면서 부딪히는 질문을 입력하면, AI가 근거와 함께 답변을 정리합니다.',
            'audience' => '기초 노동 문제를 확인하려는 청년노동자와 시민',
            'primary' => ['label' => 'App Store에서 받기', 'url' => 'https://apps.apple.com/kr/app/%EA%B8%B0%EC%B4%88-%EB%85%B8%EB%8F%99%EC%83%81%EB%8B%B4/id6835334701'],
            'features' => [
                ['title' => 'AI 노동상담', 'body' => '질문의 쟁점을 분석해 관련 법 조문과 판례를 함께 보여 줍니다. 계산이 필요한 질문에는 계산 결과 카드가 붙습니다.'],
                ['title' => '임금 계산기 흐름도', 'body' => '통상임금, 최저임금, 연장·야간·휴일수당, 주휴수당, 연차수당, 퇴직금, 실업급여, 육아휴직급여 등 24종의 계산 과정을 단계별로 보여 줍니다. 인터넷 연결 없이도 볼 수 있습니다.'],
                ['title' => '내 기록', 'body' => '받은 답변을 이 기기에만 저장해 언제든 다시 볼 수 있습니다.'],
                ['title' => '공유와 신고', 'body' => '답변을 공유하거나, 사실과 다른 답변을 바로 신고할 수 있습니다.'],
                ['title' => '기관 안내', 'body' => '상황에 맞는 노동청·노동위원회·근로복지공단 연락처를 알려 줍니다.'],
                ['title' => '자주 묻는 질문', 'body' => '많이 묻는 노동 문제를 주제별로 모았습니다.'],
            ],
            'screenOrientation' => 'portrait',
            'screens' => [
                ['src' => 'assets/images/apps/laborconsult-home.jpg', 'caption' => '상담 — 궁금한 점을 그대로 입력'],
                ['src' => 'assets/images/apps/laborconsult-answer.jpg', 'caption' => '답변 — 요건과 근거를 정리'],
                ['src' => 'assets/images/apps/laborconsult-calculators.jpg', 'caption' => '임금계산기 흐름도'],
            ],
            'facts' => [
                '출시' => '2026년 11월 · App Store',
                '가격' => '무료',
                '지원 기기' => 'iOS 15.0 이상',
                '계정' => '필요 없음',
            ],
            'notes' => [
                '답변은 AI가 생성한 일반 정보이며 법률 자문이 아닙니다. 중요한 사안은 노무사·변호사 등 전문가와 상담하세요.',
                '상담 답변을 만들기 위해 질문은 해외 AI 서비스로 전송됩니다. 처음 실행할 때 동의를 받으며, 동의하지 않아도 계산기 흐름도와 자주 묻는 질문은 이용할 수 있습니다.',
                'Android(Google Play) 버전은 아직 공개되지 않았습니다.',
            ],
            'links' => [
                ['label' => '개인정보 처리방침', 'url' => 'https://laborconsult.vercel.app/privacy.html'],
                ['label' => '웹에서 이용하기', 'url' => 'https://laborconsult.vercel.app/'],
            ],
        ],
        // 노동인권게임: laborgame.vercel.app 첫 화면·소개(/about)·게임 소개(/games/mart)와 저장소 README에서 확인 (2026-12-03)
        [
            'slug' => 'laborgame',
            'type' => 'web',
            'name' => '노동인권게임',
            'tagline' => '교실에서 폰과 교실 화면으로 함께 푸는, 청소년 노동인권·노동안전보건 방탈출 게임.',
            'intro' => '노동인권게임은 청소년 노동인권·노동안전보건 교육 게임 모음입니다. 학생은 폰으로 접속하고, 교실 앞 화면에 진행 상황이 함께 보입니다. 지금은 첫 알바 이야기 「퇴근시켜 주세요」와 직업계고 현장실습 이야기 「협약서에 없는 하루」를 운영합니다.',
            'audience' => '수능을 마친 고3, 직업계고 2~3학년 현장실습생, 일반 고등학생과 이들을 가르치는 선생님',
            'primary' => ['label' => '노동인권게임 열기', 'url' => 'https://laborgame.vercel.app/'],
            'features' => [
                ['title' => '퇴근시켜 주세요', 'body' => '수능 끝나고 시작한 첫 알바, 퇴근을 안 시켜 주는 가게에서 권리를 알아야 문이 열립니다. 1단계 25분·2단계 30분·3단계 35분, 난이도 3단계로 고를 수 있습니다.'],
                ['title' => '협약서에 없는 하루', 'body' => '현장실습 3일째, 아침에 본 협약서와 낮에 벌어지는 일이 다릅니다. 실습처 4곳 중 하나를 골라 그 하루를 겪는 25분 게임입니다.'],
                ['title' => '수업으로 함께', 'body' => '선생님이 이메일로 계정을 만들어 수업을 열고, 학생은 앱 설치나 가입 없이 QR 코드나 6자리 참여 코드로 들어옵니다. 수업은 50분 한 차시가 기준이고, 모둠·개인 참여를 고를 수 있습니다.'],
                ['title' => '혼자 플레이와 랭킹', 'body' => '수업이 아니어도 혼자 해 볼 수 있습니다. 끝까지 탈출하면 닉네임·걸린 시간·힌트 수가 기록되고, 상위 100위 안에 들면 공개 랭킹에 닉네임이 나옵니다.'],
                ['title' => '교사 자료실', 'body' => '게임별 수업자료와 학생용 첫 출근 체크리스트가 있고, 정답과 해설은 교사 계정으로 로그인해야 열립니다.'],
            ],
            'screenOrientation' => 'landscape',
            'screens' => [
                ['src' => 'assets/images/services/laborgame-home.jpg', 'caption' => '첫 화면 — 참여 코드 입력, 혼자 플레이, 게임 고르기'],
                ['src' => 'assets/images/services/laborgame-mart.jpg', 'caption' => '게임 소개 — 「퇴근시켜 주세요」 대상·인원·시간·배울 것'],
            ],
            'facts' => [
                '운영 중인 게임' => '퇴근시켜 주세요 · 협약서에 없는 하루',
                '이용' => '무료 · 웹 브라우저(학생은 폰)',
                '수업' => '50분 한 차시 기준',
                '학생 정보' => '닉네임과 아바타만 (이름·학교·연락처 묻지 않음)',
            ],
            'notes' => [
                '게임 속 법 문구는 노무사 같은 전문가의 감수를 아직 받지 않았습니다. 법령은 2026년 기준입니다.',
                '수업 기록(닉네임, 낸 답, 힌트 기록)과 랭킹 완주 기록은 기한 없이 보관합니다.',
            ],
            'links' => [
                ['label' => '노동인권게임 소개', 'url' => 'https://laborgame.vercel.app/about'],
                ['label' => '선생님: 수업 열기', 'url' => 'https://laborgame.vercel.app/host'],
            ],
        ],
        // SafeFactory: safefactory.kr 첫 화면·학습하기·MSDS·뉴스 페이지와 저장소(DrunkenZealnut/SafeFactory)에서 확인 (2026-12-03).
        // 저장소상 노동법 도메인은 꺼져 있어([LABORLAW_DISABLED]) 노동법 기능은 쓰지 않는다
        [
            'slug' => 'safefactory',
            'type' => 'web',
            'name' => 'SafeFactory',
            'tagline' => '반도체와 산업안전을 질문하고 배우는 AI 학습 플랫폼.',
            'intro' => 'SafeFactory는 반도체 분야 특성화고 학생을 위한 반도체·산업안전 AI 학습 플랫폼입니다. NCS 반도체 학습자료, 안전교육 자료, KOSHA 가이드와 물질안전보건자료(MSDS)를 한곳에서 검색하고, 궁금한 것을 AI에게 물어볼 수 있습니다.',
            'audience' => '반도체 분야 특성화고 학생과 교사, 산업안전을 배우려는 청년',
            'primary' => ['label' => 'SafeFactory 열기', 'url' => 'https://safefactory.kr/'],
            'features' => [
                ['title' => 'AI 학습하기', 'body' => '질문을 입력하면 AI가 관련 자료를 검색해 답변을 만듭니다. "클린룸에서 지켜야 할 안전수칙", "반도체 현장실습 시 주의사항"처럼 자유롭게 묻거나 키워드로 찾을 수 있습니다.'],
                ['title' => 'MSDS 검색', 'body' => '산업안전보건공단 물질안전보건자료를 화학물질 국문명·영문명, CAS 번호, UN 번호, KE 번호로 찾고, GHS 분류와 취급 주의사항을 확인합니다.'],
                ['title' => '노동안전 뉴스', 'body' => '산업재해, 안전규정, 정책 변경 등 노동안전 뉴스를 자동으로 모아 사고사례·법령개정·반도체·특성화고·직업교육 같은 분류로 보여 줍니다.'],
                ['title' => '반도체 8대 공정 지도', 'body' => '웨이퍼 제조부터 패키징까지 8대 공정을 관계도로 보여 주고, 공정을 눌러 관련 학습자료를 찾을 수 있습니다.'],
                ['title' => '공유질문과 커뮤니티', 'body' => '다른 학생들이 AI에게 물어본 질문과 답변을 모아 보고, 질문/답변·정보 공유·자유 게시판에서 이야기를 나눕니다.'],
            ],
            'screenOrientation' => 'landscape',
            'screens' => [
                ['src' => 'assets/images/services/safefactory-home.jpg', 'caption' => '첫 화면 — AI 질문, 반도체 8대 공정 지도'],
                ['src' => 'assets/images/services/safefactory-news.jpg', 'caption' => '노동안전 뉴스 — 사고사례·법령개정·반도체 등 분류별 뉴스'],
            ],
            'facts' => [
                '이용' => '무료 · 웹 브라우저',
                '자료' => 'NCS 반도체 · 안전교육 · KOSHA 가이드 · MSDS',
                '운영' => '청년노동자인권센터',
            ],
            'notes' => [
                'AI 답변은 참고용이며 법적 효력이 없습니다.',
                '서비스는 제작 중이라 내용과 기능이 바뀔 수 있습니다. 외부 서비스로 이동하면 SafeFactory의 이용약관과 개인정보 처리방침이 적용됩니다.',
            ],
            'links' => [
                ['label' => 'AI 학습하기', 'url' => 'https://safefactory.kr/learn'],
                ['label' => 'MSDS 검색', 'url' => 'https://safefactory.kr/msds'],
                ['label' => '노동안전 뉴스', 'url' => 'https://safefactory.kr/news'],
            ],
        ],
        // 유튜브 채널: 2027년 상반기 개설 예정. 채널 정보는 반도체영상제작하기 봇 답변(2026-12-07)에서 확인한 것만 쓴다.
        // 채널 이름은 미정 — 정해지면 name·facts['채널 이름']을 바꾼다. 채널을 열면 status를 빼고 primary·links(채널 주소)를 채우고, notes·intro·facts의 미개설 문구도 고친다.
        // 열리기 전에는 채널 주소, 구독자 수, 확정되지 않은 일정·이름·편성을 쓰지 않는다. 미리보기는 모두 AI 생성 이미지(표기 필수)
        [
            'slug' => 'youtube',
            'type' => 'channel',
            'status' => 'upcoming',
            'opensLabel' => '2027 상반기 공개',
            'name' => '청쎈 유튜브 채널',
            'tagline' => '반도체 공장의 공정과 그 안에서 일하는 사람의 안전을 잇는 이야기를 준비하고 있습니다.',
            'intro' => '청년노동자인권센터가 반도체 산업과 노동안전보건을 다루는 유튜브 채널을 2027년 상반기에 엽니다. "이게 이것 때문이었어?" 싶은 연결 이야기로 반도체 공장의 공정과 그 안에서 일하는 사람의 안전을 풀어 냅니다. 쉬운 설명을 뼈대로, 공정마다 숨은 위험요소와 대책을 함께 다룹니다.',
            'audience' => '청소년과 반도체에 관심 있는 누구나 (특성화고 학생·현장실습생 포함)',
            'upcomingNote' => '채널을 열면 이 페이지에서 주소와 첫 영상을 알려 드립니다.',
            'featuresTitle' => '시즌 1 숏폼 — 제작 중',
            'features' => [
                ['title' => '방진복은 누구를 보호할까?', 'body' => '클린룸과 방진복의 역사를 따라갑니다.'],
                ['title' => '620명의 조사가 20만 명의 기록이 되기까지', 'body' => '한국콘트롤데이타 노동자 건강조사에서 반도체 유해인자를 밝혀 온 운동까지 이어 봅니다.'],
                ['title' => '목장에서 시작된 AI 칩', 'body' => 'TSMC의 역사와 함께 파운드리, EUV, GAA, 패키징 기술을 풀어 봅니다.'],
            ],
            'screensTitle' => '미리보기',
            'screensNote' => '아래 장면은 모두 AI로 생성한 이미지입니다. 실제 영상에서는 바뀔 수 있습니다.',
            'screensAiGenerated' => true,
            'screenOrientation' => 'portrait',
            'screenSize' => [600, 1075],
            'screens' => [
                ['src' => 'assets/images/services/youtube-ep01-gown.jpg', 'caption' => '1화 — 클린룸의 방진복'],
                ['src' => 'assets/images/services/youtube-ep01-airflow.jpg', 'caption' => '1화 — 위에서 아래로 흐르는 클린룸 공기'],
                ['src' => 'assets/images/services/youtube-ep02-workbench.jpg', 'caption' => '2화 — 1977년 구로의 작업장'],
                ['src' => 'assets/images/services/youtube-ep02-ending.jpg', 'caption' => '2화 — 기록을 이어 온 사람들'],
                ['src' => 'assets/images/services/youtube-ep03-chip.jpg', 'caption' => '3화 — AI 칩'],
            ],
            'facts' => [
                '개설 예정' => '2027년 상반기',
                '채널 이름' => '공개 예정',
                '주제' => '반도체 공정 · 노동안전보건',
                '형식' => '세로 숏폼(9:16) · 1편 약 90~105초',
                '제작' => '단순화한 3D 애니메이션(AI 생성 이미지·영상) · AI 나레이션',
            ],
            'notes' => [
                '채널은 아직 열리지 않았습니다.',
                '시즌 1 다음에는 공정별 영상과 위험요소·대책, 소재·부품·장비(소부장) 같은 관련 산업 이야기를 이어 갈 계획입니다. 편성은 아직 정하지 않았습니다.',
                '채널 주소와 첫 영상은 채널을 연 뒤 이 페이지에 안내합니다.',
            ],
        ],
    ];
}

/** 종류별로 묶은 서비스. 서비스가 없는 종류는 빠진다 */
function siteServicesByType(): array
{
    $grouped = [];
    foreach (siteServiceTypes() as $type => $meta) {
        $items = array_values(array_filter(siteServices(), static fn(array $service): bool => $service['type'] === $type));
        if ($items) $grouped[$type] = ['meta' => $meta, 'services' => $items];
    }
    return $grouped;
}

/** 아직 열지 않은(준비 중) 서비스인가 */
function serviceIsUpcoming(?array $service): bool
{
    return ($service['status'] ?? '') === 'upcoming';
}

/** 아직 열지 않은 서비스의 시점 표시('2027 상반기 공개'). opensLabel이 없으면 '공개 예정' */
function serviceOpensLabel(array $service): string
{
    return (string)($service['opensLabel'] ?? '공개 예정');
}

function renderServiceStatus(array $service): void
{
    if (serviceIsUpcoming($service)) echo '<span class="service-status">' . serviceEscape(serviceOpensLabel($service)) . '</span>';
}

function siteService(string $slug): ?array
{
    foreach (siteServices() as $service) {
        if ($service['slug'] === $slug) return $service;
    }
    return null;
}

/** 서비스 소개 페이지 주소 */
function serviceUrl(array $service): string
{
    return url('services/' . $service['slug']);
}

function serviceEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

/** 아이콘 이미지, 없으면 이름 첫 글자 블록 */
function renderServiceIcon(array $service, int $size, string $alt = ''): void
{
    if (!empty($service['icon'])) {
        echo '<img class="service-icon" src="' . serviceEscape(assetUrl($service['icon'])) . '" width="' . $size . '" height="' . $size . '" alt="' . serviceEscape($alt) . '">';
        return;
    }
    $initial = mb_substr($service['name'], 0, 1, 'UTF-8');
    echo '<span class="service-icon service-icon-text" style="--icon-size:' . $size . 'px"' . ($alt === '' ? ' aria-hidden="true"' : ' role="img" aria-label="' . serviceEscape($alt) . '"') . '>' . serviceEscape($initial) . '</span>';
}

/** 바깥 링크 표시(새 창은 쓰지 않는다) */
function serviceExternalMark(string $hint = '외부 사이트'): string
{
    return ' <span aria-hidden="true">↗</span><span class="sr-only">(' . serviceEscape($hint) . ')</span>';
}
