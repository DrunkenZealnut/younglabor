<?php
// 옛 지원사업 소개(/work/incubating/{연도})는 12-17 주인 결정으로 공개 화면에서 뺐다. 하는 일로 넘긴다(바닥글의 지원 표기는 남김)
require_once __DIR__.'/../config.php';
header('Location: '.url('work'),true,301);
exit;
