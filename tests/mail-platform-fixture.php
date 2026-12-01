<?php

declare(strict_types=1);

// Offline stand-ins for the PrestaShop-bundled Symfony classes. No method opens a socket or process.
namespace Symfony\Component\Mime {
    final class Address
    {
        public function __construct(private string $address, private string $name = '')
        {
            if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
                throw new \InvalidArgumentException('synthetic invalid address');
            }
        }

        public function getAddress(): string { return $this->address; }
        public function getName(): string { return $this->name; }
    }

    final class Email
    {
        public Address $sender;
        public Address $recipient;
        public string $subject;
        public Part\TextPart $part;

        public function from(Address $sender): self { $this->sender = $sender; return $this; }
        public function to(Address $recipient): self { $this->recipient = $recipient; return $this; }
        public function subject(string $subject): self { $this->subject = $subject; return $this; }
        public function setBody(Part\TextPart $part): self { $this->part = $part; return $this; }

        public function toString(): string
        {
            $subject = '=?UTF-8?B?' . base64_encode($this->subject) . '?=';
            return 'From: ' . $this->sender->getAddress() . "\r\n"
                . 'To: ' . $this->recipient->getAddress() . "\r\n"
                . "Subject: $subject\r\n"
                . "MIME-Version: 1.0\r\n"
                . 'Content-Type: text/' . $this->part->subtype . '; charset=' . $this->part->charset . "\r\n"
                . "Content-Transfer-Encoding: " . $this->part->encoding . "\r\n\r\n"
                . chunk_split(base64_encode($this->part->body));
        }
    }
}

namespace Symfony\Component\Mime\Part {
    final class TextPart
    {
        public function __construct(public string $body, public string $charset, public string $subtype, public string $encoding)
        {
        }
    }
}

namespace Symfony\Component\Mime\Crypto {
    final class DkimSigner
    {
        public static int $signed = 0;

        public function __construct(string $key, string $domain, string $selector)
        {
            if ($key !== 'synthetic-key' || $domain !== 'example.invalid' || $selector !== 'fixture') {
                throw new \InvalidArgumentException('invalid synthetic DKIM configuration');
            }
        }

        public function sign(\Symfony\Component\Mime\Email $message): \Symfony\Component\Mime\Email
        {
            ++self::$signed;

            return $message;
        }
    }
}

namespace Symfony\Component\Mailer {
    final class Envelope
    {
        public function __construct(public \Symfony\Component\Mime\Address $sender, public array $recipients)
        {
        }
    }

    final class SentMessage
    {
        public function __construct(public \Symfony\Component\Mime\Email $message, public Envelope $envelope) {}
    }
}

namespace Symfony\Component\Mailer\Exception {
    interface TransportExceptionInterface extends \Throwable {}
    class TransportException extends \RuntimeException implements TransportExceptionInterface {}
    class UnexpectedResponseException extends TransportException {}
}

namespace Symfony\Component\Mailer\Transport {
    interface TransportInterface
    {
        public function send(\Symfony\Component\Mime\Email $message, \Symfony\Component\Mailer\Envelope $envelope): ?object;
    }

    class SendmailTransport implements TransportInterface
    {
        public function send(\Symfony\Component\Mime\Email $message, \Symfony\Component\Mailer\Envelope $envelope): ?object
        {
            return \FixtureLifecycle::captureMail($message, $envelope, 'sendmail');
        }
    }
}

namespace Symfony\Component\Mailer\Transport\Smtp {
    class EsmtpTransport implements \Symfony\Component\Mailer\Transport\TransportInterface
    {
        public string $username = '';
        public string $password = '';
        public int $restartThreshold = 0;
        public array $commands = [];
        private object $stream;
        private ?object $result = null;

        public function __construct(public string $host = 'localhost', public int $port = 0, public ?bool $tls = null)
        {
            $this->stream = new class($tls ?? ($port === 465)) {
                public array $options = [];
                public function __construct(private bool $tls) {}
                public function isTLS(): bool { return $this->tls; }
                public function setStreamOptions(array $options): void { $this->options = $options; }
            };
        }

        public function getStream(): object { return $this->stream; }
        public function setUsername(string $username): static { $this->username = $username; return $this; }
        public function setPassword(string $password): static { $this->password = $password; return $this; }
        public function setRestartThreshold(int $threshold): static { $this->restartThreshold = $threshold; return $this; }

        public function executeCommand(string $command, array $codes): string
        {
            $this->commands[] = $command;

            return (string) $codes[0];
        }

        public function send(\Symfony\Component\Mime\Email $message, \Symfony\Component\Mailer\Envelope $envelope): ?object
        {
            \FixtureLifecycle::$smtpConfigured = [
                'host' => $this->host, 'port' => $this->port, 'implicit' => $this->getStream()->isTLS(),
                'auth' => $this->username === 'synthetic-user' && $this->password === 'synthetic-password',
                'options' => $this->getStream()->options,
            ];

            $this->doSend(new \Symfony\Component\Mailer\SentMessage($message, $envelope));

            return $this->result;
        }

        protected function doSend(\Symfony\Component\Mailer\SentMessage $message): void
        {
            $recipient = $message->message->recipient->getAddress();
            if ((\FixtureLifecycle::$mailScript[$recipient] ?? '') !== 'smtp_start_failure') {
                $this->executeCommand("DATA\r\n", [354]);
            }
            $this->result = \FixtureLifecycle::captureMail($message->message, $message->envelope, 'smtp');
        }
    }
}
