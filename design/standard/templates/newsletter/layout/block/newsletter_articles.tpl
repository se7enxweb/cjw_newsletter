{* Mail rendering of the block "newsletter_articles": the newsletter articles of the edition in its order (articles
   taken from an article pool are among them), in the language of the output; one under the other (view type list)
   or as cards with a frame (cards). *}
{def $pad = cond( $block.mail_nested, '0 0 16px 0', '0 24px 16px 24px' )
     $font = $skin.font_family|wash
     $text = $skin.text_color|wash
     $node = false()
     $cards = eq( $block.view_type, 'cards' )}
{if $block.values.node_ids|count}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td style="padding:{$pad};font-family:{$font};font-size:15px;line-height:23px;color:{$text};">
{foreach $block.values.node_ids as $node_id}
{set $node = fetch( 'content', 'node', hash( 'node_id', $node_id ) )}
{if $node}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;margin:0 0 16px 0;{if $cards}border:1px solid #dddddd;{/if}"><tr>
{if $cards|not}<td width="4" bgcolor="{$skin.accent|wash}" style="width:4px;background-color:{$skin.accent|wash};font-size:1px;line-height:1px;">&nbsp;</td>{/if}
<td style="padding:{cond( $cards, '16px', '4px 0 8px 16px' )};">
<div style="margin:0 0 8px 0;font-size:19px;line-height:25px;font-weight:bold;color:{$text};">{cond( $node.data_map.title.has_content, $node.data_map.title.content, $node.name )|wash}</div>
{if and( $block.values.show_intro, $node.data_map.short_description.has_content )}<div>{attribute_view_gui attribute=$node.data_map.short_description}</div>{/if}
</td>
</tr></table>
{/if}
{/foreach}
</td>
</tr></table>
{/if}
{undef $pad $font $text $node $cards}
