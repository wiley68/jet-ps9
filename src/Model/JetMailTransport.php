<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use Mail;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\Transport\SendmailTransport;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Crypto\DkimSigner;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\TextPart;
use Throwable;

final class JetMailTransport
{
    private ?TransportInterface $transport = null;
    private ?Address $sender = null;
    private ?DkimSigner $signer = null;
    private string $state = 'failed';
    private string $headerValues = '';

    public function __construct(#[\SensitiveParameter] array $settings, string $senderName)
    {
        $configuredMethod = $settings['PS_MAIL_METHOD'];
        if (!in_array($configuredMethod, [1, '1', Mail::METHOD_SMTP, (string) Mail::METHOD_SMTP, Mail::METHOD_DISABLE, (string) Mail::METHOD_DISABLE], true)) {
            return;
        }
        $method = (int) $configuredMethod;
        if ($method === Mail::METHOD_DISABLE) {
            $this->state = 'disabled';
            return;
        }

        try {
            $from = $settings['PS_SHOP_EMAIL'];
            if (!JetBankMessage::validText($from) || !filter_var(trim($from), FILTER_VALIDATE_EMAIL)) {
                return;
            }
            $this->sender = new Address(trim($from), $senderName);
            $this->headerValues = trim($from) . "\n" . $senderName;
            if ($method === Mail::METHOD_SMTP) {
                $this->transport = $this->smtp($settings);
            } elseif ($method === 1) {
                $this->transport = new SendmailTransport();
            }
            if ($settings['PS_MAIL_DKIM_ENABLE'] && $settings['PS_MAIL_DKIM_KEY']
                && $settings['PS_MAIL_DKIM_DOMAIN'] && $settings['PS_MAIL_DKIM_SELECTOR']) {
                $this->signer = new DkimSigner($settings['PS_MAIL_DKIM_KEY'], $settings['PS_MAIL_DKIM_DOMAIN'], $settings['PS_MAIL_DKIM_SELECTOR']);
                $this->headerValues .= "\n" . $settings['PS_MAIL_DKIM_DOMAIN'] . "\n" . $settings['PS_MAIL_DKIM_SELECTOR'];
            }
            if ($this->transport !== null) {
                $this->state = 'ready';
            }
        } catch (Throwable $error) {
            // Diagnostics may contain credentials, an address or transport session data.
        }
    }

    private function smtp(#[\SensitiveParameter] array $settings): ?EsmtpTransport
    {
        $host = $settings['PS_MAIL_SERVER'];
        $port = $settings['PS_MAIL_SMTP_PORT'];
        $encryption = strtolower((string) $settings['PS_MAIL_SMTP_ENCRYPTION']);
        $encrypted = !in_array($encryption, ['', 'off', '0'], true);
        if (!is_string($host) || $host === '' || !preg_match('/\A(?:[a-z0-9._-]+|\[[a-f0-9:]+\])\z/i', $host)
            || !preg_match('/\A[0-9]{1,5}\z/', (string) $port) || (int) $port < 1 || (int) $port > 65535) {
            return null;
        }
        if ($encrypted && !extension_loaded('openssl')) {
            return null;
        }
        require_once __DIR__ . '/JetTlsSmtpTransport.php';
        $transport = new JetTlsSmtpTransport($host, (int) $port, $encrypted);
        $transport->getStream()->setStreamOptions(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);

        return $transport->setUsername((string) $settings['PS_MAIL_USER'])
            ->setPassword((string) $settings['PS_MAIL_PASSWD'])
            ->setRestartThreshold(PHP_INT_MAX);
    }

    public function available(): bool
    {
        return $this->state === 'ready';
    }

    public function send(
        string $recipient,
        #[\SensitiveParameter] string $subject,
        #[\SensitiveParameter] string $body,
        #[\SensitiveParameter] string $withholdIdentifier = ''
    ): string {
        if (!$this->available()) {
            return $this->state;
        }
        if ($withholdIdentifier !== '' && str_contains($this->headerValues, $withholdIdentifier)) {
            return 'withheld';
        }
        try {
            $to = new Address($recipient);
            // Base64 preserves the decoded CRLF bytes even through sendmail's LF conversion.
            $message = (new Email())->from($this->sender)->to($to)->subject($subject)
                ->setBody(new TextPart($body, 'UTF-8', 'plain', 'base64'));
            $envelope = new Envelope($this->sender, [$to]);
            if ($this->signer !== null) {
                $message = $this->signer->sign($message);
            }
        } catch (Throwable $error) {
            return 'failed';
        }

        try {
            return $this->transport->send($message, $envelope) === null ? 'uncertain' : 'accepted';
        } catch (JetPreDeliveryRefusal $error) {
            return 'failed';
        } catch (UnexpectedResponseException $error) {
            $code = $error->getCode();

            return $code >= 400 && $code < 600 ? 'failed' : 'uncertain';
        } catch (Throwable $error) {
            // A disconnect after DATA cannot establish whether the next hop queued it.
            return 'uncertain';
        }
    }
}
