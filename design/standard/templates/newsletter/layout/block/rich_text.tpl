{* Mail rendering of the layout block "rich_text": the HTML of the block after the mail filter (mail_html: no script,
   form, frame or media, no event attributes), with the paragraphs, headings, lists and links styled inline. *}
{def $pad = cond( $block.mail_nested, '0 0 16px 0', '0 24px 16px 24px' )
     $font = $skin.font_family|wash
     $text = $skin.text_color|wash}
{if $mail_html|ne( '' )}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td style="padding:{$pad};font-family:{$font};font-size:15px;line-height:23px;color:{$text};">{$mail_html|cjw_newsletter_str_replace(
    array( '<p>', '<h2>', '<h3>', '<h4>', '<ul>', '<ol>', '<li>', '<a href=', '<blockquote>' ),
    array( '<p style="margin:0 0 14px 0;">',
           concat( '<h2 style="margin:18px 0 8px 0;font-size:21px;line-height:27px;color:', $text, ';">' ),
           concat( '<h3 style="margin:16px 0 6px 0;font-size:17px;line-height:23px;color:', $text, ';">' ),
           concat( '<h4 style="margin:14px 0 6px 0;font-size:15px;line-height:21px;color:', $text, ';">' ),
           '<ul style="margin:0 0 14px 0;padding:0 0 0 22px;">',
           '<ol style="margin:0 0 14px 0;padding:0 0 0 22px;">',
           '<li style="margin:0 0 6px 0;">',
           concat( '<a style="color:', $skin.link_color|wash, ';text-decoration:underline;" href=' ),
           '<blockquote style="margin:0 0 14px 0;padding:0 0 0 14px;border-left:3px solid #cccccc;">' ) )}</td>
</tr></table>
{/if}
{undef $pad $font $text}
