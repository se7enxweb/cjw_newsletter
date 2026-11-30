{* How a send is delivered, in the send statistic (admin4): by the cron, or by the job queue with the state of the
   send's delivery job, and the items being sent, sent, waiting for a retry, closed and of unknown outcome, with
   "Send again" and "Close" for the unknown ones (newsletter/send_unknown, policy newsletter/send).
   Same data and actions as design/standard/templates/newsletter/queue/send_state.tpl
   Data: $edition_send_object.queue_state (CjwNewsletterQueueDelivery::sendState()). *}
{def $state = $edition_send_object.queue_state
     $may_view_queue = fetch( 'user', 'has_access_to', hash( 'module', 'expqueue', 'function', 'view' ) )
     $i18n = 'cjw_newsletter/queue'}
<section class="a4-card" aria-labelledby="cjwnl-a4-queue-state-{$edition_send_object.id}">
    <div class="a4-card-body a4-stack">
        <h3 class="a4-h3" id="cjwnl-a4-queue-state-{$edition_send_object.id}">{'Delivery'|i18n( $i18n )}
        {if $state.mode|eq( 'cron' )}<span class="a4-badge">{'Delivered by the cron'|i18n( $i18n )}</span>
        {elseif $state.job|not}<span class="a4-badge is-info">{'Job queue: no job yet'|i18n( $i18n )}</span>
        {elseif $state.job.state|eq( 'dead' )}<span class="a4-badge is-bad">{'Job queue: the delivery job failed'|i18n( $i18n )}</span>
        {elseif $state.job.state|eq( 'running' )}<span class="a4-badge is-ok">{'Job queue: sending'|i18n( $i18n )}</span>
        {elseif $state.job.state|eq( 'retry' )}<span class="a4-badge is-warn">{'Job queue: retrying'|i18n( $i18n )}</span>
        {elseif $state.job.state|eq( 'done' )}<span class="a4-badge is-ok">{'Job queue: done'|i18n( $i18n )}</span>
        {else}<span class="a4-badge is-info">{'Job queue: waiting'|i18n( $i18n )}</span>{/if}</h3>

        {if $state.job}
        <dl class="a4-facts is-rows">
            <div><dt>{'Job state'|i18n( $i18n )}</dt>
            <dd>{if $may_view_queue}<a href={concat( 'expqueue/job/', $state.job.uuid )|ezurl}>{$state.job.state|wash}</a>{else}{$state.job.state|wash}{/if}</dd></div>
            {if $state.job.not_before|gt( currentdate() )}
            <div><dt>{'Next run'|i18n( $i18n )}</dt><dd>{$state.job.not_before|l10n( 'shortdatetime' )}</dd></div>
            {/if}
            <div><dt>{'Attempts'|i18n( $i18n )}</dt><dd>{$state.job.attempts} / {$state.job.max_attempts}</dd></div>
            {if $state.job.last_error|ne( '' )}
            <div><dt>{'Last error'|i18n( $i18n )}</dt><dd><code>{$state.job.last_error|wash}</code></dd></div>
            {/if}
        </dl>
        {if $state.job.state|eq( 'dead' )}
        <p class="a4-notice is-bad">{'The delivery job of this send failed on every attempt. Nothing is sent until it is retried in the job queue.'|i18n( $i18n )}</p>
        {/if}
        {/if}

        <ul class="a4-figures">
            <li class="a4-figure"><strong>{$state.counts.new}</strong><span>{'waiting'|i18n( $i18n )}</span></li>
            <li class="a4-figure"><strong>{$state.counts.sending}</strong><span>{'being sent'|i18n( $i18n )}</span></li>
            <li class="a4-figure is-ok"><strong>{$state.counts.sent}</strong><span>{'sent'|i18n( $i18n )}</span></li>
            <li class="a4-figure"><strong>{$state.counts.retry}</strong><span>{'waiting for a retry'|i18n( $i18n )}</span></li>
            <li class="a4-figure"><strong>{$state.counts.closed}</strong><span>{'closed'|i18n( $i18n )}</span></li>
            <li class="a4-figure{if $state.counts.unknown|gt( 0 )} is-warn{/if}"><strong>{$state.counts.unknown}</strong><span>{'unknown outcome'|i18n( $i18n )}</span></li>
        </ul>

        {if $state.counts.unknown|gt( 0 )}
        <form class="a4-form" method="post" action={concat( 'newsletter/send_unknown/', $edition_send_object.id )|ezurl}>
            <p class="a4-notice is-warn">{'The mails of %count recipients may or may not have gone out: the process that sent them stopped before it recorded the result. They are not sent again unless you choose so.'|i18n( $i18n,, hash( '%count', $state.counts.unknown ) )|wash}</p>
            <div class="a4-actions">
                <button type="submit" class="a4-btn a4-btn-primary" name="UnknownAction" value="resend">{'Send again'|i18n( $i18n )}</button>
                <button type="submit" class="a4-btn" name="UnknownAction" value="close">{'Close'|i18n( $i18n )}</button>
            </div>
        </form>
        {/if}
    </div>
</section>
{undef $state $may_view_queue $i18n}
