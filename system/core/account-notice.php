<?php
// SPDX-License-Identifier: MIT
// Account presentation boundary: only fixed dictionary keys and typed password
// policy values may reach the browser. Never render an internal exception.
require_once __DIR__.'/locale.php';
require_once __DIR__.'/password-policy.php';

final class CmsAccountPublicError extends DomainException {
    private const KEYS=[
        'access_denied','native_request_failed','account_code_invalid','j0044','j0486',
        'project_request_rejected','workspace_request_rejected','account_password_wrong',
        'settings_conflict','setup_password_match','account_password_rules',
        'account_birthday_invalid','request_rejected','account_email_invalid',
        'account_email_code_active','account_email_delivery_failed','password_policy_hint'
    ];
    private readonly ?array $passwordPolicy;
    public function __construct(public readonly string $localeKey,?array $policy=null,?Throwable $previous=null) {
        if(!in_array($localeKey,self::KEYS,true)||($localeKey==='password_policy_hint')!==($policy!==null))
            throw new LogicException('Unknown account public notice.');
        $this->passwordPolicy=$policy===null?null:cms_password_policy($policy);
        parent::__construct($this->localized(),0,$previous);
    }
    public static function keys(): array {return self::KEYS;}
    public function localized(?string $locale=null): string {
        return $this->passwordPolicy===null?cms_t($this->localeKey,$locale):cms_password_policy_hint($this->passwordPolicy,$locale);
    }
}
function cms_account_error_notice(Throwable $error,?string $locale=null): string {
    if($error instanceof CmsAccountPublicError) return $error->localized($locale);
    if($error instanceof CmsUploadForbidden) return cms_t('upload_disabled',$locale);
    if($error instanceof DomainException||$error instanceof InvalidArgumentException||$error instanceof LengthException)
        return cms_t('request_rejected',$locale);
    return cms_t('unavailable',$locale);
}
function cms_account_error_status(Throwable $error): int {
    if($error instanceof DomainException) return 403;
    if($error instanceof InvalidArgumentException||$error instanceof LengthException) return 400;
    return 503;
}
