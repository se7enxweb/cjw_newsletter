{* Skin "default", HTML frame of a layout edition (cjw_newsletter 5.2.0): the header and footer images and the
   unsubscribe line of html.tpl, with the edition's blocks (newsletter_layout_html, written by their mail templates)
   as the content. Variables: contentobject, newsletter_list, newsletter_language, newsletter_skin,
   newsletter_layout_html. *}
{def $width = first_set( $newsletter_skin.content_width, 600 )}
{set-block variable=$subject scope=root}{cond( ezini('NewsletterMailSettings', 'EmailSubjectPrefix', 'cjw_newsletter.ini')|ne(''), ezini('NewsletterMailSettings', 'EmailSubjectPrefix', 'cjw_newsletter.ini'), concat( '[Newsletter ', ezini('SiteSettings', 'SiteURL', 'site.ini')|explode('/')|extract(0,1)|implode(''), ']' ) )} {$contentobject.name|wash}{/set-block}
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.0 Transitional//EN">
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
{include uri='design:newsletter/layout/frame_head.tpl' skin=$newsletter_skin}
<title>{$#subject|wash}</title>
</head>
<body bgcolor="#e1ebd2" text="#666666" link="#666666" vlink="#666666" alink="#666666" style="margin:0;padding:0;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#e1ebd2" style="margin:0;padding:0;background-color:#e1ebd2;width:100%;">
<tr><td align="center" valign="top">
<table role="presentation" width="{$width}" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="width:{$width}px;max-width:100%;background-color:{$newsletter_skin.background_color|wash};">
<tr>
<td><a href="http://www.cjw-network.com" title="CJW Network - Developers united in Exponential"><img src={'images/newsletter/skin/default/cjw-newsletter_header.jpg'|ezdesign()} border="0" width="{$width}" alt="CJW Network - Developers united in Exponential" style="display:block;width:100%;max-width:{$width}px;height:auto;border:0;" /></a></td>
</tr>
<tr>
<td style="padding:20px 0 8px 0;">{$newsletter_layout_html}</td>
</tr>
<tr>
<td><a href="http://www.cjw-network.com" title="CJW Network - Developers united in Exponential"><img src={'images/newsletter/skin/default/cjw-newsletter_footer.gif'|ezdesign()} width="{$width}" border="0" alt="-- www.CJW-Network.com --" style="display:block;width:100%;max-width:{$width}px;height:auto;border:0;" /></a></td>
</tr>
<tr>
<td style="padding:10px 24px 10px 24px;font-family:arial,helvetica,sans-serif;font-size:12px;line-height:18px;color:#666666;">
{'To unsubscribe from this newsletter please visit the following link'|i18n('cjw_newsletter/skin/default')}:
<a style="color:#666666;" href="{'/newsletter/unsubscribe/#_hash_unsubscribe_#'|ezurl('no')}">{'unsubscribe'|i18n('cjw_newsletter/skin/default')}</a><br />
&copy; {currentdate()|datetime( 'custom', '%Y' )} <a style="color:#666666;" href="http://www.cjw-network.com">www.CJW-Network.com</a>
</td>
</tr>
</table>
</td></tr>
</table>
</body>
</html>
{undef $width}
