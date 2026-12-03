<?php

namespace OCA\TickyCRM\Service;

use OCP\IConfig;
use OCP\IL10N;
use OCP\ISession;
use OCP\IUserManager;
use OCP\Mail\IEMailTemplate;
use OCP\Mail\IMailer;
use Psr\Log\LoggerInterface;

class PublicTimeSession {
    private const CHALLENGE = 'ticky_crm.public_time.challenge';
    private const SESSION = 'ticky_crm.public_time.session';
    private const LAST_REQUEST = 'ticky_crm.public_time.last_request';
    private const ISSUE = 'public_time_code_issue';
    private const CODE_LIFETIME = 1800;
    private const SESSION_LIFETIME = 3600;
    private const RESEND_DELAY = 60;
    private const ATTEMPTS = 5;

    public function __construct(
        private ISession $session,
        private IUserManager $users,
        private IConfig $config,
        private IMailer $mailer,
        private IL10N $l10n,
        private LoggerInterface $logger,
    ) {}

    public function requestCode(string $email): void {
        $now = time();
        if ($now - (int)$this->session->get(self::LAST_REQUEST) < self::RESEND_DELAY) {
            return;
        }
        $this->session->set(self::LAST_REQUEST, $now);
        $this->session->remove(self::CHALLENGE);

        $matches = $this->users->getByEmail($email);
        if (count($matches) !== 1) {
            return;
        }
        $user = reset($matches);
        $address = $user->getEMailAddress();
        if (!$user->isEnabled() || $address === null || strcasecmp($address, $email) !== 0) {
            return;
        }

        $uid = $user->getUID();
        $previousIssue = $this->config->getUserValue($uid, 'ticky_crm', self::ISSUE);
        if ($now - (int)$previousIssue < self::RESEND_DELAY) {
            return;
        }
        $issue = $now . ':' . bin2hex(random_bytes(16));
        $code = sprintf('%08d', random_int(0, 99999999));
        $this->config->setUserValue($uid, 'ticky_crm', self::ISSUE, $issue);
        // The SMTP server may accept a message before the client times out waiting for its reply.
        $this->session->set(self::CHALLENGE, [
            'uid' => $uid,
            'email' => $address,
            'issue' => $issue,
            'hash' => password_hash($code, PASSWORD_DEFAULT),
            'until' => $now + self::CODE_LIFETIME,
            'attempts' => self::ATTEMPTS,
        ]);
        try {
            $message = $this->mailer->createMessage();
            $message->setTo([$address]);
            $message->useTemplate($this->createCodeTemplate($code));
            if ($this->mailer->send($message) !== []) {
                $this->logger->warning('Ticky CRM: delivery of a public time entry code failed.');
            }
        } catch (\Exception) {
            $this->logger->warning('Ticky CRM: delivery of a public time entry code failed.');
        }
    }

    private function createCodeTemplate(string $code): IEMailTemplate {
        $template = $this->mailer->createEMailTemplate('ticky_crm.PublicTimeCode');
        $template->setSubject($this->l10n->t('public_time_code_subject'));
        $template->addHeader();
        $heading = $this->l10n->t('public_time_code_heading');
        $template->addBodyText(
            htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '<br>'
                . '<strong style="font-size:20px;letter-spacing:1px">' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</strong>',
            $heading . "\n" . $code,
        );
        $template->addBodyText($this->l10n->t('public_time_code_instructions'));
        $template->addBodyText($this->l10n->t('public_time_code_unrequested'));
        $template->addFooter();
        return $template;
    }

    public function verify(string $code): bool {
        $challenge = $this->session->get(self::CHALLENGE);
        if ($challenge === null || $challenge['until'] <= time()) {
            $this->session->remove(self::CHALLENGE);
            return false;
        }
        $challenge['attempts']--;
        if ($challenge['attempts'] === 0) {
            $this->session->remove(self::CHALLENGE);
        } else {
            $this->session->set(self::CHALLENGE, $challenge);
        }

        if (!preg_match('/\A[0-9]{8}\z/', $code) || !password_verify($code, $challenge['hash'])) {
            return false;
        }
        $this->session->remove(self::CHALLENGE);
        $uid = $challenge['uid'];
        if ($this->config->getUserValue($uid, 'ticky_crm', self::ISSUE) !== $challenge['issue']
            || !$this->isActive($uid, $challenge['email'])) {
            return false;
        }

        $this->session->regenerateId(true, true);
        $this->session->set(self::SESSION, [
            'uid' => $uid,
            'email' => $challenge['email'],
            'until' => time() + self::SESSION_LIFETIME,
        ]);
        return true;
    }

    public function userId(): ?string {
        $state = $this->session->get(self::SESSION);
        if ($state === null || $state['until'] <= time() || !$this->isActive($state['uid'], $state['email'])) {
            return null;
        }
        return $state['uid'];
    }

    public function logout(): void {
        $this->session->remove(self::CHALLENGE);
        $this->session->remove(self::SESSION);
    }

    private function isActive(string $uid, string $email): bool {
        $user = $this->users->get($uid);
        return $user !== null && $user->isEnabled() && strcasecmp($user->getEMailAddress() ?? '', $email) === 0;
    }
}
