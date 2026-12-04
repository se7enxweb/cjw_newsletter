{* Mail rendering of the block "newsletter_interests": the marker of the "articles for your interests", filled per
   subscriber when the mail is sent (nothing for a subscriber without matching articles). *}
{def $pad = cond( $block.mail_nested, '0 0 16px 0', '0 24px 16px 24px' )}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>
<td style="padding:{$pad};font-family:{$skin.font_family|wash};font-size:15px;line-height:23px;color:{$skin.text_color|wash};">{cjwnl_interests_block( $block.values.limit, cond( $block.values.heading|ne( '' ), $block.values.heading, 'Articles for your interests'|i18n( 'cjw_newsletter/rendering' ) ), $skin.accent )}</td>
</tr></table>
{undef $pad}
