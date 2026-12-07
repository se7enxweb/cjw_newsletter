<?php /* #?ini charset="utf-8"?

[ApiOperationSettings]
# The feature set newsletter of the Exponential API contract (doc/newsletter-api.md): newsletterLists,
# newsletterSubscribe, newsletterConfirm and newsletterUnsubscribe, over GraphQL with the names, arguments and types
# they had before and over REST (/api/content/v1/newsletter/...). Switched on here because the newsletter has its own
# switch: nothing of it is served until cjw_newsletter.ini [GraphQLSettings] PublicListList[] names a list. A
# siteaccess that empties EnabledSetList[] names newsletter again. Only on a kernel with the operation catalogue;
# elsewhere these settings are not read and the hand-written fields of settings/graphql.ini.append.php serve.
ProviderList[]=CjwNewsletterApiOperations
EnabledSetList[]=newsletter

*/ ?>
