<?php
declare(strict_types=1);
namespace App\Hosting;

/** Source-only opt-in renderer. No Application/installer wiring or activation. */
final class ApacheAdmissionConfig
{
    /** @param array<mixed> $domains */
    public function render(RuntimeTarget $target, array $domains, string $panel, string $state, bool $sourceEnabled = false): string
    {
        $base=(new ApacheSiteConfig())->render($target,$domains,$panel,$sourceEnabled?$state:'suspended');
        if (!$sourceEnabled || $state!=='active') { return $base; }
        return $this->decorate($target, $base);
    }

    /** Pure, permanently denied source candidate, never serving proof.
     * @param array<mixed> $domains
     */
    public function renderCandidate(ApacheRenderTarget $target, array $domains, string $panel, mixed $generation): string
    {
        if (!is_int($generation) || $generation < 1) { throw new \RuntimeException('Invalid candidate generation.'); }
        $base=(new ApacheSiteConfig())->renderCandidate($target,$domains,$panel,'active');
        $base=$this->decorate($target,$base);
        // Every allow branch retains a literal denial until the separately reviewed
        // serving-generation protocol exists. A digest supplied to this pure renderer
        // cannot attest a host/profile or turn the source candidate into serving proof.
        $base=str_replace('<RequireAll>', "<RequireAll>\n            Require all denied", $base);
        $base=str_replace('SITECRITTER_CUSTOMER_ID='.$target->customerId."\n",
            'SITECRITTER_CUSTOMER_ID='.$target->customerId.' SITECRITTER_FRONTEND_GENERATION='.$generation."\n",$base);
        return "# UNVERIFIED DISABLED CANDIDATE: mandatory denial; no installed frontend proof.\n".$base;
    }

    private function decorate(RuntimeTarget|ApacheRenderTarget $target, string $base): string
    {
        $provider='SiteCritterAdmission_'.$target->serviceId.'_'.$target->customerId;
        $identity='SiteCritterIdentity_'.$target->serviceId.'_'.$target->customerId;
        // DefineProvider is server scope, never inside a vhost/directory. A future
        // accepted root-owned global config must provide this protected endpoint.
        $header="<IfModule authnz_fcgi_module>\nAuthnzFcgiDefineProvider authn $identity fcgi://127.0.0.1:991/\nAuthnzFcgiDefineProvider authz $provider fcgi://127.0.0.1:991/\n</IfModule>\n";
        $base=str_replace("    DocumentRoot", "    <IfModule setenvif_module>\n        SetEnvIfExpr true SITECRITTER_SERVICE_ID=".$target->serviceId." SITECRITTER_CUSTOMER_ID=".$target->customerId."\n    </IfModule>\n    DocumentRoot",$base);
        // Replace EVERY allowed Directory/LocationMatch requirement. A final
        // catch-all Location would be overridden by the PHP LocationMatch.
        // Here the server assigns a fixed public guest, never a password identity.
        // Once that handshake succeeds, an authorization denial must be a 403.
        $base=preg_replace_callback('/^(\s*)Require expr (.+)$/m',static function(array $m) use($provider,$identity): string {
            $i=$m[1];$expression=$m[2];
            return $i."<IfModule authnz_fcgi_module>\n".$i."    <IfModule setenvif_module>\n".$i."        <IfModule authn_core_module>\n".$i."        AuthType SiteCritterPublic\n".$i."        AuthName \"SiteCritter public admission\"\n".$i."        AuthzSendForbiddenOnFailure On\n".$i."        AuthnzFcgiCheckAuthnProvider ".$identity." Authoritative On RequireBasicAuth Off UserExpr \"'sitecritter-public'\"\n".$i."        <RequireAll>\n".$i."            Require expr ".$expression."\n".$i."            Require ".$provider."\n".$i."        </RequireAll>\n".$i."        </IfModule>\n".$i."        <IfModule !authn_core_module>\n".$i."            Require all denied\n".$i."        </IfModule>\n".$i."    </IfModule>\n".$i."    <IfModule !setenvif_module>\n".$i."        Require all denied\n".$i."    </IfModule>\n".$i."</IfModule>\n".$i."<IfModule !authnz_fcgi_module>\n".$i."    Require all denied\n".$i."</IfModule>";
        },$base);
        if ($base===null) { throw new \RuntimeException('Unable to render admission configuration.'); }
        // The fixed guest exists only for Apache's authz plumbing. Never make
        // tenant PHP mistake it for an authenticated application user, or leak
        // authorizer-only role/binding variables into the responder environment.
        $filter="    <IfModule proxy_fcgi_module>\n";
        foreach (['REMOTE_USER','AUTH_TYPE','FCGI_ROLE','FCGI_APACHE_ROLE','SITECRITTER_SERVICE_ID','SITECRITTER_CUSTOMER_ID','SITECRITTER_FRONTEND_GENERATION'] as $variable) {
            $filter.='        ProxyFCGISetEnvIf true !'.$variable."\n";
        }
        $filter.="    </IfModule>\n";
        $base=str_replace("</VirtualHost>",$filter."</VirtualHost>",$base);
        return $header.$base;
    }
}
