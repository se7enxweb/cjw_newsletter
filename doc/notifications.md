# Notifications: the bell, e-mail and chat for newsletter events

cjw_newsletter registers five notification types with the kernel's user notification service (a kernel that has the user
notification service). An event is stored for each recipient (the bell in the admin header and the list page),
and the site decides per type whether it also goes by e-mail, as a browser notice, or to an outward channel (chat,
SMS, push). A kernel without the service ignores all of this; every event then takes the path it always had.

| Type | When | Who gets it | Link |
|---|---|---|---|
| `newsletter.send_finished` | a send of an edition by e-mail is finished | the user who made the send, if enabled and allowed `newsletter/send` | the send report, only if that user may also see statistics |
| `newsletter.send_report` | the send report of a finished send is due | the report recipients (`[SendReportSettings]`) | the send report |
| `newsletter.send_paused` | the brake paused a send (too many hard bounces or complaints) | the brake alert recipients (`[DeliverabilitySettings]`) | the throttle page |
| `newsletter.send_resumed` | a paused send was resumed | the brake alert recipients, not the user who resumed it | the throttle page |
| `newsletter.approval_needed` | an edition waits for approval (list mode "approval by an approver") | the approvers, not the requester | the approval page |

A notification stores ids and numbers only, never names or text. Titles and names are read when it is shown, for the
person who looks at it: content that was deleted shows "The newsletter content of this notification was deleted." and
no link, content the person may not read shows no name and no link.

## Defaults and how a site changes them

The package ships `settings/usernotification.ini.append.php`: every type goes to the bell (`system`) and by e-mail
(`email`), and to no outward channel. Subscriptions are per siteaccess. A site changes them in its own
`settings/override/usernotification.ini.append.php` or in the siteaccess folder, for example only the bell for one type:

    [Subscriptions]
    Channels[newsletter.send_resumed]=system

A type removed from every channel is not notified at all, and no fallback mail is sent for it. To see the
subscriptions as they resolve in a siteaccess, run:

    ./console exp:usernotification:subscriptions -s <siteaccess>

Clear the INI cache after a change (`php bin/php/ezcache.php --clear-all`). The e-mail form goes through the kernel's e-mail
preferences, in one of two categories the package adds (`mailpreferences.ini.append.php`):

| Category | Types | Meaning |
|---|---|---|
| `newsletter_alerts` | paused, resumed, approval needed | essential: always sent, a person cannot switch it off |
| `newsletter_reports` | send finished, send report | optional: a person switches it on or off on the preference page |

`newsletter_reports` ships with `DefaultOn=true` (on until the person turns it off). The kernel honours that only
where the site sets `[CategorySettings] AllowDefaultOn=enabled` in `mailpreferences.ini`; otherwise the category is
opt-in and nobody gets the report e-mails until they switch them on. The bell is not affected by the category.

## Chat, SMS and push (outward)

Outward messages are one short line per event, not per recipient, with the type, ids, counts, rates and the admin
link; they never contain a title, a name, an address or a comment. They leave the site only if all of these hold:

1. the kernel switch `usernotification.ini [Outward] Delivery=enabled` and a configured transport,
2. `cjw_newsletter.ini [NotificationSettings] Outward=enabled` (shipped `disabled`), checked by the package's guard
   when the message is queued and again when it is sent; the package always lets its events reach the outward
   channels and leaves the decision to the kernel switch and this guard,
3. the type's channels contain the outward channel, e.g. `Channels[newsletter.send_paused]=system;email;chat`.

## Send finished

The queue runner calls the extension point `sendFinished( $sendObject, $cli )` once a send is stored as finished, and
`CjwNewsletterNotificationHooks::sendFinished()` turns it into `newsletter.send_finished`.

- **Who gets it:** only the user who made the send (`creator_id`), and only if that user is enabled, not the anonymous
  user, and holds `newsletter/send`. There is no setting for more recipients.
- **Filters:** sends over another channel than e-mail (SMS) and sends of a welcome-series step notify nobody.
- **Data:** send, edition and list ids, the number of mails sent and the number that failed (aborted items).
- **Report link:** the notification links to the send report only if the user also holds `newsletter/statistics`;
  without it the counts are shown and no link.
- **No recipient:** a send made by a system user (scheduled or recurring sends, a disabled or anonymous creator)
  notifies nobody and writes one line to the newsletter log: `notifications: no recipient for send_finished of send <id>`.
- **Failure:** an error while notifying is logged and never reaches the queue runner. There is no replacement mail.

A delivery path added later has to call `sendFinished` as well.

## Brake

When the sending brake pauses a send, the alert goes through `CjwNewsletterNotificationHooks::sendPaused()` as
`newsletter.send_paused`, and a resume through `sendResumed()` as `newsletter.send_resumed`.

- **Who gets it:** the same people as the alert mail: the users and groups of `BrakeAlertUserIds` and
  `BrakeAlertGroupIds`, plus the creator of the send unless `BrakeAlertCreator=disabled`, each only if enabled and
  holding `newsletter/send`.
- **Paused:** the notification replaces the alert mail. Only when the service cannot take the event (see "Fallback
  and switching off") the alert mail goes out as before. Either way the pause counts as alerted, so a parallel run
  still tells the editors once. Data: send, edition and list ids, kind (`hard` or `complaint`), rate, threshold, the
  number of mails and of events.
- **Resumed:** everyone in the list above except the person who resumed on the admin page. A resume from the console
  has no such person, so all of them are told, and the notification says it was resumed from the console. Data: send,
  edition and list ids and `by_console`. There was never a mail for this event, so nothing falls back.
- **Failure:** an error while notifying a resume is logged and never makes the resume fail.

## Report

`CjwNewsletterSendReport::runDue()` hands the report of a finished send to `sendReport()` as `newsletter.send_report`
instead of mailing it.

- **Who gets it:** the recipients of the report mail (`[SendReportSettings]`, permission `newsletter/statistics`).
- **Data:** send, edition and list ids, the counts sent, delivered, bounced and unsubscribed, the unique opens and
  clicks and the tracking mode. The notification links to the live report page.
- **Fallback:** when the service cannot take the event the report mail goes out as before; a report is never sent as
  both. `Report=disabled` still sends nothing at all, and a dry run touches neither path.

## Approval

`CjwNewsletterApprovalFlow::request()` tells the approvers about a new request as `newsletter.approval_needed`.

- **Who gets it:** the approvers (`[ApprovalSettings] ApproverUserIds[]`, `ApproverGroupIds[]`) who hold the policy
  `newsletter/approve`, except the person who asked. Only lists in single-step approval mode; in workflow mode the
  notification is not sent.
- **Data:** approval, edition, version, list and requester. The notification links to the approval page. The inbox
  item stays the place where the decision is made.
- **Once per request:** a request that is repeated for a version that waits or is approved returns the existing one
  and notifies nobody again.
- **Instead of the collaboration mail:** while the service handles the event, the collaboration notification event
  is not created, so an approver is not told twice, and one log line says so. An approver who switched the e-mail
  category off, or a site that dropped e-mail for the type, therefore gets no approval mail.
- **Fallback:** when the service cannot take the event, or nobody with the policy is left, the collaboration
  notification event is created as before (when the approvers subscribed to it).
- **Switching off:** `[ApprovalSettings] Notification=disabled` suppresses both the notification and the
  collaboration event; the inbox item is still created.
- **Failure:** an error while announcing is logged and never makes the request fail.

## Fallback and switching off

- Without the service, or when the type is not registered or the call fails, the events that had a mail keep it
  (the brake alert, the send report, the collaboration notification of an approval request); the others
  (send finished, send resumed) simply do not notify.
- A call that fails after the service has already stored the notification for some recipients or channels counts as
  not handled, so the fallback mail may reach the same person as well: a rare double notice is accepted over a lost
  one.
- `cjw_newsletter.ini [NotificationSettings] Notifications=disabled` keeps every event on its previous path, also
  with the service.

The settings that switch an event itself stay where they are: no brake (`[DeliverabilitySettings]`), no send report
(`[SendReportSettings] Report`), and `[ApprovalSettings] Notification` for the approval request.
