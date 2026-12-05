<?php

namespace App\Modules\Caixa\Services;

use RuntimeException;

/** A Caixa rule said no; the message is already translated and is shown to the person. */
class CaixaException extends RuntimeException {}
