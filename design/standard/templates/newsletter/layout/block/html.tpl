{* Mail rendering of the layout block "html": the free HTML after the mail filter (mail_html: no script, form, frame or
   media, no event attributes, no javascript: links). What the filter removed is listed by the mail check. *}
{def $pad = cond( $block.mail_nested, '0 0 16px 0', '0 24px 16px 24px' )}
{if $mail_html|ne( '' )}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td style="padding:{$pad};font-family:{$skin.font_family|wash};font-size:15px;line-height:23px;color:{$skin.text_color|wash};">{$mail_html}</td>
</tr></table>
{/if}
{undef $pad}
