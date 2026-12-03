<?php /* #?ini charset="utf-8"?

# The jobs of the newsletter's queue delivery (cjw_newsletter.ini [QueueDeliverySettings], doc/queue-delivery.md).
# Read only where expqueue is active; nothing is queued unless QueueDelivery=enabled. Payloads carry ids only.

[JobType_cjw_newsletter.queue_create]
Handler=CjwNewsletterQueueCreateHandler
Class=editorial
MaxAttempts=5
Timeout=600
Description=Creates the newsletter queue (the same run as the cronjob part cjw_newsletter_mailqueue_create)

[JobType_cjw_newsletter.deliver_send]
Handler=CjwNewsletterDeliverSendHandler
Class=bulk
MaxAttempts=5
Timeout=600
Description=Sends one batch of a newsletter send and comes again for the next one

[JobType_cjw_newsletter.system_mail]
Handler=CjwNewsletterSystemMailHandler
Class=interactive
MaxAttempts=5
Timeout=60
Description=Sends a subscription mail again whose first attempt failed for a temporary reason

# One batch per transport at a time: the rate limits of [ThrottleSettings] are checked and counted in two steps, so
# two batches of one transport at once could both use the whole rest of a minute. A higher MaxConcurrent accepts an
# overshoot of up to one batch per extra worker.
[QueueResource_cjw_newsletter.smtp]
MaxConcurrent=1
MinConcurrent=1
Adaptive=disabled

[QueueResource_cjw_newsletter.sendmail]
MaxConcurrent=1
MinConcurrent=1
Adaptive=disabled

[QueueResource_cjw_newsletter.file]
MaxConcurrent=1
MinConcurrent=1
Adaptive=disabled

*/ ?>
