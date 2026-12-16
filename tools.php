<?php
// 예전 '온라인 도구'(/tools)는 '서비스'(/services)로 합쳤다
require_once __DIR__ . '/config.php';
header('Location: ' . url('services'), true, 301);
exit;
