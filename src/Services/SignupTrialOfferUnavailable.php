<?php

declare(strict_types=1);

namespace App\Services;

/** A new claim was refused before terms, dates or a service could be recorded. */
final class SignupTrialOfferUnavailable extends \RuntimeException
{
}
