{* How a send is delivered, in the send statistic: by the cron, or by the job queue with the state of the send's
   delivery job, and the items being sent, sent, waiting for a retry, closed and of unknown outcome, with "Send
   again" and "Close" for the unknown ones (newsletter/send_unknown, policy newsletter/send).
   Data: $edition_send_object.queue_state (CjwNewsletterQueueDelivery::sendState()). *}
{def $state = $edition_send_object.queue_state
     $may_view_queue = fetch( 'user', 'has_access_to', hash( 'module', 'expqueue', 'function', 'view' ) )
     $i18n = 'cjw_newsletter/queue'}
<div class="block">
    <h3>{'Delivery'|i18n( $i18n )}:
    {if $state.mode|eq( 'cron' )}{'Delivered by the cron'|i18n( $i18n )}
    {elseif $state.job|not}{'Job queue: no job yet'|i18n( $i18n )}
    {elseif $state.job.state|eq( 'dead' )}{'Job queue: the delivery job failed'|i18n( $i18n )}
    {elseif $state.job.state|eq( 'running' )}{'Job queue: sending'|i18n( $i18n )}
    {elseif $state.job.state|eq( 'retry' )}{'Job queue: retrying'|i18n( $i18n )}
    {elseif $state.job.state|eq( 'done' )}{'Job queue: done'|i18n( $i18n )}
    {else}{'Job queue: waiting'|i18n( $i18n )}{/if}</h3>

    {if $state.job}
    <ul>
        <li>{'Job state'|i18n( $i18n )}: {if $may_view_queue}<a href={concat( 'expqueue/job/', $state.job.uuid )|ezurl}>{$state.job.state|wash}</a>{else}{$state.job.state|wash}{/if}</li>
        {if $state.job.not_before|gt( currentdate() )}<li>{'Next run'|i18n( $i18n )}: {$state.job.not_before|l10n( 'shortdatetime' )}</li>{/if}
        <li>{'Attempts'|i18n( $i18n )}: {$state.job.attempts} / {$state.job.max_attempts}</li>
        {if $state.job.last_error|ne( '' )}<li>{'Last error'|i18n( $i18n )}: <code>{$state.job.last_error|wash}</code></li>{/if}
    </ul>
    {if $state.job.state|eq( 'dead' )}
    <p class="message-error">{'The delivery job of this send failed on every attempt. Nothing is sent until it is retried in the job queue.'|i18n( $i18n )}</p>
    {/if}
    {/if}

    <table class="list" cellspacing="0">
    <tr>
        <th>{'waiting'|i18n( $i18n )}</th>
        <th>{'being sent'|i18n( $i18n )}</th>
        <th>{'sent'|i18n( $i18n )}</th>
        <th>{'waiting for a retry'|i18n( $i18n )}</th>
        <th>{'closed'|i18n( $i18n )}</th>
        <th>{'unknown outcome'|i18n( $i18n )}</th>
    </tr>
    <tr>
        <td>{$state.counts.new}</td>
        <td>{$state.counts.sending}</td>
        <td>{$state.counts.sent}</td>
        <td>{$state.counts.retry}</td>
        <td>{$state.counts.closed}</td>
        <td>{$state.counts.unknown}</td>
    </tr>
    </table>

    {if $state.counts.unknown|gt( 0 )}
    <form method="post" action={concat( 'newsletter/send_unknown/', $edition_send_object.id )|ezurl}>
        <p class="message-warning">{'The mails of %count recipients may or may not have gone out: the process that sent them stopped before it recorded the result. They are not sent again unless you choose so.'|i18n( $i18n,, hash( '%count', $state.counts.unknown ) )|wash}</p>
        <div class="block">
            <button type="submit" class="defaultbutton" name="UnknownAction" value="resend">{'Send again'|i18n( $i18n )}</button>
            <button type="submit" class="button" name="UnknownAction" value="close">{'Close'|i18n( $i18n )}</button>
        </div>
    </form>
    {/if}
</div>
{undef $state $may_view_queue $i18n}
