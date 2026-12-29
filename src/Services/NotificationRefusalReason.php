<?php

declare(strict_types=1);

namespace App\Services;

/** Fixed notices allowed in notification delivery history. */
enum NotificationRefusalReason: string
{
    case MissingRecipient = "Notification delivery requires a customer billing email.";
    case InvalidRecipient = "Transactional email requires a valid recipient address.";
    case MissingContent = "Transactional email requires a subject and message.";
    case UnsupportedTransport = "Unsupported notification email transport.";
    case MailRefused = "PHP mail transport failed to send transactional email.";
    case LogUnavailable = "Unable to create transactional email log directory.";
    case InvalidSubject = "Transactional email requires a valid single-line subject.";
    case LongSubject = "Transactional email subject is too long.";
    case InvalidHeaderByte = "Transactional email contains an invalid header byte.";
    case SenderDnsUnavailable = "The outgoing sender could not be verified. No mail was submitted.";
    case InvalidSender = "Transactional email requires a valid single-line sender.";
    case RecoveryRefused = "Account recovery mail was refused.";
}
