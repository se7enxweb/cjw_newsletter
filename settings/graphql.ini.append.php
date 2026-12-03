<?php /* #?ini charset="utf-8"?

# newsletterLists (query), newsletterSubscribe, newsletterConfirm and newsletterUnsubscribe (mutations): sign-up for
# headless front ends (Exponential 6.0.15 or later; doc/graphql.md). Nothing of it is in the schema until
# cjw_newsletter.ini [GraphQLSettings] PublicListList[] names a list.
# CjwNewsletterGraphQLEventKinds: the event kinds newsletter.subscription.confirmed and newsletter.unsubscribed, on a
# kernel with event kinds of packages; it adds nothing to the schema and loads on older kernels too.
[GraphQLSettings]
SchemaExtensionList[]=CjwNewsletterGraphQLExtension
SchemaExtensionList[]=CjwNewsletterGraphQLEventKinds

*/ ?>
