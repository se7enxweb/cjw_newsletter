{* Mail rendering of the layout block "two_columns": a table of two cells with fixed widths (the view type gives the
   split). The media query of the skin frame stacks the cells (cjwnl-col) on narrow screens; without it they stay side
   by side. *}
{def $pad = cond( $block.mail_nested, '0 0 0 0', '0 24px 0 24px' )
     $widths = first_set( $block.mail_columns, array( 0, 0 ) )
     $left = first_set( $children.placeholders.left.html, '' )
     $right = first_set( $children.placeholders.right.html, '' )}
{if or( $left|ne( '' ), $right|ne( '' ) )}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td style="padding:{$pad};">
<table role="presentation" width="{$block.mail_width}" cellpadding="0" cellspacing="0" border="0" style="width:{$block.mail_width}px;max-width:100%;border-collapse:collapse;"><tr>
<td class="cjwnl-col" width="{$widths[0]}" valign="top" style="width:{$widths[0]}px;padding:0 24px 0 0;">{$left}</td>
<td class="cjwnl-col" width="{$widths[1]}" valign="top" style="width:{$widths[1]}px;">{$right}</td>
</tr></table>
</td>
</tr></table>
{/if}
{undef $pad $widths $left $right}
