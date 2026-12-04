{* Mail rendering of the layout block "divider": a line (solid, dashed or dotted) with the block's margin above and
   below it (0 to 64 pixels). *}
{def $margin = min( max( first_set( $block.values.margin, 16 )|int, 0 ), 64 )
     $style = cond( array( 'solid', 'dashed', 'dotted' )|contains( $block.values.style ), $block.values.style, 'solid' )
     $side = cond( $block.mail_nested, 0, 24 )}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td style="padding:{$margin}px {$side}px {$margin}px {$side}px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td height="1" style="height:1px;border-top:1px {$style} #cccccc;font-size:1px;line-height:1px;">&nbsp;</td>
</tr></table>
</td>
</tr></table>
{undef $margin $style $side}
