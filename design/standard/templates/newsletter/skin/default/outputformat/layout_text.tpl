{* Skin "default", text frame of a layout edition (cjw_newsletter 5.2.0): the text of the edition's blocks
   (newsletter_layout_text), then the unsubscribe line of text.tpl. Plain text; every line break is {"\n"}. *}
{set-block variable=$subject scope=root}{cond( ezini('NewsletterMailSettings', 'EmailSubjectPrefix', 'cjw_newsletter.ini')|ne(''), ezini('NewsletterMailSettings', 'EmailSubjectPrefix', 'cjw_newsletter.ini'), concat( '[Newsletter ', ezini('SiteSettings', 'SiteURL', 'site.ini')|explode('/')|extract(0,1)|implode(''), ']' ) )} {$contentobject.name|wash}{/set-block}
{$newsletter_layout_text}{"\n"}
------------------------------------------------------------------------{"\n"}
{'To unsubscribe from this newsletter please visit the following link'|i18n('cjw_newsletter/skin/default')}:{"\n"}
{'/newsletter/unsubscribe/#_hash_unsubscribe_#'|ezurl('no','full')}{"\n"}
------------------------------------------------------------------------{"\n"}
(c) {currentdate()|datetime( 'custom', '%Y' )} www.CJW-Network.com{"\n"}
