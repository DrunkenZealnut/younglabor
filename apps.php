<?php
// 예전 앱 소개 주소(/apps). 앱과 웹서비스를 함께 담는 /services로 옮겼다.
// Location에 #을 붙이지 않는다: 브라우저가 원래 주소의 #safecam 같은 조각을 그대로 옮겨, 목록의 같은 id 카드로 간다.
require_once __DIR__ . '/config.php';
header('Location: ' . url('services'), true, 301);
exit;
