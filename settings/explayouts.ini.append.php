<?php /* #?ini charset="utf-8"?

# cjw_newsletter 5.2.0, layout editions (doc/layout-editions.md): the mail layouts of newsletter editions.
#
# explayouts reads this file only where explayouts is active. Every list below is appended to (no reset line), so
# another extension adds its own mail blocks in its own explayouts.ini.append.php in the same way:
#   [MailBlockSettings] AvailableBlocks[]=<block>       the block is offered in mail layouts
#   [MailBlock_<block>] HtmlTemplate=design:...         its mail-safe HTML (tables, inline styles, images with
#                                                       width and alt, absolute links; no script, form or media)
#                       TextTemplate=design:...         its text for the plain text part
#                       ViewTypes[]                     the view types offered in mail layouts (default: all)
# A block without both templates is not offered, and in an existing layout it is left out of the mail and named by
# the mail check.

# ------------------------------------------------------------------------------------------- mail layout types

[LayoutType_mail_1_column]
Name=Mail, one column
Group=mail
Zones[]=main

[LayoutType_mail_header_main_footer]
Name=Mail, header, content and footer
Group=mail
Zones[]=header
Zones[]=main
Zones[]=footer

# ------------------------------------------------------------------------------------------- blocks offered for mail

[MailBlockSettings]
AvailableBlocks[]=title
AvailableBlocks[]=text
AvailableBlocks[]=rich_text
AvailableBlocks[]=html
AvailableBlocks[]=image
AvailableBlocks[]=button
AvailableBlocks[]=spacer
AvailableBlocks[]=divider
AvailableBlocks[]=card
AvailableBlocks[]=quote
AvailableBlocks[]=list
AvailableBlocks[]=single
AvailableBlocks[]=column
AvailableBlocks[]=two_columns

# the blocks of newsletters: mail layouts only (Group=mail), never offered for a page
AvailableBlocks[]=newsletter_articles
AvailableBlocks[]=newsletter_interests
AvailableBlocks[]=newsletter_condition

[BlockDefinition_newsletter_articles]
Name=Edition articles
Handler=CjwNewsletterArticlesBlockHandler
Group=mail
Category=basic
ViewTypes[]=list
ViewTypes[]=cards
ViewTypeNames[list]=List
ViewTypeNames[cards]=Cards

[BlockDefinition_newsletter_interests]
Name=Articles for your interests
Handler=CjwNewsletterInterestsBlockHandler
Group=mail
Category=basic
ViewTypes[]=default

[BlockDefinition_newsletter_condition]
Name=Conditional blocks
Handler=CjwNewsletterConditionBlockHandler
Group=mail
Category=containers
ViewTypes[]=default
IsContainer=1
Placeholders[]=main

[MailBlock_newsletter_articles]
HtmlTemplate=design:newsletter/layout/block/newsletter_articles.tpl
TextTemplate=design:newsletter/layout/block_text/newsletter_articles.tpl

[MailBlock_newsletter_interests]
HtmlTemplate=design:newsletter/layout/block/newsletter_interests.tpl
TextTemplate=design:newsletter/layout/block_text/newsletter_interests.tpl

[MailBlock_newsletter_condition]
HtmlTemplate=design:newsletter/layout/block/newsletter_condition.tpl
TextTemplate=design:newsletter/layout/block_text/newsletter_condition.tpl

[MailBlock_title]
HtmlTemplate=design:newsletter/layout/block/title.tpl
TextTemplate=design:newsletter/layout/block_text/title.tpl

[MailBlock_text]
HtmlTemplate=design:newsletter/layout/block/text.tpl
TextTemplate=design:newsletter/layout/block_text/text.tpl

[MailBlock_rich_text]
HtmlTemplate=design:newsletter/layout/block/rich_text.tpl
TextTemplate=design:newsletter/layout/block_text/rich_text.tpl

[MailBlock_html]
HtmlTemplate=design:newsletter/layout/block/html.tpl
TextTemplate=design:newsletter/layout/block_text/html.tpl

[MailBlock_image]
HtmlTemplate=design:newsletter/layout/block/image.tpl
TextTemplate=design:newsletter/layout/block_text/image.tpl

[MailBlock_button]
HtmlTemplate=design:newsletter/layout/block/button.tpl
TextTemplate=design:newsletter/layout/block_text/button.tpl

[MailBlock_spacer]
HtmlTemplate=design:newsletter/layout/block/spacer.tpl
TextTemplate=design:newsletter/layout/block_text/spacer.tpl

[MailBlock_divider]
HtmlTemplate=design:newsletter/layout/block/divider.tpl
TextTemplate=design:newsletter/layout/block_text/divider.tpl

[MailBlock_card]
HtmlTemplate=design:newsletter/layout/block/card.tpl
TextTemplate=design:newsletter/layout/block_text/card.tpl

[MailBlock_quote]
HtmlTemplate=design:newsletter/layout/block/quote.tpl
TextTemplate=design:newsletter/layout/block_text/quote.tpl

[MailBlock_list]
HtmlTemplate=design:newsletter/layout/block/list.tpl
TextTemplate=design:newsletter/layout/block_text/list.tpl
ViewTypes[]
ViewTypes[]=list
ViewTypes[]=grid

[MailBlock_single]
HtmlTemplate=design:newsletter/layout/block/single.tpl
TextTemplate=design:newsletter/layout/block_text/single.tpl

[MailBlock_column]
HtmlTemplate=design:newsletter/layout/block/column.tpl
TextTemplate=design:newsletter/layout/block_text/column.tpl

[MailBlock_two_columns]
HtmlTemplate=design:newsletter/layout/block/two_columns.tpl
TextTemplate=design:newsletter/layout/block_text/two_columns.tpl

*/ ?>
