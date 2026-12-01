<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use DomainException;
use Throwable;

/** An existing application outcome with a code-defined diagnostic condition. */
final class JetSubmissionFailure extends DomainException
{
    public function __construct(string $code, public readonly string $condition, ?Throwable $previous = null)
    {
        parent::__construct($code, 0, $previous);
    }
}
