<?php

namespace App\Modules\Core\Exceptions;

use DomainException;
use Illuminate\Validation\ValidationException;

/**
 * Kullanıcıya gösterilecek iş kuralı ihlali (örn. "Aracı olan müşteri silinemez").
 * field, hatanın formda hangi alanın altında gösterileceğidir.
 */
class BusinessRuleViolation extends DomainException
{
    public function __construct(string $message, public readonly string $field = 'form')
    {
        parent::__construct($message);
    }

    public function toValidationException(): ValidationException
    {
        return ValidationException::withMessages([$this->field => $this->getMessage()]);
    }
}
