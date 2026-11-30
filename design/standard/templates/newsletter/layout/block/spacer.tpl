{* Mail rendering of the layout block "spacer": an empty row of the block's height (0 to 200 pixels). *}
{def $height = min( max( first_set( $block.values.height, 32 )|int, 0 ), 200 )}
{if $height|gt( 0 )}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td height="{$height}" style="height:{$height}px;font-size:1px;line-height:1px;">&nbsp;</td>
</tr></table>
{/if}
{undef $height}
