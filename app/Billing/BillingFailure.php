<?php

namespace App\Billing;

use RuntimeException;

// Only controlled codes: never attach a provider response, request or previous exception.
class BillingFailure extends RuntimeException {}
