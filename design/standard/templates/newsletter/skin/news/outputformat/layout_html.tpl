{* Skin "news", HTML frame of a layout edition (cjw_newsletter 5.2.0): the head, the masthead and the dark footer of
   html.tpl, with the edition's blocks (newsletter_layout_html, written by their mail templates) as the content.
   Variables: contentobject, newsletter_list, newsletter_language, newsletter_skin, newsletter_layout_html. *}
{def $map = $contentobject.data_map
     $accent = first_set( $newsletter_skin.accent, '#b3261e' )
     $width = first_set( $newsletter_skin.content_width, 600 )
     $i18n = 'cjw_newsletter/rendering'
     $title = cond( $map.title.has_content, $map.title.content, $contentobject.name )}
{set-block variable=$subject scope=root}{cond( ezini( 'NewsletterMailSettings', 'EmailSubjectPrefix', 'cjw_newsletter.ini' )|ne( '' ), concat( ezini( 'NewsletterMailSettings', 'EmailSubjectPrefix', 'cjw_newsletter.ini' ), ' ' ), '' )}{$title}{/set-block}
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta name="x-apple-disable-message-reformatting" />
{include uri='design:newsletter/layout/frame_head.tpl' skin=$newsletter_skin}
<title>{$title|wash}</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f4f4;-webkit-text-size-adjust:100%;">
{if $map.short_title.has_content}<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:#f4f4f4;">{$map.short_title.content|wash}</div>{/if}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f4f4f4" style="background-color:#f4f4f4;">
<tr><td align="center" style="padding:16px 8px;">
<table role="presentation" width="{$width}" cellpadding="0" cellspacing="0" border="0" style="width:{$width}px;max-width:100%;background-color:{$newsletter_skin.background_color|wash};border-collapse:collapse;">
<tr><td height="6" bgcolor="{$accent|wash}" style="height:6px;background-color:{$accent|wash};font-size:1px;line-height:1px;">&nbsp;</td></tr>
<tr>
<td style="padding:18px 24px 14px 24px;border-bottom:3px solid #222222;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
<td width="44" valign="middle" style="width:44px;"><img src={'images/newsletter/skin/news/logo.png'|ezdesign} width="36" height="36" alt="" style="display:block;border:0;" /></td>
<td valign="middle" style="font-family:Georgia,'Times New Roman',serif;font-size:26px;line-height:30px;font-weight:bold;color:#222222;letter-spacing:-0.5px;">{'[[list_name]]'}</td>
<td valign="middle" align="right" style="font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:16px;color:#666666;text-transform:uppercase;letter-spacing:1px;">{currentdate()|l10n( 'date' )}</td>
</tr></table>
</td>
</tr>
<tr>
<td style="padding:22px 0 8px 0;">{$newsletter_layout_html}</td>
</tr>
<tr>
<td bgcolor="#222222" style="background-color:#222222;padding:18px 24px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:18px;color:#bbbbbb;">
{'You receive this newsletter because you subscribed to %list.'|i18n( $i18n,, hash( '%list', '[[list_name]]' ) )}<br />
<a style="color:#ffffff;text-decoration:underline;" href="[[manage_url]]">{'Change your newsletter settings'|i18n( $i18n )}</a>
&nbsp;&middot;&nbsp;
<a style="color:#ffffff;text-decoration:underline;" href="[[unsubscribe_url]]">{'Unsubscribe'|i18n( $i18n )}</a>
</td>
</tr>
</table>
</td></tr>
</table>
</body>
</html>
{undef $map $accent $width $i18n $title}
