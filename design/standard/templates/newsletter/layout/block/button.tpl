{* Mail rendering of the layout block "button": a button made of a table cell (works without images and in Outlook),
   or a plain link for the style "link". *}
{def $pad = cond( $block.mail_nested, '0 0 16px 0', '0 24px 16px 24px' )
     $label = $block.values.text
     $url = first_set( $block.values.link, '' )
     $href = cond( $url|begins_with( '[[' ), $url, $url|cjwnl_abs_url )}
{if and( $label|ne( '' ), $url|ne( '' ) )}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td style="padding:{$pad};">
{if eq( $block.values.style, 'link' )}
<a href="{$href|wash}" style="font-family:{$skin.font_family|wash};font-size:15px;line-height:23px;color:{$skin.link_color|wash};text-decoration:underline;">{$label|wash}</a>
{else}
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;"><tr>
<td align="center" bgcolor="{$skin.accent|wash}" style="background-color:{$skin.accent|wash};border-radius:4px;">
<a href="{$href|wash}" style="display:inline-block;padding:12px 24px;font-family:{$skin.font_family|wash};font-size:16px;line-height:20px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:4px;">{$label|wash}</a>
</td>
</tr></table>
{/if}
</td>
</tr></table>
{/if}
{undef $pad $label $url $href}
