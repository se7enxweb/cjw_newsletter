{* Mail rendering of the layout block "quote": the quote with a line in the accent colour, then author and source. *}
{def $pad = cond( $block.mail_nested, '0 0 16px 0', '0 24px 16px 24px' )
     $font = $skin.font_family|wash}
{if $block.values.quote|ne( '' )}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td style="padding:{$pad};">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td width="4" bgcolor="{$skin.accent|wash}" style="width:4px;background-color:{$skin.accent|wash};font-size:1px;line-height:1px;">&nbsp;</td>
<td style="padding:4px 0 4px 16px;font-family:{$font};font-size:17px;line-height:25px;font-style:italic;color:{$skin.text_color|wash};">
{$block.values.quote|wash|nl2br}
{if or( $block.values.author|ne( '' ), $block.values.source|ne( '' ) )}<div style="margin:8px 0 0 0;font-size:14px;line-height:20px;font-style:normal;">&mdash; {$block.values.author|wash}{if and( $block.values.author|ne( '' ), $block.values.source|ne( '' ) )}, {/if}{$block.values.source|wash}</div>{/if}
</td>
</tr></table>
</td>
</tr></table>
{/if}
{undef $pad $font}
