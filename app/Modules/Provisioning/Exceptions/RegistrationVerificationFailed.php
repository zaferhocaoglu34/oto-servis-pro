<?php

namespace App\Modules\Provisioning\Exceptions;

use RuntimeException;

/**
 * Kayıt doğrulama kodu hatalı, süresi dolmuş ya da deneme hakkı bitmiş.
 */
class RegistrationVerificationFailed extends RuntimeException {}
