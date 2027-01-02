<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;
use DateTimeImmutable;
use DateTimeZone;

class OnboardingService
{
    /**
     * @param array<mixed> $service
     * @return array<mixed>
     */
    public function serviceChecklist(array $service): array
    {
        $steps = match ((string) ($service['service_type'] ?? '')) {
            'email_service' => $this->emailChecklist($service),
            'website_hosting' => $this->hostingChecklist($service),
            default => $this->genericChecklist($service),
        };

        $completed = 0;
        $total = 0;
        $requiredNext = null;
        $optionalNext = null;
        $allDoneLabel = ($service['service_type'] ?? null) === 'website_hosting' ? 'Saved launch steps complete' : 'Setup recorded';

        foreach ($steps as $step) {
            if (!empty($step['optional'])) {
                if ($step['status'] !== 'complete') {
                    $optionalNext ??= $step;
                }
                continue;
            }
            $total++;
            if ($step['status'] === 'complete') {
                $completed++;
            } else {
                $requiredNext ??= $step;
            }
        }

        $progress = $total > 0 ? intdiv($completed * 100, $total) : 100;

        return [
            'steps' => $steps,
            'completed' => $completed,
            'total' => $total,
            'progress' => $progress,
            'status_label' => $requiredNext !== null ? $this->statusLabel((string) $requiredNext['status']) : $allDoneLabel,
            'next_step' => $requiredNext ?? $optionalNext,
        ];
    }

    /**
     * @param array<int, array<mixed>> $services
     * @return array<mixed>
     */
    public function dashboardSummary(array $services): array
    {
        $waiting = null;
        $optional = null;

        foreach ($services as $service) {
            $checklist = $service['onboarding'] ?? null;

            if (!is_array($checklist) || empty($checklist['next_step'])) {
                continue;
            }

            /** @var array<mixed> $nextStep */
            $nextStep = $checklist['next_step'];

            $summary = [
                'title' => (string) ($nextStep['title'] ?? 'Continue setup'),
                'description' => (string) ($nextStep['description'] ?? 'Finish the next setup task.'),
                'action_label' => (string) ($nextStep['action_label'] ?? 'Open service'),
                'action_url' => (string) ($nextStep['action_url'] ?? '/services/' . $service['id']),
                'service_name' => (string) ($service['name'] ?? ''),
                'optional' => !empty($nextStep['optional']),
            ];
            if (is_int($nextStep['homepage_service_id'] ?? null) && $nextStep['homepage_service_id'] > 0) {
                $summary['homepage_service_id'] = $nextStep['homepage_service_id'];
            }

            // A newer service can still be queued while another needs a
            // decision. Keep the first service within each priority.
            if (!empty($nextStep['optional'])) {
                $optional ??= $summary;
            } elseif (($nextStep['status'] ?? null) === 'waiting') {
                $waiting ??= $summary;
            } else {
                return $summary;
            }
        }

        if ($waiting !== null) {
            return $waiting;
        }

        if ($optional !== null) {
            return $optional;
        }

        if ($services !== []) {
            return [
                'title' => 'Review your services',
                'description' => 'Manage your websites, domains and email from the services below.',
                'action_label' => 'View your services',
                'action_url' => '#services',
                'service_name' => '',
            ];
        }

        return [
            'title' => 'Choose or pay for a plan',
            'description' => 'Start with a plan, then follow the guided launch steps from one dashboard.',
            'action_label' => 'Browse plans',
            'action_url' => '/catalog',
            'service_name' => '',
        ];
    }

    /**
     * @param array<mixed> $service
     * @return array<int, array<string, mixed>>
     */
    private function hostingChecklist(array $service): array
    {
        $serviceId = (int) ($service['id'] ?? 0);
        $website = $service['website'] ?? null;
        $domains = is_array($service['domains'] ?? null) ? array_filter($service['domains'], 'is_array') : [];
        $certificates = is_array($service['certificates'] ?? null) ? $service['certificates'] : [];
        $childServices = is_array($service['child_services'] ?? null) ? $service['child_services'] : [];

        $primaries = array_values(array_filter($domains, static fn (array $domain): bool =>
            in_array($domain['is_primary'] ?? null, [1, '1', true], true)));
        $primaryDomain = count($primaries) === 1 ? $primaries[0] : null;
        $dnsReady = $this->dnsReady($primaryDomain);
        $primaryDomainId = (int) ($primaryDomain['id'] ?? 0);
        $certificate = $this->latestCertificateForDomain($certificates, $primaryDomainId);
        $certificateStatus = $certificate['status'] ?? null;
        $issued = SavedTimestamp::parse($certificate['issued_at'] ?? null);
        $expiry = SavedTimestamp::parse($certificate['expires_at'] ?? null);
        $issuer = CertificateEvidence::issuer($certificate['provider'] ?? null);
        $sslUrl = '/services/' . $serviceId . '#ssl';

        $steps = [
            $this->provisioningStep($service),
        ];

        if (count($primaries) > 1) {
            $steps[] = $this->step('Choose one primary domain', 'action',
                'More than one domain is marked primary. Resolve that before using any saved DNS or HTTPS status.',
                'Review connected domains', '/services/' . $serviceId . '#domains');
        } elseif ($primaryDomain === null && $domains !== []) {
            $steps[] = $this->step('Confirm your primary domain', 'action',
                'Domains are connected, but none is marked primary. Review the saved domains without attaching one again.',
                'Review connected domains', '/services/' . $serviceId . '#domains');
        } elseif ($primaryDomain === null) {
            $domainStep = $this->step('Connect your domain', 'action', 'Attach your primary domain so visitors can reach the site.', 'Attach domain', '/services/' . $serviceId . '#primary-domain');
            // Keep domain setup available. Only offer an alternative when we know the site is empty.
            if ($serviceId > 0 && ($service['status'] ?? null) === 'active'
                && empty($service['parent_hold_service_id']) && BuilderEnrollmentPolicy::allows($service)
                && ($service['domains'] ?? null) === [] && is_array($website)
                && ($website['publish_status'] ?? null) === 'draft' && empty($website['published_at'])
                && ($website['pages'] ?? null) === [] && ($website['import_jobs'] ?? null) === []) {
                $domainStep['homepage_service_id'] = $serviceId;
            }
            $steps[] = $domainStep;
        } elseif ($dnsReady) {
            $steps[] = $this->step('Connect your domain', 'complete', 'Your domain is attached and DNS is ready.');
        } elseif (DomainDelegationPolicy::savedCheckFailed($primaryDomain['delegation_error'] ?? null)) {
            $steps[] = $this->step('Connect your domain', 'action',
                'The latest delegation check did not confirm the expected nameservers. Review DNS and check again.',
                'Review domain DNS', '/services/' . $serviceId . ($primaryDomainId > 0 ? '#connected-domain-' . $primaryDomainId : '#domains'));
        } else {
            $steps[] = $this->step('Connect your domain', 'action', 'Point your domain at the platform, then run the delegation check.', 'Finish domain setup', '/services/' . $serviceId . '#domains');
        }

        if ($primaryDomain === null) {
            $steps[] = $this->step('Secure your site with SSL', 'blocked',
                $domains !== [] ? 'Confirm the primary domain before requesting SSL.' : 'Connect a domain first. SSL can be issued after DNS is ready.');
        } elseif (!$dnsReady) {
            $steps[] = $this->step('Secure your site with SSL', 'blocked', 'Finish domain delegation first so SSL can be issued.');
        } elseif ($certificate !== null && !CertificateEvidence::matchesHostname($certificate['common_name'] ?? null, $primaryDomain['domain_name'] ?? null)) {
            $steps[] = $this->step('Secure your site with SSL', 'action',
                'The saved certificate does not match the current primary domain. Review HTTPS details before sharing this website.',
                'Review HTTPS details', $sslUrl);
        } elseif ($certificateStatus === 'failed' || !empty($certificate['last_error'])) {
            $steps[] = $this->step('Secure your site with SSL', 'action',
                'The saved certificate request or update did not complete. Review the record before relying on HTTPS.',
                'Review HTTPS details', $sslUrl);
        } elseif ($certificateStatus === 'active') {
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $steps[] = match (true) {
                $issuer === 'simulated' => $this->step('Secure your site with SSL', 'action',
                    'Only a simulated certificate is on record. Contact support about real certificate issuance.',
                    'Review HTTPS details', $sslUrl),
                $issuer !== 'issued' => $this->step('Secure your site with SSL', 'action',
                    'The saved record does not identify a supported certificate issuer. Contact support before relying on HTTPS.',
                    'Review HTTPS details', $sslUrl),
                $expiry === null => $this->step('Secure your site with SSL', 'action',
                    'The saved certificate has no usable expiration date. Review HTTPS details before relying on it.',
                    'Review HTTPS details', $sslUrl),
                !CertificateEvidence::hasUsableDateRange($issued, $expiry, $now) => $this->step('Secure your site with SSL', 'action',
                    'The saved certificate dates need review. The record does not establish a usable validity period.',
                    'Review HTTPS details', $sslUrl),
                $expiry <= $now => $this->step('Secure your site with SSL', 'action',
                    'The saved certificate has expired. This does not verify what your website serves now.',
                    'Review HTTPS details', $sslUrl),
                default => $this->step('Secure your site with SSL', 'complete',
                    'An unexpired certificate is on record for the primary domain. Live HTTPS has not been verified.'),
            };
        } elseif ($certificateStatus === 'pending') {
            $steps[] = $this->step('Secure your site with SSL', 'waiting', 'Certificate issuance is in progress.');
        } else {
            $steps[] = $this->step('Secure your site with SSL', 'action', 'Request an SSL certificate for the connected domain.', 'Request SSL', $sslUrl);
        }

        $usesBuilder = !empty($service['builder_enabled']) && BuilderEnrollmentPolicy::allows($service);
        if (!$usesBuilder && ($service['connection_workspace_available'] ?? false) === true && $serviceId > 0 && is_array($website) && $website !== []
            && ($service['status'] ?? null) === 'active' && $dnsReady) {
            $steps[] = $this->step('Check your existing website', 'action',
                'Verify public DNS, HTTPS and a file on your existing site. You don’t need to open Builder or convert the site.',
                'Check website connection', '/services/' . $serviceId . '/connection');
        } elseif (empty($service['builder_enabled'])) {
            $steps[] = $this->step('Review your website', 'action', 'This plan hosts your custom website without the builder.', 'View website details', '/services/' . $serviceId . '#website');
        } elseif (!$usesBuilder) {
            $steps[] = $this->step('Review builder enrollment', 'action', 'The builder is optional and is off for this website. Existing custom or legacy files are not converted automatically.', 'View website details', '/services/' . $serviceId . '#website');
        } elseif (($website['publish_status'] ?? 'draft') === 'published') {
            $steps[] = $this->step('Build and publish your website', 'complete',
                'Builder has a saved publication. Check public access before sharing your website.');
        } elseif (in_array($website['publish_status'] ?? null, ['publishing', 'queued'], true)) {
            $steps[] = $this->step('Check publication progress', 'waiting',
                'Your publication is pending. Check its status before starting another attempt.',
                'Review publication', '/services/' . $serviceId . '#site-health-check-2');
        } else {
            $description = match (true) {
                ($website['publish_status'] ?? null) === 'failed' => 'The last publication failed. Review your pages and checks in Builder before trying again.',
                ($website['publish_status'] ?? null) === 'unpublished' => 'Publication was withdrawn. Review your saved pages before publishing again.',
                !empty($website['import_jobs']) => 'Review the imported content, make edits, and publish the site.',
                !empty($website['pages']) => 'Continue with your saved pages. Preview the website and review its links before publishing.',
                default => 'Choose a template or start from a blank page, then publish the site.',
            };
            $steps[] = $this->step('Build and publish your website', 'action', $description, 'Open builder', '/services/' . $serviceId . '/builder');
        }

        $email = $this->linkedBusinessEmailStep($serviceId, (int) ($service['customer_id'] ?? 0), $childServices);
        $email['optional'] = true; // A separate email service never gates website launch.
        $steps[] = $email;

        return $steps;
    }

    /**
     * @param array<mixed> $childServices
     * @return array<string, mixed>
     */
    private function linkedBusinessEmailStep(int $serviceId, int $customerId, array $childServices): array
    {
        $title = 'Set up business email';
        $withSavedMailboxes = null;
        $readyForSetup = null;
        $unavailable = null;

        foreach ($childServices as $child) {
            if (!is_array($child) || ($child['service_type'] ?? null) !== 'email_service'
                || $customerId < 1 || (int) ($child['customer_id'] ?? 0) !== $customerId
                || $serviceId < 1 || (int) ($child['parent_service_id'] ?? 0) !== $serviceId
                || (int) ($child['id'] ?? 0) < 1) {
                continue;
            }

            $url = '/services/' . (int) $child['id'] . '#business-email';
            if (($child['status'] ?? null) !== 'active' || !empty($child['parent_hold_service_id'])) {
                $unavailable ??= $url;
            } elseif ((int) ($child['active_mailbox_count'] ?? 0) > 0) {
                return $this->step($title, 'complete',
                    'At least one mailbox is marked active on a linked email service. This does not verify sign-in or mail delivery.');
            } elseif ((int) ($child['mailbox_count'] ?? 0) > 0) {
                $withSavedMailboxes ??= $url;
            } else {
                $readyForSetup ??= $url;
            }
        }

        return match (true) {
            $withSavedMailboxes !== null => $this->step($title, 'action',
                'No mailbox is marked active. Review the saved mailbox status before creating another.',
                'Review mailboxes', $withSavedMailboxes),
            $readyForSetup !== null => $this->step($title, 'action',
                'Finish mailbox setup on the linked email service.', 'Open email setup', $readyForSetup),
            $unavailable !== null => $this->step($title, 'blocked',
                'Business email is linked, but the email service is not available for mailbox setup yet.',
                'Review email service', $unavailable),
            default => $this->step($title, 'action',
                'Order the business email add-on when you are ready to create mailboxes.',
                'Add business email', '/catalog?website=' . $serviceId),
        };
    }

    /**
     * @param array<mixed> $service
     * @return array<int, array<string, mixed>>
     */
    private function emailChecklist(array $service): array
    {
        $serviceId = (int) ($service['id'] ?? 0);
        $parentService = $service['parent_service'] ?? null;
        $domains = is_array($service['domains'] ?? null) ? $service['domains'] : [];
        $primaries = array_values(array_filter($domains, static fn (mixed $domain): bool =>
            is_array($domain) && in_array($domain['is_primary'] ?? null, [1, '1', true], true)));
        $primaryDomain = count($primaries) === 1 ? $primaries[0] : null;
        $mailboxes = is_array($service['mailboxes'] ?? null) ? $service['mailboxes'] : [];
        $held = !empty($service['parent_hold_service_id']);
        $setupUrl = '/services/' . $serviceId . '#business-email';

        $steps = [
            $held
                ? $this->step('Email service on hold', 'blocked',
                    'Mail setup is paused because the linked hosting service is on hold.', 'Review email service', $setupUrl)
                : $this->provisioningStep($service),
        ];

        if (!is_array($parentService)) {
            $steps[] = $this->step('Connect a website domain first', 'blocked', 'Business email depends on a website hosting service with domain authority.');
        } elseif (count($primaries) > 1) {
            $steps[] = $this->step('Review the website’s primary domain', 'action',
                'More than one domain is marked primary. Choose one for guided setup, or pick the exact domain when creating a mailbox or forwarder.',
                'Review primary domains', '/services/' . (int) ($parentService['id'] ?? 0) . '#primary-domain');
        } elseif ($primaryDomain === null) {
            $steps[] = $this->step('Connect a website domain first', 'action', 'Attach the business domain on your hosting service before creating mailboxes.', 'Open hosting service', '/services/' . $parentService['id'] . '#primary-domain');
        } elseif (!$this->dnsReady($primaryDomain)) {
            $steps[] = $this->step('Connect a website domain first', 'action', 'Finish DNS delegation on the hosting service so mail records can go live.', 'Finish domain setup', '/services/' . $parentService['id'] . '#domains');
        } else {
            $steps[] = $this->step('Connect a website domain first', 'complete', 'Domain authority is ready for business email.');
        }

        $steps[] = $this->firstMailboxStep($service, $mailboxes, $serviceId);

        $steps[] = $this->forwardingStep($service, $serviceId);

        return $steps;
    }

    /**
     * @param array<mixed> $service
     * @return array<string, mixed>
     */
    private function forwardingStep(array $service, int $serviceId): array
    {
        $title = 'Optional: add forwarders';
        $url = '/services/' . $serviceId . '#forwarders';
        $forwarders = is_array($service['mail_forwarders'] ?? null) ? $service['mail_forwarders'] : [];
        $states = [];
        /** @var mixed $forwarder */
        foreach ($forwarders as $forwarder) {
            if (is_array($forwarder) && is_string($forwarder['status'] ?? null)) {
                $states[$forwarder['status']] = true;
            }
        }

        return match (true) {
            !empty($service['parent_hold_service_id']), ($service['status'] ?? null) !== 'active'
                => $this->step($title, 'blocked', 'Forwarding setup is not available while email service is inactive or on hold.', optional: true),
            isset($states['active']) => $this->step($title, 'complete',
                'At least one forwarding rule is enabled on record. Delivery has not been checked.', optional: true),
            isset($states['paused']) => $this->step($title, 'action',
                'A forwarding rule is paused. Review your saved rules before adding or resuming one.', 'Review saved forwarders', $url, optional: true),
            $forwarders !== [] => $this->step($title, 'waiting',
                'Forwarding rules are saved, but their enabled status is unavailable.', 'Review saved forwarders', $url, optional: true),
            default => $this->step($title, 'action',
                'Add forwarding addresses or aliases if you need them.', 'Manage forwarders', $url, optional: true),
        };
    }

    /**
     * @param array<mixed> $service
     * @param array<mixed> $mailboxes
     * @return array<string, mixed>
     */
    private function firstMailboxStep(array $service, array $mailboxes, int $serviceId): array
    {
        $title = 'Create your first mailbox';
        $url = '/services/' . $serviceId . '#business-email';
        $statuses = [];
        foreach ($mailboxes as $mailbox) {
            if (is_array($mailbox) && is_string($mailbox['status'] ?? null)) {
                $statuses[!empty($mailbox['service_hold']) ? 'suspended' : $mailbox['status']] = true;
            }
        }

        return match (true) {
            !empty($service['parent_hold_service_id']) => $this->step($title, 'blocked',
                'Mailbox setup is paused until the linked hosting hold is cleared.'),
            ($service['status'] ?? null) !== 'active' => $this->step($title, 'blocked',
                'Wait for the email service to be active before setting up a mailbox.'),
            !empty($service['mailboxes_incomplete']) => $this->step('Check mailbox domains', 'blocked',
                'Ask support to check the linked domains before adding a mailbox.', 'Review mailboxes', '/services/' . $serviceId . '#inbox-plan-review'),
            isset($statuses['active']) => $this->step($title, 'complete',
                'At least one mailbox is marked active. This does not verify sign-in or mail delivery.'),
            isset($statuses['queued']), isset($statuses['provisioning'])
                => $this->step($title, 'waiting', 'A mailbox is still being prepared. Check its status before creating another.',
                    'Check mailbox status', $url),
            isset($statuses['failed']) => $this->step($title, 'blocked',
                'Mailbox setup needs attention. Review your saved mailbox before creating another.', 'Review mailboxes', $url),
            isset($statuses['suspended']) => $this->step($title, 'blocked',
                'No mailbox is marked active. Review suspended mailboxes before creating another.', 'Review mailboxes', $url),
            $mailboxes !== [] => $this->step($title, 'waiting',
                'A mailbox exists, but its setup status is not available. Check its saved details.', 'Check mailbox status', $url),
            !empty($service['mailbox_allowance_unconfirmed']) => $this->step('Check the inbox count', 'blocked',
                'Ask support to confirm the inbox count before adding a mailbox.', 'Review email plan', '/services/' . $serviceId . '#inbox-plan-review'),
            isset($service['email_accounts']) && (int) $service['email_accounts'] < 1 => $this->step($title, 'blocked',
                'This email service has no mailbox slots.'),
            default => $this->step($title, 'action', 'Create your first mailbox so your team can start using email.', 'Create mailbox', $url),
        };
    }

    /**
     * @param array<mixed> $service
     * @return array<int, array<string, mixed>>
     */
    private function genericChecklist(array $service): array
    {
        return [
            $this->provisioningStep($service),
            $this->step('Review service settings', 'action', 'Open the service details and complete any remaining setup tasks.', 'Open service', '/services/' . (int) ($service['id'] ?? 0)),
        ];
    }

    /**
     * @param array<mixed> $service
     * @return array<string, mixed>
     */
    private function provisioningStep(array $service): array
    {
        $status = (string) ($service['status'] ?? '');
        $serviceId = (int) ($service['id'] ?? 0);

        if (($service['service_type'] ?? null) === 'website_hosting') {
            if ((new SiteHealthChecklist())->deliveryHeld($service)) {
                $holdUrl = '/services/' . $serviceId . '#service-hold';
                return $status === 'reactivating'
                    ? $this->step('Website reactivation is in progress', 'waiting',
                        'Wait for the hold to clear. This status does not confirm public access.',
                        'Review the service hold', $holdUrl)
                    : $this->step('Website delivery is on hold', 'blocked',
                        'Review the service hold before changing website settings or sharing your address.',
                        'Review the service hold', $holdUrl);
            }
            if ($status === 'runtime_ready') {
                return $this->step('Public delivery is still on hold', 'waiting',
                    'Hosting is prepared, but this website is not public yet. Review the saved launch checks before sharing your address.',
                    'Review launch checks', '/services/' . $serviceId . '#site-health');
            }
            if (in_array($status, ['failed', 'provisioning_failed', 'activation_failed'], true)) {
                return $this->step('Website setup needs attention', 'blocked',
                    'Website setup did not complete. Contact SiteCritter support with the service name before placing a new order.',
                    'Review website details', '/services/' . $serviceId . '#website');
            }
            if (in_array($service['billing_status'] ?? null, ['paid', 'current'], true) && in_array($status, ['queued', 'provisioning'], true)) {
                return $this->step('Website setup is in progress', 'waiting',
                    'No new order or domain change is needed. Check your service for updates; the website is not ready yet.',
                    'Check setup status', '/services/' . $serviceId . '#website');
            }
        }

        if (($service['service_type'] ?? null) === 'email_service' && $serviceId > 0) {
            $activity = '/services/' . $serviceId . '#service-activity';
            if ($status === 'failed') {
                return $this->step('Email setup needs attention', 'blocked',
                    'Email setup did not complete. Review the service activity and contact SiteCritter support with the service name. Do not place another order to retry setup.',
                    'Review email service activity', $activity);
            }
            if (in_array($service['billing_status'] ?? null, ['paid', 'current'], true)
                && in_array($status, ['queued', 'provisioning'], true)) {
                return $this->step('Email setup is in progress', 'waiting',
                    'No new order is needed. Wait for this email service to be active before creating a mailbox.',
                    'Review email service activity', $activity);
            }
        }

        return match ($status) {
            'active' => $this->step('Finish service setup', 'complete', 'The service is provisioned and ready for launch tasks.'),
            'awaiting_payment' => $this->step('Finish service setup', 'action', 'Review unpaid invoices for this service before setup can continue.', 'Review unpaid invoices',
                '/dashboard?invoice_status=needs_payment' . ($serviceId > 0 ? '&invoice_service=' . $serviceId : '') . '#invoices'),
            'queued', 'provisioning', 'reactivating' => $this->step('Finish service setup', 'waiting', 'The platform is still preparing this service. Check back in a moment.'),
            'suspended', 'suspending' => $this->step('Finish service setup', 'blocked',
                'This service is on hold. Review its status before continuing setup.', 'Review service hold', '/services/' . $serviceId . '#service-hold'),
            default => $this->step('Finish service setup', 'waiting', 'The service is still moving through setup.'),
        };
    }

    /**
     * @param array<mixed>|null $domain
     */
    private function dnsReady(?array $domain): bool
    {
        return in_array($domain['status'] ?? '', ['dns_ready', 'ssl_active', 'active'], true)
            && !DomainDelegationPolicy::savedCheckFailed($domain['delegation_error'] ?? null);
    }

    /**
     * @param array<int, array<mixed>> $certificates
     * @return array<mixed>|null
     */
    private function latestCertificateForDomain(array $certificates, int $domainId): ?array
    {
        // The service query supplies newest certificates first.
        foreach ($certificates as $certificate) {
            if ($domainId > 0 && (int) ($certificate['domain_id'] ?? 0) === $domainId) {
                return $certificate;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function step(
        string $title,
        string $status,
        string $description,
        ?string $actionLabel = null,
        ?string $actionUrl = null,
        bool $optional = false
    ): array {
        return [
            'title' => $title,
            'status' => $status,
            'description' => $description,
            'action_label' => $actionLabel,
            'action_url' => $actionUrl,
            'optional' => $optional,
        ];
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'action' => 'Next step',
            'blocked' => 'Needs attention',
            'waiting' => 'In progress',
            default => 'Launch ready',
        };
    }
}
