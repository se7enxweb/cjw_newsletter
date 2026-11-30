{* Mail rendering of the layout block "text": the text as paragraphs, line breaks kept. *}
{def $pad = cond( $block.mail_nested, '0 0 16px 0', '0 24px 16px 24px' )}
{if $block.values.content|ne( '' )}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td style="padding:{$pad};font-family:{$skin.font_family|wash};font-size:15px;line-height:23px;color:{$skin.text_color|wash};">{$block.values.content|wash|nl2br}</td>
</tr></table>
{/if}
{undef $pad}
