{*?template charset=utf-8?*}{set-block variable=$subject scope=root}{cond( ezini( 'NewsletterMailSettings', 'EmailSubjectPrefix', 'cjw_newsletter.ini' )|ne( '' ), ezini( 'NewsletterMailSettings', 'EmailSubjectPrefix', 'cjw_newsletter.ini' ), concat( '[Newsletter ', ezini( 'SiteSettings', 'SiteURL', 'site.ini' )|explode( '/' )|extract( 0, 1 )|implode( '' ), ']' ) )} {'Send paused: %edition'|i18n( 'cjw_newsletter/deliverability',, hash( '%edition', $edition_name ) )}{/set-block}
{*  newsletter/deliverability/mail/brake_alert.tpl (area deliverability)

    The alert to the editors when the sending brake paused a send. Names no recipient.
    Variables: edition_name, list_name, kind (hard|complaint), rate, threshold (percent), sent, events, resume_url. Plain text.
*}
{def $cjwnl_what = cond( $kind|eq( 'complaint' ), 'spam complaints'|i18n( 'cjw_newsletter/deliverability' ), 'hard bounces'|i18n( 'cjw_newsletter/deliverability' ) )}
{'The send of the edition "%edition" to the list "%list" was paused: %rate percent of the %sent mails counted ended as %what, the limit is %threshold percent.

No more mails go out until the pause is resumed. Check the list for bad addresses, then resume the send on the rate limits page:
%link'|i18n( 'cjw_newsletter/deliverability',, hash( '%edition', $edition_name, '%list', $list_name, '%rate', $rate, '%sent', $sent, '%what', $cjwnl_what, '%threshold', $threshold, '%link', $resume_url ) )}
{include uri="design:newsletter/mail/footer.tpl"}
