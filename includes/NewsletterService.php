<?php
/**
 * 소식 받기 — 이중 동의(본인 확인 메일)와 요청 횟수 제한.
 *
 * 1) request(): 이메일+동의를 받으면 newsletter_pending에 확인 토큰(해시만 저장)을 남기고 확인 메일을 보낸다.
 *    이때는 명부(inquiries, inquiry_type='newsletter')에 넣지 않는다.
 * 2) confirm(): 메일의 링크(/subscribe-confirm)에서 확인을 누르면 그때 명부에 넣고 대기 기록을 지운다.
 *
 * 횟수 제한: 같은 IP(해시) 1시간 SUBSCRIBE_IP_LIMIT회 넘으면 429. 같은 이메일 하루 SUBSCRIBE_EMAIL_LIMIT통 넘게는 확인 메일을 보내지 않는다
 * (남의 메일함에 메일 폭탄을 보내지 못하게). 이미 명부에 있거나 메일 한도를 넘긴 경우도 같은 안내를 돌려줘 가입 여부가 드러나지 않게 한다.
 * 메일은 기존 Mailer(SMTP, MAIL_SMTP_* 설정)로 보낸다.
 */
require_once __DIR__ . '/ContactValidation.php';

class NewsletterService
{
    public const IP_LIMIT_PER_HOUR = 5;
    public const EMAIL_LIMIT_PER_DAY = 3;
    public const TOKEN_TTL_HOURS = 48;
    public const RETENTION_DAYS = 3;
    private const LOCK_NAME = 'younglabor_newsletter';
    public const SENT_MESSAGE = '확인 메일을 보냈습니다. 메일의 링크를 눌러 확인해야 신청이 끝납니다. 메일이 보이지 않으면 스팸함도 살펴 주세요.';

    private PDO $pdo;
    /** @var callable(string $to, string $confirmUrl): bool */
    private $sendMail;
    /** @var callable(string $token): string */
    private $confirmUrl;

    public function __construct(PDO $pdo, callable $sendMail, callable $confirmUrl)
    {
        $this->pdo = $pdo;
        $this->sendMail = $sendMail;
        $this->confirmUrl = $confirmUrl;
    }

    /** 같은 받은편지함으로 가는 주소를 하나로 묶는 열쇠(소문자, '+' 뒤 꼬리표 제거, Gmail은 점 제거·googlemail 통일) */
    public static function recipientKey(string $email): string
    {
        $email = strtolower(trim($email));
        $at = strrpos($email, '@');
        if ($at === false) return $email;
        $local = substr($email, 0, $at);
        $domain = substr($email, $at + 1);
        $plus = strpos($local, '+');
        if ($plus !== false) $local = substr($local, 0, $plus);
        if ($domain === 'googlemail.com') $domain = 'gmail.com';
        if ($domain === 'gmail.com') $local = str_replace('.', '', $local);
        return $local . '@' . $domain;
    }

    public static function ipHash(string $ip): string
    {
        return hash('sha256', 'younglabor-subscribe|' . $ip);
    }

    /** @return array{status:int, body:array} */
    public function request(array $input, string $ip): array
    {
        $v = validateSubscribeInput($input);
        if ($v['errors']) return $this->result(400, false, '입력 내용을 확인해 주세요.', $v['errors']);
        $email = $v['values']['email'];
        $ipHash = self::ipHash($ip);

        // 횟수 확인과 기록(자리 잡기)을 한 잠금 안에서 끝낸다. 동시에 들어온 요청이 모두 한도 아래로 읽고 메일을 보내지 못하게.
        // 메일 발송은 잠금을 푼 뒤에 한다(느린 SMTP가 다른 요청을 막지 않게).
        if (!$this->lock()) return $this->result(503, false, '신청이 몰리고 있습니다. 잠시 후 다시 시도해 주세요.');
        try {
            self::purgeExpired($this->pdo);

            $q = $this->pdo->prepare('SELECT COUNT(*) FROM newsletter_pending WHERE ip_hash = ? AND created_at >= (NOW() - INTERVAL 1 HOUR)');
            $q->execute([$ipHash]);
            if ((int)$q->fetchColumn() >= self::IP_LIMIT_PER_HOUR) {
                return $this->result(429, false, '요청이 너무 많습니다. 한 시간쯤 뒤에 다시 시도해 주세요.');
            }

            // 하루 한도는 받는 사람 기준으로 센다: me+a@…·me+b@…·m.e@gmail.com처럼 한 받은편지함으로 가는 별칭은 같은 주소로 본다
            $key = self::recipientKey($email);
            $domain = substr($key, strrpos($key, '@') + 1);
            $domains = $domain === 'gmail.com' ? ['gmail.com', 'googlemail.com'] : [$domain];
            $q = $this->pdo->prepare('SELECT email FROM newsletter_pending WHERE token_hash IS NOT NULL AND created_at >= (NOW() - INTERVAL 1 DAY) AND (' . implode(' OR ', array_fill(0, count($domains), 'email LIKE ?')) . ')');
            $q->execute(array_map(static fn($d) => '%@' . addcslashes($d, '%_\\'), $domains));
            $mailedToday = 0;
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $sentTo) if (self::recipientKey((string)$sentTo) === $key) $mailedToday++;
            $q = $this->pdo->prepare("SELECT COUNT(*) FROM inquiries WHERE inquiry_type = 'newsletter' AND email = ?");
            $q->execute([$email]);
            $subscribed = (int)$q->fetchColumn() > 0;

            if ($subscribed || $mailedToday >= self::EMAIL_LIMIT_PER_DAY) {
                // 메일은 보내지 않지만 요청 횟수에는 센다
                $this->pdo->prepare('INSERT INTO newsletter_pending(email, token_hash, ip_hash) VALUES (?, NULL, ?)')->execute([$email, $ipHash]);
                return $this->result(200, true, self::SENT_MESSAGE);
            }

            // 메일 한 통 몫을 잠금 안에서 먼저 기록해 둔다(다음 요청은 이 기록까지 세어 한도를 판단한다)
            $token = bin2hex(random_bytes(32));
            $this->pdo->prepare('INSERT INTO newsletter_pending(email, token_hash, ip_hash) VALUES (?, ?, ?)')->execute([$email, hash('sha256', $token), $ipHash]);
            $id = (int)$this->pdo->lastInsertId();
        } finally {
            $this->unlock();
        }

        try { $sent = (bool)($this->sendMail)($email, ($this->confirmUrl)($token)); } catch (Throwable $e) { $sent = false; }
        if (!$sent) {
            // 보내지 못한 토큰은 쓸 수 없게 지우되, 횟수 기록은 남긴다
            $this->pdo->prepare('UPDATE newsletter_pending SET token_hash = NULL WHERE id = ?')->execute([$id]);
            error_log('Subscribe confirmation mail unavailable');
            return $this->result(503, false, '확인 메일을 보내지 못했습니다. 잠시 후 다시 시도하거나 admin@younglabor.kr로 알려 주세요.');
        }
        return $this->result(200, true, self::SENT_MESSAGE);
    }

    /** 확인 링크 처리. 성공하면 명부에 넣는다 @return array{ok:bool, message:string} */
    public function confirm(string $token): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) return ['ok' => false, 'message' => '확인 링크가 올바르지 않습니다.'];
        $expired = ['ok' => false, 'message' => '확인 링크가 만료되었거나 이미 사용되었습니다. 소식 받기를 다시 신청해 주세요.'];
        self::purgeExpired($this->pdo);
        // 같은 링크를 두 번 눌러도(또는 같은 이메일의 다른 링크가 겹쳐도) 명부에 한 번만 들어가게, 잠금과 트랜잭션 안에서 토큰을 다시 확인하고 쓴다
        if (!$this->lock()) return ['ok' => false, 'message' => '잠시 후 다시 눌러 주세요.'];
        try {
            $this->pdo->beginTransaction();
            try {
                $q = $this->pdo->prepare('SELECT id, email FROM newsletter_pending WHERE token_hash = ? AND created_at >= (NOW() - INTERVAL ' . self::TOKEN_TTL_HOURS . ' HOUR) FOR UPDATE');
                $q->execute([hash('sha256', $token)]);
                $row = $q->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    $this->pdo->rollBack();
                    return $expired;
                }
                $q = $this->pdo->prepare("SELECT COUNT(*) FROM inquiries WHERE inquiry_type = 'newsletter' AND email = ?");
                $q->execute([$row['email']]);
                if ((int)$q->fetchColumn() === 0) {
                    $this->pdo->prepare("INSERT INTO inquiries(inquiry_type, name, email, message, status, created_at) VALUES ('newsletter', '', ?, ?, 'new', NOW())")
                        ->execute([$row['email'], '소식 받기 신청 · 이메일 확인 완료(이중 동의)']);
                }
                // 같은 이메일의 남은 확인 토큰은 모두 무효로(횟수 기록은 남긴다)
                $this->pdo->prepare('UPDATE newsletter_pending SET token_hash = NULL WHERE email = ?')->execute([$row['email']]);
                $this->pdo->commit();
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                throw $e;
            }
        } finally {
            $this->unlock();
        }
        return ['ok' => true, 'message' => '확인되었습니다. 이제 청쎈 소식을 이메일로 보내 드립니다.'];
    }

    /**
     * 확인하지 않은 신청·요청 기록(IP 해시 포함)을 3일이 지나면 지운다.
     * 새 신청이 없어도 지워지도록 공개 페이지 방문(PageTracker)·관리 화면·확인 페이지에서도 부른다. 표가 아직 없으면 조용히 넘어간다.
     */
    public static function purgeExpired(PDO $pdo): void
    {
        try {
            $pdo->exec('DELETE FROM newsletter_pending WHERE created_at < (NOW() - INTERVAL ' . self::RETENTION_DAYS . ' DAY)');
        } catch (Throwable $e) {
            error_log('Newsletter purge skipped');
        }
    }

    /** Mailer::send()에 넘길 본문. Mailer는 'Content-Transfer-Encoding: base64' 머리글만 붙이고 본문을 그대로 쓰므로 여기서 인코딩한다(76자 줄바꿈) */
    public static function confirmationMailPayload(string $confirmUrl): string
    {
        return chunk_split(base64_encode(self::confirmationMailBody($confirmUrl)), 76, "\r\n");
    }

    public static function confirmationMailBody(string $confirmUrl): string
    {
        $url = htmlspecialchars($confirmUrl, ENT_QUOTES, 'UTF-8');
        return '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="font-family:-apple-system,BlinkMacSystemFont,sans-serif;line-height:1.7;color:#111">'
            . '<p>청년노동자인권센터(청쎈) 소식 받기 신청을 확인해 주세요.</p>'
            . '<p><a href="' . $url . '" style="display:inline-block;padding:12px 20px;background:#111;color:#fff;text-decoration:none">소식 받기 확인하기</a></p>'
            . '<p>버튼이 열리지 않으면 이 주소를 브라우저에 붙여 넣어 주세요.<br>' . $url . '</p>'
            . '<p>링크는 ' . self::TOKEN_TTL_HOURS . '시간 동안 쓸 수 있습니다. 직접 신청하지 않았다면 이 메일을 무시해 주세요. 확인하지 않으면 명부에 넣지 않습니다.</p>'
            . '</body></html>';
    }

    /** 신청·확인을 한 줄로 세우는 MySQL 이름 잠금(연결 단위). 5초 안에 못 얻으면 false */
    private function lock(): bool
    {
        return (int)$this->pdo->query("SELECT GET_LOCK('" . self::LOCK_NAME . "', 5)")->fetchColumn() === 1;
    }

    private function unlock(): void
    {
        try { $this->pdo->query("SELECT RELEASE_LOCK('" . self::LOCK_NAME . "')")->fetchAll(); } catch (Throwable $e) { error_log('Newsletter lock release failed'); }
    }

    private function result(int $status, bool $success, string $message, array $errors = []): array
    {
        $body = ['success' => $success, 'message' => $message];
        if ($errors) $body['errors'] = $errors;
        return ['status' => $status, 'body' => $body];
    }
}
