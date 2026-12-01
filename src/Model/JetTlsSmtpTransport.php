<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

final class JetPreDeliveryRefusal extends TransportException
{
}

/** Require TLS when requested, using Symfony 6.4's native TLS negotiation. */
final class JetTlsSmtpTransport extends EsmtpTransport
{
    private bool $upgrading = false;
    private bool $upgraded = false;
    private bool $enteredData = false;

    public function __construct(string $host, int $port, private bool $requireTls = true)
    {
        parent::__construct($host, $port, $requireTls ? null : false);
    }

    protected function doSend(#[\SensitiveParameter] SentMessage $message): void
    {
        $this->enteredData = false;
        try {
            parent::doSend($message);
        } catch (TransportExceptionInterface $error) {
            if ($this->enteredData) {
                throw $error;
            }
            throw new JetPreDeliveryRefusal('JET SMTP failed before message data could be submitted.');
        }
    }

    public function executeCommand(#[\SensitiveParameter] string $command, array $codes): string
    {
        if (str_starts_with($command, 'HELO ')) {
            $this->upgrading = $this->upgraded = false;
        }
        if ($this->requireTls && ($command === "DATA\r\n" || str_starts_with($command, 'AUTH ') || str_starts_with($command, 'MAIL FROM:'))
            && !$this->getStream()->isTLS() && !$this->upgraded) {
            throw new JetPreDeliveryRefusal('JET SMTP requires TLS.');
        }
        $reply = parent::executeCommand($command, $codes);
        if ($command === "DATA\r\n") {
            $this->enteredData = true;
        } elseif ($command === "STARTTLS\r\n") {
            $this->upgrading = true;
        } elseif ($this->upgrading && str_starts_with($command, 'EHLO ')) {
            // Symfony issues the second EHLO only after the STARTTLS handshake succeeds.
            $this->upgrading = false;
            $this->upgraded = true;
        }

        return $reply;
    }
}
