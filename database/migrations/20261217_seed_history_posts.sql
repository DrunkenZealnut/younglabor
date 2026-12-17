-- 소식·자료에 2026년에 한 일 넣기(2026-12-17). 원고: tools/seed-posts/*/post.md, 생성: php tools/seed-history-posts.php --sql
-- 활동 소식으로 공개하고 첫 화면 '새 소식'에 보이게 한다. 작성자는 가장 작은 admin_user.id. 같은 주소(slug)의 글이 있으면 건너뛴다(여러 번 실행해도 안전).
-- 캠페인 글(사진 4장)은 이 파일이 아니라 tools/publish-cardnews.py로 넣는다(tools/seed-history-posts.php 머리말 참고).

INSERT INTO content_posts (type, title, slug, summary, body, content_date, status, author_id, program_id, home_featured, published_at)
SELECT 'activity', '반도체고 노동안전교과서 기초연구 보고서를 냈습니다', 'textbook-research-report-2026', '반도체고 전공교과서 9권과 NCS 교육자료 86종을 분석했습니다. 교과서에서 찾은 안전보건 표현 가운데 구체적인 예방조치를 알려 주는 내용은 9.5%였습니다.',
  '2026년 11월, 『반도체고등학교 노동안전교과서 제작을 위한 기초연구보고서』를 냈습니다. 책임연구자는 박동욱 한국방송통신대학교 교수입니다.

반도체고 전공교과서 9권, 2,055쪽에서 안전보건 표현 1,207건을 찾았습니다. 그 가운데 구체적인 예방조치와 작업방법을 알려 주는 내용은 9.5%였습니다. 개발·제조·장비·재료 분야 NCS 교육자료 86종도 같은 방법으로 분석했습니다.

보고서는 반도체고 안전보건 교과서 15장 목차(안)를 제안합니다. 청쎈은 이 목차를 바탕으로 실제 교재 내용과 학습활동을 개발합니다.

11월 4일 「보이지 않는 청년의 노동을 보다」 마지막 회차에서 연구 내용을 발제하고 함께 토론했습니다.

보고서 소개와 PDF 내려받기: https://younglabor.kr/research/semiconductor-textbook',
  '2026-12-17', 'published', MIN(a.id), NULL, 1, NOW()
FROM admin_user a
WHERE NOT EXISTS (SELECT 1 FROM content_posts c WHERE c.type = 'activity' AND c.slug = 'textbook-research-report-2026')
HAVING MIN(a.id) IS NOT NULL;

INSERT INTO content_posts (type, title, slug, summary, body, content_date, status, author_id, program_id, home_featured, published_at)
SELECT 'activity', '「보이지 않는 청년의 노동을 보다」 2026 강좌를 마쳤습니다', 'youth-labor-course-1-2026', '2026년 10월부터 11월까지 네 번 만났습니다. 마지막 회차에는 온라인으로 30여 명이 함께했습니다.',
  '2026년 10월 14일부터 11월 4일까지 매주 수요일 저녁, 네 번 만났습니다. 직업계고에서, 지방의 공장에서, 학교 밖에서 잘 드러나지 않던 청년들의 일과 삶을 함께 봤습니다.

1회 · 신수연 「우리는 학생이자 노동자였다」 특성화고 학생들의 삶
2회 · 연혜원 「지연된 실패를 넘어」 공고생들의 일상과 고민
3회 · 천현우 「쇳밥일지, 그 후」 조선소에서 본 지역 청년 노동자의 삶
4회 · 박동욱 「보이지 않는 위험을 가르치다」 반도체고 노동안전교과서 기초연구 발제와 종합토론

마지막 회차에는 온라인으로 30여 명이 함께했습니다.

2027년 하반기에는 1기를 엽니다. 온라인을 기본으로 1~2회는 직접 만납니다.

회차 안내: https://younglabor.kr/work/programs/2026-youth-labor',
  '2026-12-17', 'published', MIN(a.id), (SELECT id FROM work_programs WHERE slug = '2026-youth-labor'), 1, NOW()
FROM admin_user a
WHERE NOT EXISTS (SELECT 1 FROM content_posts c WHERE c.type = 'activity' AND c.slug = 'youth-labor-course-1-2026')
HAVING MIN(a.id) IS NOT NULL;
