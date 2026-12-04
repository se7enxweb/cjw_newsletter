{* Skin "shop", HTML frame of a layout edition (cjw_newsletter 5.2.0): the head, the logo bar and the green footer of
   html.tpl, with the edition's blocks (newsletter_layout_html, written by their mail templates) as the content.
   Variables: contentobject, newsletter_list, newsletter_language, newsletter_skin, newsletter_layout_html. *}
{def $map = $contentobject.data_map
     $accent = first_set( $newsletter_skin.accent, '#2e7d32' )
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
<body style="margin:0;padding:0;background-color:#f6f7f5;-webkit-text-size-adjust:100%;">
{if $map.short_title.has_content}<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:#f6f7f5;">{$map.short_title.content|wash}</div>{/if}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f6f7f5" style="background-color:#f6f7f5;">
<tr><td align="center" style="padding:20px 8px;">
<table role="presentation" width="{$width}" cellpadding="0" cellspacing="0" border="0" style="width:{$width}px;max-width:100%;background-color:{$newsletter_skin.background_color|wash};border-collapse:collapse;">
<tr>
<td style="padding:16px 24px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
<td width="44" valign="middle" style="width:44px;"><img src={'images/newsletter/skin/shop/logo.png'|ezdesign} width="36" height="36" alt="" style="display:block;border:0;" /></td>
<td valign="middle" style="font-family:Arial,Helvetica,sans-serif;font-size:20px;line-height:24px;font-weight:bold;color:#1b3d1d;">{'[[list_name]]'}</td>
</tr></table>
</td>
</tr>
<tr>
<td style="padding:16px 0 8px 0;">{$newsletter_layout_html}</td>
</tr>
<tr>
<td bgcolor="#e9f3ea" style="background-color:#e9f3ea;padding:18px 24px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:18px;color:#2f4a31;">
{'You receive this newsletter because you subscribed to %list.'|i18n( $i18n,, hash( '%list', '[[list_name]]' ) )}<br />
<a style="color:{$accent|wash};text-decoration:underline;" href="[[manage_url]]">{'Change your newsletter settings'|i18n( $i18n )}</a>
&nbsp;|&nbsp;
<a style="color:{$accent|wash};text-decoration:underline;" href="[[unsubscribe_url]]">{'Unsubscribe'|i18n( $i18n )}</a>
</td>
</tr>
</table>
</td></tr>
</table>
</body>
</html>
{undef $map $accent $width $i18n $title}
