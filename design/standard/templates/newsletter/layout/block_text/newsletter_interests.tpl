{* Text of the block "newsletter_interests": the marker, filled per subscriber when the mail is sent. *}
{cjwnl_interests_block( $block.values.limit, cond( $block.values.heading|ne( '' ), $block.values.heading, 'Articles for your interests'|i18n( 'cjw_newsletter/rendering' ) ) )}{"\n"}{"\n"}
