{* Skin "news", text frame of a layout edition (cjw_newsletter 5.2.0): the masthead and footer lines of text.tpl, with
   the text of the edition's blocks (newsletter_layout_text) between them. Plain text; every line break is {"\n"}. *}
{def $map = $contentobject.data_map
     $i18n = 'cjw_newsletter/rendering'
     $title = cond( $map.title.has_content, $map.title.content, $contentobject.name )}
{set-block variable=$subject scope=root}{cond( ezini( 'NewsletterMailSettings', 'EmailSubjectPrefix', 'cjw_newsletter.ini' )|ne( '' ), concat( ezini( 'NewsletterMailSettings', 'EmailSubjectPrefix', 'cjw_newsletter.ini' ), ' ' ), '' )}{$title}{/set-block}
{'[[list_name]]'} | {currentdate()|l10n( 'date' )}{"\n"}
========================================================================{"\n"}{"\n"}
{$newsletter_layout_text}{"\n"}
------------------------------------------------------------------------{"\n"}
{'You receive this newsletter because you subscribed to %list.'|i18n( $i18n,, hash( '%list', '[[list_name]]' ) )}{"\n"}
{'Change your newsletter settings'|i18n( $i18n )}: [[manage_url]]{"\n"}
{'Unsubscribe'|i18n( $i18n )}: [[unsubscribe_url]]{"\n"}
{undef $map $i18n $title}
