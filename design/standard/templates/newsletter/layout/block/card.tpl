{* Mail rendering of the layout block "card": an image given by its address over a title, a text and a link. *}
{def $pad = cond( $block.mail_nested, '0 0 16px 0', '0 24px 16px 24px' )
     $font = $skin.font_family|wash
     $link = first_set( $block.values.link_url, '' )
     $href = cond( $link|begins_with( '[[' ), $link, $link|cjwnl_abs_url )
     $inner = sub( $block.mail_width, 2 )}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td style="padding:{$pad};">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;border:1px solid #dddddd;"><tr><td>
{if $block.values.image_url|ne( '' )}<img src="{$block.values.image_url|cjwnl_abs_url|wash}" width="{$inner}" alt="{$block.values.title|wash}" style="display:block;width:100%;max-width:{$inner}px;height:auto;border:0;" />{/if}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td style="padding:16px;font-family:{$font};font-size:15px;line-height:23px;color:{$skin.text_color|wash};">
{if $block.values.title|ne( '' )}<div style="margin:0 0 8px 0;font-size:19px;line-height:25px;font-weight:bold;">{$block.values.title|wash}</div>{/if}
{if $block.values.content|ne( '' )}<div style="margin:0 0 8px 0;">{$block.values.content|wash|nl2br}</div>{/if}
{if $link|ne( '' )}<a href="{$href|wash}" style="color:{$skin.link_color|wash};text-decoration:underline;font-weight:bold;">{$block.values.link_label|wash}</a>{/if}
</td>
</tr></table>
</td></tr></table>
</td>
</tr></table>
{undef $pad $font $link $href $inner}
