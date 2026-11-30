{*?template charset=utf-8?*}{set-block variable=$subject scope=root}{cond( ezini('NewsletterMailSettings', 'EmailSubjectPrefix', 'cjw_newsletter.ini')|ne(''), ezini('NewsletterMailSettings', 'EmailSubjectPrefix', 'cjw_newsletter.ini'), concat( '[Newsletter ', ezini('SiteSettings', 'SiteURL', 'site.ini')|explode('/')|extract(0,1)|implode(''), ']' ) )} {'Subscription verification'|i18n( 'cjw_newsletter/subscription_confirmation' )}{/set-block}
{*
$newsletter_user
$hostname
$confirm_url (optional: the link of a sign-up through the API)
*}
{def $subscriptionListString = ''}
{foreach $newsletter_user.subscription_array as $subscription}
{set $subscriptionListString = concat( $subscriptionListString, "\n- ", $subscription.newsletter_list.data_map.title.content|wash() )}
{/foreach}
{'Hello %name

Thank you for subscribing to the following newsletter:
%subscriptionList

To activate or edit your subscription, please visit this link:

%configureLink
'|i18n( 'cjw_newsletter/mail/subscription_confirmation',,
                                         hash( '%name', concat( $newsletter_user.first_name, ' ', $newsletter_user.last_name ),
                                               '%subscriptionList', $subscriptionListString,
                                               '%listName', $newsletter_list.name,
                                               '%configureLink', cond( and( is_set( $confirm_url ), $confirm_url|ne( '' ) ), $confirm_url, concat( 'https://', $hostname, concat( '/newsletter/configure/', cond( $newsletter_user, $newsletter_user.hash, '#' ) )|ezurl(no) ) ),
                                                ) )}
{include uri="design:newsletter/mail/footer.tpl"}