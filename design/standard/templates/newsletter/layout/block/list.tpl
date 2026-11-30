{* Mail rendering of the layout block "list": the items of the block's collection (in the language of the send) as
   linked titles, one under the other (view type list) or two in a row (grid). *}
{def $pad = cond( $block.mail_nested, '0 0 16px 0', '0 24px 16px 24px' )
     $font = $skin.font_family|wash
     $items = first_set( $block.values.items, array() )
     $cell = floor( div( sub( $block.mail_width, 24 ), 2 ) )}
{if $items|count}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td style="padding:{$pad};font-family:{$font};font-size:15px;line-height:23px;color:{$skin.text_color|wash};">
{if $block.name|ne( '' )}<div style="margin:0 0 8px 0;font-size:19px;line-height:25px;font-weight:bold;">{$block.name|wash}</div>{/if}
{if eq( $block.view_type, 'grid' )}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">
{foreach $items as $index => $node}
{if eq( mod( $index, 2 ), 0 )}<tr>{/if}
<td class="cjwnl-col" width="{$cell}" valign="top" style="width:{$cell}px;padding:0 {cond( eq( mod( $index, 2 ), 0 ), 24, 0 )}px 12px 0;"><a href="{$node.url_alias|cjwnl_abs_url|wash}" style="color:{$skin.link_color|wash};text-decoration:underline;font-weight:bold;">{$node.name|wash}</a></td>
{if or( eq( mod( $index, 2 ), 1 ), eq( $index, sub( $items|count, 1 ) ) )}{if eq( mod( $index, 2 ), 0 )}<td class="cjwnl-col" width="{$cell}" style="width:{$cell}px;">&nbsp;</td>{/if}</tr>{/if}
{/foreach}
</table>
{else}
{foreach $items as $node}
<div style="margin:0 0 8px 0;"><a href="{$node.url_alias|cjwnl_abs_url|wash}" style="color:{$skin.link_color|wash};text-decoration:underline;">{$node.name|wash}</a></div>
{/foreach}
{/if}
</td>
</tr></table>
{/if}
{undef $pad $font $items $cell}
