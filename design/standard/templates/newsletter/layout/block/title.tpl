{* Mail rendering of the layout block "title": a heading with inline styles, linked when the block has a link.
   Variables of every block template: block (values, mail_width, mail_nested), skin (skin settings), children,
   newsletter_language. *}
{def $pad = cond( $block.mail_nested, '0 0 12px 0', '0 24px 12px 24px' )
     $tag = first_set( $block.values.tag, 'h2' )
     $sizes = hash( 'h1', 28, 'h2', 23, 'h3', 19, 'h4', 17, 'h5', 15, 'h6', 15, 'p', 15, 'div', 15 )
     $size = first_set( $sizes[$tag], 23 )
     $href = first_set( $block.values.link_href, '' )}
{if $block.values.title|ne( '' )}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td style="padding:{$pad};">
<{$tag} style="margin:0;font-family:{$skin.font_family|wash};font-size:{$size}px;line-height:{sum( $size, 6 )}px;font-weight:bold;color:{$skin.text_color|wash};">{if and( $block.values.has_link, $href|ne( '' ) )}<a href="{cond( $href|begins_with( '[[' ), $href, $href|cjwnl_abs_url )|wash}" style="color:{$skin.text_color|wash};text-decoration:none;">{$block.values.title|wash}</a>{else}{$block.values.title|wash}{/if}</{$tag}>
</td>
</tr></table>
{/if}
{undef $pad $tag $sizes $size $href}
