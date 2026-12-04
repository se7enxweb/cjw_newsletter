{* Mail rendering of the layout block "single": the name and intro of one content item (in the language of the send),
   linked to it. *}
{def $pad = cond( $block.mail_nested, '0 0 16px 0', '0 24px 16px 24px' )}
{if $block.values.link|ne( '' )}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td style="padding:{$pad};font-family:{$skin.font_family|wash};font-size:15px;line-height:23px;color:{$skin.text_color|wash};">
{if $block.values.name|ne( '' )}<div style="margin:0 0 8px 0;font-size:19px;line-height:25px;font-weight:bold;"><a href="{$block.values.link|cjwnl_abs_url|wash}" style="color:{$skin.text_color|wash};text-decoration:none;">{$block.values.name|wash}</a></div>{/if}
{if $block.values.intro|ne( '' )}<div style="margin:0 0 8px 0;">{$block.values.intro|striptags|wash|shorten( 300 )}</div>{/if}
<a href="{$block.values.link|cjwnl_abs_url|wash}" style="color:{$skin.link_color|wash};text-decoration:underline;">{'Read more'|i18n( 'cjw_newsletter/layout' )}</a>
</td>
</tr></table>
{/if}
{undef $pad}
