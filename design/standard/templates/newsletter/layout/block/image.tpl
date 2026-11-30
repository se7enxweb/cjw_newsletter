{* Mail rendering of the layout block "image": an image given by its address. Its size is not known, so it gets the
   width of the place it is in and a height that follows (the mail check notes that the mail program scales it). *}
{def $pad = cond( $block.mail_nested, '0 0 16px 0', '0 24px 16px 24px' )
     $src = $block.values.image_url
     $link = first_set( $block.values.link, '' )}
{if $src|ne( '' )}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td style="padding:{$pad};">{if $link|ne( '' )}<a href="{cond( $link|begins_with( '[[' ), $link, $link|cjwnl_abs_url )|wash}" style="text-decoration:none;">{/if}<img src="{$src|cjwnl_abs_url|wash}" width="{$block.mail_width}" alt="{$block.values.alt|wash}" style="display:block;width:100%;max-width:{$block.mail_width}px;height:auto;border:0;outline:none;" />{if $link|ne( '' )}</a>{/if}</td>
</tr></table>
{/if}
{undef $pad $src $link}
