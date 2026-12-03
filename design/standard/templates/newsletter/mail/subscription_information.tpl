{*?template charset=utf-8?*}{set-block variable=$subject scope=root}{cond( ezini('NewsletterMailSettings', 'EmailSubjectPrefix', 'cjw_newsletter.ini')|ne(''), ezini('NewsletterMailSettings', 'EmailSubjectPrefix', 'cjw_newsletter.ini'), concat( '[Newsletter ', ezini('SiteSettings', 'SiteURL', 'site.ini')|explode('/')|extract(0,1)|implode(''), ']' ) )} {'Subscription information'|i18n( 'cjw_newsletter/subscription_information' )}{/set-block}
{*
$newsletter_user
$hostname
$confirm_url (optional: the link of a sign-up through the API)
*}
{def $subscriptionListString = ''}
{foreach $newsletter_user.subscription_array as $subscription}
{set $subscriptionListString = concat( $subscriptionListString, "\n- ", $subscription.newsletter_list.name|wash() )}
{/foreach}
{'Hello %name

Thank you for using our newsletter.
To edit your newsletter settings please visit the following link:

%configureLink
'|i18n( 'cjw_newsletter/mail/subscription_information',,
                                         hash( '%name', concat( $newsletter_user.first_name, ' ', $newsletter_user.last_name ),
                                               '%configureLink', cond( and( is_set( $confirm_url ), $confirm_url|ne( '' ) ), $confirm_url, concat( 'https://', $hostname, concat( '/newsletter/configure/', cond( $newsletter_user, $newsletter_user.hash, '#' ) )|ezurl(no) ) ),
                                               '%subscriptionList', $subscriptionListString,
                                                ) )}
{include uri="design:newsletter/mail/footer.tpl"}