<?php

declare(strict_types=1);

namespace App\SupportDesk;

/** Approved public error responses for the customer Builder widget endpoint. */
enum BuilderWidgetNotice: string
{
    case InvalidWidgetInput = 'Review the widget choice and confirm your current password.';
    case ExactSupportOriginRequired = 'Use one exact HTTPS origin, with no path, wildcard or credentials.';
    case WidgetFormRequired = 'Use the Builder widget settings form.';
    case AccountChanged = 'Account changed. Reload Builder.';
    case UseOwnCustomerAccount = 'Use your own customer account to configure support.';
    case UseOwnAccount = 'Use your own account to configure support.';
    case SessionVerificationFailed = 'Session verification failed. Reload Builder before saving.';
    case ManagerSiteRequired = 'Choose a matching site from a support workspace you manage.';
    case AccountUnavailable = 'Support setup unavailable for this account.';
    case WebsiteUnavailable = 'Website unavailable.';
    case EnrolledWebsiteUnavailable = 'Enrolled Builder website unavailable.';
    case MethodNotAllowed = 'Method not allowed.';
    case PrimaryDomainRequired = 'Connect a primary HTTPS domain before choosing a support widget.';
    case DomainUnavailable = 'Website domain unavailable.';
    case DifferentRetrySettings = 'This retry identity belongs to different settings.';
    case SettingsChanged = 'Widget settings changed. Reload current settings before saving again.';
    case PasswordNotAccepted = 'Current password was not accepted.';
    case RateLimited = 'Too many requests. Please wait.';
    case SetupUnavailable = 'Builder support setup is not available.';
    case UnverifiedSettings = 'The widget settings could not be verified. Review the saved settings before retrying.';

    public static function fromSupportError(SupportError $error): self
    {
        $known = self::tryFrom($error->getMessage());
        return $known !== null && $known->status() === $error->status ? $known : self::UnverifiedSettings;
    }

    public function status(): int
    {
        return match ($this) {
            self::InvalidWidgetInput, self::ExactSupportOriginRequired, self::WidgetFormRequired => 400,
            self::AccountChanged => 401,
            self::UseOwnCustomerAccount, self::UseOwnAccount, self::SessionVerificationFailed, self::ManagerSiteRequired, self::AccountUnavailable => 403,
            self::WebsiteUnavailable, self::EnrolledWebsiteUnavailable => 404,
            self::MethodNotAllowed => 405,
            self::PrimaryDomainRequired, self::DomainUnavailable, self::DifferentRetrySettings, self::SettingsChanged => 409,
            self::PasswordNotAccepted => 422,
            self::RateLimited => 429,
            self::SetupUnavailable, self::UnverifiedSettings => 503,
        };
    }
}
