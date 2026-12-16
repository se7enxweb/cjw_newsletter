<?php /* #?ini charset="utf-8"?

# The newsletter's notification types for the kernel's user notification service. An older kernel does not read
# this file. Defaults: the bell and e-mail; no outward channel. A site changes them in its own
# settings/override/usernotification.ini.append.php (doc/notifications.md).

[Types]
List[]=newsletter.send_finished
List[]=newsletter.send_report
List[]=newsletter.send_paused
List[]=newsletter.send_resumed
List[]=newsletter.approval_needed

[Type_newsletter.send_finished]
Class=CjwNewsletterSendFinishedNotification
MailCategory=newsletter_reports

[Type_newsletter.send_report]
Class=CjwNewsletterSendReportNotification
MailCategory=newsletter_reports

[Type_newsletter.send_paused]
Class=CjwNewsletterSendPausedNotification
MailCategory=newsletter_alerts

[Type_newsletter.send_resumed]
Class=CjwNewsletterSendResumedNotification
MailCategory=newsletter_alerts

[Type_newsletter.approval_needed]
Class=CjwNewsletterApprovalNeededNotification
MailCategory=newsletter_alerts

[Subscriptions]
Channels[newsletter.send_finished]=system;email
Channels[newsletter.send_report]=system;email
Channels[newsletter.send_paused]=system;email
Channels[newsletter.send_resumed]=system;email
Channels[newsletter.approval_needed]=system;email

[Outward]
# Newsletter events may leave the site only while [NotificationSettings] Outward=enabled in cjw_newsletter.ini.
Guards[newsletter]=CjwNewsletterNotificationOutwardGuard::allows

*/ ?>
